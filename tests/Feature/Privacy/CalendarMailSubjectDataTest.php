<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : CalendarMailSubjectDataTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Privacy;

use App\Enums\Calendar\{AppointmentRequestStatus, CalendarShareLevel};
use App\Enums\Communication\CommunicationDirection;
use App\Enums\Event\{EventVisibility, ParticipantStatus, ReminderChannel};
use App\Enums\Invoicing\{TextBlockDocument, TextBlockSlot};
use App\Enums\MailClient\{MailFolderRole, MailInvitationResponse};
use App\Enums\Privacy\{DataSubjectKind, DataSubjectRequestType};
use App\Enums\Shift\AvailabilityKind;
use App\Models\Calendar\{AppointmentRequest, AvailabilityWindow, CalendarShare, Event, EventReminder};
use App\Models\Customer\Customer;
use App\Models\Invoicing\TextBlock;
use App\Models\MailClient\{MailAccount,
    MailAccountMember,
    MailDispatch,
    MailDraft,
    MailFolder,
    MailInvitationLink,
    MailMessage,
    MailMessageBody,
    MailMessageHandling,
    MailMessageInvitation,
    MailMigrationRun,
    MailRule,
    MailTemplateAttachment
};
use App\Models\Platform\{Organization, User};
use App\Models\Privacy\DataSubjectRequest;
use App\Models\Sales\Lead;
use App\Services\Privacy\{DataProtectionPermissions, DataSubjectRequestService, SubjectDataExporter};
use App\Services\Privacy\SubjectData\{CalendarSection, MailCacheSection, MailClientSection, SubjectDataSection};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Storage};
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Art. 15 für Kalender und Mailclient (MVP-2093): alles außer Mailtexten. Der
 * Zwischenspeicher erscheint nur als Liste; private Einträge anderer lösen eine
 * Meldung ohne Inhalt an ihre Eigentümer aus.
 */
final class CalendarMailSubjectDataTest extends TestCase {
    use RefreshDatabase;

    /** Inhalte, die nie in der Auskunft stehen dürfen. */
    private const array SECRETS = [
        'ZZ-VORSCHAU-7731',
        'ZZ-MAILTEXT-7731',
        'ZZ-VORLAGE-7731',
        'ZZ-ENTWURF-7731',
        'ZZ-ZITAT-7731',
        'ZZ-VERSAND-7731',
        'ZZ-KALENDERTEIL-7731',
        'ZZ-BEDINGUNG-7731',
        'meet.example.test/geheim',
        'ZZ-EINLADUNGSTEXT-7731',
        'ZZ-EINLADUNGSTHEMA-7731',
    ];

    private Organization $org;

    private User $officer;

    private User $employee;

    private User $colleague;

    protected function setUp(): void {
        parent::setUp();
        config()->set('dataprotection.key', base64_encode(random_bytes(32)));
        Storage::fake('local');
        $this->org = Organization::factory()->create();
        DataProtectionPermissions::seedOrganization($this->org);
        $this->officer = User::factory()->create(['organization_id' => $this->org->id]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->org->id);
        $this->officer->assignRole(DataProtectionPermissions::ROLE_DATENSCHUTZ);
        $this->employee = User::factory()->create(['organization_id' => $this->org->id, 'name' => 'Kai Kollege', 'email' => 'kai.kollege@example.test']);
        $this->colleague = User::factory()->create(['organization_id' => $this->org->id, 'name' => 'Clara Muster', 'email' => 'clara.muster@example.test']);
    }

    protected function tearDown(): void {
        app(PermissionRegistrar::class)->setPermissionsTeamId(null);
        parent::tearDown();
    }

