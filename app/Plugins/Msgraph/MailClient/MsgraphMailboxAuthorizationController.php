<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MsgraphMailboxAuthorizationController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Plugins\Msgraph\MailClient;

use APIToolkit\API\Authentication\OAuth2\OAuth2Token;
use App\Enums\MailClient\{MailAccountEventKind, MailAccountKind, MailAccountStatus};
use App\Http\Controllers\Concerns\ResolvesCurrentOrganization;
use App\Http\Controllers\Controller;
use App\Models\MailClient\{MailAccount, MailFolder};
use App\Models\Platform\User;
use App\Plugins\Msgraph\Api\{MsgraphMailboxClient, MsgraphMailboxOAuth};
use App\Plugins\Msgraph\{MsgraphConfig, MsgraphPlugin};
use App\Plugins\Support\{OAuthStateHandshake, SerializedBearerAuthentication};
use App\Services\MailClient\Exceptions\{MailAuthException, MailProviderException};
use App\Services\MailClient\MailProviderRegistry;
use Carbon\Carbon;
use CommonToolkit\Helper\Data\StringHelper;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\{DB, Gate};
use Illuminate\Support\Str;
use Throwable;

/**
 * Benutzergebundene Microsoft-Anmeldung eines Mailclient-Kontos (MVP-2036).
 * Der Start (POST mit CSRF) bindet den Einmal-state an Konto, Person und
 * Organisation; der Rückweg prüft ihn, Organisation und Verwaltungsrecht
 * erneut und bestätigt das Postfach mit dem neuen Token, bevor etwas
 * gespeichert wird. Gespeichert wird unter derselben Sperre wie der Token-
 * Refresh, damit kein laufender Abruf die neuen Tokens überschreibt.
 */
final class MsgraphMailboxAuthorizationController extends Controller {
    use ResolvesCurrentOrganization;

    private const string STATE_PREFIX = 'msgraph-mailclient-oauth';

    private const int LOCK_WAIT_SECONDS = 30;

    /** Zusatz-Zustimmung für Postfacheinstellungen (MVP-2089) und die Seiten, zu denen es danach zurückgeht. */
    private const string EXTEND_MAILBOX_SETTINGS = 'mailbox_settings';

    private const array RETURN_ROUTES = [
        'autoreply' => 'mailclient.accounts.autoreply.show',
        'categories' => 'mailclient.accounts.categories.index',
    ];

    public function __construct(private readonly MsgraphMailboxOAuth $oauth) {}

    /**
     * `extend=mailbox_settings` fragt zusätzlich `MailboxSettings.ReadWrite`
     * an (nur persönliche Postfächer); `return` nennt die Seite, die die
     * Zustimmung angestoßen hat. Ist der Zusatz schon erteilt, fragt jede
     * neue Anmeldung ihn wieder an, damit die Funktion nicht still entfällt.
     */
    public function start(Request $request, MailAccount $account): RedirectResponse {
        Gate::authorize('update', $account);
        abort_unless($account->provider === MsgraphPlugin::ID, 404);
        $organizationId = (int) $account->organization_id;
        $extend = $request->input('extend') === self::EXTEND_MAILBOX_SETTINGS;
        $return = $extend && is_string($request->input('return')) && isset(self::RETURN_ROUTES[$request->input('return')]) ? (string) $request->input('return') : null;
        if ($extend && $account->kind !== MailAccountKind::Personal) {
            return $this->back('error', 'mailbox_settings_personal_only');
        }
        $withSettings = $extend || MsgraphMailboxOAuth::grantsMailboxSettings($account);

        if (app(MailProviderRegistry::class)->forAccount($account) === null) {
            return $this->back('error', 'provider_unavailable');
        }
        if (! MsgraphConfig::isConfigured($organizationId)) {
            return $this->back('error', 'not_configured');
        }
        if ($account->kind === MailAccountKind::Shared && MsgraphMailboxClient::sharedMailboxAddress($account) === '') {
            return $this->back('error', 'shared_address_missing');
        }

        ['state' => $state, 'verifier' => $verifier] = (new OAuthStateHandshake(self::STATE_PREFIX))->start(
            $organizationId,
            (int) $this->authUser()->id,
            withPkce: true,
            extra: ['account_id' => (int) $account->getKey(), 'started_at' => now()->getTimestamp(), 'extend' => $extend, 'return' => $return],
        );
        // Kontowahl erzwingen: wer im Browser schon mit einem anderen Konto angemeldet ist, soll es bewusst wählen.
        $url = $this->oauth->grantFor($organizationId)->getAuthorizationUrl($state, $this->oauth->scopesForKind($account->kind, $withSettings), ['prompt' => 'select_account'], $verifier);

        return redirect()->away($url);
    }

