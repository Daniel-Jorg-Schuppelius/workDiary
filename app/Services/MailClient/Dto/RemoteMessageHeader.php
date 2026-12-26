<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : RemoteMessageHeader.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Dto;

use Carbon\CarbonImmutable;

/**
 * Kopf und Merker einer Nachricht, immer vollständig (keine Differenz).
 *
 * - `remoteId`: Kennung im Ordner (Graph: unveränderliche ID mit
 *   `Prefer: IdType="ImmutableId"`, IMAP: UID). Eindeutig je Ordner.
 * - `stableKey`: übersteht das Verschieben. Graph liefert die unveränderliche
 *   ID; bleibt er null, bildet der Kern ihn aus der Message-ID bzw. ohne sie
 *   aus Datum, Absender, Betreff und Größe ({@see \App\Services\MailClient\MailSyncService}).
 * - `threadKey`: Gesprächskennung des Anbieters (Graph `conversationId`);
 *   null = der Kern leitet sie aus References/In-Reply-To ab.
 * - Message-IDs mit oder ohne spitze Klammern; der Kern normalisiert.
 * - `snippet`: kurze Textvorschau, wird verschlüsselt gespeichert.
 * - `categories`: Kategorienamen beim Anbieter, vollständig (MVP-2088); null =
 *   der Anbieter führt keine oder hat sie nicht mitgeliefert, nichts ändern.
 */
final readonly class RemoteMessageHeader {
    /**
     * @param  list<string>  $references
     * @param  list<MailAddress>  $to
     * @param  list<MailAddress>  $cc
     * @param  list<MailAddress>  $bcc
     * @param  list<MailAddress>  $replyTo
     * @param  list<string>|null  $categories
     */
    public function __construct(
        public string $remoteId,
        public ?string $stableKey = null,
        public ?string $internetMessageId = null,
        public ?string $inReplyTo = null,
        public array $references = [],
        public ?string $threadKey = null,
        public ?string $subject = null,
        public ?MailAddress $from = null,
        public array $to = [],
        public array $cc = [],
        public array $bcc = [],
        public array $replyTo = [],
        public ?CarbonImmutable $sentAt = null,
        public ?CarbonImmutable $receivedAt = null,
        public ?string $snippet = null,
        public bool $isRead = false,
        public bool $isFlagged = false,
        public bool $hasAttachments = false,
        public ?int $sizeBytes = null,
        public ?array $categories = null,
    ) {}
}
