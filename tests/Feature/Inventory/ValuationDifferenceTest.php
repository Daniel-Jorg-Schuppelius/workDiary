<?php
/*
 * Created on   : Mon Nov 30 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ValuationDifferenceTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use App\Models\Article\{Article, ArticleVariant};
use App\Models\Inventory\Warehouse;
use App\Models\Platform\User;
use App\Services\Inventory\{FifoValuationService, ValuationService};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Bewertungsdifferenz (MVP-1875): gleicht ein Zugang eine Unterdeckung aus, trägt
 * seine Bewegung `ausgeglichene Menge × (Stückwert des Zugangs − Stückwert der
 * früheren Abgänge)`; ausgeglichen werden die ältesten Abgänge der Unterdeckung zuerst.
 */
final class ValuationDifferenceTest extends TestCase {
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

    public function test_a_receipt_on_positive_stock_carries_no_difference(): void {
        $this->assertNull($this->average->receipt($this->variant, $this->warehouse, '10', '10.00')->valuation_difference_amount);
        $this->assertNull($this->average->receipt($this->variant, $this->warehouse, '5', '12.00')->valuation_difference_amount);
        $this->assertNull($this->fifo->receipt($this->variant, $this->warehouse, '5', '12.00')->valuation_difference_amount);
    }

    public function test_average_receipt_settles_the_shortfall_and_records_the_difference(): void {
        $this->average->receipt($this->variant, $this->warehouse, '10', '10.00');
        $this->average->issue($this->variant, $this->warehouse, '20', allowNegative: true);

        // 10 Stück Unterdeckung gingen zu 10,00 ab und kommen zu 5,00 nach: 10 × (5 − 10).
        $cheaper = $this->average->receipt($this->variant, $this->warehouse, '12', '5.00');

        $this->assertSame('-50.0000', $cheaper->valuation_difference_amount?->getAmount());
        $this->assertSame('EUR', $cheaper->valuation_difference_amount?->getCurrency()->value);
    }

    public function test_a_partial_settlement_counts_only_the_settled_quantity(): void {
        $this->average->receipt($this->variant, $this->warehouse, '2', '10.00');
        $this->average->issue($this->variant, $this->warehouse, '5', allowNegative: true);

        // Unterdeckung 3, Zugang 2 zu 12,00: 2 × (12 − 10).
        $this->assertSame('4.0000', $this->average->receipt($this->variant, $this->warehouse, '2', '12.00')->valuation_difference_amount?->getAmount());
    }

    public function test_the_oldest_issues_of_the_shortfall_are_settled_first(): void {
        $this->average->receipt($this->variant, $this->warehouse, '1', '10.00');
        $this->average->issue($this->variant, $this->warehouse, '6', allowNegative: true);
        // −5 zu 10,00; Zugang 2 zu 12,00 gleicht zwei davon aus, der Durchschnitt steht danach auf 12,00.
        $this->assertSame('4.0000', $this->average->receipt($this->variant, $this->warehouse, '2', '12.00')->valuation_difference_amount?->getAmount());
        $this->average->issue($this->variant, $this->warehouse, '4', allowNegative: true);

        // Offen: 3 zu 10,00 (älter) und 4 zu 12,00. Drei Stück zu 15,00 treffen die drei alten: 3 × (15 − 10).
        $this->assertSame('15.0000', $this->average->receipt($this->variant, $this->warehouse, '3', '15.00')->valuation_difference_amount?->getAmount());
        // Rest der Unterdeckung: 4 zu 12,00 → 4 × (20 − 12); das fünfte Stück wird Bestand.
        $this->assertSame('32.0000', $this->average->receipt($this->variant, $this->warehouse, '5', '20.00')->valuation_difference_amount?->getAmount());
    }

    public function test_fifo_receipt_records_the_difference_to_the_cost_of_the_uncovered_issue(): void {
        $this->fifo->receipt($this->variant, $this->warehouse, '5', '10.00');
        $this->fifo->issue($this->variant, $this->warehouse, '5');
        $this->fifo->issue($this->variant, $this->warehouse, '5', allowNegative: true);

        // Die fünf ungedeckten Stück gingen zum letzten Schichtpreis 10,00 ab: 5 × (12 − 10).
        $receipt = $this->fifo->receipt($this->variant, $this->warehouse, '8', '12.00');

        $this->assertSame('10.0000', $receipt->valuation_difference_amount?->getAmount());
        $this->assertSame('3.0000', $this->fifo->onHand($this->variant, $this->warehouse));
    }

    public function test_a_transfer_into_a_shortfall_records_the_difference_at_the_arrival(): void {
        $target = Warehouse::factory()->create(['organization_id' => $this->organization->id]);
        $this->average->receipt($this->variant, $this->warehouse, '10', '10.00');
        // Zielbuch ohne Stand: der Abgang in den Negativbestand trägt 0,00.
        $this->average->issue($this->variant, $target, '3', allowNegative: true);

        $this->average->transfer($this->variant, $this->warehouse, $target, '5');

        $arrival = \App\Models\Inventory\StockMovement::query()->where('warehouse_id', $target->id)->where('movement_type', 'transfer_in')->sole();
        // 3 × (10 − 0)
        $this->assertSame('30.0000', $arrival->valuation_difference_amount?->getAmount());
    }

    public function test_the_journal_shows_cost_and_difference(): void {
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->organization->id);
        $teamlead = User::factory()->teamleitung()->create(['organization_id' => $this->organization->id]);
        $this->average->receipt($this->variant, $this->warehouse, '10', '10.00');
        $this->average->issue($this->variant, $this->warehouse, '20', allowNegative: true);
        $receipt = $this->average->receipt($this->variant, $this->warehouse, '12', '5.00');

        $this->actingAs($teamlead)->get(route('inventory.journal'))
            ->assertOk()
            ->assertSee(__('inventory.journal.col.value'))
            ->assertSee($receipt->cost_total?->format() ?? '')
            ->assertSee(__('inventory.journal.valuation_difference', ['amount' => $receipt->refresh()->valuation_difference_amount?->format()]));
    }
}
