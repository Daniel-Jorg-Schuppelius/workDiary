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
use App\Models\Inventory\{StockMovement, StockValuation, Warehouse};
use App\Services\Inventory\{InventoryLedger, ReservationService, ValuationService};
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Verfügbarkeit je Eigentumsart (MVP-1868): Abgang und Reservierung prüfen den
 * Bestand der Eigentumsart, die sie buchen — Kundenware deckt keinen Abgang
 * aus Eigenbestand und umgekehrt.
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
