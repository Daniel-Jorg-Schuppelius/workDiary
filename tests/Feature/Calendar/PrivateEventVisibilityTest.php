<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PrivateEventVisibilityTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Calendar;

use App\Enums\Event\EventVisibility;
use App\Models\Audit\AuditLog;
use App\Models\Calendar\Event;
use App\Models\Facility\Room;
use App\Models\Platform\User;
use App\Plugins\CalDav\Services\EventCalendarSource;
use App\Plugins\Support\Calendar\OrganizationEventSource;
use App\Services\Event\IcsFeedService;
use App\Services\Integration\Profiles\EventMatchProfile;
use App\Support\MorphMap;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/** Private Termine (Feature 209, MVP-2084): Details nur für die Person und die Teilnehmenden, für niemanden sonst. */
class PrivateEventVisibilityTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $owner;

    private User $admin;

    private User $colleague;

    private Event $private;

    protected function setUp(): void {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-10 10:00:00'));
        $this->setUpOrganization();
        $this->owner = $this->orgUser();
        $this->colleague = $this->orgUser();
        $this->admin = User::factory()->admin()->create(['organization_id' => $this->organization->id]);
        $this->actingAs($this->owner);
        $this->private = Event::factory()->create([
            'organization_id' => $this->organization->id,
            'responsible_user_id' => $this->owner->id,
            'title' => 'Vorsorgeuntersuchung',
            'description' => 'Praxis am Markt',
            'topic' => null,
            'visibility' => EventVisibility::Private,
            'started_at' => '2027-03-11 08:00:00',
            'ended_at' => '2027-03-11 09:00:00',
        ]);
    }

    public function test_private_event_is_not_in_list_counters_or_search_of_others_not_even_admins(): void {
        foreach ([$this->colleague, $this->admin] as $viewer) {
            $response = $this->actingAs($viewer)->get(route('events.index', ['q' => 'Vorsorge']));
            $response->assertOk()->assertDontSee('Vorsorgeuntersuchung');
            $this->assertSame(0, $response->viewData('counts')['total']);
            $this->assertSame(0, $response->viewData('counts')['upcoming']);

            $this->actingAs($viewer)->get(route('events.calendar'))->assertOk()->assertDontSee('Vorsorgeuntersuchung');
            $this->actingAs($viewer)->get(route('calendar.appointments.show', $this->private))->assertForbidden();
            $this->actingAs($viewer)->get(route('events.show', $this->private))->assertForbidden();
            $this->actingAs($viewer)->get(route('calendar.appointments.edit', $this->private))->assertForbidden();
            $this->actingAs($viewer)->delete(route('calendar.appointments.destroy', $this->private))->assertForbidden();
        }

        $own = $this->actingAs($this->owner)->get(route('events.index', ['q' => 'Vorsorge']));
        $own->assertOk()->assertSee('Vorsorgeuntersuchung');
        $this->assertSame(1, $own->viewData('counts')['total']);
        $this->actingAs($this->owner)->get(route('calendar.appointments.show', $this->private))->assertOk()->assertSee('Praxis am Markt');
    }

    public function test_participants_see_the_details(): void {
        $this->private->participants()->attach($this->colleague->id, ['role' => 'attendee', 'status' => 'invited']);

        $this->actingAs($this->colleague)->get(route('calendar.appointments.show', $this->private))->assertOk()->assertSee('Vorsorgeuntersuchung');
        $this->actingAs($this->colleague)->get(route('calendar.appointments.edit', $this->private))->assertForbidden();
    }

    public function test_private_event_never_leaves_through_feeds_publishing_or_match_suggestions(): void {
        $feeds = app(IcsFeedService::class);
        $this->assertStringNotContainsString('Vorsorgeuntersuchung', $feeds->feedForUser($this->colleague));
        $this->assertStringNotContainsString('Vorsorgeuntersuchung', $feeds->feedPublic($this->organization));
        $ownFeed = $feeds->feedForUser($this->owner);
        $this->assertStringContainsString('Vorsorgeuntersuchung', $ownFeed);
        $this->assertStringContainsString('CLASS:PRIVATE', $ownFeed);

        $rest = collect(app(OrganizationEventSource::class)->itemsFor($this->organization))->firstWhere('referenceableId', $this->private->id);
        $this->assertNotNull($rest);
        $this->assertTrue($rest->cancelled);
        $this->assertSame('', $rest->title);
        $this->assertNull($rest->description);

        $caldav = collect(app(EventCalendarSource::class)->itemsFor($this->organization))->firstWhere('referenceableId', $this->private->id);
        $this->assertNotNull($caldav);
        $this->assertTrue($caldav->cancelled);
        $this->assertSame('', $caldav->ics);

        $profile = new class extends EventMatchProfile {
            /** @return list<int> */
            public function candidateIds(): array {
                return $this->newCandidateQuery()->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all();
            }
        };
        $this->assertNotContains($this->private->id, $profile->candidateIds());
    }

    public function test_audit_log_never_holds_the_content(): void {
        $this->actingAs($this->owner);
        $this->private->update(['title' => 'Nachsorgetermin', 'description' => 'Zweite Praxis']);
        $internal = Event::factory()->create([
            'organization_id' => $this->organization->id,
            'responsible_user_id' => $this->owner->id,
            'title' => 'Wird privat',
            'visibility' => EventVisibility::Internal,
        ]);
        $internal->update(['visibility' => EventVisibility::Private, 'title' => 'Jetzt geheim']);

        $logs = AuditLog::query()->withoutGlobalScopes()
            ->where('auditable_type', MorphMap::stableKey(Event::class))
            ->whereIn('auditable_id', [$this->private->id, $internal->id])
            ->get();
        $this->assertNotEmpty($logs);
        $dump = $logs->map(static fn (AuditLog $log): string => serialize($log->getAttribute('changes')))->implode('|');
        foreach (['Vorsorgeuntersuchung', 'Praxis am Markt', 'Nachsorgetermin', 'Zweite Praxis', 'Jetzt geheim'] as $secret) {
            $this->assertStringNotContainsString($secret, $dump);
        }
    }

    public function test_room_grid_shows_only_busy_to_others(): void {
        $room = Room::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Besprechung Nord']);
        $this->private->rooms()->attach($room->id, ['started_at' => '2027-03-11 08:00:00', 'ended_at' => '2027-03-11 09:00:00']);
        $grid = ['view' => 'grid', 'from' => '2027-03-11', 'to' => '2027-03-11', 'day' => '2027-03-11'];

        $this->actingAs($this->colleague)->get(route('rooms.index', $grid))->assertOk()
            ->assertSee('Besprechung Nord')
            ->assertSee(__('calendar_sharing.busy'))
            ->assertDontSee('Vorsorgeuntersuchung');
        $this->actingAs($this->owner)->get(route('rooms.index', $grid))->assertOk()->assertSee('Vorsorgeuntersuchung');
    }

    public function test_a_private_event_belongs_to_whoever_creates_it(): void {
        $tm = User::factory()->admin()->create(['organization_id' => $this->organization->id]);
        $this->actingAs($tm)->post(route('events.store'), [
            'title' => 'Eigener Privattermin',
            'event_type' => 'meeting',
            'status' => 'planned',
            'visibility' => EventVisibility::Private->value,
            'responsible_user_id' => $this->colleague->id,
            'started_at' => '2027-03-12T09:00',
            'ended_at' => '2027-03-12T10:00',
        ])->assertRedirect();

        $this->assertSame($tm->id, Event::query()->where('title', 'Eigener Privattermin')->value('responsible_user_id'));
    }
}
