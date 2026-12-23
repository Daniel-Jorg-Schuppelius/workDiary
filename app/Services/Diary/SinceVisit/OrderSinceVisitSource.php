<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : OrderSinceVisitSource.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Diary\SinceVisit;

use App\Models\Customer\Customer;
use App\Models\Diary\DiaryEntry;
use App\Models\Platform\User;
use App\Services\Timeline\Contracts\SinceVisitSource;
use App\Services\Timeline\SinceVisit\SinceVisitGroup;
use App\Services\Timeline\TimelineItem;
use App\Support\EntityUrl;
use Carbon\{CarbonImmutable, CarbonInterface};
use CommonToolkit\Helper\Data\StringHelper;
use Illuminate\Database\Eloquent\{Builder, Model};

/**
 * „Neu seit“ am Kunden: neue und abgeschlossene Aufträge (Feature 213). Nur
 * Aufträge, die die Person öffnen darf ({@see DiaryEntry::scopeVisibleInBulkTo()}),
 * eigene neue Aufträge nicht.
 */
final class OrderSinceVisitSource implements SinceVisitSource {
    public function supports(Model $subject): bool {
        return $subject instanceof Customer;
    }

    public function groups(Model $subject, User $viewer, CarbonImmutable $since, int $limit): array {
        if (! $subject instanceof Customer) {
            return [];
        }
        $created = $this->base($subject, $viewer)->where('created_at', '>', $since)->where('user_id', '!=', $viewer->id);
        $completed = $this->base($subject, $viewer)->where('completed_at', '>', $since)->where('created_at', '<=', $since);

        $items = [];
        foreach ((clone $created)->with('user:id,name')->latest('created_at')->latest('id')->limit($limit)->get() as $entry) {
            $items[] = $this->item($entry, 'created', 'add_task', $entry->created_at, $entry->user?->name);
        }
        foreach ((clone $completed)->latest('completed_at')->latest('id')->limit($limit)->get() as $entry) {
            $items[] = $this->item($entry, 'completed', 'task_alt', $entry->completed_at, null);
        }
        usort($items, static fn (TimelineItem $a, TimelineItem $b): int => ($b->occurredAt?->getTimestamp() ?? 0) <=> ($a->occurredAt?->getTimestamp() ?? 0));

        return [new SinceVisitGroup('orders', (string) __('since_visit.group.orders'), 'assignment', 10, array_slice($items, 0, $limit), $created->count() + $completed->count())];
    }

    /** @return Builder<DiaryEntry> */
    private function base(Customer $customer, User $viewer): Builder {
        return DiaryEntry::query()
            ->where('organization_id', $customer->organization_id)
            ->where('customer_id', $customer->id)
            ->visibleInBulkTo($viewer);
    }

    private function item(DiaryEntry $entry, string $what, string $icon, ?CarbonInterface $at, ?string $actor): TimelineItem {
        $label = $entry->title !== null && $entry->title !== ''
            ? $entry->title
            : ($entry->content !== null && $entry->content !== '' ? StringHelper::truncate($entry->content, 60) : '#' . $entry->id);

        return new TimelineItem(
            id: 'order-' . $what . ':' . $entry->id,
            type: 'order',
            icon: $icon,
            occurredAt: $at,
            actor: $actor,
            title: (string) __('since_visit.order.' . $what, ['order' => $label]),
            url: EntityUrl::for($entry),
        );
    }
}
