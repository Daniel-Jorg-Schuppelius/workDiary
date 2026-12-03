<?php
/*
 * Created on   : Wed Jul 16 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : NextcloudWebdavClient.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Plugins\Nextcloud\Api;

use APIToolkit\API\WebDav\{MultiStatus, Propfind};
use App\Exceptions\UnsafeTargetException;
use App\Plugins\Nextcloud\Exceptions\NextcloudNotFoundException;
use App\Plugins\Support\{PluginApiClient, PluginApiException};
use App\Support\UrlSafety;
use Illuminate\Http\Client\Response;
use Psr\Http\Message\StreamInterface;
use RuntimeException;
use SensitiveParameter;
use Throwable;

/**
 * WebDAV-Transport für Nextcloud (Feature 080 MVP-382 / Feature 017 MVP-383).
 * Gemeinsame Basis für lesenden Dokumenteingang UND schreibendes Backupziel —
 * je Verbindung mit Server-URL, Nutzer und verschlüsseltem App-Passwort
 * (Basic-Auth, NIE das reguläre Benutzerpasswort). Baut auf den WebDAV-Mustern
 * aus {@see \App\Plugins\Webdav\Services\HttpWebdavGateway} auf, ergänzt aber
 * die für den Import/das Backup nötigen Operationen: PROPFIND-Listing mit
 * `oc:fileid`/ETag, Quota, resumable Chunked-Upload v2 und rekursives MKCOL.
 *
 * Läuft über den {@see PluginApiClient} (api-toolkit ≥ v2.9.2: WebDAV-Verben
 * mit methodenbewusstem Retry); dazu die OCS-Freigaben für den Upload-Kanal
 * des Kundeneingangs (MVP-1078). Der injizierbare Client macht den Transport
 * ohne echten HTTP-Verkehr testbar (MockHandler-Transport). PROPFIND-Bodies
 * und Multistatus kommen aus dem api-toolkit ({@see Propfind},
 * {@see MultiStatus}); hier bleibt nur die Nextcloud-eigene href-Zuordnung.
 */
class NextcloudWebdavClient {
    private const string DAV_NS = 'DAV:';

    private const string OC_NS = 'http://owncloud.org/ns';

    private const string OCS_SHARES = '/ocs/v2.php/apps/files_sharing/api/v1/shares';

    private readonly string $server;

    public function __construct(
        private readonly PluginApiClient $http,
        string $serverUrl,
        private readonly string $username,
        #[SensitiveParameter] private readonly string $appPassword,
        private readonly bool $allowPrivateTargets = false,
        private readonly int $chunkSize = 10_485_760,
    ) {
        $this->server = rtrim(trim($serverUrl), '/');

        // Nur HTTPS; SaaS zusätzlich öffentlich routbar (SSRF/DNS-Rebinding).
        // On-Premise darf interne Ziele nur nach ausdrücklicher Freigabe
        // (allow_private_targets) erreichen — Konzept §„frei konfigurierbare
        // Server-URL".
        if (! str_starts_with(strtolower($this->server), 'https://')) {
            throw new UnsafeTargetException('Nextcloud server URL must use https.');
        }
        if (! $this->allowPrivateTargets && ! UrlSafety::isPubliclyRoutableHttpUrl($this->server)) {
            throw new UnsafeTargetException('Nextcloud server URL is not a publicly routable https target.');
        }
    }

    public function serverHost(): string {
        return (string) parse_url($this->server, PHP_URL_HOST);
    }

    /** PROPFIND Depth:0 auf den Files-Root: 207 = erreichbar + Auth gültig. */
    public function ping(): bool {
        try {
            $response = $this->send('PROPFIND', $this->filesBaseUrl(), [
                'headers' => ['Depth' => '0', 'Content-Type' => 'application/xml; charset=utf-8'],
                'body' => Propfind::body(['d:resourcetype']),
            ]);
        } catch (Throwable) {
            return false;
        }

        return $response->status() === 207;
    }

