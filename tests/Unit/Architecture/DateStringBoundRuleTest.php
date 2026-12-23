<?php
/*
 * Created on   : Wed Sep 02 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : DateStringBoundRuleTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;
use Tests\Unit\Architecture\Concerns\ScansSourceTree;

/**
 * Architektur-Gate gegen `Y-m-d`-String-Obergrenzen auf Datumsspalten
 * (CI-Dauerrot 08–09/2026).
 *
 * Eloquents `date`-Cast speichert auch in DATE-Spalten `Y-m-d 00:00:00`;
 * SQLite (die CI-Testsuite) vergleicht Strings. Damit schließen
 * `spalte <= 'Y-m-d'`, `spalte = 'Y-m-d'` und die BETWEEN-Obergrenze mit
 * `Y-m-d` den Grenztag stillschweigend aus — MariaDB vergleicht typisiert,
 * lokal bleibt alles grün. Der Sweep vom 2026-09-02 hat ~115 Stellen
 * umgestellt; dieses Gate hält den Bestand auf null.
 *
 * Regel: Obergrenzen über {@see \App\Support\Query\DateRange} führen —
 * `->whereBetween($spalte, DateRange::days($from, $to))` bzw.
 * `->where($spalte, '<', DateRange::dayAfter($to))`; Tagesgleichheit als
 * `DateRange::days($tag, $tag)`. Untergrenzen (`>=` mit `Y-m-d`) sind auf
 * beiden Engines korrekt und bleiben erlaubt.
 *
 * Zwei Prüfungen: {@see test_no_date_string_upper_bounds()} erkennt den Text
 * direkt im Aufruf, {@see test_date_column_bounds_use_date_range()} den Text
 * in einer Variablen (MVP-1865: `$to = …->toDateString()` weiter oben). Den
 * Typ einer Variablen liest ein Textscan nicht; deshalb verlangt die zweite
 * Prüfung an DATE-Spalten für `<=`, `>`, Gleichheit und BETWEEN immer
 * `DateRange::…`, außer die Grenze ist im Aufruf selbst als Carbon erkennbar
 * (`now()`, `Carbon::…`, `->startOfDay()`, `->endOfDay()` ohne Formatierung).
 *
 * Uhrzeit an der Tagesgrenze (MVP-1880): `>=`, `<` und die BETWEEN-Untergrenze
 * gegen ein bloßes `now()` verlieren an einer DATE-Spalte den heutigen Tag auf
 * beiden Datenbanken (`gültig bis heute` ist ab 00:00:01 abgelaufen, `läuft in
 * 30 Tagen ab` zählt den heutigen Ablauf nicht). Dieselbe Regel gilt für
 * Suchschlüssel in Attributlisten ({@see test_date_lookups_in_attribute_lists_carry_no_time()}):
 * `firstOrCreate(['date' => now()])` findet auf MariaDB nie eine Zeile.
 *
 * Ortstag (MVP-1930): `now()`, `today()` und `Carbon::today()` nennen den
 * UTC-Tag. Zwischen 0 und 2 Uhr Ortszeit ist der noch gestern: „überfällig“
 * kippt zu spät, „gültig bis“ hält einen Tag zu lang. Als Grenze an einer
 * DATE-Spalte zählt deshalb nur `Tz::today()`
 * ({@see test_date_column_bounds_use_the_local_day()}), direkt im Aufruf und in
 * einer Variablen derselben Methode.
 *
 * Erkennungsgrenze: DATE-Spalten sind die Namen, die im Schema-Dump DATE und
 * nirgends DATETIME/TIMESTAMP/VARCHAR sind (darunter `expected_at`,
 * `expiration_at`, `follow_up_at`), dazu Namen auf `date`/`_date`/`_on` und
 * {@see self::MIXED_DATE_COLUMNS}. Nicht gesehen werden Namen, die je Tabelle
 * DATE oder Zeitstempel sind (`due_at`, `expires_at`, `checked_at`,
 * `applied_at`, `fulfilled_at`, `left_at`): der Scan kennt die Tabelle einer
 * Abfrage nicht, und die Zeitstempel-Nutzung überwiegt. Ebenso wenig
 * Spaltennamen in Variablen und rohes SQL. In Attributlisten bleibt ein
 * Tagestext ungeprüft: zum Cast `date` gehört ein Zeitobjekt auf Tagesanfang,
 * zum Cast `date:Y-m-d` mit roh gespeichertem Text der Text — welcher Cast
 * gilt, liest der Scan nicht. Wer beide Formen treffen muss, sucht mit
 * `whereBetween($spalte, DateRange::days($tag, $tag))`.
 */
