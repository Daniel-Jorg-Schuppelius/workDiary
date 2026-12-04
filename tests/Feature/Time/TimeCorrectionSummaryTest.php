<?php
/*
 * Created on   : Thu Dec 03 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : TimeCorrectionSummaryTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Time;

use App\Models\Platform\User;
use App\Models\Project\Project;
use App\Models\Time\{Attendance, TimeCorrectionItem, TimeEntry};
use App\Services\TimeApproval\{TimeCorrectionItemRows, TimeCorrectionService};
use App\Support\MorphMap;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/** Die Ansicht eines Korrekturantrags nennt lesbare Werte in Ortszeit statt JSON in UTC (MVP-1960). */
final class TimeCorrectionSummaryTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private const string REASON = 'Das Ausstempeln am Abend wurde leider vergessen.';

    public function test_times_are_readable_and_local_for_applicant_and_reviewer(): void {
        $this->travelTo('2028-01-05 10:00:00');
        $this->setUpOrganization(['timezone' => 'Europe/Berlin']);
        $user = User::factory()->user()->create(['organization_id' => $this->organization->id]);
        $project = Project::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Umbau Musterhalle']);

        $draft = app(TimeCorrectionService::class)->createDraft($user, CarbonImmutable::parse('2027-07-11'), self::REASON, [
            [
                'target_type' => MorphMap::alias(Attendance::class), 'target_id' => null, 'action' => 'create', 'before' => null,
                // 00:30 Uhr am 11.07.2027 und am 01.01.2028 in Berlin.
                'after' => ['date' => '2027-07-11', 'started_at' => '2027-07-10 22:30:00', 'ended_at' => '2027-12-31 23:30:00', 'status' => 'closed', 'break_minutes_manual' => 15],
            ],
            [
                'target_type' => MorphMap::alias(TimeEntry::class), 'target_id' => 7, 'action' => 'update',
                'before' => ['minutes' => 60, 'billable' => false], 'after' => ['minutes' => 90, 'project_id' => $project->id],
            ],
        ], $user);

        foreach ([[$user, 'corrections.show'], [$this->orgAdmin(), 'admin.corrections.show']] as [$viewer, $route]) {
            $html = $this->actingAs($viewer)->get(route($route, $draft))->assertOk()
                ->assertSeeTextInOrder(['Beginn:', '11.07.2027', '00:30'])->assertSeeTextInOrder(['Ende:', '01.01.2028', '00:30'])
                ->assertSeeText('Umbau Musterhalle')->assertSeeText('Abrechenbar:')->assertSeeText('Nein')
                ->assertDontSee('started_at')->assertDontSee('22:30')->assertDontSee('23:30')->getContent();
            // „60“ vorher, „90“ nachher; das unveränderte Feld steht auf beiden Seiten.
            $this->assertMatchesRegularExpression('~Minuten:</span><span[^>]*>60<.*Minuten:</span><span[^>]*font-semibold[^>]*>90<~s', (string) $html);
            $this->assertSame(2, substr_count((string) $html, 'Abrechenbar:'));
        }
    }

    /** Die Minuten unter „Nachher“ folgen aus Beginn, Ende und Pause, wie beim Anwenden (MVP-1973). */
    public function test_minutes_follow_from_the_new_times(): void {
        $this->setUpOrganization(['timezone' => 'Europe/Berlin']);
        $minutes = function (string $action, ?array $before, array $after): ?string {
            $item = new TimeCorrectionItem(['target_type' => MorphMap::alias(TimeEntry::class), 'action' => $action, 'before' => $before, 'after' => $after]);

            return array_column(app(TimeCorrectionItemRows::class)->for($item), 'after', 'label')['Minuten'] ?? null;
        };
        $before = ['started_at' => '2027-07-12 06:00:00', 'ended_at' => '2027-07-12 08:00:00', 'break_minutes' => 0, 'minutes' => 120];

        $this->assertSame('150', $minutes('update', $before, ['ended_at' => '2027-07-12 08:30:00']));
        $this->assertSame('105', $minutes('update', $before, ['break_minutes' => 15]));
        $this->assertSame('120', $minutes('update', $before, ['description' => 'neu']));
        // Eine genannte Dauer wirkt neben Beginn und Ende nicht.
        $this->assertSame('120', $minutes('update', $before, ['minutes' => 90]));
        $this->assertSame('90', $minutes('update', ['minutes' => 60], ['minutes' => 90]));
        $this->assertSame('240', $minutes('create', null, ['date' => '2027-07-12', 'started_at' => '2027-07-12 06:00:00', 'ended_at' => '2027-07-12 10:30:00', 'break_minutes' => 30]));
        // Umstellungsnacht: gespeichert ist UTC, es zählen echte Stunden.
        $this->assertSame('420', $minutes('create', null, ['started_at' => '2027-03-27 21:00:00', 'ended_at' => '2027-03-28 04:00:00']));
        $this->assertSame('kaputt', array_column(app(TimeCorrectionItemRows::class)->for(new TimeCorrectionItem(['target_type' => MorphMap::alias(TimeEntry::class), 'action' => 'create', 'after' => ['started_at' => 'kaputt', 'ended_at' => '2027-03-28 04:00:00']])), 'after', 'label')['Beginn']);
    }
}
