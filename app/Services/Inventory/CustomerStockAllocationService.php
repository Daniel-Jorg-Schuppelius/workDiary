<?php
/*
 * Created on   : Wed Aug 06 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : CustomerStockAllocationService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Contracts\Inventory\InventoryValuationStrategy;
use App\Enums\Inventory\{SerialStatus, ValuationMethod};
use App\Enums\Manufacturing\{DeliveryFacturationStatus, DeliveryStockStatus};
use App\Models\Article\ArticleVariant;
use App\Models\Customer\Customer;
use App\Models\Inventory\{StockDelivery, StockLot, StockMovement, StockSerial, Warehouse};
use App\Models\Material\MaterialCostAllocation;
use App\Models\Platform\Organization;
use App\Support\Database\DeadlockRetry;
use App\Support\DecimalQty;
use CommonToolkit\Helper\Data\NumberHelper;
use CommonToolkit\ValueObjects\{Decimal, Money};
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Verbindet Lagerentnahme und Kunden-Materialkosten: eine Entnahme wird
 * zugleich als {@see MaterialCostAllocation} auf den Kunden gebucht (Quelle =
 * die erste {@see StockMovement} des Abgangs). Bewertet wird nach dem
 * Verfahren der Variante (Durchschnitt, FIFO, FEFO; MVP-1693). Das Löschen
 * einer so entstandenen Zuordnung bucht jede Bewegung des Abgangs in ihre
 * Charge zurück (Gegenbuchung vom Typ Return zum Stückkostenwert des Abgangs:
 * ins Durchschnittsbuch bzw. als neue Schicht — das append-only Journal
 * bleibt intakt). Die Zuordnung führt die Kosten in der Währung des
 * Bewertungsbuchs (MVP-1869); eine Umrechnung in die Kundenwährung ist Sache
 * der Rechnung.
 *
 * Serienpflichtige Ware nennt ihre Nummern (MVP-1937). Die Entnahme legt dann eine
 * Auslieferung an — nicht abzurechnen, sie trägt schon die Materialkosten —, damit
 * Garantieprüfung, Kundenportal und Rückruf das Stück beim Kunden finden.
 */
class CustomerStockAllocationService {
    /** Schlüssel der Rückbuchung je Zuordnung und Abgangsbewegung: `allocation-return:<zuordnung>:<bewegung>`. */
    public const string RETURN_KEY_PREFIX = 'allocation-return:';

    public function __construct(
        private readonly InventoryValuationManager $valuation,
        private readonly InventoryLedger $ledger,
        private readonly SerialService $serials,
        private readonly SerialMovements $serialMovements,
    ) {}

    /**
     * Entnimmt `$qty` der Variante aus dem Lager (bewertet nach dem Verfahren
     * der Variante, gewählte Charge oder FEFO) und bucht den Kostenwert als
     * Materialkosten auf den Kunden. Bei serienpflichtiger Ware so viele Nummern wie Stücke.
     *
     * @param list<int> $serialIds
     */
    public function issueForCustomer(
        Customer $customer,
        ArticleVariant $variant,
        Warehouse $warehouse,
        string $qty,
        ?int $projectId = null,
        ?string $allocatedOn = null,
        ?int $actorUserId = null,
        ?StockLot $lot = null,
        bool $requireLot = false,
        ?EnteredQuantity $entered = null,
        array $serialIds = [],
    ): MaterialCostAllocation {
        return DB::transaction(function () use ($customer, $variant, $warehouse, $qty, $projectId, $allocatedOn, $actorUserId, $lot, $requireLot, $entered, $serialIds): MaterialCostAllocation {
            // Sperrfolge Seriennummern → Bestand → Audit-Kette der Auslieferung, wie DeliveryService.
            $serials = (bool) ($variant->article->serial_required ?? false) ? $this->serials->lockForIssue($variant, $warehouse, $serialIds, $qty, required: true) : new Collection();
            $this->ledger->availableForUpdate($variant, $warehouse);
            $delivery = $serials->isNotEmpty() ? $this->delivery($customer, $variant, $warehouse, $qty, $actorUserId) : null;
            $issue = $this->strategyFor($variant)->issue($variant, $warehouse, $qty, actorUserId: $actorUserId, lot: $lot, requireLot: $requireLot, entered: $entered, source: $delivery);
            if ($delivery instanceof StockDelivery) {
                $this->serialMovements->assign($issue, $serials);
                foreach ($serials as $serial) {
                    $this->serials->ship($serial, $delivery, $customer);
                }
            }
            $movement = $issue->first();
            // Der Betrag steht in der Währung des Buchs; das Kürzel des Kunden würde ihn nur umetikettieren.
            $currency = self::movementCurrency($movement) ?? $customer->currency->value;

            return $customer->materialCostAllocations()->create([
                'organization_id' => $customer->organization_id,
                'project_id' => $projectId,
                'source_type' => $movement->getMorphClass(),
                'source_id' => $movement->getKey(),
                'description' => $this->describe($variant, $qty),
                'allocated_amount' => $issue->costTotal(),
                'currency' => $currency,
                'allocated_on' => $allocatedOn ?? Carbon::now()->toDateString(),
                'created_by' => $actorUserId,
            ]);
        }, DeadlockRetry::ATTEMPTS);
    }

