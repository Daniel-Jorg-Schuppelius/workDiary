<?php
/*
 * Created on   : Tue Jun 16 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : FifoValuationService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Contracts\Inventory\InventoryValuationStrategy;
use App\Enums\Inventory\{OwnershipType, StockMovementType, StockState, ValuationMethod};
use App\Models\Article\ArticleVariant;
use App\Models\Inventory\{StockLot, StockMovement, StockSerial, StockValuationLayer, Warehouse, WarehouseBin};
use App\Support\Database\DeadlockRetry;
use App\Support\DecimalQty;
use Carbon\CarbonInterface;
use CommonToolkit\Enums\{CurrencyCode, RoundingMode};
use CommonToolkit\Helper\Data\NumberHelper;
use CommonToolkit\ValueObjects\{Decimal, Money};
use Illuminate\Database\Eloquent\{Builder, Model};
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * FIFO-Bestandsbewertung über Zugangsschichten (Feature 048, E3). Jeder
 * Wareneingang legt eine {@see StockValuationLayer} an; ein Abgang verbraucht die
 * ältesten Schichten zuerst (acquired_at, dann id) und schreibt die exakten
 * Schicht-Kosten als unveränderlichen Snapshot an seine Bewegungen (je Charge
 * eine, {@see InventoryLedger::issue()}). Historie
 * bleibt unverändert; Verfahren je Organisation wählbar
 * ({@see \App\Services\Inventory\InventoryValuationManager}).
 *
 * Negativbestand (MVP-1867): Ein Abgang ohne deckende Schicht hinterlässt eine
 * Unterdeckung im Eigenbestand; der nächste Zugang gleicht sie zuerst aus und
 * legt nur den Rest als Schicht an — das Buch steht nie über dem Bestand.
 * Offene Schichten führen eine Währung (MVP-1869), Beträge runden kaufmännisch
 * (MVP-1872).
 */
class FifoValuationService implements InventoryValuationStrategy {
    public const int SCALE = 4;

    public function __construct(
        private readonly InventoryLedger $ledger,
        private readonly ShortfallSettlement $settlement,
        private readonly LotStockReader $lotStock,
    ) {}

    public function method(): ValuationMethod {
        return ValuationMethod::Fifo;
    }

    /** Wareneingang als neue Schicht; mit Charge trägt die Schicht Charge und Verfallsdatum (FEFO, E2). */
    public function receipt(ArticleVariant $variant, Warehouse $warehouse, string $qty, string $unitCost, string $currency = 'EUR', ?int $actorUserId = null, ?Model $source = null, ?EnteredQuantity $entered = null, ?WarehouseBin $bin = null, StockMovementType $type = StockMovementType::Receipt, ?StockLot $lot = null, ?ReceiptConversion $conversion = null, ?StockSerial $serial = null): StockMovement {
        $qty = DecimalQty::positive($qty);
        $unitCost = DecimalQty::positive($unitCost);

        return DB::transaction(function () use ($variant, $warehouse, $qty, $unitCost, $currency, $actorUserId, $lot, $source, $entered, $bin, $type, $conversion, $serial): StockMovement {
            // Bestand vor Schichten wie bei der Entnahme (MVP-1738).
            $this->ledger->availableForUpdate($variant, $warehouse);
            $this->assertBookCurrency($variant, $warehouse, $currency);
            $layerQty = $this->afterShortfall($variant, $warehouse, $qty);
            $movement = $this->ledger->post(new StockPosting(
                $variant, $warehouse, StockState::Physical, $qty, $type,
                OwnershipType::Own, originalQty: $entered?->originalQty, originalUnit: $entered?->originalUnit,
                actorUserId: $actorUserId, source: $source,
                costUnit: $unitCost, costTotal: NumberHelper::multiplyPrecise($qty, $unitCost, self::SCALE, RoundingMode::HalfUp), currency: $currency,
                stockLotId: $lot?->id, stockSerialId: $serial?->id, bin: $bin, conversion: $conversion,
                valuationDifference: $this->settledDifference($variant, $warehouse, [['qty' => $qty, 'unit_cost' => $unitCost]]),
            ));

            StockValuationLayer::query()->create([
                'organization_id' => $variant->organization_id,
                'article_variant_id' => $variant->id,
                'warehouse_id' => $warehouse->id,
                'stock_lot_id' => $lot?->id,
                'qty_remaining' => $layerQty,
                'unit_cost' => $unitCost,
                'currency' => $currency,
                'source_movement_id' => $movement->id,
                'acquired_at' => Carbon::now(),
                'best_before' => $lot?->best_before,
            ]);

            return $movement;
        }, DeadlockRetry::ATTEMPTS);
    }

