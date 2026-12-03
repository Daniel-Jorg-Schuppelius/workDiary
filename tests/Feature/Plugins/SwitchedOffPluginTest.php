<?php
/*
 * Created on   : Wed Dec 02 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SwitchedOffPluginTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Plugins;

use App\Contracts\Integration\IntegrationOutboxDispatcher;
use App\Enums\CloudIntake\{CloudIntakeProvider, CloudIntakeRouteTarget};
use App\Enums\Integration\IntegrationOutboxStatus;
use App\Enums\Shipping\ShipmentStatus;
use App\Jobs\Integration\IntegrationOutboxDeliveryJob;
use App\Models\CloudIntake\{CloudDocumentConnection, CloudDocumentRoute};
use App\Models\Integration\{IntegrationInboxItem, IntegrationOutboxEntry};
use App\Models\Mail\EmailConnection;
use App\Models\Platform\{PluginSetting, User};
use App\Models\Project\{Project, Task};
use App\Models\Shipping\{CarrierConnection, Shipment};
use App\Plugins\Msgraph\Jobs\MsgraphMailWakeJob;
use App\Plugins\Msgraph\MsgraphPlugin;
use App\Plugins\Support\Intake\{IntakeChangePage, IntakeItem};
use App\Plugins\Todoist\Enums\{TodoistConnectionStatus, TodoistProjectLinkStatus};
use App\Plugins\Todoist\Models\{TodoistConnection, TodoistProjectLink};
use App\Plugins\Todoist\TodoistPlugin;
use App\Services\CloudIntake\{CloudIntakeRunner, IntakeWakeSignal};
use App\Services\Integration\{IntegrationOutboxDispatcherResolver, IntegrationOutboxService};
use App\Services\Mail\{MailIntakeService, MailboxCursor, MailboxPoller, MailboxTransports, ParsedMessage, TransportSelectingMailboxGateway};
use App\Services\Shipping\ShippingProviderRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\Concerns\WithOrganization;
use Tests\Support\{FakeIntakeAdapter, FakeMailboxGateway, FakeShippingProvider};
use Tests\TestCase;

/**
 * Ein ausdrücklich abgeschaltetes Plugin holt und sendet nichts; nach dem Einschalten
 * geht es am alten Stand weiter (MVP-1931).
 */
