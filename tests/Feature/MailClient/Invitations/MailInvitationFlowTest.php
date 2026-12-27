<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailInvitationFlowTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\MailClient\Invitations;

use App\Enums\Event\{EventStatus, EventType, EventVisibility, ParticipantRole, ParticipantStatus};
use App\Enums\Integration\DataDomain;
use App\Enums\MailClient\MailInvitationResponse;
use App\Models\Calendar\Event;
use App\Models\Facility\Room;
use App\Models\MailClient\{MailAccount, MailFolder, MailInvitationLink, MailMessage, MailMessageInvitation};
use App\Models\Platform\User;
use App\Services\Event\RecurrenceService;
use App\Services\Integration\DataOwnershipResolver;
use App\Support\{CarbonFmt, Tz};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\{Carbon, Str};
use Illuminate\Support\Facades\{DB, Storage};
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Abnahme MVP-2085: Einladungen annehmen, verschieben und absagen ohne
 * Doppeltermin; ungeprüfte Organisatorangaben ändern keinen Termin; die
 * Antwort geht über das gewählte Postfach an den Organisator.
 */
final class MailInvitationFlowTest extends TestCase {
    use InvitationFixtures;
    use RefreshDatabase;
    use WithOrganization;

    private InvitationTestMailProvider $provider;

    private User $anna;

    private MailAccount $account;

    private MailFolder $inbox;

    private int $remote = 100;

    protected function setUp(): void {
        parent::setUp();
        Carbon::setTestNow('2026-12-18 09:00:00');
        $this->setUpOrganization();
        Storage::fake('local');
        $this->provider = InvitationTestMailProvider::register();
        $this->anna = $this->orgUser(['name' => 'Anna Beispiel', 'email' => 'anna@example.test']);
        $this->account = MailAccount::factory()->personalOf($this->anna)->create([
            'provider' => InvitationTestMailProvider::KEY,
            'email_address' => 'anna@example.test',
            'display_name' => 'Anna Beispiel',
        ]);
        $this->inbox = MailFolder::factory()->create(['mail_account_id' => $this->account->id, 'remote_id' => 'inbox']);
    }

    private function mail(string $calendar, string $from = 'berta@example.test'): MailMessage {
        $remote = (string) ++$this->remote;
        $this->provider->calendars[$remote] = $calendar;

        return MailMessage::factory()->create([
            'mail_folder_id' => $this->inbox->id,
            'remote_id' => $remote,
            'from_address' => $from,
            'from_name' => 'Absender',
            'has_attachments' => true,
        ]);
    }

    /** @return TestResponse<Response> */
    private function respond(MailMessage $message, string $response, ?MailAccount $from = null, ?string $key = null, ?User $as = null): TestResponse {
        return $this->actingAs($as ?? $this->anna)->post(route('mailclient.messages.invitation.store', ['message' => $message, 'response' => $response]), [
            'send_reply' => $from !== null ? '1' : '0',
            'reply_account' => $from?->sqid,
            'idempotency_key' => $key ?? (string) Str::uuid(),
        ]);
    }

    /** @return TestResponse<Response> */
    private function cancel(MailMessage $message): TestResponse {
        return $this->actingAs($this->anna)->post(route('mailclient.messages.invitation.cancel', ['message' => $message]));
    }

    /** @return Builder<Event> */
    private function events(): Builder {
        return Event::query()->withoutGlobalScopes();
    }

    /**
     * Teilnahme von Anna als Rohzeile: Rolle und Antwort, wie gespeichert.
     *
     * @return array<string, mixed>
     */
    private function participation(Event $event): array {
        return (array) DB::table('event_user')->where('event_id', $event->id)->where('user_id', $this->anna->id)->sole(['role', 'status']);
    }

    private function onlyEvent(): Event {
        return $this->events()->whereNull('series_id')->sole();
    }

