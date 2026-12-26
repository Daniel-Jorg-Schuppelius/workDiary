<?php
/*
 * Created on   : Sat Dec 26 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : WorkflowSupplyChainRuleTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * GitHub-Actions laufen mit Zugriff auf Code und Geheimnisse des Laufs. Ein Tag
 * lässt sich nachträglich verschieben, ein Commit nicht; Dependabot hebt beides
 * zusammen an. Geheimnisse stehen am Schritt, der sie braucht: am Job oder am
 * Workflow läse sie jede Action mit.
 */
class WorkflowSupplyChainRuleTest extends TestCase {
    public function test_actions_stehen_auf_einem_commit_mit_versionsangabe(): void {
        $violations = [];
        $checked = 0;

        foreach ($this->workflows() as $file) {
            foreach (file($file, FILE_IGNORE_NEW_LINES) ?: [] as $index => $line) {
                // Auch auskommentierte Blöcke: Sie werden so übernommen, wie sie dastehen.
                if (preg_match('/^[\s#-]*uses:\s*(?!\.\/)(\S+)(.*)$/', $line, $match) !== 1) {
                    continue;
                }
                $checked++;
                if (preg_match('/@[0-9a-f]{40}$/', $match[1]) !== 1 || preg_match('/^\s+# v?\d+\.\d+\.\d+$/', $match[2]) !== 1) {
                    $violations[] = basename($file) . ':' . ($index + 1) . ': ' . trim($line);
                }
            }
        }

        $this->assertGreaterThan(0, $checked);
        $this->assertSame([], $violations, 'Action mit Commit und Version angeben: uses: name/action@<40-stelliger Commit> # v1.2.3');
    }

    public function test_geheimnisse_stehen_nur_an_schritten(): void {
        $violations = [];

        foreach ($this->workflows() as $file) {
            $workflow = Yaml::parseFile($file);
            $scopes = ['Workflow' => $workflow['env'] ?? []];
            foreach ($workflow['jobs'] as $name => $job) {
                $scopes['Job ' . $name] = $job['env'] ?? [];
            }
            foreach ($scopes as $scope => $env) {
                foreach ($env as $key => $value) {
                    if (str_contains((string) $value, 'secrets.')) {
                        $violations[] = basename($file) . ': ' . $scope . ': ' . $key;
                    }
                }
            }
        }

        $this->assertSame([], $violations, 'Geheimnis an den Schritt setzen, der es braucht, nicht an Job oder Workflow.');
    }

    /** @return list<string> */
    private function workflows(): array {
        return glob(dirname(__DIR__, 3) . '/.github/workflows/*.yml') ?: [];
    }
}
