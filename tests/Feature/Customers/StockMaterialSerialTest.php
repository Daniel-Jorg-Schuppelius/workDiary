<?php
/*
 * Created on   : Wed Dec 02 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : StockMaterialSerialTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Customers;

use App\Enums\Claims\{ClaimRmaDisposition, ClaimSource};
use App\Enums\Inventory\{SerialSource, SerialStatus};
use App\Enums\Manufacturing\{DeliveryFacturationStatus, DeliveryStockStatus};
use App\Models\Article\{Article, ArticleVariant};
use App\Models\Customer\Customer;
use App\Models\Inventory\{StockDelivery, StockMovement, StockSerial, StockValuation, Warehouse};
use App\Models\Material\MaterialCostAllocation;
use App\Models\Platform\User;
use App\Services\Claims\{ClaimCaseService, ClaimRmaService, PortalReturnService};
use App\Services\Inventory\{CustomerStockAllocationService, InventoryLedger, LotService, RecallService, SerialService, ValuationService};
use App\Support\MorphMap;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/** MVP-1937: die Lagerentnahme für einen Kunden nennt die Seriennummern, und die Rückbuchung holt genau sie zurück. */
final class StockMaterialSerialTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $admin;

    private Customer $customer;

    private Article $article;

    private ArticleVariant $variant;

    private Warehouse $warehouse;

    private CustomerStockAllocationService $service;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        config(['license.feature_overrides' => ['module.lager' => true]]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->organization->id);
        $this->admin = User::factory()->admin()->create(['organization_id' => $this->organization->id]);
        $this->customer = Customer::factory()->create(['organization_id' => $this->organization->id, 'created_by' => $this->admin->id, 'currency' => 'EUR']);
        $this->article = Article::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Router', 'base_unit' => 'Stk', 'currency' => 'EUR', 'serial_required' => true]);
        $this->variant = ArticleVariant::factory()->create(['organization_id' => $this->organization->id, 'article_id' => $this->article->id, 'is_default' => true, 'sku' => 'R-1', 'currency' => 'EUR']);
        $this->warehouse = Warehouse::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Hauptlager', 'is_default' => true, 'active' => true]);
        app(ValuationService::class)->receipt($this->variant, $this->warehouse, '5', '20');
        $this->service = app(CustomerStockAllocationService::class);
    }

    private function inStock(string $no): StockSerial {
        return app(SerialService::class)->register($this->variant, $no, SerialSource::Purchased, $this->warehouse);
    }

    /** @param array<string, mixed> $data */
    private function issue(array $data): \Illuminate\Testing\TestResponse {
        return $this->actingAs($this->admin)->from(route('customers.show', $this->customer))->post(route('customers.material-costs.stock.store', $this->customer), $data + [
            'variant_id' => $this->variant->sqid, 'warehouse_id' => $this->warehouse->sqid, 'allocated_on' => '2026-12-01',
        ]);
    }

    private function allocation(StockSerial ...$serials): MaterialCostAllocation {
        return $this->service->issueForCustomer($this->customer, $this->variant, $this->warehouse, (string) count($serials), actorUserId: $this->admin->id, serialIds: array_map(static fn (StockSerial $serial): int => (int) $serial->id, $serials));
    }

    private function available(): string {
        return app(InventoryLedger::class)->available($this->variant, $this->warehouse);
    }

    /** @return array{0: SerialStatus|null, 1: int|null, 2: int|null, 3: int|null} */
    private function state(StockSerial $serial): array {
        $fresh = $serial->fresh();

        return [$fresh?->status, $fresh?->warehouse_id, $fresh?->customer_id, $fresh?->stock_delivery_id];
    }

    public function test_the_withdrawal_names_its_numbers_and_they_stand_with_the_customer(): void {
        [$a, $b] = [$this->inStock('SN-1'), $this->inStock('SN-2')];

        // Eine angekreuzt, eine eingetippt.
        $this->issue(['qty' => '2', 'serials' => [$a->sqid], 'serial_numbers' => 'SN-2'])->assertRedirect(route('customers.show', $this->customer))->assertSessionHasNoErrors();

        $allocation = $this->customer->materialCostAllocations()->sole();
        $this->assertSame([40.0, '3.0000'], [$allocation->allocated_amount?->toFloat(), $this->available()]);
        $delivery = StockDelivery::query()->sole();
        $this->assertSame([$this->customer->id, DeliveryFacturationStatus::NotRequired, null], [$delivery->customer_id, $delivery->facturation_status, $delivery->manufacturing_order_id]);
        foreach ([$a, $b] as $serial) {
            $this->assertSame([SerialStatus::Shipped, null, $this->customer->id, $delivery->id], $this->state($serial));
            $this->assertTrue(app(SerialService::class)->wasShippedTo($this->organization->id, $serial->serial_no, $this->customer));
        }
        $this->assertFalse(app(SerialService::class)->wasShippedTo($this->organization->id, 'SN-1', Customer::factory()->create(['organization_id' => $this->organization->id])));

        // Kundenportal und Rückruf finden das Stück.
        $this->assertSame([(int) $delivery->id => ['SN-1', 'SN-2']], app(PortalReturnService::class)->serialsByDelivery(app(PortalReturnService::class)->deliveries($this->customer)));
        $recall = app(RecallService::class)->activate(app(RecallService::class)->create($this->variant, ['kind' => 'safety', 'title' => 'Rückruf', 'reason' => 'Defekt', 'serial_numbers' => ['SN-2'], 'is_blocking_stock' => true], $this->admin), $this->admin);
        $this->assertSame([$b->id], $recall->items()->pluck('stock_serial_id')->all());
    }

    public function test_numbers_are_required_and_must_match_the_quantity(): void {
        $a = $this->inStock('SN-10');
        $this->inStock('SN-11');

        foreach ([['qty' => '1'], ['qty' => '2', 'serials' => [$a->sqid]], ['qty' => '1', 'serial_numbers' => "SN-10\nSN-11"], ['qty' => '1.5', 'serials' => [$a->sqid]]] as $data) {
            $this->issue($data)->assertSessionHasErrors('qty');
        }
        $this->issue(['qty' => '1', 'serial_numbers' => 'SN-99'])->assertSessionHasErrors('serial_numbers');

        $this->assertSame(['5.0000', 0, 0], [$this->available(), MaterialCostAllocation::query()->count(), StockDelivery::query()->count()]);
        // Auch ohne Menschen am Formular: der Dienst selbst verlangt sie.
        $this->expectException(RuntimeException::class);
        $this->service->issueForCustomer($this->customer, $this->variant, $this->warehouse, '1');
    }

    public function test_ware_without_number_is_captured_from_the_same_dialog(): void {
        $this->issue(['qty' => '1'])->assertSessionHasErrors('qty');
        $this->assertStringContainsString('Seriennummern nacherfassen', (string) session('errors')?->first('qty'));

        $url = route('customers.material-costs.stock.create', ['customer' => $this->customer, 'variant' => $this->variant->sqid, 'warehouse' => $this->warehouse->sqid]);
        $this->actingAs($this->admin)->get($url)->assertOk()->assertSee(route('serials.capture.form', ['variant' => $this->variant->sqid, 'warehouse' => $this->warehouse->sqid]));
        $this->actingAs($this->admin)->post(route('serials.capture'), ['variant' => $this->variant->sqid, 'warehouse' => $this->warehouse->sqid, 'serial_numbers' => 'SN-20'])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->get($url)->assertSee('SN-20');
        $this->issue(['qty' => '1', 'serial_numbers' => 'SN-20'])->assertSessionHasNoErrors();

        $this->assertSame('4.0000', $this->available());
    }

    public function test_the_dialog_lists_serial_goods_by_warehouse_and_not_in_the_plain_list(): void {
        $plain = Article::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Kabel']);
        $plainVariant = ArticleVariant::factory()->create(['organization_id' => $this->organization->id, 'article_id' => $plain->id, 'is_default' => true, 'sku' => 'K-1']);

        $this->actingAs($this->admin)->get(route('customers.material-costs.stock.create', $this->customer))->assertOk()
            ->assertSee('value="' . $plainVariant->sqid . '"', false)
            ->assertDontSee('value="' . $this->variant->sqid . '"', false)
            ->assertSee(__('customer-material.serial_stock'))->assertSee('Hauptlager: 5');
    }

    public function test_goods_without_serial_duty_stay_as_they_were(): void {
        $this->article->update(['serial_required' => false]);

        $this->issue(['qty' => '3'])->assertSessionHasNoErrors();

        $allocation = $this->customer->materialCostAllocations()->sole();
        $this->assertSame([60.0, 0, false], [$allocation->allocated_amount?->toFloat(), StockDelivery::query()->count(), $allocation->hasSerials()]);
        $this->service->reverse($allocation);
        $this->assertSame('5.0000', $this->available());
    }

    public function test_removing_the_allocation_brings_all_numbers_back(): void {
        [$a, $b] = [$this->inStock('SN-30'), $this->inStock('SN-31')];
        $allocation = $this->allocation($a, $b);

        $this->actingAs($this->admin)->delete(route('customers.material-costs.destroy', [$this->customer, $allocation]))->assertRedirect(route('customers.show', $this->customer));

        $this->assertSoftDeleted('material_cost_allocations', ['id' => $allocation->id]);
        $this->assertSame('5.0000', $this->available());
        foreach ([$a, $b] as $serial) {
            $this->assertSame([SerialStatus::InStock, $this->warehouse->id, null, null], $this->state($serial));
        }
        $this->assertSame(DeliveryStockStatus::Returned, StockDelivery::query()->sole()->stock_status);
        $this->assertSame(0, app(PortalReturnService::class)->deliveries($this->customer)->count());
        $book = StockValuation::query()->sole();
        $this->assertSame(['5.0000', '20.0000'], [(string) $book->qty_on_hand, $book->avg_cost?->getAmount()]);

        // Ein zweiter Aufruf mit altem Modell bucht nichts mehr.
        $this->service->reverse($allocation);
        $this->assertSame('5.0000', $this->available());
    }

    public function test_the_user_names_which_numbers_come_back(): void {
        [$a, $b, $c] = [$this->inStock('SN-40'), $this->inStock('SN-41'), $this->inStock('SN-42')];
        $allocation = $this->allocation($a, $b, $c);

        $this->actingAs($this->admin)->get(route('customers.material-costs.return.form', [$this->customer, $allocation]))->assertOk()->assertSee('SN-40')->assertSee('SN-42');
        $this->actingAs($this->admin)->post(route('customers.material-costs.return', [$this->customer, $allocation]), ['serials' => [$b->sqid]])
            ->assertRedirect(route('customers.show', $this->customer))->assertSessionHas('status', trans_choice('customer-material.flash_returned', 1));

        $allocation->refresh();
        $this->assertSame([40.0, '3.0000', false], [$allocation->allocated_amount?->toFloat(), $this->available(), $allocation->trashed()]);
        $this->assertStringContainsString('(2 Stk)', (string) $allocation->description);
        $this->assertSame([SerialStatus::InStock, $this->warehouse->id, null, null], $this->state($b));
        $this->assertSame(SerialStatus::Shipped, $a->fresh()?->status);
        $this->assertSame('2.0000', StockDelivery::query()->sole()->quantity?->getNumericValue());

        // Dieselbe Nummer noch einmal: nicht mehr beim Kunden.
        $this->actingAs($this->admin)->post(route('customers.material-costs.return', [$this->customer, $allocation]), ['serials' => [$b->sqid]])->assertSessionHasErrors('serials');
        $this->assertSame('3.0000', $this->available());

        // Der Rest geht mit der Zuordnung zurück: 20,00 je Stück wie entnommen.
        $this->service->reverse($allocation);
        $this->assertSame('5.0000', $this->available());
        $this->assertSoftDeleted('material_cost_allocations', ['id' => $allocation->id]);
        $this->assertSame([SerialStatus::InStock, SerialStatus::InStock], [$a->fresh()?->status, $c->fresh()?->status]);
        $this->assertSame(['1.0000', '2.0000'], StockMovement::query()->where('idempotency_key', 'like', 'allocation-return:%')->orderBy('id')->pluck('qty_base')->map(strval(...))->all());
    }

    public function test_a_piece_that_came_back_by_return_is_not_booked_in_twice(): void {
        [$a, $b] = [$this->inStock('SN-50'), $this->inStock('SN-51')];
        $allocation = $this->allocation($a, $b);
        $case = app(ClaimCaseService::class)->open($this->organization, $this->admin, ['title' => 'Retoure', 'source' => ClaimSource::Internal->value, 'customer_id' => $this->customer->id]);
        $rmas = app(ClaimRmaService::class);
        $rma = $rmas->receive($rmas->announce($case, ['article_id' => $this->article->id, 'article_variant_id' => $this->variant->id, 'stock_serial_id' => $a->id, 'qty' => '1']), $this->admin, ['warehouse_id' => $this->warehouse->id]);
        $rmas->decideDisposition($rma->fresh() ?? $rma, $this->admin, ClaimRmaDisposition::Restock);
        $this->assertSame('4.0000', $this->available());
        // Der Rückläufer geht zum Stückwert der Entnahme ein.
        $this->assertSame('20.0000', StockMovement::query()->where('idempotency_key', 'claim-rma:' . $rma->id . ':receive-stock')->sole()->cost_unit?->getAmount());

        $this->service->reverse($allocation);

        $this->assertSame(['5.0000', SerialStatus::InStock], [$this->available(), $b->fresh()?->status]);
        $this->assertSoftDeleted('material_cost_allocations', ['id' => $allocation->id]);
    }

    public function test_a_recalled_number_comes_back_and_stays_blocked(): void {
        $a = $this->inStock('SN-60');
        $allocation = $this->allocation($a);
        app(SerialService::class)->block($a, 'Rückruf');

        $this->service->reverse($allocation);

        $fresh = $a->fresh();
        $this->assertSame([SerialStatus::Blocked, SerialStatus::InStock, $this->warehouse->id], [$fresh?->status, $fresh?->blocked_from_status, $fresh?->warehouse_id]);
        $this->assertSame('5.0000', $this->available());
    }

    /** Altbestand: Entnahmen vor MVP-1937 nennen keine Nummern und bleiben rückbuchbar. */
    public function test_an_older_withdrawal_without_numbers_can_still_be_taken_back(): void {
        $issue = app(ValuationService::class)->issue($this->variant, $this->warehouse, '2')->first();
        $allocation = $this->customer->materialCostAllocations()->create([
            'organization_id' => $this->organization->id, 'source_type' => MorphMap::alias(StockMovement::class), 'source_id' => $issue->id,
            'allocated_amount' => '40.00', 'currency' => 'EUR', 'allocated_on' => '2026-11-01',
        ]);
        $this->actingAs($this->admin)->get(route('customers.material-costs.return.form', [$this->customer, $allocation]))->assertNotFound();

        $this->service->reverse($allocation);

        $this->assertSame('5.0000', $this->available());
    }

    public function test_several_lots_come_back_only_as_a_whole(): void {
        $this->article->update(['batch_required' => true]);
        $empty = Warehouse::factory()->create(['organization_id' => $this->organization->id]);
        $serials = [];
        foreach (['CH-1', 'CH-2'] as $index => $no) {
            $lots = app(LotService::class);
            $lots->receiveIntoLot($this->variant, $empty, '1', '20', $lots->register($this->variant, $no));
            $serials[] = app(SerialService::class)->register($this->variant, 'SN-7' . $index, SerialSource::Purchased, $empty);
        }
        $allocation = $this->service->issueForCustomer($this->customer, $this->variant, $empty, '2', serialIds: [$serials[0]->id, $serials[1]->id]);

        try {
            $this->service->reverse($allocation, [(int) $serials[0]->id]);
            $this->fail('Ein Teil aus mehreren Chargen ging zurück.');
        } catch (RuntimeException $e) {
            $this->assertSame(__('customer-material.error_return_lots'), $e->getMessage());
        }
        $this->service->reverse($allocation);
        $this->assertSame(['2.0000', SerialStatus::InStock], [app(InventoryLedger::class)->available($this->variant, $empty), $serials[0]->fresh()?->status]);
    }

    public function test_a_foreign_allocation_or_number_is_refused(): void {
        $a = $this->inStock('SN-80');
        $allocation = $this->allocation($a);
        $other = Customer::factory()->create(['organization_id' => $this->organization->id]);
        $this->actingAs($this->admin)->post(route('customers.material-costs.return', [$other, $allocation]), ['serials' => [$a->sqid]])->assertNotFound();

        $foreign = $this->inStock('SN-81');
        $this->actingAs($this->admin)->post(route('customers.material-costs.return', [$this->customer, $allocation]), ['serials' => [$foreign->sqid]])
            ->assertSessionHasErrors(['serials' => __('customer-material.error_serial_not_returnable')]);
        $this->assertSame('4.0000', $this->available());
    }
}
