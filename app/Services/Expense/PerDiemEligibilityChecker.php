<?php
/*
 * Created on   : Fri May 22 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PerDiemEligibilityChecker.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Services\Expense;

use App\Enums\Expense\PerDiemTripStatus;
use App\Models\Travel\PerDiemTrip;
use App\Support\CarbonFmt;
use Carbon\{CarbonImmutable, CarbonPeriod};

/**
 * Dreimonatsfrist der Verpflegungspauschale (§ 9 Abs. 4a Satz 6 und 7 EStG, BMF vom 25.11.2020, Rz. 53 bis 55, MVP-1965).
 *
 *  - Ein Zeitraum, keine Anzahl Tage: drei Monate ab dem ersten Tag der Tätigkeit an derselben Tätigkeitsstätte.
 *  - Er beginnt erst mit einer Kalenderwoche mit mindestens drei Tagen dort.
 *  - Mindestens vier volle Wochen ohne einen Tag dort beginnen ihn neu, gleich aus welchem Grund.
 *  - Betrachtet wird rückblickend, also mit allen erfassten Reisen. Das Ergebnis ist ein Hinweis, es sperrt nichts.
 *
 * @phpstan-type LimitCheck array{eligible: bool, starts_on: CarbonImmutable|null, ends_on: CarbonImmutable|null, late_days: int, reason: string|null}
 */
class PerDiemEligibilityChecker {
    private const int MONTHS = 3;

    private const int DAYS_PER_WEEK = 3;

    private const int INTERRUPTION_DAYS = 28;

    /** @return LimitCheck */
    public function check(PerDiemTrip $trip): array {
        $key = (string) ($trip->workplace_key ?? mb_strtolower(trim((string) $trip->location)));
        $own = $this->daysOf($trip);
        $startsOn = $key === '' ? null : $this->startFor($own, $this->daysAt($trip, $key));
        if ($startsOn === null) {
            return ['eligible' => true, 'starts_on' => null, 'ends_on' => null, 'late_days' => 0, 'reason' => null];
        }

        $endsOn = $this->lastDay($startsOn);
        $late = count(array_filter($own, static fn (string $day): bool => $day > $endsOn->toDateString()));

        return [
            'eligible' => $late === 0,
            'starts_on' => $startsOn,
            'ends_on' => $endsOn,
            'late_days' => $late,
            'reason' => $late === 0 ? null : trans_choice('expenses.per_diem.limit.late', $late, [
                'location' => (string) $trip->location,
                'from' => CarbonFmt::fdate($startsOn),
                'until' => CarbonFmt::fdate($endsOn),
            ]),
        ];
    }

    /**
     * Alle Tage der Person an dieser Tätigkeitsstätte, auch die der geprüften Reise.
     *
     * @return list<string> aufsteigend, ohne Doppelte
     */
    private function daysAt(PerDiemTrip $trip, string $key): array {
        $days = $this->daysOf($trip);
        PerDiemTrip::query()
            ->where('user_id', $trip->user_id)
            ->where('workplace_key', $key)
            ->where('id', '!=', $trip->id ?? 0)
            ->where('status', '!=', PerDiemTripStatus::Cancelled->value)
            ->with(['days', 'user.organization'])
            ->orderBy('started_at')
            ->get()
            ->each(function (PerDiemTrip $other) use (&$days): void {
                array_push($days, ...$this->daysOf($other));
            });
        $days = array_values(array_unique($days));
        sort($days);

        return $days;
    }

    /**
     * Kalendertage einer Reise. Eine Nacht ohne Übernachtung ist ein Tag: der mit dem Satz, sonst der erste.
     *
     * @return non-empty-list<string>
     */
    private function daysOf(PerDiemTrip $trip): array {
        if ($trip->is_overnight === false) {
            $paid = [];
            foreach ($trip->days as $day) {
                if ($day->kind->isPaid()) {
                    $paid[] = $day->date->toDateString();
                }
            }

            return $paid !== [] ? $paid : [$trip->startDay()->toDateString()];
        }
        $days = [];
        foreach (CarbonPeriod::create($trip->startDay(), $trip->endDay()) as $day) {
            $days[] = $day->toDateString();
        }

        return $days !== [] ? $days : [$trip->startDay()->toDateString()];
    }

    /**
     * Beginn der Frist, in die die Reise fällt; ohne eine Woche mit drei Tagen läuft keine.
     *
     * @param  non-empty-list<string>  $own  Tage der Reise
     * @param  list<string>  $all  alle Tage an dieser Tätigkeitsstätte
     */
    private function startFor(array $own, array $all): ?CarbonImmutable {
        $segment = [];
        $previous = null;
        foreach ($all as $day) {
            // Vier Wochen ohne Tätigkeit: zwischen den beiden Tagen liegen mindestens 28 volle Tage.
            if ($previous !== null && CarbonImmutable::parse($previous)->diffInDays(CarbonImmutable::parse($day)) > self::INTERRUPTION_DAYS) {
                if (in_array($own[0], $segment, true)) {
                    break;
                }
                $segment = [];
            }
            $segment[] = $day;
            $previous = $day;
        }

        $weeks = [];
        foreach ($segment as $day) {
            $weeks[CarbonImmutable::parse($day)->format('o-W')][] = $day;
        }
        foreach ($weeks as $days) {
            if (count($days) >= self::DAYS_PER_WEEK) {
                return CarbonImmutable::parse($days[0]);
            }
        }

        return null;
    }

    /** Der Anfangstag zählt mit (§ 187 Abs. 2, § 188 Abs. 2 und 3 BGB): 1. April bis 30. Juni, 30. November bis Ende Februar. */
    private function lastDay(CarbonImmutable $startsOn): CarbonImmutable {
        $month = $startsOn->startOfMonth()->addMonths(self::MONTHS);

        return $month->addDays($startsOn->day - 2)->min($month->endOfMonth()->startOfDay());
    }
}
