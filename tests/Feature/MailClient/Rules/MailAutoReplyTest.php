<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailAutoReplyTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\MailClient\Rules;

use App\Enums\MailClient\{MailAutoReplyMode, MailCategoryKind};
use App\Models\MailClient\{MailAccount, MailCategory};
use App\Models\Platform\User;
use App\Plugins\Msgraph\Api\MsgraphMailboxOAuth;
use App\Services\MailClient\AutoReply\{MailAutoReplies, MailAutoReplySetting};
use Carbon\CarbonImmutable;
use GuzzleHttp\Psr7\Response as Psr7Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Psr\Http\Message\RequestInterface;
use Tests\Feature\Plugins\Msgraph\MailClient\FakesGraphMailClient;
use Tests\Support\FakePluginHttp;
use Tests\TestCase;

/**
 * Abnahme MVP-2089, Abwesenheit: die Zustimmung für die Postfacheinstellungen
 * wird erst beim Einschalten angefragt, workDiary setzt die Notiz nur mit
 * Zeitraum, zeigt den tatsächlichen Stand beim Anbieter und überschreibt eine
 * fremde Änderung nicht still. Ohne Anbieterfähigkeit erscheint keine
 * angeblich aktive Notiz.
 */
final class MailAutoReplyTest extends TestCase {
    use FakesGraphMailClient;
    use RefreshDatabase;

    private const array SCOPES = ['Mail.ReadWrite', 'Mail.Send', 'User.Read', 'offline_access'];

    private const string SETTINGS = 'me/mailboxSettings/automaticRepliesSetting';

    private User $anna;

    /** @var array<string, mixed> Stand beim Anbieter */
    private array $remote = ['status' => 'disabled', 'externalAudience' => 'all', 'internalReplyMessage' => '', 'externalReplyMessage' => ''];

    protected function setUp(): void {
        parent::setUp();
        $this->setUpGraphMailClient();
        $this->anna = $this->orgUser(['name' => 'Anna Beispiel']);
    }

    private function account(bool $withSettings = true, bool $shared = false): MailAccount {
        return $this->graphAccount($this->anna, ['oauth_scopes' => $withSettings ? [...self::SCOPES, 'https://graph.microsoft.com/MailboxSettings.ReadWrite'] : self::SCOPES], $shared);
    }

    /** Graph-Attrappe der Postfacheinstellungen; PATCH übernimmt den Stand. */
    private function fakeSettings(): void {
        $this->fakeGraph([
            ['GET', self::SETTINGS, fn (): Psr7Response => FakePluginHttp::response($this->remote)],
            ['PATCH', 'me/mailboxSettings', function (RequestInterface $request): Psr7Response {
                $this->remote = (array) json_decode((string) $request->getBody(), true)['automaticRepliesSetting'];

                return FakePluginHttp::response(['automaticRepliesSetting' => $this->remote]);
            }],
            ['GET', 'me/mailFolders/inbox/messageRules', ['value' => [['displayName' => 'Newsletter', 'sequence' => 2, 'isEnabled' => true, 'hasError' => false]]]],
            ['GET', 'me/outlook/masterCategories', ['value' => [['displayName' => 'Kunde', 'color' => 'preset4'], ['displayName' => 'Privat', 'color' => 'preset0']]]],
        ]);
    }

    private function fingerprint(MailAccount $account): string {
        return app(MailAutoReplies::class)->current($this->anna, $account)->fingerprint();
    }

    /** @return array<int|string, string> */
    private static function queryOf(string $location): array {
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

        return array_filter($query, is_string(...));
    }

