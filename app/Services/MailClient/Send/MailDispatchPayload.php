<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailDispatchPayload.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Send;

use App\Enums\MailClient\{MailDraftMode, MailPriority};
use App\Services\MailClient\Dto\{MailAddress, OutgoingMail, RemoteAttachment};
use CommonToolkit\Exceptions\Parsers\DocumentLimitExceededException;
use CommonToolkit\Helper\Data\HTML\{HTMLSanitizer, HTMLSanitizerPolicy};

/**
 * Inhalt eines Versandauftrags (MVP-2041), beim Beauftragen aus dem Entwurf
 * eingefroren und verschlüsselt in `mail_dispatches.payload`. Spätere
 * Änderungen am Entwurf ändern den Auftrag nicht. Anhänge sind nur
 * Verweise: hochgeladene Dateien des Entwurfs oder Anhänge der
 * Ausgangsnachricht beim Anbieter; der Inhalt wird erst beim Senden geholt.
 * Formatierter Text (MVP-2090) liegt als Fragment vor und wird unmittelbar
 * vor der Übergabe noch einmal bereinigt; der Textteil geht immer mit.
 *
 * @phpstan-type Attachment array{kind: string, filename: string, mime: string|null, size: int|null, path?: string, source_attachment_id?: int}
 */
