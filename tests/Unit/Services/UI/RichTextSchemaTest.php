<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : RichTextSchemaTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Unit\Services\UI;

use App\Services\UI\RichText\PlainTextParagraphs;
use CommonToolkit\Exceptions\Parsers\DocumentLimitExceededException;
use CommonToolkit\Helper\Data\HTML\{HTMLSanitizer, HTMLSanitizerPolicy};
use CommonToolkit\Helper\Data\StringHelper;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Abnahme MVP-2090 mit den Toolkit-Bausteinen (MVP-2094): Was der Editor
 * schickt, bleibt im festen Schema — Absätze, Fett, Kursiv, Unterstrichen,
 * Listen und Links auf https bzw. mailto. Skripte, Ereignis-Attribute, Stile
 * und Bilder von außen verschwinden; der Textteil entsteht aus dem bereinigten HTML.
 */
final class RichTextSchemaTest extends TestCase {
    private function clean(?string $html): string {
        return (new HTMLSanitizer(HTMLSanitizerPolicy::richText()))->clean($html);
    }

    private function text(string $html): string {
        return StringHelper::htmlToText($this->clean($html), linkTargets: true, blankLineBetweenParagraphs: true);
    }

    public function test_scripts_event_handlers_styles_and_foreign_images_are_removed(): void {
        $html = '<p onclick="alert(1)" style="color:red" class="x">Hallo <b>Welt</b><img src="https://tracker.example.test/p.gif" onerror="alert(2)"></p>'
            . '<script>alert(3)</script><style>p{display:none}</style><iframe src="https://example.test"></iframe>'
            . '<svg><a href="javascript:alert(4)">svg</a></svg><form action="https://example.test"><input name="x"></form>';

        $clean = $this->clean($html);

        $this->assertSame('<p>Hallo <strong>Welt</strong></p>', $clean);
        foreach (['script', 'onclick', 'onerror', 'style', 'img', 'iframe', 'svg', 'form', 'input', 'tracker', 'alert', 'class='] as $forbidden) {
            $this->assertStringNotContainsStringIgnoringCase($forbidden, $clean);
        }
    }

    public function test_formatting_lists_and_allowed_links_survive(): void {
        $clean = $this->clean('<p><em>kursiv</em> <i>auch</i> <u>unter</u> <strong>fett</strong></p>'
            . '<ul><li>eins</li><li>zwei<ol><li>a</li></ol></li></ul>'
            . '<p><a href="https://example.test/a?b=1&amp;c=2" target="_blank" onclick="x()">Link</a> <a href="mailto:info@example.test">Mail</a></p>');

        $this->assertStringContainsString('<em>kursiv</em> <em>auch</em> <u>unter</u> <strong>fett</strong>', $clean);
        $this->assertStringContainsString('<ul><li><p>eins</p></li><li><p>zwei</p><ol><li><p>a</p></li></ol></li></ul>', $clean);
        $this->assertStringContainsString('<a href="https://example.test/a?b=1&amp;c=2">Link</a>', $clean);
        $this->assertStringContainsString('<a href="mailto:info@example.test">Mail</a>', $clean);
        $this->assertStringNotContainsString('target', $clean);
    }

    /** @return iterable<string, array{string}> */
    public static function forbiddenLinks(): iterable {
        yield 'javascript' => ['javascript:alert(1)'];
        yield 'javascript versteckt' => ["java\tscript:alert(1)"];
        yield 'data' => ['data:text/html;base64,PHNjcmlwdD4='];
        yield 'http ohne tls' => ['http://example.test/'];
        yield 'relativ' => ['/intern'];
        yield 'protokollrelativ' => ['//example.test/'];
        yield 'leeres mailto' => ['mailto:'];
        yield 'mailto ohne Adresse' => ['mailto:?subject=Hallo'];
    }

    #[DataProvider('forbiddenLinks')]
    public function test_forbidden_link_targets_keep_only_their_text(string $href): void {
        $clean = $this->clean('<p>vor <a href="' . htmlspecialchars($href) . '">Text</a> nach</p>');

        $this->assertSame('<p>vor Text nach</p>', $clean);
        $this->assertFalse(HTMLSanitizer::allowsHref($href));
    }

    public function test_loose_text_and_headings_become_paragraphs(): void {
        $this->assertSame('<p>lose</p><p>Titel</p><p>Zeile<br>zwei</p>', $this->clean('lose<h1>Titel</h1><div>Zeile<br>zwei</div>'));
    }

    public function test_nothing_left_means_empty(): void {
        $this->assertSame('', $this->clean('<p> </p><img src="https://example.test/a.png"><script>x</script>'));
        $this->assertSame('', $this->clean('<p>&nbsp;</p><p>&nbsp;&nbsp;</p>'));
        $this->assertSame('', $this->clean(null));
    }

    public function test_text_part_keeps_lists_and_link_targets(): void {
        $text = $this->text('<p>Intro</p><ul><li>a</li><li>b</li></ul><p>Siehe <a href="https://example.test/x">Seite</a> oder <a href="mailto:info@example.test">Mail</a></p>');

        $this->assertStringContainsString("Intro\n\n- a\n- b", $text);
        $this->assertStringContainsString('Seite (https://example.test/x)', $text);
        $this->assertStringContainsString('Mail (info@example.test)', $text);
        $this->assertStringNotContainsString('<', $text);
    }

    public function test_text_part_separates_paragraphs_but_not_lines_in_list_items(): void {
        $text = $this->text('<p>Erster<br>Absatz</p><p>Zweiter</p><ul><li><p>Punkt</p><p>Folgezeile</p></li><li><p>zwei</p></li></ul>'
            . '<p>Ziel <a href="https://example.test/z">https://example.test/z</a></p>');

        // Nach einer Liste folgt der Absatz ohne Leerzeile — wie vor der Umstellung.
        $this->assertSame("Erster\nAbsatz\n\nZweiter\n\n- Punkt\nFolgezeile\n- zwei\nZiel https://example.test/z", $text);
    }

    public function test_plain_text_becomes_escaped_paragraphs(): void {
        $this->assertSame('<p>Hallo &lt;script&gt;<br>Zeile</p><p>Absatz</p>', PlainTextParagraphs::toHtml("Hallo <script>\nZeile\n\nAbsatz"));
        $this->assertSame('', PlainTextParagraphs::toHtml("  \n "));
        $this->assertSame('', PlainTextParagraphs::toHtml(null));
    }

    public function test_plain_text_survives_the_schema_unchanged(): void {
        $html = PlainTextParagraphs::toHtml("Gruß\r\nTeam\n\n\nZweiter & letzter");

        $this->assertSame($html, $this->clean($html));
    }

    public function test_oversized_input_is_refused(): void {
        $this->expectException(DocumentLimitExceededException::class);
        $this->clean(str_repeat('<b>x</b>', 60000));
    }
}
