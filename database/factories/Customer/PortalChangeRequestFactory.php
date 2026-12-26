<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PortalChangeRequestFactory.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Database\Factories\Customer;

use App\Enums\Customer\{PortalChangeKind, PortalChangeRequestStatus};
use App\Models\Customer\{Customer, PortalChangeRequest};
use App\Models\Platform\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Offene Adressmeldung eines erfundenen Kunden.
 *
 * @extends Factory<PortalChangeRequest>
 */
class PortalChangeRequestFactory extends Factory {
    protected $model = PortalChangeRequest::class;

    /** @return array<string, mixed> */
    public function definition(): array {
        return [
            'organization_id' => Organization::factory(),
            'customer_id' => static fn (array $attributes) => Customer::factory()->create(['organization_id' => $attributes['organization_id']])->id,
            'kind' => PortalChangeKind::Address,
            'status' => PortalChangeRequestStatus::Submitted,
            'previous_values' => ['address_street' => 'Alte Gasse 1', 'address_zip' => '12345', 'address_city' => 'Musterstadt', 'country' => 'DE'],
            'proposed_values' => ['address_street' => 'Neuer Weg 2', 'address_zip' => '12345', 'address_city' => 'Musterstadt', 'country' => 'DE'],
        ];
    }

    public function forCustomer(Customer $customer): static {
        return $this->state([
            'organization_id' => $customer->organization_id,
            'customer_id' => $customer->id,
        ]);
    }
}
