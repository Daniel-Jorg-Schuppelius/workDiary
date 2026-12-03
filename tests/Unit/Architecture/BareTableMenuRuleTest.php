<?php
/*
 * Created on   : Thu Dec 03 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : BareTableMenuRuleTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;
use Tests\Unit\Architecture\Concerns\ScansSourceTree;

/**
 * Gate MVP-1956: `<x-table bare>` scrollt auf schmalen Bildschirmen in sich selbst
 * (components/table.blade.php). Ein Aktionsmenü oder Dropdown in einer Zeile würde
 * dort abgeschnitten — solche Listen nutzen `scroll="flex"` oder Einzelknöpfe.
 */
class BareTableMenuRuleTest extends TestCase {
    use ScansSourceTree;

    public function test_bare_tables_contain_no_menus(): void {
        $violations = [];
        $tables = 0;
        foreach ($this->bladeFiles() as $file) {
            $source = $this->stripBladeComments((string) file_get_contents($file));
            preg_match_all('/<x-table\b(?![.-])((?:[^>]|->)*)>(.*?)<\/x-table>/s', $source, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
            foreach ($matches as $match) {
                [$attributes, $body] = [$match[1][0], $match[2][0]];
                if (preg_match('/(?<![\w-])bare(?![\w-])/', $attributes) !== 1 || str_contains($attributes, 'scroll="')) {
                    continue;
                }
                $tables++;
                if (preg_match('/<x-action-menu\b|class="[^"]*(?<![\w-])dropdown(?![\w-])/', $body) === 1) {
                    $violations[] = sprintf('%s:%d', $this->relativePath($file), $this->lineOf($source, (int) $match[0][1]));
                }
            }
        }

        $this->assertGreaterThan(300, $tables, 'Die Regel sieht die Tabellen nicht mehr.');
        $this->assertSame([], $violations, "Menü in einer bare-Tabelle wird am Handy abgeschnitten:\n" . implode("\n", $violations));
    }
}
