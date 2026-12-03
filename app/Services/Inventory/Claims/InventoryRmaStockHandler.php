<?php
/*
 * Created on   : Thu Sep 24 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : InventoryRmaStockHandler.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Inventory\Claims;

use App\Enums\Claims\{ClaimRmaDisposition, ClaimRmaStatus};
use App\Enums\Inventory\{OwnershipType, SerialStatus, StockMovementType, StockState};
use App\Models\Article\ArticleVariant;
use App\Models\Claims\ClaimRmaReturn;
use App\Models\Customer\Customer;
use App\Models\Inventory\{StockDelivery, StockMovement, StockSerial, Warehouse};
use App\Models\Platform\{Organization, User};
use App\Services\Claims\Contracts\RmaStockHandler;
use App\Services\Inventory\{InventoryConflictResolver, InventoryLedger, InventoryValuationManager, LotService, SerialService, StockCorrection, StockPosting};
use App\Services\Licensing\ModuleStatusResolver;
use App\Support\Database\DeadlockRetry;
use App\Support\MorphMap;
use CommonToolkit\Helper\Data\NumberHelper;
use CommonToolkit\ValueObjects\{Decimal, Money};
use Illuminate\Support\Facades\DB;
use LogicException;
use RuntimeException;

/**
 * Reklamationsrückläufer im Lagerkern (MVP-250): Quarantäne, Wiedereinlagerung, Verschrottung, Rückgabe an Lieferant oder Kunde.
 * Ein Rückläufer in „Qualitätsprüfung“ oder „Gesperrt“ liegt physisch im Lager und ist im Quarantäne-Zustand
 * zurückgehalten, wie eine gesperrte Charge (MVP-1882) — die Verfügbarkeit des übrigen Bestands bleibt gleich.
 * Der physische Zugang ist Eigenbestand und steht bewertet im Buch; die Entscheidung gibt frei oder bucht beides aus.
 */
final class InventoryRmaStockHandler implements RmaStockHandler {
    /** Schlüsselteil des physischen Zugangs; fehlt er, ist der Rückläufer nach altem Muster nur im Zustand gebucht. */
    public const string RECEIVE_STOCK = 'receive-stock';

    /** Schlüsselteile der physischen Buchungen einer Entscheidung. */
    public const string RESTOCK_IN = 'restock-in';

    public const string SCRAP_STOCK = 'scrap-stock';

    public const string SUPPLIER_STOCK = 'rts-stock';

    public const string CUSTOMER_STOCK = 'rtc-stock';

    public function __construct(
        private readonly InventoryLedger $ledger,
        private readonly SerialService $serials,
        private readonly LotService $lots,
        private readonly ModuleStatusResolver $modules,
        private readonly StockCorrection $corrections,
        private readonly InventoryValuationManager $valuation,
    ) {}

    public function wasShippedTo(int $organizationId, string $serialNo, Customer $customer): bool {
        return $this->serials->wasShippedTo($organizationId, $serialNo, $customer);
    }

    public function lockStock(ClaimRmaReturn $rma): void {
        if (! $this->stockActive($rma)) {
            return;
        }
        // Über die Beziehung neu gelesen: der Wareneingang hat Nummer, Variante und Lager eben erst gesetzt.
        $serial = $rma->stockSerial()->first();
        if ($serial !== null) {
            $this->serials->lockAndRefresh($serial);
        }
        $variant = $rma->articleVariant()->first();
        $warehouse = $rma->warehouse()->first();
        if ($variant !== null && $warehouse !== null && (float) $this->qty($rma) > 0) {
            $this->ledger->availableForUpdate($variant, $warehouse);
        }
    }

    public function bookReturn(ClaimRmaReturn $rma, string $state, User $actor): bool {
        if (! $this->stockActive($rma)) {
            return false;
        }
        // Seriennummer vor dem Bestand sperren und prüfen (MVP-1897): dasselbe Stück stünde sonst doppelt im Lager.
        $serial = $rma->stockSerial;
        if ($serial !== null) {
            $before = $this->serials->lockAndRefresh($serial)->status;
            $this->serials->assertReturnable($serial);
            // „Ausgeliefert“ heißt: seit der Auslieferung ist kein Eingang gebucht. Die Prüfung sperrt fremde
            // Rücksendungen und bleibt deshalb auf die Status beschränkt, die einen offenen Eingang tragen können.
            if ($before !== SerialStatus::Shipped) {
                $this->assertNoOpenReturn($rma, $serial);
            }
        }
        $booked = false;
        $qty = $this->qty($rma);
        $variant = $rma->articleVariant;
        $warehouse = $rma->warehouse;
        if ($variant !== null && $warehouse !== null && (float) $qty > 0) {
            $this->bookHeldStock($rma, StockState::from($state), $actor->id);
            $this->ledger->post(new StockPosting(
                $variant,
                $warehouse,
                StockState::from($state),
                $qty,
                StockMovementType::Return,
                OwnershipType::Own,
                idempotencyKey: $this->key($rma, 'receive'),
                actorUserId: $actor->id,
                source: $rma,
                stockLotId: $rma->stock_lot_id,
                stockSerialId: $rma->stock_serial_id,
            ));
            $booked = true;
        }
        if ($serial !== null) {
            $this->serials->returnSerial($serial, $rma->warehouse);
        }

        return $booked;
    }

