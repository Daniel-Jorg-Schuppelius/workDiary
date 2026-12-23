<?php
/*
 * Created on   : Wed Jul 08 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : HelpdeskConversationTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace Tests\Feature\Helpdesk;

use App\Enums\Integration\IntegrationInboxStatus;
use App\Enums\ServiceTicket\{ServiceTicketStatus, TicketMessageKind};
use App\Enums\ServiceTicket\TicketMessageDeliveryStatus;
use App\Jobs\ServiceTicketReplyMailJob;
use App\Models\Integration\IntegrationInboxItem;
use App\Models\Mail\EmailConnection;
use App\Models\Platform\{Organization, User};
use App\Models\ServiceTicket\{ServiceQueue, ServiceTicket, ServiceTicketMessage};
use App\Services\Mail\{MailIntakeService, ParsedMessage};
use App\Services\ServiceTicket\Mail\MailToServiceTicket;
use App\Services\ServiceTicket\TicketConversationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\{Mail, Queue};
use Tests\TestCase;

/**
 * Feature 065, P2 (MVP-152): getrennte Antwort/Notiz (Typfrage), harte
 * Versand-Garantie („Notiz kann nie versendet werden"), Mail-Threading
 * (In-Reply-To + Betreff-Ticket-No, Dedup, Spoofing läuft ins Leere),
 * bookAsServiceTicket, Loop-Schutz-Flag.
 */
final class HelpdeskConversationTest extends TestCase {
    use RefreshDatabase;

    private Organization $org;

    private User $agent;

    protected function setUp(): void {
        parent::setUp();
        $this->org = Organization::factory()->create();
        app()->instance('currentOrganization', $this->org);
        $this->agent = User::factory()->teamleitung()->create(['organization_id' => $this->org->id]);
    }

    private function ticket(array $overrides = []): ServiceTicket {
        return ServiceTicket::factory()->create([
            'organization_id' => $this->org->id,
            'status' => ServiceTicketStatus::InProgress,
            'assigned_to_user_id' => $this->agent->id,
            ...$overrides,
        ]);
    }

    private function queueWithMailbox(): array {
        $connection = EmailConnection::query()->create([
            'organization_id' => $this->org->id,
            'name' => 'Support',
            'host' => 'imap.example.com',
            'port' => 993,
            'encryption' => 'ssl',
            'username' => 'support@example.com',
            'password' => 'secret',
            'folder' => 'INBOX',
            'active' => true,
        ]);
        $queue = ServiceQueue::query()->create([
            'organization_id' => $this->org->id,
            'name' => 'Support',
            'is_default' => true,
            'email_connection_id' => $connection->id,
        ]);

        return [$queue, $connection];
    }

    public function test_reply_and_note_use_separate_rights_and_types(): void {
        $ticket = $this->ticket();
        Queue::fake();

        $this->actingAs($this->agent)
            ->post(route('helpdesk.tickets.reply', $ticket), [
                'body' => 'Wir haben das Problem behoben.',
                'to' => ['kunde@acme.test'],
            ])->assertRedirect(route('service-tickets.show', $ticket));

        $this->actingAs($this->agent)
            ->post(route('helpdesk.tickets.note', $ticket), ['body' => 'Interner Verdacht: Netzteil.'])
            ->assertRedirect(route('service-tickets.show', $ticket));

        $reply = ServiceTicketMessage::query()->where('kind', 'public_reply')->firstOrFail();
        $note = ServiceTicketMessage::query()->where('kind', 'internal_note')->firstOrFail();
        $this->assertTrue($reply->kind->isCustomerVisible());
        $this->assertFalse($note->kind->isCustomerVisible());
        Queue::assertPushed(ServiceTicketReplyMailJob::class, 1);

        // Ohne Notiz-Recht: 403 (Mitglied ohne helpdesk.ticket.internal_note).
        $member = User::factory()->create(['organization_id' => $this->org->id]);
        $this->actingAs($member)
            ->post(route('helpdesk.tickets.note', $ticket), ['body' => 'Leak-Versuch'])
            ->assertForbidden();
    }

    public function test_internal_note_can_never_be_sent(): void {
        Mail::fake();
        $ticket = $this->ticket();
        $note = app(TicketConversationService::class)->note($ticket, $this->agent, 'Geheim');

        $this->expectException(\RuntimeException::class);
        (new ServiceTicketReplyMailJob($note->id))->handle();
    }

