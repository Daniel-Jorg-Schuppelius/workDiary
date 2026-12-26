<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MsgraphMailboxClient.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Plugins\Msgraph\Api;

use APIToolkit\API\Authentication\OAuth2\{InMemoryTokenStore, OAuth2BearerAuthentication, OAuth2Token};
use APIToolkit\API\RateLimit;
use APIToolkit\Exceptions\{ApiException, UnauthorizedException};
use App\Enums\MailClient\MailAccountKind;
use App\Models\MailClient\MailAccount;
use App\Plugins\Msgraph\Exceptions\MsgraphMailRequestException;
use App\Plugins\Msgraph\{MsgraphConfig, MsgraphPlugin};
use App\Plugins\Support\{ConnectionTokenStore, PluginApiClient, PluginApiException, PluginHttpFactory, SerializedBearerAuthentication};
use App\Services\MailClient\Exceptions\{MailAuthException, MailCapabilityMissingException, MailContentTooLargeException, MailMessageNotFoundException, MailProviderException, MailProviderUnavailableException, MailRateLimitedException};
use Carbon\CarbonImmutable;
use Closure;
use CommonToolkit\Helper\Data\{JsonHelper, StringHelper, WebLinkHelper};
use GuzzleHttp\Exception\TransferException;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Str;
use Psr\Http\Client\ClientExceptionInterface;

/**
 * Graph-Zugriff eines Mailclient-Kontos (Feature 209, MVP-2036): eigenes
 * Postfach über `/me`, gemeinsames über `/users/{adresse}`. Jede Anfrage trägt
 * `Prefer: IdType="ImmutableId"` und eine `client-request-id`. Tokens kommen
 * aus den `oauth_*`-Spalten des Kontos; erneuert wird unter Sperre je Konto
 * ({@see SerializedBearerAuthentication}), weil Microsoft das Refresh-Token
 * beim Einlösen rotiert.
 *
 * Fehler werden auf die Ausnahmen des Mailclient-Vertrags abgebildet; die
 * Meldungen nennen Status und Graph-Code, nie Token, Adresse oder Inhalt.
 * Anfragen mit Mailinhalt gehen als Rohtext statt `json`, damit das
 * Debug-Protokoll des Toolkits nur die Länge zeigt.
 */
final class MsgraphMailboxClient {
    /** Längere Drosselung wartet nicht im Prozess ab, sondern endet als `MailRateLimitedException`; der Abruf plant neu. */
    private const int MAX_RETRY_DELAY_SECONDS = 5;

    private const int READ_CHUNK_BYTES = 1048576;

    /** Obergrenze von Graph für Teilanfragen in einem `$batch`. */
    private const int BATCH_SIZE = 20;

    /** 403-Codes für fehlende Rechte am Postfach oder am Grant (Recherche Frage 3 und offene Punkte 6). */
    private const array ACCESS_DENIED_CODES = ['erroraccessdenied', 'accessdenied', 'authorization_requestdenied'];

    private const string ATTACHMENT_SELECT = 'id,name,contentType,size,isInline';

    private PluginApiClient $api;

    private string $base;

    /**
     * @param  OAuth2Token|null  $token  frisch getauschtes Token vor dem Speichern (Anmelde-Rückweg); sonst die Tokens des Kontos
     */
    public function __construct(private readonly MailAccount $account, ?OAuth2Token $token = null) {
        $organizationId = (int) $account->organization_id;
        $this->base = MsgraphConfig::resolve($organizationId)['api_base'];
        $this->api = app(PluginHttpFactory::class)->client(MsgraphPlugin::ID, $this->base);
        $this->api->setMaxRetryDelay(min($this->api->getMaxRetryDelay(), self::MAX_RETRY_DELAY_SECONDS));

        if ($token !== null) {
            $this->api->setAuthentication(new OAuth2BearerAuthentication(new InMemoryTokenStore($token)));

            return;
        }
        $store = new ConnectionTokenStore($account, 'oauth_scopes', true, 'oauth_access_token', 'oauth_refresh_token', 'oauth_expires_at');
        $this->api->setAuthentication(MsgraphConfig::isConfigured($organizationId)
            ? new SerializedBearerAuthentication($account, app(MsgraphMailboxOAuth::class)->grantFor($organizationId), $store)
            : new OAuth2BearerAuthentication($store));
    }

