<?php
/*
 * Created on   : Mon Nov 30 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : FlatRateRepeats.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Invoicing;

use App\Models\Time\TimeEntry;
use Illuminate\Support\Collection;

/**
 * Pauschalen, die ein Auftrag ein weiteres Mal erhält (MVP-1850): Die Regel
 * „je Auftrag und Abrechnung eine Pauschale“ bleibt, aber wer Nachzügler
 * abrechnet, soll es vorher sehen. „Schon abgerechnet“ ist dasselbe Merkmal,
 * über das Rechnungslauf, Übergabe und Zeitbeleg „offen“ bestimmen
 * (`billable` und `exported`).
 */
class FlatRateRepeats {
    /**
     * Pauschal-Blöcke, deren Auftrag in derselben Tätigkeitsart schon
     * abgerechnete Zeiten trägt. Zeiten ohne Auftrag zählen nicht: Ihre
     * Pauschale gilt je Projekt und Abrechnung.
     *
     * @param  Collection<int, BillingBlock>  $blocks
     * @return Collection<int, BillingBlock>
     */
    public function among(Collection $blocks): Collection {
        $flat = $blocks->filter(static fn(BillingBlock $block): bool => $block->isFlatRate() && $block->orderId !== null)->values();
        if ($flat->isEmpty()) {
            return $flat;
        }

        $billed = TimeEntry::query()
            ->where('billable', true)
            ->where('exported', true)
            ->whereIn('diary_entry_id', $flat->map(static fn(BillingBlock $block): ?int => $block->orderId)->unique()->values()->all())
            ->whereNotIn('id', $flat->flatMap(static fn(BillingBlock $block): array => $block->entryIds)->unique()->values()->all())
            ->toBase()
            ->distinct()
            ->get(['project_id', 'kind', 'diary_entry_id'])
            ->mapWithKeys(static fn(object $row): array => [self::key($row->project_id, (string) $row->kind, $row->diary_entry_id) => true]);

        return $flat
            ->filter(static fn(BillingBlock $block): bool => $billed->has(self::key($block->project?->id, (string) $block->kind?->value, $block->orderId)))
            ->values();
    }

    /**
     * Die betroffenen Aufträge als Text für die Warnung.
     *
     * @param  Collection<int, BillingBlock>  $blocks
     * @return list<string>
     */
    public function orderTitles(Collection $blocks): array {
        return array_values($this->among($blocks)
            ->unique(static fn(BillingBlock $block): ?int => $block->orderId)
            ->map(static fn(BillingBlock $block): string => $block->orderTitle ?? (string) $block->project?->name)
            ->filter(static fn(string $title): bool => $title !== '')
            ->all());
    }

    private static function key(mixed $projectId, string $kind, mixed $orderId): string {
        return (int) $projectId . '|' . $kind . '|' . (int) $orderId;
    }
}