    /**
     * Abgang über das Lagerbuch (Charge gewählt oder FEFO-zugeteilt); jeder
     * Teil verbraucht zuerst die Schichten seiner Charge — der Teil ohne
     * Charge die chargenlosen —, danach die übrigen in Verfahrensfolge.
     */
    public function issue(ArticleVariant $variant, Warehouse $warehouse, string $qty, bool $allowNegative = false, ?int $actorUserId = null, ?StockLot $lot = null, bool $requireLot = false, ?EnteredQuantity $entered = null, ?string $idempotencyKey = null, ?Model $source = null, ?WarehouseBin $bin = null): StockIssue {
        return $this->ledger->issue(
            $variant, $warehouse, $qty,
            entered: $entered,
            allowNegative: $allowNegative,
            idempotencyKey: $idempotencyKey,
            actorUserId: $actorUserId,
            lot: $lot,
            costing: fn (?StockLot $partLot, string $partQty): array => $this->consumeLayers($variant, $warehouse, $partLot, $partQty),
            requireLot: $requireLot,
            source: $source,
            bin: $bin,
        );
    }

    /**
     * Rückbuchung eines Abgangs: Return-Bewegung in die Charge des Abgangs
     * (gesperrte Charge hält die Menge mit) und eine neue Schicht zum
     * Stückkostenwert des Abgangs. Eine wiederholte Buchung mit demselben
     * Schlüssel legt keine zweite Schicht an.
     */
    public function returnToStock(ArticleVariant $variant, Warehouse $warehouse, string $qty, string $unitCost, string $currency = 'EUR', ?int $actorUserId = null, ?Model $source = null, ?StockLot $lot = null, ?string $idempotencyKey = null): StockMovement {
        $qty = DecimalQty::positive($qty);
        $unitCost = DecimalQty::positive($unitCost);

        return DB::transaction(function () use ($variant, $warehouse, $qty, $unitCost, $currency, $actorUserId, $source, $lot, $idempotencyKey): StockMovement {
            $this->ledger->availableForUpdate($variant, $warehouse);
            $posting = new StockPosting(
                $variant, $warehouse, StockState::Physical, $qty, StockMovementType::Return, OwnershipType::Own,
                idempotencyKey: $idempotencyKey, actorUserId: $actorUserId, source: $source,
                costUnit: $unitCost, costTotal: NumberHelper::multiplyPrecise($qty, $unitCost, self::SCALE, RoundingMode::HalfUp), currency: $currency,
                stockLotId: $lot?->id,
            );
            // Vor der Charge: ist sie inzwischen gesperrt, hielte eine Wiederholung die Menge ein zweites Mal zurück.
            $earlier = $this->ledger->posted($posting);
            if ($earlier instanceof StockMovement) {
                return $earlier;
            }

            // LotService hängt selbst an FEFO — erst hier auflösen, sonst kreist der Container.
            return app(LotService::class)->holdArrival($lot, function () use ($variant, $warehouse, $qty, $unitCost, $currency, $posting, $lot): StockMovement {
                $this->assertBookCurrency($variant, $warehouse, $currency);
                $layerQty = $this->afterShortfall($variant, $warehouse, $qty);
                $movement = $this->ledger->post($posting->withValuationDifference($this->settledDifference($variant, $warehouse, [['qty' => $qty, 'unit_cost' => $unitCost]])));
                if ($movement->wasRecentlyCreated) {
                    StockValuationLayer::query()->create([
                        'organization_id' => $variant->organization_id,
                        'article_variant_id' => $variant->id,
                        'warehouse_id' => $warehouse->id,
                        'stock_lot_id' => $lot?->id,
                        'qty_remaining' => $layerQty,
                        'unit_cost' => $unitCost,
                        'currency' => $currency,
                        'source_movement_id' => $movement->id,
                        'acquired_at' => Carbon::now(),
                        'best_before' => $lot?->best_before,
                    ]);
                }

                return $movement;
            });
        }, DeadlockRetry::ATTEMPTS);
    }

