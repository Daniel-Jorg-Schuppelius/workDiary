<?php
/*
 * Created on   : Tue Jun 16 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ManufacturingInventoryService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Manufacturing;

use App\Enums\Inventory\{ReservationStatus, StockMovementType, StockState};
use App\Enums\Manufacturing\ProcurementStatus;
use App\Models\Article\{Article, ArticleVariant};
use App\Models\Inventory\{StockMovement, StockReservation, Warehouse};
use App\Models\Manufacturing\{ManufacturingOrder, ManufacturingOrderMaterial};
use App\Models\Platform\Organization;
use App\Models\Procurement\ProcurementRequest;
use App\Services\Inventory\{InventoryLedger, InventoryValuationManager, ReservationService, SerialMovements, SerialService, StockPosting};
use App\Support\Database\DeadlockRetry;
use App\Support\DecimalQty;
use CommonToolkit\Enums\{CurrencyCode, RoundingMode};
use CommonToolkit\Helper\Data\NumberHelper;
use CommonToolkit\ValueObjects\Money;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Verbindet Fertigungsaufträge mit dem Lagerkern (Feature 047/048, MVP-071):
 * Materialbedarf gegen den Bestand reservieren, Ist-Verbrauch buchen und
 * Fertigerzeugnisse einlagern. Reservierung und tatsächlicher Verbrauch bleiben
 * getrennte Vorgänge; eine fehlende Deckung führt zu einer Teilreservierung
 * (Fehlmaterialprozess umgesetzt im {@see ShortageService}). Beim Verbrauch
 * werden zudem die Ist-Materialkosten aus dem Bewertungsverfahren erfasst.
 * Reservierungen führt der Auftrag als Quelle (MVP-1883): eine Nachreservierung
 * legt eine weitere an, Verbrauch und Freigabe sehen alle offenen;
 * `stock_reservation_id` am Material nennt nur die jüngste.
 */
class ManufacturingInventoryService {
    public const int SCALE = 4;

    public function __construct(
        private readonly ReservationService $reservations,
        private readonly InventoryLedger $ledger,
        private readonly SerialService $serials,
        private readonly InventoryValuationManager $valuation,
        private readonly ShortageService $shortages,
        private readonly SerialMovements $serialMovements,
    ) {}

    /**
     * Reserviert für jede Materialposition die noch offene Sollmenge gegen den
     * Bestand des Auftrags-Lagers (höchstens die verfügbare Menge).
     */
    public function reserveMaterials(ManufacturingOrder $order): ManufacturingOrder {
        $warehouse = $order->warehouse;
        if ($warehouse === null) {
            throw new RuntimeException('Fertigungsauftrag ohne Lagerort kann kein Material reservieren.');
        }

        DB::transaction(function () use ($order, $warehouse): void {
            // Auftrag, dann Materialzeilen gesperrt lesen: zwei Läufe reservierten sonst beide die volle offene Menge.
            $order->newQueryWithoutScopes()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();
            $wanted = [];
            $pots = [];
            foreach ($order->materials()->where('is_tool', false)->orderBy('id')->lockForUpdate()->get() as $material) {
                $open = bcsub($material->target_qty, $material->reserved_qty, self::SCALE);
                $variant = bccomp($open, '0', self::SCALE) > 0 ? $this->resolveVariant($material->article_id, $material->article_variant_id) : null;
                if ($variant === null) {
                    continue; // gedeckt oder nicht bestandsführend (z. B. Leistung) → keine Reservierung
                }
                $wanted[] = [$material, $variant, $open];
                $pots[] = [$variant, $warehouse];
            }
            // Bestand aller Positionen vor der ersten Reservierung: sie hält danach die Audit-Kette.
            $this->ledger->lockPots($pots);

            foreach ($wanted as [$material, $variant, $open]) {
                $reservation = $this->reservations->reserveUpToAvailable($variant, $warehouse, $open, source: $order);

                $reserved = $reservation?->openQuantity() ?? '0';
                if ($reservation !== null) {
                    $material->reserved_qty = bcadd($material->reserved_qty, $reserved, self::SCALE);
                    $material->stock_reservation_id = $reservation->id;
                    $material->save();
                }

                // Vollaudit 2026-07 (M20): Fehlmengen nicht still übergehen —
                // Unterdeckung erzeugt einen Beschaffungsbedarf (048: „aus
                // Fehlmengen einen Beschaffungsbedarf oder offenen Punkt").
                $shortage = bcsub($open, $reserved, self::SCALE);
                if (bccomp($shortage, '0', self::SCALE) > 0) {
                    $this->recordShortage($order, $material, $variant, $warehouse, $shortage);
                }
            }
        }, DeadlockRetry::ATTEMPTS);

        return $order;
    }

