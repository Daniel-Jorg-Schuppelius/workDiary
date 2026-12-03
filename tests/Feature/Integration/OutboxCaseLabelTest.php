<?php
/*
 * Created on   : Wed Dec 02 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : OutboxCaseLabelTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Integration;

use App\Contracts\Integration\NothingSent;
use App\Enums\Integration\{IntegrationInboxStatus, IntegrationOutboxStatus};
use App\Models\Integration\{IntegrationInboxItem, IntegrationOutboxEntry};
use App\Models\Platform\User;
use App\Plugins\Support\{PluginApiClient, PluginHttpFactory};
use App\Plugins\Zammad\Models\ZammadConnection;
use App\Plugins\Zammad\Services\ZammadOutboxDispatcher;
use App\Services\Integration\{DataOwnershipGuard, OutboxFailureCases};
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/** Gescheiterte Übertragungen im Integrations-Eingang: eigenes Etikett, eigener Filter, sicherer Ausgang (MVP-1933). */
final class OutboxCaseLabelTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $admin;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        $this->admin = User::factory()->admin()->create(['organization_id' => $this->organization->id]);
    }

    public function test_a_failed_transfer_has_its_own_label_and_filter(): void {
        $failed = app(OutboxFailureCases::class)->report($this->entry('zammad', 'ticket.time'), 'Zeitüberschreitung', false);
        $conflict = $this->conflict('task-conflict:t-1', 'Aufgabe weicht ab');
        $ownership = $this->conflict(DataOwnershipGuard::DEDUPE_PREFIX . 'tickets:1', 'Fremd geführt');

        $shown = [
            'all' => [$failed, $conflict, $ownership],
            'outbox' => [$failed],
            'conflict' => [$conflict],
            'ownership' => [$ownership],
        ];
        foreach ($shown as $filter => $expected) {
            $response = $this->actingAs($this->admin)->get(route('admin.integration.inbox', ['case' => $filter]))->assertOk();
            foreach ([$failed, $conflict, $ownership] as $item) {
                $visible = in_array($item, $expected, true);
                $visible
                    ? $response->assertSee(route('admin.integration.inbox.dismiss', $item), false)
                    : $response->assertDontSee(route('admin.integration.inbox.dismiss', $item), false);
            }
        }

        // Je einmal im Filter und am Fall; „Feld-Konflikt“ nur im Filter.
        $page = (string) $this->actingAs($this->admin)->get(route('admin.integration.inbox', ['case' => 'outbox']))->getContent();
        $this->assertSame(2, substr_count($page, (string) __('integration.outbox.badge')));
        $this->assertSame(1, substr_count($page, (string) __('Feld-Konflikt')));
    }

    public function test_a_target_refused_by_the_address_check_counts_as_not_executed(): void {
        ZammadConnection::query()->create([
            'organization_id' => $this->organization->id,
            'name' => 'Intern',
            'base_url' => 'http://10.0.0.5',
            'api_token' => 'dummy',
            'active' => true,
            'resolved_state' => 'closed',
        ]);

        try {
            app(ZammadOutboxDispatcher::class)->dispatch($this->entry('zammad', 'ticket.resolve', ['ticket_id' => 7]));
            $this->fail('Die interne Adresse wurde nicht abgewiesen.');
        } catch (RuntimeException $e) {
            $this->assertTrue(OutboxFailureCases::notExecuted($e), $e->getMessage());
        }
    }

    /** Fabrik und Client weisen vor dem Senden ab; auch in der Hülle eines Plugins bleibt das erkennbar. */
    public function test_factory_and_client_refuse_before_sending(): void {
        foreach ([
            static fn () => app(PluginHttpFactory::class)->client('kimai', 'http://127.0.0.1:8080'),
            static fn () => (new PluginApiClient('kimai', 'http://127.0.0.1:8080'))->requestResponse('POST', '/api'),
        ] as $call) {
            try {
                $call();
                $this->fail('Die interne Adresse wurde nicht abgewiesen.');
            } catch (NothingSent $e) {
                $this->assertTrue(OutboxFailureCases::notExecuted($e));
                $this->assertTrue(OutboxFailureCases::notExecuted(new RuntimeException('Hülle des Plugins', 0, $e)));
            }
        }

        $this->assertFalse(OutboxFailureCases::notExecuted(new RuntimeException('Antwort fehlt')));
    }

    private function conflict(string $dedupeKey, string $title): IntegrationInboxItem {
        return IntegrationInboxItem::query()->create([
            'organization_id' => $this->organization->id, 'plugin_id' => 'todoist', 'source' => 'todoist',
            'target_type' => 'tasks', 'external_type' => 'task', 'external_id' => $dedupeKey, 'dedupe_key' => $dedupeKey,
            'case_type' => IntegrationInboxItem::CASE_CONFLICT, 'status' => IntegrationInboxStatus::Open,
            'remote_snapshot' => ['title' => $title], 'display_title' => $title,
        ]);
    }

    /** @param array<string, mixed> $payload */
    private function entry(string $pluginId, string $operation, array $payload = []): IntegrationOutboxEntry {
        return IntegrationOutboxEntry::query()->create([
            'organization_id' => $this->organization->id, 'plugin_id' => $pluginId, 'operation' => $operation, 'payload' => $payload,
            'idempotency_key' => $pluginId . ':' . $operation, 'status' => IntegrationOutboxStatus::Pending->value, 'attempts' => 0,
        ]);
    }
}
