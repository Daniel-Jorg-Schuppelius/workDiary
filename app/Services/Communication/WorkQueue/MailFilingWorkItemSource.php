<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailFilingWorkItemSource.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Communication\WorkQueue;

use App\Enums\WorkQueue\WorkItemCategory;
use App\Models\Communication\MailFiling;
use App\Models\Platform\{Organization, User};
use App\Services\WorkQueue\Contracts\WorkItemSource;
use App\Services\WorkQueue\Dto\WorkItem;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Gate;

/**
 * Automatisch abgelegte Mails (Feature 215, MVP-2061) bei der Person, an die
 * die Ablage ging, bis sie sie als gesehen markiert oder jemand sie zurücknimmt.
 */
final class MailFilingWorkItemSource implements WorkItemSource {
    private const int LIMIT = 200;

    public function key(): string {
        return 'mail_filing';
    }

    public function label(): string {
        return (string) __('mail_filing.work_queue.source');
    }

    public function category(): WorkItemCategory {
        return WorkItemCategory::Inbox;
    }

    public function available(User $viewer): bool {
        return true;
    }

    public function items(User $viewer, Organization $organization): iterable {
        $gate = Gate::forUser($viewer);
        $filings = MailFiling::query()
            ->where('organization_id', $organization->id)
            ->where('recipient_user_id', $viewer->id)
            ->awaitingReview()
            ->with(['order', 'customer:id,name'])
            ->orderByDesc('filed_at')
            ->limit(self::LIMIT)
            ->get();

        foreach ($filings as $filing) {
            if ($filing->order === null || ! $gate->allows('view', $filing->order)) {
                continue;
            }
            yield new WorkItem(
                source: $this->key(),
                key: $filing->getMorphClass() . ':' . $filing->id,
                title: (string) __('mail_filing.work_queue.item', ['subject' => $filing->subject ?? '—', 'order' => $filing->order->title ?: '#' . $filing->order->id]),
                url: route('mail-filings.index', ['filing' => $filing->sqid]),
                detail: $filing->customer?->name,
                personal: true,
                movedAt: CarbonImmutable::instance($filing->filed_at),
            );
        }
    }
}