    /**
     * Beschaffungsbedarf aus einer Reservierungs-Fehlmenge (Vollaudit 2026-07,
     * M20) — idempotent je Auftrag+Variante (kein Doppel-Bedarf bei erneutem
     * Reservierungslauf).
     */
    private function recordShortage(ManufacturingOrder $order, ManufacturingOrderMaterial $material, ArticleVariant $variant, Warehouse $warehouse, string $shortage): void {
        $article = $material->article;
        if ($article === null) {
            return;
        }

        $exists = ProcurementRequest::query()
            ->where('organization_id', $order->organization_id)
            ->where('article_variant_id', $variant->id)
            ->where('source_type', $order->getMorphClass())
            ->where('source_id', $order->getKey())
            ->where('status', ProcurementStatus::Open->value)
            ->exists();
        if ($exists) {
            return;
        }

        $this->shortages->createProcurementRequest(
            $article,
            $variant,
            $shortage,
            $warehouse,
            $order,
            note: (string) __('Fehlmenge bei Materialreservierung (Auftrag :number).', ['number' => (string) $order->number]),
        );
    }

    /**
     * Bucht den tatsächlichen Verbrauch einer Materialposition: erst über die offenen Reservierungen des Auftrags
     * für Variante und Lager, älteste zuerst (MVP-1883); was darüber liegt, geht als Entnahme mit Bestandsprüfung.
     * Die Negativ-Entnahme ist seit Vollaudit 2026-07 (M20) NICHT mehr still — sie erfordert die explizite Freigabe.
     * Genannte Seriennummern gelten als in diesem Auftrag verbaut (MVP-1904); Pflicht sind sie nicht, sonst stünde die
     * Fertigung bei Ware ohne erfasste Nummer still.
     *
     * @param list<int> $serialIds
     */
    public function consume(ManufacturingOrderMaterial $material, string $qty, bool $allowNegative = false, array $serialIds = []): ManufacturingOrderMaterial {
        $qty = DecimalQty::positive($qty);
        if (bccomp($qty, '0', self::SCALE) <= 0) {
            return $material;
        }

        return DB::transaction(function () use ($material, $qty, $allowNegative, $serialIds): ManufacturingOrderMaterial {
            // Materialzeile vor Reservierung und Bestand sperren und neu lesen: Menge und Ist-Kosten schreiben vom jüngsten Stand fort.
            $locked = $material->newQueryWithoutScopes()->whereKey($material->getKey())->lockForUpdate()->firstOrFail();
            // Ohne `sync`: Laravel mischte sonst gemerkte Ist-Kosten (Wertobjekt) des alten Stands wieder ein.
            $material->setRawAttributes($locked->getAttributes())->syncOriginal();
            $variant = $this->materialVariant($material);
            $order = $material->order;
            $warehouse = $order?->warehouse;
            $organization = Organization::query()->find($order?->organization_id);
            // Sperrfolge Material → Seriennummern → Reservierungen → Bestand.
            $serials = [];
            if ($serialIds !== []) {
                if (! $order instanceof ManufacturingOrder || ! $variant instanceof ArticleVariant || ! $warehouse instanceof Warehouse) {
                    throw new RuntimeException((string) __('inventory.serial.issue.error.unknown'));
                }
                $serials = $this->serials->lockForIssue($variant, $warehouse, $serialIds, $qty, required: false);
            }

            // Eigenbestand geht bewertet nach dem Verfahren der Variante ab (MVP-1710), mit dem Auftrag als Beleg.
            $cost = null;
            $issued = [];
            $remaining = $qty;
            foreach ($this->materialReservations($material, $variant, $warehouse) as $reservation) {
                if (bccomp($remaining, '0', self::SCALE) <= 0) {
                    break;
                }
                $take = NumberHelper::minPrecise($reservation->openQuantity(), $remaining, self::SCALE);
                if (bccomp($take, '0', self::SCALE) <= 0) {
                    continue;
                }
                $issue = $this->reservations->fulfill($reservation, $take, $order);
                $issued = [...$issued, ...$issue];
                $cost = NumberHelper::addPrecise($cost ?? '0', $issue->costTotal(), self::SCALE);
                $remaining = bcsub($remaining, $take, self::SCALE);
            }
            if (bccomp($remaining, '0', self::SCALE) > 0 && $variant instanceof ArticleVariant && $warehouse instanceof Warehouse) {
                // Vollaudit 2026-07 (M20): keine stille Negativ-Entnahme mehr —
                // allowNegative kommt jetzt als explizite Freigabe vom Aufrufer.
                $issue = $organization instanceof Organization
                    ? $this->valuation->forVariant($variant, $organization)->issue($variant, $warehouse, $remaining, allowNegative: $allowNegative, source: $order)
                    : $this->ledger->issue($variant, $warehouse, $remaining, allowNegative: $allowNegative, source: $order);
                $issued = [...$issued, ...$issue];
                $cost = NumberHelper::addPrecise($cost ?? '0', $issue->costTotal(), self::SCALE);
            }
            $this->serialMovements->assign($issued, $serials);

            // Ist-Kosten aus dem Kostensnapshot des Abgangs (Grundlage der Nachkalkulation): bei FIFO/FEFO
            // die Kosten der verbrauchten Schichten, nicht nur die der nächsten.
            if ($cost !== null && $organization instanceof Organization) {
                $previous = $material->actual_cost ?? Money::zero(CurrencyCode::Euro, self::SCALE);
                $material->actual_cost = $previous->plus(Money::of($cost, $previous->getCurrency(), self::SCALE));
            }

            $material->consumed_qty = bcadd($material->consumed_qty, $qty, self::SCALE);
            $material->save();
            if ($order instanceof ManufacturingOrder) {
                foreach ($serials as $serial) {
                    $this->serials->install($serial, $order);
                }
            }

            return $material;
        }, DeadlockRetry::ATTEMPTS);
    }

