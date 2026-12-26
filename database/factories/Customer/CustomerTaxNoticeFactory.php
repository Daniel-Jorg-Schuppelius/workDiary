<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : CustomerTaxNoticeFactory.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Database\Factories\Customer;

use App\Models\Customer\{Customer, CustomerTaxNotice};
use App\Models\Platform\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Einkommensteuerbescheid des Vorjahres, am 27.11.2025 zur Post gegeben; Kunde erfunden.
 *
 * @extends Factory<CustomerTaxNotice>
 */
class CustomerTaxNoticeFactory extends Factory {
    protected $model = CustomerTaxNotice::class;

    /** @return array<string, mixed> */
    public function definition(): array {
        return [
            'organization_id' => Organization::factory(),
            'customer_id' => static fn (array $attributes) => Customer::factory()->create(['organization_id' => $attributes['organization_id']])->id,
            'product_group_code' => 'einkommensteuer',
            'period_key' => '2024',
            'issued_on' => '2025-11-27',
            'posted_on' => '2025-11-27',
            'notified_on' => '2025-12-01',
            'holiday_region' => 'Germany\Berlin',
            'is_region_assumed' => false,
        ];
    }
}
