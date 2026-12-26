<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : GraphInvitationTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\MailClient\Invitations;

use App\Models\Calendar\Event;
use App\Models\MailClient\{MailAccount, MailFolder, MailMessage, MailMessageBody, MailMessageInvitation};
use App\Models\Platform\User;
use App\Services\MailClient\Invitations\MailInvitationReader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Psr\Http\Message\RequestInterface;
use Tests\Feature\Plugins\Msgraph\MailClient\FakesGraphMailClient;
use Tests\Support\FakePluginHttp;
use Tests\TestCase;

/**
 * Einladung über Graph (MVP-2085): eine `eventMessage` trägt den
 * Kalenderteil nur im MIME (`/$value`); gelesen mit dem Lesezugriff des
 * Postfachs, einmal je Nachricht. Andere Nachrichten kosten nur die Typabfrage.
 */
final class GraphInvitationTest extends TestCase {
    use FakesGraphMailClient;
    use InvitationFixtures;
    use RefreshDatabase;

    private User $anna;

    private MailAccount $account;

    private MailFolder $inbox;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpGraphMailClient();
        $this->anna = $this->orgUser(['name' => 'Anna Beispiel', 'email' => 'anna@example.test']);
        $this->account = $this->graphAccount($this->anna);
        $this->inbox = MailFolder::factory()->create(['mail_account_id' => $this->account->id, 'remote_id' => 'inbox-id']);
    }

    private function message(string $remoteId): MailMessage {
        return MailMessage::factory()->create(['mail_folder_id' => $this->inbox->id, 'remote_id' => $remoteId, 'from_address' => 'berta@example.test']);
    }

    private static function mime(string $calendar): string {
        return "From: Berta Beispiel <berta@example.test>\r\nTo: anna@example.test\r\nSubject: Einladung\r\nMIME-Version: 1.0\r\n"
            . "Content-Type: multipart/alternative; boundary=\"b1\"\r\n\r\n"
            . "--b1\r\nContent-Type: text/plain; charset=utf-8\r\n\r\nEinladung\r\n"
            . "--b1\r\nContent-Type: text/calendar; charset=utf-8; method=REQUEST\r\nContent-Transfer-Encoding: base64\r\n\r\n"
            . chunk_split(base64_encode($calendar)) . "--b1--\r\n";
    }

    /** @return list<array{0: string, 1: string, 2: mixed}> */
    private function routes(string $calendar): array {
        return [
            ['GET', 'me/messages/m1/$value', FakePluginHttp::response(self::mime($calendar), 200, ['Content-Type' => 'message/rfc822'])],
            ['GET', 'me/messages/m1/attachments', ['value' => []]],
            ['GET', 'me/messages/m1?', static function (RequestInterface $request) {
                $url = urldecode((string) $request->getUri());
                if (str_contains($url, '$select=body')) {
                    return FakePluginHttp::response(['body' => ['contentType' => 'text', 'content' => 'Einladung']]);
                }

                return FakePluginHttp::response(['@odata.type' => '#microsoft.graph.eventMessageRequest', 'id' => 'm1']);
            }],
            ['GET', 'me/messages/m2?', ['@odata.type' => '#microsoft.graph.message', 'id' => 'm2']],
            ['GET', 'me/messages/m2/attachments', ['value' => []]],
        ];
    }

    public function test_event_message_is_read_from_mime_once(): void {
        $this->fakeGraph($this->routes(self::ics('REQUEST', self::vevent())));
        $message = $this->message('m1');
        $reader = app(MailInvitationReader::class);

        $invitation = $reader->forMessage($message);
        $this->assertNotNull($invitation);
        $this->assertSame('besprechung-1@example.test', $invitation->uid);
        $this->assertSame('berta@example.test', $invitation->organizer);
        $this->assertCount(1, $this->graphRequestsMatching('GET', 'me/messages/m1/$value'));
        $this->assertCount(1, $this->graphRequestsMatching('GET', '$select=id'));

        $this->assertNotNull($reader->forMessage($message));
        $this->assertCount(1, $this->graphRequestsMatching('GET', 'me/messages/m1/$value'));
        $this->assertSame('REQUEST', MailMessageInvitation::query()->withoutGlobalScopes()->sole()->method);
        // Nur lesende Aufrufe, keine Kalenderberechtigung.
        $this->assertSame([], array_filter($this->graphRequests, static fn (array $r): bool => $r['method'] !== 'GET' || str_contains($r['url'], '/events') || str_contains($r['url'], '/calendar')));
    }

    public function test_plain_message_costs_only_the_type_query(): void {
        $this->fakeGraph($this->routes(self::ics('REQUEST', self::vevent())));
        $message = $this->message('m2');
        MailMessageBody::factory()->create(['mail_message_id' => $message->id]);

        $this->assertNull(app(MailInvitationReader::class)->forMessage($message));
        $this->assertSame([], $this->graphRequestsMatching('GET', 'me/messages/m2/$value'));
        $this->assertNull(MailMessageInvitation::query()->withoutGlobalScopes()->sole()->calendar);

        $this->assertNull(app(MailInvitationReader::class)->forMessage($message));
        $this->assertCount(1, $this->graphRequestsMatching('GET', 'me/messages/m2?'));
    }

    public function test_graph_error_is_not_remembered(): void {
        $this->fakeGraph([['GET', 'me/messages/m1?', FakePluginHttp::response(['error' => ['code' => 'ServiceUnavailable']], 503)]]);
        $message = $this->message('m1');

        $this->assertNull(app(MailInvitationReader::class)->forMessage($message));
        $this->assertSame(0, MailMessageInvitation::query()->withoutGlobalScopes()->count());
    }

    public function test_answer_on_a_graph_mail_creates_the_event(): void {
        $this->fakeGraph($this->routes(self::ics('REQUEST', self::vevent())));
        $message = $this->message('m1');

        $this->actingAs($this->anna)->post(route('mailclient.messages.invitation.store', ['message' => $message, 'response' => 'accepted']), [
            'send_reply' => '0',
            'idempotency_key' => (string) Str::uuid(),
        ])->assertSessionHas('success');

        $this->assertSame('Abstimmung Projekt', Event::query()->withoutGlobalScopes()->sole()->title);
    }
}