    /**
     * Gibt nach Abschluss/Stornierung verbliebene (nicht verbrauchte)
     * Materialreservierungen wieder frei, sodass der gesperrte Bestand zurück in
     * die Verfügbarkeit fällt (MVP-071, „Restreservierung frei") — alle offenen
     * des Auftrags, nicht nur die zuletzt am Material verknüpfte (MVP-1883).
     *
     * @return numeric-string  die insgesamt freigegebene Menge
     */
    public function releaseRemainingReservations(ManufacturingOrder $order): string {
        return DB::transaction(function () use ($order): string {
            $reservations = $this->orderReservations($order)->keyBy('id');
            $linkedIds = $order->materials()->whereNotNull('stock_reservation_id')->whereNotIn('stock_reservation_id', $reservations->keys()->all())->orderBy('id')->pluck('stock_reservation_id')->all();
            foreach (StockReservation::query()->withoutGlobalScopes()->whereKey($linkedIds)->orderBy('id')->lockForUpdate()->get() as $linked) {
                $reservations->put($linked->id, $linked);
            }
            $reservations->load(['variant', 'warehouse']);
            $pots = [];
            foreach ($reservations as $reservation) {
                if ($reservation->variant instanceof ArticleVariant && $reservation->warehouse instanceof Warehouse) {
                    $pots[] = [$reservation->variant, $reservation->warehouse];
                }
            }
            $this->ledger->lockPots($pots);

            $released = '0';
            foreach ($reservations->sortKeys() as $reservation) {
                $open = $reservation->openQuantity();
                if (! $reservation->status->isOpen() || bccomp($open, '0', self::SCALE) <= 0) {
                    continue;
                }

                $this->reservations->release($reservation);
                $released = bcadd($released, $open, self::SCALE);
            }

            return bcadd($released, '0', self::SCALE);
        }, DeadlockRetry::ATTEMPTS);
    }

    /**
     * Offene Reservierungen des Auftrags, älteste zuerst, gesperrt gelesen — mit Variante und Lager nur deren.
     *
     * @return Collection<int, StockReservation>
     */
    public function orderReservations(ManufacturingOrder $order, ?ArticleVariant $variant = null, ?Warehouse $warehouse = null): Collection {
        // Nur über den Beleg gesucht: mit Variante und Lager sperrte MariaDB die Reservierungen fremder Aufträge mit (MVP-1944).
        return StockReservation::query()->withoutGlobalScopes()
            ->where('source_type', $order->getMorphClass())
            ->where('source_id', $order->getKey())
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->filter(static fn (StockReservation $reservation): bool => $reservation->status === ReservationStatus::Active
                && ($variant === null || (int) $reservation->article_variant_id === (int) $variant->id)
                && ($warehouse === null || (int) $reservation->warehouse_id === (int) $warehouse->id))
            ->values();
    }

