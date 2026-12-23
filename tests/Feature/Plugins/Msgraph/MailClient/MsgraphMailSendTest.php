<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MsgraphMailSendTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Plugins\Msgraph\MailClient;

use App\Enums\MailClient\{MailPriority, MailSendOutcome};
use App\Models\MailClient\MailAccount;
use App\Plugins\Msgraph\MailClient\MsgraphMailProviderAdapter;
use App\Services\MailClient\Dto\{MailAddress, OutgoingMail, RemoteAttachment, SendResult};
use App\Services\MailClient\Exceptions\MailRateLimitedException;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Response as Psr7Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Psr\Http\Message\RequestInterface;
use Tests\Support\FakePluginHttp;
use Tests\TestCase;

/**
 * Versand über Graph (MVP-2036): Entwurf → Anhänge → `send`, genau ein
 * Versuch, Ergebnis angenommen/abgewiesen/offen.
 */
final class MsgraphMailSendTest extends TestCase {
    use FakesGraphMailClient;
    use RefreshDatabase;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpGraphMailClient();
    }

    /** @param  list<RemoteAttachment>  $attachments */
    private function mail(string $from = 'anna@example.test', array $attachments = [], ?string $sourceRemoteId = null, ?string $inReplyTo = null): OutgoingMail {
        return new OutgoingMail(
            from: new MailAddress($from, 'Anna Beispiel'),
            to: [new MailAddress('berta@example.test', 'Berta Beispiel')],
            subject: 'Angebot',
            messageId: 'wd-123@example.test',
            textBody: 'Guten Tag',
            htmlBody: '<p>Guten Tag</p>',
            attachments: $attachments,
            inReplyTo: $inReplyTo,
            sourceRemoteId: $sourceRemoteId,
        );
    }

    private function send(MailAccount $account, OutgoingMail $mail): SendResult {
        return app(MsgraphMailProviderAdapter::class)->send($account, $mail);
    }

    /** @return list<array{0: string, 1: string, 2: mixed}> */
    private function draftRoute(string $mailbox = 'me'): array {
        return [['POST', 'v1.0/' . $mailbox . '/messages', FakePluginHttp::response(['id' => 'draft-1', 'internetMessageId' => '<wd-123@example.test>', 'isDraft' => true], 201)]];
    }

    public function test_accepted_after_draft_and_send(): void {
        $account = $this->graphAccount($this->orgUser());
        $this->fakeGraph([
            ['POST', 'me/messages/draft-1/send', FakePluginHttp::response(null, 202)],
            ...$this->draftRoute(),
        ]);

        $result = $this->send($account, $this->mail());

        $this->assertSame(MailSendOutcome::Accepted, $result->outcome);
        $this->assertSame('<wd-123@example.test>', $result->internetMessageId);
        $this->assertSame('draft-1', $result->providerMessageId);
        $draft = json_decode($this->graphRequestsMatching('POST', 'v1.0/me/messages')[0]['body'], true);
        $this->assertSame('<wd-123@example.test>', $draft['internetMessageId']);
        $this->assertSame(['contentType' => 'HTML', 'content' => '<p>Guten Tag</p>'], $draft['body']);
        $this->assertSame([['emailAddress' => ['address' => 'berta@example.test', 'name' => 'Berta Beispiel']]], $draft['toRecipients']);
        $this->assertArrayNotHasKey('from', $draft);
        $this->assertSame('normal', $draft['importance']);
        $this->assertFalse($draft['isReadReceiptRequested']);
        $this->assertCount(1, $this->graphRequestsMatching('POST', '/send'));
    }

    public function test_priority_and_read_receipt_reach_the_draft(): void {
        $account = $this->graphAccount($this->orgUser());
        $this->fakeGraph([
            ['POST', 'me/messages/draft-1/send', FakePluginHttp::response(null, 202)],
            ...$this->draftRoute(),
        ]);
        $base = $this->mail();
        $mail = new OutgoingMail(
            from: $base->from,
            to: $base->to,
            subject: $base->subject,
            messageId: $base->messageId,
            textBody: $base->textBody,
            htmlBody: $base->htmlBody,
            priority: MailPriority::High,
            requestReadReceipt: true,
        );

        $this->assertSame(MailSendOutcome::Accepted, $this->send($account, $mail)->outcome);

        $draft = json_decode($this->graphRequestsMatching('POST', 'v1.0/me/messages')[0]['body'], true);
        $this->assertSame('high', $draft['importance']);
        $this->assertTrue($draft['isReadReceiptRequested']);
    }

    public function test_shared_mailbox_sends_from_the_mailbox_address(): void {
        $account = $this->graphAccount($this->orgUser(), ['graph_mailbox_address' => 'team@example.test'], shared: true);
        $this->fakeGraph([
            ['POST', 'users/team@example.test/messages/draft-1/send', FakePluginHttp::response(null, 202)],
            ...$this->draftRoute('users/team@example.test'),
        ]);

        $result = $this->send($account, $this->mail('Team@Example.test'));

        $this->assertSame(MailSendOutcome::Accepted, $result->outcome);
        $draft = json_decode($this->graphRequestsMatching('POST', 'users/team@example.test/messages')[0]['body'], true);
        $this->assertSame(['address' => 'team@example.test', 'name' => 'Anna Beispiel'], $draft['from']['emailAddress']);
    }

    public function test_send_as_denied_is_rejected_with_code_and_draft_removed(): void {
        $account = $this->graphAccount($this->orgUser(), ['graph_mailbox_address' => 'team@example.test'], shared: true);
        $this->fakeGraph([
            ['POST', 'messages/draft-1/send', FakePluginHttp::response(['error' => ['code' => 'ErrorSendAsDenied', 'message' => 'denied']], 403)],
            ['DELETE', 'messages/draft-1', FakePluginHttp::response(null, 204)],
            ...$this->draftRoute('users/team@example.test'),
        ]);

        $result = $this->send($account, $this->mail('team@example.test'));

        $this->assertSame(MailSendOutcome::Rejected, $result->outcome);
        $this->assertSame('send_as_denied', $result->errorCode);
        $this->assertCount(1, $this->graphRequestsMatching('DELETE', 'messages/draft-1'));
    }

    public function test_invalid_recipient_is_rejected(): void {
        $account = $this->graphAccount($this->orgUser());
        $this->fakeGraph([
            ['POST', 'me/messages/draft-1/send', FakePluginHttp::response(['error' => ['code' => 'ErrorInvalidRecipients']], 400)],
            ['DELETE', 'me/messages/draft-1', FakePluginHttp::response(null, 204)],
            ...$this->draftRoute(),
        ]);

        $result = $this->send($account, $this->mail());

        $this->assertSame(MailSendOutcome::Rejected, $result->outcome);
        $this->assertSame('invalid_recipient', $result->errorCode);
    }

    public function test_server_error_after_handover_is_unknown_without_retry(): void {
        $account = $this->graphAccount($this->orgUser());
        $this->fakeGraph([
            ['POST', 'me/messages/draft-1/send', FakePluginHttp::response(['error' => ['code' => 'ServiceUnavailable']], 503, ['Retry-After' => '5'])],
            ...$this->draftRoute(),
        ]);

        $result = $this->send($account, $this->mail());

        $this->assertSame(MailSendOutcome::Unknown, $result->outcome);
        $this->assertSame('<wd-123@example.test>', $result->internetMessageId);
        $this->assertCount(1, $this->graphRequestsMatching('POST', '/send'));
        $this->assertSame([], $this->graphRequestsMatching('DELETE', 'draft-1'));
    }

    public function test_connection_abort_during_handover_is_unknown_without_retry(): void {
        $account = $this->graphAccount($this->orgUser());
        $this->fakeGraph([
            ['POST', 'me/messages/draft-1/send', static fn (RequestInterface $r): Psr7Response => throw new ConnectException('Verbindung abgebrochen', $r)],
            ...$this->draftRoute(),
        ]);

        $result = $this->send($account, $this->mail());

        $this->assertSame(MailSendOutcome::Unknown, $result->outcome);
        $this->assertCount(1, $this->graphRequestsMatching('POST', '/send'));
    }

    public function test_throttled_handover_is_not_sent_and_reports_retry_after(): void {
        $account = $this->graphAccount($this->orgUser());
        $this->fakeGraph([
            ['POST', 'me/messages/draft-1/send', FakePluginHttp::response(['error' => ['code' => 'ApplicationThrottled']], 429, ['Retry-After' => '30'])],
            ['DELETE', 'me/messages/draft-1', FakePluginHttp::response(null, 204)],
            ...$this->draftRoute(),
        ]);

        try {
            $this->send($account, $this->mail());
            $this->fail('Gedrosselte Übergabe muss als MailRateLimitedException enden.');
        } catch (MailRateLimitedException $e) {
            $this->assertSame(30, $e->retryAfterSeconds);
        }
        $this->assertCount(1, $this->graphRequestsMatching('POST', '/send'));
        $this->assertCount(1, $this->graphRequestsMatching('DELETE', 'draft-1'));
    }

    public function test_sender_other_than_the_mailbox_is_rejected_before_any_request(): void {
        $account = $this->graphAccount($this->orgUser());
        $http = $this->fakeGraph([]);

        $result = $this->send($account, $this->mail('fremd@example.test'));

        $this->assertSame(MailSendOutcome::Rejected, $result->outcome);
        $this->assertSame('from_mismatch', $result->errorCode);
        $http->assertNothingSent();
    }

    public function test_small_attachment_inline_and_large_attachment_via_upload_session(): void {
        $account = $this->graphAccount($this->orgUser());
        $large = str_repeat('A', 3 * 1024 * 1024);
        $uploads = [];
        $this->fakeGraph([
            ['POST', 'me/messages/draft-1/attachments/createUploadSession', ['uploadUrl' => 'https://outlook.office.com/api/v2.0/Users(\'x\')/Messages(\'draft-1\')/AttachmentSessions(\'s1\')?authtoken=geheim']],
            ['POST', 'me/messages/draft-1/attachments', FakePluginHttp::response(['id' => 'att-1'], 201)],
            ['POST', 'me/messages/draft-1/send', FakePluginHttp::response(null, 202)],
            ...$this->draftRoute(),
        ], [
            'outlook.office.com/*' => function (RequestInterface $request) use (&$uploads): Psr7Response {
                $uploads[] = ['range' => $request->getHeaderLine('Content-Range'), 'auth' => $request->getHeaderLine('Authorization'), 'size' => strlen((string) $request->getBody())];

                return FakePluginHttp::response(null, 201);
            },
        ]);

        $result = $this->send($account, $this->mail(attachments: [
            new RemoteAttachment('logo.png', mimeType: 'image/png', contentId: 'logo@example.test', isInline: true, content: 'PNG'),
            new RemoteAttachment('plan.pdf', mimeType: 'application/pdf', content: $large),
        ]));

        $this->assertSame(MailSendOutcome::Accepted, $result->outcome);
        $small = json_decode($this->graphRequestsMatching('POST', 'me/messages/draft-1/attachments')[0]['body'], true);
        $this->assertSame(['@odata.type' => '#microsoft.graph.fileAttachment', 'name' => 'logo.png', 'contentType' => 'image/png', 'contentBytes' => base64_encode('PNG'), 'isInline' => true, 'contentId' => 'logo@example.test'], $small);
        $session = json_decode($this->graphRequestsMatching('POST', 'createUploadSession')[0]['body'], true);
        $this->assertSame(3 * 1024 * 1024, $session['AttachmentItem']['size']);
        $this->assertSame([['range' => 'bytes 0-3145727/3145728', 'auth' => '', 'size' => 3145728]], $uploads);
    }

    public function test_reply_uses_reply_draft_so_exchange_keeps_the_thread(): void {
        $account = $this->graphAccount($this->orgUser());
        $this->fakeGraph([
            ['POST', 'me/messages/src-1/createReply', FakePluginHttp::response(['id' => 'reply-1', 'internetMessageId' => '<reply@example.test>'], 201)],
            ['PATCH', 'me/messages/reply-1', ['id' => 'reply-1', 'internetMessageId' => '<wd-123@example.test>']],
            ['POST', 'me/messages/reply-1/send', FakePluginHttp::response(null, 202)],
        ]);

        $result = $this->send($account, $this->mail(sourceRemoteId: 'src-1', inReplyTo: '<orig@example.test>'));

        $this->assertSame(MailSendOutcome::Accepted, $result->outcome);
        $this->assertSame('reply-1', $result->providerMessageId);
        $this->assertSame('<wd-123@example.test>', $result->internetMessageId);
        $patch = json_decode($this->graphRequestsMatching('PATCH', 'me/messages/reply-1')[0]['body'], true);
        $this->assertSame('Angebot', $patch['subject']);
        $this->assertSame([], $this->graphRequestsMatching('POST', 'v1.0/me/messages?'));
    }

    public function test_sent_copy_is_left_to_graph(): void {
        $account = $this->graphAccount($this->orgUser());
        $http = $this->fakeGraph([]);
        $adapter = app(MsgraphMailProviderAdapter::class);

        $this->assertTrue($adapter->capabilities($account)->filesSentCopy);
        $this->assertTrue($adapter->capabilities($account)->canMoveSafely);
        $adapter->fileSentCopy($account, $this->mail(), "Subject: x\r\n\r\nx");
        $http->assertNothingSent();
    }
}
