<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : CustomerDocumentExpectationFactory.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Database\Factories\Diary;

use App\Models\Classification\EntryType;
use App\Models\Customer\Customer;
use App\Models\Diary\CustomerDocumentExpectation;
use App\Models\Platform\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Erwartete Unterlage eines erfundenen Kunden, bei jedem Auftrag der Leistung.
 *
 * @extends Factory<CustomerDocumentExpectation>
 */
class CustomerDocumentExpectationFactory extends Factory {
    protected $model = CustomerDocumentExpectation::class;

    /** @return array<string, mixed> */
    public function definition(): array {
        return [
            'organization_id' => Organization::factory(),
            'customer_id' => static fn (array $attributes) => Customer::factory()->create(['organization_id' => $attributes['organization_id']])->id,
            'entry_type_id' => static fn (array $attributes) => EntryType::factory()->create(['organization_id' => $attributes['organization_id']])->id,
            'product_group_code' => null,
            'code' => null,
            'title' => $this->faker->randomElement(['Kontoauszüge', 'Belege Kasse', 'Lohnunterlagen', 'Aufmaß']),
            'note' => null,
            'is_important' => false,
            'period_kind' => null,
            'sort_order' => 0,
            'is_active' => true,
        ];
    }

    /** Vorlage der Organisation (ohne Kunde). */
    public function template(string $code = 'vorlage'): static {
        return $this->state(['customer_id' => null, 'code' => $code]);
    }
}