    /**
     * Umlagerung (MVP-1726): der Abgang verbraucht die Schichten des Quelllagers nach Verfahren, das Ziellager erhält
     * je verbrauchter Schicht eine Schicht mit deren Stückwert, Zugangsdatum und MHD — die Reihenfolge bleibt.
     */
    public function transfer(ArticleVariant $variant, Warehouse $from, Warehouse $to, string $qty, ?int $actorUserId = null, ?StockLot $lot = null, ?EnteredQuantity $entered = null, ?string $idempotencyKey = null): StockIssue {
        return DB::transaction(function () use ($variant, $from, $to, $qty, $actorUserId, $lot, $entered, $idempotencyKey): StockIssue {
            // Feste Folge statt Quelle vor Ziel: gegenläufige Umlagerungen warten aufeinander, statt sich zu verklemmen (MVP-1738).
            foreach ($this->ledger->lockStock($variant, $from, $to) as $warehouse) {
                $this->bookQuery($variant, $warehouse)->lockForUpdate()->get(['id']);
            }

            $slices = [];
            $leaving = $this->ledger->issue(
                $variant, $from, $qty,
                idempotencyKey: $idempotencyKey,
                actorUserId: $actorUserId,
                lot: $lot,
                costing: function (?StockLot $partLot, string $partQty) use ($variant, $from, &$slices): array {
                    $taken = $this->takeLayers($variant, $from, $partLot, $partQty);
                    $slices[] = $taken;

                    return self::costOf($taken, $partQty);
                },
                entered: $entered,
                type: StockMovementType::TransferOut,
            );

            foreach ($leaving->movements as $index => $out) {
                $shortfall = $this->shortfall($variant, $to);
                $arrival = $this->ledger->transferIn($variant, $out, $to, $entered, $this->settledDifference($variant, $to, array_map(
                    static fn (array $slice): array => ['qty' => $slice['qty'], 'unit_cost' => bcadd($slice['unit_cost'], '0', self::SCALE)],
                    $slices[$index] ?? [],
                )));
                if (! $arrival->wasRecentlyCreated) {
                    continue;
                }
                $partLot = $out->lot;
                foreach ($slices[$index] ?? [] as $slice) {
                    $this->assertBookCurrency($variant, $to, $slice['currency']);
                    // Die Unterdeckung des Ziellagers zehrt die ältesten Scheiben zuerst auf.
                    $settled = NumberHelper::minPrecise($slice['qty'], $shortfall, self::SCALE);
                    $shortfall = bcsub($shortfall, $settled, self::SCALE);
                    StockValuationLayer::query()->create([
                        'organization_id' => $variant->organization_id,
                        'article_variant_id' => $variant->id,
                        'warehouse_id' => $to->id,
                        'stock_lot_id' => $partLot?->id,
                        'qty_remaining' => bcsub($slice['qty'], $settled, self::SCALE),
                        'unit_cost' => $slice['unit_cost'],
                        'currency' => $slice['currency'],
                        'source_movement_id' => $arrival->id,
                        'acquired_at' => $slice['acquired_at'] ?? Carbon::now(),
                        'best_before' => $partLot !== null ? $partLot->best_before : $slice['best_before'],
                    ]);
                }
            }

            return $leaving;
        }, DeadlockRetry::ATTEMPTS);
    }

