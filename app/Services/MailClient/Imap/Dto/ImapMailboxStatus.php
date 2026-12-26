<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ImapMailboxStatus.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Imap\Dto;

/**
 * Antwort auf SELECT bzw. EXAMINE. `highestModseq` nur mit CONDSTORE;
 * `permanentFlags` null, wenn der Server keine nennt.
 */
final readonly class ImapMailboxStatus {
    /** @param list<string>|null $permanentFlags */
    public function __construct(
        public ?int $uidValidity,
        public ?int $uidNext,
        public ?int $highestModseq = null,
        public ?array $permanentFlags = null,
    ) {}

    /** Kann der Server den Merker dauerhaft speichern? Ohne Angabe gilt ja (RFC 3501 7.1). */
    public function storesFlag(string $flag): bool {
        if ($this->permanentFlags === null) {
            return true;
        }
        foreach ($this->permanentFlags as $candidate) {
            if (strcasecmp($candidate, $flag) === 0 || $candidate === '\\*') {
                return true;
            }
        }

        return false;
    }
}