    public function callback(Request $request): RedirectResponse {
        $user = $this->authUser();
        $organizationId = $this->currentOrganizationId();
        $payload = (new OAuthStateHandshake(self::STATE_PREFIX))->redeem((string) $request->query('state', ''), $organizationId, (int) $user->id);
        if ($payload === null || $organizationId === 0) {
            return $this->back('error', 'state_invalid');
        }

        $account = MailAccount::query()->withoutGlobalScopes()
            ->whereKey((int) ($payload['account_id'] ?? 0))
            ->where('organization_id', $organizationId)
            ->first();
        if ($account === null || $account->provider !== MsgraphPlugin::ID) {
            return $this->back('error', 'state_invalid');
        }
        // Abgeschaltet heißt auch für eine schon begonnene Anmeldung.
        if (app(MailProviderRegistry::class)->forAccount($account) === null) {
            return $this->back('error', 'provider_unavailable');
        }
        // Rechte gelten zum Zeitpunkt des Rückwegs, nicht des Starts.
        if (! Gate::forUser($user)->allows('update', $account)) {
            return $this->back('error', 'forbidden');
        }
        // Trennen entwertet eine vorher begonnene Anmeldung.
        if ($account->disconnected_at !== null && Carbon::parse($account->disconnected_at)->getTimestamp() > (int) ($payload['started_at'] ?? 0)) {
            return $this->back('error', 'state_invalid');
        }

        $code = (string) $request->query('code', '');
        if ($code === '' || $request->query('error') !== null) {
            return $this->back('error', 'consent_denied');
        }

        try {
            $token = $this->oauth->grantFor($organizationId)->exchangeAuthorizationCode($code, OAuthStateHandshake::verifierFrom($payload));
        } catch (Throwable) {
            return $this->back('error', 'token_failed');
        }
        if (! $this->grantsRequiredScopes($token, $account->kind)) {
            return $this->back('error', 'scope_missing');
        }
        $return = is_string($payload['return'] ?? null) && isset(self::RETURN_ROUTES[$payload['return']]) ? $payload['return'] : null;
        // Abgelehnter Zusatz: nichts speichern, das Konto arbeitet mit den bisherigen Tokens weiter.
        // Bei einer gewöhnlichen Neuanmeldung zählt er nicht; fehlt er dann, zeigt die Oberfläche „Zustimmung nötig“.
        if ((bool) ($payload['extend'] ?? false) && ! $this->grantsRequiredScopes($token, $account->kind, true)) {
            return $this->back('error', 'mailbox_settings_denied', [], $return !== null ? $account : null, $return);
        }

        try {
            $identity = $this->verifyMailbox($account, $token);
        } catch (MailAuthException) {
            return $this->back('error', 'token_failed');
        } catch (MailProviderException) {
            return $this->back('error', 'unavailable');
        }
        if (is_string($identity)) {
            if ($identity === 'access_denied') {
                $this->recordAccessDenied($account, $user);
            }

            return $this->back('error', $identity);
        }

        $connected = $this->store($account, $user, $token, $identity);
        if ($connected && $return !== null) {
            return $this->back('success', 'mailbox_settings_granted', ['name' => $account->name], $account, $return);
        }

        return $connected
            ? $this->back('success', 'connected', ['name' => $account->name])
            : $this->back('error', 'state_invalid');
    }

    /**
     * Postfach mit dem neuen Token bestätigen: persönlich `/me`, gemeinsam der
     * Zugriff auf genau das eingetragene Postfach.
     *
     * @return array<string, string|null>|string zu speichernde Kontoangaben oder Fehlercode
     */
    private function verifyMailbox(MailAccount $account, OAuth2Token $token): array|string {
        $client = new MsgraphMailboxClient($account, $token);
        $me = $client->me();
        if ($me['id'] === '') {
            return 'identity_missing';
        }

        if ($account->kind === MailAccountKind::Shared) {
            return $client->probeInbox() ?? ['graph_mailbox_address' => mb_strtolower(MsgraphMailboxClient::sharedMailboxAddress($account))];
        }

        $address = mb_strtolower(trim($me['address']));
        if ($address === '') {
            return 'identity_missing';
        }
        // Ein anderes Microsoft-Konto würde fremde Nachrichten in den vorhandenen Zwischenspeicher mischen.
        $current = mb_strtolower(trim((string) $account->email_address));
        $hasCache = MailFolder::query()->withoutGlobalScopes()->where('mail_account_id', $account->getKey())->exists();
        if ($current !== '' && $current !== $address && $hasCache) {
            return 'mailbox_mismatch';
        }
        if ($client->probeInbox() !== null) {
            return 'access_denied';
        }

        return ['email_address' => $address, 'display_name' => StringHelper::trimToNull($me['name'])];
    }

