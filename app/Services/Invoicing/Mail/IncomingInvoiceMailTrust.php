<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : IncomingInvoiceMailTrust.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Invoicing\Mail;

use App\Enums\Mail\{MailTrustLevel, MailTrustReason};
use App\Enums\User\Permission;
use App\Models\Invoicing\IncomingEInvoice;
use App\Models\Mail\{MailFileVerdict, MailTrustEvent};
use App\Models\Platform\{Organization, User};
use App\Services\Approval\SelfApproval;
use App\Services\Mail\Dto\MailTrustVerdict;
use App\Services\Mail\ParsedMessage;
use App\Services\Mail\Trust\{OrganizationMailDomains, SenderBankFingerprints};
use Carbon\CarbonInterface;
use CommonToolkit\Helper\Data\{BankHelper, CryptoHelper};
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Echtheitsurteil der Herkunfts-Mail an der Eingangsrechnung (Feature 214,
 * MVP-2096). Rot hält die Zahlung an, bis genau diese Fassung des Urteils und
 * diese IBAN freigegeben ist: von zwei berechtigten Personen oder allein, wenn
 * es keine zweite gibt (MVP-2098), oder durch die telefonische Prüfung der
 * Bankverbindung, wenn nur sie das Urteil rot macht (MVP-2099). Ein neues
 * Urteil oder eine andere IBAN sperrt wieder. Gelb ist ein Hinweis.
 */
final class IncomingInvoiceMailTrust {
    /** Spalten des Urteils samt Freigaben; ein Teil einer Sammel-PDF übernimmt sie vom Original. */
    public const array COLUMNS = [
        'mail_trust_level', 'mail_trust_reasons', 'mail_trust_checked_at',
        'mail_trust_released_at', 'mail_trust_released_user_id', 'mail_trust_release_hash',
        'mail_trust_first_released_user_id', 'mail_trust_first_released_at', 'mail_trust_first_release_hash',
    ];

    public const string RELEASED = 'released';

    /** Erste von zwei Freigaben; die Zahlung bleibt gesperrt (MVP-2098). */
    public const string FIRST_RELEASED = 'first_released';

    /** Dieselbe Person gibt ein zweites Mal frei. */
    public const string SAME_PERSON = 'same_person';

    public const string STALE = 'stale';

    public const string NOT_HELD = 'not_held';

    /** Die Bankverbindung ist nicht der einzige rote Grund oder fehlt (MVP-2099). */
    public const string NOT_VERIFIABLE = 'not_verifiable';

    /** Freigabe über die telefonisch geprüfte Bankverbindung (Journal `via`). */
    public const string VIA_IBAN_VERIFIED = 'iban_verified';

    /** Bankgründe, die ein Prüfvermerk erledigt; `iban_own_domain` gehört nicht dazu. */
    private const array VERIFIABLE_REASONS = [MailTrustReason::IbanChanged, MailTrustReason::IbanFirst];

    public function __construct(
        private readonly SelfApproval $selfApproval,
        private readonly SenderBankFingerprints $fingerprints,
    ) {}

    /**
     * Spaltenwerte für einen neuen Eingang. Die Stufe folgt mindestens aus den Gründen,
     * damit ein unbekannter Grund nie zu Grün wird.
     *
     * @return array<string, mixed>
     */
    public static function attributes(?MailTrustVerdict $verdict, ?CarbonInterface $checkedAt): array {
        if ($verdict === null) {
            return [];
        }
        $reasons = array_values(array_unique($verdict->reasons));

        return [
            'mail_trust_level' => MailTrustLevel::worst($verdict->level, MailTrustReason::levelOf($reasons)),
            'mail_trust_reasons' => $reasons,
            'mail_trust_checked_at' => $checkedAt ?? now(),
        ];
    }