class DateStringBoundRuleTest extends TestCase {
    use ScansSourceTree;

    /**
     * Bewusst nicht erfasste Pfade: Präfix → Begründung.
     *
     * @var array<string, string>
     */
    private const array ALLOW_LIST = [
        // Das Altsystem-Modul wird abgelöst, nicht migriert; seine Abfragen
        // laufen gegen die Legacy-Verbindung und nie gegen SQLite.
        'app/Legacy/' => 'Altsystem-Modul: wird abgelöst, nicht umgestellt.',
    ];

    /**
     * Dateien, in denen ein Name aus {@see self::MIXED_DATE_COLUMNS} eine
     * DATETIME-Spalte meint: Pfad → Begründung.
     *
     * @var array<string, string>
     */
    private const array DATETIME_ALLOW_LIST = [
        'app/Models/Time/PresenceStatus.php' => 'presence_statuses.valid_until ist DATETIME (Status mit Uhrzeit).',
        'app/Services/Attendance/PresenceStatusService.php' => 'presence_statuses.valid_until ist DATETIME (Status mit Uhrzeit).',
        // Befristete Vertretung (MVP-2089): gespeichert ist das Ende des Ortstags der Organisation in UTC,
        // damit die Zugriffsentscheidung auch im Queue-Worker ohne Organisationskontext stimmt.
        'app/Models/MailClient/MailAccountMember.php' => 'mail_account_members.valid_until ist DATETIME: Ende des Ortstags in UTC (MVP-2089).',
        'app/Models/Calendar/CalendarShare.php' => 'calendar_shares.valid_until ist DATETIME: Ende des Ortstags in UTC (MVP-2089).',
    ];

    /**
     * Namen, die in einer Tabelle DATE und in einer anderen DATETIME sind und
     * trotzdem geprüft werden, weil die DATE-Nutzung überwiegt.
     *
     * @var list<string>
     */
    private const array MIXED_DATE_COLUMNS = ['valid_until', 'scheduled_for', 'submission_deadline'];

    /** Bloßes „jetzt“ ohne weitere Rechnung: als Tagesgrenze trägt es die Uhrzeit des Aufrufs. */
    private const string BARE_NOW = '/^(?:now\\(\\)|\\\\?(?:Illuminate\\\\Support\\\\|Carbon\\\\)?Carbon(?:Immutable)?::now\\(\\))$/';

    /** Heute als UTC-Tag; Aufrufe an einer Klasse oder Instanz (`Tz::today()`, `$this->today()`) zählen nicht. */
    private const string UTC_TODAY = '/(?<![\w:>$])(?:now|today)\(\)|\bCarbon(?:Immutable)?::(?:now|today|tomorrow|yesterday)\(\)/';

    /**
     * Grenze aus dem UTC-Tag bewusst: Pfad → Begründung.
     *
     * @var array<string, string>
     */
    private const array UTC_DAY_ALLOW_LIST = [
        'app/Console/Commands/Billing/SeedQueryLoadCommand.php' => 'Messdaten: der Zeitraum ist beliebig.',
        'app/Console/Commands/Finance/SeedAccountingLoadCommand.php' => 'Messdaten: der Zeitraum ist beliebig.',
        'app/Console/Commands/Reselling/ResaleImportIncomingCommand.php' => 'Rückblick über ein Jahr; der Tag an der Grenze entscheidet nichts.',
        'app/Http/Controllers/Reporting/' => 'Rückfall von Carbon::create(), das bei gültigem Jahr und Monat nie null liefert.',
        'app/Plugins/DatevOnline/Services/DatevDocumentUploader.php' => 'Rückfall ohne Verbindungszeitpunkt; sonst zählt der gespeicherte Zeitstempel.',
        'app/Plugins/RemoteSupport/Console/MergeSessionsCommand.php' => 'Rückblick über Tage; der Tag an der Grenze entscheidet nichts.',
        'app/Services/Metrics/OperationsMetricsService.php' => 'Zähler je UTC-Tag: geschrieben und gelesen wird derselbe Tag, ohne Bezug zu einer Frist.',
        'app/Services/Tenders/TenderNoticeImporter.php' => 'Aufräumgrenze über Monate, gemeinsam mit einer DATETIME-Spalte.',
    ];

    /** „Jetzt“ irgendwo im Ausdruck, ohne dass er auf einen Tag gebracht wird. */
    private const string TIMED_NOW = '/\\bnow\\(/';

