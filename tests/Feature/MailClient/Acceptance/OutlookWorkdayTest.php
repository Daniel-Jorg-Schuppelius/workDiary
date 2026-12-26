<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : OutlookWorkdayTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\MailClient\Acceptance;

use App\Enums\Communication\CommunicationVisibility;
use App\Enums\Event\EventVisibility;
use App\Enums\MailClient\{MailDispatchStatus, MailHandlingStatus, MailInvitationResponse, MailSentCopyStatus};
use App\Enums\Task\TaskStatus;
use App\Models\Calendar\{CalendarShare, Event};
use App\Models\Communication\CommunicationNote;
use App\Models\Contacts\AddressBookContact;
use App\Models\Customer\Customer;
use App\Models\Facility\Room;
use App\Models\Integration\ExternalReference;
use App\Models\MailClient\{MailAccount, MailAccountMember, MailDispatch, MailDraft, MailInvitationLink, MailMessage, MailMessageHandling};
use App\Models\Platform\User;
use App\Models\Project\{Project, Task};
use App\Services\Mail\Security\Contracts\HostResolver;
use App\Services\MailClient\Imap\Dto\ImapBodyPart;
use App\Services\MailClient\Imap\ImapMailProviderAdapter;
use App\Support\MorphMap;
use GuzzleHttp\Psr7\Response as Psr7Response;
use Illuminate\Cache\Events\KeyWritten;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\{Carbon, Str};
use Illuminate\Support\Facades\{DB, Event as EventBus, Log, Storage};
use Illuminate\Testing\TestResponse;
use Psr\Http\Message\RequestInterface;
use Symfony\Component\HttpFoundation\Response;
use Tests\Feature\MailClient\Invitations\InvitationFixtures;
use Tests\Feature\Plugins\Msgraph\MailClient\FakesGraphMailClient;
use Tests\Support\FakePluginHttp;
use Tests\Support\MailClient\FakeImapSession;
use Tests\TestCase;

/**
 * Abnahme MVP-2092, „Ein Arbeitstag ohne Outlook“: Die gebauten Teile tragen
 * zusammen einen Tagesablauf — über die Routen der Oberfläche, mit
 * Anbieter-Attrappen statt Mailservern. Fall 1 ist das persönliche Postfach
 * über IMAP/SMTP, Fall 2 das gemeinsame Postfach über Microsoft Graph. Am Ende
 * jedes Falls steht kein Mailinhalt in Audit, Log, Cache, Journal oder
 * Benachrichtigung; nur die bewusst in die Fachakte übernommene Notiz trägt ihn.
 */
final class OutlookWorkdayTest extends TestCase {
    use FakesGraphMailClient;
    use InvitationFixtures;
    use RefreshDatabase;

    private const array DECEMBER = ['from' => '2026-12-01', 'to' => '2026-12-31'];

    private const string REQUEST_SUBJECT = 'Angebot Nordlicht-Dach';

    private const string REQUEST_TEXT = 'Guten Tag, für das Geheimprojekt Nordlicht brauchen wir ein Angebot bis Montag.';

    private const string COMPLAINT_SUBJECT = 'Reklamation Nordlicht-Lieferung';

    private const string COMPLAINT_TEXT = 'Die Lieferung zum Geheimprojekt Nordlicht kam beschädigt an.';

    private const string FOLLOW_UP_SUBJECT = 'Nachfrage Nordlicht-Lieferung';

    private const string TEAM_MAILBOX = 'users/team@example.test';

    /** @var list<string> */
    private array $logged = [];

    /** @var list<string> */
    private array $cached = [];

    protected function setUp(): void {
        parent::setUp();
        Carbon::setTestNow('2026-12-18 08:00:00');
        $this->setUpOrganization();
        Storage::fake('local');
        Log::listen(function (MessageLogged $event): void {
            $this->logged[] = $event->message . ' ' . json_encode($event->context);
        });
        EventBus::listen(KeyWritten::class, function (KeyWritten $event): void {
            $this->cached[] = $event->key . ' ' . serialize($event->value);
        });
    }

