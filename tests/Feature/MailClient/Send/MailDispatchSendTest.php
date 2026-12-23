<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailDispatchSendTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\MailClient\Send;

use App\Enums\MailClient\{MailDispatchStatus, MailDraftMode, MailFolderRole, MailSentCopyStatus};
use App\Jobs\MailClient\SendMailDispatchJob;
use App\Models\MailClient\{MailAccount, MailAccountMember, MailAttachment, MailDispatch, MailDraft, MailDraftAttachment, MailFolder, MailMessage, MailMessageHandling};
use App\Models\Platform\User;
use App\Services\MailClient\Compose\MailDraftService;
use App\Services\MailClient\Send\{MailDispatchService, MailDispatcher};
use App\Services\MailClient\Team\Dto\{MailHandlingSnapshot, MailSendCheck};
use App\Services\MailClient\Team\{MailMessageHandlings, MailSendGuard};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\{Carbon, Str};
use Illuminate\Support\Facades\{Queue, Storage};
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Abnahme MVP-2041, Senden: ein Dialog ergibt höchstens einen Auftrag und
 * eine Übergabe, die Prüfung unmittelbar davor sieht entzogene Rechte und
 * neue Team-Lagen, Antworten folgen den Empfängerregeln, und ein Worker,
 * der mitten in der Übergabe abbricht, sendet nie ein zweites Mal.
 */
