<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : CommunicationFollowupWorkItemSource.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Communication\WorkQueue;

use App\Enums\User\Permission;
use App\Enums\WorkQueue\WorkItemCategory;
use App\Models\Communication\CommunicationNote;
use App\Models\Platform\{Organization, User};
use App\Services\WorkQueue\Contracts\WorkItemSource;
use App\Services\WorkQueue\Dto\WorkItem;
use App\Support\Tz;
use Carbon\CarbonImmutable;
use CommonToolkit\Helper\Data\StringHelper;
use Illuminate\Support\Facades\Gate;

/**
 * Wiedervorlagen aus Notizen (MVP-2087), für die der Nutzer zuständig ist:
 * eingetragen oder, ohne Eintrag, als Verfasser. Einziger Erinnerungsweg
 * privater Notizen — der Frist-Scan stellt sie bewusst nicht zu.
 */
final class CommunicationFollowupWorkItemSource implements WorkItemSource {
    private const int LIMIT = 200;

    public function key(): string {
        return 'communication_followup';
    }

    public function label(): string {
        return (string) __('communication.work_queue.source');
    }

    public function category(): WorkItemCategory {
        return WorkItemCategory::Reminder;
    }

    public function available(User $viewer): bool {
        return $viewer->can(Permission::CommunicationViewAny->value);
    }

    public function items(User $viewer, Organization $organization): iterable {
        $gate = Gate::forUser($viewer);
        $notes = CommunicationNote::query()
            ->where('organization_id', $organization->id)
            ->openFollowUps()
            ->where(static fn ($q) => $q->where('next_action_user_id', $viewer->id)
                ->orWhere(static fn ($own) => $own->whereNull('next_action_user_id')->where('created_by_user_id', $viewer->id)))
            ->visibleTo($viewer)
            ->orderByRaw('next_action_due_at is null')
            ->orderBy('next_action_due_at')
            ->limit(self::LIMIT)
            ->get();

        foreach ($notes as $note) {
            if (! $gate->allows('view', $note)) {
                continue;
            }
            yield new WorkItem(
                source: $this->key(),
                key: $note->getMorphClass() . ':' . $note->id,
                title: StringHelper::truncate((string) $note->next_action, 80, '…'),
                url: route('communication-notes.index', ['note' => $note->sqid, 'open_followups' => 1]),
                detail: $note->isPrivate() ? (string) __('communication.work_queue.private') : $note->notableKindLabel(),
                dueAt: $note->next_action_due_at !== null ? CarbonImmutable::instance($note->next_action_due_at)->setTimezone(Tz::current()) : null,
                personal: true,
            );
        }
    }
}
