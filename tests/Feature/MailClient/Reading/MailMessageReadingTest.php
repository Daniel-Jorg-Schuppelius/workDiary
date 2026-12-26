<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailMessageReadingTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\MailClient\Reading;

use App\Enums\MailClient\{MailAccountStatus, MailFolderRole};
use App\Http\Controllers\Attachments\MailAttachmentController;
use App\Http\Controllers\MailClient\MailMessageBodyController;
use App\Models\MailClient\{MailAccount, MailAccountMember, MailAttachment, MailFolder, MailMessage, MailMessageBody, MailMessageInvitation};
use App\Models\Platform\{Organization, User};
use App\Services\MailClient\Dto\{RemoteAttachment, RemoteMessageBody};
use App\Services\MailClient\Exceptions\{MailContentTooLargeException, MailMessageNotFoundException, MailProviderUnavailableException};
use App\Services\MailClient\MailErrorText;
use App\Services\MailClient\Reading\{MailReader, MailReading};
use Illuminate\Cache\Events\KeyWritten;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\{DB, Event, Log};
use Tests\Concerns\WithOrganization;
use Tests\Support\MailFiles;
use Tests\TestCase;

/**
 * Lesen (MVP-2039): Text beim ersten Öffnen vom Anbieter, danach aus dem
 * Zwischenspeicher; HTML nur abgeschottet; Fehler des Anbieters sichtbar,
 * entfernte Nachrichten markiert; zusammengehörige Nachrichten über
 * Antwortbezüge; nichts vom Inhalt in Audit, Log oder Cache.
 */
