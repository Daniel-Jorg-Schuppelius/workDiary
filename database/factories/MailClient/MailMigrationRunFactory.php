<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailMigrationRunFactory.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Database\Factories\MailClient;

use App\Enums\MailClient\{MailMigrationDirection, MailMigrationKind, MailMigrationStatus};
use App\Models\MailClient\MailMigrationRun;
use App\Models\Platform\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<MailMigrationRun> */
class MailMigrationRunFactory extends Factory {
    protected $model = MailMigrationRun::class;

    /** @return array<string, mixed> */
    public function definition(): array {
        return [
            'owner_user_id' => User::factory(),
            'organization_id' => static fn (array $a) => User::query()->withoutGlobalScopes()->whereKey($a['owner_user_id'])->value('organization_id'),
            'kind' => MailMigrationKind::Contacts,
            'direction' => MailMigrationDirection::Import,
            'status' => MailMigrationStatus::Prepared,
            'source_format' => 'vcf',
        ];
    }

    public function ownedBy(User $user): static {
        return $this->state(['owner_user_id' => $user->getKey(), 'organization_id' => $user->organization_id]);
    }
}
