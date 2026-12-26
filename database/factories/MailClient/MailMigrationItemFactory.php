<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailMigrationItemFactory.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Database\Factories\MailClient;

use App\Enums\MailClient\MailMigrationItemState;
use App\Models\MailClient\{MailMigrationItem, MailMigrationRun};
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<MailMigrationItem> */
class MailMigrationItemFactory extends Factory {
    protected $model = MailMigrationItem::class;

    /** @return array<string, mixed> */
    public function definition(): array {
        return [
            'mail_migration_run_id' => MailMigrationRun::factory(),
            'organization_id' => static fn (array $a) => MailMigrationRun::query()->withoutGlobalScopes()->whereKey($a['mail_migration_run_id'])->value('organization_id'),
            'position' => fn (): int => $this->faker->unique()->numberBetween(1, 1_000_000),
            'state' => MailMigrationItemState::Pending,
            'is_selected' => true,
            'payload' => ['contact_name' => 'Erika Beispiel'],
        ];
    }
}
