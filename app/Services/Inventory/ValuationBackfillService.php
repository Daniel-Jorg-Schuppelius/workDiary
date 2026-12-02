<?php
/*
 * Created on   : Fri Jun 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ValuationBackfillService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Models\Inventory\{StockValuation, StockValuationLayer, Warehouse};
use App\Models\Platform\Organization;
use CommonToolkit\Enums\RoundingMode;
use CommonToolkit\Helper\Data\NumberHelper;
use Illuminate\Support\Carbon;

/**
 * Umstellungshilfe auf schichtbasierte Bewertung (Feature 048, E3). Erzeugt für
 * jede Variante/Lagerort mit Bestand eine initiale FIFO/FEFO-Zugangsschicht aus
 * dem gleitenden Durchschnitt (Menge + Durchschnittskosten), sofern noch keine
 * Schicht existiert. Idempotent – ein erneuter Lauf legt nichts doppelt an.
 * Beim Verfahrenswechsel gilt das Durchschnittsbuch (MVP-1885): liegende
 * Restschichten der Varianten gehen vorher auf null.
 */
class ValuationBackfillService {
    public const int SCALE = 4;

    /**
     * Mit Varianten ist es der Verfahrenswechsel: dort zählen nur Schichten mit
     * Restmenge, weil verbrauchte aus einer früheren Schichtphase stammen können.
     *
     * @param list<int>|null $variantIds
     */
    public function backfill(Organization $organization, ?array $variantIds = null): int {
        $created = 0;
        if ($variantIds !== null) {
            $this->resetResidualLayers($organization, $variantIds);
        }

        $valuations = StockValuation::query()->withoutGlobalScopes()
            ->where('organization_id', $organization->id)
            ->where('qty_on_hand', '>', 0)
            ->when($variantIds !== null, fn ($q) => $q->whereIn('article_variant_id', $variantIds ?? []))
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        foreach ($valuations as $valuation) {
            $hasLayer = StockValuationLayer::query()->withoutGlobalScopes()
                ->where('article_variant_id', $valuation->article_variant_id)
                ->where('warehouse_id', $valuation->warehouse_id)
                ->when($variantIds !== null, fn ($q) => $q->where('qty_remaining', '>', 0))
                ->exists();
            if ($hasLayer) {
                continue;
            }

            StockValuationLayer::query()->create([
                'organization_id' => $organization->id,
                'article_variant_id' => $valuation->article_variant_id,
                'warehouse_id' => $valuation->warehouse_id,
                'qty_remaining' => bcadd($valuation->qty_on_hand, '0', self::SCALE),
                'unit_cost' => bcadd($valuation->avg_cost?->getAmount() ?? '0', '0', self::SCALE),
                'currency' => $valuation->currency,
                'acquired_at' => Carbon::now(),
            ]);
            $created++;
        }

        return $created;
    }

    /**
     * Restschichten unter dem Durchschnitt stammen aus Chargeneingängen vor MVP-1735 und sanken nie: sie gehen auf
     * null, bleiben als Zeile stehen und stehen je Variante und Lager im Audit des Lagers.
     *
     * @param list<int> $variantIds
     */
    private function resetResidualLayers(Organization $organization, array $variantIds): void {
        $residual = [];
        foreach (array_chunk($variantIds, 500) as $chunk) {
            $layers = StockValuationLayer::query()->withoutGlobalScopes()
                ->where('organization_id', $organization->id)
                ->whereIn('article_variant_id', $chunk)
                ->where('qty_remaining', '>', 0)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
            foreach ($layers as $layer) {
                $key = $layer->article_variant_id . ':' . $layer->warehouse_id;
                $qty = bcadd((string) $layer->qty_remaining, '0', self::SCALE);
                $residual[$key] ??= ['variant' => (int) $layer->article_variant_id, 'warehouse' => (int) $layer->warehouse_id, 'layers' => 0, 'qty' => '0.0000', 'value' => '0.0000', 'currency' => $layer->currency->value];
                $residual[$key]['layers']++;
                $residual[$key]['qty'] = bcadd($residual[$key]['qty'], $qty, self::SCALE);
                $residual[$key]['value'] = bcadd($residual[$key]['value'], NumberHelper::multiplyPrecise($qty, $layer->unit_cost?->getAmount() ?? '0', self::SCALE, RoundingMode::HalfUp), self::SCALE);
                $layer->qty_remaining = '0.0000';
                $layer->save();
            }
        }
        if ($residual === []) {
            return;
        }

        $warehouses = Warehouse::query()->withoutGlobalScopes()->whereIn('id', array_unique(array_column($residual, 'warehouse')))->get()->keyBy('id');
        foreach ($residual as $entry) {
            $warehouses->get($entry['warehouse'])?->audit('inventory.valuationLayersReset', [
                'article_variant_id' => $entry['variant'],
                'layers' => $entry['layers'],
                'qty' => $entry['qty'],
                'value' => $entry['value'],
                'currency' => $entry['currency'],
            ]);
        }
    }
}