    /** Adresse eines gemeinsamen Postfachs: die bei der Anmeldung bestätigte, sonst die eingetragene. */
    public static function sharedMailboxAddress(MailAccount $account): string {
        return StringHelper::trimToNull($account->graph_mailbox_address) ?? trim((string) $account->email_address);
    }

    /** `/me` oder `/users/{adresse}` relativ zur API-Basis. */
    public function mailboxPath(): string {
        if ($this->account->kind !== MailAccountKind::Shared) {
            return '/me';
        }
        $address = self::sharedMailboxAddress($this->account);
        if ($address === '') {
            throw new MailCapabilityMissingException('shared_mailbox_address');
        }

        return '/users/' . rawurlencode($address);
    }

    public function mailboxUrl(string $suffix = ''): string {
        return $this->base . $this->mailboxPath() . $suffix;
    }

    /** @return array{id: string, address: string, name: string} angemeldete Person laut `/me` */
    public function me(): array {
        $data = $this->json('get', $this->base . '/me', ['query' => ['$select' => 'id,displayName,mail,userPrincipalName']], [], 'me');

        return [
            'id' => self::string($data, 'id'),
            'address' => self::string($data, 'mail') !== '' ? self::string($data, 'mail') : self::string($data, 'userPrincipalName'),
            'name' => self::string($data, 'displayName'),
        ];
    }

    /**
     * Zugriffstest auf genau dieses Postfach (Recherche Frage 3: anders ist der
     * Zugriff nicht abfragbar). Fehlendes Recht oder unbekanntes Postfach kommt
     * als `access_denied` zurück statt als Anmeldefehler — eine neue Anmeldung
     * hilft dann nicht.
     */
    public function probeInbox(): ?string {
        $response = $this->call(fn (): Response => $this->request('get', $this->mailboxUrl('/mailFolders/inbox'), ['query' => ['$select' => 'id']]));
        if ($response->status() === 404 || ($response->status() === 403 && in_array(self::graphCode($response), self::ACCESS_DENIED_CODES, true))) {
            return 'access_denied';
        }
        $this->assertOk($response, 'mailFolders/inbox');

        return null;
    }

    /**
     * Ordner-IDs fester Namen in einer Sammelanfrage; fehlende Ordner (404)
     * fehlen im Ergebnis. Ordner haben keine unveränderliche ID, ihre ID ist
     * ohnehin stabil.
     *
     * @param  list<string>  $names
     * @return array<string, string> fester Name → Ordner-ID
     */
    public function wellKnownFolderIds(array $names): array {
        $path = $this->mailboxPath();
        $out = [];
        foreach ($this->batchGet(array_combine($names, array_map(static fn (string $name): string => $path . '/mailFolders/' . $name . '?$select=id', $names))) as $name => $body) {
            if ($body !== null && self::string($body, 'id') !== '') {
                $out[$name] = self::string($body, 'id');
            }
        }

        return $out;
    }

    /**
     * Mehrere Nachrichten vollständig nachladen (Delta liefert bei Merker-
     * Änderungen Teilobjekte), je 20 in einer Sammelanfrage.
     *
     * @param  list<string>  $ids
     * @return array<string, array<string, mixed>|null> null = nicht mehr im Postfach
     */
    public function messages(array $ids, string $select): array {
        $path = $this->mailboxPath();
        $out = [];
        foreach (array_chunk(array_values(array_unique($ids)), self::BATCH_SIZE) as $chunk) {
            $urls = [];
            foreach ($chunk as $id) {
                $urls[$id] = $path . '/messages/' . rawurlencode($id) . '?$select=' . $select;
            }
            $out += $this->batchGet($urls);
        }

        return $out;
    }

