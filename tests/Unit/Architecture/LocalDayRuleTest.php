<?php
/*
 * Created on   : Thu Dec 03 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : LocalDayRuleTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;
use Tests\Unit\Architecture\Concerns\ScansSourceTree;

/**
 * Architektur-Gate „Ortstag“ (MVP-1941): `today()`, `now()` und Carbons `isToday()` rechnen im UTC-Tag. Zwischen 0 und
 * 2 Uhr Ortszeit ist der noch gestern — Vorbelegung, Anzeige, geschriebenes Datum und Dateiname nennen dann den
 * Vortag. „Heute“ ist `Tz::today()` (Datum) bzw. `Tz::now()` (Datum mit Uhrzeit).
 *
 * Gemeldet wird nur die eindeutige Tagesform: `today()`/`yesterday()`/`tomorrow()`, `now()` mit einer Kette, die in
 * einem Datum endet, `now()` an einer `*_on`-Spalte, Prüfregeln gegen `today` und `isToday()`. Zeitpunkte (`*_at`,
 * Fristen mit Uhrzeit, Cache) und Ablagepfade (`Y/m`) bleiben. Nicht gesehen wird „jetzt“, das erst über eine Variable
 * oder einen Parameter zum Tag wird.
 */
final class LocalDayRuleTest extends TestCase {
    use ScansSourceTree;

    private const string NOW = '(?:(?<![\w:>$\\\\])now\(\)|\\\\?(?:Illuminate\\\\Support\\\\|Carbon\\\\)?\bCarbon(?:Immutable)?::now\((?:\'UTC\')?\))';

    /** Glieder zwischen „jetzt“ und der Tagesform; eine Umrechnung in die Ortszeit ist keins davon. */
    private const string CHAIN = '(?:->(?:copy|utc|(?:add|sub)\w+|startOf\w+|endOf\w+)\([^()]*(?:\([^()]*\))?[^()]*\))*';

    /** Ein Datum ohne Uhrzeit; `Y/m` ist ein Ablagepfad. */
    private const string DAY_FORM = '(?:->(?:toDateString|fdate)\(\)|->(?:format|translatedFormat)\(\s*[\'"](?:Y-m-d|d\.m\.Y|d\.m\.|Ymd|Y-m|m/Y|Y)[\'"]|->isoFormat\(\s*[\'"](?:L|LL)[\'"]|->(?:year|month|day|isoWeek|isoWeekYear)\b(?!\s*\()|->(?:startOf|endOf)(?:Day|Week|Month|Quarter|Year)\()';

    /**
     * UTC-Tag bewusst: Pfad → Begründung.
     *
     * @var array<string, string>
     */
    private const array ALLOW_LIST = [
        'app/Legacy/' => 'Altsystem mit eigener Uhr (LegacyClock).',
        // Messdaten und Rückblick über Tage bis Monate
        'app/Console/Commands/Billing/SeedQueryLoadCommand.php' => 'Messdaten: Der Zeitraum ist beliebig.',
        'app/Console/Commands/Finance/SeedAccountingLoadCommand.php' => 'Messdaten: Der Zeitraum ist beliebig.',
        'app/Plugins/RemoteSupport/Console/MergeSessionsCommand.php' => 'Rückblick über Tage.',
        'app/Plugins/Clockify/' => 'Abruffenster über Tage; die Einträge tragen Zeitpunkte.',
        'app/Plugins/Kimai/' => 'Abruffenster über Tage; die Einträge tragen Zeitpunkte.',
        'app/Plugins/Easybill/Services/EasybillVoucherPullService.php' => 'Abruffenster mit einem Tag Überlappung.',
        'app/Services/Tenders/TenderNoticeImporter.php' => 'Veröffentlichungstag der Quelle, Rückblick über Monate.',
        'app/Services/Weather/' => 'Archivfenster des Wetterdienstes und Cache-Schlüssel.',
        'app/Http/Controllers/Agile/AgileReportExportController.php' => 'Rückblick über sechs Wochen nach Zeitstempel.',
        // Schlüssel und Zähler: geschrieben und gelesen wird derselbe Tag
        'app/Http/Controllers/Admin/Ai/' => 'KI-Budget je UTC-Monat (Textspalte `period`).',
        'app/Services/Ai/AiBudgetService.php' => 'KI-Budget je UTC-Monat (Textspalte `period`).',
        'app/Services/Notification/Sms/SmsBudgetService.php' => 'SMS-Budget je UTC-Monat nach Zeitstempel.',
        'app/Services/Metrics/OperationsMetricsService.php' => 'Zähler je UTC-Tag.',
        'app/Services/Inventory/CustomerStockAllocationService.php' => 'Vorgabe; beide Aufrufer nennen den Ortstag.',
        'app/Services/Claims/ClaimCaseService.php' => 'Dublettenschlüssel je UTC-Tag.',
        'app/Services/Communication/CommunicationNoteService.php' => 'Einsicht einmal je UTC-Tag protokolliert.',
        'app/Services/Isms/VexExportService.php' => 'Kennung des Dokuments.',
        'app/Services/Reselling/Mirror/DomainAccountingMirrorSource.php' => 'Monatsraster des Anbieters in UTC.',
        'app/Plugins/Akaunting/Services/AkauntingVoucherPullService.php' => 'Cache-Schlüssel, einmal täglich.',
        'app/Plugins/JtlWawi/Services/JtlTakeoverService.php' => 'Vorgangskennung der Bestandsübernahme.',
        'app/Plugins/Support/Mirror/DocumentMirrorService.php' => 'Ablagepfad; ein anderes Jahr legte die Datei doppelt an.',
        'app/Console/Commands/Platform/UsageSnapshotCommand.php' => 'Plattformweiter Monat, keine Organisation.',
        // Ablage und technische Dateien
        'app/Services/Finance/BankImportService.php' => 'Ablagepfad.',
        'app/Services/Finance/DatevBookingService.php' => 'Ablagepfad.',
        'app/Services/Finance/Targets/FileTarget.php' => 'Ablagepfad.',
        'app/Services/Export/ExportRunner.php' => 'Ablagepfad.',
        // Rückfall, der nie greift: Carbon::create() liefert bei gültigem Jahr und Monat kein null
        'app/Http/Controllers/Reporting/' => 'Rückfall von Carbon::create(), Wochentagsnamen.',
        'app/Services/Reporting/WorkBalanceCalculator.php' => 'Rückfall von Carbon::create().',
    ];

