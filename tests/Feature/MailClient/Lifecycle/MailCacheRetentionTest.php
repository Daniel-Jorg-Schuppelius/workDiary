<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailCacheRetentionTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\MailClient\Lifecycle;

use App\Enums\MailClient\{MailAccountStatus, MailHandlingStatus};
use App\Models\Calendar\Event;
use App\Models\MailClient\{MailAccount, MailAttachment, MailDraft, MailDraftAttachment, MailFolder, MailFollowUpLink, MailInvitationLink, MailMessage, MailMessageBody, MailMessageHandling, MailMessageInvitation};
use App\Models\Project\Task;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\Concerns\WithOrganization;
use Tests\Support\MailClient\FakeMailProvider;
use Tests\TestCase;

/**
 * Abnahme MVP-2045, Aufbewahrung: `mailclient:prune-cache` entfernt nur, was
 * eine Grenze aus `config/mailclient.php` überschreitet. Nachrichten, auf die
 * ein Entwurf verweist, die im Team offen bearbeitet werden oder eine offene
 * Nachverfolgung tragen, bleiben.
 */
final class MailCacheRetentionTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private MailAccount $account;

    private MailFolder $folder;

    protected function setUp(): void {
        parent::setUp();
        Carbon::setTestNow('2026-12-18 10:00:00');
        $this->setUpOrganization();
        FakeMailProvider::register();
        config(['mailclient.cache' => [
            'message_days' => 365,
            'max_messages_per_account' => 50,
            'body_days' => 30,
            'removed_days' => 7,
            'disconnected_days' => 30,
        ]]);
        $this->account = MailAccount::factory()->personalOf($this->orgUser())->status(MailAccountStatus::Active)->create(['initial_sync_days' => 30]);
        $this->folder = MailFolder::factory()->create(['mail_account_id' => $this->account->id]);
    }

    /** @param  array<string, mixed>  $attributes */
    private function message(int $daysAgo, array $attributes = []): MailMessage {
        return MailMessage::factory()->create(['mail_folder_id' => $this->folder->id, 'received_at' => now()->subDays($daysAgo)] + $attributes);
    }

    private function exists(MailMessage $message): bool {
        return MailMessage::query()->withoutGlobalScopes()->whereKey($message->id)->exists();
    }

    public function test_prune_removes_only_what_exceeds_a_limit(): void {
        $recent = $this->message(10);
        $recentBody = MailMessageBody::factory()->create(['mail_message_id' => $recent->id, 'fetched_at' => now()->subDays(5)]);
        $recentAttachment = MailAttachment::factory()->create(['mail_message_id' => $recent->id]);
        $old = $this->message(400);
        $replied = $this->message(400);
        MailDraft::factory()->create(['mail_account_id' => $this->account->id, 'source_message_id' => $replied->id]);
        $forwarded = $this->message(400);
        MailDraftAttachment::factory()->create([
            'mail_draft_id' => MailDraft::factory()->create(['mail_account_id' => $this->account->id])->id,
            'source_attachment_id' => MailAttachment::factory()->create(['mail_message_id' => $forwarded->id])->id,
        ]);
        $open = $this->message(400);
        MailMessageHandling::factory()->create(['mail_account_id' => $this->account->id, 'stable_key' => $open->stable_key, 'handling_status' => MailHandlingStatus::Open]);
        $removedRecently = $this->message(20, ['remote_deleted_at' => now()->subDays(3)]);
        $removedLong = $this->message(20, ['remote_deleted_at' => now()->subDays(10)]);
        $staleText = $this->message(20);
        $staleBody = MailMessageBody::factory()->create(['mail_message_id' => $staleText->id, 'fetched_at' => now()->subDays(40)]);
        $staleAttachment = MailAttachment::factory()->create(['mail_message_id' => $staleText->id]);
        $staleInvitation = MailMessageInvitation::factory()->create(['mail_message_id' => $staleText->id]);
        $recentInvitation = MailMessageInvitation::factory()->create(['mail_message_id' => $recent->id]);

        $this->assertSame(Command::SUCCESS, Artisan::call('mailclient:prune-cache'));

        $this->assertTrue($this->exists($recent));
        $this->assertNotNull($recentBody->fresh());
        $this->assertNotNull($recentAttachment->fresh());
        $this->assertFalse($this->exists($old));
        $this->assertTrue($this->exists($replied));
        $this->assertTrue($this->exists($forwarded));
        $this->assertTrue($this->exists($open));
        $this->assertTrue($this->exists($removedRecently));
        $this->assertFalse($this->exists($removedLong));
        $this->assertTrue($this->exists($staleText));
        $this->assertNull($staleBody->fresh());
        $this->assertNull($staleAttachment->fresh());
        $this->assertNull($staleInvitation->fresh(), 'der Kalenderteil fällt mit dem Text');
        $this->assertNotNull($recentInvitation->fresh());

        // Ein zweiter Lauf findet nichts mehr.
        $this->assertSame(Command::SUCCESS, Artisan::call('mailclient:prune-cache'));
        $this->assertStringContainsString('0 Nachrichten, 0 Texte und 0 Anhangslisten', Artisan::output());
    }

    public function test_invitation_links_without_appointment_expire_with_the_headers(): void {
        $attendee = $this->orgUser();
        $old = MailInvitationLink::factory()->create(['attendee_user_id' => $attendee->id, 'updated_at' => now()->subDays(400)]);
        $recent = MailInvitationLink::factory()->create(['attendee_user_id' => $attendee->id, 'updated_at' => now()->subDays(100)]);
        $withEvent = MailInvitationLink::factory()->create([
            'attendee_user_id' => $attendee->id,
            'event_id' => Event::factory()->create(['organization_id' => $attendee->organization_id])->id,
            'updated_at' => now()->subDays(400),
        ]);

        $this->assertSame(Command::SUCCESS, Artisan::call('mailclient:prune-cache'));

        $this->assertNull($old->fresh());
        $this->assertNotNull($recent->fresh());
        $this->assertNotNull($withEvent->fresh(), 'die Zuordnung lebt mit dem Termin');
    }

    public function test_open_follow_up_keeps_the_mail_and_a_done_one_does_not(): void {
        $open = $this->message(400);
        MailFollowUpLink::factory()->create(['mail_account_id' => $this->account->id, 'stable_key' => $open->stable_key]);
        $done = $this->message(400);
        MailFollowUpLink::factory()->create([
            'mail_account_id' => $this->account->id,
            'stable_key' => $done->stable_key,
            'linkable_id' => Task::factory()->done()->create(['organization_id' => $this->account->organization_id])->id,
        ]);

        $this->assertSame(Command::SUCCESS, Artisan::call('mailclient:prune-cache'));

        $this->assertTrue($this->exists($open));
        $this->assertFalse($this->exists($done));
    }

    public function test_prune_trims_to_the_maximum_count_oldest_first(): void {
        config(['mailclient.cache.max_messages_per_account' => 3]);
        $messages = array_map(fn (int $days): MailMessage => $this->message($days), [1, 2, 3, 4, 5]);

        $this->assertSame(Command::SUCCESS, Artisan::call('mailclient:prune-cache'));

        $this->assertSame([true, true, true, false, false], array_map(fn (MailMessage $message): bool => $this->exists($message), $messages));
    }

    public function test_age_limit_never_undercuts_the_first_sync_window(): void {
        config(['mailclient.cache.message_days' => 30]);
        $this->account->forceFill(['initial_sync_days' => 365])->save();
        $inWindow = $this->message(100);
        $beyond = $this->message(400);

        $this->assertSame(Command::SUCCESS, Artisan::call('mailclient:prune-cache'));

        // Sonst holte der nächste Abgleich die Nachricht gleich wieder.
        $this->assertTrue($this->exists($inWindow));
        $this->assertFalse($this->exists($beyond));
    }

    public function test_disconnected_mailbox_loses_its_cache_after_the_grace_period(): void {
        $this->account->forceFill(['status' => MailAccountStatus::Disconnected, 'disconnected_at' => now()->subDays(31)])->save();
        $this->message(1);
        $fresh = MailAccount::factory()->personalOf($this->orgUser())->status(MailAccountStatus::Disconnected)->create(['disconnected_at' => now()->subDays(10)]);
        $kept = MailMessage::factory()->create(['mail_folder_id' => MailFolder::factory()->create(['mail_account_id' => $fresh->id])->id]);

        $this->assertSame(Command::SUCCESS, Artisan::call('mailclient:prune-cache', ['--organization' => (string) $this->organization->id]));

        $this->assertSame(0, MailMessage::query()->withoutGlobalScopes()->where('mail_account_id', $this->account->id)->count());
        $this->assertSame(0, MailFolder::query()->withoutGlobalScopes()->where('mail_account_id', $this->account->id)->count());
        $this->assertTrue($this->exists($kept));
        $this->assertNotNull($this->account->fresh());
    }
}
