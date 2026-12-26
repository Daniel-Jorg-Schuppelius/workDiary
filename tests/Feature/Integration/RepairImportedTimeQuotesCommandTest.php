<?php
/*
 * Created on   : Thu Dec 24 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : RepairImportedTimeQuotesCommandTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Integration;

use App\Enums\TimeApproval\MonthClosureStatus;
use App\Models\Integration\ExternalReference;
use App\Models\Platform\User;
use App\Models\Project\Project;
use App\Models\Time\{MonthClosure, TimeEntry};
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * `integration:repair-imported-time-quotes` (MVP-2121): verdoppelte
 * Anführungszeichen aus CSV-Importen vor MVP-2113 fallen aus der Beschreibung;
 * API-Importe, abgerechnete Zeiten und freigegebene Monate bleiben.
 */
final class RepairImportedTimeQuotesCommandTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private const string COMMAND = 'integration:repair-imported-time-quotes';

    private User $owner;

    private int $sequence = 0;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        $this->owner = User::factory()->create(['organization_id' => $this->organization->id]);
    }

    /** @param  array<string, mixed>  $attributes */
    private function imported(string $description, string $source = 'csv', array $attributes = [], string $date = '2026-07-14'): TimeEntry {
        $start = CarbonImmutable::parse($date . ' 09:00:00', 'UTC');
        $entry = TimeEntry::factory()->create(array_replace([
            'organization_id' => $this->organization->id,
            'user_id' => $this->owner->id,
            'project_id' => Project::factory()->create(['organization_id' => $this->organization->id])->id,
            'date' => $date,
            'started_at' => $start,
            'ended_at' => $start->addHour(),
            'minutes' => 60,
            'description' => $description,
            'exported' => false,
        ], $attributes));

        ExternalReference::query()->create([
            'organization_id' => $this->organization->id,
            'plugin_id' => 'kimai',
            'external_type' => 'entry',
            'referenceable_type' => $entry->getMorphClass(),
            'referenceable_id' => $entry->getKey(),
            'external_id' => ($source === 'csv' ? 'csv:' : 'kimai:') . (++$this->sequence),
            'payload' => ['source' => $source],
            'synced_at' => now(),
        ]);

        return $entry;
    }

    private function descriptionOf(TimeEntry $entry): ?string {
        return TimeEntry::query()->withoutGlobalScopes()->findOrFail($entry->getKey())->description;
    }

    public function test_dry_run_names_the_entry_and_the_run_decodes_the_quotes(): void {
        $escaped = $this->imported('Haus ""Nord"" — Wartung ""Heizung""');
        $clean = $this->imported('Haus "Süd" — Wartung');

        $this->artisan(self::COMMAND, ['--dry-run' => true])
            ->expectsOutputToContain('Zeit #' . $escaped->id . ' (kimai) · würde korrigiert')
            ->assertSuccessful();
        $this->assertSame('Haus ""Nord"" — Wartung ""Heizung""', $this->descriptionOf($escaped));

        $this->artisan(self::COMMAND)->expectsOutputToContain('1 Zeit(en) korrigiert')->assertSuccessful();
        $this->assertSame('Haus "Nord" — Wartung "Heizung"', $this->descriptionOf($escaped));
        $this->assertSame('Haus "Süd" — Wartung', $this->descriptionOf($clean));

        $this->artisan(self::COMMAND)->expectsOutputToContain('0 Zeit(en) korrigiert')->assertSuccessful();
    }

    public function test_api_imports_billed_entries_and_released_months_stay(): void {
        MonthClosure::query()->create([
            'organization_id' => $this->organization->id, 'user_id' => $this->owner->id, 'period_year' => 2026, 'period_month' => 6,
            'status' => MonthClosureStatus::Locked, 'days_total' => 30, 'days_with_attendance' => 0, 'days_closed' => 0,
        ]);
        $api = $this->imported('Angebot ""B""', 'api');
        $billed = $this->imported('Angebot ""C""', attributes: ['exported' => true]);
        $locked = $this->imported('Angebot ""D""', date: '2026-06-10');

        $this->artisan(self::COMMAND)
            ->expectsOutputToContain('Zeit #' . $billed->id . ' (kimai) · bleibt: abgerechnet')
            ->expectsOutputToContain('Zeit #' . $locked->id . ' (kimai) · bleibt: Monat freigegeben')
            ->expectsOutputToContain('0 Zeit(en) korrigiert; unverändert: 1 in freigegebenen Monaten, 1 abgerechnet')
            ->assertSuccessful();

        $this->assertSame('Angebot ""B""', $this->descriptionOf($api));
        $this->assertSame('Angebot ""C""', $this->descriptionOf($billed));
        $this->assertSame('Angebot ""D""', $this->descriptionOf($locked));
    }
}
