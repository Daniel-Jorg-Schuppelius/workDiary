<?php
/*
 * Created on   : Sat Dec 26 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SepaTextTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Unit\Finance;

use App\Services\Billing\Sepa\SepaText;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SepaTextTest extends TestCase {
    public function test_purpose_is_shortened_after_the_transliteration(): void {
        $this->assertSame('Rechnung RE-2026/1, Buerotechnik + Moebel', SepaText::purpose('Rechnung RE–2026/1, Bürotechnik & Möbel'));

        $purpose = SepaText::purpose(str_repeat('ä', 80));
        $this->assertSame(SepaText::PURPOSE_LENGTH, mb_strlen($purpose));
        $this->assertSame(160, SepaText::length(str_repeat('ä', 80)));
    }

    #[DataProvider('identifiers')]
    public function test_identifier_follows_the_rules_for_references(?string $value, string $expected): void {
        $this->assertSame($expected, SepaText::identifier($value));
    }

    /** @return array<string, array{?string, string}> */
    public static function identifiers(): array {
        return [
            'Schrägstrich in der Mitte bleibt' => ['RE–2026/1', 'RE-2026/1'],
            'Schrägstrich am Rand' => ['/RE-1/', 'RE-1'],
            'doppelter Schrägstrich' => ['A//B', 'A/B'],
            'Schrägstrich genau an der Längengrenze' => [str_repeat('A', 34) . '/B', str_repeat('A', 34)],
            'zu lang' => [str_repeat('A', 40), str_repeat('A', 35)],
            'nur Schrägstriche' => ['//', SepaText::NOT_PROVIDED],
            'leer' => ['', SepaText::NOT_PROVIDED],
            'fehlt' => [null, SepaText::NOT_PROVIDED],
        ];
    }

    public function test_a_name_needs_a_letter_or_a_digit(): void {
        $this->assertTrue(SepaText::hasName('Müller GmbH'));
        $this->assertFalse(SepaText::hasName('—'));
        $this->assertFalse(SepaText::hasName(' '));
        $this->assertFalse(SepaText::hasName(null));
    }
}
