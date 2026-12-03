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
use App\Enums\Inventory\{SerialStatus, StockMovementType, StockState};
use App\Models\Claims\ClaimRmaReturn;
use App\Models\Inventory\{StockDelivery, StockMovement, StockSerial};
use App\Models\Manufacturing\ManufacturingOrder;
use App\Services\Inventory\Claims\InventoryRmaStockHandler;
use App\Support\{DecimalQty, MorphMap};
use CommonToolkit\Helper\Data\NumberHelper;
use CommonToolkit\ValueObjects\Decimal;
use RuntimeException;

/**
 * Seriennummern zu einer Gegenbuchung (MVP-1903): nimmt die Kompensation eine Lagerbewegung zurück, steht die Nummer
 * danach so, wie das Stück liegt. Nur eindeutige Fälle: Bewegungen, die ihre Nummern nennen ({@see SerialMovements}),
 * und — aus der Zeit davor — der Abgang einer ganzen Auslieferung. Die Gegenbuchung nur eines Teils einer solchen
 * Auslieferung sagt nicht, welches Stück zurückkam — ihre Nummern bleiben „ausgeliefert“.
 */
final class SerialReversal {
    /** Schritte ohne eigenen Schlüsselteil: Wareneingang bzw. Fertigmeldung, Verbrauch in einem Fertigungsauftrag. */
    private const string ARRIVAL = 'arrival';

    private const string CONSUMPTION = 'consumption';

    public function __construct(
        private readonly SerialService $serials,
        private readonly SerialMovements $movements,
    ) {}

    /** @return list<StockSerial> betroffene Nummern, gesperrt in ID-Folge (vor dem Bestand) */
    public function lockFor(StockMovement $movement): array {
        $ids = $this->movements->idsOf($movement);
        if ($ids === [] && $this->isWholeDelivery($movement)) {
            $ids = StockSerial::query()->withoutGlobalScopes()->where('stock_delivery_id', $movement->source_id)->orderBy('id')->pluck('id')->all();
        }
        if ($ids === []) {
            return [];
        }

        // Nur über den Schlüssel: Organisation oder Auslieferung als Bedingung sperrte deren Index mit (MVP-1944).
        $serials = StockSerial::query()->withoutGlobalScopes()->whereKey($ids)->orderBy('id')->lockForUpdate()->get();

        return array_values($serials->where('organization_id', $movement->organization_id)->all());
    }

    /**
     * Eine Seriennummer gibt es einmal (MVP-1890, MVP-1927). Nimmt die Gegenbuchung einen Abgang zurück, darf das Stück
     * seither nicht auf anderem Weg wieder eingegangen sein; nimmt sie einen Zugang zurück, muss es noch daliegen.
     * Gemessen an den späteren Bewegungen der Nummer im selben Zustand — frühere tragen sie nicht durchgängig — und am
     * Stand der Nummer, der auch Wege ohne Nummer an der Bewegung kennt.
     *
     * @param list<StockSerial> $serials aus {@see lockFor()}, der Bestand ist gesperrt
     */
    public function assertPossible(StockMovement $movement, array $serials): void {
        $arrival = Decimal::of((string) $movement->qty_base, InventoryLedger::SCALE)->isPositive();
        foreach ($serials as $serial) {
            $net = $this->movements->netAfter($movement, (int) $serial->id);
            if (! $arrival) {
                $elsewhere = MorphMap::is($movement->source_type, StockDelivery::class)
                    && $this->serials->effectiveStatus($serial) === SerialStatus::Shipped
                    && $serial->stock_delivery_id !== null
                    && (int) $serial->stock_delivery_id !== (int) $movement->source_id;
                if ($net->isPositive() || $elsewhere) {
                    throw new RuntimeException((string) __($elsewhere ? 'inventory.conflict.error.serial_delivered_again' : 'inventory.conflict.error.serial_in_stock', ['serial' => $serial->serial_no]));
                }

                continue;
            }
            if ($net->isNegative() || $this->isOut($movement, $serial)) {
                throw new RuntimeException((string) __('inventory.conflict.error.serial_gone', ['serial' => $serial->serial_no, 'status' => $serial->status->label()]));
            }
        }
    }

    /** Liegt das Stück nicht mehr in dem Lager, in das die Bewegung es gebucht hat? */
    private function isOut(StockMovement $movement, StockSerial $serial): bool {
        if ($movement->stock_state !== StockState::Physical) {
            return false;
        }

        return match ($this->serials->effectiveStatus($serial)) {
            SerialStatus::InStock, SerialStatus::Returned => $serial->warehouse_id !== null && (int) $serial->warehouse_id !== (int) $movement->warehouse_id,
            SerialStatus::Shipped, SerialStatus::Installed, SerialStatus::AtSupplier, SerialStatus::Scrapped => true,
            SerialStatus::Created, SerialStatus::Blocked => false,
        };
    }

    /** @param list<StockSerial> $serials aus {@see lockFor()} */
    public function apply(StockMovement $movement, array $serials, StockMovement $reversal): void {
        if ($reversal->wasRecentlyCreated && $reversal->stock_serial_id === null) {
            $this->movements->assign([$reversal], $serials);
        }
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
            case self::CONSUMPTION:
                if ($status === SerialStatus::Installed && (int) $serial->installed_manufacturing_order_id === (int) $movement->source_id) {
                    $this->serials->takeBack($serial, SerialStatus::InStock, $here);
                }
                break;
            case self::ARRIVAL:
                // Ein Stück, das sich davor schon bewegt hat, kam vom Lieferanten zurück; sonst gibt es nur noch die Nummer.
                if ($status === SerialStatus::InStock) {
                    $this->serials->takeBack($serial, $this->movements->movedBefore($movement, (int) $serial->id) ? SerialStatus::AtSupplier : SerialStatus::Created, ['warehouse_id' => null]);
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

    /** Schritt, den die Bewegung gebucht hat: Schlüsselteil des Rückläufers, sonst aus Beleg und Bewegungsart. */
    private function step(StockMovement $movement): ?string {
        if (MorphMap::is($movement->source_type, ClaimRmaReturn::class)) {
            return substr(strrchr((string) $movement->idempotency_key, ':') ?: ':', 1);
        }

        return match (true) {
            MorphMap::is($movement->source_type, StockDelivery::class) => StockDelivery::class,
            in_array($movement->movement_type, [StockMovementType::Receipt, StockMovementType::FinishedGoodReceipt], true) => self::ARRIVAL,
            $movement->movement_type === StockMovementType::Issue && MorphMap::is($movement->source_type, ManufacturingOrder::class) => self::CONSUMPTION,
            default => null,
        };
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
