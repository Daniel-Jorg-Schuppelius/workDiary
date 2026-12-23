<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailFollowUpLinkFactory.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Database\Factories\MailClient;

use App\Models\MailClient\{MailAccount, MailFollowUpLink};
use App\Models\Project\Task;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<MailFollowUpLink> */
class MailFollowUpLinkFactory extends Factory {
    protected $model = MailFollowUpLink::class;

    /** @return array<string, mixed> */
    public function definition(): array {
        return [
            'mail_account_id' => MailAccount::factory(),
            'organization_id' => static fn (array $a): int => (int) MailAccount::query()->withoutGlobalScopes()->whereKey($a['mail_account_id'])->value('organization_id'),
            'stable_key' => hash('sha256', fake()->uuid()),
            'linkable_type' => (new Task)->getMorphClass(),
            'linkable_id' => static fn (array $a) => Task::factory()->create(['organization_id' => $a['organization_id']])->id,
        ];
    }
}