    private const string DAY_ALIGNED = '/startOf|endOf|today\\(|->toDateString\\(|->format\\(|DateRange::/';

    /** Aufrufe, deren erstes Argument als Suchschlüssel in ein `WHERE spalte = wert` geht. */
    private const string ATTRIBUTE_LOOKUP = '/(?:->|::)(?:firstOrCreate|updateOrCreate|firstOrNew|createOrFirst|updateOrInsert|firstWhere|(?:or)?[wW]here)\\s*\\(\\s*\\[/';

    /** Grenze, die im Aufruf selbst als Carbon-Wert bzw. Zeitstempel erkennbar ist. */
    private const string CARBON_BOUND = '/\\bnow\\(|\\btoday\\(|\\bCarbon(?:Immutable)?::|->startOfDay\\(\\)|->endOfDay\\(\\)|->toDateTimeString\\(\\)/';

    /**
     * Verbotene Muster (je Zeile, Kommentare entfernt). `whereDate`-Zeilen
     * sind ausgenommen: `DATE(spalte)` normalisiert beide Seiten — dafür
     * gilt die (fallende) Baseline in {@see WhereDateRuleTest}.
     *
     * @var array<string, string> Regex → Kurzbeschreibung
     */
    private const array FORBIDDEN = [
        '/->(?:or)?[wW]hereBetween\s*\(.*(?:->toDateString\(\)|->format\(\'Y-m-d\'\))\s*\]/' => 'BETWEEN-Obergrenze als Y-m-d-String',
        '/\'(?:<=|>)\'\s*,\s*.*(?:->toDateString\(\)|->format\(\'Y-m-d\'\))/' => "'<='/'>' gegen Y-m-d-String",
        '/->(?:or)?[wW]here\s*\(\s*\'[A-Za-z0-9_.]+\'\s*,\s*[^\',\n][^,\n]*(?:->toDateString\(\)|->format\(\'Y-m-d\'\))\s*\)/' => 'Gleichheit gegen Y-m-d-String',
    ];

    public function test_no_date_string_upper_bounds(): void {
        $violations = [];

        foreach ($this->phpFiles('app') as $file) {
            $relative = $this->relativePath($file);
            if ($this->isAllowListed($relative, self::ALLOW_LIST)) {
                continue;
            }

            foreach (explode("\n", $this->sourceKeepingLines($file)) as $index => $line) {
                if (stripos($line, 'whereDate') !== false) {
                    continue;
                }
                foreach (self::FORBIDDEN as $pattern => $label) {
                    if (preg_match($pattern, $line) === 1) {
                        $violations[] = sprintf('%s:%d — %s', $relative, $index + 1, $label);
                    }
                }
            }
        }

        sort($violations);

        $this->assertSame([], $violations, "Y-m-d-String-Obergrenze auf einer Datumsspalte gefunden.\n"
            . "SQLite (CI) vergleicht Strings; der date-Cast speichert `Y-m-d 00:00:00` —\n"
            . "der Grenztag fällt dort stillschweigend aus der Menge. Stattdessen:\n"
            . "  Bereich        → ->whereBetween(\$spalte, DateRange::days(\$from, \$to))\n"
            . "  obere Grenze   → ->where(\$spalte, '<', DateRange::dayAfter(\$to))\n"
            . "  Tagesgleichheit→ ->whereBetween(\$spalte, DateRange::days(\$tag, \$tag))\n\n"
            . implode("\n", $violations));
    }

