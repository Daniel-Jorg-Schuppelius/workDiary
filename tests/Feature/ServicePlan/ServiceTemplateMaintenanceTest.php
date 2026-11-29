<?php
/*
 * Created on   : Sun Nov 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ServiceTemplateMaintenanceTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\ServicePlan;

use App\Enums\Period\PeriodKind;
use App\Enums\User\UserRole;
use App\Models\Classification\EntryType;
use App\Models\Customer\{Customer, CustomerService};
use App\Models\Platform\{Organization, User};
use App\Models\ServicePlan\ServiceTemplate;
use App\Services\ServicePlan\Dto\{ServiceKey, ServicePlanColumn};
use App\Services\ServicePlan\{ServicePlanCatalog, ServiceTemplates};
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Leistungsvorlagen je Organisation pflegen (Feature 199): anlegen, ändern,
 * abschalten, löschen. Die Leistung einer Vorlage steht fest, sobald Kunden
 * sie führen; das Branchenprofil ergänzt nur Leistungen ohne Vorlage.
 * Erfundene Kunden und Leistungen.
 */
final class ServiceTemplateMaintenanceTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $admin;

    private EntryType $payroll;

    private EntryType $closing;

    protected function setUp(): void {
        parent::setUp();
        Carbon::setTestNow('2026-05-15 09:00:00');
        $this->setUpOrganization();
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->organization->id);
        $this->admin = $this->orgAdmin();
        $this->payroll = EntryType::factory()->create(['organization_id' => $this->organization->id, 'slug' => 'lohn', 'label' => 'Lohn']);
        $this->closing = EntryType::factory()->create(['organization_id' => $this->organization->id, 'slug' => 'abschluss', 'label' => 'Abschluss']);
    }

    protected function tearDown(): void {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @param array<string, mixed> $attributes */
    private function template(EntryType $type, array $attributes = []): ServiceTemplate {
        return ServiceTemplate::factory()->create(array_replace([
            'organization_id' => $this->organization->id,
            'entry_type_id' => $type->id,
            'period_kind' => PeriodKind::Month,
            'label' => 'Lohnabrechnung',
            'sort' => 10,
        ], $attributes));
    }

    private function serviceFor(EntryType $type): CustomerService {
        return CustomerService::factory()->create([
            'organization_id' => $this->organization->id,
            'customer_id' => Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Bäckerei Probe'])->id,
            'entry_type_id' => $type->id,
            'period_kind' => PeriodKind::Month,
        ]);
    }

    public function test_a_template_is_created_listed_and_offered_for_new_customers(): void {
        $this->template($this->closing, ['label' => 'Jahresabschluss', 'period_kind' => PeriodKind::Year, 'sort' => 30]);

        $this->actingAs($this->admin)->get(route('service-plan.templates.create'))->assertOk()
            ->assertSee('action="' . route('service-plan.templates.store') . '"', false);
        $this->actingAs($this->admin)->post(route('service-plan.templates.store'), [
            'label' => 'Lohnabrechnung',
            'label_i18n' => ['en' => 'Payroll', 'fr' => ''],
            'entry_type_id' => $this->payroll->sqid,
            'product_group_code' => '',
            'period_kind' => PeriodKind::Month->value,
            'is_mandatory' => '0',
            'is_active' => '1',
            'sort' => '',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $template = ServiceTemplate::query()->where('entry_type_id', $this->payroll->id)->sole();
        $this->assertSame((int) $this->organization->id, (int) $template->organization_id);
        $this->assertSame('Lohnabrechnung', $template->label);
        $this->assertSame(['en' => 'Payroll'], $template->label_i18n);
        $this->assertNull($template->product_group_code);
        $this->assertSame(PeriodKind::Month, $template->period_kind);
        $this->assertFalse($template->is_mandatory);
        $this->assertTrue($template->is_active);
        $this->assertSame(40, $template->sort, 'ohne Angabe ans Ende');
        $this->assertSame((int) $this->admin->id, (int) $template->created_by);

        $this->actingAs($this->admin)->get(route('service-plan.templates.index'))->assertOk()
            ->assertSee('Lohnabrechnung')->assertSee('Jahresabschluss')
            ->assertSee(route('service-plan.templates.edit', $template), false);
        $this->actingAs($this->admin)->get(route('customers.create'))->assertOk()->assertSee($template->sqid);
    }

    public function test_each_service_has_one_template_and_foreign_entry_types_are_rejected(): void {
        $this->template($this->payroll);

        $payload = ['label' => 'Lohn doppelt', 'entry_type_id' => $this->payroll->sqid, 'period_kind' => PeriodKind::Month->value];
        $this->actingAs($this->admin)->post(route('service-plan.templates.store'), $payload)->assertSessionHasErrors('entry_type_id');
        $this->actingAs($this->admin)->post(route('service-plan.templates.store'), array_replace($payload, ['product_group_code' => 'gibt-es-nicht']))
            ->assertSessionHasErrors('product_group_code');

        $foreignType = EntryType::factory()->create(['organization_id' => Organization::factory()->create()->id]);
        $this->actingAs($this->admin)->post(route('service-plan.templates.store'), array_replace($payload, ['entry_type_id' => $foreignType->sqid]))
            ->assertSessionHasErrors('entry_type_id');

        $this->assertSame(1, ServiceTemplate::query()->count());
    }

    public function test_update_changes_only_the_fields_that_were_sent(): void {
        $template = $this->template($this->payroll, ['label_i18n' => ['en' => 'Payroll'], 'is_mandatory' => true]);

        $this->actingAs($this->admin)->get(route('service-plan.templates.edit', $template))->assertOk()
            ->assertSee('Payroll')
            ->assertSee('action="' . route('service-plan.templates.destroy', $template) . '"', false);
        $this->actingAs($this->admin)->put(route('service-plan.templates.update', $template), ['label' => 'Lohn und Gehalt', 'sort' => 5])
            ->assertSessionHasNoErrors();

        $template->refresh();
        $this->assertSame('Lohn und Gehalt', $template->label);
        $this->assertSame(5, $template->sort);
        $this->assertSame(['en' => 'Payroll'], $template->label_i18n);
        $this->assertSame((int) $this->payroll->id, (int) $template->entry_type_id);
        $this->assertSame(PeriodKind::Month, $template->period_kind);
        $this->assertTrue($template->is_mandatory);
        $this->assertTrue($template->is_active);

        // Unbenutzt lässt sich auch die Leistung selbst umhängen, aber nicht auf eine vergebene.
        $this->template($this->closing, ['label' => 'Jahresabschluss']);
        $this->actingAs($this->admin)->put(route('service-plan.templates.update', $template), ['entry_type_id' => $this->closing->sqid])
            ->assertSessionHasErrors('entry_type_id');
        $free = EntryType::factory()->create(['organization_id' => $this->organization->id, 'slug' => 'gehalt', 'label' => 'Gehalt']);
        $this->actingAs($this->admin)->put(route('service-plan.templates.update', $template), ['entry_type_id' => $free->sqid, 'period_kind' => PeriodKind::Quarter->value])
            ->assertSessionHasNoErrors();
        $template->refresh();
        $this->assertSame((int) $free->id, (int) $template->entry_type_id);
        $this->assertSame(PeriodKind::Quarter, $template->period_kind);
    }

    public function test_a_template_in_use_keeps_its_service_and_is_deactivated_instead_of_deleted(): void {
        $template = $this->template($this->payroll);
        $this->serviceFor($this->payroll);
        $organizationId = (int) $this->organization->id;
        $key = new ServiceKey((int) $this->payroll->id);
        $columns = static fn (): array => array_map(static fn (ServicePlanColumn $column): string => $column->label, app(ServicePlanCatalog::class)->services($organizationId));

        $this->actingAs($this->admin)->get(route('service-plan.templates.edit', $template))->assertOk()
            ->assertSee(__('service_plan.templates.service_locked_hint', ['count' => 1]))
            ->assertDontSee('value="DELETE"', false);
        $this->actingAs($this->admin)->put(route('service-plan.templates.update', $template), ['entry_type_id' => $this->closing->sqid])
            ->assertSessionHasErrors('entry_type_id');
        $this->actingAs($this->admin)->delete(route('service-plan.templates.destroy', $template))->assertSessionHasErrors('template');
        $this->assertSame((int) $this->payroll->id, (int) $template->refresh()->entry_type_id);

        // Abschalten: nicht mehr angeboten und nicht mehr übernommen, der Name im Plan bleibt.
        $this->actingAs($this->admin)->put(route('service-plan.templates.update', $template), ['is_active' => '0'])->assertSessionHasNoErrors();
        $this->assertFalse($template->refresh()->is_active);
        $this->assertSame('Lohnabrechnung', $template->label);
        $this->assertSame([], app(ServiceTemplates::class)->offered($organizationId)->all());
        $this->actingAs($this->admin)->get(route('customers.create'))->assertOk()->assertDontSee($template->sqid);
        $this->assertSame('Lohnabrechnung', app(ServicePlanCatalog::class)->label($organizationId, $key));
        $this->assertSame(['Lohnabrechnung'], $columns());

        $newcomer = Customer::factory()->create(['organization_id' => $organizationId, 'name' => 'Neukunde Probe']);
        $this->assertSame(0, app(ServiceTemplates::class)->applyToCustomer($newcomer, [$template->sqid], $this->admin));
        $this->assertSame(0, CustomerService::query()->where('customer_id', $newcomer->id)->count());

        // Wieder einschalten bietet sie wieder an.
        $this->actingAs($this->admin)->put(route('service-plan.templates.update', $template), ['is_active' => '1'])->assertSessionHasNoErrors();
        $this->assertCount(1, app(ServiceTemplates::class)->offered($organizationId));
    }

    public function test_an_unused_template_is_deleted_and_a_deactivated_one_adds_no_column(): void {
        $template = $this->template($this->payroll, ['is_active' => false]);
        $organizationId = (int) $this->organization->id;

        $this->assertSame([], app(ServicePlanCatalog::class)->services($organizationId), 'abgeschaltet und unbenutzt: keine Spalte');

        $this->actingAs($this->admin)->delete(route('service-plan.templates.destroy', $template))->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseMissing('service_templates', ['id' => $template->id]);
    }

    public function test_the_branch_profile_adds_only_missing_services_and_keeps_own_changes(): void {
        $own = $this->template($this->payroll, ['label' => 'Lohn (eigene Bezeichnung)', 'period_kind' => PeriodKind::Quarter, 'is_active' => false]);
        $rows = [
            ['entry_type' => 'lohn', 'period_kind' => PeriodKind::Month->value, 'label' => 'Lohnabrechnung', 'mandatory' => true],
            ['entry_type' => 'abschluss', 'period_kind' => PeriodKind::Year->value, 'label' => 'Jahresabschluss', 'mandatory' => true],
        ];

        $this->assertSame(['created' => 1, 'skipped' => 1], app(ServiceTemplates::class)->install($this->organization, $rows, $this->admin));

        $own->refresh();
        $this->assertSame('Lohn (eigene Bezeichnung)', $own->label);
        $this->assertSame(PeriodKind::Quarter, $own->period_kind);
        $this->assertFalse($own->is_active, 'abgeschaltet bleibt abgeschaltet');
        $added = ServiceTemplate::query()->where('entry_type_id', $this->closing->id)->sole();
        $this->assertTrue($added->is_active);
        $this->assertSame('Jahresabschluss', $added->label);

        $this->assertSame(['created' => 0, 'skipped' => 2], app(ServiceTemplates::class)->install($this->organization, $rows, $this->admin));
        $this->assertSame(2, ServiceTemplate::query()->count());
    }

    public function test_people_without_permission_and_other_organisations_are_rejected(): void {
        $template = $this->template($this->payroll);
        $worker = $this->userWithRole(UserRole::User->value);

        $this->actingAs($worker)->get(route('service-plan.templates.index'))->assertForbidden();
        $this->actingAs($worker)->get(route('service-plan.templates.create'))->assertForbidden();
        $this->actingAs($worker)->post(route('service-plan.templates.store'), ['label' => 'Fremd', 'entry_type_id' => $this->closing->sqid, 'period_kind' => PeriodKind::Year->value])->assertForbidden();
        $this->actingAs($worker)->get(route('service-plan.templates.edit', $template))->assertForbidden();
        $this->actingAs($worker)->put(route('service-plan.templates.update', $template), ['label' => 'Fremd'])->assertForbidden();
        $this->actingAs($worker)->delete(route('service-plan.templates.destroy', $template))->assertForbidden();
        $this->assertSame('Lohnabrechnung', $template->refresh()->label);
        $this->assertSame(1, ServiceTemplate::query()->count());

        $foreignOrganization = Organization::factory()->create();
        $foreign = ServiceTemplate::factory()->create(['organization_id' => $foreignOrganization->id, 'label' => 'Fremde Vorlage']);
        $this->actingAs($this->admin)->get(route('service-plan.templates.edit', $foreign))->assertNotFound();
        $this->actingAs($this->admin)->put(route('service-plan.templates.update', $foreign), ['label' => 'Übernommen'])->assertNotFound();
        $this->actingAs($this->admin)->delete(route('service-plan.templates.destroy', $foreign))->assertNotFound();
        $this->assertSame('Fremde Vorlage', ServiceTemplate::query()->withoutGlobalScopes()->findOrFail($foreign->id)->label);
        $this->actingAs($this->admin)->get(route('service-plan.templates.index'))->assertOk()->assertDontSee('Fremde Vorlage');
    }
}
