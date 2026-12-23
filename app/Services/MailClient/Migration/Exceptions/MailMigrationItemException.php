<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailMigrationItemException.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Migration\Exceptions;

use RuntimeException;

/** Ein einzelner Eintrag ist nicht übernehmbar; der Code steht in `mailclient_migration.error.*`. */
final class MailMigrationItemException extends RuntimeException {
    public function __construct(public readonly string $errorCode) {
        parent::__construct('Migration entry rejected: ' . $errorCode);
    }
}