    public function test_date_column_bounds_use_date_range(): void {
        $columns = $this->dateColumns();
        $violations = [];

        foreach ($this->phpFiles('app') as $file) {
            $relative = $this->relativePath($file);
            if ($this->isAllowListed($relative, self::ALLOW_LIST) || $this->isAllowListed($relative, self::DATETIME_ALLOW_LIST)) {
                continue;
            }

            $source = $this->sourceKeepingLines($file);
            if (preg_match_all('/(?:->|::)(?:or)?[wW]here(Not)?(Between)?\s*\(/', $source, $calls, PREG_OFFSET_CAPTURE | PREG_SET_ORDER) === 0) {
                continue;
            }
            foreach ($calls as $call) {
                $arguments = $this->callArguments($source, $call[0][1] + strlen($call[0][0]));
                if (count($arguments) < 2 || ! $this->isDateColumn($arguments[0], $columns)) {
                    continue;
                }
                $label = $this->unsafeBound($arguments, ($call[2][0] ?? '') !== '');
                if ($label !== null) {
                    $violations[] = sprintf('%s:%d — %s an %s', $relative, $this->lineOf($source, $call[0][1]), $label, $arguments[0]);
                }
            }
        }

        sort($violations);

        $this->assertSame([], $violations, "Grenze an einer DATE-Spalte ohne DateRange gefunden.\n"
            . "Ein Y-m-d-Text in einer Variablen schließt auf SQLite (CI) den Grenztag aus;\n"
            . "der Scan sieht den Typ der Variablen nicht. Stattdessen:\n"
            . "  Bereich        → ->whereBetween(\$spalte, DateRange::days(\$from, \$to))\n"
            . "  bis einschl.   → ->where(\$spalte, '<', DateRange::dayAfter(\$to))\n"
            . "  nach dem Tag   → ->where(\$spalte, '>=', DateRange::dayAfter(\$tag))\n"
            . "  Tagesgleichheit→ ->whereBetween(\$spalte, DateRange::days(\$tag, \$tag))\n"
            . "DATETIME-Spalte mit einem Namen aus MIXED_DATE_COLUMNS → DATETIME_ALLOW_LIST mit Grund.\n\n"
            . implode("\n", $violations));
    }

    public function test_date_column_bounds_use_the_local_day(): void {
        $columns = $this->dateColumns();
        $violations = [];
        $checked = 0;

        foreach ($this->phpFiles('app') as $file) {
            $relative = $this->relativePath($file);
            if ($this->isAllowListed($relative, self::ALLOW_LIST) || $this->isAllowListed($relative, self::DATETIME_ALLOW_LIST) || $this->isAllowListed($relative, self::UTC_DAY_ALLOW_LIST)) {
                continue;
            }

            $source = $this->sourceKeepingLines($file);
            if (preg_match_all('/(?:->|::)(?:or)?[wW]here(?:Not|Date)?(?:Between)?\s*\(/', $source, $calls, PREG_OFFSET_CAPTURE) === 0) {
                continue;
            }
            foreach ($calls[0] as [$match, $offset]) {
                $arguments = $this->callArguments($source, $offset + strlen($match));
                if (count($arguments) < 2 || ! $this->isDateColumn($arguments[0], $columns)) {
                    continue;
                }
                $checked++;
                $bound = implode(', ', array_slice($arguments, 1));
                if (preg_match('/^(?:static\s+)?(?:fn|function)\b/', $bound) !== 1 && $this->usesUtcDay($bound, $source, $offset)) {
                    $violations[] = sprintf('%s:%d — %s gegen %s', $relative, $this->lineOf($source, $offset), $arguments[0], $bound);
                }
            }
        }

        sort($violations);

        $this->assertGreaterThan(300, $checked, 'Der Scan findet kaum noch Vergleiche — Muster umgebaut?');
        $this->assertSame([], $violations, "Grenze aus dem UTC-Tag an einer DATE-Spalte gefunden.\n"
            . "Zwischen 0 und 2 Uhr Ortszeit ist der UTC-Tag noch gestern. Stattdessen Tz::today(), im\n"
            . "Lauf über eine genannte Organisation Tz::today(\$organization):\n"
            . "  überfällig   → ->where(\$spalte, '<', DateRange::day(Tz::today()))\n"
            . "  gültig bis   → ->where(\$spalte, '>=', DateRange::day(Tz::today()))\n"
            . "  in n Tagen   → ->whereBetween(\$spalte, DateRange::days(Tz::today(), Tz::today()->addDays(\$n)))\n\n"
            . implode("\n", $violations));
    }

    /** Der UTC-Tag im Ausdruck selbst oder in einer Variablen, die dieselbe Methode zuletzt so belegt hat. */
    private function usesUtcDay(string $expression, string $source, int $offset, int $depth = 0): bool {
        // Über Tz bezogen oder umgerechnet (`$now->copy()->setTimezone(Tz::current())`): Ortstag.
        if (str_contains($expression, 'Tz::')) {
            return false;
        }
        if (preg_match(self::UTC_TODAY, $expression) === 1) {
            return true;
        }
        if ($depth > 2 || preg_match_all('/\$(\w+)/', $expression, $variables) === 0) {
            return false;
        }

        $before = substr($source, 0, $offset);
        $method = preg_match_all('/\bfunction\s+\w+\s*\(/', $before, $starts, PREG_OFFSET_CAPTURE) > 0 ? end($starts[0])[1] : 0;
        foreach (array_unique($variables[1]) as $variable) {
            if ($variable === 'this' || preg_match_all('/\$' . $variable . '\s*(?:\?\?)?=(?![=>])([^;{]*);/', substr($before, $method), $assignments, PREG_OFFSET_CAPTURE) === 0) {
                continue;
            }
            [$value, $position] = end($assignments[1]);
            if ($this->usesUtcDay($value, $source, $method + $position, $depth + 1)) {
                return true;
            }
        }

        return false;
    }