    public function test_personal_imap_mailbox_carries_a_working_day(): void {
        $this->app->instance(HostResolver::class, new class implements HostResolver {
            public function resolve(string $host): array {
                return [];
            }
        });
        $imap = FakeImapSession::register()->mailbox('INBOX')->mailbox('Sent', '/', ['\\Sent']);
        $smtp = ScriptedSmtpImapProvider::register($this->app);

        $anna = $this->orgUser(['name' => 'Anna Beispiel', 'email' => 'anna@example.test']);
        $ben = $this->orgUser(['name' => 'Ben Kollege', 'email' => 'ben@example.test']);
        $account = MailAccount::factory()->personalOf($anna)->create([
            'name' => 'Annas Postfach',
            'provider' => ImapMailProviderAdapter::KEY,
            'email_address' => 'anna@example.test',
            'display_name' => 'Anna Beispiel',
            'imap_host' => 'imap.example.test',
            'imap_port' => 993,
            'imap_encryption' => 'ssl',
            'smtp_host' => 'smtp.example.test',
            'smtp_port' => 465,
            'smtp_encryption' => 'ssl',
            'username' => 'anna@example.test',
            'password' => 'geheim',
        ]);
        $customer = Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Beispiel Werkstatt GmbH', 'email' => 'erika@example.test']);
        $project = Project::factory()->create(['organization_id' => $this->organization->id, 'customer_id' => $customer->id, 'name' => 'Dachsanierung Werkstatt']);
        $project->members()->attach([$anna->id]);
        $room = Room::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Raum Nord', 'code' => 'R-NORD']);

        // Morgens: Posteingang abrufen und öffnen.
        $requestUid = $imap->deliver('INBOX', self::plainMime('<anfrage-nordlicht@example.test>', 'Erika Beispiel <erika@example.test>', self::REQUEST_SUBJECT, self::REQUEST_TEXT), [], '2026-12-18 06:30:00');
        $inviteUid = $this->deliverInvitation($imap, '<einladung-1@example.test>', self::vevent(['location' => 'Raum Nord']));
        $this->actingAs($anna)->from(route('mailclient.index'))->post(route('mailclient.sync', $account))->assertSessionHas('success');

        $inbox = $this->actingAs($anna)->get(route('mailclient.index', self::DECEMBER))->assertOk()
            ->assertSee(self::REQUEST_SUBJECT)
            ->assertSee('Einladung Nordlicht-Abstimmung');
        $this->assertSame(2, $inbox->viewData('unreadTotal'));
        $request = $this->message($account, 'anfrage-nordlicht@example.test');

        // Mail lesen: Text vom Server, gelesen beim Anbieter.
        $this->actingAs($anna)->get(route('mailclient.messages.show', $request))->assertOk()->assertSee(self::REQUEST_TEXT);
        $this->assertContains('\\Seen', $imap->flagsOf('INBOX', $requestUid));

        // Antworten und senden: SMTP nimmt an, die Kopie liegt im Gesendet-Ordner.
        $this->actingAs($anna)->get(route('mailclient.drafts.respond', ['message' => $request, 'mode' => 'reply', 'dialog' => 1]))->assertOk()
            ->assertSee('AW: ' . self::REQUEST_SUBJECT);
        $reply = $this->sendReply($anna, $request, 'Gern, das Angebot folgt bis Montag.');
        $reply->assertJsonPath('status', 'accepted');
        $dispatch = MailDispatch::query()->withoutGlobalScopes()->sole();
        $this->assertSame(MailDispatchStatus::Accepted, $dispatch->status);
        $this->assertSame(MailSentCopyStatus::Filed, $dispatch->sent_copy_status);
        $this->assertCount(1, $smtp);
        $replyDialog = $smtp->getArrayCopy()[0];
        $this->assertStringContainsString('MAIL FROM:<anna@example.test>', $replyDialog);
        $this->assertStringContainsString('RCPT TO:<erika@example.test>', $replyDialog);
        $this->assertStringContainsString('In-Reply-To: <anfrage-nordlicht@example.test>', $replyDialog);
        $this->assertCount(1, $imap->uids('Sent'));
        $this->assertSame(0, MailDraft::query()->withoutGlobalScopes()->count(), 'der gesendete Entwurf ist erledigt');

        // Kontakt pflegen: Absender ins persönliche Adressbuch, danach ergänzen; er steht dann als Empfänger bereit.
        $this->actingAs($anna)->get(route('mailclient.messages.contact', $request))->assertOk()
            ->assertSee('erika@example.test');
        $this->actingAs($anna)->post(route('address-book.store'), [
            'contact_first_name' => 'Erika',
            'contact_last_name' => 'Beispiel',
            'email' => 'erika@example.test',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $contact = AddressBookContact::query()->sole();
        $this->assertSame((int) $anna->id, (int) $contact->owner_user_id);
        $this->actingAs($anna)->put(route('address-book.update', $contact), [
            'company' => 'Beispiel Werkstatt GmbH',
            'phone' => '0123 456789',
            'version' => 1,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('0123 456789', $contact->fresh()?->phone);
        $suggestions = $this->actingAs($anna)->getJson(route('mailclient.recipients.search', ['q' => 'Erika']))->assertOk();
        $this->assertContains('erika@example.test', array_column((array) $suggestions->json('items'), 'address'));
        $this->actingAs($ben)->get(route('address-book.show', $contact))->assertNotFound();

        // Besprechung mit Raum planen: eigener Termin über den Termin-Dialog, ohne Recht auf Veranstaltungen.
        $this->actingAs($anna)->get(route('events.create'))->assertForbidden();
        $this->actingAs($anna)->get(route('calendar.appointments.create'))->assertOk()->assertSee('Raum Nord');
        $this->actingAs($anna)->post(route('calendar.appointments.store'), [
            'title' => 'Baubesprechung Werkstatt',
            'started_at' => '2026-12-21T10:00',
            'ended_at' => '2026-12-21T11:00',
            'timezone' => 'Europe/Berlin',
            'room_id' => $room->sqid,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $appointment = Event::query()->withoutGlobalScopes()->where('title', 'Baubesprechung Werkstatt')->sole();
        $this->assertSame((int) $anna->id, (int) $appointment->responsible_user_id);
        $this->assertSame('2026-12-21 09:00:00', $appointment->started_at->utc()->format('Y-m-d H:i:s'));
        $this->assertSame([(int) $room->id], $appointment->rooms()->pluck('rooms.id')->map(static fn (mixed $id): int => (int) $id)->all());

        // Einladung aus der Mail zusagen; die Antwort geht über SMTP an den Organisator.
        $invite = $this->message($account, 'einladung-1@example.test');
        $this->actingAs($anna)->get(route('mailclient.messages.show', $invite))->assertOk()
            ->assertSee('data-mail-invitation-panel', false)
            ->assertSee('data-mail-invitation-room="' . $room->sqid . '" data-busy="0"', false);
        $this->respondToInvitation($anna, $invite, 'accepted', $account)->assertSessionHas('success');
        $meeting = Event::query()->withoutGlobalScopes()->whereKeyNot($appointment->id)->sole();
        $this->assertSame(EventVisibility::Private, $meeting->visibility);
        $this->assertSame('2027-01-05 09:00:00', $meeting->started_at->utc()->format('Y-m-d H:i:s'));
        $this->assertCount(2, $smtp);
        $answerDialog = $smtp->getArrayCopy()[1];
        $this->assertStringContainsString('RCPT TO:<berta@example.test>', $answerDialog);
        $this->assertStringContainsString('method=REPLY', $answerDialog);
        $this->assertContains('\\Seen', $imap->flagsOf('INBOX', $inviteUid));

        // Die geänderte Fassung (höhere SEQUENCE) verschiebt denselben Termin.
        $this->deliverInvitation($imap, '<einladung-2@example.test>', self::vevent(['sequence' => 1, 'start' => '20270107T130000Z', 'end' => '20270107T143000Z', 'location' => 'Raum Nord']));
        $this->actingAs($anna)->from(route('mailclient.index'))->post(route('mailclient.sync', $account))->assertSessionHas('success');
        $update = $this->message($account, 'einladung-2@example.test');
        $this->actingAs($anna)->get(route('mailclient.messages.show', $update))->assertOk()->assertSee('data-state="update"', false);
        $this->respondToInvitation($anna, $update, 'accepted', $account)->assertSessionHas('success');
        $this->assertSame(2, Event::query()->withoutGlobalScopes()->count(), 'kein Doppeltermin');
        $this->assertSame('2027-01-07 13:00:00', $meeting->refresh()->started_at->utc()->format('Y-m-d H:i:s'));
        $link = MailInvitationLink::query()->withoutGlobalScopes()->sole();
        $this->assertSame(1, (int) $link->sequence);
        $this->assertSame(MailInvitationResponse::Accepted, $link->response);
        $this->assertCount(3, $smtp);

        // Aufgabe mit Fälligkeit und Merker, private Wiedervorlage mit Zeitpunkt.
        $this->actingAs($anna)->get(route('mailclient.messages.followup.create', ['message' => $request, 'kind' => 'task']))->assertOk();
        $this->actingAs($anna)->from(route('mailclient.messages.show', $request))->post(route('mailclient.messages.followup.store', ['message' => $request, 'kind' => 'task']), [
            'title' => 'Angebot kalkulieren',
            'project_id' => $project->sqid,
            'due_date' => '2026-12-21',
            'priority' => 'high',
            'assigned_user_id' => $anna->sqid,
            'flag' => '1',
        ])->assertRedirect(route('mailclient.messages.show', $request))->assertSessionHasNoErrors();
        $this->actingAs($anna)->from(route('mailclient.messages.show', $request))->post(route('mailclient.messages.followup.store', ['message' => $request, 'kind' => 'note']), [
            'title' => 'Bei Erika nachfassen',
            'next_action_due_at' => '2026-12-22T09:00',
            'note' => 'Preisrahmen am Telefon klären',
        ])->assertRedirect(route('mailclient.messages.show', $request))->assertSessionHasNoErrors();
        $task = Task::query()->withoutGlobalScopes()->sole();
        $this->assertSame('2026-12-21', $task->due_date?->toDateString());
        $this->assertSame(TaskStatus::Open, $task->status);
        $note = CommunicationNote::query()->withoutGlobalScopes()->sole();
        $this->assertSame(CommunicationVisibility::Private, $note->visibility);
        $this->assertContains('\\Flagged', $imap->flagsOf('INBOX', $requestUid));
        $this->actingAs($anna)->get(route('work-queue.index'))->assertOk()
            ->assertSee('Angebot kalkulieren')
            ->assertSee('Bei Erika nachfassen');
        $this->actingAs($anna)->get(route('mailclient.messages.show', $request))->assertOk()
            ->assertSee('data-mail-followup-task="' . $task->sqid . '"', false)
            ->assertSee('data-mail-followup-note="' . $note->sqid . '"', false);
        $this->actingAs($ben)->get(route('work-queue.index'))->assertOk()->assertDontSee('Bei Erika nachfassen');

        // Korrespondenz zuordnen: die Mail als Notiz an den Kunden.
        $this->actingAs($anna)->get(route('mailclient.messages.filing.create', $request))->assertOk()->assertSee('Beispiel Werkstatt GmbH');
        $this->actingAs($anna)->from(route('mailclient.messages.show', $request))
            ->post(route('mailclient.messages.filing.store', $request), ['customer_id' => $customer->sqid])
            ->assertRedirect(route('mailclient.messages.show', $request))->assertSessionHas('success');
        $filed = CommunicationNote::query()->withoutGlobalScopes()->whereKeyNot($note->id)->sole();
        $this->assertTrue(MorphMap::is($filed->notable_type, Customer::class));
        $this->assertSame((int) $customer->id, (int) $filed->notable_id);
        $this->assertSame('<anfrage-nordlicht@example.test>', ExternalReference::query()->where('referenceable_type', $filed->getMorphClass())->where('referenceable_id', $filed->id)->sole()->external_id);

        // Stellvertretung: ein persönliches Postfach wird nicht vertreten, der Kalender schon — bis zum Beenden.
        $this->actingAs($anna)->post(route('mailclient.delegations.store'), [
            'type' => 'mail', 'user' => $ben->sqid, 'account' => $account->sqid, 'rights' => ['read'], 'valid_until' => '2026-12-23',
        ])->assertSessionHasErrors();
        $this->actingAs($anna)->post(route('mailclient.delegations.store'), [
            'type' => 'calendar', 'user' => $ben->sqid, 'level' => 'read', 'valid_until' => '2026-12-23',
        ])->assertSessionHasNoErrors();
        $this->assertContains('Baubesprechung Werkstatt', $this->calendarTitles($ben));
        $this->actingAs($ben)->get(route('calendar.appointments.show', $appointment))->assertOk();
        $share = CalendarShare::query()->withoutGlobalScopes()->sole();
        $this->actingAs($anna)->delete(route('mailclient.delegations.calendar.destroy', $share))->assertSessionHas('success');
        $this->assertNotContains('Baubesprechung Werkstatt', $this->calendarTitles($ben));
        $this->actingAs($ben)->get(route('calendar.appointments.show', $appointment))->assertForbidden();
        $this->actingAs($ben)->get(route('mailclient.messages.show', $request))->assertNotFound();

        $this->assertNoMailContentOutsideTheMailbox(['Nordlicht', 'Geheimprojekt'], $filed);
    }

    public function test_shared_graph_mailbox_carries_team_work_and_ends_delegation(): void {
        $this->pluginSecret('msgraph', ['client_id' => 'test-client', 'client_secret' => 'test-secret']);
        $this->flushPluginState();
        $this->fakeTokenEndpoint([]);
        $this->fakeGraph($this->teamMailboxRoutes());

        $anna = $this->orgUser(['name' => 'Anna Leitung', 'email' => 'anna@example.test']);
        $ben = $this->orgUser(['name' => 'Ben Service', 'email' => 'ben@example.test']);
        $carla = $this->orgUser(['name' => 'Carla Vertretung', 'email' => 'carla@example.test']);
        $olaf = $this->orgAdmin(['name' => 'Olaf Office', 'email' => 'olaf@example.test']);
        $account = $this->graphAccount($anna, ['name' => 'Team Service', 'graph_mailbox_address' => 'team@example.test'], shared: true);
        $customer = Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Beispiel Handel GmbH', 'email' => 'karl@example.test']);
        $project = Project::factory()->create(['organization_id' => $this->organization->id, 'customer_id' => $customer->id, 'name' => 'Ersatzlieferung Handel']);
        $project->members()->attach([$anna->id, $ben->id]);
        $room = Room::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Raum Süd', 'code' => 'R-SUED']);

        // Team bilden: Ben liest, bearbeitet und sendet, verwaltet aber nicht.
        $this->actingAs($anna)->post(route('mailclient.accounts.members.store', $account), [
            'user' => $ben->sqid, 'can_read' => '1', 'can_edit' => '1', 'can_send' => '1', 'can_manage' => '0',
        ])->assertRedirect()->assertSessionHas('success');

        // Abruf über Graph; beide sehen den Posteingang, Außenstehende nichts.
        $this->actingAs($anna)->from(route('mailclient.index'))->post(route('mailclient.sync', $account))->assertSessionHas('success');
        $this->actingAs($ben)->get(route('mailclient.index', self::DECEMBER + ['account' => $account->sqid]))->assertOk()
            ->assertSee(self::COMPLAINT_SUBJECT)
            ->assertSee('Einladung Nordlicht-Workshop');
        $complaint = $this->message($account, 'reklamation-1@example.test');
        $this->actingAs($carla)->get(route('mailclient.messages.show', $complaint))->assertNotFound();

        // Lesen und zuweisen: Anna gibt die Reklamation an Ben.
        $this->actingAs($anna)->get(route('mailclient.messages.show', $complaint))->assertOk()->assertSee(self::COMPLAINT_TEXT);
        $this->assertSame(['isRead' => true], json_decode($this->graphRequestsMatching('PATCH', self::TEAM_MAILBOX . '/messages/m1')[0]['body'], true));
        $this->actingAs($anna)->from(route('mailclient.messages.show', $complaint))
            ->post(route('mailclient.messages.handling.assign', $complaint), ['assignee' => $ben->sqid, 'expected' => ''])
            ->assertRedirect()->assertSessionHasNoErrors();
        $handling = MailMessageHandling::query()->withoutGlobalScopes()->sole();
        $this->assertSame((int) $ben->id, (int) $handling->assigned_user_id);
        $this->assertSame(1, $ben->notifications()->count());
        $this->actingAs($ben)->get(route('work-queue.index'))->assertOk()
            ->assertSee(__('mailclient_team.work_queue.item', ['account' => 'Team Service']));

        // Antwort aus dem gemeinsamen Postfach: Antwortentwurf bei Exchange, Absender ist das Team.
        $this->sendReply($ben, $complaint, 'Wir senden Ersatz.')->assertJsonPath('status', 'accepted');
        $this->assertCount(1, $this->graphRequestsMatching('POST', self::TEAM_MAILBOX . '/messages/m1/createReply'));
        $draft = json_decode($this->graphRequestsMatching('PATCH', 'messages/reply-of-m1')[0]['body'], true);
        $this->assertSame('team@example.test', $draft['from']['emailAddress']['address']);
        $this->assertSame([['emailAddress' => ['address' => 'karl@example.test', 'name' => 'Karl Kunde']]], $draft['toRecipients']);
        $this->assertCount(1, $this->graphRequestsMatching('POST', 'messages/reply-of-m1/send'));
        $this->assertSame(MailDispatchStatus::Accepted, MailDispatch::query()->withoutGlobalScopes()->sole()->status);
        $this->assertSame((int) $ben->id, (int) $handling->refresh()->last_reply_user_id);

        // Stand setzen: erledigt, unabhängig vom Lesestatus.
        $this->actingAs($ben)->from(route('mailclient.messages.show', $complaint))
            ->post(route('mailclient.messages.handling.status', $complaint), ['status' => 'done'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(MailHandlingStatus::Done, $handling->refresh()->handling_status);
        $this->assertSame((int) $ben->id, (int) $handling->handled_by);

        // Kontakt pflegen und fürs Team freigeben.
        $this->actingAs($ben)->get(route('mailclient.messages.contact', $complaint))->assertOk()->assertSee('karl@example.test');
        $this->actingAs($ben)->post(route('address-book.store'), [
            'contact_first_name' => 'Karl', 'contact_last_name' => 'Kunde', 'email' => 'karl@example.test',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $contact = AddressBookContact::query()->sole();
        $this->actingAs($ben)->put(route('address-book.update', $contact), ['company' => 'Beispiel Handel GmbH', 'version' => 1])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($anna)->get(route('address-book.index'))->assertOk()->assertDontSee('karl@example.test');
        $this->actingAs($ben)->post(route('address-book.share.store', $contact), ['version' => 2])->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($anna)->get(route('address-book.index'))->assertOk()->assertSee('karl@example.test');

        // Aufgabe mit Fälligkeit und Merker beim Anbieter, private Wiedervorlage.
        $this->actingAs($ben)->from(route('mailclient.messages.show', $complaint))->post(route('mailclient.messages.followup.store', ['message' => $complaint, 'kind' => 'task']), [
            'title' => 'Ersatzlieferung prüfen',
            'project_id' => $project->sqid,
            'due_date' => '2026-12-21',
            'priority' => 'high',
            'assigned_user_id' => $ben->sqid,
            'flag' => '1',
        ])->assertRedirect(route('mailclient.messages.show', $complaint))->assertSessionHasNoErrors();
        $this->actingAs($ben)->from(route('mailclient.messages.show', $complaint))->post(route('mailclient.messages.followup.store', ['message' => $complaint, 'kind' => 'note']), [
            'title' => 'Rückruf bei Karl',
            'next_action_due_at' => '2026-12-22T09:00',
        ])->assertRedirect(route('mailclient.messages.show', $complaint))->assertSessionHasNoErrors();
        $this->assertSame('2026-12-21', Task::query()->withoutGlobalScopes()->sole()->due_date?->toDateString());
        $note = CommunicationNote::query()->withoutGlobalScopes()->sole();
        $this->assertSame(CommunicationVisibility::Private, $note->visibility);
        $patches = $this->graphRequestsMatching('PATCH', self::TEAM_MAILBOX . '/messages/m1');
        $flag = json_decode($patches[count($patches) - 1]['body'], true);
        $this->assertSame('flagged', $flag['flag']['flagStatus'] ?? null);
        $this->actingAs($ben)->get(route('work-queue.index'))->assertOk()->assertSee('Ersatzlieferung prüfen')->assertSee('Rückruf bei Karl');
        $this->actingAs($anna)->get(route('work-queue.index'))->assertOk()->assertDontSee('Rückruf bei Karl');

        // Korrespondenz zuordnen.
        $this->actingAs($ben)->from(route('mailclient.messages.show', $complaint))
            ->post(route('mailclient.messages.filing.store', $complaint), ['customer_id' => $customer->sqid])
            ->assertRedirect(route('mailclient.messages.show', $complaint))->assertSessionHas('success');
        $filed = CommunicationNote::query()->withoutGlobalScopes()->whereKeyNot($note->id)->sole();
        $this->assertTrue(MorphMap::is($filed->notable_type, Customer::class));
        $this->assertSame((int) $customer->id, (int) $filed->notable_id);

        // Einladung an das Team: Ben sagt zu, die Antwort geht als Team über Graph.
        $invite = $this->message($account, 'workshop-1@example.test');
        $this->actingAs($ben)->get(route('mailclient.messages.show', $invite))->assertOk()
            ->assertSee('data-mail-invitation-panel', false)
            ->assertSee('data-mail-invitation-room="' . $room->sqid . '" data-busy="0"', false);
        $this->respondToInvitation($ben, $invite, 'accepted', $account)->assertSessionHas('success');
        $workshop = Event::query()->withoutGlobalScopes()->sole();
        $this->assertSame((int) $ben->id, (int) $workshop->responsible_user_id);
        $this->assertSame('2027-01-12 09:00:00', $workshop->started_at->utc()->format('Y-m-d H:i:s'));
        $this->assertInvitationReplySent(1);

        // Die geänderte Fassung kommt mit dem nächsten Abruf und verschiebt denselben Termin. Die sechs
        // gedrosselten Schritte zuvor sperren den Abruf nicht mehr (Drosselung je Route, MVP-2092).
        $this->actingAs($ben)->from(route('mailclient.index'))->post(route('mailclient.sync', $account))->assertSessionHas('success');
        $update = $this->message($account, 'workshop-2@example.test');
        $this->actingAs($ben)->get(route('mailclient.messages.show', $update))->assertOk()->assertSee('data-state="update"', false);
        $this->respondToInvitation($ben, $update, 'accepted', $account)->assertSessionHas('success');
        $this->assertSame(1, Event::query()->withoutGlobalScopes()->count(), 'kein Doppeltermin');
        $this->assertSame('2027-01-14 09:00:00', $workshop->refresh()->started_at->utc()->format('Y-m-d H:i:s'));
        $this->assertInvitationReplySent(2);

        // Besprechung mit Raum: das Office bucht, beide Teilnehmenden sehen sie im Kalender.
        $this->actingAs($olaf)->get(route('events.create'))->assertOk();
        $this->actingAs($olaf)->post(route('events.store'), [
            'title' => 'Teamrunde Lieferung',
            'event_type' => 'meeting',
            'status' => 'confirmed',
            'visibility' => 'internal',
            'started_at' => '2026-12-21T14:00',
            'ended_at' => '2026-12-21T15:00',
            'timezone' => 'Europe/Berlin',
            'responsible_user_id' => $anna->sqid,
            'participants' => [['user_id' => $ben->sqid]],
            'rooms' => [['room_id' => $room->sqid]],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $meeting = Event::query()->withoutGlobalScopes()->where('title', 'Teamrunde Lieferung')->sole();
        $this->assertSame([(int) $room->id], $meeting->rooms()->pluck('rooms.id')->map(static fn (mixed $id): int => (int) $id)->all());
        $this->assertContains('Teamrunde Lieferung', $this->calendarTitles($ben));
        $this->assertContains('Teamrunde Lieferung', $this->calendarTitles($anna));

        // Vertretung mit Frist: Postfach und Kalender.
        $this->actingAs($anna)->post(route('calendar.appointments.store'), [
            'title' => 'Übergabe Reklamationen',
            'started_at' => '2026-12-22T10:00',
            'ended_at' => '2026-12-22T10:30',
            'timezone' => 'Europe/Berlin',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $handover = Event::query()->withoutGlobalScopes()->where('title', 'Übergabe Reklamationen')->sole();
        $this->actingAs($anna)->post(route('mailclient.delegations.store'), [
            'type' => 'mail', 'user' => $carla->sqid, 'account' => $account->sqid, 'rights' => ['read', 'edit', 'send'], 'valid_until' => '2026-12-23',
        ])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->actingAs($anna)->post(route('mailclient.delegations.store'), [
            'type' => 'calendar', 'user' => $carla->sqid, 'level' => 'read', 'valid_until' => '2026-12-23',
        ])->assertSessionHasNoErrors()->assertSessionHas('success');
        $member = MailAccountMember::query()->where('mail_account_id', $account->id)->where('user_id', $carla->id)->sole();
        $this->assertSame('2026-12-23 22:59:59', $member->valid_until?->utc()->format('Y-m-d H:i:s'));
        $this->assertFalse($member->can_manage);

        // Carla arbeitet als Vertretung: Nachfrage übernehmen und beantworten, Annas Kalender lesen.
        $this->actingAs($carla)->get(route('mailclient.delegations.index'))->assertOk()
            ->assertSee('data-mail-delegation-received="mail:' . $member->sqid . '"', false);
        $this->actingAs($carla)->get(route('mailclient.index', self::DECEMBER + ['account' => $account->sqid]))->assertOk()->assertSee(self::FOLLOW_UP_SUBJECT);
        $followUp = $this->message($account, 'nachfrage-1@example.test');
        $this->actingAs($carla)->get(route('mailclient.messages.show', $followUp))->assertOk()->assertSee('Wann kommt der Ersatz?');
        $this->actingAs($carla)->from(route('mailclient.messages.show', $followUp))
            ->post(route('mailclient.messages.handling.assign', $followUp), ['assignee' => $carla->sqid, 'expected' => ''])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->sendReply($carla, $followUp, 'Der Ersatz ist unterwegs.')->assertJsonPath('status', 'accepted');
        $this->assertCount(1, $this->graphRequestsMatching('POST', 'messages/reply-of-m4/send'));
        $this->actingAs($carla)->get(route('work-queue.index'))->assertOk()
            ->assertSee(__('mailclient_team.work_queue.item', ['account' => 'Team Service']));
        $this->assertContains('Übergabe Reklamationen', $this->calendarTitles($carla));
        $this->actingAs($carla)->get(route('calendar.appointments.show', $handover))->assertOk();

        // Vertretung beenden: der Zugriff endet sofort, die Zuständigkeit geht zurück ans Team.
        $share = CalendarShare::query()->withoutGlobalScopes()->where('grantee_user_id', $carla->id)->sole();
        $this->actingAs($anna)->delete(route('mailclient.delegations.mail.destroy', $member))->assertSessionHas('success');
        $this->actingAs($anna)->delete(route('mailclient.delegations.calendar.destroy', $share))->assertSessionHas('success');
        $this->actingAs($carla)->get(route('mailclient.messages.show', $followUp))->assertNotFound();
        $this->actingAs($carla)->post(route('mailclient.messages.handling.status', $followUp), ['status' => 'done'])->assertNotFound();
        $this->actingAs($carla)->get(route('mailclient.index', self::DECEMBER))->assertOk()->assertDontSee(self::FOLLOW_UP_SUBJECT);
        $this->assertNull(MailMessageHandling::query()->withoutGlobalScopes()->where('stable_key', 'm4')->sole()->assigned_user_id);
        $this->assertNotContains('Übergabe Reklamationen', $this->calendarTitles($carla));
        $this->actingAs($carla)->get(route('calendar.appointments.show', $handover))->assertForbidden();
        $this->actingAs($carla)->get(route('work-queue.index'))->assertOk()
            ->assertDontSee(__('mailclient_team.work_queue.item', ['account' => 'Team Service']));
        // Das Team arbeitet weiter.
        $this->actingAs($ben)->get(route('mailclient.messages.show', $followUp))->assertOk();

        $this->assertNoMailContentOutsideTheMailbox(['Nordlicht', 'Geheimprojekt', 'Ersatz ist unterwegs'], $filed);
    }

    /**
     * Graph-Attrappe des Teampostfachs: erster Abruf Reklamation und
     * Einladung, zweiter die geänderte Einladung und eine Nachfrage.
     *
     * @return list<array{0: string, 1: string, 2: mixed}>
     */
    private function teamMailboxRoutes(): array {
        $delta = self::TEAM_MAILBOX . '/mailFolders/inbox-id/messages/delta';
        $deltaLink = 'https://graph.microsoft.com/v1.0/users/team%40example.test/mailFolders/inbox-id/messages/delta?$deltatoken=';
        $karl = ['emailAddress' => ['name' => 'Karl Kunde', 'address' => 'karl@example.test']];
        $berta = ['emailAddress' => ['name' => 'Berta Beispiel', 'address' => 'berta@example.test']];
        $team = [['emailAddress' => ['name' => 'Team Service', 'address' => 'team@example.test']]];
        $common = ['toRecipients' => $team, 'receivedDateTime' => '2026-12-18T06:30:00Z', 'sentDateTime' => '2026-12-18T06:29:00Z'];
        $messages = [
            'm1' => self::graphMessage('m1', ['internetMessageId' => '<reklamation-1@example.test>', 'subject' => self::COMPLAINT_SUBJECT, 'from' => $karl, 'bodyPreview' => self::COMPLAINT_TEXT] + $common),
            'm2' => self::graphMessage('m2', ['internetMessageId' => '<workshop-1@example.test>', 'subject' => 'Einladung Nordlicht-Workshop', 'from' => $berta, 'bodyPreview' => 'Einladung'] + $common),
            'm3' => self::graphMessage('m3', ['internetMessageId' => '<workshop-2@example.test>', 'subject' => 'Geändert: Einladung Nordlicht-Workshop', 'from' => $berta, 'bodyPreview' => 'Einladung'] + $common),
            'm4' => self::graphMessage('m4', ['internetMessageId' => '<nachfrage-1@example.test>', 'subject' => self::FOLLOW_UP_SUBJECT, 'from' => $karl, 'bodyPreview' => 'Wann kommt der Ersatz?', 'conversationId' => 'conv-m1'] + $common),
        ];
        $texts = ['m1' => self::COMPLAINT_TEXT, 'm2' => 'Einladung', 'm3' => 'Einladung', 'm4' => 'Wann kommt der Ersatz? Geheimprojekt Nordlicht'];
        $attendee = [';CN=Team Service;ROLE=REQ-PARTICIPANT;PARTSTAT=NEEDS-ACTION;RSVP=TRUE:mailto:team@example.test'];
        $calendars = [
            'm2' => self::ics('REQUEST', self::vevent(['uid' => 'workshop@example.test', 'summary' => 'Workshop Lieferkette', 'start' => '20270112T090000Z', 'end' => '20270112T110000Z', 'location' => 'Raum Süd', 'attendees' => $attendee])),
            'm3' => self::ics('REQUEST', self::vevent(['uid' => 'workshop@example.test', 'sequence' => 1, 'summary' => 'Workshop Lieferkette', 'start' => '20270114T090000Z', 'end' => '20270114T110000Z', 'location' => 'Raum Süd', 'attendees' => $attendee])),
        ];
        $idOf = static fn (RequestInterface $r): string => preg_match('#/messages/([^/?]+)#', urldecode((string) $r->getUri()), $m) === 1 ? $m[1] : '';

        return [
            ['POST', '/v1.0/$batch', self::graphBatch(['mailFolders/inbox?' => ['id' => 'inbox-id'], 'mailFolders/sentitems?' => ['id' => 'sent-id'], 'mailFolders/outbox?' => ['id' => 'outbox-id']])],
            ['GET', self::TEAM_MAILBOX . '/mailFolders?', ['value' => [['id' => 'inbox-id', 'displayName' => 'Posteingang', 'childFolderCount' => 0]]]],
            ['GET', $delta . '?$deltatoken=d1', ['value' => [$messages['m3'], $messages['m4']], '@odata.deltaLink' => $deltaLink . 'd2']],
            ['GET', $delta . '?$select', ['value' => [$messages['m1'], $messages['m2']], '@odata.deltaLink' => $deltaLink . 'd1']],
            ['GET', '/$value', static fn (RequestInterface $r): Psr7Response => FakePluginHttp::response(self::graphInvitationMime($calendars[$idOf($r)] ?? ''), 200, ['Content-Type' => 'message/rfc822'])],
            ['GET', '/attachments', ['value' => []]],
            ['GET', self::TEAM_MAILBOX . '/messages/', static function (RequestInterface $r) use ($idOf, $texts, $calendars): Psr7Response {
                $id = $idOf($r);
                if (str_contains(urldecode((string) $r->getUri()), '$select=body')) {
                    return FakePluginHttp::response(['body' => ['contentType' => 'text', 'content' => $texts[$id] ?? '']]);
                }

                return FakePluginHttp::response(['@odata.type' => isset($calendars[$id]) ? '#microsoft.graph.eventMessageRequest' : '#microsoft.graph.message', 'id' => $id, 'categories' => []]);
            }],
            ['POST', '/createReply', static fn (RequestInterface $r): Psr7Response => FakePluginHttp::response(['id' => 'reply-of-' . $idOf($r), 'internetMessageId' => '<exchange-' . $idOf($r) . '@example.test>'], 201)],
            ['PATCH', '/messages/reply-of-', static fn (RequestInterface $r): Psr7Response => FakePluginHttp::response(['id' => $idOf($r), 'internetMessageId' => json_decode((string) $r->getBody(), true)['internetMessageId'] ?? null])],
            ['PATCH', self::TEAM_MAILBOX . '/messages/', static fn (RequestInterface $r): Psr7Response => FakePluginHttp::response(['id' => $idOf($r)])],
            ['POST', '/send', FakePluginHttp::response(null, 202)],
            ['POST', '/attachments', FakePluginHttp::response(['id' => 'attachment-1'], 201)],
            ['POST', self::TEAM_MAILBOX . '/messages', static fn (RequestInterface $r): Psr7Response => FakePluginHttp::response(
                ['id' => 'answer-' . substr(md5((string) $r->getBody()), 0, 8), 'internetMessageId' => json_decode((string) $r->getBody(), true)['internetMessageId'] ?? null, 'isDraft' => true],
                201,
            )],
        ];
    }

    private static function graphInvitationMime(string $calendar): string {
        return "From: Berta Beispiel <berta@example.test>\r\nTo: team@example.test\r\nSubject: Einladung\r\nMIME-Version: 1.0\r\n"
            . "Content-Type: multipart/alternative; boundary=\"b1\"\r\n\r\n"
            . "--b1\r\nContent-Type: text/plain; charset=utf-8\r\n\r\nEinladung\r\n"
            . "--b1\r\nContent-Type: text/calendar; charset=utf-8; method=REQUEST\r\nContent-Transfer-Encoding: base64\r\n\r\n"
            . chunk_split(base64_encode($calendar)) . "--b1--\r\n";
    }

    /** Die iTIP-Antwort ging als Teampostfach an die Organisatorin, mit REPLY-Kalenderteil. */
    private function assertInvitationReplySent(int $count): void {
        $attachments = $this->graphRequestsMatching('POST', '/attachments');
        $this->assertCount($count, $attachments);
        $this->assertCount($count, array_filter($this->graphRequestsMatching('POST', '/send'), static fn (array $r): bool => str_contains($r['url'], 'messages/answer-')));
        $drafts = array_values(array_filter($this->graphRequestsMatching('POST', self::TEAM_MAILBOX . '/messages'), static fn (array $r): bool => str_ends_with($r['url'], '/messages')));
        $this->assertNotSame([], $drafts);
        $draft = json_decode($drafts[count($drafts) - 1]['body'], true);
        $this->assertSame('team@example.test', $draft['from']['emailAddress']['address']);
        $this->assertSame('berta@example.test', $draft['toRecipients'][0]['emailAddress']['address']);
        $ics = base64_decode((string) json_decode($attachments[$count - 1]['body'], true)['contentBytes']);
        $this->assertStringContainsString('METHOD:REPLY', $ics);
        $this->assertStringContainsString('PARTSTAT=ACCEPTED:MAILTO:team@example.test', $ics);
    }

    private static function plainMime(string $messageId, string $from, string $subject, string $text): string {
        return "Date: Fri, 18 Dec 2026 07:30:00 +0100\r\nFrom: {$from}\r\nTo: Anna Beispiel <anna@example.test>\r\nSubject: {$subject}\r\n"
            . "Message-ID: {$messageId}\r\nContent-Type: text/plain; charset=utf-8\r\n\r\n{$text}\r\n";
    }

    /** Einladung wie aus Outlook: Text und Kalenderteil in multipart/alternative. */
    private function deliverInvitation(FakeImapSession $imap, string $messageId, string $vevent): int {
        $calendar = self::ics('REQUEST', $vevent);
        $structure = ImapBodyPart::fromTokens([
            ['text', 'plain', ['charset', 'utf-8'], null, null, '7bit', '9', '1'],
            ['text', 'calendar', ['charset', 'utf-8', 'method', 'REQUEST'], null, null, 'base64', (string) strlen(base64_encode($calendar)), '3'],
            'alternative', ['boundary', 'b1'],
        ]);
        $mime = "Date: Fri, 18 Dec 2026 07:45:00 +0100\r\nFrom: Berta Beispiel <berta@example.test>\r\nTo: Anna Beispiel <anna@example.test>\r\n"
            . "Subject: Einladung Nordlicht-Abstimmung\r\nMessage-ID: {$messageId}\r\nContent-Type: multipart/alternative; boundary=\"b1\"\r\n\r\n";

        return $imap->deliver('INBOX', $mime, [], '2026-12-18 06:45:00', $structure, ['1' => "Einladung\r\n", '2' => base64_encode($calendar)]);
    }

    private function message(MailAccount $account, string $messageId): MailMessage {
        return MailMessage::query()->withoutGlobalScopes()
            ->where('mail_account_id', $account->id)
            ->where('internet_message_id', '<' . $messageId . '>')
            ->whereNull('remote_deleted_at')
            ->sole();
    }

    /** @return TestResponse<Response> */
    private function sendReply(User $user, MailMessage $message, string $text): TestResponse {
        $draft = $this->actingAs($user)->postJson(route('mailclient.drafts.respond.store', ['message' => $message, 'mode' => 'reply']), [
            'body_text' => $text,
        ], [\App\Http\Controllers\MailClient\MailDraftController::AUTOSAVE_HEADER => '1'])->assertCreated();

        return $this->actingAs($user)->postJson(route('mailclient.drafts.send', ['draft' => (string) $draft->json('draft')]), [
            'version' => (int) $draft->json('version'),
            'idempotency_key' => (string) Str::uuid(),
        ])->assertCreated();
    }

    /** @return TestResponse<Response> */
    private function respondToInvitation(User $user, MailMessage $message, string $response, MailAccount $from): TestResponse {
        return $this->actingAs($user)->post(route('mailclient.messages.invitation.store', ['message' => $message, 'response' => $response]), [
            'send_reply' => '1',
            'reply_account' => $from->sqid,
            'idempotency_key' => (string) Str::uuid(),
        ]);
    }

    /** @return list<string> Titel im Kalender der Person, Woche um den 21.12. */
    private function calendarTitles(User $user): array {
        $json = $this->actingAs($user)->getJson(route('calendar.events', ['start' => '2026-12-20', 'end' => '2026-12-27']))->assertOk();

        return array_map('strval', array_column((array) $json->json(), 'title'));
    }

    /**
     * Kein Mailinhalt in Log, Cache, Audit, Postfach-Journal und
     * Benachrichtigungen. Ausgenommen ist nur das Audit der Notiz, die bewusst
     * in die Fachakte übernommen wurde: sie trägt den Text als Akteninhalt.
     *
     * @param  list<string>  $markers
     */
    private function assertNoMailContentOutsideTheMailbox(array $markers, ?CommunicationNote $filed = null): void {
        $audit = DB::table('audit_logs')->get()->reject(static fn (object $row): bool => $filed !== null
            && $row->auditable_type === MorphMap::stableKey(CommunicationNote::class)
            && (int) $row->auditable_id === (int) $filed->id);
        $traces = implode("\n", [
            ...$this->logged,
            ...$this->cached,
            json_encode($audit->values(), JSON_THROW_ON_ERROR),
            json_encode(DB::table('mail_account_events')->get(), JSON_THROW_ON_ERROR),
            json_encode(DB::table('notifications')->get(), JSON_THROW_ON_ERROR),
        ]);
        foreach ($markers as $marker) {
            $this->assertStringNotContainsString($marker, $traces);
        }
    }
}
