<?php
/*
 * Created on   : Sun Nov 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : RepairImportedTimeDatesCommandTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Integration;

use App\Enums\TimeApproval\MonthClosureStatus;
use App\Models\Integration\ExternalReference;
use App\Models\Platform\{Organization, User};
use App\Models\Project\Project;
use App\Models\Time\{MonthClosure, TimeEntry};
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * `integration:repair-imported-time-dates`: das Datum importierter Zeiten folgt
 * dem Ortstag ihres Beginns; freigegebene Monate, abgerechnete Zeiten, hier
 * erfasste und Dauer-Importe bleiben unberührt.
 */
final class RepairImportedTimeDatesCommandTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private const string COMMAND = 'integration:repair-imported-time-dates';

    private User $owner;

    private int $sequence = 0;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        $this->organization->forceFill(['timezone' => 'Europe/Berlin'])->save();
        $this->owner = User::factory()->create(['organization_id' => $this->organization->id]);
    }

    /**
     * @param  array<string, mixed>|null  $payload
     * @param  array<string, mixed>  $attributes
     */
    private function imported(string $date, string $startedAtUtc, ?array $payload = ['source' => 'api'], array $attributes = [], ?Organization $organization = null, string $pluginId = 'toggl'): TimeEntry {
        $organization ??= $this->organization;
        $start = CarbonImmutable::parse($startedAtUtc, 'UTC');
        $entry = TimeEntry::factory()->create(array_replace([
            'organization_id' => $organization->id,
            'user_id' => $organization->is($this->organization) ? $this->owner->id : User::factory()->create(['organization_id' => $organization->id])->id,
            'project_id' => Project::factory()->create(['organization_id' => $organization->id])->id,
            'date' => $date,
            'started_at' => $start,
            'ended_at' => $start->addHour(),
            'minutes' => 60,
            'exported' => false,
        ], $attributes));

        ExternalReference::query()->create([
            'organization_id' => $organization->id,
            'plugin_id' => $pluginId,
            'external_type' => 'entry',
            'referenceable_type' => $entry->getMorphClass(),
            'referenceable_id' => $entry->getKey(),
            'external_id' => $pluginId . ':' . (++$this->sequence),
            'payload' => $payload,
            'synced_at' => now(),
        ]);

        return $entry;
    }

    private function lockMonth(int $year, int $month): void {
        MonthClosure::query()->create([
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

    private function dateOf(TimeEntry $entry): ?string {
        return TimeEntry::query()->withoutGlobalScopes()->findOrFail($entry->getKey())->date?->toDateString();
    }

    public function test_dry_run_names_the_entry_and_the_run_moves_it_to_the_day_of_its_start(): void {
        $moved = $this->imported('2026-07-10', '2026-07-14 09:00:00');
        $correct = $this->imported('2026-07-10', '2026-07-10 09:00:00');

        $this->artisan(self::COMMAND, ['--dry-run' => true])
            ->expectsOutputToContain('Zeit #' . $moved->id . ' (toggl) · 2026-07-10 → 2026-07-14 · würde korrigiert')
            ->assertSuccessful();
        $this->assertSame('2026-07-10', $this->dateOf($moved));

        $this->artisan(self::COMMAND)
            ->expectsOutputToContain('1 Zeit(en) korrigiert')
            ->assertSuccessful();
        $this->assertSame('2026-07-14', $this->dateOf($moved));
        $this->assertSame('2026-07-10', $this->dateOf($correct));
        $this->assertSame('2026-07-14 09:00:00', TimeEntry::query()->withoutGlobalScopes()->findOrFail($moved->id)->started_at?->format('Y-m-d H:i:s'));

        // Zweiter Lauf: nichts mehr zu tun.
        $this->artisan(self::COMMAND)->expectsOutputToContain('0 Zeit(en) korrigiert')->assertSuccessful();
    }

    public function test_the_day_is_the_local_day_of_the_organization(): void {
        // 22:30 UTC ist in Berlin (Sommerzeit) schon 00:30 des Folgetags.
        $late = $this->imported('2026-07-14', '2026-07-14 22:30:00');
        // 23:15 UTC am 12. ist der 13. in Berlin: stimmt schon.
        $local = $this->imported('2026-07-13', '2026-07-12 23:15:00');

        $this->artisan(self::COMMAND)->expectsOutputToContain('1 Zeit(en) korrigiert')->assertSuccessful();

        $this->assertSame('2026-07-15', $this->dateOf($late));
        $this->assertSame('2026-07-13', $this->dateOf($local));
    }

    public function test_released_months_are_named_and_left_alone(): void {
        $this->lockMonth(2026, 6);
        $outOfLocked = $this->imported('2026-06-30', '2026-07-01 08:00:00');
        $intoLocked = $this->imported('2026-07-01', '2026-06-30 08:00:00');
        $open = $this->imported('2026-08-03', '2026-08-04 08:00:00');

        $this->artisan(self::COMMAND)
            ->expectsOutputToContain('Zeit #' . $outOfLocked->id . ' (toggl) · 2026-06-30 → 2026-07-01 · bleibt: Monat freigegeben')
            ->expectsOutputToContain('unverändert: 2 in freigegebenen Monaten')
            ->assertSuccessful();

        $this->assertSame('2026-06-30', $this->dateOf($outOfLocked));
        $this->assertSame('2026-07-01', $this->dateOf($intoLocked));
        $this->assertSame('2026-08-04', $this->dateOf($open));
    }

    public function test_invoiced_locally_recorded_and_duration_imports_stay(): void {
        $exported = $this->imported('2026-07-10', '2026-07-14 09:00:00', ['source' => 'csv'], ['exported' => true]);
        $pushed = $this->imported('2026-07-10', '2026-07-14 11:00:00', ['source' => 'push']);
        // Redmine und OpenProject führen Tag und Dauer; ihre Referenz nennt keine Quelle.
        $duration = $this->imported('2026-07-10', '2026-07-14 13:00:00', ['fingerprint' => 'abc'], [], null, 'redmine');
        $withoutTimes = $this->imported('2026-07-10', '2026-07-14 09:00:00', ['source' => 'api'], ['started_at' => null, 'ended_at' => null]);

        $this->artisan(self::COMMAND)
            ->expectsOutputToContain('Zeit #' . $exported->id . ' (toggl) · 2026-07-10 → 2026-07-14 · bleibt: abgerechnet')
            ->expectsOutputToContain('0 Zeit(en) korrigiert')
            ->assertSuccessful();

        foreach ([$exported, $pushed, $duration, $withoutTimes] as $entry) {
            $this->assertSame('2026-07-10', $this->dateOf($entry));
        }
    }

    public function test_the_organization_option_limits_the_run(): void {
        $own = $this->imported('2026-07-10', '2026-07-14 09:00:00');
        $other = Organization::factory()->create(['timezone' => 'Europe/Berlin']);
        $foreign = $this->imported('2026-07-10', '2026-07-14 09:00:00', ['source' => 'api'], [], $other);

        $this->artisan(self::COMMAND, ['--organization' => $this->organization->id])->assertSuccessful();

        $this->assertSame('2026-07-14', $this->dateOf($own));
        $this->assertSame('2026-07-10', $this->dateOf($foreign));
    }
}
