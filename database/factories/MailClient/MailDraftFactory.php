<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailDraftFactory.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Database\Factories\MailClient;

use App\Enums\MailClient\MailDraftMode;
use App\Models\MailClient\{MailAccount, MailDraft};
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Entwurf der Kontoinhaberin bzw. der anlegenden Person.
 *
 * @extends Factory<MailDraft>
 */
class MailDraftFactory extends Factory {
    protected $model = MailDraft::class;

    /** @return array<string, mixed> */
    public function definition(): array {
        return [
            'mail_account_id' => MailAccount::factory(),
            'organization_id' => static fn (array $a) => MailAccount::query()->withoutGlobalScopes()->findOrFail($a['mail_account_id'])->organization_id,
            'author_user_id' => static function (array $a): int {
                $account = MailAccount::query()->withoutGlobalScopes()->findOrFail($a['mail_account_id']);

                return (int) ($account->owner_user_id ?? $account->created_by);
            },
            'mode' => MailDraftMode::New,
            'to_addresses' => [['address' => 'empfang@example.test', 'name' => null]],
            'subject' => 'Rückfrage',
            'body_text' => 'Guten Tag, eine kurze Rückfrage.',
            'version' => 1,
            'saved_at' => now(),
        ];
    }
}
