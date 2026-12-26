<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailDraftResponseTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\MailClient\Compose;

use App\Enums\MailClient\MailDraftMode;
use App\Http\Controllers\MailClient\MailDraftController;
use App\Models\MailClient\{MailAccount, MailAccountMember, MailAttachment, MailDraft, MailDraftAttachment, MailFolder, MailMessage, MailMessageBody};
use App\Models\Platform\User;
use App\Services\MailClient\Compose\MailDraftResponder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Antworten, Allen antworten und Weiterleiten (MVP-2040) legen nur einen
 * vorbelegten Entwurf an: Antwort an Reply-To, sonst an den Absender; eigene
 * Adressen fallen heraus, Bcc nie; In-Reply-To und References stehen am Entwurf.
 */
final class MailDraftResponseTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private const array AUTOSAVE = [MailDraftController::AUTOSAVE_HEADER => '1', 'Accept' => 'application/json'];

    protected function setUp(): void {
        parent::setUp();
        Carbon::setTestNow('2026-12-18 09:00:00');
        $this->setUpOrganization();
    }

    /** @param  array<string, mixed>  $attributes */
    private function messageFor(User $owner, array $attributes = []): MailMessage {
        $account = MailAccount::factory()->personalOf($owner)->create(['email_address' => 'anna@example.test']);
        $folder = MailFolder::factory()->create(['mail_account_id' => $account->id]);
        $message = MailMessage::factory()->create($attributes + [
            'mail_folder_id' => $folder->id,
            'internet_message_id' => '<abc-123@example.test>',
            'reference_ids' => ['root-1@example.test'],
            'subject' => 'Termin Baustelle',
            'from_address' => 'kunde@example.test',
            'from_name' => 'Karl Kunde',
            'reply_to_addresses' => [['address' => 'antwort@example.test', 'name' => 'Kundenservice']],
            'to_addresses' => [['address' => 'ANNA@example.test', 'name' => 'Anna'], ['address' => 'kollege@example.test', 'name' => 'Kai Kollege']],
            'cc_addresses' => [['address' => 'chef@example.test', 'name' => null], ['address' => 'anna@example.test', 'name' => null], ['address' => 'antwort@example.test', 'name' => null]],
            'bcc_addresses' => [['address' => 'geheim@example.test', 'name' => null]],
            'sent_at' => '2026-12-17 08:00:00',
        ]);
        MailMessageBody::factory()->create(['mail_message_id' => $message->id, 'body_text' => "Guten Tag,\npasst Ihnen Montag?"]);

        return $message;
    }

    /** @param  list<array{address: string, name: string|null}>|null  $addresses @return list<string> */
    private static function addresses(?array $addresses): array {
        return array_map(static fn (array $a): string => $a['address'], $addresses ?? []);
    }

    public function test_reply_goes_to_reply_to_and_keeps_the_thread(): void {
        $anna = $this->orgUser();
        $message = $this->messageFor($anna);

        $this->actingAs($anna)->get(route('mailclient.drafts.respond', ['message' => $message, 'mode' => 'reply', 'dialog' => 1]))
            ->assertOk()
            ->assertSee('&quot;Kundenservice&quot; &lt;antwort@example.test&gt;', false)
            ->assertSee('AW: Termin Baustelle')
            ->assertSee('&gt; passt Ihnen Montag?', false)
            ->assertSee(route('mailclient.drafts.respond.store', ['message' => $message, 'mode' => 'reply']), false)
            ->assertDontSee('geheim@example.test');

        $this->actingAs($anna)->post(route('mailclient.drafts.respond.store', ['message' => $message, 'mode' => 'reply']), [
            'body_text' => 'Montag passt.',
            // Gefälschte Thread-Angaben aus dem Formular zählen nicht.
            'in_reply_to' => 'fremd@example.test',
        ], self::AUTOSAVE)->assertCreated();

        $draft = MailDraft::query()->sole();
        $this->assertSame(MailDraftMode::Reply, $draft->mode);
        $this->assertSame((int) $message->id, (int) $draft->source_message_id);
        $this->assertSame(['antwort@example.test'], self::addresses($draft->to_addresses));
        $this->assertSame([], $draft->cc_addresses);
        $this->assertNull($draft->bcc_addresses);
        $this->assertSame('AW: Termin Baustelle', $draft->subject);
        $this->assertSame('abc-123@example.test', $draft->in_reply_to);
        $this->assertSame(['root-1@example.test', 'abc-123@example.test'], $draft->reference_ids);
        $this->assertStringContainsString('Karl Kunde <kunde@example.test>', (string) $draft->quoted_text);
        $this->assertStringContainsString('> passt Ihnen Montag?', (string) $draft->quoted_text);
        $this->assertSame('Montag passt.', $draft->body_text);
    }

    public function test_reply_all_adds_recipients_without_own_addresses_and_bcc(): void {
        $anna = $this->orgUser();
        $message = $this->messageFor($anna, ['subject' => 'Re: Termin Baustelle']);

        $prefill = app(MailDraftResponder::class)->prefill($message, MailDraftMode::ReplyAll);

        $this->assertSame(['antwort@example.test', 'kollege@example.test'], self::addresses($prefill['to_addresses']));
        $this->assertSame(['chef@example.test'], self::addresses($prefill['cc_addresses']));
        $this->assertSame('Re: Termin Baustelle', $prefill['subject']);
    }

    public function test_reply_to_an_own_sent_message_goes_to_its_recipients(): void {
        $anna = $this->orgUser();
        $message = $this->messageFor($anna, [
            'from_address' => 'Anna@Example.test',
            'reply_to_addresses' => [],
            'to_addresses' => [['address' => 'kunde@example.test', 'name' => 'Karl Kunde']],
        ]);

        $prefill = app(MailDraftResponder::class)->prefill($message, MailDraftMode::Reply);

        $this->assertSame(['kunde@example.test'], self::addresses($prefill['to_addresses']));
    }

    public function test_forward_has_no_recipients_and_takes_chosen_attachments(): void {
        $anna = $this->orgUser();
        $message = $this->messageFor($anna);
        $pdf = MailAttachment::factory()->create(['mail_message_id' => $message->id, 'filename' => 'plan.pdf', 'size_bytes' => 2048]);
        $logo = MailAttachment::factory()->create(['mail_message_id' => $message->id, 'filename' => 'logo.png', 'is_inline' => true, 'content_id' => 'logo']);
        $skipped = MailAttachment::factory()->create(['mail_message_id' => $message->id, 'filename' => 'alt.pdf']);
        $foreign = MailAttachment::factory()->create(['filename' => 'fremd.pdf']);

        $this->actingAs($anna)->get(route('mailclient.drafts.respond', ['message' => $message, 'mode' => 'forward', 'dialog' => 1]))
            ->assertOk()
            ->assertSee('WG: Termin Baustelle')
            ->assertSee('plan.pdf')
            ->assertDontSee('logo.png')
            ->assertSee(__('mailclient_compose.quote.forward_header'));

        $this->actingAs($anna)->post(route('mailclient.drafts.respond.store', ['message' => $message, 'mode' => 'forward']), [
            'to_addresses' => 'partner@example.test',
            'source_attachments' => [$pdf->sqid, $logo->sqid, $foreign->sqid],
        ], self::AUTOSAVE)->assertCreated()->assertJsonPath('attachments.0.from_source', true)->assertJsonPath('attachments.0.download_url', null);

        $draft = MailDraft::query()->sole();
        $this->assertSame(MailDraftMode::Forward, $draft->mode);
        $this->assertSame(['partner@example.test'], self::addresses($draft->to_addresses));
        $this->assertNull($draft->in_reply_to);
        $this->assertNull($draft->reference_ids);
        $this->assertStringContainsString(__('mailclient_compose.quote.forward_header'), (string) $draft->quoted_text);

        $rows = MailDraftAttachment::query()->get();
        $this->assertCount(1, $rows);
        $this->assertSame((int) $pdf->id, (int) $rows[0]->source_attachment_id);
        $this->assertSame('plan.pdf', $rows[0]->filename);
        $this->assertNull($rows[0]->storage_path);
        $this->assertNotContains((int) $skipped->id, $rows->pluck('source_attachment_id')->all());
    }

    public function test_read_only_members_cannot_answer(): void {
        $anna = $this->orgUser();
        $ben = $this->orgUser();
        $shared = MailAccount::factory()->sharedBy($anna)->create();
        MailAccountMember::factory()->create(['mail_account_id' => $shared->id, 'user_id' => $ben->id]);
        $folder = MailFolder::factory()->create(['mail_account_id' => $shared->id]);
        $message = MailMessage::factory()->create(['mail_folder_id' => $folder->id]);

        $this->actingAs($ben)->get(route('mailclient.messages.show', $message))->assertOk()
            ->assertDontSee(route('mailclient.drafts.respond', ['message' => $message, 'mode' => 'reply']), false);
        $this->actingAs($ben)->get(route('mailclient.drafts.respond', ['message' => $message, 'mode' => 'reply']))->assertForbidden();
        $this->actingAs($ben)->post(route('mailclient.drafts.respond.store', ['message' => $message, 'mode' => 'reply']), ['body_text' => 'x'], self::AUTOSAVE)->assertForbidden();

        $this->actingAs($anna)->get(route('mailclient.messages.show', $message))->assertOk()
            ->assertSee(route('mailclient.drafts.respond', ['message' => $message, 'mode' => 'reply_all']), false);

        // Ohne Mitgliedschaft bleibt die Nachricht unbekannt.
        $carl = $this->orgUser();
        $this->actingAs($carl)->get(route('mailclient.drafts.respond', ['message' => $message, 'mode' => 'forward']))->assertNotFound();
        $this->actingAs($carl)->post(route('mailclient.drafts.respond.store', ['message' => $message, 'mode' => 'forward']), [], self::AUTOSAVE)->assertNotFound();
        $this->assertSame(0, MailDraft::query()->count());
    }
}
