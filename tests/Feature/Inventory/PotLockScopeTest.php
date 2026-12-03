<?php
/*
 * Created on   : Thu Dec 03 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PotLockScopeTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use App\Enums\Inventory\{OwnershipType, StockState};
use App\Models\Article\{Article, ArticleVariant};
use App\Models\Inventory\{StockLot, Warehouse, WarehouseBin};
use App\Services\Inventory\{InventoryLedger, LotService, ReservationService, ValuationService};
use Closure;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * MVP-1944: Der Topf wird nur über Variante und Lager gesperrt. Organisation, Zustand, Platz oder Charge als Bedingung
 * ließen MariaDB weitere Indizes dazunehmen und fremde Töpfe mitsperren (gemessen). SQLite kennt keine Sperren; geprüft
 * ist die Form der Abfrage und dass das Ergebnis dabei dasselbe bleibt.
 */
final class PotLockScopeTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private Warehouse $warehouse;

    private ArticleVariant $variant;

    private InventoryLedger $ledger;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        $this->warehouse = Warehouse::factory()->create(['organization_id' => $this->organization->id]);
        $article = Article::factory()->create(['organization_id' => $this->organization->id, 'base_unit' => 'Stk']);
        $this->variant = ArticleVariant::factory()->create(['organization_id' => $this->organization->id, 'article_id' => $article->id, 'is_default' => true, 'option_signature' => 'default']);
        $this->ledger = app(InventoryLedger::class);
    }

    /** @return list<string> Abfragen auf die Bewegungen des Topfs, ohne Anführungszeichen */
    private function potQueries(Closure $action): array {
        $seen = [];
        $active = true;
        DB::listen(function (QueryExecuted $query) use (&$seen, &$active): void {
            $sql = str_replace(['`', '"'], '', strtolower($query->sql));
            if ($active && preg_match('/^select .* from stock_movements where article_variant_id = \? and warehouse_id = \?/', $sql) === 1) {
                $seen[] = $sql;
            }
        });
        $action();
        $active = false;

        return $seen;
    }

    private function lot(string $no, string $qty): StockLot {
        $lot = app(LotService::class)->register($this->variant, $no);
        app(LotService::class)->receiveIntoLot($this->variant, $this->warehouse, $qty, '2.00', $lot);

        return $lot;
    }

    public function test_issue_and_reservation_lock_the_pot_only_by_variant_and_warehouse(): void {
        $this->lot('CH-1', '10');
        $ways = [
            'Abgang' => fn () => app(ValuationService::class)->issue($this->variant, $this->warehouse, '2'),
            'Reservierung' => fn () => app(ReservationService::class)->reserve($this->variant, $this->warehouse, '1'),
            'Saldo' => fn () => $this->ledger->balance($this->variant, $this->warehouse, StockState::Physical, OwnershipType::Own, forUpdate: true),
        ];
        foreach ($ways as $name => $way) {
            // Die sperrende Abfrage liest alle Merkmale; ungesperrte Auskünfte daneben dürfen weiter filtern.
            $locking = array_values(array_filter($this->potQueries($way), static fn (string $sql): bool => str_starts_with($sql, 'select bin_id, stock_lot_id, stock_state, ')));
            $this->assertNotSame([], $locking, $name);
            foreach ($locking as $sql) {
                $this->assertMatchesRegularExpression('/where article_variant_id = \? and warehouse_id = \?(?: for update)?$/', $sql, $name);
            }
        }
        // Die Zuteilung des Abgangs sucht ihre Chargen nicht mehr über den Chargenindex.
        $byLot = array_filter($this->potQueries($ways['Abgang']), static fn (string $sql): bool => str_contains($sql, 'stock_lot_id is not null') && ! str_contains($sql, 'source_type'));
        $this->assertSame([], $byLot);
    }

    /** Die Filter liegen jetzt in PHP: Zustand, Platz, Eigentum und Eigentümer zählen wie vorher. */
    public function test_the_available_stock_still_respects_place_ownership_and_owner(): void {
        $bin = WarehouseBin::factory()->create(['organization_id' => $this->organization->id, 'warehouse_id' => $this->warehouse->id]);
        app(ValuationService::class)->receipt($this->variant, $this->warehouse, '10', '2.00');
        app(ValuationService::class)->receipt($this->variant, $this->warehouse, '4', '2.00', bin: $bin);
        $this->ledger->receipt($this->variant, $this->warehouse, '7', OwnershipType::Customer, ownerRef: 'customer:1');
        $this->ledger->reserve($this->variant, $this->warehouse, '3');

        $this->assertSame('18.0000', $this->ledger->availableForUpdate($this->variant, $this->warehouse));
        $this->assertSame('4.0000', $this->ledger->availableForUpdate($this->variant, $this->warehouse, $bin));
        $this->assertSame('11.0000', $this->ledger->availableForUpdate($this->variant, $this->warehouse, ownership: OwnershipType::Own));
        $this->assertSame('7.0000', $this->ledger->availableForUpdate($this->variant, $this->warehouse, ownership: OwnershipType::Customer, ownerRef: 'customer:1'));
        $this->assertSame('0.0000', $this->ledger->availableForUpdate($this->variant, $this->warehouse, ownership: OwnershipType::Customer, ownerRef: 'customer:2'));
        $this->assertSame('14.0000', $this->ledger->balance($this->variant, $this->warehouse, StockState::Physical, OwnershipType::Own, forUpdate: true));
        $this->assertSame('4.0000', $this->ledger->balance($this->variant, $this->warehouse, StockState::Physical, OwnershipType::Own, $bin, forUpdate: true));
    }

    public function test_the_allocation_still_takes_only_lots_of_the_chosen_place(): void {
        $bin = WarehouseBin::factory()->create(['organization_id' => $this->organization->id, 'warehouse_id' => $this->warehouse->id]);
        $inBin = $this->lot('CH-1', '5');
        $this->lot('CH-2', '5');
        DB::table('stock_movements')->where('stock_lot_id', $inBin->id)->update(['bin_id' => $bin->id]);

        $issue = app(ValuationService::class)->issue($this->variant, $this->warehouse, '2', bin: $bin);

        $this->assertSame([$inBin->id], collect(iterator_to_array($issue))->pluck('stock_lot_id')->unique()->values()->all());
    }

    /** Zwei offene Reservierungen in verschiedenen Plätzen: die manuelle Freigabe zählt nur die des eigenen Topfs. */
    public function test_the_manual_release_still_counts_only_reservations_of_the_same_place(): void {
        $bin = WarehouseBin::factory()->create(['organization_id' => $this->organization->id, 'warehouse_id' => $this->warehouse->id]);
        app(ValuationService::class)->receipt($this->variant, $this->warehouse, '10', '2.00');
        app(ValuationService::class)->receipt($this->variant, $this->warehouse, '10', '2.00', bin: $bin);
        app(ReservationService::class)->reserve($this->variant, $this->warehouse, '3', bin: $bin);
        $this->ledger->reserve($this->variant, $this->warehouse, '4');

        app(ReservationService::class)->releaseUnassigned($this->variant, $this->warehouse, '4');
        $this->assertSame('3.0000', $this->ledger->balance($this->variant, $this->warehouse, StockState::Reserved));

        $this->expectException(RuntimeException::class);
        app(ReservationService::class)->releaseUnassigned($this->variant, $this->warehouse, '1', bin: $bin);
    }
}
