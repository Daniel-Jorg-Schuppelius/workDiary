<?php
/*
 * Created on   : Mon Aug 25 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : DateRange.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Support\Query;

use App\Models\Platform\Organization;
use App\Support\Tz;
use Carbon\{CarbonImmutable, CarbonInterface};
use DateTimeInterface;
use Illuminate\Contracts\Database\Query\Builder;

/**
 * Indexfähige Datumsbereiche (Vollscan 2026-08-23, A8, MVP-722).
 *
 * `whereDate($spalte, …)` erzeugt `DATE(spalte) …` — eine Funktion auf der
 * Spalte. Auf DATETIME-/TIMESTAMP-Spalten fällt damit jeder Index aus;
 * gemessen an 50.000 `time_entries`: Zeitraumsumme 7,4 ms `type=ALL` gegenüber
 * 0,7 ms `type=range` nach der Umstellung.
 *
 * Zwei Fälle, zwei Methoden — die Unterscheidung ist die eigentliche Regel:
 *   - {@see whereDateBetween()} für DATE-Spalten (`booked_on`, `date`,
 *     `due_on`): Bereichsvergleich über die Tagesgrenzen, beide Tage
 *     einschließlich.
 *   - {@see whereTimestampBetween()} für DATETIME/TIMESTAMP (`start_at`,
 *     `created_at`): die Ortstage von/bis, ohne Funktion auf der Spalte. Für
 *     einseitige Vergleiche liefert {@see Tz::dayBounds()} dieselben Grenzen.
 *
 * SQLite-Falle bei Obergrenzen (CI-Testsuite läuft auf SQLite!): Eloquents
 * `date`-Cast speichert auch in DATE-Spalten `Y-m-d 00:00:00`, und SQLite
 * vergleicht Strings. `spalte <= 'Y-m-d'` schließt den Grenztag dort stillschweigend
 * aus ('2025-12-31 00:00:00' > '2025-12-31'), während MariaDB typisiert vergleicht.
 * Obergrenzen auf DATE-Spalten deshalb NIE mit `<=`/`>`/`=` gegen {@see day()}
 * formulieren, sondern halboffen gegen {@see dayAfter()} (`<` bzw. `>=`) oder für
 * BETWEEN gegen {@see dayEnd()} — beides liefert auf beiden Engines dieselbe Menge,
 * egal ob der gespeicherte Wert einen Zeitanteil trägt. Untergrenzen (`>=`
 * {@see day()}) und strikte `<` gegen {@see day()} sind auf beiden Engines korrekt.
 *
 * Zeitzonen-Semantik: Nur {@see whereTimestampBetween()} rechnet in Ortstage um.
 * {@see dayStart()}, {@see dayAfter()} und die Grenzen für DATE-Spalten entstehen
 * aus den übergebenen Werten; an Zeitstempeln bildeten sie den UTC-Tag.
 *
 * CommonToolkit hat bewusst keine Entsprechung: dessen `DateHelper` rechnet auf
 * DateTime-Werten, nicht auf Query-Buildern.
 */
final class DateRange {
    /** DATE-Spalte (ohne Zeitanteil), beide Grenzen einschließlich. */
    public static function whereDateBetween(Builder $query, string $column, DateTimeInterface|string $from, DateTimeInterface|string $to): void {
        $query->whereBetween($column, self::days($from, $to));
    }

    /**
     * Dieselbe Regel als Wertepaar — die fließende Form für Ketten:
     * `->whereBetween('date', DateRange::days($from, $to))`.
     *
     * Die Obergrenze ist {@see dayEnd()}, nicht {@see day()}: BETWEEN ist
     * beidseitig einschließend, und nur so bleibt der Grenztag auch auf SQLite
     * drin, wenn der `date`-Cast `Y-m-d 00:00:00` gespeichert hat (siehe
     * Klassen-Doc).
     *
     * @return array{0: string, 1: string}
     */
    public static function days(DateTimeInterface|string $from, DateTimeInterface|string $to): array {
        return [self::day($from), self::dayEnd($to)];
    }

    /** DATETIME-/TIMESTAMP-Spalte: die Ortstage von $from bis $to, beide einschließlich (MVP-1959). */
    public static function whereTimestampBetween(Builder $query, string $column, CarbonInterface|string $from, CarbonInterface|string $to, ?Organization $organization = null): void {
        $query->whereBetween($column, Tz::dayBounds($from, $to, $organization));
    }

    /** Monatsdatensätze (`period_year`/`period_month`), deren Monat von $from bis $to berührt wird. */
    public static function whereMonthsBetween(Builder $query, CarbonInterface $from, CarbonInterface $to): void {
        $query->whereRaw('(period_year * 12 + period_month) BETWEEN ? AND ?', [$from->year * 12 + $from->month, $to->year * 12 + $to->month]);
    }

    /** Tagesdatum als `Y-m-d` — Vergleichswert für DATE-Spalten. */
    public static function day(DateTimeInterface|string $value): string {
        return self::carbon($value)->format('Y-m-d');
    }

    /** Beginn des Tages als `Y-m-d 00:00:00` — untere Grenze auf DATETIME-Spalten. */
    public static function dayStart(DateTimeInterface|string $value): string {
        return self::carbon($value)->startOfDay()->format('Y-m-d H:i:s');
    }

    /**
     * Beginn des Folgetages — obere, AUSSCHLIESSENDE Grenze (`<` bzw. `>=`).
     * Auf DATETIME-Spalten wie auf DATE-Spalten die korrekte Obergrenze,
     * unabhängig davon, ob SQLite einen Zeitanteil mitgespeichert hat.
     */
    public static function dayAfter(DateTimeInterface|string $value): string {
        return self::carbon($value)->startOfDay()->addDay()->format('Y-m-d H:i:s');
    }

    /**
     * Ende des Tages als `Y-m-d 23:59:59` — obere, EINSCHLIESSENDE Grenze für
     * BETWEEN auf DATE-Spalten (gespeicherte Werte tragen höchstens Mitternacht
     * als Zeitanteil, siehe Klassen-Doc).
     */
    public static function dayEnd(DateTimeInterface|string $value): string {
        return self::carbon($value)->format('Y-m-d') . ' 23:59:59';
    }

    private static function carbon(DateTimeInterface|string $value): CarbonImmutable {
        return $value instanceof DateTimeInterface
            ? CarbonImmutable::instance($value)
            : CarbonImmutable::parse($value);
    }
}
