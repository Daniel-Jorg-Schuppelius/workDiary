<?php
/*
 * Created on   : Mon Nov 30 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : CatalogAdoptionNumberAuthorityTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Procurement;

use App\Enums\Numbering\NumberScope;
use App\Enums\Procurement\CatalogItemStatus;
use App\Models\Article\{Article, ArticleSupply, ArticleVariant};
use App\Models\Numbering\NumberFormat;
use App\Models\Platform\{PluginSetting, User};
use App\Models\Supplier\{Supplier, SupplierCatalogItem, SupplierCatalogSource};
use App\Services\Numbering\NumberAuthority;
use App\Services\Procurement\{CatalogArticleAdopter, CatalogLinkService};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * MVP-1860: Führt eine Warenwirtschaft die Artikelnummern, legt die
 * Katalogübernahme Artikel und Varianten ohne Nummer, SKU und GTIN an. Die
 * Lieferantennummer bleibt an der Bezugsquelle; Dialog und Meldung sagen es.
 */
final class CatalogAdoptionNumberAuthorityTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private const string GTIN = '4006381333931';

    private SupplierCatalogSource $source;

    private Supplier $supplier;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        $this->supplier = Supplier::factory()->create(['organization_id' => $this->organization->id]);
        $this->source = SupplierCatalogSource::query()->create([
            'organization_id' => $this->organization->id,
            'supplier_id' => $this->supplier->id,
            'name' => 'Distributor', 'format' => 'xlsx', 'delimiter' => ';',
            'decimal_separator' => '.', 'encoding' => 'UTF-8', 'has_header' => true,
        ]);
    }

    public function test_adoption_writes_no_number_sku_or_gtin_when_a_merchandise_system_leads(): void {
        $this->leadByMerchandiseSystem();
        $this->seedItems();

        $summary = app(CatalogArticleAdopter::class)->adoptSource($this->source);

        $this->assertSame(2, $summary['articles']);
        $this->assertSame(2, $summary['variants']);
        $this->assertSame(3, $summary['linked']);
        $this->assertSame([], $summary['errors']);

        $single = Article::query()->where('name', 'Kabelbinder 200 mm')->sole();
        $this->assertNull($single->number);
        $this->assertNull($single->gtin);
        $this->assertSame('1.2000', $single->default_purchase_price?->getAmount(), 'Die übrigen Angaben werden übernommen.');
        $this->assertSame('KB-200', ArticleSupply::query()->where('article_id', $single->id)->sole()->supplier_sku);

        $grouped = Article::query()->where('name', 'Wartungsvertrag Basis')->sole();
        $this->assertNull($grouped->number);
        $variants = ArticleVariant::query()->where('article_id', $grouped->id)->orderBy('id')->get();
        $this->assertCount(2, $variants);
        foreach ($variants as $variant) {
            $this->assertNull($variant->sku);
            $this->assertNull($variant->gtin);
        }

        // Verknüpft wird über die Katalogposition, nicht über die SKU.
        $item = SupplierCatalogItem::query()->where('external_no', 'WV-BASIS-12M')->sole();
        $this->assertSame(CatalogItemStatus::Linked, $item->status);
        $this->assertContains((int) $item->article_variant_id, $variants->pluck('id')->map(fn ($id): int => (int) $id)->all());
    }

    public function test_dialog_and_message_name_the_leading_program(): void {
        $program = $this->leadByMerchandiseSystem();
        $this->seedItems();
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->organization->id);
        $admin = User::factory()->admin()->create(['organization_id' => $this->organization->id]);
        $hint = (string) __('procurement.catalog.adopt.numbers_led', ['program' => $program]);

        $this->actingAs($admin)->get(route('supplier-catalogs.adopt-form', $this->source))
            ->assertOk()
            ->assertSee($hint);

        $this->actingAs($admin)->post(route('supplier-catalogs.adopt', $this->source))
            ->assertRedirect()
            ->assertSessionHas('success', fn (mixed $message): bool => str_contains((string) $message, $hint));
    }

    /** Gegenprobe: Führt workDiary die Nummern, bleibt es bei Nummer, SKU und GTIN. */
    public function test_without_a_leading_system_adoption_writes_number_sku_and_gtin(): void {
        $this->seedItems();
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->organization->id);
        $admin = User::factory()->admin()->create(['organization_id' => $this->organization->id]);

        $dialog = $this->actingAs($admin)->get(route('supplier-catalogs.adopt-form', $this->source))->assertOk();
        $this->assertNull($dialog->viewData('numbersLedBy'));

        app(CatalogArticleAdopter::class)->adoptSource($this->source);

        $single = Article::query()->where('name', 'Kabelbinder 200 mm')->sole();
        $this->assertNotSame('', (string) $single->number);
        $this->assertSame(self::GTIN, (string) $single->gtin);
        $this->assertSame(1, ArticleVariant::query()->where('sku', 'WV-BASIS-12M')->count());
    }

    /** MVP-1881: Ohne SKU wurde die gelöste Position mit „Kombination existiert bereits“ übersprungen. */
    public function test_a_released_position_is_linked_to_its_variant_again_when_a_merchandise_system_leads(): void {
        $this->leadByMerchandiseSystem();
        $this->seedItems();
        $adopter = app(CatalogArticleAdopter::class);
        $adopter->adoptSource($this->source);
        $item = SupplierCatalogItem::query()->where('external_no', 'WV-BASIS-1M')->sole();
        $variantId = (int) $item->article_variant_id;
        // Die Warenwirtschaft hat der Variante inzwischen ihre eigene Nummer gegeben.
        ArticleVariant::query()->whereKey($variantId)->update(['sku' => 'JTL-4711']);

        app(CatalogLinkService::class)->unlink($item);
        $summary = $adopter->adoptSource($this->source);

        $this->assertSame(['articles' => 0, 'variants' => 0, 'linked' => 1, 'skipped' => 0, 'errors' => []], $summary);
        $item->refresh();
        $this->assertSame(CatalogItemStatus::Linked, $item->status);
        $this->assertSame($variantId, (int) $item->article_variant_id);
        $this->assertSame('JTL-4711', ArticleVariant::query()->findOrFail($variantId)->sku);
    }

    /** MVP-1881: Sind alle Positionen gelöst, findet die Lieferantennummer der Bezugsquelle den Artikel wieder. */
    public function test_releasing_every_position_creates_no_second_article_when_a_merchandise_system_leads(): void {
        $this->leadByMerchandiseSystem();
        $this->seedItems();
        $adopter = app(CatalogArticleAdopter::class);
        $adopter->adoptSource($this->source);
        $before = SupplierCatalogItem::query()->orderBy('id')->get()->map(fn (SupplierCatalogItem $i): array => [(int) $i->article_id, $i->article_variant_id])->all();

        SupplierCatalogItem::query()->get()->each(fn (SupplierCatalogItem $i) => app(CatalogLinkService::class)->unlink($i));
        $summary = $adopter->adoptSource($this->source);

        $this->assertSame(['articles' => 0, 'variants' => 0, 'linked' => 3, 'skipped' => 0, 'errors' => []], $summary);
        $this->assertSame(2, Article::query()->where('organization_id', $this->organization->id)->count());
        $this->assertSame(2, ArticleVariant::query()->count());
        $this->assertSame($before, SupplierCatalogItem::query()->orderBy('id')->get()->map(fn (SupplierCatalogItem $i): array => [(int) $i->article_id, $i->article_variant_id])->all());
    }

    /** MVP-1881: Hängt schon eine andere Position der Quelle an der Variante, bleibt es beim Hinweis. */
    public function test_a_second_position_with_the_same_combination_is_still_skipped(): void {
        $this->leadByMerchandiseSystem();
        $this->seedItems();
        $adopter = app(CatalogArticleAdopter::class);
        $adopter->adoptSource($this->source);
        $this->item([
            'external_no' => 'WV-BASIS-12M-B', 'name' => 'Wartungsvertrag Basis',
            'manufacturer_no' => 'WV-BASIS', 'purchase_price' => '5.10',
            'extra_attributes' => ['vertragslaufzeit' => '12'],
        ]);

        $summary = $adopter->adoptSource($this->source);

        $this->assertSame([0, 0, 1], [$summary['variants'], $summary['linked'], $summary['skipped']]);
        $this->assertCount(1, $summary['errors']);
        $this->assertSame(CatalogItemStatus::New, SupplierCatalogItem::query()->where('external_no', 'WV-BASIS-12M-B')->sole()->status);
    }

    /** Gegenprobe: Ohne führendes Programm entscheidet weiter die SKU als Offer-Key. */
    public function test_without_a_leading_system_a_foreign_sku_on_the_combination_is_still_a_conflict(): void {
        $this->seedItems();
        $adopter = app(CatalogArticleAdopter::class);
        $adopter->adoptSource($this->source);
        $item = SupplierCatalogItem::query()->where('external_no', 'WV-BASIS-1M')->sole();
        ArticleVariant::query()->whereKey($item->article_variant_id)->update(['sku' => 'EIGENE-1']);

        app(CatalogLinkService::class)->unlink($item);
        $summary = $adopter->adoptSource($this->source);

        $this->assertSame([0, 1], [$summary['linked'], $summary['skipped']]);
        $this->assertSame(CatalogItemStatus::New, $item->refresh()->status);
    }

    private function seedItems(): void {
        $this->item([
            'external_no' => 'WV-BASIS-1M', 'name' => 'Wartungsvertrag Basis',
            'manufacturer_no' => 'WV-BASIS', 'purchase_price' => '6.00', 'list_price' => '7.32',
            'extra_attributes' => ['vertragslaufzeit' => '1'],
        ]);
        $this->item([
            'external_no' => 'WV-BASIS-12M', 'name' => 'Wartungsvertrag Basis',
            'manufacturer_no' => 'WV-BASIS', 'purchase_price' => '5.24', 'list_price' => '6.41',
            'extra_attributes' => ['vertragslaufzeit' => '12'],
        ]);
        $this->item([
            'external_no' => 'KB-200', 'name' => 'Kabelbinder 200 mm',
            'purchase_price' => '1.20', 'gtin' => self::GTIN,
        ]);
    }

    /** @param  array<string, mixed>  $overrides */
    private function item(array $overrides): SupplierCatalogItem {
        return SupplierCatalogItem::query()->create(array_merge([
            'organization_id' => $this->organization->id,
            'supplier_catalog_source_id' => $this->source->id,
            'supplier_id' => $this->supplier->id,
            'status' => CatalogItemStatus::New,
            'currency' => 'EUR',
            'raw_hash' => sha1((string) json_encode($overrides)),
        ], $overrides));
    }

    private function leadByMerchandiseSystem(): string {
        PluginSetting::create(['organization_id' => $this->organization->id, 'plugin_id' => 'jtl_wawi', 'enabled' => true, 'settings' => []]);
        NumberFormat::query()->updateOrCreate(
            ['organization_id' => $this->organization->id, 'scope' => NumberScope::Article->value],
            ['source' => 'jtl_wawi'],
        );
        $program = (string) app(NumberAuthority::class)->articleNumbersLockedBy($this->organization);
        $this->assertNotSame('', $program);

        return $program;
    }
}
