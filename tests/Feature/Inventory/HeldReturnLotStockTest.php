<?php
/*
 * Created on   : Mon Nov 30 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : HeldReturnLotStockTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use App\Enums\Claims\ClaimRmaDisposition;
use App\Enums\Inventory\StockState;
use App\Models\Article\{Article, ArticleVariant};
use App\Models\Claims\ClaimRmaReturn;
use App\Models\Customer\Customer;
use App\Models\Inventory\{StockLot, StockMovement, Warehouse};
use App\Models\Platform\User;
use App\Services\Claims\{ClaimCaseService, ClaimRmaService};
use App\Services\Inventory\{LotService, LotStockReader, PickListBuilder, ValuationService};
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Chargensaldo ohne zurückgehaltene Rückläufer (MVP-1889): ein Rückläufer in Quarantäne steht physisch in seiner
 * Charge, wird aber weder gepickt noch einem Abgang zugeteilt. Chargenliste und Inventur zählen ihn weiter.
 */
final class HeldReturnLotStockTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $admin;

    private Customer $customer;

    private Article $article;

    private ArticleVariant $variant;

    private Warehouse $warehouse;

    private StockLot $early;

    private StockLot $late;

    protected function setUp(): void {
        parent::setUp();
        $this->travelTo('2027-03-15 10:00:00');
        $this->setUpOrganization();
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->organization->id);
        $this->admin = User::factory()->admin()->create(['organization_id' => $this->organization->id]);
        $this->customer = Customer::factory()->create(['organization_id' => $this->organization->id]);
        $this->article = Article::factory()->create(['organization_id' => $this->organization->id, 'base_unit' => 'Stk', 'currency' => 'EUR']);
        $this->variant = ArticleVariant::factory()->create([
            'organization_id' => $this->organization->id, 'article_id' => $this->article->id,
            'is_default' => true, 'option_signature' => 'default', 'currency' => 'EUR',
        ]);
        $this->warehouse = Warehouse::factory()->create(['organization_id' => $this->organization->id]);

        // Charge „früh“ 5 Stück, „spät“ 5 Stück; FEFO nimmt zuerst „früh“.
        $lots = app(LotService::class);
        $this->early = $lots->register($this->variant, 'L-FRUEH', '2027-06-01');
        $this->late = $lots->register($this->variant, 'L-SPAET', '2027-12-01');
        $lots->receiveIntoLot($this->variant, $this->warehouse, '5', '2.00', $this->early);
        $lots->receiveIntoLot($this->variant, $this->warehouse, '5', '2.00', $this->late);
    }

    private function returned(StockLot $lot, string $qty, StockState $state = StockState::Quality): ClaimRmaReturn {
        $case = app(ClaimCaseService::class)->open($this->organization, $this->admin, [
            'title' => 'Dichtung porös', 'source' => 'manual', 'priority' => 'normal', 'severity' => 'minor',
            'customer_id' => $this->customer->id,
        ]);
        $rmas = app(ClaimRmaService::class);
        $rma = $rmas->announce($case, [
            'article_id' => $this->article->id, 'article_variant_id' => $this->variant->id,
            'stock_lot_id' => $lot->id, 'qty' => $qty,
        ]);

        return $rmas->receive($rma, $this->admin, ['warehouse_id' => $this->warehouse->id, 'stock_state' => $state]);
    }

    /** @return array<string, string> Chargennummer → entnehmbarer Saldo */
    private function issuable(): array {
        $result = [];
        foreach (app(LotStockReader::class)->issuableBalances($this->variant, $this->warehouse)[0] ?? [] as [$lot, $balance]) {
            $result[$lot->lot_no] = $balance->getValue();
        }
        ksort($result);

        return $result;
    }

    /** @return array<string, string> Chargennummer → abgebuchte Menge */
    private function issuedByLot(): array {
        $result = [];
        foreach (StockMovement::query()->where('article_variant_id', $this->variant->id)->where('movement_type', 'issue')->with('lot')->get() as $movement) {
            $key = (string) ($movement->lot->lot_no ?? '');
            $result[$key] = bcadd($result[$key] ?? '0', bcmul((string) $movement->qty_base, '-1', 4), 4);
        }
        ksort($result);

        return $result;
    }

    public function test_the_held_return_stays_in_the_physical_lot_balance_but_not_in_the_issuable_one(): void {
        $this->returned($this->early, '3');
        $reader = app(LotStockReader::class);

        // Physisch 8 (Chargenliste, Inventur, Sperre), entnehmbar 5.
        $this->assertSame('8.0000', $reader->balancesOf([$this->early])[$this->early->id]);
        $this->assertSame('8.0000', $reader->balances($this->variant, $this->warehouse)[0][$this->early->id][1]->getValue());
        $this->assertSame(['L-FRUEH' => '5.0000', 'L-SPAET' => '5.0000'], $this->issuable());
        $this->assertSame('3.0000', $reader->heldReturnsByPlace($this->variant, $this->warehouse)[0]->getValue());
    }

    public function test_fefo_allocation_skips_the_held_return(): void {
        $this->returned($this->early, '3');

        // Verfügbar 10; vorher hätte „früh“ alle 7 getragen, darunter Ware in Qualitätsprüfung.
        app(ValuationService::class)->issue($this->variant, $this->warehouse, '7');

        $this->assertSame(['L-FRUEH' => '5.0000', 'L-SPAET' => '2.0000'], $this->issuedByLot());
        $this->assertSame(['L-FRUEH' => '0.0000', 'L-SPAET' => '3.0000'], $this->issuable());
    }

    public function test_a_chosen_lot_does_not_cover_an_issue_with_its_held_return(): void {
        $this->returned($this->early, '3');

        try {
            app(ValuationService::class)->issue($this->variant, $this->warehouse, '6', lot: $this->early);
            $this->fail('Die Ware in Qualitätsprüfung hat die Entnahme gedeckt.');
        } catch (RuntimeException $e) {
            $this->assertSame(__('inventory.lot.error.insufficient', ['lot' => 'L-FRUEH']), $e->getMessage());
        }
        $this->assertSame([], $this->issuedByLot());

        app(ValuationService::class)->issue($this->variant, $this->warehouse, '5', lot: $this->early);
        $this->assertSame(['L-FRUEH' => '5.0000'], $this->issuedByLot());
    }

    public function test_the_pick_list_does_not_suggest_the_held_return(): void {
        $this->returned($this->early, '3');

        $list = app(PickListBuilder::class)->fromLines([['variant' => $this->variant, 'warehouse' => $this->warehouse, 'qty' => '7']]);

        $this->assertSame(
            [['L-FRUEH', '5.0000', '5.0000'], ['L-SPAET', '2.0000', '5.0000']],
            array_map(static fn ($line): array => [$line->lot?->lot_no, $line->qty, $line->available], $list->lines),
        );
    }

    public function test_a_lot_that_holds_only_returns_is_neither_offered_nor_picked(): void {
        $only = app(LotService::class)->register($this->variant, 'L-NUR-RUECK', '2027-04-01');
        $this->returned($only, '2', StockState::Blocked);
        $reader = app(LotStockReader::class);

        $this->assertSame('2.0000', $reader->balancesOf([$only])[$only->id]);
        $this->assertNotContains('L-NUR-RUECK', array_map(static fn (array $entry): string => $entry[0]->lot_no, $reader->issuableIn($this->warehouse)));

        // Die älteste Charge hält nur den Rückläufer: gepickt wird ab „früh“; der Rest ohne Charge zeigt keinen freien Bestand.
        $list = app(PickListBuilder::class)->fromLines([['variant' => $this->variant, 'warehouse' => $this->warehouse, 'qty' => '11']]);
        $this->assertSame(
            [['L-FRUEH', '5.0000', '5.0000'], ['L-SPAET', '5.0000', '5.0000'], [null, '1.0000', '0.0000']],
            array_map(static fn ($line): array => [$line->lot?->lot_no, $line->qty, $line->available], $list->lines),
        );
    }

    public function test_restocking_makes_the_return_issuable_again(): void {
        $rma = $this->returned($this->early, '3');

        app(ClaimRmaService::class)->decideDisposition($rma->fresh() ?? $rma, $this->admin, ClaimRmaDisposition::Restock);

        $this->assertSame(['L-FRUEH' => '8.0000', 'L-SPAET' => '5.0000'], $this->issuable());
        $this->assertSame([], app(LotStockReader::class)->heldReturnsByPlace($this->variant, $this->warehouse));
    }

    public function test_scrapping_the_return_leaves_the_rest_of_the_lot_issuable(): void {
        $rma = $this->returned($this->early, '3');

        app(ClaimRmaService::class)->decideDisposition($rma->fresh() ?? $rma, $this->admin, ClaimRmaDisposition::Scrap);

        $this->assertSame(['L-FRUEH' => '5.0000', 'L-SPAET' => '5.0000'], $this->issuable());
        $this->assertSame('5.0000', app(LotStockReader::class)->balancesOf([$this->early])[$this->early->id]);
    }
}
