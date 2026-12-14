<?php
/*
 * Created on   : Mon Dec 14 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : TextBlockExportSpec.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Export\Specs;

use App\Enums\Export\ExportEntity;
use App\Models\Invoicing\TextBlock;
use App\Models\Platform\Organization;
use App\Support\Locales;
use Illuminate\Database\Eloquent\Model;

/**
 * Export der Textbausteine (Feature 186, MVP-2014) — Round-Trip zur
 * {@see \App\Services\Invoicing\Import\TextBlockSpec}, eine Spalte je Sprache.
 *
 * Filter: `status` (active|inactive), `q` (Name oder Schlüssel).
 */
class TextBlockExportSpec extends AbstractExportSpec {
    public function entity(): ExportEntity {
        return ExportEntity::TextBlocks;
    }

    public function columns(): array {
        return [
            'key', 'name', 'slot', 'document_kinds', 'dunning_level', 'is_default', 'is_active', 'sort_order',
            ...array_map(static fn (string $locale): string => 'text_' . $locale, Locales::codes()),
        ];
    }

    public function query(Organization $organization, array $filters): iterable {
        $status = (string) ($filters['status'] ?? '');
        $search = trim((string) ($filters['q'] ?? ''));

        return TextBlock::query()
            ->where('organization_id', $organization->id)
            ->when($status === 'active', static fn ($query) => $query->where('is_active', true))
            ->when($status === 'inactive', static fn ($query) => $query->where('is_active', false))
            ->when($search !== '', static fn ($query) => $query->search($search))
            ->orderBy('key')
            ->cursor();
    }

    public function toRow(Model $model): array {
        /** @var TextBlock $model */
        $row = [
            'key' => $model->key,
            'name' => $model->name,
            'slot' => $model->slot->value,
            'document_kinds' => implode(', ', $model->document_kinds),
            'dunning_level' => $this->str($model->dunning_level),
            'is_default' => $this->boolCell($model->is_default),
            'is_active' => $this->boolCell($model->is_active),
            'sort_order' => $this->str($model->sort_order),
        ];
        foreach (Locales::codes() as $locale) {
            $row['text_' . $locale] = $this->str($model->texts[$locale] ?? null);
        }

        return $row;
    }
}
