<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : CalendarShareFactory.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Database\Factories\Calendar;

use App\Enums\Calendar\CalendarShareLevel;
use App\Models\Calendar\CalendarShare;
use App\Models\Platform\{Organization, User};
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Freigabe zwischen zwei Personen derselben Organisation.
 *
 * @extends Factory<CalendarShare>
 */
class CalendarShareFactory extends Factory {
    protected $model = CalendarShare::class;

    public function definition(): array {
        $member = static fn (array $attributes): int => (int) User::factory()->create(['organization_id' => $attributes['organization_id']])->id;

        return [
            'organization_id' => Organization::factory(),
            'owner_user_id' => $member,
            'grantee_user_id' => $member,
            'level' => CalendarShareLevel::Read,
        ];
    }

    public function level(CalendarShareLevel $level): self {
        return $this->state(fn (): array => ['level' => $level]);
    }

    /** Freigabe von $owner an $grantee. */
    public function between(User $owner, User $grantee): self {
        return $this->state(fn (): array => [
            'organization_id' => $owner->organization_id,
            'owner_user_id' => $owner->id,
            'grantee_user_id' => $grantee->id,
        ]);
    }
}
