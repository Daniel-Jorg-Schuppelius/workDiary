<?php
/*
 * Created on   : Thu Nov 12 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailFileReader.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Attachments\Mail;

use App\Enums\Attachments\{MailFileFailure, MailFileFormat};
use App\Exceptions\MailFileUnreadableException;
use App\Models\Attachments\Attachment;
use App\Services\Attachments\FileAttacher;
use App\Services\Attachments\Mail\Dto\{MailFileMessage, MailFilePart};
use CommonToolkit\Entities\Mail\{Attachment as ToolkitAttachment, Message as ToolkitMessage, Recipient};
use CommonToolkit\Exceptions\Parsers\{DocumentLimitExceededException, MalformedDocumentException};
use CommonToolkit\Helper\Data\{DataUrlHelper, StringHelper};
use CommonToolkit\Helper\FileSystem\File;
use CommonToolkit\Parsers\{CompoundFileReader, EmlMessageParser, OutlookMessageParser};
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Mail-Leser für abgelegte `.eml`- und `.msg`-Dateien (Feature 204,
 * MVP-1652) mit einem Ergebnis für beide Formate ({@see MailFileMessage}).
 *
 * Beide Formate lesen die Parser des common-toolkits in dieselbe `Message`
 * (`.eml`: `EmlMessageParser`, `.msg`: `OutlookMessageParser`), ohne
 * Dateinamen: die Meldungen des Toolkits landen im Fehlerprotokoll. Hier
 * bleiben die Abbildung auf {@see MailFileMessage}, die Grenzen aus der
 * Konfiguration und die Ansicht.
 *
 * Zwei Stufen:
 * - {@see precheck()} — billig und linear, beim Hochladen: Typ am Inhalt wurde
 *   schon geprüft; hier Größe, beim `.eml` Aufbau und Mail-Kopfzeile
 *   (`EmlMessageParser::assertStructure()`), beim `.msg` die
 *   Compound-File-Kennung. Dekodiert wird beim Hochladen nichts.
 * - {@see read()} — vollständig, nur im Hintergrund
 *   ({@see \App\Jobs\Attachments\ReadMailAttachmentJob}) und im Dokument-Textjob.
 */
final class MailFileReader {
    /** Längster gelesener Text je Mail (Zeichen); der Rest ist für Ansicht und Suche entbehrlich. */
    public const int MAX_TEXT_CHARS = 500_000;

    /** Größter HTML-Teil für die abgeschottete Originaldarstellung. */
    private const int MAX_FRAME_HTML_BYTES = 2 * 1024 * 1024;

    /** Tags im HTML-Teil: der HTML5-Parser wird bei tiefer Verschachtelung quadratisch. */
    private const int MAX_FRAME_HTML_TAGS = 50_000;

    /** Größtes eingebettetes Bild (cid:), das als data:-URI in die HTML-Ansicht geht. */
    private const int MAX_INLINE_IMAGE_BYTES = 2 * 1024 * 1024;

    /** Alle eingebetteten Bilder einer HTML-Ansicht zusammen. */
    private const int MAX_INLINE_IMAGES_TOTAL_BYTES = 10 * 1024 * 1024;

    /** Elemente, die in der Originaldarstellung nichts zu suchen haben (Weiterleitung, Nachladen, Skript). */
    private const string FRAME_REMOVED_ELEMENTS = 'meta, link, base, script, noscript, iframe, frame, frameset, object, embed, applet';

    /**
     * Grenzen des Lesers: Dateigröße höchstens `mail_files.max_kb` und nie mehr
     * als die Grenze für Anhänge ({@see FileAttacher::maxKb()}); Anzahl und
     * Gesamtgröße der Anhänge über alle Ebenen; Tiefe eingebetteter Mails.
     *
     * @return array{bytes: int, attachments: int, attachment_bytes: int, depth: int}
     */
    public static function limits(): array {
        $bytes = max(1, min(FileAttacher::maxKb(), (int) config('mail_files.max_kb', 25600))) * 1024;

        return [
            'bytes' => $bytes,
            'attachments' => max(0, (int) config('mail_files.max_attachments', 100)),
            'attachment_bytes' => max(0, min($bytes, (int) config('mail_files.max_attachment_kb', 25600) * 1024)),
            'depth' => max(0, (int) config('mail_files.max_depth', 2)),
        ];
    }

