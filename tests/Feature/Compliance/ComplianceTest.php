<?php
/*
 * Created on   : Thu May 14 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ComplianceTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace Tests\Feature\Compliance;

use App\Enums\Shift\ScheduledShiftStatus;
use App\Enums\Vacation\VacationStatus;
use App\Models\Absence\Vacation;
use App\Models\Hr\Qualification;
use App\Models\Platform\{Holiday, User};
use App\Models\Schedule\{CoverageRequirement, DutyPlan, ScheduledShift, ShiftType};
use App\Services\Compliance\ShiftComplianceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

class ComplianceTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $restUser;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
    }

    /** Setze den Compliance-Mode auf der Organisation. */
    private function setMode(string $mode, array $extra = []): void {
        $this->organization->settings = [
            'compliance' => array_replace(['mode' => $mode], $extra),
        ];
        $this->organization->save();
    }

    private function payload(User $u, array $overrides = []): array {
        return array_replace([
            'user_id' => $u->sqid,
            'date' => '2026-06-01',
            'start_time' => '08:00',
            'end_time' => '12:00',
            'status' => ScheduledShiftStatus::Draft->value,
        ], $overrides);
    }

    // ─── Mode behavior ───────────────────────────────────────────────────────

    public function test_mode_off_skips_all_checks(): void {
        $this->setMode('off');
        $admin = $this->orgAdmin();
        $u = $this->orgUser();
        ScheduledShift::factory()->create([
            'organization_id' => $this->organization->id,
            'user_id' => $u->id,
            'date' => '2026-06-01',
            'start_time' => '07:00',
            'end_time' => '13:00',
        ]);

        $this->actingAs($admin)
            ->postJson(route('schedule.shifts.store'), $this->payload($u))
            ->assertCreated()
            ->assertJsonMissingPath('compliance_warnings');
    }

    public function test_mode_warn_returns_warnings_but_creates(): void {
        $this->setMode('warn');
        $admin = $this->orgAdmin();
        $u = $this->orgUser();
        ScheduledShift::factory()->create([
            'organization_id' => $this->organization->id,
            'user_id' => $u->id,
            'date' => '2026-06-01',
            'start_time' => '07:00',
            'end_time' => '13:00',
        ]);

        $res = $this->actingAs($admin)
            ->postJson(route('schedule.shifts.store'), $this->payload($u))
            ->assertCreated();

        $this->assertNotEmpty($res->json('compliance_warnings'));
    }

    public function test_mode_block_rejects_violations(): void {
        $this->setMode('block');
        $admin = $this->orgAdmin();
        $u = $this->orgUser();
        ScheduledShift::factory()->create([
            'organization_id' => $this->organization->id,
            'user_id' => $u->id,
            'date' => '2026-06-01',
            'start_time' => '07:00',
            'end_time' => '13:00',
        ]);

        $this->actingAs($admin)
            ->postJson(route('schedule.shifts.store'), $this->payload($u))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['compliance']);
    }

    public function test_block_can_be_overridden(): void {
        $this->setMode('block');
        $admin = $this->orgAdmin();
        $u = $this->orgUser();
        ScheduledShift::factory()->create([
            'organization_id' => $this->organization->id,
            'user_id' => $u->id,
            'date' => '2026-06-01',
            'start_time' => '07:00',
            'end_time' => '13:00',
        ]);

        $this->actingAs($admin)
            ->postJson(route('schedule.shifts.store'), $this->payload($u, ['override_compliance' => 1]))
            ->assertCreated();
    }

    // ─── Individual rules (mode=block to surface as 422) ─────────────────────

    public function test_overlap_rule_detects_conflict(): void {
        $this->setMode('block');
        $admin = $this->orgAdmin();
        $u = $this->orgUser();
        ScheduledShift::factory()->create([
            'organization_id' => $this->organization->id,
            'user_id' => $u->id,
            'date' => '2026-06-01',
            'start_time' => '10:00',
            'end_time' => '14:00',
        ]);

        $this->actingAs($admin)
            ->postJson(route('schedule.shifts.store'), $this->payload($u, [
                'start_time' => '12:00',
                'end_time' => '16:00',
            ]))
            ->assertStatus(422);
    }

    public function test_overlap_rule_passes_for_disjoint_shifts(): void {
        $this->setMode('block');
        $admin = $this->orgAdmin();
        $u = $this->orgUser();
        ScheduledShift::factory()->create([
            'organization_id' => $this->organization->id,
            'user_id' => $u->id,
            'date' => '2026-06-01',
            'start_time' => '06:00',
            'end_time' => '07:00',
        ]);

        $this->actingAs($admin)
            ->postJson(route('schedule.shifts.store'), $this->payload($u, [
                'start_time' => '20:00',
                'end_time' => '22:00',
            ]))
            ->assertCreated();
    }

    public function test_rest_period_rule_detects_short_break(): void {
        $this->setMode('block');
        $admin = $this->orgAdmin();
        $u = $this->orgUser();
        // Vortag 18:00-23:00 → 9h Pause bis 08:00 nächster Tag.
        ScheduledShift::factory()->create([
            'organization_id' => $this->organization->id,
            'user_id' => $u->id,
            'date' => '2026-05-31',
            'start_time' => '18:00',
            'end_time' => '23:00',
        ]);

        $this->actingAs($admin)
            ->postJson(route('schedule.shifts.store'), $this->payload($u))
            ->assertStatus(422);
    }

    /** In der Nacht der Zeitumstellung zählen echte Stunden, nicht die Uhr (MVP-1967). */
    public function test_rest_period_and_hours_count_real_hours_when_the_clock_changes(): void {
        $this->organization->forceFill(['timezone' => 'Europe/Berlin'])->save();
        $this->setMode('block');
        $service = app(ShiftComplianceService::class);
        $codes = function (string $date, string $start, string $end) use ($service): array {
            $shift = new ScheduledShift;
            $shift->forceFill(['organization_id' => $this->organization->id, 'user_id' => $this->restUser->id, 'date' => $date, 'start_time' => $start, 'end_time' => $end]);

            return array_column($service->check($shift, $this->organization->fresh())->violations, 'code');
        };
        $this->restUser = $this->orgUser();
        foreach (['2027-03-27' => '21:00', '2027-10-30' => '21:30', '2027-06-12' => '21:00'] as $date => $end) {
            ScheduledShift::factory()->create(['organization_id' => $this->organization->id, 'user_id' => $this->restUser->id, 'date' => $date, 'start_time' => '13:00', 'end_time' => $end]);
        }

        // 28.03.2027: 21 bis 8 Uhr sind 10 Stunden. 31.10.2027: 21:30 bis 8 Uhr sind 11,5. Im Juni sind 21 bis 8 Uhr 11.
        $this->assertContains('rest_period', $codes('2027-03-28', '08:00', '12:00'));
        $this->assertNotContains('rest_period', $codes('2027-03-28', '09:00', '12:00'));
        $this->assertNotContains('rest_period', $codes('2027-10-31', '08:00', '12:00'));
        $this->assertNotContains('rest_period', $codes('2027-06-13', '08:00', '12:00'));

        // Nachtschicht 21 bis 7:30 Uhr: im Frühjahr 9,5 Stunden, im Herbst 11,5, sonst 10,5 (Grenze 10).
        $this->restUser = $this->orgUser();
        $this->assertNotContains('max_daily_hours', $codes('2027-03-27', '21:00', '07:30'));
        $this->assertContains('max_daily_hours', $codes('2027-10-30', '21:00', '07:30'));
        $this->assertContains('max_daily_hours', $codes('2027-10-30', '22:00', '07:15'));
        $this->assertNotContains('max_daily_hours', $codes('2027-06-12', '22:00', '07:15'));
    }

    /** Es zählt die Zeitzone der Organisation, nicht die der Person, die plant. */
    public function test_the_zone_of_the_organization_counts(): void {
        $this->organization->forceFill(['timezone' => 'Europe/Berlin'])->save();
        $this->setMode('block');
        $this->restUser = $this->orgUser();
        $planner = $this->orgAdmin();
        $planner->setPreference('timezone', 'America/New_York');
        $this->actingAs($planner);
        ScheduledShift::factory()->create(['organization_id' => $this->organization->id, 'user_id' => $this->restUser->id, 'date' => '2027-03-27', 'start_time' => '13:00', 'end_time' => '21:00']);
        $shift = new ScheduledShift;
        $shift->forceFill(['organization_id' => $this->organization->id, 'user_id' => $this->restUser->id, 'date' => '2027-03-28', 'start_time' => '08:00', 'end_time' => '12:00']);

        $this->assertContains('rest_period', array_column(app(ShiftComplianceService::class)->check($shift, $this->organization->fresh())->violations, 'code'));
    }

    public function test_max_daily_hours_rule_detects_overload(): void {
        $this->setMode('block', ['max_hours_day' => 8]);
        $admin = $this->orgAdmin();
        $u = $this->orgUser();
        ScheduledShift::factory()->create([
            'organization_id' => $this->organization->id,
            'user_id' => $u->id,
            'date' => '2026-06-01',
            'start_time' => '06:00',
            'end_time' => '12:00',
        ]);

        // +6h zu vorhandenen 6h = 12h → > 8h Limit
        $this->actingAs($admin)
            ->postJson(route('schedule.shifts.store'), $this->payload($u, [
                'start_time' => '13:00',
                'end_time' => '19:00',
            ]))
            ->assertStatus(422);
    }

    public function test_max_weekly_hours_rule_only_warns(): void {
        // Wochenstunden ist severity=warning → block triggert nur bei Errors.
        // Daher muss der Endpoint mit 201 antworten und compliance_warnings setzen.
        $this->setMode('block', ['max_hours_week' => 4]);
        $admin = $this->orgAdmin();
        $u = $this->orgUser();

        $res = $this->actingAs($admin)
            ->postJson(route('schedule.shifts.store'), $this->payload($u, [
                'start_time' => '08:00',
                'end_time' => '14:00',
            ]))
            ->assertCreated();

        $codes = collect($res->json('compliance_warnings'))->pluck('code')->all();
        $this->assertContains('max_weekly_hours', $codes);
    }

    public function test_consecutive_days_rule_warns(): void {
        $this->setMode('warn', ['max_consecutive_days' => 2]);
        $admin = $this->orgAdmin();
        $u = $this->orgUser();
        // Drei Tage davor je eine Schicht
        foreach (['2026-05-29', '2026-05-30', '2026-05-31'] as $d) {
            ScheduledShift::factory()->create([
                'organization_id' => $this->organization->id,
                'user_id' => $u->id,
                'date' => $d,
                'start_time' => '09:00',
                'end_time' => '11:00',
            ]);
        }

        $res = $this->actingAs($admin)
            ->postJson(route('schedule.shifts.store'), $this->payload($u))
            ->assertCreated();

        $codes = collect($res->json('compliance_warnings'))->pluck('code')->all();
        $this->assertContains('consecutive_days', $codes);
    }

    public function test_vacation_conflict_rule_blocks_approved_vacation(): void {
        $this->setMode('block');
        $admin = $this->orgAdmin();
        $u = $this->orgUser();
        Vacation::create([
            'organization_id' => $this->organization->id,
            'user_id' => $u->id,
            'start_date' => '2026-05-30',
            'end_date' => '2026-06-05',
            'status' => VacationStatus::Approved->value,
        ]);

        $this->actingAs($admin)
            ->postJson(route('schedule.shifts.store'), $this->payload($u))
            ->assertStatus(422);
    }

    public function test_qualification_match_rule_warns_when_user_lacks_qualification(): void {
        $this->setMode('warn');
        $admin = $this->orgAdmin();
        $u = $this->orgUser();

        $type = ShiftType::factory()->create([
            'organization_id' => $this->organization->id,
        ]);

        $qual = Qualification::create([
            'organization_id' => $this->organization->id,
            'name' => 'Brandschutz',
            'created_by' => $admin->id,
        ]);

        $plan = DutyPlan::factory()->draft()->weekly()->create([
            'organization_id' => $this->organization->id,
            'from_date' => '2026-06-01',
            'to_date' => '2026-06-07',
            'min_staff' => 0,
        ]);

        CoverageRequirement::create([
            'organization_id' => $this->organization->id,
            'duty_plan_id' => $plan->id,
            'shift_type_id' => $type->id,
            'weekday' => null,
            'specific_date' => '2026-06-01',
            'min_staff' => 1,
            'max_staff' => null,
            'required_qualification_ids' => [$qual->id],
            'created_by' => $admin->id,
        ]);

        $res = $this->actingAs($admin)
            ->postJson(route('schedule.shifts.store'), $this->payload($u, [
                'shift_type_id' => $type->sqid,
                'duty_plan_id' => $plan->id,
            ]))
            ->assertCreated();

        $codes = collect($res->json('compliance_warnings'))->pluck('code')->all();
        $this->assertContains('qualification_match', $codes);
    }

    public function test_holiday_double_book_rule_warns(): void {
        $this->setMode('warn');
        $admin = $this->orgAdmin();
        $u = $this->orgUser();
        Holiday::create([
            'organization_id' => $this->organization->id,
            'name' => 'Test-Feiertag',
            'date' => '2026-06-01',
            'recurrence_type' => 'fixed',
            'created_by' => $admin->id,
            'updated_by' => $admin->id,
        ]);

        $res = $this->actingAs($admin)
            ->postJson(route('schedule.shifts.store'), $this->payload($u))
            ->assertCreated();

        $codes = collect($res->json('compliance_warnings'))->pluck('code')->all();
        $this->assertContains('holiday_double_book', $codes);
    }

    /** MVP-1103: Die Regel kennt die Feiertagsregion der Organisation, nicht nur eigene Feiertage. */
    public function test_holiday_double_book_rule_uses_the_holiday_region(): void {
        $this->organization->settings = [
            'compliance' => ['mode' => 'warn'],
            'holidays' => ['provider' => 'Germany\\Bavaria'],
        ];
        $this->organization->save();
        $admin = $this->orgAdmin();
        $u = $this->orgUser();

        // Fronleichnam 2026 gilt in Bayern, nicht bundesweit.
        $res = $this->actingAs($admin)
            ->postJson(route('schedule.shifts.store'), $this->payload($u, ['date' => '2026-06-04']))
            ->assertCreated();

        $this->assertContains('holiday_double_book', collect($res->json('compliance_warnings'))->pluck('code')->all());
    }
}