    public function test_consent_is_requested_only_when_switching_on(): void {
        $account = $this->account(withSettings: false);
        $this->fakeGraph([]);

        $page = $this->actingAs($this->anna)->get(route('mailclient.accounts.autoreply.show', $account))
            ->assertOk()
            ->assertSee('data-mail-autoreply="consent_required"', false)
            ->assertDontSee('data-mail-autoreply-active', false);
        $this->assertSame([], $this->graphRequests, 'Ohne Zustimmung fragt workDiary den Anbieter nicht.');
        $consent = app(MailAutoReplies::class)->consentAction($this->anna, $account, MailAutoReplies::RETURN_AUTOREPLY);
        $this->assertNotNull($consent);
        $page->assertSee(e($consent), false);

        // Gewöhnliche Neuanmeldung: kein Zusatz-Scope; ausdrückliches Einschalten: mit.
        $plain = self::queryOf((string) $this->actingAs($this->anna)->post(route('mailclient.msgraph.oauth.start', $account))->headers->get('Location'));
        $this->assertStringNotContainsString(MsgraphMailboxOAuth::MAILBOX_SETTINGS_SCOPE, $plain['scope']);
        $extended = self::queryOf((string) $this->actingAs($this->anna)->post($consent)->assertRedirect()->headers->get('Location'));
        $this->assertStringContainsString(MsgraphMailboxOAuth::MAILBOX_SETTINGS_SCOPE, $extended['scope']);
        $this->assertSame(self::SCOPES, MailAccount::query()->withoutGlobalScopes()->findOrFail($account->id)->oauth_scopes);
    }

    /**
     * Startet die Zustimmung, beantwortet den Token-Endpunkt mit `$scope` und
     * kehrt zurück. Je Test nur ein Rückweg: die Route hält ihren Controller.
     *
     * @return \Illuminate\Testing\TestResponse<\Symfony\Component\HttpFoundation\Response>
     */
    private function consentWith(MailAccount $account, string $scope): \Illuminate\Testing\TestResponse {
        $consent = (string) app(MailAutoReplies::class)->consentAction($this->anna, $account, MailAutoReplies::RETURN_AUTOREPLY);
        $this->fakeGraph([
            ['GET', 'v1.0/me?', ['id' => 'user-1', 'displayName' => 'Anna Beispiel', 'mail' => 'anna@example.test']],
            ['GET', 'v1.0/me/mailFolders/inbox', ['id' => 'inbox-id']],
        ]);
        $this->fakeTokenEndpoint([self::tokenResponse(['access_token' => 'access-new', 'refresh_token' => 'refresh-new', 'expires_in' => 3600, 'token_type' => 'Bearer', 'scope' => $scope])]);
        $state = self::queryOf((string) $this->actingAs($this->anna)->post($consent)->headers->get('Location'))['state'];

        return $this->actingAs($this->anna)->get(route('mailclient.msgraph.oauth.callback', ['code' => 'c1', 'state' => $state]));
    }

    public function test_refused_extra_scope_keeps_the_tokens_and_returns_to_the_page(): void {
        $account = $this->account(withSettings: false);

        $this->consentWith($account, 'Mail.ReadWrite Mail.Send User.Read')
            ->assertRedirect(route('mailclient.accounts.autoreply.show', $account))
            ->assertSessionHas('error');

        $fresh = MailAccount::query()->withoutGlobalScopes()->findOrFail($account->id);
        $this->assertSame('access-1', $fresh->oauth_access_token);
        $this->assertSame(self::SCOPES, $fresh->oauth_scopes);
    }

    public function test_granted_extra_scope_returns_to_the_page(): void {
        $account = $this->account(withSettings: false);

        $this->consentWith($account, 'Mail.ReadWrite Mail.Send User.Read MailboxSettings.ReadWrite offline_access')
            ->assertRedirect(route('mailclient.accounts.autoreply.show', $account))
            ->assertSessionHas('success');

        $fresh = MailAccount::query()->withoutGlobalScopes()->findOrFail($account->id);
        $this->assertSame('access-new', $fresh->oauth_access_token);
        $this->assertTrue(MsgraphMailboxOAuth::grantsMailboxSettings($fresh));
    }

