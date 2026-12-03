<?php
/*
 * Created on   : Thu Dec 03 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : CurrentMethodStrategy.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Contracts\Inventory\InventoryValuationStrategy;
use App\Enums\Inventory\{StockMovementType, ValuationMethod};
use App\Models\Article\ArticleVariant;
use App\Models\Inventory\{StockLot, StockMovement, StockSerial, Warehouse, WarehouseBin};
use App\Support\Database\DeadlockRetry;
use Closure;
use CommonToolkit\Enums\CurrencyCode;
use CommonToolkit\ValueObjects\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Bewertung einer Variante nach dem Verfahren, das beim Buchen gilt (MVP-1945). Wer bucht, wählt das Verfahren vor der
 * Bestandssperre; wartet er dort auf einen Verfahrenswechsel, schriebe er sonst das stillgelegte Buch fort. Lesende
 * Aufrufe ohne Sperre bleiben beim gewählten Verfahren.
 */
final class CurrentMethodStrategy implements InventoryValuationStrategy {
    public function __construct(
        private readonly InventoryValuationManager $manager,
        private readonly ValuationMethodResolver $resolver,
        private readonly InventoryLedger $ledger,
        private readonly InventoryValuationStrategy $chosen,
    ) {}

    public function method(): ValuationMethod {
        return $this->chosen->method();
    }

    public function receipt(ArticleVariant $variant, Warehouse $warehouse, string $qty, string $unitCost, string $currency = 'EUR', ?int $actorUserId = null, ?Model $source = null, ?EnteredQuantity $entered = null, ?WarehouseBin $bin = null, StockMovementType $type = StockMovementType::Receipt, ?StockLot $lot = null, ?ReceiptConversion $conversion = null, ?StockSerial $serial = null): StockMovement {
        return $this->book($variant, [$warehouse], static fn (InventoryValuationStrategy $strategy): StockMovement => $strategy->receipt($variant, $warehouse, $qty, $unitCost, $currency, $actorUserId, $source, $entered, $bin, $type, $lot, $conversion, $serial));
    }

    public function issue(ArticleVariant $variant, Warehouse $warehouse, string $qty, bool $allowNegative = false, ?int $actorUserId = null, ?StockLot $lot = null, bool $requireLot = false, ?EnteredQuantity $entered = null, ?string $idempotencyKey = null, ?Model $source = null, ?WarehouseBin $bin = null): StockIssue {
        return $this->book($variant, [$warehouse], static fn (InventoryValuationStrategy $strategy): StockIssue => $strategy->issue($variant, $warehouse, $qty, $allowNegative, $actorUserId, $lot, $requireLot, $entered, $idempotencyKey, $source, $bin));
    }

    public function returnToStock(ArticleVariant $variant, Warehouse $warehouse, string $qty, string $unitCost, string $currency = 'EUR', ?int $actorUserId = null, ?Model $source = null, ?StockLot $lot = null, ?string $idempotencyKey = null): StockMovement {
        return $this->book($variant, [$warehouse], static fn (InventoryValuationStrategy $strategy): StockMovement => $strategy->returnToStock($variant, $warehouse, $qty, $unitCost, $currency, $actorUserId, $source, $lot, $idempotencyKey));
    }

    public function transfer(ArticleVariant $variant, Warehouse $from, Warehouse $to, string $qty, ?int $actorUserId = null, ?StockLot $lot = null, ?EnteredQuantity $entered = null, ?string $idempotencyKey = null): StockIssue {
        return $this->book($variant, [$from, $to], static fn (InventoryValuationStrategy $strategy): StockIssue => $strategy->transfer($variant, $from, $to, $qty, $actorUserId, $lot, $entered, $idempotencyKey));
    }

    public function correct(StockPosting $posting, ?Money $unitCost = null): StockMovement {
        return $this->book($posting->variant, [$posting->warehouse], static fn (InventoryValuationStrategy $strategy): StockMovement => $strategy->correct($posting, $unitCost));
    }

    /** Den Bestand sperrt der Aufrufer vorher, deshalb gilt hier schon das heutige Verfahren. */
    public function raiseBook(ArticleVariant $variant, Warehouse $warehouse, string $physicalQty, Money $unitCost): string {
        return $this->current($variant)->raiseBook($variant, $warehouse, $physicalQty, $unitCost);
    }

    public function lowerBook(ArticleVariant $variant, Warehouse $warehouse, string $physicalQty, bool $apply = true): array {
        return ($apply ? $this->current($variant) : $this->chosen)->lowerBook($variant, $warehouse, $physicalQty, $apply);
    }

    public function bookCurrency(ArticleVariant $variant, Warehouse $warehouse): ?CurrencyCode {
        return $this->chosen->bookCurrency($variant, $warehouse);
    }

    public function averageCost(ArticleVariant $variant, Warehouse $warehouse): ?Money {
        return $this->chosen->averageCost($variant, $warehouse);
    }

    public function onHand(ArticleVariant $variant, Warehouse $warehouse): string {
        return $this->chosen->onHand($variant, $warehouse);
    }

    public function unitCost(ArticleVariant $variant, Warehouse $warehouse): string {
        return $this->chosen->unitCost($variant, $warehouse);
    }

    public function summariesForWarehouse(Warehouse $warehouse): array {
        return $this->chosen->summariesForWarehouse($warehouse);
    }

    /**
     * @template TResult
     *
     * @param list<Warehouse> $warehouses
     * @param Closure(InventoryValuationStrategy): TResult $book
     * @return TResult
     */
    private function book(ArticleVariant $variant, array $warehouses, Closure $book): mixed {
        return DB::transaction(function () use ($variant, $warehouses, $book): mixed {
            $this->ledger->lockStock($variant, ...$warehouses);

            return $book($this->current($variant));
        }, DeadlockRetry::ATTEMPTS);
    }

    private function current(ArticleVariant $variant): InventoryValuationStrategy {
        return $this->manager->strategy($this->resolver->lockedMethodForVariant($variant));
    }
}