    /**
     * Mehrbestand legt eine Schicht zum Stückwert an wie ein Eingang, Minderbestand verbraucht Schichten nach Verfahren
     * (zuerst die der Charge der Buchung) — MVP-1727.
     */
    public function correct(StockPosting $posting, ?Money $unitCost = null): StockMovement {
        $posting->assertValuedStock();

        return DB::transaction(function () use ($posting, $unitCost): StockMovement {
            $variant = $posting->variant;
            $warehouse = $posting->warehouse;
            // Bestand vor Schichten wie bei der Entnahme (MVP-1738).
            $this->ledger->availableForUpdate($variant, $warehouse);
            $earlier = $this->ledger->posted($posting);
            if ($earlier instanceof StockMovement) {
                return $earlier;
            }
            $lot = $posting->stockLotId !== null ? StockLot::query()->find($posting->stockLotId) : null;
            $qty = DecimalQty::positive($posting->signedQty);
            if (! NumberHelper::isPositivePrecise($posting->signedQty, self::SCALE)) {
                $cost = self::costOf($this->takeLayers($variant, $warehouse, $lot, $qty), $qty);

                return $this->ledger->post($posting->withCost($cost['unit'], $cost['total'], $cost['currency']));
            }

            $unit = $unitCost?->withScale(self::SCALE)->getAmount() ?? '0';
            $currency = $unitCost?->getCurrency()->value ?? ($this->averageCost($variant, $warehouse)?->getCurrency()->value ?? 'EUR');
            $this->assertBookCurrency($variant, $warehouse, $currency);
            $layerQty = $this->afterShortfall($variant, $warehouse, $qty);
            $movement = $this->ledger->post($posting
                ->withCost($unit, NumberHelper::multiplyPrecise($qty, $unit, self::SCALE, RoundingMode::HalfUp), $currency)
                ->withValuationDifference($this->settledDifference($variant, $warehouse, [['qty' => $qty, 'unit_cost' => bcadd($unit, '0', self::SCALE)]])));
            StockValuationLayer::query()->create([
                'organization_id' => $variant->organization_id,
                'article_variant_id' => $variant->id,
                'warehouse_id' => $warehouse->id,
                'stock_lot_id' => $lot?->id,
                'qty_remaining' => $layerQty,
                'unit_cost' => $unit,
                'currency' => $currency,
                'source_movement_id' => $movement->id,
                'acquired_at' => Carbon::now(),
                'best_before' => $lot?->best_before,
            ]);

            return $movement;
        }, DeadlockRetry::ATTEMPTS);
    }

    /** Die fehlende Menge wird eine Schicht ohne Bewegung, eine Sekunde vor der ältesten Schicht (MVP-1736). */
    public function raiseBook(ArticleVariant $variant, Warehouse $warehouse, string $physicalQty, Money $unitCost): string {
        return DB::transaction(function () use ($variant, $warehouse, $physicalQty, $unitCost): string {
            $layers = $this->bookQuery($variant, $warehouse)->lockForUpdate()->get(['id', 'qty_remaining', 'acquired_at']);
            $booked = Decimal::sum($layers->map(static fn (StockValuationLayer $layer): Decimal => Decimal::of((string) $layer->qty_remaining, self::SCALE))->all(), self::SCALE);
            $missing = Decimal::of($physicalQty, self::SCALE)->minus($booked);
            if (! $missing->isPositive()) {
                return bcadd('0', '0', self::SCALE);
            }

            // Die Lücke stammt aus früheren unbewerteten Zugängen — sie geht als älteste Ware zuerst ab.
            $oldest = $layers->pluck('acquired_at')->filter()->min();
            StockValuationLayer::query()->create([
                'organization_id' => $variant->organization_id,
                'article_variant_id' => $variant->id,
                'warehouse_id' => $warehouse->id,
                'qty_remaining' => $missing->getValue(),
                'unit_cost' => $unitCost->withScale(self::SCALE)->getAmount(),
                'currency' => $unitCost->getCurrency(),
                'acquired_at' => $oldest instanceof CarbonInterface ? $oldest->copy()->subSecond() : Carbon::now(),
            ]);

            return $missing->getValue();
        });
    }

