<?php
/*
 * Created on   : Fri Jun 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : GoodsReceiptService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Procurement;

use App\Enums\Procurement\PurchaseOrderStatus;
use App\Models\Article\ArticleVariant;
use App\Models\Inventory\{StockMovement, Warehouse};
use App\Models\Platform\Organization;
use App\Models\Procurement\{PurchaseOrder, PurchaseOrderLine};
use App\Services\Inventory\Contracts\ExchangeRateSource;
use App\Services\Inventory\{EnteredQuantity, InventoryLedger, InventoryValuationManager, ReceiptCosting};
use App\Support\Database\DeadlockRetry;
use App\Support\{DecimalQty, Tz};
use CommonToolkit\Enums\CurrencyCode;
use CommonToolkit\ValueObjects\{Decimal, Money};
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Wareneingang gegen eine Bestellung (Feature 048, E4). Bucht die gelieferte
 * Menge bewertet in das Bestell-Lager und schreibt `received_qty` der Bestellzeile
 * fort — in der Einheit der Zeile, das Lager führt die Basiseinheit (MVP-1584). Teil- und Überlieferung sind zulässig; der Bestellstatus wird daraus neu
 * abgeleitet (teilweise/vollständig geliefert). Eine Bestellung in Fremdwährung geht zum Kurs des Buchungstags in
 * der Währung des Bewertungsbuchs ein; Einstand in Bestellwährung und Kurs stehen an der Bewegung (MVP-1874). Ein am
 * Eingang genannter Kurs gilt vor dem Monatskurs (MVP-1887).
 */
class GoodsReceiptService {
    public const int SCALE = 4;

    public function __construct(
        private readonly InventoryValuationManager $valuation,
        private readonly InventoryLedger $ledger,
        private readonly \App\Services\Inventory\LotService $lots,
        private readonly \App\Services\Inventory\SerialService $serials,
        private readonly ReceiptCosting $costing,
        private readonly ExchangeRateSource $rates,
    ) {}

    /**
     * Kursfeld am Wareneingang (MVP-1887): Buchwährung und Monatskurs des heutigen Buchungstags je Zeile, deren
     * Währung von der des Bewertungsbuchs abweicht. Zeilen ohne Umrechnung fehlen.
     *
     * @return array<int, array{book: CurrencyCode, rate: Decimal|null}> Zeilen-ID → Buchwährung und Vorgabe (null ohne gepflegten Kurs)
     */
    public function conversions(PurchaseOrder $order): array {
        $organization = Organization::query()->find($order->organization_id);
        $warehouse = $order->warehouse;
        if (! $organization instanceof Organization || ! $warehouse instanceof Warehouse) {
            return [];
        }

        $result = [];
        foreach ($order->lines as $line) {
            $variant = $this->resolveVariant($line);
            if (! $variant instanceof ArticleVariant) {
                continue;
            }
            $book = $this->costing->bookCurrency($this->valuation->forVariant($variant, $organization), $variant, $warehouse, $organization);
            if ($book !== $line->currency) {
                $result[(int) $line->id] = ['book' => $book, 'rate' => $this->rates->rate($organization, $line->currency, $book, Tz::today($organization))];
            }
        }

        return $result;
    }