    /**
     * Reservierungen, aus denen der Verbrauch einer Materialposition bedient wird: die des Auftrags für Variante
     * und Lager, dazu die am Material verknüpfte, falls sie ohne Quelle angelegt wurde.
     *
     * @return list<StockReservation>
     */
    private function materialReservations(ManufacturingOrderMaterial $material, ?ArticleVariant $variant, ?Warehouse $warehouse): array {
        $order = $material->order;
        $reservations = $order instanceof ManufacturingOrder && $variant instanceof ArticleVariant && $warehouse instanceof Warehouse
            ? $this->orderReservations($order, $variant, $warehouse)->keyBy('id')->all()
            : [];
        $linkedId = $material->stock_reservation_id;
        $linked = $linkedId !== null && ! isset($reservations[$linkedId])
            ? StockReservation::query()->withoutGlobalScopes()->whereKey($linkedId)->lockForUpdate()->first()
            : null;
        if ($linked instanceof StockReservation && $linked->status->isOpen()) {
            $reservations[$linked->id] = $linked;
        }
        ksort($reservations);

        return array_values($reservations);
    }

    /**
     * Storno: offene Fehlmaterial-Bedarfe des Auftrags werden geschlossen,
     * damit sie nicht mehr in die Bestellvorschläge laufen (MVP-1620).
     */
    public function closeOpenShortages(ManufacturingOrder $order): int {
        $closed = 0;
        ProcurementRequest::query()
            ->where('organization_id', $order->organization_id)
            ->where('source_type', $order->getMorphClass())
            ->where('source_id', $order->getKey())
            ->where('status', ProcurementStatus::Open->value)
            ->get()
            ->each(function (ProcurementRequest $request) use (&$closed): void {
                $request->forceFill(['status' => ProcurementStatus::Closed])->save();
                $closed++;
            });

        return $closed;
    }

    /** Lagert eine Gutmenge des Fertigerzeugnisses in das Auftrags-Lager ein. */
    public function receiveFinishedGood(ManufacturingOrder $order, string $qty): void {
        $warehouse = $order->warehouse;
        if ($warehouse === null) {
            throw new RuntimeException('Fertigungsauftrag ohne Lagerort kann nichts einlagern.');
        }

        $variant = $this->resolveVariant($order->article_id, $order->article_variant_id);
        if ($variant === null) {
            throw new RuntimeException('Fertigerzeugnis ohne bestandsführende Variante.');
        }

        // Mengenbuchung und Seriennummern-Generierung gehören atomar zusammen:
        // schlägt die Seriengenerierung fehl, darf die Gutmenge nicht eingebucht
        // bleiben (sonst Bestand ohne zugehörige Seriennummern).
        DB::transaction(function () use ($order, $variant, $warehouse, $qty): void {
            // Auftrag sperren: zwei Rückmeldungen läsen sonst beide „bisher nichts eingebucht“ und buchten die vollen Herstellkosten.
            $order->newQueryWithoutScopes()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();
            // Bewertet mit den Herstellkosten (MVP-1719), sonst liefe das Bewertungsbuch mit der bewerteten Auslieferung ins Minus.
            $qty = DecimalQty::positive($qty);
            $organization = Organization::query()->find($order->organization_id);
            if ($organization instanceof Organization) {
                $strategy = $this->valuation->forVariant($variant, $organization);
                $currency = $strategy->averageCost($variant, $warehouse)?->getCurrency() ?? CurrencyCode::Euro;
                // Bestand vor den früheren Eingängen sperren (Folge Auftrag → Bestand → Buch); receipt() sperrt ihn erneut.
                $this->ledger->availableForUpdate($variant, $warehouse);
                if ($order->article->serial_required) {
                    // Der Nummernzähler am Artikel: receipt() hielte den Artikel sonst erst geteilt, und zwei Lager
                    // verklemmten sich beim Erzeugen der Nummern.
                    Article::query()->withoutGlobalScopes()->whereKey($variant->article_id)->lockForUpdate()->first(['id']);
                }
                $movement = $strategy->receipt($variant, $warehouse, $qty, $this->finishedGoodUnitCost($order, $qty), $currency->value, $order->created_by !== null ? (int) $order->created_by : null, $order, type: StockMovementType::FinishedGoodReceipt);
            } else {
                $movement = $this->ledger->finishedGoodReceipt($variant, $warehouse, $qty);
            }

            // Eigenfertigung: für seriennummernpflichtige Erzeugnisse je Stück eine
            // Seriennummer erzeugen (E2). Greift nur bei ganzzahligen Stückmengen.
            $article = $order->article;
            if ($article->serial_required) {
                $count = (int) DecimalQty::positive($qty);
                if ($count > 0) {
                    // Eine Bewegung über n Stück bleibt eine: Wert, Schicht und Journal ändern sich nicht (MVP-1927).
                    $this->serialMovements->assign([$movement], $this->serials->generate($variant, $count, $warehouse, $order, $order->created_by));
                }
            }
        }, DeadlockRetry::ATTEMPTS);
    }

