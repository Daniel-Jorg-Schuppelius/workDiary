<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : DocumentSummaryFactory.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Database\Factories\Ai;

use App\Models\Ai\DocumentSummary;
use App\Models\Document\{Document, DocumentVersion};
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DocumentSummary>
 */
class DocumentSummaryFactory extends Factory {
    protected $model = DocumentSummary::class;

    /** @return array<string, mixed> */
    public function definition(): array {
        return [
            'document_id' => Document::factory(),
            'organization_id' => static fn (array $attributes): int => (int) Document::query()->withoutGlobalScopes()->whereKey($attributes['document_id'])->value('organization_id'),
            'document_version_id' => static fn (array $attributes): int => (int) DocumentVersion::factory()->create(['document_id' => $attributes['document_id']])->id,
            'ai_instruction_version_id' => null,
            'summary' => 'Wartungsvertrag über ein Jahr, Kündigung drei Monate zum Laufzeitende.',
            'provider' => 'fake',
        ];
    }
}
