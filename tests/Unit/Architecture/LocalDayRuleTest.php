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
 *
 * Gespeicherte Zeitpunkte (MVP-1951): `->created_at->fdate()` nennt den UTC-Tag. Gemeldet wird eine Spalte, die im
 * Schema-Dump nur DATETIME/TIMESTAMP ist und ohne Umrechnung in einem Datum endet. Nicht gesehen werden Namen, die je
 * Tabelle DATE oder Zeitstempel sind (`due_at`, `expires_at`, `valid_until`), und Werte in Variablen oder Arrays.
 * Ebenso gemeldet wird eine Uhrzeit für Menschen ohne Umrechnung (`format('d.m.Y H:i')`, MVP-1958); sie liegt ein bis
 * zwei Stunden daneben. `Y-m-d H:i:s` bleibt frei: Das sind Abfragen, Vergleiche und Auditwerte.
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

    /** Zwischen Spalte und Tagesform; `orgTz()`, `setTimezone()` und `Tz::…` sind keins davon. */
    private const string TIMESTAMP_CHAIN = '(?:(?:copy|toImmutable|toMutable|(?:add|sub)\w+|startOf\w+|endOf\w+)\([^()]*\)\s*\??->)*';

    private const string TIMESTAMP_DAY = '(?:fdate\(\)|toDateString\(\)|(?:format|translatedFormat|isoFormat)\(\s*[\'"](?<format>[^\'"]+)[\'"]|format\((?:[\w\\\\]*\\\\)?Formats::date\(\))';

    /**
     * Datum eines Zeitstempels bewusst ohne Umrechnung: Pfad → Begründung.
     *
     * @var array<string, string>
     */
    private const array TIMESTAMP_ALLOW_LIST = [
        'app/Services/Invoicing/Retention/IncomingInvoiceCleanup.php' => 'Auditeintrag; die Form bleibt vergleichbar.',
        'app/Services/Reselling/Register/ProviderBillingStart.php' => 'Monatsraster des Anbieters in UTC.',
        'resources/views/access-media/show.blade.php' => 'Tageseingabe (Rückgabe erwartet), gespeichert als Mitternacht UTC.',
        'resources/views/key-handovers/index.blade.php' => 'Tageseingabe (Rückgabe erwartet), gespeichert als Mitternacht UTC.',
        'resources/views/events/_form_dialog.blade.php' => 'Tageseingabe (Serienende), gespeichert als Mitternacht UTC.',
        'resources/views/calendar/appointments/_form_dialog.blade.php' => 'Tageseingabe (Serienende), gespeichert als Mitternacht UTC.',
        'app/Services/Event/RecurrenceService.php' => 'Serienende ist ein Kalendertag (Mitternacht UTC); die Grenze gilt in der Zeitzone der Serie.',
        'resources/views/per-diem-trips/_form_body.blade.php' => 'Fahrtenbuch: Gespeichert ist die Ortszeit der Fahrt.',
        'resources/views/isms/incidents/' => 'Tageseingaben (festgestellt, eingetreten), gespeichert als Mitternacht UTC.',
        'resources/views/admin/b2b-catalog/index.blade.php' => 'Belegdatum des Partners ohne Zeitzone.',
    ];

    /**
     * Uhrzeit eines Zeitstempels bewusst ohne Umrechnung: Pfad → Begründung.
     *
     * @var array<string, string>
     */
    private const array TIME_ALLOW_LIST = [
        'resources/views/travel-logs/_form_body.blade.php' => 'Fahrtenbuch: Gespeichert ist die Ortszeit der Fahrt.',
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

    public function test_stored_timestamps_are_shown_as_the_local_day(): void {
        $columns = $this->timestampColumns();
        $violations = [];
        foreach ([...$this->phpFiles('app'), ...$this->bladeFiles()] as $file) {
            $relative = $this->relativePath($file);
            if ($this->isAllowListed($relative, self::TIMESTAMP_ALLOW_LIST) || str_starts_with($relative, 'app/Legacy/') || str_contains($relative, '/legacy/')) {
                continue;
            }
            $source = $this->code((string) file_get_contents($file), str_ends_with($relative, '.blade.php'));
            foreach ($this->rawTimestampDays($source, $columns) as [$match, $offset]) {
                $violations[] = sprintf('%s:%d %s', $relative, $this->lineOf($source, $offset), trim($match));
            }
        }
        sort($violations);

        $this->assertGreaterThan(300, count($columns), 'Der Schema-Dump nennt kaum noch Zeitstempel-Spalten.');
        $this->assertSame([], $violations, "Zeitstempel als UTC-Tag angezeigt — ein Eintrag von 00:30 Uhr nennt den Vortag.\n"
            . "Ansicht: ->orgTz()->fdate(), PHP: Tz::toLocal(\$at)?->format(…) bzw. CarbonFmt::fdate(Tz::day(\$at)),\n"
            . "Beleg, Mail und PDF: Tz::day(\$at, \$organization). Ist die Spalte ein Kalendertag: TIMESTAMP_ALLOW_LIST mit Grund.\n\n"
            . implode("\n", $violations));
    }

    /** Gegenprobe: Zeitstempel werden gesehen, DATE-Spalten, Uhrzeiten und umgerechnete Werte nicht. */
    public function test_the_scan_tells_timestamps_from_dates(): void {
        $columns = $this->timestampColumns();
        $hit = fn (string $code): bool => $this->rawTimestampDays($this->code($code, false), $columns) !== [];

        foreach ([
            '$x->created_at->fdate()', '$x->created_at?->fdate()', "\$x->created_at->format('d.m.Y')", "\$x->published_at?->isoFormat('L')",
            "optional(\$x->reported_at)->translatedFormat('d.m.Y')", 'CarbonFmt::fdate($x->created_at)', '$x->deleted_at?->copy()->addDays($n)->fdate()',
            "\$x->created_at->format('o-\\WW')", '$x->created_at->toDateString()', '$x->created_at?->format(Formats::date())',
        ] as $code) {
            $this->assertTrue($hit($code), $code);
        }
        foreach ([
            '$x->issued_on->fdate()', '$x->created_at->orgTz()->fdate()', '$x->created_at->fdatetime()', "\$x->created_at->format('d.m.Y H:i')",
            '$x->valid_until?->fdate()', 'CarbonFmt::fdate(Tz::day($x->created_at))', 'Tz::toLocal($x->created_at)?->toDateString()',
            "\$x->created_at->format('Y/m')", "\$x->created_at->isoFormat('L LT')", '// $x->created_at->fdate()', "optional(\$x->created_at?->orgTz())->fdate()",
        ] as $code) {
            $this->assertFalse($hit($code), $code);
        }
    }

    public function test_stored_timestamps_are_shown_in_local_time(): void {
        $columns = $this->timestampColumns();
        $violations = [];
        foreach ([...$this->phpFiles('app'), ...$this->bladeFiles()] as $file) {
            $relative = $this->relativePath($file);
            if ($this->isAllowListed($relative, self::TIME_ALLOW_LIST) || str_starts_with($relative, 'app/Legacy/') || str_contains($relative, '/legacy/')) {
                continue;
            }
            $source = $this->code((string) file_get_contents($file), str_ends_with($relative, '.blade.php'));
            foreach ($this->rawTimestampDays($source, $columns, $this->isTimeFormat(...)) as [$match, $offset]) {
                $violations[] = sprintf('%s:%d %s', $relative, $this->lineOf($source, $offset), trim($match));
            }
        }
        sort($violations);

        $this->assertSame([], $violations, "Uhrzeit in UTC angezeigt — sie liegt ein bis zwei Stunden daneben.\n"
            . "Ansicht: ->fdatetime(), ->ftime() oder ->orgTz()->format(…), PHP: CarbonFmt::fdatetime(\$at), Mail: Zeitzone des Empfängers\n"
            . "(Tz::ofUser() bzw. Tz::ofOrganization()). Ist die Spalte schon Ortszeit: TIME_ALLOW_LIST mit Grund.\n\n"
            . implode("\n", $violations));
    }

    /** Gegenprobe: Uhrzeiten werden gesehen, umgerechnete Werte, Abfrageformen und reine Tage nicht. */
    public function test_the_scan_sees_times_without_conversion(): void {
        $columns = $this->timestampColumns();
        $hit = fn (string $code): bool => $this->rawTimestampDays($this->code($code, false), $columns, $this->isTimeFormat(...)) !== [];

        foreach ([
            "\$x->created_at->format('d.m.Y H:i')", "\$x->created_at?->format('H:i')", "\$x->published_at?->isoFormat('L LT')", "\$x->created_at->format('Y-m-d\\TH:i')",
            "optional(\$x->reported_at)->translatedFormat('d.m. H:i')", "\$x->created_at->copy()->addHours(2)->format('d.m.Y, H:i:s')",
        ] as $code) {
            $this->assertTrue($hit($code), $code);
        }
        foreach ([
            "\$x->created_at->orgTz()->format('d.m.Y H:i')", '$x->created_at->fdatetime()', "\$x->created_at->format('d.m.Y')", "\$x->created_at->format('Y-m-d H:i:s')",
            "Tz::toLocal(\$x->created_at)?->format('H:i')", "\$x->created_at->format('YmdHis')", "\$x->created_at->format('Ymd\\THis\\Z')", "\$x->created_at->isoFormat('L')",
            "\$x->created_at->copy()->setTimezone(\$zone)->format('d.m.Y H:i')", "\$x->created_at->format('H')",
        ] as $code) {
            $this->assertFalse($hit($code), $code);
        }
    }

    public function test_allow_list_entries_still_exist(): void {
        $missing = array_values(array_filter(array_keys(self::ALLOW_LIST + self::TIMESTAMP_ALLOW_LIST + self::TIME_ALLOW_LIST), fn (string $path): bool => ! file_exists($this->repoRoot() . '/' . $path)));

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

    /**
     * @param  array<string, true>  $columns
     * @param  (\Closure(string, bool): bool)|null  $form
     * @return list<array{0: string, 1: int}>
     */
    private function rawTimestampDays(string $source, array $columns, ?\Closure $form = null): array {
        $form ??= $this->isDayFormat(...);
        $patterns = [
            '~->(?<column>\w+)\)?\s*\??->' . self::TIMESTAMP_CHAIN . self::TIMESTAMP_DAY . '~',
            '~CarbonFmt::fdate\(\s*\$[\w>?\-]*->(?<column>\w+)\s*\)~',
        ];
        $found = [];
        foreach ($patterns as $pattern) {
            if (preg_match_all($pattern, $source, $matches, PREG_OFFSET_CAPTURE | PREG_SET_ORDER) === 0) {
                continue;
            }
            foreach ($matches as $match) {
                if (isset($columns[$match['column'][0]]) && $form($match['format'][0] ?? '', str_contains($match[0][0], 'isoFormat('))) {
                    // Geschlossene Klammer davor: nur optional(…), Tz::day(…) und orgTz() rechnen um.
                    $before = substr($source, max(0, (int) $match[0][1] - 200), min(200, (int) $match[0][1]));
                    if (preg_match('~^->\w+\)~', $match[0][0]) === 1 && preg_match('~optional\([^()]*$~', $before) !== 1) {
                        continue;
                    }
                    $found[] = [$match[0][0], (int) $match[0][1]];
                }
            }
        }

        return $found;
    }

    /** Datum ohne Uhrzeit; ohne Formatangabe (`fdate()`) immer. `Y/m` ist ein Ablagepfad. */
    private function isDayFormat(string $format, bool $iso): bool {
        if ($format === '') {
            return true;
        }
        if ($iso) {
            return preg_match('/LT|LLL|[HhmsS]/', $format) !== 1;
        }
        $plain = (string) preg_replace('/\\\\./', '', $format);

        return $plain !== 'Y/m' && preg_match('/[GHghisuvaAUcr]/', $plain) !== 1 && preg_match('/[dDjlNwzWFmMntLoYy]/', $plain) === 1;
    }

    /** Uhrzeit für Menschen; auch das Eingabefeld `Y-m-d\TH:i`. Abfrage-, Datei- und Austauschformen zählen nicht. */
    private function isTimeFormat(string $format, bool $iso): bool {
        if ($iso) {
            return preg_match('/LT|LLL|H:mm/', $format) === 1;
        }

        return preg_match('/[GH]:i/', $format) === 1 && preg_match('/^Y-m-d H:i/', $format) !== 1 && preg_match('/[PpeTZuv]$/', $format) !== 1
            && preg_match('/^Y-m-d\\\\T[GH]:i:s/', $format) !== 1;
    }

    /** @return array<string, true> Spalten, die im Dump DATETIME/TIMESTAMP und nirgends DATE oder Text sind (`jobs.created_at` ist eine Zahl) */
    private function timestampColumns(): array {
        $timestamps = [];
        $others = [];
        foreach ($this->schemaTables() as $table) {
            foreach ($table['columns'] as $name => $definition) {
                if (preg_match('/^(?:datetime|timestamp)\b/i', $definition) === 1) {
                    $timestamps[$name] = true;
                } elseif (preg_match('/^(?:date|varchar|char|text|longtext)\b/i', $definition) === 1) {
                    $others[$name] = true;
                }
            }
        }

        return array_diff_key($timestamps, $others);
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
