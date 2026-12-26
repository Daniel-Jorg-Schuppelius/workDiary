<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailDraftAttachmentFactory.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Database\Factories\MailClient;

use App\Models\MailClient\{MailDraft, MailDraftAttachment};
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<MailDraftAttachment> */
class MailDraftAttachmentFactory extends Factory {
    protected $model = MailDraftAttachment::class;

    /** @return array<string, mixed> */
    public function definition(): array {
        return [
            'mail_draft_id' => MailDraft::factory(),
            'organization_id' => static fn (array $a) => MailDraft::query()->withoutGlobalScopes()->findOrFail($a['mail_draft_id'])->organization_id,
            'filename' => 'angebot.pdf',
            'mime' => 'application/pdf',
            'size_bytes' => 4096,
            'storage_path' => 'mailclient/drafts/' . fake()->uuid() . '.pdf',
        ];
    }
}
