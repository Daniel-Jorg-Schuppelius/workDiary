<?php
/*
 * Created on   : Mon Nov 30 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : NegativeStockValuationTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use App\Enums\Inventory\{OwnershipType, StockState};
use App\Models\Article\{Article, ArticleVariant};
use App\Models\Inventory\{StockValuation, StockValuationLayer, Warehouse};
use App\Services\Inventory\{FifoValuationService, InventoryLedger, ValuationService};
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Bewertung nach Negativbestand (MVP-1866, MVP-1867): ein Zugang gleicht zuerst
 * die Unterdeckung aus, der Durchschnitt bzw. die Schicht gilt für die
 * verbleibende Menge. Dazu die Währung des Buchs (MVP-1869) und die
 * kaufmännische Rundung (MVP-1872).
 */
final class NegativeStockValuationTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private ValuationService $average;

    private FifoValuationService $fifo;

    private ArticleVariant $variant;

    private Warehouse $warehouse;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        $this->average = app(ValuationService::class);
        $this->fifo = app(FifoValuationService::class);
        $this->warehouse = Warehouse::factory()->create(['organization_id' => $this->organization->id]);
        $article = Article::factory()->create(['organization_id' => $this->organization->id]);
        $this->variant = ArticleVariant::factory()->create([
            'organization_id' => $this->organization->id,
            'article_id' => $article->id,
            'is_default' => true,
            'option_signature' => 'default',
        ]);
    }

    /** @return array{0: string, 1: string|null, 2: string|null} Menge, Durchschnitt, Währung */
    private function book(): array {
        $book = StockValuation::query()->where('article_variant_id', $this->variant->id)->where('warehouse_id', $this->warehouse->id)->sole();

        return [bcadd((string) $book->qty_on_hand, '0', 4), $book->avg_cost?->getAmount(), $book->currency?->value];
    }

    private function ownStock(): string {
        return app(InventoryLedger::class)->balance($this->variant, $this->warehouse, StockState::Physical, OwnershipType::Own);
    }

    private function openLayers(): int {
        return StockValuationLayer::query()->where('article_variant_id', $this->variant->id)->where('qty_remaining', '>', 0)->count();
    }

    public function test_average_receipt_larger_than_the_shortfall_values_the_rest_at_its_own_cost(): void {
        $this->average->receipt($this->variant, $this->warehouse, '10', '10.00');
        $this->average->issue($this->variant, $this->warehouse, '20', allowNegative: true);
        $this->assertSame(['-10.0000', '10.0000', 'EUR'], $this->book());

        $this->average->receipt($this->variant, $this->warehouse, '12', '5.00');

        // 10 gleichen die Unterdeckung aus, 2 bleiben zu 5,00 — vorher (−100 + 60) / 2 = −20,00.
        $this->assertSame(['2.0000', '5.0000', 'EUR'], $this->book());
        $this->assertSame('10.0000', $this->average->summariesForWarehouse($this->warehouse)[$this->variant->id]['value']);
        $this->assertSame('10.0000', $this->average->issue($this->variant, $this->warehouse, '2')->costTotal());
    }

    public function test_average_after_a_small_shortfall_is_the_receipt_cost_not_an_inflated_mix(): void {
        $this->average->receipt($this->variant, $this->warehouse, '2', '10.00');
        $this->average->issue($this->variant, $this->warehouse, '5', allowNegative: true);
        $this->assertSame(['-3.0000', '10.0000', 'EUR'], $this->book());

        $this->average->receipt($this->variant, $this->warehouse, '4', '12.00');

        // Vorher (−30 + 48) / 1 = 18,00 bei einem Einstand von 12,00.
        $this->assertSame(['1.0000', '12.0000', 'EUR'], $this->book());
    }

    public function test_average_receipt_smaller_than_the_shortfall_keeps_the_receipt_cost_and_is_never_negative(): void {
        $this->average->receipt($this->variant, $this->warehouse, '10', '10.00');
        $this->average->issue($this->variant, $this->warehouse, '20', allowNegative: true);

        $this->average->receipt($this->variant, $this->warehouse, '5', '20.00');

        $this->assertSame(['-5.0000', '20.0000', 'EUR'], $this->book());
        // Der nächste Abgang in die Unterdeckung trägt den zuletzt bekannten Einstand.
        $this->assertSame('20.0000', $this->average->issue($this->variant, $this->warehouse, '1', allowNegative: true)->costTotal());
    }

    public function test_average_with_positive_stock_mixes_as_before(): void {
        $this->average->receipt($this->variant, $this->warehouse, '10', '5.00');
        $this->average->receipt($this->variant, $this->warehouse, '10', '7.00');

        // (50 + 70) / 20
        $this->assertSame(['20.0000', '6.0000', 'EUR'], $this->book());
        $this->assertSame('24.0000', $this->average->issue($this->variant, $this->warehouse, '4')->costTotal());
        $this->assertSame(['16.0000', '6.0000', 'EUR'], $this->book());
    }

    public function test_fifo_receipt_settles_the_shortfall_before_it_opens_a_layer(): void {
        $this->fifo->receipt($this->variant, $this->warehouse, '5', '10.00');
        $this->fifo->issue($this->variant, $this->warehouse, '5');
        // Bestand 0, Abgang 5 in den Negativbestand: bewertet zum letzten Schichtpreis.
        $negative = $this->fifo->issue($this->variant, $this->warehouse, '5', allowNegative: true);
        $this->assertSame('50.0000', $negative->costTotal());
        $this->assertSame('-5.0000', $this->ownStock());

        $this->fifo->receipt($this->variant, $this->warehouse, '5', '12.00');

        // Vorher: Bestand 0, Schicht 5 @ 12,00 = 60,00 Buchwert für ein leeres Lager.
        $this->assertSame('0.0000', $this->ownStock());
        $this->assertSame('0.0000', $this->fifo->onHand($this->variant, $this->warehouse));
        $this->assertSame(0, $this->openLayers());
        $this->assertArrayNotHasKey($this->variant->id, $this->fifo->summariesForWarehouse($this->warehouse));
    }

    public function test_fifo_receipt_larger_than_the_shortfall_leaves_the_rest_as_layer(): void {
        $this->fifo->receipt($this->variant, $this->warehouse, '2', '10.00');
        $this->fifo->issue($this->variant, $this->warehouse, '5', allowNegative: true);
        $this->assertSame('-3.0000', $this->ownStock());

        $this->fifo->receipt($this->variant, $this->warehouse, '4', '12.00');

        $this->assertSame(['1.0000', '1.0000'], [$this->ownStock(), $this->fifo->onHand($this->variant, $this->warehouse)]);
        $this->assertSame('12.0000', $this->fifo->summariesForWarehouse($this->warehouse)[$this->variant->id]['value']);
        $this->assertSame('12.0000', $this->fifo->issue($this->variant, $this->warehouse, '1')->costTotal());
    }

    public function test_fifo_with_positive_stock_layers_as_before(): void {
        $this->fifo->receipt($this->variant, $this->warehouse, '5', '10.00');
        $this->fifo->receipt($this->variant, $this->warehouse, '5', '12.00');

        $this->assertSame('10.0000', $this->fifo->onHand($this->variant, $this->warehouse));
        $this->assertSame(2, $this->openLayers());
        // 5 × 10 + 1 × 12
        $this->assertSame('62.0000', $this->fifo->issue($this->variant, $this->warehouse, '6')->costTotal());
        $this->assertSame('4.0000', $this->fifo->onHand($this->variant, $this->warehouse));
    }

    public function test_a_book_with_stock_keeps_its_currency(): void {
        $this->average->receipt($this->variant, $this->warehouse, '10', '5.00', 'EUR');

        try {
            $this->average->receipt($this->variant, $this->warehouse, '1', '5.00', 'USD');
            $this->fail('Ein Zugang in fremder Währung hat das Buch umgestellt.');
        } catch (RuntimeException $e) {
            $this->assertSame(__('inventory.error.book_currency', ['book' => 'EUR', 'currency' => 'USD']), $e->getMessage());
        }
        $this->assertSame(['10.0000', '5.0000', 'EUR'], $this->book());
        $this->assertSame('10.0000', $this->ownStock(), 'Der abgewiesene Zugang hat nichts gebucht.');

        // Ein leeres Buch darf die Währung wechseln.
        $this->average->issue($this->variant, $this->warehouse, '10');
        $this->average->receipt($this->variant, $this->warehouse, '1', '6.00', 'USD');
        $this->assertSame(['1.0000', '6.0000', 'USD'], $this->book());
    }

    public function test_open_fifo_layers_keep_one_currency(): void {
        $this->fifo->receipt($this->variant, $this->warehouse, '2', '5.00', 'EUR');

        try {
            $this->fifo->receipt($this->variant, $this->warehouse, '1', '5.00', 'USD');
            $this->fail('Ein Zugang in fremder Währung hat eine zweite Währung ins Schichtbuch gebracht.');
        } catch (RuntimeException $e) {
            $this->assertSame(__('inventory.error.book_currency', ['book' => 'EUR', 'currency' => 'USD']), $e->getMessage());
        }

        $this->assertSame(['2.0000', '2.0000'], [$this->ownStock(), $this->fifo->onHand($this->variant, $this->warehouse)]);
    }

    public function test_values_round_half_up_instead_of_truncating(): void {
        $this->average->receipt($this->variant, $this->warehouse, '1', '1.00');
        $this->average->receipt($this->variant, $this->warehouse, '2', '2.00');

        // 5 / 3 = 1,66666… → 1,6667 (abgeschnitten 1,6666).
        $this->assertSame(['3.0000', '1.6667', 'EUR'], $this->book());
        // 3 × 1,6667 = 5,0001; abgeschnitten wären es 3 × 1,6666 = 4,9998.
        $this->assertSame('5.0001', $this->average->issue($this->variant, $this->warehouse, '3')->costTotal());
    }

    public function test_fifo_unit_cost_of_an_issue_rounds_half_up(): void {
        $this->fifo->receipt($this->variant, $this->warehouse, '1', '1.00');
        $this->fifo->receipt($this->variant, $this->warehouse, '2', '2.00');

        $issue = $this->fifo->issue($this->variant, $this->warehouse, '3');

        // Die Summe ist genau (1 × 1 + 2 × 2), der Stückwert 5 / 3 gerundet.
        $this->assertSame(['5.0000', '1.6667'], [$issue->costTotal(), $issue->first()->cost_unit?->getAmount()]);
    }
}