    /**
     * Billige Prüfung beim Hochladen — linear, ohne Dekodieren: Größe, beim
     * `.eml` Aufbau und Mail-Kopfzeile, beim `.msg` die Compound-File-Kennung.
     * Den Typ am Inhalt prüft der Aufrufer.
     *
     * @throws MailFileUnreadableException
     */
    public function precheck(string $bytes, MailFileFormat $format): void {
        $limits = self::limits();
        if (strlen($bytes) > $limits['bytes']) {
            throw new MailFileUnreadableException(MailFileFailure::TooLarge);
        }
        if ($bytes === '') {
            throw new MailFileUnreadableException(MailFileFailure::Malformed);
        }

        if ($format === MailFileFormat::Msg) {
            if (! CompoundFileReader::isCompoundFile($bytes)) {
                throw new MailFileUnreadableException(MailFileFailure::Malformed);
            }

            return;
        }

        try {
            EmlMessageParser::assertStructure($bytes, $limits['bytes'], $limits['attachments'], $limits['depth']);
        } catch (DocumentLimitExceededException $e) {
            throw new MailFileUnreadableException(self::limitFailure($e), $e);
        } catch (MalformedDocumentException $e) {
            throw new MailFileUnreadableException(MailFileFailure::Malformed, $e);
        }
    }

    /**
     * Liest eine Mail-Datei vollständig — nur im Hintergrund aufrufen.
     *
     * @throws MailFileUnreadableException
     */
    public function read(string $bytes, MailFileFormat $format): MailFileMessage {
        $limits = self::limits();
        if (strlen($bytes) > $limits['bytes']) {
            throw new MailFileUnreadableException(MailFileFailure::TooLarge);
        }
        if ($bytes === '') {
            throw new MailFileUnreadableException(MailFileFailure::Malformed);
        }

        try {
            // Ohne Dokumentnamen: das Toolkit protokolliert Fehler sonst mit dem Dateinamen.
            return $this->fromToolkit(match ($format) {
                MailFileFormat::Eml => EmlMessageParser::fromString($bytes, $limits['bytes'], $limits['attachments'], $limits['attachment_bytes'], $limits['depth']),
                MailFileFormat::Msg => OutlookMessageParser::fromString($bytes, $limits['bytes'], $limits['attachments'], $limits['attachment_bytes'], $limits['depth']),
            }, $format);
        } catch (DocumentLimitExceededException $e) {
            throw new MailFileUnreadableException(self::limitFailure($e), $e);
        } catch (Throwable $e) {
            // Beschädigt, keine Mail oder ein Fehler im Parser: für die Person dasselbe.
            throw new MailFileUnreadableException(MailFileFailure::Malformed, $e);
        }
    }

    /**
     * Liest eine Datei im lokalen Dateisystem (Dokument-Textjob).
     *
     * @throws MailFileUnreadableException
     */
    public function readFile(string $path, MailFileFormat $format): MailFileMessage {
        if (! File::isFile($path)) {
            throw new MailFileUnreadableException(MailFileFailure::Missing);
        }
        if (File::size($path) > self::limits()['bytes']) {
            throw new MailFileUnreadableException(MailFileFailure::TooLarge);
        }

        return $this->read(File::read($path), $format);
    }

    /**
     * Liest einen gespeicherten Anhang vollständig (mit HTML und Anhangsinhalten).
     *
     * @throws MailFileUnreadableException Kein Mail-Anhang, Datei fehlt oder nicht lesbar
     */
    public function readAttachment(Attachment $attachment): MailFileMessage {
        $format = $attachment->mailFormat() ?? throw new MailFileUnreadableException(MailFileFailure::Malformed);
        $disk = Storage::disk((string) $attachment->disk);
        if (! $disk->exists((string) $attachment->path)) {
            throw new MailFileUnreadableException(MailFileFailure::Missing);
        }
        // Größe vor dem Laden prüfen: ein später gesenktes Limit soll nichts mehr in den Speicher holen.
        if ((int) $disk->size((string) $attachment->path) > self::limits()['bytes']) {
            throw new MailFileUnreadableException(MailFileFailure::TooLarge);
        }

        return $this->read((string) $disk->get((string) $attachment->path), $format);
    }

