<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : OrderStackWorkItemSource.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Diary\Distribution;

use App\Enums\User\Permission;
use App\Enums\WorkQueue\WorkItemCategory;
use App\Models\Platform\{Organization, User};
use App\Services\WorkQueue\Contracts\WorkItemSource;
use App\Services\WorkQueue\Dto\WorkItem;
use Carbon\CarbonImmutable;

/**
 * Stapel „Zu vergeben“ im Arbeitsvorrat (Feature 212, MVP-2053): ein
 * gebündelter Vorgang mit der Zahl der Aufträge, die die Person nehmen darf,
 * und der frühesten Frist darunter.
 */
final class OrderStackWorkItemSource implements WorkItemSource {
    public function __construct(private readonly OrderStack $stack) {}

    public function key(): string {
        return 'order_stack';
    }

    public function label(): string {
        return (string) __('order_stack.work_queue.label');
    }

    public function category(): WorkItemCategory {
        return WorkItemCategory::Task;
    }

    public function available(User $viewer): bool {
        return $viewer->can(Permission::OrderDistributionTake->value);
    }

    public function items(User $viewer, Organization $organization): iterable {
        if (! $this->stack->availableFor($viewer, $organization)) {
            return;
        }
        $counts = $this->stack->counts($viewer, $organization);
        if ($counts['total'] === 0) {
            return;
        }
        $first = $this->stack->query($viewer, $organization)->first(['diary_entries.id', 'diary_entries.due_date', 'diary_entries.window_end_date']);
        $deadline = $first !== null ? ($first->due_date ?? $first->window_end_date) : null;

        yield new WorkItem(
            source: $this->key(),
            key: $this->key() . ':' . $organization->id,
            title: trans_choice('order_stack.work_queue.title', $counts['total'], ['count' => $counts['total']]),
            url: route('diary.stack.index'),
            detail: trans_choice('order_stack.work_queue.detail', $counts['ready'], ['count' => $counts['ready']]),
            dueAt: $deadline !== null ? CarbonImmutable::instance($deadline) : null,
            count: $counts['total'],
        );
    }
}
