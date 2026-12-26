<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ImapAdapterActionsTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\MailClient\Imap;

use App\Models\MailClient\{MailAccount, MailAttachment, MailFolder, MailMessage};
use App\Services\Mail\Security\Contracts\HostResolver;
use App\Services\MailClient\Dto\{MailAddress, OutgoingMail};
use App\Services\MailClient\Exceptions\{MailCapabilityMissingException, MailContentTooLargeException, MailMessageNotFoundException};
use App\Services\MailClient\Imap\Dto\ImapBodyPart;
use App\Services\MailClient\Imap\Exceptions\ImapFailure;
use App\Services\MailClient\Imap\ImapMailProviderAdapter;
use App\Services\MailClient\MailSyncService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WithOrganization;
use Tests\Support\MailClient\FakeImapSession;
use Tests\TestCase;

/**
 * Aktionen des IMAP-Adapters (MVP-2037): Verschieben nur auf sicherem Weg,
 * Merker, Lesen ohne `\Seen`, Anhänge mit Größengrenze, Gesendet-Kopie ohne
 * Dublette und der Verbindungstest — ohne Netz (SMTP-Ziel löst nicht auf).
 */
final class ImapAdapterActionsTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private FakeImapSession $imap;

    protected function setUp(): void {
        parent::setUp();
        Carbon::setTestNow('2026-12-17 10:00:00');
        $this->setUpOrganization();
        $this->app->instance(HostResolver::class, new class implements HostResolver {
            public function resolve(string $host): array {
                return [];
            }
        });
        $this->imap = FakeImapSession::register()->mailbox('INBOX')->mailbox('Archiv', '/', ['\\Archive'])->mailbox('Gesendet', '/', ['\\Sent']);
    }

    private function adapter(): ImapMailProviderAdapter {
        return app(ImapMailProviderAdapter::class);
    }

    private function account(): MailAccount {
        return MailAccount::factory()->personalOf($this->orgUser())->create([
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
    }

    /** @return array{0: MailAccount, 1: MailMessage} */
    private function synced(string $messageId = 'x1@example.test'): array {
        $this->imap->deliver('INBOX', FakeImapSession::mime($messageId));
        $account = $this->account();
        app(MailSyncService::class)->syncAccount($account);

        return [$account, MailMessage::query()->where('mail_account_id', $account->id)->where('remote_id', '1')->sole()];
    }

    private function folder(MailAccount $account, string $remoteId): MailFolder {
        return MailFolder::query()->where('mail_account_id', $account->id)->where('remote_id', $remoteId)->sole();
    }

    private function assertNoUntargetedExpunge(): void {
        $this->assertSame([], array_values(array_filter($this->imap->log, static fn (string $c): bool => str_starts_with($c, 'EXPUNGE'))));
    }

    public function test_move_uses_uid_move_and_returns_the_target_uid(): void {
        [$account, $message] = $this->synced();

        $result = $this->adapter()->move($account, $message, $this->folder($account, 'Archiv'));

        $this->assertSame('1', $result->remoteId);
        $this->assertSame([], $this->imap->uids('INBOX'));
        $this->assertSame([1], $this->imap->uids('Archiv'));
        $this->assertSame(['UID MOVE 1 Archiv'], $this->imap->commands('UID MOVE'));
        $this->assertSame([], $this->imap->commands('UID STORE'));
        $this->assertNoUntargetedExpunge();
    }

    public function test_move_without_copyuid_finds_the_target_by_message_id(): void {
        [$account, $message] = $this->synced('gesucht@example.test');
        $this->imap->omitCopyUid = true;

        $result = $this->adapter()->move($account, $message, $this->folder($account, 'Archiv'));

        $this->assertSame('1', $result->remoteId);
    }

    public function test_move_without_copyuid_and_message_id_reports_an_unknown_target(): void {
        [$account, $message] = $this->synced();
        $message->forceFill(['internet_message_id' => null])->save();
        $this->imap->omitCopyUid = true;

        $result = $this->adapter()->move($account, $message, $this->folder($account, 'Archiv'));

        $this->assertNull($result->remoteId, 'verschoben, Kennung im Ziel erst nach dem Abgleich');
        $this->assertSame([1], $this->imap->uids('Archiv'));
    }

    public function test_move_falls_back_to_copy_with_uidplus_and_expunges_only_the_source_uid(): void {
        [$account, $message] = $this->synced();
        $this->imap->deliver('INBOX', FakeImapSession::mime('fremd@example.test'), ['\\Deleted']);
        $this->imap->capabilityNames = ['IMAP4REV1', 'UIDPLUS'];

        $result = $this->adapter()->move($account, $message, $this->folder($account, 'Archiv'));

        $this->assertSame('1', $result->remoteId);
        $this->assertSame(['UID COPY 1 Archiv'], $this->imap->commands('UID COPY'));
        $this->assertSame(['UID STORE 1 +FLAGS.SILENT (\\Deleted)'], $this->imap->commands('UID STORE'));
        $this->assertSame(['UID EXPUNGE 1'], $this->imap->commands('UID EXPUNGE'));
        $this->assertSame([2], $this->imap->uids('INBOX'), 'die fremd markierte Nachricht bleibt');
        $this->assertNoUntargetedExpunge();
    }

    public function test_move_is_refused_without_move_and_uidplus(): void {
        [$account, $message] = $this->synced();
        $this->imap->capabilityNames = ['IMAP4REV1'];
        $adapter = $this->adapter();

        try {
            $adapter->move($account, $message, $this->folder($account, 'Archiv'));
            $this->fail('Verschieben ohne sicheren Weg');
        } catch (MailCapabilityMissingException $e) {
            $this->assertSame('move', $e->capability);
        }
        $this->assertSame([1], $this->imap->uids('INBOX'));
        $this->assertSame([], $this->imap->commands('UID COPY'));
        $this->assertFalse($adapter->capabilities($account)->canMoveSafely);
    }

    public function test_copy_without_copyuid_leaves_the_source_untouched(): void {
        [$account, $message] = $this->synced();
        $this->imap->capabilityNames = ['IMAP4REV1', 'UIDPLUS'];
        $this->imap->omitCopyUid = true;

        try {
            $this->adapter()->move($account, $message, $this->folder($account, 'Archiv'));
            $this->fail('COPY ohne COPYUID');
        } catch (MailCapabilityMissingException $e) {
            $this->assertSame('copyuid', $e->capability);
        }
        $this->assertSame([1], $this->imap->uids('INBOX'));
        $this->assertSame([], $this->imap->flagsOf('INBOX', 1));
        $this->assertSame([], $this->imap->commands('UID STORE'));
        $this->assertSame([], $this->imap->commands('UID EXPUNGE'));
    }

    public function test_capabilities_follow_the_server(): void {
        [$account] = $this->synced();
        $capabilities = $this->adapter()->capabilities($account);

        $this->assertTrue($capabilities->canMoveSafely);
        $this->assertFalse($capabilities->filesSentCopy);
    }

    public function test_set_flags_adds_and_removes(): void {
        [$account, $message] = $this->synced();
        $this->imap->changeFlags('INBOX', 1, ['\\Flagged']);

        $this->adapter()->setFlags($account, $message, true, false);

        $this->assertSame(['\\Seen'], $this->imap->flagsOf('INBOX', 1));
        $this->assertSame(['UID STORE 1 +FLAGS.SILENT (\\Seen)', 'UID STORE 1 -FLAGS.SILENT (\\Flagged)'], $this->imap->commands('UID STORE'));
    }

    public function test_set_flags_on_a_vanished_message_is_not_found(): void {
        [$account, $message] = $this->synced();
        $this->imap->expungeExternally('INBOX', 1);

        $this->expectException(MailMessageNotFoundException::class);
        $this->adapter()->setFlags($account, $message, true, null);
    }

    public function test_fetch_body_reads_parts_with_peek_and_lists_attachments(): void {
        $structure = ImapBodyPart::fromTokens([
            [['text', 'plain', ['charset', 'iso-8859-1'], null, null, 'quoted-printable', '12', '1'], ['text', 'html', ['charset', 'utf-8'], null, null, 'base64', '40', '1'], 'alternative', ['boundary', 'b2']],
            ['application', 'pdf', ['name', 'Angebot.pdf'], null, null, 'base64', '400', null, ['attachment', ['filename', 'Angebot.pdf']]],
            'mixed', ['boundary', 'b1'],
        ]);
        $this->imap->deliver('INBOX', FakeImapSession::mime('body@example.test'), [], null, $structure, [
            '1.1' => "Gr=FC=DFe\r\n",
            '1.2' => base64_encode('<p>Grüße</p>'),
            '2' => base64_encode(str_repeat('P', 300)),
        ]);
        $account = $this->account();
        app(MailSyncService::class)->syncAccount($account);
        $message = MailMessage::query()->where('mail_account_id', $account->id)->sole();
        $this->assertTrue($message->has_attachments);
        $this->imap->log = [];

        $body = $this->adapter()->fetchBody($account, $message);

        $this->assertSame('Grüße', trim((string) $body->text));
        $this->assertSame('<p>Grüße</p>', $body->html);
        $this->assertCount(1, $body->attachments);
        $this->assertSame('Angebot.pdf', $body->attachments[0]->filename);
        $this->assertSame('2', $body->attachments[0]->remoteId);
        $this->assertNull($body->attachments[0]->content);
        // Erst Struktur (mit Kopfzeilen), dann nur die Textteile — der Anhang bleibt auf dem Server.
        $this->assertSame(['UID FETCH 1 (UID BODY.PEEK[1.1] BODY.PEEK[1.2])'], $this->imap->commands('UID FETCH 1 (UID BODY'));
        $this->assertCount(2, $this->imap->commands('UID FETCH 1 (UID'));
        $this->assertSame([], $this->imap->flagsOf('INBOX', 1));

        $attachment = MailAttachment::factory()->create(['mail_message_id' => $message->id, 'remote_id' => '2', 'filename' => 'Angebot.pdf', 'mime' => 'application/pdf']);
        $this->assertSame(str_repeat('P', 300), $this->adapter()->fetchAttachment($account, $message, $attachment, 1000)->content);

        $this->expectException(MailContentTooLargeException::class);
        $this->adapter()->fetchAttachment($account, $message, $attachment, 100);
    }

    public function test_fetch_body_after_uidvalidity_change_is_not_found(): void {
        [$account, $message] = $this->synced();
        $this->imap->renumber('INBOX', 9, 40);

        $this->expectException(MailMessageNotFoundException::class);
        $this->adapter()->fetchBody($account, $message);
    }

    public function test_sent_copy_is_filed_once_with_seen(): void {
        [$account] = $this->synced();
        $mail = new OutgoingMail(new MailAddress('erika@example.test'), [new MailAddress('kunde@example.test')], 'Angebot', 'sent-1@example.test', textBody: 'Hallo');
        $mime = "Date: Thu, 17 Dec 2026 10:00:00 +0000\nFrom: erika@example.test\nTo: kunde@example.test\nSubject: Angebot\nMessage-ID: <sent-1@example.test>\n\nHallo\n";

        $this->adapter()->fileSentCopy($account, $mail, $mime);
        $this->adapter()->fileSentCopy($account, $mail, $mime);

        $this->assertSame([1], $this->imap->uids('Gesendet'));
        $this->assertSame(['\\Seen'], $this->imap->flagsOf('Gesendet', 1));
        $this->assertCount(1, $this->imap->commands('APPEND'));
        $this->assertStringContainsString("\r\n\r\nHallo\r\n", $this->imap->mailboxes['Gesendet']['messages'][1]['mime']);
    }

    public function test_sent_copy_without_sent_folder_is_refused(): void {
        $this->imap->mailboxes = [];
        $this->imap->mailbox('INBOX');
        $account = $this->account();
        app(MailSyncService::class)->syncAccount($account);
        $mail = new OutgoingMail(new MailAddress('erika@example.test'), [new MailAddress('kunde@example.test')], 'Angebot', 'sent-2@example.test');

        $this->expectException(MailCapabilityMissingException::class);
        $this->adapter()->fileSentCopy($account, $mail, "Subject: x\r\n\r\nx");
    }

    public function test_connection_test_reports_imap_and_smtp_without_throwing(): void {
        $account = $this->account();

        $result = $this->adapter()->testConnection($account);
        $this->assertFalse($result->ok);
        $this->assertSame('smtp_host_rejected', $result->errorCode, 'IMAP ok, SMTP-Ziel löst nicht auf');
        $this->assertTrue($result->capabilities?->canMoveSafely);

        $this->imap->openFailure = new ImapFailure(ImapFailure::AUTH, 'NO', 'AUTHENTICATIONFAILED');
        $this->assertSame('auth', $this->adapter()->testConnection($account)->errorCode);

        $this->imap->openFailure = new ImapFailure(ImapFailure::TLS);
        $this->assertSame('certificate', $this->adapter()->testConnection($account)->errorCode);
    }
}
