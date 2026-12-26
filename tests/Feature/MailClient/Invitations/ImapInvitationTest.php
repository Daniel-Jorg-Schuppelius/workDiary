<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ImapInvitationTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\MailClient\Invitations;

use App\Models\Calendar\Event;
use App\Models\MailClient\{MailAccount, MailMessage, MailMessageInvitation};
use App\Services\Mail\Security\Contracts\HostResolver;
use App\Services\MailClient\Imap\Dto\ImapBodyPart;
use App\Services\MailClient\Imap\ImapMailProviderAdapter;
use App\Services\MailClient\MailSyncService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\WithOrganization;
use Tests\Support\MailClient\FakeImapSession;
use Tests\TestCase;

/**
 * Einladung über IMAP (MVP-2085): der `text/calendar`-Teil aus
 * multipart/alternative kommt über den Anhangsweg des Adapters; ohne Netz.
 */
final class ImapInvitationTest extends TestCase {
    use InvitationFixtures;
    use RefreshDatabase;
    use WithOrganization;

    private FakeImapSession $imap;

    protected function setUp(): void {
        parent::setUp();
        Carbon::setTestNow('2026-12-18 09:00:00');
        $this->setUpOrganization();
        $this->app->instance(HostResolver::class, new class implements HostResolver {
            public function resolve(string $host): array {
                return [];
            }
        });
        $this->imap = FakeImapSession::register()->mailbox('INBOX');
    }

    public function test_calendar_part_of_an_imap_mail_is_answered_into_the_calendar(): void {
        $anna = $this->orgUser(['name' => 'Anna Beispiel', 'email' => 'anna@example.test']);
        $account = MailAccount::factory()->personalOf($anna)->create([
            'provider' => ImapMailProviderAdapter::KEY,
            'email_address' => 'anna@example.test',
            'imap_host' => 'imap.example.test',
            'imap_port' => 993,
            'imap_encryption' => 'ssl',
            'smtp_host' => 'smtp.example.test',
            'smtp_port' => 465,
            'smtp_encryption' => 'ssl',
            'username' => 'anna@example.test',
            'password' => 'geheim',
        ]);
        $calendar = self::ics('REQUEST', self::vevent(['location' => 'Raum Nord', 'extra' => ['URL:https://zoom.us/j/123456']]));
        $structure = ImapBodyPart::fromTokens([
            ['text', 'plain', ['charset', 'utf-8'], null, null, '7bit', '9', '1'],
            ['text', 'calendar', ['charset', 'utf-8', 'method', 'REQUEST'], null, null, 'base64', (string) strlen(base64_encode($calendar)), '3'],
            'alternative', ['boundary', 'b1'],
        ]);
        $this->imap->deliver('INBOX', FakeImapSession::mime('einladung@example.test', 'Einladung'), [], null, $structure, [
            '1' => "Einladung\r\n",
            '2' => base64_encode($calendar),
        ]);
        app(MailSyncService::class)->syncAccount($account);
        $message = MailMessage::query()->where('mail_account_id', $account->id)->sole();

        $html = (string) $this->actingAs($anna)->get(route('mailclient.messages.show', $message))->assertOk()->getContent();
        $this->assertStringContainsString('data-mail-invitation-panel', $html);
        $this->assertStringContainsString('data-mail-invitation-online="zoom"', $html);
        $this->assertSame('REQUEST', MailMessageInvitation::query()->withoutGlobalScopes()->sole()->method);

        // Organisator laut Kalenderteil; der Absender der Test-Mail ist ein anderer.
        $this->assertStringContainsString('data-mail-invitation-sender-mismatch', $html);
        $this->actingAs($anna)->post(route('mailclient.messages.invitation.store', ['message' => $message, 'response' => 'accepted']), [
            'send_reply' => '0',
            'idempotency_key' => (string) Str::uuid(),
        ])->assertSessionHas('success');

        $event = Event::query()->withoutGlobalScopes()->sole();
        $this->assertSame('Abstimmung Projekt', $event->title);
        $this->assertSame('2027-01-05 09:00:00', $event->started_at->utc()->format('Y-m-d H:i:s'));
        $this->assertTrue($event->participants()->whereKey($anna->id)->exists());
    }
}
