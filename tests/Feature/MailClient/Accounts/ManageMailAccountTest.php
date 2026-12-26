<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ManageMailAccountTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\MailClient\Accounts;

use App\Enums\MailClient\{MailAccountEventKind, MailAccountStatus};
use App\Models\MailClient\{MailAccount, MailAccountEvent, MailAccountMember};
use App\Models\Platform\{Organization, User};
use App\Services\MailClient\Dto\ConnectionTestResult;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\WithOrganization;
use Tests\Support\MailClient\{FakeAuthorizingMailProvider, FakeMailProvider};
use Tests\TestCase;

/**
 * Abnahme MVP-2035, Verwalten: Verbindungstest mit Status und Journal,
 * Bearbeiten ohne Passwortverlust, Pausieren, Fortsetzen und Trennen über den
 * Statusvertrag; nur Mitglieder mit „Verwalten“, sonst 403 bzw. 404 ohne
 * Mitgliedschaft. Passwort und Tokens stehen nirgends im Klartext.
 */
final class ManageMailAccountTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private const string SECRET = 'Geheim-Passwort-7391';

    private FakeMailProvider $fake;

    protected function setUp(): void {
        parent::setUp();
        Carbon::setTestNow('2026-12-17 10:00:00');
        $this->setUpOrganization();
        $this->fake = FakeMailProvider::register();
        config(['plugins.allow_private_network_opt_in' => true]);
    }

    private function imapAccountOf(User $owner, MailAccountStatus $status = MailAccountStatus::Pending): MailAccount {
        return MailAccount::factory()->personalOf($owner)->status($status)->create([
            'name' => 'Annas Postfach',
            'username' => 'anna@example.test',
            'password' => self::SECRET,
            'imap_host' => 'imap.example.test',
            'imap_port' => 993,
            'imap_encryption' => 'ssl',
            'smtp_host' => 'smtp.example.test',
            'smtp_port' => 587,
            'smtp_encryption' => 'tls',
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function updatePayload(MailAccount $account, array $overrides = []): array {
        return array_merge([
            'name' => 'Umbenannt',
            'email_address' => $account->email_address,
            'display_name' => 'Anna B.',
            'username' => 'anna@example.test',
            'password' => '',
            'imap_host' => 'imap.example.test',
            'imap_port' => 993,
            'imap_encryption' => 'ssl',
            'smtp_host' => 'smtp.example.test',
            'smtp_port' => 465,
            'smtp_encryption' => 'ssl',
            'initial_sync_days' => 30,
        ], $overrides);
    }

    /** @return list<MailAccountEventKind> Kontoereignisse ohne die Mitgliedschaft, die mit dem Konto entsteht */
    private function journal(MailAccount $account): array {
        return array_values(MailAccountEvent::query()->where('mail_account_id', $account->id)->where('event', '!=', MailAccountEventKind::MemberAdded->value)->orderBy('id')->get()
            ->map(static fn (MailAccountEvent $event): MailAccountEventKind => $event->event)->all());
    }

    public function test_successful_connection_test_activates_and_journals(): void {
        $anna = $this->orgUser();
        $account = $this->imapAccountOf($anna);
        $account->forceFill(['last_sync_error' => 'unavailable', 'consecutive_failures' => 3])->save();

        $this->actingAs($anna)->from(route('mailclient.accounts.index'))->post(route('mailclient.accounts.test', $account))
            ->assertRedirect(route('mailclient.accounts.index'))
            ->assertSessionHas('success', __('mailclient_accounts.flash.test_ok_activated', ['name' => 'Annas Postfach']));

        $account->refresh();
        $this->assertSame(MailAccountStatus::Active, $account->status);
        $this->assertNull($account->last_sync_error);
        $this->assertSame(0, $account->consecutive_failures);
        $this->assertSame([MailAccountEventKind::Connected], $this->journal($account));
        $this->assertSame((int) $anna->id, (int) MailAccountEvent::query()->where('event', MailAccountEventKind::Connected->value)->sole()->actor_user_id);

        // Ein zweiter Test ändert nichts mehr.
        $this->actingAs($anna)->post(route('mailclient.accounts.test', $account))->assertSessionHas('success', __('mailclient_accounts.flash.test_ok', ['name' => 'Annas Postfach']));
        $this->assertCount(1, $this->journal($account));
    }

    public function test_rejected_login_sets_auth_failed_and_a_later_success_recovers(): void {
        $anna = $this->orgUser();
        $account = $this->imapAccountOf($anna, MailAccountStatus::Active);
        $this->fake->connection = new ConnectionTestResult(false, 'auth');

        $this->actingAs($anna)->post(route('mailclient.accounts.test', $account))
            ->assertSessionHas('error', __('mailclient_accounts.flash.test_failed', ['name' => 'Annas Postfach', 'reason' => __('mailclient_accounts.test_error.auth')]));
        $this->assertSame(MailAccountStatus::AuthFailed, $account->refresh()->status);
        $this->assertSame([MailAccountEventKind::AuthFailed], $this->journal($account));

        $this->fake->connection = new ConnectionTestResult(true);
        $this->actingAs($anna)->post(route('mailclient.accounts.test', $account))->assertSessionHas('success');
        $this->assertSame(MailAccountStatus::Active, $account->refresh()->status);
        $this->assertSame([MailAccountEventKind::AuthFailed, MailAccountEventKind::Connected], $this->journal($account));
    }

    public function test_other_failures_keep_the_status_and_show_only_the_translated_code(): void {
        $anna = $this->orgUser();
        $account = $this->imapAccountOf($anna);
        $this->fake->connection = new ConnectionTestResult(false, 'certificate');

        $this->actingAs($anna)->post(route('mailclient.accounts.test', $account))
            ->assertSessionHas('error', __('mailclient_accounts.flash.test_failed', ['name' => 'Annas Postfach', 'reason' => __('mailclient_accounts.test_error.certificate')]));
        $this->assertSame(MailAccountStatus::Pending, $account->refresh()->status);

        $this->fake->connection = new ConnectionTestResult(false, 'Zugang verweigert für ' . self::SECRET);
        $this->actingAs($anna)->post(route('mailclient.accounts.test', $account))
            ->assertSessionHas('error', __('mailclient_accounts.flash.test_failed', ['name' => 'Annas Postfach', 'reason' => __('mailclient_accounts.test_error.unknown')]));
    }

    public function test_connection_test_of_a_switched_off_provider_changes_nothing(): void {
        $anna = $this->orgUser();
        $account = $this->imapAccountOf($anna);
        $account->forceFill(['provider' => 'msgraph'])->save();

        $this->actingAs($anna)->post(route('mailclient.accounts.test', $account))
            ->assertSessionHas('error', __('mailclient_accounts.flash.test_failed', ['name' => 'Annas Postfach', 'reason' => __('mailclient_accounts.test_error.provider_unavailable')]));
        $this->assertSame(MailAccountStatus::Pending, $account->refresh()->status);

        $this->actingAs($anna)->get(route('mailclient.accounts.edit', $account))->assertOk()
            ->assertSee(__('mailclient_accounts.dialog.provider_unavailable'))
            ->assertDontSee('name="imap_host"', false);
        $this->actingAs($anna)->put(route('mailclient.accounts.update', $account), $this->updatePayload($account))->assertSessionHasErrors(['provider']);
        $this->actingAs($anna)->get(route('mailclient.accounts.index'))->assertSee(__('mailclient_accounts.provider_unavailable'));
    }

    public function test_password_never_leaves_the_server(): void {
        $anna = $this->orgUser();
        $this->actingAs($anna)->post(route('mailclient.accounts.store'), [
            'kind' => 'personal', 'provider' => FakeMailProvider::KEY, 'name' => 'Annas Postfach',
            'email_address' => 'anna@example.test', 'username' => 'anna@example.test', 'password' => self::SECRET,
            'imap_host' => 'imap.example.test', 'imap_port' => 993, 'imap_encryption' => 'ssl',
            'smtp_host' => 'smtp.example.test', 'smtp_port' => 587, 'smtp_encryption' => 'tls', 'initial_sync_days' => 30,
        ])->assertSessionHasNoErrors();
        $account = MailAccount::query()->sole();
        $this->actingAs($anna)->post(route('mailclient.accounts.test', $account));
        $this->actingAs($anna)->post(route('mailclient.accounts.pause', $account));
        $this->actingAs($anna)->put(route('mailclient.accounts.update', $account), $this->updatePayload($account))->assertSessionHasNoErrors();

        $this->assertSame(self::SECRET, $account->refresh()->password);
        $this->assertStringNotContainsString(self::SECRET, (string) DB::table('mail_accounts')->value('password'));
        $this->assertStringNotContainsString(self::SECRET, json_encode($account->toArray(), JSON_THROW_ON_ERROR));

        $this->actingAs($anna)->get(route('mailclient.accounts.index'))->assertOk()->assertDontSee(self::SECRET);
        $this->actingAs($anna)->get(route('mailclient.accounts.edit', $account))->assertOk()
            ->assertSee('name="password"', false)
            ->assertDontSee(self::SECRET);

        $audit = DB::table('audit_logs')->where('auditable_id', $account->id)->get();
        $this->assertGreaterThanOrEqual(2, $audit->count());
        $this->assertStringNotContainsString(self::SECRET, json_encode($audit, JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString(self::SECRET, json_encode(DB::table('audit_logs')->get(), JSON_THROW_ON_ERROR));

        $events = DB::table('mail_account_events')->get();
        $this->assertGreaterThanOrEqual(2, $events->count());
        $this->assertStringNotContainsString(self::SECRET, json_encode($events, JSON_THROW_ON_ERROR));
    }

    public function test_editing_keeps_an_empty_password_and_replaces_a_new_one(): void {
        $anna = $this->orgUser();
        $account = $this->imapAccountOf($anna, MailAccountStatus::Active);

        $this->actingAs($anna)->put(route('mailclient.accounts.update', $account), $this->updatePayload($account))
            ->assertRedirect(route('mailclient.accounts.index'))->assertSessionHasNoErrors();
        $account->refresh();
        $this->assertSame('Umbenannt', $account->name);
        $this->assertSame(465, $account->smtp_port);
        $this->assertSame(self::SECRET, $account->password);
        $this->assertSame(MailAccountStatus::Active, $account->status);
        $this->assertSame((int) $anna->id, (int) $account->updated_by);

        $this->actingAs($anna)->put(route('mailclient.accounts.update', $account), $this->updatePayload($account, ['password' => 'Neues-Passwort-42']))->assertSessionHasNoErrors();
        $this->assertSame('Neues-Passwort-42', $account->refresh()->password);
    }

    public function test_editing_rejects_protected_targets_and_ignores_a_non_admin_opt_in(): void {
        $anna = $this->orgUser();
        $account = $this->imapAccountOf($anna, MailAccountStatus::Active);

        $this->actingAs($anna)->put(route('mailclient.accounts.update', $account), $this->updatePayload($account, ['smtp_host' => '192.168.1.10', 'is_private_network_allowed' => '1']))
            ->assertSessionHasErrors(['smtp_host']);
        $account->refresh();
        $this->assertSame('smtp.example.test', $account->smtp_host);
        $this->assertFalse($account->is_private_network_allowed);
    }

    public function test_admin_opt_in_survives_an_edit_by_a_non_admin_co_manager(): void {
        $admin = $this->orgAdmin();
        $ben = $this->orgUser();
        $account = MailAccount::factory()->sharedBy($admin)->status(MailAccountStatus::Active)->create([
            'username' => 'team@example.test', 'password' => self::SECRET, 'is_private_network_allowed' => true,
            'imap_host' => '10.0.0.5', 'imap_port' => 993, 'imap_encryption' => 'ssl',
            'smtp_host' => '10.0.0.5', 'smtp_port' => 587, 'smtp_encryption' => 'tls',
        ]);
        MailAccountMember::create(['mail_account_id' => $account->id, 'user_id' => $ben->id, 'can_read' => true, 'can_manage' => true]);

        $this->actingAs($ben)->put(route('mailclient.accounts.update', $account), $this->updatePayload($account, [
            'imap_host' => '10.0.0.5', 'smtp_host' => '10.0.0.5', 'is_private_network_allowed' => '0',
        ]))->assertSessionHasNoErrors();
        $this->assertTrue($account->refresh()->is_private_network_allowed);
    }

    public function test_pause_resume_and_disconnect_follow_the_status_contract(): void {
        $anna = $this->orgUser();
        $account = $this->imapAccountOf($anna, MailAccountStatus::Active);
        $account->forceFill(['oauth_access_token' => 'token-abc', 'oauth_refresh_token' => 'refresh-xyz'])->save();

        $this->actingAs($anna)->post(route('mailclient.accounts.pause', $account))->assertSessionHas('success');
        $account->refresh();
        $this->assertSame(MailAccountStatus::Paused, $account->status);
        $this->assertNotNull($account->paused_at);

        // Fortsetzen nur aus „Pausiert“; ein zweites Pausieren ist kein Übergang.
        $this->actingAs($anna)->from(route('mailclient.accounts.index'))->post(route('mailclient.accounts.pause', $account))->assertSessionHasErrors(['status']);
        $this->actingAs($anna)->post(route('mailclient.accounts.resume', $account))->assertSessionHas('success');
        $account->refresh();
        $this->assertSame(MailAccountStatus::Active, $account->status);
        $this->assertNull($account->paused_at);

        $this->actingAs($anna)->post(route('mailclient.accounts.disconnect', $account))->assertSessionHas('success');
        $account->refresh();
        $this->assertSame(MailAccountStatus::Disconnected, $account->status);
        $this->assertNotNull($account->disconnected_at);
        $this->assertNull($account->password);
        $this->assertNull($account->oauth_access_token);
        $this->assertNull($account->oauth_refresh_token);
        $this->assertSame('imap.example.test', $account->imap_host);

        $this->assertSame([MailAccountEventKind::Paused, MailAccountEventKind::Resumed, MailAccountEventKind::Disconnected], $this->journal($account));

        // Getrennt: kein Test, kein Fortsetzen; Neu verbinden verlangt das Passwort wieder.
        $this->actingAs($anna)->post(route('mailclient.accounts.test', $account))->assertSessionHas('warning');
        $this->actingAs($anna)->from(route('mailclient.accounts.index'))->post(route('mailclient.accounts.resume', $account))->assertSessionHasErrors(['status']);
        $this->actingAs($anna)->get(route('mailclient.accounts.index'))->assertSee(route('mailclient.accounts.edit', $account), false)
            ->assertDontSee(route('mailclient.accounts.disconnect', $account), false);
        $this->actingAs($anna)->put(route('mailclient.accounts.update', $account), $this->updatePayload($account))->assertSessionHasErrors(['password']);
        $this->actingAs($anna)->put(route('mailclient.accounts.update', $account), $this->updatePayload($account, ['password' => 'Neues-Passwort-42']))
            ->assertSessionHas('success', __('mailclient_accounts.flash.reconnected', ['name' => 'Umbenannt']));
        $account->refresh();
        $this->assertSame(MailAccountStatus::Pending, $account->status);
        $this->assertNull($account->disconnected_at);
    }

    public function test_pending_sign_in_account_is_not_tested_and_auth_failed_offers_the_sign_in_again(): void {
        FakeAuthorizingMailProvider::register();
        $anna = $this->orgUser();
        $account = MailAccount::factory()->personalOf($anna)->status(MailAccountStatus::Pending)->create(['provider' => FakeAuthorizingMailProvider::KEY]);

        $this->actingAs($anna)->post(route('mailclient.accounts.test', $account))->assertSessionHas('info');
        $this->assertSame(MailAccountStatus::Pending, $account->refresh()->status);

        $account->forceFill(['status' => MailAccountStatus::AuthFailed])->save();
        $this->actingAs($anna)->get(route('mailclient.accounts.index'))
            ->assertSee('action="' . FakeAuthorizingMailProvider::startUrl($account) . '"', false);
    }

    public function test_new_address_of_a_signed_in_shared_mailbox_requires_a_new_sign_in(): void {
        FakeAuthorizingMailProvider::register();
        $anna = $this->orgUser();
        $account = MailAccount::factory()->sharedBy($anna)->status(MailAccountStatus::Active)->create([
            'provider' => FakeAuthorizingMailProvider::KEY,
            'email_address' => 'team@example.test',
            'graph_mailbox_address' => 'team@example.test',
            'oauth_access_token' => 'token-abc',
            'oauth_refresh_token' => 'refresh-xyz',
        ]);
        $payload = ['name' => 'Team', 'email_address' => 'TEAM@example.test', 'initial_sync_days' => 30];

        // Gleiche Adresse in anderer Schreibweise ändert nichts an der Anmeldung.
        $this->actingAs($anna)->put(route('mailclient.accounts.update', $account), $payload)->assertSessionHas('success');
        $account->refresh();
        $this->assertSame(MailAccountStatus::Active, $account->status);
        $this->assertSame('token-abc', $account->oauth_access_token);

        $this->actingAs($anna)->put(route('mailclient.accounts.update', $account), ['email_address' => 'vertrieb@example.test'] + $payload)->assertSessionHas('success');
        $account->refresh();
        $this->assertSame(MailAccountStatus::AuthFailed, $account->status);
        $this->assertSame('vertrieb@example.test', $account->email_address);
        $this->assertNull($account->graph_mailbox_address);
        $this->assertNull($account->oauth_access_token);
        $this->assertNull($account->oauth_refresh_token);
        $this->assertSame([MailAccountEventKind::AuthFailed], $this->journal($account));
        $this->actingAs($anna)->get(route('mailclient.accounts.index'))
            ->assertSee('action="' . FakeAuthorizingMailProvider::startUrl($account) . '"', false);
    }

    public function test_foreign_organization_foreign_mailbox_and_missing_membership_are_404(): void {
        $anna = $this->orgUser();
        $ben = $this->orgUser();
        $admin = $this->orgAdmin();
        $annas = $this->imapAccountOf($anna, MailAccountStatus::Active);
        $shared = MailAccount::factory()->sharedBy($anna)->status(MailAccountStatus::Active)->create();

        $otherOrg = Organization::factory()->create();
        $stranger = User::factory()->admin()->create(['organization_id' => $otherOrg->id]);

        foreach ([[$ben, $annas], [$admin, $annas], [$admin, $shared], [$stranger, $annas]] as [$user, $account]) {
            $this->actingAs($user)->get(route('mailclient.accounts.edit', $account))->assertNotFound();
            $this->actingAs($user)->put(route('mailclient.accounts.update', $account), $this->updatePayload($account))->assertNotFound();
            $this->actingAs($user)->post(route('mailclient.accounts.test', $account))->assertNotFound();
            $this->actingAs($user)->post(route('mailclient.accounts.pause', $account))->assertNotFound();
            $this->actingAs($user)->post(route('mailclient.accounts.disconnect', $account))->assertNotFound();
        }
        $this->assertSame(MailAccountStatus::Active, $annas->refresh()->status);
        $this->assertSame(MailAccountStatus::Active, $shared->refresh()->status);
    }

    public function test_member_without_manage_right_cannot_edit(): void {
        $anna = $this->orgUser();
        $ben = $this->orgUser();
        $shared = MailAccount::factory()->sharedBy($anna)->status(MailAccountStatus::Active)->create(['name' => 'Team']);
        MailAccountMember::create(['mail_account_id' => $shared->id, 'user_id' => $ben->id, 'can_read' => true, 'can_edit' => true, 'can_send' => true]);

        $this->actingAs($ben)->get(route('mailclient.accounts.edit', $shared))->assertForbidden();
        $this->actingAs($ben)->put(route('mailclient.accounts.update', $shared), ['name' => 'Gekapert', 'initial_sync_days' => 30])->assertForbidden();
        $this->actingAs($ben)->post(route('mailclient.accounts.test', $shared))->assertForbidden();
        $this->actingAs($ben)->post(route('mailclient.accounts.pause', $shared))->assertForbidden();
        $this->actingAs($ben)->post(route('mailclient.accounts.disconnect', $shared))->assertForbidden();
        $this->assertSame('Team', $shared->refresh()->name);
        $this->assertSame(MailAccountStatus::Active, $shared->status);
    }

    public function test_manager_without_read_right_still_manages_the_mailbox(): void {
        $anna = $this->orgUser();
        $ben = $this->orgUser();
        $shared = MailAccount::factory()->sharedBy($anna)->status(MailAccountStatus::Active)->create(['name' => 'Team']);
        MailAccountMember::create(['mail_account_id' => $shared->id, 'user_id' => $ben->id, 'can_read' => false, 'can_manage' => true]);

        $this->actingAs($ben)->get(route('mailclient.accounts.index'))->assertSee('Team')->assertSee(route('mailclient.accounts.edit', $shared), false);
        $this->actingAs($ben)->post(route('mailclient.accounts.pause', $shared))->assertSessionHas('success');
        $this->assertSame(MailAccountStatus::Paused, $shared->refresh()->status);
    }

    public function test_connection_test_is_throttled(): void {
        $anna = $this->orgUser();
        $account = $this->imapAccountOf($anna, MailAccountStatus::Active);

        for ($i = 0; $i < 6; $i++) {
            $this->actingAs($anna)->post(route('mailclient.accounts.test', $account))->assertRedirect();
        }
        $this->actingAs($anna)->post(route('mailclient.accounts.test', $account))->assertStatus(429);
    }
}
