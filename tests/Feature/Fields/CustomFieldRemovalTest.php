<?php
/*
 * Created on   : Wed Dec 02 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : CustomFieldRemovalTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Fields;

use App\Models\Customer\Customer;
use App\Models\Fields\{CustomFieldDefinition, CustomFieldValue};
use App\Models\Sales\Lead;
use App\Services\Fields\{CustomFieldService, FieldValues, RetiredFieldValues};
use App\Services\Privacy\SubjectData\CustomerMasterDataSection;
use App\Services\Sales\LeadService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/** Ein einzeln entferntes eigenes Feld behält seine Werte, unsichtbar (MVP-1938). */
class CustomFieldRemovalTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private const array COST = ['label' => 'Kostenstelle', 'type' => 'text'];

    private const array REGION = ['label' => 'Region', 'type' => 'text'];

    private Customer $customer;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        $this->actingAs($this->orgAdmin());
        $this->customer = Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Muster GmbH']);
    }

    /** @param array<string, mixed> ...$rows */
    private function define(array ...$rows): CustomFieldDefinition {
        return app(CustomFieldService::class)->saveDefinition($this->organization, 'customers', array_values($rows));
    }

    /** Dialog absenden: bestehende Felder tragen ihren Schlüssel, neue nicht. */
    private function submit(array ...$rows): void {
        $this->put(route('admin.custom-fields.update', 'customers'), ['is_active' => '1', 'fields' => array_values($rows)])
            ->assertRedirect(route('admin.custom-fields.index'))->assertSessionHasNoErrors();
    }

    private function saveCustomer(array $custom): void {
        $this->put(route('customers.update', $this->customer), ['name' => 'Muster GmbH', 'custom' => ['_sent' => '1'] + $custom])->assertRedirect()->assertSessionHasNoErrors();
    }

    private function values(): FieldValues {
        return Customer::query()->findOrFail($this->customer->id)->customValues();
    }

    public function test_the_value_is_hidden_everywhere_and_comes_back_with_the_field(): void {
        $this->define(self::COST, self::REGION);
        $this->customer->syncCustomFields(['kostenstelle' => 'KST-7', 'region' => 'Nord']);
        $service = app(CustomFieldService::class);

        $this->submit(['key' => 'region'] + self::REGION);
        // Speichern, solange das Feld fehlt — auch mit einem alten Formular.
        $this->saveCustomer(['region' => 'Süd', 'kostenstelle' => 'aus altem Formular']);

        $this->assertNull($this->values()->get('kostenstelle'));
        $this->get(route('customers.show', $this->customer))->assertOk()->assertSee('Süd')->assertDontSee('KST-7');
        $this->get(route('customers.edit', $this->customer))->assertOk()->assertDontSee('KST-7')->assertDontSee('custom[kostenstelle]', false);
        $this->assertSame('Süd', CustomFieldValue::query()->sole()->search_text);
        $fresh = Customer::query()->findOrFail($this->customer->id);
        $this->assertSame(['Süd'], $service->exportRow($fresh));
        $this->assertSame(['Süd'], $fresh->customFieldTexts());

        $this->submit(['key' => 'region'] + self::REGION, ['key' => ''] + self::COST);
        $this->assertSame(['KST-7', 'Süd'], [$this->values()->get('kostenstelle'), $this->values()->get('region')]);
        $this->assertSame("Süd\nKST-7", CustomFieldValue::query()->sole()->search_text);
        $this->assertSame([], RetiredFieldValues::of($this->values()), 'zurückgekehrt, nicht doppelt gespeichert');
        $this->get(route('customers.show', $this->customer))->assertOk()->assertSee('KST-7');
    }

    /** Ein umbenanntes Feld behält seinen Schlüssel; ein anderes Feld unter dem alten Namen zeigt die Werte nicht. */
    public function test_a_different_field_with_the_same_key_never_shows_the_old_values(): void {
        $this->define(self::COST, self::REGION);
        $this->customer->syncCustomFields(['kostenstelle' => 'P-100', 'region' => 'Nord']);
        $this->submit(['key' => 'kostenstelle', 'label' => 'Projektnummer', 'type' => 'text'], ['key' => 'region'] + self::REGION);
        $this->submit(['key' => 'region'] + self::REGION);

        $this->submit(['key' => 'region'] + self::REGION, ['key' => ''] + self::COST);
        $this->assertSame(['region', 'kostenstelle'], CustomFieldDefinition::query()->sole()->schema->keys());
        $this->assertNull($this->values()->get('kostenstelle'));
        // Auch nicht beim nächsten Speichern der Liste, wenn der Schlüssel mitgesendet wird.
        $this->submit(['key' => 'region'] + self::REGION, ['key' => 'kostenstelle', 'help' => 'Siehe Vertrag'] + self::COST);
        $this->assertNull($this->values()->get('kostenstelle'));

        $this->saveCustomer(['region' => 'Nord', 'kostenstelle' => 'KST-9']);
        $this->assertSame('KST-9', $this->values()->get('kostenstelle'));
        $this->assertSame([['key' => 'kostenstelle', 'label' => 'Projektnummer', 'text' => 'P-100', 'value' => 'P-100']], RetiredFieldValues::of($this->values()), 'der Wert des anderen Felds bleibt gespeichert');
    }

    /** Branchenprofile nennen ihren Schlüssel; dann zählt er, auch bei anderer Bezeichnung. */
    public function test_a_named_key_brings_the_value_back(): void {
        $this->define(self::COST, self::REGION);
        $this->customer->syncCustomFields(['kostenstelle' => 'KST-7', 'region' => 'Nord']);
        $this->submit(['key' => 'region'] + self::REGION);

        app(CustomFieldService::class)->mergeDefinition($this->organization, 'customers', [['key' => 'kostenstelle', 'label' => 'Cost centre', 'type' => 'text']]);

        $this->assertSame('KST-7', $this->values()->get('kostenstelle'));
    }

    public function test_a_value_that_does_not_fit_the_new_type_stays_hidden_until_replaced(): void {
        $this->define(self::COST, self::REGION, ['label' => 'Merkmale', 'type' => 'multichoice', 'options' => 'A, B']);
        $this->customer->syncCustomFields(['kostenstelle' => 'KST-7', 'region' => '42', 'merkmale' => ['A', 'B']]);

        // Entfernt und als Datum zurück; Typ am bestehenden Feld geändert (Text → Zahl passt, Mehrfachauswahl → Auswahl nicht).
        $this->submit(['key' => 'region'] + self::REGION, ['key' => 'merkmale', 'label' => 'Merkmale', 'type' => 'multichoice', 'options' => 'A, B']);
        $this->submit(
            ['key' => 'region', 'label' => 'Region', 'type' => 'number'],
            ['key' => 'merkmale', 'label' => 'Merkmale', 'type' => 'choice', 'options' => 'A, B'],
            ['key' => '', 'label' => 'Kostenstelle', 'type' => 'date'],
        );

        $values = $this->values();
        $this->assertEquals([42, null, null], [$values->get('region'), $values->get('merkmale'), $values->get('kostenstelle')]);
        $this->get(route('customers.show', $this->customer))->assertOk()->assertDontSee('KST-7');
        $this->get(route('customers.edit', $this->customer))->assertOk()->assertDontSee('KST-7');

        // Leer gespeichert bleibt der alte Wert liegen, ein neuer ersetzt ihn.
        $this->saveCustomer(['region' => '42']);
        $this->assertSame(['kostenstelle', 'merkmale'], collect(RetiredFieldValues::of($this->values()))->pluck('key')->sort()->values()->all());
        $this->saveCustomer(['region' => '42', 'kostenstelle' => '2027-01-31', 'merkmale' => 'B']);
        $this->assertSame(['2027-01-31', 'B'], [$this->values()->get('kostenstelle'), $this->values()->get('merkmale')]);
        $this->assertSame([], RetiredFieldValues::of($this->values()));
    }

    public function test_changing_the_type_back_brings_the_value_back(): void {
        $this->define(['label' => 'Merkmale', 'type' => 'multichoice', 'options' => 'A, B']);
        $this->customer->syncCustomFields(['merkmale' => ['A', 'B']]);

        $this->submit(['key' => 'merkmale', 'label' => 'Merkmale', 'type' => 'choice', 'options' => 'A, B']);
        $this->submit(['key' => 'merkmale', 'label' => 'Merkmale', 'type' => 'multichoice', 'options' => 'A, B']);

        $this->assertSame(['A', 'B'], $this->values()->get('merkmale'));
    }

    /** Altbestand: Wert ohne Feld, und ein Wert, dessen Form nicht mehr zum Typ passt. */
    public function test_stored_leftovers_survive_and_never_break_the_form(): void {
        $this->define(self::REGION, ['label' => 'Stufe', 'type' => 'choice', 'options' => 'A, B']);
        $this->customer->syncCustomFields(['region' => 'Nord']);
        CustomFieldValue::query()->sole()->forceFill(['values' => ['region' => 'Nord', 'kostenstelle' => 'KST-7', 'stufe' => ['A', 'B']]])->save();

        $this->get(route('customers.edit', $this->customer))->assertOk();
        $this->get(route('customers.show', $this->customer))->assertOk()->assertDontSee('KST-7');
        $this->saveCustomer(['region' => 'Süd', 'stufe' => 'A']);
        $this->assertSame(['KST-7', 'A'], [$this->values()->get('kostenstelle'), $this->values()->get('stufe')]);

        $this->submit(['key' => 'region'] + self::REGION, ['key' => 'stufe', 'label' => 'Stufe', 'type' => 'choice', 'options' => 'A, B'], ['key' => ''] + self::COST);
        $this->get(route('customers.show', $this->customer))->assertOk()->assertSee('KST-7');
    }

    public function test_disclosure_names_the_value_and_anonymization_deletes_it(): void {
        $this->define(self::COST, self::REGION);
        $this->customer->syncCustomFields(['kostenstelle' => 'KST-7', 'region' => 'Nord']);
        $this->submit(['key' => 'region'] + self::REGION);

        $section = app(CustomerMasterDataSection::class)->build(Customer::query()->findOrFail($this->customer->id));
        $text = json_encode($section, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString((string) __('fields.custom.retired', ['label' => 'Kostenstelle']), $text);
        $this->assertStringContainsString('KST-7', $text);

        $lead = Lead::query()->create(['organization_id' => $this->organization->id, 'source' => 'web', 'company' => 'Beispiel Lead GmbH']);
        $service = app(CustomFieldService::class);
        $service->saveDefinition($this->organization, 'leads', [self::COST, self::REGION]);
        $lead->syncCustomFields(['kostenstelle' => 'KST-8']);
        $service->saveDefinition($this->organization, 'leads', [['key' => 'region'] + self::REGION]);
        $this->assertSame(1, CustomFieldValue::query()->where('subject_type', 'leads')->count());
        app(LeadService::class)->anonymize($lead->refresh());
        $this->assertSame(0, CustomFieldValue::query()->where('subject_type', 'leads')->count());
    }
}