    /**
     * Lesende Sammelanfrage (`$batch`, höchstens 20 Teile). Jede Teilanfrage
     * trägt `Prefer` selbst — der Kopf der Sammelanfrage gilt nicht für sie.
     *
     * @param  array<string, string>  $urls  Schlüssel → Pfad relativ zur API-Version
     * @return array<string, array<string, mixed>|null> null = 404
     */
    private function batchGet(array $urls): array {
        if ($urls === []) {
            return [];
        }
        $requests = [];
        $keys = [];
        foreach (array_keys($urls) as $i => $key) {
            $keys[(string) $i] = (string) $key;
            $requests[] = ['id' => (string) $i, 'method' => 'GET', 'url' => $urls[$key], 'headers' => ['Prefer' => 'IdType="ImmutableId"']];
        }
        // Nur lesend: Wiederholen ist unschädlich.
        $data = $this->json('post', $this->base . '/$batch', ['json' => ['requests' => $requests], 'retry_non_idempotent' => true], [], '$batch');

        $out = [];
        foreach (is_array($data['responses'] ?? null) ? $data['responses'] : [] as $entry) {
            $key = is_array($entry) ? ($keys[(string) ($entry['id'] ?? '')] ?? null) : null;
            if ($key === null) {
                continue;
            }
            $status = (int) ($entry['status'] ?? 0);
            $body = is_array($entry['body'] ?? null) ? $entry['body'] : [];
            if ($status >= 200 && $status < 300) {
                $out[$key] = $body;

                continue;
            }
            if ($status === 404) {
                $out[$key] = null;

                continue;
            }
            $headers = is_array($entry['headers'] ?? null) ? $entry['headers'] : [];
            $this->throwFor($status, mb_strtolower(self::string(is_array($body['error'] ?? null) ? $body['error'] : [], 'code')), self::string($headers, 'Retry-After'), '$batch');
        }
        // Fehlt eine Teilantwort, wäre das Ergebnis lückenhaft.
        if (count($out) !== count($urls)) {
            throw new MailProviderUnavailableException('Graph-Sammelanfrage unvollständig beantwortet.');
        }

        return $out;
    }

    /**
     * Unterordner eines Ordners bzw. die oberste Ebene, Folgeseiten eingeschlossen.
     *
     * @return list<array{id: string, name: string, children: int}>
     */
    public function childFolders(?string $parentId): array {
        $url = $this->mailboxUrl($parentId === null ? '/mailFolders' : '/mailFolders/' . rawurlencode($parentId) . '/childFolders');
        $data = $this->json('get', $url, ['query' => ['$top' => '100', '$select' => 'id,displayName,childFolderCount']], [], 'mailFolders');

        $folders = [];
        while (true) {
            foreach (self::list($data, 'value') as $folder) {
                if (self::string($folder, 'id') !== '') {
                    $folders[] = ['id' => self::string($folder, 'id'), 'name' => self::string($folder, 'displayName'), 'children' => (int) ($folder['childFolderCount'] ?? 0)];
                }
            }
            $next = self::string($data, '@odata.nextLink');
            if ($next === '') {
                return $folders;
            }
            $data = $this->followJson($next, [], 'mailFolders');
        }
    }