    /**
     * Überzählige Schichtreste gehen ab, als hätte der fehlende Abgang sie verbraucht (MVP-1876). Die Charge der
     * fehlenden Menge kommt aus dem Vergleich von Schichtrest und Chargensaldo (MVP-1891): steht keine Charge unter
     * ihrem Saldo, gehört der Überhang je Charge genau ihr. Sonst bleibt die Verfahrensfolge über alle Schichten.
     */
    public function lowerBook(ArticleVariant $variant, Warehouse $warehouse, string $physicalQty, bool $apply = true): array {
        return DB::transaction(function () use ($variant, $warehouse, $physicalQty, $apply): array {
            $layers = $this->layerQuery($variant, $warehouse)->when($apply, static fn (Builder $query) => $query->lockForUpdate())->get();
            $booked = Decimal::sum($layers->map(static fn (StockValuationLayer $layer): Decimal => Decimal::of((string) $layer->qty_remaining, self::SCALE))->all(), self::SCALE)->getValue();
            // Im Negativbestand steht das Buch auf null, nicht darunter (MVP-1867).
            $excess = bcsub($booked, NumberHelper::maxPrecise(bcadd($physicalQty, '0', self::SCALE), '0.0000', self::SCALE), self::SCALE);
            if (! NumberHelper::isPositivePrecise($excess, self::SCALE)) {
                return ['qty' => '0.0000', 'value' => '0.0000', 'lots' => null];
            }

            $byLot = $this->excessByLot($variant, $warehouse, $layers);
            $value = '0.0000';
            /** @var array<string, numeric-string> $lots Chargennummer ('' = ohne Charge) → gesenkte Menge */
            $lots = [];
            foreach ($byLot ?? [0 => ['qty' => $excess, 'lot_no' => '']] as $lotKey => $share) {
                $remaining = $share['qty'];
                foreach ($layers as $layer) {
                    if (bccomp($remaining, '0', self::SCALE) <= 0) {
                        break;
                    }
                    if ($byLot !== null && (int) ($layer->stock_lot_id ?? 0) !== $lotKey) {
                        continue;
                    }
                    $take = NumberHelper::minPrecise(bcadd((string) $layer->qty_remaining, '0', self::SCALE), $remaining, self::SCALE);
                    $value = bcadd($value, NumberHelper::multiplyPrecise($take, $layer->unit_cost?->getAmount() ?? '0', self::SCALE, RoundingMode::HalfUp), self::SCALE);
                    $layer->qty_remaining = bcsub((string) $layer->qty_remaining, $take, self::SCALE);
                    if ($apply) {
                        $layer->save();
                    }
                    $remaining = bcsub($remaining, $take, self::SCALE);
                }
                if ($byLot !== null) {
                    $lots[$share['lot_no']] = $share['qty'];
                }
            }
            // Ohne jede Charge an Schichten und Bestand gibt es nichts herzuleiten.
            $lotsInvolved = $layers->contains(static fn (StockValuationLayer $layer): bool => $layer->stock_lot_id !== null) || $this->lotStock->balances($variant, $warehouse, ownership: OwnershipType::Own) !== [];

            return ['qty' => $excess, 'value' => $value, 'lots' => $lotsInvolved ? ($byLot !== null ? $lots : []) : null];
        });
    }

    /**
     * Überhang der Schichten je Charge (0 = ohne Charge) gegen den physischen Eigenbestand der Charge — nur wenn er
     * eindeutig ist: keine Charge hat weniger Schichtrest als Bestand und kein Chargensaldo ist negativ. Sonst null.
     *
     * @param  \Illuminate\Database\Eloquent\Collection<int, StockValuationLayer>  $layers  offene Schichten
     * @return array<int, array{qty: numeric-string, lot_no: string}>|null
     */
    private function excessByLot(ArticleVariant $variant, Warehouse $warehouse, \Illuminate\Database\Eloquent\Collection $layers): ?array {
        $zero = Decimal::zero(self::SCALE);
        /** @var array<int, Decimal> $stock */
        $stock = [0 => Decimal::of($this->ledger->balance($variant, $warehouse, StockState::Physical, OwnershipType::Own), self::SCALE)];
        $lotNos = [0 => ''];
        foreach ($this->lotStock->balances($variant, $warehouse, ownership: OwnershipType::Own) as $lots) {
            foreach ($lots as $lotId => [$lot, $balance]) {
                $stock[$lotId] = ($stock[$lotId] ?? $zero)->plus($balance);
                $stock[0] = $stock[0]->minus($balance);
                $lotNos[$lotId] = (string) $lot->lot_no;
            }
        }
        /** @var array<int, Decimal> $booked */
        $booked = [];
        foreach ($layers as $layer) {
            $lotId = (int) ($layer->stock_lot_id ?? 0);
            $booked[$lotId] = ($booked[$lotId] ?? $zero)->plus(Decimal::of((string) $layer->qty_remaining, self::SCALE));
            $lotNos[$lotId] ??= (string) (StockLot::query()->whereKey($lotId)->value('lot_no') ?? '#' . $lotId);
        }

        $excess = [];
        foreach (array_unique([...array_keys($stock), ...array_keys($booked)]) as $lotId) {
            $onHand = $stock[$lotId] ?? $zero;
            $over = ($booked[$lotId] ?? $zero)->minus($onHand);
            if ($onHand->isNegative() || $over->isNegative()) {
                return null;
            }
            if ($over->isPositive()) {
                $excess[$lotId] = ['qty' => $over->getValue(), 'lot_no' => $lotNos[$lotId]];
            }
        }
        ksort($excess);

        return $excess;
    }

