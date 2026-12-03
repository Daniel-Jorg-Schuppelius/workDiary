<?php
/*
 * Created on   : Wed Dec 02 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : StockLockOrderTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use App\Enums\Claims\{ClaimRmaDisposition, ClaimSource};
use App\Enums\Inventory\OwnershipType;
use App\Enums\Project\ProjectStatus;
use App\Models\Approval\Approval;
use App\Models\Article\{Article, ArticleVariant};
use App\Models\Inventory\{StockLot, Warehouse};
use App\Models\Manufacturing\ManufacturingOrder;
use App\Models\Material\Material;
use App\Models\Platform\User;
use App\Models\Procedure\{ProcedureMaterialRequirement, ProcedureTemplateVersion};
use App\Models\Project\Project;
use App\Models\Supplier\Supplier;
use App\Services\Claims\{ClaimCaseService, ClaimRmaService};
use App\Services\Inventory\{EnteredQuantity, FifoValuationService, LotService, LotSplitService, NegativeStockApproval, ValuationService};
use App\Services\Manufacturing\{ManufacturingInventoryService, ManufacturingOrderService, ManufacturingReportService};
use App\Services\Material\MaterialUsageRecorder;
use App\Services\Procurement\{AdviceService, GoodsReceiptService, PurchaseOrderService};
use Closure;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * MVP-1926: eine Sperrfolge in allen Lagerwegen — Träger → Bestand → Charge → Buch → Audit-Kette, mehrere Töpfe nach
 * Variante. SQLite kennt keine Zeilensperren; geprüft ist die Folge der Zugriffe, die sie auf MariaDB nehmen.
 */
