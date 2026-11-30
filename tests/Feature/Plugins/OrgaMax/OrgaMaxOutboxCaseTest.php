<?php
/*
 * Created on   : Mon Nov 30 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : OrgaMaxOutboxCaseTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace Tests\Feature\Plugins\OrgaMax;

use App\Enums\Integration\{IntegrationInboxStatus, IntegrationOutboxStatus};
use App\Jobs\Integration\IntegrationOutboxDeliveryJob;
use App\Models\Audit\AuditLog;
use App\Models\Integration\{ExternalReference, IntegrationInboxItem, IntegrationOutboxEntry};
use App\Models\Platform\{Organization, User};
use App\Plugins\OrgaMax\Enums\OrgaMaxConnectionStatus;
use App\Plugins\OrgaMax\Models\OrgaMaxConnection;
use App\Plugins\OrgaMax\OrgaMaxPlugin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Psr\Http\Message\RequestInterface;
use Tests\Concerns\WithOrganization;
use Tests\Support\FakePluginHttp;
use Tests\TestCase;

/**
 * MVP-1878: Ein orgaMAX-Vorgang mit unklarem Ausgang lässt sich am Fall im
 * Integrations-Eingang neu prüfen und von Hand entscheiden.
 */
class OrgaMaxOutboxCaseTest extends TestCase {
    use OrgaMaxApiResponses;
    use RefreshDatabase;
    use WithOrganization;

