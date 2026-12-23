<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ImapMessageReader.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Imap;

use App\Services\MailClient\Dto\{MailAddress, RemoteAttachment, RemoteMessageBody, RemoteMessageHeader};
use App\Services\MailClient\Imap\Dto\{ImapBodyPart, ImapMessageSummary};
use Carbon\CarbonImmutable;
use CommonToolkit\Entities\Mail\{Address, Message, Recipient};
use CommonToolkit\Exceptions\Parsers\{DocumentLimitExceededException, MalformedDocumentException};
use CommonToolkit\Helper\FileSystem\File;
use CommonToolkit\Parsers\EmlMessageParser;
use InvalidArgumentException;

/**
 * Dekodiert, was der Server liefert, mit dem `EmlMessageParser` des
 * common-toolkit (RFC 2047/2231, Zeichensätze, Transferkodierung), so wie der
 * Mail-Eingang ({@see \App\Services\Attachments\Mail\MailFileReader}). Ein
 * einzelner Teil wird als kleine Nachricht gelesen: Kopf aus den Angaben der
 * BODYSTRUCTURE (Typ, Parameter, Kodierung, Disposition) und der Inhalt aus
 * `BODY.PEEK[<teil>]`. So genügt ein FETCH je Nachricht, und kein
 * Dekodierer entsteht doppelt.
 */
final class ImapMessageReader {
    private const string PART_HEAD = "Subject: part\r\n";
    private const int HEADER_BYTES = 1024 * 1024;

    public function header(ImapMessageSummary $summary): RemoteMessageHeader {
        $raw = (string) $summary->headers;
        $message = self::parse(rtrim($raw, "\r\n") . "\r\n\r\n", self::HEADER_BYTES);
        $date = $message?->getDate();
        $sentAt = $date !== null ? CarbonImmutable::instance($date) : null;
        $from = $message?->getFrom();

        return new RemoteMessageHeader(
            remoteId: (string) $summary->uid,
            internetMessageId: $message?->getMessageId(),
            inReplyTo: $message?->getInReplyTo(),
            references: $message?->getReferences() ?? [],
            subject: $message?->getSubject(),
            from: $from !== null && $from->getAddress() !== '' ? self::address($from) : null,
            to: self::addresses($message?->getTo() ?? []),
            cc: self::addresses($message?->getCc() ?? []),
            bcc: self::addresses($message?->getBcc() ?? []),
            replyTo: self::replyTo($raw),
            sentAt: $sentAt,
            receivedAt: $summary->internalDate ?? $sentAt,
            isRead: $summary->hasFlag('\\Seen'),
            isFlagged: $summary->hasFlag('\\Flagged'),
            hasAttachments: $summary->structure?->hasAttachments() ?? false,
            sizeBytes: $summary->size,
        );
    }

    /** @param array<string, string> $contents Abschnitt → Rohinhalt aus `BODY.PEEK` */
    public function body(ImapBodyPart $structure, array $contents, int $maxBytes): RemoteMessageBody {
        $layout = $structure->layout();
        $text = [];
        foreach ($layout['text'] as $part) {
            $decoded = self::parse(self::partHead($part, false) . "\r\n" . ($contents[$part->contentSection()] ?? ''), $maxBytes)?->getTextBody();
            if ($decoded !== null && $decoded !== '') {
                $text[] = $decoded;
            }
        }
        $html = [];
        foreach ($layout['html'] as $part) {
            $decoded = self::parse(self::partHead($part, false) . "\r\n" . ($contents[$part->contentSection()] ?? ''), $maxBytes)?->getHtmlBody();
            if ($decoded !== null && $decoded !== '') {
                $html[] = $decoded;
            }
        }

        return new RemoteMessageBody(
            $text !== [] ? implode("\n\n", $text) : null,
            $html !== [] ? implode("\n", $html) : null,
            array_map($this->attachment(...), $layout['attachments']),
        );
    }

    /** Angaben eines Anhangs ohne Inhalt; `remoteId` ist der Abschnitt (`2`, `1.3`). */
    public function attachment(ImapBodyPart $part): RemoteAttachment {
        $file = self::parse(self::partHead($part, true) . "\r\n", self::HEADER_BYTES)?->getAttachments()[0] ?? null;
        $filename = trim((string) $file?->getFilename());
        if ($filename === '') {
            $extension = $part->type === 'message' ? 'eml' : File::extensionForMimeType($part->mimeType());
            $filename = ($part->type === 'message' ? 'message' : 'attachment') . ($extension !== null ? '.' . $extension : '');
        }

        return new RemoteAttachment(
            $filename,
            $part->section,
            $part->mimeType(),
            $part->decodedSize(),
            $part->contentId,
            $part->disposition === 'inline',
        );
    }