    public function test_days_are_taken_from_the_local_day(): void {
        $violations = [];
        $checked = 0;
        foreach ([...$this->phpFiles('app'), ...$this->bladeFiles()] as $file) {
            $relative = $this->relativePath($file);
            if ($this->isAllowListed($relative, self::ALLOW_LIST) || str_contains($relative, '/Demo/') || str_contains($relative, '/legacy/')) {
                continue;
            }
            $checked++;
            $source = $this->code((string) file_get_contents($file), str_ends_with($relative, '.blade.php'));
            foreach ($this->utcDays($source) as [$match, $offset]) {
                $violations[] = sprintf('%s:%d %s', $relative, $this->lineOf($source, $offset), trim($match));
            }
        }
        $violations = array_values(array_unique($violations));
        sort($violations);

        $this->assertGreaterThan(4000, $checked, 'Der Scan findet kaum noch Dateien.');
        $this->assertSame([], $violations, "UTC-Tag gefunden — zwischen 0 und 2 Uhr Ortszeit ist der noch gestern.\n"
            . "Datum: Tz::today() bzw. Tz::today(\$organization), Datum mit Uhrzeit: Tz::now(), Tag eines Zeitpunkts: Tz::day(\$at),\n"
            . "Prüfregel: 'before_or_equal:' . Tz::today()->toDateString(), „ist heute“: isSameDay(Tz::today()).\n\n"
            . implode("\n", $violations));
    }

    /** Gegenprobe: Die Tagesformen werden gesehen, Zeitpunkte und Ortszeit nicht. */
    public function test_the_scan_tells_days_from_points_in_time(): void {
        $hit = fn (string $code): bool => $this->utcDays($this->code($code, false)) !== [];

        foreach ([
            '$x = today();', '$x = CarbonImmutable::today()->subDays(3);', '$x = \Carbon\Carbon::yesterday();', "now()->format('Y-m-d')",
            'now()->addDays(14)->toDateString()', 'Carbon::now()->startOfMonth()', '(int) now()->year', 'now()->subMonthNoOverflow()->startOfMonth()',
            "['issued_on' => now(), 'x' => 1]", '$invoice->paid_on ??= now();', "'before_or_equal:today'", "'after:today'", '$day->isToday()',
            "\$file = 'x-' . now()->format('Ymd')",
        ] as $code) {
            $this->assertTrue($hit($code), $code);
        }
        foreach ([
            'Tz::today()->subDays(3)', '$this->today()', 'ResalePeriod::today()', "Tz::now()->format('Y-m-d')", "now()->orgTz()->toDateString()",
            "['issued_at' => now()]", "now()->addMinutes(5)", "now()->format('Y/m')", "now()->format('YmdHis')", 'now()->toIso8601String()',
            '// today()', "now()->setTimezone(Tz::current())->startOfDay()", '$n = now();', '$delegations->today()',
        ] as $code) {
            $this->assertFalse($hit($code), $code);
        }
    }

    public function test_allow_list_entries_still_exist(): void {
        $missing = array_values(array_filter(array_keys(self::ALLOW_LIST), fn (string $path): bool => ! file_exists($this->repoRoot() . '/' . $path)));

        $this->assertSame([], $missing);
    }

    /** @return list<array{0: string, 1: int}> */
    private function utcDays(string $source): array {
        $patterns = [
            '~(?:(?<![\w:>$\\\\])(?<!function )today\(\)|\bCarbon(?:Immutable)?::(?:today|yesterday|tomorrow)\(\))~',
            '~' . self::NOW . self::CHAIN . self::DAY_FORM . '~',
            '~[\'"]\w+_on[\'"]\s*=>\s*[^,;\n]*?' . self::NOW . '(?:->(?:add|sub)\w+\([^()]*\))*\s*[,)\]]~',
            '~->\w+_on\s*(?:\?\?)?=(?![=>])\s*[^;\n]*?' . self::NOW . '(?:->(?:add|sub)\w+\([^()]*\))*\s*;~',
            '~[\'"](?:before|after)(?:_or_equal)?:(?:today|tomorrow|yesterday)[\'"|]~',
            '~->is(?:Today|Tomorrow|Yesterday)\(\)~',
        ];
        $found = [];
        foreach ($patterns as $pattern) {
            if (preg_match_all($pattern, $source, $matches, PREG_OFFSET_CAPTURE) > 0) {
                foreach ($matches[0] as [$match, $offset]) {
                    if (! str_contains($match, 'Tz::')) {
                        $found[] = [$match, (int) $offset];
                    }
                }
            }
        }

        return $found;
    }

    /** Ohne Kommentare, Zeilen bleiben zählbar. */
    private function code(string $source, bool $blade): string {
        $blank = static fn (array $m): string => (string) preg_replace('/[^\n]/', ' ', $m[0]);
        if ($blade) {
            $source = $this->stripBladeComments($source);
        }
        $source = (string) preg_replace_callback('~/\*.*?\*/~s', $blank, $source);

        return (string) preg_replace_callback('~(?<=^|\s)//[^\n]*~m', $blank, $source);
    }
}
