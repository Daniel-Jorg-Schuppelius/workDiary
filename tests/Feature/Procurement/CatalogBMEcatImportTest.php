<?php
/*
 * Created on   : Sat Jun 27 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : CatalogBMEcatImportTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace Tests\Feature\Procurement;

use App\Enums\Procurement\CatalogItemStatus;
use App\Models\Article\Article;
use App\Models\Platform\User;
use App\Models\Supplier\{Supplier, SupplierCatalogItem, SupplierCatalogSource};
use App\Services\Procurement\BMEcatImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use RuntimeException;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Feature 050 (strukturierte Katalogformate): BMEcat-Import (XML 1.2 und 2005)
 * über die geteilte Upsert-Pipeline.
 */
final class CatalogBMEcatImportTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $admin;
    private Supplier $supplier;
    private SupplierCatalogSource $source;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->organization->id);
        $this->admin = User::factory()->admin()->create(['organization_id' => $this->organization->id]);
        $this->supplier = Supplier::factory()->create(['organization_id' => $this->organization->id]);
        $this->source = SupplierCatalogSource::query()->create([
            'organization_id' => $this->organization->id, 'supplier_id' => $this->supplier->id,
            'name' => 'BMEcat', 'format' => 'bmecat', 'delimiter' => ';',
            'decimal_separator' => '.', 'encoding' => 'UTF-8', 'has_header' => true,
        ]);
    }

    private function bmecat12(): string {
        return <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<BMECAT version="1.2">
  <T_NEW_CATALOG>
    <ARTICLE>
      <SUPPLIER_AID>BM-1</SUPPLIER_AID>
      <ARTICLE_DETAILS>
        <DESCRIPTION_SHORT>Kabel NYM-J 3x1,5</DESCRIPTION_SHORT>
        <EAN>4011111111111</EAN>
        <MANUFACTURER_AID>MFR-9</MANUFACTURER_AID>
      </ARTICLE_DETAILS>
      <ARTICLE_PRICE_DETAILS>
        <ARTICLE_PRICE price_type="net_list">
          <PRICE_AMOUNT>1.25</PRICE_AMOUNT>
          <PRICE_CURRENCY>EUR</PRICE_CURRENCY>
        </ARTICLE_PRICE>
      </ARTICLE_PRICE_DETAILS>
    </ARTICLE>
    <ARTICLE>
      <SUPPLIER_AID>BM-2</SUPPLIER_AID>
      <ARTICLE_DETAILS><DESCRIPTION_SHORT>Schalter</DESCRIPTION_SHORT></ARTICLE_DETAILS>
      <ARTICLE_PRICE_DETAILS><ARTICLE_PRICE><PRICE_AMOUNT>3.40</PRICE_AMOUNT></ARTICLE_PRICE></ARTICLE_PRICE_DETAILS>
    </ARTICLE>
  </T_NEW_CATALOG>
</BMECAT>
XML;
    }

    public function test_bmecat_import_creates_items(): void {
        $summary = app(BMEcatImportService::class)->import($this->source, $this->bmecat12());

        $this->assertSame(2, $summary['created']);
        $item = SupplierCatalogItem::query()->where('external_no', 'BM-1')->firstOrFail();
        $this->assertSame('1.2500', $item->purchase_price?->getAmount());
        $this->assertSame('4011111111111', $item->gtin);
        $this->assertSame('MFR-9', $item->manufacturer_no);
        $this->assertStringContainsString('Kabel', (string) $item->name);
    }

    public function test_bmecat_2005_product_elements(): void {
        $xml = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<BMECAT version="2005">
  <T_NEW_CATALOG>
    <PRODUCT>
      <SUPPLIER_PID>P-1</SUPPLIER_PID>
      <PRODUCT_DETAILS><DESCRIPTION_SHORT>Rohr</DESCRIPTION_SHORT></PRODUCT_DETAILS>
      <PRODUCT_PRICE_DETAILS><PRODUCT_PRICE><PRICE_AMOUNT>9.90</PRICE_AMOUNT></PRODUCT_PRICE></PRODUCT_PRICE_DETAILS>
    </PRODUCT>
  </T_NEW_CATALOG>
</BMECAT>
XML;
        $summary = app(BMEcatImportService::class)->import($this->source, $xml);

        $this->assertSame(1, $summary['created']);
        $this->assertSame('9.9000', SupplierCatalogItem::query()->where('external_no', 'P-1')->firstOrFail()->purchase_price?->getAmount());
    }

    public function test_invalid_xml_throws(): void {
        $this->expectException(RuntimeException::class);
        app(BMEcatImportService::class)->import($this->source, 'kein xml <<<');
    }

    public function test_bmecat_extracts_classification_and_media(): void {
        $xml = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<BMECAT version="1.2">
  <T_NEW_CATALOG>
    <ARTICLE>
      <SUPPLIER_AID>CM-1</SUPPLIER_AID>
      <ARTICLE_DETAILS><DESCRIPTION_SHORT>Sensor</DESCRIPTION_SHORT></ARTICLE_DETAILS>
      <ARTICLE_FEATURES>
        <REFERENCE_FEATURE_SYSTEM_NAME>ECLASS-9.0</REFERENCE_FEATURE_SYSTEM_NAME>
        <REFERENCE_FEATURE_GROUP_ID>27-27-90-01</REFERENCE_FEATURE_GROUP_ID>
      </ARTICLE_FEATURES>
      <MIME_INFO>
        <MIME><MIME_TYPE>image/jpeg</MIME_TYPE><MIME_SOURCE>https://x/img.jpg</MIME_SOURCE><MIME_PURPOSE>normal</MIME_PURPOSE></MIME>
        <MIME><MIME_TYPE>application/pdf</MIME_TYPE><MIME_SOURCE>https://x/ds.pdf</MIME_SOURCE><MIME_PURPOSE>data_sheet</MIME_PURPOSE></MIME>
      </MIME_INFO>
      <ARTICLE_PRICE_DETAILS><ARTICLE_PRICE><PRICE_AMOUNT>5.00</PRICE_AMOUNT></ARTICLE_PRICE></ARTICLE_PRICE_DETAILS>
    </ARTICLE>
  </T_NEW_CATALOG>
</BMECAT>
XML;
        app(BMEcatImportService::class)->import($this->source, $xml);

        $item = SupplierCatalogItem::query()->where('external_no', 'CM-1')->firstOrFail();
        $this->assertSame('ECLASS-9.0', $item->classification_system);
        $this->assertSame('27-27-90-01', $item->classification_code);
        $this->assertSame('https://x/img.jpg', $item->image_url);
        $this->assertSame('https://x/ds.pdf', $item->datasheet_url);
    }

    private function bmecatWithTiers(string $tier10 = '1.80'): string {
        return <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<BMECAT version="1.2">
  <T_NEW_CATALOG>
    <ARTICLE>
      <SUPPLIER_AID>TR-1</SUPPLIER_AID>
      <ARTICLE_DETAILS><DESCRIPTION_SHORT>Kabel</DESCRIPTION_SHORT></ARTICLE_DETAILS>
      <ARTICLE_PRICE_DETAILS>
        <ARTICLE_PRICE><PRICE_AMOUNT>2.00</PRICE_AMOUNT><LOWER_BOUND>1</LOWER_BOUND></ARTICLE_PRICE>
        <ARTICLE_PRICE><PRICE_AMOUNT>{$tier10}</PRICE_AMOUNT><LOWER_BOUND>10</LOWER_BOUND></ARTICLE_PRICE>
        <ARTICLE_PRICE><PRICE_AMOUNT>1.50</PRICE_AMOUNT><LOWER_BOUND>100</LOWER_BOUND></ARTICLE_PRICE>
      </ARTICLE_PRICE_DETAILS>
    </ARTICLE>
  </T_NEW_CATALOG>
</BMECAT>
XML;
    }

    public function test_bmecat_extracts_price_tiers(): void {
        app(BMEcatImportService::class)->import($this->source, $this->bmecatWithTiers());

        $item = SupplierCatalogItem::query()->where('external_no', 'TR-1')->firstOrFail();
        $this->assertSame('2.0000', $item->purchase_price?->getAmount());       // Basispreis (Bound 1)
        $this->assertSame(2, $item->priceTiers()->count());       // Bounds 10 + 100
        $this->assertSame('1.8000', $item->priceTiers()->where('min_qty', '10.0000')->firstOrFail()->unit_price?->getAmount());
    }

    public function test_bmecat_tier_change_resyncs_without_duplicates(): void {
        $svc = app(BMEcatImportService::class);
        $svc->import($this->source, $this->bmecatWithTiers('1.80'));
        $svc->import($this->source, $this->bmecatWithTiers('1.70')); // Staffel 10 geändert

        $item = SupplierCatalogItem::query()->where('external_no', 'TR-1')->firstOrFail();
        $this->assertSame(2, $item->priceTiers()->count()); // keine Duplikate
        $this->assertSame('1.7000', $item->priceTiers()->where('min_qty', '10.0000')->firstOrFail()->unit_price?->getAmount());
    }

    /** @param array<string, string> $articles Artikelnummer => Inhalt des ARTICLE-Elements */
    private function catalog(array $articles, string $transaction = 'T_NEW_CATALOG', string $mode = 'new'): string {
        $xml = '';
        foreach ($articles as $number => $body) {
            $xml .= '<ARTICLE mode="' . $mode . '"><SUPPLIER_AID>' . $number . '</SUPPLIER_AID>' . $body . '</ARTICLE>';
        }

        return '<?xml version="1.0" encoding="UTF-8"?><BMECAT version="1.2"><' . $transaction . '>' . $xml . '</' . $transaction . '></BMECAT>';
    }

    private function details(string $name): string {
        return '<ARTICLE_DETAILS><DESCRIPTION_SHORT>' . $name . '</DESCRIPTION_SHORT></ARTICLE_DETAILS>';
    }

    private function price(string $amount, string $type = 'net_list', string $extra = ''): string {
        return '<ARTICLE_PRICE price_type="' . $type . '"><PRICE_AMOUNT>' . $amount . '</PRICE_AMOUNT>' . $extra . '</ARTICLE_PRICE>';
    }

    private function item(string $number): SupplierCatalogItem {
        return SupplierCatalogItem::query()->where('external_no', $number)->firstOrFail();
    }

    /** Preis je 100 Stück: am Artikel steht der Preis je Bestelleinheit, auch in der Staffel. */
    public function test_a_price_per_quantity_becomes_a_price_per_order_unit(): void {
        $quantity = '<ARTICLE_ORDER_DETAILS><ORDER_UNIT>C62</ORDER_UNIT><PRICE_QUANTITY>100</PRICE_QUANTITY></ARTICLE_ORDER_DETAILS>';
        app(BMEcatImportService::class)->import($this->source, $this->catalog([
            'Q-1' => $this->details('Schraube') . $quantity . '<ARTICLE_PRICE_DETAILS>'
                . $this->price('45.00') . $this->price('40.00', extra: '<LOWER_BOUND>1000</LOWER_BOUND>') . '</ARTICLE_PRICE_DETAILS>',
            'Q-2' => $this->details('Dübel') . '<ARTICLE_PRICE_DETAILS>' . $this->price('10.00', extra: '<PRICE_FACTOR>0.8</PRICE_FACTOR>') . '</ARTICLE_PRICE_DETAILS>',
        ]));

        $this->assertSame('0.4500', $this->item('Q-1')->purchase_price?->getAmount());
        $this->assertSame(100, $this->item('Q-1')->price_unit_amount);
        $this->assertSame('0.4000', $this->item('Q-1')->priceTiers()->firstOrFail()->unit_price?->getAmount());
        $this->assertSame('8.0000', $this->item('Q-2')->purchase_price?->getAmount());
    }

    /** Kundenpreis vor Listenpreis; Bruttolistenpreis und Preisempfehlung sind nie der Einkaufspreis. */
    public function test_the_purchase_price_follows_the_price_type(): void {
        app(BMEcatImportService::class)->import($this->source, $this->catalog([
            'T-1' => $this->details('A') . '<ARTICLE_PRICE_DETAILS>' . $this->price('119.00', 'gros_list') . $this->price('100.00')
                . $this->price('80.00', 'net_customer') . $this->price('95.00', 'net_list', '<LOWER_BOUND>10</LOWER_BOUND>')
                . $this->price('75.00', 'net_customer', '<LOWER_BOUND>10</LOWER_BOUND>') . '</ARTICLE_PRICE_DETAILS>',
            'T-2' => $this->details('B') . '<ARTICLE_PRICE_DETAILS>' . $this->price('119.00', 'gros_list') . '</ARTICLE_PRICE_DETAILS>',
        ]));

        $this->assertSame('80.0000', $this->item('T-1')->purchase_price?->getAmount());
        $this->assertSame(['75.0000'], $this->item('T-1')->priceTiers()->get()->map(fn ($tier): ?string => $tier->unit_price?->getAmount())->all());
        $this->assertNull($this->item('T-2')->purchase_price);
    }

    /** Ohne lesbare Bezugsmenge bleibt der Preis unbekannt statt um den Faktor 100 falsch. */
    public function test_a_price_with_an_unknown_reference_quantity_is_not_guessed(): void {
        app(BMEcatImportService::class)->import($this->source, $this->catalog([
            'U-1' => $this->details('Kabel') . '<ARTICLE_ORDER_DETAILS><PRICE_QUANTITY>pro Ring</PRICE_QUANTITY></ARTICLE_ORDER_DETAILS>'
                . '<ARTICLE_PRICE_DETAILS>' . $this->price('45.00') . '</ARTICLE_PRICE_DETAILS>',
        ]));

        $this->assertNull($this->item('U-1')->purchase_price);
        $this->assertSame(0, $this->item('U-1')->price_unit_amount);
    }

    /** Eine Preisdatei nennt die Bezugsmenge nicht: es gilt die gespeicherte, und der übrige Bestand bleibt. */
    public function test_a_price_update_keeps_the_catalog_and_uses_the_stored_quantity(): void {
        $service = app(BMEcatImportService::class);
        $quantity = '<ARTICLE_ORDER_DETAILS><PRICE_QUANTITY>100</PRICE_QUANTITY></ARTICLE_ORDER_DETAILS>';
        $service->import($this->source, $this->catalog([
            'P-1' => $this->details('Schraube') . $quantity . '<ARTICLE_PRICE_DETAILS>' . $this->price('45.00') . '</ARTICLE_PRICE_DETAILS>',
            'P-2' => $this->details('Mutter') . '<ARTICLE_PRICE_DETAILS>' . $this->price('3.00') . '</ARTICLE_PRICE_DETAILS>',
        ]));

        $summary = $service->import($this->source, $this->catalog([
            'P-1' => '<ARTICLE_PRICE_DETAILS>' . $this->price('50.00') . '</ARTICLE_PRICE_DETAILS>',
            'P-9' => '<ARTICLE_PRICE_DETAILS>' . $this->price('1.00') . '</ARTICLE_PRICE_DETAILS>',
        ], 'T_UPDATE_PRICES', 'update'));

        $this->assertSame(['rows' => 1, 'created' => 0, 'updated' => 1, 'unchanged' => 0, 'price_changed' => 1, 'discontinued' => 0], $summary);
        $this->assertSame('0.5000', $this->item('P-1')->purchase_price?->getAmount());
        $this->assertSame('Schraube', $this->item('P-1')->name);
        $this->assertNotSame(CatalogItemStatus::Discontinued, $this->item('P-2')->status);
        $this->assertSame(0, SupplierCatalogItem::query()->where('external_no', 'P-9')->count());
    }

    /** Eine Änderungsdatei meldet nur Geändertes; ausgelistete Artikel fallen weg, verknüpfte werden zum Konflikt. */
    public function test_a_product_update_applies_deletions_and_leaves_the_rest(): void {
        $service = app(BMEcatImportService::class);
        $price = '<ARTICLE_PRICE_DETAILS>' . $this->price('2.00') . $this->price('1.80', extra: '<LOWER_BOUND>10</LOWER_BOUND>') . '</ARTICLE_PRICE_DETAILS>';
        $service->import($this->source, $this->catalog(array_fill_keys(['D-1', 'D-2', 'D-3', 'D-4'], $this->details('Artikel') . $price)));
        $this->item('D-2')->forceFill(['article_id' => Article::factory()->create(['organization_id' => $this->organization->id])->id])->save();

        $deleted = $service->import($this->source, $this->catalog(['D-1' => $this->details('Artikel'), 'D-2' => $this->details('Artikel')], 'T_UPDATE_PRODUCTS', 'delete'));
        // Nur die Staffel ist neu — auch das ist eine Änderung.
        $changed = $service->import($this->source, $this->catalog(['D-3' => str_replace('1.80', '1.70', $this->details('Artikel') . $price)], 'T_UPDATE_PRODUCTS', 'update'));

        $this->assertSame(1, $deleted['discontinued']);
        $this->assertSame(CatalogItemStatus::Discontinued, $this->item('D-1')->status);
        $this->assertSame(CatalogItemStatus::Conflict, $this->item('D-2')->status);
        $this->assertSame(1, $changed['updated']);
        $this->assertSame('1.7000', $this->item('D-3')->priceTiers()->firstOrFail()->unit_price?->getAmount());
        $this->assertSame(CatalogItemStatus::New, $this->item('D-4')->status);
    }

    public function test_bmecat_upload_route(): void {
        $file = UploadedFile::fake()->createWithContent('catalog.xml', $this->bmecat12());

        $this->actingAs($this->admin)
            ->post(route('supplier-catalogs.import', $this->source), ['catalog_csv' => $file])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(2, SupplierCatalogItem::query()->where('supplier_catalog_source_id', $this->source->id)->count());
    }
}
