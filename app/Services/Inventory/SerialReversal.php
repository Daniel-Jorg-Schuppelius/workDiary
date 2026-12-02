<?php
/*
 * Created on   : Wed Dec 02 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SerialReversal.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Enums\Claims\{ClaimRmaDisposition, ClaimRmaStatus};
use App\Enums\Inventory\SerialStatus;
use App\Models\Claims\ClaimRmaReturn;
use App\Models\Inventory\{StockDelivery, StockMovement, StockSerial};
use App\Services\Inventory\Claims\InventoryRmaStockHandler;
use App\Support\{DecimalQty, MorphMap};
use CommonToolkit\Helper\Data\NumberHelper;
use CommonToolkit\ValueObjects\Decimal;

/**
 * Seriennummern zu einer Gegenbuchung (MVP-1903): nimmt die Kompensation eine Lagerbewegung zurück, steht die Nummer
 * danach so, wie das Stück liegt. Nur eindeutige Fälle: Bewegungen eines Rückläufers (sie tragen die Nummer) und der
 * Abgang einer ganzen Auslieferung. Die Gegenbuchung nur eines Teils der Auslieferung sagt nicht, welches Stück
 * zurückkam — ihre Nummern bleiben „ausgeliefert“.
 */
final class SerialReversal {
    public function __construct(private readonly SerialService $serials) {}

    /** @return list<StockSerial> betroffene Nummern, gesperrt in ID-Folge (vor dem Bestand) */
    public function lockFor(StockMovement $movement): array {
        $query = StockSerial::query()->withoutGlobalScopes()->where('organization_id', $movement->organization_id);
        if ($movement->stock_serial_id !== null) {
            $query->whereKey($movement->stock_serial_id);
        } elseif ($this->isWholeDelivery($movement)) {
            $query->where('stock_delivery_id', $movement->source_id);
        } else {
            return [];
        }

        return array_values($query->orderBy('id')->lockForUpdate()->get()->all());
    }

    /** @param list<StockSerial> $serials aus {@see lockFor()} */
    public function apply(StockMovement $movement, array $serials): void {
        foreach ($serials as $serial) {
            $this->takeBack($movement, $serial, $this->serials->effectiveStatus($serial));
        }
    }

    private function takeBack(StockMovement $movement, StockSerial $serial, SerialStatus $status): void {
        $here = ['warehouse_id' => $movement->warehouse_id];
        switch ($this->step($movement)) {
            case InventoryRmaStockHandler::RECEIVE_STOCK:
                // Ist über den Rückläufer noch nicht entschieden, liegt das Stück weiter vor; die Wiedereinlagerung
                // bucht den Zugang dann selbst. Ist es schon eingelagert, steht es ohne Zugang nicht mehr im Lager.
                if ($status === SerialStatus::InStock) {
                    $this->backToCustomer($movement, $serial);
                }
                break;
            case InventoryRmaStockHandler::RESTOCK_IN:
                if ($status === SerialStatus::InStock) {
                    $this->serials->takeBack($serial, SerialStatus::Returned);
                }
                break;
            case InventoryRmaStockHandler::SCRAP_STOCK:
                if ($status === SerialStatus::Scrapped) {
                    $this->serials->takeBack($serial, SerialStatus::InStock, $here);
                }
                break;
            case InventoryRmaStockHandler::SUPPLIER_STOCK:
                // „Zurückgenommen“: so ließ die Rücksendung an den Lieferanten die Nummer vor MVP-1903 stehen.
                if (in_array($status, [SerialStatus::AtSupplier, SerialStatus::Returned], true)) {
                    $this->serials->restock($serial, $movement->warehouse);
                }
                break;
            case InventoryRmaStockHandler::CUSTOMER_STOCK:
            case StockDelivery::class:
                if ($status === SerialStatus::Shipped) {
                    $this->serials->takeBack($serial, SerialStatus::InStock, $here);
                }
                break;
        }
    }

    /** Ohne den Zugang des Rückläufers ist das Stück nicht zurückgekommen. */
    private function backToCustomer(StockMovement $movement, StockSerial $serial): void {
        $rma = ClaimRmaReturn::query()->withoutGlobalScopes()->find($movement->source_id);
        if ($rma?->status !== ClaimRmaStatus::Completed || $rma->disposition !== ClaimRmaDisposition::Restock) {
            return;
        }
        $this->serials->takeBack($serial, SerialStatus::Shipped, [
            'warehouse_id' => null,
            'customer_id' => $rma->claimCase?->customer_id,
            'stock_delivery_id' => $rma->stock_delivery_id,
        ]);
    }

    /** Schritt, den die Bewegung gebucht hat: Schlüsselteil des Rückläufers bzw. die Auslieferung. */
    private function step(StockMovement $movement): ?string {
        if (MorphMap::is($movement->source_type, ClaimRmaReturn::class)) {
            return substr(strrchr((string) $movement->idempotency_key, ':') ?: ':', 1);
        }

        return MorphMap::is($movement->source_type, StockDelivery::class) ? StockDelivery::class : null;
    }

    private function isWholeDelivery(StockMovement $movement): bool {
        if (! MorphMap::is($movement->source_type, StockDelivery::class) || Decimal::of((string) $movement->qty_base, InventoryLedger::SCALE)->isPositive()) {
            return false;
        }
        $delivery = StockDelivery::query()->withoutGlobalScopes()->find($movement->source_id);

        return $delivery instanceof StockDelivery
            && NumberHelper::comparePrecise(DecimalQty::positive((string) $movement->qty_base), $delivery->quantity?->getNumericValue() ?? '0', InventoryLedger::SCALE) === 0;
    }
}