    /**
     * Bucht eine aus einer Lagerentnahme entstandene Zuordnung zurück (Zugang
     * derselben Menge zum ursprünglichen Stückkostenwert) und entfernt die
     * Zuordnung. Zuordnungen ohne Lager-Quelle werden nur entfernt. Die
     * Zuordnung wird gesperrt neu gelesen und jede Rückbuchung trägt einen
     * Schlüssel: ein zweiter Löschaufruf bucht nichts mehr (MVP-1871).
     *
     * Trägt die Entnahme Seriennummern, kommen nur die genannten zurück (ohne Angabe alle, die noch beim Kunden sind);
     * die Zuordnung bleibt, bis keine mehr dort ist (MVP-1937).
     *
     * @param list<int>|null $serialIds
     */
    public function reverse(MaterialCostAllocation $allocation, ?array $serialIds = null): void {
        DB::transaction(function () use ($allocation, $serialIds): void {
            $allocation = MaterialCostAllocation::query()->withoutGlobalScopes()->whereKey($allocation->getKey())->lockForUpdate()->first();
            if (! $allocation instanceof MaterialCostAllocation || $allocation->trashed()) {
                return;
            }

            $source = $allocation->source;
            if ($source instanceof StockMovement && $allocation->hasSerials()) {
                $this->reverseSerials($allocation, $source, $serialIds);

                return;
            }
            $movements = $source instanceof StockMovement ? $this->ledger->issueOf($source) : [];
            foreach ($movements as $movement) {
                $variant = $movement->variant;
                $warehouse = $movement->warehouse;
                if ($variant === null || $warehouse === null) {
                    continue;
                }
                $this->strategyFor($variant)->returnToStock(
                    $variant,
                    $warehouse,
                    DecimalQty::positive((string) $movement->qty_base),
                    $movement->cost_unit?->getAmount() ?? '0',
                    // Währung des Abgangs, nicht der Zuordnung: die Rückbuchung darf das Buch nicht umstellen (MVP-1869).
                    self::movementCurrency($movement) ?? $allocation->currency->value,
                    $allocation->created_by,
                    source: $movement,
                    lot: $movement->lot,
                    idempotencyKey: self::RETURN_KEY_PREFIX . $allocation->getKey() . ':' . $movement->getKey(),
                );
            }

            $allocation->delete();
        }, DeadlockRetry::ATTEMPTS);
    }

    /**
     * Nummern der Entnahme, die noch beim Kunden sind — auch gesperrte (Rückruf), nicht aber solche, die auf anderem
     * Weg zurückkamen.
     *
     * @return Collection<int, StockSerial>
     */
    public function returnableSerials(MaterialCostAllocation $allocation, bool $forUpdate = false): Collection {
        $source = $allocation->source;
        if (! $source instanceof StockMovement || ! $allocation->hasSerials()) {
            return new Collection();
        }

        $query = StockSerial::query()->withoutGlobalScopes()->where('stock_delivery_id', $source->source_id)->orderBy('id');
        // Gesperrt über den Schlüssel: über die Auslieferung gesucht bliebe deren Lücke im Index gesperrt, und eine
        // gleichzeitige Auslieferung anderer Nummern verklemmte sich daran (MVP-1944).
        $serials = $forUpdate
            ? StockSerial::query()->withoutGlobalScopes()->whereKey($query->pluck('id')->all())->orderBy('id')->lockForUpdate()->get()->where('stock_delivery_id', $source->source_id)
            : $query->get();

        return $serials
            ->filter(fn (StockSerial $serial): bool => $this->serials->effectiveStatus($serial) === SerialStatus::Shipped)
            ->values();
    }

