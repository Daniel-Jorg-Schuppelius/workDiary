<?php
/*
 * Created on   : Mon Nov 30 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : StockOverviewOwnerTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use App\Enums\Inventory\OwnershipType;
use App\Models\Article\{Article, ArticleVariant};
use App\Models\Customer\Customer;
use App\Models\Inventory\Warehouse;
use App\Models\Platform\{Organization, User};
use App\Services\Inventory\{InventoryLedger, StockOwner, ValuationService};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Bestandsübersicht je Eigentümer (MVP-1888): Fremdbestand steht unter der Variante je Eigentumsart und Eigentümer;
 * Namen kommen nur aus der eigenen Organisation.
 */
final class StockOverviewOwnerTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $teamlead;

    private InventoryLedger $ledger;

    private ArticleVariant $variant;

    private Warehouse $warehouse;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->organization->id);
        $this->teamlead = User::factory()->teamleitung()->create(['organization_id' => $this->organization->id]);
        $this->ledger = app(InventoryLedger::class);
        $this->warehouse = Warehouse::factory()->create(['organization_id' => $this->organization->id]);
        $article = Article::factory()->create(['organization_id' => $this->organization->id]);
        $this->variant = ArticleVariant::factory()->create([
            'organization_id' => $this->organization->id, 'article_id' => $article->id,
            'is_default' => true, 'option_signature' => 'default',
        ]);
    }

    /** @return \Illuminate\Testing\TestResponse<\Illuminate\Http\Response> */
    private function overview(): \Illuminate\Testing\TestResponse {
        return $this->actingAs($this->teamlead)->get(route('inventory.stock', ['warehouse' => $this->warehouse->sqid]))->assertOk();
    }

    public function test_the_ledger_groups_foreign_stock_by_ownership_and_owner(): void {
        $first = StockOwner::ref(Customer::factory()->create(['organization_id' => $this->organization->id]));
        app(ValuationService::class)->receipt($this->variant, $this->warehouse, '2', '4.00');
        $this->ledger->receipt($this->variant, $this->warehouse, '7', OwnershipType::Customer, ownerRef: $first);
        $this->ledger->receipt($this->variant, $this->warehouse, '3', OwnershipType::Customer);
        $this->ledger->receipt($this->variant, $this->warehouse, '1.5', OwnershipType::Consignment);
        $this->ledger->reserve($this->variant, $this->warehouse, '2', OwnershipType::Customer, ownerRef: $first);

        $pots = $this->ledger->foreignBalancesByVariant($this->warehouse)[$this->variant->id];

        // Eigenbestand fehlt; je Eigentumsart und Eigentümer ein Topf.
        $this->assertEqualsCanonicalizing(['customer|' . $first, 'customer|', 'consignment|'], array_keys($pots));
        $this->assertSame(['physical' => '7.0000', 'reserved' => '2.0000'], $pots['customer|' . $first]['balances']);
        $this->assertSame('5.0000', InventoryLedger::availableFromBalances($pots['customer|' . $first]['balances']));
        $this->assertSame(['physical' => '3.0000'], $pots['customer|']['balances']);
        $this->assertSame(['physical' => '1.5000'], $pots['consignment|']['balances']);
    }

    public function test_the_overview_lists_customer_stock_per_owner_with_the_resolved_name(): void {
        $first = Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Musterbau Nord']);
        $second = Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Beispielwerk Süd']);
        app(ValuationService::class)->receipt($this->variant, $this->warehouse, '2', '4.00');
        $this->ledger->receipt($this->variant, $this->warehouse, '7', OwnershipType::Customer, ownerRef: StockOwner::ref($first));
        $this->ledger->receipt($this->variant, $this->warehouse, '4', OwnershipType::Customer, ownerRef: StockOwner::ref($second));
        $this->ledger->receipt($this->variant, $this->warehouse, '3', OwnershipType::Customer);
        $this->ledger->reserve($this->variant, $this->warehouse, '2', OwnershipType::Customer, ownerRef: StockOwner::ref($first));

        $response = $this->overview();

        // Kopfzeile der Variante: 16 physisch, 2 reserviert, 14 verfügbar; darunter je Eigentümer verfügbar und physisch.
        $response->assertSeeInOrder(['>14<', '>16<', OwnershipType::Customer->label(), __('inventory.field.owner_none'), '>3<', '>3<'], false);
        $response->assertSeeInOrder(['Musterbau Nord', '>5<', '>7<', '>2<'], false);
        $response->assertSeeInOrder(['Beispielwerk Süd', '>4<', '>4<', '>0<'], false);
        $this->assertSame(3, substr_count((string) $response->getContent(), 'data-foreign-stock'));
    }

    public function test_a_settled_owner_and_pure_own_stock_show_no_extra_row(): void {
        $owner = StockOwner::ref(Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Musterbau Nord']));
        app(ValuationService::class)->receipt($this->variant, $this->warehouse, '2', '4.00');
        $this->ledger->receipt($this->variant, $this->warehouse, '7', OwnershipType::Customer, ownerRef: $owner);
        $this->ledger->issue($this->variant, $this->warehouse, '7', OwnershipType::Customer, ownerRef: $owner);

        // Der Name steht weiter in der Kundenauswahl des Buchungsformulars, die Zeile entfällt.
        $this->overview()->assertDontSee('data-foreign-stock', false);
    }

    public function test_an_owner_of_another_organization_is_never_named(): void {
        $foreign = Customer::factory()->create(['organization_id' => Organization::factory()->create()->id, 'name' => 'Fremdmandant Geheim']);
        $this->ledger->receipt($this->variant, $this->warehouse, '7', OwnershipType::Customer, ownerRef: StockOwner::ref($foreign));

        $this->overview()
            ->assertSee('data-foreign-stock', false)
            ->assertSee(__('inventory.overview.owner_unresolved'))
            ->assertDontSee('Fremdmandant Geheim');
    }
}
