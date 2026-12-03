<?php
/*
 * Created on   : Thu Dec 03 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : LockedRefreshRuleTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;
use Tests\Unit\Architecture\Concerns\ScansSourceTree;

/**
 * Ein Modell unter Sperre neu füllen: `setRawAttributes($neu)->syncOriginal()`, nie `setRawAttributes($neu, true)`
 * (MVP-1939). Mit `true` gleicht Laravel ab, bevor es die gemerkten Cast-Objekte verwirft — ein schon gelesener Betrag
 * überschreibt dann den frischen Wert.
 */
final class LockedRefreshRuleTest extends TestCase {
    use ScansSourceTree;

    public function test_models_are_not_refreshed_with_the_sync_flag(): void {
        $found = [];
        foreach ($this->phpFiles('app') as $file) {
            $source = (string) file_get_contents($file);
            // Klammern der Argumentliste rekursiv, damit auch mehrzeilige und verschachtelte Aufrufe zählen.
            preg_match_all('/setRawAttributes(\((?:[^()]++|(?1))*\))/', $source, $calls, PREG_OFFSET_CAPTURE);
            foreach ($calls[1] as [$arguments, $offset]) {
                if (preg_match('/,\s*(?:sync:\s*)?true\s*,?\s*\)$/', $arguments) === 1) {
                    $found[] = $this->relativePath($file) . ':' . (substr_count($source, "\n", 0, (int) $offset) + 1);
                }
            }
        }

        $this->assertSame([], $found, 'Statt setRawAttributes($neu, true): setRawAttributes($neu)->syncOriginal().');
    }
}
