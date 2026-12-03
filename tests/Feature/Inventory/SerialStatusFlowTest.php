<?php
/*
 * Created on   : Wed Dec 02 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SerialStatusFlowTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use App\Enums\Claims\{ClaimRmaDisposition, ClaimRmaStatus};
use App\Enums\Integration\ExternalConflictStatus;
use App\Enums\Inventory\{SerialSource, SerialStatus, StockState};
use App\Models\Article\{Article, ArticleVariant};
use App\Models\Claims\ClaimRmaReturn;
use App\Models\Customer\Customer;
use App\Models\Integration\PendingExternalConflict;
use App\Models\Inventory\{Recall, StockDelivery, StockMovement, StockSerial, Warehouse};
use App\Models\Platform\User;
use App\Services\Claims\{ClaimCaseService, ClaimRmaService};
use App\Services\Inventory\{InventoryConflictResolver, InventoryLedger, RecallService, SerialService, ValuationService};
use App\Services\Manufacturing\DeliveryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/** Der Status der Seriennummer folgt jedem Schritt: Lieferant, Gegenbuchung, Rückruf, Verwaltung (MVP-1903). */
final class SerialStatusFlowTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $admin;

    private Customer $customer;

    private Article $article;

    private ArticleVariant $variant;

    private Warehouse $warehouse;

    private SerialService $serials;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->organization->id);
        $this->admin = User::factory()->admin()->create(['organization_id' => $this->organization->id]);
        $this->customer = Customer::factory()->create(['organization_id' => $this->organization->id]);
        $this->article = Article::factory()->create(['organization_id' => $this->organization->id, 'base_unit' => 'Stk', 'currency' => 'EUR']);
        $this->variant = ArticleVariant::factory()->create(['organization_id' => $this->organization->id, 'article_id' => $this->article->id, 'is_default' => true, 'option_signature' => 'default', 'sku' => 'KOMP-1', 'currency' => 'EUR']);
        $this->warehouse = Warehouse::factory()->create(['organization_id' => $this->organization->id]);
        app(ValuationService::class)->receipt($this->variant, $this->warehouse, '3', '20.00');
        $this->serials = app(SerialService::class);
    }

    private function inStock(string $no): StockSerial {
        return $this->serials->register($this->variant, $no, SerialSource::Purchased, $this->warehouse);
    }

    private function withStatus(StockSerial $serial, SerialStatus $status): StockSerial {
        $serial->forceFill(['status' => $status->value])->save();

        return $serial;
    }

    private function shipped(string $no): StockSerial {
        $serial = $this->inStock($no);
        app(DeliveryService::class)->deliver($this->variant, $this->warehouse, '1', customer: $this->customer, serialIds: [$serial->id]);

        return $serial->refresh();
    }

    private function received(StockSerial $serial, StockState $state = StockState::Quality): ClaimRmaReturn {
        $case = app(ClaimCaseService::class)->open($this->organization, $this->admin, [
            'title' => 'Kompressor laut', 'source' => 'manual', 'priority' => 'normal', 'severity' => 'minor', 'customer_id' => $this->customer->id,
        ]);
        $rmas = app(ClaimRmaService::class);

        return $rmas->receive(
            $rmas->announce($case, ['article_id' => $this->article->id, 'article_variant_id' => $this->variant->id, 'stock_serial_id' => $serial->id, 'qty' => '1', 'stock_delivery_id' => $serial->stock_delivery_id]),
            $this->admin,
            ['warehouse_id' => $this->warehouse->id, 'stock_state' => $state],
        );
    }

    private function decide(ClaimRmaReturn $rma, ClaimRmaDisposition $disposition): void {
        app(ClaimRmaService::class)->decideDisposition($rma->fresh() ?? $rma, $this->admin, $disposition);
    }

    private function compensate(StockMovement $movement): void {
        $conflict = PendingExternalConflict::query()->create([
            'organization_id' => $this->organization->id, 'plugin_id' => 'jtl', 'conflict_type' => PendingExternalConflict::TYPE_INVENTORY_OUTBOX,
            'referenceable_type' => $movement->getMorphClass(), 'referenceable_id' => $movement->id,
            'local_snapshot' => [], 'remote_snapshot' => [], 'status' => ExternalConflictStatus::Open,
        ]);
        app(InventoryConflictResolver::class)->compensate($conflict, $this->admin->id);
    }

    private function step(ClaimRmaReturn $rma, string $step): StockMovement {
        return StockMovement::query()->where('idempotency_key', 'claim-rma:' . $rma->id . ':' . $step)->sole();
    }

    private function physical(): string {
        return app(InventoryLedger::class)->balance($this->variant, $this->warehouse, StockState::Physical);
    }

    private function assertSerial(StockSerial $serial, SerialStatus $status, ?int $warehouseId): void {
        $fresh = $serial->fresh();
        $this->assertSame([$status, $warehouseId], [$fresh?->status, $fresh?->warehouse_id]);
    }

    public function test_a_return_to_the_supplier_leaves_the_warehouse_and_comes_back_through_goods_receipt(): void {
        $serial = $this->shipped('KO-1');
        $this->decide($this->received($serial), ClaimRmaDisposition::ReturnToSupplier);

        $this->assertSerial($serial, SerialStatus::AtSupplier, null);
        // Garantieprüfung wie bisher: geliefert wurde das Stück an diesen Kunden.
        $this->assertTrue($this->serials->wasShippedTo($this->organization->id, 'KO-1', $this->customer));

        // Vorher wies der Wareneingang die Nummer als Dublette ab.
        $this->serials->captureForReceipt($this->variant, 'KO-1', $this->warehouse);
        $this->assertSerial($serial, SerialStatus::InStock, $this->warehouse->id);
        $this->assertNull($serial->fresh()?->customer_id);
        $this->expectException(RuntimeException::class);
        $this->serials->captureForReceipt($this->variant, 'KO-1', $this->warehouse);
    }

    public function test_compensating_a_scrapping_brings_the_piece_back_to_stock(): void {
        $serial = $this->shipped('KO-2');
        $rma = $this->received($serial);
        $this->decide($rma, ClaimRmaDisposition::Scrap);
        $this->assertSerial($serial, SerialStatus::Scrapped, null);
        $this->assertSame('2.0000', $this->physical());

        $this->compensate($this->step($rma, 'scrap-stock'));

        $this->assertSerial($serial, SerialStatus::InStock, $this->warehouse->id);
        $this->assertSame('3.0000', $this->physical());
    }

    public function test_compensating_a_return_to_supplier_or_customer_brings_the_piece_back_to_stock(): void {
        $supplier = $this->shipped('KO-3');
        $rma = $this->received($supplier);
        $this->decide($rma, ClaimRmaDisposition::ReturnToSupplier);
        $this->compensate($this->step($rma, 'rts-stock'));
        $this->assertSerial($supplier, SerialStatus::InStock, $this->warehouse->id);

        $customer = $this->shipped('KO-4');
        $rma = $this->received($customer);
        $this->decide($rma, ClaimRmaDisposition::ReturnToCustomer);
        $this->assertSerial($customer, SerialStatus::Shipped, null);
        $this->compensate($this->step($rma, 'rtc-stock'));
        $this->assertSerial($customer, SerialStatus::InStock, $this->warehouse->id);
        $this->assertSame('3.0000', $this->physical());
    }

    /** Vor MVP-1903 blieb die Nummer nach der Rücksendung an den Lieferanten „zurückgenommen“. */
    public function test_compensating_an_old_return_to_supplier_also_works(): void {
        $serial = $this->shipped('KO-5');
        $rma = $this->received($serial);
        $this->decide($rma, ClaimRmaDisposition::ReturnToSupplier);
        $serial->refresh()->forceFill(['status' => SerialStatus::Returned->value, 'warehouse_id' => $this->warehouse->id])->save();

        $this->compensate($this->step($rma, 'rts-stock'));
        $this->assertSerial($serial, SerialStatus::InStock, $this->warehouse->id);
    }

    /** Rechenbeispiel: 3 im Lager, 1 geliefert → 2. Rückläufer +1 → 3, gegengebucht → 2; erst die Einlagerung bucht wieder +1. */
    public function test_after_compensating_the_return_receipt_the_restock_books_the_goods_itself(): void {
        $serial = $this->shipped('KO-6');
        $rma = $this->received($serial);
        $this->assertSame('3.0000', $this->physical());
        $this->compensate($this->step($rma, 'receive-stock'));
        // Über den Rückläufer ist noch nicht entschieden: er liegt weiter vor.
        $this->assertSerial($serial, SerialStatus::Returned, $this->warehouse->id);
        $this->assertSame('2.0000', $this->physical());

        $this->decide($rma, ClaimRmaDisposition::Restock);
        $this->assertSerial($serial, SerialStatus::InStock, $this->warehouse->id);
        // Vorher: „auf Lager“ ohne Bestand.
        $this->assertSame('3.0000', $this->physical());
        $this->assertSame('1.0000', bcadd((string) $this->step($rma, 'restock-in')->qty_base, '0', 4));
    }

    public function test_compensating_the_receipt_of_a_restocked_return_puts_the_piece_back_with_the_customer(): void {
        $serial = $this->shipped('KO-7');
        $delivery = $serial->stock_delivery_id;
        $rma = $this->received($serial);
        $this->decide($rma, ClaimRmaDisposition::Restock);
        $this->compensate($this->step($rma, 'receive-stock'));

        $this->assertSerial($serial, SerialStatus::Shipped, null);
        $this->assertSame([$this->customer->id, $delivery], [$serial->fresh()?->customer_id, $serial->fresh()?->stock_delivery_id]);
        $this->assertSame('2.0000', $this->physical());
    }

    public function test_compensating_the_restock_of_damaged_goods_makes_the_number_undeliverable_again(): void {
        $serial = $this->shipped('KO-8');
        $rma = $this->received($serial, StockState::Damaged);
        $this->decide($rma, ClaimRmaDisposition::Restock);
        $this->assertSerial($serial, SerialStatus::InStock, $this->warehouse->id);

        $this->compensate($this->step($rma, 'restock-in'));
        $this->assertSerial($serial, SerialStatus::Returned, $this->warehouse->id);
        $this->assertSame('2.0000', $this->physical());
    }

    public function test_compensating_a_whole_delivery_frees_its_numbers(): void {
        $a = $this->inStock('KO-9');
        $b = $this->inStock('KO-10');
        $delivery = app(DeliveryService::class)->deliver($this->variant, $this->warehouse, '2', customer: $this->customer, serialIds: [$a->id, $b->id]);
        $other = $this->shipped('KO-11');

        $this->compensate(StockMovement::query()->where('source_type', $delivery->getMorphClass())->where('source_id', $delivery->id)->sole());

        foreach ([$a, $b] as $serial) {
            $this->assertSerial($serial, SerialStatus::InStock, $this->warehouse->id);
            $this->assertSame([null, null], [$serial->fresh()?->stock_delivery_id, $serial->fresh()?->customer_id]);
        }
        $this->assertSerial($other, SerialStatus::Shipped, null);
    }

    /** Altbestand (vor MVP-1927): die Bewegung nennt ihre Nummern nicht, und beim Teil einer Auslieferung ist offen, welches Stück zurückkam. */
    public function test_compensating_a_part_of_a_delivery_leaves_the_numbers(): void {
        $a = $this->inStock('KO-12');
        $b = $this->inStock('KO-13');
        $delivery = app(DeliveryService::class)->deliver($this->variant, $this->warehouse, '2', customer: $this->customer, serialIds: [$a->id, $b->id]);
        StockDelivery::query()->whereKey($delivery->id)->update(['quantity' => '3']);
        DB::table('stock_movement_serials')->delete();

        $this->compensate(StockMovement::query()->where('source_type', $delivery->getMorphClass())->where('source_id', $delivery->id)->sole());
        $this->assertSerial($a, SerialStatus::Shipped, null);
        $this->assertSerial($b, SerialStatus::Shipped, null);
    }

    public function test_a_blocked_number_stays_blocked_while_the_status_behind_it_moves(): void {
        $serial = $this->shipped('KO-14');
        $rma = $this->received($serial);
        $this->serials->block($serial, 'Rückruf R-2');
        $this->assertSame(SerialStatus::Returned, $serial->fresh()?->blocked_from_status);

        $this->decide($rma, ClaimRmaDisposition::ReturnToSupplier);
        $this->assertSame([SerialStatus::Blocked, SerialStatus::AtSupplier, 'Rückruf R-2'], [$serial->fresh()?->status, $serial->fresh()?->blocked_from_status, $serial->fresh()?->blocked_reason]);
        $this->compensate($this->step($rma, 'rts-stock'));
        $this->assertSame([SerialStatus::Blocked, SerialStatus::InStock], [$serial->fresh()?->status, $serial->fresh()?->blocked_from_status]);

        $this->serials->unblock($serial);
        $this->assertSame([SerialStatus::InStock, null, null], [$serial->fresh()?->status, $serial->fresh()?->blocked_from_status, $serial->fresh()?->blocked_reason]);
    }

    public function test_cancelling_a_recall_restores_the_status_before_the_block(): void {
        $inStock = $this->inStock('KO-15');
        $returned = $this->shipped('KO-16');
        $this->received($returned);
        $created = $this->serials->register($this->variant, 'KO-17', SerialSource::Purchased);
        $stolen = $this->inStock('KO-18');
        $this->serials->block($stolen, 'gestohlen');
        $supplier = $this->withStatus($this->inStock('KO-19'), SerialStatus::AtSupplier);

        $recalls = app(RecallService::class);
        $recall = $recalls->create($this->variant, ['kind' => 'safety', 'title' => 'Ventil', 'reason' => 'Ventil klemmt.', 'is_blocking_stock' => true], $this->admin);
        $recalls->activate($recall, $this->admin);
        foreach ([$inStock, $returned, $created, $supplier] as $serial) {
            $this->assertSame([SerialStatus::Blocked, $recall->number], [$serial->fresh()?->status, $serial->fresh()?->blocked_reason]);
        }

        $recalls->cancel(Recall::query()->findOrFail($recall->id), $this->admin);

        $this->assertSame(
            [SerialStatus::InStock, SerialStatus::Returned, SerialStatus::Created, SerialStatus::AtSupplier, SerialStatus::Blocked],
            array_map(static fn (StockSerial $s): ?SerialStatus => $s->fresh()?->status, [$inStock, $returned, $created, $supplier, $stolen]),
        );
    }

    /** Vor MVP-1903 gesperrte Nummern merkten den Status nicht: er folgt aus dem Datensatz. */
    public function test_numbers_blocked_earlier_derive_their_status(): void {
        $shipped = $this->shipped('KO-20');
        $returned = $this->shipped('KO-21');
        $rma = $this->received($returned);
        $inStock = $this->inStock('KO-22');
        $created = $this->serials->register($this->variant, 'KO-23', SerialSource::Purchased);
        foreach ([$shipped, $returned, $inStock, $created] as $serial) {
            $serial->refresh()->forceFill(['status' => SerialStatus::Blocked->value, 'blocked_reason' => 'alt', 'blocked_from_status' => null])->save();
        }
        $this->assertSame(ClaimRmaStatus::Received, $rma->status);

        $this->assertSame(
            [SerialStatus::Shipped, SerialStatus::Returned, SerialStatus::InStock, SerialStatus::Created],
            array_map(fn (StockSerial $s): SerialStatus => $this->serials->unblock($s)->status, [$shipped, $returned, $inStock, $created]),
        );
    }

    public function test_the_serial_administration_checks_the_transition(): void {
        $serial = $this->shipped('KO-24');
        $this->actingAs($this->admin);

        // Entsperren ohne Sperre machte aus „ausgeliefert“ früher „erzeugt“.
        $this->post(route('serials.unblock', $serial))->assertSessionHas('error', __('inventory.serial.error.not_blocked', ['serial' => 'KO-24', 'status' => SerialStatus::Shipped->label()]));
        $this->assertSerial($serial, SerialStatus::Shipped, null);

        $this->post(route('serials.block', $serial), ['reason' => 'gestohlen'])->assertSessionHas('success');
        $this->get(route('serials.show', $serial))->assertOk()->assertSee(__('inventory.serial.field.blocked_from'))->assertSee(SerialStatus::Shipped->label());
        // Eine zweite Sperre überschriebe den Grund der ersten.
        $this->post(route('serials.block', $serial), ['reason' => 'anderer Grund'])->assertSessionHas('error');
        $this->assertSame('gestohlen', $serial->fresh()?->blocked_reason);
        $this->post(route('serials.unblock', $serial))->assertSessionHas('success');
        $this->assertSerial($serial, SerialStatus::Shipped, null);

        $this->post(route('serials.scrap', $serial))->assertSessionHas('success', __('inventory.serial.flash.scrapped'));
        $this->post(route('serials.block', $serial), ['reason' => 'zu spät'])->assertSessionHas('error');
        $this->assertSerial($serial, SerialStatus::Scrapped, null);

        $stocked = $this->inStock('KO-25');
        $this->post(route('serials.scrap', $stocked))->assertSessionHas('success', __('inventory.serial.flash.scrapped_in_stock'));
    }

    public function test_a_number_scrapped_by_hand_is_not_restocked_by_its_return(): void {
        $serial = $this->shipped('KO-26');
        $rma = $this->received($serial);
        $this->serials->scrap($serial);

        try {
            $this->decide($rma, ClaimRmaDisposition::Restock);
            $this->fail('Eine verschrottete Nummer wurde wieder eingelagert.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString(SerialStatus::Scrapped->label(), $e->getMessage());
        }
        $this->assertSame([ClaimRmaStatus::Received, '3.0000'], [$rma->fresh()?->status, $this->physical()]);
        $this->decide($rma, ClaimRmaDisposition::Scrap);
        $this->assertSame([SerialStatus::Scrapped, '2.0000'], [$serial->fresh()?->status, $this->physical()]);
    }

    /** Ein Rückläufer ohne Lager-Modul ist nur dokumentiert: die Entscheidung danach darf nicht am Status scheitern. */
    public function test_transitions_of_returns_documented_without_stock(): void {
        foreach ([SerialStatus::Created, SerialStatus::InStock, SerialStatus::Shipped] as $index => $status) {
            $serial = $this->withStatus($this->inStock('KO-3' . $index), $status);
            $this->serials->restock($serial, $this->warehouse);
            $this->assertSerial($serial, SerialStatus::InStock, $this->warehouse->id);
            $this->serials->returnToSupplier($this->withStatus($serial, $status));
            $this->assertSerial($serial, SerialStatus::AtSupplier, null);
            $this->serials->returnToCustomer($this->withStatus($serial, $status), $this->customer->id);
            $this->assertSerial($serial, SerialStatus::Shipped, null);
        }
    }

    public function test_a_stale_model_does_not_overwrite_a_newer_status(): void {
        $serial = $this->inStock('KO-40');
        $stale = StockSerial::query()->findOrFail($serial->id);
        app(DeliveryService::class)->deliver($this->variant, $this->warehouse, '1', customer: $this->customer, serialIds: [$serial->id]);

        $this->assertSame(SerialStatus::InStock, $stale->status);
        $this->serials->block($stale, 'gestohlen');
        $this->assertSame(SerialStatus::Shipped, $stale->fresh()?->blocked_from_status);
    }
}
