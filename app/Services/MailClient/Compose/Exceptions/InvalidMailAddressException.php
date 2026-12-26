<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : InvalidMailAddressException.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Compose\Exceptions;

use RuntimeException;

/** Ein Empfängerfeld ist nicht verwendbar; `token` nennt den Eintrag, `controlCharacters` einen Injektionsversuch. */
final class InvalidMailAddressException extends RuntimeException {
    private function __construct(public readonly bool $controlCharacters, public readonly ?string $token) {
        parent::__construct($controlCharacters ? 'Recipient field contains control characters.' : 'Recipient address is invalid.');
    }

    public static function controlCharacters(): self {
        return new self(true, null);
    }

    public static function invalid(string $token): self {
        return new self(false, $token);
    }
}
