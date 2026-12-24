<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ObjectionAndDisclosureDeadlineTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Calendar;

use App\Services\Calendar\Filing\{FilingDeadlineCalculator, ObjectionDeadline};
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Einspruchsfrist (MVP-2070) und Offenlegung (MVP-2069, vier Monate MVP-2112) gegen die eingefrorenen
 * Fälle unter `tests/Fixtures/filing-deadlines` (Quellen dort).
 */
final class ObjectionAndDisclosureDeadlineTest extends TestCase {
    /** @return iterable<string, array{0: string, 1: string, 2: string, 3: string}> */
    public static function objectionCases(): iterable {
        foreach (require dirname(__DIR__, 2) . '/Fixtures/filing-deadlines/tax-notice-objection.php' as $case => $expected) {
            [$region, $posted] = explode('|', $case);
            [$notified, $due] = explode('|', $expected);
            yield $case => [$region, $posted, $notified, $due];
        }
    }

    #[DataProvider('objectionCases')]
    public function test_objection_deadline_matches_the_frozen_cases(string $region, string $posted, string $notified, string $due): void {
        $result = app(FilingDeadlineCalculator::class)->objection($region, CarbonImmutable::parse($posted));

        $this->assertSame($notified, $result->notifiedOn->toDateString(), 'Bekanntgabe');
        $this->assertSame($due, $result->dueOn->toDateString(), 'Fristende');
    }

    public function test_the_fiction_switches_from_three_to_four_days_on_new_year_2025(): void {
        $calculator = app(FilingDeadlineCalculator::class);

        $this->assertSame(3, $calculator->objection('Germany\Berlin', CarbonImmutable::parse('2024-12-31'))->fictionDays);
        $this->assertSame(4, $calculator->objection('Germany\Berlin', CarbonImmutable::parse('2025-01-01'))->fictionDays);
    }

    public function test_the_shift_names_weekend_and_holidays_for_the_explanation(): void {
        $calculator = app(FilingDeadlineCalculator::class);

        $newYear = $calculator->objection('Germany\Berlin', CarbonImmutable::parse('2025-11-27'));
        $this->assertSame([], $newYear->notifiedShift);
        $this->assertSame('2026-01-01', $newYear->dueBase->toDateString());
        $this->assertCount(1, $newYear->dueShift);
        $this->assertNotSame(ObjectionDeadline::WEEKEND, $newYear->dueShift[0]);

        $weekend = $calculator->objection('Germany\Berlin', CarbonImmutable::parse('2025-03-05'));
        $this->assertSame([ObjectionDeadline::WEEKEND], $weekend->notifiedShift);
    }

    /** @return iterable<string, array{0: int, 1: int, 2: int, 3: int, 4: string}> */
    public static function disclosureCases(): iterable {
        foreach (require dirname(__DIR__, 2) . '/Fixtures/filing-deadlines/annual-accounts-disclosure.php' as $case => $expected) {
            [$year, $monthDay, $months] = array_pad(explode('|', $case), 3, (string) FilingDeadlineCalculator::DISCLOSURE_MONTHS);
            [$month, $day] = array_map('intval', explode('-', $monthDay));
            yield $case => [(int) $year, $month, $day, (int) $months, $expected];
        }
    }

    #[DataProvider('disclosureCases')]
    public function test_disclosure_ends_after_the_months_of_the_balance_sheet_date_without_shift(int $year, int $month, int $day, int $months, string $expected): void {
        $calculator = app(FilingDeadlineCalculator::class);
        $balanceSheetDate = $calculator->balanceSheetDate($year, $month, $day);

        $this->assertSame($expected, $calculator->disclosure($balanceSheetDate, $months)->toDateString());
        if ($months === FilingDeadlineCalculator::DISCLOSURE_MONTHS) {
            $this->assertSame($expected, $calculator->disclosure($balanceSheetDate)->toDateString(), 'Vorgabe ein Jahr');
        }
    }
}
