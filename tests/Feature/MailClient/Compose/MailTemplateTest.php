<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailTemplateTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\MailClient\Compose;

use App\Enums\Invoicing\{TextBlockDocument, TextBlockSlot};
use App\Enums\MailClient\MailPriority;
use App\Models\Customer\Customer;
use App\Models\Invoicing\TextBlock;
use App\Models\MailClient\{MailAccount, MailDraft, MailDraftAttachment, MailTemplateAttachment};
use App\Models\Platform\User;
use App\Services\Invoicing\TextBlocks\TextBlockCatalog;
use App\Services\MailClient\Compose\MailDraftFiles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\WithOrganization;
use Tests\Feature\MailClient\Send\SendTestMailProvider;
use Tests\TestCase;

/**
 * Abnahme MVP-2090, Verfassen: Vorlagen mit Anhängen kommen in den Entwurf
 * und gehen mit hinaus; Platzhalter werden maskiert eingesetzt; HTML aus
 * Editor und Vorlage wird bereinigt, der Textteil folgt daraus. Persönliche
 * Vorlagen bleiben bei ihrer Eigentümerin und aus Belegen heraus.
 */
final class MailTemplateTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private SendTestMailProvider $provider;

    private User $anna;

    private MailAccount $account;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        Storage::fake(MailDraftFiles::DISK);
        $this->provider = SendTestMailProvider::register();
        $this->anna = $this->orgAdmin(['name' => 'Anna Absenderin']);
        $this->account = MailAccount::factory()->personalOf($this->anna)->create([
            'provider' => SendTestMailProvider::KEY,
            'email_address' => 'anna@example.test',
        ]);
    }

    /** @param  array<string, mixed>  $data */
    private function storeTemplate(User $user, array $data): TestResponse {
        return $this->actingAs($user)->post(route('mailclient.templates.store'), $data + ['name' => 'Preisliste', 'body_html' => '<p>Guten Tag</p>']);
    }

    private function template(string $name): TextBlock {
        return TextBlock::query()->withoutGlobalScopes()->where('name', $name)->firstOrFail();
    }

    private function draft(string $to = 'kundin@example.test'): MailDraft {
        return MailDraft::factory()->create([
            'mail_account_id' => $this->account->id,
            'author_user_id' => $this->anna->id,
            'to_addresses' => [['address' => $to, 'name' => null]],
        ]);
    }

    private function apply(MailDraft $draft, TextBlock $template, ?User $user = null): TestResponse {
        return $this->actingAs($user ?? $this->anna)->postJson(route('mailclient.drafts.template', $draft), [
            'template' => $template->sqid,
            'version' => $draft->refresh()->version,
        ]);
    }

    public function test_template_with_attachment_is_inserted_and_sent(): void {
        $this->storeTemplate($this->anna, [
            'name' => 'Preisliste',
            'body_html' => '<p>Anbei die <strong>Preisliste</strong>.</p>',
            'attachments' => [UploadedFile::fake()->createWithContent('preisliste.pdf', 'PDF-Inhalt')],
        ])->assertRedirect(route('mailclient.templates.index'));
        $template = $this->template('Preisliste');
        $original = MailTemplateAttachment::query()->withoutGlobalScopes()->where('text_block_id', $template->id)->sole();
        $this->assertStringStartsWith('mailclient/templates/' . $this->organization->id . '/', $original->storage_path);

        $draft = $this->draft();
        $answer = $this->apply($draft, $template)->assertOk();

        $this->assertSame('<p>Anbei die <strong>Preisliste</strong>.</p>', $answer->json('html'));
        $this->assertSame($draft->version + 1, $answer->json('version'));
        $this->assertSame('preisliste.pdf', $answer->json('attachments.0.name'));
        $copy = MailDraftAttachment::query()->withoutGlobalScopes()->where('mail_draft_id', $draft->id)->sole();
        $this->assertNotSame($original->storage_path, $copy->storage_path);
        $this->assertSame('PDF-Inhalt', Storage::disk(MailDraftFiles::DISK)->get((string) $copy->storage_path));

        // Der Editor setzt den Text ein und speichert; dann geht alles zusammen hinaus.
        $this->actingAs($this->anna)->putJson(route('mailclient.drafts.update', $draft), [
            'version' => $answer->json('version'),
            'body_html' => '<p>Hallo,</p>' . $answer->json('html'),
        ], ['X-Mail-Autosave' => '1'])->assertOk();
        $this->actingAs($this->anna)->postJson(route('mailclient.drafts.send', ['draft' => $draft->sqid]), [
            'version' => $draft->refresh()->version,
            'idempotency_key' => (string) Str::uuid(),
        ])->assertCreated()->assertJsonPath('status', 'accepted');

        $sent = $this->provider->sent[0];
        $this->assertSame('PDF-Inhalt', $sent->attachments[0]->content);
        $this->assertSame('preisliste.pdf', $sent->attachments[0]->filename);
        $this->assertStringContainsString('<p>Anbei die <strong>Preisliste</strong>.</p>', (string) $sent->htmlBody);
        $this->assertStringContainsString("Hallo,\n\nAnbei die Preisliste.", (string) $sent->textBody);
        // Die Vorlage behält ihre eigene Datei.
        $this->assertTrue(Storage::disk(MailDraftFiles::DISK)->exists($original->storage_path));
    }

    public function test_placeholders_are_filled_escaped_for_a_known_customer(): void {
        Customer::factory()->create([
            'organization_id' => $this->organization->id,
            'name' => 'Müller & <b>Söhne</b>',
            'email' => 'Kundin@Example.test',
        ]);
        $this->storeTemplate($this->anna, ['name' => 'Gruß', 'body_html' => '<p>Liebe Grüße an {{customer_name}} von {{company_name}} {{unbekannt_aus_altbestand}}</p>'])
            ->assertSessionHasErrors('body_html');
        $this->storeTemplate($this->anna, ['name' => 'Gruß', 'body_html' => '<p>Liebe Grüße an {{customer_name}}</p>'])->assertSessionHasNoErrors();

        $html = (string) $this->apply($this->draft(), $this->template('Gruß'))->assertOk()->json('html');

        $this->assertSame('<p>Liebe Grüße an Müller &amp; &lt;b&gt;Söhne&lt;/b&gt;</p>', $html);
        // Ohne erkannten Kunden bleibt nichts stehen.
        $this->assertSame('<p>Liebe Grüße an </p>', $this->apply($this->draft('fremd@example.test'), $this->template('Gruß'))->json('html'));
    }

    public function test_html_from_editor_and_template_is_cleaned_and_has_a_text_part(): void {
        $dirty = '<p onclick="alert(1)">Hallo <b>Welt</b><img src="https://tracker.example.test/p.gif"></p><script>alert(2)</script>'
            . '<p><a href="javascript:alert(3)">Klick</a> <a href="https://example.test/info">Info</a></p>';
        $this->storeTemplate($this->anna, ['name' => 'Schmutz', 'body_html' => $dirty])->assertSessionHasNoErrors();
        $stored = (string) $this->template('Schmutz')->texts[app()->getLocale()];
        $this->assertSame('<p>Hallo <strong>Welt</strong></p><p>Klick <a href="https://example.test/info">Info</a></p>', $stored);

        $draft = $this->draft();
        $this->actingAs($this->anna)->putJson(route('mailclient.drafts.update', $draft), [
            'version' => $draft->version,
            'body_html' => $dirty,
            'priority' => MailPriority::High->value,
            'is_read_receipt_requested' => '1',
        ], ['X-Mail-Autosave' => '1'])->assertOk();

        $draft->refresh();
        $this->assertSame($stored, $draft->body_html);
        $this->assertSame("Hallo Welt\n\nKlick Info (https://example.test/info)", $draft->body_text);
        $this->assertSame(MailPriority::High, $draft->priority);
        $this->assertTrue($draft->is_read_receipt_requested);

        // Eine nur aus Text bestehende Vorlage (Textbaustein-Verwaltung) kommt maskiert als Absätze.
        TextBlock::factory()->forSlot(TextBlockSlot::Mail, TextBlockDocument::Email, "Zeile <script>\n\nZweiter")->create([
            'organization_id' => $this->organization->id, 'name' => 'Klartext', 'is_default' => false,
        ]);
        $this->assertSame('<p>Zeile &lt;script&gt;</p><p>Zweiter</p>', $this->apply($draft, $this->template('Klartext'))->json('html'));
    }

    public function test_personal_templates_stay_with_their_owner_and_out_of_documents(): void {
        $ben = $this->orgUser(['name' => 'Ben Bearbeiter']);
        $this->storeTemplate($ben, ['name' => 'Bens Vorlage', 'body_html' => '<p>Privat</p>'])->assertSessionHasNoErrors();
        $template = $this->template('Bens Vorlage');
        $this->assertSame($ben->id, $template->owner_user_id);

        // Ben darf nicht gemeinsam speichern.
        $this->storeTemplate($ben, ['name' => 'Für alle', 'is_shared' => '1'])->assertSessionHasErrors('is_shared');
        // Anna sieht Bens Vorlage nicht und kann sie weder ändern noch einfügen.
        $this->actingAs($this->anna)->get(route('mailclient.templates.index'))->assertOk()->assertDontSee('Bens Vorlage');
        $this->actingAs($this->anna)->get(route('mailclient.templates.edit', ['template' => $template->sqid]))->assertNotFound();
        $this->apply($this->draft(), $template)->assertStatus(422)->assertJsonValidationErrors('template');
        $this->actingAs($ben)->get(route('mailclient.templates.index'))->assertOk()->assertSee('Bens Vorlage');

        // Belege, Verwaltung und Export sehen persönliche Vorlagen nicht.
        $this->assertNull(TextBlock::query()->find($template->id));
        $this->assertSame([], app(TextBlockCatalog::class)->for($this->organization->id, TextBlockDocument::Email, TextBlockSlot::Mail)->pluck('id')->all());
        $this->actingAs($this->anna)->get(route('mailclient.templates.index'))->assertDontSee('Privat');

        // Gemeinsame pflegt, wer Textbausteine pflegt; Ben darf sie nur verwenden.
        $this->storeTemplate($this->anna, ['name' => 'Team', 'is_shared' => '1'])->assertSessionHasNoErrors();
        $shared = $this->template('Team');
        $this->assertNull($shared->owner_user_id);
        $this->actingAs($ben)->get(route('mailclient.templates.edit', ['template' => $shared->sqid]))->assertForbidden();
        $benDraft = MailDraft::factory()->create(['mail_account_id' => MailAccount::factory()->personalOf($ben)->create(['provider' => SendTestMailProvider::KEY])->id, 'author_user_id' => $ben->id]);
        $this->apply($benDraft, $shared, $ben)->assertOk()->assertJsonPath('html', '<p>Guten Tag</p>');
    }

    public function test_missing_template_file_refuses_and_leaves_no_copies(): void {
        $this->storeTemplate($this->anna, ['name' => 'Kaputt', 'attachments' => [UploadedFile::fake()->createWithContent('a.pdf', 'A')]])->assertSessionHasNoErrors();
        $template = $this->template('Kaputt');
        Storage::disk(MailDraftFiles::DISK)->delete(MailTemplateAttachment::query()->withoutGlobalScopes()->where('text_block_id', $template->id)->value('storage_path'));
        $draft = $this->draft();

        $this->apply($draft, $template)->assertStatus(422)->assertJsonValidationErrors('template');

        $this->assertSame(0, MailDraftAttachment::query()->withoutGlobalScopes()->where('mail_draft_id', $draft->id)->count());
        $this->assertSame([], Storage::disk(MailDraftFiles::DISK)->allFiles('mailclient/drafts'));
        $this->assertSame($draft->version, $draft->refresh()->version);
    }

    public function test_deleting_a_template_removes_its_files_and_texts_stay_out_of_the_audit(): void {
        $this->storeTemplate($this->anna, ['name' => 'Weg', 'body_html' => '<p>Geheimer Satz</p>', 'attachments' => [UploadedFile::fake()->createWithContent('b.pdf', 'B')]])->assertSessionHasNoErrors();
        $template = $this->template('Weg');
        $path = MailTemplateAttachment::query()->withoutGlobalScopes()->where('text_block_id', $template->id)->value('storage_path');

        $this->actingAs($this->anna)->delete(route('mailclient.templates.destroy', ['template' => $template->sqid]))->assertRedirect(route('mailclient.templates.index'));

        $this->assertFalse(Storage::disk(MailDraftFiles::DISK)->exists((string) $path));
        $this->assertSame(0, MailTemplateAttachment::query()->withoutGlobalScopes()->count());
        $audit = \Illuminate\Support\Facades\DB::table('audit_logs')->get()->map(static fn (object $row): string => json_encode($row, JSON_THROW_ON_ERROR))->implode("\n");
        $this->assertStringNotContainsString('Geheimer Satz', $audit);
    }

    public function test_compose_dialog_offers_editor_templates_and_options(): void {
        $this->storeTemplate($this->anna, ['name' => 'Kurzantwort'])->assertSessionHasNoErrors();
        $draft = $this->draft();
        $draft->forceFill(['body_html' => null, 'body_text' => "Erste <Zeile>\nZweite"])->save();

        $this->actingAs($this->anna)->get(route('mailclient.drafts.edit', $draft))
            ->assertOk()
            ->assertSee('data-rich-text-editor', false)
            ->assertSee('value="&lt;p&gt;Erste &amp;lt;Zeile&amp;gt;&lt;br&gt;Zweite&lt;/p&gt;"', false)
            ->assertSee('Kurzantwort')
            ->assertSee('name="priority"', false)
            ->assertSee('name="is_read_receipt_requested"', false)
            ->assertSee('type="datetime-local"', false)
            ->assertDontSee('name="body_text"', false);
    }
}
