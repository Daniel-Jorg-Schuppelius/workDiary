<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PlainTextParagraphs.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\UI\RichText;

use CommonToolkit\Helper\Data\StringHelper;

/**
 * Reiner Text als HTML im Schema von `<x-rich-text-editor>` (Phase 208):
 * Leerzeile = neuer Absatz, Zeilenende = Umbruch, alles maskiert. Bereinigt
 * wird formatierter Text über `HTMLSanitizerPolicy::richText()` des Toolkits;
 * die Richtung Text → HTML hat das Toolkit nicht.
 */
final class PlainTextParagraphs {
    public static function toHtml(?string $text): string {
        $text = trim(StringHelper::normalizeLineEndings($text, "\n"));
        if ($text === '') {
            return '';
        }
        $paragraphs = [];
        foreach (preg_split('/\n[ \t]*\n+/', $text) ?: [] as $paragraph) {
            $lines = array_map(static fn (string $line): string => htmlspecialchars($line, ENT_QUOTES | ENT_HTML5 | ENT_SUBSTITUTE, 'UTF-8'), StringHelper::lines($paragraph));
            $paragraphs[] = '<p>' . implode('<br>', $lines) . '</p>';
        }

        return implode('', $paragraphs);
    }
}
