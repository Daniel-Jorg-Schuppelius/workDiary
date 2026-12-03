<?php
/*
 * Created on   : Fri May 22 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PerDiemCalculator.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Services\Expense;

use App\Enums\Expense\PerDiemDayKind;
use App\Models\Travel\{PerDiemDay, PerDiemTrip};
use Carbon\{CarbonImmutable, CarbonInterface, CarbonPeriod};
use CommonToolkit\Enums\CurrencyCode;
use CommonToolkit\ValueObjects\Money;
use RuntimeException;

/**
 * Berechnung der Verpflegungsmehraufwendungen (DE BMF).
 *
 *  - Mehrtagesreise: Anreisetag = partial, volle Zwischentage = full, Abreisetag = partial.
 *  - Eintagesreise: nur wenn Abwesenheit > 8 h (DE) → partial.
 *  - Über Mitternacht ohne Übernachtung: {@see PerDiemCalculator::withoutOvernight()}.
 *  - Mahlzeitenkürzung vom DE-Volltagessatz: Frühstück 20 %, Mittag/Abend je 40 %.
 *  - Übernachtungspauschale (overnight) wird hier NICHT additiv hinzugefügt;
 *    sie wird optional in einer separaten Position oder auf dem Trip aggregiert.
 */
class PerDiemCalculator {
    /** Ein Teiltag setzt mehr als 8 Stunden voraus (§ 9 Abs. 4a Satz 3 Nr. 3 EStG). */
    private const int PARTIAL_DAY_MINUTES = 480;

    private const int FULL_DAY_MINUTES = 1440;

    public function __construct(private readonly PerDiemRateLookup $rates) {}

    /**
     * Erzeugt PerDiemDay-Einträge (unsaved) für einen Trip anhand seines Zeitraums.
     *
     *  - Berücksichtigt accommodation_provided NICHT für Mahlzeiten (separat zu pflegen).
     *  - Erkennt Eintages- vs. Mehrtagesreise anhand started_at/ended_at.
     *  - Wirft RuntimeException, wenn für einen Tag kein passender Satz hinterlegt ist.
     *
     * @return list<PerDiemDay>
     */
    public function buildDays(PerDiemTrip $trip): array {
        // Reisetage sind LOKALE Kalendertage: UTC-Zeitpunkte erst umrechnen, sonst wird eine Eintagesreise
        // 00:30–09:30 lokal (UTC über Mitternacht) zur überhöhten Mehrtagesreise (Whitebox 2026-07-10, Z2).
        $start = CarbonImmutable::parse($trip->started_at);
        $end = CarbonImmutable::parse($trip->ended_at);

        if ($end->lessThan($start)) {
            throw new RuntimeException('Ende der Reise liegt vor dem Beginn.');
        }

        $zone = $trip->zone();
        $startDate = $trip->startDay();
        $endDate = $trip->endDay();
        $isSingleDay = $startDate->equalTo($endDate);

        // Vergangene Stunden, nicht Wandzeit: In der Nacht der Zeitumstellung sind es eine mehr oder weniger.
        if ($isSingleDay && $start->diffInMinutes($end) <= self::PARTIAL_DAY_MINUTES) {
            return [];
        }

        $days = [];
        $minutes = [];
        /** @var CarbonInterface $cursor */
        foreach (CarbonPeriod::create($startDate, $endDate) as $cursor) {
            $date = CarbonImmutable::parse($cursor);
            $midnight = CarbonImmutable::parse($date->toDateString(), $zone);
            $nextMidnight = $midnight->addDay();
            $minutes[] = $start->max($midnight)->diffInMinutes($end->min($nextMidnight));
            $kind = match (true) {
                // 0 bis 24 Uhr unterwegs ist ein voller Tag, auch am Rand der Reise (§ 9 Abs. 4a Satz 3 Nr. 1 EStG).
                $start->lessThanOrEqualTo($midnight) && $end->greaterThanOrEqualTo($nextMidnight) => PerDiemDayKind::FullDay,
                $isSingleDay => PerDiemDayKind::SingleDay,
                $date->equalTo($startDate) => PerDiemDayKind::DepartureDay,
                default => PerDiemDayKind::ReturnDay,
            };
            $days[] = $this->buildDay($trip, $date, $kind);
        }

        if ($trip->is_overnight === false && ! $isSingleDay) {
            $this->withoutOvernight($days, $minutes);
        }
        $this->recalculateDays($days);

        return $days;
    }

