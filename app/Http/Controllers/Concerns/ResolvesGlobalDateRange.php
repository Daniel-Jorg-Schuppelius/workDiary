<?php
/*
 * Created on   : Fri May 15 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ResolvesGlobalDateRange.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Http\Controllers\Concerns;

use App\Services\Calendar\CalendarPeriods;
use App\Services\UI\DateRangeContext;
use App\Support\{ChartBucket, Tz};
use Carbon\CarbonImmutable;
use CommonToolkit\Helper\Data\DateHelper;
use Illuminate\Http\Request;

/**
 * Zeitraum einer Seite: der in der Kopfzeile gewählte ({@see DateRangeContext}).
 * Seiten führen keine eigenen Von/Bis-, Monats- oder Jahresfelder; ein Zeitraum
 * in der Adresse (Lesezeichen, Sprung) gilt für Kopfzeile und Daten zugleich.
 */
trait ResolvesGlobalDateRange {
    /**
     * @return array{from: CarbonImmutable, to: CarbonImmutable, preset: string, effectivePreset: string, label: string, unit: string, isoWeekLabel: ?string}
     */
    protected function globalDateRange(): array {
        return app(DateRangeContext::class)->current();
    }

    /**
     * Normalisierte [von, bis]-Grenzen des Zeitraums der Kopfzeile:
     * Von am Tagesanfang, Bis am Tagesende.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    protected function globalDateRangeBounds(): array {
        $range = $this->globalDateRange();

        return [$range['from']->startOfDay(), $range['to']->endOfDay()];
    }

    /**
     * Wie {@see globalDateRangeBounds()}, für den Zeitraum in der Adresse eines übergebenen Requests.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    protected function resolveRange(Request $request): array {
        $range = DateRangeContext::fromQuery($request);

        return $range === null ? $this->globalDateRangeBounds() : [$range[0], $range[1]->endOfDay()];
    }

    /**
     * Jahr einer Jahresauswertung: das Jahr des Zeitraums der Kopfzeile, bei einem
     * Zeitraum über den Jahreswechsel das Jahr des Beginns. `?year=` (Lesezeichen,
     * Export) geht vor und steht dann auch in der Kopfzeile. Mit `$startMonth`
     * zählt das Geschäftsjahr, in das der Beginn fällt.
     */
    protected function yearInRange(Request $request, int $startMonth = 1): int {
        $bookmarked = DateRangeContext::yearFromQuery($request, $startMonth);
        if ($bookmarked !== null && DateRangeContext::fromQuery($request) === null) {
            app(DateRangeContext::class)->show(...$bookmarked);
        }
        $from = $this->globalDateRange()['from'];

        return $from->month >= $startMonth ? $from->year : $from->year - 1;
    }

    /** Monatserster einer Monatsauswertung: der Monat, in dem der Zeitraum beginnt; `?month=JJJJ-MM` geht vor. */
    protected function monthInRange(Request $request): CarbonImmutable {
        $bookmarked = DateRangeContext::monthFromQuery($request);
        if ($bookmarked !== null && DateRangeContext::fromQuery($request) === null) {
            app(DateRangeContext::class)->show(...$bookmarked);
        }

        return $this->globalDateRange()['from']->startOfMonth();
    }

    /** Stichtag einer Auswertung: der letzte Tag des Zeitraums, höchstens heute. */
    protected function asOfInRange(): CarbonImmutable {
        return $this->globalDateRange()['to']->startOfDay()->min(Tz::today());
    }

    /**
     * Tagesansicht: je Tag des Zeitraums ein Reiter, `?<key>=JJJJ-MM-TT` wählt ihn. Ein Tag außerhalb des
     * Zeitraums (Lesezeichen, Rücksprung) steht danach selbst in der Kopfzeile.
     *
     * @return array{0: CarbonImmutable, 1: array{tabs: list<array{key: string, label: string, hint: string|null, start: string, end: string}>, active: array{key: string, label: string, hint: string|null, start: string, end: string}, total: int}}
     */
    protected function dayInRange(Request $request, string $key): array {
        $raw = $request->query($key);
        $day = is_string($raw) && DateHelper::isDateTime($raw, 'Y-m-d') ? CarbonImmutable::parse($raw) : null;
        [$from, $to] = $this->globalDateRangeBounds();
        if ($day !== null && ! $day->betweenIncluded($from, $to)) {
            app(DateRangeContext::class)->show($day, $day);
            [$from, $to] = $this->globalDateRangeBounds();
        }
        $periods = CalendarPeriods::split(CalendarPeriods::VIEW_DAY, $from, $to, $day?->toDateString() ?? '');

        return [CarbonImmutable::parse($periods['active']['start']), $periods];
    }

