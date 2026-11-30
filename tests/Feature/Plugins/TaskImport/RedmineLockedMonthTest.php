<?php
/*
 * Created on   : Sun Nov 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : RedmineLockedMonthTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Plugins\TaskImport;

use App\Enums\Integration\{IntegrationInboxStatus, TaskImportLinkStatus};
use App\Enums\TimeApproval\MonthClosureStatus;
use App\Models\Integration\IntegrationInboxItem;
use App\Models\Platform\User;
use App\Models\Project\Project;
use App\Models\Time\{MonthClosure, TimeEntry};
use App\Plugins\Redmine\Models\{RedmineConnection, RedmineProjectLink};
use App\Plugins\Redmine\RedminePlugin;
use App\Plugins\Redmine\Services\RedmineImportService;
use App\Plugins\Support\OAuthConnectionStatus;
use App\Plugins\Support\TaskSync\SelfHostedInstance;
use App\Support\Tz;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\{WithOrganization, WithPluginSecrets};
use Tests\Support\FakePluginHttp;
use Tests\TestCase;

/** Monatssperre im Redmine-Zeitimport: anlegen, ändern und löschen lassen einen freigegebenen Monat unberührt. */
class RedmineLockedMonthTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;
    use WithPluginSecrets;

    private const string BASE = 'https://redmine.example.test';

    private User $worker;

    private string $today;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        $this->freezeSecond();
        $this->pluginSecret(RedminePlugin::ID, ['base_url' => self::BASE, 'api_key' => 'redmine-key']);
        $this->today = now()->toDateString();
        $instance = SelfHostedInstance::key(self::BASE);

        RedmineConnection::query()->forceCreate([
            'organization_id' => $this->organization->id,
            'source_id' => $instance,
            'source_name' => 'redmine.example.test',
            'source_url' => self::BASE,
            'status' => OAuthConnectionStatus::Active,
        ]);
        RedmineProjectLink::query()->forceCreate([
            'organization_id' => $this->organization->id,
            'source_project_id' => '7',
            'source_project_key' => 'portal',
            'source_project_name' => 'Kundenportal',
            'project_id' => Project::factory()->create(['organization_id' => $this->organization->id])->id,
            'status' => TaskImportLinkStatus::Active,
            'import_confirmed_at' => now(),
            'is_time_import_enabled' => true,
        ]);

        $this->worker = $this->orgUser();
        $this->actingAs($this->orgAdmin())
            ->post(route('admin.redmine.users.map'), ['redmine_user' => $instance . ':3', 'user' => $this->worker->sqid])
            ->assertSessionHas('success');
    }

    private function lockCurrentMonth(): MonthClosure {
        $day = CarbonImmutable::parse($this->today);

        return MonthClosure::query()->create([
            'organization_id' => $this->organization->id,
            'user_id' => $this->worker->id,
            'period_year' => $day->year,
            'period_month' => $day->month,
            'status' => MonthClosureStatus::Locked,
            'days_total' => $day->daysInMonth,
            'days_with_attendance' => 0,
            'days_closed' => 0,
        ]);
    }

    /**
     * @param  array<int, float>  $hoursById  Redmine-ID → Stunden
     * @return array{created: int, updated: int, skipped: int, unresolved_users: int, conflicts: int, removed: int, failed: int}
     */
    private function importTimes(array $hoursById, ?string $spentOn = null): array {
        $times = [];
        foreach ($hoursById as $id => $hours) {
            $times[] = ['id' => $id, 'project' => ['id' => 7, 'name' => 'Kundenportal'], 'issue' => null, 'user' => ['id' => 3, 'name' => 'Erika Muster'], 'activity' => ['id' => 9, 'name' => 'Entwicklung'], 'hours' => $hours, 'comments' => 'Arbeit ' . $id, 'spent_on' => $spentOn ?? $this->today];
        }
        FakePluginHttp::fake([
            self::BASE . '/issues.json*' => FakePluginHttp::response(['issues' => [], 'total_count' => 0, 'offset' => 0, 'limit' => 100]),
            self::BASE . '/issue_statuses.json' => FakePluginHttp::response(['issue_statuses' => [['id' => 1, 'name' => 'Neu', 'is_closed' => false]]]),
            self::BASE . '/projects.json*' => FakePluginHttp::response(['projects' => [['id' => 7, 'identifier' => 'portal', 'name' => 'Kundenportal']], 'total_count' => 1]),
            self::BASE . '/time_entries.json*' => FakePluginHttp::response(['time_entries' => $times, 'total_count' => count($times), 'offset' => 0, 'limit' => 100]),
            self::BASE . '/users/current.json' => FakePluginHttp::response(['user' => ['id' => 3, 'login' => 'erika', 'firstname' => 'Erika', 'lastname' => 'Muster']]),
        ]);

        return app(RedmineImportService::class)->importTimes($this->organization);
    }

    /** @return Collection<int, IntegrationInboxItem> */
    private function cases(): Collection {
        return IntegrationInboxItem::query()
            ->where('plugin_id', RedminePlugin::ID)
            ->where('case_type', IntegrationInboxItem::CASE_CONFLICT)
            ->get();
    }

    public function test_new_entry_in_a_locked_month_is_not_created_and_reported_once(): void {
        $closure = $this->lockCurrentMonth();

        $first = $this->importTimes([5001 => 1.5]);
        $this->importTimes([5001 => 1.5]);

        $this->assertSame(0, $first['created']);
        $this->assertSame(1, $first['conflicts']);
        $this->assertSame(0, TimeEntry::query()->withoutGlobalScopes()->count());
        $case = $this->cases()->sole();
        $this->assertSame(IntegrationInboxItem::REASON_LOCKED_MONTH_CREATED, $case->remote_snapshot['reason'] ?? null);
        $this->assertSame(IntegrationInboxStatus::Open, $case->status);

        $closure->update(['status' => MonthClosureStatus::Reopened]);
        $third = $this->importTimes([5001 => 1.5]);

        $this->assertSame(1, $third['created']);
        $entry = TimeEntry::query()->withoutGlobalScopes()->sole();
        $this->assertSame((int) $this->worker->id, (int) $entry->user_id);
        $this->assertSame(90, (int) $entry->minutes);
        $this->assertSame(IntegrationInboxStatus::ResolvedCreated, $case->fresh()?->status);
    }

    public function test_known_entries_in_a_locked_month_are_neither_changed_nor_deleted(): void {
        $this->assertSame(2, $this->importTimes([5001 => 1.0, 5002 => 2.0])['created']);
        $this->lockCurrentMonth();
        // Referenzen jünger als der Abrufbeginn löscht kein Lauf (Karenz).
        $this->travel(5)->minutes();

        $first = $this->importTimes([5001 => 1.25, 5002 => 2.0]);
        $this->importTimes([5001 => 1.25, 5002 => 2.0]);

        $this->assertSame(1, $first['conflicts']);
        $this->assertSame(0, $first['updated']);
        $this->assertEqualsCanonicalizing([60, 120], TimeEntry::query()->withoutGlobalScopes()->pluck('minutes')->map(fn ($m): int => (int) $m)->all());
        $case = $this->cases()->sole();
        $this->assertSame(IntegrationInboxItem::REASON_LOCKED_MONTH_CHANGED, $case->remote_snapshot['reason'] ?? null);
        $this->assertSame(75, $case->remote_snapshot['remote']['minutes'] ?? null);

        // 5001 fehlt jetzt in Redmine: im freigegebenen Monat bleibt die Zeit stehen.
        $gone = $this->importTimes([5002 => 2.0]);

        $this->assertSame(0, $gone['removed']);
        $this->assertSame(2, TimeEntry::query()->withoutGlobalScopes()->count());
        $this->assertSame(IntegrationInboxItem::REASON_LOCKED_MONTH_DELETED, $this->cases()->sole()->remote_snapshot['reason'] ?? null);
    }

    public function test_open_month_is_updated_without_a_case(): void {
        $this->assertSame(1, $this->importTimes([5001 => 1.0])['created']);

        $result = $this->importTimes([5001 => 1.25]);

        $this->assertSame(1, $result['updated']);
        $this->assertSame(0, $result['conflicts']);
        $this->assertSame(75, (int) TimeEntry::query()->withoutGlobalScopes()->sole()->minutes);
        $this->assertCount(0, $this->cases());
    }

    public function test_entry_with_local_times_takes_them_along_to_the_new_day(): void {
        $this->assertSame(1, $this->importTimes([5001 => 1.5])['created']);
        $timezone = Tz::ofOrganization($this->organization);
        $entry = TimeEntry::query()->withoutGlobalScopes()->sole();
        // Uhrzeiten von Hand nachgetragen: Redmine kennt nur Tag und Dauer.
        $start = CarbonImmutable::parse($this->today . ' 08:00:00', $timezone);
        $entry->forceFill(['started_at' => $start->utc(), 'ended_at' => $start->addMinutes(90)->utc()])->save();
        $yesterday = CarbonImmutable::parse($this->today)->subDay()->toDateString();

        $result = $this->importTimes([5001 => 2.0], $yesterday);

        $this->assertSame(1, $result['updated']);
        $entry->refresh();
        $this->assertSame($yesterday, $entry->date->toDateString());
        $this->assertSame($yesterday . ' 08:00', $entry->started_at->copy()->setTimezone($timezone)->format('Y-m-d H:i'));
        $this->assertSame($yesterday . ' 10:00', $entry->ended_at->copy()->setTimezone($timezone)->format('Y-m-d H:i'));
        $this->assertSame(120, (int) $entry->minutes);
    }

    public function test_entry_without_times_only_moves_its_date(): void {
        $this->assertSame(1, $this->importTimes([5001 => 1.5])['created']);
        $yesterday = CarbonImmutable::parse($this->today)->subDay()->toDateString();

        $this->assertSame(1, $this->importTimes([5001 => 1.5], $yesterday)['updated']);

        $entry = TimeEntry::query()->withoutGlobalScopes()->sole();
        $this->assertSame($yesterday, $entry->date->toDateString());
        $this->assertNull($entry->started_at);
        $this->assertSame(90, (int) $entry->minutes);
    }
}
