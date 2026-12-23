<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SendResult.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Dto;

use App\Enums\MailClient\MailSendOutcome;

/**
 * Ergebnis von `send()`:
 *
 * - `Accepted`: Graph (202) bzw. SMTP (250 nach DATA) hat die Mail angenommen.
 *   Das ist keine Zustellbestätigung.
 * - `Rejected`: sicher nicht angenommen (5xx, Empfänger abgewiesen, Anmeldung
 *   vor der Übergabe gescheitert). Kein automatischer neuer Versuch.
 * - `Unknown`: Ausgang offen (Zeitüberschreitung oder Abbruch nach der
 *   Übergabe). Nie automatisch erneut senden — Klärfall über `internetMessageId`.
 *
 * `errorCode` ohne Geheimnisse und Inhalt; `providerMessageId` ist die
 * Kennung beim Anbieter, wenn er eine nennt. `sentMime` ist die tatsächlich
 * übergebene Mail, wenn der Anbieter die Gesendet-Kopie nicht selbst ablegt
 * (SMTP): genau sie gehört in den Gesendet-Ordner.
 */
final readonly class SendResult {
    public function __construct(
        public MailSendOutcome $outcome,
        public ?string $internetMessageId = null,
        public ?string $providerMessageId = null,
        public ?string $errorCode = null,
        public ?string $sentMime = null,
    ) {}
}