    /**
     * Über Mitternacht ohne Übernachtung (§ 9 Abs. 4a Satz 3 EStG, MVP-1962): Nummer 2 (An- und Abreisetag) scheidet aus.
     * Zwei Betrachtungen stehen zur Wahl (BMF vom 25.11.2020, Rz. 47, Beispiele 30 und 31), es gilt die günstigere:
     * je Kalendertag — oder, bei genau einer Mitternacht, beide Tage zusammen für den Tag mit der längeren Abwesenheit
     * (bei Gleichstand der erste); ab zusammen 24 Stunden ist das ein voller Tag.
     *
     * @param  list<PerDiemDay>  $days
     * @param  list<float>  $minutes  Abwesenheit je Tag
     */
    private function withoutOvernight(array $days, array $minutes): void {
        foreach ($days as $i => $day) {
            if ($day->kind !== PerDiemDayKind::FullDay && $minutes[$i] <= self::PARTIAL_DAY_MINUTES) {
                $day->kind = PerDiemDayKind::NoAllowance;
            }
        }

        $hasFullDay = array_any($days, static fn (PerDiemDay $day): bool => $day->kind === PerDiemDayKind::FullDay);
        $hasUnpaidDay = array_any($days, static fn (PerDiemDay $day): bool => ! $day->kind->isPaid());
        if (count($days) !== 2 || $hasFullDay || ! $hasUnpaidDay) {
            return; // Je Kalendertag ist nicht schlechter.
        }

        $total = $minutes[0] + $minutes[1];
        $longer = $minutes[0] >= $minutes[1] ? 0 : 1;
        $days[$longer]->kind = match (true) {
            $total >= self::FULL_DAY_MINUTES => PerDiemDayKind::FullDay,
            $total > self::PARTIAL_DAY_MINUTES => PerDiemDayKind::SingleDay,
            default => PerDiemDayKind::NoAllowance,
        };
    }

    /**
     * Rechnet alle Tage einer Reise neu. Steht bei zwei Tagen nur einem ein Satz zu, gilt er für die ganze Reise; dann
     * kürzen ihn auch die Mahlzeiten des anderen Tages (BMF vom 25.11.2020, Beispiel 49).
     *
     * @param  iterable<PerDiemDay>  $days
     */
    public function recalculateDays(iterable $days): void {
        $all = [...$days];
        $unpaid = array_values(array_filter($all, static fn (PerDiemDay $day): bool => ! $day->kind->isPaid()));
        $mealDays = count($all) === 2 && count($unpaid) === 1 ? $unpaid : [];
        foreach ($all as $day) {
            $this->recalculateDay($day, $day->kind->isPaid() ? $mealDays : []);
        }
    }

    /**
     * Berechnet alle Beträge einer einzelnen Day-Zeile neu (in-place).
     *
     * @param  list<PerDiemDay>  $mealDays  weitere Tage, deren Mahlzeiten diesen Satz kürzen
     */
    public function recalculateDay(PerDiemDay $day, array $mealDays = []): void {
        $rate = $day->rate ?? $this->rates->forOrFail(
            $day->country ?: 'DE',
            CarbonImmutable::parse($day->date),
        );
        $day->per_diem_rate_id = $rate->id;
        $day->country = $rate->country;
        $day->currency = $rate->currency;

        $base = match (true) {
            ! $day->kind->isPaid() => 0.0,
            $day->kind->usesFullDayAmount() => $rate->full_day_amount?->toFloat() ?? 0.0,
            default => $rate->partial_day_amount?->toFloat() ?? 0.0,
        };

        // Ohne eigenen Satz gibt es an diesem Tag nichts zu kürzen.
        $fullDay = $day->kind->isPaid() ? ($rate->full_day_amount?->toFloat() ?? 0.0) : 0.0;
        $meals = static fn (string $flag): int => count(array_filter([$day, ...$mealDays], static fn (PerDiemDay $d): bool => (bool) $d->{$flag}));
        $deductB = round($fullDay * 0.20, 2) * $meals('meal_breakfast');
        $deductL = round($fullDay * 0.40, 2) * $meals('meal_lunch');
        $deductD = round($fullDay * 0.40, 2) * $meals('meal_dinner');
        $deductTotal = round($deductB + $deductL + $deductD, 2);

        $amount = round(max(0.0, $base - $deductTotal), 2);

        $currency = $day->currency ?? CurrencyCode::Euro;
        $day->base_amount = Money::ofFloat($base, $currency);
        $day->deduction_breakfast = Money::ofFloat($deductB, $currency);
        $day->deduction_lunch = Money::ofFloat($deductL, $currency);
        $day->deduction_dinner = Money::ofFloat($deductD, $currency);
        $day->deductions_total = Money::ofFloat($deductTotal, $currency);
        $day->amount = Money::ofFloat($amount, $currency);
    }

    private function buildDay(PerDiemTrip $trip, CarbonImmutable $date, PerDiemDayKind $kind): PerDiemDay {
        $day = new PerDiemDay([
            'per_diem_trip_id' => $trip->id,
            'date' => $date->toDateString(),
            'kind' => $kind,
            'country' => $trip->country ?: 'DE',
            'currency' => 'EUR',
            'meal_breakfast' => false,
            'meal_lunch' => false,
            'meal_dinner' => false,
        ]);
        $day->setRelation('trip', $trip);

        return $day;
    }
}
