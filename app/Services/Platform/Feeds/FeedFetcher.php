<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : FeedFetcher.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Platform\Feeds;

use APIToolkit\Exceptions\ApiException;
use App\Exceptions\{FeedFetchException, UnsafeTargetException};
use App\Plugins\Support\{PluginApiException, PluginHttpFactory, PluginTargetBlockedException};
use App\Support\UrlSafety;
use CommonToolkit\Helper\Data\WebLinkHelper;
use GuzzleHttp\Exception\{GuzzleException, RequestException};

/**
 * Abruf eines RSS-/Atom-Feeds als Rohtext für Seitenleiste und Wissens-Radar
 * (Feature 191, MVP-2078). Den Inhalt liest danach der FeedParser des
 * common-toolkit.
 *
 * Nur öffentliche http(s)-Ziele. Weiterleitungen folgt der Abruf selbst und
 * prüft jedes Ziel neu; der Client bindet die Verbindung an die geprüften
 * Adressen des Hosts und ruft ohne Bindung nicht ab
 * ({@see PluginApiClient::requirePinnedConnection()}), so dass ein Name
 * zwischen Prüfung und Verbindung nicht nach innen wechseln kann.
 * Zeit- und Größengrenze gelten je Abruf; curl bricht ab, sobald die Antwort
 * größer wird. Die Grenze zählt übertragene Bytes, deshalb nur unkomprimiert:
 * Eine gepackte Antwort entpackte Guzzle ohne Grenze (30 KB → 30 MB).
 */
final class FeedFetcher {
    public const int MAX_REDIRECTS = 3;

    private const string ACCEPT = 'application/atom+xml, application/rss+xml, application/xml, text/xml;q=0.9';

    private const array PLAIN_ENCODINGS = ['', 'identity'];

    public function __construct(private readonly PluginHttpFactory $http) {}

    /** @throws FeedFetchException */
    public function fetch(string $url, string $serviceId, string $userAgent, int $maxBytes): string {
        $target = trim($url);
        for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
            if (! UrlSafety::isPubliclyRoutableHttpUrl($target)) {
                throw FeedFetchException::blocked();
            }
            try {
                $client = $this->http->coreClient($serviceId, $target, 0.0, false);
                $client->setConnectTimeout(3.0);
                $client->setTimeout(8.0);
                $client->setMaxRetries(1);
                $client->setUserAgent($userAgent);
                $client->setDefaultHeaders(['Accept' => self::ACCEPT, 'Accept-Encoding' => 'identity']);
                $client->requirePinnedConnection();
                // Weiterleitungen je Anfrage abschalten: gilt auch für einen injizierten Transport.
                $response = $client->getResponse($target, [], [
                    'allow_redirects' => false,
                    'decode_content' => false,
                    'curl' => [CURLOPT_MAXFILESIZE => $maxBytes],
                ]);
            } catch (UnsafeTargetException|PluginTargetBlockedException $e) {
                throw FeedFetchException::blocked($e);
            } catch (RequestException $e) {
                throw ($e->getHandlerContext()['errno'] ?? null) === CURLE_FILESIZE_EXCEEDED ? FeedFetchException::tooLarge() : FeedFetchException::unreachable($e);
            } catch (PluginApiException|ApiException|GuzzleException $e) {
                throw FeedFetchException::unreachable($e);
            }

            if ($response->redirect()) {
                $location = trim((string) $response->header('Location'));
                $next = $location === '' ? null : WebLinkHelper::resolveRelative($target, $location);
                if ($next === null) {
                    throw FeedFetchException::redirects();
                }
                $target = $next;

                continue;
            }
            if (! $response->successful()) {
                throw FeedFetchException::http($response->status());
            }
            if (! in_array(strtolower(trim((string) $response->header('Content-Encoding'))), self::PLAIN_ENCODINGS, true)) {
                throw FeedFetchException::encoded();
            }
            $body = $response->body();
            if ((int) $response->header('Content-Length') > $maxBytes || strlen($body) > $maxBytes) {
                throw FeedFetchException::tooLarge();
            }

            return $body;
        }

        throw FeedFetchException::redirects();
    }
}
