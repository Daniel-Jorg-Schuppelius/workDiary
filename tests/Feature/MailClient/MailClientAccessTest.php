<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailClientAccessTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\MailClient;

use App\Enums\MailClient\{MailAccountEventKind, MailRight};
use App\Enums\User\UserRole;
use App\Models\MailClient\{MailAccount, MailAccountEvent, MailAccountMember, MailAttachment, MailDispatch, MailDraft, MailFolder, MailMessage};
use App\Models\Platform\{Organization, User};
use App\Modules\Manifests\MailClientManifest;
use App\Services\MailClient\Exceptions\MailMembershipException;
use App\Services\MailClient\MailAccountAccess;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, File, Gate};
use InvalidArgumentException;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Abnahme MVP-2034: Postfachinhalt öffnet nur die Mitgliedschaft — nicht die
 * Organisation, nicht die Rolle (auch nicht Org-Admin). Persönliche Postfächer
 * haben genau ein Mitglied; Entwürfe und Versandaufträge bleiben bei ihrer Person.
 */
final class MailClientAccessTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private MailAccountAccess $access;

    protected function setUp(): void {
        parent::setUp();
        Carbon::setTestNow('2026-12-17 10:00:00');
        $this->setUpOrganization();
        $this->access = app(MailAccountAccess::class);
    }

    /** @return array{account: MailAccount, message: MailMessage, attachment: MailAttachment, draft: MailDraft, dispatch: MailDispatch} */
    private function mailboxOf(MailAccount $account): array {
        $folder = MailFolder::factory()->create(['mail_account_id' => $account->id]);
        $message = MailMessage::factory()->create(['mail_folder_id' => $folder->id, 'subject' => 'Vertrauliche Anfrage ' . $account->id]);

        return [
            'account' => $account,
            'message' => $message,
            'attachment' => MailAttachment::factory()->create(['mail_message_id' => $message->id]),
            'draft' => MailDraft::factory()->create(['mail_account_id' => $account->id]),
            'dispatch' => MailDispatch::factory()->create(['mail_account_id' => $account->id]),
        ];
    }

    /** @param  array{account: MailAccount, message: MailMessage, attachment: MailAttachment, draft: MailDraft, dispatch: MailDispatch}  $box */
    private function assertNoContentFor(User $user, array $box): void {
        $this->assertFalse(Gate::forUser($user)->allows('view', $box['account']));
        $this->assertFalse(Gate::forUser($user)->allows('view', $box['message']));
        $this->assertFalse(Gate::forUser($user)->allows('view', $box['attachment']));
        $this->assertFalse(Gate::forUser($user)->allows('view', $box['draft']));
        $this->assertFalse(Gate::forUser($user)->allows('view', $box['dispatch']));
        $this->assertSame(0, MailAccount::query()->withoutGlobalScopes()->accessibleTo($user, MailRight::Read)->count());
        $this->assertSame(0, MailFolder::query()->withoutGlobalScopes()->accessibleTo($user, MailRight::Read)->count());
        $this->assertSame(0, MailMessage::query()->withoutGlobalScopes()->accessibleTo($user, MailRight::Read)->count());
        $this->assertSame(0, MailAttachment::query()->withoutGlobalScopes()->accessibleTo($user, MailRight::Read)->count());
        $this->assertSame(0, MailDraft::query()->withoutGlobalScopes()->accessibleTo($user, MailRight::Edit)->count());
        $this->assertSame(0, MailDispatch::query()->withoutGlobalScopes()->accessibleTo($user, MailRight::Send)->count());
    }

    public function test_owner_reaches_own_mailbox(): void {
        $anna = $this->orgUser();
        $box = $this->mailboxOf(MailAccount::factory()->personalOf($anna)->create());

        foreach (['account', 'message', 'attachment', 'draft', 'dispatch'] as $key) {
            $this->assertTrue(Gate::forUser($anna)->allows('view', $box[$key]), $key);
        }
        $this->assertSame([(int) $box['account']->id], $this->access->accounts($anna)->modelKeys());
        $this->assertSame(1, MailMessage::query()->withoutGlobalScopes()->accessibleTo($anna, MailRight::Read)->count());
    }

    public function test_colleague_in_same_organization_sees_nothing_of_a_personal_mailbox(): void {
        $anna = $this->orgUser();
        $ben = $this->orgUser();
        $box = $this->mailboxOf(MailAccount::factory()->personalOf($anna)->create());

        $this->assertNoContentFor($ben, $box);
        $this->actingAs($ben)->get(route('mailclient.index'))
            ->assertOk()
            ->assertSee(__('mailclient.empty_title'))
            ->assertDontSee($box['account']->email_address);
    }

    public function test_other_organization_sees_nothing_even_with_a_stray_membership_row(): void {
        $anna = $this->orgUser();
        $shared = MailAccount::factory()->sharedBy($anna)->create();
        $box = $this->mailboxOf($shared);

        $foreignOrg = Organization::factory()->create();
        $stranger = User::factory()->user()->create(['organization_id' => $foreignOrg->id]);

        try {
            MailAccountMember::create(['mail_account_id' => $shared->id, 'user_id' => $stranger->id]);
            $this->fail('Mitglied aus fremder Organisation wurde angenommen.');
        } catch (MailMembershipException) {
        }

        // Selbst eine an den Modellregeln vorbei geschriebene Zeile öffnet nichts.
        DB::table('mail_account_members')->insert([
            'organization_id' => $foreignOrg->id, 'mail_account_id' => $shared->id, 'user_id' => $stranger->id,
            'can_read' => true, 'can_edit' => true, 'can_send' => true, 'can_manage' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->assertNoContentFor($stranger, $box);
    }

    public function test_org_admin_gets_no_mail_content_by_role(): void {
        $anna = $this->orgUser();
        $admin = $this->orgAdmin();
        $box = $this->mailboxOf(MailAccount::factory()->personalOf($anna)->create());
        $sharedBox = $this->mailboxOf(MailAccount::factory()->sharedBy($anna)->create());

        $this->assertTrue($admin->can('mailclient.use'));
        $this->assertTrue(Gate::forUser($admin)->allows('viewDiagnostics', MailAccount::class));
        $this->assertNoContentFor($admin, $box);
        $this->assertNoContentFor($admin, $sharedBox);
        $this->actingAs($admin)->get(route('mailclient.index'))
            ->assertOk()
            ->assertDontSee($box['account']->email_address)
            ->assertDontSee($sharedBox['account']->email_address);
    }

    public function test_personal_mailbox_has_exactly_one_member(): void {
        $anna = $this->orgUser();
        $ben = $this->orgUser();
        $account = MailAccount::factory()->personalOf($anna)->create();
        $box = $this->mailboxOf($account);

        $member = MailAccountMember::query()->where('mail_account_id', $account->id)->sole();
        $this->assertSame((int) $anna->id, (int) $member->user_id);
        $this->assertTrue($member->can_read && $member->can_edit && $member->can_send && $member->can_manage);

        $this->expectException(MailMembershipException::class);
        try {
            MailAccountMember::create(['mail_account_id' => $account->id, 'user_id' => $ben->id, 'can_read' => true]);
        } finally {
            DB::table('mail_account_members')->insert([
                'organization_id' => $this->organization->id, 'mail_account_id' => $account->id, 'user_id' => $ben->id,
                'can_read' => true, 'can_edit' => true, 'can_send' => true, 'can_manage' => true,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            // Eine fremde Mitgliedszeile am persönlichen Postfach wirkt nicht.
            $this->assertNoContentFor($ben, $box);
        }
    }

    public function test_shared_mailbox_rights_follow_membership_and_revocation_is_immediate(): void {
        $anna = $this->orgUser();
        $ben = $this->orgUser();
        $account = MailAccount::factory()->sharedBy($anna)->create();
        $box = $this->mailboxOf($account);
        $this->actingAs($anna);

        $member = MailAccountMember::create(['mail_account_id' => $account->id, 'user_id' => $ben->id, 'can_read' => true]);
        $this->assertTrue(Gate::forUser($ben)->allows('view', $box['message']));
        $this->assertTrue(Gate::forUser($ben)->allows('view', $box['attachment']));
        $this->assertFalse(Gate::forUser($ben)->allows('update', $box['message']));
        $this->assertFalse(Gate::forUser($ben)->allows('send', $account));
        $this->assertFalse(Gate::forUser($ben)->allows('update', $account));

        $member->update(['can_edit' => true, 'can_send' => true]);
        $this->assertTrue(Gate::forUser($ben)->allows('update', $box['message']));
        $this->assertTrue(Gate::forUser($ben)->allows('send', $account));
        $this->assertFalse(Gate::forUser($ben)->allows('update', $account));

        $member->delete();
        $this->assertFalse(Gate::forUser($ben)->allows('view', $box['message']));
        $this->assertSame(0, MailMessage::query()->withoutGlobalScopes()->accessibleTo($ben, MailRight::Read)->count());

        $events = MailAccountEvent::query()->where('mail_account_id', $account->id)->orderBy('id')->get();
        $this->assertSame(
            [MailAccountEventKind::MemberAdded, MailAccountEventKind::MemberAdded, MailAccountEventKind::MemberChanged, MailAccountEventKind::MemberRemoved],
            $events->pluck('event')->all(),
        );
        $this->assertSame((int) $ben->id, $events->last()->payload['user_id']);
    }

    public function test_drafts_and_dispatches_stay_with_their_person(): void {
        $anna = $this->orgUser();
        $ben = $this->orgUser();
        $account = MailAccount::factory()->sharedBy($anna)->create();
        MailAccountMember::create(['mail_account_id' => $account->id, 'user_id' => $ben->id, 'can_read' => true, 'can_edit' => true, 'can_send' => true]);
        $draft = MailDraft::factory()->create(['mail_account_id' => $account->id, 'author_user_id' => $anna->id]);
        $dispatch = MailDispatch::factory()->create(['mail_account_id' => $account->id, 'user_id' => $anna->id]);

        $this->assertTrue(Gate::forUser($anna)->allows('update', $draft));
        $this->assertTrue(Gate::forUser($anna)->allows('cancel', $dispatch));
        $this->assertFalse(Gate::forUser($ben)->allows('view', $draft));
        $this->assertFalse(Gate::forUser($ben)->allows('view', $dispatch));

        // Ohne Bearbeitungsrecht ist auch der eigene Entwurf zu.
        $own = MailDraft::factory()->create(['mail_account_id' => $account->id, 'author_user_id' => $ben->id]);
        MailAccountMember::query()->where('mail_account_id', $account->id)->where('user_id', $ben->id)->sole()->update(['can_edit' => false]);
        $this->assertFalse(Gate::forUser($ben)->allows('update', $own));
    }

    public function test_deactivated_user_loses_access(): void {
        $anna = $this->orgUser();
        $box = $this->mailboxOf(MailAccount::factory()->personalOf($anna)->create());
        $anna->forceFill(['deactivated_at' => now()])->save();

        $this->assertNoContentFor($anna->fresh(), $box);
    }

    public function test_page_needs_the_module_right(): void {
        $support = $this->userWithRole(UserRole::Support->value);
        $this->actingAs($support)->get(route('mailclient.index'))->assertForbidden();

        $anna = $this->orgUser();
        $account = MailAccount::factory()->personalOf($anna)->create(['name' => 'Annas Postfach']);
        $this->actingAs($anna)->get(route('mailclient.index'))
            ->assertOk()
            ->assertSee('Annas Postfach')
            ->assertSee($account->email_address);
    }

    public function test_journal_rejects_mail_content(): void {
        $account = MailAccount::factory()->personalOf($this->orgUser())->create();

        $this->expectException(InvalidArgumentException::class);
        $account->record(MailAccountEventKind::SyncFailed, ['subject' => 'Vertraulich']);
    }

    public function test_credentials_and_content_are_hidden_and_encrypted(): void {
        $account = MailAccount::factory()->personalOf($this->orgUser())->create(['password' => 'geheim-123', 'oauth_refresh_token' => 'rt-geheim']);
        $box = $this->mailboxOf($account);

        $this->assertArrayNotHasKey('password', $account->toArray());
        $this->assertArrayNotHasKey('oauth_refresh_token', $account->toArray());
        $this->assertStringNotContainsString('geheim-123', (string) DB::table('mail_accounts')->where('id', $account->id)->value('password'));
        $this->assertStringNotContainsString('anbei', (string) DB::table('mail_messages')->where('id', $box['message']->id)->value('snippet'));
        $this->assertStringNotContainsString('Rückfrage', (string) DB::table('mail_drafts')->where('id', $box['draft']->id)->value('body_text'));
        $this->assertArrayNotHasKey('payload', $box['dispatch']->toArray());
    }

    /** Die Migrationen des Mailclients legen nur eigene Tabellen an; Versandidentitäten bleiben unberührt. */
    public function test_migrations_leave_sending_identities_untouched(): void {
        $own = (new MailClientManifest)->tables();
        $files = File::glob(database_path('migrations/2027_05_15_1*.php'));
        $this->assertCount(3, $files);

        $touched = [];
        foreach ($files as $file) {
            $source = (string) File::get($file);
            preg_match_all('/(?:Schema::(?:create|table|drop|dropIfExists|rename)|DB::table|->(?:constrained|on))\(\s*\'([a-z_]+)\'/', $source, $m);
            $touched = [...$touched, ...$m[1]];
        }
        $this->assertContains('mail_accounts', $touched);
        $foreign = array_values(array_diff(array_unique($touched), $own, ['organizations', 'users']));
        $this->assertSame([], $foreign, 'Mailclient-Migrationen berühren fremde Tabellen.');
        $this->assertNotContains('email_connections', $touched);
        $this->assertNotContains('msgraph_mail_connections', $touched);
    }
}
