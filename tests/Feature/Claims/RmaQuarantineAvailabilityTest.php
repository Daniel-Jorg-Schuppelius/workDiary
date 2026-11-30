<?php
/*
 * Created on   : Mon Nov 30 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : RmaQuarantineAvailabilityTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Claims;

use App\Enums\Claims\{ClaimRmaDisposition, ClaimRmaStatus};
use App\Enums\Inventory\{StockMovementType, StockState};
use App\Models\Article\{Article, ArticleVariant};
use App\Models\Claims\ClaimRmaReturn;
use App\Models\Customer\Customer;
use App\Models\Inventory\{StockLot, StockMovement, StockValuation, Warehouse};
use App\Models\Platform\User;
use App\Services\Claims\{ClaimCaseService, ClaimRmaService};
use App\Services\Inventory\{InventoryLedger, LotService, StockPosting, ValuationService};
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * MVP-1882: Ein Rückläufer in Quarantäne liegt physisch im Lager und ist im
 * Quarantäne-Zustand zurückgehalten — die verfügbare Menge des übrigen
 * Bestands bleibt gleich. Vorher stand er nur im Zustand: physisch 10,
 * Rückläufer 2 ergab verfügbar 8.
 */
final class RmaQuarantineAvailabilityTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $admin;

    private Customer $customer;

    private Article $article;

    private ArticleVariant $variant;

    private Warehouse $warehouse;

    private InventoryLedger $ledger;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->organization->id);
        $this->admin = User::factory()->admin()->create(['organization_id' => $this->organization->id]);
        $this->customer = Customer::factory()->create(['organization_id' => $this->organization->id]);
        $this->article = Article::factory()->create(['organization_id' => $this->organization->id, 'base_unit' => 'Stk', 'currency' => 'EUR']);
        $this->variant = ArticleVariant::factory()->create([
            'organization_id' => $this->organization->id,
            'article_id' => $this->article->id,
            'is_default' => true,
            'option_signature' => 'default',
            'sku' => 'PUMPE-20',
            'currency' => 'EUR',
        ]);
        $this->warehouse = Warehouse::factory()->create(['organization_id' => $this->organization->id]);
        $this->ledger = app(InventoryLedger::class);
    }

    private function announced(string $qty, ?StockLot $lot = null): ClaimRmaReturn {
        $case = app(ClaimCaseService::class)->open($this->organization, $this->admin, [
            'title' => 'Pumpe läuft nicht an',
            'source' => 'manual',
            'priority' => 'normal',
            'severity' => 'minor',
            'customer_id' => $this->customer->id,
        ]);

        return app(ClaimRmaService::class)->announce($case, [
            'article_id' => $this->article->id,
            'article_variant_id' => $this->variant->id,
            'stock_lot_id' => $lot?->id,
            'warehouse_id' => $this->warehouse->id,
            'qty' => $qty,
        ]);
    }

    private function returned(string $qty, StockState $state = StockState::Quality, ?StockLot $lot = null): ClaimRmaReturn {
        return app(ClaimRmaService::class)->receive($this->announced($qty, $lot), $this->admin, ['stock_state' => $state]);
    }

    private function decide(ClaimRmaReturn $rma, ClaimRmaDisposition $disposition): void {
        app(ClaimRmaService::class)->decideDisposition($rma->fresh() ?? $rma, $this->admin, $disposition);
    }

    /** @return array{0: string, 1: string, 2: string, 3: string} physisch, QS, gesperrt, verfügbar */
    private function stock(): array {
        return [
            $this->ledger->balance($this->variant, $this->warehouse, StockState::Physical),
            $this->ledger->balance($this->variant, $this->warehouse, StockState::Quality),
            $this->ledger->balance($this->variant, $this->warehouse, StockState::Blocked),
            $this->ledger->available($this->variant, $this->warehouse),
        ];
    }

    private function bookQty(): string {
        return bcadd((string) StockValuation::query()->where('article_variant_id', $this->variant->id)->where('warehouse_id', $this->warehouse->id)->sole()->qty_on_hand, '0', 4);
    }

    /** Das Zahlenbeispiel: physisch 10, Rückläufer 2 in QS — die 10 bleiben verfügbar und gehen ab. */
    public function test_a_return_in_quality_hold_leaves_the_free_stock_available(): void {
        app(ValuationService::class)->receipt($this->variant, $this->warehouse, '10', '2.00');

        $this->returned('2');

        $this->assertSame(['12.0000', '2.0000', '0.0000', '10.0000'], $this->stock());
        $this->assertSame('12.0000', $this->bookQty(), 'Physischer Eigenbestand steht im Bewertungsbuch.');

        app(ValuationService::class)->issue($this->variant, $this->warehouse, '10');
        $this->assertSame(['2.0000', '2.0000', '0.0000', '0.0000'], $this->stock());

        // Die Quarantäne hält genau die Rückläufermenge zurück.
        $this->expectException(RuntimeException::class);
        app(ValuationService::class)->issue($this->variant, $this->warehouse, '1');
    }

    public function test_blocked_state_holds_the_return_the_same_way(): void {
        app(ValuationService::class)->receipt($this->variant, $this->warehouse, '10', '2.00');

        $this->returned('2', StockState::Blocked);

        $this->assertSame(['12.0000', '0.0000', '2.0000', '10.0000'], $this->stock());
    }

    public function test_restock_releases_the_hold_without_a_second_arrival(): void {
        app(ValuationService::class)->receipt($this->variant, $this->warehouse, '10', '2.00');
        $rma = $this->returned('2');

        $this->decide($rma, ClaimRmaDisposition::Restock);

        $this->assertSame(['12.0000', '0.0000', '0.0000', '12.0000'], $this->stock());
        $this->assertSame('12.0000', $this->bookQty());
        $this->assertFalse(StockMovement::query()->where('idempotency_key', 'claim-rma:' . $rma->id . ':restock-in')->exists());
    }

    public function test_scrap_and_return_to_supplier_take_the_stock_out_valued(): void {
        app(ValuationService::class)->receipt($this->variant, $this->warehouse, '10', '2.00');
        $scrapped = $this->returned('2');
        $sentBack = $this->returned('3');
        $this->assertSame(['15.0000', '5.0000', '0.0000', '10.0000'], $this->stock());

        $this->decide($scrapped, ClaimRmaDisposition::Scrap);
        $this->assertSame(['13.0000', '3.0000', '0.0000', '10.0000'], $this->stock());
        $scrap = StockMovement::query()->where('idempotency_key', 'claim-rma:' . $scrapped->id . ':scrap-stock')->sole();
        // Ohne bekannte Auslieferung kam der Rückläufer zum Durchschnitt 2,00 ins Buch und geht so wieder ab.
        $this->assertSame([StockMovementType::Scrap, '-2.0000', '4.0000'], [$scrap->movement_type, (string) $scrap->qty_base, $scrap->cost_total?->getAmount()]);

        $this->decide($sentBack, ClaimRmaDisposition::ReturnToSupplier);
        $this->assertSame(['10.0000', '0.0000', '0.0000', '10.0000'], $this->stock());
        $this->assertSame('10.0000', $this->bookQty());
    }

    public function test_repair_keeps_the_return_held_and_the_free_stock_available(): void {
        app(ValuationService::class)->receipt($this->variant, $this->warehouse, '10', '2.00');
        $rma = $this->returned('2');

        $this->decide($rma, ClaimRmaDisposition::Repair);

        $this->assertSame(['12.0000', '2.0000', '0.0000', '10.0000'], $this->stock());
    }

    /** Normalfall bleibt: „Beschädigt“ mindert die Verfügbarkeit nicht und kommt erst mit der Wiedereinlagerung in den Bestand. */
    public function test_damaged_returns_stay_beside_the_physical_stock(): void {
        app(ValuationService::class)->receipt($this->variant, $this->warehouse, '10', '2.00');

        $rma = $this->returned('2', StockState::Damaged);
        $this->assertSame(['10.0000', '0.0000', '0.0000', '10.0000'], $this->stock());
        $this->assertSame('2.0000', $this->ledger->balance($this->variant, $this->warehouse, StockState::Damaged));

        $this->decide($rma, ClaimRmaDisposition::Restock);
        $this->assertSame(['12.0000', '0.0000', '0.0000', '12.0000'], $this->stock());
        $this->assertSame('0.0000', $this->ledger->balance($this->variant, $this->warehouse, StockState::Damaged));
        $this->assertSame('12.0000', $this->bookQty());
    }

    /** Eine Chargensperre zieht den Rückläufer in Quarantäne nicht ein zweites Mal ab. */
    public function test_blocking_the_lot_does_not_hold_the_quarantined_return_twice(): void {
        $lots = app(LotService::class);
        $lot = $lots->register($this->variant, 'L-PUMPE');
        $lots->receiveIntoLot($this->variant, $this->warehouse, '10', '2.00', $lot);
        $rma = $this->returned('2', StockState::Quality, $lot);
        $this->assertSame(['12.0000', '2.0000', '0.0000', '10.0000'], $this->stock());

        $lots->block($lot, 'Rückruf', $this->admin);
        $this->assertSame(['12.0000', '2.0000', '10.0000', '0.0000'], $this->stock());

        // Freigabe aus der Quarantäne in die gesperrte Charge: die Menge bleibt gesperrt.
        $this->decide($rma, ClaimRmaDisposition::Restock);
        $this->assertSame(['12.0000', '0.0000', '12.0000', '0.0000'], $this->stock());

        $lots->unblock($lot->fresh() ?? $lot, 'ohne Befund', $this->admin);
        $this->assertSame(['12.0000', '0.0000', '0.0000', '12.0000'], $this->stock());
    }

    /** Rückläufer alten Musters: nur im Zustand gebucht. */
    private function legacyReturn(string $qty): ClaimRmaReturn {
        $rma = $this->announced($qty);
        $rma->fill(['stock_state' => StockState::Quality]);
        $rma->forceFill(['status' => ClaimRmaStatus::Received->value, 'received_at' => now(), 'received_by' => $this->admin->id])->save();
        $this->ledger->post(new StockPosting(
            $this->variant, $this->warehouse, StockState::Quality, bcadd($qty, '0', 4), StockMovementType::Return,
            idempotencyKey: 'claim-rma:' . $rma->id . ':receive', actorUserId: $this->admin->id, source: $rma,
        ));

        return $rma->refresh();
    }

    public function test_the_command_books_the_missing_physical_stock_of_old_returns(): void {
        app(ValuationService::class)->receipt($this->variant, $this->warehouse, '10', '2.00');
        $rma = $this->legacyReturn('2');
        // So stand es vorher: die 10 freien Stück galten nur zu 8 als verfügbar.
        $this->assertSame(['10.0000', '2.0000', '0.0000', '8.0000'], $this->stock());

        $this->artisan('inventory:returns:align-quarantine', ['--dry-run' => true])
            ->expectsOutputToContain('würde physisch nachgebucht')
            ->assertExitCode(0);
        $this->assertSame(['10.0000', '2.0000', '0.0000', '8.0000'], $this->stock());

        $this->artisan('inventory:returns:align-quarantine')->expectsOutputToContain('physisch nachgebucht')->assertExitCode(0);
        $this->assertSame(['12.0000', '2.0000', '0.0000', '10.0000'], $this->stock());
        $this->assertSame('12.0000', $this->bookQty());

        // Ein zweiter Lauf findet nichts mehr.
        $this->artisan('inventory:returns:align-quarantine')->expectsOutputToContain('Kein Rückläufer')->assertExitCode(0);
        $this->assertSame(['12.0000', '2.0000', '0.0000', '10.0000'], $this->stock());

        $this->decide($rma, ClaimRmaDisposition::Scrap);
        $this->assertSame(['10.0000', '0.0000', '0.0000', '10.0000'], $this->stock());
    }

    public function test_an_old_return_without_alignment_is_still_decided_the_old_way(): void {
        app(ValuationService::class)->receipt($this->variant, $this->warehouse, '10', '2.00');
        $restocked = $this->legacyReturn('2');
        $scrapped = $this->legacyReturn('1');

        $this->decide($restocked, ClaimRmaDisposition::Restock);
        $this->decide($scrapped, ClaimRmaDisposition::Scrap);

        $this->assertSame(['12.0000', '0.0000', '0.0000', '12.0000'], $this->stock());
        $this->assertSame('12.0000', $this->bookQty());
        $this->assertTrue(StockMovement::query()->where('idempotency_key', 'claim-rma:' . $restocked->id . ':restock-in')->exists());
        // Entschiedene Rückläufer fasst der Befehl nicht an.
        $this->artisan('inventory:returns:align-quarantine')->expectsOutputToContain('Kein Rückläufer')->assertExitCode(0);
    }
}
