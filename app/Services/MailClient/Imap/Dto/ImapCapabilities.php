<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ImapCapabilities.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Imap\Dto;

/**
 * CAPABILITY eines IMAP-Servers, Namen in Großbuchstaben. IMAP4rev2
 * (RFC 9051) enthält MOVE, UIDPLUS und SPECIAL-USE, auch wenn der Server
 * sie nicht einzeln nennt.
 */
final readonly class ImapCapabilities {
    public const string MOVE = 'MOVE';
    public const string UIDPLUS = 'UIDPLUS';
    public const string SPECIAL_USE = 'SPECIAL-USE';
    public const string CONDSTORE = 'CONDSTORE';
    public const string LOGINDISABLED = 'LOGINDISABLED';

    private const array REV2_INCLUDES = [self::MOVE, self::UIDPLUS, self::SPECIAL_USE];

    /** @var list<string> */
    public array $names;

    /** @param list<mixed> $tokens */
    public function __construct(array $tokens) {
        $names = [];
        foreach ($tokens as $token) {
            if (is_string($token) && $token !== '') {
                $names[] = strtoupper($token);
            }
        }
        $this->names = array_values(array_unique($names));
    }

    public function has(string $name): bool {
        $name = strtoupper($name);

        return in_array($name, $this->names, true)
            || (in_array($name, self::REV2_INCLUDES, true) && in_array('IMAP4REV2', $this->names, true));
    }

    /** Verschieben ohne Datenverlust: MOVE oder COPY mit COPYUID und `UID EXPUNGE`. */
    public function canMoveSafely(): bool {
        return $this->has(self::MOVE) || $this->has(self::UIDPLUS);
    }
}
