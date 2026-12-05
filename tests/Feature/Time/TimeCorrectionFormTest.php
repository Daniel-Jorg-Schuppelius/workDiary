<?php
/*
 * Created on   : Thu Dec 03 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : TimeCorrectionFormTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Time;

use App\Enums\Attendance\AttendanceStatus;
use App\Enums\Project\ProjectStatus;
use App\Enums\Task\TaskStatus;
use App\Enums\TimeApproval\{MonthClosureStatus, TimeCorrectionStatus};
use App\Enums\TimeEntry\TimeEntryActivityType;
use App\Models\Classification\ActivityCategory;
use App\Models\Diary\DiaryEntry;
use App\Models\Platform\{Organization, User};
use App\Models\Project\{Project, Task};
use App\Models\Time\{Attendance, MonthClosure, TimeCorrectionItem, TimeCorrectionRequest, TimeEntry};
use App\Services\TimeApproval\{ClosureLockMemo, TimeCorrectionService};
use App\Support\MorphMap;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/** Korrekturantrag mit normalen Feldern in Ortszeit statt JSON in UTC (MVP-1973). */
final class TimeCorrectionFormTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private const string REASON = 'Das Ausstempeln am Abend wurde leider vergessen.';

    private User $user;

    private Project $project;

    protected function setUp(): void {
        parent::setUp();
        $this->travelTo('2027-11-20 10:00:00');
        $this->setUpOrganization(['timezone' => 'Europe/Berlin']);
        $this->user = $this->orgUser();
        $this->project = Project::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Umbau Musterhalle', 'status' => ProjectStatus::Active]);
    }

    public function test_the_dialog_shows_fields_instead_of_json(): void {
        ActivityCategory::factory()->create(['organization_id' => $this->organization->id, 'label' => 'Werkstattpflege', 'active' => true]);
        $html = (string) $this->actingAs($this->user)->get(route('corrections.create', ['date' => '2027-07-05']))->assertOk()
            ->assertSeeText(__('time-correction.items.title'))->assertSeeText(__('Beginn (Uhrzeit)'))->assertSeeText('Umbau Musterhalle')->assertSeeText('Werkstattpflege')
            ->assertDontSee('JSON')->assertDontSeeText('Items')->assertDontSeeText('time-correction.')->getContent();

        foreach (['date', 'start', 'end', 'end_date', 'break_minutes', 'minutes', 'project', 'task', 'diary_entry', 'activity_type', 'category', 'billable', 'description', 'note'] as $field) {
            $this->assertStringContainsString("fieldName(i, '{$field}')", $html, $field);
        }
        // Was der Dienst ableitet oder die Art bestimmt, steht nicht zur Wahl.
        foreach (['kind', 'status', 'source', 'duration_minutes', 'before', 'after'] as $field) {
            $this->assertStringNotContainsString("fieldName(i, '{$field}')", $html, $field);
        }
        $this->assertStringContainsString('&quot;date&quot;:&quot;2027-07-05&quot;', $html);
    }

    public function test_targets_carry_the_current_values_in_local_time(): void {
        [$task, $order, $category] = [
            Task::factory()->create(['organization_id' => $this->organization->id, 'project_id' => $this->project->id, 'status' => TaskStatus::Done]),
            DiaryEntry::factory()->create(['organization_id' => $this->organization->id, 'project_id' => $this->project->id, 'user_id' => $this->user->id]),
            ActivityCategory::factory()->create(['organization_id' => $this->organization->id, 'active' => false, 'label' => 'Altes Lager']),
        ];
        $this->project->update(['status' => ProjectStatus::Archived]);
        $entry = $this->entry('2027-07-05 06:15:20', '2027-07-05 08:00:00', [
            'break_minutes' => 15, 'description' => 'Tor gestrichen', 'task_id' => $task->id, 'diary_entry_id' => $order->id, 'activity_category_id' => $category->id, 'billable' => true,
        ]);
        $attendance = $this->attendance('2027-07-05 20:00:00', '2027-07-06 04:00:00');

        $json = $this->actingAs($this->user)->getJson(route('corrections.targets', ['date' => '2027-07-05']))->assertOk()->json();
        $row = $json[MorphMap::alias(TimeEntry::class)][0];

        $this->assertSame([
            'date' => '2027-07-05', 'start' => '08:15', 'end' => '10:00', 'end_date' => '', 'break_minutes' => '15', 'minutes' => '89', 'description' => 'Tor gestrichen',
            'project' => $this->project->sqid, 'task' => $task->sqid, 'diary_entry' => $order->sqid, 'activity_type' => 'project', 'category' => $category->sqid, 'billable' => '1',
        ], $row['values']);
        // Erledigte Aufgabe, stillgelegtes Projekt und alte Kategorie bleiben wählbar, solange die Buchung daran hängt.
        $this->assertSame([$task->sqid], array_column($row['tasks'], 'id'));
        $this->assertSame(['project' => 'Umbau Musterhalle', 'category' => 'Altes Lager', 'activity_type' => ''], $row['current']);
        $this->assertSame(
            ['date' => '2027-07-05', 'start' => '22:00', 'end' => '06:00', 'end_date' => '', 'break_minutes' => '0', 'note' => ''],
            $json[MorphMap::alias(Attendance::class)][0]['values'],
        );
        $this->assertSame('', $json['zone_note']);
        $this->assertSame($entry->sqid, $row['id']);
    }

    public function test_unchanged_values_are_not_stored_and_before_comes_from_the_entry(): void {
        $entry = $this->entry('2027-07-05 06:15:20', '2027-07-05 08:00:00', ['description' => "Tor\ngestrichen", 'billable' => true]);

        $this->store(['target_id' => $entry->sqid, 'action' => 'update'] + ['end' => '11:30', 'description' => "Tor\r\ngestrichen "] + $this->valuesOf($entry))->assertSessionHasNoErrors();

        $item = $this->lastItem();
        $this->assertSame(['ended_at' => '2027-07-05 09:30:00'], $item->after);
        $this->assertSame('2027-07-05 06:15:20', $item->before['started_at']);
        $this->assertSame(['2027-07-05 08:00:00', 104, $this->project->id], [$item->before['ended_at'], $item->before['minutes'], $item->before['project_id']]);
        $this->assertArrayNotHasKey('task_id', $item->before);

        $this->apply();
        $this->assertSame(['2027-07-05 06:15:20', 194], [$entry->refresh()->started_at?->toDateTimeString(), $entry->minutes]);
    }

    public function test_a_change_without_a_difference_is_refused_at_the_row(): void {
        $entry = $this->entry('2027-07-05 06:15:20', '2027-07-05 08:00:00');

        $this->store(['target_id' => $entry->sqid, 'action' => 'update'] + $this->valuesOf($entry))->assertSessionHasErrors(['items.0.target_id' => __('time-correction.error.no_change')]);
        $this->assertSame(0, TimeCorrectionRequest::query()->count());
    }

    /** @return array<string, array{0: string, 1: string, 2: string, 3: string, 4: string}> Tag, Beginn, Ende in Ortszeit; Beginn und Ende in UTC */
    public static function localTimes(): array {
        return [
            'Sommer' => ['2027-07-05', '08:00', '16:30', '2027-07-05 06:00:00', '2027-07-05 14:30:00'],
            'Winter' => ['2027-01-11', '08:00', '16:30', '2027-01-11 07:00:00', '2027-01-11 15:30:00'],
            'über Mitternacht' => ['2027-07-05', '22:00', '06:00', '2027-07-05 20:00:00', '2027-07-06 04:00:00'],
            '00:30 Uhr am Monatsersten' => ['2027-07-01', '00:30', '02:00', '2027-06-30 22:30:00', '2027-07-01 00:00:00'],
            'Umstellung auf Sommerzeit (28.03.2027)' => ['2027-03-28', '01:30', '03:30', '2027-03-28 00:30:00', '2027-03-28 01:30:00'],
            'Umstellung auf Winterzeit (31.10.2027)' => ['2027-10-31', '01:30', '03:30', '2027-10-30 23:30:00', '2027-10-31 02:30:00'],
            'Ende in der zweiten Stunde der Winterumstellung' => ['2027-10-31', '02:30', '02:15', '2027-10-31 00:30:00', '2027-10-31 01:15:00'],
            'Nachtschicht in die Winterumstellung' => ['2027-10-30', '22:00', '06:00', '2027-10-30 20:00:00', '2027-10-31 05:00:00'],
        ];
    }

    #[DataProvider('localTimes')]
    public function test_a_new_attendance_is_entered_in_local_time(string $date, string $start, string $end, string $startUtc, string $endUtc): void {
        $this->store(['target_type' => MorphMap::alias(Attendance::class), 'action' => 'create', 'date' => $date, 'start' => $start, 'end' => $end, 'break_minutes' => '', 'note' => ' Werkstor ', 'project' => 'wird übergangen'])
            ->assertSessionHasNoErrors();

        $item = $this->lastItem();
        $this->assertSame(['started_at' => $startUtc, 'ended_at' => $endUtc, 'date' => $date, 'note' => 'Werkstor'], $item->after);
        $this->assertNull($item->before);

        $this->apply();
        $attendance = Attendance::query()->where('user_id', $this->user->id)->firstOrFail();
        $this->assertSame([$date, $startUtc, $endUtc], [$attendance->date?->toDateString(), $attendance->started_at?->toDateTimeString(), $attendance->ended_at?->toDateTimeString()]);
    }

    public function test_a_time_the_clock_change_skips_is_refused_at_the_field(): void {
        $row = ['target_type' => MorphMap::alias(Attendance::class), 'action' => 'create', 'date' => '2027-03-28'];
        $this->store($row + ['start' => '02:30', 'end' => '05:00'])->assertSessionHasErrors(['items.0.start' => __('time-correction.error.no_such_time')]);
        $this->store($row + ['start' => '01:00', 'end' => '02:30'])->assertSessionHasErrors(['items.0.end' => __('time-correction.error.no_such_time')]);
        $this->store(['date' => '2027-03-27'] + $row + ['start' => '22:00', 'end' => '02:30'])->assertSessionHasErrors(['items.0.end']);
    }

    /** @return array<string, array{0: array<string, string>, 1: string}> Zeile, Feld mit Fehler */
    public static function incompleteRows(): array {
        $booking = ['target_type' => 'time_entries', 'action' => 'create', 'date' => '2027-07-05'];
        $attendance = ['target_type' => 'attendances', 'action' => 'create', 'date' => '2027-07-05'];

        return [
            'Buchung ohne Tag' => [['date' => '', 'minutes' => '60'] + $booking, 'date'],
            'Buchung ohne Zeit' => [$booking, 'minutes'],
            'Buchung ohne Ende' => [['start' => '08:00'] + $booking, 'end'],
            'Buchung ohne Beginn' => [['end' => '08:00'] + $booking, 'start'],
            'Buchung über 24 Stunden' => [['minutes' => '1441'] + $booking, 'minutes'],
            'Buchung mit zu langer Pause' => [['start' => '08:00', 'end' => '20:00', 'break_minutes' => '601'] + $booking, 'break_minutes'],
            'Buchung mit unbekanntem Projekt' => [['minutes' => '60', 'project' => 'gibtesnicht'] + $booking, 'project'],
            'Buchung mit unbekanntem Tätigkeitstyp' => [['minutes' => '60', 'activity_type' => 'absence'] + $booking, 'activity_type'],
            'Anwesenheit ohne Beginn' => [$attendance, 'start'],
            'Anwesenheit ohne Ende' => [['start' => '08:00'] + $attendance, 'end'],
            'Anwesenheit mit gleicher Uhrzeit' => [['start' => '08:00', 'end' => '08:00'] + $attendance, 'end'],
            'Uhrzeit unlesbar' => [['start' => 'acht', 'end' => '08:00'] + $attendance, 'start'],
        ];
    }

    /** @param  array<string, string>  $row */
    #[DataProvider('incompleteRows')]
    public function test_missing_and_impossible_values_are_named_at_the_field(array $row, string $field): void {
        $this->store($row)->assertSessionHasErrors('items.0.' . $field);
        $this->assertSame(0, TimeCorrectionRequest::query()->count());
    }

    public function test_the_dialog_keeps_open_with_the_errors(): void {
        $this->actingAs($this->user)->post(route('corrections.store'), $this->payload(['action' => 'create', 'date' => '2027-07-05']), ['X-Entry-Dialog' => '1'])
            ->assertStatus(422)->assertJsonValidationErrors(['items.0.minutes']);

        // Auch eine Ablehnung aus dem Dienst bleibt im Dialog, statt auf die Liste zu führen.
        $this->actingAs($this->user)->post(route('corrections.store'), $this->payload(['action' => 'create', 'after' => '{"hourly_rate": "999.00"}']), ['X-Entry-Dialog' => '1'])
            ->assertStatus(422)->assertJsonValidationErrors(['items.0']);
    }

    public function test_inputs_survive_a_failed_attempt(): void {
        $hr = $this->orgAdmin();
        $this->actingAs($hr)->from(route('corrections.create'))->post(route('corrections.store'), $this->payload(
            ['action' => 'create', 'date' => '2027-07-05', 'start' => '08:00'],
            ['user_id' => $this->user->sqid],
        ))->assertRedirect(route('corrections.create'));

        $html = (string) $this->actingAs($hr)->get(route('corrections.create'))->assertOk()->getContent();
        $this->assertStringContainsString('&quot;start&quot;:&quot;08:00&quot;', $html);
        $this->assertStringContainsString('items.0.end', $html);
        $this->assertMatchesRegularExpression('~value="' . $this->user->sqid . '"\s+selected~', $html);
    }

    public function test_a_new_booking_with_times_and_one_with_a_duration(): void {
        $task = Task::factory()->create(['organization_id' => $this->organization->id, 'project_id' => $this->project->id, 'status' => TaskStatus::Open]);
        $this->store(['action' => 'create', 'date' => '2027-07-05', 'start' => '08:00', 'end' => '10:00', 'break_minutes' => '15', 'minutes' => '999',
            'project' => $this->project->sqid, 'task' => $task->sqid, 'diary_entry' => '-', 'activity_type' => 'admin', 'billable' => '', 'description' => 'Nachtrag'])->assertSessionHasNoErrors();
        $this->assertSame(
            ['started_at' => '2027-07-05 06:00:00', 'ended_at' => '2027-07-05 08:00:00', 'date' => '2027-07-05', 'break_minutes' => 15, 'project_id' => $this->project->id, 'task_id' => $task->id, 'description' => 'Nachtrag'],
            $this->lastItem()->after,
        );
        $this->apply();
        $entry = TimeEntry::query()->where('description', 'Nachtrag')->firstOrFail();
        $this->assertSame([105, TimeEntryActivityType::Project, $task->id], [$entry->minutes, $entry->activity_type, (int) $entry->task_id]);

        $this->store(['action' => 'create', 'date' => '2027-07-06', 'start' => '', 'end' => '', 'break_minutes' => '30', 'minutes' => '45', 'project' => '', 'activity_type' => 'meeting', 'billable' => '0', 'description' => 'Besprechung'])->assertSessionHasNoErrors();
        $this->assertSame(['date' => '2027-07-06', 'minutes' => 45, 'activity_type' => 'meeting', 'billable' => false, 'description' => 'Besprechung'], $this->lastItem()->after);
        $this->apply();
        $entry = TimeEntry::query()->where('description', 'Besprechung')->firstOrFail();
        $this->assertSame([45, TimeEntryActivityType::Meeting, false, null], [$entry->minutes, $entry->activity_type, $entry->billable, $entry->project_id]);
    }

    public function test_changing_the_day_moves_start_end_and_date(): void {
        $entry = $this->entry('2027-07-05 20:00:00', '2027-07-06 00:30:00');

        $this->store(['target_id' => $entry->sqid, 'action' => 'update', 'date' => '2027-07-08'] + $this->valuesOf($entry))->assertSessionHasNoErrors();
        $this->assertSame(['started_at' => '2027-07-08 20:00:00', 'ended_at' => '2027-07-09 00:30:00', 'date' => '2027-07-08'], $this->lastItem()->after);
        $this->apply();
        $this->assertSame(['2027-07-08', 270], [$entry->refresh()->date?->toDateString(), $entry->minutes]);
    }

    public function test_times_can_be_replaced_by_a_duration_and_back(): void {
        $entry = $this->entry('2027-07-05 06:00:00', '2027-07-05 08:00:00', ['break_minutes' => 30]);

        $this->store(['target_id' => $entry->sqid, 'action' => 'update', 'start' => '', 'end' => '', 'minutes' => '75'] + $this->valuesOf($entry))->assertSessionHasNoErrors();
        $this->assertSame(['started_at' => null, 'ended_at' => null, 'break_minutes' => 0, 'minutes' => 75], $this->lastItem()->after);
        $this->apply();
        $this->assertSame([75, null, 0], [$entry->refresh()->minutes, $entry->started_at, $entry->break_minutes]);

        $this->store(['target_id' => $entry->sqid, 'action' => 'update', 'start' => '08:00', 'end' => '09:00'] + $this->valuesOf($entry))->assertSessionHasNoErrors();
        $this->assertSame(['started_at' => '2027-07-05 06:00:00', 'ended_at' => '2027-07-05 07:00:00'], $this->lastItem()->after);
        $this->apply();
        $this->assertSame(60, $entry->refresh()->minutes);
    }

    public function test_the_second_hour_of_the_clock_change_and_long_spans_stay_untouched(): void {
        // 02:30–02:50 Uhr in der ersten und in der zweiten Stunde; dazu genau 24 Stunden und 50 Stunden Gerätelaufzeit.
        $first = $this->entry('2027-10-31 00:30:00', '2027-10-31 00:50:00');
        $entry = $this->entry('2027-10-31 01:30:00', '2027-10-31 01:50:00');
        $day = $this->entry('2027-07-05 06:00:00', '2027-07-06 06:00:00');
        $long = TimeEntry::factory()->machine()->create([
            'organization_id' => $this->organization->id, 'user_id' => $this->user->id, 'project_id' => $this->project->id,
            'date' => '2027-07-07', 'started_at' => '2027-07-07 06:00:00', 'ended_at' => '2027-07-09 08:00:00',
        ])->refresh();

        foreach ([[$first, '2027-10-31', ''], [$entry, '2027-10-31', ''], [$day, '2027-07-05', '2027-07-06'], [$long, '2027-07-07', '2027-07-09']] as [$target, $date, $endDate]) {
            $values = $this->valuesOf($target, $date);
            $this->assertSame($endDate, $values['end_date']);
            $this->store(['target_id' => $target->sqid, 'action' => 'update', 'description' => 'Nur der Text'] + $values)->assertSessionHasNoErrors();
            $this->assertSame(['description' => 'Nur der Text'], $this->lastItem()->after);
        }

        $this->store(['target_id' => $entry->sqid, 'action' => 'update', 'end' => '02:55'] + $this->valuesOf($entry, '2027-10-31'))->assertSessionHasNoErrors();
        $this->assertSame(['ended_at' => '2027-10-31 01:55:00'], $this->lastItem()->after);
    }

    public function test_project_task_and_category_only_as_the_person_may_book_them(): void {
        $foreign = Organization::factory()->create();
        $entry = $this->entry('2027-07-05 06:00:00', '2027-07-05 08:00:00');
        $otherProject = Project::factory()->create(['organization_id' => $this->organization->id, 'status' => ProjectStatus::Active]);
        $row = ['target_id' => $entry->sqid, 'action' => 'update'];
        $values = $this->valuesOf($entry);

        $this->store($row + ['project' => Project::factory()->create(['organization_id' => $foreign->id, 'status' => ProjectStatus::Active])->sqid] + $values)->assertSessionHasErrors('items.0.project');
        $this->store($row + ['project' => Project::factory()->create(['organization_id' => $this->organization->id, 'status' => ProjectStatus::Archived])->sqid] + $values)->assertSessionHasErrors('items.0.project');
        $this->store($row + ['project' => (string) $otherProject->id] + $values)->assertSessionHasErrors('items.0.project');
        $this->store($row + ['task' => Task::factory()->create(['organization_id' => $this->organization->id, 'project_id' => $otherProject->id])->sqid] + $values)->assertSessionHasErrors('items.0.task');
        $this->store($row + ['task' => Task::factory()->create(['organization_id' => $this->organization->id, 'project_id' => $this->project->id, 'status' => TaskStatus::Done])->sqid] + $values)->assertSessionHasErrors('items.0.task');
        $this->store($row + ['category' => ActivityCategory::factory()->create(['organization_id' => $foreign->id])->sqid] + $values)->assertSessionHasErrors('items.0.category');
        $this->store($row + ['category' => ActivityCategory::factory()->create(['organization_id' => $this->organization->id, 'active' => false])->sqid] + $values)->assertSessionHasErrors('items.0.category');
        $this->store($row + ['diary_entry' => DiaryEntry::factory()->create(['organization_id' => $foreign->id])->sqid] + $values)->assertSessionHasErrors('items.0');
        $this->assertSame(0, TimeCorrectionRequest::query()->count());
    }

    public function test_switching_the_project_takes_task_and_order_along(): void {
        $task = Task::factory()->create(['organization_id' => $this->organization->id, 'project_id' => $this->project->id]);
        $other = Project::factory()->create(['organization_id' => $this->organization->id, 'status' => ProjectStatus::Active]);
        $order = DiaryEntry::factory()->create(['organization_id' => $this->organization->id, 'project_id' => $this->project->id, 'user_id' => $this->user->id]);
        $fitting = DiaryEntry::factory()->create(['organization_id' => $this->organization->id, 'project_id' => $other->id, 'user_id' => $this->user->id]);

        foreach ([[$order, ['project_id' => $other->id, 'task_id' => null, 'diary_entry_id' => null]], [$fitting, ['project_id' => $other->id, 'task_id' => null]]] as [$attached, $after]) {
            $entry = $this->entry('2027-07-05 06:00:00', '2027-07-05 08:00:00', ['task_id' => $task->id, 'diary_entry_id' => $attached->id]);
            // Ohne Aufgaben und Aufträge des neuen Projekts sendet das Formular beide Felder nicht.
            $this->store(['target_id' => $entry->sqid, 'action' => 'update', 'project' => $other->sqid] + array_diff_key($this->valuesOf($entry), ['task' => true, 'diary_entry' => true]))->assertSessionHasNoErrors();
            $this->assertSame($after, $this->lastItem()->after);
        }
    }

    public function test_a_booking_can_lose_and_gain_its_project(): void {
        $entry = $this->entry('2027-07-05 06:00:00', '2027-07-05 08:00:00');

        $this->store(['target_id' => $entry->sqid, 'action' => 'update', 'project' => '', 'activity_type' => 'internal'] + $this->valuesOf($entry))->assertSessionHasNoErrors();
        $this->assertSame(['project_id' => null, 'activity_type' => 'internal'], $this->lastItem()->after);
        $this->apply();
        $this->assertSame([null, TimeEntryActivityType::Internal], [$entry->refresh()->project_id, $entry->activity_type]);

        $this->store(['target_id' => $entry->sqid, 'action' => 'update', 'project' => $this->project->sqid] + $this->valuesOf($entry))->assertSessionHasNoErrors();
        $this->apply();
        $this->assertSame([$this->project->id, TimeEntryActivityType::Project], [(int) $entry->refresh()->project_id, $entry->activity_type]);
    }

    public function test_delete_needs_no_fields_and_keeps_the_old_values_readable(): void {
        $entry = $this->entry('2027-07-05 06:00:00', '2027-07-05 08:00:00', ['description' => 'Doppelt']);

        $this->store(['target_id' => $entry->sqid, 'action' => 'delete', 'start' => 'egal'] + ['start' => ''])->assertSessionHasErrors('items.0.start');
        $this->store(['target_id' => $entry->sqid, 'action' => 'delete'])->assertSessionHasNoErrors();
        $item = $this->lastItem();
        $this->assertNull($item->after);
        $this->assertSame('Doppelt', $item->before['description']);

        $this->apply();
        $this->assertNull(TimeEntry::query()->find($entry->id));
        $this->actingAs($this->user)->get(route('corrections.show', $item->time_correction_request_id))->assertOk()->assertSeeText('Doppelt')->assertSeeText('08:00');
    }

    public function test_an_open_attendance_gets_its_end_and_may_stay_open(): void {
        $attendance = Attendance::factory()->open()->create([
            'organization_id' => $this->organization->id, 'user_id' => $this->user->id, 'date' => '2027-07-05', 'started_at' => '2027-07-05 06:00:00',
        ]);
        $row = ['target_type' => MorphMap::alias(Attendance::class), 'target_id' => $attendance->sqid, 'action' => 'update'];

        $this->store($row + ['date' => '2027-07-05', 'start' => '07:45', 'end' => '', 'break_minutes' => '0', 'note' => ''])->assertSessionHasNoErrors();
        $this->assertSame(['started_at' => '2027-07-05 05:45:00'], $this->lastItem()->after);

        $this->store($row + ['date' => '2027-07-05', 'start' => '08:00', 'end' => '12:00', 'break_minutes' => '0', 'note' => ''])->assertSessionHasNoErrors();
        $this->apply();
        $attendance->refresh();
        $this->assertSame([AttendanceStatus::Adjusted, 240], [$attendance->status, $attendance->duration_minutes]);

        // Ein beendeter Eintrag wird nicht wieder geöffnet.
        $this->store($row + ['date' => '2027-07-05', 'start' => '08:00', 'end' => '', 'break_minutes' => '0', 'note' => ''])->assertSessionHasErrors('items.0.end');
    }

    public function test_entries_of_other_people_and_organizations_are_out_of_reach(): void {
        $colleague = $this->orgUser();
        $theirs = $this->entry('2027-07-05 06:00:00', '2027-07-05 08:00:00', ['user_id' => $colleague->id]);

        foreach (['update', 'delete'] as $action) {
            $this->store(['target_id' => $theirs->sqid, 'action' => $action, 'minutes' => '600'])->assertSessionHasErrors(['items.0.target_id' => __('time-correction.error.target_missing')]);
            $this->store(['target_id' => '', 'action' => $action])->assertSessionHasErrors(['items.0.target_id' => __('time-correction.error.target_required')]);
        }
        $this->actingAs($this->user)->post(route('corrections.store'), $this->payload(['action' => 'create'], ['user_id' => $colleague->sqid]))->assertForbidden();
        $this->actingAs($this->orgAdmin())->post(route('corrections.store'), $this->payload(
            ['action' => 'create', 'date' => '2027-07-05', 'minutes' => '60'],
            ['user_id' => User::factory()->create(['organization_id' => Organization::factory()->create()->id])->sqid],
        ))->assertNotFound();
        // Unlesbar heißt nicht „mich selbst“.
        $this->actingAs($this->orgAdmin())->post(route('corrections.store'), $this->payload(['action' => 'create', 'date' => '2027-07-05', 'minutes' => '60'], ['user_id' => 'unlesbar']))->assertNotFound();

        $foreign = Project::factory()->create(['organization_id' => Organization::factory()->create()->id, 'status' => ProjectStatus::Active]);
        $this->actingAs($this->user)->getJson(route('corrections.options', ['project' => $foreign->sqid]))->assertNotFound();
        $this->assertSame(0, TimeCorrectionRequest::query()->count());
    }

    public function test_options_list_the_open_tasks_and_orders_of_a_project(): void {
        $open = Task::factory()->create(['organization_id' => $this->organization->id, 'project_id' => $this->project->id, 'status' => TaskStatus::Open]);
        Task::factory()->create(['organization_id' => $this->organization->id, 'project_id' => $this->project->id, 'status' => TaskStatus::Done]);
        $order = DiaryEntry::factory()->create(['organization_id' => $this->organization->id, 'project_id' => $this->project->id, 'user_id' => $this->user->id]);

        $json = $this->actingAs($this->user)->getJson(route('corrections.options', ['project' => $this->project->sqid]))->assertOk()->json();
        $this->assertSame([[$open->sqid], [$order->sqid]], [array_column($json['tasks'], 'id'), array_column($json['orders'], 'id')]);

        $this->actingAs(User::factory()->create(['organization_id' => $this->organization->id]))->getJson(route('corrections.options', ['project' => $this->project->sqid]))->assertForbidden();
    }

    public function test_on_behalf_the_local_time_of_the_person_counts(): void {
        $this->user->update(['preferences' => ['timezone' => 'America/New_York']]);
        $hr = $this->orgAdmin();
        $attendance = $this->attendance('2027-07-06 01:00:00', '2027-07-06 03:30:00', ['date' => '2027-07-05']);

        $json = $this->actingAs($hr)->getJson(route('corrections.targets', ['date' => '2027-07-05', 'user' => $this->user->sqid]))->assertOk()->json();
        $row = $json[MorphMap::alias(Attendance::class)][0];
        $this->assertSame(['2027-07-05', '21:00', '23:30'], [$row['values']['date'], $row['values']['start'], $row['values']['end']]);
        $this->assertStringContainsString('21:00', $row['label']);
        $this->assertStringContainsString('America/New_York', $json['zone_note']);

        $this->actingAs($hr)->post(route('corrections.store'), $this->payload(
            ['target_type' => MorphMap::alias(Attendance::class), 'target_id' => $attendance->sqid, 'action' => 'update', 'end' => '22:30'] + $row['values'],
            ['user_id' => $this->user->sqid],
        ))->assertSessionHasNoErrors();

        $request = TimeCorrectionRequest::query()->firstOrFail();
        $this->assertSame([$this->user->id, $hr->id], [(int) $request->user_id, (int) $request->requested_by_user_id]);
        $this->assertSame(['ended_at' => '2027-07-06 02:30:00'], $this->lastItem()->after);
        // Die Ansicht zeigt, was eingegeben wurde — nicht die Uhrzeit des Betrachters.
        $this->actingAs($hr)->get(route('corrections.show', $request))->assertOk()->assertSeeText('22:30')->assertDontSeeText('04:30');
    }

    public function test_a_transferred_booking_is_refused_at_once(): void {
        $entry = $this->entry('2027-07-05 06:00:00', '2027-07-05 08:00:00', ['exported' => true]);

        foreach (['update' => ['description' => 'Neuer Text'], 'delete' => []] as $action => $fields) {
            $this->store(['target_id' => $entry->sqid, 'action' => $action] + $fields)
                ->assertSessionHasErrors(['items.0.target_id' => __('finance.error.entry_already_transferred')]);
        }
        $this->assertSame(0, TimeCorrectionRequest::query()->count());
    }

    public function test_the_request_names_days_in_a_locked_month(): void {
        $entry = $this->entry('2027-07-05 06:00:00', '2027-07-05 08:00:00');
        $this->store(['target_id' => $entry->sqid, 'action' => 'update', 'date' => '2027-08-02', 'start' => '08:00', 'end' => '10:00'])->assertSessionHasNoErrors();
        $request = TimeCorrectionRequest::query()->latest('id')->firstOrFail();
        $show = fn (): TestResponse => $this->actingAs($this->user)->get(route('corrections.show', $request));

        $show()->assertOk()->assertDontSeeText('05.07.2027.');
        MonthClosure::query()->create([
            'organization_id' => $this->organization->id, 'user_id' => $this->user->id,
            'period_year' => 2027, 'period_month' => 8, 'status' => MonthClosureStatus::Locked,
            'days_total' => 31, 'days_with_attendance' => 0, 'days_closed' => 0, 'days_open' => 0, 'warnings_count' => 0,
            'locked_at' => now(),
        ]);
        app(ClosureLockMemo::class)->flush();

        $this->assertSame(['2027-08-02'], app(TimeCorrectionService::class)->lockedDays($request->refresh()));
        $show()->assertOk()->assertSeeText(__('time-correction.locked_days', ['days' => '02.08.2027']));
    }

    public function test_json_of_older_clients_is_still_accepted(): void {
        $entry = $this->entry('2027-07-05 06:00:00', '2027-07-05 08:00:00');
        $order = DiaryEntry::factory()->create(['organization_id' => $this->organization->id, 'project_id' => $this->project->id, 'user_id' => $this->user->id]);

        $this->store(['target_type' => 'App\\Models\\Time\\TimeEntry', 'target_id' => (string) $entry->id, 'action' => 'update', 'before' => '{"minutes": 120}', 'after' => '{"ended_at": "2027-07-05 09:00:00"}', 'diary_entry' => $order->sqid])->assertSessionHasNoErrors();
        $item = $this->lastItem();
        $this->assertSame([['minutes' => 120], ['diary_entry_id' => $order->id, 'ended_at' => '2027-07-05 09:00:00']], [$item->before, $item->after]);
        $this->apply();
        $this->assertSame([180, $order->id], [$entry->refresh()->minutes, (int) $entry->diary_entry_id]);

        // Ohne „Vorher“ ergänzt der Server es aus dem Eintrag.
        $this->store(['target_id' => $entry->sqid, 'action' => 'update', 'after' => '{"kind": "travel"}'])->assertSessionHasNoErrors();
        $this->assertSame([['kind' => 'travel'], 180], [$this->lastItem()->after, $this->lastItem()->before['minutes']]);
    }

    /** @param  array<string, mixed>  $attributes */
    private function entry(string $start, string $end, array $attributes = []): TimeEntry {
        return TimeEntry::factory()->create($attributes + [
            'organization_id' => $this->organization->id, 'user_id' => $this->user->id, 'project_id' => $this->project->id,
            'date' => substr($start, 0, 10), 'started_at' => $start, 'ended_at' => $end, 'break_minutes' => 0, 'billable' => true,
        ])->refresh();
    }

    /** @param  array<string, mixed>  $attributes */
    private function attendance(string $start, string $end, array $attributes = []): Attendance {
        return Attendance::factory()->create($attributes + [
            'organization_id' => $this->organization->id, 'user_id' => $this->user->id, 'date' => substr($start, 0, 10), 'started_at' => $start, 'ended_at' => $end,
        ])->refresh();
    }

    /** @return array<string, string> Werte, mit denen der Dialog die Felder füllt */
    private function valuesOf(TimeEntry $entry, ?string $date = null): array {
        $rows = $this->actingAs($this->user)->getJson(route('corrections.targets', ['date' => $date ?? $entry->date?->toDateString()]))->assertOk()->json(MorphMap::alias(TimeEntry::class));

        return collect($rows)->firstWhere('id', $entry->sqid)['values'];
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, mixed>  $head
     * @return array<string, mixed>
     */
    private function payload(array $row, array $head = []): array {
        return $head + ['scope_date' => '2027-07-05', 'reason' => self::REASON, 'items' => [$row + ['target_type' => MorphMap::alias(TimeEntry::class)]]];
    }

    /** @param  array<string, mixed>  $row */
    private function store(array $row): TestResponse {
        $this->app['session']->flush();

        return $this->actingAs($this->user)->post(route('corrections.store'), $this->payload($row));
    }

    private function lastItem(): TimeCorrectionItem {
        return TimeCorrectionItem::query()->latest('id')->firstOrFail();
    }

    private function apply(): void {
        $request = TimeCorrectionRequest::query()->latest('id')->firstOrFail();
        $request->fill(['status' => TimeCorrectionStatus::Approved])->save();
        app(TimeCorrectionService::class)->apply($request);
    }
}
