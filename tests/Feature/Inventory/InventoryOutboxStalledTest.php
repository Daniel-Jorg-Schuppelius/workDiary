<?php
/*
 * Created on   : Wed Dec 02 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : InventoryOutboxStalledTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use App\Contracts\Inventory\ExternalInventoryDispatcher;
use App\Enums\Integration\ExternalConflictStatus;
use App\Enums\Inventory\OutboxStatus;
use App\Jobs\Inventory\InventoryOutboxDeliveryJob;
use App\Models\Integration\{IntegrationInboxItem, PendingExternalConflict};
use App\Models\Inventory\{InventoryOutboxEntry, StockMovement};
use App\Models\Platform\User;
use App\Services\Inventory\{ExternalInventoryDispatcherResolver, InventoryConflictResolver, InventoryOutboxService};
use App\Services\Licensing\ModuleStatusResolver;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use InvalidArgumentException;
use RuntimeException;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/** MVP-1929: hängende und nicht zustellbare Übertragungen des Lagers werden ein Konflikt, statt unsichtbar zu liegen. */
final class InventoryOutboxStalledTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private int $calls = 0;

    protected function setUp(): void {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-10-14 10:00:00'));
        $this->setUpOrganization();
        Bus::fake();
    }

    private function entry(string $key, OutboxStatus $status = OutboxStatus::Pending, int $attempts = 0, ?string $plugin = 'fake-wms'): InventoryOutboxEntry {
        $movement = StockMovement::factory()->create(['organization_id' => $this->organization->id, 'idempotency_key' => $key]);

        return InventoryOutboxEntry::query()->create([
            'organization_id' => $this->organization->id, 'plugin_id' => $plugin, 'operation' => 'receipt', 'payload' => ['qty_base' => '1.0000'],
            'idempotency_key' => $key, 'status' => $status->value, 'attempts' => $attempts, 'stock_movement_id' => $movement->id,
        ]);
    }

    private function conflictOf(InventoryOutboxEntry $entry): ?PendingExternalConflict {
        return PendingExternalConflict::query()->where('conflict_type', PendingExternalConflict::TYPE_INVENTORY_OUTBOX)->where('referenceable_id', $entry->stock_movement_id)->first();
    }

    private function outcome(InventoryOutboxEntry $entry): ?string {
        return $this->conflictOf($entry)?->remote_snapshot[IntegrationInboxItem::SNAPSHOT_OUTBOX_OUTCOME] ?? null;
    }

    private function register(Closure $dispatch): void {
        app(ExternalInventoryDispatcherResolver::class)->register(new class(function () use ($dispatch): bool {
            $this->calls++;

            return $dispatch();
        }) implements ExternalInventoryDispatcher {
            public function __construct(private Closure $dispatch) {}

            public function pluginId(): string {
                return 'fake-wms';
            }

            public function dispatch(InventoryOutboxEntry $entry): bool {
                return ($this->dispatch)();
            }
        });
    }

    private function deliver(InventoryOutboxEntry $entry): void {
        (new InventoryOutboxDeliveryJob($entry->id))->handle(app(InventoryOutboxService::class), app(ExternalInventoryDispatcherResolver::class));
    }

    public function test_a_lost_transfer_becomes_a_conflict(): void {
        $pending = $this->entry('m:pending');
        $processing = $this->entry('m:processing', OutboxStatus::Processing, 1);
        $failed = $this->entry('m:failed', OutboxStatus::Failed, 2);
        $this->travel(25)->hours();

        $this->artisan('integration:report-stalled-outbox')->expectsOutputToContain('3 hängende Einträge gemeldet')->assertExitCode(0);

        foreach ([[$pending, IntegrationInboxItem::OUTBOX_NOT_EXECUTED], [$processing, IntegrationInboxItem::OUTBOX_UNCLEAR], [$failed, IntegrationInboxItem::OUTBOX_UNCLEAR]] as [$entry, $outcome]) {
            $this->assertSame(OutboxStatus::CompensationRequired, $entry->refresh()->status);
            $this->assertSame([ExternalConflictStatus::Open, $outcome], [$this->conflictOf($entry)?->status, $this->outcome($entry)]);
        }
        $this->assertSame(0, IntegrationInboxItem::query()->count(), 'Der Ort der Lager-Outbox ist der Konflikt.');

        // Der Weg danach ist der vorhandene.
        $conflict = $this->conflictOf($pending);
        $this->assertNotNull($conflict);
        app(InventoryConflictResolver::class)->compensate($conflict);
        $this->assertSame(ExternalConflictStatus::Compensated, $conflict->fresh()?->status);

        // Ein zweiter Lauf findet nichts mehr.
        $this->artisan('integration:report-stalled-outbox')->expectsOutputToContain('0 hängende Einträge gemeldet');
    }

    public function test_young_finished_and_dry_run_entries_stay(): void {
        $confirmed = $this->entry('m:confirmed', OutboxStatus::Confirmed, 1);
        $old = $this->entry('m:old');
        $this->travel(25)->hours();
        $young = $this->entry('m:young');

        $this->artisan('integration:report-stalled-outbox', ['--dry-run' => true])->expectsOutputToContain('Probelauf – 1')->assertExitCode(0);

        $this->assertSame([OutboxStatus::Confirmed, OutboxStatus::Pending, OutboxStatus::Pending], [$confirmed->refresh()->status, $old->refresh()->status, $young->refresh()->status]);
        $this->assertSame(0, PendingExternalConflict::query()->count());
    }

    public function test_a_late_job_does_not_send_a_reported_entry(): void {
        $this->register(fn (): bool => true);
        $entry = $this->entry('m:late');
        $this->travel(25)->hours();
        $this->artisan('integration:report-stalled-outbox')->assertExitCode(0);

        $this->deliver($entry);

        $this->assertSame([0, OutboxStatus::CompensationRequired], [$this->calls, $entry->refresh()->status]);
    }

    public function test_an_entry_taken_by_a_job_meanwhile_is_not_given_up(): void {
        $entry = $this->entry('m:taken');
        $this->travel(25)->hours();
        $read = InventoryOutboxEntry::query()->findOrFail($entry->id);
        $this->assertTrue(app(InventoryOutboxService::class)->markProcessing($entry));

        $this->assertFalse(app(InventoryOutboxService::class)->giveUpStalled($read, now()->subHours(24), 'hängt'));
        $this->assertSame(OutboxStatus::Processing, $entry->refresh()->status);
    }

    /** Ist „Lager“ aus, beendet die Queue den Job mit Absicht ohne Wirkung — der Eintrag hängt nicht. */
    public function test_entries_of_an_organization_without_the_module_wait(): void {
        $entry = $this->entry('m:off');
        $this->travel(25)->hours();
        $this->mock(ModuleStatusResolver::class)->shouldReceive('isActiveFor')->andReturnFalse();

        $this->artisan('integration:report-stalled-outbox')->assertExitCode(0);

        $this->assertSame([OutboxStatus::Pending, null], [$entry->refresh()->status, $this->conflictOf($entry)]);
    }

    public function test_without_a_dispatcher_the_transfer_is_reported_at_once(): void {
        foreach (['fake-missing', null] as $index => $plugin) {
            $entry = $this->entry('m:none:' . $index, plugin: $plugin);

            $this->deliver($entry);

            $this->assertSame(OutboxStatus::CompensationRequired, $entry->refresh()->status);
            $this->assertSame(IntegrationInboxItem::OUTBOX_NOT_EXECUTED, $this->outcome($entry));
            $this->assertStringContainsString('kein Dispatcher', (string) ($this->conflictOf($entry)?->remote_snapshot['reason'] ?? ''));
        }
    }

    public function test_the_outcome_stays_unclear_after_an_unclear_attempt(): void {
        $failure = new RuntimeException('Zeitüberschreitung');
        $this->register(function () use (&$failure): bool {
            throw $failure;
        });
        $entry = $this->entry('m:unclear');
        try {
            $this->deliver($entry);
        } catch (RuntimeException) {
        }
        // Der letzte Versuch wird sicher abgewiesen; der erste kann trotzdem angekommen sein.
        (new InventoryOutboxDeliveryJob($entry->id))->failed(new InvalidArgumentException('Zuordnung fehlt'));
        $this->assertSame(IntegrationInboxItem::OUTBOX_UNCLEAR, $this->outcome($entry));

        $sure = $this->entry('m:sure');
        (new InventoryOutboxDeliveryJob($sure->id))->failed(new InvalidArgumentException('Zuordnung fehlt'));
        $this->assertSame(IntegrationInboxItem::OUTBOX_NOT_EXECUTED, $this->outcome($sure));
    }

    public function test_a_movement_has_one_open_conflict(): void {
        $entry = $this->entry('m:twice');
        $outbox = app(InventoryOutboxService::class);
        $first = $outbox->openConflict($entry, 'erster Grund', true);

        $this->assertSame($first?->id, $outbox->openConflict($entry, 'zweiter Grund', true)?->id);
        $this->assertSame(1, PendingExternalConflict::query()->count());
    }

    public function test_the_list_says_why_and_whether_it_arrived(): void {
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->organization->id);
        $entry = $this->entry('m:list');
        app(InventoryOutboxService::class)->openConflict($entry, 'Artikel ist nicht zugeordnet.', false);

        $this->actingAs(User::factory()->admin()->create(['organization_id' => $this->organization->id]))->get(route('inventory.conflicts.index'))
            ->assertOk()->assertSee('Artikel ist nicht zugeordnet.')->assertSee(__('inventory.conflict.outcome.unclear'));
    }
}
