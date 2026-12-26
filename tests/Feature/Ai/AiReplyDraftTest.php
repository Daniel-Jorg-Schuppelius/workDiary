<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : AiReplyDraftTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Ai;

use App\Enums\Customer\CustomerQueryStatus;
use App\Enums\Diary\DocumentRequestStatus;
use App\Enums\ServiceTicket\TicketMessageKind;
use App\Enums\User\Permission;
use App\Models\Ai\{AiCapabilitySetting, AiProviderConnection};
use App\Models\Communication\CommunicationNote;
use App\Models\Customer\{Customer, CustomerDeadline, CustomerQuery};
use App\Models\Diary\{DiaryEntry, OrderDocumentRequest};
use App\Models\MailClient\{MailAccount, MailFolder, MailMessage, MailMessageBody};
use App\Models\Platform\{LicenseFlagOverride, User};
use App\Models\ServiceTicket\{ServiceTicket, ServiceTicketMessage};
use App\Services\Ai\AiConnectionPrivacy;
use App\Services\Ai\Dto\FormulateRequest;
use App\Services\Ai\Suggestions\ReplyDraftService;
use App\Services\Ai\Support\CustomerNameMasker;
use App\Settings\{SettingScope, SettingsRegistry};
use App\Support\MorphMap;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WithOrganization;
use Tests\Support\{FakeAiProvider, FakeAiProviderFactory};
use Tests\TestCase;

/**
 * Antwortentwurf mit Vorgangsstand (Feature 216, MVP-2064): Kontext nur aus
 * dem, was die Person sehen darf, Anrede lokal, Weg über die KI-Weiche.
 * Alle Namen und Adressen sind erfunden.
 */
class AiReplyDraftTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private const string DRAFT = "[ANREDE],\n\nvielen Dank für Ihre Nachricht. Es fehlen noch Unterlagen.";

    private FakeAiProvider $fake;

    private User $admin;

    private Customer $customer;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization(['locale' => 'de']);
        $this->fake = FakeAiProviderFactory::install();
        $this->fake->textResponse = self::DRAFT;
        $this->admin = $this->orgAdmin();
        $this->admin->givePermissionTo([Permission::AiUse->value, Permission::ProtocolCustomerQueryManage->value]);
        $this->customer = Customer::create([
            'organization_id' => $this->organization->id,
            'name' => 'Beispielbau Nordlicht GmbH',
            'currency' => 'EUR',
            'email' => 'kontakt@nordlicht.example.test',
            'contact_salutation' => 'ms',
            'contact_first_name' => 'Frieda',
            'contact_last_name' => 'Sommer',
            'created_by' => $this->admin->id,
        ]);
    }

    private function enable(AiProviderConnection $connection): void {
        AiCapabilitySetting::factory()->create([
            'organization_id' => $this->organization->id,
            'capability' => ReplyDraftService::CAPABILITY,
            'enabled' => true,
            'allowed_connection_ids' => [(int) $connection->id],
            'default_connection_id' => (int) $connection->id,
        ]);
    }

    private function order(?User $owner = null): DiaryEntry {
        $order = DiaryEntry::factory()->create([
            'organization_id' => $this->organization->id,
            'customer_id' => $this->customer->id,
            'user_id' => ($owner ?? $this->admin)->id,
            'title' => 'Jahresabschluss 2026',
        ]);
        OrderDocumentRequest::factory()->create(['diary_entry_id' => $order->id, 'title' => 'Kontoauszüge Dezember']);
        OrderDocumentRequest::factory()->create(['diary_entry_id' => $order->id, 'title' => 'Belege Kasse', 'status' => DocumentRequestStatus::Received, 'received_at' => now()]);

        return $order;
    }

    private function sentText(): string {
        $request = $this->fake->calls[0]['request'] ?? null;
        $this->assertInstanceOf(FormulateRequest::class, $request);

        return $request->text;
    }

    public function test_note_draft_uses_order_state_visible_notes_and_local_salutation(): void {
        $this->enable(AiProviderConnection::factory()->create(['organization_id' => $this->organization->id]));
        $order = $this->order();
        CustomerDeadline::factory()->create(['organization_id' => $this->organization->id, 'customer_id' => $this->customer->id]);
        $note = fn (array $attributes): CommunicationNote => CommunicationNote::factory()->create($attributes + [
            'organization_id' => $this->organization->id,
            'notable_type' => MorphMap::alias(DiaryEntry::class),
            'notable_id' => $order->id,
            'created_by_user_id' => $this->admin->id,
        ]);
        $note(['body' => 'Telefonat: Unterlagen kommen nächste Woche.', 'occurred_at' => now()->subDays(3)]);
        $note(['body' => 'Vertraulich: Zahlungsschwierigkeiten.', 'confidential' => true, 'occurred_at' => now()->subDays(2)]);
        $inbound = $note(['subject' => 'Stand Abschluss', 'body' => 'Wie weit sind Sie? Gruß, Beispielbau Nordlicht GmbH', 'occurred_at' => now()->subHour()]);

        $response = $this->actingAs($this->admin)->postJson(route('ai.assist.reply-draft.note', $inbound))->assertOk();

        $this->assertStringStartsWith("Sehr geehrte Frau Sommer,\n\nvielen Dank", (string) $response->json('text'));
        $this->assertStringContainsString('<p>', (string) $response->json('html'));
        $text = $this->sentText();
        $this->assertStringContainsString('Wie weit sind Sie?', $text);
        $this->assertStringContainsString('Fehlende Unterlagen: Kontoauszüge Dezember', $text);
        $this->assertStringNotContainsString('Belege Kasse', $text, 'Erhaltene Unterlagen fehlen nicht.');
        $this->assertStringContainsString('Unterlagen kommen nächste Woche', $text);
        $this->assertStringContainsString('Fristen des Kunden:', $text);
        $this->assertStringNotContainsString('Zahlungsschwierigkeiten', $text, 'Vertrauliche Notizen gehen nie an die KI.');
        $this->assertStringNotContainsString('Nordlicht', $text);
        $this->assertStringContainsString(CustomerNameMasker::PLACEHOLDER, $text);
        $this->assertStringNotContainsString('Sommer', $text, 'Die Anrede setzt workDiary erst nach dem Aufruf.');
    }

    public function test_a_confidential_note_is_never_drafted_from(): void {
        $this->enable(AiProviderConnection::factory()->create(['organization_id' => $this->organization->id]));
        $note = CommunicationNote::factory()->create([
            'organization_id' => $this->organization->id,
            'notable_type' => MorphMap::alias(DiaryEntry::class),
            'notable_id' => $this->order()->id,
            'created_by_user_id' => $this->admin->id,
            'body' => 'Vertraulich: Zahlungsschwierigkeiten.',
            'confidential' => true,
        ]);

        $this->actingAs($this->admin)->postJson(route('ai.assist.reply-draft.note', $note))
            ->assertStatus(422)
            ->assertJsonPath('message', __('ai.error.communication_note_confidential'));
        $this->assertSame([], $this->fake->calls);
    }

    public function test_draft_for_a_customer_without_matching_connection_aborts_instead_of_falling_back(): void {
        app(SettingsRegistry::class)->set(AiConnectionPrivacy::SETTING_REQUIRE_APPROVAL, false, SettingScope::Organization, $this->organization);
        $this->enable(AiProviderConnection::factory()->unapproved()->create(['organization_id' => $this->organization->id]));
        $ticket = ServiceTicket::factory()->create(['organization_id' => $this->organization->id, 'customer_id' => $this->customer->id, 'description' => 'Die Heizung ist kalt.']);

        $response = $this->actingAs($this->admin)->postJson(route('ai.assist.reply-draft.ticket', $ticket))->assertStatus(422);

        $this->assertStringContainsString('geht an keinen Anbieter', (string) $response->json('message'));
        $this->assertSame([], $this->fake->calls, 'Kein Aufruf an eine Verbindung ohne Freigabe.');
    }

    public function test_ticket_draft_names_missing_documents_only_for_people_who_may_see_the_order(): void {
        $this->enable(AiProviderConnection::factory()->create(['organization_id' => $this->organization->id]));
        $order = $this->order();
        $ticket = ServiceTicket::factory()->create([
            'organization_id' => $this->organization->id,
            'customer_id' => $this->customer->id,
            'diary_entry_id' => $order->id,
            'description' => 'Ursprüngliche Meldung',
        ]);
        ServiceTicketMessage::query()->create(['organization_id' => $this->organization->id, 'service_ticket_id' => $ticket->id, 'kind' => TicketMessageKind::PublicReply->value, 'body' => 'Wann ist die Anlage fertig?', 'channel' => 'email']);
        ServiceTicketMessage::query()->create(['organization_id' => $this->organization->id, 'service_ticket_id' => $ticket->id, 'kind' => TicketMessageKind::PublicReply->value, 'author_type' => MorphMap::alias(User::class), 'author_id' => $this->admin->id, 'body' => 'Wir melden uns.', 'channel' => 'manual']);

        $agent = $this->orgUser();
        $agent->givePermissionTo([Permission::AiUse->value, Permission::ServiceTicketView->value, Permission::ServiceTicketUpdate->value]);
        $this->actingAs($agent)->postJson(route('ai.assist.reply-draft.ticket', $ticket))->assertOk();
        $restricted = $this->sentText();
        $this->assertStringContainsString('Wann ist die Anlage fertig?', $restricted);
        $this->assertStringNotContainsString('Wir melden uns', $restricted, 'Beantwortet wird die letzte Nachricht des Kunden.');
        $this->assertStringContainsString('Status des Tickets:', $restricted);
        $this->assertStringNotContainsString('Kontoauszüge', $restricted);
        $this->assertStringNotContainsString('Jahresabschluss', $restricted);

        $this->fake->calls = [];
        $this->actingAs($this->admin)->postJson(route('ai.assist.reply-draft.ticket', $ticket))->assertOk();
        $this->assertStringContainsString('Fehlende Unterlagen: Kontoauszüge Dezember', $this->sentText());
    }

    public function test_portal_query_draft_needs_the_query_right(): void {
        $this->enable(AiProviderConnection::factory()->create(['organization_id' => $this->organization->id]));
        $query = CustomerQuery::create([
            'organization_id' => $this->organization->id,
            'subject_type' => MorphMap::alias(DiaryEntry::class),
            'subject_id' => $this->order()->id,
            'customer_id' => $this->customer->id,
            'asker_name' => 'Frieda Sommer',
            'question' => 'Brauchen Sie noch etwas von uns?',
            'status' => CustomerQueryStatus::Open->value,
        ]);

        $outsider = $this->orgUser();
        $outsider->givePermissionTo(Permission::AiUse->value);
        $this->actingAs($outsider)->postJson(route('ai.assist.reply-draft.query', $query))->assertForbidden();
        $this->assertSame([], $this->fake->calls);

        $this->actingAs($this->admin)->get(route('customer-queries.index'))->assertOk()->assertSee(__('ai.reply_draft.action'));
        $this->actingAs($this->admin)->postJson(route('ai.assist.reply-draft.query', $query))->assertOk();
        $text = $this->sentText();
        $this->assertStringContainsString('Brauchen Sie noch etwas von uns?', $text);
        $this->assertStringContainsString('Status der Rückfrage:', $text);
        $this->assertStringContainsString('Fehlende Unterlagen: Kontoauszüge Dezember', $text);
    }

    public function test_mail_draft_finds_the_customer_by_sender_and_needs_the_mailbox(): void {
        $this->enable(AiProviderConnection::factory()->create(['organization_id' => $this->organization->id]));
        $anna = $this->orgUser();
        $anna->givePermissionTo([Permission::AiUse->value, Permission::MailClientUse->value]);
        $account = MailAccount::factory()->personalOf($anna)->create(['email_address' => 'anna@example.test']);
        $folder = MailFolder::factory()->create(['mail_account_id' => $account->id]);
        $message = MailMessage::factory()->create([
            'mail_folder_id' => $folder->id,
            'subject' => 'Rückfrage',
            'from_address' => 'Kontakt@Nordlicht.example.test',
        ]);
        MailMessageBody::factory()->create(['mail_message_id' => $message->id, 'body_text' => 'Haben Sie unsere Unterlagen erhalten?']);

        $other = $this->orgUser();
        $other->givePermissionTo([Permission::AiUse->value, Permission::MailClientUse->value]);
        $this->actingAs($other)->postJson(route('ai.assist.reply-draft.mail', $message))->assertForbidden();

        $response = $this->actingAs($anna)->postJson(route('ai.assist.reply-draft.mail', $message))->assertOk();
        $this->assertStringStartsWith('Sehr geehrte Frau Sommer,', (string) $response->json('text'));
        $this->assertStringContainsString('Haben Sie unsere Unterlagen erhalten?', $this->sentText());

        // Schreibt ein Ansprechpartner der Liste, gilt seine Anrede statt der des Hauptkontakts (Feature 217).
        $this->customer->forceFill(['contact_persons' => [
            ['salutation' => 'mr', 'first_name' => 'Jonas', 'last_name' => 'Weidenfeld', 'email' => 'buchhaltung@nordlicht.example.test'],
        ]])->save();
        $fromAccounting = MailMessage::factory()->create([
            'mail_folder_id' => $folder->id,
            'subject' => 'Belege',
            'from_address' => 'Buchhaltung@Nordlicht.example.test',
        ]);
        MailMessageBody::factory()->create(['mail_message_id' => $fromAccounting->id, 'body_text' => 'Fehlt noch etwas?']);
        $byContact = $this->actingAs($anna)->postJson(route('ai.assist.reply-draft.mail', $fromAccounting))->assertOk();
        $this->assertStringStartsWith('Sehr geehrter Herr Weidenfeld,', (string) $byContact->json('text'));

        // Die Route liegt unter `ai.assist.*`: Das Modul-Gate des Mailclients greift dort nicht von selbst.
        LicenseFlagOverride::query()->create(['organization_id' => $this->organization->id, 'flag' => 'module.mailclient', 'disabled_at' => now()]);
        $this->actingAs($anna)->postJson(route('ai.assist.reply-draft.mail', $message))->assertNotFound();
    }
}