    /** Fassung des Urteils (Stufe, Gründe, Prüfzeit); null ohne Urteil. */
    public static function version(IncomingEInvoice $invoice): ?string {
        if ($invoice->mail_trust_level === null) {
            return null;
        }
        $reasons = self::reasons($invoice);
        sort($reasons);

        // Die IBAN gehört dazu: Ändert sich der Zahlungsempfänger nach der Freigabe, gilt sie nicht mehr.
        return CryptoHelper::hash(implode('|', [
            $invoice->mail_trust_level->value,
            implode(',', $reasons),
            (string) $invoice->mail_trust_checked_at?->getTimestamp(),
            (string) BankHelper::normalizeIBAN((string) $invoice->creditor_iban),
        ]));
    }

    /** Rot und für diese Fassung nicht freigegeben: Vorschlag, Freigabe und Ausführung des Zahllaufs halten an. */
    public static function holds(IncomingEInvoice $invoice): bool {
        return $invoice->mail_trust_level === MailTrustLevel::Red
            && ! hash_equals((string) self::version($invoice), (string) $invoice->mail_trust_release_hash);
    }

    /** Person der ersten Freigabe der aktuellen Fassung; null ohne oder wenn die Fassung inzwischen gewechselt hat. */
    public static function firstReleaser(IncomingEInvoice $invoice): ?int {
        if ($invoice->mail_trust_first_released_user_id === null || ! self::holds($invoice)) {
            return null;
        }

        return hash_equals((string) self::version($invoice), (string) $invoice->mail_trust_first_release_hash)
            ? (int) $invoice->mail_trust_first_released_user_id
            : null;
    }

    /**
     * Hebt die telefonische Prüfung der Bankverbindung die Sperre? Nur wenn die
     * Rechnung eine IBAN und einen Absender hat und das Urteil ohne die
     * Bankgründe nicht mehr rot wäre. Eine fremde IBAN von der eigenen Domain
     * lässt sich nicht beim Absender prüfen.
     */
    public static function ibanVerifiable(IncomingEInvoice $invoice): bool {
        if (! self::holds($invoice) || SenderBankFingerprints::fingerprint((string) $invoice->creditor_iban) === null || trim((string) $invoice->sender_email) === '') {
            return false;
        }
        $reasons = self::reasons($invoice);
        $verifiable = array_map(static fn (MailTrustReason $reason): string => $reason->value, self::VERIFIABLE_REASONS);
        if (in_array(MailTrustReason::IbanOwnDomain->value, $reasons, true) || array_intersect($verifiable, $reasons) === []) {
            return false;
        }
        $rest = array_filter($reasons, static fn (string $key): bool => ! (MailTrustReason::tryFrom($key)?->concernsBankDetails() ?? false));

        return MailTrustReason::levelOf($rest) !== MailTrustLevel::Red;
    }

