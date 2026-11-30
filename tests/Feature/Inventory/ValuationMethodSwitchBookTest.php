<?php
/*
 * Created on   : Mon Nov 30 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ValuationMethodSwitchBookTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use App\Enums\Inventory\{StockState, ValuationMethod};
use App\Models\Article\{Article, ArticleVariant};
use App\Models\Audit\AuditLog;
use App\Models\Inventory\{StockValuation, StockValuationLayer, Warehouse};
use App\Services\Inventory\{InventoryLedger, InventoryValuationManager, ValuationMethodSwitch, ValuationService};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Verfahrenswechsel mit Altlasten im Buch.
 * MVP-1885: Durchschnitt → FIFO bei liegender Restschicht — es gilt das
 * Durchschnittsbuch (10 @ 2,40 = 24,00), nicht die Restschicht (100 @ 2,00).
 * MVP-1886: FIFO → Durchschnitt bei negativem Eigenbestand — das Buch
 * übernimmt −5, der nächste Zugang gleicht die Unterdeckung aus.
 */
final class ValuationMethodSwitchBookTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private Warehouse $warehouse;

    private ArticleVariant $variant;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        $this->warehouse = Warehouse::factory()->create(['organization_id' => $this->organization->id]);
        $article = Article::factory()->create(['organization_id' => $this->organization->id]);
        $this->variant = ArticleVariant::factory()->create([
            'organization_id' => $this->organization->id, 'article_id' => $article->id,
            'is_default' => true, 'option_signature' => 'default',
        ]);
    }

    private function switchTo(ValuationMethod $method): int {
        return app(ValuationMethodSwitch::class)->switchOrganization($this->organization->refresh(), $method);
    }

    private function residualLayer(string $qty, string $unitCost): StockValuationLayer {
        return StockValuationLayer::query()->create([
            'organization_id' => $this->organization->id,
            'article_variant_id' => $this->variant->id,
            'warehouse_id' => $this->warehouse->id,
            'qty_remaining' => $qty,
            'unit_cost' => $unitCost,
            'currency' => 'EUR',
            'acquired_at' => Carbon::parse('2026-10-01 09:00:00'),
        ]);
    }

    private function book(): StockValuation {
        return StockValuation::query()->where('article_variant_id', $this->variant->id)->where('warehouse_id', $this->warehouse->id)->sole();
    }

    /** @return list<array{0: string, 1: string|null}> Restmenge und Stückwert der offenen Schichten */
    private function openLayers(): array {
        return StockValuationLayer::query()->where('article_variant_id', $this->variant->id)->where('qty_remaining', '>', 0)->orderBy('id')->get()
            ->map(fn (StockValuationLayer $layer): array => [bcadd((string) $layer->qty_remaining, '0', 4), $layer->unit_cost?->getAmount()])->all();
    }

    /** MVP-1885, das Zahlenbeispiel: vorher blieb die Restschicht 100 @ 2,00 stehen und keine Anfangsschicht entstand. */
    public function test_switch_to_fifo_takes_the_average_book_and_clears_residual_layers(): void {
        app(ValuationService::class)->receipt($this->variant, $this->warehouse, '10', '2.40');
        $residual = $this->residualLayer('100', '2.00');

        $this->assertSame(1, $this->switchTo(ValuationMethod::Fifo));

        $this->assertSame([['10.0000', '2.4000']], $this->openLayers());
        // Die Restschicht bleibt als Zeile stehen, nur ihr Rest ist null.
        $this->assertSame('0.0000', bcadd((string) $residual->fresh()?->qty_remaining, '0', 4));
        $audit = AuditLog::query()->where('event', 'inventory.valuationLayersReset')->sole();
        $this->assertSame(
            [$this->variant->id, 1, '100.0000', '200.0000'],
            [$audit->changes['article_variant_id'], $audit->changes['layers'], $audit->changes['qty'], $audit->changes['value']],
        );

        // Der Abgang der 10 Stück kostet 24,00, nicht 20,00.
        $issue = app(InventoryValuationManager::class)->forVariant($this->variant, $this->organization->refresh())->issue($this->variant, $this->warehouse, '10');
        $this->assertSame('24.0000', $issue->costTotal());
    }

    public function test_residual_layers_without_average_stock_are_cleared_too(): void {
        $this->residualLayer('7', '2.00');

        $this->assertSame(0, $this->switchTo(ValuationMethod::Fifo));

        $this->assertSame([], $this->openLayers());
    }

    /** Normalfall bleibt: ohne Restschicht entsteht die Anfangsschicht wie bisher, ohne Audit-Eintrag. */
    public function test_switch_to_fifo_without_residual_layers_is_unchanged(): void {
        app(ValuationService::class)->receipt($this->variant, $this->warehouse, '10', '2.40');

        $this->assertSame(1, $this->switchTo(ValuationMethod::Fifo));

        $this->assertSame([['10.0000', '2.4000']], $this->openLayers());
        $this->assertFalse(AuditLog::query()->where('event', 'inventory.valuationLayersReset')->exists());
    }

    /** MVP-1886, das Zahlenbeispiel: vorher stand das Buch nach dem Wechsel auf 0 und nach dem Zugang auf 10 bei Bestand 5. */
    public function test_switch_to_average_carries_the_shortfall_into_the_book(): void {
        $this->switchTo(ValuationMethod::Fifo);
        $fifo = app(InventoryValuationManager::class)->forVariant($this->variant, $this->organization->refresh());
        $fifo->receipt($this->variant, $this->warehouse, '5', '3.00');
        $fifo->issue($this->variant, $this->warehouse, '10', allowNegative: true);
        $this->assertSame('-5.0000', app(InventoryLedger::class)->balance($this->variant, $this->warehouse, StockState::Physical));

        $this->switchTo(ValuationMethod::MovingAverage);

        // Letzter bekannter Einstand: die jüngste Schicht.
        $this->assertSame(['-5.0000', '3.0000'], [bcadd((string) $this->book()->qty_on_hand, '0', 4), $this->book()->avg_cost?->getAmount()]);

        app(ValuationService::class)->receipt($this->variant, $this->warehouse, '10', '2.00');

        $this->assertSame('5.0000', app(InventoryLedger::class)->balance($this->variant, $this->warehouse, StockState::Physical));
        $this->assertSame(['5.0000', '2.0000'], [bcadd((string) $this->book()->qty_on_hand, '0', 4), $this->book()->avg_cost?->getAmount()]);
    }

    /** Normalfall bleibt: ohne Unterdeckung beginnt das Durchschnittsbuch bei null; mit Restschichten bleibt der Wechsel gesperrt. */
    public function test_switch_to_average_without_shortfall_starts_the_book_at_zero(): void {
        app(ValuationService::class)->receipt($this->variant, $this->warehouse, '4', '2.00');
        $this->switchTo(ValuationMethod::Fifo);
        $fifo = app(InventoryValuationManager::class)->forVariant($this->variant, $this->organization->refresh());

        try {
            $this->switchTo(ValuationMethod::MovingAverage);
            $this->fail('Wechsel trotz Restschicht.');
        } catch (ValidationException) {
        }

        $fifo->issue($this->variant, $this->warehouse, '4');
        $this->switchTo(ValuationMethod::MovingAverage);

        $this->assertSame('0.0000', bcadd((string) $this->book()->qty_on_hand, '0', 4));
    }
}
