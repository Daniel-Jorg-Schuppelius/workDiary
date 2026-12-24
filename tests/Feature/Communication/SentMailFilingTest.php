<?php
/*
 * Created on   : Wed Dec 23 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SentMailFilingTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Communication;

use App\Enums\Communication\CommunicationDirection;
use App\Enums\Diary\{Mode, Status};
use App\Models\Communication\{CommunicationNote, MailFiling};
use App\Models\Customer\Customer;
use App\Models\Diary\DiaryEntry;
use App\Models\Integration\{ExternalReference, IntegrationInboxItem};
use App\Models\Mail\EmailConnection;
use App\Models\Platform\{Organization, User};
use App\Services\Communication\Mail\AutoFiling\SentMailAutoFiler;
use App\Services\Mail\{MailAttachment, MailIntakeService, MailboxCursor, MailboxGateway, MailboxPoller, MailboxTransports, OrderMailTag, ParsedMessage};
use App\Support\Tz;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\WithOrganization;
use Tests\Support\FakeMailboxGateway;
use Tests\TestCase;

/**
 * Gesendet-Ordner des Mail-Eingangs (MVP-2109): nur Mails mit gültiger
 * Auftragskennung, als ausgehende Notiz, ohne Inbox-Fall und ohne
 * Echtheitsprüfung, nie zweimal. Namen und Adressen sind erfunden.
 */