    public function test_accept_creates_private_event_and_replies_to_organizer_from_chosen_account(): void {
        $second = MailAccount::factory()->personalOf($this->anna)->create([
            'provider' => InvitationTestMailProvider::KEY,
            'email_address' => 'anna.projekte@example.test',
            'display_name' => 'Anna Projekte',
        ]);
        $message = $this->mail(self::ics('REQUEST', self::vevent()));
        $key = (string) Str::uuid();

        $this->respond($message, 'accepted', $second, $key)
            ->assertRedirect(route('mailclient.messages.show', $message))
            ->assertSessionHas('success', __('mailclient_invitations.flash.accepted'));
        // Doppelklick: derselbe Dialog-Schlüssel sendet nicht noch einmal und legt keinen zweiten Termin an.
        $this->respond($message, 'accepted', $second, $key)->assertSessionHas('success');

        $event = $this->onlyEvent();
        $this->assertSame('Abstimmung Projekt', $event->title);
        $this->assertSame(EventVisibility::Private, $event->visibility);
        $this->assertSame(EventType::Meeting, $event->event_type);
        $this->assertSame(EventStatus::Confirmed, $event->status);
        $this->assertSame((int) $this->anna->id, (int) $event->responsible_user_id);
        $this->assertSame('2027-01-05 09:00:00', $event->started_at->utc()->format('Y-m-d H:i:s'));
        $this->assertSame(ParticipantStatus::Accepted->value, $this->participation($event)['status']);

        $link = MailInvitationLink::query()->withoutGlobalScopes()->sole();
        $this->assertSame('berta@example.test', $link->organizer_address);
        $this->assertSame(MailInvitationResponse::Accepted, $link->response);
        $this->assertSame((int) $event->id, (int) $link->event_id);

        $this->assertCount(1, $this->provider->sent);
        $reply = $this->provider->sent[0];
        $this->assertSame('anna.projekte@example.test', $reply->from->address);
        $this->assertSame(['berta@example.test'], array_map(static fn ($a) => $a->address, $reply->to));
        $this->assertCount(1, $reply->attachments);
        $this->assertStringContainsString('method=REPLY', (string) $reply->attachments[0]->mimeType);
        $ics = (string) $reply->attachments[0]->content;
        $this->assertStringContainsString('METHOD:REPLY', $ics);
        $this->assertStringContainsString('UID:besprechung-1@example.test', $ics);
        $this->assertMatchesRegularExpression('/ATTENDEE[^\r\n]*PARTSTAT=ACCEPTED[^\r\n]*:(?i:mailto):anna@example\.test/', str_replace("\r\n ", '', $ics));
        $this->assertMatchesRegularExpression('/ORGANIZER[^\r\n]*:(?i:mailto):berta@example\.test/', str_replace("\r\n ", '', $ics));
    }

    public function test_optional_invitation_sets_optional_role_and_tentative_answer(): void {
        $message = $this->mail(self::ics('REQUEST', self::vevent(['attendees' => [';ROLE=OPT-PARTICIPANT;PARTSTAT=NEEDS-ACTION:mailto:anna@example.test']])));

        $this->respond($message, 'tentative')->assertSessionHas('success');

        $event = $this->onlyEvent();
        $this->assertSame(EventStatus::Planned, $event->status);
        $pivot = $this->participation($event);
        $this->assertSame(ParticipantRole::Optional->value, $pivot['role']);
        $this->assertSame(ParticipantStatus::Tentative->value, $pivot['status']);
        $this->assertSame([], $this->provider->sent);
    }