    /** @param Decimal|null $rate am Eingang genannter Kurs: Einheiten der Bestellwährung je Einheit der Buchwährung */
    public function receive(PurchaseOrderLine $line, string $qty, ?string $unitCost = null, ?int $actorUserId = null, ?string $lotNo = null, ?string $bestBefore = null, ?string $serialNo = null, ?Decimal $rate = null): StockMovement {
        $qty = DecimalQty::positive($qty);
        if (bccomp($qty, '0', self::SCALE) <= 0) {
            throw new RuntimeException('Wareneingangsmenge muss positiv sein.');
        }

        $order = $line->purchaseOrder;
        if (! $order instanceof PurchaseOrder) {
            throw new RuntimeException('Bestellzeile ohne Bestellung.');
        }
        if ($order->status === PurchaseOrderStatus::Draft) {
            throw new RuntimeException('Wareneingang erst nach Bestellung möglich.');
        }
        $warehouse = $order->warehouse;
        $variant = $this->resolveVariant($line);
        if (! $warehouse instanceof Warehouse || ! $variant instanceof ArticleVariant) {
            throw new RuntimeException('Bestellzeile ohne bestandsführende Variante/Lager.');
        }

        // Vollaudit 2026-07 (M19, Ausbaustufe E2): chargen-/serienpflichtige
        // Artikel dürfen nicht still wie gewöhnlicher Bestand gebucht werden —
        // ohne Lot-/Serienangabe wird der Wareneingang blockiert (048-Regel).
        $article = $variant->article;
        if (($article->batch_required ?? false) && trim((string) $lotNo) === '') {
            throw new RuntimeException((string) __('inventory.error.batch_required'));
        }
        // MHD-Pflicht (MVP-1579): das Datum hängt an der Charge, ohne Charge gibt es keins.
        if (($article->shelf_life_required ?? false) && trim((string) $lotNo) === '') {
            throw new RuntimeException((string) __('inventory.error.shelf_life_required'));
        }
        if (($article->serial_required ?? false)) {
            if (trim((string) $serialNo) === '') {
                throw new RuntimeException((string) __('inventory.error.serial_required'));
            }
        }

        // MVP-1584: Menge und Preis stehen in der Einheit der Bestellzeile; gebucht und bewertet wird in
        // Basiseinheit. Eine Zeileneinheit ohne gepflegte Umrechnung (Altbestand, Freitext) gilt als Basiseinheit.
        $lineUnit = trim((string) $line->unit);
        $convertible = $lineUnit !== '' && ($article?->units()->where('code', $lineUnit)->where('active', true)->exists() ?? false);
        $entered = EnteredQuantity::of($variant, $qty, $convertible ? $lineUnit : null);
        $baseQty = $entered->base;
        if (($article->serial_required ?? false) && bccomp($baseQty, '1', self::SCALE) !== 0) {
            throw new RuntimeException((string) __('inventory.error.serial_qty_one'));
        }

        $cost = $entered->unitCostInBase($unitCost ?? $line->unit_price?->getAmount() ?? '0');
        $organization = Organization::query()->find($order->organization_id);

        return DB::transaction(function () use ($line, $order, $variant, $warehouse, $qty, $baseQty, $entered, $cost, $organization, $actorUserId, $lotNo, $bestBefore, $serialNo, $rate): StockMovement {
            // Bestellung vor Zeile: zwei Eingänge verschiedener Zeilen sähen sonst beide nur die eigene als geliefert, und
            // die Bestellung bliebe „teilweise geliefert“ (MVP-1944). Der Status des geladenen Modells kann überholt sein.
            $locked = $order->newQueryWithoutScopes()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();
            $order->setRawAttributes($locked->getAttributes())->syncOriginal();
            // Bestellzeile gesperrt neu laden: paralleler Wareneingang gegen dieselbe
            // Zeile darf das read-modify-write von received_qty nicht überschreiben.
            $line = PurchaseOrderLine::query()->lockForUpdate()->find($line->id) ?? $line;
            if (trim((string) $serialNo) !== '') {
                // Kommt ein Stück vom Lieferanten zurück, gibt es seine Nummer schon (MVP-1903): vor dem Bestand sperren.
                $this->serials->lockKnown($variant, (string) $serialNo);
            }
            // Bestand vor allem, was eine Audit-Zeile schreibt (neue Charge, neue Nummer, Bestellstatus) — MVP-1926.
            $this->ledger->availableForUpdate($variant, $warehouse);
            // Die Nummer steht an der Bewegung (MVP-1927), wenn sie für das eine gebuchte Stück gilt; Sperrlistenprüfung inklusive.
            $serial = trim((string) $serialNo) !== '' ? $this->serials->captureForReceipt($variant, (string) $serialNo, $warehouse, $actorUserId) : null;
            $pieceSerial = bccomp($baseQty, '1', self::SCALE) === 0 ? $serial : null;

            // Fremdwährung zum Kurs des Buchungstags in die Währung des Buchs (MVP-1874); ohne Kurs scheitert der Eingang hier.
            $strategy = $organization instanceof Organization ? $this->valuation->forVariant($variant, $organization) : null;
            $conversion = null;
            $currency = $line->currency;
            if ($strategy !== null) {
                [$bookCost, $conversion] = $this->costing->inBookCurrency($strategy, $variant, $warehouse, $organization, Money::of($cost, $currency, self::SCALE), rate: $rate);
                // Ohne Währungswechsel bleibt der Einstand in voller Auflösung der Einheitenumrechnung.
                $cost = $bookCost->getCurrency() === $currency ? $cost : $bookCost->getAmount();
                $currency = $bookCost->getCurrency();
            }

            if (trim((string) $lotNo) !== '') {
                // Chargen-Eingang (M19) nach dem Verfahren der Variante (MVP-1735): Lot anlegen/finden und bewertet in die
                // Charge buchen — statt anonymem Bestand; die Bestellzeile ist der Beleg wie beim Eingang ohne Charge.
                $lot = $this->lots->register($variant, (string) $lotNo, $bestBefore);
                // Eine schon bekannte Charge bringt ihr Datum mit.
                if (($variant->article->shelf_life_required ?? false) && $lot->best_before === null) {
                    throw new RuntimeException((string) __('inventory.error.shelf_life_required'));
                }
                $movement = $this->lots->receiveIntoLot($variant, $warehouse, $baseQty, $cost, $lot, $currency->value, $actorUserId, $entered, $line, $conversion, $pieceSerial);
            } else {
                $movement = $strategy !== null
                    ? $strategy->receipt($variant, $warehouse, $baseQty, $cost, $currency->value, $actorUserId, $line, $entered, conversion: $conversion, serial: $pieceSerial)
                    : $this->ledger->receipt($variant, $warehouse, $baseQty, actorUserId: $actorUserId, entered: $entered, source: $line, serial: $pieceSerial);
            }

            $line->forceFill(['received_qty' => bcadd($line->received_qty?->getNumericValue() ?? '0', $qty, self::SCALE)])->save();
            $this->recomputeStatus($order);

            return $movement;
        }, DeadlockRetry::ATTEMPTS);
    }

