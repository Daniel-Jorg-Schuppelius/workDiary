<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ImapTransfer.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Imap\Dto;

/**
 * Ergebnis von `UID COPY`/`UID MOVE`: UID im Ziel aus COPYUID (RFC 4315),
 * null ohne Angabe; `sourceExpunged`, wenn der Server die Quelle als
 * entfernt gemeldet hat (EXPUNGE/VANISHED).
 */
final readonly class ImapTransfer {
    public function __construct(
        public ?int $targetUid,
        public bool $sourceExpunged = false,
    ) {}
}