    /**
     * Eine Seite der Ordner-Delta-Abfrage. Ohne Link beginnt eine Runde ab
     * `$since` (Filter auf `receivedDateTime`; Graph liefert dann höchstens
     * 5.000 Nachrichten, Recherche Frage 1). Folge-Links prüft die Methode,
     * bevor der Aufrufer sie speichert.
     *
     * @return array{value: list<array<string, mixed>>, next: string|null, delta: string|null}|null null = Checkpoint abgelaufen
     */
    public function messagesDelta(string $folderId, ?string $link, ?CarbonImmutable $since, string $select, int $pageSize): ?array {
        $prefer = ['odata.maxpagesize=' . max(1, $pageSize)];
        if ($link !== null) {
            $this->assertGraphLink($link);
            $response = $this->call(fn (): Response => $this->request('get', $link, [], $prefer));
        } else {
            $query = ['$select' => $select];
            if ($since !== null) {
                $query['$filter'] = 'receivedDateTime ge ' . $since->utc()->format('Y-m-d\TH:i:s\Z');
            }
            $url = $this->mailboxUrl('/mailFolders/' . rawurlencode($folderId) . '/messages/delta');
            $response = $this->call(fn (): Response => $this->request('get', $url, ['query' => $query], $prefer));
        }

        // Abgelaufen: 410 oder 40x mit `syncStateNotFound`-artigem Code (Recherche, offener Punkt 4).
        $code = self::graphCode($response);
        if ($response->status() === 410 || ($response->clientError() && (str_contains($code, 'syncstate') || str_contains($code, 'resync')))) {
            return null;
        }
        $this->assertOk($response, 'messages/delta');

        $data = (array) $response->json();
        $next = StringHelper::trimToNull(self::string($data, '@odata.nextLink'));
        $delta = StringHelper::trimToNull(self::string($data, '@odata.deltaLink'));
        foreach ([$next, $delta] as $followUp) {
            if ($followUp !== null) {
                $this->assertGraphLink($followUp);
            }
        }

        return ['value' => self::list($data, 'value'), 'next' => $next, 'delta' => $delta];
    }

    /** @return array<string, mixed>|null null = nicht (mehr) im Postfach */
    public function message(string $id, string $select): ?array {
        try {
            return $this->json('get', $this->messageUrl($id), ['query' => ['$select' => $select]], [], 'message');
        } catch (MailMessageNotFoundException) {
            return null;
        }
    }

    /**
     * Text der Nachricht; `$format` (`text`/`html`) über `Prefer: outlook.body-content-type`.
     *
     * @return array{type: string, content: string}
     */
    public function messageBody(string $id, ?string $format = null): array {
        $prefer = $format !== null ? ['outlook.body-content-type="' . $format . '"'] : [];
        $data = $this->json('get', $this->messageUrl($id), ['query' => ['$select' => 'body']], $prefer, 'message body');
        $body = is_array($data['body'] ?? null) ? $data['body'] : [];

        return ['type' => mb_strtolower(self::string($body, 'contentType')), 'content' => self::string($body, 'content')];
    }

    /**
     * Anhangsliste ohne Inhalt. `$select` nur mit Feldern des Basistyps — ob Graph
     * abgeleitete Felder wie `contentId` hier annimmt, belegt die Doku nicht.
     *
     * @return list<array<string, mixed>>
     */
    public function attachments(string $messageId): array {
        $data = $this->json('get', $this->messageUrl($messageId) . '/attachments', ['query' => ['$select' => self::ATTACHMENT_SELECT]], [], 'attachments');
        $out = self::list($data, 'value');
        while (($next = self::string($data, '@odata.nextLink')) !== '') {
            $data = $this->followJson($next, [], 'attachments');
            $out = [...$out, ...self::list($data, 'value')];
        }

        return $out;
    }

    /**
     * Ein Anhang mit allen Feldern seines Typs (bei Dateien samt Inhalt).
     *
     * @return array<string, mixed>
     */
    public function attachment(string $messageId, string $attachmentId): array {
        return $this->json('get', $this->attachmentUrl($messageId, $attachmentId), [], [], 'attachment');
    }

