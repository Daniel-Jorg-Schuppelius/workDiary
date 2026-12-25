<?php
/*
 * Created on   : Thu Aug 20 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : LexofficeWebhookTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace Tests\Feature\Plugins;

use App\Models\Platform\PluginSetting;
use App\Plugins\Lexoffice\Exceptions\LexofficeApiException;
use App\Plugins\Lexoffice\Jobs\{SyncContactsJob, SyncVouchersJob};
use App\Plugins\Lexoffice\LexofficePlugin;
use App\Plugins\Lexoffice\Models\LexofficeWebhookDelivery;
use App\Plugins\Lexoffice\Services\LexofficeWebhookService;
use CommonToolkit\Helper\Data\CryptoHelper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Psr\Http\Message\RequestInterface;
use Tests\Concerns\{WithOrganization, WithPluginSecrets};
use Tests\Support\FakePluginHttp;
use Tests\TestCase;

/**
 * Lexoffice-Webhook-Empfang (Audit 2026-08, Welle 1.3): URL-Token-Auth,
 * Pflicht-Signaturprüfung, Persist-before-process-Dedup und
 * Impuls-Semantik (unique Sync-Jobs, nie Daten aus dem Payload).
 */
class LexofficeWebhookTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;
    use WithPluginSecrets;

    private const string SECRET = 'test-webhook-token-123456';

    /** Lexwares Beispiel (developers.lexware.io/webhookSignature/public), signiert mit dem Schlüssel der SDK. */
    private const string LEXWARE_SAMPLE = '{"organizationId":"5b46f90f-2783-489a-9019-1111ff968645","eventType":"contact.created","resourceId":"9bb7c7c5-c7f9-41c1-abf9-82023f08bc43","eventDate":"2018-07-03T17:11:21.348+02:00"}';

    private const string LEXWARE_SAMPLE_SIGNATURE = 'UYgOJSXMjHbX9kPv5bp9dVD1JR3s4+nqCeye0hhmyeTIY5WW8wZx+Lo7ZGCVVnwOwAuqUmBUg6GK'
        . 'dyoexP5NTbzvw1uQZ7Sy2mTDk0uDGUru8ZjJYhen2B9SExXK4HkGxkp+FcVqP+EtVcaitY/mmFcl'
        . 'SiXK++c4SFD1xT/mXwVCdismat93l+QCijQ9pMCS/BfDZmL7Yz/hmt/aBibtaE4qngrqNG0qV41T'
        . 'DGnAKOhjVeAcHjPnrlOVIW72KMSaR7r/fVz3DAfjTwHbpaY0xeQWwL2l0M2LY1TXEwNNEbvsjsag'
        . 'hnkwfMX1kL/R3qLAMnXEn1yYDcG7j/5jqhgPH/AxY8WDFkoXegFW9n0wv7CparKUupG9VEZoj9SE'
        . 'gYMMxK1Z5mHwGRy2amAxX49Jz7zaPPp7+UQ3EW2GtGNkVtn1xYEOnmVFeaWfXYU5vIpFUktSprjo'
        . 'gizYJHFvWjkpHsRcDlKZlNZ99fhfeiEHVGU9SXZSCBsXD81b3ln1qmS16Q18tGz7x9qdTydy9P2p'
        . '15C2rEvr83YKgr08qW5VplCCxrTzFZtYIxJdJZvFGFMIQJw6r0wFXMHqcQSPMX8c6O7H+tZaRCoU'
        . 'mveglRXAxTOYnT2e7RtIc6cM4pgI9C+0tciFhVImjsveEkJelmRKSuSGmi+jaTizP4Rfwc8e6Gs=';

    /** @var array{private_key: string, public_key: string}|null */
    private static ?array $signingKeys = null;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        $this->pluginSecret('lexoffice', ['api_key' => 'test-key']);
        Queue::fake();
    }

    /** @return array{private_key: string, public_key: string} */
    private static function signingKeys(): array {
        return self::$signingKeys ??= CryptoHelper::generateRsaKeyPair();
    }

    /**
     * Ohne `webhook_public_key` in `$extra` gilt ein Testschlüssel statt des Lexware-Schlüssels.
     *
     * @param array<string, mixed> $extra
     */
    private function enableLexoffice(array $extra = []): void {
        $this->pluginSecret('lexoffice', array_merge([
            'api_key' => 'lex-key',
            'webhook_secret' => self::SECRET,
            'webhook_public_key' => self::signingKeys()['public_key'],
        ], $extra));
    }

    /**
     * Signiert mit dem Testschlüssel, sofern keine Signatur mitgegeben ist.
     *
     * @param array<string, string>|string $payload
     * @return TestResponse<\Illuminate\Http\Response>
     */
    private function deliver(array|string $payload, string $token = self::SECRET, ?string $signature = null): TestResponse {
        $raw = is_string($payload) ? $payload : (string) json_encode($payload);
        $signature ??= CryptoHelper::rsaSign($raw, self::signingKeys()['private_key'], 'SHA512');

        return $this->call('POST', $this->url($token), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_LXO_SIGNATURE' => $signature], $raw);
    }

    /** @return array<string, string> */
    private function payload(string $eventType, string $resourceId = 'res-1'): array {
        return [
            'organizationId' => 'lex-org-1',
            'eventType' => $eventType,
            'resourceId' => $resourceId,
            'eventDate' => now()->toIso8601String(),
        ];
    }

    private function url(string $token = self::SECRET): string {
        return route('api.webhooks.lexoffice', ['organization' => $this->organization->id, 'token' => $token]);
    }

    public function test_voucher_event_queues_voucher_sync_and_records_delivery(): void {
        $this->enableLexoffice();

        $this->deliver($this->payload('voucher.changed'))
            ->assertOk()
            ->assertJson(['status' => 'queued']);

        Queue::assertPushed(SyncVouchersJob::class, 1);
        $this->assertDatabaseHas('lexoffice_webhook_deliveries', [
            'organization_id' => $this->organization->id,
            'event_type' => 'voucher.changed',
            'resource_id' => 'res-1',
        ]);
    }

    public function test_contact_and_payment_events_route_to_their_jobs(): void {
        $this->enableLexoffice();

        $this->deliver($this->payload('contact.changed', 'c-1'))->assertOk();
        $this->deliver($this->payload('payment.changed', 'p-1'))->assertOk();

        Queue::assertPushed(SyncContactsJob::class, 1);
        Queue::assertPushed(SyncVouchersJob::class, 1);
    }

    public function test_replay_is_deduplicated_before_processing(): void {
        $this->enableLexoffice();
        $payload = $this->payload('voucher.changed');

        $this->deliver($payload)->assertOk()->assertJson(['status' => 'queued']);
        $this->deliver($payload)->assertOk()->assertJson(['status' => 'duplicate']);

        Queue::assertPushed(SyncVouchersJob::class, 1);
        $this->assertSame(1, LexofficeWebhookDelivery::query()->count());
    }

    public function test_wrong_token_or_disabled_plugin_yields_404_without_traces(): void {
        $this->enableLexoffice();

        $this->deliver($this->payload('voucher.changed'), 'falsches-token')->assertNotFound();

        PluginSetting::query()->where('plugin_id', LexofficePlugin::ID)->update(['enabled' => false]);
        $this->deliver($this->payload('voucher.changed'))->assertNotFound();

        Queue::assertNothingPushed();
        $this->assertSame(0, LexofficeWebhookDelivery::query()->count());
    }

    /** Auch ohne eigenen Schlüssel: ohne gültige Lexware-Signatur wird nichts angenommen. */
    public function test_signature_is_mandatory_without_an_own_key(): void {
        $this->enableLexoffice(['webhook_public_key' => '']);
        $payload = $this->payload('voucher.changed');

        $this->postJson($this->url(), $payload)->assertForbidden()->assertJson(['status' => 'invalid_signature']);
        $this->deliver($payload, signature: base64_encode('falsch'))->assertForbidden();
        $this->deliver($payload, signature: 'kein base64!')->assertForbidden();
        $this->deliver($payload)->assertForbidden(); // Testschlüssel ist nicht der von Lexware

        Queue::assertNothingPushed();
        $this->assertSame(0, LexofficeWebhookDelivery::query()->count());
    }

    public function test_lexware_sample_is_accepted_with_the_bundled_key(): void {
        $this->enableLexoffice(['webhook_public_key' => '']);

        $this->deliver(self::LEXWARE_SAMPLE, signature: self::LEXWARE_SAMPLE_SIGNATURE)
            ->assertOk()
            ->assertJson(['status' => 'queued']);

        Queue::assertPushed(SyncContactsJob::class, 1);
        $this->assertDatabaseHas('lexoffice_webhook_deliveries', [
            'organization_id' => $this->organization->id,
            'event_type' => 'contact.created',
            'resource_id' => '9bb7c7c5-c7f9-41c1-abf9-82023f08bc43',
        ]);
    }

    /** Ein eigener Schlüssel ersetzt den Lexware-Schlüssel, statt ihn zu ergänzen. */
    public function test_own_key_replaces_the_bundled_one(): void {
        $this->enableLexoffice();

        $this->deliver(self::LEXWARE_SAMPLE, signature: self::LEXWARE_SAMPLE_SIGNATURE)->assertForbidden();
        $this->deliver(self::LEXWARE_SAMPLE)->assertOk();

        Queue::assertPushed(SyncContactsJob::class, 1);
    }

    public function test_body_changed_after_signing_is_rejected(): void {
        $this->enableLexoffice();
        $signed = (string) json_encode($this->payload('voucher.changed'));
        $signature = CryptoHelper::rsaSign($signed, self::signingKeys()['private_key'], 'SHA512');

        $this->deliver(str_replace('voucher.changed', 'contact.changed', $signed), signature: $signature)->assertForbidden();
        $this->deliver((string) json_encode($this->payload('voucher.changed'), JSON_PRETTY_PRINT), signature: $signature)->assertForbidden();

        Queue::assertNothingPushed();
    }

    public function test_unknown_event_is_recorded_but_queues_nothing(): void {
        $this->enableLexoffice();

        $this->deliver($this->payload('invoice.created'))->assertOk();

        Queue::assertNothingPushed();
        $this->assertDatabaseHas('lexoffice_webhook_deliveries', ['event_type' => 'invoice.created']);
    }

    public function test_signed_but_unreadable_body_is_recorded_without_impulse(): void {
        $this->enableLexoffice();

        $this->deliver('kein json')->assertOk();
        $this->deliver('{"eventType":"voucher.changed","eventDate":"kaputt"}')->assertOk();

        Queue::assertNothingPushed();
        $this->assertSame(2, LexofficeWebhookDelivery::query()->whereNull('event_type')->count());
    }

    public function test_webhooks_command_generates_secret_and_creates_subscriptions(): void {
        $this->pluginSecret('lexoffice', ['api_key' => 'lex-key']);

        $fake = $this->fakeSubscriptions();

        $this->artisan('lexoffice:webhooks', ['--organization' => $this->organization->id])
            ->assertExitCode(0);
        $this->assertCount(count(LexofficeWebhookService::EVENTS), array_filter($fake->recorded(), static fn (array $entry): bool => $entry['request']->getMethod() === 'POST'));

        $setting = PluginSetting::query()
            ->where('organization_id', $this->organization->id)
            ->where('plugin_id', LexofficePlugin::ID)
            ->firstOrFail();
        $this->assertNotSame('', (string) ($setting->settings['webhook_secret'] ?? ''));
    }

    /**
     * Abo-Liste, Anlegen (201) und Löschen (204) wie die Lexware-API.
     *
     * @param  list<array<string, string>>  $content
     */
    private function fakeSubscriptions(array $content = []): FakePluginHttp {
        return FakePluginHttp::fake([
            'https://api.lexware.io/v1/event-subscriptions*' => static fn (RequestInterface $request) => match ($request->getMethod()) {
                'POST' => FakePluginHttp::response(['id' => 'sub-new', 'resourceUri' => 'https://api.lexware.io/v1/event-subscriptions/sub-new', 'version' => 0], 201),
                'DELETE' => FakePluginHttp::response(null, 204),
                default => FakePluginHttp::response(['content' => $content]),
            },
        ]);
    }

    public function test_ensure_subscriptions_sends_event_type_and_callback_for_missing_events_only(): void {
        $callback = 'https://workdiary.test/api/webhooks/lexoffice/7/token';
        $fake = $this->fakeSubscriptions([
            ['subscriptionId' => 'sub-1', 'eventType' => 'contact.created', 'callbackUrl' => $callback],
            ['subscriptionId' => 'sub-9', 'eventType' => 'contact.changed', 'callbackUrl' => 'https://fremd.test/hook'],
        ]);

        $result = (new LexofficeWebhookService($this->organization->id))->ensureSubscriptions($callback);

        $this->assertSame(['created' => 4, 'existing' => 1], $result);
        $posted = [];
        foreach ($fake->recorded() as $entry) {
            if ($entry['request']->getMethod() === 'POST') {
                $this->assertSame('https://api.lexware.io/v1/event-subscriptions', (string) $entry['request']->getUri());
                $posted[] = json_decode((string) $entry['request']->getBody(), true);
            }
        }
        $this->assertSame([
            ['eventType' => 'contact.changed', 'callbackUrl' => $callback],
            ['eventType' => 'voucher.created', 'callbackUrl' => $callback],
            ['eventType' => 'voucher.changed', 'callbackUrl' => $callback],
            ['eventType' => 'payment.changed', 'callbackUrl' => $callback],
        ], $posted);
    }

    public function test_remove_subscriptions_deletes_only_the_own_callback(): void {
        $callback = 'https://workdiary.test/api/webhooks/lexoffice/7/token';
        $fake = $this->fakeSubscriptions([
            ['subscriptionId' => 'sub-1', 'eventType' => 'contact.created', 'callbackUrl' => $callback],
            ['subscriptionId' => 'sub-2', 'eventType' => 'payment.changed', 'callbackUrl' => $callback],
            ['subscriptionId' => 'sub-9', 'eventType' => 'contact.changed', 'callbackUrl' => 'https://fremd.test/hook'],
        ]);

        $this->assertSame(2, (new LexofficeWebhookService($this->organization->id))->removeSubscriptions($callback));

        $deleted = array_values(array_map(
            static fn (array $entry): string => (string) $entry['request']->getUri(),
            array_filter($fake->recorded(), static fn (array $entry): bool => $entry['request']->getMethod() === 'DELETE'),
        ));
        $this->assertSame(['https://api.lexware.io/v1/event-subscriptions/sub-1', 'https://api.lexware.io/v1/event-subscriptions/sub-2'], $deleted);
    }

    /** Ein fremdes Abo mit einer Ereignisart, die das SDK-Enum nicht kennt, darf die Liste nicht brechen. */
    public function test_foreign_subscription_with_an_unknown_event_type_does_not_break_the_list(): void {
        $callback = 'https://workdiary.test/api/webhooks/lexoffice/7/token';
        $this->fakeSubscriptions([
            ['subscriptionId' => 'sub-7', 'eventType' => 'delivery-note.status.changed', 'callbackUrl' => 'https://fremd.test/hook'],
            ['subscriptionId' => 'sub-1', 'eventType' => 'contact.created', 'callbackUrl' => $callback],
        ]);

        $result = (new LexofficeWebhookService($this->organization->id))->ensureSubscriptions($callback);

        $this->assertSame(['created' => 4, 'existing' => 1], $result);
    }

    /**
     * EventSubscriptionsEndpoint::list(): `GET /event-subscriptions`. Eine Art, die das
     * SDK-Enum nicht kennt, liest es als null — das Abo bleibt mit leerem Typ in der Liste.
     */
    public function test_subscriptions_are_listed_through_the_sdk(): void {
        $fake = $this->fakeSubscriptions([
            ['subscriptionId' => 'sub-7', 'organizationId' => 'aa11bb22-cc33-4d44-8e55-ff6677889900', 'createdDate' => '2026-10-01T10:00:00.000+02:00', 'eventType' => 'delivery-note.status.changed', 'callbackUrl' => 'https://fremd.test/hook'],
            ['subscriptionId' => 'sub-8', 'eventType' => 'something.new', 'callbackUrl' => 'https://fremd.test/new'],
        ]);

        $this->assertSame([
            ['id' => 'sub-7', 'eventType' => 'delivery-note.status.changed', 'callbackUrl' => 'https://fremd.test/hook'],
            ['id' => 'sub-8', 'eventType' => 'something.new', 'callbackUrl' => 'https://fremd.test/new'],
        ], (new LexofficeWebhookService($this->organization->id))->subscriptions());
        $this->assertSame(['GET https://api.lexware.io/v1/event-subscriptions'], array_map(
            static fn (array $entry): string => $entry['request']->getMethod() . ' ' . $entry['request']->getUri(),
            $fake->recorded(),
        ));
    }

    public function test_subscription_errors_keep_the_http_status(): void {
        FakePluginHttp::fake(['https://api.lexware.io/v1/event-subscriptions' => FakePluginHttp::response(['message' => 'Unauthorized'], 401)]);

        try {
            (new LexofficeWebhookService($this->organization->id))->subscriptions();
            $this->fail('401 muss durchschlagen.');
        } catch (LexofficeApiException $e) {
            $this->assertSame('Lexoffice: Event-Subscriptions nicht abrufbar (HTTP 401).', $e->getMessage());
            $this->assertSame(401, $e->getCode());
        }
    }
}
