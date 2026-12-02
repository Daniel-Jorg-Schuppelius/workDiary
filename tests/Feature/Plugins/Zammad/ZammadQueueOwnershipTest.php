<?php
/*
 * Created on   : Wed Dec 02 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ZammadQueueOwnershipTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Plugins\Zammad;

use App\Enums\ServiceTicket\ServiceTicketStatus;
use App\Models\Integration\ExternalReference;
use App\Models\Platform\PluginSetting;
use App\Models\ServiceTicket\{ServiceQueue, ServiceTicket};
use App\Plugins\PluginManager;
use App\Plugins\Zammad\Contracts\ZammadGateway;
use App\Plugins\Zammad\Models\ZammadConnection;
use App\Plugins\Zammad\Services\ZammadTicketImporter;
use App\Plugins\Zammad\ZammadPlugin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/** Trennen gibt die Ziel-Queue frei, Wiederverbinden nimmt sie zurück (MVP-1905). */
final class ZammadQueueOwnershipTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private ServiceQueue $queue;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        $this->queue = ServiceQueue::query()->create([
            'organization_id' => $this->organization->id,
            'name' => 'Zammad-Support',
            'data_ownership' => ServiceQueue::OWNERSHIP_EXTERNAL,
        ]);
    }

    public function test_disconnect_returns_the_queue_to_workdiary(): void {
        $this->connection();
        $admin = $this->orgAdmin();

        $this->actingAs($admin)->post(route('admin.zammad.disconnect'))->assertSessionHas('success');

        $this->assertSame(ServiceQueue::OWNERSHIP_NATIVE, $this->queue->refresh()->data_ownership);
    }

    public function test_saving_without_active_returns_the_queue_and_activating_takes_it_back(): void {
        $connection = $this->connection();
        $admin = $this->orgAdmin();

        $this->actingAs($admin)->post(route('admin.zammad.connection.store'), $this->form(active: false))->assertSessionHas('success');
        $this->assertFalse($connection->refresh()->active);
        $this->assertSame(ServiceQueue::OWNERSHIP_NATIVE, $this->queue->refresh()->data_ownership);

        $this->actingAs($admin)->post(route('admin.zammad.connection.store'), $this->form(active: true))->assertSessionHas('success');
        $this->assertSame(ServiceQueue::OWNERSHIP_EXTERNAL, $this->queue->refresh()->data_ownership);
    }

    /** Altbestand: früher getrennt, Queue noch gesperrt — erneutes Speichern gibt sie frei. */
    public function test_saving_an_already_inactive_connection_releases_a_stuck_queue(): void {
        $this->connection(['active' => false]);

        $this->actingAs($this->orgAdmin())->post(route('admin.zammad.connection.store'), $this->form(active: false))->assertSessionHas('success');

        $this->assertSame(ServiceQueue::OWNERSHIP_NATIVE, $this->queue->refresh()->data_ownership);
    }

    public function test_activating_a_task_connection_leaves_the_queue_native(): void {
        $this->queue->forceFill(['data_ownership' => ServiceQueue::OWNERSHIP_NATIVE])->save();
        $this->connection(['ticket_target' => 'task', 'active' => false]);

        $this->actingAs($this->orgAdmin())->post(route('admin.zammad.connection.store'), $this->form(active: true))->assertSessionHas('success');

        $this->assertSame(ServiceQueue::OWNERSHIP_NATIVE, $this->queue->refresh()->data_ownership);
    }

    /** Die Oberfläche kennt eine Verbindung je Organisation, die Tabelle lässt mehrere zu. */
    public function test_queue_stays_external_while_another_active_connection_imports_into_it(): void {
        $this->connection();
        $other = $this->connection(['name' => 'Zweite']);
        $admin = $this->orgAdmin();

        $this->actingAs($admin)->post(route('admin.zammad.disconnect'))->assertSessionHas('success');
        $this->assertSame(ServiceQueue::OWNERSHIP_EXTERNAL, $this->queue->refresh()->data_ownership);

        $other->forceFill(['active' => false])->save();
        $this->actingAs($admin)->post(route('admin.zammad.disconnect'))->assertSessionHas('success');
        $this->assertSame(ServiceQueue::OWNERSHIP_NATIVE, $this->queue->refresh()->data_ownership);
    }

    public function test_switching_the_target_of_an_inactive_connection_does_not_lock_the_queue(): void {
        $this->queue->forceFill(['data_ownership' => ServiceQueue::OWNERSHIP_NATIVE])->save();
        $connection = $this->connection(['ticket_target' => 'task', 'service_queue_id' => null, 'active' => false]);
        $admin = $this->orgAdmin();

        app(ZammadTicketImporter::class)->switchTicketTarget($connection, 'service_ticket', $this->queue, $admin);
        $this->assertSame(ServiceQueue::OWNERSHIP_NATIVE, $this->queue->refresh()->data_ownership);

        $this->actingAs($admin)->post(route('admin.zammad.connection.store'), $this->form(active: true))->assertSessionHas('success');
        $this->assertSame(ServiceQueue::OWNERSHIP_EXTERNAL, $this->queue->refresh()->data_ownership);
    }

    /** Ohne Plugin läuft kein Import — die Queue darf nicht gesperrt bleiben. */
    public function test_plugin_switch_releases_and_takes_back_the_queue(): void {
        $this->connection();
        PluginSetting::query()->create(['organization_id' => $this->organization->id, 'plugin_id' => ZammadPlugin::ID, 'enabled' => true, 'settings' => []]);
        $admin = $this->orgAdmin();
        $this->assertNotNull(app(PluginManager::class)->get(ZammadPlugin::ID));

        $this->actingAs($admin)->post(route('admin.plugins.toggle', ZammadPlugin::ID))->assertSessionHas('success');
        $this->assertSame(ServiceQueue::OWNERSHIP_NATIVE, $this->queue->refresh()->data_ownership);

        $this->actingAs($admin)->post(route('admin.plugins.toggle', ZammadPlugin::ID))->assertSessionHas('success');
        $this->assertSame(ServiceQueue::OWNERSHIP_EXTERNAL, $this->queue->refresh()->data_ownership);
    }

    /** Zwischenzeitliche Änderungen: lokal geschlossen bleibt, ein in Zammad geschlossenes schließt der nächste Import. */
    public function test_changes_made_while_disconnected_after_reconnecting(): void {
        $connection = $this->connection();
        $importer = app(ZammadTicketImporter::class);
        $admin = $this->orgAdmin();
        $importer->import($connection, $this->gateway([$this->remote(71, 'open'), $this->remote(72, 'open')]), $admin);
        $localClosed = $this->ticket(71);
        $remoteClosed = $this->ticket(72);

        $this->actingAs($admin)->post(route('admin.zammad.disconnect'))->assertSessionHas('success');
        $localClosed->forceFill(['status' => ServiceTicketStatus::Closed->value, 'closed_at' => now()])->save();
        $remoteClosed->forceFill(['status' => ServiceTicketStatus::InProgress->value])->save();

        $this->actingAs($admin)->post(route('admin.zammad.connection.store'), $this->form(active: true))->assertSessionHas('success');
        $importer->import($connection->refresh(), $this->gateway([$this->remote(71, 'open'), $this->remote(72, 'closed')]), $admin);

        $this->assertSame(ServiceTicketStatus::Closed, $localClosed->refresh()->status, 'lokal geschlossen bleibt geschlossen');
        $this->assertSame(ServiceTicketStatus::Closed, $remoteClosed->refresh()->status, 'Zammad führt wieder');
        $this->assertSame(2, ExternalReference::query()->where('plugin_id', ZammadPlugin::ID)->count(), 'keine Dublette');
    }

    /** @param array<string, mixed> $overrides */
    private function connection(array $overrides = []): ZammadConnection {
        return ZammadConnection::query()->create([
            'organization_id' => $this->organization->id,
            'name' => 'Support',
            'base_url' => 'https://support.example.com',
            'api_token' => 'token-123',
            'active' => true,
            'ticket_target' => 'service_ticket',
            'service_queue_id' => $this->queue->id,
            ...$overrides,
        ]);
    }

    /** @return array<string, mixed> */
    private function form(bool $active): array {
        return ['name' => 'Support', 'base_url' => 'https://support.example.com', 'active' => $active ? 1 : 0];
    }

    private function ticket(int $remoteId): ServiceTicket {
        return ServiceTicket::query()->where('source_reference', 'zammad:' . $remoteId)->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function remote(int $id, string $state): array {
        return ['id' => $id, 'number' => (string) (81000 + $id), 'title' => "Ticket {$id}", 'state' => $state, 'group_id' => null];
    }

    /** @param list<array<string, mixed>> $tickets */
    private function gateway(array $tickets): ZammadGateway {
        return new class($tickets) implements ZammadGateway {
            /** @param list<array<string, mixed>> $tickets */
            public function __construct(private array $tickets) {}

            public function listTickets(?int $groupId = null, int $page = 1, int $perPage = 100): array {
                return $this->tickets;
            }

            public function probe(): void {}

            public function updateTicketState(int $ticketId, ?string $state, ?string $note): bool {
                return true;
            }

            public function accountTime(int $ticketId, float $timeUnit): bool {
                return true;
            }
        };
    }
}
