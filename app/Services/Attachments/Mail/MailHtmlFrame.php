<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailHtmlFrame.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Attachments\Mail;

use CommonToolkit\Helper\Data\DataUrlHelper;
use Throwable;

/**
 * Fremdes Mail-HTML für den abgeschotteten Rahmen (`<iframe sandbox="">` mit
 * {@see \App\Http\Controllers\Attachments\MailAttachmentController::FRAME_CSP}):
 * abgelegte Mail-Dateien (Feature 204) und der Mailclient (Feature 209).
 *
 * Bereinigt über den HTML5-Parser von PHP (Dom\HTMLDocument, wie ein Browser):
 * `meta` (Weiterleitung, auch mit `>` im Attribut oder Zeichenreferenz), `link`,
 * `base`, Skripte, `noscript`, eingebettete Rahmen und Objekte sowie alle
 * Kommentare fallen weg. Eingebettete Bilder (`cid:`) werden data:-URIs, wenn
 * der Aufrufer sie liefert und sie als PNG/JPEG/GIF/WebP klein genug sind.
 * Fremdbilder, Formulare und Skripte sperren zusätzlich CSP und `sandbox`.
 */
final class MailHtmlFrame {
    /** Größter HTML-Teil, der dargestellt wird. */
    public const int MAX_HTML_BYTES = 2 * 1024 * 1024;

    /** Tags im HTML-Teil: der HTML5-Parser wird bei tiefer Verschachtelung quadratisch. */
    public const int MAX_HTML_TAGS = 50_000;

    /** Größtes eingebettetes Bild. */
    public const int MAX_INLINE_IMAGE_BYTES = 2 * 1024 * 1024;

    /** Alle eingebetteten Bilder einer Darstellung zusammen. */
    public const int MAX_INLINE_IMAGES_TOTAL_BYTES = 10 * 1024 * 1024;

    /** Nachgefragte Bilder je Darstellung; im Mailclient ist jede Nachfrage ein Abruf beim Anbieter. */
    public const int MAX_INLINE_IMAGES = 30;

    /** Am Inhalt erkannte Typen, die als data:-URI eingesetzt werden (nie SVG). */
    public const array INLINE_IMAGE_MIMES = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];

    /** Elemente, die in der Darstellung nichts zu suchen haben (Weiterleitung, Nachladen, Skript). */
    private const string REMOVED_ELEMENTS = 'meta, link, base, script, noscript, iframe, frame, frameset, object, embed, applet';

    private const string CID_PATTERN = '/\bcid:([^\s"\'<>()&]+)/i';

    /** Billige Vorprüfung ohne Parser: nicht leer, nicht zu groß, nicht zu verschachtelt. */
    public static function fits(string $html): bool {
        return $html !== '' && strlen($html) <= self::MAX_HTML_BYTES && substr_count($html, '<') <= self::MAX_HTML_TAGS;
    }

    /**
     * Bereinigtes HTML; null, wenn es nicht {@see fits()} oder der Parser scheitert.
     *
     * `$inlineImage` wird nur für Content-IDs gerufen, auf die das bereinigte
     * HTML verweist, in Reihenfolge des Auftretens, bis Anzahl oder Gesamtgröße
     * erschöpft sind. Die Content-ID kommt kleingeschrieben und ohne `<>`;
     * `$maxBytes` ist die noch erlaubte Größe dieses Bildes.
     *
     * @param  callable(string, int): (array{mime: string, content: string}|null)  $inlineImage
     */
    public static function render(string $html, callable $inlineImage): ?string {
        if (! self::fits($html)) {
            return null;
        }

        try {
            $document = \Dom\HTMLDocument::createFromString($html, LIBXML_NOERROR, 'UTF-8');
            foreach ($document->querySelectorAll(self::REMOVED_ELEMENTS) as $element) {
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
        if (preg_match_all(self::CID_PATTERN, $clean, $matches) > 0) {
            $budget = self::MAX_INLINE_IMAGES_TOTAL_BYTES;
            $contentIds = array_slice(array_values(array_unique(array_map(self::normalize(...), $matches[1]))), 0, self::MAX_INLINE_IMAGES);
            foreach ($contentIds as $contentId) {
                $limit = min(self::MAX_INLINE_IMAGE_BYTES, $budget);
                if ($limit <= 0) {
                    break;
                }
                $image = $inlineImage($contentId, $limit);
                $size = strlen($image['content'] ?? '');
                if ($image === null || $size === 0 || $size > $limit || ! in_array(strtolower($image['mime']), self::INLINE_IMAGE_MIMES, true)) {
                    continue;
                }
                $dataUrl = DataUrlHelper::encode($image['content'], strtolower($image['mime']));
                if ($dataUrl !== false) {
                    $images[$contentId] = $dataUrl;
                    $budget -= $size;
                }
            }
        }

        return (string) preg_replace_callback(
            self::CID_PATTERN,
            static fn (array $m): string => $images[self::normalize($m[1])] ?? $m[0],
            $clean,
        );
    }

    private static function normalize(string $contentId): string {
        return strtolower(rawurldecode($contentId));
    }
}
