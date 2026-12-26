<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SenderBankFingerprints.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Mail\Trust;

use App\Enums\Mail\MailTrustReason;
use App\Models\Mail\SenderBankFingerprint;
use App\Models\Platform\{Organization, User};
use App\Models\Supplier\Supplier;
use App\Services\Stammdaten\ContactPersons;
use App\Support\Crypto\BlindIndex;
use App\Support\Tz;
use CommonToolkit\Helper\Data\{BankHelper, CryptoHelper, EmailHelper};
use Illuminate\Support\Collection;

/**
 * Bankverbindungen je Absender (Feature 214, MVP-2060). Gespeichert wird nur
 * ein Fingerabdruck mit eigenem Schlüssel und die letzten vier Stellen —
 * die IBAN steht nur in den Stammdaten. Bekannt ist eine Verbindung nach
 * dreißig Ortstagen ohne Wechsel oder nach einem Prüfvermerk.
 */
final class SenderBankFingerprints {
    public const int KNOWN_AFTER_DAYS = 30;

    public const string STATE_MASTER = 'master';

    public const string STATE_KNOWN = 'known';

    public const string STATE_FIRST = 'first';

    public const string STATE_CHANGED = 'changed';

    public const string STATE_OWN_DOMAIN = 'own_domain';

    public static function fingerprint(string $iban): ?string {
        $normalized = BankHelper::normalizeIBAN($iban);

        return $normalized === null ? null : CryptoHelper::hmac($normalized, self::key());
    }

    /** Wechselt mit dem Schlüssel; Abdrücke eines alten Schlüssels zählen nicht mehr. */
    public static function keyId(): string {
        return substr(CryptoHelper::hmac('sender-bank-fingerprint-id', self::key()), 0, 16);
    }

    /**
     * Bewertet die IBANs einer Mail und merkt sich neue, wenn die Herkunft
     * bestätigt ist — sonst könnte ein Fälscher seine Verbindung dreißig
     * Tage altern lassen.
     *
     * @param  list<string>  $ibans
     * @return array{reasons: list<MailTrustReason>, ibans: list<array{fingerprint: string, last4: string, state: string}>}
     */
    public function assess(Organization $organization, SenderContext $sender, array $ibans, bool $authenticated): array {
        $ibans = array_values(array_unique(array_filter(array_map(static fn (string $iban): ?string => BankHelper::normalizeIBAN($iban), $ibans))));
        $ibans = array_values(array_filter($ibans, static fn (string $iban): bool => ! $sender->isOwnIban($iban)));
        if ($ibans === [] || $sender->email === '') {
            return ['reasons' => [], 'ibans' => []];
        }

        $rows = $this->forSender($sender->organizationId, $sender->email);
        $knownPrints = $rows->filter(fn (SenderBankFingerprint $row): bool => $this->isKnown($row, $organization))->pluck('fingerprint')->all();
        $senderKnown = $knownPrints !== [] || $sender->partyIbanHashes !== [];

        $reasons = [];
        $out = [];
        foreach ($ibans as $iban) {
            $print = (string) self::fingerprint($iban);
            $state = match (true) {
                $sender->ownDomain => self::STATE_OWN_DOMAIN,
                $sender->isPartyIban($iban) => self::STATE_MASTER,
                in_array($print, $knownPrints, true) => self::STATE_KNOWN,
                $senderKnown => self::STATE_CHANGED,
                default => self::STATE_FIRST,
            };
            $reason = match ($state) {
                self::STATE_OWN_DOMAIN => MailTrustReason::IbanOwnDomain,
                self::STATE_CHANGED => MailTrustReason::IbanChanged,
                self::STATE_FIRST => MailTrustReason::IbanFirst,
                default => null,
            };
            if ($reason !== null) {
                $reasons[$reason->value] = $reason;
            }
            $out[] = ['fingerprint' => $print, 'last4' => substr($iban, -4), 'state' => $state];

            if ($authenticated && in_array($state, [self::STATE_FIRST, self::STATE_CHANGED], true) && ! $rows->contains('fingerprint', $print)) {
                $this->remember($sender, $print, substr($iban, -4), $state === self::STATE_CHANGED);
            }
        }

        return ['reasons' => array_values($reasons), 'ibans' => $out];
    }

    /**
     * Widerspricht die IBAN dem, was der Absender bisher genannt hat? Grundlage
     * der Zahlsperre einer Eingangsrechnung, deren Lieferant keine
     * Bankverbindung führt. Weitergeleitete Belege (eigene Domain) und
     * Rechnungen Dritter im Anhang eines Kunden vergleicht der Absender nicht.
     */
    public function contradicts(Organization $organization, string $senderEmail, string $iban): bool {
        $iban = (string) BankHelper::normalizeIBAN($iban);
        $sender = SenderContext::resolve($organization, $senderEmail);
        if ($iban === '' || $sender->email === '' || ! $sender->attachmentsSpeakForSender() || $sender->isOwnIban($iban) || $sender->isPartyIban($iban)) {
            return false;
        }
        $known = $this->forSender($sender->organizationId, $sender->email)
            ->filter(fn (SenderBankFingerprint $row): bool => $this->isKnown($row, $organization))
            ->pluck('fingerprint')
            ->all();

        return ($known !== [] || $sender->partyIbanHashes !== []) && ! in_array(self::fingerprint($iban), $known, true);
    }

