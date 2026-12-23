<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ParkedOrderDueWorkItemSource.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Diary\WorkQueue;

use App\Enums\WorkQueue\WorkItemCategory;
use App\Models\Diary\DiaryEntry;
use App\Models\Platform\{Organization, User};
use App\Services\Delegation\Contracts\DelegableWork;
use App\Services\WorkQueue\Contracts\WorkItemSource;
use App\Services\WorkQueue\Dto\WorkItem;
use App\Support\Tz;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

/**
 * „Wiedervorlage fällig“ (Feature 210, MVP-2046): geparkte Aufträge, deren
 * Tag erreicht oder deren Unterlage eingegangen ist — für die zuständige
 * Person, ohne Zuständige für die anlegende.
 */
final class ParkedOrderDueWorkItemSource implements DelegableWork, WorkItemSource {
    public function key(): string {
        return 'order_park_due';
    }

    public function label(): string {
        return (string) __('work-queue.source.order_park_due');
    }

    public function category(): WorkItemCategory {
        return WorkItemCategory::Reminder;
    }

    public function available(User $viewer): bool {
        return true;
    }

    public function items(User $viewer, Organization $organization): iterable {
        $gate = Gate::forUser($viewer);
        $entries = self::responsible(DiaryEntry::query(), $viewer, (int) $organization->id)
            ->notArchived()
            ->parkDue(Tz::today($organization))
            ->with('customer:id,name')
            ->orderBy('parked_until')
            ->get();

        foreach ($entries as $entry) {
            if (! $gate->allows('view', $entry)) {
                continue;
            }
            yield new WorkItem(
                source: $this->key(),
                key: $entry->getMorphClass() . ':' . $entry->id,
                title: (string) __('work-queue.item.order_park_due', ['title' => $entry->title !== null && $entry->title !== '' ? $entry->title : '#' . $entry->id]),
                url: route('diary.show', $entry),
                detail: implode(' · ', array_filter([$entry->customer?->name, $entry->park_reason?->label()])),
                dueAt: $entry->parked_until !== null ? CarbonImmutable::instance($entry->parked_until) : null,
                personal: true,
            );
        }
    }

    /**
     * Zuständig: zugewiesen, ohne Zuweisung die anlegende Person.
     *
     * @param Builder<DiaryEntry> $query
     *
     * @return Builder<DiaryEntry>
     */
    public static function responsible(Builder $query, User $viewer, int $organizationId): Builder {
        return $query->where('diary_entries.organization_id', $organizationId)
            ->where(static fn (Builder $q) => $q->where('diary_entries.assigned_user_id', $viewer->id)
                ->orWhere(static fn (Builder $own) => $own->whereNull('diary_entries.assigned_user_id')->where('diary_entries.user_id', $viewer->id)));
    }

    /** Vertretung (Feature 202): Anzahl für den Vertretungsdialog, nie Inhalte. */
    public function count(User $user): int {
        $organization = Organization::query()->find((int) $user->organization_id);

        return $organization instanceof Organization ? iterator_count($this->items($user, $organization)) : 0;
    }
}
