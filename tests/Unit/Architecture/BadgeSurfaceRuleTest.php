<?php
/*
 * Created on   : Thu Dec 03 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : BadgeSurfaceRuleTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;
use Tests\Unit\Architecture\Concerns\ScansSourceTree;

/**
 * Gate MVP-1956: `wd-badge` ist die dunkle Fläche der Seitenleisten, kein Etikett —
 * als Etikett fehlen Innenabstand und Farbe. Etiketten sind `<x-status-badge>`.
 */
class BadgeSurfaceRuleTest extends TestCase {
    use ScansSourceTree;

    public function test_the_panel_surface_is_not_used_as_a_badge(): void {
        $violations = [];
        foreach ($this->bladeFiles() as $file) {
            $source = $this->stripBladeComments((string) file_get_contents($file));
            // Etikett-Ton neben der Fläche oder die Fläche am Etikett-Baustein selbst.
            $pattern = '/(?<![\w-])wd-badge(?![\w-])[^"<>]*(?<![\w-])badge-|<x-status-badge\b[^>]*(?<![\w-])wd-badge(?![\w-])/';
            if (preg_match_all($pattern, $source, $matches, PREG_OFFSET_CAPTURE) > 0) {
                foreach ($matches[0] as [$match, $offset]) {
                    $violations[] = sprintf('%s:%d — %s', $this->relativePath($file), $this->lineOf($source, (int) $offset), $match);
                }
            }
        }

        $this->assertSame([], $violations, "wd-badge als Etikett — <x-status-badge> verwenden:\n" . implode("\n", $violations));
    }
}
