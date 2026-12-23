<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailInvitationLinkFactory.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Database\Factories\MailClient;

use App\Enums\MailClient\MailInvitationResponse;
use App\Models\MailClient\MailInvitationLink;
use App\Models\Platform\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<MailInvitationLink> */
class MailInvitationLinkFactory extends Factory {
    protected $model = MailInvitationLink::class;

    /** @return array<string, mixed> */
    public function definition(): array {
        return [
            'attendee_user_id' => User::factory(),
            'organization_id' => static fn (array $a): int => (int) User::query()->withoutGlobalScopes()->whereKey($a['attendee_user_id'])->value('organization_id'),
            'event_id' => null,
            'mail_account_id' => null,
            'uid_hash' => MailInvitationLink::uidHash(fake()->uuid() . '@example.test'),
            'recurrence_key' => '',
            'organizer_address' => 'berta@example.test',
            'sequence' => 0,
            'response' => MailInvitationResponse::Accepted,
            'responded_at' => now(),
        ];
    }
}
