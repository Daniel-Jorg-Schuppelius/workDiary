<?php
/*
 * Created on   : Mon Nov 30 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ReservationStaleModelTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace Tests\Feature\Inventory;

use App\Enums\Inventory\{OwnershipType, ReservationStatus, StockState};
use App\Models\Article\{Article, ArticleVariant};
use App\Models\Inventory\{StockReservation, Warehouse};
use App\Models\Platform\User;
use App\Services\Inventory\{InventoryLedger, ReservationService};
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Freigabe und Erfüllung einer Reservierung rechnen am gesperrt neu gelesenen Datensatz (MVP-1893): ein zweiter
 * Aufruf mit veraltetem Modell bucht nicht noch einmal. Die manuelle Bewegung „Freigabe“ gibt nur frei, was im Topf
 * ohne Reservierungsdatensatz reserviert ist.
 */
final class ReservationStaleModelTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private InventoryLedger $ledger;

    private ReservationService $reservations;

    private ArticleVariant $variant;

    private Warehouse $warehouse;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        $this->ledger = app(InventoryLedger::class);
        $this->reservations = app(ReservationService::class);
        $this->warehouse = Warehouse::factory()->create(['organization_id' => $this->organization->id]);
        $article = Article::factory()->create(['organization_id' => $this->organization->id]);
        $this->variant = ArticleVariant::factory()->create([
            'organization_id' => $this->organization->id,
            'article_id' => $article->id,
            'is_default' => true,
            'option_signature' => 'default',
        ]);
        $this->ledger->receipt($this->variant, $this->warehouse, '10');
    }

    private function reserved(): string {
        return $this->ledger->balance($this->variant, $this->warehouse, StockState::Reserved);
    }

    public function test_a_second_release_with_a_stale_model_releases_nothing(): void {
        $id = $this->reservations->reserve($this->variant, $this->warehouse, '10')->id;
        $first = StockReservation::query()->findOrFail($id);
        $second = StockReservation::query()->findOrFail($id);

        $this->reservations->release($first, '10');
        $this->reservations->release($second, '10');

        $this->assertSame('0.0000', $this->reserved());
        $this->assertSame('10.0000', $this->ledger->available($this->variant, $this->warehouse));
        $this->assertSame(ReservationStatus::Released, $second->status);
        $this->assertSame('0.0000', StockReservation::query()->findOrFail($id)->quantity);
    }

    public function test_a_partial_release_with_a_stale_model_is_capped_at_the_open_quantity(): void {
        $id = $this->reservations->reserve($this->variant, $this->warehouse, '10')->id;
        $first = StockReservation::query()->findOrFail($id);
        $second = StockReservation::query()->findOrFail($id);

        $this->reservations->release($first, '7');
        $this->reservations->release($second, '7');

        $this->assertSame('0.0000', $this->reserved());
        $this->assertSame(ReservationStatus::Released, StockReservation::query()->findOrFail($id)->status);
    }

    public function test_a_second_fulfilment_with_a_stale_model_is_rejected(): void {
        $id = $this->reservations->reserve($this->variant, $this->warehouse, '6')->id;
        $first = StockReservation::query()->findOrFail($id);
        $second = StockReservation::query()->findOrFail($id);

        $this->reservations->fulfill($first, '6');
        try {
            $this->reservations->fulfill($second, '6');
            $this->fail('Die Reservierung wurde zweimal erfüllt.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('offene reservierte Menge', $e->getMessage());
        }

        $this->assertSame('0.0000', $this->reserved());
        $this->assertSame('4.0000', $this->ledger->balance($this->variant, $this->warehouse, StockState::Physical));
        $fresh = StockReservation::query()->findOrFail($id);
        $this->assertSame(['6.0000', ReservationStatus::Fulfilled], [$fresh->consumed_qty, $fresh->status]);
    }

    public function test_a_release_after_a_fulfilment_with_a_stale_model_releases_nothing(): void {
        $id = $this->reservations->reserve($this->variant, $this->warehouse, '6')->id;
        $first = StockReservation::query()->findOrFail($id);
        $second = StockReservation::query()->findOrFail($id);

        $this->reservations->fulfill($first, '6');
        $this->reservations->release($second);

        $this->assertSame('0.0000', $this->reserved());
        $this->assertSame(ReservationStatus::Fulfilled, StockReservation::query()->findOrFail($id)->status);
    }

    public function test_the_manual_release_is_limited_to_the_quantity_reserved_without_a_reservation(): void {
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->organization->id);
        $teamlead = User::factory()->teamleitung()->create(['organization_id' => $this->organization->id]);
        $post = fn (array $data) => $this->actingAs($teamlead)->post(route('inventory.movements.store'), $data + [
            'warehouse' => $this->warehouse->sqid, 'variant' => $this->variant->sqid, 'ownership' => OwnershipType::Own->value,
        ]);

        // Nichts reserviert: die Freigabe würde den Saldo „reserviert“ ins Minus und die Verfügbarkeit über den Bestand heben.
        $post(['movement' => 'release', 'qty' => '50'])
            ->assertSessionHas('error', __('inventory.error.release_exceeds_reserved', ['available' => '0']));
        $this->assertSame('0.0000', $this->reserved());

        $post(['movement' => 'reserve', 'qty' => '5'])->assertSessionHas('success');
        $reservation = $this->reservations->reserve($this->variant, $this->warehouse, '4');
        $this->assertSame('9.0000', $this->reserved());

        // Die 4 der Reservierung gibt nur die Reservierung frei.
        $post(['movement' => 'release', 'qty' => '6'])
            ->assertSessionHas('error', __('inventory.error.release_exceeds_reserved', ['available' => '5']));
        $this->assertSame('9.0000', $this->reserved());

        $post(['movement' => 'release', 'qty' => '5'])->assertSessionHas('success');
        $this->assertSame('4.0000', $this->reserved());
        $post(['movement' => 'release', 'qty' => '1'])
            ->assertSessionHas('error', __('inventory.error.release_exceeds_reserved', ['available' => '0']));

        $this->reservations->release($reservation);
        $this->assertSame(['0.0000', '10.0000'], [$this->reserved(), $this->ledger->available($this->variant, $this->warehouse)]);
    }

    public function test_the_manual_release_counts_only_its_own_pot(): void {
        $this->ledger->receipt($this->variant, $this->warehouse, '8', OwnershipType::Customer);
        $this->ledger->reserve($this->variant, $this->warehouse, '3', OwnershipType::Customer);

        try {
            $this->reservations->releaseUnassigned($this->variant, $this->warehouse, '3');
            $this->fail('Reservierte Kundenware hat eine Freigabe im Eigenbestand gedeckt.');
        } catch (RuntimeException $e) {
            $this->assertSame(__('inventory.error.release_exceeds_reserved', ['available' => '0']), $e->getMessage());
        }

        $this->reservations->releaseUnassigned($this->variant, $this->warehouse, '3', OwnershipType::Customer);
        $this->assertSame('0.0000', $this->ledger->balance($this->variant, $this->warehouse, StockState::Reserved, OwnershipType::Customer));
    }
}
