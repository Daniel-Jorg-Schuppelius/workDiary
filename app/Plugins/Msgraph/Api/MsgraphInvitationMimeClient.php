<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MsgraphInvitationMimeClient.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Plugins\Msgraph\Api;

use APIToolkit\API\Authentication\OAuth2\OAuth2BearerAuthentication;
use APIToolkit\Exceptions\{ApiException, UnauthorizedException};
use App\Models\MailClient\MailAccount;
use App\Plugins\Msgraph\{MsgraphConfig, MsgraphPlugin};
use App\Plugins\Support\{ConnectionTokenStore, PluginApiClient, PluginApiException, PluginHttpFactory, SerializedBearerAuthentication};
use App\Services\MailClient\Exceptions\{MailAuthException, MailContentTooLargeException, MailProviderException, MailProviderUnavailableException};
use GuzzleHttp\Exception\TransferException;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Str;
use Psr\Http\Client\ClientExceptionInterface;

/**
 * Einladungen eines Mailclient-Kontos über Graph (MVP-2085): Graph führt eine
 * Einladung als `eventMessage` ohne Kalender-Anhang; der `text/calendar`-Teil
 * steht nur im MIME (`/messages/{id}/$value`). Gelesen wird mit dem Lesezugriff
 * des Postfachs (`Mail.Read`), keine Kalenderberechtigung. Gleiche
 * Token-Grundlage wie {@see MsgraphMailboxClient}; Typ und Fehlerabbildung
 * kommen von dort.
 */
final class MsgraphInvitationMimeClient {
    private const int MAX_RETRY_DELAY_SECONDS = 5;

    private const int READ_CHUNK_BYTES = 262144;

    private const string EVENT_MESSAGE_TYPE = '#microsoft.graph.eventmessage';

    private PluginApiClient $api;

    private MsgraphMailboxClient $mailbox;

    public function __construct(MailAccount $account) {
        $organizationId = (int) $account->organization_id;
        $this->mailbox = new MsgraphMailboxClient($account);
        $this->api = app(PluginHttpFactory::class)->client(MsgraphPlugin::ID, MsgraphConfig::resolve($organizationId)['api_base']);
        $this->api->setMaxRetryDelay(min($this->api->getMaxRetryDelay(), self::MAX_RETRY_DELAY_SECONDS));
        $store = new ConnectionTokenStore($account, 'oauth_scopes', true, 'oauth_access_token', 'oauth_refresh_token', 'oauth_expires_at');
        $this->api->setAuthentication(MsgraphConfig::isConfigured($organizationId)
            ? new SerializedBearerAuthentication($account, app(MsgraphMailboxOAuth::class)->grantFor($organizationId), $store)
            : new OAuth2BearerAuthentication($store));
    }

    /**
     * Einladung, Absage oder Antwort (`eventMessageRequest`, `…Response`, `eventMessage`)?
     * Graph nennt den abgeleiteten Typ in `@odata.type`.
     *
     * @throws MailProviderException
     */
    public function isMeetingMessage(string $id): bool {
        $type = mb_strtolower((string) ($this->mailbox->message($id, 'id')['@odata.type'] ?? ''));

        return str_starts_with($type, self::EVENT_MESSAGE_TYPE);
    }

    /**
     * MIME der Nachricht, gelesen höchstens bis `$maxBytes`.
     *
     * @throws MailProviderException
     */
    public function mime(string $id, int $maxBytes): string {
        $response = $this->call(fn (): Response => $this->api->requestResponse('get', $this->mailbox->mailboxUrl('/messages/' . rawurlencode($id) . '/$value'), [
            'stream' => true,
            'headers' => ['Accept' => '*/*', 'Prefer' => 'IdType="ImmutableId"', 'client-request-id' => (string) Str::uuid()],
        ]));
        $this->mailbox->assertOk($response, 'message/$value');

        $stream = $response->toPsrResponse()->getBody();
        $content = '';
        while (! $stream->eof()) {
            $content .= $stream->read(self::READ_CHUNK_BYTES);
            if (strlen($content) > $maxBytes) {
                $stream->close();

                throw new MailContentTooLargeException('Nachricht größer als die erlaubte Grenze.');
            }
        }

        return $content;
    }

    /**
     * @param  \Closure(): Response  $request
     *
     * @throws MailProviderException
     */
    private function call(\Closure $request): Response {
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
