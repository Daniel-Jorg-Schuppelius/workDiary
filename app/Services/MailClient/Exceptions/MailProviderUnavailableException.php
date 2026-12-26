<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailProviderUnavailableException.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Exceptions;

/** Anbieter nicht erreichbar, Zeitüberschreitung, 5xx, Verbindungsabbruch — oder Plugin für die Organisation abgeschaltet. */
final class MailProviderUnavailableException extends MailProviderException {
    public function errorCode(): string {
        return 'unavailable';
    }
}