    /** Eine zweite Rücksendung derselben Seriennummer geht erst ein, wenn über die erste entschieden ist. */
    private function assertNoOpenReturn(ClaimRmaReturn $rma, StockSerial $serial): void {
        // Sperrend gelesen: der Lesestand der Transaktion kennte einen eben gebuchten Eingang nicht.
        $open = ClaimRmaReturn::query()->withoutGlobalScopes()
            ->where('organization_id', $rma->organization_id)
            ->where('stock_serial_id', $serial->id)
            ->whereKeyNot($rma->id)
            ->whereIn('status', ClaimRmaStatus::heldValues())
            ->orderBy('id')
            ->lockForUpdate()
            ->first();
        if ($open instanceof ClaimRmaReturn) {
            throw new RuntimeException((string) __('inventory.serial.return_rejected.open_return', ['serial' => $serial->serial_no, 'rma' => $open->rma_number]));
        }
    }

    public function applyDisposition(ClaimRmaReturn $rma, ClaimRmaDisposition $disposition, User $actor): bool {
        if (! $this->stockActive($rma)) {
            return false;
        }
        $variant = $rma->articleVariant;
        $warehouse = $rma->warehouse;
        $qtyIn = $this->qty($rma);
        $qtyOut = NumberHelper::negatePrecise($qtyIn);
        $state = $rma->stock_state ?? StockState::Quality;
        $hasStock = $variant !== null && $warehouse !== null && (float) $qtyIn > 0;
        // Seriennummer, dann Bestand sperren: jede Entscheidung außer „Reparatur“ schreibt ihren Status fort, und die
        // Wiedereinlagerung sperrt danach ihre Charge.
        $this->lockStock($rma);
        $held = $hasStock && $this->heldInStock($rma);
        /** @param numeric-string $signedQty */
        $posting = function (StockState $postState, string $signedQty, StockMovementType $type, string $step) use ($rma, $variant, $warehouse, $actor): StockPosting {
            if ($variant === null || $warehouse === null || ! is_numeric($signedQty)) {
                throw new LogicException('Rückläufer ohne Lagerbezug oder Menge.');
            }

            return new StockPosting($variant, $warehouse, $postState, $signedQty, $type, OwnershipType::Own, idempotencyKey: $this->key($rma, $step), actorUserId: $actor->id, source: $rma, stockLotId: $rma->stock_lot_id, stockSerialId: $rma->stock_serial_id);
        };

        switch ($disposition) {
            case ClaimRmaDisposition::Restock:
                if ($variant !== null && $warehouse !== null && $hasStock) {
                    // Liegt die Ware schon bewertet im Bestand, fällt nur die Quarantäne weg. Altes Muster bzw. Zustand
                    // „Beschädigt“: erst der Zugang in den freien Bestand trägt einen Wert (MVP-1728).
                    $organization = $rma->organization;
                    $unitCost = ! $held && $organization instanceof Organization ? $this->restockUnitCost($rma, $variant, $warehouse, $organization) : null;
                    // In eine gesperrte Charge bleibt die Ware gesperrt.
                    $this->lots->holdArrival($rma->stockLot, function () use ($posting, $held, $state, $qtyOut, $qtyIn, $unitCost): StockMovement {
                        $released = $this->ledger->post($posting($state, $qtyOut, StockMovementType::Correction, 'restock-out'));

                        return $held ? $released : $this->corrections->book($posting(StockState::Physical, $qtyIn, StockMovementType::Correction, self::RESTOCK_IN), $unitCost);
                    });
                }
                if ($rma->stockSerial !== null) {
                    $this->serials->restock($rma->stockSerial, $warehouse);
                }
                break;
            case ClaimRmaDisposition::Scrap:
            case ClaimRmaDisposition::Dispose:
                if ($hasStock) {
                    $this->ledger->post($posting($state, $qtyOut, StockMovementType::Scrap, 'scrap'));
                }
                if ($held) {
                    // Bewerteter Abgang nach Verfahren: die Ware verlässt Bestand und Buch.
                    $this->corrections->book($posting(StockState::Physical, $qtyOut, StockMovementType::Scrap, self::SCRAP_STOCK));
                }
                if ($rma->stockSerial !== null) {
                    $this->serials->scrap($rma->stockSerial);
                }
                break;
            case ClaimRmaDisposition::ReturnToSupplier:
                if ($hasStock) {
                    $this->ledger->post($posting($state, $qtyOut, StockMovementType::Issue, 'rts'));
                }
                if ($held) {
                    $this->corrections->book($posting(StockState::Physical, $qtyOut, StockMovementType::Issue, self::SUPPLIER_STOCK));
                }
                if ($rma->stockSerial !== null) {
                    $this->serials->returnToSupplier($rma->stockSerial);
                }
                break;
            case ClaimRmaDisposition::ReturnToCustomer:
                if ($hasStock) {
                    $this->ledger->post($posting($state, $qtyOut, StockMovementType::Issue, 'rtc'));
                }
                if ($held) {
                    $this->corrections->book($posting(StockState::Physical, $qtyOut, StockMovementType::Issue, self::CUSTOMER_STOCK));
                }
                if ($rma->stockSerial !== null) {
                    $this->serials->returnToCustomer($rma->stockSerial, $rma->claimCase?->customer_id);
                }
                break;
            case ClaimRmaDisposition::Repair:
                // Bleibt in Quarantäne, bis die Folgeentscheidung nach der Reparatur bucht (MVP-1902).
                return false;
        }

        return $hasStock;
    }