    /**
     * Suchtext einer Mail: Betreff, Absender, Empfänger, Text und die Namen der
     * Anhänge, eingebettete Mails eingeschlossen; höchstens {@see MAX_TEXT_CHARS}.
     */
    public function searchText(MailFileMessage $message): string {
        $lines = [
            $message->subject,
            MailFileMessage::addressLine($message->from),
            MailFileMessage::addressList([...$message->to, ...$message->cc]),
            $message->text,
        ];
        foreach ($message->attachments as $part) {
            $lines[] = $part->message !== null ? $this->searchText($part->message) : $part->name;
        }
        $text = trim(implode("\n", array_filter($lines, static fn (string $line): bool => trim($line) !== '')));

        return mb_substr($text, 0, self::MAX_TEXT_CHARS);
    }

    /**
     * Original-HTML für den abgeschotteten Rahmen, bereinigt über den
     * HTML5-Parser von PHP (Dom\HTMLDocument, wie ein Browser): `meta`
     * (Weiterleitung, auch mit `>` im Attribut oder Zeichenreferenz), `link`,
     * `base`, Skripte, `noscript`, eingebettete Rahmen und Objekte sowie alle
     * Kommentare fallen weg. Eingebettete Bilder (`cid:`) werden data:-URIs,
     * sofern sie als PNG/JPEG/GIF/WebP erkannt werden und klein genug sind.
     * Fremdbilder, Formulare und Skripte sperren zusätzlich CSP und `sandbox`.
     *
     * Zu großes oder zu verschachteltes HTML → null (keine Originaldarstellung).
     */
    public function frameHtml(MailFileMessage $message): ?string {
        $html = (string) $message->html;
        if ($html === '' || strlen($html) > self::MAX_FRAME_HTML_BYTES || substr_count($html, '<') > self::MAX_FRAME_HTML_TAGS) {
            return null;
        }

        try {
            $document = \Dom\HTMLDocument::createFromString($html, LIBXML_NOERROR, 'UTF-8');
            foreach ($document->querySelectorAll(self::FRAME_REMOVED_ELEMENTS) as $element) {
                $element->remove();
            }
            $comments = (new \Dom\XPath($document))->query('//comment()');
            foreach ($comments as $comment) {
                $comment->parentNode?->removeChild($comment);
            }
            $clean = $document->saveHtml();
        } catch (Throwable) {
            return null;
        }

        $images = [];
        $budget = self::MAX_INLINE_IMAGES_TOTAL_BYTES;
        foreach ($message->attachments as $part) {
            if ($part->contentId === null || $part->isMessage() || ! str_starts_with($part->mime, 'image/') || ! $part->isPreviewable()) {
                continue;
            }
            $size = strlen($part->content);
            if ($size === 0 || $size > self::MAX_INLINE_IMAGE_BYTES || $size > $budget) {
                continue;
            }
            $dataUrl = DataUrlHelper::encode($part->content, $part->mime);
            if ($dataUrl !== false) {
                $images[strtolower($part->contentId)] = $dataUrl;
                $budget -= $size;
            }
        }

        return (string) preg_replace_callback(
            '/\bcid:([^\s"\'<>()&]+)/i',
            static fn (array $m): string => $images[strtolower(rawurldecode($m[1]))] ?? $m[0],
            $clean,
        );
    }

    private function fromToolkit(ToolkitMessage $message, MailFileFormat $format): MailFileMessage {
        $html = $message->getHtmlBody();
        [$text, $fromHtml, $truncated] = self::bodyText((string) $message->getTextBody(), $html);
        $recipients = static fn (array $list): array => array_values(array_map(
            static fn (Recipient $r): array => ['name' => $r->getName(), 'address' => $r->getAddress()],
            $list,
        ));
        $from = $message->getFrom();

        return new MailFileMessage(
            format: $format,
            subject: trim($message->getSubject()),
            from: $from !== null ? ['name' => $from->getName(), 'address' => $from->getAddress()] : null,
            to: $recipients($message->getTo()),
            cc: $recipients($message->getCc()),
            bcc: $recipients($message->getBcc()),
            timestamp: $message->getDate()?->getTimestamp(),
            messageId: self::normalizeContentId($message->getMessageId()),
            text: $text,
            textFromHtml: $fromHtml,
            textTruncated: $truncated,
            hasHtml: $html !== null && trim($html) !== '',
            hasRtf: $message->hasRtfBody(),
            attachments: array_map(fn (ToolkitAttachment $a): MailFilePart => $this->toolkitPart($a, $format), $message->getAttachments()),
            html: $html,
        );
    }

