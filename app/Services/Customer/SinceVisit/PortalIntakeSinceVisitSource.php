<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PortalIntakeSinceVisitSource.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Customer\SinceVisit;

use App\Enums\Customer\IntakeMessageKind;
use App\Models\Customer\{Customer, CustomerIntake, CustomerIntakeMessage};
use App\Models\Platform\User;
use App\Services\Timeline\Contracts\SinceVisitSource;
use App\Services\Timeline\SinceVisit\SinceVisitGroup;
use App\Services\Timeline\TimelineItem;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

/** „Neu seit“: Eingänge und Antworten aus dem Kundenportal (Feature 213), mit dem Leserecht der Kundeneingänge. */
final class PortalIntakeSinceVisitSource implements SinceVisitSource {
    public function supports(Model $subject): bool {
        return $subject instanceof Customer;
    }

    public function groups(Model $subject, User $viewer, CarbonImmutable $since, int $limit): array {
        if (! $subject instanceof Customer || ! Gate::forUser($viewer)->allows('viewAny', CustomerIntake::class)) {
            return [];
        }
        $intakes = CustomerIntake::query()
            ->where('organization_id', $subject->organization_id)
            ->where('customer_id', $subject->id)
            ->where('created_at', '>', $since);
        $replies = CustomerIntakeMessage::query()
            ->where('organization_id', $subject->organization_id)
            ->where('kind', IntakeMessageKind::Reply->value)
            ->where('created_at', '>', $since)
            ->whereIn('customer_intake_id', CustomerIntake::query()->where('customer_id', $subject->id)->select('id'));

        $items = [];
        foreach ((clone $intakes)->with('submitter:id,name')->latest('created_at')->latest('id')->limit($limit)->get() as $intake) {
            $items[] = new TimelineItem(
                id: 'intake:' . $intake->id,
                type: 'portal',
                icon: 'move_to_inbox',
                occurredAt: $intake->created_at,
                actor: $intake->submitter?->name,
                title: $intake->number . ' · ' . $intake->subject,
                url: route('customer-intakes.show', $intake),
            );
        }
        foreach ((clone $replies)->with(['author:id,name', 'intake:id,number,subject'])->latest('created_at')->latest('id')->limit($limit)->get() as $reply) {
            $items[] = new TimelineItem(
                id: 'intake-reply:' . $reply->id,
                type: 'portal',
                icon: 'reply',
                occurredAt: $reply->created_at,
                actor: $reply->author?->name,
                title: (string) __('since_visit.portal_reply', ['intake' => $reply->intake->number ?? '']),
                url: $reply->intake !== null ? route('customer-intakes.show', $reply->intake) : null,
            );
        }
        usort($items, static fn (TimelineItem $a, TimelineItem $b): int => ($b->occurredAt?->getTimestamp() ?? 0) <=> ($a->occurredAt?->getTimestamp() ?? 0));

        return [new SinceVisitGroup('portal', (string) __('since_visit.group.portal'), 'move_to_inbox', 50, array_slice($items, 0, $limit), $intakes->count() + $replies->count())];
    }
}
