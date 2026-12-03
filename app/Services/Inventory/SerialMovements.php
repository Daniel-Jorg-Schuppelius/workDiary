<?php
/*
 * Created on   : Wed Dec 02 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SerialMovements.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Models\Inventory\{StockMovement, StockSerial};
use App\Support\DecimalQty;
use CommonToolkit\ValueObjects\Decimal;
use Illuminate\Database\Eloquent\Builder;

/**
 * Welche Seriennummern eine Lagerbewegung bewegt hat (MVP-1927). Ein einzelnes Stück steht an der Bewegung selbst
 * (`stock_serial_id`: Wareneingang, Rückläufer); eine Bewegung über mehrere Stücke führt ihre Nummern in
 * `stock_movement_serials`, jede steht dort für genau ein Stück.
 */
final class SerialMovements {
    /**
     * Ordnet Nummern den Bewegungen einer Buchung zu, jeder höchstens so viele wie Stücke. Besteht die Buchung aus
     * mehreren Teilen mit Chargen, ist offen, welches Stück in welcher Charge lag — dann keine Zuordnung statt einer geratenen.
     *
     * @param iterable<StockMovement> $movements
     * @param iterable<StockSerial> $serials
     */
    public function assign(iterable $movements, iterable $serials): void {
        $movements = [...$movements];
        $ids = [];
        foreach ($serials as $serial) {
            $ids[] = (int) $serial->id;
        }
        if (count($movements) > 1 && array_any($movements, static fn (StockMovement $movement): bool => $movement->stock_lot_id !== null)) {
            return;
        }
        foreach ($movements as $movement) {
            $part = array_splice($ids, 0, (int) DecimalQty::positive((string) $movement->qty_base));
            if ($part !== []) {
                $movement->serials()->attach($part, ['organization_id' => $movement->organization_id]);
            }
        }
    }

    /** @return list<int> Nummern der Bewegung in ID-Folge */
    public function idsOf(StockMovement $movement): array {
        if ($movement->stock_serial_id !== null) {
            return [(int) $movement->stock_serial_id];
        }

        return array_values($movement->serials()->withoutGlobalScopes()->orderBy('stock_serials.id')->pluck('stock_serials.id')->map(static fn ($id): int => (int) $id)->all());
    }

    /** Was die Nummer nach dieser Bewegung im selben Zustand bewegt hat; null = sie steht noch, wie die Bewegung sie ließ. */
    public function netAfter(StockMovement $movement, int $serialId): Decimal {
        $net = Decimal::zero(InventoryLedger::SCALE);
        // Sperrend gelesen: die Nummer ist gesperrt, der Lesestand der Transaktion kann älter sein.
        $later = $this->ofSerial($movement, $serialId)->where('stock_state', $movement->stock_state->value)->where('id', '>', $movement->id)->sharedLock()->get(['id', 'stock_serial_id', 'qty_base']);
        foreach ($later as $row) {
            $qty = Decimal::of((string) $row->qty_base, InventoryLedger::SCALE);
            $piece = Decimal::of($qty->isNegative() ? '-1' : '1', InventoryLedger::SCALE);
            $net = $net->plus($row->stock_serial_id !== null ? $qty : $piece);
        }

        return $net;
    }

    /** Hat sich das Stück vor dieser Bewegung schon einmal bewegt? */
    public function movedBefore(StockMovement $movement, int $serialId): bool {
        return $this->ofSerial($movement, $serialId)->where('id', '<', $movement->id)->exists();
    }

    /** @return Builder<StockMovement> */
    private function ofSerial(StockMovement $movement, int $serialId): Builder {
        return StockMovement::query()->withoutGlobalScopes()
            ->where('organization_id', $movement->organization_id)
            ->where(static fn (Builder $query): Builder => $query
                ->where('stock_serial_id', $serialId)
                ->orWhereIn('id', static fn ($pivot) => $pivot->from('stock_movement_serials')->select('stock_movement_id')->where('stock_serial_id', $serialId)));
    }
}
