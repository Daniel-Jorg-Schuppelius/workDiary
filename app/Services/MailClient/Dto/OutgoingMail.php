<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : OutgoingMail.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Dto;

use App\Enums\MailClient\MailPriority;

/**
 * Zu versendende Mail. `messageId` vergibt der Kern vor dem ersten Versuch —
 * sie macht einen unklaren Versand (`unknown`) im Gesendet-Ordner auffindbar.
 * `sourceRemoteId` nennt bei Antwort und Weiterleitung die Ausgangsnachricht
 * im selben Konto, falls der Anbieter einen eigenen Antwortweg hat.
 * Priorität und Lesebestätigung setzt nur die Person ausdrücklich (MVP-2090).
 */
final readonly class OutgoingMail {
    /**
     * @param  list<MailAddress>  $to
     * @param  list<MailAddress>  $cc
     * @param  list<MailAddress>  $bcc
     * @param  list<MailAddress>  $replyTo
     * @param  list<RemoteAttachment>  $attachments  mit Inhalt
     * @param  list<string>  $references
     */
    public function __construct(
        public MailAddress $from,
        public array $to,
        public string $subject,
        public string $messageId,
        public array $cc = [],
        public array $bcc = [],
        public array $replyTo = [],
        public ?string $textBody = null,
        public ?string $htmlBody = null,
        public array $attachments = [],
        public ?string $inReplyTo = null,
        public array $references = [],
        public ?string $sourceRemoteId = null,
        public MailPriority $priority = MailPriority::Normal,
        public bool $requestReadReceipt = false,
    ) {}
}
