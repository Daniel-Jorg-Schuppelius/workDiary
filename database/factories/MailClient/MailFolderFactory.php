<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailFolderFactory.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Database\Factories\MailClient;

use App\Enums\MailClient\MailFolderRole;
use App\Models\MailClient\{MailAccount, MailFolder};
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<MailFolder> */
class MailFolderFactory extends Factory {
    protected $model = MailFolder::class;

    /** @return array<string, mixed> */
    public function definition(): array {
        return [
            'mail_account_id' => MailAccount::factory(),
            'organization_id' => static fn (array $a) => MailAccount::query()->withoutGlobalScopes()->findOrFail($a['mail_account_id'])->organization_id,
            'remote_id' => 'folder-' . fake()->unique()->numberBetween(1, 999999),
            'name' => 'Posteingang',
            'path' => 'INBOX',
            'role' => MailFolderRole::Inbox,
            'is_selectable' => true,
        ];
    }
}
