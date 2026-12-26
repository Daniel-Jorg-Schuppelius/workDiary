<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailSyncReport.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Dto;

use App\Enums\MailClient\MailSyncOutcome;

/** Ergebnis von {@see \App\Services\MailClient\MailSyncService::syncAccount()} für Job, Befehl und Abrufstand. */
final readonly class MailSyncReport {
    public function __construct(
        public MailSyncOutcome $outcome,
        public int $folders = 0,
        public int $pages = 0,
        public int $upserted = 0,
        public int $removed = 0,
        public ?string $errorCode = null,
    ) {}
}
