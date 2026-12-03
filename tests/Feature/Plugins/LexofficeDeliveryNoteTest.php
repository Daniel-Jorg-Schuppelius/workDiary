<?php
/*
 * Created on   : Fri Jun 26 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : LexofficeDeliveryNoteTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace Tests\Feature\Plugins;

use App\Enums\Manufacturing\DeliveryFacturationStatus;
use App\Models\Article\{Article, ArticleVariant};
use App\Models\Customer\Customer;
use App\Models\Integration\ExternalReference;
use App\Models\Inventory\{StockDelivery, Warehouse};
use App\Plugins\Lexoffice\LexofficePlugin;
use App\Plugins\Lexoffice\Services\LexofficeDeliveryNoteService;
use App\Support\Tz;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Psr\Http\Message\RequestInterface;
use RuntimeException;
use Tests\Concerns\{WithOrganization, WithPluginSecrets};
use Tests\Support\FakePluginHttp;
use Tests\TestCase;

/**
 * Lexoffice-Lieferschein (Feature 045/047): Push einer Auslieferung als
 * Lexoffice-Lieferschein und Pull des verknüpften Belegs — HTTP über FakePluginHttp.
 */
final class LexofficeDeliveryNoteTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;
    use WithPluginSecrets;

    private Customer $customer;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        $this->pluginSecret('lexoffice', ['base_url' => 'https://api.lexware.io/v1', 'api_key' => 'test-key']);

        $this->customer = Customer::factory()->create([
            'organization_id' => $this->organization->id,
            'email' => 'kunde@example.com',
        ]);
    }

    private function makeDelivery(): StockDelivery {
        $article = Article::factory()->create(['organization_id' => $this->organization->id, 'base_unit' => 'Stk']);
        $variant = ArticleVariant::factory()->create([
            'organization_id' => $this->organization->id, 'article_id' => $article->id,
            'is_default' => true, 'option_signature' => 'default',
        ]);
        $warehouse = Warehouse::factory()->create(['organization_id' => $this->organization->id]);

        return StockDelivery::query()->create([
            'organization_id' => $this->organization->id,
            'article_variant_id' => $variant->id,
            'warehouse_id' => $warehouse->id,
            'customer_id' => $this->customer->id,
            'quantity' => '3.0000',
            'unit' => 'Stk',
            'sku_snapshot' => 'SKU-9',
            'name_snapshot' => 'Bürostuhl',
            'unit_price_snapshot' => '120.0000',
            'currency' => 'EUR',
            'stock_status' => 'delivered',
            'facturation_status' => DeliveryFacturationStatus::Pending->value,
            'facturation_target' => 'lexoffice',
            'delivered_at' => Carbon::parse('2026-06-26 10:00:00'),
        ]);
    }

    private function seedContactReference(): void {
        ExternalReference::create([
            'organization_id' => $this->organization->id,
            'plugin_id' => LexofficePlugin::ID,
            'external_type' => LexofficePlugin::EXT_TYPE_CONTACT,
            'referenceable_type' => $this->customer->getMorphClass(),
            'referenceable_id' => $this->customer->getKey(),
            'external_id' => '5f1c2e3d-4b5a-4c6d-8e7f-90a1b2c3d4e5',
            'synced_at' => now(),
        ]);
    }

    public function test_push_creates_lexoffice_delivery_note(): void {
        $this->seedContactReference();
        $delivery = $this->makeDelivery();

        $fake = FakePluginHttp::fake([
            'https://api.lexware.io/v1/delivery-notes*' => FakePluginHttp::response(['id' => 'lex-dn-1'], 201),
        ]);

        $reference = app(LexofficeDeliveryNoteService::class)->push($delivery);

        $this->assertSame(LexofficeDeliveryNoteService::EXT_TYPE_DELIVERY_NOTE, $reference->external_type);
        $this->assertSame('lex-dn-1', $reference->external_id);
        $this->assertSame($delivery->getMorphClass(), $reference->referenceable_type);

        $fresh = $delivery->fresh();
        $this->assertSame(DeliveryFacturationStatus::HandedOver, $fresh->facturation_status);
        $this->assertSame('lex-dn-1', $fresh->external_id);

        $fake->assertSent(function (RequestInterface $request): bool {
            if (! str_contains((string) $request->getUri(), '/delivery-notes')) {
                return false;
            }
            $body = json_decode((string) $request->getBody(), true);

            // json_decode liefert für ganzzahlige Floats int → für den Vergleich casten.
            return data_get($body, 'address.contactId') === '5f1c2e3d-4b5a-4c6d-8e7f-90a1b2c3d4e5'
                && (float) data_get($body, 'lineItems.0.quantity') === 3.0
                && str_contains((string) data_get($body, 'lineItems.0.name'), 'Bürostuhl');
        });

        // DeliveryNotesEndpoint::create(): POST /delivery-notes ohne Query; das Lieferdatum steht in
        // `shippingConditions` (ein `deliveryConditions` kennt Lexware nicht).
        $fake->assertSentCount(1);
        $request = $fake->recorded()[0]['request'];
        $this->assertSame(['POST', 'https://api.lexware.io/v1/delivery-notes'], [$request->getMethod(), (string) $request->getUri()]);
        $body = json_decode((string) $request->getBody(), true);
        $this->assertEquals($reference->payload['_request'], $body);
        $this->assertArrayNotHasKey('deliveryConditions', $body);
        $this->assertEquals(
            ['shippingType' => 'delivery', 'shippingDate' => Carbon::parse('2026-06-26 10:00:00')->setTimezone(Tz::current())->format('Y-m-d\TH:i:s.vP')],
            $body['shippingConditions'],
        );
    }

    public function test_push_resolves_contact_via_email_search(): void {
        $delivery = $this->makeDelivery();

        $fake = FakePluginHttp::fake([
            'https://api.lexware.io/v1/contacts*' => FakePluginHttp::response(['content' => [['id' => 'lex-contact-2']]], 200),
            'https://api.lexware.io/v1/delivery-notes*' => FakePluginHttp::response(['id' => 'lex-dn-2'], 201),
        ]);

        $reference = app(LexofficeDeliveryNoteService::class)->push($delivery);

        $this->assertSame('lex-dn-2', $reference->external_id);
        // ContactsEndpoint::search() mit derselben Query wie vorher roh; der Treffer geht in den Beleg.
        $this->assertSame([
            'GET https://api.lexware.io/v1/contacts?email=kunde%40example.com&page=0&size=1',
            'POST https://api.lexware.io/v1/delivery-notes',
        ], array_map(static fn (array $entry): string => $entry['request']->getMethod() . ' ' . $entry['request']->getUri(), $fake->recorded()));
        $this->assertSame('lex-contact-2', json_decode((string) $fake->recorded()[1]['request']->getBody(), true)['address']['contactId']);
        // Kontakt-Referenz wurde aus der Suche angelegt.
        $this->assertDatabaseHas('external_references', [
            'plugin_id' => LexofficePlugin::ID,
            'external_type' => LexofficePlugin::EXT_TYPE_CONTACT,
            'external_id' => 'lex-contact-2',
        ]);
    }

    public function test_push_failure_marks_delivery_failed(): void {
        $this->seedContactReference();
        $delivery = $this->makeDelivery();

        FakePluginHttp::fake([
            'https://api.lexware.io/v1/delivery-notes*' => FakePluginHttp::response(['message' => 'bad'], 400),
        ]);

        try {
            app(LexofficeDeliveryNoteService::class)->push($delivery);
            $this->fail('Expected RuntimeException.');
        } catch (RuntimeException $e) {
            $this->assertSame('Lexoffice delivery note failed: HTTP 400 {"message":"bad"}', $e->getMessage());
        }

        $this->assertSame(DeliveryFacturationStatus::Failed, $delivery->fresh()->facturation_status);
    }

    public function test_pull_reads_linked_delivery_note(): void {
        $delivery = $this->makeDelivery();
        ExternalReference::create([
            'organization_id' => $this->organization->id,
            'plugin_id' => LexofficePlugin::ID,
            'external_type' => LexofficeDeliveryNoteService::EXT_TYPE_DELIVERY_NOTE,
            'referenceable_type' => $delivery->getMorphClass(),
            'referenceable_id' => $delivery->getKey(),
            'external_id' => 'lex-dn-9',
            'synced_at' => now(),
        ]);

        $fake = FakePluginHttp::fake([
            'https://api.lexware.io/v1/delivery-notes/lex-dn-9' => FakePluginHttp::response(['id' => 'lex-dn-9', 'voucherStatus' => 'open', 'voucherNumber' => 'LS0009'], 200),
        ]);

        $result = app(LexofficeDeliveryNoteService::class)->pull($delivery);

        $this->assertSame('lex-dn-9', $result['id']);
        $this->assertSame('open', $result['voucherStatus']);
        $this->assertSame('LS0009', $result['voucherNumber']);
        // DeliveryNotesEndpoint::get().
        $this->assertSame(['GET https://api.lexware.io/v1/delivery-notes/lex-dn-9'], array_map(
            static fn (array $entry): string => $entry['request']->getMethod() . ' ' . $entry['request']->getUri(),
            $fake->recorded(),
        ));
    }

    public function test_pull_reports_the_http_status(): void {
        $delivery = $this->makeDelivery();
        ExternalReference::create([
            'organization_id' => $this->organization->id,
            'plugin_id' => LexofficePlugin::ID,
            'external_type' => LexofficeDeliveryNoteService::EXT_TYPE_DELIVERY_NOTE,
            'referenceable_type' => $delivery->getMorphClass(),
            'referenceable_id' => $delivery->getKey(),
            'external_id' => 'lex-dn-404',
            'synced_at' => now(),
        ]);
        FakePluginHttp::fake(['https://api.lexware.io/v1/delivery-notes/lex-dn-404' => FakePluginHttp::response(['message' => 'not found'], 404)]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Lexoffice delivery note fetch failed: HTTP 404');
        app(LexofficeDeliveryNoteService::class)->pull($delivery);
    }
}
