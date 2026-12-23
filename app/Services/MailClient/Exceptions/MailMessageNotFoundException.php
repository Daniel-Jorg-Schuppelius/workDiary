<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailMessageNotFoundException.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Exceptions;

/** Nachricht oder Ordner gibt es beim Anbieter nicht mehr; der Aufrufer markiert den Cache, statt erneut zu versuchen. */
final class MailMessageNotFoundException extends MailProviderException {
    public function errorCode(): string {
        return 'not_found';
    }
}
