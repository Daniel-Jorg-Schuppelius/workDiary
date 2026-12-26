<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MoveResult.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Dto;

/**
 * Ergebnis von `move()`: Kennung der Nachricht im Zielordner. Erst wenn die
 * Zielkopie bestätigt ist, darf der Adapter die Quelle entfernen; kann er das
 * nicht sicher, wirft er {@see \App\Services\MailClient\Exceptions\MailCapabilityMissingException}.
 * `remoteId` null: verschoben, aber die Kennung im Ziel ist unbekannt (IMAP
 * MOVE ohne COPYUID); erst der nächste Abgleich des Ziels nennt sie.
 */
final readonly class MoveResult {
    public function __construct(
        public ?string $remoteId,
        public ?string $stableKey = null,
    ) {}
}
