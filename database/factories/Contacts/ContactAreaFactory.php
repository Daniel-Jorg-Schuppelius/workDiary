<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ContactAreaFactory.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Database\Factories\Contacts;

use App\Models\Contacts\ContactArea;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ContactArea>
 */
class ContactAreaFactory extends Factory {
    protected $model = ContactArea::class;

    public function definition(): array {
        $label = fake()->unique()->word();

        return [
            'organization_id' => null,
            'key' => mb_strtolower($label),
            'label' => ucfirst($label),
            'is_active' => true,
            'sort_order' => 0,
        ];
    }
}
