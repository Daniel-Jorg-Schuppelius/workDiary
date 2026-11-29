<?php
/*
 * Created on   : Sun Nov 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PluginRouteNewSystemRuleTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;

/**
 * Architektur-Gate (Vollscan 2026-11-29, secA-03): angemeldete Plugin-Routen
 * tragen `access.new` wie die Kernrouten. Ohne die Middleware erreichte ein
 * Konto ohne Neusystem-Zugang oder im Legacy-Modus die Plugin-Seiten per
 * Direkt-URL; 391 Routen in 47 Dateien hatten das Muster übernommen.
 */
class PluginRouteNewSystemRuleTest extends TestCase {
    public function test_authenticated_plugin_routes_require_new_system_access(): void {
        $violations = [];
        foreach (glob(dirname(__DIR__, 3) . '/app/Plugins/*/routes.php') ?: [] as $file) {
            preg_match_all('/middleware\(\s*(\[[^\]]*\]|\'[^\']*\')/', (string) file_get_contents($file), $matches, PREG_OFFSET_CAPTURE);
            foreach ($matches[1] as [$list, $offset]) {
                if (preg_match('/\'auth(?::[^\']*)?\'/', $list) === 1 && ! str_contains($list, "'access.new'")) {
                    $line = substr_count((string) file_get_contents($file), "\n", 0, $offset) + 1;
                    $violations[] = 'app/Plugins/' . basename(dirname($file)) . "/routes.php:$line";
                }
            }
        }

        $this->assertSame([], $violations, "Routengruppe mit 'auth' ohne 'access.new' — die Middleware hinter 'auth' ergänzen:\n" . implode("\n", $violations));
    }
}
