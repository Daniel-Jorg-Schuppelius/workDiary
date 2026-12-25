<?php
/*
 * Created on   : Fri Jul 11 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : OrgaMaxActionsTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace Tests\Feature\Plugins\OrgaMax;

use App\Models\Integration\{ExternalReference, IntegrationOutboxEntry};
use App\Models\Platform\User;
use App\Plugins\OrgaMax\Enums\OrgaMaxConnectionStatus;
use App\Plugins\OrgaMax\Models\OrgaMaxConnection;
use App\Plugins\OrgaMax\OrgaMaxPlugin;
use App\Plugins\OrgaMax\Services\OrgaMaxOutboxDispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use Psr\Http\Message\RequestInterface;
use RuntimeException;
use Tests\Concerns\WithOrganization;
use Tests\Support\FakePluginHttp;
use Tests\TestCase;

/**
 * MVP-310/312/313/315: getrennte Faktura-Aktionen mit eigenen
 * Berechtigungen, idempotenter Outbox-Zustellung, irreversiblem Sperren nur
 * als direkte Nutzeraktion und blockierter Expense-Übergabe.
 */
class OrgaMaxActionsTest extends TestCase {
    use OrgaMaxApiResponses;
    use RefreshDatabase;
    use WithOrganization;

    private User $admin;

    private OrgaMaxConnection $connection;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        $this->admin = User::factory()->admin()->create(['organization_id' => $this->organization->id]);
        $this->actingAs($this->admin);

