<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailFilingTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\MailClient\Filing;

use App\Enums\MailClient\MailAccountStatus;
use App\Enums\User\Permission;
use App\Models\Communication\CommunicationNote;
use App\Models\Customer\Customer;
use App\Models\Diary\DiaryEntry;
use App\Models\Document\Document;
use App\Models\Integration\{ExternalReference, IntegrationInboxItem};
use App\Models\Mail\EmailConnection;
use App\Models\MailClient\{MailAccount, MailAttachment, MailFolder, MailMessage, MailMessageBody, MailMessageHandling};
use App\Models\Platform\{Organization, User};
use App\Models\Project\Project;
use App\Services\Communication\Mail\MailToCommunicationNote;
use App\Services\Mail\{MailIntakeService, ParsedMessage};
use App\Services\MailClient\Exceptions\MailProviderUnavailableException;
use App\Support\MorphMap;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\{BuildsPolicyActors, WithOrganization};
use Tests\Feature\MailClient\Reading\ScriptedReadingMailProvider;
use Tests\TestCase;

/**
 * Übernahme in die Fachakte (MVP-2044): nur mit Postfach- und Zielrecht, je
 * Mail und Ziel nur einmal (auch gegen den Mail-Eingang), ohne Bcc und
 * Teamdaten; die Notiz bleibt nach dem Ende des Kontos lesbar.
 */
final class MailFilingTest extends TestCase {
    use BuildsPolicyActors;
    use RefreshDatabase;
    use WithOrganization;

    private const string PDF = "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n";

    private const string MESSAGE_ID = '<angebot-7@example.test>';

    private ScriptedReadingMailProvider $provider;

    private User $anna;

    private Customer $customer;

    protected function setUp(): void {
        parent::setUp();
        Carbon::setTestNow('2026-12-18 10:00:00');
        Storage::fake('local');
        $this->setUpOrganization();
        $this->provider = ScriptedReadingMailProvider::register();
        $this->anna = $this->orgUser(['name' => 'Anna Akte']);
        $this->customer = Customer::factory()->create([
            'organization_id' => $this->organization->id,
            'name' => 'Beispiel Werkstatt GmbH',
            'email' => 'absender@example.test',
        ]);
    }

    /** @param  array<string, mixed>  $attributes */
    private function mail(?MailAccount $account = null, array $attributes = [], string $body = "Guten Tag,\nbitte um ein Angebot."): MailMessage {
        $account ??= MailAccount::factory()->personalOf($this->anna)->create();
        $message = MailMessage::factory()->create($attributes + [
            'mail_folder_id' => MailFolder::factory()->create(['mail_account_id' => $account->id])->id,
            'internet_message_id' => self::MESSAGE_ID,
            'subject' => 'Angebot Werkstatt',
            'from_address' => 'absender@example.test',
            'from_name' => 'Erika Beispiel',
            'received_at' => Carbon::parse('2026-12-17 08:30:00'),
        ]);
        MailMessageBody::factory()->create(['mail_message_id' => $message->id, 'body_text' => $body]);

        return $message;
    }

