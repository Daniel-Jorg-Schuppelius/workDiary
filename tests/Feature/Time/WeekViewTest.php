<?php
/*
 * Created on   : Sun May 03 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : WeekViewTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace Tests\Feature\Time;

use App\Models\Diary\{DiaryEntry, EmergencyAssignment, OnCallShift};
use App\Models\Platform\User;
use App\Services\Calendar\WeekViewService;
use App\Services\UI\DateRangeContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

class WeekViewTest extends TestCase {
    use RefreshDatabase;

    protected function setUp(): void {
        parent::setUp();
    }

    public function test_week_route_requires_auth(): void {
        $this->get('/week')->assertRedirect(route('login'));
    }

    public function test_mine_scope_only_returns_users_items(): void {
        $owner = User::factory()->user()->create();
        $other = User::factory()->user()->create();

        $monday = CarbonImmutable::parse('2026-04-27 00:00');

        $myShift = OnCallShift::factory()->for($owner)->create([
            'start_at' => $monday->setTime(8, 0),
            'end_at' => $monday->setTime(16, 0),
        ]);
        OnCallShift::factory()->for($other)->create([
            'start_at' => $monday->setTime(8, 0),
            'end_at' => $monday->setTime(16, 0),
        ]);

        $service = app(WeekViewService::class);
        $data = $service->build($monday, $owner, teamScope: false);

        $this->assertCount(1, $data['shifts']);
        $this->assertSame($myShift->id, $data['shifts']->first()->id);
    }

    public function test_team_scope_returns_all_users_items(): void {
        $owner = User::factory()->user()->create();
        $other = User::factory()->user()->create();
        $monday = CarbonImmutable::parse('2026-04-27 00:00');

        OnCallShift::factory()->for($owner)->create([
            'start_at' => $monday->setTime(8, 0),
            'end_at' => $monday->setTime(16, 0),
        ]);
        OnCallShift::factory()->for($other)->create([
            'start_at' => $monday->setTime(8, 0),
            'end_at' => $monday->setTime(16, 0),
        ]);

        $data = app(WeekViewService::class)->build($monday, $owner, teamScope: true);

        $this->assertCount(2, $data['shifts']);
    }

    public function test_group_by_day_splits_multi_day_shift(): void {
        $owner = User::factory()->user()->create();
        $monday = CarbonImmutable::parse('2026-04-27 00:00');

        $shift = OnCallShift::factory()->for($owner)->create([
            'start_at' => $monday->setTime(20, 0),
            'end_at' => $monday->addDays(2)->setTime(8, 0),
        ]);

        $service = app(WeekViewService::class);
        $data = $service->build($monday, $owner, teamScope: false);
        $byDay = $service->groupByDay($data['shifts'], $data['start']);

        $this->assertCount(1, $byDay[0]);
        $this->assertCount(1, $byDay[1]);
        $this->assertCount(1, $byDay[2]);
        $this->assertCount(0, $byDay[3]);
        $this->assertSame($shift->id, $byDay[0]->first()->id);
    }

    public function test_placement_calculates_top_and_height_in_percent(): void {
        $day = CarbonImmutable::parse('2026-04-27 00:00');
        $start = $day->setTime(6, 0);
        $end = $day->setTime(18, 0);

        $p = app(WeekViewService::class)->placement($start, $end, $day);

        $this->assertSame(25.0, $p['top']);   // 6/24
        $this->assertSame(50.0, $p['height']); // 12/24
    }

    public function test_archived_items_are_excluded(): void {
        $owner = User::factory()->user()->create();
        $monday = CarbonImmutable::parse('2026-04-27 00:00');

        OnCallShift::factory()->for($owner)->create([
            'start_at' => $monday,
            'end_at' => $monday->addHours(8),
            'is_archived' => true,
        ]);
        EmergencyAssignment::factory()->for($owner)->create([
            'start_at' => $monday->addHour(),
            'end_at' => $monday->addHours(2),
            'is_archived' => true,
        ]);
        DiaryEntry::create([
            'user_id' => $owner->id,
            'content' => 'archived',
            'status' => 2,
            'start_at' => $monday->addHours(3),
            'is_archived' => true,
        ]);

        $data = app(WeekViewService::class)->build($monday, $owner, teamScope: true);

        $this->assertCount(0, $data['shifts']);
        $this->assertCount(0, $data['assignments']);
        $this->assertCount(0, $data['entries']);
    }

    public function test_view_renders_with_my_and_team_scope(): void {
        $user = User::factory()->user()->create();

        $this->actingAs($user)
            ->get(route('week.index'))
            ->assertOk()
            ->assertSee('Meine Woche');

        $this->actingAs($user)
            ->get(route('week.index', ['scope' => 'team']))
            ->assertOk()
            ->assertSee('Team-Woche');
    }

    public function test_multi_week_range_renders_week_tabs(): void {
        $user = User::factory()->user()->create();

        // Globaler Range über zwei volle ISO-Wochen
        app(DateRangeContext::class)->set(
            DateRangeContext::PRESET_CUSTOM,
            '2026-04-27', // KW 18/2026 Mo
            '2026-05-10', // KW 19/2026 So
        );

        $response = $this->actingAs($user)->get(route('week.index'));

        $response->assertOk();
        $response->assertSee('KW 18');
        $response->assertSee('KW 19');
    }

    /**
     * Vollscan 2026-08-23, A15: buildMany() lädt alle Wochen in einem
     * Durchlauf und muss dieselbe Zuordnung liefern wie build() je Woche —
     * inklusive eines Eintrags, der über die Wochengrenze reicht.
     */
    public function test_build_many_matches_single_week_builds(): void {
        $owner = User::factory()->user()->create();
        $week1 = CarbonImmutable::parse('2026-04-27 00:00');
        $week2 = $week1->addWeek();

        OnCallShift::factory()->for($owner)->create(['start_at' => $week1->setTime(8, 0), 'end_at' => $week1->setTime(16, 0)]);
        // Einsatz über die Wochengrenze (So 12:00 → Mo 12:00 UTC, zeitzonenrobust) gehört in BEIDE Wochen.
        EmergencyAssignment::factory()->for($owner)->create(['start_at' => $week1->addDays(6)->setTime(12, 0), 'end_at' => $week2->setTime(12, 0)]);
        DiaryEntry::factory()->for($owner)->create(['start_at' => $week2->addDays(2)->setTime(9, 0), 'end_at' => $week2->addDays(2)->setTime(10, 0)]);

        $service = app(WeekViewService::class);
        $many = $service->buildMany([$week1, $week2], $owner, teamScope: false);

        foreach ([$week1, $week2] as $index => $anchor) {
            $single = $service->build($anchor, $owner, teamScope: false);
            $this->assertSame($single['shifts']->pluck('id')->all(), $many[$index]['shifts']->pluck('id')->all(), "Schichten KW-Index {$index}");
            $this->assertSame($single['assignments']->pluck('id')->all(), $many[$index]['assignments']->pluck('id')->all(), "Einsätze KW-Index {$index}");
            $this->assertSame($single['entries']->pluck('id')->all(), $many[$index]['entries']->pluck('id')->all(), "Aufträge KW-Index {$index}");
        }
        $this->assertCount(1, $many[0]['assignments']);
        $this->assertCount(1, $many[1]['assignments']);
    }

    public function test_date_in_the_address_opens_its_week_and_leaves_the_header_choice(): void {
        $user = User::factory()->user()->create();
        $chosen = app(DateRangeContext::class)->current();
        $week = route('week.index', ['from' => '2026-04-27', 'to' => '2026-05-03']);

        $this->actingAs($user)->get(route('week.index', ['date' => '2026-04-29']))->assertRedirect($week);
        $this->actingAs($user)->get($week)->assertOk();

        $shown = app(DateRangeContext::class)->current();
        $this->assertSame(['2026-04-27', '2026-05-03'], [$shown['from']->toDateString(), $shown['to']->toDateString()]);
        $this->app->instance('request', Request::create('/week'));
        $this->assertSame($chosen['preset'], app(DateRangeContext::class)->current()['preset']);
    }
}
