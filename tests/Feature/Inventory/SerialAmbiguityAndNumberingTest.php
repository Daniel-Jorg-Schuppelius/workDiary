<?php
/*
 * Created on   : Mon Nov 30 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SerialAmbiguityAndNumberingTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace Tests\Feature\Inventory;

use App\Enums\Inventory\{BarcodeMatchType, ScanAction, SerialSource, StockState};
use App\Models\Article\{Article, ArticleVariant};
use App\Models\Inventory\Warehouse;
use App\Models\Platform\User;
use App\Services\Inventory\{BarcodeResolver, InventoryLedger, ScanActionService, SerialPassportService, SerialService};
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Eine Seriennummer ist nur je Artikel eindeutig (MVP-1898): Scan, Geräte-Pass und Echtheitsprüfung raten bei
 * mehreren Treffern nicht. Der Zähler des Artikelschemas überspringt eine schon vergebene Nummer.
 */
final class SerialAmbiguityAndNumberingTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private SerialService $serials;

    private Warehouse $warehouse;

    private ArticleVariant $pump;

    private ArticleVariant $valve;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        $this->serials = app(SerialService::class);
        $this->warehouse = Warehouse::factory()->create(['organization_id' => $this->organization->id]);
        $this->pump = $this->variantOf('Umwälzpumpe');
        $this->valve = $this->variantOf('Mischventil');
    }

    private function variantOf(string $name): ArticleVariant {
        $article = Article::factory()->create(['organization_id' => $this->organization->id, 'name' => $name, 'base_unit' => 'Stk']);

        return ArticleVariant::factory()->create([
            'organization_id' => $this->organization->id, 'article_id' => $article->id,
            'is_default' => true, 'option_signature' => 'default-' . $article->id,
        ]);
    }

    private function sameNumberOnTwoArticles(string $no): void {
        $this->serials->register($this->pump, $no, SerialSource::Purchased, $this->warehouse);
        $this->serials->register($this->valve, $no, SerialSource::Purchased, $this->warehouse);
    }

    public function test_a_scan_of_a_serial_on_two_articles_is_ambiguous_and_books_nothing(): void {
        $this->sameNumberOnTwoArticles('DUP-1');
        $this->serials->register($this->pump, 'ONLY-1', SerialSource::Purchased, $this->warehouse);

        $match = app(BarcodeResolver::class)->resolve('DUP-1');
        $this->assertSame(BarcodeMatchType::Ambiguous, $match->type);
        $this->assertFalse($match->found());
        $this->assertNull($match->variant);
        $this->assertSame($this->pump->id, app(BarcodeResolver::class)->resolve('ONLY-1')->variant?->id);

        try {
            app(ScanActionService::class)->book('DUP-1', ScanAction::Receipt, $this->warehouse, '1');
            $this->fail('Der Scan hat auf einen beliebigen der beiden Artikel gebucht.');
        } catch (RuntimeException $e) {
            $this->assertSame(__('inventory.scan.ambiguous_serial', ['code' => 'DUP-1']), $e->getMessage());
        }
        $ledger = app(InventoryLedger::class);
        $this->assertSame(['0.0000', '0.0000'], [
            $ledger->balance($this->pump, $this->warehouse, StockState::Physical),
            $ledger->balance($this->valve, $this->warehouse, StockState::Physical),
        ]);
    }

    public function test_the_scan_page_names_the_ambiguity(): void {
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->organization->id);
        $admin = User::factory()->admin()->create(['organization_id' => $this->organization->id]);
        $this->sameNumberOnTwoArticles('DUP-2');

        $this->actingAs($admin)->get(route('inventory.scan', ['code' => 'DUP-2']))->assertOk()
            ->assertSee(__('inventory.scan.ambiguous_serial', ['code' => 'DUP-2']));
    }

    public function test_the_verification_page_lists_every_article_of_the_number(): void {
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->organization->id);
        $admin = User::factory()->admin()->create(['organization_id' => $this->organization->id]);
        $this->sameNumberOnTwoArticles('DUP-3');

        $this->actingAs($admin)->get(route('serials.verify', ['serial' => 'DUP-3']))->assertOk()
            ->assertSee(__('inventory.serial.verify.ambiguous'))
            ->assertSee('Umwälzpumpe')->assertSee('Mischventil');
    }

    public function test_the_public_passport_shows_every_article_of_the_number(): void {
        $this->organization->update(['settings' => [
            SerialPassportService::HASH_KEY => SerialPassportService::fingerprint('TOK-194'),
            SerialPassportService::HINT_KEY => 'TOK-19',
            SerialPassportService::ENABLED_KEY => true,
        ]]);
        $this->sameNumberOnTwoArticles('DUP-4');
        $this->serials->register($this->pump, 'ONLY-4', SerialSource::Purchased, $this->warehouse);

        $this->get('/serial-passport/TOK-194?serial=DUP-4')->assertOk()
            ->assertSee(__('inventory.serial.verify.ambiguous'))
            ->assertSee('Umwälzpumpe')->assertSee('Mischventil');
        $this->get('/serial-passport/TOK-194?serial=ONLY-4')->assertOk()
            ->assertDontSee(__('inventory.serial.verify.ambiguous'))
            ->assertSee('Umwälzpumpe')->assertDontSee('Mischventil');
    }

    public function test_the_article_counter_skips_a_number_that_is_already_taken(): void {
        $this->pump->article->update(['serial_scheme' => ['prefix' => 'PX', 'padding' => 3, 'check_digit' => false]]);
        $variant = $this->pump->fresh() ?? $this->pump;
        // Von Hand am Wareneingang erfasst: eine Nummer vergeben, und zwar genau die, die der Zähler als nächste zöge.
        $this->serials->register($variant, 'PX-002', SerialSource::Purchased, $this->warehouse);

        $first = $this->serials->generate($variant, 2, $this->warehouse);
        $this->assertSame(['PX-003', 'PX-004'], array_map(static fn ($serial): string => $serial->serial_no, $first));

        // Der nächste Lauf blockiert ebenfalls nicht.
        $this->assertSame('PX-005', $this->serials->generate($variant, 1, $this->warehouse)[0]->serial_no);
    }

    public function test_the_counter_of_one_article_ignores_the_numbers_of_another(): void {
        $this->pump->article->update(['serial_scheme' => ['prefix' => 'PX', 'padding' => 3, 'check_digit' => false]]);
        $this->valve->article->update(['serial_scheme' => ['prefix' => 'PX', 'padding' => 3, 'check_digit' => false]]);
        $this->serials->generate($this->valve->fresh() ?? $this->valve, 2, $this->warehouse);

        $this->assertSame('PX-001', $this->serials->generate($this->pump->fresh() ?? $this->pump, 1, $this->warehouse)[0]->serial_no);
    }
}
