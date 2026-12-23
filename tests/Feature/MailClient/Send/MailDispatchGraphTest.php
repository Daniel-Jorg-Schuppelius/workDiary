<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailDispatchGraphTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\MailClient\Send;

use App\Enums\MailClient\{MailDispatchStatus, MailFolderRole, MailSentCopyStatus};
use App\Models\MailClient\{MailDispatch, MailDraft, MailFolder, MailMessage};
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Response as Psr7Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Psr\Http\Message\RequestInterface;
use Tests\Feature\Plugins\Msgraph\MailClient\FakesGraphMailClient;
use Tests\Support\FakePluginHttp;
use Tests\TestCase;

/**
 * Versand über Microsoft Graph aus Sicht des Auftrags (MVP-2041): fehlt das
 * Senden-als-Recht beim Anbieter, ist der Auftrag abgewiesen; bricht die
 * Verbindung nach der Übergabe ab, ist er ungeklärt und wird über den
 * Gesendet-Ordner geklärt. Graph legt die Kopie selbst ab.
 */
final class MailDispatchGraphTest extends TestCase {
    use FakesGraphMailClient;
    use RefreshDatabase;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpGraphMailClient();
    }

    /** @return list<array{0: string, 1: string, 2: mixed}> */
    private static function draftRoute(): array {
        return [['POST', 'v1.0/users/team@example.test/messages', static fn (RequestInterface $r): Psr7Response => FakePluginHttp::response(
            ['id' => 'draft-1', 'internetMessageId' => json_decode((string) $r->getBody(), true)['internetMessageId'] ?? null, 'isDraft' => true],
            201,
        )]];
    }

    public function test_send_as_without_right_is_rejected(): void {
        $anna = $this->orgUser();
        $account = $this->graphAccount($anna, ['graph_mailbox_address' => 'team@example.test'], shared: true);
        $draft = MailDraft::factory()->create(['mail_account_id' => $account->id, 'author_user_id' => $anna->id]);
        $this->fakeGraph([
            ['POST', 'messages/draft-1/send', FakePluginHttp::response(['error' => ['code' => 'ErrorSendAsDenied', 'message' => 'denied']], 403)],
            ['DELETE', 'messages/draft-1', FakePluginHttp::response(null, 204)],
            ...self::draftRoute(),
        ]);

        $response = $this->actingAs($anna)->postJson(route('mailclient.drafts.send', ['draft' => $draft->sqid]), [
            'version' => 1,
            'idempotency_key' => (string) Str::uuid(),
        ])->assertCreated();

        $response->assertJsonPath('status', 'rejected');
        $this->assertSame(__('mailclient_send.flash.rejected', ['reason' => __('mailclient_send.error.send_as_denied')]), $response->json('message'));
        $dispatch = MailDispatch::query()->withoutGlobalScopes()->sole();
        $this->assertSame(MailDispatchStatus::Rejected, $dispatch->status);
        $this->assertSame('send_as_denied', $dispatch->error_code);
        $this->assertCount(1, $this->graphRequestsMatching('POST', '/send'));
        $this->assertNotNull(MailDraft::query()->withoutGlobalScopes()->find($draft->id));
    }

    public function test_connection_abort_after_handover_is_unknown_and_cleared_by_the_sent_folder(): void {
        $anna = $this->orgUser();
        $account = $this->graphAccount($anna, ['graph_mailbox_address' => 'team@example.test'], shared: true);
        $draft = MailDraft::factory()->create(['mail_account_id' => $account->id, 'author_user_id' => $anna->id]);
        $this->fakeGraph([
            ['POST', 'messages/draft-1/send', static fn (RequestInterface $r): Psr7Response => throw new ConnectException('Zeitüberschreitung', $r)],
            ...self::draftRoute(),
        ]);

        $this->actingAs($anna)->postJson(route('mailclient.drafts.send', ['draft' => $draft->sqid]), [
            'version' => 1,
            'idempotency_key' => (string) Str::uuid(),
        ])->assertCreated()->assertJsonPath('status', 'unknown');

        $dispatch = MailDispatch::query()->withoutGlobalScopes()->sole();
        $this->assertSame(MailDispatchStatus::Unknown, $dispatch->status);
        $this->assertSame('transport', $dispatch->error_code);
        $this->assertSame(MailSentCopyStatus::NotNeeded, $dispatch->sent_copy_status);
        $this->assertNull($dispatch->sent_mime_path);
        $this->assertCount(1, $this->graphRequestsMatching('POST', '/send'));

        // Der nächste Abgleich findet die Mail in „Gesendete Elemente“.
        $sent = MailFolder::factory()->create(['mail_account_id' => $account->id, 'role' => MailFolderRole::Sent, 'remote_id' => 'sentitems']);
        MailMessage::factory()->create(['mail_folder_id' => $sent->id, 'internet_message_id' => $dispatch->internet_message_id]);
        $this->artisan('mailclient:sent-copies')->assertSuccessful();

        $this->assertSame(MailDispatchStatus::Accepted, $dispatch->refresh()->status);
        $this->assertCount(1, $this->graphRequestsMatching('POST', '/send'));
        $this->assertNull(MailDraft::query()->withoutGlobalScopes()->find($draft->id));
    }
}
