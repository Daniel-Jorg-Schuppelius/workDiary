<?php
/*
 * Created on   : Tue Jun 16 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : DeliveryService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Manufacturing;

use App\Enums\Finance\BillingMode;
use App\Enums\Manufacturing\{DeliveryFacturationStatus, DeliveryStockStatus};
use App\Models\Article\{Article, ArticleVariant};
use App\Models\Customer\Customer;
use App\Models\Inventory\{StockDelivery, Warehouse};
use App\Models\Manufacturing\ManufacturingOrder;
use App\Models\Platform\Organization;
use App\Services\Billing\{BillingModeResolver, DeliveryNoteService};
use App\Services\Inventory\{ExternalStockMirror, InventoryLedger, InventoryValuationManager, SerialMovements, SerialService};
use App\Services\Numbering\NumberSequenceService;
use App\Support\Database\DeadlockRetry;
use App\Support\DecimalQty;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Auslieferung von Fertigerzeugnissen (Feature 047, MVP-074): bucht den Bestand
 * der konkreten Variante ab und legt die Faktura-Übergabe an. Das führende
 * Fakturasystem ergibt sich aus der Datenführerschaft des Kunden
 * ({@see BillingModeResolver}). Lager- und Faktura-Status bleiben getrennt: das
 * Markieren eines Faktura-Fehlers verändert die erfolgte Lagerbuchung nicht.
 */
class DeliveryService {
    public const int SCALE = 4;

    public function __construct(
        private readonly InventoryLedger $ledger,
        private readonly BillingModeResolver $billingMode = new BillingModeResolver(),
        private readonly ?SerialService $serials = null,
        private readonly ?ExternalStockMirror $mirror = null,
        private readonly ?InventoryValuationManager $valuation = null,
    ) {}

    /**
     * Bei serienpflichtigen Artikeln (MVP-1901) nennt die Auslieferung genau so viele auslieferbare Seriennummern wie
     * Stücke, sonst höchstens so viele.
     *
     * @param list<int>|null $serialIds konkrete Seriennummern, die mit dieser
     *                                  Auslieferung an den Kunden gehen (E2)
     */
    public function deliver(
        ArticleVariant $variant,
        Warehouse $warehouse,
        string $qty,
        ?ManufacturingOrder $order = null,
        ?Customer $customer = null,
        bool $allowNegative = false,
        ?int $createdBy = null,
        ?array $serialIds = null,
    ): StockDelivery {
        $qty = DecimalQty::positive($qty);

        return DB::transaction(function () use ($variant, $warehouse, $qty, $order, $customer, $allowNegative, $createdBy, $serialIds): StockDelivery {
            $article = $variant->article;
            $serialService = $this->serials ?? app(SerialService::class);
            // Sperrfolge Seriennummern → Bestand → Audit-Kette der Auslieferung, wie die übrigen Abgänge.
            $serials = $serialService->lockForIssue($variant, $warehouse, $serialIds ?? [], $qty, $article instanceof Article && $article->serial_required);
            $this->ledger->availableForUpdate($variant, $warehouse);

            $target = $customer !== null
                ? $this->billingMode->effectiveFor($customer)->value
                : BillingMode::Workdiary->value;

            $baseUnit = $article instanceof Article ? $article->base_unit : 'Stk';
            $name = $variant->name ?? ($article instanceof Article ? $article->name : (string) $variant->id);

            $delivery = StockDelivery::query()->create([
                'organization_id' => $variant->organization_id,
                'manufacturing_order_id' => $order?->id,
                'article_variant_id' => $variant->id,
                'warehouse_id' => $warehouse->id,
                'customer_id' => $customer?->id,
                'quantity' => $qty,
                'unit' => $baseUnit,
                'sku_snapshot' => $variant->sku,
                'name_snapshot' => $name,
                'unit_price_snapshot' => $variant->effectiveSalePrice(),
                'currency' => $variant->currency ?? 'EUR',
                'stock_status' => DeliveryStockStatus::Delivered,
                // Ohne Kunden gibt es niemanden zu berechnen — die Auslieferung bleibt sonst ewig offen (MVP-1620).
                'facturation_status' => ($customer !== null ? DeliveryFacturationStatus::Pending : DeliveryFacturationStatus::NotRequired)->value,
                'facturation_target' => $target,
                'delivered_at' => Carbon::now(),
                'created_by' => $createdBy,
            ]);

            // Die Auslieferung ist Beleg ihres Abgangs: eine Rücksendung findet so den Stückwert (MVP-1728). Schlägt
            // die Lagerbuchung fehl (Unterdeckung), nimmt die Transaktion die Auslieferung zurück. Abgang über das
            // aktive Bewertungsverfahren (Durchschnitt/FIFO/FEFO), damit der COGS-Kostensnapshot an der Bewegung steht.
            $organization = Organization::query()->find($variant->organization_id);
            $issue = $organization instanceof Organization
                ? ($this->valuation ?? app(InventoryValuationManager::class))->forVariant($variant, $organization)
                    ->issue($variant, $warehouse, $qty, $allowNegative, $createdBy, source: $delivery)
                : $this->ledger->issue($variant, $warehouse, $qty, allowNegative: $allowNegative, source: $delivery);

            // Standard-Buchungspfad → externe Outbox spiegeln, falls die Org extern führt (je Charge eine Bewegung).
            if ($organization instanceof Organization) {
                foreach ($issue as $movement) {
                    ($this->mirror ?? app(ExternalStockMirror::class))->mirror($movement, $organization);
                }
            }

            // MVP-1163: Vergibt workDiary die Nummer, ist der Lieferschein sofort ausgeliefert;
            // ein Programm überträgt ihn erst nach der Lagerbuchung (ManufacturingOrderController::deliver).
            if ($delivery->organization_id !== null) {
                $notes = app(DeliveryNoteService::class);
                $note = $notes->forStockDelivery($delivery, $createdBy, issued: false);
                if (! NumberSequenceService::isDraft($note->number)) {
                    $notes->deliver($note, null);
                }
            }

            app(SerialMovements::class)->assign($issue, $serials);
            foreach ($serials as $serial) {
                $serialService->ship($serial, $delivery, $customer);
            }

            return $delivery;
        }, DeadlockRetry::ATTEMPTS);
    }

    /** Setzt das Faktura-Ergebnis – unabhängig vom (bereits erfolgten) Lagerstatus. */
    public function markFacturationResult(StockDelivery $delivery, DeliveryFacturationStatus $status, ?string $externalId = null): StockDelivery {
        $delivery->facturation_status = $status;
        if ($externalId !== null) {
            $delivery->external_id = $externalId;
        }
        $delivery->save();

        return $delivery;
    }
}