    /** Rohinhalt über `/$value`, gelesen höchstens bis `$maxBytes`. */
    public function attachmentContent(string $messageId, string $attachmentId, int $maxBytes): string {
        $response = $this->call(fn (): Response => $this->request('get', $this->attachmentUrl($messageId, $attachmentId) . '/$value', ['stream' => true, 'headers' => ['Accept' => '*/*']]));
        $this->assertOk($response, 'attachment/$value');

        $stream = $response->toPsrResponse()->getBody();
        $content = '';
        while (! $stream->eof()) {
            $content .= $stream->read(self::READ_CHUNK_BYTES);
            if (strlen($content) > $maxBytes) {
                $stream->close();

                throw new MailContentTooLargeException('Anhang größer als die erlaubte Grenze.');
            }
        }

        return $content;
    }

    /** @param  array<string, mixed>  $changes */
    public function updateMessage(string $id, array $changes): void {
        // Absolute Werte: eine Wiederholung setzt dasselbe noch einmal.
        $this->json('patch', $this->messageUrl($id), ['json' => $changes, 'retry_non_idempotent' => true], [], 'message update');
    }

    /** @return array<string, mixed> die Nachricht im Zielordner */
    public function moveMessage(string $id, string $destinationId): array {
        return $this->json('post', $this->messageUrl($id) . '/move', ['json' => ['destinationId' => $destinationId]], [], 'move');
    }

    /**
     * Entwurf im Postfach des Kontos anlegen (201 mit ID und `internetMessageId`).
     *
     * @param  array<string, mixed>  $message
     * @return array<string, mixed>
     */
    public function createDraft(array $message): array {
        return $this->json('post', $this->mailboxUrl('/messages'), self::rawJson($message), [], 'draft');
    }

    /**
     * Antwortentwurf zur Ausgangsnachricht; Exchange setzt die Gesprächsköpfe.
     *
     * @return array<string, mixed>
     */
    public function createReplyDraft(string $sourceId): array {
        return $this->json('post', $this->messageUrl($sourceId) . '/createReply', ['json' => (object) []], [], 'createReply');
    }

    /**
     * @param  array<string, mixed>  $message
     * @return array<string, mixed>
     */
    public function updateDraft(string $id, array $message): array {
        return $this->json('patch', $this->messageUrl($id), self::rawJson($message), [], 'draft update');
    }

    /** Anhang unter 3 MB direkt am Entwurf. */
    public function addAttachment(string $draftId, string $name, string $contentType, string $content, bool $isInline, ?string $contentId): void {
        $this->json('post', $this->messageUrl($draftId) . '/attachments', self::rawJson(array_filter([
            '@odata.type' => '#microsoft.graph.fileAttachment',
            'name' => $name,
            'contentType' => $contentType,
            'contentBytes' => base64_encode($content),
            'isInline' => $isInline,
            'contentId' => $contentId,
        ], static fn (mixed $v): bool => $v !== null)), [], 'attachment');
    }

    /**
     * Anhang ab 3 MB über eine Upload-Session (Teile als Vielfache von 320 KiB,
     * ohne Anmeldung an die selbst autorisierende Sitzungs-URL).
     */
    public function uploadAttachment(string $draftId, string $name, string $contentType, string $content, bool $isInline, ?string $contentId): void {
        $session = $this->json('post', $this->messageUrl($draftId) . '/attachments/createUploadSession', ['json' => ['AttachmentItem' => array_filter([
            'attachmentType' => 'file',
            'name' => $name,
            'contentType' => $contentType,
            'size' => strlen($content),
            'isInline' => $isInline,
            'contentId' => $contentId,
        ], static fn (mixed $v): bool => $v !== null)]], [], 'createUploadSession');
        $uploadUrl = self::string($session, 'uploadUrl');
        $origin = WebLinkHelper::origin($uploadUrl, ['https']);
        if ($origin === null) {
            throw new MailProviderUnavailableException('Graph lieferte keine gültige Upload-URL.');
        }

        // Die Fabrik prüft das fremde Ziel (Outlook-Host) gegen interne Netze.
        $upload = $this->call(fn (): PluginApiClient => app(PluginHttpFactory::class)->client(MsgraphPlugin::ID, $origin));
        $total = strlen($content);
        for ($offset = 0; $offset < $total; $offset += MsgraphMailClient::UPLOAD_CHUNK_SIZE) {
            $chunk = substr($content, $offset, MsgraphMailClient::UPLOAD_CHUNK_SIZE);
            $range = sprintf('bytes %d-%d/%d', $offset, $offset + strlen($chunk) - 1, $total);
            $response = $this->call(fn (): Response => $upload->requestResponse('put', $uploadUrl, [
                'headers' => ['Content-Length' => (string) strlen($chunk), 'Content-Range' => $range],
                'body' => $chunk,
            ]));
            $this->assertOk($response, 'upload session');
        }
    }