    public function test_public_reply_is_sent_and_marked(): void {
        Mail::fake();
        $ticket = $this->ticket();
        $reply = app(TicketConversationService::class)->reply($ticket, $this->agent, 'Antwort', ['kunde@acme.test']);

        (new ServiceTicketReplyMailJob($reply->id))->handle();

        $this->assertSame(TicketMessageDeliveryStatus::Sent, $reply->fresh()->delivery_status);
    }

    /** k3-10: Versandstand als Enum — wartend, nach dem letzten Fehlversuch gescheitert, Versandtes bleibt. */
    public function test_delivery_status_is_queued_then_failed_and_sent_stays_sent(): void {
        Mail::fake();
        $ticket = $this->ticket();
        $conversation = app(TicketConversationService::class);
        // Die Sync-Queue der Tests versendet sofort; „wartend“ stellt der Test selbst her.
        $sent = $conversation->reply($ticket, $this->agent, 'Antwort', ['kunde@acme.test']);
        $queued = $conversation->reply($ticket, $this->agent, 'Zweite Antwort', ['kunde@acme.test']);
        $queued->refresh()->forceFill(['delivery_status' => TicketMessageDeliveryStatus::Queued])->save();
        $note = $conversation->note($ticket, $this->agent, 'Intern');

        $this->assertSame(TicketMessageDeliveryStatus::Sent, $sent->fresh()->delivery_status);
        $this->assertDatabaseHas('service_ticket_messages', ['id' => $queued->id, 'delivery_status' => TicketMessageDeliveryStatus::Queued->value]);
        $this->assertNull($note->fresh()->delivery_status);

        (new ServiceTicketReplyMailJob($sent->id))->failed(null);
        (new ServiceTicketReplyMailJob($queued->id))->failed(null);

        $this->assertSame(TicketMessageDeliveryStatus::Sent, $sent->fresh()->delivery_status);
        $this->assertSame(TicketMessageDeliveryStatus::Failed, $queued->fresh()->delivery_status);
    }

    public function test_mail_threading_attaches_to_ticket_and_resumes_waiting(): void {
        [, $connection] = $this->queueWithMailbox();
        $service = app(\App\Services\ServiceTicket\ServiceTicketService::class);
        $ticket = $this->ticket();
        $ticket = $service->wait($ticket, $this->agent, ServiceTicketStatus::WaitingCustomer, 'Info fehlt', now()->addDay());

        ServiceTicketMessage::query()->create([
            'organization_id' => $this->org->id,
            'service_ticket_id' => $ticket->id,
            'kind' => TicketMessageKind::PublicReply->value,
            'body' => 'Unsere Rückfrage',
            'channel' => 'mail',
            'message_id' => '<frage-1@workdiary>',
        ]);

        $inbound = new ParsedMessage(
            messageId: '<antwort-1@kunde>',
            uid: 10,
            fromEmail: 'kunde@acme.test',
            fromName: 'Kunde',
            subject: 'Re: Rückfrage',
            body: 'Hier die Info.',
            receivedAt: Carbon::now(),
            inReplyTo: '<frage-1@workdiary>',
        );

        $result = app(MailIntakeService::class)->intake($this->org, $connection, $inbound);
        $this->assertSame('ticket_message', $result);
        $this->assertSame(ServiceTicketStatus::InProgress, $ticket->fresh()->status);
        $this->assertSame(2, ServiceTicketMessage::query()->where('service_ticket_id', $ticket->id)->count());

        // Dedup: dieselbe Message-ID erneut → skipped, keine Dublette.
        $this->assertSame('skipped', app(MailIntakeService::class)->intake($this->org, $connection, $inbound));
        $this->assertSame(2, ServiceTicketMessage::query()->where('service_ticket_id', $ticket->id)->count());
    }

    /**
     * Sicherheitsaudit 2026-09-17 (ingress-1): Ticketnummern sind fortlaufend
     * und stehen in jeder Kundenmail. Der Betreff-Weg gilt daher nur für
     * Absender, die zum Vorgang gehören.
     */
    public function test_subject_threading_requires_a_known_sender(): void {
        [, $connection] = $this->queueWithMailbox();
        $customer = \App\Models\Customer\Customer::factory()->create([
            'organization_id' => $this->org->id,
            'email' => 'kunde@acme.test',
        ]);
        $ticket = $this->ticket(['customer_id' => $customer->id]);

        $fremd = new ParsedMessage(
            messageId: '<fremd-1@angreifer>',
            uid: 20,
            fromEmail: 'angreifer@fremd.test',
            fromName: 'Fremd',
            subject: 'Rechnung [' . $ticket->ticket_no . ']',
            body: 'Bitte Anhang beachten.',
            receivedAt: Carbon::now(),
        );

        $this->assertNotSame('ticket_message', app(MailIntakeService::class)->intake($this->org, $connection, $fremd));
        $this->assertSame(0, ServiceTicketMessage::query()->where('service_ticket_id', $ticket->id)->count());

        $bekannt = new ParsedMessage(
            messageId: '<kunde-1@acme>',
            uid: 21,
            fromEmail: 'Kunde@Acme.test',
            fromName: 'Kunde',
            subject: 'Nachfrage [' . $ticket->ticket_no . ']',
            body: 'Gibt es Neues?',
            receivedAt: Carbon::now(),
        );

        $this->assertSame('ticket_message', app(MailIntakeService::class)->intake($this->org, $connection, $bekannt));
        $this->assertSame(1, ServiceTicketMessage::query()->where('service_ticket_id', $ticket->id)->count());
    }

