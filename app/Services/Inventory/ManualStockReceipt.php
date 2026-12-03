<?php
/*
 * Created on   : Fri Nov 13 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ManualStockReceipt.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Contracts\Inventory\InventoryValuationStrategy;
use App\Enums\Inventory\OwnershipType;
use App\Models\Article\ArticleVariant;
use App\Models\Inventory\{StockMovement, Warehouse, WarehouseBin};
use App\Models\Platform\Organization;
use App\Support\Tz;
use CommonToolkit\Enums\CurrencyCode;
use CommonToolkit\ValueObjects\{Decimal, Money};

/**
 * Manueller Eingang im Lager und per Scan (Feature 048, MVP-1709): Eigenbestand
 * wird über die Bewertungsstrategie der Variante gebucht wie der Wareneingang
 * der Bestellung (FIFO/FEFO legt eine Schicht an, der Durchschnitt rechnet
 * neu). Fremdbestand bleibt unbewertet wie bei der Entnahme (MVP-1692).
 * Der Einstand geht in der Währung des Buchs ein ({@see ReceiptCosting}); ein
 * Einkaufspreis in anderer Währung wird zum Kurs des Buchungstags umgerechnet
 * (MVP-1874); ein erfasster Preis darf seine Währung und seinen Kurs nennen
 * (MVP-1887).
 */
final class ManualStockReceipt {
    private const int SCALE = 4;

    public function __construct(
        private readonly InventoryLedger $ledger,
        private readonly InventoryValuationManager $valuation,
        private readonly ReceiptCosting $costing,
    ) {}

    /**
     * @param string|null $unitCost Einstandspreis je erfasster Einheit, deutsche oder englische Schreibweise; leer = Einkaufspreis, sonst Durchschnitt
     * @param string|null $ownerRef Eigentümer von Fremdbestand ({@see StockOwner}); Eigenbestand hat keinen
     * @param CurrencyCode|null $costCurrency Währung des erfassten Preises (MVP-1887); ohne Angabe die des Buchs
     * @param Decimal|null $rate am Beleg genannter Kurs, Einheiten der Belegwährung je Einheit der Buchwährung; gilt vor dem Monatskurs
     */
    public function book(ArticleVariant $variant, Warehouse $warehouse, EnteredQuantity $entered, OwnershipType $ownership = OwnershipType::Own, ?string $unitCost = null, ?WarehouseBin $bin = null, ?int $actorUserId = null, ?string $ownerRef = null, ?CurrencyCode $costCurrency = null, ?Decimal $rate = null): StockMovement {
        $organization = $warehouse->organization;
        if ($ownership !== OwnershipType::Own || ! $organization instanceof Organization) {
            return $this->ledger->receipt($variant, $warehouse, $entered->base, $ownership, actorUserId: $actorUserId, bin: $bin, entered: $entered, ownerRef: $ownerRef);
        }

        $strategy = $this->valuation->forVariant($variant, $organization);
        $currency = $this->costing->bookCurrency($strategy, $variant, $warehouse, $organization);
        $conversion = null;
        $costCurrency ??= $currency;
        $entry = Money::ofNullable($unitCost, $costCurrency, self::SCALE);
        if ($entry !== null) {
            $cost = Money::of($entered->unitCostInBase($entry->getAmount()), $costCurrency, self::SCALE);
            if ($costCurrency !== $currency) {
                [$cost, $conversion] = $this->costing->inBookCurrency($strategy, $variant, $warehouse, $organization, $cost, rate: $rate);
            }
        } else {
            $purchase = $variant->effectivePurchasePrice();
            // Ein Einkaufspreis in fremder Währung braucht den Kurs — sonst ginge er still als Durchschnitt oder 1:1 ein.
            // Der Belegkurs gilt nur für die Währung, für die er genannt wurde.
            [$cost, $conversion] = $purchase instanceof Money
                ? $this->costing->inBookCurrency($strategy, $variant, $warehouse, $organization, $purchase, rate: $purchase->getCurrency() === $costCurrency ? $rate : null)
                : [$this->averageIn($strategy, $variant, $warehouse, $currency) ?? Money::zero($currency, self::SCALE), null];
        }

        return $strategy->receipt($variant, $warehouse, $entered->base, $cost->getAmount(), $cost->getCurrency()->value, $actorUserId, entered: $entered, bin: $bin, conversion: $conversion);
    }

    /**
     * Geschätzter Einstandspreis je Basiseinheit (MVP-1727), in der Währung des Buchs: Einkaufspreis der Variante
     * (sonst des Artikels; in fremder Währung nur mit Kurs), sonst Durchschnitt des Lagers, ohne jeden Bewertungsstand
     * 0. So gehen der Mehrbestand einer Inventur und der Nachtrag ins Buch ein — sie scheitern nicht am Kurs.
     */
    public function defaultUnitCost(InventoryValuationStrategy $strategy, ArticleVariant $variant, Warehouse $warehouse, Organization $organization): Money {
        $currency = $this->costing->bookCurrency($strategy, $variant, $warehouse, $organization);
        $purchase = $variant->effectivePurchasePrice();
        $converted = $purchase instanceof Money ? $this->costing->convert($organization, $purchase, $currency, Tz::today($organization)) : null;

        return $converted[0] ?? $this->averageIn($strategy, $variant, $warehouse, $currency) ?? Money::zero($currency, self::SCALE);
    }

    /** Durchschnitt des Lagers, wenn er in der Währung des Buchs steht. */
    private function averageIn(InventoryValuationStrategy $strategy, ArticleVariant $variant, Warehouse $warehouse, CurrencyCode $currency): ?Money {
        $average = $strategy->averageCost($variant, $warehouse);

        return $average instanceof Money && $average->getCurrency() === $currency ? $average : null;
    }
}