    /**
     * Herstellkosten je Gutstück dieser Rückmeldung (MVP-1719): Material plus Arbeit zum internen Satz aus der
     * Fertigungs-Kalkulation, abzüglich des schon eingebuchten Werts früherer Rückmeldungen — so ergibt die
     * Summe aller Eingänge die Herstellkosten des Auftrags, auch bei Teilrückmeldungen.
     *
     * @param numeric-string $qty
     * @return numeric-string
     */
    private function finishedGoodUnitCost(ManufacturingOrder $order, string $qty): string {
        $total = app(ManufacturingCostingService::class)->costing($order)['total'];
        $booked = '0';
        $earlier = StockMovement::query()->withoutGlobalScopes()
            ->where('source_type', $order->getMorphClass())
            ->where('source_id', $order->id)
            ->where('movement_type', StockMovementType::FinishedGoodReceipt->value)
            // Sperrend gelesen: ein Lesestand von vor der Auftragssperre kennte den Eingang der anderen Rückmeldung nicht.
            ->lockForUpdate()
            ->get();
        foreach ($earlier as $movement) {
            $booked = NumberHelper::addPrecise($booked, $movement->cost_total?->getAmount() ?? '0', self::SCALE);
        }
        $open = NumberHelper::maxPrecise(NumberHelper::subtractPrecise($total, $booked, self::SCALE), '0', self::SCALE);

        // Kaufmännisch je Stück; eine Rundungsdifferenz gleicht die nächste Rückmeldung aus, weil sie vom gebuchten Wert ausgeht.
        return NumberHelper::comparePrecise($qty, '0', self::SCALE) > 0
            ? NumberHelper::dividePrecise($open, $qty, self::SCALE, RoundingMode::HalfUp)
            : '0';
    }

    /**
     * Verbucht gemeldeten Ausschuss des Fertigerzeugnisses als eigene
     * Journalbewegung im Zustand `scrap` (MVP-071): je Variante/Lager
     * nachvollziehbar, ohne physischen oder verfügbaren Bestand zu verändern
     * (Ausschuss ist kein verwendbarer Bestand). Ohne Lager oder
     * bestandsführende Variante bleibt die Menge nur in der Rückmeldung
     * dokumentiert.
     */
    public function recordScrap(ManufacturingOrder $order, string $qty, ?int $reportId = null): void {
        $qty = DecimalQty::positive($qty);
        if (bccomp($qty, '0', self::SCALE) <= 0) {
            return;
        }

        $warehouse = $order->warehouse;
        $variant = $this->resolveVariant($order->article_id, $order->article_variant_id);
        if ($warehouse === null || $variant === null) {
            return;
        }

        $this->ledger->post(new StockPosting(
            $variant,
            $warehouse,
            StockState::Scrap,
            $qty,
            StockMovementType::Scrap,
            idempotencyKey: $reportId !== null ? 'mfg-scrap:' . $reportId : null,
            source: $order,
        ));
    }

    /** Variante, aus der die Materialposition verbraucht wird. */
    public function materialVariant(ManufacturingOrderMaterial $material): ?ArticleVariant {
        return $this->resolveVariant($material->article_id, $material->article_variant_id);
    }

    /** Löst die bestandsführende Variante auf: konkrete Variante oder Standard-/erste Variante des Artikels. */
    private function resolveVariant(int $articleId, ?int $variantId): ?ArticleVariant {
        if ($variantId !== null) {
            return ArticleVariant::query()->find($variantId);
        }

        return ArticleVariant::query()
            ->where('article_id', $articleId)
            ->orderByDesc('is_default')
            ->orderBy('id')
            ->first();
    }
}
