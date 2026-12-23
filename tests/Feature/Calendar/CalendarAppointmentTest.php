<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : CalendarAppointmentTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Calendar;

use App\Enums\Calendar\CalendarShareLevel;
use App\Enums\Event\{EventStatus, EventVisibility};
use App\Enums\User\{Permission, UserRole};
use App\Models\Calendar\{CalendarShare, Event};
use App\Models\Facility\Room;
use App\Models\Platform\{LicenseFlagOverride, User};
use App\Services\Event\{IcsFeedService, RecurrenceService};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Termine im Kalender (Feature 209, MVP-2084): Einzeltermin, Serie mit Ausnahmen,
 * Sommerzeitwechsel, ganztägig und Änderung durch jemand anderen bleiben konsistent.
 */
class CalendarAppointmentTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $user;

    protected function setUp(): void {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-10 10:00:00'));
        $this->setUpOrganization();
        config()->set('events.materialization_days', 365);
        $this->user = $this->orgUser();
        $permission = config('permission.models.permission');
        $permission::findOrCreate(Permission::CalendarEventCreate->value, 'web');
        $this->user->givePermissionTo(Permission::CalendarEventCreate->value);
    }

    public function test_single_private_appointment_is_stored_in_utc_and_shown_as_wall_clock(): void {
        $this->actingAs($this->user)->get(route('calendar.appointments.create'))->assertOk();
        $this->store([
            'title' => 'Zahnreinigung',
            'started_at' => '2027-03-12T09:30',
            'ended_at' => '2027-03-12T10:15',
            'timezone' => 'Europe/Berlin',
            'is_private' => '1',
        ]);

        $event = Event::query()->where('title', 'Zahnreinigung')->firstOrFail();
        $this->assertSame('2027-03-12 08:30:00', $event->getRawOriginal('started_at'));
        $this->assertSame($this->user->id, $event->responsible_user_id);
        $this->assertSame(EventVisibility::Private, $event->visibility);

        $json = $this->actingAs($this->user)->getJson(route('calendar.events', ['start' => '2027-03-08', 'end' => '2027-03-14']))->assertOk();
        $json->assertJsonPath('0.title', 'Zahnreinigung')->assertJsonPath('0.start', '2027-03-12T09:30:00')->assertJsonPath('0.tone', 'primary');
    }

    public function test_without_permission_or_share_no_appointment_can_be_created(): void {
        // Support erhält nur Leserechte, nicht `calendar.event.create` (das alle anderen internen Rollen tragen).
        $other = $this->userWithRole(UserRole::Support->value);
        $this->assertFalse($other->can(Permission::CalendarEventCreate->value));

        $this->actingAs($other)->get(route('calendar.appointments.create'))->assertForbidden();
        $this->actingAs($other)->post(route('calendar.appointments.store'), [
            'title' => 'Nicht erlaubt',
            'started_at' => '2027-03-12T09:30',
            'ended_at' => '2027-03-12T10:15',
        ])->assertForbidden();

        // Mit Freigabe „bearbeiten“ geht es im fremden Kalender, auch ohne eigenes Recht.
        CalendarShare::factory()->between($this->user, $other)->level(CalendarShareLevel::Edit)->create();
        $this->actingAs($other)->get(route('calendar.appointments.create'))->assertOk()->assertSee($this->user->sqid);
    }

    public function test_all_day_appointment_covers_whole_local_days_also_across_daylight_saving(): void {
        // 28.03.2027: Umstellung auf Sommerzeit in Europa.
        $this->store([
            'title' => 'Fachmesse Nord',
            'started_at' => '2027-03-27T00:00',
            'ended_at' => '2027-03-28T00:00',
            'timezone' => 'Europe/Berlin',
            'is_all_day' => '1',
        ]);

        $event = Event::query()->where('title', 'Fachmesse Nord')->firstOrFail();
        $this->assertTrue($event->is_all_day);
        $this->assertSame('2027-03-26 23:00:00', $event->getRawOriginal('started_at'));
        // Ende des 28.03. in Sommerzeit: 23:59:59 MESZ = 21:59:59 UTC.
        $this->assertSame('2027-03-28 21:59:59', $event->getRawOriginal('ended_at'));

        $json = $this->actingAs($this->user)->getJson(route('calendar.events', ['start' => '2027-03-22', 'end' => '2027-03-31']))->assertOk();
        $json->assertJsonPath('0.start', '2027-03-27')->assertJsonPath('0.end', '2027-03-29');

        $ics = app(IcsFeedService::class)->feedForUser($this->user);
        $this->assertStringContainsString('DTSTART;VALUE=DATE:20270327', $ics);
        $this->assertStringContainsString('DTEND;VALUE=DATE:20270329', $ics);

        // Steht auch am zweiten Tag im Tagesfilter der Liste.
        $this->actingAs($this->user)->get(route('events.index', ['from' => '2027-03-28', 'to' => '2027-03-28']))->assertSee('Fachmesse Nord');
    }

    public function test_weekly_series_keeps_local_time_across_daylight_saving_change(): void {
        $this->store([
            'title' => 'Jour fixe',
            'started_at' => '2027-03-22T09:00',
            'ended_at' => '2027-03-22T10:00',
            'timezone' => 'Europe/Berlin',
            'recurrence_rule' => 'FREQ=WEEKLY;COUNT=3',
        ]);

        $starts = Event::query()->where('title', 'Jour fixe')->orderBy('started_at')->get()
            ->map(static fn (Event $event): string => $event->getRawOriginal('started_at'))->all();
        // 22.03. MEZ (UTC+1), 29.03. und 05.04. MESZ (UTC+2) — immer 9 Uhr Ortszeit.
        $this->assertSame(['2027-03-22 08:00:00', '2027-03-29 07:00:00', '2027-04-05 07:00:00'], $starts);
        $this->assertSame(
            ['2027-03-29 07:00:00', '2027-04-05 07:00:00'],
            Event::query()->whereNotNull('series_id')->orderBy('started_at')->pluck('original_started_at')->map(static fn ($at): string => Carbon::parse($at)->format('Y-m-d H:i:s'))->all(),
        );

        // Im Abo als UTC mit „Z“: ohne Zeitzone läse der Kalender des Abonnenten UTC als Ortszeit.
        $ics = app(IcsFeedService::class)->feedForUser($this->user);
        foreach (['20270322T080000Z', '20270329T070000Z', '20270405T070000Z'] as $start) {
            $this->assertStringContainsString('DTSTART:' . $start, $ics);
        }
        $this->assertStringNotContainsString('DTSTART:20270322T080000' . "\r\n", $ics);
    }

    public function test_series_with_deleted_moved_and_cancelled_occurrence_stays_consistent(): void {
        $master = $this->series('Teamrunde', 'FREQ=WEEKLY;COUNT=5');
        $occurrences = $master->occurrences()->orderBy('started_at')->get();
        $this->assertCount(4, $occurrences);
        [$deleted, $moved, $cancelled] = [$occurrences[0], $occurrences[1], $occurrences[2]];

        $this->actingAs($this->user)->delete(route('calendar.appointments.destroy', $deleted))->assertRedirect();
        $this->update($moved, ['started_at' => '2027-03-31T14:00', 'ended_at' => '2027-03-31T15:00', 'title' => 'Teamrunde (verschoben)']);
        $this->actingAs($this->user)->post(route('calendar.appointments.cancel', $cancelled), ['cancel_reason' => 'Feiertag'])->assertRedirect();

        // Die Materialisierung (Befehl und Dienst) stellt nichts wieder her und legt nichts doppelt an.
        $this->artisan('events:materialize-recurrences')->assertExitCode(0);
        app(RecurrenceService::class)->materialize($master->fresh());

        $master->refresh();
        $this->assertSame([$deleted->getRawOriginal('started_at')], $master->recurrence_exceptions);
        $rows = $master->occurrences()->orderBy('original_started_at')->get();
        $this->assertCount(3, $rows);
        $this->assertSame('Teamrunde (verschoben)', $rows[0]->title);
        $this->assertSame('2027-03-31 12:00:00', $rows[0]->getRawOriginal('started_at'));
        $this->assertSame($moved->getRawOriginal('original_started_at'), $rows[0]->getRawOriginal('original_started_at'));
        $this->assertTrue($rows[1]->isCancelled());
        $this->assertNull(Event::query()->find($deleted->id));
    }

    public function test_master_changes_follow_to_future_occurrences_without_overwriting_single_changes(): void {
        $master = $this->series('Abteilungsrunde', 'FREQ=WEEKLY;COUNT=4');
        $first = $master->occurrences()->orderBy('started_at')->firstOrFail();
        $this->update($first, ['title' => 'Abteilungsrunde mit Gast', 'started_at' => '2027-03-22T09:00', 'ended_at' => '2027-03-22T10:00']);

        $this->update($master->fresh(), ['title' => 'Bereichsrunde', 'description' => 'Neuer Raum', 'started_at' => '2027-03-15T09:00', 'ended_at' => '2027-03-15T10:00', 'recurrence_rule' => 'FREQ=WEEKLY;COUNT=4']);

        $titles = $master->occurrences()->orderBy('started_at')->pluck('title')->all();
        $this->assertSame(['Abteilungsrunde mit Gast', 'Bereichsrunde', 'Bereichsrunde'], $titles);
        $this->assertSame(['Neuer Raum', 'Neuer Raum', 'Neuer Raum'], $master->occurrences()->orderBy('started_at')->pluck('description')->all());

        // Privat gilt für die ganze Serie.
        $this->update($master->fresh(), ['title' => 'Bereichsrunde', 'started_at' => '2027-03-15T09:00', 'ended_at' => '2027-03-15T10:00', 'recurrence_rule' => 'FREQ=WEEKLY;COUNT=4', 'is_private' => '1']);
        $this->assertSame(0, $master->occurrences()->where('visibility', '!=', EventVisibility::Private->value)->count());
    }

    public function test_master_time_change_rebuilds_future_occurrences_and_keeps_the_past(): void {
        $master = $this->series('Frühbesprechung', 'FREQ=WEEKLY;COUNT=4', '2027-03-01T08:00', '2027-03-01T08:30');
        $past = $master->occurrences()->orderBy('started_at')->firstOrFail(); // 08.03., liegt vor „heute“ (10.03.)
        $this->assertSame('2027-03-08 07:00:00', $past->getRawOriginal('started_at'));

        $this->update($master->fresh(), ['title' => 'Frühbesprechung', 'started_at' => '2027-03-01T09:00', 'ended_at' => '2027-03-01T09:30', 'recurrence_rule' => 'FREQ=WEEKLY;COUNT=4']);

        $starts = $master->occurrences()->orderBy('started_at')->get()->map(static fn (Event $e): string => $e->getRawOriginal('started_at'))->all();
        // Vergangenes bleibt, künftige Termine stehen neu um 9 Uhr — ohne doppelten Termin in der Vergangenheit.
        $this->assertSame(['2027-03-08 07:00:00', '2027-03-15 08:00:00', '2027-03-22 08:00:00'], $starts);

        $this->artisan('events:materialize-recurrences')->assertExitCode(0);
        $this->assertSame(3, $master->occurrences()->count());
    }

    public function test_cancelling_the_series_cancels_future_occurrences(): void {
        $master = $this->series('Lauftreff', 'FREQ=WEEKLY;COUNT=3');

        $this->actingAs($this->user)->post(route('calendar.appointments.cancel', $master))->assertRedirect();

        $this->assertSame(0, $master->occurrences()->whereNull('cancelled_at')->count());
        $this->assertSame(EventStatus::Cancelled, $master->occurrences()->firstOrFail()->status);
        $this->artisan('events:materialize-recurrences')->assertExitCode(0);
        $this->assertSame(2, $master->occurrences()->count());
    }

    public function test_change_by_someone_else_in_between_is_not_overwritten(): void {
        $editor = $this->orgUser();
        CalendarShare::factory()->between($this->user, $editor)->level(CalendarShareLevel::Edit)->create();
        $this->store(['title' => 'Kundentermin', 'started_at' => '2027-03-12T09:00', 'ended_at' => '2027-03-12T10:00', 'timezone' => 'Europe/Berlin']);
        $event = Event::query()->where('title', 'Kundentermin')->firstOrFail();
        $stale = $event->version();

        $this->travel(5)->seconds();
        $this->actingAs($editor)->put(route('calendar.appointments.update', $event), [
            'version' => $stale,
            'title' => 'Kundentermin (verlegt)',
            'started_at' => '2027-03-12T11:00',
            'ended_at' => '2027-03-12T12:00',
            'timezone' => 'Europe/Berlin',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->actingAs($this->user)->from(route('calendar.index'))->put(route('calendar.appointments.update', $event), [
            'version' => $stale,
            'title' => 'Kundentermin alt',
            'started_at' => '2027-03-12T09:00',
            'ended_at' => '2027-03-12T10:00',
            'timezone' => 'Europe/Berlin',
        ])->assertSessionHasErrors('version');

        $event->refresh();
        $this->assertSame('Kundentermin (verlegt)', $event->title);
        $this->assertSame('2027-03-12 10:00:00', $event->getRawOriginal('started_at'));
    }

    /** @param array<string, mixed> $payload */
    private function store(array $payload): void {
        $this->actingAs($this->user)->post(route('calendar.appointments.store'), $payload)
            ->assertRedirect()->assertSessionHasNoErrors();
    }

    public function test_staff_member_books_a_room_for_a_meeting_and_a_second_booking_is_refused(): void {
        $room = Room::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Besprechungsraum Ost']);
        $this->actingAs($this->user)->get(route('calendar.appointments.create'))->assertOk()->assertSee('Besprechungsraum Ost');

        $this->store([
            'title' => 'Abstimmung Angebot',
            'started_at' => '2027-03-12T09:00',
            'ended_at' => '2027-03-12T10:00',
            'timezone' => 'Europe/Berlin',
            'room_id' => $room->sqid,
        ]);
        $event = Event::query()->where('title', 'Abstimmung Angebot')->firstOrFail();
        $this->assertSame([$room->id], $event->rooms()->pluck('rooms.id')->all());
        $this->assertSame('2027-03-12 08:00:00', $event->rooms()->first()?->pivot->getRawOriginal('started_at'));

        $colleague = $this->orgUser();
        $colleague->givePermissionTo(Permission::CalendarEventCreate->value);
        $this->actingAs($colleague)->from(route('calendar.index'))->post(route('calendar.appointments.store'), [
            'title' => 'Zweite Runde',
            'started_at' => '2027-03-12T09:30',
            'ended_at' => '2027-03-12T10:30',
            'timezone' => 'Europe/Berlin',
            'room_id' => $room->sqid,
        ])->assertRedirect()->assertSessionHasErrors('room_id');
        $this->assertFalse(Event::query()->where('title', 'Zweite Runde')->exists());

        // Verschoben bleibt der Raum dabei und wandert mit; leer gewählt gibt ihn frei.
        $this->update($event, ['title' => 'Abstimmung Angebot', 'started_at' => '2027-03-12T11:00', 'ended_at' => '2027-03-12T12:00', 'room_id' => $room->sqid]);
        $this->assertSame('2027-03-12 10:00:00', $event->rooms()->first()?->pivot->getRawOriginal('started_at'));
        $this->update($event, ['title' => 'Abstimmung Angebot', 'started_at' => '2027-03-12T11:00', 'ended_at' => '2027-03-12T12:00', 'room_id' => '']);
        $this->assertSame(0, $event->rooms()->count());
    }

    public function test_room_is_refused_for_private_appointments_and_series(): void {
        $room = Room::factory()->create(['organization_id' => $this->organization->id]);
        $base = ['started_at' => '2027-03-12T09:00', 'ended_at' => '2027-03-12T10:00', 'timezone' => 'Europe/Berlin', 'room_id' => $room->sqid];

        $this->actingAs($this->user)->post(route('calendar.appointments.store'), [...$base, 'title' => 'Privat mit Raum', 'is_private' => '1'])
            ->assertSessionHasErrors(['room_id' => __('calendar_sharing.error.room_private')]);
        $this->actingAs($this->user)->post(route('calendar.appointments.store'), [...$base, 'title' => 'Serie mit Raum', 'recurrence_rule' => 'FREQ=WEEKLY;COUNT=3'])
            ->assertSessionHasErrors(['room_id' => __('calendar_sharing.error.room_series')]);
        $this->assertSame(0, Event::query()->whereIn('title', ['Privat mit Raum', 'Serie mit Raum'])->count());
        $this->assertSame(0, $room->events()->count());
    }

    public function test_without_facility_module_the_room_field_is_not_offered_and_ignored(): void {
        $room = Room::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Werkstattraum']);
        LicenseFlagOverride::query()->create(['organization_id' => $this->organization->id, 'flag' => 'module.liegenschaften', 'disabled_at' => now()]);

        $this->actingAs($this->user)->get(route('calendar.appointments.create'))->assertOk()->assertDontSee('Werkstattraum');
        $this->store(['title' => 'Ohne Liegenschaften', 'started_at' => '2027-03-12T09:00', 'ended_at' => '2027-03-12T10:00', 'room_id' => $room->sqid]);
        $this->assertSame(0, Event::query()->where('title', 'Ohne Liegenschaften')->firstOrFail()->rooms()->count());
    }

    public function test_event_with_several_rooms_keeps_them_when_edited_as_appointment(): void {
        $first = Room::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Saal A']);
        $second = Room::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Saal B']);
        $this->store(['title' => 'Hausmesse', 'started_at' => '2027-03-12T09:00', 'ended_at' => '2027-03-12T17:00', 'timezone' => 'Europe/Berlin']);
        $event = Event::query()->where('title', 'Hausmesse')->firstOrFail();
        $event->rooms()->attach([$first->id => ['started_at' => $event->started_at, 'ended_at' => $event->ended_at], $second->id => ['started_at' => $event->started_at, 'ended_at' => $event->ended_at]]);

        $this->actingAs($this->user)->get(route('calendar.appointments.edit', $event))->assertOk()
            ->assertSee(__('calendar_sharing.field.rooms_fixed'))->assertDontSee('name="room_id"', false);
        $this->update($event, ['title' => 'Hausmesse', 'started_at' => '2027-03-12T09:00', 'ended_at' => '2027-03-12T17:00', 'room_id' => '']);
        $this->assertSame(2, $event->rooms()->count());
    }

    /** @param array<string, mixed> $payload */
    private function update(Event $event, array $payload): void {
        $this->actingAs($this->user)->put(route('calendar.appointments.update', $event), [
            'version' => $event->fresh()?->version(),
            'timezone' => 'Europe/Berlin',
            ...$payload,
        ])->assertRedirect()->assertSessionHasNoErrors();
    }

    private function series(string $title, string $rule, string $start = '2027-03-15T09:00', string $end = '2027-03-15T10:00'): Event {
        $this->store(['title' => $title, 'started_at' => $start, 'ended_at' => $end, 'timezone' => 'Europe/Berlin', 'recurrence_rule' => $rule]);

        return Event::query()->where('title', $title)->whereNull('series_id')->firstOrFail();
    }
}
