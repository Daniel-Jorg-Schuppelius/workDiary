<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : CircularListFactory.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Database\Factories\Communication;

use App\Models\Communication\CircularList;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CircularList>
 */
class CircularListFactory extends Factory {
    protected $model = CircularList::class;

    public function definition(): array {
        return [
            'organization_id' => null,
            'name' => 'Verteiler ' . fake()->unique()->word(),
            'filters' => [],
            'included_customer_ids' => [],
            'excluded_customer_ids' => [],
            'contact_area_key' => null,
        ];
    }
}