    /** @param list<int>|null $serialIds */
    private function reverseSerials(MaterialCostAllocation $allocation, StockMovement $source, ?array $serialIds): void {
        $returnable = $this->returnableSerials($allocation, forUpdate: true);
        $chosen = $serialIds === null ? $returnable : $returnable->whereIn('id', $serialIds)->values();
        if ($serialIds !== null && ($chosen->isEmpty() || $chosen->count() !== count(array_unique($serialIds)))) {
            throw new RuntimeException((string) __('customer-material.error_serial_not_returnable'));
        }
        $delivery = StockDelivery::query()->withoutGlobalScopes()->whereKey($source->source_id)->firstOrFail();
        $delivered = Decimal::of($delivery->quantity?->getNumericValue() ?? '0', InventoryLedger::SCALE);
        $left = $delivered->minus(Decimal::of((string) $chosen->count(), InventoryLedger::SCALE));
        $variant = $source->variant;
        $warehouse = $source->warehouse;

        if ($chosen->isNotEmpty() && $variant instanceof ArticleVariant && $warehouse instanceof Warehouse) {
            $parts = $this->ledger->issueOf($source);
            // Aus mehreren Chargen entnommen: welches Stück in welche gehört, ist nicht festgehalten.
            if (count($parts) > 1 && ! $left->isZero()) {
                throw new RuntimeException((string) __('customer-material.error_return_lots'));
            }
            $returned = [];
            foreach ($parts as $part) {
                $whole = Decimal::of(DecimalQty::positive((string) $part->qty_base), InventoryLedger::SCALE);
                $qty = count($parts) > 1 ? $whole : Decimal::of((string) $chosen->count(), InventoryLedger::SCALE);
                $returned[] = $this->strategyFor($variant)->returnToStock(
                    $variant,
                    $warehouse,
                    $qty->getValue(),
                    $part->cost_unit?->getAmount() ?? '0',
                    self::movementCurrency($part) ?? $allocation->currency->value,
                    $allocation->created_by,
                    source: $part,
                    lot: $part->lot,
                    // Ein Teil der Nummern: je Nummer nur eine Rückbuchung, die kleinste steht für den Schritt.
                    idempotencyKey: self::RETURN_KEY_PREFIX . $allocation->getKey() . ':' . $part->getKey() . ($qty->minus($whole)->isZero() ? '' : ':s' . $chosen->min('id')),
                );
            }
            $this->serialMovements->assign($returned, $chosen);
            foreach ($chosen as $serial) {
                $this->serials->takeBack($serial, SerialStatus::InStock, ['warehouse_id' => $warehouse->id]);
            }
        }

        if ($returnable->count() > $chosen->count()) {
            $delivery->forceFill(['quantity' => $left->getValue()])->save();
            $allocation->forceFill([
                'description' => $variant instanceof ArticleVariant ? $this->describe($variant, $left->getValue()) : $allocation->description,
                'allocated_amount' => ($source->cost_unit ?? Money::zero($allocation->currency, InventoryLedger::SCALE))->times($left->getValue())->withScale(2),
            ])->save();

            return;
        }
        if ($chosen->isNotEmpty()) {
            $delivery->forceFill($left->isPositive() ? ['quantity' => $left->getValue()] : ['stock_status' => DeliveryStockStatus::Returned])->save();
        }
        $allocation->delete();
    }

    private function delivery(Customer $customer, ArticleVariant $variant, Warehouse $warehouse, string $qty, ?int $actorUserId): StockDelivery {
        $article = $variant->article;

        return StockDelivery::query()->create([
            'organization_id' => $variant->organization_id,
            'article_variant_id' => $variant->id,
            'warehouse_id' => $warehouse->id,
            'customer_id' => $customer->id,
            'quantity' => DecimalQty::positive($qty),
            'unit' => $article->base_unit ?? 'Stk',
            'sku_snapshot' => $variant->sku,
            'name_snapshot' => $variant->name ?? ($article->name ?? (string) $variant->id),
            'unit_price_snapshot' => $variant->effectiveSalePrice(),
            'currency' => $variant->currency ?? 'EUR',
            'stock_status' => DeliveryStockStatus::Delivered,
            'facturation_status' => DeliveryFacturationStatus::NotRequired,
            'delivered_at' => Carbon::now(),
            'created_by' => $actorUserId,
        ]);
    }

    /**
     * Verfahren der Variante (Artikel vor Organisation). FIFO/FEFO führen ihre
     * Schichten, das Durchschnittsbuch steht dort still — Abgang und
     * Rückbuchung müssen dasselbe Buch treffen (MVP-1693).
     */
    private function strategyFor(ArticleVariant $variant): InventoryValuationStrategy {
        $organization = Organization::query()->find($variant->organization_id);

        return $organization instanceof Organization
            ? $this->valuation->forVariant($variant, $organization)
            : $this->valuation->strategy(ValuationMethod::MovingAverage);
    }

    private function describe(ArticleVariant $variant, string $qty): string {
        $name = trim((string) ($variant->article->name ?? $variant->sku ?? ''));
        $unit = (string) ($variant->article->base_unit ?? '');
        $qtyLabel = NumberHelper::toGermanFormat(NumberHelper::normalizeDecimalString($qty), InventoryLedger::SCALE, trimTrailingZeros: true);

        return trim(sprintf('%s (%s %s)', $name !== '' ? $name : (string) __('customer-material.stock_item'), $qtyLabel, $unit));
    }

    /** Währung der Bewegung; Altbewegungen ohne Bewertung tragen keine (Spalte nullable). */
    private static function movementCurrency(StockMovement $movement): ?string {
        $raw = $movement->getRawOriginal('currency');

        return is_string($raw) && $raw !== '' ? $raw : null;
    }
}
