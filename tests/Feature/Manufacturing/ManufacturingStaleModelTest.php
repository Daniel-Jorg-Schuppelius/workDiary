<?php
/*
 * Created on   : Mon Nov 30 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ManufacturingStaleModelTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Manufacturing;

use App\Enums\Inventory\{StockMovementType, StockState};
use App\Models\Article\{Article, ArticleVariant};
use App\Models\Inventory\{StockMovement, StockReservation, Warehouse};
use App\Models\Manufacturing\{ManufacturingOrder, ManufacturingOrderMaterial};
use App\Models\Procedure\{ProcedureMaterialRequirement, ProcedureTemplateVersion};
use App\Services\Inventory\{InventoryLedger, ReservationService, ValuationService};
use App\Services\Manufacturing\{ManufacturingInventoryService, ManufacturingOrderService, ManufacturingReportService};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Verbrauch, Reservierung und Fertigmeldung rechnen am gesperrt neu gelesenen Stand (MVP-1894): ein zweiter Aufruf
 * mit veraltetem Material bzw. Auftrag schreibt Menge und Ist-Kosten fort, statt sie zu überschreiben.
 */
final class ManufacturingStaleModelTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private ManufacturingInventoryService $link;

    private InventoryLedger $ledger;

    private Warehouse $warehouse;

    private ArticleVariant $materialVariant;

    private Article $product;

    private ArticleVariant $productVariant;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        $this->link = app(ManufacturingInventoryService::class);
        $this->ledger = app(InventoryLedger::class);
        $this->warehouse = Warehouse::factory()->create(['organization_id' => $this->organization->id]);

        $material = Article::factory()->create(['organization_id' => $this->organization->id]);
        $this->materialVariant = $this->variantFor($material);
        $version = ProcedureTemplateVersion::factory()->create();
        ProcedureMaterialRequirement::factory()->perUnit('2')->create(['procedure_template_version_id' => $version->id, 'article_id' => $material->id]);
        $this->product = Article::factory()->create([
            'organization_id' => $this->organization->id,
            'manufacturable' => true,
            'default_procedure_template_version_id' => $version->id,
        ]);
        $this->productVariant = $this->variantFor($this->product);
    }

    private function variantFor(Article $article): ArticleVariant {
        return ArticleVariant::factory()->create([
            'organization_id' => $this->organization->id,
            'article_id' => $article->id,
            'is_default' => true,
            'option_signature' => 'default-' . $article->id,
        ]);
    }

    /** Soll 10 (5 Stück × 2), freigegeben. */
    private function releasedOrder(): ManufacturingOrder {
        $orders = app(ManufacturingOrderService::class);

        return $orders->release($orders->createDraft($this->organization, $this->product, null, '5', 'Stk', ['warehouse_id' => $this->warehouse->id]));
    }

    private function balance(StockState $state): string {
        return $this->ledger->balance($this->materialVariant, $this->warehouse, $state);
    }

    public function test_a_second_consumption_with_stale_material_adds_quantity_and_cost(): void {
        app(ValuationService::class)->receipt($this->materialVariant, $this->warehouse, '40', '3.00');
        $order = $this->releasedOrder();
        $first = $order->materials()->firstOrFail();
        $second = $order->materials()->firstOrFail();
        $this->assertSame('0.0000', $second->consumed_qty);

        $this->link->consume($first, '5');
        $this->link->consume($second, '5');

        $fresh = ManufacturingOrderMaterial::query()->findOrFail($first->id);
        // 10 × 3,00 = 30,00; vorher blieben 5 und 15,00 stehen, das Lager war um 10 gesunken.
        $this->assertSame(['10.0000', '30.0000'], [$fresh->consumed_qty, $fresh->actual_cost?->getAmount()]);
        $this->assertSame(['30.0000', '0.0000'], [$this->balance(StockState::Physical), $this->balance(StockState::Reserved)]);
    }

    /** MVP-1926: ein schon gelesenes Wertobjekt (Ist-Kosten) überlebte das gesperrte Neulesen. */
    public function test_a_cost_that_was_already_read_does_not_survive_the_locked_reread(): void {
        app(ValuationService::class)->receipt($this->materialVariant, $this->warehouse, '40', '3.00');
        $order = $this->releasedOrder();
        $this->link->consume($order->materials()->firstOrFail(), '2');
        $stale = $order->materials()->firstOrFail();
        $this->assertSame('6.0000', $stale->actual_cost?->getAmount());
        $this->link->consume($order->materials()->firstOrFail(), '2');

        $this->link->consume($stale, '2');

        // 6 × 3,00 = 18,00; vorher 12,00.
        $fresh = ManufacturingOrderMaterial::query()->findOrFail($stale->id);
        $this->assertSame(['6.0000', '18.0000'], [$fresh->consumed_qty, $fresh->actual_cost?->getAmount()]);
    }

    public function test_stale_material_does_not_fulfil_a_linked_reservation_twice(): void {
        // Freigabe ohne Bestand: der Auftrag hat danach keine eigene Reservierung.
        $order = $this->releasedOrder();
        $this->ledger->receipt($this->materialVariant, $this->warehouse, '20');
        // Reservierung ohne Quelle, nur am Material verknüpft (Bestand vor MVP-1883).
        $reservation = app(ReservationService::class)->reserve($this->materialVariant, $this->warehouse, '10');
        $order->materials()->firstOrFail()->forceFill(['stock_reservation_id' => $reservation->id, 'reserved_qty' => '10'])->save();
        $first = $order->materials()->with('reservation')->firstOrFail();
        $second = $order->materials()->with('reservation')->firstOrFail();

        $this->link->consume($first, '10');
        $this->link->consume($second, '10');

        // Der zweite Verbrauch geht als freie Entnahme; die erfüllte Reservierung wird nicht noch einmal freigegeben.
        $this->assertSame(['0.0000', '0.0000'], [$this->balance(StockState::Physical), $this->balance(StockState::Reserved)]);
        $this->assertSame('10.0000', StockReservation::query()->findOrFail($reservation->id)->consumed_qty);
        $this->assertSame('20.0000', ManufacturingOrderMaterial::query()->findOrFail($first->id)->consumed_qty);
    }

    public function test_a_second_reservation_run_with_a_stale_order_reserves_nothing_more(): void {
        $this->ledger->receipt($this->materialVariant, $this->warehouse, '40');
        $order = $this->releasedOrder();
        $stale = ManufacturingOrder::query()->with('materials')->findOrFail($order->id);

        $this->link->reserveMaterials($order);
        $this->link->reserveMaterials($stale);

        $this->assertSame('10.0000', $this->balance(StockState::Reserved));
        $this->assertSame('10.0000', $order->materials()->firstOrFail()->reserved_qty);
    }

    public function test_two_reports_with_stale_orders_book_the_cost_of_the_order_once(): void {
        app(ValuationService::class)->receipt($this->materialVariant, $this->warehouse, '40', '3.00');
        $order = $this->releasedOrder();
        $this->link->consume($order->materials()->firstOrFail(), '10'); // 30,00 Material
        $first = ManufacturingOrder::query()->findOrFail($order->id);
        $second = ManufacturingOrder::query()->findOrFail($order->id);
        $reports = app(ManufacturingReportService::class);

        $reports->report($first, '2', '2');
        $reports->report($second, '3', '3');

        $receipts = StockMovement::query()
            ->where('article_variant_id', $this->productVariant->id)
            ->where('movement_type', StockMovementType::FinishedGoodReceipt->value)
            ->orderBy('id')
            ->get();
        // Die erste Rückmeldung trägt die bisherigen Herstellkosten, die zweite nur den Zuwachs (hier keiner).
        $this->assertSame(['30.0000', '0.0000'], $receipts->map(fn (StockMovement $m): ?string => $m->cost_total?->getAmount())->all());
    }
}
