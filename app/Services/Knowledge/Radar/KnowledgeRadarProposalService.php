<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : KnowledgeRadarProposalService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Knowledge\Radar;

use App\Enums\Knowledge\{KnowledgeSourceHitStatus, KnowledgeSourceProposalStatus};
use App\Models\Knowledge\{KnowledgePage, KnowledgeSourceHit, KnowledgeSourceProposal};
use App\Models\Platform\{Organization, User};
use App\Services\Knowledge\Pages\KnowledgePageService;
use App\Services\Knowledge\Radar\Contracts\RadarProposalDrafter;
use App\Support\{CarbonFmt, Tz};
use Carbon\CarbonImmutable;
use CommonToolkit\Helper\Data\StringHelper;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Änderungsvorschläge des Wissens-Radars (Feature 191, MVP-2078).
 *
 * Drei-Quellen-Regel: Ein Vorschlag entsteht erst, wenn offene Treffer von
 * mindestens {@see MIN_PUBLISHERS} verschiedenen Herausgebern dieselbe Seite
 * betreffen — ein einzelner Beitrag ist ein Hinweis, noch kein Änderungsbedarf.
 * Mit KI formuliert die Weiche nach Inhalt (MVP-2058) Änderungshinweise mit
 * festem Auftrag; die Quellenliste setzt workDiary selbst darunter. Eine Seite
 * ändert sich nie selbst: Übernehmen hängt den Vorschlag an eine neue Fassung
 * im Entwurf, die wie jede Änderung freigegeben werden muss.
 */
final class KnowledgeRadarProposalService {
    public const int MIN_PUBLISHERS = 3;

    private const int MAX_HITS = 15;

    public function __construct(
        private readonly RadarProposalDrafter $drafter,
        private readonly KnowledgePageService $pages,
    ) {}

