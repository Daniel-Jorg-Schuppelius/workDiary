<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ImapMessageSummary.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Imap\Dto;

use Carbon\CarbonImmutable;

/**
 * Eine Nachricht aus `UID FETCH`: Merker immer, Kopfzeilen (Rohblock),
 * INTERNALDATE, Größe und Struktur nur, wenn angefordert.
 */
final readonly class ImapMessageSummary {
    /** @param list<string> $flags */
    public function __construct(
        public int $uid,
        public array $flags = [],
        public ?CarbonImmutable $internalDate = null,
        public ?int $size = null,
        public ?string $headers = null,
        public ?ImapBodyPart $structure = null,
        public ?int $modseq = null,
    ) {}

    public function hasFlag(string $flag): bool {
        foreach ($this->flags as $candidate) {
            if (strcasecmp($candidate, $flag) === 0) {
                return true;
            }
        }

        return false;
    }
}
