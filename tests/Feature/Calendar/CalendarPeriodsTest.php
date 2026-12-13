<?php
/*
 * Created on   : Sun Dec 13 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : CalendarPeriodsTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Calendar;

use App\Services\Calendar\CalendarPeriods;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Reiter innerhalb des Zeitraums der Kopfzeile. */
class CalendarPeriodsTest extends TestCase {
    use RefreshDatabase;

    protected function setUp(): void {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-05-15 12:00:00'));
    }

    private static function day(string $day): CarbonImmutable {
        return CarbonImmutable::parse($day);
    }

    /** @return iterable<string, array{0: string, 1: string, 2: string}> */
    public static function defaultViews(): iterable {
        yield 'ein Tag' => ['2026-05-15', '2026-05-15', CalendarPeriods::VIEW_DAY];
        yield 'sieben Tage' => ['2026-05-11', '2026-05-17', CalendarPeriods::VIEW_WEEK];
        yield 'acht Tage' => ['2026-05-11', '2026-05-18', CalendarPeriods::VIEW_MONTH];
        yield 'ein Jahr' => ['2026-01-01', '2026-12-31', CalendarPeriods::VIEW_MONTH];
    }

    #[DataProvider('defaultViews')]
    public function test_default_view_follows_the_length_of_the_range(string $from, string $to, string $expected): void {
        $this->assertSame($expected, CalendarPeriods::defaultView(self::day($from), self::day($to)->endOfDay()));
    }

    public function test_months_are_whole_months_and_today_is_active(): void {
        $periods = CalendarPeriods::split(CalendarPeriods::VIEW_MONTH, self::day('2026-04-10'), self::day('2026-06-05'));

        $this->assertSame(['2026-04', '2026-05', '2026-06'], array_column($periods['tabs'], 'key'));
        $this->assertSame('2026-05', $periods['active']['key']);
        $this->assertSame(['2026-05-01', '2026-06-01'], [$periods['active']['start'], $periods['active']['end']]);
    }

    public function test_weeks_start_on_monday_and_cover_the_whole_range(): void {
        $periods = CalendarPeriods::split(CalendarPeriods::VIEW_WEEK, self::day('2026-05-01'), self::day('2026-05-31'));

        $this->assertSame(['2026-04-27', '2026-05-04', '2026-05-11', '2026-05-18', '2026-05-25'], array_column($periods['tabs'], 'key'));
        $this->assertSame('2026-05-11', $periods['active']['key']);
    }

    public function test_requested_period_wins_and_unknown_one_is_ignored(): void {
        $split = static fn (string $requested): string => CalendarPeriods::split(
            CalendarPeriods::VIEW_DAY,
            self::day('2026-05-14'),
            self::day('2026-05-16'),
            $requested,
        )['active']['key'];

        $this->assertSame('2026-05-16', $split('2026-05-16'));
        $this->assertSame('2026-05-15', $split('2027-01-01'));
        $this->assertSame('2026-05-15', $split(''));
    }

    public function test_range_without_today_starts_with_its_first_period(): void {
        $periods = CalendarPeriods::split(CalendarPeriods::VIEW_MONTH, self::day('2025-01-01'), self::day('2025-12-31'));

        $this->assertSame('2025-01', $periods['active']['key']);
    }

    public function test_list_is_clipped_to_the_range(): void {
        $periods = CalendarPeriods::split(CalendarPeriods::VIEW_LIST, self::day('2026-05-10'), self::day('2026-05-20'));

        $this->assertSame(['2026-05-10', '2026-05-21'], [$periods['active']['start'], $periods['active']['end']]);
    }

    public function test_long_ranges_keep_the_active_tab_visible(): void {
        $periods = CalendarPeriods::split(CalendarPeriods::VIEW_DAY, self::day('2026-01-01'), self::day('2026-12-31'), '2026-12-31');

        $this->assertSame(365, $periods['total']);
        $this->assertCount(CalendarPeriods::MAX_TABS, $periods['tabs']);
        $this->assertSame('2026-12-31', $periods['tabs'][CalendarPeriods::MAX_TABS - 1]['key']);
    }
}