    /**
     * Gleicht einen Rückläufer alten Musters an (MVP-1882): er steht noch im Quarantäne-Zustand, liegt aber nicht
     * im physischen Bestand — der physische Zugang wird nachgebucht. Liefert die Menge, null wenn nichts zu tun ist.
     *
     * @return numeric-string|null
     */
    public function alignHeldStock(ClaimRmaReturn $rma, bool $apply): ?string {
        return DB::transaction(function () use ($rma, $apply): ?string {
            // Dieselbe Sperre wie die Entscheidung (MVP-1909): sonst buchte der Befehl Ware nach, die eben verschrottet wurde.
            $rma->newQueryWithoutScopes()->whereKey($rma->getKey())->lockForUpdate()->firstOrFail();
            $rma->refresh();
            $state = $rma->stock_state;
            if (! $state instanceof StockState || ! $state->reducesAvailability() || $rma->articleVariant === null || $rma->warehouse === null || $this->heldPhysically($rma)) {
                return null;
            }
            $held = Decimal::sum(
                StockMovement::query()->withoutGlobalScopes()
                    ->where('organization_id', $rma->organization_id)
                    ->where('source_type', $rma->getMorphClass())
                    ->where('source_id', $rma->id)
                    ->where('stock_state', $state->value)
                    ->pluck('qty_base')
                    ->map(static fn ($qty): Decimal => Decimal::of((string) $qty, InventoryLedger::SCALE))
                    ->all(),
                InventoryLedger::SCALE,
            );
            // Nur der unveränderte Eingang ist eindeutig; nach einer Entscheidung steht nichts mehr in Quarantäne.
            if (! $held->isPositive() || ! $held->minus(Decimal::of($this->qty($rma), InventoryLedger::SCALE))->isZero()) {
                return null;
            }
            if ($apply) {
                $this->bookHeldStock($rma, $state, null);
            }

            return $held->getValue();
        }, DeadlockRetry::ATTEMPTS);
    }

    /** Physischer, bewerteter Zugang eines zurückgehaltenen Rückläufers — zum Stückwert des ursprünglichen Abgangs. */
    private function bookHeldStock(ClaimRmaReturn $rma, StockState $state, ?int $actorUserId): void {
        $variant = $rma->articleVariant;
        $warehouse = $rma->warehouse;
        // „Beschädigt“ mindert die Verfügbarkeit nicht und bleibt Bestand neben dem physischen.
        if (! $state->reducesAvailability() || $variant === null || $warehouse === null) {
            return;
        }
        $organization = $rma->organization;
        $this->corrections->book(new StockPosting(
            $variant,
            $warehouse,
            StockState::Physical,
            $this->qty($rma),
            StockMovementType::Return,
            OwnershipType::Own,
            idempotencyKey: $this->key($rma, self::RECEIVE_STOCK),
            actorUserId: $actorUserId,
            source: $rma,
            stockLotId: $rma->stock_lot_id,
            stockSerialId: $rma->stock_serial_id,
        ), $organization instanceof Organization ? $this->restockUnitCost($rma, $variant, $warehouse, $organization) : null);
    }

