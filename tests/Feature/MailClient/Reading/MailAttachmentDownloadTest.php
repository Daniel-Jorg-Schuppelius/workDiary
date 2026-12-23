<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailAttachmentDownloadTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\MailClient\Reading;

use App\Enums\MailClient\MailAccountStatus;
use App\Enums\User\UserRole;
use App\Http\Controllers\Attachments\MailAttachmentController;
use App\Http\Controllers\MailClient\MailAttachmentDownloadController;
use App\Models\MailClient\{MailAccount, MailAccountMember, MailAttachment, MailFolder, MailMessage, MailMessageBody};
use App\Models\Platform\User;
use App\Services\MailClient\Exceptions\{MailMessageNotFoundException, MailProviderUnavailableException};
use App\Services\MailClient\MailErrorText;
use App\Services\MailClient\Reading\{MailReader, MailReading};
use CommonToolkit\Helper\Data\NumberHelper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\WithOrganization;
use Tests\Support\MailFiles;
use Tests\TestCase;

/**
 * Anhänge (MVP-2039): nur auf Abruf, mit Größengrenze, bei jedem Abruf mit
 * Mitgliedschaft; Download abgeschottet, irreführende Namen als ihr Typ,
 * Vorschau nur für echte PDF und Bilder.
 */
final class MailAttachmentDownloadTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private const string PDF = "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n";

    private ScriptedReadingMailProvider $provider;

    protected function setUp(): void {
        parent::setUp();
        Carbon::setTestNow('2026-12-18 10:00:00');
        $this->setUpOrganization();
        $this->provider = ScriptedReadingMailProvider::register();
    }

    /** @param  array<string, mixed>  $attributes */
    private function attachmentOf(User $owner, array $attributes = [], ?MailAccount $account = null): MailAttachment {
        $account ??= MailAccount::factory()->personalOf($owner)->create();
        $message = MailMessage::factory()->create([
            'mail_folder_id' => MailFolder::factory()->create(['mail_account_id' => $account->id])->id,
            'has_attachments' => true,
        ]);
        MailMessageBody::factory()->create(['mail_message_id' => $message->id]);

        return MailAttachment::factory()->create($attributes + [
            'mail_message_id' => $message->id,
            'remote_id' => '2',
            'filename' => 'Übersicht März.pdf',
            'mime' => 'application/pdf',
            'size_bytes' => strlen(self::PDF),
        ]);
    }

    public function test_download_is_signed_checked_and_isolated(): void {
        $anna = $this->orgUser();
        $attachment = $this->attachmentOf($anna);
        $this->provider->contents['2'] = self::PDF;

        $response = $this->actingAs($anna)->get(MailAttachmentDownloadController::url($attachment))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/octet-stream')
            ->assertHeader('Content-Security-Policy', MailAttachmentController::DOWNLOAD_CSP)
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'no-referrer');
        $disposition = (string) $response->headers->get('Content-Disposition');
        $this->assertStringStartsWith('attachment;', $disposition);
        $this->assertStringContainsString('filename=Uebersicht_Maerz.pdf', $disposition, 'ASCII-Rückfall');
        $this->assertStringContainsString("filename*=utf-8''%C3%9Cbersicht%20M%C3%A4rz.pdf", $disposition);
        $this->assertSame(self::PDF, $response->getContent());
        $this->assertSame([['remote_id' => '2', 'max' => MailReader::MAX_ATTACHMENT_BYTES]], $this->provider->attachmentCalls, 'auf Abruf mit Grenze');

        $this->actingAs($anna)->get(route('mailclient.attachments.download', $attachment))->assertForbidden();
    }

    public function test_misleading_name_is_shown_as_its_type_and_downloads_as_bin(): void {
        $anna = $this->orgUser();
        $attachment = $this->attachmentOf($anna, ['filename' => 'rechnung.pdf.exe', 'mime' => 'application/pdf', 'size_bytes' => 120]);
        $this->provider->contents['2'] = "MZ\x90\x00 kein PDF";

        $this->actingAs($anna)->get(route('mailclient.messages.show', $attachment->message))
            ->assertOk()
            ->assertSee('rechnung.pdf.exe')
            ->assertSee(__('mailclient_reading.attachments.type', ['type' => 'EXE']))
            ->assertSee(__('mailclient_reading.attachments.misleading', ['type' => 'EXE']))
            ->assertSee(__('mailclient_reading.attachments.unchecked'))
            ->assertDontSee(__('mailclient_reading.attachments.open'));

        $response = $this->actingAs($anna)->get(MailAttachmentDownloadController::url($attachment))->assertOk();
        $this->assertStringContainsString('filename=rechnung.pdf.exe.bin', (string) $response->headers->get('Content-Disposition'));
        $this->assertSame('application/octet-stream', $response->headers->get('Content-Type'));

        // Auch als Vorschau angefordert: kein Inhalt im Rahmen.
        $this->actingAs($anna)->get(MailAttachmentDownloadController::url($attachment, true))->assertStatus(415);
    }

    public function test_preview_only_for_content_that_really_is_pdf_or_image(): void {
        $anna = $this->orgUser();
        $image = $this->attachmentOf($anna, ['filename' => 'foto.png', 'mime' => 'image/png', 'size_bytes' => 70]);
        $this->provider->contents['2'] = (string) base64_decode(MailFiles::PNG_BASE64, true);

        $this->actingAs($anna)->get(route('mailclient.messages.show', [$image->message, 'vorschau' => $image->sqid]))
            ->assertOk()
            ->assertSee('data-mail-preview-frame', false)
            ->assertSee(__('mailclient_reading.attachments.preview_heading', ['name' => 'foto.png']));
        $inline = $this->actingAs($anna)->get(MailAttachmentDownloadController::url($image, true))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');
        $this->assertStringStartsWith('inline;', (string) $inline->headers->get('Content-Disposition'));

        $fakePdf = $this->attachmentOf($anna, ['filename' => 'angebot.pdf', 'mime' => 'application/pdf', 'remote_id' => '5']);
        $this->provider->contents['5'] = '<html><script>alert(1)</script></html>';
        $this->actingAs($anna)->get(MailAttachmentDownloadController::url($fakePdf, true))->assertStatus(415);
        $download = $this->actingAs($anna)->get(MailAttachmentDownloadController::url($fakePdf))->assertOk();
        $this->assertStringContainsString('filename=angebot.pdf.bin', (string) $download->headers->get('Content-Disposition'));

        // Ein Anhang einer anderen Nachricht öffnet keine Vorschau.
        $this->actingAs($anna)->get(route('mailclient.messages.show', [$fakePdf->message, 'vorschau' => $image->sqid]))
            ->assertOk()
            ->assertDontSee('data-mail-preview-frame', false);
    }

    public function test_too_large_attachment_is_never_loaded(): void {
        $anna = $this->orgUser();
        $known = $this->attachmentOf($anna, ['size_bytes' => MailReader::MAX_ATTACHMENT_BYTES + 1]);
        $max = NumberHelper::formatBytes(MailReader::MAX_ATTACHMENT_BYTES, 0);

        $this->actingAs($anna)->get(route('mailclient.messages.show', $known->message))
            ->assertOk()
            ->assertSee(__('mailclient_reading.attachments.too_large', ['max' => $max]))
            ->assertDontSee(__('mailclient_reading.attachments.download'));
        $this->actingAs($anna)->get(MailAttachmentDownloadController::url($known))
            ->assertRedirect(route('mailclient.messages.show', $known->message))
            ->assertSessionHas('error', __('mailclient_reading.attachments.too_large', ['max' => $max]));
        $this->assertSame([], $this->provider->attachmentCalls, 'bekannte Größe: kein Abruf');

        // Größe unbekannt: der Anbieter bricht an der Grenze ab.
        $unknown = $this->attachmentOf($anna, ['size_bytes' => null, 'remote_id' => '7']);
        $this->provider->contents['7'] = str_repeat('x', MailReader::MAX_ATTACHMENT_BYTES + 1);
        $this->actingAs($anna)->get(MailAttachmentDownloadController::url($unknown))
            ->assertRedirect(route('mailclient.messages.show', $unknown->message))
            ->assertSessionHas('error', __('mailclient_reading.attachments.too_large', ['max' => $max]));
        $this->actingAs($anna)->get(MailAttachmentDownloadController::url($unknown, true))->assertStatus(413);
    }

    public function test_shared_revoked_or_expired_links_do_not_bypass_mailbox_rights(): void {
        $anna = $this->orgUser();
        $ben = $this->orgUser();
        $shared = MailAccount::factory()->sharedBy($anna)->create();
        $this->actingAs($anna);
        $member = MailAccountMember::create(['mail_account_id' => $shared->id, 'user_id' => $ben->id, 'can_read' => true]);
        $attachment = $this->attachmentOf($anna, account: $shared);
        $this->provider->contents['2'] = self::PDF;

        $url = MailAttachmentDownloadController::url($attachment);
        $this->actingAs($ben)->get($url)->assertOk();

        // Geteilter Link: fremde Person, Admin, Person ohne Modulrecht.
        $this->actingAs($this->orgUser())->get($url)->assertNotFound();
        $this->actingAs($this->orgAdmin())->get($url)->assertNotFound();
        $this->actingAs($this->userWithRole(UserRole::Support->value))->get($url)->assertForbidden();

        $member->delete();
        $this->actingAs($ben)->get($url)->assertNotFound();

        Carbon::setTestNow(now()->addMinutes(MailReader::LINK_MINUTES + 1));
        $this->actingAs($anna)->get($url)->assertForbidden();
        $this->assertCount(1, $this->provider->attachmentCalls, 'abgewiesene Links rufen den Anbieter nie');
    }

    public function test_provider_failures_are_explained_and_stale_attachments_reload_the_message(): void {
        $anna = $this->orgUser();
        $failing = $this->attachmentOf($anna);
        $this->provider->contents['2'] = new MailProviderUnavailableException('Zeitüberschreitung.');

        $this->actingAs($anna)->get(MailAttachmentDownloadController::url($failing))
            ->assertRedirect(route('mailclient.messages.show', $failing->message))
            ->assertSessionHas('error', __('mailclient_reading.flash.download_failed', ['reason' => MailErrorText::forSync('unavailable')]));

        // Unbekannter Anhang heißt nicht „Nachricht weg“: nur der Zwischenspeicher fällt, das Öffnen entscheidet.
        $gone = $this->attachmentOf($anna, ['remote_id' => '9']);
        $this->actingAs($anna)->get(MailAttachmentDownloadController::url($gone))
            ->assertRedirect(route('mailclient.messages.show', $gone->message))
            ->assertSessionHas('error', __('mailclient_reading.flash.attachment_gone'));
        $this->assertNull($gone->message()->first()?->remote_deleted_at);
        $this->assertSame(0, MailMessageBody::query()->withoutGlobalScopes()->where('mail_message_id', $gone->mail_message_id)->count());

        $this->provider->body = new MailMessageNotFoundException('Nachricht entfernt.');
        $this->actingAs($anna)->get(route('mailclient.messages.show', $gone->message))->assertOk();
        $this->assertNotNull($gone->message()->first()?->remote_deleted_at);
        $this->actingAs($anna)->get(MailAttachmentDownloadController::url($gone))->assertNotFound();

        $paused = MailAccount::factory()->personalOf($anna)->status(MailAccountStatus::Paused)->create();
        $inactive = $this->attachmentOf($anna, account: $paused);
        $calls = count($this->provider->attachmentCalls);
        $this->actingAs($anna)->get(MailAttachmentDownloadController::url($inactive))
            ->assertRedirect(route('mailclient.messages.show', $inactive->message))
            ->assertSessionHas('error', __('mailclient_reading.flash.download_failed', ['reason' => MailReading::textFor(MailReading::ACCOUNT_INACTIVE)]));
        $this->assertCount($calls, $this->provider->attachmentCalls);
    }
}