final readonly class MailDispatchPayload {
    public const string KIND_UPLOAD = 'upload';

    public const string KIND_SOURCE = 'source';

    private const int VERSION = 1;

    /**
     * @param  list<MailAddress>  $to
     * @param  list<MailAddress>  $cc
     * @param  list<MailAddress>  $bcc
     * @param  list<string>  $references  ohne spitze Klammern
     * @param  list<Attachment>  $attachments
     * @param  array{message_id: int, stable_key: string}|null  $source  Ausgangsnachricht; der stabile Schlüssel überdauert ein Verschieben
     */
    public function __construct(
        public MailDraftMode $mode,
        public int $draftVersion,
        public MailAddress $from,
        public array $to,
        public array $cc,
        public array $bcc,
        public string $subject,
        public string $text,
        public ?string $inReplyTo = null,
        public array $references = [],
        public ?array $source = null,
        public array $attachments = [],
        public ?string $snapshot = null,
        public ?string $acknowledged = null,
        public ?string $html = null,
        public MailPriority $priority = MailPriority::Normal,
        public bool $readReceipt = false,
    ) {}

    public function isReply(): bool {
        return $this->mode === MailDraftMode::Reply || $this->mode === MailDraftMode::ReplyAll;
    }

    /**
     * @param  list<RemoteAttachment>  $attachments  mit Inhalt
     * @param  string  $messageId  ohne spitze Klammern
     */
    public function toOutgoingMail(string $messageId, array $attachments = [], ?string $sourceRemoteId = null): OutgoingMail {
        return new OutgoingMail(
            from: $this->from,
            to: $this->to,
            subject: $this->subject,
            messageId: $messageId,
            cc: $this->cc,
            bcc: $this->bcc,
            textBody: $this->text,
            htmlBody: self::document($this->html),
            attachments: $attachments,
            inReplyTo: $this->isReply() ? $this->inReplyTo : null,
            references: $this->isReply() ? $this->references : [],
            sourceRemoteId: $sourceRemoteId,
            priority: $this->priority,
            requestReadReceipt: $this->readReceipt,
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array {
        $addresses = static fn (array $list): array => array_map(static fn (MailAddress $a): array => $a->toArray(), $list);

        return [
            'v' => self::VERSION,
            'mode' => $this->mode->value,
            'draft_version' => $this->draftVersion,
            'from' => $this->from->toArray(),
            'to' => $addresses($this->to),
            'cc' => $addresses($this->cc),
            'bcc' => $addresses($this->bcc),
            'subject' => $this->subject,
            'text' => $this->text,
            'in_reply_to' => $this->inReplyTo,
            'references' => $this->references,
            'source' => $this->source,
            'attachments' => $this->attachments,
            'snapshot' => $this->snapshot,
            'ack' => $this->acknowledged,
            'html' => $this->html,
            'priority' => $this->priority->value,
            'read_receipt' => $this->readReceipt,
        ];
    }

    /** @param  array<string, mixed>|null  $data */
    public static function fromArray(?array $data): ?self {
        if (! is_array($data) || ($data['v'] ?? null) !== self::VERSION || ! is_array($data['from'] ?? null)) {
            return null;
        }
        $mode = MailDraftMode::tryFrom((string) ($data['mode'] ?? ''));
        $from = self::address($data['from']);
        if ($mode === null || $from === null) {
            return null;
        }
        $source = is_array($data['source'] ?? null) && isset($data['source']['message_id'], $data['source']['stable_key'])
            ? ['message_id' => (int) $data['source']['message_id'], 'stable_key' => (string) $data['source']['stable_key']]
            : null;

        return new self(
            mode: $mode,
            draftVersion: (int) ($data['draft_version'] ?? 0),
            from: $from,
            to: self::addresses($data['to'] ?? null),
            cc: self::addresses($data['cc'] ?? null),
            bcc: self::addresses($data['bcc'] ?? null),
            subject: (string) ($data['subject'] ?? ''),
            text: (string) ($data['text'] ?? ''),
            inReplyTo: is_string($data['in_reply_to'] ?? null) ? $data['in_reply_to'] : null,
            references: array_values(array_filter((array) ($data['references'] ?? []), 'is_string')),
            source: $source,
            attachments: self::attachments($data['attachments'] ?? null),
            snapshot: is_string($data['snapshot'] ?? null) ? $data['snapshot'] : null,
            acknowledged: is_string($data['ack'] ?? null) ? $data['ack'] : null,
            html: is_string($data['html'] ?? null) && $data['html'] !== '' ? $data['html'] : null,
            priority: MailPriority::tryFrom((string) ($data['priority'] ?? '')) ?? MailPriority::Normal,
            readReceipt: ($data['read_receipt'] ?? false) === true,
        );
    }

    /**
     * Vollständiges Dokument aus dem bereinigten Fragment; Leerzeilen bleiben
     * in jedem Mailprogramm sichtbar. Zu groß (langes Zitat): nur der Textteil.
     */
    private static function document(?string $fragment): ?string {
        try {
            $clean = $fragment !== null ? (new HTMLSanitizer(HTMLSanitizerPolicy::richText()))->clean($fragment) : '';
        } catch (DocumentLimitExceededException) {
            return null;
        }
        if ($clean === '') {
            return null;
        }

        return '<!DOCTYPE html><html><head><meta charset="utf-8"></head><body>' . str_replace('<p></p>', '<p><br></p>', $clean) . '</body></html>';
    }

    private static function address(mixed $entry): ?MailAddress {
        if (! is_array($entry) || ! is_string($entry['address'] ?? null) || $entry['address'] === '') {
            return null;
        }

        return new MailAddress($entry['address'], is_string($entry['name'] ?? null) ? $entry['name'] : null);
    }

    /** @return list<MailAddress> */
    private static function addresses(mixed $list): array {
        return array_values(array_filter(array_map(self::address(...), is_array($list) ? $list : [])));
    }

    /** @return list<Attachment> */
    private static function attachments(mixed $list): array {
        $result = [];
        foreach (is_array($list) ? $list : [] as $entry) {
            if (! is_array($entry) || ! in_array($entry['kind'] ?? null, [self::KIND_UPLOAD, self::KIND_SOURCE], true)) {
                continue;
            }
            $attachment = [
                'kind' => (string) $entry['kind'],
                'filename' => (string) ($entry['filename'] ?? ''),
                'mime' => is_string($entry['mime'] ?? null) ? $entry['mime'] : null,
                'size' => isset($entry['size']) ? (int) $entry['size'] : null,
            ];
            if (is_string($entry['path'] ?? null)) {
                $attachment['path'] = $entry['path'];
            }
            if (isset($entry['source_attachment_id'])) {
                $attachment['source_attachment_id'] = (int) $entry['source_attachment_id'];
            }
            $result[] = $attachment;
        }

        return $result;
    }
}
