<?php
/*
 * Created on   : Mon Nov 30 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : FifoShortfallLockTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use App\Enums\Inventory\{OwnershipType, StockState};
use App\Models\Article\{Article, ArticleVariant};
use App\Models\Inventory\{StockValuationLayer, Warehouse, WarehouseBin};
use App\Services\Inventory\{FifoValuationService, InventoryLedger, LotStockReader};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * FIFO/FEFO liest die Unterdeckung sperrend (MVP-1896). Zwei Sitzungen lassen sich hier nicht fahren, deshalb prüft
 * der Test, dass jeder Lesezugriff auf den Eigenbestand im Zugang mit Sperre läuft und das Ergebnis gleich bleibt.
 */
final class FifoShortfallLockTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    public function test_a_receipt_reads_the_shortfall_with_a_lock(): void {
        $this->setUpOrganization();
        $ledger = new class(app(LotStockReader::class)) extends InventoryLedger {
            /** @var list<bool> */
            public array $ownBalanceLocks = [];

            public function balance(ArticleVariant $variant, Warehouse $warehouse, StockState $state, ?OwnershipType $ownership = null, ?WarehouseBin $bin = null, bool $forUpdate = false): string {
                if ($state === StockState::Physical && $ownership === OwnershipType::Own) {
                    $this->ownBalanceLocks[] = $forUpdate;
                }

                return parent::balance($variant, $warehouse, $state, $ownership, $bin, $forUpdate);
            }
        };
        $this->app->instance(InventoryLedger::class, $ledger);
        $this->app->forgetInstance(FifoValuationService::class);
        $fifo = app(FifoValuationService::class);

        $warehouse = Warehouse::factory()->create(['organization_id' => $this->organization->id]);
        $article = Article::factory()->create(['organization_id' => $this->organization->id]);
        $variant = ArticleVariant::factory()->create(['organization_id' => $this->organization->id, 'article_id' => $article->id, 'is_default' => true, 'option_signature' => 'default']);

        $fifo->receipt($variant, $warehouse, '5', '10.00');
        $fifo->issue($variant, $warehouse, '5');
        $fifo->issue($variant, $warehouse, '5', allowNegative: true);

        $ledger->ownBalanceLocks = [];
        $fifo->receipt($variant, $warehouse, '8', '12.00');

        $this->assertNotSame([], $ledger->ownBalanceLocks);
        $this->assertNotContains(false, $ledger->ownBalanceLocks, 'Die Unterdeckung wurde ohne Sperre gelesen.');
        // 8 Zugang − 5 Unterdeckung = 3 als Schicht.
        $this->assertSame('3.0000', bcadd((string) StockValuationLayer::query()->where('article_variant_id', $variant->id)->where('qty_remaining', '>', 0)->sole()->qty_remaining, '0', 4));
    }
}
