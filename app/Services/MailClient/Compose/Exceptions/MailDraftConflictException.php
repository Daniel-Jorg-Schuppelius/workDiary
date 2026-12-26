<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailDraftConflictException.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Compose\Exceptions;

use RuntimeException;

/** Der Entwurf wurde inzwischen anderswo gespeichert (zweiter Tab); `currentVersion` ist der gespeicherte Stand. */
final class MailDraftConflictException extends RuntimeException {
    public function __construct(public readonly int $currentVersion) {
        parent::__construct('Mail draft was saved elsewhere in the meantime.');
    }
}