    /** @return Collection<int, KnowledgeSourceHit> */
    public function openHits(KnowledgePage $page): Collection {
        return KnowledgeSourceHit::query()
            ->where('knowledge_page_id', $page->id)
            ->where('status', KnowledgeSourceHitStatus::Open->value)
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * Verschiedene Herausgeber offener Treffer — gleich geschrieben zählt einmal.
     *
     * @param  Collection<int, KnowledgeSourceHit>  $hits
     * @return list<string>
     */
    public function publishers(Collection $hits): array {
        $names = [];
        foreach ($hits as $hit) {
            $name = StringHelper::normalizeWhitespace((string) $hit->publisher);
            $names[mb_strtolower($name)] ??= $name;
        }

        return array_values($names);
    }

    /** @param  Collection<int, KnowledgeSourceHit>|null  $hits */
    public function canPropose(KnowledgePage $page, ?Collection $hits = null): bool {
        return count($this->publishers($hits ?? $this->openHits($page))) >= self::MIN_PUBLISHERS;
    }

    public function openProposal(KnowledgePage $page): ?KnowledgeSourceProposal {
        return KnowledgeSourceProposal::query()
            ->where('knowledge_page_id', $page->id)
            ->where('status', KnowledgeSourceProposalStatus::Open->value)
            ->latest('id')
            ->first();
    }

    /** @throws ValidationException */
    public function propose(KnowledgePage $page, User $actor, bool $useAi): KnowledgeSourceProposal {
        $hits = $this->openHits($page);
        if (! $this->canPropose($page, $hits)) {
            throw ValidationException::withMessages(['proposal' => (string) __('knowledge_pages.radar.error.three_sources', ['count' => self::MIN_PUBLISHERS])]);
        }
        if ($this->openProposal($page) instanceof KnowledgeSourceProposal) {
            throw ValidationException::withMessages(['proposal' => (string) __('knowledge_pages.radar.error.proposal_open')]);
        }
        $hits = $hits->take(self::MAX_HITS)->values();
        $sources = $this->sourceList($hits, Organization::query()->find($page->organization_id));
        $body = $useAi ? $this->aiDraft($page, $hits) . "\n\n" . $sources : $sources;

        $proposal = KnowledgeSourceProposal::query()->create([
            'organization_id' => $page->organization_id,
            'knowledge_page_id' => $page->id,
            'base_version' => (int) $page->version,
            'body' => $body,
            'is_ai_generated' => $useAi,
            'hit_ids' => array_map('intval', $hits->modelKeys()),
            'status' => KnowledgeSourceProposalStatus::Open->value,
            'created_by' => $actor->id,
        ]);
        $page->audit('knowledge_page.radar_proposed', ['proposal_id' => $proposal->id, 'hits' => count($proposal->hitIds()), 'ai' => $useAi]);

        return $proposal;
    }

    /**
     * Übernehmen: neue Fassung im Entwurf mit dem Vorschlag am Ende; die
     * Treffer des Vorschlags sind damit erledigt.
     */
    public function accept(KnowledgeSourceProposal $proposal, User $actor): KnowledgePage {
        return DB::transaction(function () use ($proposal, $actor): KnowledgePage {
            $locked = $this->lockAndRefreshOpen($proposal);
            $page = KnowledgePage::query()->findOrFail($locked->knowledge_page_id);
            $heading = (string) __('knowledge_pages.radar.proposal_heading', ['date' => CarbonFmt::fdate(Tz::today(Organization::query()->find($page->organization_id)))]);
            $page = $this->pages->update($page, $actor, [
                'title' => (string) $page->title,
                'body' => rtrim((string) $page->body) . "\n\n## " . $heading . "\n\n" . trim((string) $locked->body) . "\n",
                'note' => (string) __('knowledge_pages.radar.proposal_note'),
            ], (int) $page->version);

            $now = CarbonImmutable::now();
            $locked->forceFill([
                'status' => KnowledgeSourceProposalStatus::Accepted->value,
                'accepted_version' => (int) $page->version,
                'decided_user_id' => $actor->id,
                'decided_at' => $now,
            ])->save();
            KnowledgeSourceHit::query()
                ->where('knowledge_page_id', $page->id)
                ->whereIn('id', $locked->hitIds())
                ->where('status', KnowledgeSourceHitStatus::Open->value)
                ->update(['status' => KnowledgeSourceHitStatus::Done->value, 'decided_user_id' => $actor->id, 'decided_at' => $now, 'updated_at' => $now]);
            $page->audit('knowledge_page.radar_accepted', ['proposal_id' => $locked->id, 'version' => $page->version]);

            return $page;
        });
    }

    /** Verwerfen: die Treffer bleiben offen. */
    public function discard(KnowledgeSourceProposal $proposal, User $actor): void {
        DB::transaction(function () use ($proposal, $actor): void {
            $locked = $this->lockAndRefreshOpen($proposal);
            $locked->forceFill([
                'status' => KnowledgeSourceProposalStatus::Discarded->value,
                'decided_user_id' => $actor->id,
                'decided_at' => CarbonImmutable::now(),
            ])->save();
            KnowledgePage::query()->find($locked->knowledge_page_id)?->audit('knowledge_page.radar_discarded', ['proposal_id' => $locked->id]);
        });
    }

    private function lockAndRefreshOpen(KnowledgeSourceProposal $proposal): KnowledgeSourceProposal {
        $locked = KnowledgeSourceProposal::query()->whereKey($proposal->id)->lockForUpdate()->firstOrFail();
        if (! $locked->status->canTransitionTo(KnowledgeSourceProposalStatus::Accepted)) {
            throw ValidationException::withMessages(['proposal' => (string) __('knowledge_pages.radar.error.proposal_decided')]);
        }

        return $locked;
    }

    /**
     * @param  Collection<int, KnowledgeSourceHit>  $hits
     *
     * @throws ValidationException
     */
    private function aiDraft(KnowledgePage $page, Collection $hits): string {
        $draft = $this->drafter->draft($page, $hits);
        if ($draft === null) {
            throw ValidationException::withMessages(['proposal' => (string) __('knowledge_pages.radar.error.ai_unavailable')]);
        }
        if ($draft === '') {
            throw ValidationException::withMessages(['proposal' => (string) __('knowledge_pages.radar.error.ai_empty')]);
        }

        return $draft;
    }

    /**
     * Quellenliste in der Reihenfolge der Nummern im KI-Text.
     *
     * @param  Collection<int, KnowledgeSourceHit>  $hits
     */
    private function sourceList(Collection $hits, ?Organization $organization): string {
        $lines = ['**' . __('knowledge_pages.radar.sources_heading') . '**', ''];
        foreach ($hits->values() as $index => $hit) {
            $title = str_replace(['[', ']'], ['(', ')'], (string) $hit->title);
            $lines[] = ($index + 1) . '. ' . ($hit->url !== null ? '[' . $title . '](<' . $hit->url . '>)' : $title)
                . ' — ' . $hit->publisher
                . ($hit->published_at !== null ? ', ' . CarbonFmt::fdate(Tz::day($hit->published_at, $organization)) : '');
        }

        return implode("\n", $lines);
    }
}