    /**
     * Sperrt Bestellungen, Bestellzeilen und Bestand mehrerer Eingänge vorab, jeweils in fester Folge (MVP-1926): nach dem ersten
     * Eingang hielte die Transaktion schon die Audit-Kette und wartete dann auf den nächsten Bestand.
     *
     * @param list<PurchaseOrderLine> $lines
     */
    public function lockFor(array $lines): void {
        PurchaseOrder::query()->withoutGlobalScopes()->whereKey(array_values(array_unique(array_map(static fn (PurchaseOrderLine $line): int => (int) $line->purchase_order_id, $lines))))->orderBy('id')->lockForUpdate()->pluck('id');
        PurchaseOrderLine::query()->whereKey(array_map(static fn (PurchaseOrderLine $line): int => (int) $line->id, $lines))->orderBy('id')->lockForUpdate()->pluck('id');
        $pots = [];
        foreach ($lines as $line) {
            $warehouse = $line->purchaseOrder?->warehouse;
            $variant = $this->resolveVariant($line);
            if ($warehouse instanceof Warehouse && $variant instanceof ArticleVariant) {
                $pots[] = [$variant, $warehouse];
            }
        }
        $this->ledger->lockPots($pots);
    }

    /** Leitet den Bestellstatus aus den Zeilen ab (teilweise/vollständig geliefert). */
    private function recomputeStatus(PurchaseOrder $order): void {
        if ($order->status->isTerminal()) {
            return;
        }

        // Gesperrt gelesen: der Lesestand der Transaktion kennte den Eingang der anderen Zeile nicht.
        $lines = $order->lines()->lockForUpdate()->get();
        $allReceived = $lines->isNotEmpty() && $lines->every(
            fn (PurchaseOrderLine $l): bool => bccomp($l->received_qty?->getNumericValue() ?? '0', $l->ordered_qty?->getNumericValue() ?? '0', self::SCALE) >= 0
        );
        $anyReceived = $lines->contains(
            fn (PurchaseOrderLine $l): bool => bccomp($l->received_qty?->getNumericValue() ?? '0', '0', self::SCALE) > 0
        );

        $target = match (true) {
            $allReceived => PurchaseOrderStatus::Received,
            $anyReceived => PurchaseOrderStatus::PartiallyReceived,
            default => null,
        };

        if ($target !== null && $target !== $order->status && $order->status->canTransitionTo($target)) {
            $order->forceFill(['status' => $target])->save();
        }
    }

    private function resolveVariant(PurchaseOrderLine $line): ?ArticleVariant {
        if ($line->article_variant_id !== null) {
            return ArticleVariant::query()->find($line->article_variant_id);
        }

        return ArticleVariant::query()
            ->where('article_id', $line->article_id)
            ->orderByDesc('is_default')
            ->orderBy('id')
            ->first();
    }
}
