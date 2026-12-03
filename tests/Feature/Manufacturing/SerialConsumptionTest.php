<?php
/*
 * Created on   : Wed Dec 02 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SerialConsumptionTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Manufacturing;

use App\Enums\Inventory\{SerialSource, SerialStatus, StockState};
use App\Models\Article\{Article, ArticleVariant};
use App\Models\Inventory\{StockSerial, Warehouse};
use App\Models\Manufacturing\{ManufacturingOrder, ManufacturingOrderMaterial};
use App\Models\Platform\User;
use App\Models\Procedure\{ProcedureMaterialRequirement, ProcedureTemplateVersion};
use App\Services\Inventory\{InventoryLedger, SerialService, ValuationService};
use App\Services\Manufacturing\{ManufacturingInventoryService, ManufacturingOrderService};
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/** Verbaute Seriennummern am Verbrauch der Fertigung (MVP-1904): wählbar, geprüft, aber nie eine Sperre der Fertigung. */
final class SerialConsumptionTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $admin;

    private Article $part;

    private ArticleVariant $variant;

    private Warehouse $warehouse;

    private ManufacturingOrder $order;

    private ManufacturingOrderMaterial $material;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->organization->id);
        $this->admin = User::factory()->admin()->create(['organization_id' => $this->organization->id]);
        $this->warehouse = Warehouse::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Teilelager']);
        $this->part = Article::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Steuerplatine', 'serial_required' => true, 'base_unit' => 'Stk', 'currency' => 'EUR']);
        $this->variant = ArticleVariant::factory()->create(['organization_id' => $this->organization->id, 'article_id' => $this->part->id, 'is_default' => true, 'option_signature' => 'default', 'sku' => 'SP-1', 'currency' => 'EUR']);
        app(ValuationService::class)->receipt($this->variant, $this->warehouse, '4', '30.00');

        $version = ProcedureTemplateVersion::factory()->create();
        ProcedureMaterialRequirement::factory()->perUnit('1')->create(['procedure_template_version_id' => $version->id, 'article_id' => $this->part->id]);
        $product = Article::factory()->create(['organization_id' => $this->organization->id, 'manufacturable' => true, 'default_procedure_template_version_id' => $version->id]);
        ArticleVariant::factory()->create(['organization_id' => $this->organization->id, 'article_id' => $product->id, 'is_default' => true, 'option_signature' => 'default']);
        $orders = app(ManufacturingOrderService::class);
        $this->order = $orders->release($orders->createDraft($this->organization, $product, null, '2', 'Stk', ['warehouse_id' => $this->warehouse->id]));
        $this->material = $this->order->materials()->where('article_id', $this->part->id)->firstOrFail();
    }

    private function serial(string $no): StockSerial {
        return app(SerialService::class)->register($this->variant, $no, SerialSource::Purchased, $this->warehouse);
    }

    /** @param array<string, mixed> $data */
    private function consume(array $data): \Illuminate\Testing\TestResponse {
        return $this->actingAs($this->admin)->from(route('manufacturing-orders.show', $this->order))->post(route('manufacturing-orders.materials.consume', [$this->order, $this->material]), $data);
    }

    private function physical(): string {
        return app(InventoryLedger::class)->balance($this->variant, $this->warehouse, StockState::Physical);
    }

    public function test_chosen_numbers_are_installed_in_the_order(): void {
        $a = $this->serial('SP-001');
        $b = $this->serial('SP-002');
        $free = $this->serial('SP-003');

        $this->actingAs($this->admin)->get(route('manufacturing-orders.show', $this->order))->assertOk()
            ->assertSee(route('manufacturing-orders.materials.consume.form', [$this->order, $this->material]), false);
        $this->actingAs($this->admin)->get(route('manufacturing-orders.materials.consume.form', [$this->order, $this->material]))->assertOk()
            ->assertSee('SP-001')->assertSee(__('inventory.serial.issue.hint_optional'));

        $this->consume(['quantity' => '2', 'serials' => [$a->sqid], 'serial_numbers' => 'SP-002'])
            ->assertSessionHasNoErrors()->assertSessionHas('success', __('manufacturing.order.flash.consumed'));

        foreach ([$a, $b] as $serial) {
            $fresh = $serial->fresh();
            $this->assertSame([SerialStatus::Installed, null, $this->order->id], [$fresh?->status, $fresh?->warehouse_id, $fresh?->installed_manufacturing_order_id]);
        }
        $this->assertSame(SerialStatus::InStock, $free->fresh()?->status);
        $this->assertSame(['2.0000', '2.0000'], [$this->physical(), $this->material->fresh()?->consumed_qty]);

        // Das Stück ist nicht mehr auslieferbar, und der Auftrag nennt es.
        $this->assertSame(['SP-003'], app(SerialService::class)->shippable($this->variant, $this->warehouse)->pluck('serial_no')->all());
        $this->actingAs($this->admin)->get(route('manufacturing-orders.show', $this->order))->assertOk()
            ->assertSee(__('manufacturing.order.field.installed_serials', ['serials' => 'SP-001, SP-002']));
        $this->actingAs($this->admin)->get(route('serials.show', $a))->assertOk()
            ->assertSee(SerialStatus::Installed->label())->assertSee((string) $this->order->number);
    }

    public function test_without_numbers_the_consumption_is_booked_and_the_gap_is_named(): void {
        $this->consume(['quantity' => '2'])->assertSessionHasNoErrors()
            ->assertSessionHas('warning', __('manufacturing.order.flash.consumed_without_serials', ['chosen' => 0, 'qty' => '2']));
        $this->assertSame('2.0000', $this->physical());
    }

    public function test_wrong_numbers_are_refused_and_nothing_is_booked(): void {
        $a = $this->serial('SP-001');
        $b = $this->serial('SP-002');
        app(SerialService::class)->block($b, 'defekt');

        $this->consume(['quantity' => '1', 'serials' => [$a->sqid, $this->serial('SP-003')->sqid]])
            ->assertSessionHasErrors(['quantity' => trans_choice('inventory.serial.issue.error.too_many', 2, ['chosen' => 2, 'qty' => '1'])]);
        $this->consume(['quantity' => '2', 'serials' => [$a->sqid, $b->sqid]])
            ->assertSessionHasErrors(['quantity' => __('inventory.serial.issue.error.status', ['serial' => 'SP-002', 'status' => SerialStatus::Blocked->label()])]);
        $this->consume(['quantity' => '1', 'serial_numbers' => 'SP-999'])->assertSessionHasErrors('serial_numbers');
        $this->assertSame(['4.0000', '0.0000', SerialStatus::InStock], [$this->physical(), $this->material->fresh()?->consumed_qty, $a->fresh()?->status]);
    }

    public function test_the_same_piece_is_not_installed_twice(): void {
        $a = $this->serial('SP-001');
        $service = app(ManufacturingInventoryService::class);
        $service->consume($this->material, '1', serialIds: [$a->id]);

        $this->expectException(RuntimeException::class);
        $service->consume($this->material, '1', serialIds: [$a->id]);
    }

    /** Aus Versehen gewählt oder wieder ausgebaut: „Nacherfassen“ legt die Nummer zurück ins Lager. */
    public function test_an_installed_number_returns_to_stock_by_capturing_it(): void {
        $a = $this->serial('SP-001');
        app(ManufacturingInventoryService::class)->consume($this->material, '1', serialIds: [$a->id]);

        app(SerialService::class)->capture($this->variant, $this->warehouse, ['SP-001'], SerialSource::Purchased);
        $fresh = $a->fresh();
        $this->assertSame([SerialStatus::InStock, $this->warehouse->id, null], [$fresh?->status, $fresh?->warehouse_id, $fresh?->installed_manufacturing_order_id]);
    }

    public function test_the_dialog_belongs_to_its_order(): void {
        $other = ManufacturingOrder::factory()->create(['organization_id' => $this->organization->id]);
        $this->actingAs($this->admin)->get(route('manufacturing-orders.materials.consume.form', [$other, $this->material]))->assertNotFound();
        $user = User::factory()->user()->create(['organization_id' => $this->organization->id]);
        $this->actingAs($user)->get(route('manufacturing-orders.materials.consume.form', [$this->order, $this->material]))->assertForbidden();
    }
}
