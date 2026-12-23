<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailActionResult.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Actions;

use App\Enums\MailClient\MailActionOutcome;

/**
 * Ergebnis an einer Nachricht. `errorCode` ist der Fehlercode des Anbieters,
 * die fehlende Fähigkeit bzw. die Ordnerrolle; `resync` heißt, erst ein
 * Abgleich des Kontos zeigt den Stand vollständig.
 */
final readonly class MailActionResult {
    public function __construct(
        public MailActionOutcome $outcome,
        public ?string $errorCode = null,
        public ?int $accountId = null,
        public bool $resync = false,
    ) {}
}
