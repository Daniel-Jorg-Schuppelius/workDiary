<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MsgraphMailboxSettingsClient.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Plugins\Msgraph\Api;

use APIToolkit\API\Authentication\OAuth2\OAuth2BearerAuthentication;
use APIToolkit\API\RateLimit;
use APIToolkit\Exceptions\{ApiException, UnauthorizedException};
use App\Models\MailClient\MailAccount;
use App\Plugins\Msgraph\{MsgraphConfig, MsgraphPlugin};
use App\Plugins\Support\{ConnectionTokenStore, PluginApiClient, PluginApiException, PluginHttpFactory, SerializedBearerAuthentication};
use App\Services\MailClient\Exceptions\{MailAuthException, MailCapabilityMissingException, MailProviderException, MailProviderUnavailableException, MailRateLimitedException};
use Closure;
use CommonToolkit\Helper\Data\JsonHelper;
use GuzzleHttp\Exception\TransferException;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Str;
use Psr\Http\Client\ClientExceptionInterface;

/**
 * Postfacheinstellungen eines persönlichen Mailclient-Kontos über Graph
 * (Feature 209, MVP-2089): Abwesenheit (`mailboxSettings/automaticRepliesSetting`),
 * Regeln des Posteingangs (`mailFolders/inbox/messageRules`, nur lesend) und
 * die Kategorien-Stammliste (`outlook/masterCategories`). Braucht den
 * delegierten Scope `MailboxSettings.ReadWrite`; gleiche Token-Grundlage wie
 * {@see MsgraphMailboxClient}, immer `/me` — für gemeinsame Postfächer gibt
 * es keinen `.Shared`-Scope.
 *
 * Abwesenheitstexte gehen als Rohtext, damit das Toolkit-Protokoll sie nicht
 * mitschreibt; Fehlermeldungen nennen Status und Graph-Code, nie Inhalt.
 */
final class MsgraphMailboxSettingsClient {
    private const int MAX_RETRY_DELAY_SECONDS = 5;

    private const array ACCESS_DENIED_CODES = ['erroraccessdenied', 'accessdenied', 'authorization_requestdenied'];

    private PluginApiClient $api;

    private string $base;

    public function __construct(MailAccount $account) {
        $organizationId = (int) $account->organization_id;
        $this->base = MsgraphConfig::resolve($organizationId)['api_base'];
        $this->api = app(PluginHttpFactory::class)->client(MsgraphPlugin::ID, $this->base);
        $this->api->setMaxRetryDelay(min($this->api->getMaxRetryDelay(), self::MAX_RETRY_DELAY_SECONDS));
        $store = new ConnectionTokenStore($account, 'oauth_scopes', true, 'oauth_access_token', 'oauth_refresh_token', 'oauth_expires_at');
        $this->api->setAuthentication(MsgraphConfig::isConfigured($organizationId)
            ? new SerializedBearerAuthentication($account, app(MsgraphMailboxOAuth::class)->grantFor($organizationId), $store)
            : new OAuth2BearerAuthentication($store));
    }

    /** @return array<string, mixed> `automaticRepliesSetting` */
    public function automaticReplies(): array {
        return $this->json('get', $this->base . '/me/mailboxSettings/automaticRepliesSetting', [], 'automatic replies');
    }

    /** @param  array<string, mixed>  $setting  vollständige `automaticRepliesSetting` */
    public function setAutomaticReplies(array $setting): void {
        // Absolute Werte: eine Wiederholung setzt dasselbe noch einmal.
        $this->json('patch', $this->base . '/me/mailboxSettings', [
            'body' => JsonHelper::encode(['automaticRepliesSetting' => $setting]),
            'headers' => ['Content-Type' => 'application/json'],
            'retry_non_idempotent' => true,
        ], 'automatic replies update');
    }

    /** @return list<array<string, mixed>> */
    public function inboxRules(): array {
        $data = $this->json('get', $this->base . '/me/mailFolders/inbox/messageRules', ['query' => ['$select' => 'displayName,sequence,isEnabled,hasError']], 'message rules');

        return array_values(array_filter(is_array($data['value'] ?? null) ? $data['value'] : [], 'is_array'));
    }

    /** @return list<array<string, mixed>> */
    public function masterCategories(): array {
        $data = $this->json('get', $this->base . '/me/outlook/masterCategories', [], 'master categories');

        return array_values(array_filter(is_array($data['value'] ?? null) ? $data['value'] : [], 'is_array'));
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    private function json(string $method, string $url, array $options, string $operation): array {
        $response = $this->call(function () use ($method, $url, $options): Response {
            $headers = is_array($options['headers'] ?? null) ? $options['headers'] : [];
            $options['headers'] = $headers + ['client-request-id' => (string) Str::uuid()];

            return $this->api->requestResponse($method, $url, $options);
        });
        if (! $response->successful()) {
            $this->throwFor($response, $operation);
        }
        $data = $response->json();

        return is_array($data) ? $data : [];
    }

    /** @throws MailProviderException */
    private function throwFor(Response $response, string $operation): never {
        $status = $response->status();
        $code = is_string($response->json('error.code')) ? mb_strtolower((string) $response->json('error.code')) : '';
        $label = sprintf('Graph %s fehlgeschlagen (HTTP %d%s).', $operation, $status, $code !== '' ? ', ' . $code : '');
        $retryAfter = (string) $response->header('Retry-After');
        $seconds = trim($retryAfter) !== '' ? RateLimit::parseDelaySeconds($retryAfter) : null;

        throw match (true) {
            $status === 401 => new MailAuthException($label),
            // Fehlender Zusatz-Scope oder entzogene Zustimmung: die Funktion ist nicht verfügbar, das Konto arbeitet weiter.
            $status === 403 && in_array($code, self::ACCESS_DENIED_CODES, true) => new MailCapabilityMissingException('mailbox_settings'),
            $status === 403 => new MailCapabilityMissingException($code !== '' ? $code : 'forbidden'),
            $status === 429, $status === 503 && $seconds !== null => new MailRateLimitedException($seconds, $label),
            default => new MailProviderUnavailableException($label),
        };
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $request
     * @return T
     */
    private function call(Closure $request): mixed {
        try {
            return $request();
        } catch (MailProviderException $e) {
            throw $e;
        } catch (UnauthorizedException $e) {
            throw new MailAuthException('Graph-Anmeldung abgelaufen oder entzogen.', 0, $e);
        } catch (PluginApiException $e) {
            throw new MailProviderUnavailableException('Graph-Ziel abgewiesen.', 0, $e);
        } catch (ApiException|TransferException|ClientExceptionInterface|LockTimeoutException $e) {
            throw new MailProviderUnavailableException('Graph nicht erreichbar.', 0, $e);
        }
    }
}