    /**
     * Übergibt den Entwurf (`POST …/send`). Gibt die Antwort ungeprüft zurück
     * und lässt Transportfehler durch: ob die Mail angenommen ist, entscheidet
     * der Aufrufer. Was vor dem Senden scheitert (Token, Sperre, gesperrtes
     * Ziel), kommt als Ausnahme des Vertrags.
     */
    public function sendDraft(string $draftId): Response {
        try {
            return $this->request('post', $this->messageUrl($draftId) . '/send', ['body' => '']);
        } catch (UnauthorizedException $e) {
            throw new MailAuthException('Graph-Anmeldung abgelaufen oder entzogen.', 0, $e);
        } catch (LockTimeoutException|PluginApiException $e) {
            throw new MailProviderUnavailableException('Graph-Versand nicht begonnen.', 0, $e);
        }
    }

    /** Entwurf entfernen, wenn die Übergabe sicher gescheitert ist; Fehler hier sind ohne Folgen. */
    public function deleteMessageQuietly(string $id): void {
        try {
            $this->request('delete', $this->messageUrl($id));
        } catch (\Throwable) {
            // Ein liegengebliebener Entwurf ist harmlos; das Versandergebnis steht schon fest.
        }
    }

    /**
     * Antwort auf Fehler prüfen und als Ausnahme des Mailclient-Vertrags werfen.
     *
     * @throws MailProviderException
     */
    public function assertOk(Response $response, string $operation): void {
        if ($response->successful()) {
            return;
        }
        $this->throwFor($response->status(), self::graphCode($response), (string) $response->header('Retry-After'), $operation);
    }

    /** Kleingeschriebener Graph-Fehlercode (`error.code`), leer ohne JSON. */
    public static function graphCode(Response $response): string {
        $code = $response->json('error.code');

        return is_string($code) ? mb_strtolower($code) : '';
    }

    /** @throws MailProviderException */
    private function throwFor(int $status, string $code, string $retryAfter, string $operation): never {
        $label = sprintf('Graph %s fehlgeschlagen (HTTP %d%s).', $operation, $status, $code !== '' ? ', ' . $code : '');
        $seconds = trim($retryAfter) !== '' ? RateLimit::parseDelaySeconds($retryAfter) : null;

        throw match (true) {
            $status === 401 => new MailAuthException($label),
            $status === 403 && in_array($code, self::ACCESS_DENIED_CODES, true) => new MailAuthException($label),
            $status === 403 && $code === 'errorsendasdenied' => new MsgraphMailRequestException('send_as_denied', $status, $code),
            $status === 403 && $code === 'errorquotaexceeded' => new MailProviderUnavailableException($label),
            $status === 403 => new MailCapabilityMissingException($code !== '' ? $code : 'forbidden'),
            $status === 404 => new MailMessageNotFoundException($label),
            $status === 429 => new MailRateLimitedException($seconds, $label),
            $status === 503 && $seconds !== null => new MailRateLimitedException($seconds, $label),
            $status >= 500 || $status === 0 => new MailProviderUnavailableException($label),
            default => new MsgraphMailRequestException(self::rejectionCode($status, $code), $status, $code),
        };
    }

