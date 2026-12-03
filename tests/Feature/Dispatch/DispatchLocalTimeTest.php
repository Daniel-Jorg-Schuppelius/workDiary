<?php
/*
 * Created on   : Thu Dec 03 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : DispatchLocalTimeTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Dispatch;

use App\Enums\Diary\{Mode, Status};
use App\Enums\Shift\ScheduledShiftStatus;
use App\Enums\Vacation\VacationStatus;
use App\Models\Absence\Vacation;
use App\Models\Diary\DiaryEntry;
use App\Models\Platform\User;
use App\Models\Schedule\ScheduledShift;
use App\Services\Compliance\ComplianceViolation;
use App\Services\Dispatch\{DispatchConflictChecker, GapFillSuggester};
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/** Aufträge führen UTC, Schichten Ortszeit der Organisation; der Konfliktprüfer vergleicht beides in Ortszeit (MVP-1960). */
final class DispatchLocalTimeTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $worker;

    protected function setUp(): void {
        parent::setUp();
        $this->travelTo('2027-07-01 10:00:00');
        $this->setUpOrganization(['timezone' => 'Europe/Berlin']);
        $this->organization->forceFill(['settings' => ['compliance' => ['mode' => 'warn']]])->save();
        $this->worker = $this->orgUser();
    }

    /** Schicht 08 bis 12 Uhr: Ein Auftrag ab 12 Uhr Ortszeit überschneidet sich nicht, einer bis 08:30 Uhr schon. */
    public function test_overlap_is_compared_in_local_time(): void {
        foreach (['2027-07-12', '2028-01-10'] as $day) {
            $this->shift($day, '08:00', '12:00');
            $this->assertNotContains('overlap', $this->codes($day . ' 12:00', $day . ' 13:00'), $day);
            $this->assertContains('overlap', $this->codes($day . ' 11:30', $day . ' 13:00'), $day);
            $this->assertNotContains('overlap', $this->codes($day . ' 07:00', $day . ' 08:00'), $day);
            $this->assertContains('overlap', $this->codes($day . ' 07:00', $day . ' 08:30'), $day);
        }
    }

    /** Ruhezeit 11 Stunden: Schichtende 22 Uhr, der nächste Auftrag darf um 09 Uhr Ortszeit beginnen, nicht um 08 Uhr. */
    public function test_rest_period_is_compared_in_local_time(): void {
        foreach (['2027-07-12' => '2027-07-13', '2028-01-10' => '2028-01-11'] as $day => $next) {
            $this->shift($day, '14:00', '22:00');
            $this->assertNotContains('rest_period', $this->codes($next . ' 09:00', $next . ' 10:00'), $day);
            $this->assertContains('rest_period', $this->codes($next . ' 08:30', $next . ' 10:00'), $day);
        }
    }

    /** Ein Auftrag um 00:30 Uhr gehört zum neuen Tag: Der Urlaub des Vortags stört ihn nicht. */
    public function test_the_day_of_a_night_order_is_local(): void {
        Vacation::create(['organization_id' => $this->organization->id, 'user_id' => $this->worker->id, 'start_date' => '2027-07-10', 'end_date' => '2027-07-11', 'status' => VacationStatus::Approved->value]);

        $this->assertNotContains('vacation_conflict', $this->codes('2027-07-12 00:30', '2027-07-12 02:00'));
        $this->assertContains('vacation_conflict', $this->codes('2027-07-11 00:30', '2027-07-11 02:00'));
        $this->assertNotContains('vacation_conflict', $this->codes('2027-07-09 23:00', '2027-07-09 23:59'));
    }

    /** Ein Vorschlag für den freien Nachmittag trifft nicht auf den Auftrag am Vormittag. */
    public function test_gap_suggestions_check_the_offered_time(): void {
        $this->shift('2027-07-12', '08:00', '17:00');
        $this->order('2027-07-12 08:00', '2027-07-12 12:00');
        DiaryEntry::factory()->create(['organization_id' => $this->organization->id, 'mode' => Mode::Backlog->value, 'status' => Status::Planned->value, 'assigned_user_id' => null, 'start_at' => null, 'end_at' => null, 'service_minutes' => 60]);

        $suggestions = app(GapFillSuggester::class)->suggestFor($this->worker, CarbonImmutable::parse('2027-07-12'));
        $this->assertNotSame([], $suggestions);
        $this->assertSame('12:00', $suggestions[0]['slot']['start']);
        $this->assertSame([], array_values(array_filter($suggestions[0]['warnings'], static fn (string $w): bool => str_contains($w, 'anderen Auftrag'))));
    }

    /** @return list<string> */
    private function codes(string $from, string $to): array {
        $entry = $this->order($from, $to);
        $codes = array_map(static fn (ComplianceViolation $v): string => $v->code, app(DispatchConflictChecker::class)->check($entry)->violations);
        $entry->delete();

        return $codes;
    }

    private function order(string $from, string $to): DiaryEntry {
        return DiaryEntry::factory()->create([
            'organization_id' => $this->organization->id, 'user_id' => $this->worker->id, 'assigned_user_id' => $this->worker->id, 'mode' => Mode::Fixed->value, 'status' => Status::Open->value,
            'start_at' => CarbonImmutable::parse($from, 'Europe/Berlin')->utc(), 'end_at' => CarbonImmutable::parse($to, 'Europe/Berlin')->utc(),
        ]);
    }

    private function shift(string $day, string $from, string $to): void {
        ScheduledShift::factory()->create(['organization_id' => $this->organization->id, 'user_id' => $this->worker->id, 'date' => $day, 'start_time' => $from, 'end_time' => $to, 'status' => ScheduledShiftStatus::Published]);
    }
}
