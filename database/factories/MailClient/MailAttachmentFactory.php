<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailAttachmentFactory.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Database\Factories\MailClient;

use App\Models\MailClient\{MailAttachment, MailMessage};
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<MailAttachment> */
class MailAttachmentFactory extends Factory {
    protected $model = MailAttachment::class;

    /** @return array<string, mixed> */
    public function definition(): array {
        return [
            'mail_message_id' => MailMessage::factory(),
            'organization_id' => static fn (array $a) => MailMessage::query()->withoutGlobalScopes()->findOrFail($a['mail_message_id'])->organization_id,
            'remote_id' => 'att-' . fake()->unique()->numberBetween(1, 999999),
            'filename' => 'unterlagen.pdf',
            'mime' => 'application/pdf',
            'size_bytes' => 4096,
            'is_inline' => false,
        ];
    }
}
