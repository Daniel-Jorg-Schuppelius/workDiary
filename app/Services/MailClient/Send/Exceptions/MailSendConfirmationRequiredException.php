<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailSendConfirmationRequiredException.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Send\Exceptions;

use App\Services\MailClient\Team\Dto\MailSendCheck;
use RuntimeException;

/** Seit dem Öffnen hat sich im Team etwas getan; gesendet wird erst nach ausdrücklicher Bestätigung genau dieser Lage. */
final class MailSendConfirmationRequiredException extends RuntimeException {
    public function __construct(public readonly MailSendCheck $check) {
        parent::__construct('Mail dispatch needs confirmation of team conflicts.');
    }
}
