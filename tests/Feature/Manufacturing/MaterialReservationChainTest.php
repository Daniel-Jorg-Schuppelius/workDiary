<?php
/*
 * Created on   : Mon Nov 30 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MaterialReservationChainTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Manufacturing;

use App\Enums\Inventory\{ReservationStatus, StockState};
use App\Enums\Manufacturing\ManufacturingOrderStatus;
use App\Models\Article\{Article, ArticleVariant};
use App\Models\Inventory\{StockReservation, Warehouse};
use App\Models\Manufacturing\{ManufacturingOrder, ManufacturingOrderMaterial};
use App\Models\Platform\User;
use App\Models\Procedure\{ProcedureMaterialRequirement, ProcedureTemplateVersion};
use App\Services\Inventory\{InventoryLedger, ReservationService};
use App\Services\Manufacturing\{ManufacturingInventoryService, ManufacturingOrderService};
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * MVP-1883: Die Reservierungen eines Fertigungsmaterials führt der Auftrag als
 * Quelle. Vorher zeigte das Material nach einer Nachreservierung nur noch auf
 * die neue: Soll 10, erste Reservierung 6, Nachreservierung 4 — der Verbrauch
 * von 10 scheiterte, die erste blieb nach Abschluss mit 6 reserviert.
 */
final class MaterialReservationChainTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $admin;

    private ManufacturingInventoryService $link;

    private InventoryLedger $ledger;

    private Warehouse $warehouse;

    private ArticleVariant $materialVariant;

    private Article $product;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->organization->id);
        $this->admin = User::factory()->admin()->create(['organization_id' => $this->organization->id]);
        $this->link = app(ManufacturingInventoryService::class);
        $this->ledger = app(InventoryLedger::class);
        $this->warehouse = Warehouse::factory()->create(['organization_id' => $this->organization->id]);

        $material = Article::factory()->create(['organization_id' => $this->organization->id]);
        $this->materialVariant = $this->variantFor($material);
        $version = ProcedureTemplateVersion::factory()->create();
        ProcedureMaterialRequirement::factory()->perUnit('2')->create(['procedure_template_version_id' => $version->id, 'article_id' => $material->id]);
        $this->product = Article::factory()->create([
            'organization_id' => $this->organization->id,
            'manufacturable' => true,
            'default_procedure_template_version_id' => $version->id,
        ]);
        $this->variantFor($this->product);
    }

    private function variantFor(Article $article): ArticleVariant {
        return ArticleVariant::factory()->create([
            'organization_id' => $this->organization->id,
            'article_id' => $article->id,
            'is_default' => true,
            'option_signature' => 'default-' . $article->id,
        ]);
    }

    /** Soll 10 (5 Stück × 2): erste Reservierung 6 bei der Freigabe, nach dem Wareneingang die Nachreservierung 4. */
    private function orderWithTwoReservations(): ManufacturingOrder {
        $this->ledger->receipt($this->materialVariant, $this->warehouse, '6');
        $order = app(ManufacturingOrderService::class)->createDraft($this->organization, $this->product, null, '5', 'Stk', ['warehouse_id' => $this->warehouse->id]);
        $order = app(ManufacturingOrderService::class)->release($order);
        $this->assertSame('6.0000', $this->material($order)->reserved_qty);

        $this->ledger->receipt($this->materialVariant, $this->warehouse, '10');
        $this->link->reserveMaterials($order);
        $this->assertSame('10.0000', $this->material($order)->reserved_qty);
        $this->assertSame(['6.0000', '4.0000'], $this->reservations($order)->map(fn (StockReservation $r): string => $r->quantity)->all());
        // Das Material zeigt nur auf die jüngste Reservierung.
        $this->assertSame($this->reservations($order)->last()->id, $this->material($order)->stock_reservation_id);

        return $order;
    }

    private function material(ManufacturingOrder $order): ManufacturingOrderMaterial {
        return $order->materials()->firstOrFail();
    }

    /** @return \Illuminate\Database\Eloquent\Collection<int, StockReservation> */
    private function reservations(ManufacturingOrder $order) {
        return StockReservation::query()->where('source_type', $order->getMorphClass())->where('source_id', $order->id)->orderBy('id')->get();
    }

    private function reserved(): string {
        return $this->ledger->balance($this->materialVariant, $this->warehouse, StockState::Reserved);
    }

    private function physical(): string {
        return $this->ledger->balance($this->materialVariant, $this->warehouse, StockState::Physical);
    }

    /** Das Zahlenbeispiel: der Verbrauch von 10 erfüllt beide Reservierungen in Folge. */
    public function test_consumption_fulfils_both_reservations_in_sequence(): void {
        $order = $this->orderWithTwoReservations();

        $this->link->consume($this->material($order), '10');

        $this->assertSame('10.0000', $this->material($order)->consumed_qty);
        $this->assertSame(['6.0000', '0.0000'], [$this->physical(), $this->reserved()]);
        $this->assertSame(
            [['6.0000', ReservationStatus::Fulfilled], ['4.0000', ReservationStatus::Fulfilled]],
            $this->reservations($order)->map(fn (StockReservation $r): array => [$r->consumed_qty, $r->status])->all(),
        );
    }

    public function test_partial_consumption_takes_the_oldest_reservation_first(): void {
        $order = $this->orderWithTwoReservations();

        $this->link->consume($this->material($order), '4');
        $this->link->consume($this->material($order), '5');

        // 4 + 2 aus der ersten, 3 aus der zweiten; eine Menge bleibt reserviert.
        $this->assertSame(['6.0000', '3.0000'], $this->reservations($order)->map(fn (StockReservation $r): string => $r->consumed_qty)->all());
        $this->assertSame(['7.0000', '1.0000'], [$this->physical(), $this->reserved()]);
    }

    /** Mehrverbrauch: was über den Reservierungen liegt, geht als Entnahme aus freiem Bestand. */
    public function test_excess_consumption_is_issued_from_free_stock(): void {
        $order = $this->orderWithTwoReservations();

        $this->link->consume($this->material($order), '12');

        $this->assertSame('12.0000', $this->material($order)->consumed_qty);
        $this->assertSame(['4.0000', '0.0000'], [$this->physical(), $this->reserved()]);
        $this->assertSame('4.0000', $this->ledger->available($this->materialVariant, $this->warehouse));
    }

    public function test_excess_beyond_the_free_stock_needs_the_explicit_negative_approval(): void {
        $order = $this->orderWithTwoReservations();

        try {
            $this->link->consume($this->material($order), '17');
            $this->fail('Mehrverbrauch über den freien Bestand wurde gebucht.');
        } catch (RuntimeException) {
        }
        // Nichts gebucht: auch die Reservierungen stehen wie vorher.
        $this->assertSame(['16.0000', '10.0000', '0.0000'], [$this->physical(), $this->reserved(), $this->material($order)->consumed_qty]);

        $this->link->consume($this->material($order), '17', allowNegative: true);
        $this->assertSame(['-1.0000', '0.0000', '17.0000'], [$this->physical(), $this->reserved(), $this->material($order)->consumed_qty]);
    }

    public function test_completion_releases_every_open_reservation(): void {
        $order = $this->orderWithTwoReservations();
        $this->actingAs($this->admin)->post(route('manufacturing-orders.start', $order));
        $this->link->consume($this->material($order), '7');
        $this->assertSame('3.0000', $this->reserved());
        $this->actingAs($this->admin)->post(route('manufacturing-orders.report', $order), ['produced_qty' => '5', 'good_qty' => '5']);

        $this->actingAs($this->admin)->post(route('manufacturing-orders.complete', $order))->assertSessionHasNoErrors();

        $this->assertSame(ManufacturingOrderStatus::Completed, $order->fresh()?->status);
        $this->assertSame('0.0000', $this->reserved());
        $this->assertSame('9.0000', $this->ledger->available($this->materialVariant, $this->warehouse));
        $this->assertSame([ReservationStatus::Fulfilled, ReservationStatus::Fulfilled], $this->reservations($order)->map(fn (StockReservation $r): ReservationStatus => $r->status)->all());
    }

    /** Vorher blieb die erste Reservierung nach dem Storno mit 6 reserviert. */
    public function test_cancellation_releases_every_open_reservation(): void {
        $order = $this->orderWithTwoReservations();
        $this->assertSame(['10.0000', '6.0000'], [$this->reserved(), $this->ledger->available($this->materialVariant, $this->warehouse)]);

        $this->actingAs($this->admin)->post(route('manufacturing-orders.cancel', $order))->assertSessionHasNoErrors();

        $this->assertSame(ManufacturingOrderStatus::Cancelled, $order->fresh()?->status);
        $this->assertSame(['0.0000', '16.0000'], [$this->reserved(), $this->ledger->available($this->materialVariant, $this->warehouse)]);
        $this->assertSame([ReservationStatus::Released, ReservationStatus::Released], $this->reservations($order)->map(fn (StockReservation $r): ReservationStatus => $r->status)->all());
        // Die Materialposition folgt beiden Freigaben, nicht nur der verknüpften.
        $this->assertSame('0.0000', $this->material($order)->reserved_qty);
    }

    /** Normalfall bleibt: eine Reservierung, Verbrauch darunter, der Rest wird frei. */
    public function test_a_single_reservation_behaves_as_before(): void {
        $this->ledger->receipt($this->materialVariant, $this->warehouse, '100');
        $order = app(ManufacturingOrderService::class)->createDraft($this->organization, $this->product, null, '5', 'Stk', ['warehouse_id' => $this->warehouse->id]);
        $order = app(ManufacturingOrderService::class)->release($order);

        $this->link->consume($this->material($order), '8');
        $this->assertSame(['92.0000', '2.0000'], [$this->physical(), $this->reserved()]);

        $this->assertSame('2.0000', $this->link->releaseRemainingReservations($order));
        $this->assertSame(['0.0000', '92.0000'], [$this->reserved(), $this->ledger->available($this->materialVariant, $this->warehouse)]);
    }

    /** Bestand: eine hängende Erst-Reservierung eines stornierten Auftrags findet und löst der Befehl. */
    public function test_the_command_releases_reservations_left_on_closed_orders(): void {
        $order = $this->orderWithTwoReservations();
        // Altes Verhalten nachgestellt: nur die verknüpfte Reservierung wurde freigegeben.
        app(ReservationService::class)->release($this->reservations($order)->last());
        $order->forceFill(['status' => ManufacturingOrderStatus::Cancelled->value])->save();
        $this->assertSame('6.0000', $this->reserved());

        $running = $this->orderWithRunningReservation();

        $this->artisan('manufacturing:reservations:release-stale', ['--dry-run' => true])->expectsOutputToContain('würde freigegeben')->assertExitCode(0);
        $this->assertSame('6.0000', bcsub($this->reserved(), '4.0000', 4));

        $this->artisan('manufacturing:reservations:release-stale')->assertExitCode(0);
        // Die Reservierung des laufenden Auftrags bleibt.
        $this->assertSame('4.0000', $this->reserved());
        $this->assertSame(ReservationStatus::Active, $this->reservations($running)->sole()->status);
        $this->assertSame(ReservationStatus::Released, $this->reservations($order)->first()->status);

        $this->artisan('manufacturing:reservations:release-stale')->expectsOutputToContain('Keine hängenden')->assertExitCode(0);
    }

    private function orderWithRunningReservation(): ManufacturingOrder {
        $order = app(ManufacturingOrderService::class)->createDraft($this->organization, $this->product, null, '2', 'Stk', ['warehouse_id' => $this->warehouse->id]);

        return app(ManufacturingOrderService::class)->release($order);
    }
}
