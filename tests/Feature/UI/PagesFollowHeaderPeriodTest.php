<?php
/*
 * Created on   : Sun Dec 13 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PagesFollowHeaderPeriodTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\UI;

use App\Enums\Finance\MatchStatus;
use App\Enums\Rental\RentalReservationKind;
use App\Models\Asset\Asset;
use App\Models\Finance\{BankStatement, BankTransaction};
use App\Models\Platform\User;
use App\Models\Rental\{RentalProfile, RentalReservation};
use App\Models\Schedule\DutyPlan;
use App\Services\UI\DateRangeContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/** Jede Seite trägt die Zeitauswahl, ihre Daten folgen dem gewählten Zeitraum (MVP-2000). */
class PagesFollowHeaderPeriodTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $admin;

    protected function setUp(): void {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-06-17 10:00:00'));
        $this->setUpOrganization();
        $this->admin = User::factory()->admin()->create(['organization_id' => $this->organization->id]);
        $this->actingAs($this->admin);
    }

    private function choose(string $from, string $to): void {
        $this->app->make(DateRangeContext::class)->set(DateRangeContext::PRESET_CUSTOM, $from, $to);
    }

    /** @return iterable<string, array{0: string}> */
    public static function pages(): iterable {
        foreach (['dashboard', 'calendar.index', 'customers.index', 'settings.hub', 'week.index', 'finance.reconciliation.index'] as $route) {
            yield $route => [$route];
        }
    }

    #[DataProvider('pages')]
    public function test_header_period_is_on_every_page(string $route): void {
        $this->get(route($route))->assertOk()
            ->assertSee('action="' . route('ui.date-range.shift') . '"', false);
    }

    /** @return iterable<string, array{0: string}> */
    public static function lists(): iterable {
        foreach (['diary.index', 'duties.index', 'archive.index', 'audit.index', 'kanban.index', 'expenses.index'] as $route) {
            yield $route => [$route];
        }
    }

    #[DataProvider('lists')]
    public function test_a_period_in_the_address_is_shown_without_changing_the_choice(string $route): void {
        $this->get(route($route, ['from' => '2026-01-01', 'to' => '2026-01-31']))->assertOk()
            ->assertSee('name="from" value="2026-01-01"', false);

        $this->get(route($route))->assertOk()
            ->assertSee('name="from" value="2026-06-01"', false);
    }

    public function test_exports_take_the_period_of_the_address(): void {
        $january = ['from' => '2026-01-01', 'to' => '2026-01-31'];

        $this->get(route('expenses.index', $january))->assertOk()
            ->assertSee(route('expenses.export', ['status' => '', ...$january]));
        $this->get(route('reports.accounting.trial-balance', $january))->assertOk()
            ->assertSee(route('reports.accounting.trial-balance', ['export' => 'csv', ...$january]));
    }

    public function test_calendar_shows_the_period_of_the_header_in_tabs(): void {
        $this->choose('2026-05-01', '2026-07-31');

        $this->get(route('calendar.index'))->assertOk()
            ->assertViewHas('view', 'month')
            ->assertSee('data-start="2026-06-01"', false)
            ->assertSee(route('calendar.index', ['view' => 'month', 'period' => '2026-07']));

        $this->get(route('calendar.index', ['view' => 'week', 'period' => '2026-07-06']))->assertOk()
            ->assertSee('data-start="2026-07-06"', false)
            ->assertSee('data-end="2026-07-13"', false);
    }

    public function test_calendar_opens_a_single_week_as_week(): void {
        $this->choose('2026-06-15', '2026-06-21');

        $this->get(route('calendar.index'))->assertOk()
            ->assertViewHas('view', 'week')
            ->assertDontSee('aria-current="page"' . ">\n                <span class=\"font-semibold\">", false);
    }

    public function test_week_view_preselects_the_running_week_on_a_sunday(): void {
        $this->travelTo(CarbonImmutable::parse('2026-06-21 10:00:00'));

        $this->get(route('week.index'))->assertOk()->assertSee('data-active-week="kw-25-2026"', false);
    }

    public function test_statements_with_open_transactions_stay_and_finished_ones_follow_the_period(): void {
        $statement = fn (string $from, string $to, MatchStatus $status): BankStatement => tap(
            BankStatement::factory()->create(['organization_id' => $this->organization->id, 'period_from' => $from, 'period_to' => $to]),
            fn (BankStatement $statement) => BankTransaction::factory()->create([
                'organization_id' => $this->organization->id,
                'bank_statement_id' => $statement->id,
                'match_status' => $status,
            ]),
        );
        $oldOpen = $statement('2026-01-01', '2026-01-31', MatchStatus::Unmatched);
        $oldDone = $statement('2026-01-01', '2026-01-31', MatchStatus::Matched);
        $done = $statement('2026-06-01', '2026-06-30', MatchStatus::Matched);

        $ids = fn (array $query): array => $this->get(route('finance.reconciliation.index', $query))->assertOk()
            ->viewData('statements')->pluck('id')->sort()->values()->all();

        $this->assertSame([$oldOpen->id, $done->id], $ids([]));
        $this->assertSame([$oldOpen->id], $ids(['show' => 'open']));
        $this->assertSame([$done->id], $ids(['show' => 'matched']));
        $this->assertSame([$oldOpen->id, $oldDone->id], $ids(['from' => '2026-01-01', 'to' => '2026-01-31']));
        $this->assertSame(1, $this->get(route('finance.reconciliation.index'))->viewData('totals')['matched']);
    }

    public function test_drafts_of_duty_plans_stay_and_published_ones_follow_the_period(): void {
        $plan = fn (string $title, string $state, string $from, string $to): DutyPlan => DutyPlan::factory()->{$state}()->create([
            'organization_id' => $this->organization->id, 'title' => $title, 'from_date' => $from, 'to_date' => $to,
        ]);
        $plan('Entwurf Januar', 'draft', '2026-01-05', '2026-01-11');
        $plan('Plan Januar', 'published', '2026-01-05', '2026-01-11');
        // Grenztag: endet am ersten Tag des Zeitraums.
        $plan('Plan Juni', 'published', '2026-05-26', '2026-06-01');

        $this->get(route('duty-plans.index'))->assertOk()
            ->assertSee('Entwurf Januar')->assertSee('Plan Juni')->assertDontSee('Plan Januar');
    }

    public function test_rental_window_is_entered_in_a_dialog(): void {
        $asset = Asset::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Minibagger']);
        RentalProfile::query()->create(['organization_id' => $this->organization->id, 'asset_id' => $asset->id, 'is_rentable' => true]);

        $this->get(route('rental.reservations.create'))->assertOk()->assertSee('Minibagger');

        $window = [
            'asset_id' => $asset->sqid,
            'kind' => RentalReservationKind::Maintenance->value,
            'starts_at' => '2026-06-18T08:00',
            'ends_at' => '2026-06-18T12:00',
        ];
        $this->post(route('rental.reservations.store'), $window)->assertSessionHasNoErrors();
        $this->assertSame(1, RentalReservation::query()->count());

        $this->from(route('rental.calendar'))->post(route('rental.reservations.store'), $window)->assertSessionHasErrors('starts_at');
        $this->assertSame(1, RentalReservation::query()->count());
    }
}
