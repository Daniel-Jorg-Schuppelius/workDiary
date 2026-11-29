<?php
/*
 * Created on   : Sun Nov 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : TimeImportLockedMonthTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Plugins;

use App\Enums\Integration\IntegrationInboxStatus;
use App\Enums\TimeApproval\MonthClosureStatus;
use App\Models\Customer\Customer;
use App\Models\Integration\{ExternalReference, IntegrationInboxItem};
use App\Models\Platform\{PluginSetting, User};
use App\Models\Project\Project;
use App\Models\Time\{MonthClosure, TimeEntry};
use App\Plugins\Kimai\{KimaiConfig, KimaiPlugin};
use App\Plugins\Kimai\Services\KimaiImportService;
use App\Plugins\Support\{ImportedTimeEntry, RemoteSyncWindow, RemoteTimeFingerprint};
use App\Plugins\Toggl\Services\TogglImportService;
use App\Plugins\Toggl\TogglPlugin;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use ReflectionClass;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Monatssperre in der gemeinsamen Import-Pipeline (Kimai, Clockify, Toggl):
 * ein freigegebener Monat wird weder beschrieben noch geleert; was liegen
 * bleibt, steht genau einmal im Integrations-Eingang und wird nach dem Öffnen
 * des Monats vom nächsten Lauf übernommen.
 */
class TimeImportLockedMonthTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $owner;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();

        $this->owner = User::factory()->create(['organization_id' => $this->organization->id]);
        $this->organization->forceFill(['owner_id' => $this->owner->id])->save();
        config(['plugins.toggl.enabled' => true]);
    }

    private function lockMonth(int $year, int $month): MonthClosure {
        return MonthClosure::query()->create([
            'organization_id' => $this->organization->id,
            'user_id' => $this->owner->id,
            'period_year' => $year,
            'period_month' => $month,
            'status' => MonthClosureStatus::Locked,
            'days_total' => 30,
            'days_with_attendance' => 0,
            'days_closed' => 0,
        ]);
    }

    /** @return Collection<int, IntegrationInboxItem> */
    private function cases(string $pluginId): Collection {
        return IntegrationInboxItem::query()
            ->where('plugin_id', $pluginId)
            ->where('case_type', IntegrationInboxItem::CASE_CONFLICT)
            ->get();
    }

    // ── Neuanlage (Kimai-CSV) ────────────────────────────────────────────────

    /** @return array<string, mixed> */
    private function enableKimai(): array {
        PluginSetting::query()->create([
            'organization_id' => $this->organization->id,
            'plugin_id' => KimaiPlugin::ID,
            'enabled' => true,
            'settings' => ['default_billable' => true, 'single_user_mode' => true],
        ]);
        $customer = Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Acme']);
        Project::factory()->create([
            'organization_id' => $this->organization->id,
            'customer_id' => $customer->id,
            'name' => 'Website',
            'is_default' => false,
        ]);

        return KimaiConfig::resolve($this->organization->id);
    }

    private function kimaiCsv(): string {
        return <<<'CSV'
        Date,From,Duration,Customer,Project,Activity,Description,Billable,Tags
        2026-05-26,09:00,1:30,Acme,Website,Development,Feature,1,frontend
        CSV;
    }

    public function test_new_entry_in_a_locked_month_is_not_created_and_reported_once(): void {
        $config = $this->enableKimai();
        $closure = $this->lockMonth(2026, 5);

        $first = (new KimaiImportService)->importFromCsv($this->organization, $this->kimaiCsv(), $config);

        $this->assertSame(0, $first['created']);
        $this->assertSame(1, $first['conflicts']);
        $this->assertSame(0, TimeEntry::query()->withoutGlobalScopes()->count());
        $case = $this->cases(KimaiPlugin::ID)->sole();
        $this->assertSame(IntegrationInboxItem::REASON_LOCKED_MONTH_CREATED, $case->remote_snapshot['reason'] ?? null);
        $this->assertSame(IntegrationInboxItem::RESOLUTION_ACKNOWLEDGE_ONLY, $case->remote_snapshot['resolution'] ?? null);
        $this->assertSame(IntegrationInboxStatus::Open, $case->status);
        $this->assertNull($case->referenceable_id);
        $this->assertSame(__('integration.time_import.locked_month.created'), $case->displayTitleText());

        // Zur Kenntnis genommen: derselbe Fremdstand öffnet den Fall nicht erneut.
        $case->update(['status' => IntegrationInboxStatus::Dismissed]);
        (new KimaiImportService)->importFromCsv($this->organization, $this->kimaiCsv(), $config);

        $this->assertSame(0, TimeEntry::query()->withoutGlobalScopes()->count());
        $this->assertSame(IntegrationInboxStatus::Dismissed, $this->cases(KimaiPlugin::ID)->sole()->status);

        // Monat wieder offen: der nächste Lauf legt den Eintrag normal an.
        $closure->update(['status' => MonthClosureStatus::Reopened]);
        $third = (new KimaiImportService)->importFromCsv($this->organization, $this->kimaiCsv(), $config);

        $this->assertSame(1, $third['created']);
        $this->assertSame(0, $third['conflicts']);
        $this->assertSame(1, TimeEntry::query()->withoutGlobalScopes()->count());
    }

    public function test_open_case_closes_when_the_month_is_reopened_and_the_entry_is_created(): void {
        $config = $this->enableKimai();
        $closure = $this->lockMonth(2026, 5);
        (new KimaiImportService)->importFromCsv($this->organization, $this->kimaiCsv(), $config);
        $this->assertSame(IntegrationInboxStatus::Open, $this->cases(KimaiPlugin::ID)->sole()->status);

        $closure->update(['status' => MonthClosureStatus::Reopened]);
        (new KimaiImportService)->importFromCsv($this->organization, $this->kimaiCsv(), $config);

        $entry = TimeEntry::query()->withoutGlobalScopes()->sole();
        $case = $this->cases(KimaiPlugin::ID)->sole();
        $this->assertSame(IntegrationInboxStatus::ResolvedCreated, $case->status);
        $this->assertSame((int) $entry->id, (int) $case->resolved_to_id);
    }

    public function test_new_entry_in_an_open_month_is_created_without_a_case(): void {
        $config = $this->enableKimai();
        $this->lockMonth(2026, 4);

        $result = (new KimaiImportService)->importFromCsv($this->organization, $this->kimaiCsv(), $config);

        $this->assertSame(1, $result['created']);
        $this->assertSame(0, $result['conflicts']);
        $this->assertSame((int) $this->owner->id, (int) TimeEntry::query()->withoutGlobalScopes()->sole()->user_id);
        $this->assertCount(0, $this->cases(KimaiPlugin::ID));
    }

    // ── Bekannter Eintrag (Pipeline über Toggl) ──────────────────────────────

    private function linkedEntry(string $externalKey, string $date): TimeEntry {
        $project = Project::factory()->create(['organization_id' => $this->organization->id]);
        $entry = TimeEntry::factory()->create([
            'organization_id' => $this->organization->id,
            'user_id' => $this->owner->id,
            'project_id' => $project->id,
            'date' => $date,
            'started_at' => CarbonImmutable::parse($date . ' 09:00'),
            'ended_at' => CarbonImmutable::parse($date . ' 10:00'),
            'minutes' => 60,
            'exported' => false,
        ]);

        ExternalReference::query()->create([
            'organization_id' => $this->organization->id,
            'plugin_id' => TogglPlugin::ID,
            'external_type' => 'entry',
            'referenceable_type' => $entry->getMorphClass(),
            'referenceable_id' => $entry->getKey(),
            'external_id' => $externalKey,
            'payload' => [
                'fingerprint' => RemoteTimeFingerprint::fromParts(
                    CarbonImmutable::parse($date . ' 09:00'),
                    CarbonImmutable::parse($date . ' 10:00'),
                    null,
                    null,
                    false,
                ),
            ],
            'synced_at' => now(),
        ]);

        return $entry->fresh();
    }

    private function remote(string $externalKey, string $start, string $end, ?string $description = null): ImportedTimeEntry {
        return new ImportedTimeEntry(
            entryKey: $externalKey,
            clientName: null,
            projectName: null,
            activity: null,
            description: $description,
            startedAt: CarbonImmutable::parse($start),
            endedAt: CarbonImmutable::parse($end),
            billable: false,
        );
    }

    /**
     * @param  array<int, ImportedTimeEntry>  $entries
     * @return array<string, int>
     */
    private function ingest(array $entries, ?RemoteSyncWindow $window = null): array {
        $service = app(TogglImportService::class);
        $ingest = (new ReflectionClass($service))->getMethod('ingest');

        /** @var array<string, int> $result */
        $result = $ingest->invoke($service, $this->organization, $entries, ['default_user_id' => $this->owner->id], $window);

        return $result;
    }

    public function test_known_entry_in_a_locked_month_is_not_changed_and_reported_once(): void {
        $entry = $this->linkedEntry('toggl:111', '2026-07-10');
        $closure = $this->lockMonth(2026, 7);
        $changed = $this->remote('toggl:111', '2026-07-10 09:00', '2026-07-10 11:30', 'Nacharbeit');

        $first = $this->ingest([$changed]);

        $this->assertSame(1, $first['conflicts']);
        $this->assertSame(0, $first['updated']);
        $this->assertSame('2026-07-10 10:00:00', $entry->fresh()->ended_at?->format('Y-m-d H:i:s'));
        $this->assertSame(60, (int) $entry->fresh()->minutes);
        $case = IntegrationInboxItem::query()->where('dedupe_key', 'toggl-locked-month:toggl:111')->sole();
        $this->assertSame(IntegrationInboxItem::REASON_LOCKED_MONTH_CHANGED, $case->remote_snapshot['reason'] ?? null);
        $this->assertSame((int) $entry->id, (int) $case->referenceable_id);
        $this->assertSame(150, $case->remote_snapshot['remote']['minutes'] ?? null);
        $this->assertSame(__('integration.time_import.locked_month.changed'), $case->displayTitleText());

        $second = $this->ingest([$changed]);

        $this->assertSame(1, $second['conflicts']);
        $this->assertCount(1, $this->cases(TogglPlugin::ID));
        $this->assertSame(60, (int) $entry->fresh()->minutes);

        // Monat wieder offen: der Fremdstand wird übernommen, der Fall ist erledigt.
        $closure->update(['status' => MonthClosureStatus::Reopened]);
        $third = $this->ingest([$changed]);

        $this->assertSame(1, $third['updated']);
        $this->assertSame(150, (int) $entry->fresh()->minutes);
        $this->assertSame(IntegrationInboxStatus::ResolvedRemote, $case->fresh()?->status);
    }

    public function test_known_entry_is_not_moved_into_a_locked_month(): void {
        $entry = $this->linkedEntry('toggl:111', '2026-07-10');
        $this->lockMonth(2026, 6);

        $result = $this->ingest([$this->remote('toggl:111', '2026-06-20 09:00', '2026-06-20 10:00', 'Nacharbeit')]);

        $this->assertSame(1, $result['conflicts']);
        $this->assertSame('2026-07-10 09:00:00', $entry->fresh()->started_at?->format('Y-m-d H:i:s'));
        $this->assertSame(IntegrationInboxItem::REASON_LOCKED_MONTH_CHANGED, $this->cases(TogglPlugin::ID)->sole()->remote_snapshot['reason'] ?? null);
    }

    public function test_known_entry_in_an_open_month_is_updated_without_a_case(): void {
        $entry = $this->linkedEntry('toggl:111', '2026-07-10');
        $this->lockMonth(2026, 6);

        $result = $this->ingest([$this->remote('toggl:111', '2026-07-10 09:00', '2026-07-10 11:30', 'Nacharbeit')]);

        $this->assertSame(1, $result['updated']);
        $this->assertSame(0, $result['conflicts']);
        $this->assertSame(150, (int) $entry->fresh()->minutes);
        $this->assertCount(0, $this->cases(TogglPlugin::ID));
    }

    public function test_known_entry_moved_to_another_day_takes_its_date_along(): void {
        $entry = $this->linkedEntry('toggl:111', '2026-07-10');

        $result = $this->ingest([$this->remote('toggl:111', '2026-07-14 09:00', '2026-07-14 10:00', 'Verschoben')]);

        $this->assertSame(1, $result['updated']);
        $this->assertSame('2026-07-14 09:00:00', $entry->fresh()->started_at?->format('Y-m-d H:i:s'));
        $this->assertSame('2026-07-14', $entry->fresh()->date?->toDateString());
    }

    public function test_date_of_a_moved_entry_is_the_local_day_of_the_organization(): void {
        $this->organization->forceFill(['timezone' => 'Europe/Berlin'])->save();
        $entry = $this->linkedEntry('toggl:111', '2026-07-10');

        // 22:30 UTC ist in Berlin (Sommerzeit) schon 00:30 des Folgetags.
        $this->ingest([$this->remote('toggl:111', '2026-07-14 22:30', '2026-07-14 23:30')]);

        $this->assertSame('2026-07-14 22:30:00', $entry->fresh()->started_at?->format('Y-m-d H:i:s'));
        $this->assertSame('2026-07-15', $entry->fresh()->date?->toDateString());
    }

    public function test_known_entry_is_not_moved_out_of_a_locked_month(): void {
        $entry = $this->linkedEntry('toggl:111', '2026-06-20');
        $this->lockMonth(2026, 6);

        $result = $this->ingest([$this->remote('toggl:111', '2026-07-10 09:00', '2026-07-10 10:00')]);

        $this->assertSame(1, $result['conflicts']);
        $this->assertSame('2026-06-20', $entry->fresh()->date?->toDateString());
        $this->assertSame('2026-06-20 09:00:00', $entry->fresh()->started_at?->format('Y-m-d H:i:s'));
    }

    public function test_entry_deleted_remotely_stays_in_a_locked_month_and_goes_once_it_is_reopened(): void {
        $gone = $this->linkedEntry('toggl:111', '2026-07-10');
        $this->linkedEntry('toggl:222', '2026-07-11');
        $closure = $this->lockMonth(2026, 7);
        $delivered = [$this->remote('toggl:222', '2026-07-11 09:00', '2026-07-11 10:00')];
        // Der Lauf begann nach dem Anlegen der Referenzen — sonst gälten sie als ungelesen.
        $window = new RemoteSyncWindow(CarbonImmutable::parse('2026-07-01'), CarbonImmutable::parse('2026-07-31'), CarbonImmutable::now()->addMinutes(5));

        $first = $this->ingest($delivered, $window);
        $this->ingest($delivered, $window);

        $this->assertSame(0, $first['removed']);
        $this->assertNotNull(TimeEntry::query()->withoutGlobalScopes()->find($gone->getKey()));
        $case = $this->cases(TogglPlugin::ID)->sole();
        $this->assertSame('toggl-locked-month:toggl:111', $case->dedupe_key);
        $this->assertSame(IntegrationInboxItem::REASON_LOCKED_MONTH_DELETED, $case->remote_snapshot['reason'] ?? null);
        $this->assertSame(__('integration.time_import.locked_month.deleted'), $case->displayTitleText());

        $closure->update(['status' => MonthClosureStatus::Reopened]);
        $third = $this->ingest($delivered, $window);

        $this->assertSame(1, $third['removed']);
        $this->assertNull(TimeEntry::query()->withoutGlobalScopes()->find($gone->getKey()));
        $this->assertSame(IntegrationInboxStatus::ResolvedRemote, $case->fresh()?->status);
    }
}
