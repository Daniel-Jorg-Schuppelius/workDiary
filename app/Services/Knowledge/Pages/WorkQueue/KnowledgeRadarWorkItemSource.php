<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : KnowledgeRadarWorkItemSource.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Knowledge\Pages\WorkQueue;

use App\Enums\Knowledge\KnowledgeSourceHitStatus;
use App\Enums\User\Permission;
use App\Enums\WorkQueue\WorkItemCategory;
use App\Models\Knowledge\{KnowledgePage, KnowledgeSourceHit};
use App\Models\Platform\{Organization, User};
use App\Services\Licensing\FeatureFlagResolver;
use App\Services\WorkQueue\Contracts\WorkItemSource;
use App\Services\WorkQueue\Dto\WorkItem;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

/**
 * Wissens-Radar im Arbeitsvorrat (Feature 191, MVP-2078): je Seite mit
 * offenen Treffern aus den Fachquellen ein Eintrag „Prüfung fällig“ — für die
 * verantwortliche Person; Seiten ohne verantwortliche Person bei denen, die
 * `knowledge.page.manage` tragen. Je Eintrag prüft die Seitenrichtlinie, ob
 * die Person die Seite prüfen darf.
 */
final class KnowledgeRadarWorkItemSource implements WorkItemSource {
    public const string KEY = 'knowledge_radar';

    private const string ROUTE = 'knowledge.pages.index';

    public function __construct(private readonly FeatureFlagResolver $features) {}

    public function key(): string {
        return self::KEY;
    }

    public function label(): string {
        return (string) __('knowledge_pages.work_queue.radar');
    }

    public function category(): WorkItemCategory {
        return WorkItemCategory::Reminder;
    }

    public function available(User $viewer): bool {
        return $this->features->routeEnabled(self::ROUTE)
            && Gate::forUser($viewer)->allows('viewAny', KnowledgePage::class);
    }

    public function items(User $viewer, Organization $organization): iterable {
        $manager = $viewer->can(Permission::KnowledgePageManage->value);
        $pages = KnowledgePage::query()
            ->where('organization_id', $organization->id)
            ->where(static fn (Builder $q) => $manager
                ? $q->where('owner_user_id', $viewer->id)->orWhereNull('owner_user_id')
                : $q->where('owner_user_id', $viewer->id))
            ->whereHas('radarHits', static fn (Builder $hit) => $hit->where('status', KnowledgeSourceHitStatus::Open->value))
            ->withCount(['radarHits as open_radar_hits_count' => static fn (Builder $hit) => $hit->where('status', KnowledgeSourceHitStatus::Open->value)])
            ->orderBy('title')
            ->get();
        if ($pages->isEmpty()) {
            return;
        }
        $latest = KnowledgeSourceHit::query()
            ->whereIn('knowledge_page_id', $pages->modelKeys())
            ->where('status', KnowledgeSourceHitStatus::Open->value)
            ->selectRaw('knowledge_page_id, MAX(created_at) as latest_at')
            ->groupBy('knowledge_page_id')
            ->pluck('latest_at', 'knowledge_page_id');
        $gate = Gate::forUser($viewer);

        foreach ($pages as $page) {
            if (! $gate->allows('review', $page)) {
                continue;
            }
            $count = (int) $page->getAttribute('open_radar_hits_count');
            $movedAt = $latest->get($page->id);
            yield new WorkItem(
                source: $this->key(),
                key: $page->getMorphClass() . ':' . $page->id . ':radar',
                title: (string) __('knowledge_pages.work_queue.radar_item', ['title' => $page->title]),
                url: route('knowledge.pages.show', $page) . '#radar',
                detail: trans_choice('knowledge_pages.work_queue.radar_detail', $count, ['count' => $count]),
                personal: $page->owner_user_id !== null,
                count: $count,
                movedAt: $movedAt !== null ? CarbonImmutable::parse((string) $movedAt) : null,
            );
        }
    }
}
