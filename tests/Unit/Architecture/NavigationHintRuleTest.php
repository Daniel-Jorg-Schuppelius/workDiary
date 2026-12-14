<?php
/*
 * Created on   : Fri Dec 11 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : NavigationHintRuleTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;

/**
 * Jeder Eintrag der Sidebar und der Einstellungsseite trägt eine
 * Kurzbeschreibung in allen fünf Sprachen (`lang/<sprache>/nav_hints.php`,
 * Schlüssel = Routenname). Plugin-Einträge sind ausgenommen: sie heißen wie
 * das Fremdsystem und erklären sich darüber.
 */
final class NavigationHintRuleTest extends TestCase {
    private const array LOCALES = ['de', 'en', 'es', 'fr', 'it'];

    private const int MAX_LENGTH = 80;

    /** @return list<string> */
    private function navigationRoutes(): array {
        $root = dirname(__DIR__, 3);
        $lines = file($root . '/app/Services/Navigation/NavigationRegistry.php', FILE_IGNORE_NEW_LINES) ?: [];
        $routes = [];
        $inside = false;
        foreach ($lines as $line) {
            if (preg_match('/function (sidebarBlueprint|mainNavItems|headerMenus)\(/', $line) === 1) {
                $inside = true;
            } elseif (preg_match('/^    (public|private) function /', $line) === 1) {
                $inside = false;
            }
            if ($inside && preg_match_all("/\['route' => '([^']+)', (?:'route_params' => .+?, )?'label' => /", $line, $matches) > 0) {
                array_push($routes, ...$matches[1]);
            }
        }

        return array_values(array_unique($routes));
    }

    public function test_every_navigation_entry_has_a_hint_in_every_locale(): void {
        $routes = $this->navigationRoutes();
        $this->assertGreaterThan(300, count($routes), 'Die Einträge der Registry wurden nicht gefunden.');

        $root = dirname(__DIR__, 3);
        $problems = [];
        foreach (self::LOCALES as $locale) {
            /** @var array<string, string> $hints */
            $hints = require $root . '/lang/' . $locale . '/nav_hints.php';
            foreach ($routes as $route) {
                $hint = $hints[$route] ?? '';
                if ($hint === '') {
                    $problems[] = "{$locale}: {$route} ohne Kurzbeschreibung";
                } elseif (mb_strlen($hint) > self::MAX_LENGTH || str_ends_with($hint, '.')) {
                    $problems[] = "{$locale}: {$route} zu lang oder mit Punkt am Ende";
                }
            }
            foreach (array_diff(array_keys($hints), $routes) as $orphan) {
                $problems[] = "{$locale}: {$orphan} steht nicht mehr in der Navigation";
            }
        }

        $this->assertSame([], $problems, "Kurzbeschreibungen der Navigation unvollständig:\n" . implode("\n", $problems));
    }
}
