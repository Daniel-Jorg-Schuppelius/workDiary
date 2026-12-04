<?php
/*
 * Created on   : Thu Dec 03 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : TimeCorrectionLocalDayTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\TimeApproval;

use App\Enums\Attendance\AttendanceStatus;
use App\Enums\TimeApproval\{MonthClosureStatus, TimeCorrectionStatus};
use App\Models\Platform\User;
use App\Models\Project\Project;
use App\Models\Time\{Attendance, MonthClosure, TimeEntry};
use App\Services\TimeApproval\{TimeCorrectionService, TimeCorrectionWorkflowException};
use App\Support\MorphMap;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/** Anwenden einer Zeitkorrektur: Tag und Monatssperre nach Ortstag, Pausen und Dauer neu gerechnet (MVP-1973). */
final class TimeCorrectionLocalDayTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private const string REASON = 'Der Beginn der Schicht war falsch gestempelt.';

    private User $user;

    protected function setUp(): void {
        parent::setUp();
        $this->travelTo('2027-07-20 10:00:00');
        $this->setUpOrganization(['timezone' => 'Europe/Berlin']);
        $this->user = $this->orgUser();
    }

    /** @return array<string, array{0: string, 1: string, 2: int, 3: bool}> Zeitzone, Beginn in UTC, gesperrter Monat, abgewiesen */
    public static function monthEdges(): array {
        return [
            // Berlin: 01.07. 00:30 Uhr Ortszeit ist in UTC noch der 30.06.
            '00:30 Uhr am Monatsersten, Vormonat gesperrt' => ['Europe/Berlin', '2027-06-30 22:30:00', 6, false],
            '00:30 Uhr am Monatsersten, Monat gesperrt' => ['Europe/Berlin', '2027-06-30 22:30:00', 7, true],
            '23:30 Uhr am Monatsletzten, Monat gesperrt' => ['Europe/Berlin', '2027-06-30 21:30:00', 6, true],
            // New York: 30.06. 23:30 Uhr Ortszeit ist in UTC schon der 01.07.
            'Westlich: 23:30 Uhr am Monatsletzten, Monat gesperrt' => ['America/New_York', '2027-07-01 03:30:00', 6, true],
            'Westlich: 23:30 Uhr am Monatsletzten, Folgemonat gesperrt' => ['America/New_York', '2027-07-01 03:30:00', 7, false],
        ];
    }

    #[DataProvider('monthEdges')]
    public function test_the_month_lock_follows_the_local_day_of_the_start(string $zone, string $start, int $lockedMonth, bool $blocked): void {
        $this->user->update(['preferences' => ['timezone' => $zone]]);
        $this->lockMonth($lockedMonth);

        $apply = fn () => $this->apply([
            'target_type' => MorphMap::alias(Attendance::class), 'target_id' => null, 'action' => 'create', 'before' => null,
            'after' => ['started_at' => $start, 'ended_at' => CarbonImmutable::parse($start)->addHours(2)->toDateTimeString()],
        ]);

        if ($blocked) {
            $this->assertMonthLocked($apply);
            $this->assertSame(0, Attendance::query()->count());

            return;
        }
        $apply();
        $this->assertSame(CarbonImmutable::parse($start, 'UTC')->setTimezone($zone)->toDateString(), Attendance::query()->firstOrFail()->date?->toDateString());
    }

    public function test_a_new_start_moves_the_booking_to_its_local_day_whoever_applies_it(): void {
        $entry = $this->entry(['date' => '2027-07-01', 'started_at' => '2027-06-30 22:30:00', 'ended_at' => '2027-07-01 00:30:00']);
        // Der Prüfer sitzt in einer anderen Zeitzone; der Tag bleibt der der betroffenen Person.
        $this->actingAs($this->orgAdmin(['preferences' => ['timezone' => 'Asia/Tokyo']]));

        $this->apply($this->update($entry, ['started_at' => '2027-06-30 21:30:00']));

        $entry->refresh();
        $this->assertSame('2027-06-30', $entry->date?->toDateString());
        $this->assertSame(180, $entry->minutes);
    }

    public function test_moving_a_booking_into_a_locked_month_is_refused(): void {
        $this->lockMonth(6);
        $entry = $this->entry(['date' => '2027-07-01', 'started_at' => '2027-06-30 22:30:00', 'ended_at' => '2027-07-01 00:30:00']);

        $this->assertMonthLocked(fn () => $this->apply($this->update($entry, ['started_at' => '2027-06-30 21:30:00'])));
        $this->assertSame('2027-07-01', $entry->refresh()->date?->toDateString());
    }

    public function test_a_date_given_in_the_request_is_kept_and_both_days_are_checked(): void {
        $entry = $this->entry(['date' => '2027-07-01', 'started_at' => '2027-07-01 08:00:00', 'ended_at' => '2027-07-01 10:00:00']);

        $this->apply($this->update($entry, ['date' => '2027-07-02', 'started_at' => '2027-07-02 08:00:00', 'ended_at' => '2027-07-02 10:00:00']));
        $this->assertSame('2027-07-02', $entry->refresh()->date?->toDateString());

        $this->lockMonth(6);
        $this->assertMonthLocked(fn () => $this->apply($this->update($entry, ['date' => '2027-07-03', 'started_at' => '2027-06-03 08:00:00'])));
    }

    public function test_new_times_recalculate_minutes_and_the_automatic_break(): void {
        $entry = $this->entry(['date' => '2027-07-05', 'started_at' => '2027-07-05 06:00:00', 'ended_at' => '2027-07-05 10:00:00', 'break_minutes' => 30]);
        $this->assertSame(210, $entry->minutes);
        $this->apply($this->update($entry, ['ended_at' => '2027-07-05 08:00:00']));
        $this->assertSame(90, $entry->refresh()->minutes);

        $attendance = $this->attendance('2027-07-06 06:00:00', '2027-07-06 15:00:00');
        $this->assertSame([30, 510], [$attendance->break_minutes_auto, $attendance->duration_minutes]);

        // Vier Stunden brauchen keine Mindestpause: 240 statt 210 Minuten.
        $this->apply($this->update($attendance, ['ended_at' => '2027-07-06 10:00:00']));
        $attendance->refresh();
        $this->assertSame([0, 240], [$attendance->break_minutes_auto, $attendance->duration_minutes]);
        $this->assertSame(AttendanceStatus::Adjusted, $attendance->status);
    }

    public function test_an_entered_break_replaces_the_automatic_one(): void {
        $attendance = $this->attendance('2027-07-06 06:00:00', '2027-07-06 15:00:00');

        $this->apply($this->update($attendance, ['break_minutes_manual' => 45]));
        $attendance->refresh();
        $this->assertSame([0, 45, 495], [$attendance->break_minutes_auto, $attendance->break_minutes_manual, $attendance->duration_minutes]);

        // 20 Minuten reichen nicht: die Mindestpause füllt auf 30 auf.
        $this->apply($this->update($attendance, ['break_minutes_manual' => 20]));
        $attendance->refresh();
        $this->assertSame([10, 20, 510], [$attendance->break_minutes_auto, $attendance->break_minutes_manual, $attendance->duration_minutes]);
    }

    public function test_a_note_leaves_the_breaks_alone(): void {
        $attendance = $this->attendance('2027-07-06 06:00:00', '2027-07-06 15:00:00');
        $attendance->forceFill(['break_minutes_auto' => 60])->save();

        $this->apply($this->update($attendance, ['note' => 'Werkstor']));

        $this->assertSame([60, 'Werkstor'], [$attendance->refresh()->break_minutes_auto, $attendance->note]);
    }

    private function lockMonth(int $month): void {
        MonthClosure::query()->create([
            'organization_id' => $this->organization->id, 'user_id' => $this->user->id,
            'period_year' => 2027, 'period_month' => $month, 'status' => MonthClosureStatus::Locked,
            'days_total' => 30, 'days_with_attendance' => 0, 'days_closed' => 0, 'days_open' => 0, 'warnings_count' => 0,
            'locked_at' => CarbonImmutable::now(),
        ]);
    }

    private function assertMonthLocked(callable $apply): void {
        try {
            $apply();
            $this->fail('Erwartete monthLocked.');
        } catch (TimeCorrectionWorkflowException $e) {
            $this->assertSame('monthLocked', $e->reasonCode);
        }
    }

    /** @param  array<string, mixed>  $item */
    private function apply(array $item): void {
        $service = app(TimeCorrectionService::class);
        // Der Antragstag liegt in einem offenen Monat; es zählt der Tag des Eintrags.
        $request = $service->createDraft($this->user, CarbonImmutable::parse('2027-05-10'), self::REASON, [$item], $this->user);
        $request = $service->submit($request, $this->user);
        $request->fill(['status' => TimeCorrectionStatus::Approved])->save();
        $service->apply($request);
    }

    /**
     * @param  array<string, mixed>  $after
     * @return array<string, mixed>
     */
    private function update(TimeEntry|Attendance $target, array $after): array {
        return ['target_type' => $target->getMorphClass(), 'target_id' => (int) $target->id, 'action' => 'update', 'before' => null, 'after' => $after];
    }

    /** @param  array<string, mixed>  $attributes */
    private function entry(array $attributes): TimeEntry {
        return TimeEntry::factory()->create($attributes + [
            'organization_id' => $this->organization->id, 'user_id' => $this->user->id,
            'project_id' => Project::factory()->create(['organization_id' => $this->organization->id])->id,
        ])->refresh();
    }

    private function attendance(string $start, string $end): Attendance {
        return Attendance::factory()->create([
            'organization_id' => $this->organization->id, 'user_id' => $this->user->id, 'date' => substr($start, 0, 10),
            'started_at' => $start, 'ended_at' => $end, 'break_minutes_auto' => 0, 'break_minutes_manual' => 0, 'status' => AttendanceStatus::Closed,
        ])->refresh();
    }
}