final class SentMailFilingTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private const string OWN = 'kanzlei@firma.example.test';

    private User $worker;

    private DiaryEntry $order;

    private EmailConnection $connection;

    private int $sequence = 0;

    protected function setUp(): void {
        parent::setUp();
        Storage::fake('local');
        $this->setUpOrganization(['timezone' => 'Europe/Berlin']);
        $this->worker = $this->orgAdmin();
        $customer = Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Muster Werkstatt GmbH', 'email' => 'post@muster-werkstatt.example.test']);
        $this->order = DiaryEntry::factory()->for($this->worker)->create([
            'organization_id' => $this->organization->id,
            'customer_id' => $customer->id,
            'title' => 'Jahresabschluss 2026',
            'assigned_user_id' => $this->worker->id,
            'status' => Status::Open,
            'mode' => Mode::Backlog,
        ]);
        $this->connection = EmailConnection::query()->create([
            'organization_id' => $this->organization->id,
            'name' => 'Kanzlei',
            'host' => 'imap.example.com',
            'port' => 993,
            'encryption' => 'ssl',
            'username' => self::OWN,
            'password' => 'geheim',
            'folder' => 'INBOX',
            'sent_folder' => 'Sent',
            'fetch_since' => now()->subMonth()->toDateString(),
            'active' => true,
        ]);
        $this->app->instance(MailboxGateway::class, new FakeMailboxGateway);
    }

    /** @param list<MailAttachment> $attachments */
    private function sent(string $subject, array $attachments = [], ?string $messageId = null): ParsedMessage {
        $this->sequence++;

        return new ParsedMessage(
            messageId: $messageId ?? '<gesendet-' . $this->sequence . '@firma.example.test>',
            uid: $this->sequence,
            fromEmail: self::OWN,
            fromName: 'Kanzlei Beispiel',
            subject: $subject,
            body: 'Guten Tag, bitte senden Sie uns die Kontoauszüge.',
            receivedAt: Carbon::now(),
            attachments: $attachments,
            to: ['post@muster-werkstatt.example.test'],
            cc: ['buchhaltung@muster-werkstatt.example.test'],
        );
    }

    /**
     * @param  list<ParsedMessage>  $sent
     * @param  list<ParsedMessage>  $inbox
     */
    private function poll(array $sent, array $inbox = []): FakeMailboxGateway {
        $gateway = new FakeMailboxGateway($inbox);
        $gateway->folderMessages['Sent'] = $sent;
        (new MailboxPoller($gateway, app(MailIntakeService::class), app(MailboxTransports::class)))->poll($this->organization, $this->connection->refresh());

        return $gateway;
    }

    /** @return list<CommunicationNote> */
    private function notesAtOrder(): array {
        return array_values(CommunicationNote::query()->withoutGlobalScopes()
            ->where('notable_type', $this->order->getMorphClass())
            ->where('notable_id', $this->order->id)
            ->get()
            ->all());
    }

    public function test_tagged_sent_mail_becomes_an_outbound_note_with_its_files(): void {
        $gateway = $this->poll([$this->sent(OrderMailTag::append('Unterlagen Jahresabschluss', $this->order), [
            new MailAttachment('anforderung.pdf', 'application/pdf', '%PDF-1.7 Anforderung'),
            new MailAttachment('logo.png', 'image/png', 'PNG', isInline: true),
        ])]);

        $notes = $this->notesAtOrder();
        $this->assertCount(1, $notes);
        $note = $notes[0];
        $this->assertSame(CommunicationDirection::Outbound, $note->direction);
        $this->assertSame((int) $this->worker->id, (int) $note->created_by_user_id);
        $this->assertSame(['anforderung.pdf'], $note->attachments()->withoutGlobalScopes()->pluck('original_name')->all());
        $reference = ExternalReference::query()->forPlugin($this->organization->id, MailIntakeService::PLUGIN_ID, MailIntakeService::EXTERNAL_TYPE)->forReferenceable($note)->firstOrFail();
        $this->assertSame('<gesendet-1@firma.example.test>', $reference->external_id);
        $this->assertSame('outbound', data_get($reference->payload, 'direction'));
        $this->assertSame(['post@muster-werkstatt.example.test'], data_get($reference->payload, 'to'));
        $this->assertSame(SentMailAutoFiler::SOURCE, data_get($reference->payload, 'source'));

        // Kein Inbox-Fall, keine Ablage, nichts markiert oder verschoben.
        $this->assertSame(0, IntegrationInboxItem::query()->withoutGlobalScopes()->count());
        $this->assertSame(0, MailFiling::query()->withoutGlobalScopes()->count());
        $this->assertSame([], $gateway->processedUids);
        $this->assertSame([], $gateway->relocations);
    }

    public function test_sent_mail_without_valid_tag_is_left_alone(): void {
        $other = Organization::factory()->create();
        $foreign = DiaryEntry::factory()->for(User::factory()->create(['organization_id' => $other->id]))->create(['organization_id' => $other->id]);

        $this->poll([
            $this->sent('Rückfrage ohne Kennung'),
            $this->sent(OrderMailTag::append('Fremder Auftrag', $foreign)),
        ]);

        $this->assertSame([], $this->notesAtOrder());
        $this->assertSame(0, CommunicationNote::query()->withoutGlobalScopes()->count());
    }

    public function test_a_mail_already_filed_is_not_filed_again(): void {
        $message = $this->sent(OrderMailTag::append('Unterlagen', $this->order));
        $filer = app(SentMailAutoFiler::class);

        $this->assertTrue($filer->fileSent($this->organization, $this->connection, $message));
        $this->assertFalse($filer->fileSent($this->organization, $this->connection, $message));
        // Dieselbe Message-ID ohne Klammern, etwa aus dem Mailclient übernommen.
        $this->assertFalse($filer->fileSent($this->organization, $this->connection, $this->sent(OrderMailTag::append('Unterlagen', $this->order), messageId: 'gesendet-1@firma.example.test')));

        $this->assertCount(1, $this->notesAtOrder());
    }

    public function test_sent_folder_keeps_its_own_cursor_beside_the_inbox(): void {
        $inbound = new ParsedMessage(
            messageId: '<eingang-1@muster-werkstatt.example.test>', uid: 7, fromEmail: 'post@muster-werkstatt.example.test', fromName: 'Erika Beispiel',
            subject: 'Frage', body: 'Text', receivedAt: Carbon::now(),
        );
        $this->poll([$this->sent(OrderMailTag::append('Unterlagen', $this->order))], [$inbound]);

        $stored = (array) $this->connection->refresh()->sync_cursor;
        $this->assertSame(7, MailboxCursor::of($this->connection)->lastUid);
        $sent = MailboxCursor::sentOf($this->connection);
        $this->assertNotNull($sent);
        $this->assertSame('Sent', $sent->folder);
        $this->assertSame(1, $sent->lastUid);
        $this->assertSame(1, (int) data_get($stored, MailboxCursor::SENT_SLOT . '.last_uid'));

        // Der nächste Abruf liest nur Neues — in beiden Ordnern.
        $gateway = $this->poll([$this->sent(OrderMailTag::append('Unterlagen', $this->order), messageId: '<gesendet-1@firma.example.test>')], [$inbound]);
        $this->assertSame(1, $gateway->cursors[1]->lastUid);
        $this->assertCount(1, $this->notesAtOrder());
        $this->assertSame(1, IntegrationInboxItem::query()->withoutGlobalScopes()->count());
    }

    public function test_a_new_sent_folder_starts_on_the_day_it_is_set(): void {
        $start = MailboxCursor::sentOf($this->connection);
        $this->assertNotNull($start);
        $this->assertSame(Tz::today($this->organization)->toDateString(), $start->resumeFrom);
        $this->assertTrue($start->catchingUp);

        $this->connection->forceFill(['sent_folder' => null])->save();
        $this->assertNull(MailboxCursor::sentOf($this->connection));
    }

    public function test_admin_saves_sent_folder_and_pattern_and_restarts_the_sent_cursor(): void {
        $this->connection->forceFill(['sync_cursor' => ['folder' => 'INBOX', 'last_uid' => 40, MailboxCursor::SENT_SLOT => ['folder' => 'Sent', 'last_uid' => 9]]])->save();
        $payload = [
            'name' => 'Kanzlei',
            'host' => 'imap.example.com',
            'port' => 993,
            'encryption' => 'ssl',
            'username' => self::OWN,
            'folder' => 'INBOX',
            'sent_folder' => 'Gesendete Elemente',
            'filing_folder_pattern' => 'Ablage/' . EmailConnection::FILING_FOLDER_PERSON,
            'fetch_since' => $this->connection->fetch_since?->toDateString(),
            'active' => '1',
        ];

        $this->actingAs($this->worker)->put(route('admin.mail.connection.update', $this->connection), $payload)->assertSessionHasNoErrors();

        $fresh = $this->connection->refresh();
        $this->assertSame('Gesendete Elemente', $fresh->sent_folder);
        $this->assertSame('Ablage/{{name}}', $fresh->filing_folder_pattern);
        $this->assertSame(40, (int) data_get($fresh->sync_cursor, 'last_uid'), 'Der Eingang behält seinen Stand.');
        $this->assertNull(data_get($fresh->sync_cursor, MailboxCursor::SENT_SLOT));

        $this->actingAs($this->worker)->put(route('admin.mail.connection.update', $this->connection), ['filing_folder_pattern' => 'Ablage/*'] + $payload)
            ->assertSessionHasErrors('filing_folder_pattern');
        $this->actingAs($this->worker)->put(route('admin.mail.connection.update', $this->connection), ['sent_folder' => 'INBOX'] + $payload)
            ->assertSessionHasErrors('sent_folder');
    }
}