    /** Stabiler Code einer endgültigen Abweisung für Versandauftrag und Oberfläche. */
    private static function rejectionCode(int $status, string $code): string {
        return match (true) {
            $status === 413 || $code === 'errormessagesizeexceeded' => 'message_too_large',
            $code === 'errorinvalidrecipients' => 'invalid_recipient',
            default => 'request_rejected',
        };
    }

    /**
     * Folge-URLs tragen die Anmeldung und gehen nur an die Graph-API selbst:
     * https, derselbe Host wie die API-Basis, Pfad unterhalb ihrer Version.
     */
    private function assertGraphLink(string $link): void {
        $target = parse_url(trim($link));
        $base = parse_url($this->base);
        $ok = is_array($target) && is_array($base)
            && strtolower((string) ($target['scheme'] ?? '')) === 'https'
            && strtolower((string) ($target['host'] ?? '')) === strtolower((string) ($base['host'] ?? ''))
            && ! isset($target['port']) && ! isset($target['user']) && ! isset($target['pass'])
            && str_starts_with((string) ($target['path'] ?? ''), rtrim((string) ($base['path'] ?? ''), '/') . '/');
        if (! $ok) {
            throw new MailProviderUnavailableException('Graph-Folge-URL außerhalb der API abgewiesen.');
        }
    }

    /**
     * @param  list<string>  $prefer
     * @return array<string, mixed>
     */
    private function followJson(string $link, array $prefer, string $operation): array {
        $this->assertGraphLink($link);

        return $this->json('get', $link, [], $prefer, $operation);
    }

    /**
     * @param  array<string, mixed>  $options
     * @param  list<string>  $prefer
     * @return array<string, mixed>
     */
    private function json(string $method, string $url, array $options, array $prefer, string $operation): array {
        $response = $this->call(fn (): Response => $this->request($method, $url, $options, $prefer));
        $this->assertOk($response, $operation);
        $data = $response->json();

        return is_array($data) ? $data : [];
    }

    /**
     * @param  array<string, mixed>  $options
     * @param  list<string>  $prefer  weitere `Prefer`-Werte; `IdType="ImmutableId"` steht immer vorn
     */
    private function request(string $method, string $url, array $options = [], array $prefer = []): Response {
        $headers = is_array($options['headers'] ?? null) ? $options['headers'] : [];
        $options['headers'] = $headers + [
            'Prefer' => implode(', ', ['IdType="ImmutableId"', ...$prefer]),
            'client-request-id' => (string) Str::uuid(),
        ];

        return $this->api->requestResponse($method, $url, $options);
    }

    /**
     * Transportfehler auf den Vertrag abbilden.
     *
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

    private function messageUrl(string $id): string {
        return $this->mailboxUrl('/messages/' . rawurlencode($id));
    }

    private function attachmentUrl(string $messageId, string $attachmentId): string {
        return $this->messageUrl($messageId) . '/attachments/' . rawurlencode($attachmentId);
    }

    /**
     * JSON als Rohtext, damit das Toolkit-Protokoll den Inhalt nicht mitschreibt.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private static function rawJson(array $payload): array {
        return ['body' => JsonHelper::encode($payload), 'headers' => ['Content-Type' => 'application/json']];
    }

    /** @param  array<mixed>  $data */
    private static function string(array $data, string $key): string {
        $value = $data[$key] ?? null;

        return is_string($value) ? $value : (is_int($value) ? (string) $value : '');
    }

    /**
     * @param  array<mixed>  $data
     * @return list<array<string, mixed>>
     */
    private static function list(array $data, string $key): array {
        $items = is_array($data[$key] ?? null) ? $data[$key] : [];

        return array_values(array_filter($items, 'is_array'));
    }
}
