<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : InvitationOutcome.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Invitations\Dto;

use App\Models\Calendar\Event;
use App\Models\MailClient\MailDispatch;

/**
 * Ergebnis einer Antwort oder Absage. `sendError` ist ein Code für
 * {@see \App\Services\MailClient\MailErrorText::forSend()}; `notice` ein
 * Hinweis unter `mailclient_invitations.notice.<code>`.
 */
final readonly class InvitationOutcome {
    public function __construct(
        public ?Event $event = null,
        public ?MailDispatch $dispatch = null,
        public ?string $sendError = null,
        public ?string $notice = null,
    ) {}
}
