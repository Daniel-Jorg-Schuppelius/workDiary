<?php
/*
 * Created on   : Sun Nov 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : OpenProjectLockedMonthTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Plugins;

use App\Enums\Integration\IntegrationInboxStatus;
use App\Enums\TimeApproval\MonthClosureStatus;
use App\Models\Integration\IntegrationInboxItem;
use App\Models\Platform\{PluginSetting, User};
use App\Models\Project\Project;
use App\Models\Time\{MonthClosure, TimeEntry};
use App\Plugins\OpenProject\{OpenProjectConfig, OpenProjectPlugin};
use App\Plugins\OpenProject\Services\{OpenProjectImportService, OpenProjectStructureSync};
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WithOrganization;
use Tests\Support\FakePluginHttp;
use Tests\TestCase;

/** Monatssperre im OpenProject-Import: freigegebene Monate bleiben unberührt, der Fremdstand steht einmal im Eingang. */
class OpenProjectLockedMonthTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private const string BASE = 'https://op.example.test/api/v3';

    private User $owner;

    /** @var array<string, mixed> */
    private array $config;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();

        $this->owner = User::factory()->create(['organization_id' => $this->organization->id]);
        $this->organization->forceFill(['owner_id' => $this->owner->id])->save();

        PluginSetting::query()->create([
            'organization_id' => $this->organization->id,
            'plugin_id' => OpenProjectPlugin::ID,
            'enabled' => true,
            'settings' => ['base_url' => 'https://op.example.test', 'api_token' => 'test-token'],
        ]);
        $this->config = OpenProjectConfig::resolve($this->organization->id);

        Project::factory()->create([
            'organization_id' => $this->organization->id,
            'name' => 'Website',
            'is_default' => false,
        ]);
    }

    private function lockMay(): MonthClosure {
        return MonthClosure::query()->create([
            'organization_id' => $this->organization->id,
            'user_id' => $this->owner->id,
            'period_year' => 2026,
            'period_month' => 5,
            'status' => MonthClosureStatus::Locked,
            'days_total' => 31,
            'days_with_attendance' => 0,
            'days_closed' => 0,
        ]);
    }

    /** @param  array<int, array<string, mixed>>  $elements */
    private function hal(array $elements): array {
        return ['_embedded' => ['elements' => $elements], 'total' => count($elements)];
    }

    /** @return array{created: int, skipped: int, unmatched: int, updated: int, conflicts: int, removed: int} */
    private function importHours(string $hours): array {
        FakePluginHttp::fake([
            self::BASE . '/projects*' => FakePluginHttp::response($this->hal([['id' => 9, 'name' => 'Website', 'active' => true, '_links' => []]]), 200),
            self::BASE . '/work_packages*' => FakePluginHttp::response($this->hal([]), 200),
            self::BASE . '/users*' => FakePluginHttp::response($this->hal([]), 200),
            self::BASE . '/time_entries*' => FakePluginHttp::response($this->hal([[
                'id' => 111,
                'hours' => $hours,
                'spentOn' => '2026-05-26',
                'comment' => ['raw' => 'Bugfix'],
                '_links' => [
                    'project' => ['href' => '/api/v3/projects/9', 'title' => 'Website'],
                    'user' => ['href' => '/api/v3/users/3', 'title' => 'Tech'],
                ],
            ]]), 200),
        ]);

        return (new OpenProjectImportService(new OpenProjectStructureSync))->importFromApi(
            $this->organization,
            $this->config,
            CarbonImmutable::parse('2026-05-25'),
            CarbonImmutable::parse('2026-05-27'),
        );
    }

    /** @return Collection<int, IntegrationInboxItem> */
    private function cases(): Collection {
        return IntegrationInboxItem::query()
            ->where('plugin_id', OpenProjectPlugin::ID)
            ->where('case_type', IntegrationInboxItem::CASE_CONFLICT)
            ->get();
    }

    public function test_new_entry_in_a_locked_month_is_not_created_and_reported_once(): void {
        $closure = $this->lockMay();

        $first = $this->importHours('PT0H45M');
        $this->importHours('PT0H45M');

        $this->assertSame(0, $first['created']);
        $this->assertSame(1, $first['conflicts']);
        $this->assertSame(0, TimeEntry::query()->withoutGlobalScopes()->count());
        $case = $this->cases()->sole();
        $this->assertSame('openproject-locked-month:openproject:te:111', $case->dedupe_key);
        $this->assertSame(IntegrationInboxItem::REASON_LOCKED_MONTH_CREATED, $case->remote_snapshot['reason'] ?? null);
        $this->assertSame(IntegrationInboxStatus::Open, $case->status);

        $closure->update(['status' => MonthClosureStatus::Reopened]);
        $third = $this->importHours('PT0H45M');

        $this->assertSame(1, $third['created']);
        $entry = TimeEntry::query()->withoutGlobalScopes()->sole();
        $this->assertSame(45, (int) $entry->minutes);
        $this->assertSame(IntegrationInboxStatus::ResolvedCreated, $case->fresh()?->status);
    }

    public function test_known_entry_in_a_locked_month_is_not_changed_and_reported_once(): void {
        $this->assertSame(1, $this->importHours('PT0H45M')['created']);
        $closure = $this->lockMay();

        $first = $this->importHours('PT2H0M');
        $this->importHours('PT2H0M');

        $this->assertSame(1, $first['conflicts']);
        $this->assertSame(0, $first['updated']);
        $entry = TimeEntry::query()->withoutGlobalScopes()->sole();
        $this->assertSame(45, (int) $entry->minutes);
        $case = $this->cases()->sole();
        $this->assertSame(IntegrationInboxItem::REASON_LOCKED_MONTH_CHANGED, $case->remote_snapshot['reason'] ?? null);
        $this->assertSame((int) $entry->id, (int) $case->referenceable_id);
        $this->assertSame(120, $case->remote_snapshot['remote']['minutes'] ?? null);

        $closure->update(['status' => MonthClosureStatus::Reopened]);
        $third = $this->importHours('PT2H0M');

        $this->assertSame(1, $third['updated']);
        $this->assertSame(120, (int) $entry->fresh()->minutes);
        $this->assertSame(IntegrationInboxStatus::ResolvedRemote, $case->fresh()?->status);
    }

    public function test_open_month_is_imported_and_updated_without_a_case(): void {
        $this->assertSame(1, $this->importHours('PT0H45M')['created']);

        $result = $this->importHours('PT2H0M');

        $this->assertSame(1, $result['updated']);
        $this->assertSame(0, $result['conflicts']);
        $this->assertSame(120, (int) TimeEntry::query()->withoutGlobalScopes()->sole()->minutes);
        $this->assertCount(0, $this->cases());
    }
}