    /**
     * Unterdeckung des Eigenbestands (Abgänge ohne deckende Schicht); der Bestand muss gesperrt sein. Sperrend gelesen:
     * ein Lesestand von vor der Sperre kennte den Zugang nicht, der die Unterdeckung inzwischen ausgeglichen hat.
     *
     * @return numeric-string
     */
    private function shortfall(ArticleVariant $variant, Warehouse $warehouse): string {
        $own = $this->ledger->balance($variant, $warehouse, StockState::Physical, OwnershipType::Own, forUpdate: true);

        return bccomp($own, '0', self::SCALE) < 0 ? DecimalQty::positive($own) : '0.0000';
    }

    /**
     * Menge eines Zugangs, die nach Ausgleich der Unterdeckung als Schicht bleibt — vor der Zugangsbewegung zu lesen.
     *
     * @param  numeric-string  $qty
     * @return numeric-string
     */
    private function afterShortfall(ArticleVariant $variant, Warehouse $warehouse, string $qty): string {
        return NumberHelper::maxPrecise(bcsub($qty, $this->shortfall($variant, $warehouse), self::SCALE), '0.0000', self::SCALE);
    }

    /**
     * Bewertungsdifferenz eines Zugangs auf die Unterdeckung (MVP-1875) — vor der Zugangsbewegung zu lesen.
     *
     * @param  list<array{qty: numeric-string, unit_cost: numeric-string}>  $arrivals
     * @return numeric-string|null
     */
    private function settledDifference(ArticleVariant $variant, Warehouse $warehouse, array $arrivals): ?string {
        return $this->settlement->difference($variant, $warehouse, $this->shortfall($variant, $warehouse), $arrivals);
    }

    public function bookCurrency(ArticleVariant $variant, Warehouse $warehouse): ?CurrencyCode {
        $open = $this->layerQuery($variant, $warehouse)->first();

        return $open instanceof StockValuationLayer ? $open->currency : null;
    }

    /** Offene Schichten führen eine Währung; ein Zugang in anderer Währung mischte das Buch (MVP-1869). */
    private function assertBookCurrency(ArticleVariant $variant, Warehouse $warehouse, string $currency): void {
        $open = $this->layerQuery($variant, $warehouse)->where('currency', '!=', strtoupper($currency))->first();
        if ($open instanceof StockValuationLayer) {
            throw new RuntimeException((string) __('inventory.error.book_currency', ['book' => $open->currency->value, 'currency' => strtoupper($currency)]));
        }
    }

    /**
     * Wert durch Menge, kaufmännisch gerundet; ohne positive Menge 0.
     *
     * @param  numeric-string  $value
     * @param  numeric-string  $qty
     * @return numeric-string
     */
    private static function quotient(string $value, string $qty): string {
        return bccomp($qty, '0', self::SCALE) > 0 ? NumberHelper::dividePrecise($value, $qty, self::SCALE, RoundingMode::HalfUp) : '0';
    }

    /**
     * Alle Schichten der Variante im Lager, auch verbrauchte — gesperrt hält das auch neue Schichten des Lagers an.
     *
     * @return Builder<StockValuationLayer>
     */
    private function bookQuery(ArticleVariant $variant, Warehouse $warehouse): Builder {
        // Ohne Organisation: ihr Index als Bedingung sperrte fremde Schichten mit (MVP-1944).
        return StockValuationLayer::query()->withoutGlobalScopes()
            ->where('article_variant_id', $variant->id)
            ->where('warehouse_id', $warehouse->id)
            ->orderBy('id');
    }

