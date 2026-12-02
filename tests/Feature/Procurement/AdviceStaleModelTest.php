<?php
/*
 * Created on   : Mon Nov 30 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : AdviceStaleModelTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace Tests\Feature\Procurement;

use App\Enums\Inventory\StockState;
use App\Enums\Procurement\AdviceStatus;
use App\Models\Article\{Article, ArticleVariant};
use App\Models\Inventory\Warehouse;
use App\Models\Platform\User;
use App\Models\Procurement\{PurchaseOrderAdvice, PurchaseOrderLine};
use App\Models\Supplier\Supplier;
use App\Services\Inventory\InventoryLedger;
use App\Services\Procurement\{AdviceService, PurchaseOrderService};
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Ein Lieferavis wird gesperrt neu gelesen (MVP-1895): der Wareneingang ist nur einmal buchbar, auch mit veraltetem
 * Modell, und ein gebuchtes Avis lässt sich nicht stornieren.
 */
final class AdviceStaleModelTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private Warehouse $warehouse;

    private ArticleVariant $variant;

    private PurchaseOrderLine $line;

    private PurchaseOrderAdvice $advice;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        $supplier = Supplier::factory()->create(['organization_id' => $this->organization->id]);
        $this->warehouse = Warehouse::factory()->create(['organization_id' => $this->organization->id]);
        $article = Article::factory()->create(['organization_id' => $this->organization->id, 'base_unit' => 'Stk']);
        $this->variant = ArticleVariant::factory()->create(['organization_id' => $this->organization->id, 'article_id' => $article->id, 'is_default' => true, 'option_signature' => 'default']);

        $orders = app(PurchaseOrderService::class);
        $order = $orders->createDraft($this->organization, $supplier, $this->warehouse);
        $this->line = $orders->addLine($order, $article, '10', ['unit_price' => '2']);
        $orders->submit($order);
        $this->advice = app(AdviceService::class)->announce($order, [['line' => $this->line, 'qty' => '4']], ['reference' => 'ASN-1']);
    }

    private function physical(): string {
        return app(InventoryLedger::class)->balance($this->variant, $this->warehouse, StockState::Physical);
    }

    public function test_a_second_receipt_with_a_stale_advice_books_nothing(): void {
        $first = PurchaseOrderAdvice::query()->findOrFail($this->advice->id);
        $second = PurchaseOrderAdvice::query()->findOrFail($this->advice->id);

        app(AdviceService::class)->receive($first);
        try {
            app(AdviceService::class)->receive($second);
            $this->fail('Der Wareneingang des Avis wurde zweimal gebucht.');
        } catch (RuntimeException $e) {
            $this->assertSame(__('procurement.advice.error.not_open'), $e->getMessage());
        }

        $this->assertSame('4.0000', $this->physical());
        $this->assertSame('4.0000', $this->line->fresh()?->received_qty?->getNumericValue());
    }

    public function test_a_received_advice_cannot_be_cancelled_even_with_a_stale_model(): void {
        $stale = PurchaseOrderAdvice::query()->findOrFail($this->advice->id);
        app(AdviceService::class)->receive($this->advice);

        try {
            app(AdviceService::class)->cancel($stale);
            $this->fail('Ein gebuchtes Avis wurde storniert.');
        } catch (RuntimeException $e) {
            $this->assertSame(__('procurement.advice.error.received_no_cancel'), $e->getMessage());
        }
        $this->assertSame(AdviceStatus::Received, $this->advice->fresh()?->status);
    }

    public function test_a_cancelled_advice_is_not_received_with_a_stale_model(): void {
        $stale = PurchaseOrderAdvice::query()->findOrFail($this->advice->id);
        app(AdviceService::class)->cancel($this->advice);
        $this->assertSame(AdviceStatus::Cancelled, $this->advice->fresh()?->status);

        try {
            app(AdviceService::class)->receive($stale);
            $this->fail('Ein storniertes Avis wurde gebucht.');
        } catch (RuntimeException $e) {
            $this->assertSame(__('procurement.advice.error.not_open'), $e->getMessage());
        }
        $this->assertSame('0.0000', $this->physical());

        // Erneutes Stornieren bleibt ohne Wirkung und ohne Fehler.
        $this->assertSame(AdviceStatus::Cancelled, app(AdviceService::class)->cancel($stale)->status);
    }

    public function test_the_page_reports_that_a_received_advice_cannot_be_cancelled(): void {
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->organization->id);
        $admin = User::factory()->admin()->create(['organization_id' => $this->organization->id]);

        $this->actingAs($admin)->post(route('purchase-orders.advices.receive', $this->advice))->assertSessionHas('success');
        $this->actingAs($admin)->post(route('purchase-orders.advices.receive', $this->advice))
            ->assertSessionHas('error', __('procurement.advice.error.not_open'));
        $this->actingAs($admin)->post(route('purchase-orders.advices.cancel', $this->advice))
            ->assertSessionHas('error', __('procurement.advice.error.received_no_cancel'));

        $this->assertSame([AdviceStatus::Received, '4.0000'], [$this->advice->fresh()?->status, $this->physical()]);
    }
}