    /**
     * Zeitraum aus frei benannten Parametern mit eigener Vorgabe, für Endpunkte
     * und Eingabeformulare, deren Zeitraum nicht der einer Seite ist
     * (Kalender-Feed mit `start`/`end`, Prüfungszeitraum der GoBD-Ausgabe).
     *
     * @param  callable(): array{0: CarbonImmutable, 1: CarbonImmutable}  $default
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    protected function resolveNamedRangeWithDefault(Request $request, string $fromKey, string $toKey, callable $default): array {
        if (! $request->filled($fromKey) && ! $request->filled($toKey)) {
            return $default();
        }

        [$defaultFrom, $defaultTo] = $default();

        try {
            $from = $request->filled($fromKey)
                ? CarbonImmutable::parse((string) $request->input($fromKey))->startOfDay()
                : $defaultFrom;
            $to = $request->filled($toKey)
                ? CarbonImmutable::parse((string) $request->input($toKey))->endOfDay()
                : $defaultTo;
        } catch (\Carbon\Exceptions\InvalidFormatException) {
            // Müll-Input (hand-editierte Bookmarks) → fachlicher Default statt 500.
            return $default();
        }

        if ($to->lessThan($from)) {
            [$from, $to] = [$to->startOfDay(), $from->endOfDay()];
        }

        return [$from, $to];
    }

    /**
     * Einzelner Datums-Parameter mit fachlichem Default statt 500 bei
     * Müll-Input (Vollscan 2026-08-23, B10 — z. B. `?day=` der Raumliste).
     *
     * @param  callable(): CarbonImmutable  $default
     */
    protected function resolveDateParam(Request $request, string $key, callable $default): CarbonImmutable {
        if (! $request->filled($key)) {
            return $default();
        }

        try {
            return CarbonImmutable::parse((string) $request->input($key));
        } catch (\Carbon\Exceptions\InvalidFormatException) {
            return $default();
        }
    }

    /**
     * Splits a date range into a list of months (Y-m keys) for tab navigation.
     *
     * @return list<array{key:string,year:int,month:int,label:string,shortLabel:string}>
     */
    protected function buildMonthsInRange(CarbonImmutable $from, CarbonImmutable $to): array {
        $months = [];
        $cursor = $from->startOfMonth();
        $end = $to->startOfMonth();
        while ($cursor->lte($end)) {
            $months[] = [
                'key' => $cursor->format('Y-m'),
                'year' => $cursor->year,
                'month' => $cursor->month,
                'label' => $cursor->translatedFormat('F Y'),
                'shortLabel' => $cursor->translatedFormat('M Y'),
            ];
            $cursor = $cursor->addMonth();
        }

        return $months;
    }

    /**
     * Einheit des global gewählten Zeitraums (Header-Widget) für adaptive
     * Diagramm-Granularität. Fällt bei fehlender Angabe auf 'custom' zurück.
     */
    protected function globalUnit(): string {
        $unit = $this->globalDateRange()['unit'];

        return $unit !== '' ? $unit : 'custom';
    }

    /**
     * Granularität für die Zeitachse eines Diagramms, abgeleitet aus dem global
     * gewählten Zeitraum ({@see ChartBucket::granularity()}). Die 'hour'-Stufe
     * wird auf 'day' reduziert: Report-Datensätze dieser Gruppe sind
     * datumsgenau (kein Tageszeit-Bezug), ein Ein-Tages-Zeitraum ergibt genau
     * einen Tages-Bucket.
     *
     * @return 'day'|'week'|'month'|'quarter'
     */
    protected function bucketGranularity(CarbonImmutable $from, CarbonImmutable $to, ?string $unit = null): string {
        $granularity = ChartBucket::granularity($unit ?? $this->globalUnit(), $from, $to);

        return $granularity === 'hour' ? 'day' : $granularity;
    }

    /**
     * Adaptive Zeit-Buckets für [von,bis] in der Granularität des global
     * gewählten Zeitraums (Tag→Tag, Woche→Tag, Monat/Quartal→Woche, Jahr→Monat,
     * mehrjährig→Quartal). Ersetzt {@see buildMonthsInRange()} für Diagramme,
     * die auf die Header-Zeitangabe reagieren. Reihenfolge ist sortierstabil,
     * Schlüssel entstehen über {@see ChartBucket::keyLabel()} — Aufrufer mappen
     * Einzeldaten mit demselben Aufruf auf den passenden Bucket-Schlüssel.
     *
     * @return list<array{key: string, label: string, shortLabel: string}>
     */
    protected function buildBucketsInRange(CarbonImmutable $from, CarbonImmutable $to, ?string $unit = null): array {
        $granularity = $this->bucketGranularity($from, $to, $unit);

        /** @var array<string, array{key: string, label: string, shortLabel: string}> $buckets */
        $buckets = [];
        for ($cursor = $from->startOfDay(); $cursor->lte($to); $cursor = $cursor->addDay()) {
            [$key, $label] = ChartBucket::keyLabel($granularity, $cursor);
            $buckets[$key] ??= ['key' => $key, 'label' => $label, 'shortLabel' => $label];
        }

        return array_values($buckets);
    }

    /**
     * Lokalisierte „je <Periode>"-Phrase für einen adaptiven Diagrammtitel
     * (Platzhalter `:per`), passend zur Granularität aus {@see bucketGranularity()}.
     */
    protected function periodPhrase(string $granularity): string {
        return match ($granularity) {
            'week' => __('je Woche'),
            'month' => __('je Monat'),
            'quarter' => __('je Quartal'),
            default => __('je Tag'),
        };
    }

    /**
     * Lokalisiertes Achswort (X-Achse) passend zur Granularität aus
     * {@see bucketGranularity()}.
     */
    protected function periodAxisLabel(string $granularity): string {
        return match ($granularity) {
            'week' => __('Woche'),
            'month' => __('Monat'),
            'quarter' => __('Quartal'),
            default => __('Tag'),
        };
    }
}
