<?php
/*
 * Created on   : Sun Dec 13 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PeriodFieldRuleTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;
use Tests\Unit\Architecture\Concerns\ScansSourceTree;

/**
 * Architektur-Gate „Ein Zeitraum für alle Seiten“: Filterleisten und GET-Formulare einer Seite führen
 * kein eigenes Datums-, Monats-, Wochen- oder Jahresfeld. Der Zeitraum steht in der Kopfzeile
 * (`ResolvesGlobalDateRange`), Abschnitte darin wählt `<x-period-tabs>`.
 */
class PeriodFieldRuleTest extends TestCase {
    use ScansSourceTree;

    /**
     * Datei (oder Ordner mit `/`) → Grund.
     *
     * @var array<string, string>
     */
    private const array ALLOW_LIST = [
        'resources/views/bill-of-quantities/catalog-edition.blade.php' => '`to` ist die Zielausgabe eines Katalogs, kein Datum.',
        'resources/views/customer/' => 'Kundenportal: eigene Hülle ohne Zeitraum der Kopfzeile.',
        'resources/views/knowledge-pages/versions.blade.php' => '`from`/`to` sind Versionsnummern.',
        'resources/views/legacy/' => 'Altbestand mit eigener Datenbank und eigenem Zeitbezug.',
        'resources/views/articles/index.blade.php' => 'Export „geändert seit“ im Aktionsmenü, kein Filter der Seite.',
        'resources/views/diary/_timeline_panel.blade.php' => 'Verlauf eines einzelnen Datensatzes.',
        'resources/views/finance/gobd/_check_dialog.blade.php' => 'Prüfungszeitraum der Ausgabe, Eingabe in einem Dialog.',
        'resources/views/reports/presence-emergency.blade.php' => 'Zeitpunkt der Räumung mit Uhrzeit.',
        'resources/views/search/index.blade.php' => 'Die Suche reicht über alle Zeiten; der Zeitraum engt sie nur auf Wunsch ein.',
    ];

    private const string FORM = '/<x-filter-bar\b.*?<\/x-filter-bar>|<form\b(?=[^>]*\bmethod="get").*?<\/form>/is';

    private const string FIELD = '/<x-date-range\b|type="(?:date|month|week|datetime-local)"|<(?:select|input)\b(?!(?:"[^"]*"|[^">])*type="hidden")(?:"[^"]*"|[^">])*\bname="(?:year|month|week|quarter|date|day|as_of|from|to|until)"/i';

    public function test_pages_have_no_period_fields_of_their_own(): void {
        $violations = [];
        $used = [];

        foreach ($this->bladeFiles() as $file) {
            $relative = $this->relativePath($file);
            preg_match_all(self::FORM, $this->stripBladeComments((string) file_get_contents($file)), $forms);
            $hits = array_filter($forms[0], static fn (string $form): bool => preg_match(self::FIELD, $form) === 1);
            if ($hits === []) {
                continue;
            }
            $entry = $this->allowed($relative);
            if ($entry === null) {
                $violations[] = $relative;
            } else {
                $used[$entry] = true;
            }
        }

        $this->assertSame([], $violations, "Eigene Zeitfelder — der Zeitraum kommt aus der Kopfzeile:\n" . implode("\n", $violations));
        $this->assertSame([], array_keys(array_diff_key(self::ALLOW_LIST, $used)), 'Ausnahmen ohne Fundstelle entfernen.');
    }

    private function allowed(string $relative): ?string {
        foreach (array_keys(self::ALLOW_LIST) as $entry) {
            if ($relative === $entry || (str_ends_with($entry, '/') && str_starts_with($relative, $entry))) {
                return $entry;
            }
        }

        return null;
    }
}
