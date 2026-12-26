<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : CustomerAnsweredWorkItemSource.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Diary\WorkQueue;

use App\Enums\WorkQueue\WorkItemCategory;
use App\Models\Platform\{Organization, User};
use App\Services\Delegation\Contracts\DelegableWork;
use App\Services\Diary\Documents\WaitingForCustomer;
use App\Services\WorkQueue\Contracts\WorkItemSource;
use App\Services\WorkQueue\Dto\WorkItem;
use App\Support\Tz;
use Illuminate\Support\Facades\Gate;

/**
 * „Wartet auf Kunde – Antwort da“ (Feature 211, MVP-2050): wartende Aufträge
 * der Person, bei denen seit dem letzten Kontakt etwas vom Kunden kam.
 */
final class CustomerAnsweredWorkItemSource implements DelegableWork, WorkItemSource {
    public function __construct(private readonly WaitingForCustomer $waiting) {}

    public function key(): string {
        return 'order_customer_answered';
    }

    public function label(): string {
        return (string) __('work-queue.source.order_customer_answered');
    }

    public function category(): WorkItemCategory {
        return WorkItemCategory::Inbox;
    }

    public function available(User $viewer): bool {
        return true;
    }

    public function items(User $viewer, Organization $organization): iterable {
        $gate = Gate::forUser($viewer);
        $orders = $this->waiting->query((int) $organization->id, (int) $viewer->id)
            ->withoutParkedAway(Tz::today($organization))
            ->with('customer:id,name')
            ->get();

        foreach ($this->waiting->rows($orders, $organization) as $row) {
            $entry = $row['entry'];
            if (! $row['answered'] || ! $gate->allows('view', $entry)) {
                continue;
            }
            yield new WorkItem(
                source: $this->key(),
                key: $entry->getMorphClass() . ':' . $entry->id,
                title: (string) __('work-queue.item.order_customer_answered', ['title' => $entry->title !== null && $entry->title !== '' ? $entry->title : '#' . $entry->id]),
                url: route('diary.show', $entry),
                detail: $entry->customer?->name,
                personal: true,
            );
        }
    }

    /** Vertretung (Feature 202): Anzahl für den Vertretungsdialog, nie Inhalte. */
    public function count(User $user): int {
        $organization = Organization::query()->find((int) $user->organization_id);

        return $organization instanceof Organization ? iterator_count($this->items($user, $organization)) : 0;
    }
}