    public function test_sets_reply_for_a_period_and_shows_the_provider_state(): void {
        $account = $this->account();
        $this->fakeSettings();

        $this->actingAs($this->anna)->get(route('mailclient.accounts.autoreply.show', $account))
            ->assertOk()
            ->assertSee('data-mail-autoreply="available"', false)
            ->assertSee('data-mail-autoreply-active="0"', false);
        $this->actingAs($this->anna)->get(route('mailclient.accounts.autoreply.edit', $account))->assertOk()->assertSee('name="fingerprint"', false);

        $this->actingAs($this->anna)->put(route('mailclient.accounts.autoreply.update', $account), [
            'mode' => 'scheduled',
            'audience' => 'contacts_only',
            'internal_text' => "Ich bin bis zum 31.12. nicht im Haus.\nVertretung: Ben",
            'external_text' => 'Ich bin bis zum 31.12. nicht im Haus.',
            'starts_at' => '2026-12-20T08:00',
            'ends_at' => '2026-12-31T18:00',
            'fingerprint' => $this->fingerprint($account),
        ])->assertRedirect(route('mailclient.accounts.autoreply.show', $account))->assertSessionHas('success');

        $patch = $this->graphRequestsMatching('PATCH', 'me/mailboxSettings');
        $this->assertCount(1, $patch);
        $sent = json_decode($patch[0]['body'], true)['automaticRepliesSetting'];
        $this->assertSame('scheduled', $sent['status']);
        $this->assertSame('contactsOnly', $sent['externalAudience']);
        // Ortszeit Berlin → UTC.
        $this->assertSame(['dateTime' => '2026-12-20T07:00:00', 'timeZone' => 'UTC'], $sent['scheduledStartDateTime']);
        $this->assertSame(['dateTime' => '2026-12-31T17:00:00', 'timeZone' => 'UTC'], $sent['scheduledEndDateTime']);
        $this->assertSame("Ich bin bis zum 31.12. nicht im Haus.<br>\nVertretung: Ben", $sent['internalReplyMessage']);

        // Im Zeitraum antwortet die Notiz; angezeigt wird der Stand beim Anbieter.
        $this->travelTo(CarbonImmutable::parse('2026-12-22 10:00:00'));
        $this->actingAs($this->anna)->get(route('mailclient.accounts.autoreply.show', $account))
            ->assertSee('data-mail-autoreply-active="1"', false)
            ->assertSee('Vertretung: Ben');
    }

    public function test_reply_without_end_is_not_set_from_workdiary(): void {
        $account = $this->account();
        $this->fakeSettings();
        $fingerprint = $this->fingerprint($account);

        $this->actingAs($this->anna)->put(route('mailclient.accounts.autoreply.update', $account), [
            'mode' => 'always', 'audience' => 'all', 'fingerprint' => $fingerprint,
        ])->assertSessionHasErrors('mode');
        $this->actingAs($this->anna)->put(route('mailclient.accounts.autoreply.update', $account), [
            'mode' => 'scheduled', 'audience' => 'all', 'starts_at' => '2026-12-01T08:00', 'ends_at' => '2026-12-10T08:00', 'fingerprint' => $fingerprint,
        ])->assertSessionHasErrors('ends_at');
        $this->assertSame([], $this->graphRequestsMatching('PATCH', 'me/mailboxSettings'));

        // Beim Anbieter ohne Ende eingeschaltet: angezeigt, mit Hinweis.
        $this->remote = ['status' => 'alwaysEnabled', 'externalAudience' => 'none', 'internalReplyMessage' => '<p>Abwesend</p>'];
        $this->actingAs($this->anna)->get(route('mailclient.accounts.autoreply.show', $account))
            ->assertSee('data-mail-autoreply-active="1"', false)
            ->assertSee('data-mail-autoreply-always', false);
    }

    public function test_change_elsewhere_is_not_overwritten_silently(): void {
        $account = $this->account();
        $this->fakeSettings();
        $seen = $this->fingerprint($account);
        // Die Urlaubsautomatik oder Outlook ändert inzwischen.
        $this->remote = ['status' => 'scheduled', 'externalAudience' => 'all', 'internalReplyMessage' => 'Urlaub',
            'scheduledStartDateTime' => ['dateTime' => '2026-12-19T00:00:00.0000000', 'timeZone' => 'W. Europe Standard Time'],
            'scheduledEndDateTime' => ['dateTime' => '2026-12-23T00:00:00.0000000', 'timeZone' => 'W. Europe Standard Time']];
        $input = ['mode' => 'off', 'audience' => 'all', 'fingerprint' => $seen];

        $this->actingAs($this->anna)->put(route('mailclient.accounts.autoreply.update', $account), $input)->assertSessionHasErrors('overwrite');
        $this->assertSame([], $this->graphRequestsMatching('PATCH', 'me/mailboxSettings'));
        $current = app(MailAutoReplies::class)->current($this->anna, $account);
        $this->assertSame(MailAutoReplyMode::Scheduled, $current->mode);
        $this->assertSame('2026-12-18 23:00', $current->startsAt?->format('Y-m-d H:i'));

        $this->actingAs($this->anna)->put(route('mailclient.accounts.autoreply.update', $account), $input + ['overwrite' => '1'])
            ->assertSessionHas('success');
        $this->assertCount(1, $this->graphRequestsMatching('PATCH', 'me/mailboxSettings'));
        $this->assertSame('disabled', $this->remote['status']);
    }

