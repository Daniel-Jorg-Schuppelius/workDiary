<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailDraftAttachmentTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\MailClient\Compose;

use App\Http\Controllers\MailClient\MailDraftController;
use App\Models\MailClient\{MailAccount, MailAccountMember, MailDraft, MailDraftAttachment};
use App\Models\Platform\User;
use App\Services\MailClient\Compose\{MailDraftFiles, MailDraftService};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Anhänge an Entwürfen (MVP-2040): privat abgelegt, nur für die verfassende
 * Person abrufbar, Grenzen je Datei und je Entwurf ohne Verlust schon
 * hochgeladener Dateien; Löschen des Entwurfs räumt die Dateien ab.
 */
final class MailDraftAttachmentTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private const array AUTOSAVE = [MailDraftController::AUTOSAVE_HEADER => '1', 'Accept' => 'application/json'];

    protected function setUp(): void {
        parent::setUp();
        Carbon::setTestNow('2026-12-18 09:00:00');
        $this->setUpOrganization();
        Storage::fake(MailDraftFiles::DISK);
    }

    private function draftOf(User $author): MailDraft {
        $account = MailAccount::factory()->personalOf($author)->create();

        return MailDraft::factory()->create(['mail_account_id' => $account->id, 'author_user_id' => $author->id]);
    }

    public function test_upload_is_stored_privately_and_listed(): void {
        $anna = $this->orgUser();
        $draft = $this->draftOf($anna);

        $response = $this->actingAs($anna)->put(route('mailclient.drafts.update', $draft), [
            'version' => 1,
            'attachments' => [UploadedFile::fake()->create('Angebot 2026.pdf', 120, 'application/pdf')],
        ], self::AUTOSAVE)->assertOk();

        $attachment = MailDraftAttachment::query()->sole();
        $this->assertSame('Angebot 2026.pdf', $attachment->filename);
        $this->assertSame(120 * 1024, $attachment->size_bytes);
        $this->assertStringStartsWith('mailclient/drafts/' . $draft->organization_id . '/', (string) $attachment->storage_path);
        $this->assertStringNotContainsString('Angebot', (string) $attachment->storage_path);
        Storage::disk(MailDraftFiles::DISK)->assertExists((string) $attachment->storage_path);
        $response->assertJsonPath('attachments.0.name', 'Angebot 2026.pdf')
            ->assertJsonPath('attachments.0.from_source', false)
            ->assertJsonPath('attachments.0.download_url', route('mailclient.drafts.attachments.download', ['draft' => $draft, 'attachment' => $attachment]))
            ->assertJsonMissingPath('attachments.0.storage_path');

        $download = $this->actingAs($anna)->get(route('mailclient.drafts.attachments.download', ['draft' => $draft, 'attachment' => $attachment]))->assertOk();
        $this->assertSame('application/octet-stream', $download->headers->get('Content-Type'));
        $this->assertSame('nosniff', $download->headers->get('X-Content-Type-Options'));
        $this->assertStringStartsWith('attachment;', (string) $download->headers->get('Content-Disposition'));

        $this->actingAs($anna)->get(route('mailclient.drafts.edit', ['draft' => $draft, 'dialog' => 1]))->assertOk()->assertSee('Angebot 2026.pdf');
    }

    public function test_too_large_attachment_keeps_the_draft_and_earlier_uploads(): void {
        $anna = $this->orgUser();
        $draft = $this->draftOf($anna);
        $this->actingAs($anna)->put(route('mailclient.drafts.update', $draft), [
            'version' => 1,
            'attachments' => [UploadedFile::fake()->create('erste.pdf', 10)],
        ], self::AUTOSAVE)->assertOk();
        $first = MailDraftAttachment::query()->sole();

        $tooLarge = intdiv(MailDraftService::maxAttachmentBytes(), 1024) + 1;
        $this->actingAs($anna)->put(route('mailclient.drafts.update', $draft), [
            'version' => 2,
            'subject' => 'Darf nicht verloren gehen',
            'attachments' => [UploadedFile::fake()->create('riesig.pdf', $tooLarge)],
        ], self::AUTOSAVE)->assertStatus(422)->assertJsonValidationErrors(['attachments.0']);

        $draft->refresh();
        $this->assertSame(2, $draft->version);
        $this->assertSame('Rückfrage', $draft->subject);
        $this->assertSame([(int) $first->id], MailDraftAttachment::query()->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all());
        Storage::disk(MailDraftFiles::DISK)->assertExists((string) $first->storage_path);
        $this->assertCount(1, Storage::disk(MailDraftFiles::DISK)->allFiles('mailclient/drafts'));
    }

    public function test_total_size_per_draft_is_limited_and_nothing_is_left_behind(): void {
        $anna = $this->orgUser();
        $draft = $this->draftOf($anna);
        $perFile = intdiv(MailDraftService::maxAttachmentBytes(), 1024);
        $count = intdiv(MailDraftService::MAX_TOTAL_BYTES, $perFile * 1024) + 1;
        $this->assertLessThanOrEqual(MailDraftService::MAX_ATTACHMENTS, $count);

        $this->actingAs($anna)->put(route('mailclient.drafts.update', $draft), [
            'version' => 1,
            'attachments' => array_map(static fn (int $i): UploadedFile => UploadedFile::fake()->create("teil{$i}.pdf", $perFile), range(1, $count)),
        ], self::AUTOSAVE)->assertStatus(422)->assertJsonValidationErrors(['attachments']);

        $this->assertSame(1, $draft->refresh()->version);
        $this->assertSame(0, MailDraftAttachment::query()->count());
        $this->assertSame([], Storage::disk(MailDraftFiles::DISK)->allFiles('mailclient/drafts'));
    }

    public function test_conflict_discards_new_uploads(): void {
        $anna = $this->orgUser();
        $draft = $this->draftOf($anna);
        $draft->forceFill(['version' => 3])->save();

        $this->actingAs($anna)->put(route('mailclient.drafts.update', $draft), [
            'version' => 2,
            'attachments' => [UploadedFile::fake()->create('spaet.pdf', 5)],
        ], self::AUTOSAVE)->assertStatus(409);

        $this->assertSame(0, MailDraftAttachment::query()->count());
        $this->assertSame([], Storage::disk(MailDraftFiles::DISK)->allFiles('mailclient/drafts'));
    }

    public function test_remove_attachment_and_delete_draft_remove_the_files(): void {
        $anna = $this->orgUser();
        $draft = $this->draftOf($anna);
        $this->actingAs($anna)->put(route('mailclient.drafts.update', $draft), [
            'version' => 1,
            'attachments' => [UploadedFile::fake()->create('a.pdf', 5), UploadedFile::fake()->create('b.pdf', 5)],
        ], self::AUTOSAVE)->assertOk();
        [$a, $b] = MailDraftAttachment::query()->orderBy('id')->get()->all();

        $this->actingAs($anna)->deleteJson(route('mailclient.drafts.attachments.destroy', ['draft' => $draft, 'attachment' => $a]))
            ->assertOk()->assertJson(['removed' => true]);
        $this->assertModelMissing($a);
        Storage::disk(MailDraftFiles::DISK)->assertMissing((string) $a->storage_path);
        // Entfernen ist kein neuer Textstand.
        $this->assertSame(2, $draft->refresh()->version);

        $this->actingAs($anna)->delete(route('mailclient.drafts.destroy', $draft))->assertRedirect();
        $this->assertModelMissing($b);
        $this->assertSame([], Storage::disk(MailDraftFiles::DISK)->allFiles('mailclient/drafts'));
    }

    public function test_attachments_of_other_drafts_stay_hidden(): void {
        $anna = $this->orgUser();
        $ben = $this->orgUser();
        $draft = $this->draftOf($anna);
        $own = $this->draftOf($ben);
        $this->actingAs($anna)->put(route('mailclient.drafts.update', $draft), [
            'version' => 1,
            'attachments' => [UploadedFile::fake()->create('intern.pdf', 5)],
        ], self::AUTOSAVE)->assertOk();
        $attachment = MailDraftAttachment::query()->sole();

        $this->actingAs($ben)->get(route('mailclient.drafts.attachments.download', ['draft' => $draft, 'attachment' => $attachment]))->assertNotFound();
        $this->actingAs($ben)->deleteJson(route('mailclient.drafts.attachments.destroy', ['draft' => $draft, 'attachment' => $attachment]))->assertNotFound();
        // Eigener Entwurf, fremder Anhang: passt nicht zusammen.
        $this->actingAs($ben)->get(route('mailclient.drafts.attachments.download', ['draft' => $own, 'attachment' => $attachment]))->assertNotFound();
        $this->assertModelExists($attachment);

        // Im gemeinsamen Postfach gilt dasselbe.
        $shared = MailAccount::factory()->sharedBy($anna)->create();
        MailAccountMember::factory()->create(['mail_account_id' => $shared->id, 'user_id' => $ben->id, 'can_edit' => true]);
        $sharedDraft = MailDraft::factory()->create(['mail_account_id' => $shared->id, 'author_user_id' => $anna->id]);
        $this->actingAs($ben)->get(route('mailclient.drafts.edit', $sharedDraft))->assertNotFound();
    }
}
