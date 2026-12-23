<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : KnowledgeRadarService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Knowledge\Radar;

use App\Enums\Knowledge\KnowledgeSourceHitStatus;
use App\Exceptions\FeedFetchException;
use App\Models\Classification\Tag;
use App\Models\Knowledge\{KnowledgePage, KnowledgeSource, KnowledgeSourceHit};
use App\Models\Platform\{Organization, User};
use App\Services\Platform\Feeds\FeedFetcher;
use App\Support\UrlSafety;
use Carbon\CarbonImmutable;
use CommonToolkit\Entities\Feed\FeedItem;
use CommonToolkit\Exceptions\Parsers\{DocumentLimitExceededException, MalformedDocumentException};
use CommonToolkit\Helper\Data\{CryptoHelper, StringHelper};
use CommonToolkit\Parsers\FeedParser;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Wissens-Radar (Feature 191, MVP-2078): liest die Fachquellen einer
 * Organisation und legt für jeden Beitrag, der ein Schlagwort einer
 * freigegebenen Wissensseite nennt, einen Treffer an. Offene Treffer machen
 * die Prüfung der Seite fällig; die Seite selbst ändert sich nie.
 *
 * - Schlagworte der Quelle filtern vor: ohne Schlagwort zählt jeder Beitrag.
 * - Zugeordnet wird über die Schlagwörter der Seite, als Wortanfang ohne
 *   Groß-/Kleinschreibung („Kasse“ trifft „Kassenführung“, nicht „Abkassieren“).
 * - Beiträge älter als {@see MAX_AGE_DAYS} Tage oder vor der letzten Prüfung
 *   der Seite zählen nicht; ein verworfener Treffer kommt nicht wieder.
 */
final class KnowledgeRadarService {
    public const int MAX_BODY_BYTES = 1_048_576;

    public const int MAX_ITEMS = 100;

    public const int MAX_AGE_DAYS = 60;

    /** Kürzere Schlagwörter träfen zu viel. */
    public const int MIN_TERM_LENGTH = 3;

    private const int SUMMARY_LENGTH = 1000;

    private const string SERVICE_ID = 'knowledge-radar';

    private const string USER_AGENT = 'WorkDiary-KnowledgeRadar/1.0';

    public function __construct(private readonly FeedFetcher $fetcher) {}

    /**
     * Alle aktiven Quellen der Organisation; eine gestörte Quelle hält die
     * übrigen nicht auf.
     *
     * @return array{sources: int, hits: int, failed: int}
     */
    public function fetchOrganization(Organization $organization): array {
        $sources = KnowledgeSource::query()
            ->where('organization_id', $organization->id)
            ->where('is_active', true)
            ->orderBy('id')
            ->get();
        $result = ['sources' => $sources->count(), 'hits' => 0, 'failed' => 0];
        if ($sources->isEmpty()) {
            return $result;
        }
        $pages = $this->pages((int) $organization->id);
        foreach ($sources as $source) {
            try {
                $result['hits'] += $this->fetch($source, $pages);
            } catch (FeedFetchException|MalformedDocumentException|DocumentLimitExceededException) {
                $result['failed']++;
            }
        }

        return $result;
    }

    /**
     * Eine Quelle abrufen; Stand und Fehler stehen danach an der Quelle.
     *
     * @param  Collection<int, KnowledgePage>|null  $pages
     * @return int neue Treffer
     *
     * @throws FeedFetchException|MalformedDocumentException|DocumentLimitExceededException
     */
    public function fetch(KnowledgeSource $source, ?Collection $pages = null): int {
        $now = CarbonImmutable::now();
        try {
            $feed = FeedParser::fromString(
                $this->fetcher->fetch((string) $source->feed_url, self::SERVICE_ID, self::USER_AGENT, self::MAX_BODY_BYTES),
                self::MAX_BODY_BYTES,
                self::MAX_ITEMS,
            );
        } catch (FeedFetchException|MalformedDocumentException|DocumentLimitExceededException $e) {
            $source->forceFill([
                'last_fetched_at' => $now,
                'last_error' => self::errorCode($e),
                'failure_count' => (int) $source->failure_count + 1,
            ])->save();

            throw $e;
        }

        $pages ??= $this->pages((int) $source->organization_id);
        $created = 0;
        $keywords = $source->keywordList();
        $oldest = $now->subDays(self::MAX_AGE_DAYS);
        foreach ($feed->getItems() as $item) {
            $published = $item->getDate();
            if ($published !== null && $published < $oldest) {
                continue;
            }
            $text = $this->itemText($item);
            if ($keywords !== [] && self::matches($text, $keywords) === []) {
                continue;
            }
            foreach ($pages as $page) {
                $terms = self::matches($text, $this->termsOf($page));
                if ($terms === [] || ($published !== null && $page->reviewed_at !== null && $published < $page->reviewed_at)) {
                    continue;
                }
                $created += $this->record($source, $page, $item, $terms) ? 1 : 0;
            }
        }
        $source->forceFill([
            'last_fetched_at' => $now,
            'last_success_at' => $now,
            'last_error' => null,
            'failure_count' => 0,
        ])->save();

        return $created;
    }