final class SwitchedOffPluginTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $admin;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        app()->instance('currentOrganization', $this->organization);
        $this->admin = User::factory()->admin()->create(['organization_id' => $this->organization->id]);
    }

    private function toggle(string $pluginId, bool $enabled): void {
        PluginSetting::query()->updateOrCreate(['organization_id' => $this->organization->id, 'plugin_id' => $pluginId], ['enabled' => $enabled]);
    }

    /** @param array<string, mixed> $attributes */
    private function cloud(CloudIntakeProvider $provider, array $attributes = []): CloudDocumentConnection {
        $connection = CloudDocumentConnection::factory()->active()->create($attributes + [
            'organization_id' => $this->organization->id, 'created_by_user_id' => $this->admin->id, 'provider' => $provider, 'checkpoint' => 'cp-0',
        ]);
        CloudDocumentRoute::factory()->create([
            'organization_id' => $this->organization->id, 'connection_id' => $connection->id, 'path_pattern' => 'Dokumente/**', 'target' => CloudIntakeRouteTarget::Document,
        ]);

        return $connection;
    }

    public function test_the_cloud_intake_waits_and_continues_at_its_checkpoint(): void {
        foreach (CloudIntakeProvider::cases() as $provider) {
            $connection = $this->cloud($provider);
            $adapter = new FakeIntakeAdapter();
            $adapter->pages = [new IntakeChangePage([new IntakeItem(itemId: 'f-' . $provider->value, path: 'Dokumente/a.pdf', name: 'a.pdf', revision: 'r1', size: 10)], [], 'cp-1', false)];
            $adapter->contents = ['f-' . $provider->value => '%PDF-1.4 ' . $provider->value];
            $runner = app(CloudIntakeRunner::class);

            $this->toggle($provider->pluginId(), false);
            $this->assertSame('switched_off', $runner->run($connection, $adapter)['status']);
            $fresh = $connection->fresh();
            $this->assertSame([[], 'cp-0', null, null], [$adapter->seenCheckpoints, $fresh?->checkpoint, $fresh?->last_run_at, $fresh?->last_error], $provider->value);

            $this->toggle($provider->pluginId(), true);
            $this->assertSame(1, $runner->run($connection->refresh(), $adapter)['imported'], $provider->value);
            $this->assertSame([['cp-0'], 'cp-1'], [$adapter->seenCheckpoints, $connection->fresh()?->checkpoint]);
        }
    }

    /** Geplanter Lauf und Weckruf enden ohne Fehler, auch wenn eine Verbindung steht. */
    public function test_the_commands_report_no_failure(): void {
        $connection = $this->cloud(CloudIntakeProvider::Dropbox);
        $this->toggle('dropbox', false);
        app(IntakeWakeSignal::class)->signal((int) $connection->id);

        $this->artisan('cloud-intake:wake')->assertSuccessful();
        $this->artisan('cloud-intake:sync')->assertSuccessful();
        $this->assertNull($connection->fresh()?->last_error);
    }

    /** MVP-1940: Die Oberfläche nennt den Grund, statt den Abruf zu versuchen oder einen Start zu melden. */
    public function test_preview_and_mailbox_name_the_switched_off_plugin(): void {
        $connection = $this->cloud(CloudIntakeProvider::Dropbox);
        $this->toggle('dropbox', false);
        $this->actingAs($this->admin)->post(route('admin.cloud-intake.preview', $connection))
            ->assertSessionHas('error', fn (string $message): bool => str_contains($message, 'Dropbox'));

        Queue::fake();
        EmailConnection::query()->create(['organization_id' => $this->organization->id, 'name' => 'Post', 'transport' => MsgraphPlugin::MAIL_TRANSPORT, 'mailbox' => 'INBOX', 'active' => true]);
        $this->toggle(MsgraphPlugin::ID, false);
        $this->actingAs($this->admin)->post(route('admin.mail.poll'))->assertSessionHas('warning')->assertSessionMissing('success');

        $this->toggle(MsgraphPlugin::ID, true);
        $this->actingAs($this->admin)->post(route('admin.mail.poll'))->assertSessionHas('success');
    }

    public function test_cloud_webhooks_wake_nothing(): void {
        config(['plugins.dropbox.client_secret' => 'app-secret']);
        $dropbox = $this->cloud(CloudIntakeProvider::Dropbox, ['external_account_id' => 'dbid:1']);
        $google = $this->cloud(CloudIntakeProvider::Google, ['subscription_id' => 'kanal', 'webhook_secret' => 'geheim']);
        $microsoft = $this->cloud(CloudIntakeProvider::Microsoft, ['subscription_id' => 'sub', 'webhook_secret' => 'zustand']);
        $call = function (): void {
            $body = json_encode(['list_folder' => ['accounts' => ['dbid:1']]], JSON_THROW_ON_ERROR);
            $this->call('POST', '/api/webhooks/dropbox', server: [
                'CONTENT_TYPE' => 'application/json', 'HTTP_X_DROPBOX_SIGNATURE' => hash_hmac('sha256', $body, 'app-secret'),
            ], content: $body)->assertOk();
            $this->postJson('/api/webhooks/google-drive', [], ['X-Goog-Channel-ID' => 'kanal', 'X-Goog-Channel-Token' => 'geheim'])->assertOk();
            $this->postJson('/api/webhooks/msgraph-intake', ['value' => [['subscriptionId' => 'sub', 'clientState' => 'zustand']]])->assertStatus(202);
        };
        $woken = static fn (): array => array_map(
            static fn (CloudDocumentConnection $connection): bool => app(IntakeWakeSignal::class)->consume((int) $connection->id),
            [$dropbox, $google, $microsoft],
        );

        foreach (['dropbox', 'google-drive', 'msgraph'] as $plugin) {
            $this->toggle($plugin, false);
        }
        $call();
        $this->assertSame([false, false, false], $woken());

        foreach (['dropbox', 'google-drive', 'msgraph'] as $plugin) {
            $this->toggle($plugin, true);
        }
        $call();
        $this->assertSame([true, true, true], $woken());
    }

    public function test_the_microsoft_mailbox_waits_and_catches_up(): void {
        $mailbox = EmailConnection::query()->create([
            'organization_id' => $this->organization->id, 'name' => 'Support', 'transport' => MsgraphPlugin::MAIL_TRANSPORT,
            'mailbox_address' => 'support@example.com', 'folder' => 'INBOX', 'active' => true,
        ]);
        $gateway = new FakeMailboxGateway([new ParsedMessage(messageId: '<m1@x>', uid: 1, fromEmail: 'a@extern.test', fromName: 'A', subject: 'Mail', body: 'Text', receivedAt: Carbon::parse('2026-10-01 09:00:00'))]);
        $poller = new MailboxPoller($gateway, app(MailIntakeService::class), app(MailboxTransports::class));

        $this->toggle(MsgraphPlugin::ID, false);
        $this->assertSame('switched_off', $poller->poll($this->organization, $mailbox)['status']);
        $fresh = $mailbox->fresh();
        $this->assertSame([[], null, null], [$gateway->cursors, $fresh?->last_polled_at, $fresh?->last_error]);
        $this->artisan('mail:poll')->assertSuccessful();
        try {
            app(TransportSelectingMailboxGateway::class)->folders($mailbox);
            $this->fail('Der Ordnerabruf hätte abgewiesen werden müssen.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('abgeschaltet', $e->getMessage());
        }
        // Ein noch wartender Auftrag aus der Zeit davor ruft ebenfalls nicht ab.
        app()->instance(MailboxPoller::class, $poller);
        (new MsgraphMailWakeJob($this->organization->id, $mailbox->id))->handle($poller);
        $this->assertSame([], $gateway->cursors);

        $this->toggle(MsgraphPlugin::ID, true);
        $this->assertSame(['ok', 1], array_values(array_intersect_key($poller->poll($this->organization, $mailbox->refresh()), ['status' => 1, 'processed' => 1])));
        $this->assertSame(1, MailboxCursor::of($mailbox->refresh())->lastUid);
    }

    public function test_the_mailbox_webhook_starts_no_job(): void {
        Queue::fake();
        EmailConnection::query()->create([
            'organization_id' => $this->organization->id, 'name' => 'Support', 'transport' => MsgraphPlugin::MAIL_TRANSPORT, 'mailbox_address' => 'support@example.com', 'folder' => 'INBOX', 'active' => true,
        ])->forceFill(['subscription_id' => 'sub-mail', 'webhook_secret' => 'sec-mail'])->save();
        $this->toggle(MsgraphPlugin::ID, false);

        $this->postJson('/api/webhooks/msgraph', ['value' => [['subscriptionId' => 'sub-mail', 'clientState' => 'sec-mail']]])->assertStatus(202);

        Queue::assertNothingPushed();
    }

    /** Vor dem Abschalten eingereiht: Es geht nichts hinaus, der Vorgang bleibt sichtbar und lässt sich später senden. */
    public function test_a_queued_transfer_is_not_sent(): void {
        $dispatcher = new class implements IntegrationOutboxDispatcher {
            public int $sent = 0;

            public function pluginId(): string {
                return 'fake-off';
            }

            public function dispatch(IntegrationOutboxEntry $entry): bool {
                $this->sent++;

                return true;
            }
        };
        app(IntegrationOutboxDispatcherResolver::class)->register($dispatcher);
        Queue::fake();
        $outbox = app(IntegrationOutboxService::class);
        $entry = $outbox->enqueue($this->organization->id, 'fake-off', 'demo.op', [], 'off:1');
        $this->toggle('fake-off', false);

        $job = new IntegrationOutboxDeliveryJob($entry->id);
        try {
            $job->handle($outbox, app(IntegrationOutboxDispatcherResolver::class));
        } catch (\Throwable $e) {
            $job->failed($e);
        }
        $this->assertSame(0, $dispatcher->sent);
        $this->assertNotSame(IntegrationOutboxStatus::Confirmed, $entry->refresh()->status);
        $case = IntegrationInboxItem::query()->where('plugin_id', 'fake-off')->sole();
        $this->assertTrue($case->isOutboxFailure());
        $this->assertFalse($case->outboxOutcomeUnclear(), 'sicher nicht ausgeführt');
    }

    /** Wie eine pausierte Verbindung: Eine Änderung reiht nichts ein, der Abgleich nach dem Einschalten gleicht ab. */
    public function test_task_changes_queue_no_export(): void {
        Queue::fake();
        TodoistConnection::query()->create(['organization_id' => $this->organization->id, 'access_token' => 'x', 'status' => TodoistConnectionStatus::Active]);
        $project = Project::factory()->create(['organization_id' => $this->organization->id]);
        TodoistProjectLink::query()->create([
            'organization_id' => $this->organization->id, 'todoist_project_id' => 'p1', 'todoist_project_name' => 'P', 'target_kind' => TodoistProjectLink::KIND_PROJECT,
            'project_id' => $project->id, 'sync_mode' => TodoistProjectLink::MODE_BIDIRECTIONAL, 'status' => TodoistProjectLinkStatus::Active,
        ]);

        $this->toggle(TodoistPlugin::ID, false);
        Task::factory()->create(['organization_id' => $this->organization->id, 'project_id' => $project->id]);
        $this->assertSame(0, IntegrationOutboxEntry::query()->count());

        $this->toggle(TodoistPlugin::ID, true);
        Task::factory()->create(['organization_id' => $this->organization->id, 'project_id' => $project->id]);
        $this->assertSame(1, IntegrationOutboxEntry::query()->count());
    }

    public function test_shipments_are_neither_tracked_nor_labelled(): void {
        $provider = new FakeShippingProvider('mock');
        app(ShippingProviderRegistry::class)->register($provider);
        $connection = CarrierConnection::query()->create([
            'organization_id' => $this->organization->id, 'carrier' => 'mock', 'name' => 'Mock', 'credentials' => ['username' => 'u', 'password' => 'p', 'api_key' => 'k'], 'active' => true,
        ]);
        $shipment = Shipment::query()->create(['organization_id' => $this->organization->id, 'carrier' => 'mock', 'tracking_number' => 'T-1', 'status' => ShipmentStatus::Labeled]);

        $this->toggle('mock', false);
        $this->artisan('shipping:track')->assertSuccessful();
        $this->assertNull($shipment->refresh()->last_tracked_at);
        $this->assertNull($connection->refresh()->last_error);

        $this->toggle('mock', true);
        $this->artisan('shipping:track')->assertSuccessful();
        $this->assertNotNull($shipment->refresh()->last_tracked_at);
    }
}
