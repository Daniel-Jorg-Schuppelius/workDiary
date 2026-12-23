<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailMessageHandlingFactory.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Database\Factories\MailClient;

use App\Enums\MailClient\MailHandlingStatus;
use App\Models\MailClient\{MailAccount, MailMessageHandling};
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<MailMessageHandling> */
class MailMessageHandlingFactory extends Factory {
    protected $model = MailMessageHandling::class;

    /** @return array<string, mixed> */
    public function definition(): array {
        return [
            'mail_account_id' => MailAccount::factory(),
            'organization_id' => static fn (array $a) => MailAccount::query()->withoutGlobalScopes()->findOrFail($a['mail_account_id'])->organization_id,
            'stable_key' => hash('sha256', fake()->uuid()),
            'handling_status' => MailHandlingStatus::Open,
        ];
    }
}