    /** @param  array<string, mixed>  $attributes */
    private function attachmentOf(MailMessage $message, array $attributes = [], string $content = self::PDF): MailAttachment {
        $attachment = MailAttachment::factory()->create($attributes + [
            'mail_message_id' => $message->id,
            'remote_id' => '2',
            'filename' => 'angebot.pdf',
            'mime' => 'application/pdf',
            'size_bytes' => strlen($content),
        ]);
        $this->provider->contents[(string) $attachment->remote_id] = $content;

        return $attachment;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return TestResponse<\Symfony\Component\HttpFoundation\Response>
     */
    private function file(User $user, MailMessage $message, array $input): TestResponse {
        return $this->actingAs($user)
            ->from(route('mailclient.messages.show', $message))
            ->post(route('mailclient.messages.filing.store', $message), $input);
    }

    /** @return array<string, mixed> */
    private function payloadOf(CommunicationNote $note): array {
        return (array) ExternalReference::query()->where('referenceable_type', $note->getMorphClass())->where('referenceable_id', $note->id)->sole()->payload;
    }

    private function notesAt(Model $target): int {
        return CommunicationNote::query()->withoutGlobalScopes()
            ->where('notable_type', $target->getMorphClass())
            ->where('notable_id', $target->getKey())
            ->count();
    }

    public function test_files_message_as_note_with_chosen_attachment_and_origin(): void {
        $message = $this->mail();
        $chosen = $this->attachmentOf($message);
        $this->attachmentOf($message, ['remote_id' => '3', 'filename' => 'agb.pdf']);

        $this->file($this->anna, $message, ['customer_id' => $this->customer->sqid, 'attachments' => [$chosen->sqid]])
            ->assertRedirect(route('mailclient.messages.show', $message))
            ->assertSessionHas('success');

        $note = CommunicationNote::query()->sole();
        $this->assertTrue(MorphMap::is($note->notable_type, Customer::class));
        $this->assertSame((int) $this->customer->id, (int) $note->notable_id);
        $this->assertSame('email', $note->type->value);
        $this->assertSame('inbound', $note->direction->value);
        $this->assertSame('Angebot Werkstatt', $note->subject);
        $this->assertStringContainsString('bitte um ein Angebot', (string) $note->body);
        $this->assertSame('2026-12-17 08:30:00', $note->occurred_at->utc()->format('Y-m-d H:i:s'));
        $this->assertSame(['angebot.pdf'], $note->attachments()->pluck('original_name')->all(), 'nur der gewählte Anhang');
        $this->assertSame(['2'], array_column($this->provider->attachmentCalls, 'remote_id'));

        $reference = ExternalReference::query()->where('referenceable_type', $note->getMorphClass())->where('referenceable_id', $note->id)->sole();
        $this->assertSame([MailIntakeService::PLUGIN_ID, MailIntakeService::EXTERNAL_TYPE, self::MESSAGE_ID], [$reference->plugin_id, $reference->external_type, $reference->external_id]);
        $payload = $this->payloadOf($note);
        $this->assertSame('mailclient', $payload['source'] ?? null);
        $this->assertSame(self::MESSAGE_ID, $payload['message_id'] ?? null);
        $this->assertArrayNotHasKey('mailbox', $payload, 'keine Antwortadresse eines Eingangspostfachs');
        $this->assertTrue($note->mailOrigin()?->isInbound(), 'Antwort aus der Akte bleibt möglich');

        $this->actingAs($this->anna)->get(route('mailclient.messages.show', $message))
            ->assertOk()
            ->assertSee('data-mail-filing-open', false)
            ->assertSee('data-mail-filing-panel', false)
            ->assertSee('Beispiel Werkstatt GmbH');
    }

    public function test_attachments_can_become_documents_at_the_target(): void {
        $message = $this->mail();
        $attachment = $this->attachmentOf($message);

        $this->file($this->anna, $message, ['customer_id' => $this->customer->sqid, 'attachments' => [$attachment->sqid], 'storage_target' => 'documents'])
            ->assertSessionHasNoErrors();

        $note = CommunicationNote::query()->sole();
        $this->assertSame(0, $note->attachments()->count());
        $document = Document::query()->where('documentable_type', $this->customer->getMorphClass())->where('documentable_id', $this->customer->id)->sole();
        $this->assertSame(1, ExternalReference::query()->where('referenceable_type', $document->getMorphClass())->where('referenceable_id', $document->id)->count());
    }

    public function test_needs_right_to_create_notes_and_to_see_the_target(): void {
        $reader = $this->actorIn($this->organization, [Permission::MailClientUse]);
        $own = $this->mail(MailAccount::factory()->personalOf($reader)->create());
        $this->actingAs($reader)->get(route('mailclient.messages.show', $own))->assertOk()->assertDontSee('data-mail-filing-open', false);
        $this->actingAs($reader)->get(route('mailclient.messages.filing.create', $own))->assertForbidden();
        $this->file($reader, $own, ['customer_id' => $this->customer->sqid])->assertForbidden();

        $message = $this->mail(null, ['internet_message_id' => '<auftrag@example.test>']);
        $foreignOrder = DiaryEntry::factory()->create(['organization_id' => $this->organization->id, 'user_id' => $this->orgUser()->id, 'customer_id' => $this->customer->id]);
        $this->file($this->anna, $message, ['order_id' => $foreignOrder->sqid])->assertForbidden();

        $this->file($this->anna, $message, ['customer_id' => $this->customer->sqid, 'confidential' => '1'])->assertForbidden();
        $this->assertSame(0, CommunicationNote::query()->count());

        $ownOrder = DiaryEntry::factory()->create(['organization_id' => $this->organization->id, 'user_id' => $this->anna->id, 'customer_id' => $this->customer->id]);
        $this->file($this->anna, $message, ['customer_id' => $this->customer->sqid, 'order_id' => $ownOrder->sqid])->assertSessionHasNoErrors();
        $this->assertSame(1, $this->notesAt($ownOrder), 'beim genauesten Ziel');
        $this->assertSame(0, $this->notesAt($this->customer));
    }

    public function test_without_mailbox_access_everything_is_not_found(): void {
        $message = $this->mail();
        $bob = $this->orgUser();

        $this->actingAs($bob)->get(route('mailclient.messages.filing.create', $message))->assertNotFound();
        $this->file($bob, $message, ['customer_id' => $this->customer->sqid])->assertNotFound();
        $this->assertSame(0, CommunicationNote::query()->count());
    }

    public function test_target_of_another_tenant_is_not_found(): void {
        $message = $this->mail();
        $other = Organization::factory()->create();
        $foreignCustomer = Customer::factory()->create(['organization_id' => $other->id]);
        $foreignProject = Project::factory()->create(['organization_id' => $other->id, 'customer_id' => $foreignCustomer->id]);

        $this->file($this->anna, $message, ['customer_id' => $foreignCustomer->sqid])->assertNotFound();
        $this->file($this->anna, $message, ['project_id' => $foreignProject->sqid])->assertNotFound();
        $this->assertSame(0, CommunicationNote::query()->withoutGlobalScopes()->count());
    }

    public function test_repeating_creates_no_duplicate(): void {
        $message = $this->mail();

        $this->file($this->anna, $message, ['customer_id' => $this->customer->sqid])->assertSessionHas('success');
        $this->file($this->anna, $message, ['customer_id' => $this->customer->sqid])->assertSessionHas('info');
        $this->assertSame(1, $this->notesAt($this->customer));

        // Dieselbe Mail aus einem zweiten Postfach ist dieselbe Mail.
        $copy = $this->mail(MailAccount::factory()->personalOf($this->anna)->create());
        $this->file($this->anna, $copy, ['customer_id' => $this->customer->sqid])->assertSessionHas('info');
        $this->assertSame(1, $this->notesAt($this->customer));

        $other = $this->mail(null, ['internet_message_id' => '<nachtrag@example.test>']);
        $this->file($this->anna, $other, ['customer_id' => $this->customer->sqid])->assertSessionHas('success');
        $this->assertSame(2, $this->notesAt($this->customer));
    }

    public function test_mail_booked_by_the_intake_is_recognized(): void {
        $note = $this->bookViaIntake();
        $message = $this->mail();

        $this->actingAs($this->anna)->get(route('mailclient.messages.filing.create', $message))
            ->assertOk()
            ->assertSee('data-mail-filing-existing', false)
            ->assertSee(route('communication-notes.show', $note), false);

        $this->file($this->anna, $message, ['customer_id' => $this->customer->sqid])->assertSessionHas('info');
        $this->assertSame(1, $this->notesAt($this->customer));
    }

    public function test_intake_booking_reuses_note_filed_from_the_mailbox(): void {
        $message = $this->mail();
        $this->file($this->anna, $message, ['customer_id' => $this->customer->sqid])->assertSessionHas('success');
        $filed = CommunicationNote::query()->sole();

        $this->assertSame($filed->id, $this->bookViaIntake()->id);
        $this->assertSame(1, $this->notesAt($this->customer));
    }

    public function test_note_stays_readable_after_the_account_is_gone_and_the_mailbox_stays_closed(): void {
        $message = $this->mail();
        $this->file($this->anna, $message, ['customer_id' => $this->customer->sqid])->assertSessionHas('success');
        $note = CommunicationNote::query()->sole();
        $clara = $this->actorIn($this->organization, [Permission::MailClientUse, Permission::CommunicationViewAny, Permission::CommunicationView]);

        $this->actingAs($clara)->get(route('communication-notes.show', $note))->assertOk()->assertSee('Angebot Werkstatt');
        $this->actingAs($clara)->get(route('mailclient.messages.show', $message))->assertNotFound();
        $this->actingAs($clara)->get(route('mailclient.messages.filing.create', $message))->assertNotFound();

        $account = MailAccount::query()->withoutGlobalScopes()->findOrFail($message->mail_account_id);
        $account->forceFill(['status' => MailAccountStatus::Disconnected])->save();
        $this->actingAs($clara)->get(route('communication-notes.show', $note))->assertOk();
        $this->actingAs($clara)->get(route('mailclient.messages.show', $message))->assertNotFound();

        MailAccount::query()->withoutGlobalScopes()->whereKey($account->id)->delete();
        $this->assertNull(MailMessage::query()->withoutGlobalScopes()->find($message->id));
        $this->actingAs($clara)->get(route('communication-notes.show', $note))->assertOk()->assertSee('Angebot Werkstatt');
    }

    public function test_bcc_and_team_data_stay_out_of_the_note(): void {
        $account = MailAccount::factory()->sharedBy($this->anna)->create();
        $zora = $this->orgUser(['name' => 'Zora Zuständig']);
        $message = $this->mail($account, [
            'cc_addresses' => [['address' => 'kopie@example.test', 'name' => null]],
            'bcc_addresses' => [['address' => 'verdeckt@example.test', 'name' => 'Verdeckte Person']],
        ]);
        MailMessageHandling::factory()->create([
            'mail_account_id' => $account->id,
            'stable_key' => $message->stable_key,
            'assigned_user_id' => $zora->id,
            'assigner_user_id' => $this->anna->id,
            'assigned_at' => now(),
        ]);

        $this->file($this->anna, $message, ['customer_id' => $this->customer->sqid])->assertSessionHas('success');

        $note = CommunicationNote::query()->sole();
        $payload = $this->payloadOf($note);
        $stored = json_encode([$note->subject, $note->body, $payload], JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('verdeckt', $stored);
        $this->assertStringNotContainsString('Verdeckte', $stored);
        $this->assertStringNotContainsString('Zora', $stored);
        $this->assertArrayNotHasKey('bcc', $payload);
        $this->assertSame(['kopie@example.test'], $payload['cc'] ?? null);
    }

    public function test_dialog_shows_suggestions_and_the_visibility_notice(): void {
        $project = Project::factory()->create(['organization_id' => $this->organization->id, 'customer_id' => $this->customer->id, 'name' => 'Hallendach', 'number' => 'PRJ-4711']);
        $message = $this->mail(null, ['subject' => 'Rückfrage zu PRJ-4711']);

        $html = (string) $this->actingAs($this->anna)->get(route('mailclient.messages.filing.create', $message))
            ->assertOk()
            ->assertSee('data-mail-filing-suggestions', false)
            ->assertSee('Beispiel Werkstatt GmbH')
            ->assertSee(__('mailclient_filing.reason.email'))
            ->assertSee(__('mailclient_filing.dialog.visibility_title'))
            ->assertSee(__('mailclient_filing.dialog.visibility_scope'))
            ->getContent();
        $this->assertMatchesRegularExpression('/<option value="' . preg_quote($this->customer->sqid, '/') . '"[^>]*\bselected\b/', $html);
        $this->assertMatchesRegularExpression('/<option value="' . preg_quote($project->sqid, '/') . '"[^>]*\bselected\b/', $html); }

    public function test_unsafe_attachment_is_refused_and_nothing_is_created(): void {
        $message = $this->mail();
        $safe = $this->attachmentOf($message);
        $unsafe = $this->attachmentOf($message, ['remote_id' => '4', 'filename' => 'werkzeug.exe', 'mime' => 'application/octet-stream'], "MZ\x90\x00 kein Dokument");

        $this->file($this->anna, $message, ['customer_id' => $this->customer->sqid, 'attachments' => [$safe->sqid, $unsafe->sqid]])
            ->assertSessionHasErrors('attachments');
        $this->assertSame(0, CommunicationNote::query()->count());
        $this->assertSame(0, ExternalReference::query()->where('plugin_id', MailIntakeService::PLUGIN_ID)->count());

        // Anhang einer anderen Nachricht lässt sich nicht unterschieben.
        $foreign = $this->attachmentOf($this->mail(null, ['internet_message_id' => '<fremd@example.test>']), ['remote_id' => '9']);
        $this->file($this->anna, $message, ['customer_id' => $this->customer->sqid, 'attachments' => [$foreign->sqid]])->assertNotFound();
    }

    public function test_message_without_loadable_text_is_refused(): void {
        $message = $this->mail();
        MailMessageBody::query()->withoutGlobalScopes()->where('mail_message_id', $message->id)->delete();
        $this->provider->body = new MailProviderUnavailableException('Anbieter nicht erreichbar.');

        $this->file($this->anna, $message, ['customer_id' => $this->customer->sqid])->assertSessionHasErrors('customer_id');
        $this->assertSame(0, CommunicationNote::query()->count());
    }

    /** Wie der Mail-Eingang: Eintrag aus dem Eingangspostfach, gebucht am Kunden. */
    private function bookViaIntake(): CommunicationNote {
        $connection = EmailConnection::query()->create([
            'organization_id' => $this->organization->id,
            'name' => 'Eingang',
            'host' => 'imap.example.test',
            'port' => 993,
            'encryption' => 'ssl',
            'username' => 'eingang@example.test',
            'password' => 'geheim',
            'folder' => 'INBOX',
            'active' => true,
        ]);
        app(MailIntakeService::class)->intake($this->organization, $connection, new ParsedMessage(
            messageId: self::MESSAGE_ID,
            uid: 1,
            fromEmail: 'absender@example.test',
            fromName: 'Erika Beispiel',
            subject: 'Angebot Werkstatt',
            body: 'Guten Tag, bitte um ein Angebot.',
            receivedAt: Carbon::parse('2026-12-17 08:30:00'),
            attachmentCount: 0,
        ));
        $item = IntegrationInboxItem::query()->where('plugin_id', MailIntakeService::PLUGIN_ID)->firstOrFail();

        return app(MailToCommunicationNote::class)->bookAsCommunicationNote($item, $this->customer, $this->anna, false);
    }
}
