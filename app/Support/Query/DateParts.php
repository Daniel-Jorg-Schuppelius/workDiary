<?php
/*
 * Created on   : Tue Sep 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : DateParts.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Support\Query;

use App\Support\Tz;
use Carbon\{CarbonImmutable, CarbonInterface};
use DateTimeZone;
use Illuminate\Support\Facades\DB;

/** SQL-Ausdrücke für Datumsteile, die MariaDB und SQLite gleich verstehen. */
final class DateParts {
    /**
     * Jahr und Monat einer Datumsspalte als Ganzzahl (für GROUP BY).
     *
     * @param  literal-string  $column  fester Spaltenname (nie Nutzereingabe — selectRaw)
     * @return array{0: literal-string, 1: literal-string}
     */
    public static function yearMonth(string $column): array {
        return in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)
            ? ["YEAR({$column})", "MONTH({$column})"]
            : ["CAST(strftime('%Y', {$column}) AS INTEGER)", "CAST(strftime('%m', {$column}) AS INTEGER)"];
    }

    /**
     * Ortstag eines in UTC gespeicherten Zeitpunkts (`Y-m-d`), für Werte im genannten Zeitraum (MVP-1925). `DATE()`
     * allein bildet den UTC-Tag: ein Eintrag um 00:30 zählte zum Vortag. Die Verschiebung steht als Sekundenzahl je
     * Sommer-/Winterzeitabschnitt im Ausdruck, weil SQLite keine Zeitzonen und MariaDB sie nur mit geladenen Tabellen kennt.
     *
     * @param  literal-string  $column  fester Spaltenname (nie Nutzereingabe)
     * @return literal-string
     */
    public static function localDay(string $column, CarbonInterface $from, CarbonInterface $to): string {
        $first = max($from->getTimestamp(), (int) CarbonImmutable::parse('2000-01-01')->getTimestamp()) - 2 * 86400;
        $last = min($to->getTimestamp(), (int) CarbonImmutable::now()->addYears(5)->getTimestamp()) + 2 * 86400;
        $zone = new DateTimeZone(Tz::current());
        // Der erste Eintrag ist der Abschnitt am Anfang, jeder weitere eine Umstellung.
        $sections = $zone->getTransitions($first, max($first, $last)) ?: [];

        $sql = '';
        foreach ($sections as $i => $section) {
            $next = $sections[$i + 1] ?? null;
            $day = self::shiftedDay($column, (int) $section['offset']);
            $sql .= $next !== null
                ? "WHEN {$column} < '" . gmdate('Y-m-d H:i:s', (int) $next['ts']) . "' THEN {$day} "
                : ($sql === '' ? $day : "ELSE {$day} END");
        }
        $sql = str_starts_with($sql, 'WHEN ') ? 'CASE ' . $sql : $sql;

        // @phpstan-ignore return.type (nur feste Spaltennamen, Zahlen und erzeugte Zeitstempel, siehe FeedProjection::columns())
        return $sql === '' ? self::shiftedDay($column, 0) : $sql;
    }

    private static function shiftedDay(string $column, int $seconds): string {
        return in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)
            ? "DATE(DATE_ADD({$column}, INTERVAL {$seconds} SECOND))"
            : "date({$column}, '{$seconds} seconds')";
    }
}
