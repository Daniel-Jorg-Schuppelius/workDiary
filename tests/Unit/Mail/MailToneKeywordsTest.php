<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailToneKeywordsTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Unit\Mail;

use App\Services\Mail\Tone\MailToneKeywords;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Stichwort-Rückfall der Ton-Ampel (Feature 216, MVP-2065) in den fünf Sprachen. */
final class MailToneKeywordsTest extends TestCase {
    /** @return array<string, array{string, string|null, string|null}> */
    public static function texts(): array {
        return [
            'de Kündigung' => ['Ich kündige den Vertrag.', 'red', 'cancellation'],
            'de Anwalt' => ['Mein Rechtsanwalt meldet sich.', 'red', 'legal'],
            'de Pfändung' => ['Es droht eine Pfändung durch das Finanzamt.', 'red', 'authority'],
            'de Nachfrage' => ['Ich warte seit Tagen auf Antwort.', 'yellow', 'waiting'],
            'en complaint' => ['This is unacceptable.', 'red', 'complaint'],
            'es baja' => ['Quiero darme de baja del servicio.', 'red', 'cancellation'],
            'fr résiliation' => ['Je souhaite la résiliation du contrat.', 'red', 'cancellation'],
            'it sollecito' => ['Questo è un sollecito.', 'yellow', 'waiting'],
            'es „sin embargo“' => ['Sin embargo, todo está bien.', null, null],
            'fr „court“' => ['Le délai est court, merci.', null, null],
            'de Widerrufsbelehrung im Fuß' => ['Unsere Widerrufsbelehrung finden Sie online.', null, null],
            'de Routine' => ['Danke für die Unterlagen.', null, null],
        ];
    }

    #[DataProvider('texts')]
    public function test_match(string $text, ?string $level, ?string $category): void {
        $match = (new MailToneKeywords())->match($text);

        $this->assertSame($level, $match['level']->value ?? null);
        $this->assertSame($category, $match['category'] ?? null);
    }
}
