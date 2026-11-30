<?php
/*
 * Created on   : Mon Nov 30 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ForeignCurrencyReceiptTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use App\Enums\Inventory\OwnershipType;
use App\Models\Accounting\AccountingExchangeRate;
use App\Models\Article\{Article, ArticleVariant};
use App\Models\Inventory\{StockMovement, StockValuation, StockValuationLayer, Warehouse};
use App\Models\Procurement\PurchaseOrderLine;
use App\Models\Supplier\Supplier;
use App\Services\Inventory\Contracts\{ExchangeRateSource, NullExchangeRateSource};
use App\Services\Inventory\{EnteredQuantity, FifoValuationService, ManualStockReceipt, ValuationService};
use App\Services\Procurement\{GoodsReceiptService, PurchaseOrderService};
use App\Settings\SettingsRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Wareneingang in Fremdwährung (MVP-1874): der Einstand geht zum Monatskurs des
 * Buchungstags in der Währung des Bewertungsbuchs ein, Einstand in Belegwährung
 * und Kurs stehen an der Bewegung. Ohne Kurs wird nichts gebucht.
 */
final class ForeignCurrencyReceiptTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private Supplier $supplier;

    private Article $article;

    private ArticleVariant $variant;

    private Warehouse $warehouse;

    protected function setUp(): void {
        parent::setUp();
        $this->travelTo('2027-03-15 10:00:00');
        $this->setUpOrganization();
        $this->supplier = Supplier::factory()->create(['organization_id' => $this->organization->id]);
        $this->warehouse = Warehouse::factory()->create(['organization_id' => $this->organization->id]);
        $this->article = Article::factory()->create(['organization_id' => $this->organization->id, 'base_unit' => 'Stk']);
        $this->variant = ArticleVariant::factory()->create([
            'organization_id' => $this->organization->id, 'article_id' => $this->article->id,
            'is_default' => true, 'option_signature' => 'default',
        ]);
    }

    /** Kurs wie vom BMF: Einheiten der Fremdwährung je Euro. */
    private function rate(string $currency, string $rate, string $month = '2027-03-01'): void {
        AccountingExchangeRate::query()->create(['organization_id' => $this->organization->id, 'currency' => $currency, 'period' => $month, 'rate' => $rate, 'source' => 'Test']);
    }

    private function orderLine(string $currency, string $unitPrice, string $qty = '5'): PurchaseOrderLine {
        $orders = app(PurchaseOrderService::class);
        $order = $orders->createDraft($this->organization, $this->supplier, $this->warehouse, ['currency' => $currency]);
        $line = $orders->addLine($order, $this->article, $qty, ['variant' => $this->variant, 'unit_price' => $unitPrice]);
        $orders->submit($order);

        return $line;
    }

    private function book(): StockValuation {
        return StockValuation::query()->where('article_variant_id', $this->variant->id)->where('warehouse_id', $this->warehouse->id)->sole();
    }

    public function test_a_foreign_order_is_received_at_the_rate_of_the_posting_month(): void {
        app(ValuationService::class)->receipt($this->variant, $this->warehouse, '10', '2.00', 'EUR');
        $this->rate('USD', '1.250000');
        // Der Kurs eines anderen Monats zählt nicht.
        $this->rate('USD', '2.000000', '2027-02-01');

        $movement = app(GoodsReceiptService::class)->receive($this->orderLine('USD', '3'), '5');

        // 3,00 USD / 1,25 = 2,40 EUR; Buch (10 × 2,00 + 5 × 2,40) / 15 = 2,1333.
        $movement->refresh();
        $this->assertSame(['2.4000', '12.0000', 'EUR'], [$movement->cost_unit?->getAmount(), $movement->cost_total?->getAmount(), $movement->currency?->value]);
        $this->assertSame(['3.0000', 'USD', '1.250000'], [$movement->foreign_unit_amount?->getAmount(), $movement->foreign_currency?->value, $movement->exchange_rate?->getValue()]);
        $this->assertSame(['15.0000', '2.1333', 'EUR'], [bcadd((string) $this->book()->qty_on_hand, '0', 4), $this->book()->avg_cost?->getAmount(), $this->book()->currency->value]);
    }

    public function test_without_a_rate_nothing_is_posted_and_the_message_names_where_to_maintain_it(): void {
        app(ValuationService::class)->receipt($this->variant, $this->warehouse, '10', '2.00', 'EUR');
        $line = $this->orderLine('USD', '3');

        try {
            app(GoodsReceiptService::class)->receive($line, '5');
            $this->fail('Der Eingang wurde ohne Kurs gebucht.');
        } catch (RuntimeException $e) {
            $this->assertSame(__('inventory.error.exchange_rate_missing', ['currency' => 'USD', 'book' => 'EUR', 'month' => '03/2027']), $e->getMessage());
            $this->assertStringContainsString(__('accounting.exchange_rates.title'), $e->getMessage());
        }

        $this->assertSame(['10.0000', '2.0000'], [bcadd((string) $this->book()->qty_on_hand, '0', 4), $this->book()->avg_cost?->getAmount()]);
        $this->assertSame('0.0000', $line->fresh()->received_qty?->getNumericValue());
        $this->assertSame(1, StockMovement::query()->where('article_variant_id', $this->variant->id)->count());
    }

    public function test_an_empty_book_takes_the_currency_of_the_organization_not_of_the_order(): void {
        $this->rate('USD', '1.082300');

        $movement = app(GoodsReceiptService::class)->receive($this->orderLine('USD', '1'), '5');

        // 1,00 / 1,0823 = 0,92395… → 0,9240; vorher wäre das leere Buch in USD geführt worden.
        $this->assertSame(['0.9240', '4.6200', 'EUR'], [$movement->cost_unit?->getAmount(), $movement->cost_total?->getAmount(), $this->book()->currency->value]);
    }

    public function test_fifo_layers_carry_the_converted_cost(): void {
        app(SettingsRegistry::class)->setServiceManaged('inventory.valuation_method', 'fifo', $this->organization);
        $this->organization->refresh();
        app(FifoValuationService::class)->receipt($this->variant, $this->warehouse, '2', '2.00', 'EUR');
        $this->rate('CHF', '0.950000');

        $movement = app(GoodsReceiptService::class)->receive($this->orderLine('CHF', '1.90'), '5');

        // 1,90 CHF / 0,95 = 2,00 EUR.
        $layer = StockValuationLayer::query()->where('source_movement_id', $movement->id)->sole();
        $this->assertSame(['2.0000', 'EUR', '5.0000'], [$layer->unit_cost?->getAmount(), $layer->currency->value, bcadd((string) $layer->qty_remaining, '0', 4)]);
        $this->assertSame(['1.9000', 'CHF', '0.950000'], [$movement->foreign_unit_amount?->getAmount(), $movement->foreign_currency?->value, $movement->exchange_rate?->getValue()]);
    }

    public function test_a_book_in_another_currency_than_the_base_is_reached_through_both_rates(): void {
        // Altbuch in CHF mit Bestand: es behält seine Währung, umgerechnet wird USD → EUR → CHF.
        app(ValuationService::class)->receipt($this->variant, $this->warehouse, '10', '2.00', 'CHF');
        $this->rate('USD', '1.200000');
        $this->rate('CHF', '0.960000');

        $movement = app(GoodsReceiptService::class)->receive($this->orderLine('USD', '3'), '5');

        // 1,2 USD je EUR, 0,96 CHF je EUR → 1,25 USD je CHF; 3,00 / 1,25 = 2,40 CHF.
        $this->assertSame(['2.4000', 'CHF', '1.250000'], [$movement->cost_unit?->getAmount(), $movement->currency?->value, $movement->exchange_rate?->getValue()]);
        $this->assertSame('CHF', $this->book()->currency->value);
    }

    public function test_an_order_in_book_currency_is_posted_unchanged_and_without_conversion(): void {
        $movement = app(GoodsReceiptService::class)->receive($this->orderLine('EUR', '3'), '5');

        $this->assertSame(['3.0000', 'EUR'], [$movement->cost_unit?->getAmount(), $movement->currency?->value]);
        $this->assertNull($movement->foreign_unit_amount);
        $this->assertNull($movement->exchange_rate);
    }

    public function test_the_manual_receipt_converts_a_foreign_purchase_price_or_refuses_without_a_rate(): void {
        $this->variant->forceFill(['currency' => 'USD', 'purchase_price' => '5.00'])->save();
        $receipts = app(ManualStockReceipt::class);
        $entered = EnteredQuantity::of($this->variant, '4', null);

        try {
            $receipts->book($this->variant, $this->warehouse, $entered);
            $this->fail('Der Einkaufspreis in USD ging ohne Kurs ins Buch.');
        } catch (RuntimeException $e) {
            $this->assertSame(__('inventory.error.exchange_rate_missing', ['currency' => 'USD', 'book' => 'EUR', 'month' => '03/2027']), $e->getMessage());
        }
        $this->assertSame(0, StockMovement::query()->where('article_variant_id', $this->variant->id)->count());

        // Ein erfasster Preis steht in der Währung des Buchs und braucht keinen Kurs.
        $typed = $receipts->book($this->variant, $this->warehouse, $entered, OwnershipType::Own, '4,00');
        $this->assertSame(['4.0000', 'EUR'], [$typed->cost_unit?->getAmount(), $typed->currency?->value]);
        $this->assertNull($typed->foreign_unit_amount);

        $this->rate('USD', '1.250000');
        $converted = $receipts->book($this->variant, $this->warehouse, $entered);
        $this->assertSame(['4.0000', 'EUR', '5.0000', 'USD', '1.250000'], [
            $converted->cost_unit?->getAmount(), $converted->currency?->value,
            $converted->foreign_unit_amount?->getAmount(), $converted->foreign_currency?->value, $converted->exchange_rate?->getValue(),
        ]);
    }

    public function test_the_estimate_for_stocktake_and_alignment_never_fails_on_a_missing_rate(): void {
        $average = app(ValuationService::class);
        $average->receipt($this->variant, $this->warehouse, '4', '1.75', 'EUR');
        $this->variant->forceFill(['currency' => 'USD', 'purchase_price' => '5.00'])->save();
        $receipts = app(ManualStockReceipt::class);

        $this->assertSame('1.7500 EUR', (string) $receipts->defaultUnitCost($average, $this->variant, $this->warehouse, $this->organization));

        $this->rate('USD', '1.250000');
        $this->assertSame('4.0000 EUR', (string) $receipts->defaultUnitCost($average, $this->variant, $this->warehouse, $this->organization));
    }

    public function test_without_the_finance_binding_a_foreign_receipt_is_refused(): void {
        $this->rate('USD', '1.250000');
        app()->bind(ExchangeRateSource::class, NullExchangeRateSource::class);

        $this->expectExceptionMessage(__('inventory.error.exchange_rate_missing', ['currency' => 'USD', 'book' => 'EUR', 'month' => '03/2027']));
        app(GoodsReceiptService::class)->receive($this->orderLine('USD', '3'), '5');
    }
}
