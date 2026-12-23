<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : AddressBookConflictException.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Contacts\AddressBook\Exceptions;

use RuntimeException;

/**
 * Konkurrierende Änderung: der Kontakt hat seit dem Öffnen einen neuen Stand
 * oder ist schon freigegeben. Der Aufrufer zeigt den Stand neu an, statt zu
 * überschreiben.
 */
final class AddressBookConflictException extends RuntimeException {
    public function __construct(public readonly int $currentVersion) {
        parent::__construct('Address book contact changed concurrently.');
    }
}
