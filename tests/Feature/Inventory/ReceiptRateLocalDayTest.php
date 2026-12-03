<?php
/*
 * Created on   : Thu Dec 03 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ReceiptRateLocalDayTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use App\Enums\Inventory\OwnershipType;
use App\Models\Accounting\AccountingExchangeRate;
use App\Models\Article\{Article, ArticleVariant};
use App\Models\Inventory\{StockMovement, Warehouse};
use App\Models\Platform\User;
use App\Models\Supplier\Supplier;
use App\Services\Inventory\{InventoryValuationManager, ManualStockReceipt};
use App\Services\Procurement\{GoodsReceiptService, PurchaseOrderService};
use CommonToolkit\Enums\CurrencyCode;
use CommonToolkit\ValueObjects\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Kurs am Wareneingang nach dem Ortstag (MVP-1943): In der ersten Nacht des Monats gilt schon der Kurs des neuen
 * Monats — im Sommer um 22:30 Uhr UTC (Berlin 00:30), im Winter um 23:30 Uhr UTC.
 */
final class ReceiptRateLocalDayTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $teamlead;

    private Article $article;

    private ArticleVariant $variant;

    private Warehouse $warehouse;

    protected function setUp(): void {
        parent::setUp();
        $this->travelTo('2027-06-15 10:00:00');
        $this->setUpOrganization(['timezone' => 'Europe/Berlin']);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->organization->id);
        $this->teamlead = User::factory()->teamleitung()->create(['organization_id' => $this->organization->id]);
        $this->warehouse = Warehouse::factory()->create(['organization_id' => $this->organization->id]);
        $this->article = Article::factory()->create(['organization_id' => $this->organization->id, 'base_unit' => 'Stk', 'currency' => 'EUR']);
        $this->variant = ArticleVariant::factory()->create([
            'organization_id' => $this->organization->id, 'article_id' => $this->article->id,
            'is_default' => true, 'option_signature' => 'default', 'currency' => 'EUR',
        ]);
        foreach (['2027-06-01' => '2.000000', '2027-07-01' => '1.250000', '2027-12-01' => '2.500000', '2028-01-01' => '1.600000'] as $period => $rate) {
            AccountingExchangeRate::query()->create(['organization_id' => $this->organization->id, 'currency' => 'USD', 'period' => $period, 'rate' => $rate, 'source' => 'Test']);
        }
    }

    /** @return list<string|null> Einstand und Kurs der letzten Bewegung */
    private function receive(): array {
        $this->actingAs($this->teamlead)->post(route('inventory.movements.store'), [
            'warehouse' => $this->warehouse->sqid, 'variant' => $this->variant->sqid, 'movement' => 'receipt', 'qty' => '1',
            'ownership' => OwnershipType::Own->value, 'unit_cost' => '5', 'cost_currency' => 'USD',
        ])->assertSessionHas('success');
        $movement = StockMovement::query()->where('article_variant_id', $this->variant->id)->orderByDesc('id')->firstOrFail();

        return [$movement->cost_unit?->getAmount(), $movement->exchange_rate?->getValue()];
    }

    public function test_the_manual_receipt_takes_the_rate_of_the_local_month(): void {
        // 5,00 USD: im Juni / 2,0 = 2,50; im Juli / 1,25 = 4,00; im Dezember / 2,5 = 2,00; im Januar / 1,6 = 3,125.
        $this->travelTo('2027-06-30 21:30:00');
        $this->assertSame(['2.5000', '2.000000'], $this->receive());
        $this->travelTo('2027-06-30 22:30:00');
        $this->assertSame(['4.0000', '1.250000'], $this->receive());
        $this->travelTo('2027-12-31 22:30:00');
        $this->assertSame(['2.0000', '2.500000'], $this->receive());
        $this->travelTo('2027-12-31 23:30:00');
        $this->assertSame(['3.1250', '1.600000'], $this->receive());
    }

    public function test_the_estimate_and_the_goods_receipt_take_it_too(): void {
        $this->variant->update(['purchase_price' => '5.0000', 'currency' => 'USD']);
        $orders = app(PurchaseOrderService::class);
        $order = $orders->createDraft($this->organization, Supplier::factory()->create(['organization_id' => $this->organization->id]), $this->warehouse, ['currency' => 'USD']);
        $line = $orders->addLine($order, $this->article, '5', ['variant' => $this->variant, 'unit_price' => '5']);
        $orders->submit($order);

        $this->travelTo('2027-06-30 22:30:00');
        $this->assertSame('1.250000', app(GoodsReceiptService::class)->conversions($order->refresh())[(int) $line->id]['rate']?->getValue(), 'Vorgabe im Kursfeld');
        $movement = app(GoodsReceiptService::class)->receive($line->refresh(), '1', actorUserId: $this->teamlead->id);
        $this->assertSame(['4.0000', '1.250000'], [$movement->cost_unit?->getAmount(), $movement->exchange_rate?->getValue()]);

        $variant = $this->variant->refresh();
        $purchase = $variant->effectivePurchasePrice();
        $this->assertInstanceOf(Money::class, $purchase);
        $this->assertSame(CurrencyCode::USDollar, $purchase->getCurrency());
        $strategy = app(InventoryValuationManager::class)->forVariant($variant, $this->organization);
        $this->assertSame('4.0000', app(ManualStockReceipt::class)->defaultUnitCost($strategy, $variant, $this->warehouse, $this->organization)->getAmount(), 'Schätzung für Inventur und Nachtrag');
    }
}
