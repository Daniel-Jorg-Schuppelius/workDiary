<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : CustomerDeadlineDisclosureTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Customer;

use App\Enums\Period\PeriodKind;
use App\Enums\User\UserRole;
use App\Models\Classification\EntryType;
use App\Models\Customer\{Customer, CustomerDeadline, CustomerDeadlineProfile, CustomerService};
use App\Models\Platform\User;
use App\Services\Customer\Deadlines\{CustomerDeadlineGenerator, CustomerDeadlineProfileService, CustomerDeadlineRuleSets};
use App\Services\Customer\Deadlines\RuleSets\TaxAdvisoryDeadlineRuleSet;
use App\Services\Fields\FieldExtensionRegistry;
use Carbon\{Carbon, CarbonImmutable};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Offenlegung und Hinterlegung des Jahresabschlusses (Feature 197, MVP-2069):
 * Merkmale „offenlegungspflichtig“, Größenklasse und Abschlussstichtag im
 * Regelsatz Steuerberatung, Ableitung nur bei sicher erkannter
 * Kapitalgesellschaft mit Jahresabschluss im Leistungsumfang. Termine:
 * `tests/Fixtures/filing-deadlines/annual-accounts-disclosure.php`.
 * Kunden sind erfunden.
 */
final class CustomerDeadlineDisclosureTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $admin;

    protected function setUp(): void {
        parent::setUp();
        Carbon::setTestNow('2026-03-02 09:00:00');
        $this->setUpOrganization(['settings' => ['holidays' => ['provider' => 'Germany\\Berlin']]]);
        $this->admin = $this->orgAdmin();
        app(CustomerDeadlineRuleSets::class)->enable($this->organization, [TaxAdvisoryDeadlineRuleSet::KEY]);
    }

    protected function tearDown(): void {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @param array<string, mixed> $attributes */
    private function customer(array $attributes = []): Customer {
        return Customer::factory()->create($attributes + ['organization_id' => $this->organization->id, 'name' => 'Muster Handel', 'company' => 'Muster Handel', 'register_number' => null, 'is_consumer' => false]);
    }

    /** @param array<string, mixed> $traits */
    private function profile(Customer $customer, array $traits): void {
        $set = app(CustomerDeadlineRuleSets::class)->get($this->organization, TaxAdvisoryDeadlineRuleSet::KEY);
        $this->assertNotNull($set);
        app(CustomerDeadlineProfileService::class)->save($customer, $set, $traits + ['vat_interval' => 'none', 'wage_tax_interval' => 'none', 'tax_office_state' => 'Germany\\Berlin'], CarbonImmutable::parse('2026-01-01'), null, $this->admin);
    }

    private function accountsService(Customer $customer, ?string $productGroup = 'jahresabschluss'): void {
        $type = EntryType::query()->where('organization_id', $this->organization->id)->where('slug', TaxAdvisoryDeadlineRuleSet::ENTRY_ACCOUNTS)->first()
            ?? EntryType::factory()->create(['organization_id' => $this->organization->id, 'slug' => TaxAdvisoryDeadlineRuleSet::ENTRY_ACCOUNTS, 'label' => 'Abschluss']);
        CustomerService::factory()->create([
            'organization_id' => $this->organization->id,
            'customer_id' => $customer->id,
            'entry_type_id' => $type->id,
            'product_group_code' => $productGroup,
            'period_kind' => PeriodKind::Year,
            'valid_from' => '2026-01-01',
        ]);
    }

    /** @param list<int> $years */
    private function sync(Customer $customer, array $years = [2026, 2027]): void {
        $set = app(CustomerDeadlineRuleSets::class)->get($this->organization, TaxAdvisoryDeadlineRuleSet::KEY);
        $this->assertNotNull($set);
        app(CustomerDeadlineGenerator::class)->syncCustomer($customer, $set, $years);
    }

    /**
     * Das Speichern der Merkmale legt die Jahre um heute schon an; `$from` blendet frühere Stichtage aus.
     *
     * @return array<string, string> Fristart|Periode → Fälligkeit
     */
    private function disclosures(Customer $customer, string $from = '2026'): array {
        return CustomerDeadline::query()
            ->where('customer_id', $customer->id)
            ->whereIn('kind', [TaxAdvisoryDeadlineRuleSet::DISCLOSURE, TaxAdvisoryDeadlineRuleSet::DEPOSIT])
            ->where('period_key', '>=', $from)
            ->orderBy('period_key')
            ->get()
            ->mapWithKeys(static fn (CustomerDeadline $deadline): array => [$deadline->kind . '|' . $deadline->period_key->key() => $deadline->due_on->toDateString()])
            ->all();
    }

    public function test_an_explicit_duty_creates_the_disclosure_one_year_after_the_balance_sheet_date_without_shift(): void {
        $customer = $this->customer();
        $this->profile($customer, ['disclosure' => 'capital', 'size_class' => 'small']);
        $this->sync($customer);

        // 31.12.2028 ist ein Sonntag — die Offenlegungsfrist verschiebt sich nicht (Fixture).
        $this->assertSame([
            TaxAdvisoryDeadlineRuleSet::DISCLOSURE . '|2026' => '2027-12-31',
            TaxAdvisoryDeadlineRuleSet::DISCLOSURE . '|2027' => '2028-12-31',
        ], $this->disclosures($customer));
        $deadline = CustomerDeadline::query()->where('customer_id', $customer->id)->where('period_key', '2027')->sole();
        $this->assertFalse((bool) $deadline->is_region_assumed);
    }

    public function test_micro_companies_deposit_and_a_partnership_under_264a_is_set_by_hand(): void {
        $micro = $this->customer(['name' => 'Kleinst Werk', 'company' => 'Kleinst Werk']);
        $this->profile($micro, ['disclosure' => 'capital', 'size_class' => 'micro']);
        $this->sync($micro, [2026]);
        $this->assertSame([
            TaxAdvisoryDeadlineRuleSet::DEPOSIT . '|2026' => '2027-12-31',
            TaxAdvisoryDeadlineRuleSet::DEPOSIT . '|2027' => '2028-12-31',
        ], $this->disclosures($micro));

        $partnership = $this->customer(['name' => 'Probe Verwaltungs GmbH & Co. KG', 'company' => 'Probe Verwaltungs GmbH & Co. KG']);
        $this->profile($partnership, []);
        $this->accountsService($partnership);
        $this->sync($partnership, [2026]);
        $this->assertSame(1, CustomerDeadlineProfile::query()->where('customer_id', $partnership->id)->count());
        $this->assertSame([], $this->disclosures($partnership), 'Eine GmbH & Co. KG wird nie abgeleitet');

        $this->profile($partnership, ['disclosure' => 'partnership_264a', 'size_class' => 'medium']);
        $this->assertSame([
            TaxAdvisoryDeadlineRuleSet::DISCLOSURE . '|2026' => '2027-12-31',
            TaxAdvisoryDeadlineRuleSet::DISCLOSURE . '|2027' => '2028-12-31',
        ], $this->disclosures($partnership));
    }

    public function test_the_duty_is_derived_only_for_a_recognised_capital_company_with_annual_accounts(): void {
        // Registerangabe wie in BT-47: Nummer mit Registergericht.
        $byRegister = $this->customer(['name' => 'Nordlicht Handel', 'company' => 'Nordlicht Handel', 'register_number' => 'HRB 12345, Amtsgericht Musterstadt']);
        $this->profile($byRegister, []);
        $this->accountsService($byRegister);
        $byName = $this->customer(['name' => 'Beispiel Bau GmbH', 'company' => 'Beispiel Bau GmbH']);
        $this->profile($byName, []);
        $this->accountsService($byName, null);
        $withoutService = $this->customer(['name' => 'Ohne Auftrag GmbH', 'company' => 'Ohne Auftrag GmbH']);
        $this->profile($withoutService, []);
        $soleTrader = $this->customer(['name' => 'Erika Beispiel e. K.', 'company' => 'Erika Beispiel e. K.', 'register_number' => 'HRA 4711']);
        $this->profile($soleTrader, []);
        $this->accountsService($soleTrader);
        $optedOut = $this->customer(['name' => 'Befreit AG', 'company' => 'Befreit AG']);
        $this->profile($optedOut, ['disclosure' => 'none']);
        $this->accountsService($optedOut);

        foreach ([$byRegister, $byName, $withoutService, $soleTrader, $optedOut] as $customer) {
            $this->sync($customer, [2026]);
        }

        $this->assertSame([TaxAdvisoryDeadlineRuleSet::DISCLOSURE . '|2026' => '2027-12-31'], $this->disclosures($byRegister));
        $this->assertSame([TaxAdvisoryDeadlineRuleSet::DISCLOSURE . '|2026' => '2027-12-31'], $this->disclosures($byName));
        $this->assertSame([], $this->disclosures($withoutService));
        $this->assertSame([], $this->disclosures($soleTrader));
        $this->assertSame([], $this->disclosures($optedOut));

        $set = app(CustomerDeadlineRuleSets::class)->get($this->organization, TaxAdvisoryDeadlineRuleSet::KEY);
        $this->assertNotNull($set);
        $this->assertSame([__('customer_deadline.derived.disclosure') => __('customer_deadline.derived.capital_register')], $set->derivedTraits($byRegister));
        $this->assertSame([__('customer_deadline.derived.disclosure') => __('customer_deadline.derived.capital_name')], $set->derivedTraits($byName));
        $this->assertSame([], $set->derivedTraits($soleTrader));
    }

    public function test_the_balance_sheet_date_is_entered_as_day_and_month_and_moves_the_deadline(): void {
        $customer = $this->customer(['name' => 'Saison GmbH', 'company' => 'Saison GmbH']);
        $anna = $this->userWithRole(UserRole::Teamleitung->value, attributes: ['name' => 'Anna Beispiel']);
        $traits = ['vat_interval' => 'none', 'wage_tax_interval' => 'none', 'tax_office_state' => 'Germany\\Berlin', 'disclosure' => 'capital', 'size_class' => 'large'];

        $this->actingAs($anna)->post(route('customers.deadline-profile.store', $customer), [
            'rule_set' => TaxAdvisoryDeadlineRuleSet::KEY,
            'valid_from' => '2026-01-01',
            'traits' => $traits + ['balance_sheet_date' => '31.02'],
        ])->assertSessionHasErrors('traits.balance_sheet_date');

        $this->actingAs($anna)->post(route('customers.deadline-profile.store', $customer), [
            'rule_set' => TaxAdvisoryDeadlineRuleSet::KEY,
            'valid_from' => '2026-01-01',
            'traits' => $traits + ['balance_sheet_date' => '30.06.'],
        ])->assertSessionHasNoErrors();

        $profile = CustomerDeadlineProfile::query()->where('customer_id', $customer->id)->sole();
        $this->assertSame('06-30', $profile->traitValues()->get('balance_sheet_date'));
        $field = $profile->traits?->schema->get('balance_sheet_date');
        $this->assertNotNull($field);
        $this->assertSame('30.06.', $profile->traitValues()->display($field, app(FieldExtensionRegistry::class)));

        $this->sync($customer);
        $this->assertSame([
            TaxAdvisoryDeadlineRuleSet::DISCLOSURE . '|2026' => '2027-06-30',
            TaxAdvisoryDeadlineRuleSet::DISCLOSURE . '|2027' => '2028-06-30',
        ], $this->disclosures($customer));
    }

    /** § 188 Abs. 3 BGB: Stichtag 29.02. — Frist am 28.02. des Folgejahres. */
    public function test_a_leap_day_balance_sheet_date_ends_on_the_28th_of_february(): void {
        $customer = $this->customer(['name' => 'Schalttag GmbH', 'company' => 'Schalttag GmbH']);
        $this->profile($customer, ['disclosure' => 'capital', 'size_class' => 'small', 'balance_sheet_date' => '29.02']);
        $this->sync($customer, [2027, 2028]);

        $this->assertSame([
            TaxAdvisoryDeadlineRuleSet::DISCLOSURE . '|2027' => '2028-02-28',
            TaxAdvisoryDeadlineRuleSet::DISCLOSURE . '|2028' => '2029-02-28',
        ], $this->disclosures($customer, '2027'));
    }

    /**
     * § 325 Abs. 4 HGB (MVP-2112): kapitalmarktorientiert vier Monate. Die Gesellschaft gilt
     * stets als groß (§ 267 Abs. 3 Satz 2 HGB) und legt offen; das Merkmal ist ausdrücklich,
     * auch ohne Leistung Jahresabschluss, und wird nie abgeleitet.
     */
    public function test_a_capital_market_oriented_company_discloses_within_four_months(): void {
        $listed = $this->customer(['name' => 'Börsenprobe AG', 'company' => 'Börsenprobe AG', 'register_number' => 'HRB 4711, Amtsgericht Musterstadt']);
        $this->profile($listed, ['capital_market_oriented' => true, 'size_class' => 'micro']);
        $this->sync($listed);
        $this->assertSame([
            TaxAdvisoryDeadlineRuleSet::DISCLOSURE . '|2026' => '2027-04-30',
            TaxAdvisoryDeadlineRuleSet::DISCLOSURE . '|2027' => '2028-04-30',
        ], $this->disclosures($listed));

        // Neuer Stichtag: offene Fristen ziehen nach, Ende am Tag gleicher Zahl.
        $this->profile($listed, ['capital_market_oriented' => true, 'balance_sheet_date' => '30.06']);
        $this->sync($listed);
        $this->assertSame([
            TaxAdvisoryDeadlineRuleSet::DISCLOSURE . '|2026' => '2026-10-30',
            TaxAdvisoryDeadlineRuleSet::DISCLOSURE . '|2027' => '2027-10-30',
        ], $this->disclosures($listed));

        $optedOut = $this->customer(['name' => 'Befreit Probe AG', 'company' => 'Befreit Probe AG']);
        $this->profile($optedOut, ['capital_market_oriented' => true, 'disclosure' => 'none']);
        $this->sync($optedOut, [2026]);
        $this->assertSame([], $this->disclosures($optedOut), 'ausdrücklich nicht offenlegungspflichtig');

        $plain = $this->customer(['name' => 'Ohne Börse GmbH', 'company' => 'Ohne Börse GmbH']);
        $this->profile($plain, ['disclosure' => 'capital', 'size_class' => 'large']);
        $this->sync($plain);
        $this->assertSame([
            TaxAdvisoryDeadlineRuleSet::DISCLOSURE . '|2026' => '2027-12-31',
            TaxAdvisoryDeadlineRuleSet::DISCLOSURE . '|2027' => '2028-12-31',
        ], $this->disclosures($plain), 'Gegenprobe: ohne Merkmal ein Jahr');

        $set = app(CustomerDeadlineRuleSets::class)->get($this->organization, TaxAdvisoryDeadlineRuleSet::KEY);
        $this->assertNotNull($set);
        $this->assertNotNull($set->traitSchema()->get('capital_market_oriented'));
        $this->assertSame([__('customer_deadline.derived.disclosure') => __('customer_deadline.derived.capital_register')], $set->derivedTraits($listed), 'abgeleitet wird nur die Kapitalgesellschaft');
    }

    /** Ein Auftrag „Abschluss“ erledigt die Offenlegung nicht — erledigt wird von Hand. */
    public function test_the_disclosure_is_never_completed_by_an_order(): void {
        $set = app(CustomerDeadlineRuleSets::class)->get($this->organization, TaxAdvisoryDeadlineRuleSet::KEY);
        $this->assertNotNull($set);

        $this->assertFalse($set->completes(TaxAdvisoryDeadlineRuleSet::DISCLOSURE, TaxAdvisoryDeadlineRuleSet::ENTRY_ACCOUNTS, 'jahresabschluss'));
        $this->assertFalse($set->completes(TaxAdvisoryDeadlineRuleSet::DEPOSIT, TaxAdvisoryDeadlineRuleSet::ENTRY_ACCOUNTS, null));
        $this->assertSame(__('customer_deadline.kind.' . TaxAdvisoryDeadlineRuleSet::DEPOSIT), $set->kindLabel(TaxAdvisoryDeadlineRuleSet::DEPOSIT));
    }
}