    public function test_spoofed_foreign_message_id_does_not_thread(): void {
        [, $connection] = $this->queueWithMailbox();

        // Message-ID existiert nur in einer FREMDEN Org.
        $otherOrg = Organization::factory()->create();
        $foreignTicket = ServiceTicket::factory()->create(['organization_id' => $otherOrg->id]);
        ServiceTicketMessage::query()->create([
            'organization_id' => $otherOrg->id,
            'service_ticket_id' => $foreignTicket->id,
            'kind' => TicketMessageKind::PublicReply->value,
            'body' => 'fremd',
            'channel' => 'mail',
            'message_id' => '<fremd-1@anderswo>',
        ]);

        $inbound = new ParsedMessage(
            messageId: '<spoof-1@kunde>',
            uid: 11,
            fromEmail: 'angreifer@evil.test',
            fromName: 'Spoofer',
            subject: 'Re: irgendwas',
            body: 'Spoofing-Versuch',
            receivedAt: Carbon::now(),
            inReplyTo: '<fremd-1@anderswo>',
        );

        $result = app(MailIntakeService::class)->intake($this->org, $connection, $inbound);
        $this->assertSame('created', $result, 'Kein Threading auf fremde Org — Inbox-First.');
        $this->assertSame(0, ServiceTicketMessage::query()->where('service_ticket_id', $foreignTicket->id)->where('message_id', '<spoof-1@kunde>')->count());
    }

    public function test_api_ticket_intake_is_org_bound(): void {
        \Laravel\Sanctum\Sanctum::actingAs($this->agent, ['tickets:write']);

        $response = $this->postJson('/api/tickets', [
            'title' => 'API-Störung',
            'kind' => 'incident',
        ])->assertCreated();

        $ticket = ServiceTicket::query()->where('title', 'API-Störung')->firstOrFail();
        $this->assertSame('api', $ticket->source->value);
        $this->assertSame((int) $this->org->id, (int) $ticket->organization_id);
        $this->assertSame($response->json('ticket_no'), $ticket->ticket_no);

        // Ohne Ability → 403.
        \Laravel\Sanctum\Sanctum::actingAs($this->agent, ['diary:read']);
        $this->postJson('/api/tickets', ['title' => 'Verboten'])->assertForbidden();
    }

    public function test_ticket_show_renders_conversation(): void {
        $ticket = $this->ticket();
        app(TicketConversationService::class)->reply($ticket, $this->agent, 'Öffentliche Antwort');
        app(TicketConversationService::class)->note($ticket, $this->agent, 'Nur intern sichtbar');

        $this->actingAs($this->agent)
            ->get(route('service-tickets.show', $ticket))
            ->assertOk()
            ->assertSee('Öffentliche Antwort')
            ->assertSee('Nur intern sichtbar')
            ->assertSee(__('Interne Notiz'));
    }

    public function test_book_inbox_item_as_service_ticket(): void {
        [$queue, $connection] = $this->queueWithMailbox();

        $inbound = new ParsedMessage(
            messageId: '<neu-1@kunde>',
            uid: 12,
            fromEmail: 'neu@acme.test',
            fromName: 'Neukunde',
            subject: 'Drucker defekt',
            body: 'Der Drucker raucht.',
            receivedAt: Carbon::now(),
            isAutoSubmitted: true, // Loop-Schutz-Flag landet im Snapshot
        );
        $this->assertSame('created', app(MailIntakeService::class)->intake($this->org, $connection, $inbound));

        $item = IntegrationInboxItem::query()->firstOrFail();
        $this->assertTrue((bool) ($item->remote_snapshot['auto_submitted'] ?? false));

        $ticket = app(MailToServiceTicket::class)->bookAsServiceTicket($item, null, $this->agent);

        $this->assertSame('Drucker defekt', $ticket->title);
        $this->assertSame((int) $queue->id, (int) $ticket->queue_id);
        $this->assertSame('email', $ticket->source->value);
        $this->assertSame(1, ServiceTicketMessage::query()->where('service_ticket_id', $ticket->id)->where('message_id', '<neu-1@kunde>')->count());
        $this->assertNotSame(IntegrationInboxStatus::Open, $item->fresh()->status);
    }

