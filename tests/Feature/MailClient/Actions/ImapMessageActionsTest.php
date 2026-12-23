<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ImapMessageActionsTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\MailClient\Actions;

use App\Enums\MailClient\{MailMessageAction, MailSyncOutcome};
use App\Jobs\MailClient\SyncMailAccountJob;
use App\Models\MailClient\{MailAccount, MailFolder, MailMessage};
use App\Models\Platform\User;
use App\Services\Mail\Security\Contracts\HostResolver;
use App\Services\MailClient\Imap\ImapMailProviderAdapter;
use App\Services\MailClient\MailSyncService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\WithOrganization;
use Tests\Support\MailClient\FakeImapSession;
use Tests\TestCase;

/**
 * Aktionen über IMAP Ende zu Ende (MVP-2042): Merker und Verschieben am
 * Server, danach Abgleich ohne Dublette; ohne MOVE/UIDPLUS keine Ersatzlösung;
 * extern verschoben oder ohne Zielkennung kein Verlust. Ohne Netz.
 */
final class ImapMessageActionsTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private FakeImapSession $imap;

    private User $owner;

    protected function setUp(): void {
        parent::setUp();
        Carbon::setTestNow('2026-12-18 10:00:00');
        $this->setUpOrganization();
        Bus::fake([SyncMailAccountJob::class]);
        $this->app->instance(HostResolver::class, new class implements HostResolver {
            public function resolve(string $host): array {
                return [];
            }
        });
        $this->imap = FakeImapSession::register()
            ->mailbox('INBOX')
            ->mailbox('Archiv', '/', ['\\Archive'])
            ->mailbox('Papierkorb', '/', ['\\Trash']);
        $this->owner = $this->orgUser();
    }

    /** @return array{0: MailAccount, 1: MailMessage} */
    private function synced(?string $mime = null): array {
        $this->imap->deliver('INBOX', $mime ?? FakeImapSession::mime('x1@example.test'));
        $account = MailAccount::factory()->personalOf($this->owner)->create([
            'provider' => ImapMailProviderAdapter::KEY,
            'email_address' => 'erika@example.test',
            'imap_host' => 'imap.example.test',
            'imap_port' => 993,
            'imap_encryption' => 'ssl',
            'smtp_host' => 'smtp.example.test',
            'smtp_port' => 465,
            'smtp_encryption' => 'ssl',
            'username' => 'erika@example.test',
            'password' => 'geheim',
        ]);
        $this->sync($account);

        return [$account, MailMessage::query()->where('mail_account_id', $account->id)->where('remote_id', '1')->sole()];
    }

    private function sync(MailAccount $account): void {
        $this->assertSame(MailSyncOutcome::Synced, app(MailSyncService::class)->syncAccount($account)->outcome);
    }

    private function folder(MailAccount $account, string $remoteId): MailFolder {
        return MailFolder::query()->where('mail_account_id', $account->id)->where('remote_id', $remoteId)->sole();
    }

    private function act(MailMessage $message, MailMessageAction $action): TestResponse {
        return $this->actingAs($this->owner)->post(route('mailclient.messages.action', $message), [
            'action' => $action->value,
            'folder' => MailFolder::query()->findOrFail($message->mail_folder_id)->sqid,
        ]);
    }

    /** @return list<MailMessage> */
    private function present(MailAccount $account): array {
        return MailMessage::query()->where('mail_account_id', $account->id)->present()->get()->all();
    }

    private function assertNothingExpunged(): void {
        $this->assertSame([], $this->imap->commands('EXPUNGE'));
    }

    public function test_read_and_flag_reach_the_server(): void {
        [, $message] = $this->synced();

        $this->act($message, MailMessageAction::Read)->assertSessionHas('success');
        $this->act($message->fresh(), MailMessageAction::Flag)->assertSessionHas('success');

        $this->assertEqualsCanonicalizing(['\\Seen', '\\Flagged'], $this->imap->flagsOf('INBOX', 1));
        $this->assertTrue($message->fresh()->is_read);
        $this->assertTrue($message->fresh()->is_flagged);

        $this->act($message->fresh(), MailMessageAction::Unread)->assertSessionHas('success');
        $this->assertSame(['\\Flagged'], $this->imap->flagsOf('INBOX', 1));
        $this->assertFalse($message->fresh()->is_read);
    }

    public function test_flags_changed_in_another_mail_program_appear_after_the_sync(): void {
        [$account, $message] = $this->synced();
        $this->imap->changeFlags('INBOX', 1, ['\\Seen', '\\Flagged']);

        $this->sync($account);

        $this->assertTrue($message->fresh()->is_read);
        $this->assertTrue($message->fresh()->is_flagged);
        $this->assertSame([], $this->imap->commands('UID STORE'), 'der Abgleich setzt keine Merker');
    }

    public function test_archive_moves_on_the_server_and_the_next_sync_keeps_one_row(): void {
        [$account, $message] = $this->synced();

        $this->act($message, MailMessageAction::Archive)
            ->assertSessionHas('success', trans_choice('mailclient_actions.done.archive', 1));

        $this->assertSame(['UID MOVE 1 Archiv'], $this->imap->commands('UID MOVE'));
        $this->assertSame([], $this->imap->uids('INBOX'));
        $this->assertSame([1], $this->imap->uids('Archiv'));
        $this->assertNothingExpunged();
        $moved = $message->fresh();
        $this->assertSame((int) $this->folder($account, 'Archiv')->id, (int) $moved->mail_folder_id);
        $this->assertSame('1', $moved->remote_id);

        $this->sync($account);

        $rows = MailMessage::query()->where('mail_account_id', $account->id)->get();
        $this->assertCount(1, $rows);
        $this->assertTrue($rows->first()->is($message));
        $this->assertNull($rows->first()->remote_deleted_at);
        Bus::assertNotDispatched(SyncMailAccountJob::class);
    }

    public function test_without_move_or_uidplus_nothing_is_moved_or_deleted(): void {
        [$account, $message] = $this->synced();
        $this->imap->capabilityNames = ['IMAP4REV1'];

        $this->act($message, MailMessageAction::Trash)
            ->assertSessionHas('error', trans_choice('mailclient_actions.not_applied', 1, ['reason' => __('mailclient_actions.reason.unsupported_move')]));

        $this->assertSame([1], $this->imap->uids('INBOX'));
        $this->assertSame([], $this->imap->uids('Papierkorb'));
        $this->assertSame([], $this->imap->commands('UID COPY'));
        $this->assertSame([], $this->imap->commands('UID STORE'));
        $this->assertNothingExpunged();
        $this->assertSame((int) $this->folder($account, 'INBOX')->id, (int) $message->fresh()->mail_folder_id);
        $this->assertNull($message->fresh()->remote_deleted_at);
    }

    public function test_message_moved_elsewhere_meanwhile_is_not_lost(): void {
        [$account, $message] = $this->synced();
        $this->imap->moveExternally('INBOX', 1, 'Archiv');

        $this->act($message, MailMessageAction::Trash)
            ->assertSessionHas('warning', trans_choice('mailclient_actions.gone', 1));

        $this->assertSame([], $this->imap->uids('Papierkorb'));
        $this->assertSame([1], $this->imap->uids('Archiv'));
        $this->assertNotNull($message->fresh()->remote_deleted_at);
        Bus::assertDispatched(SyncMailAccountJob::class);

        $this->sync($account);

        $present = $this->present($account);
        $this->assertCount(1, $present);
        $this->assertSame($message->stable_key, $present[0]->stable_key);
        $this->assertSame((int) $this->folder($account, 'Archiv')->id, (int) $present[0]->mail_folder_id);
    }

    public function test_move_without_copyuid_and_message_id_waits_for_the_sync(): void {
        [$account, $message] = $this->synced("Date: Wed, 16 Dec 2026 10:00:00 +0100\r\nFrom: Erika Beispiel <erika@example.test>\r\nTo: team@example.test\r\nSubject: Ohne Kennung\r\nContent-Type: text/plain; charset=utf-8\r\n\r\nText\r\n");
        $this->imap->omitCopyUid = true;

        $this->act($message, MailMessageAction::Archive)
            ->assertSessionHas('success', trans_choice('mailclient_actions.done.archive', 1) . ' ' . trans_choice('mailclient_actions.awaiting_sync', 1));

        $this->assertSame([1], $this->imap->uids('Archiv'));
        $this->assertNotNull($message->fresh()->remote_deleted_at);
        Bus::assertDispatched(SyncMailAccountJob::class);

        $this->sync($account);

        $present = $this->present($account);
        $this->assertCount(1, $present);
        $this->assertSame((int) $this->folder($account, 'Archiv')->id, (int) $present[0]->mail_folder_id);
        $this->assertSame($message->stable_key, $present[0]->stable_key);
    }
}
