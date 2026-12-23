<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : AddressBookContactFactory.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Database\Factories\Contacts;

use App\Models\Contacts\AddressBookContact;
use App\Models\Platform\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AddressBookContact>
 */
class AddressBookContactFactory extends Factory {
    protected $model = AddressBookContact::class;

    public function definition(): array {
        $first = fake()->firstName();
        $last = fake()->lastName();

        return [
            'organization_id' => null,
            'owner_user_id' => null,
            'contact_first_name' => $first,
            'contact_last_name' => $last,
            'company' => fake()->company(),
            'email' => fake()->unique()->userName() . '@example.test',
            'phone' => null,
            'mobile' => null,
            'note' => null,
            'version' => 1,
        ];
    }

    public function personalOf(User $user): static {
        return $this->state(fn (): array => [
            'organization_id' => $user->organization_id,
            'owner_user_id' => $user->id,
            'shared_at' => null,
            'shared_by' => null,
            'created_by' => $user->id,
        ]);
    }

    public function shared(?User $sharer = null): static {
        return $this->state(fn (): array => [
            'owner_user_id' => null,
            'shared_at' => now(),
            'shared_by' => $sharer?->id,
        ] + ($sharer !== null ? ['organization_id' => $sharer->organization_id] : []));
    }
}
