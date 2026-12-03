<?php
/*
 * Created on   : Wed Dec 02 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SerialMovementTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use App\Enums\Claims\{ClaimRmaDisposition, ClaimSource};
use App\Enums\Integration\ExternalConflictStatus;
use App\Enums\Inventory\{SerialStatus, StockMovementType, StockState};
use App\Models\Article\{Article, ArticleVariant};
use App\Models\Customer\Customer;
use App\Models\Integration\PendingExternalConflict;
use App\Models\Inventory\{StockMovement, StockSerial, StockValuation, StockValuationLayer, Warehouse};
use App\Models\Manufacturing\ManufacturingOrder;
use App\Models\Platform\User;
use App\Models\Procedure\{ProcedureMaterialRequirement, ProcedureTemplateVersion};
use App\Models\Procurement\PurchaseOrderLine;
use App\Models\Supplier\Supplier;
use App\Services\Claims\{ClaimCaseService, ClaimRmaService};
use App\Services\Inventory\{InventoryConflictResolver, InventoryLedger, SerialMovements, SerialService, ValuationService};
use App\Services\Manufacturing\{DeliveryService, ManufacturingInventoryService, ManufacturingOrderService, ManufacturingReportService};
use App\Services\Procurement\{GoodsReceiptService, PurchaseOrderService};
use App\Settings\SettingsRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/** MVP-1927: die Bewegung kennt ihre Seriennummern, und die Gegenbuchung bucht kein Stück zweimal ein oder aus. */
final class SerialMovementTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $admin;

    private Customer $customer;

    private Article $article;

    private ArticleVariant $variant;

    private Warehouse $warehouse;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->organization->id);
        $this->admin = User::factory()->admin()->create(['organization_id' => $this->organization->id]);
        $this->customer = Customer::factory()->create(['organization_id' => $this->organization->id]);
        $this->warehouse = Warehouse::factory()->create(['organization_id' => $this->organization->id]);
        $this->article = Article::factory()->create(['organization_id' => $this->organization->id, 'base_unit' => 'Stk', 'currency' => 'EUR', 'serial_required' => true]);
        $this->variant = $this->variantOf($this->article);
    }

    private function variantOf(Article $article): ArticleVariant {
        return ArticleVariant::factory()->create(['organization_id' => $this->organization->id, 'article_id' => $article->id, 'is_default' => true, 'option_signature' => 'default-' . $article->id, 'currency' => 'EUR']);
    }

    private function line(string $qty = '10'): PurchaseOrderLine {
        $orders = app(PurchaseOrderService::class);
        $order = $orders->createDraft($this->organization, Supplier::factory()->create(['organization_id' => $this->organization->id]), $this->warehouse);
        $line = $orders->addLine($order, $this->article, $qty, ['variant' => $this->variant, 'unit_price' => '20']);
        $orders->submit($order);

        return $line->fresh() ?? $line;
    }

    private function received(string $no): StockSerial {
        app(GoodsReceiptService::class)->receive($this->line(), '1', serialNo: $no);

        return StockSerial::query()->where('serial_no', $no)->sole();
    }

    private function physical(): string {
        return app(InventoryLedger::class)->balance($this->variant, $this->warehouse, StockState::Physical);
    }

    private function conflictFor(StockMovement $movement): PendingExternalConflict {
        return PendingExternalConflict::query()->create([
            'organization_id' => $this->organization->id, 'plugin_id' => 'jtl', 'conflict_type' => PendingExternalConflict::TYPE_INVENTORY_OUTBOX,
            'referenceable_type' => $movement->getMorphClass(), 'referenceable_id' => $movement->id, 'local_snapshot' => [], 'remote_snapshot' => [], 'status' => ExternalConflictStatus::Open,
        ]);
    }

    private function compensate(StockMovement $movement): StockMovement {
        return app(InventoryConflictResolver::class)->compensate($this->conflictFor($movement), $this->admin->id);
    }

    private function assertRefused(StockMovement $movement, string $message): void {
        $before = [StockMovement::query()->count(), $this->physical()];
        $conflict = $this->conflictFor($movement);
        try {
            app(InventoryConflictResolver::class)->compensate($conflict, $this->admin->id);
            $this->fail('Die Gegenbuchung ging durch.');
        } catch (RuntimeException $e) {
            $this->assertSame($message, $e->getMessage());
        }
        $this->assertSame($before, [StockMovement::query()->count(), $this->physical()]);
        $this->assertSame(ExternalConflictStatus::Open, $conflict->fresh()?->status);
    }

    /** @return list<int> */
    private function numbersOf(StockMovement $movement): array {
        return app(SerialMovements::class)->idsOf($movement);
    }

    public function test_the_goods_receipt_books_the_movement_with_its_number(): void {
        $serial = $this->received('GR-1');
        $movement = StockMovement::query()->sole();
        $this->assertSame([$serial->id, '1.0000', '20.0000'], [$movement->stock_serial_id, (string) $movement->qty_base, $movement->cost_total?->getAmount()]);
        $this->assertSame(SerialStatus::InStock, $serial->status);

        // FIFO und Charge ebenso.
        $this->article->update(['valuation_method' => 'fifo', 'batch_required' => true]);
        app(GoodsReceiptService::class)->receive($this->line(), '1', serialNo: 'GR-2', lotNo: 'CH-1');
        $second = StockMovement::query()->orderByDesc('id')->firstOrFail();
        $this->assertSame([StockSerial::query()->where('serial_no', 'GR-2')->sole()->id, true], [$second->stock_serial_id, $second->stock_lot_id !== null]);
    }

    public function test_a_number_named_for_several_pieces_stays_off_the_movement(): void {
        $this->article->update(['serial_required' => false]);

        app(GoodsReceiptService::class)->receive($this->line(), '5', serialNo: 'GR-9');

        $movement = StockMovement::query()->sole();
        $this->assertSame([null, []], [$movement->stock_serial_id, $this->numbersOf($movement)]);
        $this->assertSame(SerialStatus::InStock, StockSerial::query()->sole()->status);
    }

    /** Zwei gleiche Aufträge, einer mit und einer ohne Seriennummern: Bewegung, Wert, Buch und Schicht sind gleich. */
    public function test_numbers_leave_journal_value_and_layers_of_a_finished_good_unchanged(): void {
        foreach (['moving_average', 'fifo'] as $method) {
            app(SettingsRegistry::class)->setServiceManaged('inventory.valuation_method', $method, $this->organization);
            $this->organization->refresh();
            [$plain, $plainVariant] = $this->finishedGood(serials: false);
            [$tracked, $trackedVariant] = $this->finishedGood(serials: true);

            // 10,00 Herstellkosten auf 3 Stück = 3,3333 je Stück, gebucht 9,9999 — in einer Bewegung.
            $this->assertSame([['3.0000', '3.3333', '9.9999']], $this->journal($plainVariant));
            $this->assertSame($this->journal($plainVariant), $this->journal($trackedVariant));
            $this->assertSame($this->book($plainVariant), $this->book($trackedVariant));

            $this->assertSame([], $this->numbersOf($this->receiptOf($plain)));
            $this->assertSame(StockSerial::query()->where('manufacturing_order_id', $tracked->id)->orderBy('id')->pluck('id')->all(), $this->numbersOf($this->receiptOf($tracked)));
            $this->assertCount(3, $this->numbersOf($this->receiptOf($tracked)));
        }
    }

    public function test_the_receipt_of_a_piece_that_left_is_not_taken_back(): void {
        $serial = $this->received('OUT-1');
        $receipt = StockMovement::query()->sole();
        app(DeliveryService::class)->deliver($this->variant, $this->warehouse, '1', customer: $this->customer, serialIds: [$serial->id]);

        $issue = StockMovement::query()->where('movement_type', StockMovementType::Issue->value)->sole();
        $this->assertSame([$serial->id], $this->numbersOf($issue));
        $this->assertRefused($receipt, __('inventory.conflict.error.serial_gone', ['serial' => 'OUT-1', 'status' => SerialStatus::Shipped->label()]));
    }

    /** Das Stück ging ohne Nummer an der Bewegung (Altbestand): der Stand der Nummer reicht. */
    public function test_the_status_alone_blocks_the_reversal_of_a_receipt(): void {
        $serial = $this->received('OUT-2');
        $receipt = StockMovement::query()->sole();
        $serial->forceFill(['status' => SerialStatus::Scrapped, 'warehouse_id' => null])->save();

        $this->assertRefused($receipt, __('inventory.conflict.error.serial_gone', ['serial' => 'OUT-2', 'status' => SerialStatus::Scrapped->label()]));
    }

    public function test_a_piece_moved_to_another_warehouse_is_not_taken_out_of_the_old_one(): void {
        $serial = $this->received('OUT-3');
        $receipt = StockMovement::query()->sole();
        app(SerialService::class)->relocate($serial, Warehouse::factory()->create(['organization_id' => $this->organization->id]));

        $this->assertRefused($receipt, __('inventory.conflict.error.serial_gone', ['serial' => 'OUT-3', 'status' => SerialStatus::InStock->label()]));
    }

    public function test_the_reversal_of_a_receipt_leaves_only_the_number_and_it_can_come_in_again(): void {
        $serial = $this->received('BACK-1');

        $reversal = $this->compensate(StockMovement::query()->sole());

        $this->assertSame([$serial->id, '0.0000'], [$reversal->stock_serial_id, $this->physical()]);
        $this->assertSame([SerialStatus::Created, null], [$serial->fresh()?->status, $serial->fresh()?->warehouse_id]);

        app(GoodsReceiptService::class)->receive($this->line(), '1', serialNo: 'BACK-1');
        $this->assertSame(['1.0000', SerialStatus::InStock, 1], [$this->physical(), $serial->fresh()?->status, StockSerial::query()->count()]);
    }

    public function test_the_reversal_of_a_finished_good_frees_all_its_numbers_or_none(): void {
        [$order, $variant] = $this->finishedGood(serials: true);
        $this->variant = $variant;
        $serials = StockSerial::query()->where('manufacturing_order_id', $order->id)->orderBy('id')->get();
        app(DeliveryService::class)->deliver($variant, $this->warehouse, '1', customer: $this->customer, serialIds: [(int) $serials[0]->id]);

        // Eines der drei Stücke ist beim Kunden.
        $this->assertRefused($this->receiptOf($order), __('inventory.conflict.error.serial_gone', ['serial' => $serials[0]->serial_no, 'status' => SerialStatus::Shipped->label()]));

        // Nimmt die Gegenbuchung erst die Auslieferung zurück, geht auch die Fertigmeldung zurück.
        $this->compensate(StockMovement::query()->where('article_variant_id', $variant->id)->where('movement_type', StockMovementType::Issue->value)->sole());
        $this->assertSame(SerialStatus::InStock, $serials[0]->fresh()?->status);
        $reversal = $this->compensate($this->receiptOf($order));
        $this->assertSame(['0.0000', $serials->modelKeys()], [$this->physical(), $this->numbersOf($reversal)]);
        $this->assertSame([SerialStatus::Created], $serials->map(fn (StockSerial $serial): ?SerialStatus => $serial->fresh()?->status)->unique()->all());
    }

    /** Ausgeliefert, zurückgenommen, eingelagert: die Gegenbuchung der Auslieferung stellte das Stück doppelt in den Bestand. */
    public function test_a_delivery_is_not_taken_back_after_the_piece_came_back(): void {
        $serial = $this->received('DUP-1');
        $delivery = app(DeliveryService::class)->deliver($this->variant, $this->warehouse, '1', customer: $this->customer, serialIds: [$serial->id]);
        $issue = StockMovement::query()->where('source_type', $delivery->getMorphClass())->where('source_id', $delivery->id)->sole();
        $this->restocked($serial);
        $this->assertSame('1.0000', $this->physical());

        $this->assertRefused($issue, __('inventory.conflict.error.serial_in_stock', ['serial' => 'DUP-1']));
    }

    public function test_a_delivery_is_not_taken_back_when_the_piece_left_with_another_one(): void {
        $serial = $this->received('DUP-2');
        $first = app(DeliveryService::class)->deliver($this->variant, $this->warehouse, '1', customer: $this->customer, serialIds: [$serial->id]);
        $issue = StockMovement::query()->where('source_type', $first->getMorphClass())->where('source_id', $first->id)->sole();
        $this->restocked($serial);
        app(DeliveryService::class)->deliver($this->variant, $this->warehouse, '1', customer: Customer::factory()->create(['organization_id' => $this->organization->id]), serialIds: [$serial->id]);

        $this->assertRefused($issue, __('inventory.conflict.error.serial_delivered_again', ['serial' => 'DUP-2']));
    }

    public function test_a_consumption_names_its_numbers_and_gives_them_back(): void {
        $serials = [$this->received('USE-1'), $this->received('USE-2'), $this->received('USE-3')];
        $order = $this->orderConsuming($this->article, '1', '3');
        app(ManufacturingInventoryService::class)->consume($order->materials()->firstOrFail(), '3', serialIds: [$serials[0]->id, $serials[1]->id]);

        $issue = StockMovement::query()->where('movement_type', StockMovementType::Issue->value)->where('article_variant_id', $this->variant->id)->sole();
        $this->assertSame([$serials[0]->id, $serials[1]->id], $this->numbersOf($issue));
        $this->assertSame(SerialStatus::Installed, $serials[0]->fresh()?->status);

        $this->compensate($issue);

        $this->assertSame('3.0000', $this->physical());
        foreach ([$serials[0], $serials[1]] as $serial) {
            $fresh = $serial->fresh();
            $this->assertSame([SerialStatus::InStock, $this->warehouse->id, null], [$fresh?->status, $fresh?->warehouse_id, $fresh?->installed_manufacturing_order_id]);
        }
        $this->assertSame(SerialStatus::InStock, $serials[2]->fresh()?->status);
    }

    /** Liegt die Ware in mehreren Chargen, ist offen, welches Stück aus welcher ging — keine geratene Zuordnung. */
    public function test_several_lots_name_no_numbers(): void {
        $this->article->update(['batch_required' => true]);
        $ids = [];
        foreach (['CH-1', 'CH-2'] as $index => $lotNo) {
            app(GoodsReceiptService::class)->receive($this->line(), '1', serialNo: 'LOT-' . $index, lotNo: $lotNo);
            $ids[] = (int) StockSerial::query()->where('serial_no', 'LOT-' . $index)->sole()->id;
        }

        app(DeliveryService::class)->deliver($this->variant, $this->warehouse, '2', customer: $this->customer, serialIds: $ids);

        $this->assertSame(2, StockMovement::query()->where('movement_type', StockMovementType::Issue->value)->count());
        $this->assertSame(0, DB::table('stock_movement_serials')->count());
    }

    private function restocked(StockSerial $serial): void {
        $case = app(ClaimCaseService::class)->open($this->organization, $this->admin, ['title' => 'Retoure', 'source' => ClaimSource::Internal->value, 'customer_id' => $this->customer->id]);
        $rmas = app(ClaimRmaService::class);
        $rma = $rmas->receive(
            $rmas->announce($case, ['article_id' => $this->article->id, 'article_variant_id' => $this->variant->id, 'stock_serial_id' => $serial->id, 'qty' => '1']),
            $this->admin,
            ['warehouse_id' => $this->warehouse->id],
        );
        $rmas->decideDisposition($rma->fresh() ?? $rma, $this->admin, ClaimRmaDisposition::Restock);
        $this->assertSame(SerialStatus::InStock, $serial->fresh()?->status);
    }

    /** @return array{0: ManufacturingOrder, 1: ArticleVariant} drei Gutstück zu 10,00 Herstellkosten */
    private function finishedGood(bool $serials): array {
        $material = Article::factory()->create(['organization_id' => $this->organization->id, 'base_unit' => 'Stk', 'currency' => 'EUR', 'valuation_method' => 'moving_average']);
        app(ValuationService::class)->receipt($this->variantOf($material), $this->warehouse, '5', '10.00');
        $order = $this->orderConsuming($material, '1', '3', $serials);
        app(ManufacturingInventoryService::class)->consume($order->materials()->firstOrFail(), '1');
        app(ManufacturingReportService::class)->report($order, '3', '3');

        return [$order, ArticleVariant::query()->where('article_id', $order->article_id)->sole()];
    }

    private function orderConsuming(Article $material, string $perUnit, string $qty, bool $serials = false): ManufacturingOrder {
        $version = ProcedureTemplateVersion::factory()->create();
        ProcedureMaterialRequirement::factory()->perUnit($perUnit)->create(['procedure_template_version_id' => $version->id, 'article_id' => $material->id]);
        $product = Article::factory()->create(['organization_id' => $this->organization->id, 'base_unit' => 'Stk', 'currency' => 'EUR', 'serial_required' => $serials, 'default_procedure_template_version_id' => $version->id]);
        $this->variantOf($product);
        $orders = app(ManufacturingOrderService::class);

        return $orders->release($orders->createDraft($this->organization, $product, null, $qty, 'Stk', ['warehouse_id' => $this->warehouse->id]));
    }

    private function receiptOf(ManufacturingOrder $order): StockMovement {
        return StockMovement::query()->where('source_type', $order->getMorphClass())->where('source_id', $order->id)->where('movement_type', StockMovementType::FinishedGoodReceipt->value)->sole();
    }

    /** @return list<array{0: string, 1: string|null, 2: string|null}> */
    private function journal(ArticleVariant $variant): array {
        return array_values(StockMovement::query()->where('article_variant_id', $variant->id)->orderBy('id')->get()
            ->map(fn (StockMovement $movement): array => [(string) $movement->qty_base, $movement->cost_unit?->getAmount(), $movement->cost_total?->getAmount()])->all());
    }

    /** @return array<string, mixed> */
    private function book(ArticleVariant $variant): array {
        return [
            'average' => StockValuation::query()->where('article_variant_id', $variant->id)->get()->map(fn (StockValuation $book): array => [(string) $book->qty_on_hand, $book->avg_cost?->getAmount()])->all(),
            'layers' => StockValuationLayer::query()->where('article_variant_id', $variant->id)->orderBy('id')->get()->map(fn (StockValuationLayer $layer): array => [(string) $layer->qty_remaining, $layer->unit_cost?->getAmount()])->all(),
        ];
    }
}