    /** Gegenprobe: Die Erkennung sieht beide Formen und hält Tz, Objektmethoden und spätere Zuweisungen auseinander. */
    public function test_the_local_day_check_sees_both_forms(): void {
        $found = fn (string $body): bool => $this->usesUtcDay('DateRange::day($day)', $body, strlen($body));

        $this->assertTrue($this->usesUtcDay("'<', DateRange::day(now())", '', 0));
        $this->assertTrue($this->usesUtcDay("'<', \\Carbon\\CarbonImmutable::today()->addDays(3)", '', 0));
        $this->assertFalse($this->usesUtcDay("'<', Tz::today()->addDays(3)", '', 0));
        $this->assertFalse($this->usesUtcDay("'<', \$this->today()", '', 0));
        $this->assertTrue($found('function a() { $day = now()->toDateString(); '));
        $this->assertTrue($found('function a() { $today = Carbon::today(); $day = $today->addDays(2); '));
        $this->assertFalse($found('function a() { $day = now(); } function b() { $day = Tz::today(); '));
        $this->assertFalse($found('function a() { $day = now(); } function b($day) { '));
    }

    public function test_date_lookups_in_attribute_lists_carry_no_time(): void {
        $columns = $this->dateColumns();
        $violations = [];

        foreach ($this->phpFiles('app') as $file) {
            $relative = $this->relativePath($file);
            if ($this->isAllowListed($relative, self::ALLOW_LIST) || $this->isAllowListed($relative, self::DATETIME_ALLOW_LIST)) {
                continue;
            }

            $source = $this->sourceKeepingLines($file);
            if (preg_match_all(self::ATTRIBUTE_LOOKUP, $source, $calls, PREG_OFFSET_CAPTURE) === 0) {
                continue;
            }
            foreach ($calls[0] as [$match, $offset]) {
                foreach ($this->callArguments($source, $offset + strlen($match), ']') as $pair) {
                    if (preg_match('/^([\'"](?:\w+\.)?\w+[\'"])\s*=>\s*(.+)$/s', $pair, $parts) !== 1 || ! $this->isDateColumn($parts[1], $columns)) {
                        continue;
                    }
                    if (preg_match(self::TIMED_NOW, $parts[2]) === 1 && preg_match(self::DAY_ALIGNED, $parts[2]) !== 1) {
                        $violations[] = sprintf('%s:%d — Suchschlüssel %s mit Uhrzeit', $relative, $this->lineOf($source, $offset), $parts[1]);
                    }
                }
            }
        }

        sort($violations);

        $this->assertSame([], $violations, "Suchschlüssel an einer DATE-Spalte mit Uhrzeit gefunden.\n"
            . "`WHERE datum = 'Y-m-d 10:23:45'` trifft auf MariaDB nie: die Zeile wird jedes Mal neu angelegt.\n"
            . "Stattdessen den Tag übergeben: now()->startOfDay() bzw. CarbonImmutable::today();\n"
            . "muss die Suche roh gespeicherten Text und Zeitobjekte treffen:\n"
            . "  ->whereBetween(\$spalte, DateRange::days(\$tag, \$tag))->first()\n\n"
            . implode("\n", $violations));
    }

