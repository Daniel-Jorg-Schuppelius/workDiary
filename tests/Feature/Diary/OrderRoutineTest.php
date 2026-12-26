<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : OrderRoutineTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Diary;

use App\Enums\Diary\LocationMode;
use App\Enums\Period\PeriodKind;
use App\Enums\Recurrence\{RecurrenceFrequency, RoutineCustomerSelection};
use App\Models\Classification\EntryType;
use App\Models\Customer\{Customer, CustomerService};
use App\Models\Diary\DiaryEntry;
use App\Models\Platform\{User, UserFilterPreset};
use App\Models\Project\{Project, RecurrenceRule};
use App\Models\Recurrence\RecurrenceRuleOccurrence;
use App\Services\Customer\Deadlines\{CustomerDeadlineProfileService, CustomerDeadlineRuleSets};
use App\Services\Customer\Deadlines\RuleSets\TaxAdvisoryDeadlineRuleSet;
use App\Services\Recurrence\Calendar\RoutineCalendarSource;
use App\Services\Recurrence\Install\RoutineSuggestionInstallStep;
use App\Services\Recurrence\RecurrenceGenerator;
use App\Support\Tz;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/** Routinen ohne Projekt mit Kundenauswahl (Feature 210, MVP-2048); Kundennamen erfunden. */
class OrderRoutineTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $admin;

    private CarbonImmutable $now;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        $this->admin = $this->orgAdmin();
        $this->now = CarbonImmutable::create(2027, 3, 10);
    }

    public function test_filter_selection_creates_one_order_per_customer_and_period_and_is_idempotent(): void {
        $alpha = $this->customer('Alpha Testbau');
        $beta = $this->customer('Beta Testhandel');
        $this->customer('Gamma Archiv', ['archived_at' => now()]);
        $rule = $this->routine(RoutineCustomerSelection::Filter, ['query' => [], 'name' => null]);

        $generator = app(RecurrenceGenerator::class);
        $first = $generator->generateForRule($rule->fresh(), $this->now, 28);
        $rule->forceFill(['last_generated_until' => null])->save();
        $second = $generator->generateForRule($rule->fresh(), $this->now, 28);

        $this->assertSame(2, $first);
        $this->assertSame(0, $second);
        $entries = DiaryEntry::query()->where('recurrence_rule_id', $rule->id)->get();
        $this->assertEqualsCanonicalizing([$alpha->id, $beta->id], $entries->pluck('customer_id')->all());
        $this->assertSame('2027-03-15', $entries->first()->due_date->toDateString());
        $this->assertSame('Prüfung Alpha Testbau', $entries->firstWhere('customer_id', $alpha->id)->title);
        $this->assertSame(2, RecurrenceRuleOccurrence::query()->where('recurrence_rule_id', $rule->id)->where('period_key', '2027-03')->count());
    }

    public function test_deleted_order_is_not_created_again(): void {
        $this->customer('Alpha Testbau');
        $rule = $this->routine(RoutineCustomerSelection::Filter, ['query' => [], 'name' => null]);
        $generator = app(RecurrenceGenerator::class);
        $generator->generateForRule($rule->fresh(), $this->now, 28);

        DiaryEntry::query()->where('recurrence_rule_id', $rule->id)->delete();
        $rule->forceFill(['last_generated_until' => null])->save();

        $this->assertSame(0, $generator->generateForRule($rule->fresh(), $this->now, 28));
    }

    public function test_selection_routine_does_not_catch_up_past_dates(): void {
        $this->customer('Alpha Testbau');
        $rule = $this->routine(RoutineCustomerSelection::Filter, ['query' => [], 'name' => null], ['starts_on' => '2026-01-01']);

        $created = app(RecurrenceGenerator::class)->generateForRule($rule->fresh(), $this->now, 28);

        $this->assertSame(1, $created);
        $this->assertSame('2027-03-15', DiaryEntry::query()->where('recurrence_rule_id', $rule->id)->value('due_date')->toDateString());
    }

    public function test_assignee_comes_from_customer_responsibility_then_rule_then_stack(): void {
        $responsible = $this->orgUser();
        $fallback = $this->orgUser();
        app(CustomerDeadlineRuleSets::class)->enable($this->organization, [TaxAdvisoryDeadlineRuleSet::KEY]);
        $withResponsibility = $this->customer('Alpha Testbau');
        $withoutResponsibility = $this->customer('Beta Testhandel');
        $this->profile($withResponsibility, ['vat_interval' => 'monthly', 'wage_tax_interval' => 'none', 'tax_office_state' => 'Germany\\Berlin'], $responsible);

        $rule = $this->routine(RoutineCustomerSelection::Filter, ['query' => [], 'name' => null], ['assigned_user_id' => $fallback->id]);
        app(RecurrenceGenerator::class)->generateForRule($rule->fresh(), $this->now, 28);
        $byCustomer = DiaryEntry::query()->where('recurrence_rule_id', $rule->id)->pluck('assigned_user_id', 'customer_id');
        $this->assertSame($responsible->id, (int) $byCustomer[$withResponsibility->id]);
        $this->assertSame($fallback->id, (int) $byCustomer[$withoutResponsibility->id]);

        $unassigned = $this->routine(RoutineCustomerSelection::Filter, ['query' => [], 'name' => null], ['name' => 'Ohne Zuständige']);
        app(RecurrenceGenerator::class)->generateForRule($unassigned->fresh(), $this->now, 28);
        $this->assertNull(DiaryEntry::query()->where('recurrence_rule_id', $unassigned->id)->where('customer_id', $withoutResponsibility->id)->value('assigned_user_id'));
    }

    public function test_trait_selection_picks_customers_with_the_characteristic(): void {
        app(CustomerDeadlineRuleSets::class)->enable($this->organization, [TaxAdvisoryDeadlineRuleSet::KEY]);
        $extended = $this->customer('Alpha Testbau');
        $plain = $this->customer('Beta Testhandel');
        $this->profile($extended, ['vat_interval' => 'monthly', 'vat_extension' => true, 'wage_tax_interval' => 'none', 'tax_office_state' => 'Germany\\Berlin']);
        $this->profile($plain, ['vat_interval' => 'monthly', 'wage_tax_interval' => 'none', 'tax_office_state' => 'Germany\\Berlin']);

        $rule = $this->routine(RoutineCustomerSelection::DeadlineTrait, ['rule_set' => TaxAdvisoryDeadlineRuleSet::KEY, 'trait' => 'vat_extension', 'value' => '1', 'label' => 'Dauerfristverlängerung: ja']);
        app(RecurrenceGenerator::class)->generateForRule($rule->fresh(), $this->now, 28);

        $this->assertSame([$extended->id], DiaryEntry::query()->where('recurrence_rule_id', $rule->id)->pluck('customer_id')->map(fn ($id) => (int) $id)->all());
    }

    public function test_service_selection_picks_customers_with_the_service(): void {
        $type = EntryType::factory()->create(['organization_id' => $this->organization->id, 'slug' => 'lohn', 'label' => 'Lohn']);
        $payroll = $this->customer('Alpha Testbau');
        $this->customer('Beta Testhandel');
        CustomerService::factory()->create([
            'organization_id' => $this->organization->id,
            'customer_id' => $payroll->id,
            'entry_type_id' => $type->id,
            'product_group_code' => null,
            'period_kind' => PeriodKind::Month,
            'valid_from' => '2027-01-01',
        ]);

        $rule = $this->routine(RoutineCustomerSelection::Service, ['entry_type_id' => $type->id, 'product_group_code' => null, 'label' => 'Lohn']);
        app(RecurrenceGenerator::class)->generateForRule($rule->fresh(), $this->now, 28);

        $this->assertSame([$payroll->id], DiaryEntry::query()->where('recurrence_rule_id', $rule->id)->pluck('customer_id')->map(fn ($id) => (int) $id)->all());
    }

    public function test_routines_page_requires_permission(): void {
        $this->actingAs($this->orgUser())->get(route('diary.routines.index'))->assertForbidden();
        $this->actingAs($this->admin)->get(route('diary.routines.index'))->assertOk()->assertSee(__('order_routines.new'));
    }

    public function test_list_and_dialogs_render(): void {
        $rule = $this->routine(RoutineCustomerSelection::Filter, ['query' => [], 'name' => null], ['starts_on' => Tz::today()->toDateString()]);

        $this->actingAs($this->admin)->get(route('diary.routines.index'))
            ->assertOk()
            ->assertSee('Monatsprüfung')
            ->assertSee(__('order_routines.selection.describe.filter', ['name' => __('order_routines.selection.filter_all')]));
        $this->actingAs($this->admin)->get(route('diary.routines.create'))->assertOk()->assertSee(__('order_routines.selection.kind'));
        $this->actingAs($this->admin)->get(route('diary.routines.edit', $rule))->assertOk()->assertSee('Monatsprüfung');
    }

    public function test_store_takes_over_own_filter_preset_and_rejects_unknown_trait(): void {
        $preset = UserFilterPreset::query()->create([
            'user_id' => $this->admin->id,
            'scope' => 'customers.index',
            'name' => 'Nur Alpha',
            'query' => ['q' => 'Alpha', 'sort' => 'name'],
        ]);

        $this->actingAs($this->admin)->post(route('diary.routines.store'), $this->form([
            'customer_selection_kind' => 'filter',
            'selection_filter' => $preset->sqid,
        ]))->assertRedirect(route('diary.routines.index'));

        $rule = RecurrenceRule::query()->where('organization_id', $this->organization->id)->latest('id')->firstOrFail();
        $this->assertSame(RoutineCustomerSelection::Filter, $rule->customer_selection_kind);
        $this->assertSame(['query' => ['q' => 'Alpha'], 'name' => 'Nur Alpha'], $rule->customer_selection);
        $this->assertNull($rule->project_id);
        $this->assertSame($this->admin->id, (int) $rule->created_by);

        $this->actingAs($this->admin)->post(route('diary.routines.store'), $this->form([
            'customer_selection_kind' => 'deadline_trait',
            'selection_trait' => 'tax_advisory|vat_extension|1',
        ]))->assertSessionHasErrors('selection_trait');
    }

    public function test_preview_names_affected_customers_and_their_assignee(): void {
        $this->customer('Alpha Testbau');
        $rule = $this->routine(RoutineCustomerSelection::Filter, ['query' => [], 'name' => null], ['starts_on' => Tz::today()->toDateString()]);

        $this->actingAs($this->admin)->get(route('diary.routines.preview', $rule))
            ->assertOk()
            ->assertSee('Alpha Testbau')
            ->assertSee(__('order_routines.assignee_stack'))
            ->assertSee(__('order_routines.preview.new'));
    }

    public function test_project_rules_are_not_routines(): void {
        $project = Project::create(['organization_id' => $this->organization->id, 'name' => 'Wartung Projekt', 'status' => 'active']);
        $rule = $this->routine(null, null, ['project_id' => $project->id]);

        $this->actingAs($this->admin)->get(route('diary.routines.edit', $rule))->assertNotFound();
    }

    public function test_install_step_adds_inactive_suggestions_once(): void {
        $rows = [['key' => 'payroll_year_end', 'name' => 'Lohn: Jahreswechsel', 'content_template' => 'Prüfen', 'frequency' => 'yearly', 'bymonth' => 11, 'bymonthday' => 15,
            'selection' => ['kind' => 'service', 'entry_type' => 'lohn', 'label' => 'Lohnabrechnung']]];
        EntryType::factory()->create(['organization_id' => $this->organization->id, 'slug' => 'lohn', 'label' => 'Lohn']);
        $step = app(RoutineSuggestionInstallStep::class);

        $this->assertSame(['created' => 1, 'skipped' => 0], $step->install($this->organization, $rows, $this->admin));
        $this->assertSame(['created' => 0, 'skipped' => 1], $step->install($this->organization, $rows, $this->admin));

        $rule = RecurrenceRule::query()->where('organization_id', $this->organization->id)->where('suggestion_key', 'payroll_year_end')->firstOrFail();
        $this->assertFalse($rule->is_active);
        $this->assertNull($rule->created_by);
        $this->assertSame(RoutineCustomerSelection::Service, $rule->customer_selection_kind);
    }

    public function test_calendar_shows_planned_routine_dates_for_routine_managers(): void {
        $rule = $this->routine(RoutineCustomerSelection::Filter, ['query' => [], 'name' => null], ['starts_on' => Tz::today()->toDateString()]);
        $source = app(RoutineCalendarSource::class);
        $from = Tz::today();
        $to = $from->addDays(62);

        $events = $source->events($from, $to, $this->admin, false, null);
        $this->assertNotEmpty($events);
        $this->assertStringContainsString($rule->name, $events[0]['title']);
        $this->assertSame([], $source->events($from, $to, $this->orgUser(), false, null));
    }

    /**
     * @param  array<string, mixed>|null  $selection
     * @param  array<string, mixed>  $attributes
     */
    private function routine(?RoutineCustomerSelection $kind, ?array $selection, array $attributes = []): RecurrenceRule {
        return RecurrenceRule::query()->create(array_merge([
            'organization_id' => $this->organization->id,
            'project_id' => null,
            'customer_selection_kind' => $kind,
            'customer_selection' => $selection,
            'created_by' => $this->admin->id,
            'name' => 'Monatsprüfung',
            'title_template' => 'Prüfung {customer}',
            'content_template' => 'Unterlagen prüfen',
            'default_location_mode' => LocationMode::Remote,
            'frequency' => RecurrenceFrequency::Monthly,
            'interval' => 1,
            'bymonthday' => 15,
            'starts_on' => '2027-01-01',
            'is_active' => true,
        ], $attributes));
    }

    /** @param array<string, mixed> $attributes */
    private function customer(string $name, array $attributes = []): Customer {
        return Customer::factory()->create(array_merge(['organization_id' => $this->organization->id, 'name' => $name], $attributes));
    }

    /** @param array<string, mixed> $traits */
    private function profile(Customer $customer, array $traits, ?User $responsible = null): void {
        $set = app(CustomerDeadlineRuleSets::class)->get($this->organization, TaxAdvisoryDeadlineRuleSet::KEY);
        $this->assertNotNull($set);
        app(CustomerDeadlineProfileService::class)->save($customer, $set, $traits, CarbonImmutable::parse('2027-01-01'), $responsible, $this->admin);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function form(array $overrides): array {
        return array_merge([
            'name' => 'Monatsprüfung',
            'content_template' => 'Unterlagen prüfen',
            'default_location_mode' => 'remote',
            'frequency' => 'monthly',
            'interval' => 1,
            'bymonthday' => 15,
            'starts_on' => Tz::today()->toDateString(),
            'is_active' => '1',
        ], $overrides);
    }
}
