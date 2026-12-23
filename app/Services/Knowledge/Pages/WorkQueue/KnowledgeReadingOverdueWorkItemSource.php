<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : KnowledgeReadingOverdueWorkItemSource.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Knowledge\Pages\WorkQueue;

use App\Enums\WorkQueue\WorkItemCategory;
use App\Models\Knowledge\KnowledgePage;
use App\Models\Platform\{Organization, User};
use App\Services\Knowledge\Pages\KnowledgeReadingService;
use App\Services\Licensing\FeatureFlagResolver;
use App\Services\WorkQueue\Contracts\WorkItemSource;
use App\Services\WorkQueue\Dto\WorkItem;
use Illuminate\Support\Facades\Gate;

/**
 * Eigene überfällige Pflichtlektüre im Arbeitsvorrat (Feature 191, MVP-2077):
 * je Seite, deren Frist abgelaufen ist, ohne dass die Person die freigegebene
 * Fassung bestätigt hat. Die Erinnerung kommt einmal; hier bleibt sie stehen,
 * bis bestätigt ist.
 */
final class KnowledgeReadingOverdueWorkItemSource implements WorkItemSource {
    public const string KEY = 'knowledge_reading_overdue';

    private const string ROUTE = 'knowledge.readings.index';

    public function __construct(
        private readonly KnowledgeReadingService $readings,
        private readonly FeatureFlagResolver $features,
    ) {}

    public function key(): string {
        return self::KEY;
    }

    public function label(): string {
        return (string) __('knowledge_pages.work_queue.reading_overdue');
    }

    public function category(): WorkItemCategory {
        return WorkItemCategory::Reminder;
    }

    public function available(User $viewer): bool {
        return $this->features->routeEnabled(self::ROUTE)
            && Gate::forUser($viewer)->allows('viewAny', KnowledgePage::class);
    }

    public function items(User $viewer, Organization $organization): iterable {
        foreach ($this->readings->openFor($viewer) as $row) {
            if (! $row['overdue']) {
                continue;
            }
            $page = $row['page'];
            yield new WorkItem(
                source: $this->key(),
                key: $page->getMorphClass() . ':' . $page->id . ':' . $page->approved_version . ':overdue',
                title: (string) __('knowledge_pages.work_queue.reading_overdue_item', ['title' => $page->title]),
                url: route('knowledge.pages.show', $page),
                detail: $page->space?->title,
                dueAt: $row['due_on'],
                personal: true,
            );
        }
    }
}
