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
        $fake->assertSentCount(4);

        // Wiederholung der zweiten Umwandlung: der Merker steht, es geht nichts mehr hinaus.
        $this->assertTrue($dispatcher->dispatch($second));
        $fake->assertSentCount(4);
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
        $fake->assertSentCount(1);

        // orgaMAX-geführte Zahlungen: push unzulässig.
        $this->connection->forceFill([
            'capabilities' => ['payments' => ['enabled' => true, 'leader' => 'orgamax']],
        ])->save();
        $entry3 = $this->makeEntry('payment.push', ['invoice_id' => 'inv-1', 'amount' => '5.00', 'date' => '2026-07-02'], 'p3');
        $this->expectException(RuntimeException::class);
        $dispatcher->dispatch($entry3);
    }

    public function test_expense_push_is_blocked_until_receipt_pilot_confirmed(): void {
        FakePluginHttp::fake([]);
        $entry = $this->makeEntry('expense.push', ['expense_id' => 5], 'e1');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageMatches('/blockiert|MVP-312/');
        app(OrgaMaxOutboxDispatcher::class)->dispatch($entry);
    }
}
