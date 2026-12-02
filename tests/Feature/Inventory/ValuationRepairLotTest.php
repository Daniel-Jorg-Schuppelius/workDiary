<?php
/*
 * Created on   : Mon Nov 30 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ValuationRepairLotTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use App\Enums\Inventory\{StockMovementType, StockState};
use App\Models\Article\{Article, ArticleVariant};
use App\Models\Audit\AuditLog;
use App\Models\Inventory\{StockLot, StockMovement, StockValuationLayer, Warehouse};
use App\Services\Inventory\{InventoryLedger, LotService, StockPosting};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * FIFO-Senkung der Reparatur mit Charge (MVP-1891): `inventory:valuation-check --repair` senkt die Schichten der
 * Charge, der die Menge fehlt, wenn Chargensaldo und Schichtrest sie eindeutig nennen. Sonst bleibt die
 * Verfahrensfolge, und das Ergebnis sagt es. Der Probelauf urteilt gleich und schreibt nichts.
 */
final class ValuationRepairLotTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private ArticleVariant $variant;

    private Warehouse $warehouse;

    private StockLot $old;

    private StockLot $young;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        $this->warehouse = Warehouse::factory()->create(['organization_id' => $this->organization->id]);
        $article = Article::factory()->create(['organization_id' => $this->organization->id, 'base_unit' => 'Stk', 'currency' => 'EUR', 'valuation_method' => 'fifo']);
        $this->variant = ArticleVariant::factory()->create([
            'organization_id' => $this->organization->id, 'article_id' => $article->id,
            'is_default' => true, 'option_signature' => 'default', 'sku' => 'DICHTUNG-9', 'currency' => 'EUR',
        ]);

        // Ältere Charge 5 @ 10,00, jüngere 5 @ 20,00: FIFO nähme zuerst die ältere.
        $lots = app(LotService::class);
        $this->old = $lots->register($this->variant, 'L-ALT');
        $this->young = $lots->register($this->variant, 'L-JUNG');
        Carbon::setTestNow('2027-02-01 08:00:00');
        $lots->receiveIntoLot($this->variant, $this->warehouse, '5', '10.00', $this->old);
        Carbon::setTestNow('2027-03-01 08:00:00');
        $lots->receiveIntoLot($this->variant, $this->warehouse, '5', '20.00', $this->young);
        Carbon::setTestNow('2027-03-15 10:00:00');
    }

    protected function tearDown(): void {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @param array<string, mixed> $options */
    private function check(array $options = []): string {
        $this->assertSame(0, Artisan::call('inventory:valuation-check', ['--organization' => (string) $this->organization->id, ...$options]));

        return Artisan::output();
    }

    /** Abgang nach altem Stand: nur im Lagerbuch, das Bewertungsbuch blieb stehen. */
    private function unvaluedIssue(string $qty, ?StockLot $lot): void {
        app(InventoryLedger::class)->post(new StockPosting($this->variant, $this->warehouse, StockState::Physical, '-' . $qty, StockMovementType::Issue, stockLotId: $lot?->id));
    }

    /** @return array<string, string> Chargennummer → Schichtrest */
    private function layers(): array {
        $result = [];
        foreach (StockValuationLayer::query()->where('article_variant_id', $this->variant->id)->with('lot')->orderBy('id')->get() as $layer) {
            $result[(string) ($layer->lot->lot_no ?? '')] = bcadd((string) $layer->qty_remaining, '0', 4);
        }

        return $result;
    }

    public function test_the_layers_of_the_lot_that_lacks_the_quantity_are_lowered(): void {
        $this->unvaluedIssue('2', $this->young);
        $journal = StockMovement::query()->count();

        $preview = $this->check(['--repair' => true, '--dry-run' => true]);
        $this->assertStringContainsString('würde gesenkt: 2.0000 — Charge hergeleitet: L-JUNG 2.0000', $preview);
        $this->assertSame(['L-ALT' => '5.0000', 'L-JUNG' => '5.0000'], $this->layers());
        $this->assertSame(0, AuditLog::query()->where('event', 'inventory.valuationRepaired')->count());

        $this->assertStringContainsString('gesenkt: 2.0000 — Charge hergeleitet: L-JUNG 2.0000', $this->check(['--repair' => true]));

        // Vorher gingen die zwei Stück aus der älteren Schicht (20,00 statt 40,00) und das Buch je Charge stimmte nicht.
        $this->assertSame(['L-ALT' => '5.0000', 'L-JUNG' => '3.0000'], $this->layers());
        $audit = AuditLog::query()->where('event', 'inventory.valuationRepaired')->sole();
        $this->assertSame(['2.0000', '40.0000', ['L-JUNG' => '2.0000']], [$audit->changes['qty'], $audit->changes['value'], $audit->changes['lots']]);
        $this->assertSame($journal, StockMovement::query()->count(), 'Die Reparatur bucht und löscht keine Lagerbewegung.');
        $this->assertSame(2, StockValuationLayer::query()->where('article_variant_id', $this->variant->id)->count());
        $this->assertStringContainsString('stimmen überein', $this->check(['--repair' => true]));
    }

    public function test_excess_in_two_lots_is_lowered_in_each(): void {
        $this->unvaluedIssue('1', $this->old);
        $this->unvaluedIssue('2', $this->young);

        $this->assertStringContainsString('gesenkt: 3.0000 — Charge hergeleitet: L-ALT 1.0000, L-JUNG 2.0000', $this->check(['--repair' => true]));

        $this->assertSame(['L-ALT' => '4.0000', 'L-JUNG' => '3.0000'], $this->layers());
        // 1 × 10,00 + 2 × 20,00.
        $this->assertSame('50.0000', AuditLog::query()->where('event', 'inventory.valuationRepaired')->sole()->changes['value']);
    }

    public function test_an_issue_without_lot_leaves_the_fifo_order_and_the_result_says_so(): void {
        // Altbestand: der Abgang trug keine Charge — welcher Charge die Menge fehlt, steht nirgends.
        $this->unvaluedIssue('2', null);

        $preview = $this->check(['--repair' => true, '--dry-run' => true]);
        $this->assertStringContainsString('würde gesenkt: 2.0000 — Charge der fehlenden Menge nicht eindeutig, Schichten in Verfahrensfolge', $preview);
        $this->assertSame(['L-ALT' => '5.0000', 'L-JUNG' => '5.0000'], $this->layers());

        $this->assertStringContainsString('gesenkt: 2.0000 — Charge der fehlenden Menge nicht eindeutig, Schichten in Verfahrensfolge', $this->check(['--repair' => true]));

        $this->assertSame(['L-ALT' => '3.0000', 'L-JUNG' => '5.0000'], $this->layers());
        $audit = AuditLog::query()->where('event', 'inventory.valuationRepaired')->sole();
        $this->assertSame(['20.0000', []], [$audit->changes['value'], $audit->changes['lots']]);
    }

    public function test_a_lot_below_its_stock_makes_the_lot_ambiguous(): void {
        // Der Abgang der jüngeren Charge verbrauchte nach altem Stand die Schicht der älteren.
        $this->unvaluedIssue('2', $this->young);
        StockValuationLayer::query()->where('stock_lot_id', $this->old->id)->update(['qty_remaining' => '4']);
        $this->unvaluedIssue('1', $this->young);

        // Bestand: alt 5, jung 2; Schichten: alt 4, jung 5 — Überhang 2, aber „alt“ steht unter ihrem Bestand.
        $this->assertStringContainsString('gesenkt: 2.0000 — Charge der fehlenden Menge nicht eindeutig, Schichten in Verfahrensfolge', $this->check(['--repair' => true]));
        $this->assertSame(['L-ALT' => '2.0000', 'L-JUNG' => '5.0000'], $this->layers());
    }
}
