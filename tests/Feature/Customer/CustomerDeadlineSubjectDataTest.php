<?php
/*
 * Created on   : Sun Nov 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : CustomerDeadlineSubjectDataTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Customer;

use App\Enums\Classification\ClassificationDomain;
use App\Enums\Period\PeriodKind;
use App\Enums\Privacy\DataSubjectKind;
use App\Models\Classification\{Classification, EntryType};
use App\Models\Customer\{Customer, CustomerService};
use App\Models\Platform\{Organization, User};
use App\Services\Customer\Deadlines\{CustomerDeadlineProfileService, CustomerDeadlineRuleSets};
use App\Services\Customer\Deadlines\RuleSets\HomeCareDeadlineRuleSet;
use App\Services\Privacy\SubjectData\CustomerDeadlineSection;
use App\Services\Privacy\SubjectDataExporter;
use Carbon\{Carbon, CarbonImmutable};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Auskunft nach Art. 15 (Feature 197): Fristmerkmale je Fassung,
 * Leistungsumfang und Ende der Geschäftsbeziehung des Kunden.
 */
final class CustomerDeadlineSubjectDataTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $admin;

    private Customer $customer;

    protected function setUp(): void {
        parent::setUp();
        Carbon::setTestNow('2026-09-01 09:00:00');
        $this->setUpOrganization(['settings' => ['holidays' => ['provider' => 'Germany\\Berlin']]]);
        $this->admin = $this->orgAdmin();
        $this->customer = Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Erika Beispiel']);
        app(CustomerDeadlineRuleSets::class)->enable($this->organization, [HomeCareDeadlineRuleSet::KEY]);
    }

    protected function tearDown(): void {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_the_section_is_registered_for_customers(): void {
        $sections = app(SubjectDataExporter::class)->sectionsFor(DataSubjectKind::Customer);

        $this->assertCount(1, array_filter($sections, static fn (object $section): bool => $section instanceof CustomerDeadlineSection));
        $this->assertSame('customer_deadlines', (new CustomerDeadlineSection)->key());
        $this->assertSame(__('customer_deadline.dsar.title'), (new CustomerDeadlineSection)->title());
    }

    public function test_the_section_names_trait_versions_services_and_the_end_of_the_relationship(): void {
        $this->careProfile($this->customer, 'care_allowance', '2026-01-01');
        $this->careProfile($this->customer, 'in_kind', '2026-07-01');
        $type = EntryType::factory()->create(['organization_id' => $this->organization->id, 'slug' => 'beratungsbesuch', 'label' => 'Beratungsbesuch']);
        CustomerService::factory()->create([
            'organization_id' => $this->organization->id, 'customer_id' => $this->customer->id, 'entry_type_id' => $type->id,
            'period_kind' => PeriodKind::HalfYear, 'valid_from' => '2026-01-01', 'note' => 'Nur vormittags',
        ]);
        $this->customer->forceFill(['relationship_ended_on' => '2026-08-31'])->save();

        $built = (new CustomerDeadlineSection)->build($this->customer->refresh());

        $topic = (string) __('customer_deadline.dsar.column_topic');
        $value = (string) __('customer_deadline.dsar.column_value');
        $benefit = [];
        foreach ($built['lists'] as $title => $rows) {
            foreach ($rows as $row) {
                if (($row[$topic] ?? null) === __('customer_deadline.trait.benefit')) {
                    $benefit[(string) preg_replace('/ #\d+$/', '', (string) $title)] = $row[$value];
                }
            }
        }
        $this->assertSame([
            __('customer_deadline.dsar.profile_list', ['date' => '2026-01-01']) => __('customer_deadline.option.benefit.care_allowance'),
            __('customer_deadline.dsar.profile_list', ['date' => '2026-07-01']) => __('customer_deadline.option.benefit.in_kind'),
        ], $benefit);

        $firstVersion = collect($built['lists'])->first(static fn (array $rows, string $title): bool => str_starts_with($title, (string) __('customer_deadline.dsar.profile_list', ['date' => '2026-01-01'])));
        $this->assertContains([$topic => __('customer_deadline.profile.rule_set'), $value => __('customer_deadline.rule_set.home_care')], $firstVersion);
        $this->assertContains([$topic => __('customer_deadline.service.valid_until'), $value => '2026-06-30'], $firstVersion);

        $services = $built['lists'][(string) __('customer_deadline.service.title')];
        $this->assertCount(1, $services);
        $this->assertSame('Beratungsbesuch', $services[0][(string) __('customer_deadline.service.entry_type')]);
        $this->assertSame(PeriodKind::HalfYear->label(), $services[0][(string) __('customer_deadline.service.period_kind')]);
        $this->assertSame('2026-01-01', $services[0][(string) __('customer_deadline.profile.valid_from')]);
        $this->assertSame('Nur vormittags', $services[0][(string) __('customer_deadline.dsar.note')]);

        $this->assertSame(
            ['label' => __('customer_deadline.dsar.relationship_ended'), 'value' => '2026-08-31'],
            $built['fields']['relationship_ended_on'],
        );
    }

    public function test_other_customers_and_other_organizations_do_not_appear(): void {
        $neighbour = Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Max Beispiel']);
        $this->careProfile($neighbour, 'combination', '2026-01-01');
        $ownType = EntryType::factory()->create(['organization_id' => $this->organization->id, 'slug' => 'nachbar', 'label' => 'Leistung des Nachbarn']);
        CustomerService::factory()->create(['organization_id' => $this->organization->id, 'customer_id' => $neighbour->id, 'entry_type_id' => $ownType->id]);
        $neighbour->forceFill(['relationship_ended_on' => '2026-05-31'])->save();

        $foreign = Organization::factory()->create();
        $foreignCustomer = Customer::factory()->create(['organization_id' => $foreign->id]);
        $foreignType = EntryType::factory()->create(['organization_id' => $foreign->id, 'slug' => 'fremd', 'label' => 'Leistung der Fremdorganisation']);
        CustomerService::factory()->create(['organization_id' => $foreign->id, 'customer_id' => $foreignCustomer->id, 'entry_type_id' => $foreignType->id]);

        $built = (new CustomerDeadlineSection)->build($this->customer->refresh());

        $this->assertSame(['fields' => [], 'lists' => []], $built);

        // Mit eigenen Daten daneben: nur die eigenen.
        $this->careProfile($this->customer, 'care_allowance', '2026-01-01');
        $json = (string) json_encode((new CustomerDeadlineSection)->build($this->customer->refresh()), JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString((string) __('customer_deadline.option.benefit.care_allowance'), $json);
        $this->assertStringNotContainsString((string) __('customer_deadline.option.benefit.combination'), $json);
        $this->assertStringNotContainsString('Leistung des Nachbarn', $json);
        $this->assertStringNotContainsString('Leistung der Fremdorganisation', $json);
        $this->assertStringNotContainsString('2026-05-31', $json);
    }

    private function careProfile(Customer $customer, string $benefit, string $validFrom): void {
        if (! $customer->classifications()->exists()) {
            $grade = Classification::query()->where('organization_id', $this->organization->id)->where('domain', ClassificationDomain::Pflegegrad->value)->where('code', 'pg3')->first()
                ?? Classification::factory()->create(['organization_id' => $this->organization->id, 'domain' => ClassificationDomain::Pflegegrad->value, 'code' => 'pg3', 'label' => 'Pflegegrad 3']);
            $customer->classifications()->attach($grade->id);
        }
        $ruleSet = app(CustomerDeadlineRuleSets::class)->get($this->organization, HomeCareDeadlineRuleSet::KEY);
        $this->assertNotNull($ruleSet);
        app(CustomerDeadlineProfileService::class)->save($customer, $ruleSet, ['benefit' => $benefit], CarbonImmutable::parse($validFrom), $this->admin, $this->admin);
    }
}
