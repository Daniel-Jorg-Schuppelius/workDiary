<?php
/*
 * Created on   : Wed Dec 02 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : OutboxStalledEntriesTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Integration;

use App\Contracts\Integration\IntegrationOutboxDispatcher;
use App\Enums\Integration\{IntegrationInboxStatus, IntegrationOutboxStatus};
use App\Jobs\Integration\IntegrationOutboxDeliveryJob;
use App\Models\Integration\{IntegrationInboxItem, IntegrationOutboxEntry};
use App\Models\Platform\User;
use App\Services\Integration\{IntegrationOutboxDispatcherResolver, IntegrationOutboxService, OutboxFailureCases};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/** Outbox-Einträge, deren Zustelljob verloren ging, werden nach 24 Stunden ein Fall (MVP-1907). */
final class OutboxStalledEntriesTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private const string PLUGIN = 'fake-stalled';

    private int $calls = 0;

    protected function setUp(): void {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-10-14 10:00:00'));
        $this->setUpOrganization();
        app(IntegrationOutboxDispatcherResolver::class)->register(new class(function (): void {
            $this->calls++;
        }) implements IntegrationOutboxDispatcher {
            public function __construct(private \Closure $onDispatch) {}

            public function pluginId(): string {
                return 'fake-stalled';
            }

            public function dispatch(IntegrationOutboxEntry $entry): bool {
                ($this->onDispatch)();

                return true;
            }
        });
    }

    public function test_pending_entry_without_attempt_is_reported_as_not_executed(): void {
        $entry = $this->entry('op:pending');
        $this->travel(25)->hours();

        $this->artisan('integration:report-stalled-outbox')->assertExitCode(0);

        $this->assertSame(IntegrationOutboxStatus::CompensationRequired, $entry->refresh()->status);
        $case = $this->case('op:pending');
        $this->assertTrue($case->isOpen());
        $this->assertFalse($case->outboxOutcomeUnclear());
        $this->assertSame(__('integration.outbox.stalled_reason', ['status' => IntegrationOutboxStatus::Pending->label()]), $case->display_subtitle);
    }

    public function test_processing_and_waiting_for_retry_are_reported_as_unclear(): void {
        $processing = $this->entry('op:processing', IntegrationOutboxStatus::Processing, 1);
        $failed = $this->entry('op:failed', IntegrationOutboxStatus::Failed, 2);
        $this->travel(25)->hours();

        $this->artisan('integration:report-stalled-outbox')->assertExitCode(0);

        $this->assertSame(IntegrationOutboxStatus::CompensationRequired, $processing->refresh()->status);
        $this->assertSame(IntegrationOutboxStatus::CompensationRequired, $failed->refresh()->status);
        $this->assertTrue($this->case('op:processing')->outboxOutcomeUnclear());
        $this->assertTrue($this->case('op:failed')->outboxOutcomeUnclear());
    }

    /** Erneut gesendet und wieder verloren: „ausstehend ohne Versuch“ stimmt nicht mehr, der Fall bleibt unklar. */
    public function test_resent_entry_keeps_the_unclear_outcome_of_the_earlier_attempt(): void {
        $entry = $this->entry('op:resent', IntegrationOutboxStatus::CompensationRequired, 4);
        app(OutboxFailureCases::class)->report($entry, 'Zeitüberschreitung', false);
        // Wie requeue(), dessen Job verloren ging: ausstehend, Versuche wieder null.
        $entry->forceFill(['status' => IntegrationOutboxStatus::Pending->value, 'attempts' => 0])->save();
        $this->travel(25)->hours();

        $this->artisan('integration:report-stalled-outbox')->assertExitCode(0);

        $this->assertSame(IntegrationOutboxStatus::CompensationRequired, $entry->refresh()->status);
        $this->assertTrue($this->case('op:resent')->outboxOutcomeUnclear());
    }

    public function test_young_and_finished_entries_stay(): void {
        $young = $this->entry('op:young');
        $confirmed = $this->entry('op:confirmed', IntegrationOutboxStatus::Confirmed, 1);
        $this->travel(23)->hours();

        $this->artisan('integration:report-stalled-outbox')->assertExitCode(0);
        // Unter 24 Stunden geht es nicht, auch nicht auf Wunsch.
        $this->artisan('integration:report-stalled-outbox', ['--hours' => 1])->assertExitCode(0);

        $this->assertSame(IntegrationOutboxStatus::Pending, $young->refresh()->status);
        $this->assertSame(IntegrationOutboxStatus::Confirmed, $confirmed->refresh()->status);
        $this->assertSame(0, IntegrationInboxItem::query()->count());
    }

    public function test_dry_run_changes_nothing(): void {
        $entry = $this->entry('op:dry');
        $this->travel(25)->hours();

        $this->artisan('integration:report-stalled-outbox', ['--dry-run' => true])->expectsOutputToContain('Probelauf – 1')->assertExitCode(0);

        $this->assertSame(IntegrationOutboxStatus::Pending, $entry->refresh()->status);
        $this->assertSame(0, IntegrationInboxItem::query()->count());
    }

    /** Der verspätete Job findet den Eintrag gemeldet vor und sendet nicht mehr. */
    public function test_late_job_does_not_send_a_reported_entry(): void {
        $entry = $this->entry('op:late');
        $this->travel(25)->hours();
        $this->artisan('integration:report-stalled-outbox')->assertExitCode(0);

        (new IntegrationOutboxDeliveryJob($entry->id))->handle(app(IntegrationOutboxService::class), app(IntegrationOutboxDispatcherResolver::class));

        $this->assertSame(0, $this->calls);
        $this->assertSame(IntegrationOutboxStatus::CompensationRequired, $entry->refresh()->status);
    }

    /** Wettlauf: der Job hat den Eintrag schon geladen, dann meldet der Lauf ihn. */
    public function test_job_with_a_stale_model_does_not_claim_a_reported_entry(): void {
        $entry = $this->entry('op:race');
        $stale = IntegrationOutboxEntry::query()->findOrFail($entry->id);
        $this->travel(25)->hours();
        $this->artisan('integration:report-stalled-outbox')->assertExitCode(0);

        $this->assertFalse(app(IntegrationOutboxService::class)->markProcessing($stale));
        $this->assertSame(IntegrationOutboxStatus::CompensationRequired, $entry->refresh()->status);
        $this->assertSame(0, $entry->attempts);
    }

    /** Wettlauf andersherum: der Lauf hat den Eintrag gelesen, dann nimmt ihn der Job. */
    public function test_entry_taken_by_a_job_meanwhile_is_not_given_up(): void {
        $entry = $this->entry('op:taken');
        $this->travel(25)->hours();
        $read = IntegrationOutboxEntry::query()->findOrFail($entry->id);
        $this->assertTrue(app(IntegrationOutboxService::class)->markProcessing($entry));

        $this->assertFalse(app(IntegrationOutboxService::class)->giveUpStalled($read, now()->subHours(24), 'hängt'));
        $this->assertSame(IntegrationOutboxStatus::Processing, $entry->refresh()->status);
        $this->assertSame(1, $entry->attempts);
    }

    /** Server war aus: die Jobs warten noch, nichts ist verloren; älter als der älteste wartende Job bleibt verloren. */
    public function test_backlog_of_the_queue_is_not_mistaken_for_lost_jobs(): void {
        config(['queue.default' => 'database']);
        $lost = $this->entry('op:lost');
        $this->travel(2)->hours();
        $waiting = $this->entry('op:waiting');
        DB::table('jobs')->insert(['queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'reserved_at' => null, 'available_at' => now()->timestamp, 'created_at' => now()->timestamp]);
        $this->travel(60)->hours();

        $this->artisan('integration:report-stalled-outbox')->assertExitCode(0);

        $this->assertSame(IntegrationOutboxStatus::CompensationRequired, $lost->refresh()->status);
        $this->assertSame(IntegrationOutboxStatus::Pending, $waiting->refresh()->status);
    }

    public function test_reported_case_is_resendable_from_the_inbox(): void {
        $entry = $this->entry('op:ui');
        $this->travel(25)->hours();
        $this->artisan('integration:report-stalled-outbox')->assertExitCode(0);
        app()->instance('currentOrganization', $this->organization);
        $admin = User::factory()->admin()->create(['organization_id' => $this->organization->id]);
        $case = $this->case('op:ui');

        $this->actingAs($admin)->post(route('admin.integration.inbox.resend-outbox', $case))
            ->assertSessionHas('success', __('integration.outbox.resend.delivered'));

        $this->assertSame(1, $this->calls);
        $this->assertSame(IntegrationOutboxStatus::Confirmed, $entry->refresh()->status);
        $this->assertSame(IntegrationInboxStatus::ResolvedLocal, $case->refresh()->status);
    }

    private function entry(string $key, IntegrationOutboxStatus $status = IntegrationOutboxStatus::Pending, int $attempts = 0): IntegrationOutboxEntry {
        return IntegrationOutboxEntry::query()->create([
            'organization_id' => $this->organization->id,
            'plugin_id' => self::PLUGIN,
            'operation' => 'demo.push',
            'payload' => ['x' => 1],
            'idempotency_key' => $key,
            'status' => $status->value,
            'attempts' => $attempts,
        ]);
    }

    private function case(string $key): IntegrationInboxItem {
        return IntegrationInboxItem::query()->withoutGlobalScopes()
            ->where('dedupe_key', IntegrationInboxItem::DEDUPE_OUTBOX_FAILED . $key)
            ->sole();
    }
}
