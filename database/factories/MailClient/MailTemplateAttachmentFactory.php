<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailTemplateAttachmentFactory.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Database\Factories\MailClient;

use App\Models\Invoicing\TextBlock;
use App\Models\MailClient\MailTemplateAttachment;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<MailTemplateAttachment> */
class MailTemplateAttachmentFactory extends Factory {
    protected $model = MailTemplateAttachment::class;

    /** @return array<string, mixed> */
    public function definition(): array {
        return [
            'text_block_id' => TextBlock::factory(),
            'organization_id' => static fn (array $a) => (int) TextBlock::query()->withoutGlobalScopes()->whereKey((int) $a['text_block_id'])->value('organization_id'),
            'filename' => 'preisliste.pdf',
            'mime' => 'application/pdf',
            'size_bytes' => 2048,
            'storage_path' => 'mailclient/templates/' . fake()->uuid(),
        ];
    }
}
