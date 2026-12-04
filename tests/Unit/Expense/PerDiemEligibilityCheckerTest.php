<?php
/*
 * Created on   : Fri Jul 10 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PerDiemEligibilityCheckerTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace Tests\Unit\Expense;

use App\Enums\Expense\PerDiemTripStatus;
use App\Models\Platform\User;
use App\Models\Travel\PerDiemTrip;
use App\Services\Expense\{PerDiemCalculator, PerDiemEligibilityChecker};
use Carbon\CarbonImmutable;
use Database\Seeders\PerDiemRateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/** Dreimonatsfrist nach § 9 Abs. 4a EStG und BMF vom 25.11.2020, Rz. 53 bis 55 (MVP-1965). */
class PerDiemEligibilityCheckerTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $user;

    protected function setUp(): void {
        parent::setUp();
        $this->seed(PerDiemRateSeeder::class);
        $this->setUpOrganization();
        $this->user = User::factory()->user()->create(['organization_id' => $this->organization->id]);
    }

    /** @param array<string, mixed> $attributes */
    private function trip(string $start, string $end, ?bool $overnight = null, array $attributes = []): PerDiemTrip {
        $trip = PerDiemTrip::create($attributes + [
            'organization_id' => $this->organization->id,
            'user_id' => $this->user->id,
            'country' => 'DE',
            'purpose' => 'Montage',
            'location' => 'Frankfurt',
            'workplace_key' => 'frankfurt',
            'started_at' => $start,
            'ended_at' => $end,
            'is_overnight' => $overnight,
        ]);
        $trip->days()->saveMany(app(PerDiemCalculator::class)->buildDays($trip));

        return $trip;
    }

    /** BMF vom 25.11.2020, Beispiel 39: arbeitstäglich ab 1. April, die Frist endet am 30. Juni. */
    public function test_the_limit_is_a_period_of_three_months(): void {
        foreach (['2027-04-01', '2027-04-05', '2027-04-12', '2027-04-19', '2027-04-26', '2027-05-10', '2027-05-24', '2027-06-14'] as $monday) {
            $this->days($monday, 2);
        }
        $first = $this->days('2027-04-01', 3);
        $check = app(PerDiemEligibilityChecker::class);

        $this->assertSame(['2027-04-01', '2027-06-30', 0], $this->limit($check->check($first)));
        $this->assertSame(['2027-04-01', '2027-06-30', 0], $this->limit($check->check($this->days('2027-06-28', 3))));
        // Montag, 28. Juni bis Freitag, 2. Juli: zwei Tage liegen danach.
        $over = $check->check($this->days('2027-06-28', 5));
        $this->assertSame(['2027-04-01', '2027-06-30', 2], $this->limit($over));
        $this->assertFalse($over['eligible']);
        $this->assertStringContainsString('2 Tage', (string) $over['reason']);
        $this->assertStringContainsString('30.06.2027', (string) $over['reason']);
    }

    /** Beispiel 39 und 40: höchstens zwei Tage je Woche lassen keine Frist laufen, erst ein dritter. */
    public function test_the_limit_starts_with_three_days_in_a_week(): void {
        foreach (range(0, 30) as $week) {
            $last = $this->days(CarbonImmutable::parse('2027-01-04')->addWeeks($week)->toDateString(), 2);
        }
        $check = app(PerDiemEligibilityChecker::class);
        $this->assertSame([null, null, 0], $this->limit($check->check($last)));

        $three = $this->days('2027-08-09', 3);
        $this->assertSame(['2027-08-09', '2027-11-08', 0], $this->limit($check->check($three)));
        // Danach wieder nur zwei Tage: Die Frist läuft weiter.
        foreach (['2027-08-23', '2027-09-06', '2027-09-20', '2027-10-04', '2027-10-18', '2027-11-01'] as $monday) {
            $this->days($monday, 2);
        }
        $this->assertSame(['2027-08-09', '2027-11-08', 2], $this->limit($check->check($this->days('2027-11-15', 2))));
    }

    /** Vier volle Wochen Pause beginnen neu, 27 Tage nicht. */
    public function test_four_full_weeks_without_a_visit_restart_the_limit(): void {
        $this->days('2027-03-01', 5); // bis Freitag, 5. März
        $check = app(PerDiemEligibilityChecker::class);

        $short = $this->days('2027-04-02', 1); // 6. März bis 1. April: 27 Tage
        $this->assertSame(['2027-03-01', '2027-05-31', 0], $this->limit($check->check($short)));
        $short->delete();

        $long = $this->days('2027-04-03', 3); // 28 Tage, dann Samstag bis Montag: zwei Tage je Woche
        $this->assertSame([null, null, 0], $this->limit($check->check($long)));
        $long->delete();

        $this->assertSame(['2027-04-05', '2027-07-04', 0], $this->limit($check->check($this->days('2027-04-05', 3))));
        // Die Frist davor bleibt, wie sie war.
        $this->assertSame('2027-03-01', $check->check(PerDiemTrip::query()->orderBy('started_at')->firstOrFail())['starts_on']?->toDateString());
    }

    /** Fristende nach § 188 Abs. 2 und 3 BGB, auch an Monatsenden und im Schaltjahr. */
    public function test_the_limit_ends_before_the_matching_day(): void {
        $ends = [
            '2027-04-01' => '2027-06-30', '2027-04-15' => '2027-07-14', '2028-01-31' => '2028-04-30',
            '2026-11-30' => '2027-02-28', '2027-11-29' => '2028-02-28', '2027-11-30' => '2028-02-29', '2027-12-01' => '2028-02-29',
        ];
        foreach ($ends as $start => $end) {
            $trip = $this->days($start, 4);
            $this->assertSame([$start, $end, 0], $this->limit(app(PerDiemEligibilityChecker::class)->check($trip)));
            $trip->delete();
        }
    }

    /** Drei Nächte ohne Übernachtung sind drei Tage, zwei Nächte nicht vier. */
    public function test_a_night_without_a_stay_is_one_day(): void {
        $night = fn (string $day): PerDiemTrip => $this->trip($day . ' 18:00:00', CarbonImmutable::parse($day)->addDay()->toDateString() . ' 04:00:00', overnight: false);
        $night('2027-03-01');
        $second = $night('2027-03-03');
        $this->assertSame([null, null, 0], $this->limit(app(PerDiemEligibilityChecker::class)->check($second)));

        $third = $night('2027-03-05');
        $this->assertNotNull(app(PerDiemEligibilityChecker::class)->check($third->fresh())['starts_on']);
    }

    /** Stornierte Reisen und andere Orte oder Personen zählen nicht. */
    public function test_only_own_active_trips_to_the_same_place_count(): void {
        $this->days('2027-03-01', 1);
        $cancelled = $this->days('2027-03-02', 1);
        $cancelled->update(['status' => PerDiemTripStatus::Cancelled]);
        $this->days('2027-03-03', 1, ['workplace_key' => 'kassel']);
        $this->days('2027-03-04', 1, ['user_id' => User::factory()->user()->create(['organization_id' => $this->organization->id])->id]);

        $this->assertSame([null, null, 0], $this->limit(app(PerDiemEligibilityChecker::class)->check($this->days('2027-03-05', 1))));
    }

    /** @param array<string, mixed> $attributes */
    private function days(string $from, int $count, array $attributes = []): PerDiemTrip {
        return $this->trip($from . ' 08:00:00', CarbonImmutable::parse($from)->addDays($count - 1)->toDateString() . ' 16:00:00', attributes: $attributes);
    }

    /**
     * @param  array{eligible: bool, starts_on: CarbonImmutable|null, ends_on: CarbonImmutable|null, late_days: int, reason: string|null}  $check
     * @return array{0: string|null, 1: string|null, 2: int}
     */
    private function limit(array $check): array {
        return [$check['starts_on']?->toDateString(), $check['ends_on']?->toDateString(), $check['late_days']];
    }
}