    private function dsr(): DataSubjectRequest {
        return app(DataSubjectRequestService::class)->open($this->org, DataSubjectRequestType::Access, 'Anfrage', 'Bitte Auskunft nach Art. 15.', null, $this->officer);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, array<string, mixed>> Tabelle → Familie
     */
    private function families(array $payload, string $section): array {
        $found = collect($payload['sections'])->firstWhere('key', $section);
        $this->assertIsArray($found, "Abschnitt {$section} fehlt in der Auskunft.");

        return collect($found['families'])->keyBy('table')->all();
    }

    private function folder(MailAccount $account, MailFolderRole $role = MailFolderRole::Inbox, string $name = 'Posteingang'): MailFolder {
        return MailFolder::factory()->create(['mail_account_id' => $account->id, 'role' => $role, 'name' => $name]);
    }

    /** @param array<string, mixed> $attributes */
    private function message(MailFolder $folder, array $attributes): MailMessage {
        return MailMessage::factory()->create(['mail_folder_id' => $folder->id, 'received_at' => '2026-12-01 09:00:00', ...$attributes]);
    }

    public function test_employee_export_lists_calendar_and_mailclient_without_texts(): void {
        $organizationId = $this->org->id;

        // Kalender: eigener Termin, Teilnahme an einem internen und einem privaten Termin der Kollegin.
        $planning = Event::factory()->create(['organization_id' => $organizationId, 'responsible_user_id' => $this->employee->id, 'title' => 'Quartalsplanung', 'description' => 'Agenda: Ziele Q1', 'topic' => 'Planung', 'external_contact_note' => 'Steuerbüro anrufen', 'started_at' => '2026-12-10 08:00:00', 'ended_at' => '2026-12-10 09:00:00']);
        $internal = Event::factory()->create(['organization_id' => $organizationId, 'responsible_user_id' => $this->colleague->id, 'title' => 'Teamrunde', 'description' => 'Tagesordnung Teamrunde', 'started_at' => '2026-12-11 08:00:00', 'ended_at' => '2026-12-11 09:00:00']);
        $internal->participants()->attach($this->employee->id, ['role' => 'attendee', 'status' => ParticipantStatus::Accepted->value, 'responded_at' => '2026-12-05 10:00:00']);
        $private = Event::factory()->create(['organization_id' => $organizationId, 'responsible_user_id' => $this->colleague->id, 'title' => 'Vertrauliches Gespräch', 'description' => 'Vertraulicher Inhalt', 'visibility' => EventVisibility::Private, 'started_at' => '2026-12-12 08:00:00', 'ended_at' => '2026-12-12 09:00:00']);
        $private->participants()->attach($this->employee->id, ['role' => 'attendee', 'status' => ParticipantStatus::Tentative->value]);
        // Aus einer Einladungsmail entstanden: Titel ja, Beschreibung (kopierter Mailtext) nein — als eigener Termin und als Teilnahme.
        $invited = Event::factory()->create(['organization_id' => $organizationId, 'responsible_user_id' => $this->employee->id, 'title' => 'Lieferantengespräch', 'description' => 'ZZ-EINLADUNGSTEXT-7731', 'topic' => 'ZZ-EINLADUNGSTHEMA-7731', 'started_at' => '2026-12-13 08:00:00', 'ended_at' => '2026-12-13 09:00:00']);
        $invitedByColleague = Event::factory()->create(['organization_id' => $organizationId, 'responsible_user_id' => $this->colleague->id, 'title' => 'Messe-Briefing', 'description' => 'ZZ-EINLADUNGSTEXT-7731', 'started_at' => '2026-12-14 08:00:00', 'ended_at' => '2026-12-14 09:00:00']);
        $invitedByColleague->participants()->attach($this->employee->id, ['role' => 'attendee', 'status' => ParticipantStatus::Accepted->value]);
        MailInvitationLink::factory()->create(['attendee_user_id' => $this->employee->id, 'event_id' => $invited->id, 'organizer_address' => 'einkauf@example.test', 'responded_at' => '2026-12-01 08:00:00']);
        MailInvitationLink::factory()->create(['attendee_user_id' => $this->colleague->id, 'event_id' => $invitedByColleague->id]);

        // Verfügbarkeiten, Erinnerungen und zugewiesene Terminanfragen; gelöschte und fremde nicht.
        AvailabilityWindow::factory()->forWeekday(1)->create(['organization_id' => $organizationId, 'user_id' => $this->employee->id, 'note' => 'Montags Homeoffice']);
        AvailabilityWindow::factory()->forDate('2026-12-24')->unavailable()->create(['organization_id' => $organizationId, 'user_id' => $this->employee->id]);
        AvailabilityWindow::factory()->forWeekday(2)->create(['organization_id' => $organizationId, 'user_id' => $this->employee->id, 'note' => 'Gelöschtes Fenster'])->delete();
        AvailabilityWindow::factory()->forWeekday(3)->create(['organization_id' => $organizationId, 'user_id' => $this->colleague->id, 'note' => 'Fenster der Kollegin']);
        EventReminder::query()->create(['organization_id' => $organizationId, 'event_id' => $planning->id, 'user_id' => $this->employee->id, 'remind_at' => '2026-12-10 07:45:00', 'channel' => ReminderChannel::Mail->value, 'sent_at' => '2026-12-10 07:45:05']);
        EventReminder::query()->create(['organization_id' => $organizationId, 'event_id' => $internal->id, 'user_id' => $this->colleague->id, 'remind_at' => '2026-12-11 07:45:00', 'channel' => ReminderChannel::Mail->value]);
        AppointmentRequest::query()->create(['organization_id' => $organizationId, 'source' => 'portal', 'source_uri' => 'portal:assigned-1', 'status' => AppointmentRequestStatus::Confirmed->value, 'assigned_user_id' => $this->employee->id, 'start_at' => '2026-12-15 09:00:00', 'end_at' => '2026-12-15 10:00:00', 'invitee_name' => 'Erika Beispiel', 'invitee_email' => 'erika.beispiel@example.test', 'service_label' => 'Erstberatung', 'join_url' => 'https://meet.example.test/geheim-termin']);
        AppointmentRequest::query()->create(['organization_id' => $organizationId, 'source' => 'portal', 'source_uri' => 'portal:other-1', 'assigned_user_id' => $this->colleague->id, 'invitee_email' => 'jemand@example.test', 'service_label' => 'Fremde Anfrage']);
        MailInvitationLink::factory()->create([
            'attendee_user_id' => $this->employee->id,
            'organizer_address' => 'berta@example.test',
            'response' => MailInvitationResponse::Declined,
            'details' => ['organizer_name' => 'Berta Beispiel', 'location' => 'Raum Nord', 'online_url' => 'https://meet.example.test/geheim'],
        ]);
        CalendarShare::factory()->between($this->employee, $this->colleague)->level(CalendarShareLevel::Read)->create(['valid_until' => '2027-01-31 22:59:59']);
        CalendarShare::factory()->between($this->colleague, $this->employee)->level(CalendarShareLevel::Availability)->create();

        // Postfächer: eigenes persönliches, Mitgliedschaft mit Frist im gemeinsamen, persönliches der Kollegin.
        $personal = MailAccount::factory()->personalOf($this->employee)->create(['name' => 'Kai privat', 'email_address' => 'kai@post.example.test']);
        $shared = MailAccount::factory()->sharedBy($this->colleague)->create(['name' => 'Service', 'email_address' => 'service@example.test']);
        MailAccountMember::factory()->create(['mail_account_id' => $shared->id, 'user_id' => $this->employee->id, 'can_read' => true, 'can_send' => true, 'valid_until' => '2027-01-15 22:59:59']);
        $colleagueBox = MailAccount::factory()->personalOf($this->colleague)->create(['name' => 'Clara privat', 'email_address' => 'clara@post.example.test']);

        $inbox = $this->folder($personal);
        $sent = $this->folder($personal, MailFolderRole::Sent, 'Gesendet');
        $own = $this->message($inbox, ['subject' => 'Persönliche Nachricht', 'snippet' => 'ZZ-VORSCHAU-7731']);
        MailMessageBody::factory()->create(['mail_message_id' => $own->id, 'body_text' => 'ZZ-MAILTEXT-7731', 'body_html' => '<p>ZZ-MAILTEXT-7731</p>']);
        MailMessageInvitation::factory()->create(['mail_message_id' => $own->id, 'calendar' => "BEGIN:VCALENDAR\r\nSUMMARY:ZZ-KALENDERTEIL-7731\r\nEND:VCALENDAR\r\n"]);
        $this->message($sent, ['subject' => 'Antwort an Kundschaft', 'from_address' => 'kai@post.example.test', 'received_at' => '2026-12-02 09:00:00']);

        $sharedInbox = $this->folder($shared);
        $assigned = $this->message($sharedInbox, ['subject' => 'Lieferung 4711', 'to_addresses' => [['address' => 'service@example.test', 'name' => null]]]);
        $this->message($sharedInbox, ['subject' => 'Kopie an Kai', 'cc_addresses' => [['address' => 'KAI@post.example.test', 'name' => 'Kai']]]);
        MailMessageHandling::factory()->create(['mail_account_id' => $shared->id, 'stable_key' => $assigned->stable_key, 'assigned_user_id' => $this->employee->id, 'assigner_user_id' => $this->colleague->id, 'assigned_at' => '2026-12-01 10:00:00']);

        $this->message($this->folder($colleagueBox), ['subject' => 'Frage an Kai', 'to_addresses' => [['address' => 'kai.kollege@example.test', 'name' => 'Kai Kollege']]]);

        // Regel, persönliche Vorlage mit Anhang, Entwurf, Versandauftrag, Umstiegslauf.
        MailRule::factory()->create(['mail_account_id' => $personal->id, 'owner_user_id' => $this->employee->id, 'name' => 'Rechnungen ablegen', 'conditions' => ['all' => [['field' => 'subject', 'op' => 'contains', 'value' => 'ZZ-BEDINGUNG-7731']]]]);
        $template = TextBlock::factory()->forSlot(TextBlockSlot::Mail, TextBlockDocument::Email, 'ZZ-VORLAGE-7731')
            ->create(['organization_id' => $organizationId, 'owner_user_id' => $this->employee->id, 'name' => 'Standardantwort', 'is_default' => false]);
        MailTemplateAttachment::factory()->create(['text_block_id' => $template->id]);
        MailDraft::factory()->create(['mail_account_id' => $personal->id, 'subject' => 'Rückfrage Angebot', 'body_text' => 'ZZ-ENTWURF-7731', 'body_html' => '<p>ZZ-ENTWURF-7731</p>', 'quoted_text' => 'ZZ-ZITAT-7731']);
        MailDispatch::factory()->create(['mail_account_id' => $personal->id, 'payload' => ['subject' => 'Rückfrage', 'text' => 'ZZ-VERSAND-7731']]);
        MailMigrationRun::factory()->ownedBy($this->employee)->create(['mail_account_id' => $personal->id]);

        $dsr = $this->dsr();
        $exporter = app(SubjectDataExporter::class);
        $payload = $exporter->build($dsr, DataSubjectKind::User, $this->employee);

        $calendar = $this->families($payload, 'calendar');
        $this->assertSame(2, $calendar['events']['count']);
        $columns = array_keys($calendar['events']['columns']);
        $own = array_combine($columns, $calendar['events']['rows'][0]);
        $this->assertSame(['Quartalsplanung', 'Agenda: Ziele Q1', 'Planung', 'Steuerbüro anrufen', null], [$own['title'], $own['description'], $own['topic'], $own['external_contact_note'], $own['cancel_reason']]);
        $fromMail = array_combine($columns, $calendar['events']['rows'][1]);
        $this->assertSame(['Lieferantengespräch', null, null], [$fromMail['title'], $fromMail['description'], $fromMail['topic']]);
        $this->assertSame(3, $calendar['event_participations']['count']);
        $this->assertSame(['Teamrunde', 'Vertrauliches Gespräch', 'Messe-Briefing'], array_column($calendar['event_participations']['rows'], 1));
        $this->assertSame(ParticipantStatus::Accepted->label(), $calendar['event_participations']['rows'][0][3]);
        $descriptionAt = array_search('description', array_keys($calendar['event_participations']['columns']), true);
        // Auch der private Termin der Kollegin steht mit Beschreibung darin; sie erfährt es ohne Inhalt.
        $this->assertSame(['Tagesordnung Teamrunde', 'Vertraulicher Inhalt', null], array_column($calendar['event_participations']['rows'], (int) $descriptionAt));

        $this->assertSame(2, $calendar['availability_windows']['count']);
        $this->assertSame(['Montags Homeoffice', null], array_column($calendar['availability_windows']['rows'], 8));
        $this->assertSame(['2026-12-24', AvailabilityKind::Unavailable->label()], [$calendar['availability_windows']['rows'][1][1], $calendar['availability_windows']['rows'][1][4]]);
        $this->assertNotNull($calendar['availability_windows']['rows'][0][0], 'Wochentag als Name');
        $this->assertSame(1, $calendar['event_reminders']['count']);
        $this->assertSame(['Quartalsplanung', ReminderChannel::Mail->label()], array_slice($calendar['event_reminders']['rows'][0], 1, 2));
        $this->assertSame(1, $calendar['appointment_requests_assigned']['count']);
        $this->assertSame(['Erstberatung', AppointmentRequestStatus::Confirmed->label(), 'Erika Beispiel'], array_slice($calendar['appointment_requests_assigned']['rows'][0], 2, 3));

        $invitation = collect($calendar['mail_invitation_links']['rows'])->first(static fn (array $row): bool => str_contains((string) $row[1], 'Berta'));
        $this->assertIsArray($invitation);
        $this->assertSame('Berta Beispiel (berta@example.test)', $invitation[1]);
        $this->assertSame(MailInvitationResponse::Declined->label(), $invitation[2]);
        $this->assertSame('Raum Nord', $invitation[4]);
        $this->assertSame(['Clara Muster', CalendarShareLevel::Read->label()], array_slice($calendar['calendar_shares_granted']['rows'][0], 0, 2));
        $this->assertStringStartsWith('2027-01-31', (string) $calendar['calendar_shares_granted']['rows'][0][2]);
        $this->assertSame(['Clara Muster', CalendarShareLevel::Availability->label()], array_slice($calendar['calendar_shares_received']['rows'][0], 0, 2));

        $mail = $this->families($payload, 'mailclient');
        $this->assertSame(1, $mail['mail_accounts']['count']);
        $this->assertContains('kai@post.example.test', $mail['mail_accounts']['rows'][0]);
        $this->assertSame(2, $mail['mail_account_members']['count']);
        $membership = collect($mail['mail_account_members']['rows'])->first(static fn (array $row): bool => $row[1] === 'Service (service@example.test)');
        $this->assertIsArray($membership);
        $this->assertSame(__('mailclient.enum.right.read') . ', ' . __('mailclient.enum.right.send'), $membership[3]);
        $this->assertStringStartsWith('2027-01-15', (string) $membership[4]);
        $this->assertSame('Lieferung 4711', $mail['mail_message_handlings']['rows'][0][2]);
        $this->assertSame(__('mailclient.privacy.relation.assigned'), $mail['mail_message_handlings']['rows'][0][3]);
        $this->assertGreaterThanOrEqual(2, $mail['mail_account_events']['count'], 'Aufnahme in beide Postfächer steht im Protokoll.');
        $this->assertSame('Rechnungen ablegen', $mail['mail_rules']['rows'][0][1]);
        $this->assertSame(['Standardantwort', 'de', '1'], array_slice($mail['mail_templates']['rows'][0], 1, 3));
        $this->assertSame('Rückfrage Angebot', $mail['mail_drafts']['rows'][0][3]);
        $this->assertSame(1, $mail['mail_dispatches']['count']);
        $this->assertSame(1, $mail['mail_migration_runs']['count']);

        $cache = $this->families($payload, 'mail_cache');
        $this->assertSame(['Persönliche Nachricht', 'Antwort an Kundschaft'], array_column($cache['mail_messages_own']['rows'], 4));
        $this->assertSame([CommunicationDirection::Inbound->label(), CommunicationDirection::Outbound->label()], array_column($cache['mail_messages_own']['rows'], 3));
        $this->assertSame(['Frage an Kai'], array_column($cache['mail_messages_personal']['rows'], 4));
        $this->assertSame(['Kopie an Kai'], array_column($cache['mail_messages_shared']['rows'], 4));

        $json = $exporter->toJson($payload);
        foreach (self::SECRETS as $secret) {
            $this->assertStringNotContainsString($secret, $json);
        }

        // Private Einträge anderer: privater Termin und persönliches Postfach der Kollegin.
        $this->assertSame([$this->colleague->id => 1], (new CalendarSection)->privateRecordOwners($this->employee));
        $this->assertSame([$this->colleague->id => 1], (new MailCacheSection)->privateRecordOwners($this->employee));

        $this->actingAs($this->officer)
            ->post(route('dataprotection.requests.subject-export', $dsr), ['subject_type' => 'user', 'subject_id' => $this->employee->sqid])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame(1, $this->colleague->notifications()->count());
        $sent = (string) json_encode($this->colleague->notifications()->firstOrFail()->data);
        foreach (['Frage an Kai', 'Vertrauliches', 'Kai Kollege', 'kai.kollege'] as $secret) {
            $this->assertStringNotContainsString($secret, $sent);
        }
        $this->assertSame(0, $this->employee->notifications()->count());
        $this->assertSame(0, $this->officer->notifications()->count());
        $event = DB::table('privacy_request_events')->where('request_id', $dsr->id)->where('event', 'subject_export_private_records')->first();
        $this->assertNotNull($event);
        $this->assertStringContainsString('calendar', (string) json_encode($event));
        $this->assertStringContainsString('mail_cache', (string) json_encode($event));
    }

    public function test_customer_gets_cached_mails_with_their_address_in_to_cc_and_from(): void {
        $customer = Customer::factory()->create(['organization_id' => $this->org->id, 'email' => 'Erika.Beispiel@Example.test']);
        $shared = MailAccount::factory()->sharedBy($this->colleague)->create(['name' => 'Vertrieb', 'email_address' => 'vertrieb@example.test']);
        $inbox = $this->folder($shared);
        $this->message($inbox, ['subject' => 'An Erika', 'from_address' => 'vertrieb@example.test', 'to_addresses' => [['address' => 'erika.beispiel@example.test', 'name' => 'Erika Beispiel']], 'snippet' => 'ZZ-VORSCHAU-7731', 'received_at' => '2026-11-01 09:00:00']);
        $this->message($inbox, ['subject' => 'Erika in Kopie', 'cc_addresses' => [['address' => 'ERIKA.BEISPIEL@EXAMPLE.TEST', 'name' => null]], 'received_at' => '2026-11-02 09:00:00']);
        $this->message($inbox, ['subject' => 'Von Erika', 'from_address' => 'erika.beispiel@example.test', 'to_addresses' => [['address' => 'vertrieb@example.test', 'name' => null]], 'received_at' => '2026-11-03 09:00:00']);
        // Teilstring-Fallen: grob in SQL getroffen, genau in PHP verworfen.
        $this->message($inbox, ['subject' => 'Fremde Adresse 1', 'to_addresses' => [['address' => 'xerika.beispiel@example.test', 'name' => null]]]);
        $this->message($inbox, ['subject' => 'Fremde Adresse 2', 'from_address' => 'erika.beispiel@example.test.org']);
        $colleagueBox = MailAccount::factory()->personalOf($this->colleague)->create();
        $this->message($this->folder($colleagueBox), ['subject' => 'Blindkopie', 'bcc_addresses' => [['address' => 'erika.beispiel@example.test', 'name' => null]]]);
        // Fremde Organisation: gleiche Adresse, kein Treffer.
        $foreignOwner = User::factory()->create(['organization_id' => Organization::factory()->create()->id]);
        $foreignBox = MailAccount::factory()->personalOf($foreignOwner)->create();
        $this->message($this->folder($foreignBox), ['subject' => 'Andere Organisation', 'to_addresses' => [['address' => 'erika.beispiel@example.test', 'name' => null]]]);

        $dsr = $this->dsr();
        $payload = app(SubjectDataExporter::class)->build($dsr, DataSubjectKind::Customer, $customer);
        $cache = $this->families($payload, 'mail_cache');

        $this->assertArrayNotHasKey('mail_messages_own', $cache);
        $this->assertSame(['An Erika', 'Erika in Kopie', 'Von Erika'], array_column($cache['mail_messages_shared']['rows'], 4));
        $this->assertSame([CommunicationDirection::Outbound->label(), CommunicationDirection::Inbound->label(), CommunicationDirection::Inbound->label()], array_column($cache['mail_messages_shared']['rows'], 3));
        $this->assertSame(['2026-11-01', '2026-11-03'], [$cache['mail_messages_shared']['from'], $cache['mail_messages_shared']['to']]);
        $this->assertSame(['Blindkopie'], array_column($cache['mail_messages_personal']['rows'], 4));
        $this->assertStringNotContainsString('ZZ-VORSCHAU-7731', app(SubjectDataExporter::class)->toJson($payload));
        $this->assertStringNotContainsString('Andere Organisation', app(SubjectDataExporter::class)->toJson($payload));

        $this->assertSame([$this->colleague->id => 1], (new MailCacheSection)->privateRecordOwners($customer));
        $this->actingAs($this->officer)
            ->post(route('dataprotection.requests.subject-export', $dsr), ['subject_type' => 'customer', 'subject_id' => $customer->sqid])
            ->assertRedirect()
            ->assertSessionHasNoErrors();
        $this->assertSame(1, $this->colleague->notifications()->count());
        $this->assertSame(0, $foreignOwner->notifications()->count());
    }

    public function test_foreign_organization_never_appears(): void {
        $foreignOrg = Organization::factory()->create();
        $foreignUser = User::factory()->create(['organization_id' => $foreignOrg->id]);
        Event::factory()->create(['organization_id' => $foreignOrg->id, 'responsible_user_id' => $this->employee->id, 'title' => 'Fremdtermin']);
        $foreignEvent = Event::factory()->create(['organization_id' => $foreignOrg->id, 'responsible_user_id' => $foreignUser->id, 'visibility' => EventVisibility::Private]);
        $foreignEvent->participants()->attach($this->employee->id, ['role' => 'attendee', 'status' => ParticipantStatus::Accepted->value, 'organization_id' => $foreignOrg->id]);
        $foreignBox = MailAccount::factory()->personalOf($foreignUser)->create();
        $this->message($this->folder($foreignBox), ['subject' => 'Fremd', 'to_addresses' => [['address' => 'kai.kollege@example.test', 'name' => null]]]);
        AvailabilityWindow::factory()->forWeekday(1)->create(['organization_id' => $foreignOrg->id, 'user_id' => $this->employee->id]);
        AppointmentRequest::query()->create(['organization_id' => $foreignOrg->id, 'source' => 'portal', 'source_uri' => 'portal:foreign-1', 'assigned_user_id' => $this->employee->id]);

        $calendar = (new CalendarSection)->build($this->employee)['families'];
        $this->assertSame(array_fill(0, 8, 0), array_column($calendar, 'count'));
        $this->assertSame([], (new CalendarSection)->privateRecordOwners($this->employee));

        $cache = (new MailCacheSection)->build($this->employee)['families'];
        $this->assertSame([0, 0, 0], array_column($cache, 'count'));
        $this->assertSame([], (new MailCacheSection)->privateRecordOwners($this->employee));
    }

    public function test_empty_cases(): void {
        $calendar = (new CalendarSection)->build($this->employee)['families'];
        $this->assertSame([
            'events', 'event_participations', 'mail_invitation_links', 'calendar_shares_granted', 'calendar_shares_received',
            'availability_windows', 'event_reminders', 'appointment_requests_assigned',
        ], array_column($calendar, 'table'));
        $this->assertSame(array_fill(0, 8, 0), array_column($calendar, 'count'));

        $mail = (new MailClientSection)->build($this->employee)['families'];
        $this->assertCount(9, $mail);
        $this->assertSame(array_fill(0, 9, 0), array_column($mail, 'count'));
        $this->assertSame([null], array_unique(array_column($mail, 'from')));

        $cache = (new MailCacheSection)->build($this->employee)['families'];
        $this->assertSame(['mail_messages_own', 'mail_messages_personal', 'mail_messages_shared'], array_column($cache, 'table'));
        $this->assertSame([0, 0, 0], array_column($cache, 'count'));

        // Ohne E-Mail-Adresse kein Treffer, auch nicht bei vorhandenen Mails ohne Empfänger.
        $shared = MailAccount::factory()->sharedBy($this->colleague)->create();
        $this->message($this->folder($shared), ['from_address' => null, 'to_addresses' => []]);
        $customer = Customer::factory()->create(['organization_id' => $this->org->id, 'email' => null]);
        $lead = Lead::query()->create(['organization_id' => $this->org->id, 'company' => 'Interessent AG', 'email' => 'niemand@example.test', 'source' => 'web', 'status' => 'new']);
        // Terminanfragen ohne Adresse: kein Treffer.
        AppointmentRequest::query()->create(['organization_id' => $this->org->id, 'source' => 'portal', 'source_uri' => 'portal:empty-1', 'invitee_email' => null]);
        AppointmentRequest::query()->create(['organization_id' => $this->org->id, 'source' => 'portal', 'source_uri' => 'portal:empty-2', 'invitee_email' => '']);
        foreach ([$customer, $lead] as $party) {
            $families = (new MailCacheSection)->build($party)['families'];
            $this->assertSame(['mail_messages_personal', 'mail_messages_shared'], array_column($families, 'table'));
            $this->assertSame([0, 0], array_column($families, 'count'));
            $this->assertSame([], (new MailCacheSection)->privateRecordOwners($party));

            $calendar = (new CalendarSection)->build($party)['families'];
            $this->assertSame(['appointment_requests'], array_column($calendar, 'table'));
            $this->assertSame([0], array_column($calendar, 'count'));
            $this->assertSame([], (new CalendarSection)->privateRecordOwners($party));
        }
    }

    public function test_external_person_gets_their_appointment_requests_without_access_links(): void {
        $customer = Customer::factory()->create(['organization_id' => $this->org->id, 'email' => 'Erika.Beispiel@Example.test']);
        AppointmentRequest::query()->create([
            'organization_id' => $this->org->id, 'source' => 'calendly', 'source_uri' => 'https://api.calendly.example.test/invitees/1',
            'status' => AppointmentRequestStatus::Requested->value, 'start_at' => '2026-12-15 09:00:00', 'end_at' => '2026-12-15 10:00:00',
            'invitee_name' => 'Erika Beispiel', 'invitee_email' => ' ERIKA.beispiel@example.test', 'service_label' => 'Erstberatung', 'location' => 'Büro Nord',
            'join_url' => 'https://meet.example.test/geheim-termin', 'cancel_url' => 'https://calendly.example.test/cancel/geheim', 'reschedule_url' => 'https://calendly.example.test/reschedule/geheim',
            'questions_and_answers' => [['question' => 'Anliegen', 'answer' => 'Steuerfrage', 'position' => 0], ['question' => 'Leer', 'answer' => '']],
            'tracking' => ['utm_source' => 'newsletter', 'utm_medium' => null],
            'cancellation' => ['reason' => 'Terminüberschneidung', 'canceled_by' => 'Erika Beispiel'],
            'assigned_user_id' => $this->colleague->id,
        ]);
        // Teilstring- und Fremdtreffer: andere Adresse, andere Organisation.
        AppointmentRequest::query()->create(['organization_id' => $this->org->id, 'source' => 'portal', 'source_uri' => 'portal:x-1', 'invitee_email' => 'xerika.beispiel@example.test', 'service_label' => 'Fremd 1']);
        AppointmentRequest::query()->create(['organization_id' => Organization::factory()->create()->id, 'source' => 'portal', 'source_uri' => 'portal:x-2', 'invitee_email' => 'erika.beispiel@example.test', 'service_label' => 'Fremd 2']);

        $dsr = $this->dsr();
        $exporter = app(SubjectDataExporter::class);
        $payload = $exporter->build($dsr, DataSubjectKind::Customer, $customer);
        $requests = $this->families($payload, 'calendar')['appointment_requests'];

        $this->assertSame(1, $requests['count']);
        $row = array_combine(array_keys($requests['columns']), $requests['rows'][0]);
        $this->assertSame('Erstberatung', $row['service']);
        $this->assertSame(AppointmentRequestStatus::Requested->label(), $row['status']);
        $this->assertSame('Anliegen: Steuerfrage', $row['answers']);
        $this->assertSame('utm_source=newsletter', $row['tracking']);
        $this->assertSame('Terminüberschneidung', $row['cancel_reason']);
        $this->assertSame(['2026-12-15', '2026-12-15'], [$requests['from'], $requests['to']]);
        $json = $exporter->toJson($payload);
        foreach (['geheim', 'Fremd 1', 'Fremd 2'] as $secret) {
            $this->assertStringNotContainsString($secret, $json);
        }

        // Portalnutzer: über das Portal gestellt, auch mit abweichender Adresse.
        $portalUser = User::factory()->create(['organization_id' => $this->org->id, 'customer_id' => $customer->id, 'email' => 'portal.erika@example.test']);
        AppointmentRequest::query()->create(['organization_id' => $this->org->id, 'source' => 'portal', 'source_uri' => 'portal:p-1', 'portal_user_id' => $portalUser->id, 'invitee_email' => 'buero@example.test', 'service_label' => 'Portalbuchung']);
        $portal = (new CalendarSection)->build($portalUser)['families'];
        $this->assertSame(['Portalbuchung'], array_column($portal[0]['rows'], 3));
        $this->assertSame([], (new CalendarSection)->privateRecordOwners($portalUser));
    }

    public function test_sections_are_wired_for_every_kind(): void {
        $exporter = app(SubjectDataExporter::class);
        foreach (DataSubjectKind::cases() as $kind) {
            $keys = array_map(static fn (SubjectDataSection $section): string => $section->key(), $exporter->sectionsFor($kind));
            $this->assertContains('mail_cache', $keys, $kind->value);
            // Terminanfragen gibt es für jede Betroffenenart (Phase 208).
            $this->assertContains('calendar', $keys, $kind->value);
            $this->assertSame($kind === DataSubjectKind::User, in_array('mailclient', $keys, true), $kind->value);
        }
    }
}
