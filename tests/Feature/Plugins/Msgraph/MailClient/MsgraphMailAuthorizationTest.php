<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MsgraphMailAuthorizationTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Plugins\Msgraph\MailClient;

use App\Enums\MailClient\{MailAccountEventKind, MailAccountStatus, MailSyncOutcome};
use App\Models\MailClient\{MailAccount, MailAccountEvent, MailAccountMember};
use App\Models\Platform\{Organization, PluginSetting, User};
use App\Plugins\Msgraph\Api\MsgraphMailboxClient;
use App\Services\MailClient\MailSyncService;
use Carbon\Carbon;
use GuzzleHttp\Psr7\Response as Psr7Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Psr\Http\Message\RequestInterface;
use Tests\Support\FakePluginHttp;
use Tests\TestCase;

/**
 * Benutzergebundene Microsoft-Anmeldung eines Mailclient-Kontos (MVP-2036):
 * Start mit state und PKCE, Rückweg mit allen Abbruchfällen und die
 * serialisierte Token-Erneuerung.
 */
final class MsgraphMailAuthorizationTest extends TestCase {
    use FakesGraphMailClient;
    use RefreshDatabase;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpGraphMailClient();
    }

    /** @param  array<string, mixed>  $attributes */
    private function pendingAccount(User $user, bool $shared = false, array $attributes = []): MailAccount {
        return $this->graphAccount($user, $attributes + [
            'status' => MailAccountStatus::Pending,
            'email_address' => $shared ? 'team@example.test' : '',
            'oauth_access_token' => null,
            'oauth_refresh_token' => null,
            'oauth_expires_at' => null,
            'oauth_user_id' => null,
        ], $shared);
    }

    /** @return TestResponse<\Illuminate\Http\Response> */
    private function startSignIn(User $user, MailAccount $account): TestResponse {
        return $this->actingAs($user)->post(route('mailclient.msgraph.oauth.start', $account));
    }

    /** Startet die Anmeldung und gibt den state aus der Weiterleitung zurück. */
    private function startedState(User $user, MailAccount $account): string {
        return self::queryOf((string) $this->startSignIn($user, $account)->assertRedirect()->headers->get('Location'))['state'];
    }

    /** @return array<array-key, string> Textparameter einer Weiterleitungs-URL */
    private static function queryOf(string $location): array {
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

        return array_filter($query, is_string(...));
    }

    /**
     * @param  array<string, string>  $query
     * @return TestResponse<\Illuminate\Http\Response>
     */
    private function returnFromMicrosoft(User $user, array $query): TestResponse {
        return $this->actingAs($user)->get(route('mailclient.msgraph.oauth.callback', $query));
    }

    private function grantedToken(string $scope = 'Mail.ReadWrite Mail.Send User.Read'): Psr7Response {
        return self::tokenResponse(['access_token' => 'access-new', 'refresh_token' => 'refresh-new', 'expires_in' => 3600, 'token_type' => 'Bearer', 'scope' => $scope]);
    }

    private function assertUntouched(MailAccount $account, MailAccountStatus $status = MailAccountStatus::Pending): void {
        $fresh = MailAccount::query()->withoutGlobalScopes()->findOrFail($account->id);
        $this->assertSame($status, $fresh->status);
        $this->assertNull($fresh->oauth_access_token);
        $this->assertNull($fresh->oauth_refresh_token);
        $this->assertNull($fresh->oauth_user_id);
        $this->assertSame(0, MailAccountEvent::query()->where('mail_account_id', $account->id)->where('event', MailAccountEventKind::Connected->value)->count());
    }

    public function test_start_redirects_to_microsoft_with_state_pkce_and_mail_scopes(): void {
        $anna = $this->orgUser();
        $account = $this->pendingAccount($anna);

        $location = (string) $this->startSignIn($anna, $account)->assertRedirect()->headers->get('Location');

        $this->assertStringStartsWith('https://login.microsoftonline.com/common/oauth2/v2.0/authorize?', $location);
        $query = self::queryOf($location);
        $this->assertSame('offline_access User.Read Mail.ReadWrite Mail.Send', $query['scope']);
        $this->assertSame(route('mailclient.msgraph.oauth.callback'), $query['redirect_uri']);
        $this->assertSame('S256', $query['code_challenge_method']);
        $this->assertSame('select_account', $query['prompt']);
        $this->assertNotEmpty($query['state']);
    }

    public function test_personal_mailbox_is_connected_with_identity_from_me(): void {
        $anna = $this->orgUser();
        $account = $this->pendingAccount($anna);
        $state = $this->startedState($anna, $account);
        $this->fakeTokenEndpoint([$this->grantedToken()]);
        $this->fakeGraph([
            ['GET', 'v1.0/me?', ['id' => 'user-1', 'displayName' => 'Anna Beispiel', 'mail' => 'Anna@Example.test', 'userPrincipalName' => 'anna@example.test']],
            ['GET', 'v1.0/me/mailFolders/inbox', ['id' => 'inbox-id']],
        ]);

        $this->returnFromMicrosoft($anna, ['code' => 'auth-code', 'state' => $state])
            ->assertRedirect(route('mailclient.accounts.index'))
            ->assertSessionHas('success');

        $fresh = MailAccount::query()->withoutGlobalScopes()->findOrFail($account->id);
        $this->assertSame(MailAccountStatus::Active, $fresh->status);
        $this->assertSame('access-new', $fresh->oauth_access_token);
        $this->assertSame('refresh-new', $fresh->oauth_refresh_token);
        $this->assertSame((int) $anna->id, (int) $fresh->oauth_user_id);
        $this->assertSame('anna@example.test', $fresh->email_address);
        $this->assertSame('Anna Beispiel', $fresh->display_name);
        $this->assertIsArray($fresh->oauth_scopes);
        $this->assertContains('Mail.ReadWrite', $fresh->oauth_scopes);
        // Tokens liegen verschlüsselt in der Datenbank.
        $raw = (string) DB::table('mail_accounts')->where('id', $account->id)->value('oauth_access_token');
        $this->assertStringNotContainsString('access-new', $raw);
        $this->assertSame(1, MailAccountEvent::query()->where('mail_account_id', $account->id)->where('event', MailAccountEventKind::Connected->value)->count());
        $this->assertSame(1, $this->tokenCalls);
        foreach ($this->graphRequests as $request) {
            $this->assertSame('Bearer access-new', $request['headers']['Authorization'][0]);
        }
    }

    public function test_shared_mailbox_is_verified_on_exactly_that_mailbox(): void {
        $anna = $this->orgUser();
        $account = $this->pendingAccount($anna, shared: true);
        $query = self::queryOf((string) $this->startSignIn($anna, $account)->headers->get('Location'));
        $this->assertStringContainsString('Mail.ReadWrite.Shared Mail.Send.Shared', $query['scope']);
        $this->fakeTokenEndpoint([$this->grantedToken('Mail.ReadWrite Mail.Send Mail.ReadWrite.Shared Mail.Send.Shared User.Read')]);
        $this->fakeGraph([
            ['GET', 'v1.0/me?', ['id' => 'user-1', 'displayName' => 'Anna Beispiel', 'mail' => 'anna@example.test']],
            ['GET', 'v1.0/users/team@example.test/mailFolders/inbox', ['id' => 'team-inbox']],
        ]);

        $this->returnFromMicrosoft($anna, ['code' => 'auth-code', 'state' => $query['state']])->assertSessionHas('success');

        $fresh = MailAccount::query()->withoutGlobalScopes()->findOrFail($account->id);
        $this->assertSame(MailAccountStatus::Active, $fresh->status);
        $this->assertSame('team@example.test', $fresh->graph_mailbox_address);
        $this->assertSame('team@example.test', $fresh->email_address);
        $this->assertSame((int) $anna->id, (int) $fresh->oauth_user_id);
        $this->assertSame('/users/team%40example.test', (new MsgraphMailboxClient($fresh))->mailboxPath());
    }

    public function test_shared_mailbox_without_exchange_right_stays_pending_with_reason(): void {
        $anna = $this->orgUser();
        $account = $this->pendingAccount($anna, shared: true);
        $state = $this->startedState($anna, $account);
        $this->fakeTokenEndpoint([$this->grantedToken('Mail.ReadWrite Mail.Send Mail.ReadWrite.Shared Mail.Send.Shared')]);
        $this->fakeGraph([
            ['GET', 'v1.0/me?', ['id' => 'user-1', 'mail' => 'anna@example.test']],
            ['GET', 'v1.0/users/team@example.test/mailFolders/inbox', FakePluginHttp::response(['error' => ['code' => 'ErrorAccessDenied', 'message' => 'Access is denied.']], 403)],
        ]);

        $this->returnFromMicrosoft($anna, ['code' => 'auth-code', 'state' => $state])->assertSessionHas('error');

        $this->assertUntouched($account);
        $fresh = MailAccount::query()->withoutGlobalScopes()->findOrFail($account->id);
        $this->assertSame('access_denied', $fresh->last_sync_error);
        $this->assertNull($fresh->graph_mailbox_address);
        $this->assertSame(1, MailAccountEvent::query()->where('mail_account_id', $account->id)->where('event', MailAccountEventKind::AuthFailed->value)->count());
    }

    public function test_mixed_or_unknown_state_aborts_without_saving(): void {
        $anna = $this->orgUser();
        $bob = $this->orgUser();
        $annas = $this->pendingAccount($anna);
        $state = $this->startedState($anna, $annas);

        // Bobs Sitzung mit Annas state, danach ein erfundener state.
        $this->returnFromMicrosoft($bob, ['code' => 'auth-code', 'state' => $state])->assertSessionHas('error', __('msgraph::mailclient.flash.state_invalid'));
        $this->returnFromMicrosoft($anna, ['code' => 'auth-code', 'state' => 'erfunden'])->assertSessionHas('error', __('msgraph::mailclient.flash.state_invalid'));
        // Einmal eingelöst ist eingelöst — auch für Anna.
        $this->returnFromMicrosoft($anna, ['code' => 'auth-code', 'state' => $state])->assertSessionHas('error', __('msgraph::mailclient.flash.state_invalid'));

        $this->assertSame(0, $this->tokenCalls);
        $this->assertUntouched($annas);
    }

    public function test_denied_consent_aborts_without_token_exchange(): void {
        $anna = $this->orgUser();
        $account = $this->pendingAccount($anna);
        $state = $this->startedState($anna, $account);

        $this->returnFromMicrosoft($anna, ['error' => 'access_denied', 'error_description' => 'The user denied consent.', 'state' => $state])
            ->assertSessionHas('error', __('msgraph::mailclient.flash.consent_denied'));

        $this->assertSame(0, $this->tokenCalls);
        $this->assertUntouched($account);
    }

    public function test_plugin_switched_off_after_start_aborts_the_callback(): void {
        $anna = $this->orgUser();
        $account = $this->pendingAccount($anna);
        $state = $this->startedState($anna, $account);
        $setting = PluginSetting::query()->withoutGlobalScopes()->where('organization_id', $this->organization->id)->where('plugin_id', 'msgraph')->sole();
        $setting->enabled = false;
        $setting->save();
        $this->flushPluginState();

        $this->returnFromMicrosoft($anna, ['code' => 'auth-code', 'state' => $state])
            ->assertSessionHas('error', __('msgraph::mailclient.flash.provider_unavailable'));

        $this->assertSame(0, $this->tokenCalls);
        $this->assertUntouched($account);
    }

    public function test_foreign_organization_cannot_start_or_finish(): void {
        $anna = $this->orgUser();
        $account = $this->pendingAccount($anna);
        $other = Organization::factory()->create();
        $mallory = User::factory()->create(['organization_id' => $other->id]);

        $this->startSignIn($mallory, $account)->assertNotFound();

        $state = $this->startedState($anna, $account);
        $this->returnFromMicrosoft($mallory, ['code' => 'auth-code', 'state' => $state])->assertSessionHas('error');
        $this->assertSame(0, $this->tokenCalls);
        $this->assertUntouched($account);
    }

    public function test_person_without_manage_right_is_refused_at_start_and_callback(): void {
        $anna = $this->orgUser();
        $bob = $this->orgUser();
        $shared = $this->pendingAccount($anna, shared: true);
        MailAccountMember::query()->create(['organization_id' => $this->organization->id, 'mail_account_id' => $shared->id, 'user_id' => $bob->id, 'can_read' => true]);

        $this->startSignIn($bob, $shared)->assertForbidden();

        // Das Recht entfällt zwischen Start und Rückweg.
        $state = $this->startedState($anna, $shared);
        MailAccountMember::query()->where('mail_account_id', $shared->id)->where('user_id', $anna->id)->update(['can_manage' => false]);
        $this->returnFromMicrosoft($anna, ['code' => 'auth-code', 'state' => $state])->assertSessionHas('error', __('msgraph::mailclient.flash.forbidden'));

        $this->assertSame(0, $this->tokenCalls);
        $this->assertUntouched($shared);
    }

    public function test_other_microsoft_account_cannot_take_over_a_filled_mailbox(): void {
        $anna = $this->orgUser();
        $account = $this->graphAccount($anna, ['status' => MailAccountStatus::AuthFailed]);
        \App\Models\MailClient\MailFolder::factory()->create(['mail_account_id' => $account->id]);
        $state = $this->startedState($anna, $account);
        $this->fakeTokenEndpoint([$this->grantedToken()]);
        $this->fakeGraph([['GET', 'v1.0/me?', ['id' => 'user-2', 'mail' => 'fremd@example.test']]]);

        $this->returnFromMicrosoft($anna, ['code' => 'auth-code', 'state' => $state])->assertSessionHas('error', __('msgraph::mailclient.flash.mailbox_mismatch'));

        $fresh = MailAccount::query()->withoutGlobalScopes()->findOrFail($account->id);
        $this->assertSame(MailAccountStatus::AuthFailed, $fresh->status);
        $this->assertSame('access-1', $fresh->oauth_access_token);
        $this->assertSame('anna@example.test', $fresh->email_address);
    }

    public function test_concurrent_refreshes_rotate_the_refresh_token_once(): void {
        $anna = $this->orgUser();
        $account = $this->graphAccount($anna, ['oauth_expires_at' => Carbon::parse('2020-01-01 00:00:00')]);
        // Zwei Läufe halten denselben veralteten Stand im Speicher.
        $first = MailAccount::query()->withoutGlobalScopes()->findOrFail($account->id);
        $second = MailAccount::query()->withoutGlobalScopes()->findOrFail($account->id);
        $this->fakeTokenEndpoint([self::tokenResponse(['access_token' => 'access-2', 'refresh_token' => 'refresh-2', 'expires_in' => 3600, 'token_type' => 'Bearer'])]);
        $this->fakeGraph([['GET', 'me/mailFolders/inbox', ['id' => 'inbox-id']]]);

        $this->assertNull((new MsgraphMailboxClient($first))->probeInbox());
        $this->assertNull((new MsgraphMailboxClient($second))->probeInbox());

        $this->assertSame(1, $this->tokenCalls);
        $fresh = MailAccount::query()->withoutGlobalScopes()->findOrFail($account->id);
        $this->assertSame('access-2', $fresh->oauth_access_token);
        $this->assertSame('refresh-2', $fresh->oauth_refresh_token);
        $this->assertSame(['Bearer access-2', 'Bearer access-2'], array_map(static fn (array $r): string => $r['headers']['Authorization'][0], $this->graphRequests));
    }

    public function test_revoked_refresh_token_marks_the_account_for_sign_in(): void {
        $anna = $this->orgUser();
        $account = $this->graphAccount($anna, ['oauth_expires_at' => Carbon::parse('2020-01-01 00:00:00')]);
        // Das Toolkit versucht nach dem abgelehnten Refresh einmal neu; beide Antworten lehnen ab.
        $revoked = ['error' => 'invalid_grant', 'error_description' => 'AADSTS70000: revoked'];
        $this->fakeTokenEndpoint([self::tokenResponse($revoked, 400), self::tokenResponse($revoked, 400)]);
        $http = $this->fakeGraph([]);

        $report = app(MailSyncService::class)->syncAccount($account);

        $this->assertSame(MailSyncOutcome::Failed, $report->outcome);
        $this->assertSame('auth', $report->errorCode);
        $this->assertSame(MailAccountStatus::AuthFailed, MailAccount::query()->withoutGlobalScopes()->findOrFail($account->id)->status);
        $http->assertNotSent(static fn (RequestInterface $r): bool => $r->getUri()->getHost() === 'graph.microsoft.com');
    }
}
