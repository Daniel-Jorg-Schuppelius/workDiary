<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : RemoteMessageBody.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Dto;

/** Text einer Nachricht. HTML ist fremd und wird nie ungefiltert in eine Seite gesetzt. */
final readonly class RemoteMessageBody {
    /** @param  list<RemoteAttachment>  $attachments  ohne Inhalt */
    public function __construct(
        public ?string $text,
        public ?string $html,
        public array $attachments = [],
    ) {}
}