    private User $admin;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        $this->admin = User::factory()->admin()->create(['organization_id' => $this->organization->id]);
        $this->actingAs($this->admin);
        $this->connectOrgaMax($this->organization);
        Carbon::setTestNow('2026-07-01 10:00:00');
    }

    protected function tearDown(): void {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_recheck_closes_the_case_when_orgamax_names_the_invoice(): void {
        $fake = FakePluginHttp::fake([
            'https://api.orgamax.de/openapi/order/77/invoice*' => FakePluginHttp::response(['message' => 'boom'], 500),
            'https://api.orgamax.de/openapi/order*search=*' => self::listResponse([['id' => 77, 'number' => 'AB-2026-77', 'state' => 'accept', 'invoiceId' => '509']]),
            'https://api.orgamax.de/openapi/order/77' => self::itemResponse(['id' => 77, 'number' => 'AB-2026-77', 'state' => 'accept']),
        ]);
        [$entry, $case] = $this->standingConversion();

        $this->get(route('admin.integration.inbox', ['plugin' => OrgaMaxPlugin::ID]))
            ->assertOk()
            ->assertSee('Erneut prüfen')
            ->assertSee('Als ausgeführt markieren')
            ->assertSee('Nicht ausgeführt – erneut senden')
            ->assertDontSee('Remote übernehmen');

        // Innerhalb der Frist kann die Antwort noch kommen: der Fall bleibt offen.
        $this->post(route('admin.orgamax.outbox-cases.recheck', $case))->assertRedirect()->assertSessionHas('error');
        $this->assertTrue($case->refresh()->isOpen());

        Carbon::setTestNow('2026-07-01 10:05:00');
        $this->post(route('admin.orgamax.outbox-cases.recheck', $case))->assertRedirect()->assertSessionHas('success');

        $this->assertSame(IntegrationInboxStatus::ResolvedRemote, $case->refresh()->status);
        $this->assertSame(IntegrationOutboxStatus::Confirmed, $entry->refresh()->status);
        $marker = $this->marker();
        $this->assertSame('509', $marker->payload['invoice_id'] ?? null);
        $this->assertArrayNotHasKey('state', $marker->payload);
        $this->assertSame(1, $this->sentTo($fake, 'POST', '/order/77/invoice'));
        $this->assertSame(['unclear', 'executed'], AuditLog::query()->where('event', 'orgamax_outbox_rechecked')->orderBy('id')->get()->map(fn (AuditLog $log): string => (string) ($log->changes['outcome'] ?? ''))->all());
    }

    public function test_recheck_reports_not_executed_and_resend_sends_once_more(): void {
        $fake = FakePluginHttp::fake([
            'https://api.orgamax.de/openapi/order/77/invoice*' => [
                FakePluginHttp::response(['message' => 'boom'], 502),
                self::itemResponse(['invoice' => ['id' => 509, 'number' => 'RE-2026-009', 'state' => 'draft'], 'order' => ['id' => 77, 'number' => 'AB-2026-77', 'state' => 'accept']]),
            ],
            'https://api.orgamax.de/openapi/order*search=*' => self::listResponse([['id' => 77, 'number' => 'AB-2026-77', 'state' => 'accept']]),
            'https://api.orgamax.de/openapi/order/77' => self::itemResponse(['id' => 77, 'number' => 'AB-2026-77', 'state' => 'accept']),
        ]);
        [$entry, $case] = $this->standingConversion();
        Carbon::setTestNow('2026-07-01 10:05:00');

        // Die Prüfung sendet nicht: sie meldet nur, dass orgaMAX keine Rechnung nennt.
        $this->post(route('admin.orgamax.outbox-cases.recheck', $case))->assertRedirect()->assertSessionHas('warning');
        $this->assertTrue($case->refresh()->isOpen());
        $this->assertSame('sending', $this->marker()->payload['state'] ?? null);
        $this->assertSame(1, $this->sentTo($fake, 'POST', '/order/77/invoice'));

        $this->post(route('admin.orgamax.outbox-cases.resend', $case))->assertRedirect()->assertSessionHas('success');

        $this->assertSame(2, $this->sentTo($fake, 'POST', '/order/77/invoice'));
        $this->assertSame(IntegrationOutboxStatus::Confirmed, $entry->refresh()->status);
        $this->assertSame('RE-2026-009', $this->marker()->payload['invoice_number'] ?? null);
        // Der Fall schließt sich mit der Bestätigung der Zustellung.
        $this->assertSame(IntegrationInboxStatus::ResolvedLocal, $case->refresh()->status);
        $this->assertSame(1, AuditLog::query()->where('event', 'orgamax_outbox_marked_not_executed')->count());
    }

    public function test_conversion_is_marked_executed_only_with_the_invoice_number(): void {
        $fake = FakePluginHttp::fake([
            'https://api.orgamax.de/openapi/order/77/invoice*' => FakePluginHttp::response(['message' => 'boom'], 500),
        ]);
        [$entry, $case] = $this->standingConversion();

        $this->get(route('admin.orgamax.outbox-cases.executed', $case))->assertOk()->assertSee('name="invoice_number"', false);
        $this->post(route('admin.orgamax.outbox-cases.executed.store', $case), ['invoice_number' => ' '])->assertSessionHasErrors('invoice_number');
        $this->assertTrue($case->refresh()->isOpen());

        $this->post(route('admin.orgamax.outbox-cases.executed.store', $case), ['invoice_number' => 'RE-2026-009'])
            ->assertRedirect(route('admin.integration.inbox', ['plugin' => OrgaMaxPlugin::ID]))
            ->assertSessionHas('success');

        $marker = $this->marker();
        $this->assertSame('RE-2026-009', $marker->payload['invoice_number'] ?? null);
        $this->assertTrue($marker->payload['decided_manually'] ?? false);
        $this->assertArrayNotHasKey('state', $marker->payload);
        $this->assertSame(IntegrationOutboxStatus::Confirmed, $entry->refresh()->status);
        $this->assertSame(IntegrationInboxStatus::ResolvedLocal, $case->refresh()->status);
        $log = AuditLog::query()->where('event', 'orgamax_outbox_marked_executed')->sole();
        $this->assertSame('RE-2026-009', $log->changes['invoice_number'] ?? null);
        $this->assertSame($this->admin->id, $log->user_id);
        // Nichts ging ein zweites Mal hinaus, und „Umwandeln“ findet den bestätigten Merker.
        $this->assertSame(1, $this->sentTo($fake, 'POST', '/order/77/invoice'));
    }

    public function test_payment_is_marked_executed_only_with_confirmation(): void {
        FakePluginHttp::fake([
            'https://api.orgamax.de/openapi/invoice/inv-1/payment*' => FakePluginHttp::response(['message' => 'boom'], 500),
            'https://api.orgamax.de/openapi/invoice/inv-1' => self::itemResponse(['id' => 1, 'number' => 'RE-1', 'outstandingAmount' => 119.0]),
        ]);
        $entry = $this->makeEntry('payment.push', ['invoice_id' => 'inv-1', 'amount' => '119.00', 'date' => '2026-07-01'], 'orgamax:payment:1:inv-1:119.00:2026-07-01');
        IntegrationOutboxDeliveryJob::dispatchSync($entry->id);
        $case = $this->caseOf($entry);

        $this->get(route('admin.orgamax.outbox-cases.executed', $case))->assertOk()->assertSee('name="confirmed"', false);
        $this->post(route('admin.orgamax.outbox-cases.executed.store', $case), ['confirmed' => '0'])->assertSessionHasErrors('confirmed');
        $this->post(route('admin.orgamax.outbox-cases.executed.store', $case), ['confirmed' => '1'])->assertSessionHas('success');

        $this->assertSame(IntegrationOutboxStatus::Confirmed, $entry->refresh()->status);
        $this->assertFalse($case->refresh()->isOpen());
        $this->assertArrayNotHasKey('state', ExternalReference::query()->where('external_type', 'orgamax_payment')->sole()->payload);
    }

    /** Eine klare Ablehnung hinterlässt keinen Merker: nichts nachzufragen, nur erneut senden. */
    public function test_rejected_conversion_offers_only_resend(): void {
        $fake = FakePluginHttp::fake([
            'https://api.orgamax.de/openapi/order/77/invoice*' => [
                FakePluginHttp::response(['message' => 'not found'], 404),
                self::itemResponse(['invoice' => ['id' => 509, 'number' => 'RE-2026-009', 'state' => 'draft'], 'order' => ['id' => 77, 'number' => 'AB-2026-77', 'state' => 'accept']]),
            ],
        ]);
        $entry = $this->makeEntry('invoice.convert', ['order_id' => '77'], 'orgamax:convert:1:77');
        IntegrationOutboxDeliveryJob::dispatchSync($entry->id);
        $case = $this->caseOf($entry);
        $this->assertSame(0, ExternalReference::query()->where('external_type', 'orgamax_converted_invoice')->count());

        $this->get(route('admin.integration.inbox', ['plugin' => OrgaMaxPlugin::ID]))
            ->assertOk()
            ->assertSee('Erneut senden')
            ->assertDontSee('Erneut prüfen')
            ->assertDontSee('Als ausgeführt markieren');
        $this->get(route('admin.orgamax.outbox-cases.executed', $case))->assertStatus(422);

        $this->post(route('admin.orgamax.outbox-cases.resend', $case))->assertRedirect()->assertSessionHas('success');
        $this->assertSame(2, $this->sentTo($fake, 'POST', '/order/77/invoice'));
        $this->assertSame(IntegrationOutboxStatus::Confirmed, $entry->refresh()->status);
        $this->assertFalse($case->refresh()->isOpen());
        $this->assertSame(1, AuditLog::query()->where('event', 'orgamax_outbox_resent')->count());
    }

    public function test_resend_that_fails_again_keeps_the_case_open(): void {
        $fake = FakePluginHttp::fake([
            'https://api.orgamax.de/openapi/order/77/invoice*' => FakePluginHttp::response(['message' => 'boom'], 500),
        ]);
        [$entry, $case] = $this->standingConversion();

        $this->post(route('admin.orgamax.outbox-cases.resend', $case))->assertRedirect()->assertSessionHas('error');

        $this->assertSame(2, $this->sentTo($fake, 'POST', '/order/77/invoice'));
        $this->assertSame(IntegrationOutboxStatus::CompensationRequired, $entry->refresh()->status);
        $this->assertTrue($case->refresh()->isOpen());
        $this->assertSame('sending', $this->marker()->payload['state'] ?? null);
    }

    public function test_decisions_need_the_right_of_the_action_and_the_own_organization(): void {
        $fake = FakePluginHttp::fake([
            'https://api.orgamax.de/openapi/order/77/invoice*' => FakePluginHttp::response(['message' => 'boom'], 500),
        ]);
        [$entry, $case] = $this->standingConversion();

        $plain = User::factory()->user()->create(['organization_id' => $this->organization->id]);
        $this->actingAs($plain);
        $this->post(route('admin.orgamax.outbox-cases.recheck', $case))->assertForbidden();
        $this->post(route('admin.orgamax.outbox-cases.resend', $case))->assertForbidden();
        $this->post(route('admin.orgamax.outbox-cases.executed.store', $case), ['invoice_number' => 'RE-1'])->assertForbidden();

        $foreign = Organization::factory()->create();
        $this->actingAs(User::factory()->admin()->create(['organization_id' => $foreign->id]));
        $this->post(route('admin.orgamax.outbox-cases.resend', $case))->assertNotFound();
        $this->post(route('admin.orgamax.outbox-cases.executed.store', $case), ['invoice_number' => 'RE-1'])->assertNotFound();

        $this->assertSame('sending', $this->marker()->payload['state'] ?? null);
        $this->assertSame(IntegrationOutboxStatus::CompensationRequired, $entry->refresh()->status);
        $this->assertTrue(IntegrationInboxItem::query()->withoutGlobalScopes()->findOrFail($case->id)->isOpen());
        $this->assertSame(1, $this->sentTo($fake, 'POST', '/order/77/invoice'));
    }

    /** @return array{0: IntegrationOutboxEntry, 1: IntegrationInboxItem} */
    private function standingConversion(): array {
        $entry = $this->makeEntry('invoice.convert', ['order_id' => '77'], 'orgamax:convert:1:77');
        // Ohne Queue-Wiederholung (sync) kompensiert der Job sofort.
        IntegrationOutboxDeliveryJob::dispatchSync($entry->id);
        $this->assertSame('sending', $this->marker()->payload['state'] ?? null);

        return [$entry, $this->caseOf($entry)];
    }

    private function caseOf(IntegrationOutboxEntry $entry): IntegrationInboxItem {
        return IntegrationInboxItem::query()->withoutGlobalScopes()
            ->where('dedupe_key', IntegrationInboxItem::DEDUPE_OUTBOX_FAILED . $entry->idempotency_key)
            ->sole();
    }

    private function marker(): ExternalReference {
        return ExternalReference::query()->withoutGlobalScopes()->where('external_type', 'orgamax_converted_invoice')->sole();
    }

    /** @param array<string, mixed> $payload */
    private function makeEntry(string $operation, array $payload, string $key): IntegrationOutboxEntry {
        return IntegrationOutboxEntry::create([
            'organization_id' => $this->organization->id,
            'plugin_id' => OrgaMaxPlugin::ID,
            'operation' => $operation,
            'payload' => $payload,
            'idempotency_key' => $key,
            'status' => IntegrationOutboxStatus::Pending->value,
            'attempts' => 0,
        ]);
    }

    private function connectOrgaMax(Organization $organization): void {
        OrgaMaxConnection::create([
            'organization_id' => $organization->id,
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

    private function sentTo(FakePluginHttp $fake, string $method, string $pathSuffix): int {
        return count(array_filter($fake->recorded(), static fn (array $call): bool => $call['request'] instanceof RequestInterface
            && $call['request']->getMethod() === $method
            && str_ends_with(rtrim($call['request']->getUri()->getPath(), '/'), $pathSuffix)));
    }
}
