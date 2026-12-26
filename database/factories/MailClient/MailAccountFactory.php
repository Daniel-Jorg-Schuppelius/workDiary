<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailAccountFactory.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Database\Factories\MailClient;

use App\Enums\MailClient\{MailAccountKind, MailAccountStatus};
use App\Models\MailClient\MailAccount;
use App\Models\Platform\{Organization, User};
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Aktives persönliches Postfach einer erfundenen Person (Anbieter `fake`);
 * die Mitgliedschaft legt das Modell selbst an.
 *
 * @extends Factory<MailAccount>
 */
class MailAccountFactory extends Factory {
    protected $model = MailAccount::class;

    /** @return array<string, mixed> */
    public function definition(): array {
        $local = 'postfach' . fake()->unique()->numberBetween(1000, 999999);

        return [
            'organization_id' => Organization::factory(),
            'kind' => MailAccountKind::Personal,
            'provider' => 'fake',
            'owner_user_id' => static fn (array $a) => User::factory()->state(['organization_id' => $a['organization_id']]),
            'name' => ucfirst($local),
            'email_address' => $local . '@example.test',
            'status' => MailAccountStatus::Active,
            'initial_sync_days' => 30,
        ];
    }

    public function personalOf(User $owner): static {
        return $this->state([
            'organization_id' => $owner->organization_id,
            'kind' => MailAccountKind::Personal,
            'owner_user_id' => $owner->id,
        ]);
    }

    /** Gemeinsames Postfach; `$creator` wird erstes Mitglied mit allen Rechten. */
    public function sharedBy(User $creator): static {
        return $this->state([
            'organization_id' => $creator->organization_id,
            'kind' => MailAccountKind::Shared,
            'owner_user_id' => null,
            'created_by' => $creator->id,
        ]);
    }

    public function status(MailAccountStatus $status): static {
        return $this->state(['status' => $status]);
    }
}
