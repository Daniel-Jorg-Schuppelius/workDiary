<?php
/*
 * Created on   : Fri Jul 31 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SidebarNewsFeedService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\UI;

use App\Services\Platform\Feeds\FeedFetcher;
use App\Support\{Setting, UrlSafety};
use Carbon\CarbonImmutable;
use CommonToolkit\Entities\Feed\Feed;
use CommonToolkit\Helper\Data\CryptoHelper;
use CommonToolkit\Parsers\FeedParser;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

/**
 * Holt einen optionalen RSS- oder Atom-Feed für die eingeklappte Hilfe-Rail.
 *
 * Seitenaufrufe lesen ausschließlich den letzten erfolgreichen Cache-Stand.
 * Der externe Abruf läuft über den Scheduler/CLI, damit ein langsamer oder
 * ausgefallener Anbieter niemals die App-Shell verzögert. Feed-Markup bleibt
 * untrusted: gespeichert werden nur normalisierter Text, öffentliche URLs und
 * ISO-Zeitstempel.
 */
final class SidebarNewsFeedService {
    public const string CACHE_KEY = 'ui.news_feed.payload';

    private const int MAX_BODY_BYTES = 524_288;

    public function __construct(private readonly FeedFetcher $fetcher) {}

    /** @return list<array{title: string, url: string, source: string, published_at: string|null}> */
    public function items(): array {
        if (! $this->isEnabled()) {
            return [];
        }

        $url = $this->configuredUrl();
        $payload = Cache::get(self::CACHE_KEY);
        if (! is_array($payload) || ($payload['url_hash'] ?? null) !== CryptoHelper::hash($url)) {
            return [];
        }

        $items = $payload['items'] ?? null;
        if (! is_array($items)) {
            return [];
        }

        $valid = [];
        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }
            $title = $item['title'] ?? null;
            $itemUrl = $item['url'] ?? null;
            $source = $item['source'] ?? null;
            $publishedAt = $item['published_at'] ?? null;
            if (! is_string($title) || $title === '' || ! is_string($itemUrl) || ! is_string($source)) {
                continue;
            }
            if (! UrlSafety::isAcceptableExternalHttpUrl($itemUrl)) {
                continue;
            }
            if ($publishedAt !== null && ! is_string($publishedAt)) {
                $publishedAt = null;
            }

            $valid[] = [
                'title' => $title,
                'url' => $itemUrl,
                'source' => $source,
                'published_at' => $publishedAt,
            ];
        }

        return array_slice($valid, 0, $this->maxItems());
    }

    public function isEnabled(): bool {
        return (bool) Setting::get('ui.news_feed.enabled', false)
            && $this->configuredUrl() !== '';
    }

    public function rotationIntervalMilliseconds(): int {
        return max(5, (int) config('ui.news_feed.rotation_seconds', 15)) * 1000;
    }

    /**
     * Aktualisiert den Cache atomar erst nach einem vollständig erfolgreichen
     * Abruf. Bei Fehlern bleibt der letzte gültige Stand erhalten. Adress-,
     * Weiterleitungs- und Größenschranken liegen im {@see FeedFetcher}.
     */
    public function refresh(): int {
        if (! $this->isEnabled()) {
            return 0;
        }

        $url = $this->configuredUrl();
        $items = $this->parse($this->fetcher->fetch($url, 'news-feed', 'WorkDiary-NewsFeed/1.0', self::MAX_BODY_BYTES));
        if ($items === []) {
            throw new RuntimeException('Der Neuigkeiten-Feed enthält keine verwendbaren Beiträge.');
        }

        Cache::forever(self::CACHE_KEY, [
            'url_hash' => CryptoHelper::hash($url),
            'refreshed_at' => CarbonImmutable::now()->toIso8601String(),
            'items' => array_slice($items, 0, $this->maxItems()),
        ]);

        return min(count($items), $this->maxItems());
    }

    private function configuredUrl(): string {
        return trim((string) Setting::get('ui.news_feed.url', ''));
    }

    private function maxItems(): int {
        return max(1, min(10, (int) config('ui.news_feed.max_items', 5)));
    }

    /**
     * Beiträge mit Titel und unbedenklichem Link; Markup, Entities und Datum
     * normalisiert der Toolkit-Parser.
     *
     * @return list<array{title: string, url: string, source: string, published_at: string|null}>
     */
    private function parse(string $body): array {
        $feed = FeedParser::fromString($body, self::MAX_BODY_BYTES);
        $source = mb_substr($feed->getTitle() !== '' ? $feed->getTitle() : ($feed->getFormat() === Feed::FORMAT_ATOM ? 'Atom' : 'RSS'), 0, 100);
        $items = [];
        foreach ($feed->getItems() as $item) {
            $title = mb_substr($item->getTitle(), 0, 240);
            $url = $item->getLink();
            if ($title === '' || $url === null || ! UrlSafety::isAcceptableExternalHttpUrl($url)) {
                continue;
            }
            $items[] = [
                'title' => $title,
                'url' => $url,
                'source' => $source,
                'published_at' => $item->getDate()?->format(DATE_ATOM),
            ];
        }

        return $items;
    }
}