    /**
     * Direkte Kinder einer Collection (Depth:1). Pfade sind serverrelativ zum
     * Files-Root (ohne führenden Slash). Wirft {@see NextcloudNotFoundException}
     * bei 404 (der Scan entscheidet Stamm- vs. Unterordner).
     *
     * @return list<array{path: string, is_dir: bool, fileid: string, etag: string, mime: ?string, size: int, modified: ?string}>
     */
    public function listChildren(string $serverPath): array {
        $response = $this->send('PROPFIND', $this->fileUrl($serverPath), [
            'headers' => ['Depth' => '1', 'Content-Type' => 'application/xml; charset=utf-8'],
            'body' => Propfind::body(
                ['oc:fileid', 'd:getetag', 'd:getcontenttype', 'd:getcontentlength', 'd:getlastmodified', 'd:resourcetype'],
                ['oc' => self::OC_NS],
            ),
        ]);

        $status = $response->status();
        if ($status === 404) {
            throw new NextcloudNotFoundException("Nextcloud path not found: {$serverPath}");
        }
        if ($status !== 207) {
            throw new PluginApiException("Nextcloud PROPFIND failed (HTTP {$status}).", $status);
        }

        return $this->parseChildren($response->body(), $serverPath);
    }

    /**
     * Verfügbarer/belegter Speicher des Files-Roots (WebDAV-Quota-Properties).
     *
     * @return array{total: int|null, used: int|null}
     */
    public function quota(): array {
        $response = $this->send('PROPFIND', $this->filesBaseUrl(), [
            'headers' => ['Depth' => '0', 'Content-Type' => 'application/xml; charset=utf-8'],
            'body' => Propfind::body(['d:quota-available-bytes', 'd:quota-used-bytes']),
        ]);
        if ($response->status() !== 207) {
            throw new RuntimeException('Nextcloud quota PROPFIND failed (HTTP ' . $response->status() . ').');
        }

        $self = MultiStatus::parse($response->body())[0] ?? null;
        if ($self === null) {
            return ['total' => null, 'used' => null];
        }

        $usedRaw = trim((string) $self->property(self::DAV_NS, 'quota-used-bytes'));
        $availRaw = trim((string) $self->property(self::DAV_NS, 'quota-available-bytes'));
        $used = $usedRaw !== '' ? (int) $usedRaw : null;
        $avail = $availRaw !== '' ? (int) $availRaw : null;

        // quota-available-bytes < 0 ⇒ unbegrenzt/unbekannt (-3/-1) ⇒ kein Total.
        $total = ($used !== null && $avail !== null && $avail >= 0) ? $used + $avail : null;

        return ['total' => $total, 'used' => $used];
    }

    /** Inhalt einer Datei als Stream (Quarantäne-/Restore-Download). */
    public function getStream(string $serverPath): StreamInterface {
        $response = $this->send('GET', $this->fileUrl($serverPath));
        if ($response->status() >= 400) {
            throw new PluginApiException('Nextcloud GET failed (HTTP ' . $response->status() . ').', $response->status());
        }

        return $response->toPsrResponse()->getBody();
    }

    /** Legt eine Collection (rekursiv) an; idempotent (405 = existiert). */
    public function ensureCollection(string $serverPath): void {
        $accumulated = '';
        foreach (explode('/', trim($serverPath, '/')) as $segment) {
            if ($segment === '') {
                continue;
            }
            $accumulated .= ($accumulated === '' ? '' : '/') . $segment;
            $response = $this->send('MKCOL', $this->fileUrl($accumulated));
            $code = $response->status();
            if (! in_array($code, [200, 201, 301, 405], true)) {
                throw new RuntimeException("Nextcloud MKCOL failed for '{$accumulated}' (HTTP {$code}).");
            }
        }
    }

