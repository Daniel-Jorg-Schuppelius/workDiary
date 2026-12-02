<?php
/*
 * Created on   : Wed Dec 02 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : CustomFieldRetentionTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Fields;

use App\Models\Article\Article;
use App\Models\Asset\Asset;
use App\Models\Customer\Customer;
use App\Models\Diary\DiaryEntry;
use App\Models\Fields\{CustomFieldDefinition, CustomFieldValue};
use App\Models\Platform\User;
use App\Models\Project\Project;
use App\Models\Sales\Lead;
use App\Models\Supplier\Supplier;
use App\Services\Fields\CustomFieldService;
use App\Services\Privacy\SubjectData\CustomerMasterDataSection;
use App\Services\Sales\LeadService;
use App\Support\MorphMap;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/** Eigene Felder: Abschalten, Umbenennen und Teil-Anfragen verlieren keine Werte (MVP-1911). */
class CustomFieldRetentionTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $admin;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        $this->admin = $this->orgAdmin();
        $this->actingAs($this->admin);
    }

    private function define(string $alias, bool $active = true): CustomFieldDefinition {
        return app(CustomFieldService::class)->saveDefinition($this->organization, $alias, [
            ['label' => 'Kostenstelle', 'type' => 'text'],
            ['label' => 'Merkmale', 'type' => 'multichoice', 'options' => 'A, B'],
        ], $active);
    }

    /** @param  class-string<Model>  $class */
    private function subject(string $class): Model {
        $attributes = ['organization_id' => $this->organization->id];

        return match ($class) {
            DiaryEntry::class => DiaryEntry::factory()->for($this->admin)->create($attributes),
            Lead::class => $this->lead(),
            default => $class::factory()->create($attributes),
        };
    }

    private function lead(): Lead {
        return Lead::query()->create(['organization_id' => $this->organization->id, 'source' => 'web', 'company' => 'Beispiel Lead GmbH', 'created_by' => $this->admin->id]);
    }

    public function test_saving_with_a_disabled_list_keeps_the_values_of_every_subject(): void {
        foreach ([Customer::class, Supplier::class, Lead::class, DiaryEntry::class, Asset::class, Article::class, Project::class] as $class) {
            $definition = $this->define(MorphMap::alias($class));
            $model = $this->subject($class);
            $model->syncCustomFields(['kostenstelle' => 'KST-7', 'merkmale' => ['A']]);

            app(CustomFieldService::class)->setActive($definition, false);
            $model->fresh()->syncCustomFields([]);
            app(CustomFieldService::class)->setActive($definition, true);

            $this->assertSame('KST-7', $model->fresh()->customValues()->get('kostenstelle'), $class);
            $this->assertSame(['A'], $model->fresh()->customValues()->get('merkmale'), $class);
        }
    }

    public function test_customer_form_saved_while_the_list_is_off_keeps_the_values(): void {
        $definition = $this->define('customers');
        $customer = Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Muster GmbH']);
        $customer->syncCustomFields(['kostenstelle' => 'KST-7']);

        $this->patch(route('admin.custom-fields.toggle', 'customers'))->assertRedirect();
        $this->get(route('customers.edit', $customer))->assertOk()->assertDontSee('custom[kostenstelle]', false);
        $this->put(route('customers.update', $customer), ['name' => 'Muster AG'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('Muster AG', $customer->fresh()?->name);
        // Auch ein Formular, das vor dem Abschalten offen war, schreibt nichts mehr.
        $this->put(route('customers.update', $customer), ['name' => 'Muster AG', 'custom' => ['kostenstelle' => 'ALT']])->assertRedirect();

        $this->patch(route('admin.custom-fields.toggle', 'customers'))->assertRedirect();
        $this->assertTrue($definition->refresh()->is_active);
        $this->get(route('customers.show', $customer))->assertOk()->assertSee('KST-7');
    }

    public function test_request_without_the_section_changes_nothing_but_an_emptied_section_clears(): void {
        $this->define('customers');
        $customer = Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Muster GmbH']);
        $customer->syncCustomFields(['kostenstelle' => 'KST-7', 'merkmale' => ['A', 'B']]);

        $this->put(route('customers.update', $customer), ['name' => 'Muster GmbH'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('KST-7', $customer->fresh()?->customValues()->get('kostenstelle'));

        $this->get(route('customers.edit', $customer))->assertOk()->assertSee('custom[_sent]', false);
        $this->put(route('customers.update', $customer), ['name' => 'Muster GmbH', 'custom' => ['_sent' => '1', 'kostenstelle' => 'KST-7']])->assertRedirect();
        $values = $customer->fresh()?->customValues();
        $this->assertSame('KST-7', $values?->get('kostenstelle'));
        $this->assertNull($values?->get('merkmale'), 'Alle Haken entfernt: die Auswahl ist leer.');
        $this->assertFalse($values?->has('_sent'));
    }

    public function test_required_fields_still_apply_when_creating_without_the_section(): void {
        app(CustomFieldService::class)->saveDefinition($this->organization, 'customers', [['label' => 'Kostenstelle', 'type' => 'text', 'required' => '1']]);

        $this->post(route('customers.store'), ['name' => 'Muster GmbH'])->assertSessionHasErrors('custom.kostenstelle');
    }

    public function test_renamed_field_keeps_its_key_and_value(): void {
        $this->define('customers');
        $customer = Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Muster GmbH']);
        $customer->syncCustomFields(['kostenstelle' => 'KST-7']);

        $this->get(route('admin.custom-fields.edit', 'customers'))->assertOk()->assertSee("fieldName(i, 'key')", false);
        $this->put(route('admin.custom-fields.update', 'customers'), ['is_active' => '1', 'fields' => [
            ['key' => 'kostenstelle', 'label' => 'Kostenträger', 'type' => 'text'],
            ['key' => '', 'label' => 'Kostenstelle', 'type' => 'text'],
        ]])->assertRedirect(route('admin.custom-fields.index'))->assertSessionHasNoErrors();

        $this->assertSame(['kostenstelle', 'kostenstelle_2'], CustomFieldDefinition::query()->sole()->schema->keys());
        $this->put(route('customers.update', $customer), ['name' => 'Muster GmbH', 'custom' => ['_sent' => '1', 'kostenstelle' => 'KST-7', 'kostenstelle_2' => 'neu']])->assertRedirect();
        $values = $customer->fresh()?->customValues();
        $this->assertSame('KST-7', $values?->get('kostenstelle'));
        $this->assertSame('neu', $values?->get('kostenstelle_2'));
        $this->get(route('customers.show', $customer))->assertOk()->assertSee('Kostenträger')->assertSee('KST-7');
    }

    public function test_switching_the_list_off_in_the_dialog_hides_the_values_from_search(): void {
        $this->define('customers');
        Customer::factory()->create(['organization_id' => $this->organization->id])->syncCustomFields(['kostenstelle' => 'KST-7']);

        $this->define('customers', false);
        $this->assertNull(CustomFieldValue::query()->sole()->search_text);
        $this->define('customers');
        $this->assertSame('KST-7', CustomFieldValue::query()->sole()->search_text);
    }

    public function test_disclosure_contains_stored_values_of_a_disabled_list(): void {
        $definition = $this->define('customers');
        $customer = Customer::factory()->create(['organization_id' => $this->organization->id]);
        $customer->syncCustomFields(['kostenstelle' => 'KST-7']);
        app(CustomFieldService::class)->setActive($definition, false);

        $this->assertStringContainsString('KST-7', json_encode(app(CustomerMasterDataSection::class)->build($customer->fresh()), JSON_THROW_ON_ERROR));
    }

    public function test_lead_anonymization_still_deletes_the_values(): void {
        $definition = $this->define('leads');
        $lead = $this->lead();
        $lead->syncCustomFields(['kostenstelle' => 'KST-7']);
        app(CustomFieldService::class)->setActive($definition, false);

        app(LeadService::class)->anonymize($lead);

        $this->assertSame(0, CustomFieldValue::query()->count());
    }
}
