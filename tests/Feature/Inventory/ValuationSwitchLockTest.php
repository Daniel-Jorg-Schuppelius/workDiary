<?php
/*
 * Created on   : Wed Dec 02 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ValuationSwitchLockTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use App\Enums\Inventory\ValuationMethod;
use App\Models\Article\{Article, ArticleVariant};
use App\Models\Inventory\{StockValuation, StockValuationLayer, Warehouse};
use App\Models\Platform\Organization;
use App\Services\Inventory\{InventoryValuationManager, ValuationMethodSwitch, ValuationService};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Cache, DB};
use Illuminate\Validation\ValidationException;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/** Verfahrenswechsel: Bestand vor Buch, ein Wechsel zur Zeit, kein veraltetes Modell (MVP-1909). */
final class ValuationSwitchLockTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private Warehouse $warehouse;

    private Article $article;

    private ArticleVariant $variant;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        $this->warehouse = Warehouse::factory()->create(['organization_id' => $this->organization->id]);
        $this->article = Article::factory()->create(['organization_id' => $this->organization->id, 'valuation_method' => null]);
        $this->variant = ArticleVariant::factory()->create([
            'organization_id' => $this->organization->id, 'article_id' => $this->article->id,
            'is_default' => true, 'option_signature' => 'default',
        ]);
        app(ValuationService::class)->receipt($this->variant, $this->warehouse, '10', '2.40');
    }

    /** Zweiter Tab mit altem Stand: vorher setzte der zweite Wechsel die Schichten auf null und legte 10 statt 6 neu an. */
    public function test_second_switch_with_a_stale_organization_keeps_the_layers(): void {
        $stale = Organization::query()->findOrFail($this->organization->id);
        $switch = app(ValuationMethodSwitch::class);
        $this->assertSame(1, $switch->switchOrganization($this->organization->refresh(), ValuationMethod::Fifo));
        app(InventoryValuationManager::class)->forVariant($this->variant->fresh(), $this->organization->refresh())->issue($this->variant, $this->warehouse, '4');

        $this->assertSame(0, $switch->switchOrganization($stale, ValuationMethod::Fifo));

        $this->assertSame(['6.0000'], $this->openLayers());
    }

    public function test_second_switch_with_a_stale_article_keeps_the_layers(): void {
        $stale = Article::query()->findOrFail($this->article->id);
        $this->saveMethod($this->article->refresh(), 'fifo');
        $this->assertSame(['10.0000'], $this->openLayers());
        app(InventoryValuationManager::class)->forVariant($this->variant->fresh(), $this->organization)->issue($this->variant, $this->warehouse, '4');

        $this->saveMethod($stale, 'fifo');

        $this->assertSame(['6.0000'], $this->openLayers());
    }

    /** Das alte Modell hält „Durchschnitt“ für unverändert — die Sperre „Schichten tragen Bestand“ muss trotzdem greifen. */
    public function test_stale_article_cannot_slip_back_to_average_past_the_layers(): void {
        $stale = Article::query()->findOrFail($this->article->id);
        $this->saveMethod($this->article->refresh(), 'fifo');

        $this->expectException(ValidationException::class);
        $this->saveMethod($stale, null);
    }

    public function test_a_running_switch_refuses_the_second_one(): void {
        $lock = Cache::lock('valuation-method-switch:' . $this->organization->id, 60);
        $this->assertTrue($lock->get());

        try {
            app(ValuationMethodSwitch::class)->switchOrganization($this->organization->refresh(), ValuationMethod::Fifo);
            $this->fail('Wechsel trotz laufendem Wechsel.');
        } catch (ValidationException $e) {
            $this->assertSame([__('inventory.valuation.switch.busy')], $e->errors()['valuation_method']);
        } finally {
            $lock->release();
        }
        $this->assertSame([], $this->openLayers());
    }

    public function test_stock_is_read_before_the_books_inside_the_transaction(): void {
        $queries = [];
        $recording = false;
        DB::connection()->getEventDispatcher()?->listen(\Illuminate\Database\Events\TransactionBeginning::class, function () use (&$recording): void {
            $recording = true;
        });
        DB::listen(function ($query) use (&$queries, &$recording): void {
            foreach (['stock_movements', 'stock_valuations', 'stock_valuation_layers'] as $table) {
                if ($recording && preg_match('/from ["`]' . $table . '["`]/', $query->sql) === 1) {
                    $queries[] = $table;
                }
            }
        });

        app(ValuationMethodSwitch::class)->switchOrganization($this->organization->refresh(), ValuationMethod::Fifo);

        $this->assertSame(['stock_movements', 'stock_valuations', 'stock_valuation_layers'], array_values(array_unique($queries)));
    }

    /** Speichern ohne Wechsel braucht weder Sperre noch Bestand. */
    public function test_saving_without_a_switch_does_not_wait_for_the_lock(): void {
        $lock = Cache::lock('valuation-method-switch:' . $this->organization->id, 60);
        $this->assertTrue($lock->get());

        try {
            app(ValuationMethodSwitch::class)->saveArticle($this->article, ['name' => 'Neu', 'valuation_method' => null], $this->organization, fn () => $this->article->update(['name' => 'Neu']));
        } finally {
            $lock->release();
        }

        $this->assertSame('Neu', $this->article->refresh()->name);
        $this->assertSame('10.0000', bcadd((string) StockValuation::query()->sole()->qty_on_hand, '0', 4));
    }

    /** MVP-1945: Wer vor dem Wechsel gewählt und am Bestand gewartet hat, bucht nach dem neuen Verfahren. */
    public function test_a_strategy_chosen_before_the_switch_books_into_the_new_book(): void {
        $stale = app(InventoryValuationManager::class)->forVariant($this->variant->fresh(), $this->organization->refresh());
        $this->assertSame(ValuationMethod::MovingAverage, $stale->method());
        app(ValuationMethodSwitch::class)->switchOrganization($this->organization->refresh(), ValuationMethod::Fifo);

        $stale->receipt($this->variant, $this->warehouse, '5', '3.00');
        $stale->issue($this->variant, $this->warehouse, '4');

        // 10 + 5 − 4: die älteste Schicht trägt den Abgang, das Durchschnittsbuch steht still.
        $this->assertSame(['6.0000', '5.0000'], $this->openLayers());
        $this->assertSame('10.0000', bcadd((string) StockValuation::query()->sole()->qty_on_hand, '0', 4));
    }

    public function test_the_same_holds_for_an_article_that_goes_back_to_the_average(): void {
        $article = Article::factory()->create(['organization_id' => $this->organization->id, 'valuation_method' => 'fifo']);
        $variant = ArticleVariant::factory()->create(['organization_id' => $this->organization->id, 'article_id' => $article->id, 'is_default' => true, 'option_signature' => 'default']);
        $stale = app(InventoryValuationManager::class)->forVariant($variant->fresh(), $this->organization);
        $this->assertSame(ValuationMethod::Fifo, $stale->method());
        $this->saveMethod($article, null);

        $stale->receipt($variant, $this->warehouse, '3', '2.00');
        $stale->transfer($variant, $this->warehouse, Warehouse::factory()->create(['organization_id' => $this->organization->id]), '1');

        $books = StockValuation::query()->where('article_variant_id', $variant->id)->orderBy('id')->pluck('qty_on_hand')->map(static fn ($qty): string => bcadd((string) $qty, '0', 4))->all();
        $this->assertSame(['2.0000', '1.0000'], $books);
        $this->assertSame(0, \App\Models\Inventory\StockValuationLayer::query()->where('article_variant_id', $variant->id)->count());
    }

    /** Ein wiederholter Durchlauf liest den Träger neu: sonst gälte er als schon gespeichert. */
    public function test_a_repeated_switch_saves_the_method_again(): void {
        $runs = 0;
        $article = $this->article->refresh();
        $save = static function () use ($article, &$runs): void {
            $runs++;
            $article->update(['valuation_method' => 'fifo']);
        };
        // Der erste Durchlauf speichert und wird zurückgerollt; das Modell hielte den Wert für gespeichert.
        $article->valuation_method = 'fifo';
        $article->syncOriginal();

        app(ValuationMethodSwitch::class)->saveArticle($article, ['valuation_method' => 'fifo'], $this->organization, $save);

        $this->assertSame(1, $runs);
        $this->assertSame('fifo', $this->article->fresh()?->valuation_method);
        $this->assertSame(['10.0000'], $this->openLayers());
    }

    private function saveMethod(Article $article, ?string $method): void {
        app(ValuationMethodSwitch::class)->saveArticle($article, ['valuation_method' => $method], $this->organization, static function () use ($article, $method): void {
            $article->forceFill(['valuation_method' => $method])->save();
        });
    }

    /** @return list<string> */
    private function openLayers(): array {
        return StockValuationLayer::query()->where('article_variant_id', $this->variant->id)->where('qty_remaining', '>', 0)->orderBy('id')->get()
            ->map(static fn (StockValuationLayer $layer): string => bcadd((string) $layer->qty_remaining, '0', 4))->all();
    }
}
