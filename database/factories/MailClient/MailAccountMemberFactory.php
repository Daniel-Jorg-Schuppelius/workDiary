<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailAccountMemberFactory.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Database\Factories\MailClient;

use App\Models\MailClient\{MailAccount, MailAccountMember};
use App\Models\Platform\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Lesendes Mitglied eines gemeinsamen Postfachs.
 *
 * @extends Factory<MailAccountMember>
 */
class MailAccountMemberFactory extends Factory {
    protected $model = MailAccountMember::class;

    /** @return array<string, mixed> */
    public function definition(): array {
        return [
            'mail_account_id' => static fn () => MailAccount::factory()->sharedBy(User::factory()->create()),
            'user_id' => static fn (array $a) => User::factory()->state(['organization_id' => MailAccount::query()->withoutGlobalScopes()->findOrFail($a['mail_account_id'])->organization_id]),
            'can_read' => true,
            'can_edit' => false,
            'can_send' => false,
            'can_manage' => false,
        ];
    }
}
