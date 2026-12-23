<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailSendCheck.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Team\Dto;

use CommonToolkit\Helper\Data\CryptoHelper;

/**
 * Ergebnis der Prüfung unmittelbar vor dem Senden (MVP-2043).
 *
 * `$allowed` falsch: die Person darf jetzt nicht senden (Recht entzogen,
 * Nachricht nicht mehr lesbar) — keine Bestätigung hilft. Sonst verlangen
 * Konflikte eine ausdrückliche Bestätigung: Die Oberfläche zeigt
 * {@see MailSendConflict::text()} und sendet {@see fingerprint()} als
 * `handling_ack` zurück. Kommt bis dahin etwas Neues hinzu, ändert sich der
 * Fingerabdruck und die Bestätigung gilt nicht mehr.
 */
final readonly class MailSendCheck {
    /** Formularfeld der Bestätigung. */
    public const string ACK_FIELD = 'handling_ack';

    /** @param  list<MailSendConflict>  $conflicts */
    public function __construct(
        public bool $allowed,
        public array $conflicts = [],
    ) {}

    public function requiresConfirmation(): bool {
        return $this->allowed && $this->conflicts !== [];
    }

    public function fingerprint(): string {
        return (string) CryptoHelper::hash(implode('|', array_map(static fn (MailSendConflict $c): string => $c->signature(), $this->conflicts)));
    }

    /** Darf der Versand jetzt beginnen? `$acknowledged` ist der zurückgesendete Fingerabdruck. */
    public function mayProceed(?string $acknowledged): bool {
        if (! $this->allowed) {
            return false;
        }

        return $this->conflicts === [] || ($acknowledged !== null && hash_equals($this->fingerprint(), $acknowledged));
    }
}