    /**
     * @param  array<string, string|null>  $identity
     */
    private function store(MailAccount $account, User $user, OAuth2Token $token, array $identity): bool {
        return (bool) SerializedBearerAuthentication::lock($account)->block(self::LOCK_WAIT_SECONDS, function () use ($account, $user, $token, $identity): bool {
            return DB::transaction(function () use ($account, $user, $token, $identity): bool {
                $locked = MailAccount::query()->withoutGlobalScopes()->whereKey($account->getKey())->lockForUpdate()->first();
                if ($locked === null || $locked->status === MailAccountStatus::Disconnected) {
                    return false;
                }
                $scopes = StringHelper::trimToNull($token->getScope());
                $locked->forceFill($identity + [
                    'oauth_access_token' => $token->getAccessToken(),
                    // Microsoft liefert mit `offline_access` immer ein Refresh-Token; ohne bleibt das alte stehen.
                    'oauth_refresh_token' => $token->getRefreshToken() ?? $locked->oauth_refresh_token,
                    'oauth_expires_at' => $token->getExpiresAt(),
                    'oauth_scopes' => $scopes !== null ? array_values(array_filter(explode(' ', $scopes))) : $this->oauth->scopesForKind($locked->kind),
                    'oauth_user_id' => $user->id,
                    'last_sync_error' => null,
                    'consecutive_failures' => 0,
                    'updated_by' => $user->id,
                ]);
                // Ein pausiertes Konto bleibt pausiert; die Anmeldung erneuert nur die Tokens.
                if (in_array($locked->status, [MailAccountStatus::Pending, MailAccountStatus::AuthFailed], true) && $locked->status->canTransitionTo(MailAccountStatus::Active)) {
                    $locked->status = MailAccountStatus::Active;
                }
                $locked->save();
                $locked->record(MailAccountEventKind::Connected, ['provider' => MsgraphPlugin::ID, 'kind' => $locked->kind->value], $user);

                return true;
            });
        });
    }

    /** Fehlendes Exchange-Recht: nichts speichern, nur den Grund am noch nicht aktiven Konto zeigen. */
    private function recordAccessDenied(MailAccount $account, User $user): void {
        DB::transaction(function () use ($account, $user): void {
            $locked = MailAccount::query()->withoutGlobalScopes()->whereKey($account->getKey())->lockForUpdate()->first();
            if ($locked === null || ! in_array($locked->status, [MailAccountStatus::Pending, MailAccountStatus::AuthFailed], true)) {
                return;
            }
            $locked->forceFill(['last_sync_error' => 'access_denied'])->save();
            $locked->record(MailAccountEventKind::AuthFailed, ['provider' => MsgraphPlugin::ID, 'error' => 'access_denied'], $user);
        });
    }

    /** Microsoft meldet Scopes teils mit Ressourcen-Präfix (`https://graph.microsoft.com/Mail.Read`). */
    private function grantsRequiredScopes(OAuth2Token $token, MailAccountKind $kind, bool $withMailboxSettings = false): bool {
        $scope = StringHelper::trimToNull($token->getScope());
        if ($scope === null) {
            // Ohne Scope-Angabe ist der Zusatz nicht belegt; die Grundrechte prüft die Postfachbestätigung.
            return ! $withMailboxSettings;
        }
        $granted = array_map(static fn (string $s): string => mb_strtolower(Str::afterLast($s, '/')), array_filter(explode(' ', $scope)));

        return array_diff(array_map('mb_strtolower', $this->oauth->requiredScopes($kind, $withMailboxSettings)), $granted) === [];
    }

    /** @param  array<string, string>  $replace */
    private function back(string $level, string $key, array $replace = [], ?MailAccount $account = null, ?string $return = null): RedirectResponse {
        $flash = __('msgraph::mailclient.flash.' . $key, $replace);
        if ($account !== null && $return !== null && isset(self::RETURN_ROUTES[$return])) {
            return redirect()->route(self::RETURN_ROUTES[$return], $account)->with($level, $flash);
        }

        return redirect()->toList('mailclient.accounts.index')->with($level, $flash);
    }
}
