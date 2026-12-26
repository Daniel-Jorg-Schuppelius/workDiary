<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailDispatchFactory.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Database\Factories\MailClient;

use App\Enums\MailClient\{MailDispatchStatus, MailSentCopyStatus};
use App\Models\MailClient\{MailAccount, MailDispatch};
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<MailDispatch> */
class MailDispatchFactory extends Factory {
    protected $model = MailDispatch::class;

    /** @return array<string, mixed> */
    public function definition(): array {
        return [
            'mail_account_id' => MailAccount::factory(),
            'organization_id' => static fn (array $a) => MailAccount::query()->withoutGlobalScopes()->findOrFail($a['mail_account_id'])->organization_id,
            'user_id' => static function (array $a): int {
                $account = MailAccount::query()->withoutGlobalScopes()->findOrFail($a['mail_account_id']);

                return (int) ($account->owner_user_id ?? $account->created_by);
            },
            'idempotency_key' => (string) Str::uuid(),
            'status' => MailDispatchStatus::Queued,
            'sent_copy_status' => MailSentCopyStatus::NotNeeded,
            'internet_message_id' => '<' . Str::uuid() . '@example.test>',
            'payload' => ['subject' => 'Rückfrage'],
            'attempts' => 0,
        ];
    }
}
