<?php
/*
 * Created on   : Tue Oct 13 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : OrgaMaxDocumentIssuerTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace Tests\Feature\Plugins\OrgaMax;

use App\Enums\Billing\DocumentRelationKind;
use App\Enums\Invoicing\{InvoiceStatus, TextBlockDocument, TextBlockSlot};
use App\Enums\Numbering\NumberScope;
use App\Models\Customer\Customer;
use App\Models\Integration\ExternalReference;
use App\Models\Invoicing\{Invoice, TextBlock};
use App\Models\Platform\{Organization, PluginSetting, User};
use App\Plugins\OrgaMax\Enums\OrgaMaxConnectionStatus;
use App\Plugins\OrgaMax\Models\OrgaMaxConnection;
use App\Plugins\OrgaMax\OrgaMaxPlugin;
use App\Plugins\OrgaMax\Services\OrgaMaxDocumentIssuer;
use App\Services\Billing\DocumentRelations;
use App\Services\Invoicing\QuoteService;
use App\Services\Numbering\NumberSequenceService;
use App\Services\Sales\OrderConfirmationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Psr\Http\Message\RequestInterface;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\FakePluginHttp;
use Tests\TestCase;

/** Phase 145 (MVP-1161/1164/1166): orgaMAX nummeriert Angebot, AB und Rechnung. */
final class OrgaMaxDocumentIssuerTest extends TestCase {
    use OrgaMaxApiResponses;
    use RefreshDatabase;

    private const string API = 'https://api.orgamax.de/openapi/';

    private Organization $org;

    private Customer $customer;

    private User $user;