    /**
     * Resumable Upload einer lokalen (bereits verschlüsselten) Datei über
     * Chunked Upload v2; verifiziert die Remote-Größe und liefert sie zurück.
     */
    public function uploadResumable(string $localPath, string $destServerPath): int {
        // Gemeinsame Chunk-Leseschleife (Vollaudit 2026-07, N31); die
        // MKCOL/PUT/MOVE-Semantik (Chunked Upload v2) bleibt Nextcloud-spezifisch.
        $size = \App\Plugins\Support\Backup\ChunkedFileReader::size($localPath);

        // MOVE legt keine Ordner an — Zielverzeichnis vorab sicherstellen.
        $parent = trim((string) (str_contains($destServerPath, '/') ? substr($destServerPath, 0, (int) strrpos($destServerPath, '/')) : ''), '/');
        if ($parent !== '') {
            $this->ensureCollection($parent);
        }

        $uploadId = 'wd-' . bin2hex(random_bytes(16));
        $uploadDir = $this->uploadsBaseUrl() . $uploadId;
        $destUrl = $this->fileUrl($destServerPath);
        $totalHeader = ['Destination' => $destUrl, 'OC-Total-Length' => (string) $size];

        // 1. Upload-Session eröffnen (Ziel als Destination-Header).
        $create = $this->send('MKCOL', $uploadDir, ['headers' => $totalHeader]);
        if (! in_array($create->status(), [201, 405], true)) {
            throw new RuntimeException('Nextcloud upload session MKCOL failed (HTTP ' . $create->status() . ').');
        }

        // 2. Chunks als 0-basierten Start-Offset (lexikografisch sortierbar).
        \App\Plugins\Support\Backup\ChunkedFileReader::each($localPath, $this->chunkSize, function (string $chunk, int $offset) use ($uploadDir, $size): void {
            $chunkName = str_pad((string) $offset, 16, '0', STR_PAD_LEFT);
            $put = $this->send('PUT', $uploadDir . '/' . $chunkName, [
                'headers' => ['OC-Total-Length' => (string) $size, 'Content-Type' => 'application/octet-stream'],
                'body' => $chunk,
            ]);
            if (! $put->successful()) {
                throw new RuntimeException('Nextcloud chunk PUT failed (HTTP ' . $put->status() . ').');
            }
        });

        // 3. Zusammensetzen: MOVE der Sonderdatei `.file` auf das Ziel.
        $move = $this->send('MOVE', $uploadDir . '/.file', ['headers' => $totalHeader]);
        if (! in_array($move->status(), [201, 204], true)) {
            throw new RuntimeException('Nextcloud upload assemble MOVE failed (HTTP ' . $move->status() . ').');
        }

        // 4. Remote-Größe verifizieren (Konzept §„über die Größe verifiziert").
        $remoteSize = $this->contentLength($destServerPath);
        if ($remoteSize !== (int) $size) {
            throw new RuntimeException("Nextcloud-Upload unvollständig: remote {$remoteSize} B, lokal {$size} B.");
        }

        return (int) $size;
    }

    /** Löscht ein Objekt; 404 gilt als bereits gelöscht (idempotent). */
    public function deletePath(string $serverPath): bool {
        $response = $this->send('DELETE', $this->fileUrl($serverPath));
        if ($response->status() === 404) {
            return true;
        }

        return $response->successful();
    }

    // ── OCS-Freigaben (MVP-1078: Upload-Kanal des Kundeneingangs) ────────

    /**
     * Öffentliche Linkfreigabe „nur hochladen" (File Drop): `shareType=3`,
     * `permissions=4`, Passwort und Ablaufdatum (`YYYY-MM-DD`).
     *
     * @return array{id: string, url: string}
     */
    public function createUploadShare(string $serverPath, #[SensitiveParameter] string $password, string $expireDate, string $label): array {
        $response = $this->send('POST', $this->server . self::OCS_SHARES, [
            'headers' => ['OCS-APIRequest' => 'true', 'Accept' => 'application/json'],
            'form_params' => [
                'path' => '/' . trim($serverPath, '/'),
                'shareType' => 3,
                'permissions' => 4,
                'password' => $password,
                'expireDate' => $expireDate,
                'label' => $label,
            ],
        ]);
        $data = (array) ($response->json('ocs.data') ?? []);
        $id = (string) ($data['id'] ?? '');
        $url = (string) ($data['url'] ?? '');
        if (! $response->successful() || $id === '' || ! str_starts_with(strtolower($url), 'https://')) {
            throw new RuntimeException('Nextcloud share creation failed (HTTP ' . $response->status() . ').');
        }

        return ['id' => $id, 'url' => $url];
    }