    public function test_without_provider_capability_no_reply_is_claimed(): void {
        $imap = MailAccount::factory()->personalOf($this->anna)->create(['provider' => 'imap', 'email_address' => 'anna-imap@example.test']);
        $shared = $this->account(shared: true);
        $this->fakeGraph([]);

        foreach ([$imap, $shared] as $account) {
            $this->actingAs($this->anna)->get(route('mailclient.accounts.autoreply.show', $account))
                ->assertOk()
                ->assertSee('data-mail-autoreply="unsupported"', false)
                ->assertSee('data-mail-autoreply-unsupported', false)
                ->assertDontSee('data-mail-autoreply-active', false);
            $this->actingAs($this->anna)->get(route('mailclient.accounts.rules.index', $account))
                ->assertOk()
                ->assertSee('data-mail-server-rules="unsupported"', false);
        }
        $this->actingAs($this->anna)->get(route('mailclient.accounts.autoreply.edit', $imap))->assertNotFound();
        $this->actingAs($this->anna)->put(route('mailclient.accounts.autoreply.update', $imap), [
            'mode' => 'scheduled', 'audience' => 'all', 'starts_at' => '2026-12-20T08:00', 'ends_at' => '2026-12-21T08:00', 'fingerprint' => 'x',
        ])->assertSessionHasErrors('mode');
        $this->assertSame([], $this->graphRequests);
        $this->assertFalse(app(MailAutoReplies::class)->state($imap) === \App\Enums\MailClient\MailMailboxSettingsState::Available);
    }

    public function test_competing_holiday_automation_is_shown(): void {
        $account = $this->account();
        $this->fakeSettings();
        $this->pluginSecret('msgraph', ['oof_enabled' => true]);
        $this->flushPluginState();

        $this->actingAs($this->anna)->get(route('mailclient.accounts.autoreply.show', $account))
            ->assertOk()
            ->assertSee('data-mail-autoreply-competing', false);
    }

    public function test_provider_rules_are_listed_as_running_at_the_provider(): void {
        $account = $this->account();
        $this->fakeSettings();

        $this->actingAs($this->anna)->get(route('mailclient.accounts.rules.index', $account))
            ->assertOk()
            ->assertSee('data-mail-server-rules="available"', false)
            ->assertSee('data-mail-rule-runs-at="provider"', false)
            ->assertSee('Newsletter');
    }

    public function test_outlook_colors_are_adopted_for_provider_categories_only(): void {
        $account = $this->account();
        $this->fakeSettings();
        MailCategory::query()->create(['mail_account_id' => $account->id, 'organization_id' => $account->organization_id, 'kind' => MailCategoryKind::Local, 'name' => 'Privat', 'color' => '#123456']);

        $this->actingAs($this->anna)->get(route('mailclient.accounts.categories.index', $account))
            ->assertOk()
            ->assertSee('data-mail-outlook-colors="available"', false);
        $this->actingAs($this->anna)->post(route('mailclient.accounts.categories.outlook-colors', $account))
            ->assertRedirect(route('mailclient.accounts.categories.index', $account))
            ->assertSessionHas('success');

        $kunde = MailCategory::query()->withoutGlobalScopes()->where('mail_account_id', $account->id)->where('name', 'Kunde')->sole();
        $this->assertSame(MailCategoryKind::Provider, $kunde->kind);
        $this->assertSame('#13a10e', $kunde->color);
        $this->assertSame('#123456', MailCategory::query()->withoutGlobalScopes()->where('mail_account_id', $account->id)->where('name', 'Privat')->value('color'));
    }

    public function test_period_is_mandatory_in_the_service_as_well(): void {
        $account = $this->account();
        $this->fakeSettings();

        $this->expectException(\App\Services\MailClient\AutoReply\Exceptions\MailAutoReplyRefusedException::class);
        app(MailAutoReplies::class)->save($this->anna, $account, new MailAutoReplySetting(MailAutoReplyMode::Always), $this->fingerprint($account), true);
    }
}
