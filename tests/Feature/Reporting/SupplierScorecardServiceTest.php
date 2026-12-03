<?php
/*
 * Created on   : Sun Jul 13 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SupplierScorecardServiceTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace Tests\Feature\Reporting;

use App\Enums\Inventory\{OwnershipType, StockMovementType, StockState};
use App\Enums\Isms\{IncidentSeverity, SupplierAssessmentStatus};
use App\Enums\Procurement\PurchaseOrderStatus;
use App\Models\Article\{Article, ArticleVariant};
use App\Models\Claims\ClaimCase;
use App\Models\Inventory\{StockMovement, Warehouse};
use App\Models\Isms\IsmsSupplierAssessment;
use App\Models\Procurement\{PurchaseOrder, PurchaseOrderLine};
use App\Models\Supplier\Supplier;
use App\Services\Procurement\SupplierScorecardService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Lieferantenperformance-Scorecards (Bauturbo Welle D): rechnet die Kennzahlen
 * aus Hand-Fixtures nach (SQLite-Falle: Aggregate nie „on the fly" glauben,
 * sondern gegen bekannte Werte prüfen). Termintreue, Reklamationsquote,
 * Preistrend, „keine Daten"-Behandlung und die Gesamt-Score-Gewichtung.
 */
final class SupplierScorecardServiceTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private Supplier $supplier;
    private Warehouse $warehouse;
    private Article $article;
    private ArticleVariant $variant;
    private SupplierScorecardService $service;
    private CarbonImmutable $from;
    private CarbonImmutable $to;
    private int $orderSeq = 0;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        $this->supplier = Supplier::factory()->create(['organization_id' => $this->organization->id]);
        $this->warehouse = Warehouse::factory()->create(['organization_id' => $this->organization->id]);
        $this->article = Article::factory()->create(['organization_id' => $this->organization->id, 'base_unit' => 'Stk']);
        $this->variant = ArticleVariant::factory()->create([
            'organization_id' => $this->organization->id, 'article_id' => $this->article->id,
            'is_default' => true, 'option_signature' => 'default',
        ]);
        $this->service = app(SupplierScorecardService::class);
        $this->from = CarbonImmutable::parse('2026-06-01')->startOfDay();
        $this->to = CarbonImmutable::parse('2026-06-30')->endOfDay();
    }

    // ── Termintreue ──────────────────────────────────────────────────────

    public function test_on_time_rate_counts_punctual_and_late_correctly(): void {
        // Pünktlich: Lieferung am 05.06. gegen zugesagten 10.06.
        $this->makeReceivedOrder('2026-06-10', '2026-06-05', '2026-06-01', '10.00');
        // Verspätet: Lieferung am 20.06. gegen zugesagten 10.06.
        $this->makeReceivedOrder('2026-06-10', '2026-06-20', '2026-06-02', '10.00');

        $card = $this->service->scorecard($this->supplier, $this->from, $this->to);

        $this->assertTrue($card['ontime']['available']);
        $this->assertSame(2, $card['ontime']['evaluated']);
        $this->assertSame(1, $card['ontime']['on_time']);
        $this->assertSame(1, $card['ontime']['late']);
        $this->assertEqualsWithDelta(0.5, $card['ontime']['rate'], 0.0001);
        $this->assertSame(50, $card['ontime']['goodness']);
    }

    public function test_on_time_ignores_orders_without_goods_receipt(): void {
        // Bestellt, zugesagt, aber kein Wareneingang gebucht → keine Aussage.
        $this->makeOrder(PurchaseOrderStatus::Ordered, '2026-06-10', '2026-06-01', '10.00');

        $card = $this->service->scorecard($this->supplier, $this->from, $this->to);

        $this->assertFalse($card['ontime']['available']);
        $this->assertNull($card['ontime']['rate']);
        $this->assertSame(0, $card['ontime']['evaluated']);
    }

    /** MVP-1952: Juni in Berlin beginnt am 31.05. um 22:00 Uhr UTC und endet am 30.06. um 21:59 Uhr UTC. */
    public function test_days_follow_the_local_day_of_the_organization(): void {
        $this->organization->update(['timezone' => 'Europe/Berlin']);
        app()->instance('currentOrganization', $this->organization->fresh());

        // 30.06., 22:30 Uhr UTC = 01.07., 00:30 Uhr: verspätet gegen den 30.06. und nicht mehr im Juni.
        $late = $this->makeReceivedOrder('2026-06-30', '2026-06-30 22:30:00', '2026-05-31 22:30:00', '10.00');
        // 31.05., 22:30 Uhr UTC = 01.06., 00:30 Uhr: zählt zum Juni.
        $this->makeReceivedOrder('2026-06-01', '2026-05-31 22:30:00', '2026-05-30 10:00:00', '10.00');
        $this->makeClaim('2026-05-31 22:30:00');
        $this->makeClaim('2026-06-30 22:30:00');

        $this->assertSame('2026-07-01', $this->service->deliveredAtByOrder($this->supplier)[$late->id]->toDateString());
        $june = $this->service->scorecard($this->supplier, $this->from, $this->to);
        $this->assertSame([1, 1, 0], [$june['ontime']['evaluated'], $june['ontime']['on_time'], $june['ontime']['late']]);
        $this->assertSame([['x' => '2026-06', 'y' => 100.0, 'url' => null]], $june['ontime']['series']);
        $this->assertSame([1, 1], [$june['complaints']['count'], $june['complaints']['base']]);
        $this->assertSame('2026-06', $june['complaints']['series'][0]['x']);
        // Bestellt am 30.05., geliefert am 01.06. Ortszeit.
        $this->assertSame(2, $june['lead_time']['min']);

        $july = $this->service->scorecard($this->supplier, CarbonImmutable::parse('2026-07-01'), CarbonImmutable::parse('2026-07-31')->endOfDay());
        $this->assertSame([1, 0, 1], [$july['ontime']['evaluated'], $july['ontime']['on_time'], $july['ontime']['late']]);
        $this->assertSame(1, $july['complaints']['count']);
    }

    /** Dieselbe Regel im Winter: Januar beginnt am 31.12. um 23:00 Uhr UTC. */
    public function test_the_year_turns_at_local_midnight(): void {
        $this->organization->update(['timezone' => 'Europe/Berlin']);
        app()->instance('currentOrganization', $this->organization->fresh());
        $this->makeReceivedOrder('2027-01-01', '2026-12-31 23:30:00', '2026-12-31 23:30:00', '10.00');

        $january = $this->service->scorecard($this->supplier, CarbonImmutable::parse('2027-01-01'), CarbonImmutable::parse('2027-01-31')->endOfDay());
        $this->assertSame([['x' => '2027-01', 'y' => 100.0, 'url' => null]], $january['ontime']['series']);
        $this->assertSame(0, $january['lead_time']['min']);
        $this->assertSame(0, $this->service->scorecard($this->supplier, CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2026-12-31')->endOfDay())['ontime']['evaluated']);
    }

    // ── Reklamationsquote ────────────────────────────────────────────────

    public function test_complaint_rate_is_claims_over_orders(): void {
        // 4 Bestellungen im Zeitraum als Basis.
        for ($i = 0; $i < 4; $i++) {
            $this->makeOrder(PurchaseOrderStatus::Ordered, '2026-06-15', '2026-06-05', null);
        }
        // 1 Reklamation mit Lieferantenbezug im Zeitraum.
        $this->makeClaim('2026-06-20');

        $card = $this->service->scorecard($this->supplier, $this->from, $this->to);

        $this->assertTrue($card['complaints']['available']);
        $this->assertSame(1, $card['complaints']['count']);
        $this->assertSame(4, $card['complaints']['base']);
        $this->assertEqualsWithDelta(0.25, $card['complaints']['rate'], 0.0001);
        $this->assertSame(75, $card['complaints']['goodness']); // 100 - 25
    }

    public function test_complaint_rate_is_no_data_without_orders(): void {
        // Reklamation ohne Bestellbasis im Zeitraum.
        $this->makeClaim('2026-06-20');

        $card = $this->service->scorecard($this->supplier, $this->from, $this->to);

        $this->assertFalse($card['complaints']['available']);
        $this->assertNull($card['complaints']['rate']);
        $this->assertSame(1, $card['complaints']['count']);
        $this->assertSame(0, $card['complaints']['base']);
    }

    // ── Preisentwicklung ─────────────────────────────────────────────────

    public function test_price_trend_rising(): void {
        $this->makeOrder(PurchaseOrderStatus::Ordered, '2026-06-10', '2026-06-01', '10.00');
        $this->makeOrder(PurchaseOrderStatus::Ordered, '2026-06-20', '2026-06-15', '12.00');

        $card = $this->service->scorecard($this->supplier, $this->from, $this->to);

        $this->assertTrue($card['price']['available']);
        $this->assertSame('up', $card['price']['direction']);
        $this->assertEqualsWithDelta(20.0, $card['price']['trend_pct'], 0.0001);
        $this->assertSame(0, $card['price']['goodness']); // 50 - 20*2.5, geklemmt
    }

    public function test_price_trend_falling(): void {
        $this->makeOrder(PurchaseOrderStatus::Ordered, '2026-06-10', '2026-06-01', '20.00');
        $this->makeOrder(PurchaseOrderStatus::Ordered, '2026-06-20', '2026-06-15', '15.00');

        $card = $this->service->scorecard($this->supplier, $this->from, $this->to);

        $this->assertSame('down', $card['price']['direction']);
        $this->assertEqualsWithDelta(-25.0, $card['price']['trend_pct'], 0.0001);
        $this->assertSame(100, $card['price']['goodness']); // 50 - (-25)*2.5 → geklemmt auf 100
    }

    public function test_price_needs_two_points_per_article(): void {
        // Nur ein Preispunkt → keine Aussage über die Entwicklung.
        $this->makeOrder(PurchaseOrderStatus::Ordered, '2026-06-10', '2026-06-01', '10.00');

        $card = $this->service->scorecard($this->supplier, $this->from, $this->to);

        $this->assertFalse($card['price']['available']);
        $this->assertNull($card['price']['trend_pct']);
    }

    // ── „keine Daten" verfälscht den Gesamt-Score nicht ──────────────────

    // ── Regressverhalten (MVP-887) ─────────────────────────────────────

    public function test_recourse_metric_combines_acceptance_timeliness_and_recovery(): void {
        $case = $this->makeClaim('2026-06-03');
        $base = ['organization_id' => $this->organization->id, 'claim_case_id' => $case->id, 'supplier_id' => $this->supplier->id];
        // Anerkannt, fristgerecht, 80 von 100 erstattet.
        \App\Models\Claims\ClaimSupplierRecourse::query()->create($base + [
            'status' => 'accepted', 'amount_claimed' => '100.00', 'amount_recovered' => '80.00',
            'submitted_at' => '2026-06-04 10:00', 'response_due_at' => '2026-06-14 10:00', 'responded_at' => '2026-06-08 10:00',
        ]);
        // Abgelehnt, verspätet, nichts erstattet.
        \App\Models\Claims\ClaimSupplierRecourse::query()->create($base + [
            'status' => 'rejected', 'amount_claimed' => '100.00', 'amount_recovered' => '0.00',
            'submitted_at' => '2026-06-05 10:00', 'response_due_at' => '2026-06-10 10:00', 'responded_at' => '2026-06-15 10:00',
        ]);
        // Entwurf zählt nicht.
        \App\Models\Claims\ClaimSupplierRecourse::query()->create($base + ['status' => 'draft', 'amount_claimed' => '999.00']);

        $recourse = $this->service->scorecard($this->supplier, $this->from, $this->to)['recourse'];

        $this->assertTrue($recourse['available']);
        $this->assertSame(2, $recourse['submitted']);
        $this->assertEqualsWithDelta(0.5, $recourse['acceptance_rate'], 0.0001);
        $this->assertEqualsWithDelta(0.5, $recourse['response_ontime_rate'], 0.0001);
        $this->assertEqualsWithDelta(0.4, $recourse['recovery_rate'], 0.0001);
        $this->assertSame(47, $recourse['goodness']);
        $this->assertSame(7.0, $recourse['avg_response_days']);
    }

    public function test_lead_time_reports_median_min_and_max_days(): void {
        $this->makeReceivedOrder('2026-06-10', '2026-06-05', '2026-06-01', '10.00');
        $this->makeReceivedOrder('2026-06-10', '2026-06-20', '2026-06-02', '10.00');

        $lead = $this->service->scorecard($this->supplier, $this->from, $this->to)['lead_time'];

        $this->assertSame(['count' => 2, 'median' => 11.0, 'min' => 4, 'max' => 18, 'box' => ['min' => 4.0, 'q1' => 7.5, 'median' => 11.0, 'q3' => 14.5, 'max' => 18.0], 'available' => true], $lead);
    }

    public function test_missing_metrics_do_not_drag_overall_score(): void {
        // Nur eine ISMS-Bewertung (Low) — keine Einkaufs-/Reklamationsdaten.
        $this->makeAssessment(IncidentSeverity::Low, '2026-05-01');

        $card = $this->service->scorecard($this->supplier, $this->from, $this->to);

        $this->assertFalse($card['ontime']['available']);
        $this->assertFalse($card['complaints']['available']);
        $this->assertFalse($card['price']['available']);
        $this->assertTrue($card['quality']['available']);
        $this->assertSame(100, $card['quality']['goodness']);
        // Re-normalisiert über die EINE verfügbare Kennzahl → 100, nicht 100*0.20.
        $this->assertSame(100.0, $card['overall']);
    }

    // ── Gesamt-Score-Gewichtung ──────────────────────────────────────────

    public function test_overall_weighting_matches_manual_calculation(): void {
        // Termintreue 0.5 (goodness 50): 1 pünktlich + 1 verspätet.
        $this->makeReceivedOrder('2026-06-10', '2026-06-05', '2026-06-01', '10.00');
        $this->makeReceivedOrder('2026-06-10', '2026-06-20', '2026-06-15', '12.00');
        // Reklamationsquote 0.5 (goodness 50): 1 Reklamation / 2 Bestellungen.
        $this->makeClaim('2026-06-25');
        // Preistrend +20 % (goodness 0) aus denselben zwei Positionen (10 → 12).
        // ISMS High (goodness 33).
        $this->makeAssessment(IncidentSeverity::High, '2026-05-01');

        $card = $this->service->scorecard($this->supplier, $this->from, $this->to);

        $this->assertSame(50, $card['ontime']['goodness']);
        $this->assertSame(50, $card['complaints']['goodness']);
        $this->assertSame(0, $card['price']['goodness']);
        $this->assertSame(33, $card['quality']['goodness']);

        // (50*.35 + 50*.30 + 33*.20 + 0*.15) / (.35+.30+.20+.15)
        //  = (17.5 + 15 + 6.6 + 0) / 1.0 = 39.1
        $this->assertSame(39.1, $card['overall']);
    }

    public function test_ranking_sorts_by_overall_and_isolates_no_data_last(): void {
        // Guter Lieferant (pünktlich, keine Reklamation).
        $this->makeReceivedOrder('2026-06-10', '2026-06-05', '2026-06-01', '10.00');

        // Zweiter Lieferant im Ranking vorhanden (hat eine Bestellung), aber
        // ohne auswertbare Kennzahl im Zeitraum: Bestellung liegt VOR dem
        // Zeitraum (keine Reklamationsbasis), kein Wareneingang (keine
        // Termintreue), kein Preis, keine ISMS-Bewertung → Score null.
        $other = Supplier::factory()->create(['organization_id' => $this->organization->id]);
        $this->makeOrderFor($other, PurchaseOrderStatus::Ordered, '2026-05-10', '2026-05-01', null);

        $ranking = $this->service->ranking($this->from, $this->to);

        $this->assertSame($this->supplier->id, $ranking[0]['supplier']->id);
        // Der Lieferant ohne bewertbare Kennzahl steht mit Score null hinten.
        $last = end($ranking);
        $this->assertSame($other->id, $last['supplier']->id);
        $this->assertNull($last['overall']);
    }

    // ── Fixture-Helfer ───────────────────────────────────────────────────

    private function makeReceivedOrder(string $expectedAt, string $deliveredAt, string $orderedAt, string $unitPrice): PurchaseOrder {
        $order = $this->makeOrder(PurchaseOrderStatus::Received, $expectedAt, $orderedAt, $unitPrice);
        $line = $order->lines()->firstOrFail();
        $this->makeReceipt($line, $deliveredAt);

        return $order;
    }

    private function makeOrder(PurchaseOrderStatus $status, string $expectedAt, string $orderedAt, ?string $unitPrice): PurchaseOrder {
        return $this->makeOrderFor($this->supplier, $status, $expectedAt, $orderedAt, $unitPrice);
    }

    private function makeOrderFor(Supplier $supplier, PurchaseOrderStatus $status, string $expectedAt, string $orderedAt, ?string $unitPrice): PurchaseOrder {
        $order = PurchaseOrder::create([
            'organization_id' => $this->organization->id,
            'number' => 'BE-' . str_pad((string) (++$this->orderSeq), 4, '0', STR_PAD_LEFT),
            'supplier_id' => $supplier->id,
            'warehouse_id' => $this->warehouse->id,
            'status' => $status->value,
            'currency' => 'EUR',
            'ordered_at' => $orderedAt,
            'expected_at' => $expectedAt,
        ]);

        PurchaseOrderLine::create([
            'organization_id' => $this->organization->id,
            'purchase_order_id' => $order->id,
            'article_id' => $this->article->id,
            'article_variant_id' => $this->variant->id,
            'description' => 'Position',
            'ordered_qty' => '10',
            'received_qty' => $status === PurchaseOrderStatus::Received ? '10' : '0',
            'unit' => 'Stk',
            'unit_price' => $unitPrice,
            'currency' => 'EUR',
        ]);

        return $order;
    }

    private function makeReceipt(PurchaseOrderLine $line, string $occurredAt): StockMovement {
        return StockMovement::create([
            'organization_id' => $this->organization->id,
            'article_variant_id' => $this->variant->id,
            'warehouse_id' => $this->warehouse->id,
            'stock_state' => StockState::Physical->value,
            'ownership_type' => OwnershipType::Own->value,
            'movement_type' => StockMovementType::Receipt->value,
            'qty_base' => '10',
            'occurred_at' => CarbonImmutable::parse($occurredAt),
            'source_type' => $line->getMorphClass(),
            'source_id' => $line->id,
            'currency' => 'EUR',
        ]);
    }

    private function makeClaim(string $reportedAt): ClaimCase {
        return ClaimCase::create([
            'organization_id' => $this->organization->id,
            'number' => 'RK-' . str_pad((string) (++$this->orderSeq), 4, '0', STR_PAD_LEFT),
            'status' => \App\Enums\Claims\ClaimStatus::Received->value,
            'source' => \App\Enums\Claims\ClaimSource::Internal->value,
            'priority' => 'normal',
            'severity' => 'minor',
            'title' => 'Mangel',
            'supplier_id' => $this->supplier->id,
            'reported_at' => CarbonImmutable::parse($reportedAt),
        ]);
    }

    private function makeAssessment(IncidentSeverity $risk, string $lastReview): IsmsSupplierAssessment {
        return IsmsSupplierAssessment::create([
            'organization_id' => $this->organization->id,
            'assessment_no' => ++$this->orderSeq,
            'supplier_id' => $this->supplier->id,
            'supplier_name' => $this->supplier->name,
            'criticality' => IncidentSeverity::Medium->value,
            'has_nda' => false,
            'has_dpa' => false,
            'audit_right' => false,
            'last_review_on' => $lastReview,
            'risk_rating' => $risk->value,
            'status' => SupplierAssessmentStatus::Approved->value,
        ]);
    }
}