final class MailMessageReadingTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private const string HTML = '<html><head><meta http-equiv="refresh" content="0;url=https://umleitung.example.test/"><script>alert(1)</script></head>'
        . '<body><p>Sehr geehrte Frau Muster, anbei das Angebot.</p>'
        . '<img src="cid:logo@beispiel.test" alt="Logo">'
        . '<img src="https://tracker.example.test/pixel.gif?u=1" width="1" height="1">'
        . '<a href="https://fremd.example.test/angebot">Angebot ansehen</a>'
        . '<form action="https://fremd.example.test/form"><input name="x"></form></body></html>';

    private ScriptedReadingMailProvider $provider;

    protected function setUp(): void {
        parent::setUp();
        Carbon::setTestNow('2026-12-18 10:00:00');
        $this->setUpOrganization();
        $this->provider = ScriptedReadingMailProvider::register();
    }

    /** @param  array<string, mixed>  $attributes */
    private function messageOf(User $owner, array $attributes = [], ?MailAccount $account = null): MailMessage {
        $account ??= MailAccount::factory()->personalOf($owner)->create(['name' => 'Annas Postfach']);
        $folder = MailFolder::query()->withoutGlobalScopes()->where('mail_account_id', $account->id)->where('role', MailFolderRole::Inbox->value)->first()
            ?? MailFolder::factory()->create(['mail_account_id' => $account->id, 'role' => MailFolderRole::Inbox]);

        return MailMessage::factory()->create($attributes + [
            'mail_folder_id' => $folder->id,
            'subject' => 'Angebot Dachsanierung',
            'snippet' => 'Sehr geehrte Frau Muster, anbei das Angebot.',
            'has_attachments' => true,
        ]);
    }

    public function test_first_open_loads_text_and_attachments_then_reads_from_the_cache(): void {
        $anna = $this->orgUser();
        $message = $this->messageOf($anna);
        $this->provider->body = new RemoteMessageBody("Guten Tag,\r\nhier das vertrauliche Angebot.", null, [
            new RemoteAttachment('../../angebot.pdf', '2', 'application/pdf; name="angebot.pdf"', 4096),
            new RemoteAttachment('logo.png', '3', 'image/png', 70, '<Logo@Beispiel.test>', true),
            new RemoteAttachment('ohne-kennung.txt', null, 'text/plain', 10),
        ]);

        $this->actingAs($anna)->get(route('mailclient.messages.show', $message))
            ->assertOk()
            ->assertSee('hier das vertrauliche Angebot.')
            ->assertSee('angebot.pdf')
            ->assertDontSee('ohne-kennung.txt')
            ->assertDontSee('data-mail-frame', false);
        $this->actingAs($anna)->get(route('mailclient.messages.show', $message))->assertOk()->assertSee('hier das vertrauliche Angebot.');

        $this->assertSame(1, $this->provider->bodyCalls, 'zweites Öffnen aus dem Zwischenspeicher');
        $this->assertSame([['read' => true, 'flagged' => null]], $this->provider->flagCalls, 'erstes Öffnen markiert beim Anbieter gelesen, das zweite nicht mehr');
        $this->assertTrue((bool) $message->fresh()?->is_read);

        $raw = DB::table('mail_message_bodies')->where('mail_message_id', $message->id)->first();
        $this->assertNotNull($raw);
        $this->assertStringNotContainsString('vertrauliche', (string) $raw->body_text, 'verschlüsselt abgelegt');
        $this->assertSame(strlen("Guten Tag,\nhier das vertrauliche Angebot."), (int) $raw->size_bytes);

        $attachments = MailAttachment::query()->where('mail_message_id', $message->id)->orderBy('remote_id')->get();
        $this->assertSame(['2', '3'], $attachments->pluck('remote_id')->all());
        $this->assertSame('angebot.pdf', $attachments[0]->filename, 'nie ein Pfad im Namen');
        $this->assertSame('application/pdf', $attachments[0]->mime);
        $this->assertSame('Logo@Beispiel.test', $attachments[1]->content_id);
        $this->assertTrue($attachments[1]->is_inline);
    }

    public function test_opening_stays_unread_when_the_provider_refuses_the_flag(): void {
        $anna = $this->orgUser();
        $message = $this->messageOf($anna);
        $this->provider->body = new RemoteMessageBody('Kurzer Text.', null, []);
        $this->provider->flagFailure = new MailProviderUnavailableException('IMAP server unavailable.');

        $this->actingAs($anna)->get(route('mailclient.messages.show', $message))->assertOk()->assertSee('Kurzer Text.');

        $this->assertFalse((bool) $message->fresh()?->is_read, 'ohne Bestätigung des Anbieters keine Annahme');
    }

    public function test_html_is_never_set_into_the_page_and_the_frame_is_isolated(): void {
        $anna = $this->orgUser();
        $message = $this->messageOf($anna);
        $this->provider->body = new RemoteMessageBody(null, self::HTML, [
            new RemoteAttachment('logo.png', '3', 'image/png', 70, 'logo@beispiel.test', true),
        ]);
        $this->provider->contents['3'] = (string) base64_decode(MailFiles::PNG_BASE64, true);

        $page = (string) $this->actingAs($anna)->get(route('mailclient.messages.show', $message))
            ->assertOk()
            ->assertSee(__('mailclient_reading.body.html_hint'))
            ->assertSee(__('mailclient_reading.body.show_text'))
            ->getContent();
        if (preg_match('#<iframe sandbox="" src="([^"]+)"#', $page, $frame) !== 1) {
            $this->fail('iframe mit leerem sandbox fehlt');
        }
        $this->assertStringNotContainsString('allow-', $page);
        $this->assertStringNotContainsString('tracker.example.test', $page, 'das HTML steht nie in der Seite');
        $this->assertStringNotContainsString('alert(1)', $page);

        $response = $this->actingAs($anna)->get(html_entity_decode($frame[1]))
            ->assertOk()
            ->assertHeader('Content-Type', 'text/html; charset=UTF-8')
            ->assertHeader('Content-Security-Policy', MailAttachmentController::FRAME_CSP)
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'no-referrer');
        $body = (string) $response->getContent();

        $this->assertStringNotContainsString('<script', $body);
        $this->assertStringNotContainsString('umleitung.example.test', $body);
        $this->assertStringContainsString('src="data:image/png;base64,' . MailFiles::PNG_BASE64 . '"', $body, 'CID-Bild eingebettet');
        $this->assertStringNotContainsString('cid:logo', $body);
        // Trackingbild, fremder Link und Formular bleiben im Markup; CSP (nur data:-Bilder, keine Formulare) und sandbox sperren sie.
        $this->assertStringContainsString('https://tracker.example.test/pixel.gif', $body);
        $this->assertStringContainsString("img-src data:;", MailAttachmentController::FRAME_CSP);
        $this->assertStringContainsString("form-action 'none'", MailAttachmentController::FRAME_CSP);
        $this->assertStringStartsWith('sandbox;', MailAttachmentController::FRAME_CSP);

        // Das CID-Bild wurde beim Anbieter mit Grenze geholt, Fremdbilder nie.
        $this->assertSame([['remote_id' => '3', 'max' => 2 * 1024 * 1024]], $this->provider->attachmentCalls);
    }

    public function test_text_only_switch_shows_the_stored_text(): void {
        $anna = $this->orgUser();
        $message = $this->messageOf($anna);
        $this->provider->body = new RemoteMessageBody(null, '<p>Nur <b>formatiert</b> geliefert</p>');

        $this->actingAs($anna)->get(route('mailclient.messages.show', [$message, 'ansicht' => 'text']))
            ->assertOk()
            ->assertSee('Nur formatiert geliefert')
            ->assertSee(__('mailclient_reading.body.show_html'))
            ->assertDontSee('data-mail-frame', false);
    }

    public function test_broken_mime_shows_the_failure_or_the_partial_content(): void {
        $anna = $this->orgUser();
        $broken = $this->messageOf($anna);
        // Wie der IMAP-Adapter ohne BODYSTRUCTURE.
        $this->provider->body = new MailProviderUnavailableException('IMAP server sent no BODYSTRUCTURE.');

        $this->actingAs($anna)->get(route('mailclient.messages.show', $broken))
            ->assertOk()
            ->assertSee(__('mailclient_reading.body.unavailable'))
            ->assertSee(MailErrorText::forSync('unavailable'))
            ->assertSee('Sehr geehrte Frau Muster, anbei das Angebot.')
            ->assertDontSee('BODYSTRUCTURE');
        $this->assertNull(MailMessageBody::query()->where('mail_message_id', $broken->id)->first(), 'nichts abgelegt, das nächste Öffnen versucht es erneut');

        $partial = $this->messageOf($anna);
        $this->provider->body = new RemoteMessageBody(null, "<p>Teil eins <b>fett<div><table><tr><td>offen\xC3", [
            new RemoteAttachment("\u{202E}fdp.exe", '2', null, null),
        ]);
        $this->actingAs($anna)->get(route('mailclient.messages.show', [$partial, 'ansicht' => 'text']))
            ->assertOk()
            ->assertSee('Teil eins');
        $attachment = MailAttachment::query()->where('mail_message_id', $partial->id)->sole();
        $this->assertSame('fdp.exe', $attachment->filename, 'Richtungszeichen entfernt');
        $this->assertNull($attachment->mime);
        $this->assertNull($attachment->size_bytes);

        $frame = $this->actingAs($anna)->get(MailMessageBodyController::url($partial))->assertOk();
        $this->assertStringContainsString('Teil eins', (string) $frame->getContent());
    }

    public function test_message_gone_at_the_provider_is_marked_like_the_sync_does(): void {
        $anna = $this->orgUser();
        $message = $this->messageOf($anna);
        $this->provider->body = new MailMessageNotFoundException('IMAP message not found.');

        $this->actingAs($anna)->get(route('mailclient.messages.show', $message))
            ->assertOk()
            ->assertSee(MailErrorText::forSync('not_found'))
            ->assertSee(__('mailclient_reading.body.gone'));

        $this->assertNotNull($message->fresh()?->remote_deleted_at);
        $this->actingAs($anna)->get(route('mailclient.messages.show', $message))->assertNotFound();
        $this->assertSame(1, $this->provider->bodyCalls);
    }

    public function test_too_large_body_and_inactive_mailbox_are_explained(): void {
        $anna = $this->orgUser();
        $large = $this->messageOf($anna);
        $this->provider->body = new MailContentTooLargeException('IMAP message body too large.');

        $this->actingAs($anna)->get(route('mailclient.messages.show', $large))
            ->assertOk()
            ->assertSee(MailErrorText::forSync('too_large'));

        $paused = MailAccount::factory()->personalOf($anna)->status(MailAccountStatus::Paused)->create();
        $notLoaded = $this->messageOf($anna, account: $paused);
        $cached = $this->messageOf($anna, account: $paused);
        MailMessageBody::factory()->create(['mail_message_id' => $cached->id, 'body_text' => 'Schon geladener Text']);
        $calls = $this->provider->bodyCalls;

        $this->actingAs($anna)->get(route('mailclient.messages.show', $notLoaded))
            ->assertOk()
            ->assertSee(MailReading::textFor(MailReading::ACCOUNT_INACTIVE));
        $this->actingAs($anna)->get(route('mailclient.messages.show', $cached))
            ->assertOk()
            ->assertSee('Schon geladener Text');
        $this->assertSame($calls, $this->provider->bodyCalls, 'pausiert: kein Abruf, der Zwischenspeicher bleibt lesbar');
    }

    public function test_related_messages_follow_reply_references_never_the_subject(): void {
        $anna = $this->orgUser();
        $account = MailAccount::factory()->personalOf($anna)->create();
        $sent = MailFolder::factory()->create(['mail_account_id' => $account->id, 'role' => MailFolderRole::Sent, 'name' => 'Gesendet']);
        $root = $this->messageOf($anna, [
            'subject' => 'Angebot', 'internet_message_id' => '<root@example.test>', 'thread_key' => hash('sha256', '<root@example.test>'),
            'received_at' => '2026-12-10 09:00:00',
        ], $account);
        $reply = $this->messageOf($anna, [
            'subject' => 'AW: Angebot', 'internet_message_id' => '<reply@example.test>', 'in_reply_to' => '<root@example.test>',
            'reference_ids' => ['<root@example.test>'], 'thread_key' => hash('sha256', '<root@example.test>'), 'received_at' => '2026-12-11 09:00:00',
        ], $account);
        // Antwort aus einem Programm ohne References: anderer Gesprächsschlüssel, aber In-Reply-To.
        $answer = MailMessage::factory()->create([
            'mail_folder_id' => $sent->id, 'subject' => 'Re: Angebot (Rückfrage)', 'internet_message_id' => '<answer@example.test>',
            'in_reply_to' => '<reply@example.test>', 'thread_key' => hash('sha256', '<reply@example.test>'), 'received_at' => '2026-12-12 09:00:00',
        ]);
        $sameSubject = $this->messageOf($anna, ['subject' => 'AW: Angebot', 'internet_message_id' => '<other@example.test>', 'thread_key' => hash('sha256', '<other@example.test>')], $account);
        $removed = $this->messageOf($anna, ['subject' => 'Gelöscht', 'in_reply_to' => '<reply@example.test>', 'remote_deleted_at' => now()], $account);
        $foreign = $this->messageOf($this->orgUser(), ['subject' => 'Fremd', 'thread_key' => hash('sha256', '<root@example.test>')]);

        $response = $this->actingAs($anna)->get(route('mailclient.messages.show', $reply))->assertOk();
        $content = (string) $response->getContent();

        $this->assertStringContainsString('data-mail-thread-item="' . $root->sqid . '"', $content);
        $this->assertStringContainsString('data-mail-thread-item="' . $answer->sqid . '"', $content);
        foreach ([$sameSubject, $removed, $foreign, $reply] as $other) {
            $this->assertStringNotContainsString('data-mail-thread-item="' . $other->sqid . '"', $content);
        }
        $this->assertLessThan(strpos($content, 'data-mail-thread-item="' . $answer->sqid . '"'), strpos($content, 'data-mail-thread-item="' . $root->sqid . '"'), 'älteste zuerst');
    }

    public function test_foreign_mailboxes_answer_not_found_even_with_a_signed_link(): void {
        $anna = $this->orgUser();
        $ben = $this->orgUser();
        $message = $this->messageOf($anna);
        $this->provider->body = new RemoteMessageBody(null, '<p>Vertraulich</p>');
        $this->actingAs($anna)->get(route('mailclient.messages.show', $message))->assertOk();
        $frameUrl = MailMessageBodyController::url($message);

        $this->actingAs($ben)->get(route('mailclient.messages.show', $message))->assertNotFound();
        $this->actingAs($ben)->get($frameUrl)->assertNotFound();
        $this->actingAs($this->orgAdmin())->get($frameUrl)->assertNotFound();
        $stranger = User::factory()->user()->create(['organization_id' => Organization::factory()->create()->id]);
        $this->actingAs($stranger)->get($frameUrl)->assertNotFound();

        $this->actingAs($anna)->get(route('mailclient.messages.html', $message))->assertForbidden();
        $this->actingAs($anna)->get($frameUrl)->assertOk()->assertSee('Vertraulich');
    }

    public function test_revoked_membership_ends_the_frame_link_and_expired_links_are_forbidden(): void {
        $anna = $this->orgUser();
        $ben = $this->orgUser();
        $shared = MailAccount::factory()->sharedBy($anna)->create();
        $this->actingAs($anna);
        $member = MailAccountMember::create(['mail_account_id' => $shared->id, 'user_id' => $ben->id, 'can_read' => true]);
        $message = $this->messageOf($anna, account: $shared);
        $this->provider->body = new RemoteMessageBody(null, '<p>Teamtext</p>');

        $this->actingAs($ben)->get(route('mailclient.messages.show', $message))->assertOk();
        $frameUrl = MailMessageBodyController::url($message);
        $this->actingAs($ben)->get($frameUrl)->assertOk();

        $member->delete();
        $this->actingAs($ben)->get($frameUrl)->assertNotFound();

        Carbon::setTestNow(now()->addMinutes(MailReader::LINK_MINUTES + 1));
        $this->actingAs($anna)->get($frameUrl)->assertForbidden();
    }

    public function test_cache_per_mailbox_stays_within_its_limit(): void {
        $anna = $this->orgUser();
        $account = MailAccount::factory()->personalOf($anna)->create();
        $oldest = $this->messageOf($anna, account: $account);
        $older = $this->messageOf($anna, account: $account);
        $otherAccount = $this->messageOf($anna);
        $half = intdiv(MailReader::MAX_CACHE_BYTES_PER_ACCOUNT, 2);
        MailMessageBody::factory()->create(['mail_message_id' => $oldest->id, 'size_bytes' => $half, 'fetched_at' => now()->subDays(3)]);
        MailMessageBody::factory()->create(['mail_message_id' => $older->id, 'size_bytes' => $half, 'fetched_at' => now()->subDays(2)]);
        MailMessageBody::factory()->create(['mail_message_id' => $otherAccount->id, 'size_bytes' => $half, 'fetched_at' => now()->subDays(4)]);
        $oldestInvitation = MailMessageInvitation::factory()->create(['mail_message_id' => $oldest->id]);
        $olderInvitation = MailMessageInvitation::factory()->create(['mail_message_id' => $older->id]);

        $fresh = $this->messageOf($anna, account: $account);
        $this->provider->body = new RemoteMessageBody('Neu geladen', null);
        $this->actingAs($anna)->get(route('mailclient.messages.show', $fresh))->assertOk()->assertSee('Neu geladen');

        $this->assertNull(MailMessageBody::query()->where('mail_message_id', $oldest->id)->first(), 'der zuerst geladene Text fällt weg');
        $this->assertNotNull(MailMessageBody::query()->where('mail_message_id', $older->id)->first());
        $this->assertNotNull(MailMessageBody::query()->where('mail_message_id', $fresh->id)->first());
        $this->assertNotNull(MailMessageBody::query()->where('mail_message_id', $otherAccount->id)->first(), 'Grenze je Konto');
        $this->assertNull($oldestInvitation->fresh(), 'der Kalenderteil fällt mit dem verdrängten Text');
        $this->assertNotNull($olderInvitation->fresh());

        // Entfernt heißt nur: beim nächsten Öffnen neu laden.
        $this->provider->body = new RemoteMessageBody('Wieder geladen', null);
        $this->actingAs($anna)->get(route('mailclient.messages.show', $oldest))->assertOk()->assertSee('Wieder geladen');
    }

    public function test_no_mail_content_reaches_audit_log_or_cache(): void {
        $logged = [];
        Log::listen(static function (MessageLogged $event) use (&$logged): void {
            $logged[] = $event->message . ' ' . json_encode($event->context);
        });
        $cached = [];
        Event::listen(KeyWritten::class, static function (KeyWritten $event) use (&$cached): void {
            $cached[] = $event->key . ' ' . serialize($event->value);
        });

        $anna = $this->orgUser();
        $message = $this->messageOf($anna, ['subject' => 'Geheimprojekt Nordlicht']);
        $this->provider->body = new RemoteMessageBody('Inhalt Geheimprojekt Nordlicht', self::HTML, [
            new RemoteAttachment('nordlicht-vertrag.pdf', '2', 'application/pdf', 20),
            new RemoteAttachment('logo.png', '3', 'image/png', 70, 'logo@beispiel.test', true),
        ]);
        $this->provider->contents = ['2' => '%PDF-1.4 Nordlicht', '3' => (string) base64_decode(MailFiles::PNG_BASE64, true)];

        $page = (string) $this->actingAs($anna)->get(route('mailclient.messages.show', $message))->assertOk()->getContent();
        preg_match('#<iframe sandbox="" src="([^"]+)"#', $page, $frame);
        $this->actingAs($anna)->get(html_entity_decode($frame[1] ?? ''))->assertOk();
        $download = MailAttachment::query()->where('mail_message_id', $message->id)->where('remote_id', '2')->sole();
        $this->actingAs($anna)->get(\App\Http\Controllers\MailClient\MailAttachmentDownloadController::url($download))->assertOk();

        $traces = implode("\n", [...$logged, ...$cached, json_encode(DB::table('audit_logs')->get(), JSON_THROW_ON_ERROR), json_encode(DB::table('mail_account_events')->get(), JSON_THROW_ON_ERROR)]);
        foreach (['Nordlicht', 'nordlicht-vertrag', 'Sehr geehrte Frau Muster'] as $content) {
            $this->assertStringNotContainsString($content, $traces);
        }
    }
}
