<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MsgraphCalendarPartSource.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Plugins\Msgraph\MailClient\Invitations;

use App\Models\MailClient\{MailAccount, MailMessage};
use App\Plugins\Msgraph\Api\MsgraphInvitationMimeClient;
use App\Plugins\Msgraph\MsgraphPlugin;
use App\Services\MailClient\Contracts\MailCalendarPartSource;
use CommonToolkit\Exceptions\Parsers\{DocumentLimitExceededException, MalformedDocumentException};
use CommonToolkit\Parsers\EmlMessageParser;

/**
 * Kalenderteil einer Graph-Einladung (MVP-2085): nur für `eventMessage`-Typen
 * wird das MIME geholt; andere Nachrichten kosten eine kleine Typabfrage.
 */
final class MsgraphCalendarPartSource implements MailCalendarPartSource {
    /** Einladungen tragen selten große Anhänge; darüber bleibt der Kalenderteil ungelesen. */
    private const int MAX_MIME_BYTES = 5242880;

    private const int MAX_ATTACHMENTS = 50;

    private const int MAX_DEPTH = 3;

    public function key(): string {
        return MsgraphPlugin::ID;
    }

    public function calendarParts(MailAccount $account, MailMessage $message, int $maxBytes): array {
        $client = new MsgraphInvitationMimeClient($account);
        $id = (string) $message->remote_id;
        if ($id === '' || ! $client->isMeetingMessage($id)) {
            return [];
        }
        try {
            $parsed = EmlMessageParser::fromString($client->mime($id, self::MAX_MIME_BYTES), self::MAX_MIME_BYTES, self::MAX_ATTACHMENTS, self::MAX_MIME_BYTES, self::MAX_DEPTH);
        } catch (DocumentLimitExceededException|MalformedDocumentException) {
            return [];
        }
        $parts = [];
        foreach ($parsed->getAttachments() as $attachment) {
            $mime = mb_strtolower((string) $attachment->getMimeType());
            if ((str_starts_with($mime, 'text/calendar') || str_starts_with($mime, 'application/ics')) && $attachment->getSize() <= $maxBytes) {
                $parts[] = $attachment->getContent();
            }
        }

        return $parts;
    }
}