    /** Freigabe löschen; 404 gilt als bereits gelöscht. */
    public function deleteShare(string $shareId): bool {
        $response = $this->send('DELETE', $this->server . self::OCS_SHARES . '/' . rawurlencode($shareId), [
            'headers' => ['OCS-APIRequest' => 'true', 'Accept' => 'application/json'],
        ]);

        return $response->status() === 404 || $response->successful();
    }

    // ── URL-/Pfad-Bausteine ─────────────────────────────────────────────

    /** WebDAV-Files-Root der Anbindung (`.../remote.php/dav/files/<user>/`). */
    public function filesBaseUrl(): string {
        return $this->server . '/remote.php/dav/files/' . rawurlencode($this->username) . '/';
    }

    private function uploadsBaseUrl(): string {
        return $this->server . '/remote.php/dav/uploads/' . rawurlencode($this->username) . '/';
    }

    /** Dekodierter Pfadpräfix zum Strippen aus PROPFIND-hrefs. */
    private function filesRootPath(): string {
        return '/remote.php/dav/files/' . $this->username . '/';
    }

    private function fileUrl(string $serverPath): string {
        return $this->filesBaseUrl() . $this->encodePath($serverPath);
    }

    private function encodePath(string $serverPath): string {
        $segments = array_map(
            'rawurlencode',
            array_values(array_filter(explode('/', trim($serverPath, '/')), static fn (string $s): bool => $s !== '')),
        );

        return implode('/', $segments);
    }

    private function contentLength(string $serverPath): int {
        $response = $this->send('HEAD', $this->fileUrl($serverPath));
        if ($response->status() >= 400) {
            return -1;
        }

        return (int) $response->header('Content-Length');
    }

    /**
     * @param  array<string, mixed>  $options
     */
    private function send(string $method, string $url, array $options = []): Response {
        // Basic-Auth über die Guzzle-auth-Option — der Toolkit-Client reicht
        // sie durch; HTTP-Fehlerstatus kommt als Response, nie als Exception.
        $options['auth'] = [$this->username, $this->appPassword];

        try {
            return $this->http->requestResponse($method, $url, $options);
        } catch (Throwable $e) {
            throw new RuntimeException('Nextcloud WebDAV request failed (' . class_basename($e) . ').', 0, $e);
        }
    }

    /**
     * @return list<array{path: string, is_dir: bool, fileid: string, etag: string, mime: ?string, size: int, modified: ?string}>
     */
    private function parseChildren(string $xml, string $requestedServerPath): array {
        $requestedNorm = trim($requestedServerPath, '/');

        $out = [];
        foreach (MultiStatus::parse($xml) as $response) {
            $path = $this->hrefToServerPath($response->href);
            if ($path === null || trim($path, '/') === $requestedNorm) {
                continue; // Selbst-Eintrag der Collection überspringen.
            }

            $mime = trim((string) $response->property(self::DAV_NS, 'getcontenttype'));
            $modified = trim((string) $response->property(self::DAV_NS, 'getlastmodified'));
            $out[] = [
                'path' => trim($path, '/'),
                'is_dir' => $response->isCollection,
                'fileid' => trim((string) $response->property(self::OC_NS, 'fileid')),
                'etag' => (string) $response->etag(),
                'mime' => $mime !== '' ? $mime : null,
                'size' => (int) trim((string) $response->property(self::DAV_NS, 'getcontentlength')),
                'modified' => $modified !== '' ? $modified : null,
            ];
        }

        return $out;
    }

    private function hrefToServerPath(string $href): ?string {
        $href = trim($href);
        if ($href === '') {
            return null;
        }
        if (str_contains($href, '://')) {
            $href = (string) parse_url($href, PHP_URL_PATH);
        }
        $decoded = rawurldecode($href);
        $root = $this->filesRootPath();
        if (str_starts_with($decoded, $root)) {
            return substr($decoded, strlen($root));
        }
        // Die Collection selbst wird häufig ohne abschließenden Slash geliefert.
        if (rtrim($decoded, '/') === rtrim($root, '/')) {
            return '';
        }

        return null;
    }
}