    /**
     * Freigabe eines roten Urteils für die Zahlung, gebunden an die Fassung, die die Person gesehen hat.
     * Gibt es eine zweite Person mit dem Recht, wird erst ihre Freigabe endgültig.
     *
     * @return self::RELEASED|self::FIRST_RELEASED|self::SAME_PERSON|self::STALE|self::NOT_HELD
     */
    public function release(IncomingEInvoice $invoice, User $actor, string $version, string $note): string {
        return DB::transaction(function () use ($invoice, $actor, $version, $note): string {
            $locked = self::locked($invoice);
            if (! $locked instanceof IncomingEInvoice || ! self::holds($locked)) {
                return self::NOT_HELD;
            }
            $current = (string) self::version($locked);
            if (! hash_equals($current, $version)) {
                return self::STALE;
            }

            $reasons = self::reasons($locked);
            $first = self::firstReleaser($locked);
            $sole = false;
            if ($first === null || $first === (int) $actor->id) {
                // Ohne zweite berechtigte Person bliebe die Rechnung sonst für immer gesperrt.
                $sole = $this->selfApproval->soleDecider($actor, Permission::FinancePaymentRelease);
                if (! $sole && $first !== null) {
                    return self::SAME_PERSON;
                }
                if (! $sole) {
                    $locked->forceFill([
                        'mail_trust_first_released_user_id' => $actor->id,
                        'mail_trust_first_released_at' => now(),
                        'mail_trust_first_release_hash' => $current,
                    ])->save();
                    $locked->audit('incoming_einvoice.mail_trust_first_released', ['reasons' => $reasons]);
                    self::journal($locked, MailTrustEvent::INVOICE_FIRST_RELEASED, ['reasons' => $reasons, 'note' => $note], $actor);
                    $invoice->setRawAttributes($locked->getAttributes())->syncOriginal();

                    return self::FIRST_RELEASED;
                }
            }

            $this->finalize($locked, $actor, $current);
            $locked->audit('incoming_einvoice.mail_trust_released', ['reasons' => $reasons, ...($sole ? ['sole_releaser' => true] : [])]);
            self::journal($locked, MailTrustEvent::INVOICE_RELEASED, [
                'reasons' => $reasons,
                'note' => $note,
                ...($first !== null && $first !== (int) $actor->id ? ['first_released_user_id' => $first] : []),
                ...($sole ? ['sole_releaser' => true] : []),
            ], $actor);
            $invoice->setRawAttributes($locked->getAttributes())->syncOriginal();

            return self::RELEASED;
        });
    }

    /**
     * Bankverbindung an der Rechnung telefonisch geprüft (MVP-2099), für Rechnungen
     * ohne Mail-Fall (E-Rechnung im Anhang): vermerkt sie beim Absender und hebt die
     * Sperre dieser Rechnung und der übrigen Rechnungen derselben Mail mit derselben IBAN.
     *
     * @return self::RELEASED|self::STALE|self::NOT_HELD|self::NOT_VERIFIABLE
     */
    public function verifyIban(IncomingEInvoice $invoice, User $actor, string $version): string {
        return DB::transaction(function () use ($invoice, $actor, $version): string {
            $locked = self::locked($invoice);
            if (! $locked instanceof IncomingEInvoice || ! self::holds($locked)) {
                return self::NOT_HELD;
            }
            if (! hash_equals((string) self::version($locked), $version)) {
                return self::STALE;
            }
            if (! self::ibanVerifiable($locked)) {
                return self::NOT_VERIFIABLE;
            }

            $iban = (string) BankHelper::normalizeIBAN((string) $locked->creditor_iban);
            $print = (string) SenderBankFingerprints::fingerprint($iban);
            $this->fingerprints->verify(Organization::query()->findOrFail($locked->organization_id), (string) $locked->sender_email, $print, substr($iban, -4), $actor);
            self::journal($locked, MailTrustEvent::IBAN_VERIFIED, ['iban_last4' => substr($iban, -4)], $actor);

            $this->releaseByVerifiedIban($locked, $print, $actor);
            foreach (self::invoicesOfMail((int) $locked->organization_id, (string) $locked->source_reference) as $sibling) {
                if ((int) $sibling->id !== (int) $locked->id) {
                    $this->releaseByVerifiedIban($sibling, $print, $actor);
                }
            }
            $invoice->setRawAttributes($locked->getAttributes())->syncOriginal();

            return self::RELEASED;
        });
    }

