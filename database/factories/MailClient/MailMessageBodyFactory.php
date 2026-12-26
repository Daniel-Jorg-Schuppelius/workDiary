<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailMessageBodyFactory.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Database\Factories\MailClient;

use App\Models\MailClient\{MailMessage, MailMessageBody};
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<MailMessageBody> */
class MailMessageBodyFactory extends Factory {
    protected $model = MailMessageBody::class;

    /** @return array<string, mixed> */
    public function definition(): array {
        return [
            'mail_message_id' => MailMessage::factory(),
            'organization_id' => static fn (array $a) => MailMessage::query()->withoutGlobalScopes()->findOrFail($a['mail_message_id'])->organization_id,
            'body_text' => "Guten Tag,\n\nanbei die Unterlagen.\n\nViele Grüße",
            'body_html' => null,
            'fetched_at' => now(),
        ];
    }
}
