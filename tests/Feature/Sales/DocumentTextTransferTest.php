<?php
/*
 * Created on   : Mon Dec 14 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : DocumentTextTransferTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Sales;

use App\Enums\Invoicing\{InvoiceStatus, TextBlockDocument, TextBlockSlot};
use App\Enums\Numbering\NumberScope;
use App\Models\Customer\Customer;
use App\Models\Integration\ExternalReference;
use App\Models\Invoicing\{Invoice, TextBlock};
use App\Models\Platform\{Organization, PluginSetting, User};
use App\Models\Sales\Quote;
use App\Plugins\Easybill\EasybillPlugin;
use App\Plugins\Lexoffice\LexofficePlugin;
use App\Plugins\SevDesk\SevDeskPlugin;
use App\Services\Invoicing\QuoteService;
use App\Services\Numbering\NumberSequenceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Psr\Http\Message\RequestInterface;
use Tests\Support\FakePluginHttp;
use Tests\TestCase;

/** Feature 186 (MVP-2012): Belegtexte gehen mit ins Buchhaltungsprogramm, das die Nummer vergibt. */
final class DocumentTextTransferTest extends TestCase {
    use RefreshDatabase;

    private const string LEXOFFICE_CONTACT = 'e5b7a6c4-1f2d-4c3b-9a8e-7d6c5b4a3f21';

    private Organization $org;

    private Customer $customer;

    private User $user;

    protected function setUp(): void {
        parent::setUp();
        $this->org = Organization::factory()->create(['locale' => 'de']);
        app()->instance('currentOrganization', $this->org);
        $this->user = User::factory()->buchhaltung()->create(['organization_id' => $this->org->id]);
        $this->customer = Customer::factory()->create(['organization_id' => $this->org->id, 'name' => 'Beispiel Werft', 'payment_terms_days' => 21]);
        foreach ([
            [TextBlockSlot::Intro, 'Angebot {{document_number}} für {{customer_name}}:'],
            [TextBlockSlot::Terms, 'Zahlbar in {{payment_terms_days}} Tagen.'],
            [TextBlockSlot::Closing, 'Mit freundlichen Grüßen'],
        ] as [$slot, $text]) {
            TextBlock::factory()->forSlot($slot, TextBlockDocument::Quote, ['de' => $text])->create(['organization_id' => $this->org->id, 'is_default' => true]);
        }
    }

    private function approvedQuote(string $pluginId): Quote {
        PluginSetting::create(['organization_id' => $this->org->id, 'plugin_id' => $pluginId, 'enabled' => true, 'settings' => ['api_key' => 'k']]);
        ExternalReference::create([
            'organization_id' => $this->org->id, 'plugin_id' => $pluginId, 'external_type' => ExternalReference::TYPE_CONTACT,
            'referenceable_type' => $this->customer->getMorphClass(), 'referenceable_id' => $this->customer->id,
            'external_id' => $pluginId === LexofficePlugin::ID ? self::LEXOFFICE_CONTACT : '501',
        ]);
        app(NumberSequenceService::class)->setFormat($this->org, NumberScope::Quote, ['source' => $pluginId]);
        $service = app(QuoteService::class);

        return $service->approve($service->create(['customer_id' => $this->customer->id, 'valid_until' => now()->addWeeks(2)->toDateString()], [
            ['description' => 'Grundpaket', 'quantity' => 1, 'unit_price' => 500, 'tax_rate' => '19.00'],
        ], $this->user), $this->user);
    }

    public function test_lexoffice_gets_introduction_and_remark_and_the_snapshot_the_number(): void {
        $quote = $this->approvedQuote(LexofficePlugin::ID);
        $fake = FakePluginHttp::fake([
            'https://api.lexware.io/v1/quotations?finalize=true' => static fn () => FakePluginHttp::response(['id' => 'lex-q-9'], 201),
            'https://api.lexware.io/v1/quotations/lex-q-9' => static fn () => FakePluginHttp::response(['id' => 'lex-q-9', 'voucherNumber' => 'AG0007']),
        ]);

        ['quote' => $sent] = app(QuoteService::class)->send($quote, $this->user);

        $body = json_decode((string) $fake->recorded()[0]['request']->getBody(), true);
        $this->assertSame('Angebot für Beispiel Werft:', $body['introduction'], 'Die Entwurfsnummer geht nicht mit hinaus.');
        $this->assertSame("Zahlbar in 21 Tagen.\n\nMit freundlichen Grüßen", $body['remark']);
        $this->assertSame('Angebot AG0007 für Beispiel Werft:', $sent->documentText(TextBlockSlot::Intro));
    }

