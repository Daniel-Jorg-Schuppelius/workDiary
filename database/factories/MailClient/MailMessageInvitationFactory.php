<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailMessageInvitationFactory.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Database\Factories\MailClient;

use App\Models\MailClient\{MailMessage, MailMessageInvitation};
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<MailMessageInvitation> */
class MailMessageInvitationFactory extends Factory {
    protected $model = MailMessageInvitation::class;

    /** @return array<string, mixed> */
    public function definition(): array {
        return [
            'mail_message_id' => MailMessage::factory(),
            'organization_id' => static fn (array $a) => MailMessage::query()->withoutGlobalScopes()->whereKey($a['mail_message_id'])->value('organization_id'),
            'calendar' => "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nMETHOD:REQUEST\r\nBEGIN:VEVENT\r\nUID:" . fake()->uuid() . "@example.test\r\nSEQUENCE:0\r\n"
                . "DTSTART:20270105T090000Z\r\nDTEND:20270105T100000Z\r\nSUMMARY:Abstimmung\r\nORGANIZER;CN=Berta Beispiel:mailto:berta@example.test\r\n"
                . "ATTENDEE;ROLE=REQ-PARTICIPANT;PARTSTAT=NEEDS-ACTION:mailto:anna@example.test\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n",
            'method' => 'REQUEST',
            'checked_at' => now(),
        ];
    }
}
