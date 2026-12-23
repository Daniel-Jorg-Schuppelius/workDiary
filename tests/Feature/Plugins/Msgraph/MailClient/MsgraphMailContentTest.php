<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MsgraphMailContentTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Plugins\Msgraph\MailClient;

use App\Models\MailClient\{MailAccount, MailAttachment, MailFolder, MailMessage};
use App\Plugins\Msgraph\MailClient\MsgraphMailProviderAdapter;
use App\Services\MailClient\Exceptions\{MailAuthException, MailContentTooLargeException, MailMessageNotFoundException, MailProviderUnavailableException, MailRateLimitedException};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakePluginHttp;
use Tests\TestCase;

/**
 * Inhalt und Aktionen über Graph (MVP-2036): Text, Anhänge, Merker,
 * Verbindungstest und die Abbildung der Graph-Fehler.
 */
final class MsgraphMailContentTest extends TestCase {
    use FakesGraphMailClient;
    use RefreshDatabase;

    private MailAccount $account;

    private MailMessage $message;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpGraphMailClient();
        $this->account = $this->graphAccount($this->orgUser());
        $folder = MailFolder::factory()->create(['mail_account_id' => $this->account->id, 'remote_id' => 'inbox-id']);
        $this->message = MailMessage::factory()->create(['mail_folder_id' => $folder->id, 'remote_id' => 'm1', 'has_attachments' => true]);
    }

    private function adapter(): MsgraphMailProviderAdapter {
        return app(MsgraphMailProviderAdapter::class);
    }

    public function test_body_with_text_html_attachment_list_and_inline_content_id(): void {
        $this->fakeGraph([
            ['GET', 'me/messages/m1/attachments/a2', ['@odata.type' => '#microsoft.graph.fileAttachment', 'id' => 'a2', 'contentId' => 'logo@example.test', 'contentBytes' => 'UE5H']],
            ['GET', 'me/messages/m1/attachments?', ['value' => [
                ['@odata.type' => '#microsoft.graph.fileAttachment', 'id' => 'a1', 'name' => 'plan.pdf', 'contentType' => 'application/pdf', 'size' => 2048, 'isInline' => false],
                ['@odata.type' => '#microsoft.graph.fileAttachment', 'id' => 'a2', 'name' => 'logo.png', 'contentType' => 'image/png', 'size' => 120, 'isInline' => true],
                ['@odata.type' => '#microsoft.graph.referenceAttachment', 'id' => 'a3', 'name' => 'Freigabe', 'contentType' => null, 'size' => 0, 'isInline' => false],
            ]]],
            ['GET', 'me/messages/m1?', function ($request) {
                $text = str_contains($request->getHeaderLine('Prefer'), 'outlook.body-content-type="text"');

                return FakePluginHttp::response(['body' => $text ? ['contentType' => 'text', 'content' => 'Guten Tag'] : ['contentType' => 'html', 'content' => '<p>Guten Tag <img src="cid:logo@example.test"></p>']]);
            }],
        ]);

        $body = $this->adapter()->fetchBody($this->account, $this->message);

        $this->assertSame('Guten Tag', $body->text);
        $this->assertStringContainsString('cid:logo@example.test', (string) $body->html);
        $this->assertCount(2, $body->attachments);
        [$pdf, $logo] = $body->attachments;
        $this->assertSame(['plan.pdf', 'a1', 'application/pdf', 2048, null, false, null], [$pdf->filename, $pdf->remoteId, $pdf->mimeType, $pdf->sizeBytes, $pdf->contentId, $pdf->isInline, $pdf->content]);
        $this->assertSame(['logo.png', 'logo@example.test', true], [$logo->filename, $logo->contentId, $logo->isInline]);
        // Lesen ändert keine Merker.
        $this->assertSame([], array_filter($this->graphRequests, static fn (array $r): bool => $r['method'] !== 'GET'));
    }

    public function test_attachment_is_streamed_and_size_is_enforced(): void {
        $attachment = MailAttachment::factory()->create(['mail_message_id' => $this->message->id, 'remote_id' => 'a1', 'size_bytes' => 20]);
        $this->fakeGraph([['GET', 'me/messages/m1/attachments/a1/$value', FakePluginHttp::response('%PDF-1.7 Inhalt', 200, ['Content-Type' => 'application/pdf'])]]);

        $content = $this->adapter()->fetchAttachment($this->account, $this->message, $attachment, 1024);
        $this->assertSame('%PDF-1.7 Inhalt', $content->content);
        $this->assertSame('unterlagen.pdf', $content->filename);

        // Die gespeicherte Größe reicht schon zum Abweisen.
        try {
            $this->adapter()->fetchAttachment($this->account, $this->message, $attachment, 10);
            $this->fail('Zu großer Anhang muss abgewiesen werden.');
        } catch (MailContentTooLargeException) {
            $this->assertCount(1, $this->graphRequests);
        }

        // Ohne bekannte Größe bricht das Lesen an der Grenze ab.
        $attachment->forceFill(['size_bytes' => null])->save();
        $this->expectException(MailContentTooLargeException::class);
        $this->adapter()->fetchAttachment($this->account, $this->message, $attachment, 5);
    }

    public function test_flags_are_patched_and_untouched_flags_are_left_out(): void {
        $this->fakeGraph([['PATCH', 'me/messages/m1', ['id' => 'm1']]]);

        $this->adapter()->setFlags($this->account, $this->message, true, null);
        $this->adapter()->setFlags($this->account, $this->message, null, true);
        $this->adapter()->setFlags($this->account, $this->message, null, null);

        $bodies = array_map(static fn (array $r): mixed => json_decode($r['body'], true), $this->graphRequestsMatching('PATCH', 'me/messages/m1'));
        $this->assertSame([['isRead' => true], ['flag' => ['flagStatus' => 'flagged']]], $bodies);
    }

    public function test_connection_test_reports_codes_and_never_throws(): void {
        $this->fakeGraph([['GET', 'me/mailFolders/inbox', ['id' => 'inbox-id']]]);
        $ok = $this->adapter()->testConnection($this->account);
        $this->assertTrue($ok->ok);
        $this->assertTrue($ok->capabilities?->canMoveSafely);

        // Nach 401 versucht das Toolkit einmal zu erneuern; Microsoft lehnt ab.
        $this->fakeTokenEndpoint([self::tokenResponse(['error' => 'invalid_grant'], 400)]);
        $this->fakeGraph([['GET', 'me/mailFolders/inbox', FakePluginHttp::response(['error' => ['code' => 'InvalidAuthenticationToken']], 401)]]);
        $this->assertSame('auth', $this->adapter()->testConnection($this->account)->errorCode);
        $this->assertSame(1, $this->tokenCalls);

        $shared = $this->graphAccount($this->orgUser(), ['graph_mailbox_address' => 'team@example.test'], shared: true);
        $this->fakeGraph([['GET', 'users/team@example.test/mailFolders/inbox', FakePluginHttp::response(['error' => ['code' => 'ErrorAccessDenied']], 403)]]);
        $this->assertSame('access_denied', $this->adapter()->testConnection($shared)->errorCode);

        $this->fakeGraph([['GET', 'me/mailFolders/inbox', FakePluginHttp::response(['error' => ['code' => 'ApplicationThrottled']], 429, ['Retry-After' => '10'])]]);
        $this->assertSame('rate_limited', $this->adapter()->testConnection($this->account)->errorCode);

        $this->account->forceFill(['oauth_access_token' => null, 'oauth_refresh_token' => null])->save();
        $this->assertSame('auth', $this->adapter()->testConnection($this->account)->errorCode);
    }

    public function test_graph_errors_map_to_the_contract(): void {
        $cases = [
            [FakePluginHttp::response(['error' => ['code' => 'InvalidAuthenticationToken']], 401), MailAuthException::class],
            [FakePluginHttp::response(['error' => ['code' => 'ErrorAccessDenied']], 403), MailAuthException::class],
            [FakePluginHttp::response(['error' => ['code' => 'ErrorItemNotFound']], 404), MailMessageNotFoundException::class],
            [FakePluginHttp::response(['error' => ['code' => 'ApplicationThrottled']], 429, ['Retry-After' => '7']), MailRateLimitedException::class],
            [FakePluginHttp::response(['error' => ['code' => 'ServiceUnavailable']], 503, ['Retry-After' => '3']), MailRateLimitedException::class],
            [FakePluginHttp::response(['error' => ['code' => 'InternalServerError']], 500), MailProviderUnavailableException::class],
        ];
        foreach ($cases as [$response, $expected]) {
            $this->fakeTokenEndpoint([self::tokenResponse(['error' => 'invalid_grant'], 400)]);
            $this->fakeGraph([['PATCH', 'me/messages/m1', $response]]);
            try {
                $this->adapter()->setFlags($this->account, $this->message, true, null);
                $this->fail('Erwartet: ' . $expected);
            } catch (\Throwable $e) {
                $this->assertInstanceOf($expected, $e, $response->getStatusCode() . ': ' . $e->getMessage());
                $this->assertStringNotContainsString('access-1', $e->getMessage());
            }
        }
    }
}