    protected function setUp(): void {
        parent::setUp();
        Carbon::setTestNow('2026-10-13 10:00:00');
        $this->org = Organization::factory()->create();
        app()->instance('currentOrganization', $this->org);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->org->id);
        $this->user = User::factory()->admin()->create(['organization_id' => $this->org->id]);
        $this->customer = Customer::factory()->create(['organization_id' => $this->org->id, 'name' => 'Werft Nord GmbH', 'number' => 'K-1001']);
        PluginSetting::create(['organization_id' => $this->org->id, 'plugin_id' => OrgaMaxPlugin::ID, 'enabled' => true, 'settings' => []]);
        OrgaMaxConnection::create([
            'organization_id' => $this->org->id,
            'mode' => OrgaMaxConnection::MODE_PRIVATE,
            'api_key' => 'k',
            'api_secret' => 's',
            'ownership_id' => 'own-1',
            'bearer_token' => 'token',
            'token_expires_at' => Carbon::now()->addHour(),
            'status' => OrgaMaxConnectionStatus::Active,
        ]);
        ExternalReference::create(['organization_id' => $this->org->id, 'plugin_id' => OrgaMaxPlugin::ID, 'external_type' => ExternalReference::TYPE_CONTACT,
            'referenceable_type' => $this->customer->getMorphClass(), 'referenceable_id' => $this->customer->id, 'external_id' => 'om-7']);
    }

    /** @param array<string, \Closure> $routes */
    private function fake(array $routes): FakePluginHttp {
        // GET (Namensabgleich, B8) und PUT des Kontakt-Push teilen die URL — je Aufruf eine frische Antwort.
        return FakePluginHttp::fake([self::API . 'customer/om-7' => fn () => self::itemResponse(['id' => 'om-7'])] + $routes);
    }

    /** @return array{quote: \App\Models\Sales\Quote, acceptance_token: string} */
    private function sentQuote(): array {
        $service = app(QuoteService::class);
        $quote = $service->create(['customer_id' => $this->customer->id, 'valid_until' => now()->addWeeks(2)->toDateString()], [
            ['description' => 'Pumpe P-200', 'quantity' => 2, 'unit' => 'Stk', 'unit_price' => 500, 'tax_rate' => '19.00'],
            ['description' => 'Wartung (optional)', 'quantity' => 1, 'unit_price' => 120, 'tax_rate' => '19.00', 'optional' => true],
        ], $this->user);

        return $service->send($service->approve($quote, $this->user), $this->user);
    }

    public function test_quote_becomes_an_orgamax_offer_with_its_number(): void {
        app(NumberSequenceService::class)->setFormat($this->org, NumberScope::Quote, ['source' => OrgaMaxPlugin::ID]);
        $fake = $this->fake([
            self::API . 'offer/501' => fn () => self::itemResponse(['id' => 501, 'number' => 'AN-1001']),
            self::API . 'offer/' => fn () => self::itemResponse(['id' => 501, 'number' => 'AN-1001'], 201),
        ]);

        $quote = $this->sentQuote()['quote'];

        $this->assertSame('AN-1001', $quote->number);
        $fake->assertSent(function (RequestInterface $request): bool {
            $body = json_decode((string) $request->getBody(), true);

            return $request->getMethod() === 'POST' && str_ends_with((string) $request->getUri(), '/offer/')
                && count((array) ($body['positions'] ?? [])) === 1
                && (float) ($body['positions'][0]['vatPercent'] ?? 0) === 19.0;
        });
        $relations = collect(app(DocumentRelations::class)->of($quote))->keyBy(fn (array $r): string => (string) $r['node']->number);
        $this->assertSame(DocumentRelationKind::Counterpart, $relations['AN-1001']['kind'] ?? null);
    }

    /** Einleitung über, Bedingungen und Schluss unter den Positionen (Feature 186); `notes` druckt orgaMAX nicht. */
    public function test_document_texts_go_above_and_below_the_positions(): void {
        foreach ([[TextBlockSlot::Intro, 'Angebot {{document_number}} für {{customer_name}}:'], [TextBlockSlot::Terms, 'Zahlbar sofort.'], [TextBlockSlot::Closing, 'Viele Grüße']] as [$slot, $text]) {
            TextBlock::factory()->forSlot($slot, TextBlockDocument::Quote, ['de' => $text])->create(['organization_id' => $this->org->id, 'is_default' => true]);
        }
        app(NumberSequenceService::class)->setFormat($this->org, NumberScope::Quote, ['source' => OrgaMaxPlugin::ID]);
        $fake = $this->fake([
            self::API . 'offer/501' => fn () => self::itemResponse(['id' => 501, 'number' => 'AN-1001']),
            self::API . 'offer/' => fn () => self::itemResponse(['id' => 501, 'number' => 'AN-1001'], 201),
        ]);

        $quote = $this->sentQuote()['quote'];

        $body = self::sentBody($fake, 'POST', '/offer');
        $this->assertSame('Angebot für Werft Nord GmbH:', $body['introductionText'] ?? null);
        $this->assertSame("Zahlbar sofort.\n\nViele Grüße", $body['conclusionText'] ?? null);
        $this->assertArrayNotHasKey('notes', $body);
        $this->assertSame('Angebot AN-1001 für Werft Nord GmbH:', $quote->documentText(TextBlockSlot::Intro));
    }

    public function test_order_confirmation_becomes_an_orgamax_order(): void {
        app(NumberSequenceService::class)->setFormat($this->org, NumberScope::OrderConfirmation, ['source' => OrgaMaxPlugin::ID]);
        ['quote' => $quote, 'acceptance_token' => $token] = $this->sentQuote();
        $quote = app(QuoteService::class)->accept($quote, null, $token);
        $confirmations = app(OrderConfirmationService::class);
        $confirmation = $confirmations->fromQuote($quote, $this->user);
        $this->fake([
            self::API . 'order/601' => fn () => self::itemResponse(['id' => 601, 'number' => 'AU-1001']),
            self::API . 'order/' => fn () => self::itemResponse(['id' => '601'], 201),
        ]);

        $confirmation = $confirmations->confirm($confirmation, $this->user);

        $this->assertSame('AU-1001', $confirmation->number);
    }

    /** OfferCreateData verlangt je Position alle Felder, auch leere; der gekürzte Titel verliert keinen Text. */
    public function test_positions_carry_every_field_the_specification_requires(): void {
        app(NumberSequenceService::class)->setFormat($this->org, NumberScope::Quote, ['source' => OrgaMaxPlugin::ID]);
        $fake = $this->fake([
            self::API . 'offer/501' => fn () => self::itemResponse(['id' => 501, 'number' => 'AN-1001']),
            self::API . 'offer/' => fn () => self::itemResponse(['id' => 501, 'number' => 'AN-1001'], 201),
        ]);
        $long = 'Pumpe P-200 ' . str_repeat('mit Zubehör ', 30) . 'und Endprüfung';
        $service = app(QuoteService::class);
        $quote = $service->create(['customer_id' => $this->customer->id, 'valid_until' => now()->addWeeks(2)->toDateString()], [
            ['description' => 'Pumpe P-100', 'quantity' => 2, 'unit' => 'Stk', 'unit_price' => 500, 'tax_rate' => '19.00'],
            ['description' => $long, 'quantity' => 1, 'unit' => 'Stk', 'unit_price' => 80, 'tax_rate' => '7.00'],
        ], $this->user);
        $service->send($service->approve($quote, $this->user), $this->user);

        $positions = (array) (self::sentBody($fake, 'POST', '/offer')['positions'] ?? []);
        $this->assertCount(2, $positions);
        foreach ($positions as $position) {
            $this->assertEmpty(array_diff(['title', 'description', 'showDescription', 'amount', 'unit', 'priceNet', 'priceGross', 'vatPercent', 'discountPercent', 'metaData'], array_keys($position)));
        }
        $this->assertEquals(['Pumpe P-100', '', false, 500, 595, 0], [$positions[0]['title'], $positions[0]['description'], $positions[0]['showDescription'], $positions[0]['priceNet'], $positions[0]['priceGross'], $positions[0]['discountPercent']]);
        $this->assertEquals([mb_substr($long, 0, 255), $long, true, 85.6], [$positions[1]['title'], $positions[1]['description'], $positions[1]['showDescription'], $positions[1]['priceGross']]);
    }

    /** Angenommen, aber ohne ID: Der Auftrag wird nachgelesen, die Umwandlung geht nicht noch einmal hinaus. */
    public function test_conversion_without_invoice_id_is_read_back(): void {
        $invoice = $this->draftInvoice();
        $fake = $this->fake([
            self::API . 'order/602/invoice' => fn () => FakePluginHttp::response('Ok'),
            self::API . 'order/602' => fn () => self::itemResponse(['id' => 602, 'number' => 'AU-602']),
            self::API . 'order?*' => fn () => self::listResponse([['id' => 602, 'number' => 'AU-602', 'invoiceId' => '701']]),
            self::API . 'order/' => fn () => self::itemResponse(['id' => '602'], 201),
            self::API . 'invoice/701/lock' => fn () => self::itemResponse(['id' => 701, 'number' => 'RE-1001', 'state' => 'locked']),
        ]);

        $this->actingAs($this->user)->post(route('invoices.issue', $invoice))->assertRedirect(route('invoices.show', $invoice));

        $this->assertSame('RE-1001', $invoice->refresh()->number);
        $this->assertSame(1, self::sentTo($fake, 'POST', '/order/602/invoice'));
    }

    /** Nennt orgaMAX die Rechnung noch nicht, bleibt der Entwurf stehen; der nächste Versuch liest wieder nur nach. */
    public function test_executed_conversion_is_never_sent_twice(): void {
        $invoice = $this->draftInvoice();
        $invoiceId = null;
        $fake = $this->fake([
            self::API . 'order/602/invoice' => fn () => FakePluginHttp::response('', 204),
            self::API . 'order/602' => fn () => self::itemResponse(['id' => 602, 'number' => 'AU-602']),
            self::API . 'order?*' => function () use (&$invoiceId) {
                return self::listResponse([['id' => 602, 'number' => 'AU-602', 'invoiceId' => $invoiceId]]);
            },
            self::API . 'order/' => fn () => self::itemResponse(['id' => '602'], 201),
            self::API . 'invoice/701/lock' => fn () => self::itemResponse(['id' => 701, 'number' => 'RE-1001', 'state' => 'locked']),
        ]);
        $issue = fn () => $this->actingAs($this->user)->from(route('invoices.show', $invoice))->post(route('invoices.issue', $invoice));

        foreach ([1, 2] as $attempt) {
            $error = (string) $issue()->assertRedirect(route('invoices.show', $invoice))->getSession()->get('error');
            $this->assertStringContainsString(__('orgamax::orgamax.error.converted_without_invoice', ['order' => '602']), $error, 'Versuch ' . $attempt);
        }
        $this->assertSame(InvoiceStatus::Draft, $invoice->refresh()->status);

        $invoiceId = '701';
        $issue();

        $this->assertSame(['RE-1001', InvoiceStatus::Issued], [$invoice->refresh()->number, $invoice->status]);
        $this->assertSame([1, 1], [self::sentTo($fake, 'POST', '/order'), self::sentTo($fake, 'POST', '/order/602/invoice')]);
    }

    /** Bleibt die Antwort aus, wartet der nächste Versuch die Frist ab und fragt dann zuerst nach. */
    public function test_conversion_without_answer_is_looked_up_before_a_second_attempt(): void {
        $invoice = $this->draftInvoice();
        $fake = $this->fake([
            self::API . 'order/602/invoice' => fn () => FakePluginHttp::response(['message' => 'boom'], 500),
            self::API . 'order/602' => fn () => self::itemResponse(['id' => 602, 'number' => 'AU-602']),
            self::API . 'order?*' => fn () => self::listResponse([['id' => 602, 'number' => 'AU-602', 'invoiceId' => '701']]),
            self::API . 'order/' => fn () => self::itemResponse(['id' => '602'], 201),
            self::API . 'invoice/701/lock' => fn () => self::itemResponse(['id' => 701, 'number' => 'RE-1001', 'state' => 'locked']),
        ]);
        $issue = fn () => $this->actingAs($this->user)->from(route('invoices.show', $invoice))->post(route('invoices.issue', $invoice));

        foreach ([1, 2] as $attempt) {
            $error = (string) $issue()->getSession()->get('error');
            $this->assertStringContainsString(__('orgamax::orgamax.error.conversion_pending', ['order' => '602']), $error, 'Versuch ' . $attempt);
        }
        $this->assertSame(0, self::sentTo($fake, 'GET', '/order'));

        Carbon::setTestNow('2026-10-13 10:05:00');
        $issue();

        $this->assertSame('RE-1001', $invoice->refresh()->number);
        $this->assertSame(1, self::sentTo($fake, 'POST', '/order/602/invoice'));
    }

    /** Eine Ablehnung endet als Meldung am Entwurf, nicht als Serverfehler; danach darf die Umwandlung erneut hinaus. */
    public function test_rejected_conversion_shows_an_error_and_can_be_sent_again(): void {
        $invoice = $this->draftInvoice();
        $calls = 0;
        $fake = $this->fake([
            self::API . 'order/602/invoice' => function () use (&$calls) {
                return ++$calls === 1 ? FakePluginHttp::response(['message' => 'invalid'], 422) : self::itemResponse(['invoice' => ['id' => 701], 'order' => ['id' => 602]]);
            },
            self::API . 'order/602' => fn () => self::itemResponse(['id' => 602, 'number' => 'AU-602']),
            self::API . 'order?*' => fn () => self::listResponse([['id' => 602, 'number' => 'AU-602']]),
            self::API . 'order/' => fn () => self::itemResponse(['id' => '602'], 201),
            self::API . 'invoice/701/lock' => fn () => self::itemResponse(['id' => 701, 'number' => 'RE-1001', 'state' => 'locked']),
        ]);
        $issue = fn () => $this->actingAs($this->user)->from(route('invoices.show', $invoice))->post(route('invoices.issue', $invoice));

        $issue()->assertRedirect(route('invoices.show', $invoice))->assertSessionHas('error');
        $issue();

        $this->assertSame('RE-1001', $invoice->refresh()->number);
        $this->assertSame([1, 2], [self::sentTo($fake, 'POST', '/order'), self::sentTo($fake, 'POST', '/order/602/invoice')]);
    }

    /** Gesperrt, aber ohne lesbare Nummer: Die Nummer kommt aus der Rechnung, die Sperre geht nicht noch einmal hinaus. */
    public function test_number_is_read_back_when_the_lock_answer_is_unreadable(): void {
        $invoice = $this->draftInvoice();
        $reads = 0;
        $fake = $this->fake([
            self::API . 'order/602/invoice' => fn () => self::itemResponse(['invoice' => ['id' => 701], 'order' => ['id' => 602]]),
            self::API . 'order/' => fn () => self::itemResponse(['id' => '602'], 201),
            self::API . 'invoice/701/lock' => fn () => FakePluginHttp::response('Ok'),
            self::API . 'invoice/701' => function () use (&$reads) {
                return ++$reads === 1 ? FakePluginHttp::response(['message' => 'boom'], 500) : self::itemResponse(['id' => 701, 'number' => 'RE-1001', 'state' => 'locked']);
            },
        ]);
        $issue = fn () => $this->actingAs($this->user)->from(route('invoices.show', $invoice))->post(route('invoices.issue', $invoice));

        $issue()->assertSessionHas('error');
        $this->assertSame(InvoiceStatus::Draft, $invoice->refresh()->status);
        $issue();

        $this->assertSame(['RE-1001', InvoiceStatus::Issued], [$invoice->refresh()->number, $invoice->status]);
        $this->assertSame([1, 1], [self::sentTo($fake, 'POST', '/order/602/invoice'), self::sentTo($fake, 'PUT', '/invoice/701/lock')]);
    }

    private function draftInvoice(): Invoice {
        app(NumberSequenceService::class)->setFormat($this->org, NumberScope::Invoice, ['source' => OrgaMaxPlugin::ID]);
        $invoice = Invoice::create([
            'organization_id' => $this->org->id,
            'customer_id' => $this->customer->id,
            'number' => app(NumberSequenceService::class)->next($this->org, NumberScope::Invoice),
            'status' => InvoiceStatus::Draft,
            'currency' => 'EUR',
            'tax_rate' => '19.00',
            'created_by' => $this->user->id,
        ]);
        $invoice->items()->create(['description' => 'Beratung', 'quantity' => '3.00', 'unit' => 'h', 'unit_price' => '95.00', 'position' => 1]);

        return $invoice;
    }

    private static function sentTo(FakePluginHttp $fake, string $method, string $path): int {
        return count(array_filter($fake->recorded(), static fn (array $call): bool => $call['request']->getMethod() === $method
            && rtrim($call['request']->getUri()->getPath(), '/') === '/openapi' . $path));
    }

    /** @return array<string, mixed> Body des einzigen passenden Aufrufs */
    private static function sentBody(FakePluginHttp $fake, string $method, string $path): array {
        $calls = array_values(array_filter($fake->recorded(), static fn (array $call): bool => $call['request']->getMethod() === $method
            && rtrim($call['request']->getUri()->getPath(), '/') === '/openapi' . $path));
        self::assertCount(1, $calls);

        return (array) json_decode((string) $calls[0]['request']->getBody(), true);
    }

    public function test_invoice_goes_through_order_conversion_and_lock(): void {
        $invoice = $this->draftInvoice();
        $fake = $this->fake([
            self::API . 'order/602/invoice' => fn () => self::itemResponse(['invoice' => ['id' => 701], 'order' => ['id' => 602]]),
            self::API . 'order/' => fn () => self::itemResponse(['id' => '602'], 201),
            self::API . 'invoice/701/lock' => fn () => self::itemResponse(['id' => 701, 'number' => 'RE-1001', 'state' => 'locked']),
        ]);

        $this->actingAs($this->user)->post(route('invoices.issue', $invoice))->assertRedirect(route('invoices.show', $invoice));

        $this->assertSame(['RE-1001', InvoiceStatus::Issued], [$invoice->refresh()->number, $invoice->status]);
        $fake->assertSent(fn (RequestInterface $request): bool => $request->getMethod() === 'PUT' && str_ends_with((string) $request->getUri(), '/invoice/701/lock'));
        $reference = ExternalReference::query()->where('external_type', OrgaMaxDocumentIssuer::EXT_TYPE_INVOICE)->firstOrFail();
        $this->assertSame(['602', '701', 'RE-1001'], [$reference->external_id, $reference->payload['invoice_id'] ?? null, $reference->external_number]);
    }

    public function test_credit_notes_stay_out_of_orgamax(): void {
        // orgaMAX legt per API keine Gutschrift an — der Kreis bleibt ohne Aussteller.
        app(NumberSequenceService::class)->setFormat($this->org, NumberScope::CreditNote, ['source' => OrgaMaxPlugin::ID]);
        $credit = Invoice::create([
            'organization_id' => $this->org->id,
            'customer_id' => $this->customer->id,
            'number' => NumberSequenceService::DRAFT_PREFIX . 'GUT1',
            'status' => InvoiceStatus::Draft,
            'type' => Invoice::TYPE_CREDIT_NOTE,
            'currency' => 'EUR',
            'tax_rate' => '19.00',
            'created_by' => $this->user->id,
        ]);
        $credit->items()->create(['description' => 'Korrektur', 'quantity' => '-1.00', 'unit' => 'h', 'unit_price' => '95.00', 'position' => 1]);
        $fake = FakePluginHttp::fake();

        $this->actingAs($this->user)->from(route('invoices.show', $credit))->post(route('invoices.issue', $credit))
            ->assertSessionHas('error', __('numbering.issue.draft_number', ['program' => app(OrgaMaxPlugin::class)->name()]));

        $fake->assertNothingSent();
        $response = $this->actingAs($this->user)->get(route('admin.number-formats.index'))->assertOk();
        $rows = collect((array) $response->viewData('rows'))->keyBy(fn (array $row): string => $row['scope']->value);
        $this->assertArrayHasKey(OrgaMaxPlugin::ID, (array) $rows['invoice']['sourceOptions']);
        $this->assertArrayHasKey(OrgaMaxPlugin::ID, (array) $rows['quote']['sourceOptions']);
    }
}
