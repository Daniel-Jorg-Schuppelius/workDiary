<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailAuthException.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Exceptions;

/** Anmeldung abgelehnt, Token abgelaufen und nicht erneuerbar oder Einwilligung widerrufen (401/403, IMAP NO LOGIN). */
final class MailAuthException extends MailProviderException {
    public function errorCode(): string {
        return 'auth';
    }
}
