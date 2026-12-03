<?php
/*
 * Created on   : Thu Dec 03 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : TimesheetResolverTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Time;

use App\Enums\Project\ProjectStatus;
use App\Models\Platform\User;
use App\Models\Project\Project;
use App\Models\Time\Timesheet;
use App\Services\Timesheet\TimesheetResolver;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Ein offener Stundenzettel je Projekt, Person und Tag — auch wenn ein zweites Gerät ihn in
 * demselben Moment anlegt (MVP-1957). Die echte Gleichzeitigkeit misst MariaDB; hier legt ein
 * Beobachter den fremden Zettel genau zwischen Suche und Anlage an.
 */
class TimesheetResolverTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    public function test_a_sheet_created_by_another_device_meanwhile_is_used(): void {
        $this->setUpOrganization(['timezone' => 'UTC']);
        $user = User::factory()->user()->create(['organization_id' => $this->organization->id]);
        $project = Project::create(['organization_id' => $this->organization->id, 'name' => 'Außendienst', 'status' => ProjectStatus::Active->value, 'created_by' => $user->id]);
        $day = CarbonImmutable::parse('2030-01-15');
        $inserted = null;
        Timesheet::creating(function () use (&$inserted, $project, $user, $day): void {
            $inserted ??= (int) DB::table('timesheets')->insertGetId([
                'organization_id' => $this->organization->id, 'project_id' => $project->id, 'user_id' => $user->id,
                'work_date' => $day->toDateTimeString(), 'status' => 'draft', 'created_at' => now(), 'updated_at' => now(),
            ]);
        });

        [$sheet, $created] = app(TimesheetResolver::class)->openOrCreate($project, (int) $user->id, $day, ['customer_name' => 'Frau Muster']);

        $this->assertFalse($created);
        $this->assertSame($inserted, (int) $sheet->id);
        $this->assertSame('Frau Muster', $sheet->fresh()?->customer_name, 'Kopfdaten füllen nur leere Felder.');
        $this->assertSame(1, Timesheet::query()->where('project_id', $project->id)->count());
    }
}