final class MailDispatchSendTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private SendTestMailProvider $provider;

    private User $anna;

    private MailAccount $account;

    protected function setUp(): void {
        parent::setUp();
        Carbon::setTestNow('2026-12-18 09:00:00');
        $this->setUpOrganization();
        Storage::fake('local');
        $this->provider = SendTestMailProvider::register();
        $this->anna = $this->orgUser(['name' => 'Anna Absenderin']);
        $this->account = MailAccount::factory()->personalOf($this->anna)->create([
            'provider' => SendTestMailProvider::KEY,
            'email_address' => 'anna@example.test',
            'display_name' => 'Anna Absenderin',
        ]);
    }

    /** @param  array<string, mixed>  $attributes */
    private function draft(array $attributes = [], ?MailAccount $account = null, ?User $author = null): MailDraft {
        return MailDraft::factory()->create($attributes + [
            'mail_account_id' => ($account ?? $this->account)->id,
            'author_user_id' => ($author ?? $this->anna)->id,
        ]);
    }

    /** @param  array<string, mixed>  $extra */
    private function sendRequest(User $user, MailDraft $draft, string $key, array $extra = []): \Illuminate\Testing\TestResponse {
        return $this->actingAs($user)->postJson(route('mailclient.drafts.send', ['draft' => $draft->sqid]), $extra + [
            'version' => $draft->version,
            'idempotency_key' => $key,
        ]);
    }

    private function folder(MailAccount $account, MailFolderRole $role): MailFolder {
        return MailFolder::factory()->create(['mail_account_id' => $account->id, 'role' => $role, 'remote_id' => $role->value . '-' . $account->id]);
    }

    public function test_double_click_creates_one_dispatch_and_one_handover(): void {
        $draft = $this->draft();
        $key = (string) Str::uuid();

        $first = $this->sendRequest($this->anna, $draft, $key)->assertCreated();
        $second = $this->sendRequest($this->anna, $draft, $key)->assertOk();

        $this->assertSame($first->json('dispatch'), $second->json('dispatch'));
        $this->assertSame('accepted', $first->json('status'));
        $this->assertSame(__('mailclient_send.flash.accepted'), $first->json('message'));
        $this->assertStringNotContainsString('zugestellt', (string) $first->json('message'));
        $this->assertSame(1, MailDispatch::query()->withoutGlobalScopes()->count());
        $this->assertCount(1, $this->provider->sent);
        // Angenommen und unverändert: Der Entwurf ist erledigt.
        $this->assertNull(MailDraft::query()->withoutGlobalScopes()->find($draft->id));
    }

    public function test_a_second_dialog_on_the_same_draft_finds_the_waiting_dispatch(): void {
        Queue::fake();
        $draft = $this->draft();
        $service = app(MailDispatchService::class);

        $first = $service->send($this->anna, $draft, 1, (string) Str::uuid());
        $second = $service->send($this->anna, $draft, 1, (string) Str::uuid());

        $this->assertSame($first->id, $second->id);
        $this->assertFalse($second->wasRecentlyCreated);
        Queue::assertPushed(SendMailDispatchJob::class, 1);
    }

    public function test_parallel_workers_hand_over_once(): void {
        Queue::fake();
        $dispatch = app(MailDispatchService::class)->send($this->anna, $this->draft(), 1, (string) Str::uuid());
        $dispatcher = app(MailDispatcher::class);

        $dispatcher->process((int) $dispatch->id);
        $dispatcher->process((int) $dispatch->id);

        $this->assertCount(1, $this->provider->sent);
        $this->assertSame(MailDispatchStatus::Accepted, $dispatch->refresh()->status);
        // Gesendet-Kopie genau einmal, mit der gesendeten Mail.
        $this->assertCount(1, $this->provider->filed);
        $this->assertStringContainsString('Message-ID: ' . $dispatch->internet_message_id, $this->provider->filed[0]['mime']);
        $this->assertSame(MailSentCopyStatus::Filed, $dispatch->sent_copy_status);
        $this->assertNull($dispatch->sent_mime_path);
        $this->assertSame([], Storage::disk('local')->allFiles('mailclient/sent'));
    }

    public function test_message_id_is_assigned_before_the_first_attempt(): void {
        Queue::fake();
        $dispatch = app(MailDispatchService::class)->send($this->anna, $this->draft(), 1, (string) Str::uuid());

        $this->assertMatchesRegularExpression('/^<[0-9a-f-]{36}@example\.test>$/', (string) $dispatch->internet_message_id);
        $this->assertSame(MailDispatchStatus::Queued, $dispatch->status);

        app(MailDispatcher::class)->process((int) $dispatch->id);
        $this->assertSame(trim((string) $dispatch->internet_message_id, '<>'), $this->provider->sent[0]->messageId);
    }

    public function test_worker_restart_during_handover_leaves_it_unknown_and_never_sends_again(): void {
        Queue::fake();
        $draft = $this->draft();
        $dispatch = app(MailDispatchService::class)->send($this->anna, $draft, 1, (string) Str::uuid());
        // Der erste Worker hat übernommen und ist während der Übergabe gestorben.
        $dispatch->forceFill(['status' => MailDispatchStatus::Sending, 'attempts' => 1])->save();

        (new SendMailDispatchJob((int) $dispatch->id, (int) $dispatch->organization_id))->handle(app(MailDispatcher::class));

        $dispatch->refresh();
        $this->assertSame(MailDispatchStatus::Unknown, $dispatch->status);
        $this->assertSame('interrupted', $dispatch->error_code);
        $this->assertSame([], $this->provider->sent);
        // Der Entwurf bleibt, ein neuer Klick findet den Klärfall statt neu zu senden.
        $this->assertNotNull(MailDraft::query()->withoutGlobalScopes()->find($draft->id));
        $again = app(MailDispatchService::class)->send($this->anna, $draft, 1, (string) Str::uuid());
        $this->assertSame($dispatch->id, $again->id);
        $this->assertSame([], $this->provider->sent);
    }

    public function test_a_job_given_up_by_the_queue_is_not_sent_or_unknown(): void {
        Queue::fake();
        $service = app(MailDispatchService::class);
        $waiting = $service->send($this->anna, $this->draft(), 1, (string) Str::uuid());
        $handedOver = $service->send($this->anna, $this->draft(['subject' => 'Zweite']), 1, (string) Str::uuid());
        $handedOver->forceFill(['status' => MailDispatchStatus::Sending])->save();

        (new SendMailDispatchJob((int) $waiting->id, (int) $waiting->organization_id))->failed(new \RuntimeException('Zeitlimit'));
        (new SendMailDispatchJob((int) $handedOver->id, (int) $handedOver->organization_id))->failed(null);

        $this->assertSame(MailDispatchStatus::Rejected, $waiting->refresh()->status);
        $this->assertSame('not_sent', $waiting->error_code);
        $this->assertSame(MailDispatchStatus::Unknown, $handedOver->refresh()->status);
        $this->assertSame('interrupted', $handedOver->error_code);
    }

    public function test_version_conflict_is_reported_and_nothing_is_sent(): void {
        $draft = $this->draft(['version' => 3]);

        $this->sendRequest($this->anna, $draft, (string) Str::uuid(), ['version' => 2])
            ->assertStatus(409)
            ->assertJsonPath('version', 3);

        $this->assertSame(0, MailDispatch::query()->withoutGlobalScopes()->count());
        $this->assertSame([], $this->provider->sent);
    }

    public function test_rights_revoked_between_draft_and_handover(): void {
        $ben = $this->orgUser(['name' => 'Ben Bearbeiter']);
        $shared = MailAccount::factory()->sharedBy($this->anna)->create(['provider' => SendTestMailProvider::KEY, 'email_address' => 'team@example.test']);
        $member = MailAccountMember::query()->create(['mail_account_id' => $shared->id, 'user_id' => $ben->id, 'can_read' => true, 'can_edit' => true, 'can_send' => true]);
        Queue::fake();
        $dispatch = app(MailDispatchService::class)->send($ben, $this->draft([], $shared, $ben), 1, (string) Str::uuid());

        $member->forceFill(['can_send' => false])->save();
        app(MailDispatcher::class)->process((int) $dispatch->id);

        $this->assertSame(MailDispatchStatus::Rejected, $dispatch->refresh()->status);
        $this->assertSame('forbidden', $dispatch->error_code);
        $this->assertSame([], $this->provider->sent);

        // Schon beim Beauftragen: Ein Entwurf ohne Senderecht sendet nicht.
        $draft = $this->draft(['subject' => 'Später'], $shared, $ben);
        $this->sendRequest($ben, $draft, (string) Str::uuid())
            ->assertStatus(422)
            ->assertJsonPath('code', 'forbidden');
        $this->assertSame(1, MailDispatch::query()->withoutGlobalScopes()->count());
    }

    public function test_disconnected_account_refuses_before_handover(): void {
        Queue::fake();
        $dispatch = app(MailDispatchService::class)->send($this->anna, $this->draft(), 1, (string) Str::uuid());
        $this->account->forceFill(['status' => \App\Enums\MailClient\MailAccountStatus::Disconnected])->save();

        app(MailDispatcher::class)->process((int) $dispatch->id);

        $this->assertSame(MailDispatchStatus::Rejected, $dispatch->refresh()->status);
        $this->assertSame('account_disconnected', $dispatch->error_code);
        $this->assertSame([], $this->provider->sent);
    }

    public function test_conflict_without_confirmation_sends_nothing(): void {
        $ben = $this->orgUser(['name' => 'Ben Bearbeiter']);
        $shared = MailAccount::factory()->sharedBy($this->anna)->create(['provider' => SendTestMailProvider::KEY, 'email_address' => 'team@example.test']);
        MailAccountMember::query()->create(['mail_account_id' => $shared->id, 'user_id' => $ben->id, 'can_read' => true, 'can_edit' => true, 'can_send' => true]);
        $message = MailMessage::factory()->create(['mail_folder_id' => $this->folder($shared, MailFolderRole::Inbox)->id, 'from_address' => 'kunde@example.test', 'subject' => 'Reklamation Lieferung']);
        $opened = app(MailSendGuard::class)->snapshot($message);
        $draft = $this->draft([
            'mode' => MailDraftMode::Reply,
            'source_message_id' => $message->id,
            'to_addresses' => [['address' => 'kunde@example.test', 'name' => null]],
            'handling_snapshot' => $opened->toToken(),
        ], $shared, $ben);
        Carbon::setTestNow('2026-12-18 09:05:00');
        app(MailMessageHandlings::class)->recordReply($message, $this->anna);

        $refused = $this->sendRequest($ben, $draft, (string) Str::uuid())->assertStatus(422);

        $this->assertSame(__('mailclient_send.dialog.confirm_needed'), $refused->json('message'));
        $this->assertStringContainsString('name="' . MailSendCheck::ACK_FIELD . '"', (string) $refused->json('notice'));
        $this->assertStringContainsString('Anna Absenderin', (string) $refused->json('notice'));
        $this->assertStringNotContainsString('Reklamation', (string) $refused->json('notice'));
        $this->assertSame(0, MailDispatch::query()->withoutGlobalScopes()->count());
        $this->assertSame([], $this->provider->sent);

        // Ein falscher Haken zählt nicht; der Fingerabdruck des gesehenen Stands schon.
        $this->sendRequest($ben, $draft, (string) Str::uuid(), [MailSendCheck::ACK_FIELD => 'geraten'])->assertStatus(422);
        $fingerprint = app(MailSendGuard::class)->check($ben, $shared, $opened)->fingerprint();
        $this->sendRequest($ben, $draft, (string) Str::uuid(), [MailSendCheck::ACK_FIELD => $fingerprint])->assertCreated()->assertJsonPath('status', 'accepted');
        $this->assertCount(1, $this->provider->sent);
    }

    public function test_conflict_arising_after_the_order_stops_the_handover(): void {
        $ben = $this->orgUser(['name' => 'Ben Bearbeiter']);
        $shared = MailAccount::factory()->sharedBy($this->anna)->create(['provider' => SendTestMailProvider::KEY, 'email_address' => 'team@example.test']);
        MailAccountMember::query()->create(['mail_account_id' => $shared->id, 'user_id' => $ben->id, 'can_read' => true, 'can_edit' => true, 'can_send' => true]);
        $message = MailMessage::factory()->create(['mail_folder_id' => $this->folder($shared, MailFolderRole::Inbox)->id, 'from_address' => 'kunde@example.test']);
        $draft = $this->draft([
            'mode' => MailDraftMode::Reply,
            'source_message_id' => $message->id,
            'to_addresses' => [['address' => 'kunde@example.test', 'name' => null]],
            'handling_snapshot' => app(MailSendGuard::class)->snapshot($message)->toToken(),
        ], $shared, $ben);
        Queue::fake();
        $dispatch = app(MailDispatchService::class)->send($ben, $draft, 1, (string) Str::uuid());

        Carbon::setTestNow('2026-12-18 09:05:00');
        app(MailMessageHandlings::class)->recordReply($message, $this->anna);
        app(MailDispatcher::class)->process((int) $dispatch->id);

        $this->assertSame(MailDispatchStatus::Rejected, $dispatch->refresh()->status);
        $this->assertSame('send_conflict', $dispatch->error_code);
        $this->assertSame([], $this->provider->sent);
    }

    public function test_reply_rules_and_thread_headers(): void {
        $inbox = $this->folder($this->account, MailFolderRole::Inbox);
        $message = MailMessage::factory()->create([
            'mail_folder_id' => $inbox->id,
            'internet_message_id' => '<frage-1@example.test>',
            'from_address' => 'kunde@example.test',
            'bcc_addresses' => [['address' => 'geheim@example.test', 'name' => null]],
        ]);
        // Was die Person in den Entwurf schrieb: eigene Adresse in An und Cc, doppelte Bcc.
        $draft = $this->draft([
            'mode' => MailDraftMode::ReplyAll,
            'source_message_id' => $message->id,
            'to_addresses' => [['address' => 'antwort@example.test', 'name' => 'Kundenservice'], ['address' => 'ANNA@example.test', 'name' => null]],
            'cc_addresses' => [['address' => 'chef@example.test', 'name' => null], ['address' => 'anna@example.test', 'name' => null], ['address' => 'antwort@example.test', 'name' => null]],
            'bcc_addresses' => [['address' => 'chef@example.test', 'name' => null], ['address' => 'archiv@example.test', 'name' => null]],
            'in_reply_to' => '<frage-1@example.test>',
            'reference_ids' => ['<start@example.test>', 'frage-1@example.test'],
            'subject' => "AW:  Frage\tzum Termin",
            'body_text' => "  Montag passt.  \n",
            'quoted_text' => '> Passt Ihnen Montag?',
        ]);
        $appendix = app(MailDraftService::class)->appendix($draft);
        $this->assertStringEndsWith('> Passt Ihnen Montag?', $appendix);

        $this->sendRequest($this->anna, $draft, (string) Str::uuid())->assertCreated();

        $mail = $this->provider->sent[0];
        $this->assertSame('anna@example.test', $mail->from->address);
        $this->assertSame('Anna Absenderin', $mail->from->name);
        $this->assertSame(['antwort@example.test'], array_map(static fn ($a) => $a->address, $mail->to));
        $this->assertSame(['chef@example.test'], array_map(static fn ($a) => $a->address, $mail->cc));
        $this->assertSame(['archiv@example.test'], array_map(static fn ($a) => $a->address, $mail->bcc));
        $this->assertSame('frage-1@example.test', $mail->inReplyTo);
        $this->assertSame(['start@example.test', 'frage-1@example.test'], $mail->references);
        $this->assertSame('AW: Frage zum Termin', $mail->subject);
        // Text ohne Rand, dann Signatur und Zitat.
        $this->assertSame("Montag passt.\n\n" . $appendix, $mail->textBody);
        $this->assertSame((string) $message->remote_id, $mail->sourceRemoteId);
        // Die Antwort steht an der Ausgangsnachricht.
        $handling = MailMessageHandling::query()->withoutGlobalScopes()->where('stable_key', $message->stable_key)->sole();
        $this->assertSame((int) $this->anna->id, (int) $handling->last_reply_user_id);
    }

    public function test_forward_has_no_thread_headers_and_records_no_reply(): void {
        $message = MailMessage::factory()->create(['mail_folder_id' => $this->folder($this->account, MailFolderRole::Inbox)->id, 'internet_message_id' => '<frage-2@example.test>']);
        $original = MailAttachment::factory()->create(['mail_message_id' => $message->id, 'filename' => 'plan.pdf', 'mime' => 'application/pdf']);
        $draft = $this->draft([
            'mode' => MailDraftMode::Forward,
            'source_message_id' => $message->id,
            'to_addresses' => [['address' => 'anna@example.test', 'name' => null], ['address' => 'kollege@example.test', 'name' => null]],
            'in_reply_to' => 'frage-2@example.test',
        ]);
        MailDraftAttachment::factory()->create(['mail_draft_id' => $draft->id, 'storage_path' => null, 'source_attachment_id' => $original->id, 'filename' => 'plan.pdf']);

        $this->sendRequest($this->anna, $draft, (string) Str::uuid())->assertCreated();

        $mail = $this->provider->sent[0];
        $this->assertNull($mail->inReplyTo);
        $this->assertSame([], $mail->references);
        // Weiterleiten an sich selbst ist erlaubt.
        $this->assertSame(['anna@example.test', 'kollege@example.test'], array_map(static fn ($a) => $a->address, $mail->to));
        $this->assertCount(1, $mail->attachments);
        $this->assertSame('original', $mail->attachments[0]->content);
        $this->assertSame(1, $this->provider->attachmentFetches);
        $this->assertSame(0, MailMessageHandling::query()->withoutGlobalScopes()->whereNotNull('last_reply_at')->count());
    }

    public function test_uploads_come_from_the_private_disk_and_a_missing_file_is_refused(): void {
        $draft = $this->draft();
        Storage::disk('local')->put('mailclient/drafts/' . $this->organization->id . '/datei-1', 'Inhalt A');
        MailDraftAttachment::factory()->create(['mail_draft_id' => $draft->id, 'storage_path' => 'mailclient/drafts/' . $this->organization->id . '/datei-1', 'filename' => 'angebot.pdf']);

        $this->sendRequest($this->anna, $draft, (string) Str::uuid())->assertCreated();
        $this->assertSame('Inhalt A', $this->provider->sent[0]->attachments[0]->content);
        $this->assertSame('angebot.pdf', $this->provider->sent[0]->attachments[0]->filename);

        $missing = $this->draft(['subject' => 'Fehlt']);
        MailDraftAttachment::factory()->create(['mail_draft_id' => $missing->id, 'storage_path' => 'mailclient/drafts/' . $this->organization->id . '/weg']);
        $this->sendRequest($this->anna, $missing, (string) Str::uuid())
            ->assertStatus(422)
            ->assertJsonPath('code', 'attachment_missing')
            ->assertJsonPath('message', __('mailclient_send.error.attachment_missing'));
        $this->assertCount(1, $this->provider->sent);
    }

    public function test_draft_without_recipients_is_refused(): void {
        $draft = $this->draft(['to_addresses' => []]);

        $this->sendRequest($this->anna, $draft, (string) Str::uuid())
            ->assertStatus(422)
            ->assertJsonPath('code', 'no_recipients');
    }

    public function test_foreign_draft_is_not_found(): void {
        $other = $this->orgUser();

        $this->sendRequest($other, $this->draft(), (string) Str::uuid())->assertNotFound();
        $this->assertSame([], $this->provider->sent);
    }

    public function test_rejected_handover_keeps_the_draft_and_offers_a_new_key(): void {
        $draft = $this->draft();
        $this->provider->sendResults = [new \App\Services\MailClient\Dto\SendResult(\App\Enums\MailClient\MailSendOutcome::Rejected, errorCode: 'smtp_recipient:550')];

        $response = $this->sendRequest($this->anna, $draft, (string) Str::uuid())->assertCreated();

        $response->assertJsonPath('status', 'rejected');
        $this->assertSame(__('mailclient_send.flash.rejected', ['reason' => __('mailclient_sync.error.smtp_recipient')]), $response->json('message'));
        $this->assertIsString($response->json('next_key'));
        $this->assertNotNull(MailDraft::query()->withoutGlobalScopes()->find($draft->id));

        // Der geänderte Entwurf geht mit neuem Schlüssel; die Abweisung gilt danach als überholt.
        $this->sendRequest($this->anna, $draft, (string) $response->json('next_key'))->assertCreated()->assertJsonPath('status', 'accepted');
        $rejected = MailDispatch::query()->withoutGlobalScopes()->where('status', MailDispatchStatus::Rejected->value)->sole();
        $this->assertNotNull($rejected->resolved_at);
    }

    public function test_snapshot_from_opening_the_reply_is_kept_at_the_draft(): void {
        $message = MailMessage::factory()->create(['mail_folder_id' => $this->folder($this->account, MailFolderRole::Inbox)->id, 'from_address' => 'kunde@example.test']);

        $this->actingAs($this->anna)->post(route('mailclient.drafts.respond.store', ['message' => $message, 'mode' => 'reply']), [
            'body_text' => 'Danke.',
        ], [\App\Http\Controllers\MailClient\MailDraftController::AUTOSAVE_HEADER => '1', 'Accept' => 'application/json'])->assertCreated();

        $draft = MailDraft::query()->withoutGlobalScopes()->sole();
        $snapshot = MailHandlingSnapshot::fromToken($draft->handling_snapshot);
        $this->assertNotNull($snapshot);
        $this->assertSame((int) $message->id, $snapshot->messageId);
    }
}