    /**
     * Wie {@see contradicts()}, aber über alle Adressen des Lieferanten der
     * Rechnung: Eine neue Absenderadresse oder eine ähnliche Domain umginge
     * die Sperre sonst, weil sie noch keine Abdrücke hat.
     */
    public function contradictsSupplier(Organization $organization, Supplier $supplier, string $iban): bool {
        $iban = (string) BankHelper::normalizeIBAN($iban);
        if ($iban === '') {
            return false;
        }
        $addresses = [(string) $supplier->email];
        foreach (ContactPersons::normalizeAll((array) ($supplier->contact_persons ?? [])) as $person) {
            $addresses[] = (string) ($person['email'] ?? '');
        }
        $known = $this->forAddresses((int) $organization->id, $addresses)
            ->filter(fn (SenderBankFingerprint $row): bool => $this->isKnown($row, $organization))
            ->pluck('fingerprint')
            ->all();

        return $known !== [] && ! in_array(self::fingerprint($iban), $known, true);
    }

    /** Ab dem 30. Ortstag nach dem ersten Auftreten, ein Wechsel nur mit Prüfvermerk. */
    public function isKnown(SenderBankFingerprint $row, Organization $organization): bool {
        if ($row->verified_at !== null) {
            return true;
        }
        if ($row->is_change) {
            return false;
        }

        return Tz::day($row->first_seen_at, $organization)->lte(Tz::today($organization)->subDays(self::KNOWN_AFTER_DAYS));
    }

    /** Telefonisch geprüft: die Verbindung gilt ab sofort als bekannt. */
    public function verify(Organization $organization, string $senderEmail, string $fingerprint, string $last4, User $actor): SenderBankFingerprint {
        $email = EmailHelper::normalize($senderEmail);
        $row = $this->forSender((int) $organization->id, $email)->firstWhere('fingerprint', $fingerprint)
            ?? new SenderBankFingerprint([
                'organization_id' => $organization->id,
                'sender_email' => $email,
                'sender_email_hash' => (string) BlindIndex::ofEmail($email),
                'fingerprint' => $fingerprint,
                'key_id' => self::keyId(),
                'iban_last4' => $last4,
                'is_change' => false,
                'first_seen_at' => now(),
            ]);
        $row->forceFill(['verified_user_id' => $actor->id, 'verified_at' => now()])->save();

        return $row;
    }

    /**
     * Abdrücke des Absenders mit dem gültigen Schlüssel.
     *
     * @return Collection<int, SenderBankFingerprint>
     */
    public function forSender(int $organizationId, string $email): Collection {
        return $this->forAddresses($organizationId, [$email]);
    }

    /**
     * @param  list<string>  $emails
     * @return Collection<int, SenderBankFingerprint>
     */
    private function forAddresses(int $organizationId, array $emails): Collection {
        $hashes = [];
        foreach ($emails as $email) {
            array_push($hashes, ...BlindIndex::emailCandidates($email));
        }
        $hashes = array_values(array_unique(array_filter($hashes)));
        if ($hashes === []) {
            return new Collection;
        }

        return SenderBankFingerprint::query()->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->whereIn('sender_email_hash', $hashes)
            ->where('key_id', self::keyId())
            ->get();
    }

    private function remember(SenderContext $sender, string $fingerprint, string $last4, bool $isChange): void {
        SenderBankFingerprint::query()->withoutGlobalScopes()->createOrFirst([
            'organization_id' => $sender->organizationId,
            'sender_email_hash' => (string) BlindIndex::ofEmail($sender->email),
            'fingerprint' => $fingerprint,
            'key_id' => self::keyId(),
        ], [
            'sender_email' => $sender->email,
            'iban_last4' => $last4,
            'is_change' => $isChange,
            'first_seen_at' => now(),
        ]);
    }

    // Ohne Zwischenspeicher: ein Worker soll nach einer Schlüsselrotation nicht mit dem alten Schlüssel weiterrechnen.
    private static function key(): string {
        $secret = (string) config('app.blind_index_key', '');
        if ($secret === '') {
            $secret = (string) config('app.key', '');
            if (str_starts_with($secret, 'base64:')) {
                $decoded = base64_decode(substr($secret, 7), true);
                $secret = $decoded === false ? $secret : $decoded;
            }
        }

        return CryptoHelper::hmac('sender-bank-fingerprint', $secret, binary: true);
    }
}