    public function heldInQuarantine(ClaimRmaReturn $rma): bool {
        $state = $rma->stock_state;
        if (! $state instanceof StockState || ! $this->stockActive($rma)) {
            return false;
        }

        return Decimal::sum(
            StockMovement::query()->withoutGlobalScopes()
                ->where('organization_id', $rma->organization_id)
                ->where('source_type', $rma->getMorphClass())
                ->where('source_id', $rma->id)
                ->where('stock_state', $state->value)
                ->pluck('qty_base')
                ->map(static fn ($qty): Decimal => Decimal::of((string) $qty, InventoryLedger::SCALE))
                ->all(),
            InventoryLedger::SCALE,
        )->isPositive();
    }

    /** Physisch gebucht und nicht gegengebucht (MVP-1903) — sonst bucht die Wiedereinlagerung den Zugang selbst. */
    private function heldInStock(ClaimRmaReturn $rma): bool {
        $receiptId = StockMovement::query()->withoutGlobalScopes()
            ->where('organization_id', $rma->organization_id)
            ->where('idempotency_key', $this->key($rma, self::RECEIVE_STOCK))
            ->value('id');

        return $receiptId !== null && ! StockMovement::query()->withoutGlobalScopes()
            ->where('organization_id', $rma->organization_id)
            ->where('idempotency_key', InventoryConflictResolver::REVERSAL_KEY_PREFIX . $receiptId)
            ->exists();
    }

    private function heldPhysically(ClaimRmaReturn $rma): bool {
        return StockMovement::query()->withoutGlobalScopes()
            ->where('organization_id', $rma->organization_id)
            ->where('idempotency_key', $this->key($rma, self::RECEIVE_STOCK))
            ->exists();
    }

    private function key(ClaimRmaReturn $rma, string $step): string {
        return 'claim-rma:' . $rma->id . ':' . $step;
    }

    /** @return numeric-string */
    private function qty(ClaimRmaReturn $rma): string {
        $qtyRaw = (string) $rma->qty;

        return is_numeric($qtyRaw) ? NumberHelper::roundPrecise($qtyRaw, 4) : '0.0000';
    }

    /**
     * Stückwert des zurückgenommenen Rückläufers (MVP-1728): der des ursprünglichen Abgangs, wenn die Rücksendung ihn kennt —
     * über ihre Auslieferung (Portal, MVP-1737), sonst die Auslieferung ihrer Seriennummer; deren Abgang trägt die
     * Auslieferung als Beleg —, sonst der Durchschnitt des Lagers. Ohne beides entscheidet die Preisfolge des
     * manuellen Eingangs.
     */
    private function restockUnitCost(ClaimRmaReturn $rma, ArticleVariant $variant, Warehouse $warehouse, Organization $organization): ?Money {
        // Ohne Abgang der Variante an der ersten Auslieferung (etwa wenn der Wareneingang die Variante korrigiert hat) zählt die nächste.
        foreach (array_unique(array_filter([$rma->stock_delivery_id, $rma->stockSerial?->stock_delivery_id])) as $deliveryId) {
            $issued = StockMovement::query()->withoutGlobalScopes()
                ->where('organization_id', $rma->organization_id)
                ->where('source_type', MorphMap::alias(StockDelivery::class))
                ->where('source_id', $deliveryId)
                ->where('article_variant_id', $variant->id)
                ->where('movement_type', StockMovementType::Issue->value)
                ->whereNotNull('cost_total')
                ->get();
            $costs = $issued->map(static fn (StockMovement $movement): ?Money => $movement->cost_total)->filter()->values()->all();
            $qty = Decimal::sum($issued->map(static fn (StockMovement $movement): Decimal => Decimal::of((string) $movement->qty_base, InventoryLedger::SCALE)->abs())->all(), InventoryLedger::SCALE);
            if ($costs !== [] && $qty->isPositive()) {
                return Money::sum($costs, scale: InventoryLedger::SCALE)->dividedBy($qty->getValue());
            }
        }

        return $this->valuation->forVariant($variant, $organization)->averageCost($variant, $warehouse);
    }

    /** Ohne Lager-Modul der Organisation bleibt der Rückläufer reine Dokumentation. */
    private function stockActive(ClaimRmaReturn $rma): bool {
        $organization = $rma->organization;

        return $organization !== null && $this->modules->isActiveFor($organization, 'module.lager');
    }
}