    /** Dekodierter Inhalt eines Anhangs; eingebettete Nachrichten bleiben roh (`.eml`). */
    public function attachmentContent(ImapBodyPart $part, string $raw, int $maxBytes): string {
        $file = self::parse(self::partHead($part, true) . "\r\n" . $raw, $maxBytes)?->getAttachments()[0] ?? null;

        return $file !== null ? $file->getContent() : $raw;
    }

    /** Datum aus dem Kopf einer fertigen Nachricht (für APPEND); null ohne gültiges Date. */
    public function mimeDate(string $mime): ?CarbonImmutable {
        $end = strpos($mime, "\r\n\r\n");
        $date = self::parse(substr($mime, 0, $end === false ? min(strlen($mime), self::HEADER_BYTES) : $end) . "\r\n\r\n", self::HEADER_BYTES)?->getDate();

        return $date !== null ? CarbonImmutable::instance($date) : null;
    }

    /** Message-ID aus einem Kopfblock, ohne spitze Klammern. */
    public function messageId(string $headers): ?string {
        $id = self::parse(rtrim($headers, "\r\n") . "\r\n\r\n", self::HEADER_BYTES)?->getMessageId();

        return $id !== null ? trim($id, " \t<>") : null;
    }

    /**
     * Kopf eines einzelnen Teils aus der BODYSTRUCTURE. Anhänge tragen immer
     * `attachment`; eingebettete Nachrichten werden als Datei gelesen, damit
     * der Parser sie nicht zerlegt.
     */
    private static function partHead(ImapBodyPart $part, bool $asAttachment): string {
        $type = $asAttachment && $part->type === 'message' ? 'application/octet-stream' : $part->mimeType();
        $head = self::PART_HEAD . 'Content-Type: ' . $type . self::parameters($part->parameters) . "\r\n";
        if ($part->encoding !== null && preg_match('/^[a-z0-9-]+$/', $part->encoding) === 1) {
            $head .= 'Content-Transfer-Encoding: ' . $part->encoding . "\r\n";
        }
        if ($asAttachment) {
            $head .= 'Content-Disposition: attachment' . self::parameters($part->dispositionParameters) . "\r\n";
        }

        return $head;
    }

    /** @param array<string, string> $parameters */
    private static function parameters(array $parameters): string {
        $out = '';
        foreach ($parameters as $name => $value) {
            if (preg_match('/^[a-z0-9*_.-]+$/', $name) !== 1) {
                continue;
            }
            $value = str_replace(["\r", "\n"], '', $value);
            // Erweiterte Werte (RFC 2231, `name*`) sind Token, keine Quoted Strings.
            $token = str_ends_with($name, '*') && preg_match('/^[^\s";\\\\]+$/', $value) === 1;
            $out .= '; ' . $name . '=' . ($token ? $value : '"' . addcslashes($value, '"\\') . '"');
        }

        return $out;
    }

    /**
     * Reply-To kennt die Entity des Parsers nicht: als To-Zeile lesen.
     *
     * @return list<MailAddress>
     */
    private static function replyTo(string $raw): array {
        $unfolded = (string) preg_replace('/\r?\n[ \t]+/', ' ', $raw);
        if (preg_match('/^reply-to:[ \t]*(.*)$/mi', $unfolded, $match) !== 1 || trim($match[1]) === '') {
            return [];
        }

        return self::addresses(self::parse('To: ' . trim($match[1]) . "\r\n\r\n", self::HEADER_BYTES)?->getTo() ?? []);
    }

    private static function parse(string $blob, int $maxBytes): ?Message {
        $limit = max($maxBytes, self::HEADER_BYTES) + self::HEADER_BYTES;
        try {
            return EmlMessageParser::fromString($blob, $limit, EmlMessageParser::DEFAULT_MAX_ATTACHMENTS, $limit);
        } catch (MalformedDocumentException|DocumentLimitExceededException|InvalidArgumentException) {
            return null;
        }
    }

    private static function address(Address|Recipient $address): MailAddress {
        $name = trim($address->getName());

        return new MailAddress($address->getAddress(), $name !== '' ? $name : null);
    }

    /**
     * @param list<Recipient> $recipients
     * @return list<MailAddress>
     */
    private static function addresses(array $recipients): array {
        $addresses = [];
        foreach ($recipients as $recipient) {
            if ($recipient->getAddress() !== '') {
                $addresses[] = self::address($recipient);
            }
        }

        return $addresses;
    }
}
