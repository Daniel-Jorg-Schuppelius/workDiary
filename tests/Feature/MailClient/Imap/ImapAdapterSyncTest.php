<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ImapAdapterSyncTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\MailClient\Imap;

use App\Enums\MailClient\{MailFolderRole, MailSyncOutcome};
use App\Models\MailClient\{MailAccount, MailFolder, MailMessage};
use App\Services\MailClient\Imap\Exceptions\ImapFailure;
use App\Services\MailClient\Imap\ImapMailProviderAdapter;
use App\Services\MailClient\{MailProviderRegistry, MailSyncService};
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WithOrganization;
use Tests\Support\MailClient\FakeImapSession;
use Tests\TestCase;

/**
 * IMAP-Adapter (MVP-2037) Ende-zu-Ende über den Abgleich des Kerns gegen einen
 * IMAP-Server im Speicher: Ordnernamen in mUTF-7, Rollen, UIDVALIDITY-Wechsel,
 * Merker von außen, verschobene und verschwundene Nachrichten, Abbruch mitten
 * in einer Seite.
 */
final class ImapAdapterSyncTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private FakeImapSession $imap;

    protected function setUp(): void {
        parent::setUp();
        Carbon::setTestNow('2026-12-17 10:00:00');
        $this->setUpOrganization();
        $this->imap = FakeImapSession::register()->mailbox('INBOX');
    }

    private function account(): MailAccount {
        return MailAccount::factory()->personalOf($this->orgUser())->create([
            'provider' => ImapMailProviderAdapter::KEY,
            'imap_host' => 'imap.example.test',
            'imap_port' => 993,
            'imap_encryption' => 'ssl',
            'smtp_host' => 'smtp.example.test',
            'smtp_port' => 465,
            'smtp_encryption' => 'ssl',
            'username' => 'erika@example.test',
            'password' => 'geheim',
        ]);
    }

    private function sync(MailAccount $account): MailSyncOutcome {
        return app(MailSyncService::class)->syncAccount($account)->outcome;
    }

    private function folder(MailAccount $account, string $remoteId): MailFolder {
        return MailFolder::query()->where('mail_account_id', $account->id)->where('remote_id', $remoteId)->sole();
    }

    /** @return array<int|string, MailMessage> remote_id → Zeile, nur vorhandene */
    private function present(MailFolder $folder): array {
        return MailMessage::query()->where('mail_folder_id', $folder->id)->whereNull('remote_deleted_at')->get()->keyBy('remote_id')->all();
    }

    public function test_the_core_finds_the_imap_adapter_through_the_manifest(): void {
        $this->assertInstanceOf(ImapMailProviderAdapter::class, app(MailProviderRegistry::class)->forAccount($this->account()));
    }

    public function test_folder_names_with_umlauts_ampersand_and_slash_delimiter(): void {
        $this->imap->mailbox('Entw&APw-rfe', '/', ['\\Drafts'])
            ->mailbox('Projekte', '/', ['\\Noselect', '\\HasChildren'])
            ->mailbox('Projekte/Kunde &- Partner')
            ->mailbox('Projekte/&AMQ-nderungen')
            ->mailbox('Gesendete Elemente')
            ->mailbox('Ablage', null, ['\\Sent']);
        $account = $this->account();

        $this->assertSame(MailSyncOutcome::Synced, $this->sync($account));

        $partner = $this->folder($account, 'Projekte/Kunde &- Partner');
        $this->assertSame('Kunde & Partner', $partner->name);
        $this->assertSame('Projekte/Kunde & Partner', $partner->path);
        $this->assertSame($this->folder($account, 'Projekte')->id, $partner->parent_id);
        $this->assertSame('Änderungen', $this->folder($account, 'Projekte/&AMQ-nderungen')->name);
        $this->assertFalse($this->folder($account, 'Projekte')->is_selectable);
        $this->assertSame(MailFolderRole::Drafts, $this->folder($account, 'Entw&APw-rfe')->role);
        $this->assertSame('Entwürfe', $this->folder($account, 'Entw&APw-rfe')->name);
        // SPECIAL-USE schlägt den Namen: „Gesendete Elemente“ bleibt ein gewöhnlicher Ordner.
        $this->assertSame(MailFolderRole::Sent, $this->folder($account, 'Ablage')->role);
        $this->assertSame(MailFolderRole::Custom, $this->folder($account, 'Gesendete Elemente')->role);
        $this->assertSame(MailFolderRole::Inbox, $this->folder($account, 'INBOX')->role);
        $this->assertSame([], $this->imap->commands('SELECT Projekte'), 'nicht auswählbare Ordner werden nie gewählt');
    }

    public function test_initial_sync_reads_headers_and_flags_without_setting_seen(): void {
        $this->imap->deliver('INBOX', FakeImapSession::mime('a1@example.test', 'Angebot'), ['\\Seen']);
        $this->imap->deliver('INBOX', FakeImapSession::mime('a2@example.test', 'Rückfrage'), ['\\Flagged']);
        $this->imap->deliver('INBOX', FakeImapSession::mime('alt@example.test'), [], '2026-10-01 09:00:00');
        $account = $this->account();

        $this->assertSame(MailSyncOutcome::Synced, $this->sync($account));

        $messages = $this->present($this->folder($account, 'INBOX'));
        $this->assertSame(['1', '2'], array_map('strval', array_keys($messages)), 'nur das Fenster von 30 Tagen');
        $this->assertTrue($messages['1']->is_read);
        $this->assertTrue($messages['2']->is_flagged);
        $this->assertFalse($messages['2']->is_read);
        $this->assertSame('Rückfrage', $messages['2']->subject);
        $this->assertSame('erika@example.test', $messages['2']->from_address);
        $this->assertSame(['\\Flagged'], $this->imap->flagsOf('INBOX', 2), 'Lesen setzt keinen Merker');
        $this->assertSame([], $this->imap->commands('UID STORE'));
    }

    public function test_uidvalidity_change_reassigns_messages_without_duplicates(): void {
        foreach (['u1', 'u2', 'u3'] as $id) {
            $this->imap->deliver('INBOX', FakeImapSession::mime($id . '@example.test'));
        }
        $account = $this->account();
        $this->sync($account);
        $before = MailMessage::query()->where('mail_account_id', $account->id)->orderBy('id')->pluck('id')->all();

        $this->imap->renumber('INBOX', 7, 501);
        $this->assertSame(MailSyncOutcome::Synced, $this->sync($account));

        $inbox = $this->folder($account, 'INBOX');
        $this->assertSame(7, $inbox->uid_validity);
        $this->assertSame(['501', '502', '503'], array_map('strval', array_keys($this->present($inbox))));
        $this->assertSame($before, MailMessage::query()->where('mail_account_id', $account->id)->orderBy('id')->pluck('id')->all(), 'dieselben Zeilen, keine Dubletten');
    }

    public function test_external_flag_change_without_condstore(): void {
        $uid = $this->imap->deliver('INBOX', FakeImapSession::mime('f1@example.test'));
        $account = $this->account();
        $this->sync($account);

        $this->imap->changeFlags('INBOX', $uid, ['\\Seen', '\\Flagged']);
        $this->sync($account);

        $message = $this->present($this->folder($account, 'INBOX'))[(string) $uid];
        $this->assertTrue($message->is_read);
        $this->assertTrue($message->is_flagged);
        $this->assertNotSame([], $this->imap->commands('UID FETCH ' . $uid . ':' . $uid . ' (UID FLAGS)'));
    }

    public function test_external_flag_change_with_condstore_reads_only_changes(): void {
        $this->imap->capabilityNames[] = 'CONDSTORE';
        $first = $this->imap->deliver('INBOX', FakeImapSession::mime('c1@example.test'));
        $this->imap->deliver('INBOX', FakeImapSession::mime('c2@example.test'));
        $account = $this->account();
        $this->sync($account);

        // Ohne Änderung kein Merkerabruf.
        $this->imap->log = [];
        $this->sync($account);
        $this->assertSame([], array_filter($this->imap->log, static fn (string $c): bool => str_contains($c, '(UID FLAGS)')));

        $this->imap->changeFlags('INBOX', $first, ['\\Seen']);
        $this->sync($account);

        $this->assertTrue($this->present($this->folder($account, 'INBOX'))[(string) $first]->is_read);
        $this->assertNotSame([], array_filter($this->imap->log, static fn (string $c): bool => str_contains($c, 'CHANGEDSINCE')));
    }

    public function test_moved_and_vanished_messages(): void {
        $this->imap->mailbox('Archiv', '/', ['\\Archive']);
        $keep = $this->imap->deliver('INBOX', FakeImapSession::mime('k@example.test'));
        $gone = $this->imap->deliver('INBOX', FakeImapSession::mime('g@example.test'));
        $moved = $this->imap->deliver('INBOX', FakeImapSession::mime('m@example.test', 'Verschoben'));
        $account = $this->account();
        $this->sync($account);

        $this->imap->expungeExternally('INBOX', $gone);
        $target = $this->imap->moveExternally('INBOX', $moved, 'Archiv');
        $this->assertSame(MailSyncOutcome::Synced, $this->sync($account));

        $this->assertSame([(string) $keep], array_map('strval', array_keys($this->present($this->folder($account, 'INBOX')))));
        $archived = $this->present($this->folder($account, 'Archiv'));
        $this->assertSame([(string) $target], array_map('strval', array_keys($archived)));
        $this->assertSame('Verschoben', $archived[(string) $target]->subject);
    }

    public function test_connection_drop_in_the_middle_of_a_page_resumes_without_duplicates(): void {
        for ($i = 1; $i <= 250; $i++) {
            $this->imap->deliver('INBOX', FakeImapSession::mime('n' . $i . '@example.test', 'Nachricht ' . $i));
        }
        $account = $this->account();
        $fetches = 0;
        $this->imap->beforeCommand = static function (string $command) use (&$fetches): void {
            if (str_starts_with($command, 'UID FETCH') && str_contains($command, 'BODYSTRUCTURE') && ++$fetches === 2) {
                throw new ImapFailure(ImapFailure::CLOSED);
            }
        };

        $this->assertSame(MailSyncOutcome::Failed, $this->sync($account));
        $this->assertSame(100, MailMessage::query()->where('mail_account_id', $account->id)->count(), 'die erste Seite ist gespeichert');

        $this->assertSame(MailSyncOutcome::Synced, $this->sync($account));
        $inbox = $this->folder($account, 'INBOX');
        $rows = MailMessage::query()->where('mail_folder_id', $inbox->id)->pluck('remote_id')->all();
        $this->assertCount(250, $rows);
        $this->assertCount(250, array_unique($rows));
        $this->assertSame(250, (int) data_get($inbox->sync_state, 'checkpoint.last_uid'));
        $this->assertGreaterThanOrEqual(2, count($this->imap->opened), 'nach dem Abbruch neu verbunden');
    }

    public function test_new_mail_after_the_first_round_is_appended(): void {
        $this->imap->deliver('INBOX', FakeImapSession::mime('o1@example.test'));
        $account = $this->account();
        $this->sync($account);

        $uid = $this->imap->deliver('INBOX', FakeImapSession::mime('o2@example.test', 'Neu'));
        $this->sync($account);

        $this->assertSame('Neu', $this->present($this->folder($account, 'INBOX'))[(string) $uid]->subject);
        $this->assertNotSame([], $this->imap->commands('UID SEARCH UID 2:*'));
    }

    public function test_login_failure_marks_the_account(): void {
        $this->imap->openFailure = new ImapFailure(ImapFailure::AUTH, 'NO', 'AUTHENTICATIONFAILED');
        $account = $this->account();

        $report = app(MailSyncService::class)->syncAccount($account);

        $this->assertSame(MailSyncOutcome::Failed, $report->outcome);
        $this->assertSame('auth', $report->errorCode);
    }
}