        $this->connection = OrgaMaxConnection::create([
            'organization_id' => $this->organization->id,
            'mode' => OrgaMaxConnection::MODE_PRIVATE,
            'api_key' => 'k',
            'api_secret' => 's',
            'ownership_id' => 'own-1',
            'bearer_token' => 'token',
            'token_expires_at' => Carbon::now()->addHour(),
            'status' => OrgaMaxConnectionStatus::Active,
            'capabilities' => [
                'billing' => ['enabled' => true, 'leader' => 'orgamax'],
                'payments' => ['enabled' => true, 'leader' => 'workdiary'],
            ],
        ]);
    }

    private function makeEntry(string $operation, array $payload, string $key): IntegrationOutboxEntry {
        return IntegrationOutboxEntry::create([
            'organization_id' => $this->organization->id,
            'plugin_id' => OrgaMaxPlugin::ID,
            'operation' => $operation,
            'payload' => $payload,
            'idempotency_key' => $key,
            'status' => \App\Enums\Integration\IntegrationOutboxStatus::Pending->value,
            'attempts' => 0,
        ]);
    }

    public function test_convert_dispatch_is_idempotent(): void {
        $fake = FakePluginHttp::fake([
            'https://api.orgamax.de/openapi/order/om-1/invoice*' => self::itemResponse([
                'invoice' => ['id' => 509, 'number' => 'RE-2026-009', 'state' => 'draft'],
                'order' => ['id' => 77, 'number' => 'AB-2026-77', 'state' => 'accept'],
            ]),
        ]);

        $dispatcher = app(OrgaMaxOutboxDispatcher::class);
        $entry = $this->makeEntry('invoice.convert', ['order_id' => 'om-1'], 'orgamax:convert:1:om-1');

        $this->assertTrue($dispatcher->dispatch($entry));
        $reference = ExternalReference::query()->where('external_type', 'orgamax_converted_invoice')->sole();
        $this->assertSame('509', $reference->payload['invoice_id'] ?? null);

        // Zweite Zustellung (Retry/unklarer Ausgang): kein zweiter API-Call.
        $this->assertTrue($dispatcher->dispatch($entry));
        $fake->assertSentCount(1);
    }

    /** MVP-1857: Die Merker hingen an der einen Verbindung der Organisation — der zweite scheiterte am eindeutigen Index. */
    public function test_second_conversion_and_second_payment_of_an_organization_are_recorded(): void {
        $fake = FakePluginHttp::fake([
            'https://api.orgamax.de/openapi/order/om-1/invoice*' => self::itemResponse(['invoice' => ['id' => 509, 'number' => 'RE-2026-009', 'state' => 'draft'], 'order' => ['id' => 77, 'number' => 'AB-2026-77', 'state' => 'accept']]),
            'https://api.orgamax.de/openapi/order/om-2/invoice*' => self::itemResponse(['invoice' => ['id' => 510, 'number' => 'RE-2026-010', 'state' => 'draft'], 'order' => ['id' => 78, 'number' => 'AB-2026-78', 'state' => 'accept']]),
            'https://api.orgamax.de/openapi/invoice/inv-1/payment*' => FakePluginHttp::response([['id' => 1, 'amount' => 119.0, 'type' => 'payment', 'date' => '2026-07-01']]),
        ]);
        $dispatcher = app(OrgaMaxOutboxDispatcher::class);

        $this->assertTrue($dispatcher->dispatch($this->makeEntry('invoice.convert', ['order_id' => 'om-1'], 'orgamax:convert:1:om-1')));
        $second = $this->makeEntry('invoice.convert', ['order_id' => 'om-2'], 'orgamax:convert:1:om-2');
        $this->assertTrue($dispatcher->dispatch($second));
        $this->assertSame(['509', '510'], ExternalReference::query()->where('external_type', 'orgamax_converted_invoice')->orderBy('id')->get()->map(fn (ExternalReference $r): string => (string) ($r->payload['invoice_id'] ?? ''))->all());

        $this->assertTrue($dispatcher->dispatch($this->makeEntry('payment.push', ['invoice_id' => 'inv-1', 'amount' => '100.00', 'date' => '2026-07-01'], 'pay-1')));
        $this->assertTrue($dispatcher->dispatch($this->makeEntry('payment.push', ['invoice_id' => 'inv-1', 'amount' => '19.00', 'date' => '2026-07-02'], 'pay-2')));
        $this->assertSame(2, ExternalReference::query()->where('external_type', 'orgamax_payment')->count());
        // Je Zahlung liest der Dispatcher vorher den offenen Betrag (MVP-1862).
        $fake->assertSentCount(6);

        // Wiederholung der zweiten Umwandlung: der Merker steht, es geht nichts mehr hinaus.
        $this->assertTrue($dispatcher->dispatch($second));
        $fake->assertSentCount(6);
    }

    /** MVP-1862: Der Merker steht vor dem Aufruf; bleibt die Antwort aus, fragt die Wiederholung den Auftrag ab. */
    public function test_conversion_without_answer_is_looked_up_instead_of_sent_again(): void {
        Carbon::setTestNow('2026-07-01 10:00:00');
        $fake = FakePluginHttp::fake([
            'https://api.orgamax.de/openapi/order/77/invoice*' => FakePluginHttp::response(['message' => 'boom'], 500),
            'https://api.orgamax.de/openapi/order*search=*' => self::listResponse([
                ['id' => 76, 'number' => 'AB-2026-76', 'state' => 'accept'],
                ['id' => 77, 'number' => 'AB-2026-77', 'state' => 'accept', 'invoiceId' => '509'],
            ]),
            'https://api.orgamax.de/openapi/order/77' => self::itemResponse(['id' => 77, 'number' => 'AB-2026-77', 'state' => 'accept']),
        ]);
        $dispatcher = app(OrgaMaxOutboxDispatcher::class);
        $entry = $this->makeEntry('invoice.convert', ['order_id' => '77'], 'orgamax:convert:1:77');

        $this->assertDispatchFails($dispatcher, $entry, 'unklar');
        $marker = ExternalReference::query()->where('external_type', 'orgamax_converted_invoice')->sole();
        $this->assertSame('sending', $marker->payload['state'] ?? null);
        $this->assertSame('', $marker->payload['invoice_id'] ?? null);
        $fake->assertSentCount(1);

        // Innerhalb der Frist kann die Anfrage drüben noch laufen: weder senden noch nachfragen.
        $this->assertDispatchFails($dispatcher, $entry, 'steht aus');
        $fake->assertSentCount(1);

        Carbon::setTestNow('2026-07-01 10:05:00');
        $this->assertTrue($dispatcher->dispatch($entry));
        $marker->refresh();
        $this->assertSame('509', $marker->payload['invoice_id'] ?? null);
        $this->assertArrayNotHasKey('state', $marker->payload);
        $this->assertSame(1, $this->sentTo($fake, 'POST', '/order/77/invoice'));
        Carbon::setTestNow();
    }

    /** MVP-1862: Nennt orgaMAX zum Auftrag keine Rechnung, geht die Umwandlung erneut hinaus. */
    public function test_conversion_not_found_remotely_is_sent_again(): void {
        Carbon::setTestNow('2026-07-01 10:00:00');
        $fake = FakePluginHttp::fake([
            'https://api.orgamax.de/openapi/order/77/invoice*' => [
                FakePluginHttp::response(['message' => 'boom'], 502),
                self::itemResponse(['invoice' => ['id' => 509, 'number' => 'RE-2026-009', 'state' => 'draft'], 'order' => ['id' => 77, 'number' => 'AB-2026-77', 'state' => 'accept']]),
            ],
            'https://api.orgamax.de/openapi/order*search=*' => self::listResponse([['id' => 77, 'number' => 'AB-2026-77', 'state' => 'accept']]),
            'https://api.orgamax.de/openapi/order/77' => self::itemResponse(['id' => 77, 'number' => 'AB-2026-77', 'state' => 'accept']),
        ]);
        $dispatcher = app(OrgaMaxOutboxDispatcher::class);
        $entry = $this->makeEntry('invoice.convert', ['order_id' => '77'], 'orgamax:convert:1:77');

        $this->assertDispatchFails($dispatcher, $entry, 'unklar');
        Carbon::setTestNow('2026-07-01 10:05:00');
        $this->assertTrue($dispatcher->dispatch($entry));

        $marker = ExternalReference::query()->where('external_type', 'orgamax_converted_invoice')->sole();
        $this->assertSame('509', $marker->payload['invoice_id'] ?? null);
        $this->assertSame('RE-2026-009', $marker->payload['invoice_number'] ?? null);
        $this->assertSame(2, $this->sentTo($fake, 'POST', '/order/77/invoice'));
        Carbon::setTestNow();
    }

    /** MVP-1862: Fehlt der Auftrag in der Liste, bleibt der Vorgang stehen — ohne zweite Umwandlung. */
    public function test_conversion_stays_open_when_the_order_cannot_be_looked_up(): void {
        Carbon::setTestNow('2026-07-01 10:00:00');
        $fake = FakePluginHttp::fake([
            'https://api.orgamax.de/openapi/order/77/invoice*' => FakePluginHttp::response(['message' => 'boom'], 500),
            'https://api.orgamax.de/openapi/order*search=*' => self::listResponse([]),
            'https://api.orgamax.de/openapi/order/77' => self::itemResponse(['id' => 77, 'number' => 'AB-2026-77', 'state' => 'accept']),
        ]);
        $dispatcher = app(OrgaMaxOutboxDispatcher::class);
        $entry = $this->makeEntry('invoice.convert', ['order_id' => '77'], 'orgamax:convert:1:77');

        $this->assertDispatchFails($dispatcher, $entry, 'unklar');
        Carbon::setTestNow('2026-07-01 10:05:00');
        $this->assertDispatchFails($dispatcher, $entry, 'nennt den Auftrag nicht');

        $this->assertSame('sending', ExternalReference::query()->where('external_type', 'orgamax_converted_invoice')->sole()->payload['state'] ?? null);
        $this->assertSame(1, $this->sentTo($fake, 'POST', '/order/77/invoice'));
        Carbon::setTestNow();
    }

    /** MVP-1862: Eine klare Ablehnung hinterlässt keinen Merker; der nächste Versuch sendet wieder. */
    public function test_rejected_conversion_leaves_no_marker(): void {
        $fake = FakePluginHttp::fake([
            'https://api.orgamax.de/openapi/order/77/invoice*' => [
                FakePluginHttp::response(['message' => 'not found'], 404),
                self::itemResponse(['invoice' => ['id' => 509, 'number' => 'RE-2026-009', 'state' => 'draft'], 'order' => ['id' => 77, 'number' => 'AB-2026-77', 'state' => 'accept']]),
            ],
        ]);
        $dispatcher = app(OrgaMaxOutboxDispatcher::class);
        $entry = $this->makeEntry('invoice.convert', ['order_id' => '77'], 'orgamax:convert:1:77');

        try {
            $dispatcher->dispatch($entry);
            $this->fail('Die Ablehnung muss als Fehler ankommen.');
        } catch (\APIToolkit\Exceptions\ApiException $e) {
            $this->assertSame(404, $e->getCode());
        }
        $this->assertSame(0, ExternalReference::query()->where('external_type', 'orgamax_converted_invoice')->count());

        $this->assertTrue($dispatcher->dispatch($entry));
        $this->assertSame(2, $this->sentTo($fake, 'POST', '/order/77/invoice'));
    }

    /** MVP-1862: Zahlung ohne Antwort — der offene Betrag der Rechnung zeigt, ob sie gebucht ist. */
    public function test_payment_without_answer_is_decided_by_the_outstanding_amount(): void {
        Carbon::setTestNow('2026-07-01 10:00:00');
        $outstanding = ['inv-1' => 119.0, 'inv-2' => 200.0, 'inv-3' => 300.0];
        $fake = FakePluginHttp::fake([
            'https://api.orgamax.de/openapi/invoice/inv-2/payment*' => [
                FakePluginHttp::response(['message' => 'boom'], 500),
                FakePluginHttp::response([['id' => 2, 'amount' => 50.0, 'type' => 'partial', 'date' => '2026-07-01']]),
            ],
            'https://api.orgamax.de/openapi/invoice/*/payment*' => FakePluginHttp::response(['message' => 'boom'], 500),
            'https://api.orgamax.de/openapi/invoice/*' => function (RequestInterface $request) use (&$outstanding) {
                $id = basename($request->getUri()->getPath());

                return self::itemResponse(['id' => 1, 'number' => 'RE-' . $id, 'outstandingAmount' => $outstanding[$id]]);
            },
        ]);
        $dispatcher = app(OrgaMaxOutboxDispatcher::class);
        // Zwei Vorgänge je Art: `extref_unique` trägt je Outbox-Eintrag einen Merker.
        $booked = $this->makeEntry('payment.push', ['invoice_id' => 'inv-1', 'amount' => '119.00', 'date' => '2026-07-01'], 'p-booked');
        $lost = $this->makeEntry('payment.push', ['invoice_id' => 'inv-2', 'amount' => '50.00', 'date' => '2026-07-01', 'type' => 'partial'], 'p-lost');
        $unclear = $this->makeEntry('payment.push', ['invoice_id' => 'inv-3', 'amount' => '100.00', 'date' => '2026-07-01', 'type' => 'partial'], 'p-unclear');

        foreach ([$booked, $lost, $unclear] as $entry) {
            $this->assertDispatchFails($dispatcher, $entry, 'unklar');
        }
        $markers = ExternalReference::query()->where('external_type', 'orgamax_payment')->orderBy('id')->get();
        $this->assertSame(['119.00', '200.00', '300.00'], $markers->map(fn (ExternalReference $r): ?string => $r->payload['outstanding_before'] ?? null)->all());
        $this->assertDispatchFails($dispatcher, $booked, 'steht aus');

        Carbon::setTestNow('2026-07-01 10:05:00');
        // inv-1: um den Betrag gesunken → gebucht, kein zweiter Aufruf.
        $outstanding['inv-1'] = 0.0;
        $this->assertTrue($dispatcher->dispatch($booked));
        $this->assertSame(1, $this->sentTo($fake, 'POST', '/invoice/inv-1/payment'));
        $this->assertArrayNotHasKey('state', $markers[0]->refresh()->payload);

        // inv-2: unverändert → nicht gebucht, die Meldung geht erneut hinaus.
        $this->assertTrue($dispatcher->dispatch($lost));
        $this->assertSame(2, $this->sentTo($fake, 'POST', '/invoice/inv-2/payment'));
        $this->assertArrayNotHasKey('state', $markers[1]->refresh()->payload);

        // inv-3: anders verändert → bleibt stehen, nichts geht hinaus.
        $outstanding['inv-3'] = 150.0;
        $this->assertDispatchFails($dispatcher, $unclear, 'entscheidet es nicht');
        $this->assertSame(1, $this->sentTo($fake, 'POST', '/invoice/inv-3/payment'));
        $this->assertSame('sending', $markers[2]->refresh()->payload['state'] ?? null);
        Carbon::setTestNow();
    }

    /** MVP-1862: Unklarer Ausgang endet als Fall im Integrations-Eingang; der Merker sperrt weiter. */
    public function test_unclear_conversion_ends_as_inbox_case(): void {
        $fake = FakePluginHttp::fake([
            'https://api.orgamax.de/openapi/order/77/invoice*' => FakePluginHttp::response(['message' => 'boom'], 500),
        ]);
        $entry = $this->makeEntry('invoice.convert', ['order_id' => '77'], 'orgamax:convert:1:77');

        // Ohne Queue-Wiederholung (sync) kompensiert der Job sofort.
        \App\Jobs\Integration\IntegrationOutboxDeliveryJob::dispatchSync($entry->id);

        $this->assertSame(\App\Enums\Integration\IntegrationOutboxStatus::CompensationRequired, $entry->refresh()->status);
        $case = \App\Models\Integration\IntegrationInboxItem::query()->withoutGlobalScopes()
            ->where('dedupe_key', \App\Models\Integration\IntegrationInboxItem::DEDUPE_OUTBOX_FAILED . 'orgamax:convert:1:77')->sole();
        $this->assertStringContainsString('unklar', (string) $case->display_subtitle);
        $this->assertSame('sending', ExternalReference::query()->where('external_type', 'orgamax_converted_invoice')->sole()->payload['state'] ?? null);
        $fake->assertSentCount(1);
    }

    /** Angenommen, aber ohne Rechnungs-ID: nachlesen statt wiederholen, auch wenn die Liste die Rechnung noch nicht führt. */
    public function test_accepted_conversion_without_invoice_id_is_never_sent_twice(): void {
        $invoiceId = null;
        $fake = FakePluginHttp::fake([
            'https://api.orgamax.de/openapi/order/77/invoice*' => FakePluginHttp::response('Ok'),
            'https://api.orgamax.de/openapi/order*search=*' => function () use (&$invoiceId) {
                return self::listResponse([['id' => 77, 'number' => 'AB-2026-77', 'state' => 'accept', 'invoiceId' => $invoiceId]]);
            },
            'https://api.orgamax.de/openapi/order/77' => [self::itemResponse(['id' => 77, 'number' => 'AB-2026-77', 'state' => 'accept']), FakePluginHttp::response(['message' => 'forbidden'], 403), self::itemResponse(['id' => 77, 'number' => 'AB-2026-77', 'state' => 'accept'])],
        ]);
        $dispatcher = app(OrgaMaxOutboxDispatcher::class);
        $entry = $this->makeEntry('invoice.convert', ['order_id' => '77'], 'orgamax:convert:1:77');

        $this->assertDispatchFails($dispatcher, $entry, 'nicht erneut umgewandelt');
        // Ein abgelehntes Nachlesen darf nicht als „nicht ausgeführt“ gelten.
        $this->assertDispatchFails($dispatcher, $entry, 'nicht nachlesen');
        $this->assertNotNull($dispatcher->standingMarker($entry));

        $invoiceId = '509';
        $this->assertTrue($dispatcher->dispatch($entry));

        $marker = ExternalReference::query()->where('external_type', 'orgamax_converted_invoice')->sole();
        $this->assertSame('509', $marker->payload['invoice_id'] ?? null);
        $this->assertArrayNotHasKey('state', $marker->payload);
        $this->assertArrayNotHasKey('executed', $marker->payload);
        $this->assertSame(1, $this->sentTo($fake, 'POST', '/order/77/invoice'));
    }

    /** Das SDK nimmt nur `JJJJ-MM-TT`; eine andere Schreibweise weist schon das Formular ab. */
    public function test_payment_date_must_be_a_calendar_day(): void {
        $this->post(route('admin.orgamax.invoices.payment', ['externalId' => 'inv-1']), ['amount' => '10.00', 'date' => '01.07.2026'])
            ->assertSessionHasErrors('date');
        $this->assertSame(0, IntegrationOutboxEntry::query()->where('operation', 'payment.push')->count());
    }

    private function assertDispatchFails(OrgaMaxOutboxDispatcher $dispatcher, IntegrationOutboxEntry $entry, string $needle): void {
        try {
            $dispatcher->dispatch($entry);
        } catch (RuntimeException $e) {
            $this->assertStringContainsString($needle, $e->getMessage());

            return;
        }
        $this->fail('Die Zustellung hätte scheitern müssen (' . $needle . ').');
    }

    private function sentTo(FakePluginHttp $fake, string $method, string $pathSuffix): int {
        return count(array_filter($fake->recorded(), static fn (array $call): bool => $call['request']->getMethod() === $method
            && str_ends_with(rtrim($call['request']->getUri()->getPath(), '/'), $pathSuffix)));
    }

    public function test_lock_requires_permission_and_calls_api_directly(): void {
        $fake = FakePluginHttp::fake([
            'https://api.orgamax.de/openapi/invoice/inv-1/lock*' => self::itemResponse(['id' => 'inv-1', 'number' => 'RE-2026-001']),
        ]);

        $this->post(route('admin.orgamax.invoices.lock', 'inv-1'))
            ->assertRedirect()
            ->assertSessionHas('success');
        $fake->assertSent(fn(RequestInterface $r) => $r->getMethod() === 'PUT' && str_contains((string) $r->getUri(), '/invoice/inv-1/lock'));

        // Nutzer ohne Berechtigung: 403, kein API-Call.
        $user = User::factory()->user()->create(['organization_id' => $this->organization->id]);
        $before = FakePluginHttp::fake([]);
        $this->actingAs($user)->post(route('admin.orgamax.invoices.lock', 'inv-1'))->assertForbidden();
        $before->assertNothingSent();
    }

    public function test_accounting_role_sees_the_factura_actions_but_not_the_connection(): void {
        ExternalReference::query()->create([
            'organization_id' => $this->organization->id,
            'plugin_id' => OrgaMaxPlugin::ID,
            'external_type' => \App\Plugins\OrgaMax\Services\OrgaMaxInvoiceProjector::EXT_TYPE_INVOICE,
            'referenceable_type' => $this->organization->getMorphClass(),
            'referenceable_id' => $this->organization->id,
            'external_id' => 'inv-1',
            'payload' => ['number' => 'RE-2030-001', 'status' => 'open'],
            'synced_at' => Carbon::now(),
        ]);
        $accountant = User::factory()->buchhaltung()->create(['organization_id' => $this->organization->id]);

        $this->actingAs($accountant)->get(route('admin.orgamax.index'))
            ->assertOk()
            ->assertSee('RE-2030-001')
            ->assertSee('Finalisieren/Sperren')
            ->assertDontSee('Verbindung trennen')
            ->assertDontSee('Capability-Matrix &amp; Datenführerschaft', false);
        $this->actingAs($accountant)->post(route('admin.orgamax.sync'))->assertForbidden();

        $fake = FakePluginHttp::fake([
            'https://api.orgamax.de/openapi/invoice/inv-1/lock*' => self::itemResponse(['id' => 'inv-1', 'number' => 'RE-2030-001']),
        ]);
        $this->actingAs($accountant)->post(route('admin.orgamax.invoices.lock', 'inv-1'))->assertRedirect()->assertSessionHas('success');
        $fake->assertSentCount(1);

        // Menüeintrag für die Buchhaltung; der Admin findet die Seite in der Verwaltung.
        $plugin = app(OrgaMaxPlugin::class);
        $this->assertSame('admin.orgamax.index', $plugin->navigationItems($accountant)['sales-billing'][0]['route'] ?? null);
        $this->assertSame([], $plugin->navigationItems($this->admin));

        // Ohne eines der Faktura-Rechte bleibt die Seite gesperrt.
        $user = User::factory()->user()->create(['organization_id' => $this->organization->id]);
        $this->assertSame([], $plugin->navigationItems($user));
        $this->actingAs($user)->get(route('admin.orgamax.index'))->assertForbidden();
    }

    public function test_send_enqueues_outbox_and_dispatcher_delivers(): void {
        // Fake VOR dem POST: der Sync-Queue-Worker stellt den Outbox-Eintrag
        // im selben Request zu.
        // Die Sende-Route antwortet mit text/plain "Ok" (kein JSON-Envelope).
        $fake = FakePluginHttp::fake([
            'https://api.orgamax.de/openapi/invoice/inv-1/send*' => FakePluginHttp::response('Ok'),
        ]);

        $this->post(route('admin.orgamax.invoices.send', 'inv-1'), [
            'recipient' => 'kunde@acme.test',
        ])->assertRedirect()->assertSessionHas('success');

        $entry = IntegrationOutboxEntry::query()
            ->where('plugin_id', OrgaMaxPlugin::ID)
            ->where('operation', 'invoice.send')
            ->firstOrFail();
        $this->assertSame('inv-1', $entry->payload['invoice_id'] ?? null);
        $this->assertSame(['kunde@acme.test'], $entry->payload['message']['recipients'] ?? null);
        $this->assertNotSame('', (string) ($entry->payload['message']['subject'] ?? ''));
        $fake->assertSent(fn(RequestInterface $r) => str_contains((string) $r->getUri(), '/invoice/inv-1/send'));
    }

    public function test_payment_push_checks_leader_and_duplicates(): void {
        // Die Zahlungsroute antwortet mit allen Zahlungen als nacktem Array.
        $fake = FakePluginHttp::fake([
            'https://api.orgamax.de/openapi/invoice/inv-1/payment*' => FakePluginHttp::response([
                ['id' => 1, 'amount' => 119.0, 'type' => 'payment', 'date' => '2026-07-01'],
            ]),
        ]);
        $dispatcher = app(OrgaMaxOutboxDispatcher::class);

        $entry = $this->makeEntry('payment.push', ['invoice_id' => 'inv-1', 'amount' => '119.00', 'date' => '2026-07-01'], 'p1');
        $this->assertTrue($dispatcher->dispatch($entry));

        // Dublette (gleicher Betrag + Datum): bestätigt ohne zweiten Call.
        $entry2 = $this->makeEntry('payment.push', ['invoice_id' => 'inv-1', 'amount' => '119.00', 'date' => '2026-07-01'], 'p2');
        $this->assertTrue($dispatcher->dispatch($entry2));
        // Offener Betrag gelesen, Zahlung gemeldet.
        $fake->assertSentCount(2);

        // orgaMAX-geführte Zahlungen: push unzulässig.
        $this->connection->forceFill([
            'capabilities' => ['payments' => ['enabled' => true, 'leader' => 'orgamax']],
        ])->save();
        $entry3 = $this->makeEntry('payment.push', ['invoice_id' => 'inv-1', 'amount' => '5.00', 'date' => '2026-07-02'], 'p3');
        $this->expectException(InvalidArgumentException::class);
        $dispatcher->dispatch($entry3);
    }

    /** Laut OpenAPI verlangt `payment` den vollen Betrag; ein Teilbetrag damit wird abgewiesen. */
    public function test_payment_below_the_open_amount_is_reported_as_partial(): void {
        $fake = FakePluginHttp::fake([
            'https://api.orgamax.de/openapi/invoice/inv-1/payment*' => FakePluginHttp::response([]),
            'https://api.orgamax.de/openapi/invoice/inv-1*' => self::itemResponse(['id' => 'inv-1', 'state' => 'locked', 'outstandingAmount' => 119.0]),
        ]);
        $dispatcher = app(OrgaMaxOutboxDispatcher::class);

        $this->assertTrue($dispatcher->dispatch($this->makeEntry('payment.push', ['invoice_id' => 'inv-1', 'amount' => '50.00', 'date' => '2026-07-01'], 'part')));
        $this->assertTrue($dispatcher->dispatch($this->makeEntry('payment.push', ['invoice_id' => 'inv-1', 'amount' => '119.00', 'date' => '2026-07-02'], 'full')));

        foreach (['50' => 'partial', '119' => 'payment'] as $amount => $type) {
            $fake->assertSent(function (RequestInterface $r) use ($amount, $type): bool {
                $body = (array) json_decode((string) $r->getBody(), true);

                return $r->getMethod() === 'POST' && (float) ($body['amount'] ?? 0) === (float) $amount && ($body['type'] ?? null) === $type;
            });
        }
    }

    public function test_expense_push_is_blocked_until_receipt_pilot_confirmed(): void {
        FakePluginHttp::fake([]);
        $entry = $this->makeEntry('expense.push', ['expense_id' => 5], 'e1');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/blockiert|MVP-312/');
        app(OrgaMaxOutboxDispatcher::class)->dispatch($entry);
    }
}