    private function toolkitPart(ToolkitAttachment $attachment, MailFileFormat $format): MailFilePart {
        $nested = $attachment->getMessage();
        if ($nested !== null) {
            $inner = $this->fromToolkit($nested, $format);
            $name = trim($attachment->getFilename()) !== '' ? $attachment->getFilename() : ($inner->subject !== '' ? $inner->subject . '.' . $format->value : 'mail.' . $format->value);

            return new MailFilePart(
                name: FileAttacher::displayName($name, 'mail.' . $format->value),
                mime: $format->canonicalMime(),
                size: $attachment->getSize(),
                message: $inner,
            );
        }

        return self::filePart($attachment->getFilename(), $attachment->getContent(), (string) $attachment->getMimeType(), $attachment->isInline(), self::normalizeContentId($attachment->getContentId()));
    }

    /** Datei-Anhang: bereinigter Name, Typ am Inhalt, Positivliste der Anhänge (sonst Download nur als `.bin`). */
    private static function filePart(string $filename, string $content, string $claimedMime, bool $inline, ?string $contentId): MailFilePart {
        $name = FileAttacher::displayName($filename);

        return new MailFilePart(
            name: $name,
            mime: self::detectedMime($content, $claimedMime),
            size: strlen($content),
            inline: $inline,
            contentId: $contentId,
            content: $content,
            safe: FileAttacher::contentRejection($content, $name) === null,
        );
    }

    /** Grund zu einer überschrittenen Grenze des Toolkits; die Dateigröße prüft der Leser vorher selbst. */
    private static function limitFailure(DocumentLimitExceededException $e): MailFileFailure {
        return match ($e->getKind()) {
            DocumentLimitExceededException::KIND_ENTRIES => MailFileFailure::TooManyAttachments,
            DocumentLimitExceededException::KIND_DEPTH => MailFileFailure::TooDeep,
            DocumentLimitExceededException::KIND_STRUCTURE => MailFileFailure::TooComplex,
            default => MailFileFailure::AttachmentsTooLarge,
        };
    }

    /**
     * Text der Ansicht: Klartext-Körper, sonst Text aus dem HTML; gekürzt auf
     * {@see MAX_TEXT_CHARS}.
     *
     * @return array{0: string, 1: bool, 2: bool} Text, aus HTML, gekürzt
     */
    private static function bodyText(string $text, ?string $html): array {
        $fromHtml = false;
        if (trim($text) === '' && $html !== null && trim($html) !== '') {
            $text = StringHelper::htmlToText($html);
            $fromHtml = true;
        }
        $text = mb_scrub(str_replace(["\r\n", "\r"], "\n", $text), 'UTF-8');
        $truncated = mb_strlen($text) > self::MAX_TEXT_CHARS;

        return [$truncated ? mb_substr($text, 0, self::MAX_TEXT_CHARS) : trim($text, "\n"), $fromHtml, $truncated];
    }

    /** Am Inhalt erkannter Typ; ohne Erkennung die Angabe des Absenders, sonst octet-stream. */
    private static function detectedMime(string $content, string $claimed): string {
        $detected = $content !== '' ? File::mimeTypeFromContent($content) : false;
        $mime = $detected !== false && $detected !== '' ? $detected : trim(explode(';', $claimed, 2)[0]);

        return strtolower($mime !== '' ? $mime : 'application/octet-stream');
    }

    private static function normalizeContentId(?string $value): ?string {
        $value = trim((string) $value, " \t<>");

        return $value === '' ? null : mb_scrub($value, 'UTF-8');
    }
}
