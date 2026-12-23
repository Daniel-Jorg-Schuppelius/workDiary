<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : FeedFetcherTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Platform;

use App\Exceptions\FeedFetchException;
use App\Plugins\Support\{PluginApiClient, PluginApiException, PluginHttpFactory, PluginTargetBlockedException};
use App\Services\Platform\Feeds\FeedFetcher;
use GuzzleHttp\Exception\RequestException;
use Psr\Http\Message\RequestInterface;
use Tests\Support\FakePluginHttp;
use Tests\TestCase;

/** Sicherheitsprüfung Welle 4 (Phase 206): Größengrenze und Adressbindung des Feed-Abrufs. */
final class FeedFetcherTest extends TestCase {
    private const string FEED = 'https://fachquelle.example.test/feed';

    private const string RSS = '<?xml version="1.0"?><rss version="2.0"><channel><title>Kanal</title><item><title>Eintrag</title><link>https://fachquelle.example.test/a</link></item></channel></rss>';

    public function test_requests_uncompressed_body_without_decoding(): void {
        $http = FakePluginHttp::fake([self::FEED => FakePluginHttp::response(self::RSS)]);

        $this->assertSame(self::RSS, app(FeedFetcher::class)->fetch(self::FEED, 'feeds', 'workDiary-test', 100_000));

        // Die Größengrenze zählt übertragene Bytes; entpackt Guzzle, gilt sie nicht mehr.
        $http->assertSent(fn (RequestInterface $request, array $options): bool => $request->getHeaderLine('Accept-Encoding') === 'identity'
            && ($options['decode_content'] ?? true) === false);
    }

    public function test_compressed_response_is_rejected(): void {
        FakePluginHttp::fake([self::FEED => FakePluginHttp::response((string) gzencode(str_repeat(self::RSS, 50)), 200, ['Content-Encoding' => 'gzip'])]);

        try {
            app(FeedFetcher::class)->fetch(self::FEED, 'feeds', 'workDiary-test', 100_000);
            $this->fail('Eine komprimierte Antwort darf nicht gelesen werden.');
        } catch (FeedFetchException $e) {
            $this->assertSame(FeedFetchException::ENCODED, $e->reason);
        }
    }

    public function test_identity_encoding_is_accepted(): void {
        FakePluginHttp::fake([self::FEED => FakePluginHttp::response(self::RSS, 200, ['Content-Encoding' => 'Identity'])]);

        $this->assertSame(self::RSS, app(FeedFetcher::class)->fetch(self::FEED, 'feeds', 'workDiary-test', 100_000));
    }

    public function test_size_limit_of_curl_is_reported_as_too_large(): void {
        FakePluginHttp::fake([self::FEED => fn (RequestInterface $request) => throw new RequestException('cURL error 63: Exceeded the maximum allowed file size', $request, null, null, ['errno' => CURLE_FILESIZE_EXCEEDED])]);

        try {
            app(FeedFetcher::class)->fetch(self::FEED, 'feeds', 'workDiary-test', 100_000);
            $this->fail('Ein Abbruch an der Größengrenze ist ein Fehler.');
        } catch (FeedFetchException $e) {
            $this->assertSame(FeedFetchException::TOO_LARGE, $e->reason);
        }
    }

    public function test_unresolvable_host_is_not_fetched_without_pin(): void {
        // Echter Transport: leere DNS-Antworten bei der Prüfung dürfen keinen ungebundenen Abruf erlauben.
        $client = new PluginApiClient('feeds', 'https://kein-eintrag.invalid/feed');
        $client->setMaxRetries(1);
        $client->requirePinnedConnection();

        try {
            $client->getResponse('https://kein-eintrag.invalid/feed');
            $this->fail('Ohne Adressbindung darf nicht abgerufen werden.');
        } catch (PluginApiException $e) {
            $this->assertNotInstanceOf(PluginTargetBlockedException::class, $e);
            $this->assertSame('kein-eintrag.invalid', $e->endpoint);
        }
    }

    public function test_fetcher_reports_unresolvable_host_as_unreachable(): void {
        try {
            (new FeedFetcher(new PluginHttpFactory()))->fetch('https://kein-eintrag.invalid/feed', 'feeds', 'workDiary-test', 100_000);
            $this->fail('Ein nicht auflösender Host darf nicht abgerufen werden.');
        } catch (FeedFetchException $e) {
            $this->assertSame(FeedFetchException::UNREACHABLE, $e->reason);
            $this->assertSame(PluginApiException::class, $e->getPrevious() !== null ? $e->getPrevious()::class : null);
        }
    }
}