    /**
     * @param  list<string>  $arguments
     */
    private function unsafeBound(array $arguments, bool $between): ?string {
        if ($between) {
            $range = $arguments[1];
            if (str_contains($range, 'DateRange::')) {
                return null;
            }
            $bounds = str_starts_with($range, '[') ? $this->callArguments($range, 1, ']') : [];
            if (count($bounds) === 2 && preg_match(self::BARE_NOW, $bounds[0]) === 1) {
                return 'BETWEEN ab now(): der heutige Tag fällt heraus, DateRange::days() nehmen';
            }

            return count($bounds) === 2 && $this->isSafeBound($bounds[1]) ? null : 'BETWEEN ohne DateRange::days()';
        }

        if (count($arguments) === 2) {
            // Closure, Unterabfrage oder Operator ohne Wert sind kein Tagesvergleich.
            return preg_match('/^(?:static\s+)?(?:fn|function)\b/', $arguments[1]) === 1 || $this->isSafeBound($arguments[1])
                ? null
                : 'Gleichheit ohne DateRange::days()';
        }

        // Untergrenze bzw. „vor heute“ gegen die Uhrzeit des Aufrufs: der heutige Tag kippt auf die falsche Seite.
        if (preg_match('/^[\'"](>=|<)[\'"]$/', $arguments[1], $operator) === 1) {
            return preg_match(self::BARE_NOW, $arguments[2]) === 1
                ? sprintf("'%s' gegen now(): Tagesgrenze mit Uhrzeit, DateRange::day()/dayAfter() nehmen", $operator[1])
                : null;
        }

        if (preg_match('/^[\'"](<=|>|=|!=|<>)[\'"]$/', $arguments[1], $operator) !== 1) {
            return null;
        }

        return $this->isSafeBound($arguments[2]) ? null : sprintf("'%s' ohne DateRange", $operator[1]);
    }

    private function isSafeBound(string $bound): bool {
        if (str_contains($bound, 'DateRange::') || strtolower($bound) === 'null') {
            return true;
        }

        return preg_match('/->toDateString\(|->format\(/', $bound) !== 1 && preg_match(self::CARBON_BOUND, $bound) === 1;
    }

    /**
     * Argumente eines Aufrufs ab der öffnenden Klammer, auf oberster Ebene
     * getrennt; Zeichenketten und Verschachtelung bleiben ganz.
     *
     * @return list<string>
     */
    private function callArguments(string $source, int $offset, string $close = ')'): array {
        $arguments = [];
        $current = '';
        $depth = 0;
        $length = strlen($source);

        for ($i = $offset; $i < $length; $i++) {
            $char = $source[$i];
            if ($char === "'" || $char === '"') {
                $end = $i + 1;
                while ($end < $length && $source[$end] !== $char) {
                    $end += $source[$end] === '\\' ? 2 : 1;
                }
                $current .= substr($source, $i, $end - $i + 1);
                $i = $end;

                continue;
            }
            if ($depth === 0 && $char === $close) {
                break;
            }
            if ($depth === 0 && $char === ',') {
                $arguments[] = trim($current);
                $current = '';

                continue;
            }
            $depth += match ($char) {
                '(', '[', '{' => 1,
                ')', ']', '}' => -1,
                default => 0,
            };
            $current .= $char;
        }
        if (trim($current) !== '') {
            $arguments[] = trim($current);
        }

        return $arguments;
    }

    /**
     * Namen aus dem Schema-Dump: `date` = geprüfte DATE-Spalten, `other` = Namen,
     * die der Dump nur mit anderem Typ kennt (der Suffix-Rückfall gilt dann nicht).
     *
     * @return array{date: array<string, true>, other: array<string, true>}
     */
    private function dateColumns(): array {
        $date = [];
        $other = [];
        foreach ($this->schemaTables() as $table) {
            foreach ($table['columns'] as $name => $definition) {
                if (preg_match('/^date\b/i', $definition) === 1) {
                    $date[$name] = true;
                } else {
                    $other[$name] = true;
                }
            }
        }

        return [
            'date' => array_diff_key($date, $other) + array_fill_keys(self::MIXED_DATE_COLUMNS, true),
            'other' => array_diff_key($other, $date),
        ];
    }

    /**
     * @param  array{date: array<string, true>, other: array<string, true>}  $columns
     */
    private function isDateColumn(string $argument, array $columns): bool {
        if (preg_match('/^[\'"](?:\w+\.)?(\w+)[\'"]$/', $argument, $match) !== 1) {
            return false;
        }
        $name = $match[1];

        return isset($columns['date'][$name])
            || (! isset($columns['other'][$name]) && preg_match('/(?:^|_)date$|_on$/', $name) === 1);
    }

    /**
     * Quelltext ohne Kommentare, Zeilen bleiben — stripComments() entfernt
     * Blockkommentare samt Umbrüchen und verschöbe die Zeilennummern.
     */
    private function sourceKeepingLines(string $file): string {
        $source = (string) preg_replace_callback(
            '~/\*.*?\*/~s',
            static fn (array $m): string => str_repeat("\n", substr_count($m[0], "\n")),
            (string) file_get_contents($file),
        );

        return (string) preg_replace('~^\s*(//|#(?!\[)).*$~m', '', $source);
    }
}
