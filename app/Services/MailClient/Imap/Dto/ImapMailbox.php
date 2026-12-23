<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ImapMailbox.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Imap\Dto;

/**
 * Eine Zeile aus LIST: Name im Rohformat des Servers (modifiziertes UTF-7),
 * Trennzeichen (null = flache Hierarchie) und Attribute wie `\Noselect` oder
 * `\Sent` (RFC 6154).
 */
final readonly class ImapMailbox {
    /** @param list<string> $attributes */
    public function __construct(
        public string $name,
        public ?string $delimiter,
        public array $attributes = [],
    ) {}

    public function hasAttribute(string $attribute): bool {
        foreach ($this->attributes as $candidate) {
            if (strcasecmp($candidate, $attribute) === 0) {
                return true;
            }
        }

        return false;
    }
}
