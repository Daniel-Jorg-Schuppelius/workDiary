<?php
/*
 * Created on   : Wed Dec 02 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : RmaAlignStaleModelTest.php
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
use App\Models\Inventory\{StockMovement, Warehouse};
use App\Models\Platform\User;
use App\Services\Claims\{ClaimCaseService, ClaimRmaService};
use App\Services\Inventory\Claims\InventoryRmaStockHandler;
use App\Services\Inventory\{InventoryLedger, StockPosting};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/** `inventory:returns:align-quarantine` prüft unter der Sperre der Rücksendung, nicht am geladenen Modell (MVP-1909). */
final class RmaAlignStaleModelTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $admin;

    private ArticleVariant $variant;

    private Warehouse $warehouse;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->organization->id);
        $this->admin = User::factory()->admin()->create(['organization_id' => $this->organization->id]);
        $article = Article::factory()->create(['organization_id' => $this->organization->id, 'base_unit' => 'Stk', 'currency' => 'EUR']);
        $this->variant = ArticleVariant::factory()->create([
            'organization_id' => $this->organization->id, 'article_id' => $article->id,
            'is_default' => true, 'option_signature' => 'default', 'currency' => 'EUR',
        ]);
        $this->warehouse = Warehouse::factory()->create(['organization_id' => $this->organization->id]);
    }

    public function test_state_changed_after_loading_is_respected(): void {
        $stale = $this->legacyReturn('2');
        ClaimRmaReturn::query()->whereKey($stale->id)->update(['stock_state' => StockState::Damaged->value]);

        $this->assertNull(app(InventoryRmaStockHandler::class)->alignHeldStock($stale, true));

        $this->assertSame('0.0000', $this->physical());
    }

    public function test_return_decided_after_loading_is_not_booked_again(): void {
        $stale = $this->legacyReturn('2');
        app(ClaimRmaService::class)->decideDisposition(ClaimRmaReturn::query()->findOrFail($stale->id), $this->admin, ClaimRmaDisposition::Scrap);

        $this->assertNull(app(InventoryRmaStockHandler::class)->alignHeldStock($stale, true));

        $this->assertSame('0.0000', $this->physical());
        $this->assertFalse(StockMovement::query()->where('idempotency_key', 'claim-rma:' . $stale->id . ':receive-stock')->exists());
    }

    public function test_undecided_return_is_still_aligned(): void {
        $rma = $this->legacyReturn('2');

        $this->assertSame('2.0000', app(InventoryRmaStockHandler::class)->alignHeldStock($rma, false));
        $this->assertSame('0.0000', $this->physical());
        $this->assertSame('2.0000', app(InventoryRmaStockHandler::class)->alignHeldStock($rma, true));
        $this->assertSame('2.0000', $this->physical());
    }

    private function physical(): string {
        return app(InventoryLedger::class)->balance($this->variant, $this->warehouse, StockState::Physical);
    }

    private function legacyReturn(string $qty): ClaimRmaReturn {
        $case = app(ClaimCaseService::class)->open($this->organization, $this->admin, [
            'title' => 'Pumpe läuft nicht an', 'source' => 'manual', 'priority' => 'normal', 'severity' => 'minor',
            'customer_id' => Customer::factory()->create(['organization_id' => $this->organization->id])->id,
        ]);
        $rma = app(ClaimRmaService::class)->announce($case, [
            'article_id' => $this->variant->article_id, 'article_variant_id' => $this->variant->id,
            'warehouse_id' => $this->warehouse->id, 'qty' => $qty,
        ]);
        $rma->fill(['stock_state' => StockState::Quality]);
        $rma->forceFill(['status' => ClaimRmaStatus::Received->value, 'received_at' => now(), 'received_by' => $this->admin->id])->save();
        app(InventoryLedger::class)->post(new StockPosting(
            $this->variant, $this->warehouse, StockState::Quality, bcadd($qty, '0', 4), StockMovementType::Return,
            idempotencyKey: 'claim-rma:' . $rma->id . ':receive', actorUserId: $this->admin->id, source: $rma,
        ));

        return $rma->refresh();
    }
}