    /** Treffer erledigen, verwerfen oder wieder öffnen — Übergänge nur laut Enum. */
    public function decide(KnowledgeSourceHit $hit, KnowledgeSourceHitStatus $to, User $actor): KnowledgeSourceHit {
        return DB::transaction(function () use ($hit, $to, $actor): KnowledgeSourceHit {
            $locked = $this->lockAndRefreshHit($hit);
            if (! $locked->status->canTransitionTo($to)) {
                throw ValidationException::withMessages(['status' => (string) __('knowledge_pages.radar.error.transition')]);
            }
            $open = $to === KnowledgeSourceHitStatus::Open;
            $locked->forceFill([
                'status' => $to->value,
                'decided_user_id' => $open ? null : $actor->id,
                'decided_at' => $open ? null : CarbonImmutable::now(),
            ])->save();

            return $locked;
        });
    }

    /**
     * Fundstellen als Wortanfang, ohne Groß-/Kleinschreibung.
     *
     * @param  list<string>  $needles
     * @return list<string>
     */
    public static function matches(string $haystack, array $needles): array {
        $found = [];
        foreach ($needles as $needle) {
            $needle = trim($needle);
            if (mb_strlen($needle) < self::MIN_TERM_LENGTH) {
                continue;
            }
            if (preg_match('/(?<![\p{L}\p{N}])' . preg_quote($needle, '/') . '/iu', $haystack) === 1) {
                $found[] = $needle;
            }
        }

        return array_values(array_unique($found));
    }

    /** Kurzer Fehlerschlüssel für die Quelle; Anzeige über {@see errorLabel()}. */
    public static function errorCode(\Throwable $e): string {
        return match (true) {
            $e instanceof FeedFetchException => $e->reason,
            $e instanceof DocumentLimitExceededException => FeedFetchException::TOO_LARGE,
            default => 'malformed',
        };
    }

    public static function errorLabel(?string $code): ?string {
        return match ($code) {
            null => null,
            FeedFetchException::BLOCKED => (string) __('knowledge_pages.radar.error.blocked'),
            FeedFetchException::REDIRECTS => (string) __('knowledge_pages.radar.error.redirects'),
            FeedFetchException::HTTP => (string) __('knowledge_pages.radar.error.http'),
            FeedFetchException::TOO_LARGE => (string) __('knowledge_pages.radar.error.too_large'),
            FeedFetchException::ENCODED => (string) __('knowledge_pages.radar.error.encoded'),
            FeedFetchException::UNREACHABLE => (string) __('knowledge_pages.radar.error.unreachable'),
            default => (string) __('knowledge_pages.radar.error.malformed'),
        };
    }

    private function lockAndRefreshHit(KnowledgeSourceHit $hit): KnowledgeSourceHit {
        return KnowledgeSourceHit::query()->whereKey($hit->id)->lockForUpdate()->firstOrFail();
    }

    /**
     * Ein Treffer je Seite, Quelle und Beitrag — auch ein verworfener bleibt stehen.
     *
     * @param  list<string>  $terms
     */
    private function record(KnowledgeSource $source, KnowledgePage $page, FeedItem $item, array $terms): bool {
        $link = $item->getLink();
        $hit = KnowledgeSourceHit::query()->createOrFirst([
            'knowledge_page_id' => $page->id,
            'knowledge_source_id' => $source->id,
            'item_hash' => (string) CryptoHelper::hash($item->getKey()),
        ], [
            'organization_id' => $source->organization_id,
            'title' => StringHelper::truncate($item->getTitle() !== '' ? $item->getTitle() : (string) __('knowledge_pages.radar.untitled'), 500, '…'),
            'url' => $link !== null && mb_strlen($link) <= 2048 && UrlSafety::isAcceptableExternalHttpUrl($link) ? $link : null,
            'publisher' => (string) $source->publisher,
            'summary' => $item->getSummary() !== '' ? StringHelper::truncate($item->getSummary(), self::SUMMARY_LENGTH, '…') : null,
            'matched_keywords' => $terms,
            'published_at' => $item->getDate(),
            'status' => KnowledgeSourceHitStatus::Open->value,
        ]);

        return $hit->wasRecentlyCreated;
    }

    private function itemText(FeedItem $item): string {
        return implode("\n", [$item->getTitle(), $item->getSummary(), implode(', ', $item->getCategories())]);
    }

    /** @return list<string> */
    private function termsOf(KnowledgePage $page): array {
        return array_values(array_filter(
            $page->tags->map(static fn (Tag $tag): string => trim((string) $tag->name))->all(),
            static fn (string $name): bool => mb_strlen($name) >= self::MIN_TERM_LENGTH,
        ));
    }

    /**
     * Seiten mit freigegebener Fassung und Schlagwörtern — auch mit offenem
     * Entwurf oder veraltet; nur sie hat das Radar im Blick.
     *
     * @return Collection<int, KnowledgePage>
     */
    private function pages(int $organizationId): Collection {
        return KnowledgePage::query()
            ->where('organization_id', $organizationId)
            ->whereNotNull('approved_version')
            ->whereHas('tags')
            ->with('tags:id,name')
            ->orderBy('id')
            ->get();
    }
}
