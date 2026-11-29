<?php
/*
 * Created on   : Sun Nov 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : CustomerServiceMaintenanceTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Customer;

use App\Enums\Customer\CustomerDeadlineStatus;
use App\Enums\Diary\Status;
use App\Enums\Period\PeriodKind;
use App\Enums\User\UserRole;
use App\Models\Classification\EntryType;
use App\Models\Customer\{Customer, CustomerDeadline, CustomerService};
use App\Models\Diary\DiaryEntry;
use App\Models\Platform\{Organization, User};
use App\Models\ServicePlan\CustomerServiceWaiver;
use App\Services\Customer\Deadlines\{CustomerDeadlineProfileService, CustomerDeadlineRuleSets, CustomerServiceManager};
use App\Services\Customer\Deadlines\RuleSets\TaxAdvisoryDeadlineRuleSet;
use App\Services\ServicePlan\Dto\ServiceKey;
use App\Services\ServicePlan\ServicePlanCells;
use App\Support\Period\PeriodKey;
use Carbon\{Carbon, CarbonImmutable};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Leistungsumfang ändern und löschen (Feature 197): Änderungen wirken in
 * Fristen und Leistungsplan, gelöscht wird nur ein Eintrag, an dem nichts
 * hängt. Erfundene Kunden und Personen.
 */
final class CustomerServiceMaintenanceTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $admin;

    private User $anna;

    private Customer $customer;

    private EntryType $payroll;

    protected function setUp(): void {
        parent::setUp();
        Carbon::setTestNow('2026-03-02 09:00:00');
        $this->setUpOrganization(['settings' => ['holidays' => ['provider' => 'Germany\\Berlin']]]);
        $this->admin = $this->orgAdmin();
        $this->anna = $this->userWithRole(UserRole::Teamleitung->value, attributes: ['name' => 'Anna Beispiel']);
        $this->customer = Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Bäckerei Probe']);
        $this->payroll = EntryType::factory()->create(['organization_id' => $this->organization->id, 'slug' => 'lohn', 'label' => 'Lohn']);
        app(CustomerDeadlineRuleSets::class)->enable($this->organization, [TaxAdvisoryDeadlineRuleSet::KEY]);
        $ruleSet = app(CustomerDeadlineRuleSets::class)->get($this->organization, TaxAdvisoryDeadlineRuleSet::KEY);
        $this->assertNotNull($ruleSet);
        app(CustomerDeadlineProfileService::class)->save($this->customer, $ruleSet, ['vat_interval' => 'monthly', 'wage_tax_interval' => 'monthly', 'tax_office_state' => 'Germany\\Berlin'], CarbonImmutable::parse('2026-03-02'), $this->anna, $this->admin);
    }

    protected function tearDown(): void {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** Lohnleistung, monatlich, seit Jahresbeginn — über den Dienst, damit die Fristen entstehen. */
    private function payrollService(?Customer $customer = null): CustomerService {
        return app(CustomerServiceManager::class)->add(
            $customer ?? $this->customer,
            $this->payroll,
            null,
            true,
            PeriodKind::Month,
            CarbonImmutable::parse('2026-01-01'),
            null,
            null,
            $this->admin,
        );
    }

    private function deadline(string $kind, string $period): ?CustomerDeadline {
        return CustomerDeadline::query()->where('customer_id', $this->customer->id)->where('kind', $kind)->where('period_key', $period)->first();
    }

    private function order(string $period, Status $status = Status::Done): DiaryEntry {
        return DiaryEntry::factory()->create([
            'organization_id' => $this->organization->id,
            'user_id' => $this->admin->id,
            'assigned_user_id' => $this->anna->id,
            'customer_id' => $this->customer->id,
            'entry_type_id' => $this->payroll->id,
            'period_key' => $period,
            'status' => $status->value,
            'title' => 'Lohn ' . $period,
        ]);
    }

    public function test_changing_the_validity_recalculates_deadlines_and_the_service_plan(): void {
        $service = $this->payrollService();
        $cells = app(ServicePlanCells::class);
        $key = new ServiceKey((int) $this->payroll->id);
        $this->assertNotNull($this->deadline('contribution_statement', '2026-03'));
        $this->assertNotNull($cells->scope($this->customer, $key, PeriodKey::parse('2026-03')));

        $this->actingAs($this->anna)->get(route('customers.services.edit', [$this->customer, $service]) . '?dialog=1')
            ->assertOk()
            ->assertSee(__('customer_deadline.service.edit_title'))
            ->assertSee(__('customer_deadline.service.delete'));

        $this->actingAs($this->anna)->put(route('customers.services.update', [$this->customer, $service]), ['valid_from' => '2026-05-01'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');
        $this->assertSame('2026-05-01', $service->refresh()->valid_from->toDateString());
        $this->assertNull($this->deadline('contribution_statement', '2026-03'), 'März liegt jetzt vor dem Beginn');
        $this->assertNotNull($this->deadline('contribution_statement', '2026-05'));
        $this->assertNull($cells->scope($this->customer, $key, PeriodKey::parse('2026-03')));

        $this->actingAs($this->anna)->put(route('customers.services.update', [$this->customer, $service]), ['valid_until' => '2026-06-30'])->assertSessionHasNoErrors();
        $this->assertSame('2026-06-30', $service->refresh()->valid_until?->toDateString());
        $this->assertNull($this->deadline('contribution_due', '2026-07'));

        // Leeres „Gültig bis“ öffnet die beendete Leistung wieder.
        $this->actingAs($this->anna)->put(route('customers.services.update', [$this->customer, $service]), ['valid_until' => ''])->assertSessionHasNoErrors();
        $this->assertNull($service->refresh()->valid_until);
        $this->assertNotNull($this->deadline('contribution_due', '2026-07'));
    }

    public function test_update_changes_only_the_fields_that_were_sent(): void {
        $service = $this->payrollService();

        $this->actingAs($this->anna)->put(route('customers.services.update', [$this->customer, $service]), ['note' => '  Tippfehler behoben  '])->assertSessionHasNoErrors();
        $service->refresh();
        $this->assertSame('Tippfehler behoben', $service->note);
        $this->assertTrue($service->is_mandatory);
        $this->assertSame(PeriodKind::Month, $service->period_kind);
        $this->assertSame((int) $this->payroll->id, (int) $service->entry_type_id);
        $this->assertSame('2026-01-01', $service->valid_from->toDateString());

        $this->actingAs($this->anna)->put(route('customers.services.update', [$this->customer, $service]), ['is_mandatory' => '0', 'period_kind' => 'quarter'])->assertSessionHasNoErrors();
        $service->refresh();
        $this->assertFalse($service->is_mandatory);
        $this->assertSame(PeriodKind::Quarter, $service->period_kind);
        $this->assertSame('Tippfehler behoben', $service->note);
    }

    public function test_the_end_must_not_lie_before_the_start(): void {
        $service = $this->payrollService();
        app(CustomerServiceManager::class)->end($service, CarbonImmutable::parse('2026-06-30'));

        $this->actingAs($this->anna)->put(route('customers.services.update', [$this->customer, $service]), ['valid_from' => '2026-08-01'])->assertSessionHasErrors('valid_until');
        $this->assertSame('2026-01-01', $service->refresh()->valid_from->toDateString());
    }

    public function test_the_entry_type_changes_only_while_nothing_depends_on_the_service(): void {
        $service = $this->payrollService();
        $other = EntryType::factory()->create(['organization_id' => $this->organization->id, 'slug' => 'beratung', 'label' => 'Beratung']);

        $this->actingAs($this->anna)->put(route('customers.services.update', [$this->customer, $service]), ['entry_type_id' => $other->sqid])->assertSessionHasNoErrors();
        $this->assertSame((int) $other->id, (int) $service->refresh()->entry_type_id);
        $this->assertNull($this->deadline('contribution_statement', '2026-03'), 'ohne Lohnleistung kein Beitragsnachweis');

        $this->actingAs($this->anna)->put(route('customers.services.update', [$this->customer, $service]), ['entry_type_id' => $this->payroll->sqid])->assertSessionHasNoErrors();
        $this->order('2026-03');

        $this->actingAs($this->anna)->put(route('customers.services.update', [$this->customer, $service]), ['entry_type_id' => $other->sqid])->assertSessionHasErrors('entry_type_id');
        $this->assertSame((int) $this->payroll->id, (int) $service->refresh()->entry_type_id);
        $this->actingAs($this->anna)->get(route('customers.services.edit', [$this->customer, $service]) . '?dialog=1')
            ->assertOk()
            ->assertSee(__('customer_deadline.service.entry_type_locked'))
            ->assertDontSee(__('customer_deadline.service.delete_confirm'));
    }

    public function test_an_unused_service_is_deleted_and_its_open_deadlines_disappear(): void {
        $service = $this->payrollService();
        $this->assertNotNull($this->deadline('contribution_statement', '2026-03'));
        // Eine erledigte Frist, die nicht aus der Leistung stammt, hält sie nicht fest.
        $vat = $this->deadline('vat_advance', '2026-03');
        $this->assertNotNull($vat);
        $this->actingAs($this->anna)->post(route('customer-deadlines.update', $vat), ['action' => 'complete'])->assertSessionHasNoErrors();
        $this->assertSame(['orders' => 0, 'annotations' => 0, 'deadlines' => 0], app(CustomerServiceManager::class)->usage($service));
        $this->assertNotNull(CustomerService::query()->find($service->id), 'die Gegenprobe der Nutzung rollt zurück');

        $this->actingAs($this->anna)->delete(route('customers.services.destroy', [$this->customer, $service]))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $this->assertNull(CustomerService::query()->find($service->id));
        $this->assertNull($this->deadline('contribution_statement', '2026-03'));
        $this->assertNull($this->deadline('contribution_due', '2026-04'));
        $this->assertSame(CustomerDeadlineStatus::Completed, $vat->refresh()->status);
    }

    public function test_a_service_with_a_completed_deadline_cannot_be_deleted(): void {
        $service = $this->payrollService();
        $statement = $this->deadline('contribution_statement', '2026-03');
        $this->assertNotNull($statement);
        $this->actingAs($this->anna)->post(route('customer-deadlines.update', $statement), ['action' => 'complete'])->assertSessionHasNoErrors();
        $this->assertSame(1, app(CustomerServiceManager::class)->usage($service)['deadlines']);

        $this->actingAs($this->anna)->delete(route('customers.services.destroy', [$this->customer, $service]))->assertSessionHasErrors('service');

        $this->assertNotNull(CustomerService::query()->find($service->id));
        $this->assertSame(CustomerDeadlineStatus::Completed, $statement->refresh()->status);
    }

    public function test_orders_and_service_plan_details_in_the_validity_keep_a_service(): void {
        $service = $this->payrollService();
        $manager = app(CustomerServiceManager::class);

        $this->order('2025-12');
        $this->order('2026-02', Status::Cancelled);
        $this->assertSame(0, $manager->usage($service)['orders'], 'vor dem Beginn oder storniert zählt nicht');

        $this->order('2026-02');
        CustomerServiceWaiver::factory()->create([
            'organization_id' => $this->organization->id,
            'customer_id' => $this->customer->id,
            'entry_type_id' => $this->payroll->id,
            'period_key' => '2026-08',
        ]);
        $usage = $manager->usage($service);
        $this->assertSame(1, $usage['orders']);
        $this->assertSame(1, $usage['annotations']);

        $this->actingAs($this->anna)->delete(route('customers.services.destroy', [$this->customer, $service]))->assertSessionHasErrors('service');
        $this->assertNotNull(CustomerService::query()->find($service->id));
    }

    public function test_other_organisations_wrong_customers_and_people_without_permission_are_rejected(): void {
        $service = $this->payrollService();
        $update = route('customers.services.update', [$this->customer, $service]);
        $destroy = route('customers.services.destroy', [$this->customer, $service]);
        $edit = route('customers.services.edit', [$this->customer, $service]) . '?dialog=1';

        $worker = $this->userWithRole(UserRole::User->value);
        $this->actingAs($worker)->get($edit)->assertForbidden();
        $this->actingAs($worker)->put($update, ['note' => 'x'])->assertForbidden();
        $this->actingAs($worker)->delete($destroy)->assertForbidden();

        $sibling = Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Nachbar Probe']);
        $this->actingAs($this->anna)->get(route('customers.services.edit', [$sibling, $service]) . '?dialog=1')->assertNotFound();
        $this->actingAs($this->anna)->put(route('customers.services.update', [$sibling, $service]), ['note' => 'x'])->assertNotFound();
        $this->actingAs($this->anna)->delete(route('customers.services.destroy', [$sibling, $service]))->assertNotFound();

        $foreign = Organization::factory()->create();
        $stranger = $this->userWithRole(UserRole::Teamleitung->value, $foreign);
        app()->instance('currentOrganization', $foreign);
        $this->actingAs($stranger)->get($edit)->assertNotFound();
        $this->actingAs($stranger)->put($update, ['note' => 'x'])->assertNotFound();
        $this->actingAs($stranger)->delete($destroy)->assertNotFound();

        $service = CustomerService::query()->withoutGlobalScopes()->findOrFail($service->id);
        $this->assertNull($service->note);
    }
}
