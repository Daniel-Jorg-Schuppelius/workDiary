<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : DocumentChecklistInstallStep.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Diary\Install;

use App\Enums\Classification\ClassificationDomain;
use App\Enums\Period\PeriodKind;
use App\Models\Classification\EntryType;
use App\Models\Diary\CustomerDocumentExpectation;
use App\Models\Platform\{Organization, User};
use App\Services\Classification\ClassificationResolver;
use App\Services\Classification\Contracts\ProfileInstallStep;

/**
 * Branchenprofil-Schlüssel `document_checklists` (Feature 211, MVP-2049):
 * Vorlagen des Unterlagen-Datenblatts je Leistung, ohne Kunde. Eine Zeile
 * nennt `code`, `entry_type` (Slug), optional `product_group`, `title`
 * (`title_i18n` je Sprache), `important`, `period_kind` und `note`. Ergänzt
 * nur fehlende Codes; läuft nach den Eintragsarten und dem Leistungskatalog.
 */
final class DocumentChecklistInstallStep implements ProfileInstallStep {
    public function __construct(private readonly ClassificationResolver $classifications) {}

    public function key(): string {
        return 'document_checklists';
    }

    /**
     * @param array<int|string, mixed> $rows
     *
     * @return array{created: int, skipped: int}
     */
    public function install(Organization $organization, array $rows, ?User $actor): array {
        $created = 0;
        $skipped = 0;
        $existing = CustomerDocumentExpectation::query()->withoutGlobalScopes()
            ->where('organization_id', $organization->id)->whereNull('customer_id')->whereNotNull('code')
            ->pluck('code')->flip()->all();
        $sort = (int) CustomerDocumentExpectation::query()->withoutGlobalScopes()->where('organization_id', $organization->id)->whereNull('customer_id')->max('sort_order');

        foreach ($rows as $row) {
            $code = is_array($row) && is_string($row['code'] ?? null) ? trim($row['code']) : '';
            $slug = is_array($row) && is_string($row['entry_type'] ?? null) ? $row['entry_type'] : '';
            $group = is_array($row) && is_string($row['product_group'] ?? null) && $row['product_group'] !== '' ? $row['product_group'] : null;
            $title = is_array($row) ? $this->title($row, (string) $organization->locale) : '';
            $type = $slug !== '' ? EntryType::query()->withoutGlobalScopes()->where('organization_id', $organization->id)->where('slug', $slug)->first() : null;
            if ($code === '' || $title === '' || isset($existing[$code]) || ! $type instanceof EntryType
                || ($group !== null && $this->classifications->resolveCode((int) $organization->id, ClassificationDomain::ProductGroup, $group) === null)) {
                $skipped++;

                continue;
            }
            $sort += 10;
            CustomerDocumentExpectation::query()->create([
                'organization_id' => $organization->id,
                'customer_id' => null,
                'entry_type_id' => $type->id,
                'product_group_code' => $group,
                'code' => mb_substr($code, 0, 64),
                'title' => mb_substr($title, 0, 160),
                'note' => is_string($row['note'] ?? null) ? $row['note'] : null,
                'is_important' => (bool) ($row['important'] ?? false),
                'period_kind' => is_string($row['period_kind'] ?? null) ? PeriodKind::tryFrom($row['period_kind']) : null,
                'sort_order' => $sort,
                'is_active' => true,
                'created_by' => $actor?->id,
            ]);
            $existing[$code] = true;
            $created++;
        }

        return ['created' => $created, 'skipped' => $skipped];
    }

    /** @param array<mixed> $row */
    private function title(array $row, string $locale): string {
        $translated = is_array($row['title_i18n'] ?? null) ? ($row['title_i18n'][$locale] ?? null) : null;
        $title = is_string($translated) && trim($translated) !== '' ? $translated : ($row['title'] ?? '');

        return is_string($title) ? trim($title) : '';
    }
}
