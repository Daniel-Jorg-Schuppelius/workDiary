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

use App\Enums\Communication\CommunicationVisibility;
use App\Enums\User\Permission;
use App\Enums\WorkQueue\WorkItemCategory;
use App\Models\Communication\CommunicationNote;
use App\Models\Platform\{Organization, User};
use App\Services\Delegation\Contracts\DelegableWork;
use App\Services\WorkQueue\Contracts\WorkItemSource;
use App\Services\WorkQueue\Dto\WorkItem;
use App\Support\Tz;
use Carbon\CarbonImmutable;
use CommonToolkit\Helper\Data\StringHelper;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

/**
 * Wiedervorlagen aus Notizen (MVP-2087), für die der Nutzer zuständig ist:
 * eingetragen oder, ohne Eintrag, als Verfasser. Einziger Erinnerungsweg
 * privater Notizen — der Frist-Scan stellt sie bewusst nicht zu.
 *
 * Zugleich delegierbare Arbeit (MVP-2105): Rückrufbitten landen während einer
 * Vertretung bei der Vertretung. Private Notizen gehören allein der
 * Verfasserin, vertrauliche gibt ein Recht frei statt der Zuweisung — beide
 * bleiben bei der vertretenen Person und zählen nicht mit.
 */
final class CommunicationFollowupWorkItemSource implements DelegableWork, WorkItemSource {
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
        $notes = $this->responsible($viewer, (int) $organization->id)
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
                delegable: ! $note->isPrivate() && ! $note->confidential,
            );
        }
    }

    public function count(User $user): int {
        return $this->responsible($user, (int) $user->organization_id)
            ->where('visibility', '!=', CommunicationVisibility::Private->value)
            ->where('confidential', false)
            ->count();
    }

    /** @return Builder<CommunicationNote> offene Wiedervorlagen, für die $user zuständig ist und die er sieht */
    private function responsible(User $user, int $organizationId): Builder {
        return CommunicationNote::query()
            ->where('organization_id', $organizationId)
            ->openFollowUps()
            ->where(static fn ($q) => $q->where('next_action_user_id', $user->id)
                ->orWhere(static fn ($own) => $own->whereNull('next_action_user_id')->where('created_by_user_id', $user->id)))
            ->visibleTo($user);
    }
}
