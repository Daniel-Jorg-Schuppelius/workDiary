<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : RoutineSuggestionInstallStep.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Recurrence\Install;

use App\Enums\Diary\LocationMode;
use App\Enums\Recurrence\{RecurrenceFrequency, RoutineCustomerSelection};
use App\Models\Classification\EntryType;
use App\Models\Platform\{Organization, User};
use App\Models\Project\RecurrenceRule;
use App\Services\Classification\Contracts\ProfileInstallStep;
use App\Support\Tz;

/**
 * Branchenprofil-Schlüssel `order_routines` (Feature 210, MVP-2048): legt
 * Routinen als inaktive Vorschläge an, erkennbar an `suggestion_key`. Nur
 * fehlende; eine gelöschte oder geänderte Routine kommt nicht zurück, solange
 * ihr Schlüssel steht. Aktiv wird ein Vorschlag erst durch eine Person.
 */
final class RoutineSuggestionInstallStep implements ProfileInstallStep {
    public function key(): string {
        return 'order_routines';
    }

    /**
     * @param  array<int|string, mixed>  $rows  Zeilen mit `key`, `name`, `content_template`, `frequency`, optional
     *                                          `title_template`, `interval`, `bymonth`, `bymonthday`, `entry_type` (Slug) und `selection`
     * @return array{created: int, skipped: int}
     */
    public function install(Organization $organization, array $rows, ?User $actor): array {
        $created = 0;
        $skipped = 0;
        foreach ($rows as $row) {
            $attributes = is_array($row) ? $this->attributes($organization, $row) : null;
            if ($attributes === null) {
                $skipped++;

                continue;
            }
            $exists = RecurrenceRule::query()->withoutGlobalScopes()
                ->where('organization_id', $organization->id)
                ->where('suggestion_key', $attributes['suggestion_key'])
                ->exists();
            if ($exists) {
                $skipped++;

                continue;
            }
            RecurrenceRule::query()->withoutGlobalScopes()->create($attributes);
            $created++;
        }

        return ['created' => $created, 'skipped' => $skipped];
    }

    /**
     * @param  array<int|string, mixed>  $row
     * @return array<string, mixed>|null
     */
    private function attributes(Organization $organization, array $row): ?array {
        $key = (string) ($row['key'] ?? '');
        $name = (string) ($row['name'] ?? '');
        $frequency = RecurrenceFrequency::tryFrom((string) ($row['frequency'] ?? ''));
        if (preg_match('/^[a-z0-9_]{1,64}$/', $key) !== 1 || $name === '' || $frequency === null) {
            return null;
        }
        [$kind, $selection] = $this->selection($organization, is_array($row['selection'] ?? null) ? $row['selection'] : []);
        $entryTypeSlug = (string) ($row['entry_type'] ?? '');

        return [
            'organization_id' => $organization->id,
            'project_id' => null,
            'suggestion_key' => $key,
            'name' => mb_substr($name, 0, 160),
            'title_template' => isset($row['title_template']) ? mb_substr((string) $row['title_template'], 0, 200) : null,
            'content_template' => (string) ($row['content_template'] ?? $name),
            'entry_type_id' => $entryTypeSlug !== ''
                ? EntryType::query()->withoutGlobalScopes()->where('organization_id', $organization->id)->where('slug', $entryTypeSlug)->value('id')
                : null,
            'customer_selection_kind' => $kind,
            'customer_selection' => $selection,
            'default_location_mode' => LocationMode::tryFrom((string) ($row['location_mode'] ?? '')) ?? LocationMode::Remote,
            'frequency' => $frequency,
            'interval' => max(1, (int) ($row['interval'] ?? 1)),
            'bymonth' => isset($row['bymonth']) ? max(1, min(12, (int) $row['bymonth'])) : null,
            'bymonthday' => isset($row['bymonthday']) ? max(1, min(31, (int) $row['bymonthday'])) : null,
            'starts_on' => Tz::today($organization)->toDateString(),
            'is_active' => false,
            'created_by' => null,
        ];
    }

    /**
     * Auswahl aus dem Profil; eine Leistung nennt die Eintragsart per Slug.
     *
     * @param  array<int|string, mixed>  $selection
     * @return array{0: ?RoutineCustomerSelection, 1: ?array<string, mixed>}
     */
    private function selection(Organization $organization, array $selection): array {
        $kind = RoutineCustomerSelection::tryFrom((string) ($selection['kind'] ?? ''));

        return match ($kind) {
            null => [null, null],
            RoutineCustomerSelection::Filter => [$kind, ['query' => [], 'name' => null]],
            RoutineCustomerSelection::DeadlineTrait => [$kind, [
                'rule_set' => (string) ($selection['rule_set'] ?? ''),
                'trait' => (string) ($selection['trait'] ?? ''),
                'value' => (string) ($selection['value'] ?? '1'),
                'label' => (string) ($selection['label'] ?? ''),
            ]],
            RoutineCustomerSelection::Service => [$kind, [
                'entry_type_id' => (int) EntryType::query()->withoutGlobalScopes()
                    ->where('organization_id', $organization->id)
                    ->where('slug', (string) ($selection['entry_type'] ?? ''))
                    ->value('id'),
                'product_group_code' => isset($selection['product_group']) ? (string) $selection['product_group'] : null,
                'label' => (string) ($selection['label'] ?? ''),
            ]],
        };
    }
}
