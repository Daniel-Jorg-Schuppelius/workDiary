<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : KnowledgeSourceController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\Knowledge;

use App\Enums\Knowledge\KnowledgeSourceHitStatus;
use App\Exceptions\FeedFetchException;
use App\Http\Controllers\Concerns\ResolvesCurrentOrganization;
use App\Http\Controllers\Controller;
use App\Models\Knowledge\KnowledgeSource;
use App\Models\Search\SearchSynonymGroup;
use App\Services\Knowledge\Radar\KnowledgeRadarService;
use App\Support\UrlSafety;
use CommonToolkit\Exceptions\Parsers\{DocumentLimitExceededException, MalformedDocumentException};
use CommonToolkit\Helper\Data\StringHelper;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Fachquellen des Wissens-Radars (Feature 191, MVP-2078): anlegen, ändern,
 * abschalten, löschen und von Hand abrufen. Die Feed-Adresse muss beim
 * Speichern ein öffentliches http(s)-Ziel sein; beim Abruf prüft der
 * FeedFetcher sie und jede Weiterleitung erneut.
 */
class KnowledgeSourceController extends Controller {
    use ResolvesCurrentOrganization;

    public function index(): View {
        Gate::authorize('viewAny', KnowledgeSource::class);

        return view('knowledge-pages.sources', [
            'sources' => KnowledgeSource::query()
                ->withCount(['hits as open_hits_count' => static fn ($q) => $q->where('status', KnowledgeSourceHitStatus::Open->value)])
                ->orderByDesc('is_active')
                ->orderBy('publisher')
                ->paginate(50)
                ->withQueryString(),
        ]);
    }

    public function create(): View {
        Gate::authorize('create', KnowledgeSource::class);

        return view('knowledge-pages._source_dialog', ['source' => null]);
    }

    public function store(Request $request): RedirectResponse {
        Gate::authorize('create', KnowledgeSource::class);
        $user = $this->authUser();
        KnowledgeSource::query()->create([
            ...$this->validated($request, null),
            'organization_id' => $this->currentOrganization()->id,
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);

        return redirect()->toList('knowledge.sources.index')->with('success', __('knowledge_pages.radar.flash.source_saved'));
    }

    public function edit(KnowledgeSource $source): View {
        Gate::authorize('update', $source);

        return view('knowledge-pages._source_dialog', ['source' => $source]);
    }

    public function update(Request $request, KnowledgeSource $source): RedirectResponse {
        Gate::authorize('update', $source);
        $data = $this->validated($request, $source);
        $changes = [...$data, 'updated_by' => $this->authUser()->id];
        // Neue Adresse: der alte Fehlerstand gehört nicht mehr dazu.
        if ($data['feed_url'] !== $source->feed_url) {
            $changes += ['last_error' => null, 'failure_count' => 0];
        }
        $source->forceFill($changes)->save();

        return redirect()->toList('knowledge.sources.index')->with('success', __('knowledge_pages.radar.flash.source_saved'));
    }

    public function destroy(KnowledgeSource $source): RedirectResponse {
        Gate::authorize('delete', $source);
        $source->delete();

        return back()->with('success', __('knowledge_pages.radar.flash.source_deleted'));
    }

    /** Sofort abrufen — auch eine abgeschaltete Quelle, zum Ausprobieren vor dem Einschalten. */
    public function fetch(KnowledgeSource $source, KnowledgeRadarService $radar): RedirectResponse {
        Gate::authorize('update', $source);
        try {
            $created = $radar->fetch($source);
        } catch (FeedFetchException|MalformedDocumentException|DocumentLimitExceededException $e) {
            return back()->with('error', __('knowledge_pages.radar.flash.fetch_failed', [
                'reason' => KnowledgeRadarService::errorLabel(KnowledgeRadarService::errorCode($e)),
            ]));
        }

        return back()->with('success', trans_choice('knowledge_pages.radar.flash.fetched', $created, ['count' => $created]));
    }

    /** @return array{publisher: string, feed_url: string, keywords: list<string>|null, is_active: bool} */
    private function validated(Request $request, ?KnowledgeSource $current): array {
        $data = $request->validate([
            'publisher' => ['required', 'string', 'max:160'],
            'feed_url' => ['required', 'string', 'max:500', 'url:http,https'],
            'keywords' => ['nullable', 'string', 'max:3000'],
            'is_active' => ['nullable', 'boolean'],
        ]);
        $url = trim((string) $data['feed_url']);
        if (! UrlSafety::isAcceptableExternalHttpUrl($url) || ! UrlSafety::isPubliclyRoutableHttpUrl($url)) {
            throw ValidationException::withMessages(['feed_url' => (string) __('knowledge_pages.radar.error.url_private')]);
        }
        $duplicate = KnowledgeSource::query()
            ->when($current !== null, static fn ($q) => $q->whereKeyNot($current?->id))
            ->where('feed_url', $url)
            ->exists();
        if ($duplicate) {
            throw ValidationException::withMessages(['feed_url' => (string) __('knowledge_pages.radar.error.url_duplicate')]);
        }
        $keywords = array_values(array_filter(
            SearchSynonymGroup::parseTerms((string) ($data['keywords'] ?? '')),
            static fn (string $word): bool => mb_strlen($word) <= 80,
        ));
        if (count($keywords) > KnowledgeSource::MAX_KEYWORDS) {
            throw ValidationException::withMessages(['keywords' => (string) __('knowledge_pages.radar.error.keywords_max', ['max' => KnowledgeSource::MAX_KEYWORDS])]);
        }

        return [
            'publisher' => StringHelper::normalizeWhitespace((string) $data['publisher']),
            'feed_url' => $url,
            'keywords' => $keywords === [] ? null : $keywords,
            'is_active' => $request->boolean('is_active'),
        ];
    }
}
