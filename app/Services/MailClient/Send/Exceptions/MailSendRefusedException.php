<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailSendRefusedException.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Send\Exceptions;

use App\Services\MailClient\MailErrorText;
use RuntimeException;

/** Der Versand wird gar nicht erst beauftragt; den Code erklärt {@see MailErrorText::forSend()}. */
final class MailSendRefusedException extends RuntimeException {
    public function __construct(public readonly string $errorCode) {
        parent::__construct('Mail dispatch refused: ' . $errorCode);
    }
}