    public function test_easybill_gets_prefix_and_text(): void {
        $quote = $this->approvedQuote(EasybillPlugin::ID);
        $fake = FakePluginHttp::fake([
            'https://api.easybill.de/rest/v1/customers/501' => static fn () => FakePluginHttp::response(['id' => 501, 'number' => '20001']),
            'https://api.easybill.de/rest/v1/documents/7001/done' => static fn () => FakePluginHttp::response(['id' => 7001, 'number' => 'AN-2030-14', 'is_draft' => false]),
            'https://api.easybill.de/rest/v1/documents' => static fn () => FakePluginHttp::response(['id' => 7001, 'is_draft' => true], 201),
        ]);

        app(QuoteService::class)->send($quote, $this->user);

        $fake->assertSent(static function (RequestInterface $request): bool {
            $body = json_decode((string) $request->getBody(), true);

            return ($body['text_prefix'] ?? null) === 'Angebot für Beispiel Werft:' && ($body['text'] ?? null) === "Zahlbar in 21 Tagen.\n\nMit freundlichen Grüßen";
        });
    }

    public function test_sevdesk_gets_head_and_foot_text(): void {
        foreach ([[TextBlockSlot::Intro, 'Rechnung {{document_number}} für {{customer_name}}:'], [TextBlockSlot::Closing, 'Vielen Dank']] as [$slot, $text]) {
            TextBlock::factory()->forSlot($slot, TextBlockDocument::Invoice, ['de' => $text])->create(['organization_id' => $this->org->id, 'is_default' => true]);
        }
        PluginSetting::create(['organization_id' => $this->org->id, 'plugin_id' => SevDeskPlugin::ID, 'enabled' => true, 'settings' => ['api_key' => 'k']]);
        app(NumberSequenceService::class)->setFormat($this->org, NumberScope::Invoice, ['source' => SevDeskPlugin::ID]);
        $invoice = Invoice::create([
            'organization_id' => $this->org->id, 'customer_id' => $this->customer->id, 'number' => app(NumberSequenceService::class)->next($this->org, NumberScope::Invoice),
            'status' => InvoiceStatus::Draft, 'currency' => 'EUR', 'tax_rate' => '19.00', 'notes' => 'Bitte Auftrag angeben.', 'created_by' => $this->user->id,
        ]);
        $invoice->items()->create(['description' => 'Pumpe', 'quantity' => '1.00', 'unit' => 'Stk', 'unit_price' => '500.00', 'position' => 1]);
        $reply = static fn (array $body, int $status = 200): \Closure => static fn () => FakePluginHttp::response($body, $status);
        $fake = FakePluginHttp::fake([
            'https://my.sevdesk.de/api/v1/Tools/bookkeepingSystemVersion*' => $reply(['objects' => ['version' => '2.0']]),
            'https://my.sevdesk.de/api/v1/SevUser*' => $reply(['objects' => [['id' => 7]]]),
            'https://my.sevdesk.de/api/v1/Contact?*' => $reply(['objects' => []]),
            'https://my.sevdesk.de/api/v1/Contact' => $reply(['objects' => ['id' => 501, 'customerNumber' => 'K-1001']], 201),
            'https://my.sevdesk.de/api/v1/SevSequence/Factory/getByType*' => $reply(['objects' => ['nextSequence' => '1001', 'format' => 'RE-[%nr]']]),
            'https://my.sevdesk.de/api/v1/Invoice/Factory/saveInvoice' => $reply(['objects' => ['invoice' => ['id' => 9001, 'status' => '100']]], 201),
            'https://my.sevdesk.de/api/v1/Invoice/9001/sendBy' => $reply(['objects' => ['id' => 9001, 'status' => '200']]),
            'https://my.sevdesk.de/api/v1/Invoice/9001' => $reply(['objects' => [['id' => 9001, 'invoiceNumber' => 'RE-1001', 'status' => '100']]]),
        ]);

        $this->actingAs($this->user)->post(route('invoices.issue', $invoice->refresh()))->assertSessionHasNoErrors();

        $fake->assertSent(static function (RequestInterface $request): bool {
            $sent = json_decode((string) $request->getBody(), true)['invoice'] ?? [];

            return ($sent['headText'] ?? null) === 'Rechnung für Beispiel Werft:' && ($sent['footText'] ?? null) === "Bitte Auftrag angeben.\n\nVielen Dank";
        });
        $this->assertSame('Rechnung RE-1001 für Beispiel Werft:', $invoice->refresh()->documentText(TextBlockSlot::Intro));
    }
}
