<?php
/*
 * Created on   : Sat Dec 26 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : AlpineIgnoreRuleTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;
use Tests\Unit\Architecture\Concerns\ScansSourceTree;

/**
 * `x-ignore` nimmt Alpine das ganze Element, auch dessen eigene Direktiven. Ein
 * `x-ref` daneben gibt es dann nicht: So blieb die Karte der Ideenlandkarten seit
 * 1.0 leer. `x-ignore` gehört auf ein eigenes, inneres Element.
 */
final class AlpineIgnoreRuleTest extends TestCase {
    use ScansSourceTree;

    public function test_x_ignore_stands_alone(): void {
        $violations = [];
        $tags = 0;

        foreach ($this->bladeFiles() as $file) {
            $source = $this->neutralizeBladePhp($this->stripBladeComments((string) file_get_contents($file)));
            preg_match_all('/<[a-z][^>]*\sx-ignore(?=[\s>\/])[^>]*>/i', $source, $matches, PREG_OFFSET_CAPTURE);

            foreach ($matches[0] as [$tag, $offset]) {
                $tags++;
                if (preg_match('/\s(x-(?!ignore\b)[a-z]+[^\s=>]*|@[a-z][^\s=>]*)/i', $tag, $directive) === 1) {
                    $violations[] = sprintf('%s:%d — %s neben x-ignore', $this->relativePath($file), $this->lineOf($source, (int) $offset), $directive[1]);
                }
            }
        }

        $this->assertGreaterThan(0, $tags, 'Kein x-ignore gefunden: Suchmuster prüfen.');
        $this->assertSame([], $violations, "Alpine liest diese Direktiven nicht:\n" . implode("\n", $violations));
    }
}
