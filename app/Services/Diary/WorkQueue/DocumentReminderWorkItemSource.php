<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : DocumentReminderWorkItemSource.php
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
use App\Settings\SettingsRegistry;
use App\Support\Tz;
use Illuminate\Support\Facades\Gate;

/**
 * Erinnerungsvorschlag (Feature 211, MVP-2051): wartende Aufträge ohne
 * Antwort, deren letzter Kontakt `orders.reminder_after_days` Ortstage
 * zurückliegt. Nur ein Vorschlag — erinnert wird per Klick.
 */
final class DocumentReminderWorkItemSource implements DelegableWork, WorkItemSource {
    public const string SETTING = 'orders.reminder_after_days';

    public function __construct(
        private readonly WaitingForCustomer $waiting,
        private readonly SettingsRegistry $settings,
    ) {}

    public function key(): string {
        return 'order_document_reminder';
    }

    public function label(): string {
        return (string) __('work-queue.source.order_document_reminder');
    }

    public function category(): WorkItemCategory {
        return WorkItemCategory::Reminder;
    }

    public function available(User $viewer): bool {
        return true;
    }

    public function items(User $viewer, Organization $organization): iterable {
        $after = max(1, (int) $this->settings->effective(self::SETTING, $organization)->value);
        $today = Tz::today($organization);
        $gate = Gate::forUser($viewer);
        $orders = $this->waiting->query((int) $organization->id, (int) $viewer->id)
            ->withoutParkedAway($today)
            ->with('customer:id,name')
            ->get();

        foreach ($this->waiting->rows($orders, $organization) as $row) {
            $entry = $row['entry'];
            $last = $row['last_contact_at'] ?? $row['since'];
            if ($row['answered'] || $last === null || $entry->customer_id === null || ! $gate->allows('view', $entry)) {
                continue;
            }
            $quiet = (int) Tz::day($last, $organization)->diffInDays($today);
            if ($quiet < $after) {
                continue;
            }
            yield new WorkItem(
                source: $this->key(),
                key: $entry->getMorphClass() . ':' . $entry->id,
                title: (string) __('work-queue.item.order_document_reminder', ['title' => $entry->title !== null && $entry->title !== '' ? $entry->title : '#' . $entry->id, 'days' => $quiet]),
                url: route('diary.waiting', ['customer' => $entry->customer?->sqid]),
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
