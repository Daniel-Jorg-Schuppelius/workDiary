<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailAutoReplyConflictException.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\AutoReply\Exceptions;

use App\Services\MailClient\AutoReply\MailAutoReplySetting;
use RuntimeException;

/**
 * Die Abwesenheit beim Anbieter hat sich seit dem Öffnen geändert, etwa durch
 * die Urlaubsautomatik oder Outlook (MVP-2089). Nichts wurde überschrieben;
 * `current` ist der neue Stand zum Anzeigen.
 */
final class MailAutoReplyConflictException extends RuntimeException {
    public function __construct(public readonly MailAutoReplySetting $current) {
        parent::__construct('Abwesenheit beim Anbieter inzwischen geändert.');
    }
}
