<?php
/*
 * Created on   : Mon Nov 30 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : StocktakeLotBinTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use App\Enums\Integration\ExternalConflictStatus;
use App\Enums\Inventory\{OwnershipType, StockLotStatus, StockMovementType, StockState};
use App\Models\Article\{Article, ArticleVariant};
use App\Models\Customer\Customer;
use App\Models\Integration\PendingExternalConflict;
use App\Models\Inventory\{StockCount, StockCountLine, StockLot, StockMovement, Warehouse, WarehouseBin};
use App\Models\Platform\User;
use App\Services\Inventory\{InventoryConflictResolver, InventoryLedger, LotService, LotStockReader, StockOwner, StockPosting, StocktakeService};
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * MVP-1884: Die Inventur friert und bucht je Charge, Lagerplatz und
 * Eigentümer. Vorher: Charge L1 Buch 10 auf Platz A, gezählt 8 — die Variante
 * stand richtig bei 8, Charge und Platz blieben bei 10 und „ohne Charge/ohne
 * Platz“ bei −2. Dieselbe Lücke hatte die Gegenbuchung eines Spiegelkonflikts.
 */
final class StocktakeLotBinTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private StocktakeService $stocktake;

    private InventoryLedger $ledger;

    private Warehouse $warehouse;

    private ArticleVariant $variant;

    private WarehouseBin $binA;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->organization->id);
        $this->stocktake = app(StocktakeService::class);
        $this->ledger = app(InventoryLedger::class);
        $this->warehouse = Warehouse::factory()->create(['organization_id' => $this->organization->id]);
        $article = Article::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Dichtmasse']);
        $this->variant = ArticleVariant::factory()->create([
            'organization_id' => $this->organization->id,
            'article_id' => $article->id,
            'is_default' => true,
            'option_signature' => 'default-' . $article->id,
            'sku' => 'DICHT-310',
        ]);
        $this->binA = $this->bin('A-01');
    }

    private function bin(string $code): WarehouseBin {
        return WarehouseBin::factory()->create(['organization_id' => $this->organization->id, 'warehouse_id' => $this->warehouse->id, 'code' => $code]);
    }

    private function lot(string $lotNo): StockLot {
        return app(LotService::class)->register($this->variant, $lotNo);
    }

    private function stock(string $qty, ?StockLot $lot = null, ?WarehouseBin $bin = null, OwnershipType $ownership = OwnershipType::Own, ?string $ownerRef = null): StockMovement {
        return $this->ledger->post(new StockPosting(
            $this->variant, $this->warehouse, StockState::Physical, bcadd($qty, '0', 4), StockMovementType::Receipt, $ownership,
            ownerRef: $ownerRef, stockLotId: $lot?->id, bin: $bin,
        ));
    }

    private function lotBalance(StockLot $lot): string {
        return app(LotStockReader::class)->balancesOf([$lot])[$lot->id];
    }

    private function physical(): string {
        return $this->ledger->balance($this->variant, $this->warehouse, StockState::Physical);
    }

    /** @return \Illuminate\Support\Collection<int, StockCountLine> */
    private function physicalLines(StockCount $count) {
        return $count->lines()->where('stock_state', StockState::Physical->value)->orderBy('id')->get();
    }

    /** Das Zahlenbeispiel: die Korrektur trifft Charge und Platz, nichts landet bei „ohne Charge/ohne Platz“. */
    public function test_a_difference_is_booked_on_the_lot_and_bin_that_were_counted(): void {
        $lot = $this->lot('L1');
        $this->stock('10', $lot, $this->binA);

        $count = $this->stocktake->open($this->warehouse);
        $line = $this->physicalLines($count)->sole();
        $this->assertSame([$lot->id, $this->binA->id, '10.0000'], [$line->stock_lot_id, $line->bin_id, $line->book_qty]);

        $this->stocktake->recordCount($line, '8');
        $this->stocktake->applyDifferences($count);

        $this->assertSame('8.0000', $this->physical());
        $this->assertSame('8.0000', $this->lotBalance($lot));
        $this->assertSame([$this->binA->id => '8.0000'], $this->ledger->balancesByBin($this->variant, $this->warehouse));
        $correction = StockMovement::query()->where('idempotency_key', StocktakeService::LINE_KEY_PREFIX . $line->id)->sole();
        $this->assertSame([$lot->id, $this->binA->id, '-2.0000'], [$correction->stock_lot_id, $correction->bin_id, (string) $correction->qty_base]);
    }

    public function test_a_variant_in_three_lots_gives_three_lines(): void {
        $lots = [$this->lot('L1'), $this->lot('L2'), $this->lot('L3')];
        $this->stock('10', $lots[0]);
        $this->stock('4', $lots[1]);
        $this->stock('6', $lots[2], $this->binA);

        $count = $this->stocktake->open($this->warehouse);
        $lines = $this->physicalLines($count);
        $this->assertSame(
            [[$lots[0]->id, null, '10.0000'], [$lots[1]->id, null, '4.0000'], [$lots[2]->id, $this->binA->id, '6.0000']],
            $lines->map(fn (StockCountLine $line): array => [$line->stock_lot_id, $line->bin_id, $line->book_qty])->all(),
        );

        // Nur die mittlere Charge weicht ab.
        $this->stocktake->recordCount($lines[0], '10');
        $this->stocktake->recordCount($lines[1], '5');
        $this->stocktake->recordCount($lines[2], '6');
        $this->stocktake->applyDifferences($count);

        $this->assertSame(['10.0000', '5.0000', '6.0000'], [$this->lotBalance($lots[0]), $this->lotBalance($lots[1]), $this->lotBalance($lots[2])]);
        $this->assertSame('21.0000', $this->physical());
    }

    /** Normalfall bleibt: ohne Charge und Platz eine Zeile je Variante, die Korrektur ohne Merkmale. */
    public function test_stock_without_lot_and_bin_keeps_one_plain_line(): void {
        $this->stock('10');

        $count = $this->stocktake->open($this->warehouse);
        $line = $this->physicalLines($count)->sole();
        $this->assertSame([null, null, null, '10.0000'], [$line->stock_lot_id, $line->bin_id, $line->owner_ref, $line->book_qty]);

        $this->stocktake->recordCount($line, '12');
        $this->stocktake->applyDifferences($count);

        $correction = StockMovement::query()->where('idempotency_key', StocktakeService::LINE_KEY_PREFIX . $line->id)->sole();
        $this->assertSame([null, null, null, '2.0000'], [$correction->stock_lot_id, $correction->bin_id, $correction->owner_ref, (string) $correction->qty_base]);
        $this->assertSame('12.0000', $this->physical());
    }

    /** Eine verbrauchte Charge und ein geleerter Platz erzeugen keine Nullzeilen. */
    public function test_empty_lots_and_bins_add_no_lines(): void {
        $used = $this->lot('L-ALT');
        $this->stock('5', $used, $this->binA);
        $this->stock('-5', $used, $this->binA);
        $this->stock('3');

        $line = $this->physicalLines($this->stocktake->open($this->warehouse))->sole();

        $this->assertSame([null, null, '3.0000'], [$line->stock_lot_id, $line->bin_id, $line->book_qty]);
    }

    public function test_customer_stock_is_counted_and_corrected_per_owner(): void {
        $first = StockOwner::ref(Customer::factory()->create(['organization_id' => $this->organization->id]));
        $second = StockOwner::ref(Customer::factory()->create(['organization_id' => $this->organization->id]));
        $this->stock('5', ownership: OwnershipType::Customer, ownerRef: $first);
        $this->stock('7', ownership: OwnershipType::Customer, ownerRef: $second);

        $count = $this->stocktake->open($this->warehouse);
        $lines = $this->physicalLines($count)->keyBy('owner_ref');
        $this->assertSame(['5.0000', '7.0000'], [$lines[$first]->book_qty, $lines[$second]->book_qty]);

        $this->stocktake->recordCount($lines[$first], '5');
        $this->stocktake->recordCount($lines[$second], '4');
        $this->stocktake->applyDifferences($count);

        $correction = StockMovement::query()->where('movement_type', StockMovementType::Correction->value)->sole();
        $this->assertSame([$second, OwnershipType::Customer, '-3.0000'], [$correction->owner_ref, $correction->ownership_type, (string) $correction->qty_base]);
        $owned = fn (string $ref): string => bcadd((string) StockMovement::query()->where('owner_ref', $ref)->get()->reduce(fn (string $sum, StockMovement $m): string => bcadd($sum, (string) $m->qty_base, 4), '0'), '0', 4);
        $this->assertSame(['5.0000', '4.0000'], [$owned($first), $owned($second)]);
    }

    /** Die Schieflage einer früheren Inventur (Charge 10, „ohne Charge“ −2) steht in zwei Zeilen und lässt sich wegzählen. */
    public function test_an_old_mismatch_shows_up_as_two_lines_and_can_be_counted_away(): void {
        $lot = $this->lot('L1');
        $this->stock('10', $lot);
        $this->stock('-2');

        $count = $this->stocktake->open($this->warehouse);
        $lines = $this->physicalLines($count);
        $this->assertSame([[null, '-2.0000'], [$lot->id, '10.0000']], $lines->map(fn (StockCountLine $line): array => [$line->stock_lot_id, $line->book_qty])->all());

        $this->stocktake->recordCount($lines[0], '0');
        $this->stocktake->recordCount($lines[1], '8');
        $this->stocktake->applyDifferences($count);

        $this->assertSame(['8.0000', '8.0000'], [$this->physical(), $this->lotBalance($lot)]);
    }

    /** Zeilen älterer Zählungen tragen keine Merkmale und buchen wie bisher ohne Charge und Platz. */
    public function test_lines_of_older_counts_stay_valid_without_attributes(): void {
        $lot = $this->lot('L1');
        $this->stock('10', $lot, $this->binA);
        $count = $this->stocktake->open($this->warehouse);
        $count->lines()->delete();
        $old = $count->lines()->create(['article_variant_id' => $this->variant->id, 'stock_state' => 'physical', 'ownership_type' => 'own', 'book_qty' => '10']);

        $this->stocktake->recordCount($old, '9');
        $this->stocktake->applyDifferences($count);

        $correction = StockMovement::query()->where('idempotency_key', StocktakeService::LINE_KEY_PREFIX . $old->id)->sole();
        $this->assertSame([null, null, '-1.0000'], [$correction->stock_lot_id, $correction->bin_id, (string) $correction->qty_base]);
        $this->assertSame('9.0000', $this->physical());
    }

    public function test_stock_of_a_merged_lot_is_counted_at_its_target_lot(): void {
        $target = $this->lot('L-ZIEL');
        $merged = $this->lot('L-ALT');
        $this->stock('4', $target);
        $this->stock('6', $merged);
        $merged->forceFill(['status' => StockLotStatus::Merged, 'merged_into_lot_id' => $target->id])->save();

        $line = $this->physicalLines($this->stocktake->open($this->warehouse))->sole();

        $this->assertSame([$target->id, '10.0000'], [$line->stock_lot_id, $line->book_qty]);
    }

    public function test_a_lot_code_scan_hits_the_line_of_its_lot_and_a_plain_scan_is_not_guessed(): void {
        $first = $this->lot('L1');
        $second = $this->lot('L2');
        $this->stock('10', $first);
        $this->stock('4', $second);
        $count = $this->stocktake->open($this->warehouse);

        $line = $this->stocktake->addByScan($count, 'L2', '3');
        $this->assertSame([$second->id, '3.0000'], [$line->stock_lot_id, $line->counted_qty]);

        try {
            $this->stocktake->addByScan($count, 'DICHT-310', '1');
            $this->fail('Ein Scan ohne Charge wurde einer von zwei Chargenzeilen zugeschlagen.');
        } catch (RuntimeException $e) {
            $this->assertSame(__('inventory.count_ui.scan_ambiguous'), $e->getMessage());
        }
        $this->assertSame([null, '3.0000'], $this->physicalLines($count)->map(fn (StockCountLine $l): ?string => $l->counted_qty)->all());
    }

    public function test_the_count_page_shows_lot_bin_and_owner_per_line(): void {
        $admin = User::factory()->admin()->create(['organization_id' => $this->organization->id]);
        $customer = Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Werkstatt Lindenhof']);
        $this->stock('10', $this->lot('L-SICHT'), $this->binA);
        $this->stock('2', ownership: OwnershipType::Customer, ownerRef: StockOwner::ref($customer));
        $count = $this->stocktake->open($this->warehouse);

        $html = $this->actingAs($admin)->get(route('inventory.counts.show', $count))->assertOk()->getContent();

        $this->assertStringContainsString('L-SICHT', $html);
        $this->assertStringContainsString('A-01', $html);
        $this->assertStringContainsString('Werkstatt Lindenhof', $html);
        $this->assertStringContainsString(e(__('inventory.count_ui.no_lot')), $html);
    }

    /** Die Gegenbuchung eines Spiegelkonflikts übernimmt Charge, Platz und Eigentümer der Ursprungsbewegung. */
    public function test_compensation_takes_lot_bin_and_owner_from_the_original_movement(): void {
        $lot = $this->lot('L1');
        $this->stock('10', $lot, $this->binA);
        $issue = $this->ledger->issue($this->variant, $this->warehouse, '4', bin: $this->binA, lot: $lot)->first();
        $this->assertSame('6.0000', $this->lotBalance($lot));

        $reversal = app(InventoryConflictResolver::class)->compensate($this->conflictFor($issue), null);

        $this->assertSame([$lot->id, $this->binA->id, '4.0000'], [$reversal->stock_lot_id, $reversal->bin_id, (string) $reversal->qty_base]);
        $this->assertSame(['10.0000', '10.0000'], [$this->physical(), $this->lotBalance($lot)]);
        $this->assertSame([$this->binA->id => '10.0000'], $this->ledger->balancesByBin($this->variant, $this->warehouse));

        $owner = StockOwner::ref(Customer::factory()->create(['organization_id' => $this->organization->id]));
        $owned = $this->stock('3', ownership: OwnershipType::Customer, ownerRef: $owner);
        $back = app(InventoryConflictResolver::class)->compensate($this->conflictFor($owned), null);
        $this->assertSame([$owner, OwnershipType::Customer, '-3.0000'], [$back->owner_ref, $back->ownership_type, (string) $back->qty_base]);
    }

    /** Normalfall der Kompensation bleibt: ohne Charge und Platz eine Gegenbuchung ohne Merkmale. */
    public function test_compensation_of_a_plain_movement_stays_plain(): void {
        $receipt = $this->stock('50');

        $reversal = app(InventoryConflictResolver::class)->compensate($this->conflictFor($receipt), null);

        $this->assertSame([null, null, null, '-50.0000'], [$reversal->stock_lot_id, $reversal->bin_id, $reversal->owner_ref, (string) $reversal->qty_base]);
        $this->assertSame('0.0000', $this->physical());
    }

    private function conflictFor(StockMovement $movement): PendingExternalConflict {
        return PendingExternalConflict::query()->create([
            'organization_id' => $this->organization->id,
            'plugin_id' => 'jtl',
            'conflict_type' => 'inventory_outbox',
            'referenceable_type' => $movement->getMorphClass(),
            'referenceable_id' => $movement->id,
            'local_snapshot' => ['qty_base' => $movement->qty_base, 'stock_state' => $movement->stock_state->value],
            'remote_snapshot' => [],
            'status' => ExternalConflictStatus::Open,
        ]);
    }
}
