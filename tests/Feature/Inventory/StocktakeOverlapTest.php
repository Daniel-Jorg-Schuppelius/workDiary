<?php
/*
 * Created on   : Wed Dec 02 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : StocktakeOverlapTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use App\Enums\Inventory\{StockCountStatus, StockState};
use App\Models\Article\{Article, ArticleVariant};
use App\Models\Audit\AuditLog;
use App\Models\Inventory\{StockCount, StockLot, StockMovement, Warehouse};
use App\Models\Platform\User;
use App\Services\Inventory\{InventoryLedger, StocktakeService, ValuationService};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use RuntimeException;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/** Zwei Zählungen desselben Bestands buchen dieselbe Differenz nicht zweimal (MVP-1906). */
final class StocktakeOverlapTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private StocktakeService $stocktake;

    private InventoryLedger $ledger;

    private Warehouse $warehouse;

    private ArticleVariant $first;

    private ArticleVariant $second;

    private User $admin;

    protected function setUp(): void {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-10-14 10:00:00'));
        $this->setUpOrganization();
        $this->admin = User::factory()->admin()->create(['organization_id' => $this->organization->id]);
        $this->stocktake = app(StocktakeService::class);
        $this->ledger = app(InventoryLedger::class);
        $this->warehouse = Warehouse::factory()->create(['organization_id' => $this->organization->id]);
        $this->first = $this->variant('eins');
        $this->second = $this->variant('zwei');
        app(ValuationService::class)->receipt($this->first, $this->warehouse, '10', '2.00');
        app(ValuationService::class)->receipt($this->second, $this->warehouse, '20', '1.00');
    }

    public function test_full_count_is_refused_while_any_count_of_the_warehouse_is_open(): void {
        $this->stocktake->openCycle($this->warehouse, [$this->first->id]);

        $this->expectException(RuntimeException::class);
        $this->stocktake->open($this->warehouse);
    }

    public function test_cycle_count_is_refused_while_a_full_count_is_open(): void {
        $this->stocktake->open($this->warehouse);

        $this->expectException(RuntimeException::class);
        $this->stocktake->openCycle($this->warehouse, [$this->second->id]);
    }

    public function test_cycle_counts_of_different_variants_run_side_by_side(): void {
        $this->stocktake->openCycle($this->warehouse, [$this->first->id]);
        $this->stocktake->openCycle($this->warehouse, [$this->second->id]);
        $this->assertSame(2, StockCount::query()->count());

        try {
            $this->stocktake->openCycle($this->warehouse, [$this->second->id]);
            $this->fail('Gemeinsame Variante wurde angenommen.');
        } catch (RuntimeException) {
            $this->assertSame(2, StockCount::query()->count());
        }
    }

    public function test_review_still_blocks_but_discarded_and_booked_counts_do_not(): void {
        $count = $this->stocktake->open($this->warehouse);
        $this->countLine($count, $this->first, '9');
        $this->stocktake->transition($count, StockCountStatus::Review, null);
        try {
            $this->stocktake->open($this->warehouse);
            $this->fail('Zählung in Prüfung sperrt nicht.');
        } catch (RuntimeException) {
        }

        $this->stocktake->transition($count, StockCountStatus::Cancelled, null);
        $second = $this->stocktake->open($this->warehouse);
        $this->countLine($second, $this->first, '9');
        $this->stocktake->applyDifferences($second);

        $this->assertSame(StockCountStatus::Counting, $this->stocktake->open($this->warehouse)->status);
        $this->assertSame('9.0000', $this->physical($this->first));
    }

    public function test_other_warehouse_is_not_blocked(): void {
        $this->stocktake->open($this->warehouse);
        $other = Warehouse::factory()->create(['organization_id' => $this->organization->id]);

        $this->assertSame(StockCountStatus::Counting, $this->stocktake->open($other)->status);
    }

    public function test_parallel_opening_is_refused_while_the_lock_is_held(): void {
        $lock = Cache::lock('stocktake-open:' . $this->warehouse->id, 60);
        $this->assertTrue($lock->get());

        try {
            $this->stocktake->open($this->warehouse);
            $this->fail('Eröffnung trotz gehaltener Sperre.');
        } catch (RuntimeException $e) {
            $this->assertSame(__('inventory.count_ui.opening'), $e->getMessage());
        } finally {
            $lock->release();
        }
        $this->assertSame(0, StockCount::query()->count());
    }

    /**
     * Altbestand: Buch 10, gezählt 8 in beiden Zählungen. Die erste bucht −2, die zweite nichts mehr —
     * vorher −2 ein zweites Mal (Bestand 6).
     */
    public function test_second_of_two_old_open_counts_does_not_book_the_difference_again(): void {
        [$one, $two] = $this->twoOpenCounts();
        $this->countLine($one, $this->first, '8');
        $this->countLine($two, $this->first, '8');
        $this->countLine($two, $this->second, '19');

        $this->travel(1)->hours();
        $this->stocktake->applyDifferences($one);
        $this->assertSame('8.0000', $this->physical($this->first));

        $this->actingAs($this->admin)->get(route('inventory.counts.show', $two))
            ->assertOk()
            ->assertSee('data-count-corrected-elsewhere', false)
            ->assertSee(__('inventory.count_ui.corrected_elsewhere_line', ['qty' => '-2']));
        $this->stocktake->applyDifferences($two);

        $this->assertSame('8.0000', $this->physical($this->first), 'die Differenz steht schon im Bestand');
        $this->assertSame('19.0000', $this->physical($this->second), 'was nur die zweite gezählt hat, bucht sie');
        $this->assertSame(StockCountStatus::Completed, $two->refresh()->status);
        $audit = AuditLog::query()->where('event', 'inventory.countApproved')->latest('id')->firstOrFail();
        $this->assertSame(1, $audit->changes['corrected_elsewhere'] ?? null);
    }

    /** Buch 10, erste zählt 8 (−2), zweite zählt 7: es fehlt noch eins. */
    public function test_second_count_books_only_what_the_first_left_open(): void {
        [$one, $two] = $this->twoOpenCounts();
        $this->countLine($one, $this->first, '8');
        $this->countLine($two, $this->first, '7');

        $this->travel(1)->hours();
        $this->stocktake->applyDifferences($one);
        $this->stocktake->applyDifferences($two);

        $this->assertSame('7.0000', $this->physical($this->first));
        $this->assertSame(['-2.0000', '-1.0000'], StockMovement::query()->where('movement_type', 'correction')->orderBy('id')->pluck('qty_base')->all());
    }

    /** Vor dem Einfrieren Gebuchtes steht schon im Sollbestand und zählt nicht noch einmal. */
    public function test_correction_before_the_freeze_is_not_deducted(): void {
        $one = $this->stocktake->open($this->warehouse);
        $this->countLine($one, $this->first, '8');
        $this->stocktake->applyDifferences($one);

        $two = $this->stocktake->open($this->warehouse);
        $this->countLine($two, $this->first, '7');
        $this->travel(1)->hours();
        $this->stocktake->applyDifferences($two);

        $this->assertSame('7.0000', $this->physical($this->first));
    }

    /** Andere Aufteilung desselben Bestands: nicht raten, sondern abweisen. */
    public function test_correction_with_other_lot_is_refused_instead_of_guessed(): void {
        [$one, $two] = $this->twoOpenCounts();
        $lot = StockLot::factory()->create(['organization_id' => $this->organization->id, 'article_variant_id' => $this->first->id]);
        $one->lines()->where('article_variant_id', $this->first->id)->update(['stock_lot_id' => $lot->id]);
        $this->countLine($one, $this->first, '11');
        $this->countLine($two, $this->first, '11');

        $this->travel(1)->hours();
        $this->stocktake->applyDifferences($one);
        $before = $this->physical($this->first);

        $this->actingAs($this->admin)->post(route('inventory.counts.apply', $two))
            ->assertSessionHas('error', __('inventory.count_ui.corrected_elsewhere_unclear'));
        $this->assertSame($before, $this->physical($this->first));
        $this->assertSame(StockCountStatus::Counting, $two->refresh()->status);
        $this->actingAs($this->admin)->get(route('inventory.counts.show', $two))->assertOk()->assertSee('data-count-correction-unclear', false);
    }

    public function test_ui_refuses_with_a_message_and_lists_old_open_counts(): void {
        $old = $this->stocktake->open($this->warehouse);
        $this->travel(400)->days();

        $this->actingAs($this->admin)->from(route('inventory.counts.index'))
            ->post(route('inventory.counts.open'), ['warehouse' => $this->warehouse->sqid])
            ->assertRedirect(route('inventory.counts.index'))
            ->assertSessionHas('error');
        $this->actingAs($this->admin)->get(route('inventory.counts.index', ['warehouse' => $this->warehouse->sqid]))
            ->assertOk()
            ->assertSee(route('inventory.counts.show', $old), false);
        $this->actingAs($this->admin)->post(route('inventory.counts.transition', $old), ['status' => 'cancelled'])->assertSessionHas('success');
        $this->actingAs($this->admin)->post(route('inventory.counts.open'), ['warehouse' => $this->warehouse->sqid])->assertSessionHas('success');
    }

    /** Der geplante Lauf zählt, was keine offene Zählung schon umfasst, und bricht nicht ab. */
    public function test_scheduled_cycle_skips_variants_of_open_counts(): void {
        $this->artisan('inventory:cycle-counts', ['--class' => 'A', '--org' => $this->organization->id])->assertExitCode(0);
        app()->instance('currentOrganization', $this->organization);
        $opened = StockCount::query()->count();
        $this->assertGreaterThan(0, $opened);

        $this->artisan('inventory:cycle-counts', ['--class' => 'A', '--org' => $this->organization->id])->assertExitCode(0);
        app()->instance('currentOrganization', $this->organization);
        $this->assertSame($opened, StockCount::query()->count(), 'kein zweiter Zyklus über dieselben Varianten');
    }

    /** @return array{0: StockCount, 1: StockCount} zwei offene Vollinventuren, wie sie vor MVP-1906 entstehen konnten */
    private function twoOpenCounts(): array {
        $one = $this->stocktake->open($this->warehouse);
        $one->forceFill(['status' => StockCountStatus::Cancelled->value])->save();
        $two = $this->stocktake->open($this->warehouse);
        $one->forceFill(['status' => StockCountStatus::Counting->value])->save();

        return [$one->refresh(), $two];
    }

    private function countLine(StockCount $count, ArticleVariant $variant, string $qty): void {
        $line = $count->lines()->where('article_variant_id', $variant->id)->where('stock_state', StockState::Physical->value)->firstOrFail();
        $this->stocktake->recordCount($line, $qty);
    }

    private function physical(ArticleVariant $variant): string {
        return $this->ledger->balance($variant, $this->warehouse, StockState::Physical);
    }

    private function variant(string $signature): ArticleVariant {
        $article = Article::factory()->create(['organization_id' => $this->organization->id]);

        return ArticleVariant::factory()->create([
            'organization_id' => $this->organization->id,
            'article_id' => $article->id,
            'option_signature' => $signature,
        ]);
    }
}
