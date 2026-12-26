<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailDispatchOutcomeTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\MailClient\Send;

use App\Enums\MailClient\{MailDispatchResolution, MailDispatchStatus, MailFolderRole, MailSendOutcome, MailSentCopyStatus};
use App\Models\MailClient\{MailAccount, MailDispatch, MailDraft, MailFolder, MailMessage};
use App\Models\Platform\User;
use App\Services\Integration\Contracts\StalledOutbox;
use App\Services\MailClient\Dto\SendResult;
use App\Services\MailClient\Exceptions\{MailCapabilityMissingException, MailProviderUnavailableException, MailRateLimitedException};
use App\Services\MailClient\Send\{MailDispatchService, MailDispatchStalledOutbox, MailDispatcher, SentMimeStore};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\{Carbon, Str};
use Illuminate\Support\Facades\{DB, Event, Queue, Storage};
use RuntimeException;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Abnahme MVP-2041, Ausgang: Ungeklärtes wird nie blind wiederholt, sondern
 * über den Gesendet-Ordner oder die Person geklärt; scheitert die Ablage der
 * Gesendet-Kopie, wird nur sie wiederholt; die gesicherte Mail liegt
 * verschlüsselt und nur bis zur Ablage; kein Mailinhalt in Protokollen.
 */
