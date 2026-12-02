<?php
/*
 * Created on   : Mon Nov 30 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ReceiptExchangeRateTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use App\Enums\Inventory\OwnershipType;
use App\Models\Accounting\AccountingExchangeRate;
use App\Models\Article\{Article, ArticleVariant};
use App\Models\Inventory\{StockMovement, StockValuation, Warehouse};
use App\Models\Platform\User;
use App\Models\Procurement\PurchaseOrderLine;
use App\Models\Supplier\Supplier;
use App\Services\Inventory\Contracts\{ExchangeRateSource, NullExchangeRateSource};
use App\Services\Inventory\ValuationService;
use App\Services\Procurement\PurchaseOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Währung und Kurs am Eingang (MVP-1887): der manuelle Eingang nennt die Währung seines Einstandspreises, beide
 * Eingänge einen Kurs. Der genannte Kurs gilt vor dem Monatskurs und steht an der Bewegung; ohne Kurs aus Feld und
 * Quelle wird nichts gebucht.
 */
final class ReceiptExchangeRateTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $teamlead;

    private Supplier $supplier;

    private Article $article;

    private ArticleVariant $variant;

    private Warehouse $warehouse;

    protected function setUp(): void {
        parent::setUp();
        $this->travelTo('2027-03-15 10:00:00');
        $this->setUpOrganization();
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->organization->id);
        $this->teamlead = User::factory()->teamleitung()->create(['organization_id' => $this->organization->id]);
        $this->supplier = Supplier::factory()->create(['organization_id' => $this->organization->id]);
        $this->warehouse = Warehouse::factory()->create(['organization_id' => $this->organization->id]);
        $this->article = Article::factory()->create(['organization_id' => $this->organization->id, 'base_unit' => 'Stk', 'currency' => 'EUR']);
        $this->variant = ArticleVariant::factory()->create([
            'organization_id' => $this->organization->id, 'article_id' => $this->article->id,
            'is_default' => true, 'option_signature' => 'default', 'currency' => 'EUR',
        ]);
    }

    private function monthlyRate(string $currency, string $rate): void {
        AccountingExchangeRate::query()->create(['organization_id' => $this->organization->id, 'currency' => $currency, 'period' => '2027-03-01', 'rate' => $rate, 'source' => 'Test']);
    }

    private function withoutFinance(): void {
        app()->bind(ExchangeRateSource::class, NullExchangeRateSource::class);
    }

    /**
     * @param array<string, mixed> $overrides
     * @return \Illuminate\Testing\TestResponse<\Illuminate\Http\Response>
     */
    private function manual(array $overrides = []): \Illuminate\Testing\TestResponse {
        return $this->actingAs($this->teamlead)->post(route('inventory.movements.store'), array_merge([
            'warehouse' => $this->warehouse->sqid,
            'variant' => $this->variant->sqid,
            'movement' => 'receipt',
            'qty' => '4',
            'ownership' => OwnershipType::Own->value,
        ], $overrides));
    }

    private function orderLine(string $currency, string $unitPrice): PurchaseOrderLine {
        $orders = app(PurchaseOrderService::class);
        $order = $orders->createDraft($this->organization, $this->supplier, $this->warehouse, ['currency' => $currency]);
        $line = $orders->addLine($order, $this->article, '5', ['variant' => $this->variant, 'unit_price' => $unitPrice]);
        $orders->submit($order);

        return $line;
    }

    private function movement(): StockMovement {
        return StockMovement::query()->where('article_variant_id', $this->variant->id)->orderByDesc('id')->firstOrFail();
    }

    /** @return list<string|null> */
    private function conversionOf(StockMovement $movement): array {
        return [
            $movement->cost_unit?->getAmount(), $movement->currency?->value,
            $movement->foreign_unit_amount?->getAmount(), $movement->foreign_currency?->value, $movement->exchange_rate?->getValue(),
        ];
    }

    public function test_the_manual_receipt_takes_currency_and_rate_without_any_finance_module(): void {
        $this->withoutFinance();

        $this->manual(['unit_cost' => '5,00', 'cost_currency' => 'USD', 'exchange_rate' => '1,25'])
            ->assertRedirect()->assertSessionHas('success');

        // 5,00 USD / 1,25 USD je EUR = 4,00 EUR.
        $this->assertSame(['4.0000', 'EUR', '5.0000', 'USD', '1.250000'], $this->conversionOf($this->movement()));
        $book = StockValuation::query()->where('article_variant_id', $this->variant->id)->sole();
        $this->assertSame(['4.0000', 'EUR'], [$book->avg_cost?->getAmount(), $book->currency->value]);
    }

    public function test_the_named_rate_wins_over_the_monthly_rate_and_an_empty_field_takes_the_monthly_rate(): void {
        $this->monthlyRate('USD', '2.000000');

        $this->manual(['unit_cost' => '5', 'cost_currency' => 'USD', 'exchange_rate' => '1.0823'])->assertSessionHas('success');
        // 5,00 / 1,0823 = 4,61979… → 4,6198.
        $this->assertSame(['4.6198', 'EUR', '5.0000', 'USD', '1.082300'], $this->conversionOf($this->movement()));

        $this->manual(['unit_cost' => '5', 'cost_currency' => 'USD'])->assertSessionHas('success');
        $this->assertSame(['2.5000', 'EUR', '5.0000', 'USD', '2.000000'], $this->conversionOf($this->movement()));
    }

    public function test_without_a_rate_from_field_and_source_nothing_is_posted_and_the_message_names_the_field(): void {
        $this->withoutFinance();

        $response = $this->manual(['unit_cost' => '5', 'cost_currency' => 'USD']);

        $response->assertSessionHas('error', __('inventory.error.exchange_rate_missing', ['currency' => 'USD', 'book' => 'EUR', 'month' => '03/2027']));
        $this->assertStringContainsString('„' . __('inventory.field.exchange_rate') . '“', (string) session('error'));
        $this->assertSame(0, StockMovement::query()->where('article_variant_id', $this->variant->id)->count());
    }

    public function test_a_price_in_book_currency_ignores_the_rate(): void {
        $this->manual(['unit_cost' => '5', 'cost_currency' => 'EUR', 'exchange_rate' => '1,25'])->assertSessionHas('success');
        $this->assertSame(['5.0000', 'EUR', null, null, null], $this->conversionOf($this->movement()));

        // Ohne Währung gilt die des Buchs.
        $this->manual(['unit_cost' => '6', 'exchange_rate' => '1,25'])->assertSessionHas('success');
        $this->assertSame(['6.0000', 'EUR', null, null, null], $this->conversionOf($this->movement()));
    }

    public function test_the_rate_must_be_greater_than_zero_and_the_currency_a_known_code(): void {
        foreach (['0', '-1,2', '0,0000001', 'abc'] as $rate) {
            $this->manual(['unit_cost' => '5', 'cost_currency' => 'USD', 'exchange_rate' => $rate])->assertSessionHasErrors('exchange_rate');
        }
        $this->manual(['unit_cost' => '5', 'cost_currency' => 'XXL'])->assertSessionHasErrors('cost_currency');
        $this->assertSame(0, StockMovement::query()->where('article_variant_id', $this->variant->id)->count());
    }

    public function test_the_rate_applies_to_the_purchase_price_only_in_the_currency_it_was_named_for(): void {
        $this->withoutFinance();
        $this->variant->forceFill(['currency' => 'USD', 'purchase_price' => '5.00'])->save();

        // Kurs für CHF genannt, der Einkaufspreis steht in USD: kein Kurs für USD.
        $this->manual(['cost_currency' => 'CHF', 'exchange_rate' => '0,95'])->assertSessionHas('error');
        $this->assertSame(0, StockMovement::query()->where('article_variant_id', $this->variant->id)->count());

        $this->manual(['cost_currency' => 'USD', 'exchange_rate' => '1,25'])->assertSessionHas('success');
        $this->assertSame(['4.0000', 'EUR', '5.0000', 'USD', '1.250000'], $this->conversionOf($this->movement()));
    }

    public function test_the_stock_page_offers_currency_and_rate(): void {
        $this->actingAs($this->teamlead)->get(route('inventory.stock', ['warehouse' => $this->warehouse->sqid]))
            ->assertOk()
            ->assertSee('name="cost_currency"', false)
            ->assertSee('name="exchange_rate"', false)
            ->assertSee(__('inventory.field.cost_currency_book'));
    }

    public function test_the_goods_receipt_shows_the_rate_field_only_for_a_foreign_order_and_prefills_the_monthly_rate(): void {
        $this->monthlyRate('USD', '1.250000');
        $foreign = $this->orderLine('USD', '3');
        $domestic = $this->orderLine('EUR', '3');
        $label = __('inventory.field.exchange_rate_for', ['from' => 'USD', 'to' => 'EUR']);

        $this->actingAs($this->teamlead)->get(route('purchase-orders.show', $foreign->purchaseOrder))
            ->assertOk()->assertSee('name="exchange_rate"', false)->assertSee($label)->assertSee('value="1,25"', false);
        $this->actingAs($this->teamlead)->get(route('purchase-orders.show', $domestic->purchaseOrder))
            ->assertOk()->assertDontSee('name="exchange_rate"', false);
    }

    public function test_the_rate_field_of_the_goods_receipt_is_empty_without_a_monthly_rate(): void {
        $this->withoutFinance();
        $line = $this->orderLine('USD', '3');

        $this->actingAs($this->teamlead)->get(route('purchase-orders.show', $line->purchaseOrder))
            ->assertOk()->assertSee('name="exchange_rate"', false)->assertDontSee('value="1,25"', false);
    }

    public function test_a_rate_named_at_the_goods_receipt_wins_over_the_monthly_rate(): void {
        app(ValuationService::class)->receipt($this->variant, $this->warehouse, '10', '2.00', 'EUR');
        $this->monthlyRate('USD', '2.000000');
        $line = $this->orderLine('USD', '3');

        $this->actingAs($this->teamlead)->post(route('purchase-orders.receive', $line->purchaseOrder), [
            'line' => $line->sqid, 'qty' => '5', 'exchange_rate' => '1,2',
        ])->assertSessionHas('success');

        // 3,00 USD / 1,20 = 2,50 EUR; Buch (10 × 2,00 + 5 × 2,50) / 15 = 2,1667.
        $this->assertSame(['2.5000', 'EUR', '3.0000', 'USD', '1.200000'], $this->conversionOf($this->movement()));
        $book = StockValuation::query()->where('article_variant_id', $this->variant->id)->sole();
        $this->assertSame(['15.0000', '2.1667'], [bcadd((string) $book->qty_on_hand, '0', 4), $book->avg_cost?->getAmount()]);
    }

    public function test_the_goods_receipt_books_with_a_named_rate_without_finance_and_refuses_without_one(): void {
        $this->withoutFinance();
        $line = $this->orderLine('USD', '3');
        $url = route('purchase-orders.receive', $line->purchaseOrder);

        $this->actingAs($this->teamlead)->post($url, ['line' => $line->sqid, 'qty' => '2'])
            ->assertSessionHas('error', __('inventory.error.exchange_rate_missing', ['currency' => 'USD', 'book' => 'EUR', 'month' => '03/2027']));
        $this->assertSame('0.0000', $line->fresh()->received_qty?->getNumericValue());

        $this->actingAs($this->teamlead)->post($url, ['line' => $line->sqid, 'qty' => '2', 'exchange_rate' => '0'])
            ->assertSessionHasErrors('exchange_rate');

        $this->actingAs($this->teamlead)->post($url, ['line' => $line->sqid, 'qty' => '2', 'exchange_rate' => '1.5'])
            ->assertSessionHas('success');
        $this->assertSame(['2.0000', 'EUR', '3.0000', 'USD', '1.500000'], $this->conversionOf($this->movement()));
        $this->assertSame('2.0000', $line->fresh()->received_qty?->getNumericValue());
    }
}
