<?php
/*
 * Created on   : Tue Nov 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ValuationCheckCommandTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use App\Models\Article\{Article, ArticleVariant};
use App\Models\Audit\AuditLog;
use App\Models\Inventory\{StockMovement, StockValuation, StockValuationLayer, Warehouse};
use App\Services\Inventory\{FifoValuationService, InventoryLedger, InventoryValuationManager, ValuationService};
use App\Support\MorphMap;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * MVP-1736: `inventory:valuation-check` meldet je Variante und Lager die
 * Abweichung zwischen physischem Eigenbestand und Bewertungsbuch. `--align`
 * trägt eine fehlende Menge ohne Lagerbewegung zur Preisfolge des manuellen
 * Eingangs nach (geschätzt, im Audit des Lagers), einmal. `--repair` senkt
 * ein Buch über dem Bestand und leitet einen Durchschnitt ≤ 0 aus dem Journal
 * her (MVP-1876); was sich nicht herleiten lässt, wird nur genannt.
 */
final class ValuationCheckCommandTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private Article $article;

    private ArticleVariant $variant;

    private Warehouse $warehouse;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        $this->warehouse = Warehouse::factory()->create(['organization_id' => $this->organization->id]);
        $this->article = Article::factory()->create(['organization_id' => $this->organization->id, 'base_unit' => 'Stk', 'currency' => 'EUR']);
        $this->variant = ArticleVariant::factory()->create([
            'organization_id' => $this->organization->id,
            'article_id' => $this->article->id,
            'is_default' => true,
            'option_signature' => 'default',
            'sku' => 'SCHRAUBE-6',
            'currency' => 'EUR',
        ]);
    }

    /** @param array<string, mixed> $options */
    private function check(array $options = []): string {
        $this->assertSame(0, Artisan::call('inventory:valuation-check', ['--organization' => (string) $this->organization->id, ...$options]));

        return Artisan::output();
    }

    private function book(): ?StockValuation {
        return StockValuation::query()->where('article_variant_id', $this->variant->id)->where('warehouse_id', $this->warehouse->id)->first();
    }

    /** @return numeric-string */
    private function stockValue(): string {
        $summary = app(InventoryValuationManager::class)->summariesForWarehouse($this->warehouse, $this->organization)[$this->variant->id] ?? null;

        return $summary['value'] ?? '0';
    }

    private function repairs(): int {
        return AuditLog::query()->where('event', 'inventory.valuationRepaired')->count();
    }

    private function alignments(): int {
        return AuditLog::query()->where('event', 'inventory.valuationAligned')->count();
    }

    public function test_an_average_gap_is_reported_and_aligned_once_at_the_estimated_cost(): void {
        app(ValuationService::class)->receipt($this->variant, $this->warehouse, '6', '5.00');
        // Stand vor MVP-1709: der manuelle Eingang ging ohne Wert ins Lagerbuch.
        app(InventoryLedger::class)->receipt($this->variant, $this->warehouse, '4');
        $this->variant->forceFill(['purchase_price' => '2.00'])->save();
        $journal = StockMovement::query()->count();

        $report = $this->check();
        $this->assertStringContainsString('SCHRAUBE-6', $report);
        $this->assertStringContainsString('fehlt im Buch', $report);
        $this->assertStringContainsString('geschätzt', $report);
        $this->assertSame(['6.0000', '5.0000', '30.0000'], [bcadd($this->book()->qty_on_hand ?? '0', '0', 4), $this->book()?->avg_cost?->getAmount(), $this->stockValue()]);

        $aligned = $this->check(['--align' => true]);
        $this->assertStringContainsString('nachgetragen: 4.0000 (geschätzt)', $aligned);
        $this->assertStringNotContainsString('38.0000', $aligned, 'Die Ausgabe nennt Mengen, keinen Wert.');
        // (6 × 5 + 4 × 2) / 10
        $this->assertSame(['10.0000', '3.8000', '38.0000'], [bcadd($this->book()->qty_on_hand ?? '0', '0', 4), $this->book()?->avg_cost?->getAmount(), $this->stockValue()]);
        $this->assertSame($journal, StockMovement::query()->count(), 'Die Menge ist schon da — keine Lagerbewegung.');

        $audit = AuditLog::query()->where('event', 'inventory.valuationAligned')->sole();
        $this->assertSame([MorphMap::stableKey(Warehouse::class), $this->warehouse->id], [$audit->auditable_type, (int) $audit->auditable_id]);
        $this->assertSame(
            ['article_variant_id' => $this->variant->id, 'method' => 'moving_average', 'qty' => '4.0000', 'unit_cost' => '2.0000', 'currency' => 'EUR', 'estimated' => true],
            $audit->changes,
        );

        // Wiederholung: keine Lücke mehr, kein zweiter Nachtrag.
        $this->assertStringContainsString('stimmen überein', $this->check(['--align' => true]));
        $this->assertSame(1, $this->alignments());
        $this->assertSame('10.0000', bcadd($this->book()->qty_on_hand ?? '0', '0', 4));
    }

    public function test_a_fifo_gap_becomes_the_oldest_layer_without_a_movement(): void {
        $this->article->update(['valuation_method' => 'fifo']);
        Carbon::setTestNow('2026-03-01 08:00:00');
        app(FifoValuationService::class)->receipt($this->variant, $this->warehouse, '3', '4.00');
        Carbon::setTestNow('2026-04-01 08:00:00');
        app(InventoryLedger::class)->receipt($this->variant, $this->warehouse, '2');
        Carbon::setTestNow();
        $this->variant->forceFill(['purchase_price' => '1.00'])->save();
        $this->assertSame('12.0000', $this->stockValue());

        $this->check(['--align' => true]);

        $layer = StockValuationLayer::query()->where('article_variant_id', $this->variant->id)->whereNull('source_movement_id')->sole();
        $this->assertSame(['2.0000', '1.0000'], [bcadd((string) $layer->qty_remaining, '0', 4), $layer->unit_cost?->getAmount()]);
        $this->assertTrue($layer->acquired_at->lessThan(Carbon::parse('2026-03-01 08:00:00')));
        $this->assertSame('14.0000', $this->stockValue());
        $this->assertNull($this->book(), 'Das Durchschnittsbuch bleibt bei FIFO still.');

        // Die nachgetragene Menge geht als älteste zuerst ab.
        $issue = app(FifoValuationService::class)->issue($this->variant, $this->warehouse, '2');
        $this->assertSame('2.0000', $issue->costTotal());
        $this->assertSame('12.0000', $this->stockValue());
    }

    public function test_a_book_above_the_stock_is_reported_and_lowered_only_on_repair(): void {
        app(ValuationService::class)->receipt($this->variant, $this->warehouse, '5', '3.00');
        // Stand vor MVP-1692: die Entnahme ging ohne Wert ab, das Buch blieb stehen.
        app(InventoryLedger::class)->issue($this->variant, $this->warehouse, '2');
        $journal = StockMovement::query()->count();

        $report = $this->check(['--align' => true]);

        $this->assertStringContainsString('Buch über Bestand — mit --repair senken', $report);
        $this->assertSame('5.0000', bcadd($this->book()->qty_on_hand ?? '0', '0', 4));
        $this->assertSame(0, $this->alignments());

        $preview = $this->check(['--repair' => true, '--dry-run' => true]);
        $this->assertStringContainsString('würde gesenkt: 2.0000', $preview);
        $this->assertStringContainsString('Probelauf — repariert wird erst mit --repair', $preview);
        $this->assertSame(['5.0000', 0], [bcadd($this->book()->qty_on_hand ?? '0', '0', 4), $this->repairs()]);

        // MVP-1876: das Buch sinkt auf den Bestand, der Durchschnitt bleibt — 3 × 3,00.
        $this->assertStringContainsString('gesenkt: 2.0000', $this->check(['--repair' => true]));
        $this->assertSame(['3.0000', '3.0000', '9.0000'], [bcadd($this->book()->qty_on_hand ?? '0', '0', 4), $this->book()?->avg_cost?->getAmount(), $this->stockValue()]);
        $this->assertSame($journal, StockMovement::query()->count(), 'Die Reparatur bucht keine Lagerbewegung und löscht keine.');
        $audit = AuditLog::query()->where('event', 'inventory.valuationRepaired')->sole();
        $this->assertSame(
            ['article_variant_id' => $this->variant->id, 'method' => 'moving_average', 'repair' => 'book_lowered', 'qty' => '2.0000', 'value' => '6.0000', 'stock' => '3.0000'],
            $audit->changes,
        );

        $this->assertStringContainsString('stimmen überein', $this->check(['--repair' => true]));
        $this->assertSame(1, $this->repairs());
    }

    public function test_fifo_in_negative_stock_is_not_a_book_above_the_stock(): void {
        $this->article->update(['valuation_method' => 'fifo']);
        $fifo = app(FifoValuationService::class);
        $fifo->receipt($this->variant, $this->warehouse, '5', '10.00');
        $fifo->issue($this->variant, $this->warehouse, '10', allowNegative: true);

        // Buch 0, Bestand −5: seit MVP-1867 der erwartete Stand.
        $this->assertStringContainsString('stimmen überein', $this->check());
    }

    public function test_surplus_fifo_layers_after_negative_stock_are_consumed_in_fifo_order(): void {
        $this->article->update(['valuation_method' => 'fifo']);
        $fifo = app(FifoValuationService::class);
        $fifo->receipt($this->variant, $this->warehouse, '5', '10.00');
        $fifo->issue($this->variant, $this->warehouse, '10', allowNegative: true);
        // Stand vor MVP-1867: der Zugang auf −5 legte seine volle Menge als Schicht an.
        Carbon::setTestNow('2026-05-01 08:00:00');
        app(InventoryLedger::class)->receipt($this->variant, $this->warehouse, '6');
        StockValuationLayer::query()->create(['organization_id' => $this->organization->id, 'article_variant_id' => $this->variant->id, 'warehouse_id' => $this->warehouse->id, 'qty_remaining' => '6', 'unit_cost' => '12.00', 'currency' => 'EUR', 'acquired_at' => Carbon::now()]);
        Carbon::setTestNow('2026-06-01 08:00:00');
        $fifo->receipt($this->variant, $this->warehouse, '2', '15.00');
        Carbon::setTestNow();
        // Bestand 3, Schichten 6 @ 12 + 2 @ 15 = 8.
        $this->assertSame('102.0000', $this->stockValue());

        $this->assertStringContainsString('Buch über Bestand — mit --repair senken', $this->check());
        $this->assertStringContainsString('gesenkt: 5.0000', $this->check(['--repair' => true]));

        // Fünf Stück gehen aus der ältesten Schicht: 1 @ 12 + 2 @ 15.
        $this->assertSame(['3.0000', '42.0000'], [$fifo->onHand($this->variant, $this->warehouse), $this->stockValue()]);
        $this->assertSame('60.0000', AuditLog::query()->where('event', 'inventory.valuationRepaired')->sole()->changes['value']);
        $this->assertSame(3, StockValuationLayer::query()->where('article_variant_id', $this->variant->id)->count(), 'Verbrauchte Schichten bleiben stehen.');
        $this->assertStringContainsString('stimmen überein', $this->check(['--repair' => true]));
    }

    public function test_a_negative_average_on_positive_stock_is_rebuilt_from_the_journal(): void {
        $average = app(ValuationService::class);
        $average->receipt($this->variant, $this->warehouse, '10', '10.00');
        $average->issue($this->variant, $this->warehouse, '20', allowNegative: true);
        $average->receipt($this->variant, $this->warehouse, '12', '5.00');
        // Altfolge vor MVP-1866: (−100 + 60) / 2 = −20,00.
        StockValuation::query()->whereKey($this->book()?->id)->update(['avg_cost' => '-20.0000']);

        $report = $this->check();
        $this->assertStringContainsString('Durchschnitt -20.0000 bei positivem Bestand — mit --repair aus dem Journal: 5.0000', $report);
        $this->assertStringContainsString('Durchschnitt -20.0000 würde 5.0000', $this->check(['--repair' => true, '--dry-run' => true]));
        $this->assertSame('-20.0000', $this->book()?->avg_cost?->getAmount());

        $this->assertStringContainsString('Durchschnitt repariert: -20.0000 → 5.0000', $this->check(['--repair' => true]));
        $this->assertSame(['2.0000', '5.0000'], [bcadd($this->book()->qty_on_hand ?? '0', '0', 4), $this->book()?->avg_cost?->getAmount()]);
        $this->assertSame(
            ['article_variant_id' => $this->variant->id, 'method' => 'moving_average', 'repair' => 'average_from_journal', 'from' => '-20.0000', 'to' => '5.0000'],
            AuditLog::query()->where('event', 'inventory.valuationRepaired')->sole()->changes,
        );
        $this->assertStringContainsString('stimmen überein', $this->check(['--repair' => true]));
    }

    public function test_an_average_the_journal_cannot_explain_is_only_named(): void {
        // Menge ohne Kostenstand im Journal, Buch von Hand: der Durchschnitt lässt sich nicht herleiten.
        app(InventoryLedger::class)->receipt($this->variant, $this->warehouse, '3');
        StockValuation::query()->create(['organization_id' => $this->organization->id, 'article_variant_id' => $this->variant->id, 'warehouse_id' => $this->warehouse->id, 'qty_on_hand' => '3', 'avg_cost' => '0', 'currency' => 'EUR']);

        $report = $this->check(['--repair' => true]);

        $this->assertStringContainsString('Durchschnitt 0.0000 bei positivem Bestand — aus dem Journal nicht eindeutig, nur Meldung', $report);
        $this->assertSame(['0.0000', 0], [$this->book()?->avg_cost?->getAmount(), $this->repairs()]);
    }

    public function test_a_book_with_stock_in_another_currency_than_the_organization_is_named(): void {
        app(ValuationService::class)->receipt($this->variant, $this->warehouse, '4', '3.00', 'USD');

        $report = $this->check(['--repair' => true]);

        $this->assertStringContainsString('Buchwährung USD statt EUR — nur Meldung', $report);
        $this->assertSame(['USD', 0], [$this->book()?->currency->value, $this->repairs()]);

        // Ein leeres Buch bindet keine Währung mehr.
        app(ValuationService::class)->issue($this->variant, $this->warehouse, '4');
        $this->assertStringContainsString('stimmen überein', $this->check());
    }

    public function test_dry_run_books_nothing(): void {
        app(ValuationService::class)->receipt($this->variant, $this->warehouse, '1', '3.00');
        app(InventoryLedger::class)->receipt($this->variant, $this->warehouse, '2');

        $report = $this->check(['--align' => true, '--dry-run' => true]);

        $this->assertStringContainsString('würde geschätzt nachgetragen', $report);
        $this->assertStringContainsString('Probelauf', $report);
        $this->assertSame('1.0000', bcadd($this->book()->qty_on_hand ?? '0', '0', 4));
        $this->assertSame(0, $this->alignments());
    }

    public function test_a_matching_book_reports_no_deviation(): void {
        app(ValuationService::class)->receipt($this->variant, $this->warehouse, '4', '3.00');
        app(ValuationService::class)->issue($this->variant, $this->warehouse, '1');

        $this->assertStringContainsString('stimmen überein', $this->check());
    }
}
