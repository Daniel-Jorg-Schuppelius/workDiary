<?php
/*
 * Created on   : Wed Dec 02 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : OutboxCaseActionsTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Integration;

use App\Contracts\Integration\IntegrationOutboxDispatcher;
use App\Enums\Integration\{IntegrationInboxStatus, IntegrationOutboxStatus};
use App\Models\Integration\{IntegrationInboxItem, IntegrationOutboxEntry};
use App\Models\Platform\User;
use App\Models\Project\Task;
use App\Plugins\BuchhaltungsButler\Services\BhbOutboxDispatcher;
use App\Plugins\Etsy\Services\EtsyShipmentDispatcher;
use App\Plugins\Gitlab\GitlabPlugin;
use App\Plugins\Msgraph\Services\MsgraphOutboxDispatcher;
use App\Plugins\OrgaMax\Services\OrgaMaxOutboxDispatcher;
use App\Plugins\Todoist\Services\TodoistOutboxDispatcher;
use App\Plugins\Zammad\Services\ZammadOutboxDispatcher;
use App\Services\Integration\OutboxFailureCases;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/** Aktionen am Fall einer gescheiterten Übertragung und lokale Vorprüfungen der Dispatcher (MVP-1907). */
final class OutboxCaseActionsTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $admin;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        $this->admin = User::factory()->admin()->create(['organization_id' => $this->organization->id]);
        Queue::fake();
    }

    public function test_remote_and_local_are_neither_offered_nor_accepted_at_a_failed_delivery(): void {
        $task = Task::factory()->create(['organization_id' => $this->organization->id]);
        $case = $this->failedCase('zammad', 'ticket.resolve', $task);

        $this->actingAs($this->admin)->get(route('admin.integration.inbox'))
            ->assertOk()
            ->assertSee(route('admin.integration.inbox.dismiss', $case), false)
            ->assertSee(route('admin.integration.inbox.resend-outbox.confirm', $case), false)
            ->assertDontSee(route('admin.integration.inbox.accept-remote', $case), false)
            ->assertDontSee(route('admin.integration.inbox.keep-local', $case), false);

        foreach (['accept-remote', 'keep-local'] as $action) {
            $this->actingAs($this->admin)->post(route('admin.integration.inbox.' . $action, $case))
                ->assertSessionHas('error', __('integration.outbox.no_remote_state'));
        }

        $this->assertTrue($case->refresh()->isOpen());
        $this->assertSame(1, IntegrationOutboxEntry::query()->count(), 'kein „task.update“, das Zammad nicht kennt');

        $this->actingAs($this->admin)->post(route('admin.integration.inbox.dismiss', $case))->assertRedirect();
        $this->assertSame(IntegrationInboxStatus::Dismissed, $case->refresh()->status);
    }

    /** Toggl behält „Fremdstand laden“, der Ablage-Spiegel seine eigene Lösung. */
    public function test_plugins_keep_their_own_actions(): void {
        $toggl = $this->failedCase('toggl', 'toggl.time_entry.update');
        $webdav = $this->failedCase('webdav', 'mirror_document');

        $this->actingAs($this->admin)->get(route('admin.integration.inbox'))
            ->assertOk()
            ->assertSee(route('admin.toggl.conflict.inspect', $toggl), false)
            ->assertSee(route('admin.webdav.conflict.overwrite', $webdav), false)
            ->assertDontSee(route('admin.integration.inbox.keep-local', $toggl), false);
    }

    public function test_ordinary_conflicts_keep_both_decisions(): void {
        $task = Task::factory()->create(['organization_id' => $this->organization->id, 'title' => 'Lokal']);
        $conflict = IntegrationInboxItem::query()->create([
            'organization_id' => $this->organization->id, 'plugin_id' => 'todoist', 'source' => 'todoist',
            'target_type' => $task->getMorphClass(), 'external_type' => 'task', 'external_id' => 't-1',
            'dedupe_key' => 'task-conflict:t-1', 'case_type' => IntegrationInboxItem::CASE_CONFLICT, 'status' => IntegrationInboxStatus::Open,
            'referenceable_type' => $task->getMorphClass(), 'referenceable_id' => $task->id,
            'remote_snapshot' => ['title' => 'Drüben'], 'mapped_snapshot' => ['title' => 'Drüben'], 'diff_fields' => ['title'],
        ]);

        $this->actingAs($this->admin)->get(route('admin.integration.inbox'))
            ->assertSee(route('admin.integration.inbox.accept-remote', $conflict), false)
            ->assertSee(route('admin.integration.inbox.keep-local', $conflict), false);
        $this->actingAs($this->admin)->post(route('admin.integration.inbox.accept-remote', $conflict))->assertSessionHas('success');
        $this->assertSame('Drüben', $task->refresh()->title);
    }

    /** @return array<string, array{0: class-string<IntegrationOutboxDispatcher>, 1: string, 2: array<string, mixed>}> */
    public static function localRefusals(): array {
        return [
            'Etsy: unbekannte Operation' => [EtsyShipmentDispatcher::class, 'etsyreceipt.update', []],
            'Etsy: ohne Spiegelzeile' => [EtsyShipmentDispatcher::class, 'receipt_shipped', []],
            'Todoist: unbekannte Operation' => [TodoistOutboxDispatcher::class, 'task.delete', []],
            'Zammad: unbekannte Operation' => [ZammadOutboxDispatcher::class, 'task.update', []],
            'Microsoft To Do: unbekannte Operation' => [MsgraphOutboxDispatcher::class, 'task.update', []],
            'BuchhaltungsButler: unbekannte Operation' => [BhbOutboxDispatcher::class, 'invoice.update', []],
            'orgaMAX: keine Verbindung' => [OrgaMaxOutboxDispatcher::class, 'invoice.convert', ['order_id' => '1']],
        ];
    }

    /**
     * @param class-string<IntegrationOutboxDispatcher> $dispatcher
     * @param array<string, mixed> $payload
     */
    #[DataProvider('localRefusals')]
    public function test_local_refusals_count_as_not_executed(string $dispatcher, string $operation, array $payload): void {
        $instance = app($dispatcher);
        $entry = $this->entry($instance->pluginId(), $operation, $payload);

        try {
            $instance->dispatch($entry);
            $this->fail('Vorprüfung hat nicht abgewiesen.');
        } catch (InvalidArgumentException $e) {
            $this->assertTrue(OutboxFailureCases::notExecuted($e));
        }
    }

    public function test_gitlab_reference_without_issue_number_counts_as_not_executed(): void {
        $task = Task::factory()->create(['organization_id' => $this->organization->id]);
        \App\Models\Platform\PluginSetting::query()->create([
            'organization_id' => $this->organization->id, 'plugin_id' => GitlabPlugin::ID, 'enabled' => true,
            'settings' => ['api_token' => 'glpat-test', 'project_id' => '7', 'base_url' => 'https://gitlab.example.com', 'writeback' => true],
        ]);
        \App\Models\Integration\ExternalReference::query()->create([
            'organization_id' => $this->organization->id, 'plugin_id' => GitlabPlugin::ID, 'external_type' => GitlabPlugin::EXT_TYPE_ISSUE,
            'external_id' => 'ohne-nummer', 'referenceable_type' => $task->getMorphClass(), 'referenceable_id' => $task->id,
        ]);
        $dispatcher = app(\App\Plugins\Gitlab\Services\GitlabIssueWritebackDispatcher::class);
        $this->assertTrue($dispatcher->writebackEnabled($this->organization->id));

        $this->expectException(InvalidArgumentException::class);
        $dispatcher->dispatch($this->entry(GitlabPlugin::ID, GitlabPlugin::ID . '.issue.status', ['task_id' => $task->id]));
    }

    /** Ein einmal unklarer Fall bleibt unklar, auch nach mehreren späteren Ablehnungen. */
    public function test_once_unclear_stays_unclear(): void {
        $entry = $this->entry('zammad', 'ticket.time', [], IntegrationOutboxStatus::CompensationRequired);
        $cases = app(OutboxFailureCases::class);
        $case = $cases->report($entry, 'Zeitüberschreitung', false);

        $cases->report($entry, 'abgelehnt', true);
        $cases->report($entry, 'wieder abgelehnt', true);

        $this->assertTrue($case->refresh()->outboxOutcomeUnclear());
        $this->assertSame('wieder abgelehnt', $case->display_subtitle);
    }

    private function failedCase(string $pluginId, string $operation, ?Task $subject = null): IntegrationInboxItem {
        $entry = $this->entry($pluginId, $operation, [], IntegrationOutboxStatus::CompensationRequired);
        if ($subject instanceof Task) {
            $entry->forceFill(['subject_type' => $subject->getMorphClass(), 'subject_id' => $subject->id])->save();
        }

        return app(OutboxFailureCases::class)->report($entry, 'Zeitüberschreitung', false);
    }

    /** @param array<string, mixed> $payload */
    private function entry(string $pluginId, string $operation, array $payload, IntegrationOutboxStatus $status = IntegrationOutboxStatus::Pending): IntegrationOutboxEntry {
        return IntegrationOutboxEntry::query()->create([
            'organization_id' => $this->organization->id,
            'plugin_id' => $pluginId,
            'operation' => $operation,
            'payload' => $payload,
            'idempotency_key' => $pluginId . ':' . $operation,
            'status' => $status->value,
            'attempts' => 0,
        ]);
    }
}