    /**
     * Verbraucht Schichten für einen Teil des Abgangs und liefert dessen Kosten.
     *
     * @param  numeric-string  $qty
     * @return array{unit: numeric-string, total: numeric-string, currency: string}
     */
    private function consumeLayers(ArticleVariant $variant, Warehouse $warehouse, ?StockLot $lot, string $qty): array {
        return self::costOf($this->takeLayers($variant, $warehouse, $lot, $qty), $qty);
    }

    /**
     * Entnimmt einen Teil des Abgangs aus den Schichten — zuerst die seiner Charge, der Teil ohne Charge die
     * chargenlosen, danach die übrigen in Verfahrensfolge — und liefert die entnommenen Scheiben.
     *
     * @param  numeric-string  $qty
     * @return list<array{qty: numeric-string, unit_cost: numeric-string, currency: string, acquired_at: \Carbon\CarbonInterface|null, best_before: \Carbon\CarbonInterface|null}>
     */
    private function takeLayers(ArticleVariant $variant, Warehouse $warehouse, ?StockLot $lot, string $qty): array {
        $remaining = $qty;
        $lastCost = '0';
        $lastCurrency = 'EUR';
        $slices = [];

        $layers = $this->layerQuery($variant, $warehouse)->lockForUpdate()->get();
        $ofThisLot = fn (StockValuationLayer $layer): bool => $lot === null ? $layer->stock_lot_id === null : (int) $layer->stock_lot_id === $lot->id;

        foreach ($layers->filter($ofThisLot)->concat($layers->reject($ofThisLot)) as $layer) {
            if (bccomp($remaining, '0', self::SCALE) <= 0) {
                break;
            }
            $lastCost = $layer->unit_cost?->getAmount() ?? '0';
            $lastCurrency = $layer->currency->value;
            $take = bccomp($layer->qty_remaining, $remaining, self::SCALE) <= 0 ? $layer->qty_remaining : $remaining;
            $slices[] = ['qty' => bcadd($take, '0', self::SCALE), 'unit_cost' => $lastCost, 'currency' => $lastCurrency, 'acquired_at' => $layer->acquired_at, 'best_before' => $layer->best_before];
            $layer->qty_remaining = bcsub($layer->qty_remaining, $take, self::SCALE);
            $layer->save();
            $remaining = bcsub($remaining, $take, self::SCALE);
        }

        // Restmenge ohne deckende Schicht (Negativbestand) zum zuletzt bekannten Einzelpreis bewerten;
        // ohne durchlaufene Schicht den Preis der jüngsten historischen Schicht (sonst 0-Bewertung, Verzerrung).
        if (bccomp($remaining, '0', self::SCALE) > 0) {
            if (bccomp($lastCost, '0', self::SCALE) === 0) {
                $historic = StockValuationLayer::query()
                    ->where('article_variant_id', $variant->id)
                    ->where('warehouse_id', $warehouse->id)
                    ->orderByDesc('acquired_at')
                    ->orderByDesc('id')
                    ->first();
                if ($historic instanceof StockValuationLayer) {
                    $lastCost = $historic->unit_cost?->getAmount() ?? '0';
                    $lastCurrency = $historic->currency->value;
                }
            }
            $slices[] = ['qty' => bcadd($remaining, '0', self::SCALE), 'unit_cost' => $lastCost, 'currency' => $lastCurrency, 'acquired_at' => null, 'best_before' => $lot?->best_before];
        }

        return $slices;
    }

    /**
     * Kosten eines Abgangsteils aus seinen Scheiben.
     *
     * @param  list<array{qty: numeric-string, unit_cost: numeric-string, currency: string, acquired_at: \Carbon\CarbonInterface|null, best_before: \Carbon\CarbonInterface|null}>  $slices
     * @param  numeric-string  $qty
     * @return array{unit: numeric-string, total: numeric-string, currency: string}
     */
    private static function costOf(array $slices, string $qty): array {
        $total = '0';
        foreach ($slices as $slice) {
            $total = bcadd($total, NumberHelper::multiplyPrecise($slice['qty'], $slice['unit_cost'], self::SCALE, RoundingMode::HalfUp), self::SCALE);
        }

        return ['unit' => self::quotient($total, $qty), 'total' => $total, 'currency' => $slices[0]['currency'] ?? 'EUR'];
    }

