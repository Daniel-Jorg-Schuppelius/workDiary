<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailAccountDeletionTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\MailClient\Lifecycle;

use App\Enums\Communication\CommunicationNoteType;
use App\Enums\MailClient\{MailAccountStatus, MailDispatchStatus, MailSentCopyStatus};
use App\Models\Communication\CommunicationNote;
use App\Models\MailClient\{MailAccount, MailAccountMember, MailAttachment, MailDispatch, MailDraft, MailDraftAttachment, MailFolder, MailMessage, MailMessageBody, MailMessageHandling};
use App\Models\Platform\{Organization, User};
use App\Services\MailClient\Compose\MailDraftFiles;
use App\Services\MailClient\Send\SentMimeStore;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Storage};
use Tests\Concerns\WithOrganization;
use Tests\Support\MailClient\FakeMailProvider;
use Tests\TestCase;

/**
 * Abnahme MVP-2045, Löschen: Ein getrenntes Postfach geht samt
 * Zwischenspeicher, Entwürfen mit Dateien, Aufträgen, Bearbeitungen,
 * Mitgliedschaften und Journal. In die Fachakte übernommene Mails bleiben.
 * Nur Verwalter löschen, nur getrennte Konten und nie während eines Versands.
 */
final class MailAccountDeletionTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    /** Tabellen mit Kontobezug, die mit dem Konto leer werden; Texte, Anhänge und Entwurfsdateien hängen an Nachricht bzw. Entwurf. */
    private const array ACCOUNT_TABLES = [
        'mail_folders', 'mail_messages', 'mail_drafts', 'mail_dispatches', 'mail_message_handlings', 'mail_account_members', 'mail_account_events',
    ];

    protected function setUp(): void {
        parent::setUp();
        Carbon::setTestNow('2026-12-18 10:00:00');
        $this->setUpOrganization();
        FakeMailProvider::register();
        Storage::fake(MailDraftFiles::DISK);
    }

    private function disconnectedAccountOf(User $owner): MailAccount {
        return MailAccount::factory()->personalOf($owner)->status(MailAccountStatus::Disconnected)->create(['disconnected_at' => now()->subDay(), 'name' => 'Altes Postfach']);
    }

    public function test_deleting_removes_cache_drafts_and_files_but_keeps_filed_notes(): void {
        $anna = $this->orgUser();
        $account = $this->disconnectedAccountOf($anna);
        $inbox = MailFolder::factory()->create(['mail_account_id' => $account->id]);
        MailFolder::factory()->create(['mail_account_id' => $account->id, 'parent_id' => $inbox->id, 'path' => 'INBOX/Archiv', 'name' => 'Archiv']);
        $message = MailMessage::factory()->create(['mail_folder_id' => $inbox->id]);
        MailMessageBody::factory()->create(['mail_message_id' => $message->id]);
        MailAttachment::factory()->create(['mail_message_id' => $message->id]);
        $draft = MailDraft::factory()->create(['mail_account_id' => $account->id, 'source_message_id' => $message->id]);
        $file = MailDraftAttachment::factory()->create(['mail_draft_id' => $draft->id]);
        Storage::disk(MailDraftFiles::DISK)->put((string) $file->storage_path, 'pdf');
        MailDispatch::factory()->create(['mail_account_id' => $account->id, 'mail_draft_id' => $draft->id, 'status' => MailDispatchStatus::Cancelled]);
        // Gesicherte gesendete Mail eines Auftrags, dessen Ablage noch offen ist: Datei, die die Kaskade nicht sieht.
        $sentMime = app(SentMimeStore::class)->put((int) $this->organization->id, 'MIME');
        MailDispatch::factory()->create(['mail_account_id' => $account->id, 'status' => MailDispatchStatus::Accepted, 'sent_copy_status' => MailSentCopyStatus::Failed, 'sent_mime_path' => $sentMime]);
        MailMessageHandling::factory()->create(['mail_account_id' => $account->id, 'stable_key' => $message->stable_key]);
        $note = CommunicationNote::factory()->create(['organization_id' => $this->organization->id, 'type' => CommunicationNoteType::Email->value, 'subject' => 'Übernommene Mail']);
        $other = MailAccount::factory()->personalOf($this->orgUser())->create();
        $otherMessage = MailMessage::factory()->create(['mail_folder_id' => MailFolder::factory()->create(['mail_account_id' => $other->id])->id]);

        $this->actingAs($anna)->delete(route('mailclient.accounts.destroy', $account))
            ->assertRedirect(route('mailclient.accounts.index'))
            ->assertSessionHas('success', __('mailclient_accounts.flash.deleted', ['name' => 'Altes Postfach']));

        $this->assertNull(MailAccount::query()->withoutGlobalScopes()->find($account->id));
        foreach (self::ACCOUNT_TABLES as $table) {
            $this->assertSame(0, DB::table($table)->where('mail_account_id', $account->id)->count(), $table);
        }
        $this->assertSame(0, MailMessageBody::query()->withoutGlobalScopes()->count());
        $this->assertSame(0, MailAttachment::query()->withoutGlobalScopes()->count());
        $this->assertSame(0, MailDraft::query()->withoutGlobalScopes()->count());
        $this->assertSame(0, MailDraftAttachment::query()->withoutGlobalScopes()->count());
        $this->assertSame(0, MailDispatch::query()->withoutGlobalScopes()->count());
        $this->assertSame(0, MailMessageHandling::query()->withoutGlobalScopes()->count());
        Storage::disk(MailDraftFiles::DISK)->assertMissing((string) $file->storage_path);
        Storage::disk(SentMimeStore::DISK)->assertMissing($sentMime);

        $this->assertNotNull($note->fresh());
        $this->assertNotNull($otherMessage->fresh());
        $this->assertDatabaseHas('audit_logs', ['auditable_id' => $account->id, 'event' => 'deleted']);
    }

    public function test_only_disconnected_mailboxes_without_a_running_send_are_deleted(): void {
        $anna = $this->orgUser();
        $active = MailAccount::factory()->personalOf($anna)->status(MailAccountStatus::Active)->create();
        $sending = $this->disconnectedAccountOf($anna);
        MailDispatch::factory()->create(['mail_account_id' => $sending->id, 'status' => MailDispatchStatus::Sending]);

        $this->actingAs($anna)->from(route('mailclient.accounts.index'))->delete(route('mailclient.accounts.destroy', $active))
            ->assertSessionHasErrors(['account' => __('mailclient_accounts.error.delete_connected')]);
        $this->actingAs($anna)->from(route('mailclient.accounts.index'))->delete(route('mailclient.accounts.destroy', $sending))
            ->assertSessionHasErrors(['account' => __('mailclient_accounts.error.delete_sending')]);

        $this->assertNotNull($active->fresh());
        $this->assertNotNull($sending->fresh());
        $this->assertSame(1, MailDispatch::query()->withoutGlobalScopes()->count());

        // Die Liste bietet Löschen nur am getrennten Konto an.
        $this->actingAs($anna)->get(route('mailclient.accounts.index'))->assertOk()
            ->assertSee(route('mailclient.accounts.destroy', $sending), false)
            ->assertDontSee('action="' . route('mailclient.accounts.destroy', $active) . '"', false);
    }

    public function test_non_managers_get_403_and_non_members_404(): void {
        $anna = $this->orgUser();
        $ben = $this->orgUser();
        $admin = $this->orgAdmin();
        $shared = MailAccount::factory()->sharedBy($anna)->status(MailAccountStatus::Disconnected)->create(['disconnected_at' => now()]);
        MailAccountMember::create(['mail_account_id' => $shared->id, 'user_id' => $ben->id, 'can_read' => true, 'can_edit' => true, 'can_send' => true]);
        $stranger = User::factory()->admin()->create(['organization_id' => Organization::factory()->create()->id]);

        $this->actingAs($ben)->delete(route('mailclient.accounts.destroy', $shared))->assertForbidden();
        $this->actingAs($admin)->delete(route('mailclient.accounts.destroy', $shared))->assertNotFound();
        $this->actingAs($stranger)->delete(route('mailclient.accounts.destroy', $shared))->assertNotFound();
        $this->assertNotNull($shared->fresh());
    }
}