    /** Konsolidierungs-Audit 2026-10-21, ko-07: der Client zitiert die Message-ID ohne spitze Klammern. */
    public function test_thread_id_without_angle_brackets_still_threads(): void {
        [, $connection] = $this->queueWithMailbox();
        $ticket = $this->ticket();
        ServiceTicketMessage::query()->create([
            'organization_id' => $this->org->id,
            'service_ticket_id' => $ticket->id,
            'kind' => TicketMessageKind::PublicReply->value,
            'body' => 'Unsere Rückfrage',
            'channel' => 'mail',
            'message_id' => '<frage-7@workdiary>',
        ]);

        $inbound = new ParsedMessage(
            messageId: '<antwort-7@kunde>',
            uid: 17,
            fromEmail: 'fremd@nachbarfirma.test',
            fromName: 'Kunde',
            subject: 'Re: Rückfrage',
            body: 'Hier die Info.',
            receivedAt: Carbon::now(),
            references: ['frage-7@workdiary'],
        );

        $this->assertSame('ticket_message', app(MailIntakeService::class)->intake($this->org, $connection, $inbound));
        $this->assertSame(2, ServiceTicketMessage::query()->where('service_ticket_id', $ticket->id)->count());
    }

    /** Toolkit-Audit 2026-10-21, tk-02: Mail-Text ist Klartext — Adressen in spitzen Klammern und „a < b“ bleiben stehen. */
    public function test_angle_brackets_in_plain_text_survive_into_the_ticket(): void {
        [, $connection] = $this->queueWithMailbox();
        $inbound = new ParsedMessage(
            messageId: '<klammer-1@kunde>',
            uid: 13,
            fromEmail: 'neu@acme.test',
            fromName: 'Neukunde',
            subject: 'Weiterleitung',
            body: "Von: Max <max@example.de>\nSiehe <https://example.de/x>",
            receivedAt: Carbon::now(),
        );
        app(MailIntakeService::class)->intake($this->org, $connection, $inbound);
        $ticket = app(MailToServiceTicket::class)->bookAsServiceTicket(IntegrationInboxItem::query()->firstOrFail(), null, $this->agent);

        $first = ServiceTicketMessage::query()->where('service_ticket_id', $ticket->id)->firstOrFail();
        $this->assertStringContainsString('Max <max@example.de>', $first->body);
        $this->assertStringContainsString('<https://example.de/x>', $first->body);

        $reply = app(TicketConversationService::class)->inbound($ticket, 'Wert a < b und c > d', 'portal');
        $this->assertSame('Wert a < b und c > d', $reply->body);
    }

    /** Sicherheitsaudit 2026-10-21, li-8: eine Wiederholung des Jobs schickt eine versendete Antwort nicht noch einmal. */
    public function test_a_repeated_job_does_not_send_the_reply_twice(): void {
        Mail::shouldReceive('raw')->once();
        $ticket = $this->ticket();
        $reply = app(TicketConversationService::class)->reply($ticket, $this->agent, 'Antwort', ['kunde@acme.test']);
        $this->assertSame(TicketMessageDeliveryStatus::Sent, $reply->fresh()->delivery_status);

        (new ServiceTicketReplyMailJob($reply->id))->handle();

        $this->assertSame(TicketMessageDeliveryStatus::Sent, $reply->fresh()->delivery_status);
    }

    /** Scheitert der Versand, bleibt die Antwort wartend und darf wiederholt werden. */
    public function test_a_failed_send_keeps_the_reply_queued(): void {
        $ticket = $this->ticket();
        Mail::fake();
        $reply = app(TicketConversationService::class)->reply($ticket, $this->agent, 'Antwort', ['kunde@acme.test']);
        $reply->refresh()->forceFill(['delivery_status' => TicketMessageDeliveryStatus::Queued])->save();
        Mail::shouldReceive('raw')->once()->andThrow(new \RuntimeException('SMTP weg'));

        try {
            (new ServiceTicketReplyMailJob($reply->id))->handle();
            $this->fail('Der Versandfehler muss den Job scheitern lassen.');
        } catch (\RuntimeException $e) {
            $this->assertSame('SMTP weg', $e->getMessage());
        }
        $this->assertSame(TicketMessageDeliveryStatus::Queued, $reply->fresh()->delivery_status);
    }
}