    /** Wert der Restschichten durch ihre Menge, ohne Rest die jüngste Schicht; nur Schichten in der Währung der jüngsten. */
    public function averageCost(ArticleVariant $variant, Warehouse $warehouse): ?Money {
        $layers = StockValuationLayer::query()
            ->where('article_variant_id', $variant->id)
            ->where('warehouse_id', $warehouse->id)
            ->orderByDesc('acquired_at')
            ->orderByDesc('id')
            ->get(['id', 'qty_remaining', 'unit_cost', 'currency']);
        $latest = $layers->first();
        if (! $latest instanceof StockValuationLayer) {
            return null;
        }

        $currency = $latest->currency;
        $open = $layers->filter(static fn (StockValuationLayer $layer): bool => $layer->currency === $currency
            && NumberHelper::isPositivePrecise(NumberHelper::normalizeDecimalString((string) $layer->qty_remaining), self::SCALE));
        if ($open->isEmpty()) {
            return $latest->unit_cost ?? Money::zero($currency, self::SCALE);
        }

        $qty = Decimal::sum($open->map(static fn (StockValuationLayer $layer): Decimal => Decimal::of((string) $layer->qty_remaining, self::SCALE))->all(), self::SCALE);
        $value = Money::sum($open->map(static fn (StockValuationLayer $layer): Money => ($layer->unit_cost ?? Money::zero($currency, self::SCALE))->times((string) $layer->qty_remaining))->all(), $currency, self::SCALE);

        return $value->dividedBy($qty->getValue());
    }

    /** Ist-Stückkosten = Kosten der nächsten zu entnehmenden Schicht (FIFO/FEFO). @return numeric-string */
    public function unitCost(ArticleVariant $variant, Warehouse $warehouse): string {
        $layer = $this->layerQuery($variant, $warehouse)->first();

        return $layer instanceof StockValuationLayer ? bcadd($layer->unit_cost?->getAmount() ?? '0', '0', self::SCALE) : '0';
    }

    public function onHand(ArticleVariant $variant, Warehouse $warehouse): string {
        $sum = StockValuationLayer::query()
            ->where('article_variant_id', $variant->id)
            ->where('warehouse_id', $warehouse->id)
            ->sum('qty_remaining');

        return bcadd(is_float($sum) && ! is_finite($sum) ? '0' : (string) $sum, '0', self::SCALE);
    }

    /**
     * Schichtbewertung aller Varianten eines Lagers in einer Query: Wert = Restmenge × Stückkosten
     * je Schicht, Durchschnitt = Wert / Restmenge.
     *
     * @return array<int, array{avg: numeric-string, value: numeric-string, currency: CurrencyCode}>
     */
    public function summariesForWarehouse(Warehouse $warehouse): array {
        $sums = [];
        foreach (StockValuationLayer::query()->where('warehouse_id', $warehouse->id)->where('qty_remaining', '>', 0)->get(['article_variant_id', 'qty_remaining', 'unit_cost', 'currency']) as $layer) {
            $variantId = (int) $layer->article_variant_id;
            $sums[$variantId] ??= ['qty' => '0', 'value' => '0', 'currency' => $layer->currency];
            $sums[$variantId]['qty'] = bcadd($sums[$variantId]['qty'], $layer->qty_remaining, self::SCALE);
            $sums[$variantId]['value'] = bcadd($sums[$variantId]['value'], NumberHelper::multiplyPrecise($layer->qty_remaining, $layer->unit_cost?->getAmount() ?? '0', self::SCALE, RoundingMode::HalfUp), self::SCALE);
        }

        return array_map(static fn (array $sum): array => [
            'avg' => self::quotient($sum['value'], $sum['qty']),
            'value' => $sum['value'],
            'currency' => $sum['currency'],
        ], $sums);
    }

    /**
     * Schicht-Reihenfolge für die Entnahme (FIFO: ältester Zugang zuerst).
     * Unterklassen (FEFO) überschreiben die Sortierung.
     *
     * @return Builder<StockValuationLayer>
     */
    protected function layerQuery(ArticleVariant $variant, Warehouse $warehouse): Builder {
        return StockValuationLayer::query()
            ->where('article_variant_id', $variant->id)
            ->where('warehouse_id', $warehouse->id)
            ->where('qty_remaining', '>', 0)
            ->orderBy('acquired_at')
            ->orderBy('id');
    }
}
