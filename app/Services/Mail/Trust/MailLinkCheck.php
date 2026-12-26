<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailLinkCheck.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Mail\Trust;

use CommonToolkit\Exceptions\Parsers\DocumentLimitExceededException;
use CommonToolkit\Helper\Data\DomainHelper;
use CommonToolkit\Parsers\HTMLDocumentParser;
use Throwable;

/**
 * Link, dessen sichtbarer Text eine andere Domain nennt als sein Ziel
 * (Feature 214, MVP-2059). Geprüft wird nur der HTML-Teil; Klartext zeigt
 * kein verdecktes Ziel.
 */
final class MailLinkCheck {
    private const int MAX_HTML_BYTES = 1_048_576;

    private const int MAX_LINKS = 500;

    private const string HOST = '((?:[\p{L}\p{N}](?:[\p{L}\p{N}-]{0,61}[\p{L}\p{N}])?\.)+\p{L}{2,63})';

    /** Dateiendungen, die im Linktext wie eine Domain aussehen (`rechnung.pdf`). */
    private const array FILE_SUFFIXES = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'odt', 'ods', 'jpg', 'jpeg', 'png', 'gif', 'txt', 'csv', 'xml', 'htm', 'html', 'php', 'asp', 'aspx', 'jsp'];

    public function mismatches(?string $html): bool {
        if ($html === null || $html === '') {
            return false;
        }
        // Auffüllen darf die Prüfung nicht abschalten: der Anfang wird immer gelesen.
        $html = mb_strcut($html, 0, self::MAX_HTML_BYTES, 'UTF-8');
        try {
            $anchors = HTMLDocumentParser::querySelectorAll($html, 'a');
        } catch (DocumentLimitExceededException) {
            // So verschachtelt schreibt kein Mailprogramm: nicht prüfbar gilt als auffällig.
            return true;
        } catch (Throwable) {
            return false;
        }

        foreach (array_slice($anchors, 0, self::MAX_LINKS) as $anchor) {
            $href = $anchor->getAttribute('href');
            $target = is_string($href) ? self::registrable((string) parse_url(trim($href), PHP_URL_HOST)) : null;
            if ($target === null || ! preg_match('~^\s*https?://~i', (string) $href)) {
                continue;
            }
            $shown = self::shownDomain($anchor->getText());
            if ($shown !== null && $shown !== $target) {
                return true;
            }
        }

        return false;
    }

    /**
     * Domain, die der Linktext nennt: mit Schema oder `www.` irgendwo im Text,
     * sonst nur, wenn der ganze Text eine Adresse ist.
     */
    private static function shownDomain(string $text): ?string {
        $text = trim($text);
        if (preg_match('~(?:https?://|\bwww\.)' . self::HOST . '~iu', $text, $match) === 1) {
            return self::registrable($match[1]);
        }
        if (preg_match('~^' . self::HOST . '(?:[:/?#]\S*)?$~iu', $text, $match) !== 1) {
            return null;
        }
        $suffix = strtolower((string) substr((string) strrchr($match[1], '.'), 1));

        return in_array($suffix, self::FILE_SUFFIXES, true) ? null : self::registrable($match[1]);
    }

    private static function registrable(string $host): ?string {
        $host = trim($host, " \t\n\r\0\x0B.[]");
        if ($host === '') {
            return null;
        }

        return DomainHelper::registrableDomain($host);
    }
}
