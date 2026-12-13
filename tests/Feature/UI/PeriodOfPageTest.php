<?php
/*
 * Created on   : Sun Dec 13 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PeriodOfPageTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\UI;

use App\Http\Controllers\Concerns\ResolvesGlobalDateRange;
use App\Models\Platform\User;
use App\Services\Calendar\CalendarPeriods;
use App\Services\UI\DateRangeContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/** Kopfzeile und Daten zeigen immer denselben Zeitraum, gleich ob aus der Sitzung oder aus der Adresse. */
class PeriodOfPageTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $user;

    protected function setUp(): void {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-05-15 12:00:00'));
        $this->setUpOrganization();
        $this->user = User::factory()->user()->create(['organization_id' => $this->organization->id]);
    }

    /** @param array<string, string> $query */
    private function page(array $query): Request {
        $request = Request::create('/seite', 'GET', $query);
        $this->app->instance('request', $request);

        return $request;
    }

    private function reader(): object {
        return new class {
            use ResolvesGlobalDateRange {
                yearInRange as public;
                monthInRange as public;
                asOfInRange as public;
                dayInRange as public;
            }
        };
    }

    /** @return array{0: string, 1: string} */
    private function header(): array {
        $range = $this->app->make(DateRangeContext::class)->current();

        return [$range['from']->toDateString(), $range['to']->toDateString()];
    }

    public function test_year_comes_from_the_header_range(): void {
        $this->app->make(DateRangeContext::class)->set('custom', '2024-11-01', '2025-01-31');

        $this->assertSame(2024, $this->reader()->yearInRange($this->page([])));
        $this->assertSame(['2024-11-01', '2025-01-31'], $this->header());
    }

    public function test_bookmarked_year_moves_the_header_range_for_this_request_only(): void {
        $this->assertSame(2023, $this->reader()->yearInRange($this->page(['year' => '2023'])));
        $this->assertSame(['2023-01-01', '2023-12-31'], $this->header());

        $this->page([]);
        $this->assertSame(['2026-05-01', '2026-05-31'], $this->header());
    }

    public function test_fiscal_year_is_named_after_its_first_month(): void {
        $context = $this->app->make(DateRangeContext::class);
        $context->set('custom', '2026-03-01', '2026-03-31');
        $this->assertSame(2025, $this->reader()->yearInRange($this->page([]), 7));

        $this->assertSame(2024, $this->reader()->yearInRange($this->page(['year' => '2024']), 7));
        $this->assertSame(['2024-07-01', '2025-06-30'], $this->header());
    }

    public function test_bookmarked_month_is_shown_in_the_header(): void {
        $this->assertSame('2026-02-01', $this->reader()->monthInRange($this->page(['month' => '2026-02']))->toDateString());
        $this->assertSame(['2026-02-01', '2026-02-28'], $this->header());
    }

    public function test_garbage_in_the_address_falls_back_to_the_header_range(): void {
        $this->assertSame(2026, $this->reader()->yearInRange($this->page(['year' => 'x'])));
        $this->assertSame('2026-05-01', $this->reader()->monthInRange($this->page(['month' => '2026-13']))->toDateString());
        [$day] = $this->reader()->dayInRange($this->page(['day' => 'tomorrow']), 'day');
        $this->assertSame('2026-05-15', $day->toDateString());
    }

    public function test_reference_day_is_the_end_of_the_range_but_never_in_the_future(): void {
        $this->page([]);
        $this->assertSame('2026-05-15', $this->reader()->asOfInRange()->toDateString());

        $this->app->make(DateRangeContext::class)->set('last_month');
        $this->assertSame('2026-04-30', $this->reader()->asOfInRange()->toDateString());
    }

    public function test_day_outside_the_range_becomes_the_shown_range(): void {
        [$inside, $days] = $this->reader()->dayInRange($this->page(['day' => '2026-05-03']), 'day');
        $this->assertSame('2026-05-03', $inside->toDateString());
        $this->assertSame(31, $days['total']);

        [$outside, $days] = $this->reader()->dayInRange($this->page(['day' => '2026-07-01']), 'day');
        $this->assertSame('2026-07-01', $outside->toDateString());
        $this->assertSame(1, $days['total']);
        $this->assertSame(['2026-07-01', '2026-07-01'], $this->header());
    }

    public function test_new_choice_replaces_the_period_in_the_address_and_keeps_the_filters(): void {
        $from = url('/seite') . '?from=2026-01-01&to=2026-01-31&status=open&period=2026-01&page=3';

        $this->actingAs($this->user)->from($from)
            ->post(route('ui.date-range.update'), ['preset' => 'last_month'])
            ->assertRedirect(url('/seite') . '?status=open');

        $this->actingAs($this->user)->from(url('/seite') . '?year=2025&q=x')
            ->post(route('ui.date-range.update'), ['preset' => 'this_year'])
            ->assertRedirect(url('/seite') . '?q=x');
    }

    public function test_signed_addresses_stay_untouched(): void {
        $signed = url('/seite') . '?from=2026-01-01&signature=abc&to=2026-01-31';

        $this->actingAs($this->user)->from($signed)
            ->post(route('ui.date-range.update'), ['preset' => 'last_month'])
            ->assertRedirect($signed);
    }

    public function test_shifting_starts_from_the_shown_range(): void {
        $this->actingAs($this->user)->from(url('/seite') . '?from=2025-03-01&to=2025-03-31')
            ->post(route('ui.date-range.shift'), ['direction' => 'next', 'from' => '2025-03-01', 'to' => '2025-03-31'])
            ->assertRedirect(url('/seite'));

        $this->page([]);
        $this->assertSame(['2025-04-01', '2025-04-30'], $this->header());
    }

    public function test_period_tabs_render_only_for_several_sections(): void {
        $render = static fn (string $to): string => Blade::render(
            '<x-period-tabs :periods="$periods" route="calendar.index" :params="[\'view\' => \'month\']" />',
            ['periods' => CalendarPeriods::split(CalendarPeriods::VIEW_MONTH, CarbonImmutable::parse('2026-05-01'), CarbonImmutable::parse($to))],
        );

        $this->assertStringNotContainsString('role="tablist"', $render('2026-05-31'));

        $html = $render('2026-07-31');
        $this->assertSame(3, substr_count($html, 'role="tab"'));
        $this->assertSame(1, substr_count($html, 'aria-current="page"'));
        $this->assertStringContainsString(e(route('calendar.index', ['view' => 'month', 'period' => '2026-06'])), $html);
    }

    public function test_money_tiles_show_cents(): void {
        $html = Blade::render('<x-kpi-tile label="Summe" :value="1234.5" format="money" href="/x" />');

        $this->assertStringContainsString('1.234,50', $html);
    }

    public function test_filter_bar_carries_the_period_of_the_address(): void {
        $this->page(['from' => '2026-01-01', 'to' => '2026-01-31']);

        $html = Blade::render('<x-filter-bar action="/seite"><input name="q"></x-filter-bar>');

        $this->assertStringContainsString('name="from" value="2026-01-01"', $html);
        $this->assertStringContainsString('name="to" value="2026-01-31"', $html);
    }

    public function test_links_to_the_same_page_keep_the_period_of_the_address(): void {
        $this->page(['year' => '2025', 'q' => 'x']);
        $this->assertSame(['year' => '2025'], DateRangeContext::addressParameters(request()));
        $this->assertSame(url('/seite') . '?status=open&year=2025#liste', DateRangeContext::keep(url('/seite') . '?status=open#liste'));
        $this->assertSame(url('/seite') . '?month=2026-01', DateRangeContext::keep(url('/seite') . '?month=2026-01'));
        $this->assertSame(url('/andere'), DateRangeContext::keep(url('/andere')));

        $this->page(['year' => 'x', 'from' => '2026-01-01']);
        $this->assertSame([], DateRangeContext::addressParameters(request()));
        $this->assertSame(url('/seite'), DateRangeContext::keep(url('/seite')));
    }
}
