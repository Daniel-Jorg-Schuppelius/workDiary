<?php
/*
 * Created on   : Mon Dec 14 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : TextBlockSpec.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Invoicing\Import;

use App\Enums\Import\{ImportEntity, ImportErrorCode};
use App\Models\Invoicing\TextBlock;
use App\Models\Platform\Organization;
use App\Services\Import\{ImportOutcome, ValidationIssue};
use App\Services\Import\Specs\AbstractEntitySpec;
use App\Services\Invoicing\TextBlocks\TextBlockRow;
use App\Support\Locales;
use CommonToolkit\Helper\Data\StringHelper;
use Throwable;

/**
 * Import der Textbausteine (Feature 186, MVP-2014), Gegenstück zum
 * {@see \App\Services\Export\Specs\TextBlockExportSpec}. Idempotent über
 * (organization_id, key); eine leere Sprachspalte lässt den Text stehen.
 */
final class TextBlockSpec extends AbstractEntitySpec {
    public function entity(): ImportEntity {
        return ImportEntity::TextBlocks;
    }

    public function columns(): array {
        return ['key', 'name', 'slot', 'document_kinds', 'dunning_level', 'is_default', 'is_active', 'sort_order', ...self::textColumns()];
    }

    /** @return list<string> */
    public static function textColumns(): array {
        return array_map(static fn (string $locale): string => 'text_' . $locale, Locales::codes());
    }

    public function requiredColumns(): array {
        return ['key', 'name', 'slot', 'document_kinds'];
    }

    public function headerAliases(): array {
        return [
            'schluessel' => 'key',
            'schlüssel' => 'key',
            'bezeichnung' => 'name',
            'position' => 'slot',
            'belegarten' => 'document_kinds',
            'mahnstufe' => 'dunning_level',
            'standard' => 'is_default',
            'aktiv' => 'is_active',
            'reihenfolge' => 'sort_order',
            'text' => 'text_de',
        ];
    }

    public function normalize(array $row): array {
        $out = [];
        foreach ($this->columns() as $column) {
            $value = $this->trimmedString($row[$column] ?? null);
            // Der CSV-Export stellt Texten mit Aufzählungsstrich, „+“ oder „=“ am Anfang ein ' voran (Formelschutz).
            if ($value !== null && preg_match('/^\'[=+\-@]/', $value) === 1) {
                $value = substr($value, 1);
            }
            $out[$column] = match ($column) {
                'is_default', 'is_active' => $value === null ? null : (bool) StringHelper::parseBool($value),
                'dunning_level', 'sort_order' => is_numeric($value) ? (int) $value : null,
                'key', 'slot' => $this->lowerOrNull($value),
                'document_kinds' => array_values(array_filter(array_map(trim(...), preg_split('/[,|]/', (string) $value) ?: []), static fn (string $kind): bool => $kind !== '')),
                default => $value,
            };
        }

        return $out;
    }

    public function validateRow(array $row, Organization $organization): array {
        $issues = [];
        foreach ($this->requiredColumns() as $column) {
            if (($row[$column] ?? null) === null || $row[$column] === []) {
                $issues[] = $this->requiredIssue($column);
            }
        }
        if ($issues !== []) {
            return $issues;
        }
        foreach ($this->block($row)->problems() as $field => $reason) {
            $issues[] = $this->formatIssue($field, $reason);
        }

        return $issues;
    }

    public function upsert(array $row, Organization $organization): array {
        try {
            $block = $this->block($row);
            $existing = TextBlock::query()->withoutGlobalScopes()->where('organization_id', $organization->id)->where('key', $block->key)->first();
            $attributes = [
                'name' => mb_substr((string) $row['name'], 0, 120),
                'slot' => $block->slot,
                'document_kinds' => $block->documentKinds(),
                'texts' => $block->texts + (array) ($existing->texts ?? []),
                'dunning_level' => $block->dunningLevel($row['dunning_level']),
                'is_default' => $block->slot?->canBeDefault() === true && ($row['is_default'] ?? $existing->is_default ?? false),
                'is_active' => $row['is_active'] ?? $existing->is_active ?? true,
                'sort_order' => max(0, min(999, $row['sort_order'] ?? $existing->sort_order ?? 0)),
            ];
            if ($existing !== null) {
                $existing->fill($attributes)->save();

                return [ImportOutcome::Updated, null];
            }
            TextBlock::query()->create($attributes + ['organization_id' => $organization->id, 'key' => $block->key]);

            return [ImportOutcome::Created, null];
        } catch (Throwable $e) {
            return [ImportOutcome::Failed, new ValidationIssue(ImportErrorCode::Persist, null, $e->getMessage())];
        }
    }

    /** @param array<string, mixed> $row */
    private function block(array $row): TextBlockRow {
        $texts = [];
        foreach (Locales::codes() as $locale) {
            $texts[$locale] = $row['text_' . $locale] ?? null;
        }

        return new TextBlockRow((string) $row['key'], (string) $row['slot'], (array) $row['document_kinds'], $texts);
    }
}