final class MailDispatchOutcomeTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private const string SECRET_SUBJECT = 'Geheime Kündigung Mustermann';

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
        $this->account = MailAccount::factory()->personalOf($this->anna)->create(['provider' => SendTestMailProvider::KEY, 'email_address' => 'anna@example.test']);
    }

    private function draft(): MailDraft {
        return MailDraft::factory()->create([
            'mail_account_id' => $this->account->id,
            'author_user_id' => $this->anna->id,
            'subject' => self::SECRET_SUBJECT,
            'body_text' => 'Vertraulicher Text an Herrn Mustermann.',
        ]);
    }

    private function send(?MailDraft $draft = null): MailDispatch {
        return app(MailDispatchService::class)->send($this->anna, $draft ?? $this->draft(), 1, (string) Str::uuid())->refresh();
    }

    private function sentFolderMessage(MailDispatch $dispatch): MailMessage {
        $folder = MailFolder::factory()->create(['mail_account_id' => $this->account->id, 'role' => MailFolderRole::Sent, 'remote_id' => 'Gesendet']);

        return MailMessage::factory()->create(['mail_folder_id' => $folder->id, 'internet_message_id' => $dispatch->internet_message_id, 'sent_at' => '2026-12-18 09:00:30']);
    }

    public function test_timeout_after_acceptance_is_unknown_and_resolved_by_the_sent_folder(): void {
        $this->provider->sendResults = [static fn ($mail): SendResult => new SendResult(MailSendOutcome::Unknown, errorCode: 'smtp_unknown', sentMime: SendTestMailProvider::mime($mail))];
        $draft = $this->draft();
        $dispatch = $this->send($draft);

        $this->assertSame(MailDispatchStatus::Unknown, $dispatch->status);
        $this->assertSame('smtp_unknown', $dispatch->error_code);
        $this->assertNotNull($dispatch->sent_mime_path);
        $this->assertNotNull(MailDraft::query()->withoutGlobalScopes()->find($draft->id));

        // Ein neuer Klick sendet nicht blind erneut.
        app(MailDispatchService::class)->send($this->anna, $draft, 1, (string) Str::uuid());
        $this->assertCount(1, $this->provider->sent);

        // Der Abgleich bringt die Mail in „Gesendet“ — damit ist sie hinaus und die Kopie liegt schon dort.
        $this->sentFolderMessage($dispatch);
        $this->artisan('mailclient:sent-copies')->assertSuccessful();

        $dispatch->refresh();
        $this->assertSame(MailDispatchStatus::Accepted, $dispatch->status);
        $this->assertSame(MailDispatchResolution::SentFolder, $dispatch->resolution);
        $this->assertSame(MailSentCopyStatus::Filed, $dispatch->sent_copy_status);
        $this->assertSame('2026-12-18 09:00:30', $dispatch->accepted_at?->format('Y-m-d H:i:s'));
        $this->assertNull($dispatch->sent_mime_path);
        $this->assertSame([], $this->provider->filed);
        $this->assertSame([], Storage::disk('local')->allFiles(SentMimeStore::ROOT));
        $this->assertCount(1, $this->provider->sent);
        $this->assertNull(MailDraft::query()->withoutGlobalScopes()->find($draft->id));
    }

    public function test_failed_sent_filing_retries_only_the_filing(): void {
        $this->provider->fileResults = [new MailProviderUnavailableException('IMAP weg')];
        $dispatch = $this->send();

        $this->assertSame(MailDispatchStatus::Accepted, $dispatch->status);
        $this->assertSame(MailSentCopyStatus::Failed, $dispatch->sent_copy_status);
        $this->assertSame('unavailable', $dispatch->sent_copy_error);
        $this->assertNotNull($dispatch->sent_mime_path);
        // Verschlüsselt abgelegt: weder Betreff noch Text im Klartext.
        $stored = Storage::disk('local')->get((string) $dispatch->sent_mime_path);
        $this->assertStringNotContainsString(self::SECRET_SUBJECT, (string) $stored);
        $this->assertStringNotContainsString('Mustermann', (string) $stored);

        // Zu früh: noch nicht fällig.
        Carbon::setTestNow('2026-12-18 09:05:00');
        $this->artisan('mailclient:sent-copies')->assertSuccessful();
        $this->assertSame([], $this->provider->filed);

        Carbon::setTestNow('2026-12-18 09:11:00');
        $this->artisan('mailclient:sent-copies')->assertSuccessful();

        $dispatch->refresh();
        $this->assertSame(MailSentCopyStatus::Filed, $dispatch->sent_copy_status);
        $this->assertSame(2, $dispatch->sent_copy_attempts);
        $this->assertCount(1, $this->provider->filed);
        $this->assertStringContainsString(self::SECRET_SUBJECT, $this->provider->filed[0]['mime']);
        $this->assertCount(1, $this->provider->sent);
        $this->assertNull($dispatch->sent_mime_path);
        $this->assertSame([], Storage::disk('local')->allFiles(SentMimeStore::ROOT));
    }

    public function test_person_retries_the_filing_from_the_outbox(): void {
        $this->provider->fileResults = [new MailCapabilityMissingException('sent_folder')];
        $dispatch = $this->send();
        $this->assertSame('capability_missing', $dispatch->sent_copy_error);

        $this->actingAs($this->anna)->post(route('mailclient.outbox.copy', $dispatch))
            ->assertRedirect()
            ->assertSessionHas('success', __('mailclient_send.flash.copy_filed'));

        $this->assertSame(MailSentCopyStatus::Filed, $dispatch->refresh()->sent_copy_status);
        $this->assertCount(1, $this->provider->sent);
        $this->assertCount(1, $this->provider->filed);
    }

    public function test_provider_that_files_itself_needs_no_copy(): void {
        $this->provider->capabilities = new \App\Services\MailClient\Dto\MailCapabilities(canMoveSafely: true, filesSentCopy: true);
        $dispatch = $this->send();

        $this->assertSame(MailDispatchStatus::Accepted, $dispatch->status);
        $this->assertSame(MailSentCopyStatus::NotNeeded, $dispatch->sent_copy_status);
        $this->assertNull($dispatch->sent_mime_path);
        $this->assertSame([], $this->provider->filed);
        $this->assertSame([], Storage::disk('local')->allFiles(SentMimeStore::ROOT));
    }

    public function test_unknown_is_confirmed_by_the_person(): void {
        $this->provider->sendResults = [new SendResult(MailSendOutcome::Unknown, errorCode: 'transport')];
        $dispatch = $this->send();

        $this->actingAs($this->anna)->post(route('mailclient.outbox.confirm', $dispatch))->assertSessionHas('success');

        $dispatch->refresh();
        $this->assertSame(MailDispatchStatus::Accepted, $dispatch->status);
        $this->assertSame(MailDispatchResolution::Confirmed, $dispatch->resolution);
        // Ohne gesicherte Mail keine Ablage, aber auch kein zweiter Versand.
        $this->assertSame(MailSentCopyStatus::Failed, $dispatch->sent_copy_status);
        $this->assertSame('mime_missing', $dispatch->sent_copy_error);
        $this->assertCount(1, $this->provider->sent);
    }

    public function test_unknown_is_resent_explicitly_with_a_new_message_id(): void {
        $this->provider->sendResults = [new SendResult(MailSendOutcome::Unknown, errorCode: 'transport')];
        $dispatch = $this->send();

        $this->actingAs($this->anna)->post(route('mailclient.outbox.resend', $dispatch))->assertSessionHas('success', __('mailclient_send.flash.accepted'));
        // Doppelklick auf „Erneut senden“: derselbe neue Auftrag.
        $this->actingAs($this->anna)->post(route('mailclient.outbox.resend', $dispatch))->assertSessionHas('success');

        $this->assertCount(2, $this->provider->sent);
        $this->assertNotSame($this->provider->sent[0]->messageId, $this->provider->sent[1]->messageId);
        $this->assertSame(MailDispatchResolution::Resent, $dispatch->refresh()->resolution);
        $this->assertSame(MailDispatchStatus::Unknown, $dispatch->status);
        $this->assertSame(2, MailDispatch::query()->withoutGlobalScopes()->count());
    }

    public function test_dismissing_an_unknown_marks_it_not_sent(): void {
        $this->provider->sendResults = [new SendResult(MailSendOutcome::Unknown, errorCode: 'transport')];
        $dispatch = $this->send();

        $this->actingAs($this->anna)->post(route('mailclient.outbox.dismiss', $dispatch))->assertSessionHas('success');
        $this->actingAs($this->anna)->post(route('mailclient.outbox.dismiss', $dispatch))->assertSessionHas('warning', __('mailclient_send.flash.not_open'));

        $dispatch->refresh();
        $this->assertSame(MailDispatchStatus::Rejected, $dispatch->status);
        $this->assertSame(MailDispatchResolution::Dismissed, $dispatch->resolution);
    }

    public function test_foreign_dispatch_is_not_found(): void {
        $this->provider->sendResults = [new SendResult(MailSendOutcome::Unknown)];
        $dispatch = $this->send();
        $ben = $this->orgUser();

        $this->actingAs($ben)->post(route('mailclient.outbox.confirm', $dispatch))->assertNotFound();
        $this->actingAs($ben)->post(route('mailclient.outbox.resend', $dispatch))->assertNotFound();
        $this->assertSame(MailDispatchStatus::Unknown, $dispatch->refresh()->status);
    }

    public function test_throttling_before_handover_waits_and_sends_later(): void {
        Queue::fake();
        $dispatch = $this->send();
        $this->provider->sendResults = [new MailRateLimitedException(120, 'Drossel')];
        $dispatcher = app(MailDispatcher::class);

        $this->assertSame(120, $dispatcher->process((int) $dispatch->id));
        $this->assertSame(MailDispatchStatus::Queued, $dispatch->refresh()->status);
        $this->assertSame('rate_limited', $dispatch->error_code);

        $this->assertNull($dispatcher->process((int) $dispatch->id));
        $this->assertSame(MailDispatchStatus::Accepted, $dispatch->refresh()->status);
        $this->assertCount(2, $this->provider->sent);
    }

    public function test_unexpected_error_is_unknown_and_no_content_reaches_logs_or_errors(): void {
        $logged = [];
        Event::listen(MessageLogged::class, static function (MessageLogged $event) use (&$logged): void {
            $logged[] = $event->message . ' ' . json_encode($event->context);
        });
        $this->provider->sendResults = [new RuntimeException('SMTP sagt: ' . self::SECRET_SUBJECT)];

        $dispatch = $this->send();

        $this->assertSame(MailDispatchStatus::Unknown, $dispatch->status);
        $this->assertSame('unexpected', $dispatch->error_code);
        $this->assertNotSame([], $logged);
        foreach ($logged as $line) {
            $this->assertStringNotContainsString('Mustermann', $line);
            $this->assertStringNotContainsString('Kündigung', $line);
        }
        $this->assertStringNotContainsString('Mustermann', (string) $dispatch->error_code . (string) $dispatch->error_note . (string) $dispatch->sent_copy_error);
        // Der Inhalt steht nur verschlüsselt am Auftrag.
        $raw = (array) DB::table('mail_dispatches')->where('id', $dispatch->id)->first();
        $this->assertStringNotContainsString('Mustermann', (string) json_encode($raw));
        $this->assertSame(0, DB::table('audit_logs')->where('changes', 'like', '%Mustermann%')->count());
    }

    public function test_stalled_dispatches_are_rejected_or_unknown_never_sent(): void {
        Queue::fake();
        $waiting = $this->send();
        $handedOver = $this->send();
        $handedOver->forceFill(['status' => MailDispatchStatus::Sending])->save();
        Carbon::setTestNow('2026-12-20 09:00:00');

        $outbox = app(MailDispatchStalledOutbox::class);
        $this->assertContains(MailDispatchStalledOutbox::class, app(\App\Modules\ModuleRegistry::class)->extensions(StalledOutbox::class));
        $cutoff = now()->subHours(24);
        foreach ($outbox->stalled($cutoff) as $entry) {
            $outbox->report($entry, $cutoff, 'hängt', false);
        }

        $this->assertSame(MailDispatchStatus::Rejected, $waiting->refresh()->status);
        $this->assertSame('stalled', $waiting->error_code);
        $this->assertSame(MailDispatchStatus::Unknown, $handedOver->refresh()->status);
        $this->assertSame('interrupted', $handedOver->error_code);
        $this->assertSame([], $this->provider->sent);
    }

    public function test_stored_mail_expires_and_orphans_are_pruned(): void {
        $this->provider->fileResults = [new MailProviderUnavailableException('weg'), new MailProviderUnavailableException('weg')];
        $dispatch = $this->send();
        $orphan = app(SentMimeStore::class)->put((int) $this->organization->id, 'verwaist');
        // Das Dateisystem kennt die gestellte Uhr nicht.
        touch(Storage::disk('local')->path($orphan), now()->getTimestamp());
        $this->assertNotNull($dispatch->sent_mime_path);

        Carbon::setTestNow('2026-12-26 09:00:00');
        $this->artisan('mailclient:sent-copies')->assertSuccessful();

        $dispatch->refresh();
        $this->assertSame(MailSentCopyStatus::Failed, $dispatch->sent_copy_status);
        $this->assertSame('expired', $dispatch->sent_copy_error);
        $this->assertNull($dispatch->sent_mime_path);
        $this->assertFalse(Storage::disk('local')->exists($orphan));
        $this->assertSame([], Storage::disk('local')->allFiles(SentMimeStore::ROOT));
        $this->assertCount(1, $this->provider->sent);
    }

    public function test_closing_an_account_gives_up_open_filings(): void {
        $this->provider->fileResults = [new MailProviderUnavailableException('weg')];
        $dispatch = $this->send();

        $changed = app(MailDispatchService::class)->closeForAccount($this->account);

        $this->assertSame(1, $changed);
        $dispatch->refresh();
        $this->assertSame(MailSentCopyStatus::Failed, $dispatch->sent_copy_status);
        $this->assertSame('account_disconnected', $dispatch->sent_copy_error);
        $this->assertNull($dispatch->sent_mime_path);
        $this->assertSame([], Storage::disk('local')->allFiles(SentMimeStore::ROOT));
        $this->assertSame(0, app(MailDispatchService::class)->closeForAccount($this->account));
    }
}
