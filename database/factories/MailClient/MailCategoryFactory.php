<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailCategoryFactory.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Database\Factories\MailClient;

use App\Enums\MailClient\MailCategoryKind;
use App\Models\MailClient\{MailAccount, MailCategory};
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<MailCategory> */
class MailCategoryFactory extends Factory {
    protected $model = MailCategory::class;

    /** @return array<string, mixed> */
    public function definition(): array {
        return [
            'mail_account_id' => MailAccount::factory(),
            'organization_id' => static fn (array $a) => MailAccount::query()->withoutGlobalScopes()->whereKey($a['mail_account_id'])->value('organization_id'),
            'kind' => MailCategoryKind::Local,
            'name' => ucfirst(fake()->unique()->word()),
            'color' => '#93c5fd',
        ];
    }

    public function provider(): static {
        return $this->state(['kind' => MailCategoryKind::Provider, 'color' => null]);
    }
}
