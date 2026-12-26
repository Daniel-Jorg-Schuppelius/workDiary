<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailDraftComposeTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\MailClient\Compose;

use App\Enums\MailClient\MailDraftMode;
use App\Enums\User\UserRole;
use App\Http\Controllers\MailClient\MailDraftController;
use App\Models\MailClient\{MailAccount, MailAccountMember, MailDraft};
use App\Models\Platform\{Organization, User};
use App\Services\MailClient\Compose\MailDraftService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Verfassen und Entwürfe (MVP-2040): Speichern im Hintergrund und auf
 * Knopfdruck, Wiederaufnahme nach dem Neuladen, Grenzprüfungen ohne Verlust
 * des gespeicherten Stands, Versionskonflikt zweier Tabs und Sichtbarkeit nur
 * für die verfassende Person.
 */
final class MailDraftComposeTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private const array AUTOSAVE = [MailDraftController::AUTOSAVE_HEADER => '1', 'Accept' => 'application/json'];

    protected function setUp(): void {
        parent::setUp();
        Carbon::setTestNow('2026-12-18 09:00:00');
        $this->setUpOrganization();
    }

    private function accountOf(User $owner): MailAccount {
        return MailAccount::factory()->personalOf($owner)->create(['email_address' => 'anna@example.test', 'display_name' => 'Anna Muster']);
    }

    /** @param  array<string, mixed>  $attributes */
    private function draftIn(MailAccount $account, User $author, array $attributes = []): MailDraft {
        return MailDraft::factory()->create($attributes + ['mail_account_id' => $account->id, 'author_user_id' => $author->id]);
    }

    public function test_dialog_offers_editable_mailboxes_and_shows_the_sender(): void {
        $anna = $this->orgUser();
        $account = $this->accountOf($anna);

        $this->actingAs($anna)->get(route('mailclient.drafts.create', ['account' => $account->sqid, 'dialog' => 1]))
            ->assertOk()
            ->assertSee('data-mail-compose', false)
            ->assertSee('Anna Muster &lt;anna@example.test&gt;', false)
            ->assertSee('name="account" value="' . $account->sqid . '"', false)
            ->assertSee(route('mailclient.drafts.store'), false)
            ->assertDontSee('name="from', false);
    }

    public function test_autosave_creates_the_draft_and_reload_resumes_it(): void {
        $anna = $this->orgUser();
        $account = $this->accountOf($anna);

        $response = $this->actingAs($anna)->post(route('mailclient.drafts.store'), [
            'account' => $account->sqid,
            'to_addresses' => 'Erika Beispiel <erika@example.test>, kunde@example.test',
            'cc_addresses' => '',
            'bcc_addresses' => '',
            'subject' => 'Angebot Gartenhaus',
            'body_text' => 'Guten Tag, anbei unser Angebot.',
        ], self::AUTOSAVE)->assertCreated();

        $draft = MailDraft::query()->sole();
        $response->assertJson([
            'draft' => $draft->sqid,
            'version' => 1,
            'update_url' => route('mailclient.drafts.update', $draft),
            'edit_url' => route('mailclient.drafts.edit', $draft),
        ]);
        $this->assertSame((int) $anna->id, (int) $draft->author_user_id);
        $this->assertSame((int) $account->organization_id, (int) $draft->organization_id);
        $this->assertSame([['address' => 'erika@example.test', 'name' => 'Erika Beispiel'], ['address' => 'kunde@example.test', 'name' => null]], $draft->to_addresses);
        $this->assertSame([], $draft->cc_addresses);

        // Neuladen: die Postfachseite und die Entwurfsliste führen zurück in den Dialog.
        $this->actingAs($anna)->get(route('mailclient.index', ['account' => $account->sqid]))
            ->assertOk()
            ->assertSee(__('mailclient_compose.open.title'))
            ->assertSee(route('mailclient.drafts.edit', $draft), false)
            ->assertSee('Angebot Gartenhaus');
        $this->actingAs($anna)->get(route('mailclient.drafts.index'))
            ->assertOk()
            ->assertSee('Angebot Gartenhaus')
            ->assertSee('Erika Beispiel');
        $this->actingAs($anna)->get(route('mailclient.drafts.edit', ['draft' => $draft, 'dialog' => 1]))
            ->assertOk()
            ->assertSee('&quot;Erika Beispiel&quot; &lt;erika@example.test&gt;, kunde@example.test', false)
            ->assertSee('Guten Tag, anbei unser Angebot.')
            ->assertSee('name="version" value="1"', false)
            ->assertSee(route('mailclient.drafts.update', $draft), false);
    }

    public function test_explicit_save_returns_to_the_page_and_bumps_the_version(): void {
        $anna = $this->orgUser();
        $draft = $this->draftIn($this->accountOf($anna), $anna);

        $this->actingAs($anna)->from(route('mailclient.drafts.index'))
            ->put(route('mailclient.drafts.update', $draft), ['version' => 1, 'subject' => 'Neuer Betreff'])
            ->assertRedirect(route('mailclient.drafts.index'))
            ->assertSessionHas('success', __('mailclient_compose.flash.saved'));

        $draft->refresh();
        $this->assertSame(2, $draft->version);
        $this->assertSame('Neuer Betreff', $draft->subject);
        // Nicht gesendete Felder bleiben stehen.
        $this->assertSame('Guten Tag, eine kurze Rückfrage.', $draft->body_text);
        $this->assertSame([['address' => 'empfang@example.test', 'name' => null]], $draft->to_addresses);
    }

    public function test_html_with_too_many_tags_is_rejected_instead_of_failing(): void {
        $anna = $this->orgUser();
        $account = $this->accountOf($anna);

        $this->actingAs($anna)->post(route('mailclient.drafts.store'), [
            'account' => $account->sqid,
            'body_html' => '<p>Guten Tag</p>' . str_repeat('<b>', 60_000),
        ], self::AUTOSAVE)->assertUnprocessable()->assertJsonValidationErrors(['body_html' => __('rich_text.error.too_complex')]);

        $this->assertSame(0, MailDraft::query()->count());
    }

    public function test_missing_recipient_still_saves(): void {
        $anna = $this->orgUser();
        $account = $this->accountOf($anna);

        $this->actingAs($anna)->post(route('mailclient.drafts.store'), [
            'account' => $account->sqid,
            'to_addresses' => '',
            'subject' => '',
            'body_text' => 'Nur eine Notiz.',
        ], self::AUTOSAVE)->assertCreated();

        $draft = MailDraft::query()->sole();
        $this->assertSame([], $draft->to_addresses);
        $this->assertNull($draft->subject);
        $this->assertSame('Nur eine Notiz.', $draft->body_text);
    }

    public function test_invalid_address_is_rejected_and_keeps_the_saved_draft(): void {
        $anna = $this->orgUser();
        $draft = $this->draftIn($this->accountOf($anna), $anna, ['subject' => 'Gespeichert']);

        $this->actingAs($anna)->put(route('mailclient.drafts.update', $draft), [
            'version' => 1,
            'to_addresses' => 'erika@example.test, keine-adresse',
            'subject' => 'Verloren?',
        ], self::AUTOSAVE)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['to_addresses' => __('mailclient_compose.error.address_invalid', ['address' => 'keine-adresse'])]);

        $draft->refresh();
        $this->assertSame(1, $draft->version);
        $this->assertSame('Gespeichert', $draft->subject);
        $this->assertSame([['address' => 'empfang@example.test', 'name' => null]], $draft->to_addresses);
    }

    public function test_header_injection_in_subject_and_names_is_rejected(): void {
        $anna = $this->orgUser();
        $account = $this->accountOf($anna);
        $draft = $this->draftIn($account, $anna);
        $injection = __('mailclient_compose.error.header_injection');

        $this->actingAs($anna)->put(route('mailclient.drafts.update', $draft), [
            'version' => 1,
            'subject' => "Rechnung\r\nBcc: fremd@example.test",
        ], self::AUTOSAVE)->assertStatus(422)->assertJsonValidationErrors(['subject' => $injection]);

        $this->actingAs($anna)->put(route('mailclient.drafts.update', $draft), [
            'version' => 1,
            'cc_addresses' => "\"Erika\nBcc: fremd@example.test\" <erika@example.test>",
        ], self::AUTOSAVE)->assertStatus(422)->assertJsonValidationErrors(['cc_addresses' => $injection]);

        $this->actingAs($anna)->post(route('mailclient.drafts.store'), [
            'account' => $account->sqid,
            'bcc_addresses' => "erika@example.test\r\nX-Kopf: 1",
        ], self::AUTOSAVE)->assertStatus(422)->assertJsonValidationErrors(['bcc_addresses' => $injection]);

        $this->assertSame(1, $draft->refresh()->version);
        $this->assertSame(1, MailDraft::query()->count());
    }

    public function test_recipient_limit_counts_all_fields(): void {
        $anna = $this->orgUser();
        $account = $this->accountOf($anna);
        $addresses = static fn (int $from, int $count): string => implode(', ', array_map(static fn (int $i): string => "person{$i}@example.test", range($from, $from + $count - 1)));

        $this->actingAs($anna)->post(route('mailclient.drafts.store'), [
            'account' => $account->sqid,
            'to_addresses' => $addresses(1, 60),
            'bcc_addresses' => $addresses(100, MailDraftService::MAX_RECIPIENTS - 59),
        ], self::AUTOSAVE)->assertStatus(422)->assertJsonValidationErrors(['to_addresses']);

        $this->actingAs($anna)->post(route('mailclient.drafts.store'), [
            'account' => $account->sqid,
            'to_addresses' => $addresses(1, 60),
            'bcc_addresses' => $addresses(100, MailDraftService::MAX_RECIPIENTS - 60),
        ], self::AUTOSAVE)->assertCreated();
    }

    public function test_second_tab_with_an_older_version_gets_a_conflict_and_overwrites_nothing(): void {
        $anna = $this->orgUser();
        $draft = $this->draftIn($this->accountOf($anna), $anna);

        // Tab 1 speichert zuerst.
        $this->actingAs($anna)->put(route('mailclient.drafts.update', $draft), ['version' => 1, 'body_text' => 'Stand aus Tab 1'], self::AUTOSAVE)
            ->assertOk()->assertJson(['version' => 2]);

        // Tab 2 kennt nur Version 1.
        $this->actingAs($anna)->put(route('mailclient.drafts.update', $draft), ['version' => 1, 'body_text' => 'Stand aus Tab 2'], self::AUTOSAVE)
            ->assertStatus(409)
            ->assertJson(['conflict' => true, 'version' => 2, 'message' => __('mailclient_compose.conflict.message')]);

        // Auch „Entwurf speichern“ aus dem Dialog bekommt den Konflikt als Meldung.
        $this->actingAs($anna)->withHeaders(['X-Entry-Dialog' => '1', 'Accept' => 'application/json'])
            ->put(route('mailclient.drafts.update', $draft), ['version' => 1, 'body_text' => 'Stand aus Tab 2'])
            ->assertStatus(409);

        $draft->refresh();
        $this->assertSame(2, $draft->version);
        $this->assertSame('Stand aus Tab 1', $draft->body_text);
    }

    public function test_drafts_of_others_answer_not_found(): void {
        $anna = $this->orgUser();
        $ben = $this->orgUser();
        $shared = MailAccount::factory()->sharedBy($anna)->create();
        MailAccountMember::factory()->create(['mail_account_id' => $shared->id, 'user_id' => $ben->id, 'can_edit' => true, 'can_send' => true]);
        $draft = $this->draftIn($shared, $anna, ['subject' => 'Vertraulicher Entwurf']);

        foreach ([$ben, $this->orgAdmin(), User::factory()->user()->create(['organization_id' => Organization::factory()->create()->id])] as $other) {
            $this->actingAs($other)->get(route('mailclient.drafts.edit', $draft))->assertNotFound();
            $this->actingAs($other)->put(route('mailclient.drafts.update', $draft), ['version' => 1, 'subject' => 'Übernommen'], self::AUTOSAVE)->assertNotFound();
            $this->actingAs($other)->put(route('mailclient.drafts.update', $draft), ['version' => 'kaputt'], self::AUTOSAVE)->assertNotFound();
            $this->actingAs($other)->delete(route('mailclient.drafts.destroy', $draft))->assertNotFound();
        }

        // Ben sieht den Entwurf weder in der Liste noch auf der Postfachseite.
        $this->actingAs($ben)->get(route('mailclient.drafts.index'))->assertOk()->assertDontSee('Vertraulicher Entwurf');
        $this->actingAs($ben)->get(route('mailclient.index', ['account' => $shared->sqid]))->assertOk()->assertDontSee('Vertraulicher Entwurf');

        $this->assertSame('Vertraulicher Entwurf', $draft->refresh()->subject);
    }

    public function test_read_only_members_cannot_compose(): void {
        $anna = $this->orgUser();
        $ben = $this->orgUser();
        $shared = MailAccount::factory()->sharedBy($anna)->create();
        MailAccountMember::factory()->create(['mail_account_id' => $shared->id, 'user_id' => $ben->id]);

        $this->actingAs($ben)->get(route('mailclient.drafts.create', ['account' => $shared->sqid]))->assertForbidden();
        $this->actingAs($ben)->post(route('mailclient.drafts.store'), ['account' => $shared->sqid, 'subject' => 'Versuch'], self::AUTOSAVE)->assertForbidden();
        $this->actingAs($ben)->get(route('mailclient.index', ['account' => $shared->sqid]))->assertOk()->assertDontSee(route('mailclient.drafts.create'), false);
        $this->assertSame(0, MailDraft::query()->count());

        // Ein fremdes Konto ist für die Auswahl unbekannt.
        $foreign = MailAccount::factory()->personalOf($anna)->create();
        $this->actingAs($ben)->post(route('mailclient.drafts.store'), ['account' => $foreign->sqid], self::AUTOSAVE)
            ->assertStatus(422)->assertJsonValidationErrors(['account' => __('mailclient_compose.error.account_invalid')]);

        // Wer das Recht verliert, kommt an seinen alten Entwurf nicht mehr heran.
        $member = MailAccountMember::query()->where('mail_account_id', $shared->id)->where('user_id', $ben->id)->firstOrFail();
        $member->forceFill(['can_edit' => true])->save();
        $draft = $this->draftIn($shared, $ben);
        $member->forceFill(['can_edit' => false])->save();
        $this->actingAs($ben)->get(route('mailclient.drafts.edit', $draft))->assertNotFound();
    }

    public function test_module_right_is_required(): void {
        $support = $this->userWithRole(UserRole::Support->value);
        $account = $this->accountOf($support);
        $draft = $this->draftIn($account, $support);

        $this->actingAs($support)->get(route('mailclient.drafts.index'))->assertForbidden();
        $this->actingAs($support)->get(route('mailclient.drafts.create'))->assertForbidden();
        $this->actingAs($support)->get(route('mailclient.drafts.edit', $draft))->assertForbidden();
        $this->actingAs($support)->put(route('mailclient.drafts.update', $draft), ['version' => 1], self::AUTOSAVE)->assertForbidden();
    }

    public function test_switching_the_mailbox_of_a_new_message(): void {
        $anna = $this->orgUser();
        $first = $this->accountOf($anna);
        $second = MailAccount::factory()->sharedBy($anna)->create();
        $draft = $this->draftIn($first, $anna);

        $this->actingAs($anna)->put(route('mailclient.drafts.update', $draft), ['version' => 1, 'account' => $second->sqid], self::AUTOSAVE)->assertOk();
        $this->assertSame((int) $second->id, (int) $draft->refresh()->mail_account_id);

        $this->actingAs($anna)->get(route('mailclient.drafts.edit', ['draft' => $draft, 'dialog' => 1]))
            ->assertOk()
            ->assertSee('name="account"', false)
            ->assertSee($first->name);
    }

    public function test_delete_removes_the_draft(): void {
        $anna = $this->orgUser();
        $draft = $this->draftIn($this->accountOf($anna), $anna);

        $this->actingAs($anna)->from(route('mailclient.drafts.index'))->delete(route('mailclient.drafts.destroy', $draft))
            ->assertRedirect(route('mailclient.drafts.index'))
            ->assertSessionHas('success', __('mailclient_compose.flash.deleted'));
        $this->assertModelMissing($draft);

        // Aus dem eigenständig geöffneten Dialog führt der Rücksprung nicht auf den gelöschten Entwurf.
        $other = $this->draftIn(MailAccount::factory()->personalOf($anna)->create(), $anna, ['mode' => MailDraftMode::New]);
        $this->actingAs($anna)->from(route('mailclient.drafts.edit', $other))->delete(route('mailclient.drafts.destroy', $other))
            ->assertRedirect(route('mailclient.drafts.index'));
    }
}
