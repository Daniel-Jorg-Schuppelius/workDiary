<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ReturnSummary.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Delegation\Handover;

use App\Models\Delegation\WorkDelegation;
use App\Models\Diary\DiaryEntry;
use App\Models\Platform\{Organization, User};
use App\Services\Timeline\SinceVisit\{SinceLastVisit, SinceVisitGroup};
use App\Support\Query\DateRange;
use App\Support\Tz;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

/**
 * „Während Sie weg waren“ (Feature 202, MVP-2056): nach dem Ende einer
 * Vertretung einmal für die zurückkehrende Person — was an ihren Aufträgen
 * seit Beginn der Vertretung geschehen ist, je Vorgang gruppiert, aus
 * Aktivitäts-Feed und Journalen ({@see SinceLastVisit::groupsSince()}). Nur,
 * was sie selbst sehen darf; eigene Schritte fehlen wie in „Neu seit“.
 */
final class ReturnSummary {
    public const int ORDER_LIMIT = 100;

    public const int PER_SUBJECT = 5;

    public function __construct(private readonly SinceLastVisit $since) {}

    /** Jüngste beendete, noch nicht gesehene Vertretung der Person, die tatsächlich gelaufen ist. */
    public function pendingFor(User $user): ?WorkDelegation {
        $organization = $user->organization;
        $today = Tz::today($organization instanceof Organization ? $organization : null);
        $candidates = WorkDelegation::query()
            ->where('organization_id', (int) $user->organization_id)
            ->where('represented_user_id', (int) $user->id)
            ->whereNull('return_seen_at')
            ->where('valid_from', '<', DateRange::dayAfter($today))
            ->where(static fn (Builder $q) => $q->whereNotNull('ended_at')->orWhere('valid_until', '<', DateRange::day($today)))
            ->orderByDesc('valid_from')
            ->limit(5)
            ->get();

        foreach ($candidates as $delegation) {
            // Vor dem Beginn beendet: es gab keine Abwesenheit mit Vertretung.
            if ($delegation->ended_at !== null && Tz::day($delegation->ended_at, $organization instanceof Organization ? $organization : null)->lessThan($delegation->valid_from->copy()->startOfDay())) {
                continue;
            }

            return $delegation;
        }

        return null;
    }

    /** Alle offenen Rückkehr-Hinweise der Person gelten als gesehen. */
    public function markSeen(User $user): void {
        $organization = $user->organization;
        $today = Tz::today($organization instanceof Organization ? $organization : null);
        WorkDelegation::query()
            ->where('organization_id', (int) $user->organization_id)
            ->where('represented_user_id', (int) $user->id)
            ->whereNull('return_seen_at')
            ->where(static fn (Builder $q) => $q->whereNotNull('ended_at')->orWhere('valid_until', '<', DateRange::day($today)))
            ->get()
            ->each(static fn (WorkDelegation $d) => $d->update(['return_seen_at' => now()]));
    }

    /**
     * @return array{since: CarbonImmutable, subjects: list<array{title: string, url: string, context: ?string, status_label: string, status_tone: string, groups: list<SinceVisitGroup>}>}
     */
    public function report(WorkDelegation $delegation, User $viewer): array {
        $organization = Organization::query()->findOrFail((int) $delegation->organization_id);
        [$since] = Tz::dayBounds($delegation->valid_from->toDateString(), $delegation->valid_from->toDateString(), $organization);
        $gate = Gate::forUser($viewer);

        $orders = DiaryEntry::query()
            ->where('organization_id', $organization->id)
            ->where('assigned_user_id', $viewer->id)
            ->notArchived()
            ->where(static fn (Builder $q) => $q->whereIn('status', DiaryEntry::openStatusValues())->orWhere('updated_at', '>=', $since))
            ->with('customer:id,name')
            ->orderByDesc('updated_at')
            ->limit(self::ORDER_LIMIT)
            ->get();

        $subjects = [];
        foreach ($orders as $order) {
            if (! $gate->allows('view', $order)) {
                continue;
            }
            $groups = $this->since->groupsSince($order, $viewer, $since, self::PER_SUBJECT);
            if ($groups === []) {
                continue;
            }
            $subjects[] = [
                'title' => $order->title !== null && $order->title !== '' ? $order->title : (string) __('work-queue.item.entry_untitled'),
                'url' => route('diary.show', $order),
                'context' => $order->customer?->name,
                'status_label' => $order->status->label(),
                'status_tone' => $order->status->tone(),
                'groups' => $groups,
            ];
        }

        return ['since' => $since, 'subjects' => $subjects];
    }
}
