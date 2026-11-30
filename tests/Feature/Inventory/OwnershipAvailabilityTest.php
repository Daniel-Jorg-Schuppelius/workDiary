<?php
/*
 * Created on   : Mon Nov 30 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : OwnershipAvailabilityTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use App\Enums\Inventory\{OwnershipType, StockState};
use App\Models\Article\{Article, ArticleVariant};
use App\Models\Customer\Customer;
use App\Models\Inventory\{StockMovement, StockValuation, Warehouse};
use App\Models\Platform\User;
use App\Services\Inventory\{InventoryLedger, ReservationService, StockOwner, ValuationService};
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Verfügbarkeit je Eigentumsart (MVP-1868): Abgang und Reservierung prüfen den
 * Bestand der Eigentumsart, die sie buchen — Kundenware deckt keinen Abgang
 * aus Eigenbestand und umgekehrt. Nennt die Buchung den Eigentümer der
 * Kundenware, zählt nur dessen Ware (MVP-1877).
 */
final class OwnershipAvailabilityTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private InventoryLedger $ledger;

    private ArticleVariant $variant;

    private Warehouse $warehouse;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        $this->ledger = app(InventoryLedger::class);
        $this->warehouse = Warehouse::factory()->create(['organization_id' => $this->organization->id]);
        $article = Article::factory()->create(['organization_id' => $this->organization->id]);
        $this->variant = ArticleVariant::factory()->create([
            'organization_id' => $this->organization->id,
            'article_id' => $article->id,
            'is_default' => true,
            'option_signature' => 'default',
        ]);
        // Eigen 2 @ 4,00, Kundenware 10.
        app(ValuationService::class)->receipt($this->variant, $this->warehouse, '2', '4.00');
        $this->ledger->receipt($this->variant, $this->warehouse, '10', OwnershipType::Customer);
    }

    private function physical(OwnershipType $ownership): string {
        return $this->ledger->balance($this->variant, $this->warehouse, StockState::Physical, $ownership);
    }

    public function test_an_own_issue_is_checked_against_own_stock_only(): void {
        $this->assertSame('12.0000', $this->ledger->available($this->variant, $this->warehouse));
        $this->assertSame(['2.0000', '10.0000'], [$this->ledger->available($this->variant, $this->warehouse, OwnershipType::Own), $this->ledger->available($this->variant, $this->warehouse, OwnershipType::Customer)]);

        try {
            app(ValuationService::class)->issue($this->variant, $this->warehouse, '5');
            $this->fail('Die Kundenware hat einen Abgang aus Eigenbestand gedeckt.');
        } catch (RuntimeException) {
        }

        // Vorher: Eigenbestand −3, Buch −3.
        $this->assertSame(['2.0000', '10.0000'], [$this->physical(OwnershipType::Own), $this->physical(OwnershipType::Customer)]);
        $this->assertSame('2.0000', bcadd((string) StockValuation::query()->where('article_variant_id', $this->variant->id)->sole()->qty_on_hand, '0', 4));
        $this->assertSame(2, StockMovement::query()->where('article_variant_id', $this->variant->id)->count());
    }

    public function test_covered_issues_of_each_ownership_still_post(): void {
        $own = app(ValuationService::class)->issue($this->variant, $this->warehouse, '2');
        $this->assertSame('8.0000', $own->costTotal());

        $this->ledger->issue($this->variant, $this->warehouse, '10', OwnershipType::Customer);
        $this->assertSame(['0.0000', '0.0000'], [$this->physical(OwnershipType::Own), $this->physical(OwnershipType::Customer)]);
    }

    public function test_a_foreign_issue_is_not_covered_by_own_stock(): void {
        app(ValuationService::class)->receipt($this->variant, $this->warehouse, '20', '4.00');

        $this->expectException(RuntimeException::class);
        $this->ledger->issue($this->variant, $this->warehouse, '11', OwnershipType::Customer);
    }

    public function test_allowing_negative_stock_still_books_below_zero(): void {
        app(ValuationService::class)->issue($this->variant, $this->warehouse, '5', allowNegative: true);

        $this->assertSame(['-3.0000', '10.0000'], [$this->physical(OwnershipType::Own), $this->physical(OwnershipType::Customer)]);
    }

    /** MVP-1877: Ware zweier Kunden im selben Lager deckt sich nicht gegenseitig. */
    public function test_an_issue_naming_the_owner_is_checked_against_that_owners_goods(): void {
        [$first, $second] = $this->twoOwners();

        try {
            $this->ledger->issue($this->variant, $this->warehouse, '5', OwnershipType::Customer, ownerRef: $first);
            $this->fail('Die Ware des zweiten Kunden hat den Abgang des ersten gedeckt.');
        } catch (RuntimeException $e) {
            $this->assertSame(__('inventory.error.insufficient_owner', ['available' => '4']), $e->getMessage());
        }
        $this->assertSame(['4.0000', '6.0000'], [$this->owned($first), $this->owned($second)]);

        $issue = $this->ledger->issue($this->variant, $this->warehouse, '4', OwnershipType::Customer, ownerRef: $first);
        $this->assertSame($first, $issue->first()->owner_ref);
        $this->assertSame(['0.0000', '6.0000'], [$this->owned($first), $this->owned($second)]);
    }

    public function test_an_issue_without_owner_is_still_checked_against_the_ownership_only(): void {
        $this->twoOwners();

        // 10 ohne Eigentümer + 4 + 6: ohne Eigentümer zählt die Kundenware insgesamt.
        $this->ledger->issue($this->variant, $this->warehouse, '20', OwnershipType::Customer);
        $this->assertSame('0.0000', $this->physical(OwnershipType::Customer));
    }

    public function test_an_owner_cannot_take_what_issues_without_owner_already_removed(): void {
        [$first] = $this->twoOwners();
        $this->ledger->issue($this->variant, $this->warehouse, '18', OwnershipType::Customer);

        // Im Lager liegen noch 2 Stück Kundenware; der Kunde führt 4, entnehmen lassen sich höchstens 2.
        $this->expectException(RuntimeException::class);
        $this->ledger->issue($this->variant, $this->warehouse, '4', OwnershipType::Customer, ownerRef: $first);
    }

    public function test_reserving_for_an_owner_counts_only_that_owners_free_goods(): void {
        [$first, $second] = $this->twoOwners();
        $this->ledger->reserve($this->variant, $this->warehouse, '3', OwnershipType::Customer, ownerRef: $first);

        try {
            $this->ledger->reserve($this->variant, $this->warehouse, '2', OwnershipType::Customer, ownerRef: $first);
            $this->fail('Reserviert über die freie Ware des Kunden hinaus.');
        } catch (RuntimeException $e) {
            $this->assertSame(__('inventory.error.insufficient_owner', ['available' => '1']), $e->getMessage());
        }
        $this->ledger->reserve($this->variant, $this->warehouse, '6', OwnershipType::Customer, ownerRef: $second);
        $this->ledger->releaseReservation($this->variant, $this->warehouse, '3', OwnershipType::Customer, ownerRef: $first);
        $this->assertSame('4.0000', $this->ledger->availableForUpdate($this->variant, $this->warehouse, ownership: OwnershipType::Customer, ownerRef: $first));
    }

    public function test_the_stock_form_books_and_checks_customer_goods_per_owner(): void {
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->organization->id);
        $teamlead = User::factory()->teamleitung()->create(['organization_id' => $this->organization->id]);
        $first = Customer::factory()->create(['organization_id' => $this->organization->id]);
        $second = Customer::factory()->create(['organization_id' => $this->organization->id]);
        $post = fn (array $data) => $this->actingAs($teamlead)->post(route('inventory.movements.store'), $data + [
            'warehouse' => $this->warehouse->sqid, 'variant' => $this->variant->sqid, 'ownership' => OwnershipType::Customer->value,
        ]);

        $post(['movement' => 'receipt', 'qty' => '4', 'owner_customer' => $first->sqid])->assertSessionHas('success');
        $post(['movement' => 'receipt', 'qty' => '6', 'owner_customer' => $second->sqid])->assertSessionHas('success');
        $this->assertSame(['4.0000', '6.0000'], [$this->owned(StockOwner::ref($first)), $this->owned(StockOwner::ref($second))]);

        $post(['movement' => 'issue', 'qty' => '5', 'owner_customer' => $first->sqid])
            ->assertSessionHas('error', __('inventory.error.insufficient_owner', ['available' => '4']));
        $post(['movement' => 'issue', 'qty' => '5', 'owner_customer' => $first->sqid, 'allow_negative' => '1'])
            ->assertSessionHas('error', __('inventory.error.owner_no_negative'));
        $post(['movement' => 'issue', 'qty' => '1', 'owner_customer' => $first->sqid, 'ownership' => OwnershipType::Own->value])
            ->assertSessionHas('error', __('inventory.error.owner_needs_customer_stock'));
        $this->assertSame(['4.0000', '6.0000'], [$this->owned(StockOwner::ref($first)), $this->owned(StockOwner::ref($second))]);

        $post(['movement' => 'issue', 'qty' => '4', 'owner_customer' => $first->sqid])->assertSessionHas('success');
        $this->assertSame(['0.0000', '6.0000'], [$this->owned(StockOwner::ref($first)), $this->owned(StockOwner::ref($second))]);

        $this->actingAs($teamlead)->get(route('inventory.journal'))->assertOk()->assertSee($first->name);
    }

    /** @return array{0: string, 1: string} Eigentümer mit 4 und 6 Stück Kundenware */
    private function twoOwners(): array {
        $first = StockOwner::ref(Customer::factory()->create(['organization_id' => $this->organization->id]));
        $second = StockOwner::ref(Customer::factory()->create(['organization_id' => $this->organization->id]));
        $this->ledger->receipt($this->variant, $this->warehouse, '4', OwnershipType::Customer, ownerRef: $first);
        $this->ledger->receipt($this->variant, $this->warehouse, '6', OwnershipType::Customer, ownerRef: $second);

        return [$first, $second];
    }

    private function owned(string $ownerRef): string {
        return bcadd((string) StockMovement::query()->where('article_variant_id', $this->variant->id)->where('stock_state', StockState::Physical->value)->where('owner_ref', $ownerRef)->get()->reduce(
            static fn (string $sum, StockMovement $movement): string => bcadd($sum, (string) $movement->qty_base, 4), '0'), '0', 4);
    }

    public function test_reservations_count_the_stock_of_their_ownership(): void {
        $reservations = app(ReservationService::class);

        try {
            $reservations->reserve($this->variant, $this->warehouse, '5');
            $this->fail('Die Kundenware hat eine Reservierung aus Eigenbestand gedeckt.');
        } catch (RuntimeException) {
        }
        $this->assertSame('0.0000', $this->ledger->balance($this->variant, $this->warehouse, StockState::Reserved));

        // Teilreservierung: nur die zwei eigenen Stück.
        $partial = $reservations->reserveUpToAvailable($this->variant, $this->warehouse, '5');
        $this->assertSame('2.0000', bcadd((string) $partial?->quantity, '0', 4));

        // Die Kundenware bleibt für ihre eigene Reservierung voll verfügbar.
        $foreign = $reservations->reserve($this->variant, $this->warehouse, '10', OwnershipType::Customer);
        $this->assertSame('10.0000', bcadd((string) $foreign->quantity, '0', 4));
        $this->assertSame('0.0000', $this->ledger->available($this->variant, $this->warehouse));
    }
}
