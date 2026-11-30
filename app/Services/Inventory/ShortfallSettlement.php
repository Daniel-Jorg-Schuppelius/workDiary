<?php
/*
 * Created on   : Mon Nov 30 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ShortfallSettlement.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Enums\Inventory\{OwnershipType, StockMovementType, StockState};
use App\Models\Article\ArticleVariant;
use App\Models\Inventory\{StockMovement, Warehouse};
use CommonToolkit\Helper\Data\NumberHelper;
use CommonToolkit\ValueObjects\Decimal;

/**
 * Bewertungsdifferenz eines Zugangs, der eine Unterdeckung ausgleicht (MVP-1875): ausgeglichene Menge × (Stückwert
 * des Zugangs − Stückwert des früheren Abgangs). Die Unterdeckung besteht aus den jüngsten bewerteten Abgängen des
 * Eigenbestands; ein Zugang gleicht die ältesten davon zuerst aus. Die Differenz steht nur an der Zugangsbewegung —
 * frühere Abgänge behalten ihren Kostenstand, gebucht wird nichts.
 */
final class ShortfallSettlement {
    private const int SCALE = 4;

    private const array ISSUES = [StockMovementType::Issue, StockMovementType::TransferOut, StockMovementType::Scrap, StockMovementType::Correction];

    /**
     * Der Bestand muss gesperrt sein. Null ohne Unterdeckung; Abgänge ohne Kostenstand (Altbestand, Chargenumbuchung)
     * zählen nicht mit.
     *
     * @param  numeric-string  $shortfall  Unterdeckung vor dem Zugang, positiv
     * @param  list<array{qty: numeric-string, unit_cost: numeric-string}>  $arrivals  Teile des Zugangs in Ausgleichsfolge
     * @return numeric-string|null
     */
    public function difference(ArticleVariant $variant, Warehouse $warehouse, string $shortfall, array $arrivals): ?string {
        $missing = Decimal::of($shortfall, self::SCALE);
        if (! $missing->isPositive()) {
            return null;
        }

        $open = array_reverse($this->uncovered($variant, $warehouse, $missing));
        $difference = Decimal::zero(self::SCALE);
        foreach ($arrivals as $arrival) {
            $left = Decimal::of($arrival['qty'], self::SCALE);
            $unitCost = Decimal::of($arrival['unit_cost'], self::SCALE);
            while ($left->isPositive() && $open !== []) {
                $take = Decimal::min($left, $open[0]['qty']);
                $difference = $difference->plus($take->times($unitCost->minus($open[0]['unit_cost']), self::SCALE));
                $left = $left->minus($take);
                $open[0]['qty'] = $open[0]['qty']->minus($take);
                if (! $open[0]['qty']->isPositive()) {
                    array_shift($open);
                }
            }
        }

        /** @var numeric-string */
        return $difference->getValue();
    }

    /**
     * Die jüngsten bewerteten Abgänge bis zur Höhe der Unterdeckung, jüngster zuerst.
     *
     * @return list<array{qty: Decimal, unit_cost: Decimal}>
     */
    private function uncovered(ArticleVariant $variant, Warehouse $warehouse, Decimal $missing): array {
        $parts = [];
        $issues = StockMovement::query()
            ->where('article_variant_id', $variant->id)
            ->where('warehouse_id', $warehouse->id)
            ->where('stock_state', StockState::Physical->value)
            ->where('ownership_type', OwnershipType::Own->value)
            ->whereIn('movement_type', array_map(static fn (StockMovementType $type): string => $type->value, self::ISSUES))
            ->where('qty_base', '<', 0)
            ->whereNotNull('cost_unit')
            ->toBase()
            ->select(['id', 'qty_base', 'cost_unit'])
            ->lazyByIdDesc(200);
        foreach ($issues as $issue) {
            $take = Decimal::min(Decimal::of(NumberHelper::normalizeDecimalString((string) $issue->qty_base), self::SCALE)->abs(), $missing);
            $parts[] = ['qty' => $take, 'unit_cost' => Decimal::of(NumberHelper::normalizeDecimalString((string) $issue->cost_unit), self::SCALE)];
            $missing = $missing->minus($take);
            if (! $missing->isPositive()) {
                break;
            }
        }

        return $parts;
    }
}