    /**
     * Sperre über eine telefonisch geprüfte Bankverbindung heben (MVP-2099): nur
     * für diese IBAN und nur, wenn das Urteil ohne Bankgründe nicht mehr rot wäre.
     * Die Prüfung ersetzt die zweite Person.
     */
    public function releaseByVerifiedIban(IncomingEInvoice $invoice, string $fingerprint, User $actor, ?int $inboxItemId = null): bool {
        return DB::transaction(function () use ($invoice, $fingerprint, $actor, $inboxItemId): bool {
            $locked = self::locked($invoice);
            if (! $locked instanceof IncomingEInvoice || ! self::ibanVerifiable($locked)
                || ! hash_equals((string) SenderBankFingerprints::fingerprint((string) $locked->creditor_iban), $fingerprint)) {
                return false;
            }

            $reasons = self::reasons($locked);
            $this->finalize($locked, $actor, (string) self::version($locked));
            $locked->audit('incoming_einvoice.mail_trust_released', ['reasons' => $reasons, 'via' => self::VIA_IBAN_VERIFIED]);
            self::journal($locked, MailTrustEvent::INVOICE_RELEASED, [
                'reasons' => $reasons,
                'via' => self::VIA_IBAN_VERIFIED,
                'iban_last4' => substr((string) BankHelper::normalizeIBAN((string) $locked->creditor_iban), -4),
            ], $actor, $inboxItemId);
            $invoice->setRawAttributes($locked->getAttributes())->syncOriginal();

            return true;
        });
    }

    /** Eingang hat das Urteil seiner Datei geerbt (MVP-2100): Audit und Journal, Verweis auf den Fall der Mail. */
    public function recordInherited(IncomingEInvoice $invoice, MailFileVerdict $verdict, User $actor): void {
        $reasons = array_values(array_filter((array) $verdict->reasons, 'is_string'));
        $invoice->audit('incoming_einvoice.mail_trust_inherited', ['level' => $verdict->level->value, 'reasons' => $reasons]);
        MailTrustEvent::log(null, MailTrustEvent::VERDICT_INHERITED, [
            'level' => $verdict->level->value,
            'reasons' => $reasons,
            'checked_at' => $verdict->checked_at->toIso8601String(),
        ], $actor, null, [
            'organization_id' => $invoice->organization_id,
            'incoming_einvoice_id' => $invoice->id,
            'integration_inbox_item_id' => $verdict->integration_inbox_item_id,
        ]);
    }

    /**
     * Rechnungen aus einer Mail, über die Message-ID in beiden Schreibweisen.
     *
     * @return Collection<int, IncomingEInvoice>
     */
    public static function invoicesOfMail(int $organizationId, string $messageId): Collection {
        $bare = ParsedMessage::bareMessageId($messageId);
        if ($bare === null) {
            return new Collection;
        }

        return IncomingEInvoice::query()->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->where('source', 'mail')
            ->whereIn('source_reference', [mb_substr($bare, 0, 191), mb_substr('<' . $bare . '>', 0, 191)])
            ->orderBy('id')
            ->get();
    }

    /** @return list<string> */
    private static function reasons(IncomingEInvoice $invoice): array {
        return array_values(array_filter((array) $invoice->mail_trust_reasons, 'is_string'));
    }

    private static function locked(IncomingEInvoice $invoice): ?IncomingEInvoice {
        $locked = IncomingEInvoice::query()->withoutGlobalScopes()->whereKey($invoice->getKey())->lockForUpdate()->first();

        return $locked instanceof IncomingEInvoice ? $locked : null;
    }

    private function finalize(IncomingEInvoice $locked, User $actor, string $version): void {
        $locked->forceFill([
            'mail_trust_released_at' => now(),
            'mail_trust_released_user_id' => $actor->id,
            'mail_trust_release_hash' => $version,
        ])->save();
    }

    /** @param array<string, mixed> $payload */
    private static function journal(IncomingEInvoice $invoice, string $event, array $payload, User $actor, ?int $inboxItemId = null): void {
        MailTrustEvent::log(null, $event, [
            ...$payload,
            'sender_domain' => OrganizationMailDomains::registrableOf((string) $invoice->sender_email, false),
        ], $actor, null, [
            'organization_id' => $invoice->organization_id,
            'incoming_einvoice_id' => $invoice->id,
            ...($inboxItemId !== null ? ['integration_inbox_item_id' => $inboxItemId] : []),
        ]);
    }
}
