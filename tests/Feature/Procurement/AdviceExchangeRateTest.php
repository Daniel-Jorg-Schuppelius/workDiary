<?php
/*
 * Created on   : Wed Dec 02 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : AdviceExchangeRateTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Procurement;

use App\Enums\Procurement\AdviceStatus;
use App\Models\Accounting\AccountingExchangeRate;
use App\Models\Article\{Article, ArticleVariant};
use App\Models\Inventory\{StockMovement, Warehouse};
use App\Models\Platform\User;
use App\Models\Procurement\{PurchaseOrderAdvice, PurchaseOrderLine};
use App\Models\Supplier\Supplier;
use App\Services\Inventory\Contracts\{ExchangeRateSource, NullExchangeRateSource};
use App\Services\Inventory\ValuationService;
use App\Services\Procurement\{AdviceService, PurchaseOrderService};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/** Wareneingang aus dem Lieferavis mit Kurs am Eingang (MVP-1908). */
final class AdviceExchangeRateTest extends TestCase {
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

    public function test_the_rate_field_appears_per_currency_pair_with_the_monthly_rate(): void {
        $this->monthlyRate('USD', '1.250000');
        $foreign = $this->advice('USD', '3');
        $domestic = $this->advice('EUR', '3');

        $this->actingAs($this->teamlead)->get(route('purchase-orders.show', $foreign->purchaseOrder))
            ->assertOk()
            ->assertSee('name="exchange_rate[USD-EUR]"', false)
            ->assertSee(__('inventory.field.exchange_rate_for', ['from' => 'USD', 'to' => 'EUR']));
        $this->actingAs($this->teamlead)->get(route('purchase-orders.show', $domestic->purchaseOrder))
            ->assertOk()
            ->assertDontSee('name="exchange_rate[', false);
    }

    /** 3,00 USD / 1,20 = 2,50 EUR; Buch (10 × 2,00 + 5 × 2,50) / 15 = 2,1667. */
    public function test_a_named_rate_wins_over_the_monthly_rate(): void {
        app(ValuationService::class)->receipt($this->variant, $this->warehouse, '10', '2.00', 'EUR');
        $this->monthlyRate('USD', '2.000000');
        $advice = $this->advice('USD', '3');

        $this->receiveVia($advice, ['USD-EUR' => '1,2'])->assertSessionHas('success');

        $movement = $this->movement();
        $this->assertSame(['2.5000', 'EUR', '3.0000', 'USD', '1.200000'], [
            $movement->cost_unit?->getAmount(), $movement->currency?->value,
            $movement->foreign_unit_amount?->getAmount(), $movement->foreign_currency?->value, $movement->exchange_rate?->getValue(),
        ]);
        $this->assertSame('2.1667', \App\Models\Inventory\StockValuation::query()->where('article_variant_id', $this->variant->id)->sole()->avg_cost?->getAmount());
        $this->assertSame(AdviceStatus::Received, $advice->refresh()->status);
    }

    public function test_without_finance_the_rate_is_needed_and_books_once_named(): void {
        app()->bind(ExchangeRateSource::class, NullExchangeRateSource::class);
        $advice = $this->advice('USD', '3');

        $this->receiveVia($advice)->assertSessionHas('error');
        $this->assertSame(AdviceStatus::Announced, $advice->refresh()->status);
        $this->assertSame(0, StockMovement::query()->count());

        foreach (['0', '-1', 'abc'] as $invalid) {
            $this->receiveVia($advice, ['USD-EUR' => $invalid])->assertSessionHasErrors('exchange_rate.USD-EUR');
        }
        $this->receiveVia($advice, ['USD-EUR' => '1.5'])->assertSessionHas('success');
        $this->assertSame('2.0000', $this->movement()->cost_unit?->getAmount());
    }

    /** Ein Kurs für ein anderes Währungspaar gilt nicht. */
    public function test_a_rate_for_another_pair_is_ignored(): void {
        app()->bind(ExchangeRateSource::class, NullExchangeRateSource::class);
        $advice = $this->advice('USD', '3');

        $this->receiveVia($advice, ['CHF-EUR' => '0,95'])->assertSessionHas('error');
        $this->assertSame(0, StockMovement::query()->count());
    }

    public function test_without_a_rate_the_monthly_rate_still_applies(): void {
        $this->monthlyRate('USD', '1.250000');
        $advice = $this->advice('USD', '3');

        app(AdviceService::class)->receive($advice);

        // 3,00 / 1,25 = 2,40.
        $this->assertSame('2.4000', $this->movement()->cost_unit?->getAmount());
    }

    /**
     * @param array<string, string> $rates
     * @return \Illuminate\Testing\TestResponse<\Illuminate\Http\Response>
     */
    private function receiveVia(PurchaseOrderAdvice $advice, array $rates = []): \Illuminate\Testing\TestResponse {
        return $this->actingAs($this->teamlead)->post(route('purchase-orders.advices.receive', $advice), $rates === [] ? [] : ['exchange_rate' => $rates]);
    }

    private function monthlyRate(string $currency, string $rate): void {
        AccountingExchangeRate::query()->create(['organization_id' => $this->organization->id, 'currency' => $currency, 'period' => '2027-03-01', 'rate' => $rate, 'source' => 'Test']);
    }

    private function advice(string $currency, string $unitPrice): PurchaseOrderAdvice {
        $orders = app(PurchaseOrderService::class);
        $order = $orders->createDraft($this->organization, $this->supplier, $this->warehouse, ['currency' => $currency]);
        $line = $orders->addLine($order, $this->article, '5', ['variant' => $this->variant, 'unit_price' => $unitPrice]);
        $orders->submit($order);

        return app(AdviceService::class)->announce($order->refresh(), [['line' => PurchaseOrderLine::query()->findOrFail($line->id), 'qty' => '5']]);
    }

    private function movement(): StockMovement {
        return StockMovement::query()->where('article_variant_id', $this->variant->id)->orderByDesc('id')->firstOrFail();
    }
}
