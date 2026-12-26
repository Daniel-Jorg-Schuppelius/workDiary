<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ContactAreaInstallStep.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Contacts\Install;

use App\Models\Contacts\ContactArea;
use App\Models\Platform\{Organization, User};
use App\Services\Classification\Contracts\ProfileInstallStep;

/**
 * Branchenprofil-Schlüssel `contact_areas` (Feature 217, MVP-2066): Bereiche
 * der Ansprechpartner mit `key`, `label` und `label_i18n` je Sprache. Ergänzt
 * nur fehlende Schlüssel; eigene Bezeichnungen und abgeschaltete Bereiche
 * bleiben, wie sie sind.
 */
final class ContactAreaInstallStep implements ProfileInstallStep {
    public function key(): string {
        return 'contact_areas';
    }

    /**
     * @param array<int|string, mixed> $rows
     *
     * @return array{created: int, skipped: int}
     */
    public function install(Organization $organization, array $rows, ?User $actor): array {
        $created = 0;
        $skipped = 0;
        $existing = ContactArea::query()->withoutGlobalScopes()->where('organization_id', $organization->id)->pluck('key')->flip()->all();
        $sort = (int) ContactArea::query()->withoutGlobalScopes()->where('organization_id', $organization->id)->max('sort_order');

        foreach ($rows as $row) {
            $key = is_array($row) && is_string($row['key'] ?? null) ? mb_substr(trim($row['key']), 0, 64) : '';
            $label = is_array($row) ? $this->label($row, (string) $organization->locale) : '';
            if ($key === '' || $label === '' || isset($existing[$key])) {
                $skipped++;

                continue;
            }
            $sort += 10;
            ContactArea::query()->create([
                'organization_id' => $organization->id,
                'key' => $key,
                'label' => mb_substr($label, 0, 120),
                'is_active' => true,
                'sort_order' => $sort,
                'created_by' => $actor?->id,
            ]);
            $existing[$key] = true;
            $created++;
        }

        return ['created' => $created, 'skipped' => $skipped];
    }

    /** @param array<mixed> $row */
    private function label(array $row, string $locale): string {
        $translated = is_array($row['label_i18n'] ?? null) ? ($row['label_i18n'][$locale] ?? null) : null;
        $label = is_string($translated) && trim($translated) !== '' ? $translated : ($row['label'] ?? '');

        return is_string($label) ? trim($label) : '';
    }
}
