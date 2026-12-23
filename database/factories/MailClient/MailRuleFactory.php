<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailRuleFactory.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Database\Factories\MailClient;

use App\Enums\MailClient\{MailRuleActionType, MailRuleKind};
use App\Models\MailClient\{MailAccount, MailRule};
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<MailRule> */
class MailRuleFactory extends Factory {
    protected $model = MailRule::class;

    /** @return array<string, mixed> */
    public function definition(): array {
        return [
            'mail_account_id' => MailAccount::factory(),
            'organization_id' => static fn (array $a) => MailAccount::query()->withoutGlobalScopes()->whereKey($a['mail_account_id'])->value('organization_id'),
            'owner_user_id' => static function (array $a): ?int {
                $account = MailAccount::query()->withoutGlobalScopes()->whereKey($a['mail_account_id'])->first();
                if ($account === null) {
                    return null;
                }

                return $account->owner_user_id ?? $account->created_by;
            },
            'kind' => MailRuleKind::Rule,
            'name' => ucfirst(fake()->word() . ' ' . fake()->word()),
            'priority' => 100,
            'is_active' => true,
            'is_final' => false,
            'conditions' => ['all' => [['field' => 'from', 'op' => 'contains', 'value' => '@example.test']]],
            'actions' => [['type' => MailRuleActionType::Read->value]],
            'checked_message_id' => 0,
        ];
    }

    public function quickAction(): static {
        return $this->state(['kind' => MailRuleKind::QuickAction, 'conditions' => null]);
    }
}
