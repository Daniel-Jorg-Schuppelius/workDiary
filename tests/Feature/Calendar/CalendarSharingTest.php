<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : CalendarSharingTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Calendar;

use App\Enums\Calendar\CalendarShareLevel;
use App\Enums\Event\{EventVisibility, ParticipantStatus};
use App\Models\Calendar\{CalendarShare, Event};
use App\Models\Platform\User;
use App\Services\Calendar\CalendarEventService;
use App\Services\Calendar\Lifecycle\CalendarOffboardingStep;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/** Kalenderfreigaben (Feature 209, MVP-2084): Stufen, Entzug, Ebenen, Austritt. */
class CalendarSharingTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $owner;

    private User $colleague;

    private User $guest;

    protected function setUp(): void {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-10 10:00:00'));
        $this->setUpOrganization();
        $this->owner = $this->orgUser(['name' => 'Olivia Owner']);
        $this->colleague = $this->orgUser(['name' => 'Carl Colleague']);
        $this->guest = $this->orgUser(['name' => 'Gina Guest']);
    }

    public function test_availability_share_shows_busy_without_title_or_participants(): void {
        $event = $this->eventOf($this->owner, 'Budgetrunde Nordprojekt');
        $event->participants()->attach($this->guest->id, ['role' => 'attendee', 'status' => ParticipantStatus::Accepted->value]);
        $this->share(CalendarShareLevel::Availability);

        $json = $this->calendarJson($this->colleague);

        $json->assertJsonCount(1)
            ->assertJsonPath('0.title', __('calendar_sharing.busy_of', ['name' => 'Olivia Owner']))
            ->assertJsonPath('0.url', null)
            ->assertJsonPath('0.tone', 'neutral');
        $this->assertStringNotContainsString('Budgetrunde', $json->getContent());
        $this->assertStringNotContainsString('Gina Guest', $json->getContent());

        $this->actingAs($this->colleague)->get(route('calendar.appointments.show', $event))->assertForbidden();
        $this->actingAs($this->colleague)->get(route('events.index'))->assertOk()->assertDontSee('Budgetrunde Nordprojekt');
    }

    public function test_read_share_shows_details_but_private_events_stay_busy(): void {
        $this->eventOf($this->owner, 'Kundentermin Westpark');
        $this->eventOf($this->owner, 'Arzttermin', ['visibility' => EventVisibility::Private, 'started_at' => '2027-03-11 08:00:00', 'ended_at' => '2027-03-11 09:00:00']);
        $this->share(CalendarShareLevel::Read);

        $json = $this->calendarJson($this->colleague);

        $titles = collect($json->json())->pluck('title')->all();
        $this->assertContains('Kundentermin Westpark', $titles);
        $this->assertContains(__('calendar_sharing.busy_of', ['name' => 'Olivia Owner']), $titles);
        $this->assertStringNotContainsString('Arzttermin', $json->getContent());

        $this->actingAs($this->colleague)->get(route('events.index'))->assertOk()
            ->assertSee('Kundentermin Westpark')->assertDontSee('Arzttermin');
    }

    public function test_revoking_a_share_removes_entries_list_hits_and_counters_at_once(): void {
        $event = $this->eventOf($this->owner, 'Planung Sommerfest');
        $share = $this->share(CalendarShareLevel::Read);
        $this->assertCount(1, $this->calendarJson($this->colleague)->json());
        $this->actingAs($this->colleague)->get(route('events.index', ['q' => 'Sommerfest']))->assertSee('Planung Sommerfest');

        $this->actingAs($this->owner)->delete(route('calendar.shares.destroy', $share))->assertRedirect();

        $this->assertDatabaseMissing('calendar_shares', ['id' => $share->id]);
        $this->assertSame([], $this->calendarJson($this->colleague)->json());
        $list = $this->actingAs($this->colleague)->get(route('events.index', ['q' => 'Sommerfest']));
        $list->assertOk()->assertDontSee('Planung Sommerfest');
        $this->assertSame(0, $list->viewData('counts')['total']);
        $this->actingAs($this->colleague)->get(route('calendar.appointments.show', $event))->assertForbidden();
    }

    public function test_edit_share_allows_appointments_in_the_owners_calendar_but_never_private_ones(): void {
        $this->share(CalendarShareLevel::Edit);
        $mine = $this->eventOf($this->owner, 'Wartungsfenster');
        $private = $this->eventOf($this->owner, 'Privat', ['visibility' => EventVisibility::Private]);

        $this->actingAs($this->colleague)->post(route('calendar.appointments.store'), [
            'owner' => $this->owner->sqid,
            'title' => 'Abstimmung Lieferant',
            'started_at' => '2027-03-12T14:00',
            'ended_at' => '2027-03-12T15:00',
            'timezone' => 'Europe/Berlin',
            'is_private' => '1',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $created = Event::query()->where('title', 'Abstimmung Lieferant')->firstOrFail();
        $this->assertSame($this->owner->id, $created->responsible_user_id);
        // Privat stellt nur, wem der Kalender gehört.
        $this->assertSame(EventVisibility::Internal, $created->visibility);

        $this->actingAs($this->colleague)->get(route('calendar.appointments.edit', $mine))->assertOk();
        $this->actingAs($this->colleague)->get(route('calendar.appointments.edit', $private))->assertForbidden();
        $this->actingAs($this->colleague)->delete(route('calendar.appointments.destroy', $private))->assertForbidden();
    }

    public function test_read_share_does_not_allow_creating_in_foreign_calendar(): void {
        $this->share(CalendarShareLevel::Read);

        $this->actingAs($this->colleague)->post(route('calendar.appointments.store'), [
            'owner' => $this->owner->sqid,
            'title' => 'Unerlaubt',
            'started_at' => '2027-03-12T14:00',
            'ended_at' => '2027-03-12T15:00',
        ])->assertForbidden();
        $this->assertDatabaseMissing('events', ['title' => 'Unerlaubt']);
    }

    public function test_shares_are_managed_only_by_the_owner(): void {
        $this->actingAs($this->owner)->get(route('calendar.shares.create'))->assertOk()->assertSee('Carl Colleague');
        $this->actingAs($this->owner)->post(route('calendar.shares.store'), [
            'grantee' => $this->colleague->sqid,
            'level' => CalendarShareLevel::Availability->value,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $share = CalendarShare::query()->where('owner_user_id', $this->owner->id)->firstOrFail();

        $this->actingAs($this->owner)->get(route('calendar.shares.index'))->assertOk()->assertSee('Carl Colleague')
            ->assertSee(__('calendar_sharing.shares.direction.granted'))->assertSee(route('calendar.shares.edit', $share), false);
        $this->actingAs($this->colleague)->get(route('calendar.shares.index'))->assertOk()->assertSee('Olivia Owner')
            ->assertSee(__('calendar_sharing.shares.direction.received'))->assertDontSee(route('calendar.shares.edit', $share), false);

        $admin = User::factory()->admin()->create(['organization_id' => $this->organization->id]);
        $this->actingAs($admin)->put(route('calendar.shares.update', $share), ['level' => CalendarShareLevel::Edit->value])->assertNotFound();
        $this->actingAs($this->colleague)->delete(route('calendar.shares.destroy', $share))->assertNotFound();

        $this->actingAs($this->owner)->put(route('calendar.shares.update', $share), ['level' => CalendarShareLevel::Read->value])->assertRedirect();
        $this->assertSame(CalendarShareLevel::Read, $share->fresh()?->level);

        // Sich selbst und doppelt freigeben geht nicht.
        $this->actingAs($this->owner)->post(route('calendar.shares.store'), ['grantee' => $this->owner->sqid, 'level' => 'read'])->assertSessionHasErrors('grantee');
        $this->actingAs($this->owner)->post(route('calendar.shares.store'), ['grantee' => $this->colleague->sqid, 'level' => 'read'])->assertSessionHasErrors('grantee');
    }

    public function test_layers_can_be_toggled(): void {
        $this->eventOf($this->owner, 'Fremdtermin');
        $this->eventOf($this->colleague, 'Eigentermin');
        $this->share(CalendarShareLevel::Read);
        $sharedKey = CalendarEventService::LAYER_SHARED_PREFIX . $this->owner->sqid;

        $all = collect($this->calendarJson($this->colleague)->json())->pluck('title')->all();
        $this->assertEqualsCanonicalizing(['Fremdtermin', 'Eigentermin'], $all);

        $own = collect($this->calendarJson($this->colleague, ['layers' => [CalendarEventService::LAYER_OWN]])->json())->pluck('title')->all();
        $this->assertSame(['Eigentermin'], $own);

        $shared = collect($this->calendarJson($this->colleague, ['layers' => [$sharedKey]])->json())->pluck('title')->all();
        $this->assertSame(['Fremdtermin'], $shared);

        $this->actingAs($this->colleague)->get(route('calendar.index'))->assertOk()
            ->assertSee('data-calendar-layer="' . $sharedKey . '"', false)
            ->assertSee('Olivia Owner');
        // Eine fremde Sqid ohne Freigabe öffnet nichts.
        $foreign = CalendarEventService::LAYER_SHARED_PREFIX . $this->guest->sqid;
        $this->eventOf($this->guest, 'Gastgeheimnis');
        $this->assertSame([], $this->calendarJson($this->colleague, ['layers' => [$foreign]])->json());
    }

    public function test_admin_without_share_sees_no_foreign_calendar_entries(): void {
        $this->eventOf($this->owner, 'Personalgespräch', ['visibility' => EventVisibility::Private]);
        $admin = User::factory()->admin()->create(['organization_id' => $this->organization->id]);

        $this->assertSame([], $this->calendarJson($admin)->json());
    }

    public function test_offboarding_ends_shares_and_removes_private_events_without_others(): void {
        $this->share(CalendarShareLevel::Read);
        CalendarShare::factory()->between($this->guest, $this->owner)->level(CalendarShareLevel::Availability)->create();
        $alone = $this->eventOf($this->owner, 'Privat allein', ['visibility' => EventVisibility::Private]);
        $shared = $this->eventOf($this->owner, 'Privat mit Gast', ['visibility' => EventVisibility::Private]);
        $shared->participants()->attach($this->guest->id, ['role' => 'attendee', 'status' => ParticipantStatus::Accepted->value]);
        $business = $this->eventOf($this->owner, 'Teammeeting');

        app(CalendarOffboardingStep::class)->onExit($this->owner);

        $this->assertSame(0, CalendarShare::query()->withoutGlobalScopes()->count());
        $this->assertNull(Event::query()->find($alone->id));
        $this->assertNotNull(Event::query()->find($shared->id));
        $this->assertNotNull(Event::query()->find($business->id));
    }

    /** @param array<string, mixed> $attributes */
    private function eventOf(User $user, string $title, array $attributes = []): Event {
        return Event::factory()->create([
            'organization_id' => $this->organization->id,
            'responsible_user_id' => $user->id,
            'title' => $title,
            'description' => null,
            'topic' => null,
            'started_at' => '2027-03-11 13:00:00',
            'ended_at' => '2027-03-11 14:00:00',
            ...$attributes,
        ]);
    }

    private function share(CalendarShareLevel $level): CalendarShare {
        return CalendarShare::factory()->between($this->owner, $this->colleague)->level($level)->create();
    }

    /** @param array<string, mixed> $query */
    private function calendarJson(User $user, array $query = []): TestResponse {
        return $this->actingAs($user)->getJson(route('calendar.events', [
            'start' => '2027-03-08',
            'end' => '2027-03-14',
            ...$query,
        ]))->assertOk();
    }
}