final class StockLockOrderTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $admin;

    private Warehouse $warehouse;

    private Article $article;

    private ArticleVariant $variant;

    private Article $otherArticle;

    private ArticleVariant $other;

    protected function setUp(): void {
        parent::setUp();
        $this->travelTo(Carbon::parse('2030-01-16 10:00:00'));
        $this->setUpOrganization(['timezone' => 'UTC']);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->organization->id);
        $this->admin = User::factory()->admin()->create(['organization_id' => $this->organization->id]);
        $this->warehouse = Warehouse::factory()->create(['organization_id' => $this->organization->id, 'is_default' => true]);
        [$this->article, $this->variant] = $this->stocked();
        [$this->otherArticle, $this->other] = $this->stocked();
        $this->assertLessThan($this->other->id, $this->variant->id);
    }

    /** @return array{0: Article, 1: ArticleVariant} */
    private function stocked(): array {
        $article = Article::factory()->create(['organization_id' => $this->organization->id, 'base_unit' => 'Stk', 'stockable' => true, 'currency' => 'EUR']);

        return [$article, ArticleVariant::factory()->create(['organization_id' => $this->organization->id, 'article_id' => $article->id, 'is_default' => true, 'option_signature' => 'default', 'currency' => 'EUR'])];
    }

    /**
     * Erste Zugriffe je Sache, in ihrer Folge: `stock:<Variante>` (Bestand lesen), `lot` (Charge lesen nach dem
     * Schlüssel oder ändern), `layer`/`book` (Bewertungsbuch), `audit` (Audit-Kette).
     *
     * @return list<string>
     */
    private function order(Closure $action): array {
        $seen = [];
        $note = static function (string $what) use (&$seen): void {
            if (! in_array($what, $seen, true)) {
                $seen[] = $what;
            }
        };
        $active = true;
        DB::listen(function (QueryExecuted $query) use (&$active, $note): void {
            if (! $active) {
                return;
            }
            $sql = str_replace('`', '"', strtolower($query->sql));
            if (preg_match('/^select .* from "stock_movements" where "article_variant_id" = \?/s', $sql) === 1) {
                $note('stock:' . $query->bindings[0]);
            } elseif (preg_match('/(from|update|into) "stock_lots"/', $sql) === 1) {
                $note('lot');
            } elseif (str_contains($sql, '"stock_valuation_layers"') || str_contains($sql, '"stock_valuations"')) {
                $note('book');
            } elseif (str_contains($sql, '"audit_chain_heads"')) {
                $note('audit');
            }
        });
        $action();
        $active = false;

        return $seen;
    }

    private function lot(string $no = 'CH-1', string $qty = '10'): StockLot {
        $lot = app(LotService::class)->register($this->variant, $no);
        app(LotService::class)->receiveIntoLot($this->variant, $this->warehouse, $qty, '2.00', $lot);

        return $lot;
    }

    /** @param list<string> $order */
    private function assertBefore(string $first, string $then, array $order): void {
        $this->assertContains($first, $order);
        $this->assertContains($then, $order);
        $this->assertLessThan(array_search($then, $order, true), array_search($first, $order, true), implode(' → ', $order));
    }

    public function test_every_way_that_changes_a_lot_locks_the_stock_first(): void {
        $lot = $this->lot();
        $second = $this->lot('CH-2');
        $stock = 'stock:' . $this->variant->id;
        $ways = [
            'sperren' => fn () => app(LotService::class)->block($lot, 'Verdacht', $this->admin),
            'freigeben' => fn () => app(LotService::class)->unblock($lot, 'geprüft', $this->admin),
            'Zugang' => fn () => app(LotService::class)->receiveIntoLot($this->variant, $this->warehouse, '1', '2.00', $lot),
            'teilen' => fn () => app(LotSplitService::class)->split($lot, '2', 'CH-3'),
            'lösen' => fn () => app(LotService::class)->detach($lot, '1'),
            'zusammenführen' => fn () => app(LotSplitService::class)->merge($second, $lot),
            'Rückbuchung Durchschnitt' => fn () => app(ValuationService::class)->returnToStock($this->variant, $this->warehouse, '1', '2.00', lot: $lot),
            'Rückbuchung FIFO' => fn () => app(FifoValuationService::class)->returnToStock($this->variant, $this->warehouse, '1', '2.00', lot: $lot),
            'Abgang' => fn () => app(ValuationService::class)->issue($this->variant, $this->warehouse, '1'),
        ];
        foreach ($ways as $name => $way) {
            $order = $this->order($way);
            $this->assertSame($stock, $order[0], $name . ': ' . implode(' → ', $order));
            $this->assertBefore($stock, 'lot', $order);
            if (in_array('audit', $order, true)) {
                $this->assertBefore('lot', 'audit', $order);
            }
        }
    }

    public function test_a_return_locks_lot_before_book(): void {
        $lot = $this->lot();

        $this->assertBefore('lot', 'book', $this->order(fn () => app(ValuationService::class)->returnToStock($this->variant, $this->warehouse, '1', '2.00', lot: $lot)));
        $this->assertBefore('lot', 'book', $this->order(fn () => app(FifoValuationService::class)->returnToStock($this->variant, $this->warehouse, '1', '2.00', lot: $lot)));
    }

    public function test_a_released_negative_issue_locks_the_stock_before_the_book(): void {
        $this->assertBefore('stock:' . $this->variant->id, 'book', $this->order(fn () => app(ValuationService::class)->issue($this->variant, $this->warehouse, '3', allowNegative: true)));
    }

    public function test_an_advice_locks_all_stock_in_variant_order_before_the_audit_chain(): void {
        $orders = app(PurchaseOrderService::class);
        $order = $orders->createDraft($this->organization, Supplier::factory()->create(['organization_id' => $this->organization->id]), $this->warehouse);
        // Die höhere Variante steht zuerst in der Bestellung.
        $high = $orders->addLine($order, $this->otherArticle, '4', ['variant' => $this->other, 'unit_price' => '2']);
        $low = $orders->addLine($order, $this->article, '4', ['variant' => $this->variant, 'unit_price' => '2']);
        $orders->submit($order);
        $advice = app(AdviceService::class)->announce($order, [['line' => $high, 'qty' => '4'], ['line' => $low, 'qty' => '4']]);

        $seen = $this->order(fn () => app(AdviceService::class)->receive($advice));

        $this->assertSame(['stock:' . $this->variant->id, 'stock:' . $this->other->id], array_slice($seen, 0, 2), implode(' → ', $seen));
        $this->assertBefore('stock:' . $this->other->id, 'audit', $seen);
        // Der Bestellstatus wechselt genau einmal je Stufe, auch wenn die Zeilen ihre Bestellung schon geladen haben.
        $this->assertSame(1, $order->auditLogs()->where('event', 'updated')->get()->filter(fn ($log): bool => ($log->changes['after']['status'] ?? null) === 'partially_received')->count());
    }

    public function test_a_goods_receipt_with_a_new_lot_locks_the_stock_before_the_lot_is_audited(): void {
        $this->article->forceFill(['batch_required' => true])->save();
        $orders = app(PurchaseOrderService::class);
        $order = $orders->createDraft($this->organization, Supplier::factory()->create(['organization_id' => $this->organization->id]), $this->warehouse);
        $line = $orders->addLine($order, $this->article, '4', ['variant' => $this->variant, 'unit_price' => '2']);
        $orders->submit($order);

        $seen = $this->order(fn () => app(GoodsReceiptService::class)->receive($line->fresh() ?? $line, '4', lotNo: 'CH-9'));

        $this->assertBefore('stock:' . $this->variant->id, 'audit', $seen);
        $this->assertBefore('stock:' . $this->variant->id, 'lot', $seen);
    }

    public function test_the_reservation_of_an_order_locks_all_material_first(): void {
        app(ValuationService::class)->receipt($this->variant, $this->warehouse, '20', '2.00');
        app(ValuationService::class)->receipt($this->other, $this->warehouse, '20', '2.00');
        $order = $this->draftOrder();

        $seen = $this->order(fn () => app(ManufacturingOrderService::class)->release($order));

        $this->assertSame(['stock:' . $this->variant->id, 'stock:' . $this->other->id, 'audit'], array_values(array_intersect($seen, ['stock:' . $this->variant->id, 'stock:' . $this->other->id, 'audit'])));

        // Freigabe der Restreservierung ebenso.
        $seen = $this->order(fn () => app(ManufacturingInventoryService::class)->releaseRemainingReservations($order));
        $this->assertSame(['stock:' . $this->variant->id, 'stock:' . $this->other->id], array_slice($seen, 0, 2), implode(' → ', $seen));
    }

    public function test_a_report_locks_the_order_before_it_refers_to_it(): void {
        $order = $this->draftOrder();
        app(ManufacturingOrderService::class)->release($order);
        $seen = [];
        DB::listen(function (QueryExecuted $query) use (&$seen): void {
            $sql = str_replace('`', '"', strtolower($query->sql));
            if (preg_match('/^select \* from "manufacturing_orders" where/', $sql) === 1) {
                $seen[] = 'lock';
            } elseif (str_starts_with($sql, 'insert into "manufacturing_order_reports"')) {
                $seen[] = 'report';
            }
        });

        app(ManufacturingReportService::class)->report($order, '1', '1');

        $this->assertSame('lock', $seen[0]);
    }

    public function test_the_material_usage_locks_the_stock_before_its_audit_line(): void {
        app(ValuationService::class)->receipt($this->variant, $this->warehouse, '20', '2.00');
        $project = Project::create(['organization_id' => $this->organization->id, 'name' => 'Außendienst', 'status' => ProjectStatus::Active->value, 'created_by' => $this->admin->id]);
        $timesheet = $project->timesheets()->create(['organization_id' => $this->organization->id, 'user_id' => $this->admin->id, 'work_date' => Carbon::parse('2030-01-15')]);
        $material = Material::create(['organization_id' => $this->organization->id, 'article_id' => $this->article->id, 'name' => 'Dose', 'unit' => 'Stk', 'default_unit_price' => 3.5, 'is_active' => true]);
        $data = ['material_id' => $material->id, 'description' => 'Dose', 'quantity' => '3', 'unit' => 'Stk'];
        $recorder = app(MaterialUsageRecorder::class);
        $stock = 'stock:' . $this->variant->id;

        $usage = null;
        $seen = $this->order(function () use ($recorder, $timesheet, $data, &$usage): void {
            $usage = $recorder->record($timesheet, $data, $this->admin);
        });
        $this->assertBefore($stock, 'audit', $seen);
        // Der Stundenzettel des Tages entsteht erst dabei — auch seine Audit-Zeile steht hinter dem Bestand.
        $this->actingAs($this->admin);
        $this->assertBefore($stock, 'audit', $this->order(fn () => $recorder->recordForDay($this->admin, $project, Carbon::parse('2030-01-14')->toImmutable(), $data)));
        $this->assertBefore($stock, 'audit', $this->order(fn () => $recorder->update($usage, ['quantity' => '5'] + $data, $this->admin)));
        $this->assertBefore($stock, 'audit', $this->order(fn () => $recorder->deleteTimesheet($timesheet, $this->admin)));
    }

    public function test_the_approval_of_a_negative_issue_locks_the_stock_before_the_audit_chain(): void {
        $approvals = app(NegativeStockApproval::class);
        $requester = User::factory()->admin()->create(['organization_id' => $this->organization->id]);
        $request = $approvals->request($this->variant, $this->warehouse, EnteredQuantity::of($this->variant, '2', null), OwnershipType::Own, $requester);
        $step = Approval::query()->where('approvable_id', $request->id)->where('approvable_type', $request->getMorphClass())->sole();

        $this->assertBefore('stock:' . $this->variant->id, 'audit', $this->order(fn () => $approvals->decide($step, $this->admin, 'approved', null, null)));
    }

    public function test_a_return_locks_the_stock_before_the_return_is_audited(): void {
        $lot = $this->lot();
        $case = app(ClaimCaseService::class)->open($this->organization, $this->admin, ['title' => 'Defekt', 'source' => ClaimSource::Internal->value]);
        $rmas = app(ClaimRmaService::class);
        $rma = $rmas->announce($case, ['article_id' => $this->article->id, 'article_variant_id' => $this->variant->id, 'stock_lot_id' => $lot->id, 'qty' => '1']);
        $stock = 'stock:' . $this->variant->id;

        $this->assertBefore($stock, 'audit', $this->order(fn () => $rmas->receive($rma, $this->admin, ['warehouse_id' => $this->warehouse->id])));
        $seen = $this->order(fn () => $rmas->decideDisposition($rma->fresh() ?? $rma, $this->admin, ClaimRmaDisposition::Restock));
        $this->assertBefore($stock, 'lot', $seen);
        $this->assertBefore('lot', 'audit', $seen);
    }

    /** MVP-1944: zwei Eingänge verschiedener Zeilen sähen sonst beide nur die eigene als geliefert. */
    public function test_a_goods_receipt_locks_the_order_before_its_line(): void {
        $orders = app(PurchaseOrderService::class);
        $order = $orders->createDraft($this->organization, Supplier::factory()->create(['organization_id' => $this->organization->id]), $this->warehouse);
        $line = $orders->addLine($order, $this->article, '4', ['variant' => $this->variant, 'unit_price' => '2']);
        $orders->submit($order);
        $line = $line->fresh() ?? $line;
        $line->purchaseOrder;
        $seen = [];
        DB::listen(function (QueryExecuted $query) use (&$seen): void {
            if (preg_match('/^select \* from purchase_order(s|_lines) where purchase_order(s|_lines)\.id = \?/', str_replace(['`', '"'], '', strtolower($query->sql)), $match) === 1) {
                $seen[] = $match[1];
            }
        });

        app(GoodsReceiptService::class)->receive($line, '4');

        $this->assertSame(['s', '_lines'], array_slice($seen, 0, 2), implode(' → ', $seen));
        $this->assertSame('received', $order->fresh()?->status->value);
    }

    private function draftOrder(): ManufacturingOrder {
        $version = ProcedureTemplateVersion::factory()->create();
        // Die höhere Variante steht zuerst in der Stückliste.
        ProcedureMaterialRequirement::factory()->perUnit('2')->create(['procedure_template_version_id' => $version->id, 'article_id' => $this->otherArticle->id, 'position_code' => 'P1']);
        ProcedureMaterialRequirement::factory()->perUnit('2')->create(['procedure_template_version_id' => $version->id, 'article_id' => $this->article->id, 'position_code' => 'P2']);
        $product = Article::factory()->create(['organization_id' => $this->organization->id, 'default_procedure_template_version_id' => $version->id]);
        ArticleVariant::factory()->create(['organization_id' => $this->organization->id, 'article_id' => $product->id, 'is_default' => true, 'option_signature' => 'default']);

        return app(ManufacturingOrderService::class)->createDraft($this->organization, $product, null, '3', 'Stk', ['warehouse_id' => $this->warehouse->id]);
    }
}
