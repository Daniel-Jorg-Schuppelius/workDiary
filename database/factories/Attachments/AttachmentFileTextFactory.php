<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : AttachmentFileTextFactory.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace Database\Factories\Attachments;

use App\Models\Attachments\{Attachment, AttachmentFileText};
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AttachmentFileText>
 */
class AttachmentFileTextFactory extends Factory {
    protected $model = AttachmentFileText::class;

    public function definition(): array {
        return [
            'attachment_id' => Attachment::factory(),
            'text' => fake()->sentence(),
            'extracted_at' => now(),
            'failure_reason' => null,
        ];
    }
}
