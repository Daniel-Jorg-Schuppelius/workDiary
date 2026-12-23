<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : EntryTypePortalStagesInstallStep.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Diary\Install;

use App\Enums\Diary\Status;
use App\Models\Classification\EntryType;
use App\Models\Platform\{Organization, User};
use App\Services\Classification\Contracts\ProfileInstallStep;
use App\Services\Diary\OrderService;

/**
 * Portalstufen und Status nach Kundenfreigabe je Eintragsart (Feature 218).
 * Ergänzt nur leere Einstellungen; ob Aufträge im Portal erscheinen, entscheidet
 * die Organisation selbst.
 */
final class EntryTypePortalStagesInstallStep implements ProfileInstallStep {
    public function key(): string {
        return 'entry_type_portal_stages';
    }

    /**
     * @param array<int|string, mixed> $rows
     *
     * @return array{created: int, skipped: int}
     */
    public function install(Organization $organization, array $rows, ?User $actor): array {
        $created = 0;
        $skipped = 0;
        $locale = (string) $organization->locale;

        foreach ($rows as $row) {
            if (! is_array($row)) {
                $skipped++;

                continue;
            }
            $stages = $this->stages($row['stages'] ?? null, $locale);
            $target = $this->target($row['approval_next_status'] ?? null);
            foreach ((array) ($row['entry_types'] ?? []) as $slug) {
                $type = is_string($slug) ? EntryType::query()->withoutGlobalScopes()
                    ->where('organization_id', $organization->id)->where('slug', $slug)->first() : null;
                $changes = [];
                if ($type instanceof EntryType && $stages !== [] && empty($type->portal_stages)) {
                    $changes['portal_stages'] = $stages;
                }
                if ($type instanceof EntryType && $target !== null && $type->approval_next_status === null) {
                    $changes['approval_next_status'] = $target->value;
                }
                if (! $type instanceof EntryType || $changes === []) {
                    $skipped++;

                    continue;
                }
                $type->fill($changes)->save();
                $created++;
            }
        }

        return ['created' => $created, 'skipped' => $skipped];
    }

    /** @return list<array{label: string, statuses: list<string>}> */
    private function stages(mixed $rows, string $locale): array {
        $known = array_map(static fn (Status $status): string => $status->slug(), Status::cases());
        $stages = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            $translated = is_array($row) && is_array($row['label_i18n'] ?? null) ? ($row['label_i18n'][$locale] ?? null) : null;
            $label = is_string($translated) && trim($translated) !== '' ? $translated : (is_array($row) ? ($row['label'] ?? '') : '');
            $statuses = is_array($row) ? array_values(array_intersect(array_map('strval', (array) ($row['statuses'] ?? [])), $known)) : [];
            if (is_string($label) && trim($label) !== '' && $statuses !== []) {
                $stages[] = ['label' => mb_substr(trim($label), 0, 60), 'statuses' => $statuses];
            }
        }

        return $stages;
    }

    private function target(mixed $slug): ?Status {
        foreach (OrderService::CUSTOMER_APPROVAL_TARGETS as $status) {
            if ($status->slug() === $slug) {
                return $status;
            }
        }

        return null;
    }
}
