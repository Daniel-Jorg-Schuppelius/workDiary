<?php
/*
 * Created on   : Mon Dec 14 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : TextBlockInstallStep.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Invoicing\TextBlocks\Install;

use App\Models\Invoicing\TextBlock;
use App\Models\Platform\{Organization, User};
use App\Services\Classification\Contracts\ProfileInstallStep;
use App\Services\Invoicing\TextBlocks\TextBlockRow;

/**
 * Branchenprofil-Schlüssel `text_blocks` (Feature 186, MVP-2013). Zeile:
 * `{code, name, name_i18n?, slot, documents, texts, dunning_level?}`.
 *
 * Vorhandene Schlüssel bleiben unberührt. Die Vorschläge sind auswählbar, aber
 * kein Standard: Ein Profil-Update darf den Text neuer Belege nicht von selbst
 * ändern.
 */
final class TextBlockInstallStep implements ProfileInstallStep {
    public function key(): string {
        return 'text_blocks';
    }

    public function install(Organization $organization, array $rows, ?User $actor): array {
        $created = $skipped = 0;
        $existing = TextBlock::query()->withoutGlobalScopes()->where('organization_id', $organization->id)->pluck('key')->flip()->all();
        $sort = 0;
        foreach ($rows as $row) {
            $sort += 10;
            $row = is_array($row) ? $row : [];
            $block = new TextBlockRow((string) ($row['code'] ?? ''), (string) ($row['slot'] ?? ''), (array) ($row['documents'] ?? []), (array) ($row['texts'] ?? []));
            if (isset($existing[$block->key]) || $block->problems() !== []) {
                $skipped++;

                continue;
            }
            $names = (array) ($row['name_i18n'] ?? []);
            TextBlock::query()->create([
                'organization_id' => $organization->id,
                'key' => $block->key,
                'name' => mb_substr((string) ($names[(string) $organization->locale] ?? $row['name'] ?? $block->key), 0, 120),
                'slot' => $block->slot,
                'document_kinds' => $block->documentKinds(),
                'texts' => $block->texts,
                'dunning_level' => $block->dunningLevel($row['dunning_level'] ?? null),
                'is_default' => false,
                'is_active' => true,
                'sort_order' => min($sort, 999),
                'created_by' => $actor?->id,
                'updated_by' => $actor?->id,
            ]);
            $existing[$block->key] = true;
            $created++;
        }

        return ['created' => $created, 'skipped' => $skipped];
    }
}
