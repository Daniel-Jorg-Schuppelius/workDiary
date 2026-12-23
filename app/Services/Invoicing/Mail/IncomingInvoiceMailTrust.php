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
use App\Models\Invoicing\IncomingEInvoice;
use App\Models\Mail\MailTrustEvent;
use App\Models\Platform\User;
use App\Services\Mail\Dto\MailTrustVerdict;
use App\Services\Mail\Trust\OrganizationMailDomains;
use Carbon\CarbonInterface;
use CommonToolkit\Helper\Data\{BankHelper, CryptoHelper};
use Illuminate\Support\Facades\DB;

/**
 * Echtheitsurteil der Herkunfts-Mail an der Eingangsrechnung (Feature 214,
 * MVP-2096). Rot hält die Zahlung an, bis jemand mit Zahlungsfreigabe genau
 * diese Fassung des Urteils und diese IBAN freigibt; ein neues Urteil oder eine
 * andere IBAN sperrt wieder. Gelb ist
 * ein Hinweis. Eingänge ohne geprüfte Mail tragen kein Urteil.
 */
final class IncomingInvoiceMailTrust {
    /** Spalten des Urteils samt Freigabe; ein Teil einer Sammel-PDF übernimmt sie vom Original. */
    public const array COLUMNS = [
        'mail_trust_level', 'mail_trust_reasons', 'mail_trust_checked_at',
        'mail_trust_released_at', 'mail_trust_released_user_id', 'mail_trust_release_hash',
    ];

    public const string RELEASED = 'released';

    public const string STALE = 'stale';

    public const string NOT_HELD = 'not_held';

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
        $reasons = array_values(array_filter((array) $invoice->mail_trust_reasons, 'is_string'));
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

    /**
     * Freigabe eines roten Urteils für die Zahlung, gebunden an die Fassung, die die Person gesehen hat.
     *
     * @return self::RELEASED|self::STALE|self::NOT_HELD
     */
    public function release(IncomingEInvoice $invoice, User $actor, string $version, string $note): string {
        return DB::transaction(function () use ($invoice, $actor, $version, $note): string {
            $locked = IncomingEInvoice::query()->withoutGlobalScopes()->whereKey($invoice->getKey())->lockForUpdate()->first();
            if (! $locked instanceof IncomingEInvoice || ! self::holds($locked)) {
                return self::NOT_HELD;
            }
            $current = (string) self::version($locked);
            if (! hash_equals($current, $version)) {
                return self::STALE;
            }

            $reasons = array_values(array_filter((array) $locked->mail_trust_reasons, 'is_string'));
            $locked->forceFill([
                'mail_trust_released_at' => now(),
                'mail_trust_released_user_id' => $actor->id,
                'mail_trust_release_hash' => $current,
            ])->save();
            $locked->audit('incoming_einvoice.mail_trust_released', ['reasons' => $reasons]);
            MailTrustEvent::log(null, MailTrustEvent::INVOICE_RELEASED, [
                'reasons' => $reasons,
                'sender_domain' => OrganizationMailDomains::registrableOf((string) $locked->sender_email, false),
                'note' => $note,
            ], $actor, null, ['organization_id' => $locked->organization_id, 'incoming_einvoice_id' => $locked->id]);
            $invoice->setRawAttributes($locked->getAttributes())->syncOriginal();

            return self::RELEASED;
        });
    }
}