    public function test_higher_sequence_moves_the_event_without_duplicate(): void {
        $this->respond($this->mail(self::ics('REQUEST', self::vevent())), 'accepted')->assertSessionHas('success');
        $event = $this->onlyEvent();

        $moved = $this->mail(self::ics('REQUEST', self::vevent(['sequence' => 1, 'start' => '20270107T130000Z', 'end' => '20270107T143000Z', 'summary' => 'Abstimmung verschoben'])));
        $this->actingAs($this->anna)->get(route('mailclient.messages.show', $moved))
            ->assertOk()
            ->assertSee('data-state="update"', false);
        $this->respond($moved, 'accepted')->assertSessionHas('success');

        $this->assertSame(1, $this->events()->count());
        $event->refresh();
        $this->assertSame('Abstimmung verschoben', $event->title);
        $this->assertSame('2027-01-07 13:00:00', $event->started_at->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('2027-01-07 14:30:00', $event->ended_at->utc()->format('Y-m-d H:i:s'));
        $this->assertSame(1, (int) MailInvitationLink::query()->withoutGlobalScopes()->sole()->sequence);

        // Gleicher Stand noch einmal beantwortet: nur die Antwort ändert sich.
        $this->respond($moved, 'tentative')->assertSessionHas('success');
        $this->assertSame(1, $this->events()->count());
        $this->assertSame(EventStatus::Planned, $event->refresh()->status);
        $this->assertSame('2027-01-07 13:00:00', $event->started_at->utc()->format('Y-m-d H:i:s'));
    }

    public function test_stale_sequence_changes_nothing(): void {
        $this->respond($this->mail(self::ics('REQUEST', self::vevent(['sequence' => 2, 'summary' => 'Stand zwei']))), 'accepted')->assertSessionHas('success');
        $old = $this->mail(self::ics('REQUEST', self::vevent(['sequence' => 1, 'start' => '20270110T090000Z', 'end' => '20270110T100000Z', 'summary' => 'Stand eins'])));

        $this->actingAs($this->anna)->get(route('mailclient.messages.show', $old))
            ->assertOk()
            ->assertSee('data-state="stale"', false)
            ->assertDontSee('data-mail-invitation-respond', false);
        $this->respond($old, 'accepted')->assertSessionHas('warning');

        $event = $this->onlyEvent();
        $this->assertSame('Stand zwei', $event->title);
        $this->assertSame('2027-01-05 09:00:00', $event->started_at->utc()->format('Y-m-d H:i:s'));
        $this->assertSame(2, (int) MailInvitationLink::query()->withoutGlobalScopes()->sole()->sequence);
    }

    public function test_decline_removes_the_accepted_event(): void {
        $this->respond($this->mail(self::ics('REQUEST', self::vevent())), 'accepted');
        $this->assertSame(1, $this->events()->count());

        $this->respond($this->mail(self::ics('REQUEST', self::vevent())), 'declined')->assertSessionHas('success', __('mailclient_invitations.flash.declined'));

        $this->assertSame(0, $this->events()->count());
        $this->assertSame(MailInvitationResponse::Declined, MailInvitationLink::query()->withoutGlobalScopes()->sole()->response);
    }

    public function test_cancel_marks_the_event_cancelled_once(): void {
        $this->respond($this->mail(self::ics('REQUEST', self::vevent())), 'accepted');
        $cancel = $this->mail(self::ics('CANCEL', self::vevent(['sequence' => 1, 'status' => 'CANCELLED'])));

        $this->actingAs($this->anna)->get(route('mailclient.messages.show', $cancel))
            ->assertOk()
            ->assertSee('data-state="cancel"', false)
            ->assertSee('data-mail-invitation-cancel', false);
        $this->cancel($cancel)->assertSessionHas('success', __('mailclient_invitations.flash.cancelled'));
        $this->cancel($cancel)->assertSessionHas('warning');

        $event = $this->onlyEvent();
        $this->assertSame(EventStatus::Cancelled, $event->status);
        $this->assertNotNull($event->cancelled_at);
        $this->assertSame(1, $this->events()->count());

        // Eine spätere, ältere Einladung bringt den abgesagten Termin nicht zurück.
        $this->respond($this->mail(self::ics('REQUEST', self::vevent())), 'accepted')->assertSessionHas('warning');
        $this->assertSame(EventStatus::Cancelled, $event->refresh()->status);
    }

    public function test_cancel_of_a_single_instance_leaves_the_series(): void {
        $this->respond($this->mail(self::ics('REQUEST', self::vevent(['rrule' => 'FREQ=WEEKLY;COUNT=4']))), 'accepted')->assertSessionHas('success');
        $master = $this->onlyEvent();
        $this->assertSame('FREQ=WEEKLY;COUNT=4', $master->recurrence_rule);
        $occurrences = $this->events()->where('series_id', $master->id)->orderBy('started_at')->get();
        $this->assertCount(3, $occurrences);

        $cancel = $this->mail(self::ics('CANCEL', self::vevent(['sequence' => 0, 'recurrence_id' => '20270112T090000Z', 'start' => '20270112T090000Z', 'end' => '20270112T100000Z', 'status' => 'CANCELLED'])));
        $this->cancel($cancel)->assertSessionHas('success');
        $this->cancel($cancel)->assertSessionHas('warning');

        $cancelled = $this->events()->whereNotNull('cancelled_at')->sole();
        $this->assertSame('2027-01-12 09:00:00', $cancelled->started_at->utc()->format('Y-m-d H:i:s'));
        $this->assertNull($master->refresh()->cancelled_at);
        $this->assertSame(4, $this->events()->count());
        $this->assertSame(2, MailInvitationLink::query()->withoutGlobalScopes()->count());
    }

    public function test_moved_instance_of_a_series_updates_only_that_occurrence(): void {
        $this->respond($this->mail(self::ics('REQUEST', self::vevent(['rrule' => 'FREQ=WEEKLY;COUNT=4']))), 'accepted');
        $master = $this->onlyEvent();

        $moved = $this->mail(self::ics('REQUEST', self::vevent(['recurrence_id' => '20270119T090000Z', 'start' => '20270120T150000Z', 'end' => '20270120T160000Z', 'summary' => 'Abstimmung (Mittwoch)'])));
        $this->respond($moved, 'accepted')->assertSessionHas('success');

        $this->assertSame(4, $this->events()->count());
        $occurrence = $this->events()->where('series_id', $master->id)->where('title', 'Abstimmung (Mittwoch)')->sole();
        $this->assertSame('2027-01-20 15:00:00', $occurrence->started_at->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('2027-01-05 09:00:00', $master->refresh()->started_at->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('Abstimmung Projekt', $master->title);
    }

    /**
     * Jenseits des Fensters von 90 Tagen ist die Instanz noch nicht angelegt. Früher entstand sie ohne Bezug
     * zur Serie: Jeder neue Stand legte sie noch einmal an, und nach einer Absage blieb sie stehen.
     */
    public function test_moved_instance_beyond_the_materialized_window_stays_part_of_the_series(): void {
        $series = static fn (int $sequence, string $end): string => self::ics(
            'REQUEST',
            self::vevent(['sequence' => $sequence, 'rrule' => 'FREQ=WEEKLY;COUNT=30']),
            self::vevent(['sequence' => $sequence, 'recurrence_id' => '20270406T090000Z', 'start' => '20270407T150000Z', 'end' => $end, 'summary' => 'Abstimmung (Mittwoch)']),
        );
        $moved = fn (): Event => $this->events()->where('title', 'Abstimmung (Mittwoch)')->sole();

        $this->respond($this->mail($series(0, '20270407T160000Z')), 'accepted')->assertSessionHas('success');
        $master = $this->onlyEvent();
        $this->assertSame((int) $master->id, (int) $moved()->series_id);
        $this->assertSame('2027-04-06 09:00:00', $moved()->original_started_at?->utc()->format('Y-m-d H:i:s'));
        $this->assertSame(EventVisibility::Private, $moved()->visibility);
        $this->assertSame(ParticipantStatus::Accepted->value, $this->participation($moved())['status']);

        $next = $this->mail($series(1, '20270407T170000Z'));
        $this->respond($next, 'accepted')->assertSessionHas('success');
        $this->assertSame('2027-04-07 17:00:00', $moved()->ended_at->utc()->format('Y-m-d H:i:s'));

        // Rückt das Fenster vor, bleibt der verschobene Termin allein; das Original entsteht nicht daneben.
        Carbon::setTestNow('2027-03-01 09:00:00');
        app(RecurrenceService::class)->materialize($master->refresh());
        $this->assertSame(1, $this->events()->whereBetween('started_at', ['2027-04-05 00:00:00', '2027-04-11 23:59:59'])->count());

        $this->respond($next, 'declined')->assertSessionHas('success');
        $this->assertSame(0, $this->events()->where('started_at', '>=', Carbon::now())->count());
    }

    public function test_dates_the_calendar_does_not_add_are_named_before_answering(): void {
        $message = $this->mail(self::ics('REQUEST', self::vevent(['rrule' => 'FREQ=WEEKLY;COUNT=2', 'extra' => ['RDATE:20270203T090000Z,20270210T090000Z', 'EXDATE:20270210T090000Z']])));
        $date = CarbonFmt::fdatetime(Carbon::parse('2027-02-03 09:00:00', 'UTC'), Tz::ofUser($this->anna));

        $this->actingAs($this->anna)->get(route('mailclient.messages.show', $message))->assertOk()
            ->assertSee('data-mail-invitation-additional-dates="1"', false)
            ->assertSee($date)
            ->assertDontSee(__('mailclient_invitations.panel.unreadable_rule'));
        $dialog = fn (MailMessage $mail, string $response): TestResponse => $this->actingAs($this->anna)
            ->get(route('mailclient.messages.invitation.create', ['message' => $mail, 'response' => $response]))->assertOk();
        $dialog($message, 'accepted')->assertSee('data-mail-invitation-additional-dates="1"', false)->assertSee($date);
        $dialog($message, 'declined')->assertDontSee('data-mail-invitation-incomplete', false);

        $dialog($this->mail(self::ics('REQUEST', self::vevent(['uid' => 'regel@example.test', 'rrule' => 'FREQ=NIE']))), 'accepted')
            ->assertSee(__('mailclient_invitations.panel.unreadable_rule'))
            ->assertDontSee('data-mail-invitation-additional-dates', false);
        $dialog($this->mail(self::ics('REQUEST', self::vevent(['uid' => 'ohne@example.test', 'rrule' => 'FREQ=WEEKLY;COUNT=2']))), 'accepted')
            ->assertDontSee('data-mail-invitation-incomplete', false);
    }

    public function test_forged_organizer_changes_nothing(): void {
        $this->respond($this->mail(self::ics('REQUEST', self::vevent())), 'accepted');
        $event = $this->onlyEvent();

        // Gleiche UID, angeblich vom Organisator, gesendet von einer fremden Adresse.
        $forged = $this->mail(self::ics('REQUEST', self::vevent(['sequence' => 9, 'start' => '20270301T090000Z', 'end' => '20270301T100000Z', 'summary' => 'Verlegt'])), 'mallory@example.test');
        $this->actingAs($this->anna)->get(route('mailclient.messages.show', $forged))
            ->assertOk()
            ->assertSee('data-state="unverified"', false)
            ->assertDontSee('data-mail-invitation-respond', false);
        $this->respond($forged, 'accepted')->assertSessionHas('warning');

        $forgedCancel = $this->mail(self::ics('CANCEL', self::vevent(['sequence' => 9, 'status' => 'CANCELLED'])), 'mallory@example.test');
        $this->cancel($forgedCancel)->assertSessionHas('warning');

        $event->refresh();
        $this->assertSame('Abstimmung Projekt', $event->title);
        $this->assertSame('2027-01-05 09:00:00', $event->started_at->utc()->format('Y-m-d H:i:s'));
        $this->assertNull($event->cancelled_at);
        $this->assertSame(0, (int) MailInvitationLink::query()->withoutGlobalScopes()->sole()->sequence);
    }

    public function test_organizer_handover_from_the_known_organizer_moves_the_check_to_the_new_one(): void {
        $this->respond($this->mail(self::ics('REQUEST', self::vevent())), 'accepted');
        $event = $this->onlyEvent();

        // Berta übergibt die Besprechung an Carl; nur Bertas eigene Mail darf das.
        $handover = $this->mail(self::ics('REQUEST', self::vevent(['sequence' => 1, 'organizer' => 'carl@example.test'])));
        $this->respond($handover, 'accepted', $this->account)->assertSessionHas('success');
        $this->assertSame('carl@example.test', MailInvitationLink::query()->withoutGlobalScopes()->sole()->organizer_address);
        $this->assertSame('carl@example.test', $this->provider->sent[0]->to[0]->address);

        $fromBerta = $this->mail(self::ics('REQUEST', self::vevent(['sequence' => 2, 'organizer' => 'carl@example.test', 'summary' => 'Von Berta'])));
        $this->respond($fromBerta, 'accepted')->assertSessionHas('warning');
        $fromCarl = $this->mail(self::ics('REQUEST', self::vevent(['sequence' => 2, 'organizer' => 'carl@example.test', 'summary' => 'Von Carl'])), 'carl@example.test');
        $this->respond($fromCarl, 'accepted')->assertSessionHas('success');

        $this->assertSame('Von Carl', $event->refresh()->title);
        $this->assertSame(1, $this->events()->count());
    }

    public function test_new_invitation_from_another_sender_is_marked(): void {
        $message = $this->mail(self::ics('REQUEST', self::vevent()), 'weiterleitung@example.test');

        $this->actingAs($this->anna)->get(route('mailclient.messages.show', $message))
            ->assertOk()
            ->assertSee('data-state="new"', false)
            ->assertSee('data-mail-invitation-sender-mismatch', false);
    }

    public function test_uid_of_an_own_event_does_not_touch_it(): void {
        $own = Event::factory()->create([
            'organization_id' => $this->organization->id,
            'responsible_user_id' => $this->anna->id,
            'title' => 'Eigener Termin',
            'started_at' => '2027-01-05 09:00:00',
            'ended_at' => '2027-01-05 10:00:00',
        ]);
        $uid = $own->icsUid();
        $message = $this->mail(self::ics('REQUEST', self::vevent(['uid' => $uid, 'summary' => 'Fremde Einladung'])));

        $this->respond($message, 'accepted')->assertSessionHas('success');
        $cancel = $this->mail(self::ics('CANCEL', self::vevent(['uid' => $uid, 'sequence' => 1])));
        $this->cancel($cancel)->assertSessionHas('success');

        $own->refresh();
        $this->assertSame('Eigener Termin', $own->title);
        $this->assertNull($own->cancelled_at);
        $this->assertSame(2, $this->events()->count());
        $this->assertNotSame((int) $own->id, (int) MailInvitationLink::query()->withoutGlobalScopes()->sole()->event_id);
    }

    public function test_panel_shows_required_and_optional_attendees_room_conflict_and_own_overlap(): void {
        $room = Room::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Raum Nord', 'code' => 'R-NORD']);
        $booked = Event::factory()->create([
            'organization_id' => $this->organization->id,
            'title' => 'Fremde Buchung',
            'started_at' => '2027-01-05 08:30:00',
            'ended_at' => '2027-01-05 09:30:00',
        ]);
        $booked->rooms()->attach($room->id, ['started_at' => '2027-01-05 08:30:00', 'ended_at' => '2027-01-05 09:30:00']);
        Event::factory()->create([
            'organization_id' => $this->organization->id,
            'responsible_user_id' => $this->anna->id,
            'title' => 'Eigene Überschneidung',
            'started_at' => '2027-01-05 09:30:00',
            'ended_at' => '2027-01-05 11:00:00',
        ]);
        $message = $this->mail(self::ics('REQUEST', self::vevent(['attendees' => [
            ';CN=Anna Beispiel;ROLE=REQ-PARTICIPANT;PARTSTAT=NEEDS-ACTION:mailto:anna@example.test',
            ';CN=Carl Muster;ROLE=OPT-PARTICIPANT;PARTSTAT=ACCEPTED:mailto:carl@example.test',
            ';CN=Raum Nord;CUTYPE=ROOM;ROLE=NON-PARTICIPANT:mailto:raum-nord@example.test',
            ';CN=Raum Süd;CUTYPE=ROOM;ROLE=NON-PARTICIPANT:mailto:raum-sued@example.test',
        ], 'extra' => ['X-MICROSOFT-SKYPETEAMSMEETINGURL:https://teams.microsoft.com/l/meetup-join/beispiel']])));

        $html = (string) $this->actingAs($this->anna)->get(route('mailclient.messages.show', $message))->assertOk()->getContent();

        $this->assertStringContainsString('data-mail-invitation-attendees="required"', $html);
        $this->assertStringContainsString('data-mail-invitation-attendees="optional"', $html);
        $this->assertMatchesRegularExpression('/data-mail-invitation-attendees="required".*?Anna Beispiel.*?<\/ul>/s', $html);
        $this->assertMatchesRegularExpression('/data-mail-invitation-attendees="optional".*?Carl Muster.*?<\/ul>/s', $html);
        $this->assertStringContainsString('data-mail-invitation-room="' . $room->sqid . '" data-busy="1"', $html);
        $this->assertStringContainsString(__('mailclient_invitations.panel.room_external'), $html);
        $this->assertStringContainsString('data-mail-invitation-own-conflicts="1"', $html);
        $this->assertStringContainsString('data-mail-invitation-online="teams"', $html);
        // Fremde Belegungen erscheinen nur als Anzahl.
        $this->assertStringNotContainsString('Fremde Buchung', $html);
    }

    public function test_calendar_led_by_a_plugin_sends_only_the_reply(): void {
        app(DataOwnershipResolver::class)->setOwner($this->organization, DataDomain::Calendar, 'msgraph');
        $message = $this->mail(self::ics('REQUEST', self::vevent()));

        $this->actingAs($this->anna)->get(route('mailclient.messages.show', $message))
            ->assertOk()
            ->assertSee('data-mail-invitation-block="led_elsewhere"', false);
        $this->respond($message, 'accepted', $this->account)->assertSessionHas('success');

        $this->assertSame(0, $this->events()->count());
        $this->assertCount(1, $this->provider->sent);
        $this->assertNull(MailInvitationLink::query()->withoutGlobalScopes()->sole()->event_id);
    }

    public function test_reply_from_a_mailbox_without_send_right_is_refused(): void {
        $foreign = MailAccount::factory()->personalOf($this->orgUser())->create(['provider' => InvitationTestMailProvider::KEY, 'email_address' => 'dora@example.test']);
        $message = $this->mail(self::ics('REQUEST', self::vevent()));

        $this->respond($message, 'accepted', $foreign)->assertSessionHasErrors('reply_account');

        $this->assertSame(0, $this->events()->count());
        $this->assertSame([], $this->provider->sent);
    }

    public function test_someone_without_access_to_the_mail_gets_404(): void {
        $message = $this->mail(self::ics('REQUEST', self::vevent()));

        $this->respond($message, 'accepted', null, null, $this->orgUser())->assertNotFound();
        $this->assertSame(0, $this->events()->count());
    }

    public function test_detection_is_stored_once_and_mail_without_calendar_shows_no_panel(): void {
        $message = $this->mail(self::ics('REQUEST', self::vevent()));
        $this->actingAs($this->anna)->get(route('mailclient.messages.show', $message))->assertOk()->assertSee('data-mail-invitation-panel', false);
        $this->actingAs($this->anna)->get(route('mailclient.messages.show', $message))->assertOk();
        $this->assertSame(1, $this->provider->attachmentFetches);
        $row = MailMessageInvitation::query()->withoutGlobalScopes()->sole();
        $this->assertSame('REQUEST', $row->method);
        // Verschlüsselt gespeichert: der Kalenderinhalt steht nicht im Klartext in der Datenbank.
        $raw = (string) DB::table('mail_message_invitations')->value('calendar');
        $this->assertStringNotContainsString('Abstimmung', $raw);

        $plain = MailMessage::factory()->create(['mail_folder_id' => $this->inbox->id, 'remote_id' => 'ohne', 'from_address' => 'berta@example.test']);
        $this->actingAs($this->anna)->get(route('mailclient.messages.show', $plain))->assertOk()->assertDontSee('data-mail-invitation-panel', false);
    }

    public function test_dialog_shows_effect_and_reply_accounts(): void {
        $message = $this->mail(self::ics('REQUEST', self::vevent()));

        $this->actingAs($this->anna)->get(route('mailclient.messages.invitation.create', ['message' => $message, 'response' => 'accepted']))
            ->assertOk()
            ->assertSee(__('mailclient_invitations.dialog.effect.create'))
            ->assertSee($this->account->sqid, false)
            ->assertSee('berta@example.test');
    }
}
