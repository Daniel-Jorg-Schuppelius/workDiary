<?php
/*
 * Created on   : Mon Nov 30 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : CompensationSerialTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use App\Enums\Claims\ClaimRmaDisposition;
use App\Enums\Integration\ExternalConflictStatus;
use App\Enums\Inventory\{SerialSource, StockMovementType, StockState};
use App\Models\Article\{Article, ArticleVariant};
use App\Models\Claims\ClaimRmaReturn;
use App\Models\Customer\Customer;
use App\Models\Integration\PendingExternalConflict;
use App\Models\Inventory\{StockMovement, StockSerial, Warehouse};
use App\Models\Platform\User;
use App\Services\Claims\{ClaimCaseService, ClaimRmaService};
use App\Services\Inventory\Claims\InventoryRmaStockHandler;
use App\Services\Inventory\{InventoryConflictResolver, InventoryLedger, SerialService, StockPosting, ValuationService};
use App\Services\Manufacturing\DeliveryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Seriennummer in der Kompensation (MVP-1890): die Gegenbuchung trägt die Seriennummer der Ursprungsbewegung. Ist
 * das Stück seit einem zurückgenommenen Abgang wieder eingegangen, wird abgewiesen statt doppelt gebucht.
 */
final class CompensationSerialTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $admin;

    private Customer $customer;

    private Article $article;

    private ArticleVariant $variant;

    private Warehouse $warehouse;

    private StockSerial $serial;

    private ClaimRmaReturn $rma;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->organization->id);
        $this->admin = User::factory()->admin()->create(['organization_id' => $this->organization->id]);
        $this->customer = Customer::factory()->create(['organization_id' => $this->organization->id]);
        $this->article = Article::factory()->create(['organization_id' => $this->organization->id, 'base_unit' => 'Stk', 'currency' => 'EUR']);
        $this->variant = ArticleVariant::factory()->create([
            'organization_id' => $this->organization->id, 'article_id' => $this->article->id,
            'is_default' => true, 'option_signature' => 'default', 'sku' => 'PUMPE-7', 'currency' => 'EUR',
        ]);
        $this->warehouse = Warehouse::factory()->create(['organization_id' => $this->organization->id]);

        // Ein Stück mit Seriennummer: eingelagert zu 12,00, ausgeliefert, als Rückläufer in Qualitätsprüfung zurück.
        app(ValuationService::class)->receipt($this->variant, $this->warehouse, '3', '12.00');
        $this->serial = app(SerialService::class)->register($this->variant, 'SN-4711', SerialSource::Purchased, $this->warehouse);
        app(DeliveryService::class)->deliver($this->variant, $this->warehouse, '1', customer: $this->customer, serialIds: [$this->serial->id]);
        $case = app(ClaimCaseService::class)->open($this->organization, $this->admin, [
            'title' => 'Pumpe läuft heiß', 'source' => 'manual', 'priority' => 'normal', 'severity' => 'minor',
            'customer_id' => $this->customer->id,
        ]);
        $rmas = app(ClaimRmaService::class);
        $this->rma = $rmas->receive(
            $rmas->announce($case, ['article_id' => $this->article->id, 'article_variant_id' => $this->variant->id, 'stock_serial_id' => $this->serial->id, 'qty' => '1']),
            $this->admin,
            ['warehouse_id' => $this->warehouse->id, 'stock_state' => StockState::Quality],
        );
    }

    private function step(string $step): StockMovement {
        return StockMovement::query()->where('idempotency_key', 'claim-rma:' . $this->rma->id . ':' . $step)->sole();
    }

    private function conflictFor(StockMovement $movement): PendingExternalConflict {
        return PendingExternalConflict::query()->create([
            'organization_id' => $this->organization->id,
            'plugin_id' => 'jtl',
            'conflict_type' => PendingExternalConflict::TYPE_INVENTORY_OUTBOX,
            'referenceable_type' => $movement->getMorphClass(),
            'referenceable_id' => $movement->id,
            'local_snapshot' => ['qty_base' => $movement->qty_base, 'stock_state' => $movement->stock_state->value],
            'remote_snapshot' => [],
            'status' => ExternalConflictStatus::Open,
        ]);
    }

    private function physical(): string {
        return app(InventoryLedger::class)->balance($this->variant, $this->warehouse, StockState::Physical);
    }

    public function test_the_compensation_of_a_return_to_the_supplier_brings_the_serial_back(): void {
        app(ClaimRmaService::class)->decideDisposition($this->rma->fresh() ?? $this->rma, $this->admin, ClaimRmaDisposition::ReturnToSupplier);
        $issue = $this->step('rts-stock');
        $this->assertSame([$this->serial->id, '2.0000'], [$issue->stock_serial_id, $this->physical()]);

        $reversal = app(InventoryConflictResolver::class)->compensate($this->conflictFor($issue), $this->admin->id);

        // Vorher stand die Gegenbuchung ohne Seriennummer im Bestand.
        $this->assertSame([$this->serial->id, '1.0000', 'compensate:' . $issue->id], [$reversal->stock_serial_id, bcadd((string) $reversal->qty_base, '0', 4), $reversal->idempotency_key]);
        $this->assertSame('3.0000', $this->physical());
    }

    public function test_the_compensation_of_the_return_receipt_takes_the_serial_out_again(): void {
        $receipt = $this->step(InventoryRmaStockHandler::RECEIVE_STOCK);
        $this->assertSame([$this->serial->id, '3.0000'], [$receipt->stock_serial_id, $this->physical()]);

        $reversal = app(InventoryConflictResolver::class)->compensate($this->conflictFor($receipt), $this->admin->id);

        $this->assertSame([$this->serial->id, '-1.0000'], [$reversal->stock_serial_id, bcadd((string) $reversal->qty_base, '0', 4)]);
        $this->assertSame('2.0000', $this->physical());
    }

    public function test_a_serial_that_came_back_since_is_not_booked_into_stock_twice(): void {
        app(ClaimRmaService::class)->decideDisposition($this->rma->fresh() ?? $this->rma, $this->admin, ClaimRmaDisposition::ReturnToSupplier);
        $issue = $this->step('rts-stock');
        // Dasselbe Stück geht nach der Rücksendung auf anderem Weg wieder ein.
        app(InventoryLedger::class)->post(new StockPosting($this->variant, $this->warehouse, StockState::Physical, '1.0000', StockMovementType::Return, stockSerialId: $this->serial->id));
        $conflict = $this->conflictFor($issue);
        $before = StockMovement::query()->count();

        try {
            app(InventoryConflictResolver::class)->compensate($conflict, $this->admin->id);
            $this->fail('Die Seriennummer steht doppelt im Bestand.');
        } catch (RuntimeException $e) {
            $this->assertSame(__('inventory.conflict.error.serial_in_stock', ['serial' => 'SN-4711']), $e->getMessage());
        }

        $this->assertSame($before, StockMovement::query()->count());
        $this->assertSame(['3.0000', ExternalConflictStatus::Open], [$this->physical(), $conflict->fresh()->status]);

        // Der Fall bleibt lösbar: lokalen Stand belassen.
        app(InventoryConflictResolver::class)->keepLocal($conflict, $this->admin->id);
        $this->assertSame(ExternalConflictStatus::ResolvedLocal, $conflict->fresh()->status);
    }

    public function test_another_serial_received_since_does_not_block_the_compensation(): void {
        app(ClaimRmaService::class)->decideDisposition($this->rma->fresh() ?? $this->rma, $this->admin, ClaimRmaDisposition::ReturnToSupplier);
        $issue = $this->step('rts-stock');
        $other = app(SerialService::class)->register($this->variant, 'SN-4712', SerialSource::Purchased, $this->warehouse);
        app(InventoryLedger::class)->post(new StockPosting($this->variant, $this->warehouse, StockState::Physical, '1.0000', StockMovementType::Return, stockSerialId: $other->id));

        $reversal = app(InventoryConflictResolver::class)->compensate($this->conflictFor($issue), $this->admin->id);

        $this->assertSame($this->serial->id, $reversal->stock_serial_id);
    }

    public function test_the_route_reports_the_refusal_and_books_nothing(): void {
        app(ClaimRmaService::class)->decideDisposition($this->rma->fresh() ?? $this->rma, $this->admin, ClaimRmaDisposition::ReturnToSupplier);
        $issue = $this->step('rts-stock');
        app(InventoryLedger::class)->post(new StockPosting($this->variant, $this->warehouse, StockState::Physical, '1.0000', StockMovementType::Return, stockSerialId: $this->serial->id));
        $conflict = $this->conflictFor($issue);

        $this->actingAs($this->admin)->post(route('inventory.conflicts.compensate', $conflict))
            ->assertSessionHas('error', __('inventory.conflict.error.serial_in_stock', ['serial' => 'SN-4711']));

        $this->assertSame(ExternalConflictStatus::Open, $conflict->fresh()->status);
    }
}
