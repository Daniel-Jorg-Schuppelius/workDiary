<?php
/*
 * Created on   : Sun Nov 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ExternalInvoiceRecipientLookupTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Finance;

use App\Models\Customer\Customer;
use App\Models\Finance\AccountingVoucher;
use App\Models\Integration\ExternalReference;
use App\Models\Platform\PluginSetting;
use App\Models\Supplier\Supplier;
use App\Plugins\Easybill\EasybillPlugin;
use App\Plugins\Easybill\Services\EasybillExternalInvoiceProvider;
use App\Plugins\Lexoffice\Services\LexofficeExternalInvoiceProvider;
use App\Plugins\OrgaMax\Enums\OrgaMaxConnectionStatus;
use App\Plugins\OrgaMax\Models\OrgaMaxConnection;
use App\Plugins\OrgaMax\OrgaMaxPlugin;
use App\Plugins\OrgaMax\Services\OrgaMaxExternalInvoiceProvider;
use App\Plugins\SevDesk\Services\SevDeskExternalInvoiceProvider;
use App\Plugins\SevDesk\SevDeskPlugin;
use App\Services\Finance\ExternalInvoices\MirroredInvoices;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Psr\Http\Message\RequestInterface;
use Tests\Concerns\WithOrganization;
use Tests\Support\FakePluginHttp;
use Tests\TestCase;

/**
 * Empfängerprüfung ohne Belegspiegel: die Fakturaprogramme mit fortlaufenden
 * Rechnungs-IDs lesen den Empfänger einer Rechnung beim Anbieter nach und
 * lösen ihn über die Kontaktverknüpfung auf. Der Spiegel bleibt unberührt.
 */
final class ExternalInvoiceRecipientLookupTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private Customer $customer;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        $this->customer = Customer::factory()->create(['organization_id' => $this->organization->id]);
    }

    public function test_programs_with_countable_ids_require_a_known_recipient(): void {
        $this->assertTrue(app(EasybillExternalInvoiceProvider::class)->requiresKnownRecipient());
        $this->assertTrue(app(SevDeskExternalInvoiceProvider::class)->requiresKnownRecipient());
        $this->assertTrue(app(OrgaMaxExternalInvoiceProvider::class)->requiresKnownRecipient());
        $this->assertFalse(app(LexofficeExternalInvoiceProvider::class)->requiresKnownRecipient());
    }

    public function test_a_contact_resolves_to_its_customer_only(): void {
        $supplier = Supplier::factory()->create(['organization_id' => $this->organization->id]);
        ExternalReference::link($this->organization->id, SevDeskPlugin::ID, ExternalReference::TYPE_CONTACT, $supplier, '40');
        ExternalReference::link($this->organization->id, SevDeskPlugin::ID, ExternalReference::TYPE_CONTACT, $this->customer, '41');
        ExternalReference::link($this->organization->id, OrgaMaxPlugin::ID, 'customer', $this->customer, '42');

        $this->assertSame((int) $this->customer->id, MirroredInvoices::customerForContact($this->organization->id, SevDeskPlugin::ID, ' 41 '));
        $this->assertNull(MirroredInvoices::customerForContact($this->organization->id, SevDeskPlugin::ID, '40'), 'Lieferant ist kein Empfänger');
        $this->assertNull(MirroredInvoices::customerForContact($this->organization->id, SevDeskPlugin::ID, ''));
        $this->assertNull(MirroredInvoices::customerForContact($this->organization->id, EasybillPlugin::ID, '41'), 'anderes Programm');
        $this->assertNull(MirroredInvoices::customerForContact($this->organization->id, OrgaMaxPlugin::ID, '42'), 'Referenzart nicht genannt');
        $this->assertSame((int) $this->customer->id, MirroredInvoices::customerForContact($this->organization->id, OrgaMaxPlugin::ID, '42', [ExternalReference::TYPE_CONTACT, 'customer']));
    }

    public function test_easybill_reads_the_customer_of_a_document_the_mirror_does_not_know(): void {
        PluginSetting::create(['organization_id' => $this->organization->id, 'plugin_id' => EasybillPlugin::ID, 'enabled' => true, 'settings' => ['api_key' => 'k']]);
        ExternalReference::link($this->organization->id, EasybillPlugin::ID, ExternalReference::TYPE_CONTACT, $this->customer, '31');
        FakePluginHttp::fake([
            'https://api.easybill.de/rest/v1/documents/55' => FakePluginHttp::response(['id' => 55, 'customer_id' => 31, 'type' => 'INVOICE', 'is_draft' => false]),
            'https://api.easybill.de/rest/v1/documents/56' => FakePluginHttp::response(['id' => 56, 'customer_id' => 32, 'type' => 'INVOICE', 'is_draft' => false]),
            'https://api.easybill.de/rest/v1/documents/57' => FakePluginHttp::response(['id' => 57, 'customer_id' => null, 'type' => 'INVOICE', 'is_draft' => true]),
        ]);
        $provider = app(EasybillExternalInvoiceProvider::class);

        $this->assertSame((int) $this->customer->id, $provider->remoteCustomerId($this->organization->id, '55'));
        $this->assertNull($provider->remoteCustomerId($this->organization->id, '56'), 'Kontakt ohne Verknüpfung');
        $this->assertNull($provider->remoteCustomerId($this->organization->id, '57'));
        $this->assertSame(0, AccountingVoucher::query()->withoutGlobalScopes()->count(), 'Der Spiegel bleibt unberührt');
    }

    public function test_sevdesk_reads_the_contact_of_an_invoice_the_mirror_does_not_know(): void {
        PluginSetting::create(['organization_id' => $this->organization->id, 'plugin_id' => SevDeskPlugin::ID, 'enabled' => true, 'settings' => ['api_key' => 'k']]);
        ExternalReference::link($this->organization->id, SevDeskPlugin::ID, ExternalReference::TYPE_CONTACT, $this->customer, '900');
        FakePluginHttp::fake([
            'https://my.sevdesk.de/api/v1/Invoice/77' => FakePluginHttp::response(['objects' => [['id' => '77', 'status' => '200', 'contact' => ['id' => '900', 'objectName' => 'Contact']]]]),
            'https://my.sevdesk.de/api/v1/Invoice/78' => FakePluginHttp::response(['objects' => [['id' => '78', 'status' => '200', 'contact' => ['id' => '901', 'objectName' => 'Contact']]]]),
            'https://my.sevdesk.de/api/v1/Invoice/79' => FakePluginHttp::response(['objects' => [['id' => '79', 'status' => '100']]]),
        ]);
        $provider = app(SevDeskExternalInvoiceProvider::class);

        $this->assertSame((int) $this->customer->id, $provider->remoteCustomerId($this->organization->id, '77'));
        $this->assertNull($provider->remoteCustomerId($this->organization->id, '78'), 'Kontakt ohne Verknüpfung');
        $this->assertNull($provider->remoteCustomerId($this->organization->id, '79'));
        $this->assertSame(0, AccountingVoucher::query()->withoutGlobalScopes()->count(), 'Der Spiegel bleibt unberührt');
    }

    public function test_orgamax_finds_the_customer_through_the_search_for_the_invoice_number(): void {
        $this->orgaMaxConnection();
        ExternalReference::link($this->organization->id, OrgaMaxPlugin::ID, 'customer', $this->customer, '7');
        $fake = FakePluginHttp::fake([
            'https://api.orgamax.de/openapi/invoice/9' => self::orgaMaxInvoice(9, 'R-2026-9'),
            'https://api.orgamax.de/openapi/invoice*' => self::orgaMaxList([
                ['id' => 19, 'number' => 'R-2026-90', 'customerId' => 8],
                ['id' => 9, 'number' => 'R-2026-9', 'customerId' => 7],
            ]),
        ]);

        $this->assertSame((int) $this->customer->id, app(OrgaMaxExternalInvoiceProvider::class)->remoteCustomerId($this->organization->id, '9'));

        $lists = self::listQueries($fake);
        $this->assertCount(1, $lists, 'Die Suche nach der Nummer genügt');
        $this->assertSame('R-2026-9', $lists[0]['search'] ?? null);
        $this->assertSame(0, AccountingVoucher::query()->withoutGlobalScopes()->count(), 'Der Spiegel bleibt unberührt');
    }

    public function test_orgamax_falls_back_to_the_latest_invoices_and_gives_up_after_them(): void {
        $this->orgaMaxConnection();
        config(['plugins.orgamax.page_size' => 2]);
        ExternalReference::link($this->organization->id, OrgaMaxPlugin::ID, ExternalReference::TYPE_CONTACT, $this->customer, '7');
        $recent = static function (RequestInterface $request) {
            parse_str($request->getUri()->getQuery(), $query);

            return match (true) {
                isset($query['search']) => self::orgaMaxList([]),
                ($query['offset'] ?? '0') === '0' => self::orgaMaxList([['id' => 30, 'customerId' => 8], ['id' => 29, 'customerId' => 8]]),
                default => self::orgaMaxList([['id' => 12, 'customerId' => 7]]),
            };
        };
        $fake = FakePluginHttp::fake([
            // Entwurf ohne Nummer: keine Suche, gleich die jüngsten Rechnungen.
            'https://api.orgamax.de/openapi/invoice/12' => self::orgaMaxInvoice(12, null),
            'https://api.orgamax.de/openapi/invoice/13' => self::orgaMaxInvoice(13, 'R-2026-13'),
            'https://api.orgamax.de/openapi/invoice*' => $recent,
        ]);
        $provider = app(OrgaMaxExternalInvoiceProvider::class);

        $this->assertSame((int) $this->customer->id, $provider->remoteCustomerId($this->organization->id, '12'));
        $lists = self::listQueries($fake);
        $this->assertSame([['date', 'true', '0'], ['date', 'true', '2']], array_map(static fn (array $q): array => [$q['orderBy'] ?? null, $q['desc'] ?? null, $q['offset'] ?? null], $lists));

        // Die Liste endet vor dem Seitenbudget, ohne die Rechnung zu nennen: kein Empfänger.
        $this->assertNull($provider->remoteCustomerId($this->organization->id, '13'));
        $this->assertCount(5, self::listQueries($fake), 'Suche und zwei Seiten, dann Schluss');
    }

    private function orgaMaxConnection(): void {
        OrgaMaxConnection::create([
            'organization_id' => $this->organization->id,
            'mode' => OrgaMaxConnection::MODE_PRIVATE,
            'api_key' => 'k',
            'api_secret' => 's',
            'ownership_id' => 'own-1',
            'bearer_token' => 'token',
            'token_expires_at' => Carbon::now()->addHour(),
            'status' => OrgaMaxConnectionStatus::Active,
            // Ohne Faktura und Zahlungen liest der Abruf des Spiegels keine Rechnungen; die Prüfung gelingt trotzdem.
            'capabilities' => [],
        ]);
    }

    private static function orgaMaxInvoice(int $id, ?string $number): \GuzzleHttp\Psr7\Response {
        return FakePluginHttp::response(['meta' => [], 'data' => ['id' => $id, 'number' => $number, 'date' => '2026-10-31', 'state' => $number === null ? 'draft' : 'locked', 'positions' => []]]);
    }

    /** @param  list<array<string, mixed>>  $rows */
    private static function orgaMaxList(array $rows): \GuzzleHttp\Psr7\Response {
        return FakePluginHttp::response(['meta' => ['count' => count($rows), 'totalCount' => count($rows)], 'data' => $rows]);
    }

    /** @return list<array<string, mixed>> Query-Parameter der Listenabrufe in Reihenfolge */
    private static function listQueries(FakePluginHttp $fake): array {
        $queries = [];
        foreach ($fake->recorded() as $entry) {
            $uri = $entry['request']->getUri();
            if (str_ends_with(rtrim($uri->getPath(), '/'), '/openapi/invoice')) {
                parse_str($uri->getQuery(), $query);
                $queries[] = $query;
            }
        }

        return $queries;
    }
}
