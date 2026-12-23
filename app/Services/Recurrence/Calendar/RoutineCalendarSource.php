<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : RoutineCalendarSource.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Recurrence\Calendar;

use App\Enums\User\Permission;
use App\Models\Platform\{Organization, User};
use App\Models\Project\RecurrenceRule;
use App\Services\Calendar\Contracts\CalendarEventSource;
use App\Services\Recurrence\RecurrenceGenerator;
use App\Support\{OrganizationContext, Tz};
use Carbon\{CarbonImmutable, CarbonInterface};
use Illuminate\Support\Facades\Gate;

/**
 * Geplante Termine aktiver Routinen im Kalender (Feature 210, MVP-2048):
 * nur, was noch nicht erzeugt ist — erzeugte Aufträge stehen schon als
 * Aufträge im Kalender. Sichtbar für alle, die Routinen pflegen.
 */
final class RoutineCalendarSource implements CalendarEventSource {
    private const string TONE = 'info';

    public function __construct(private readonly RecurrenceGenerator $generator) {}

    public function events(CarbonInterface $start, CarbonInterface $end, User $user, bool $teamScope, ?int $filterUserId): array {
        if (! Gate::forUser($user)->allows(Permission::OrderRoutinesManage->value)) {
            return [];
        }
        $organization = OrganizationContext::current() ?? Organization::query()->find($user->organization_id);
        if (! $organization instanceof Organization) {
            return [];
        }

        $today = Tz::today($organization);
        $from = CarbonImmutable::instance($start)->startOfDay();
        $from = $from->lessThan($today) ? $today : $from;
        $to = CarbonImmutable::instance($end)->startOfDay();
        if ($from->greaterThan($to)) {
            return [];
        }

        $routines = RecurrenceRule::query()
            ->where('organization_id', $organization->id)
            ->routines()
            ->where('is_active', true)
            ->when($teamScope && $filterUserId !== null, static fn ($q) => $q->where('assigned_user_id', $filterUserId))
            ->orderBy('name')
            ->get();

        $events = [];
        foreach ($routines as $routine) {
            $generatedUntil = $routine->last_generated_until !== null ? CarbonImmutable::parse($routine->last_generated_until)->startOfDay() : null;
            foreach ($this->generator->occurrencesWithin($routine, $from, $to) as $date) {
                if ($generatedUntil !== null && ! $date->greaterThan($generatedUntil)) {
                    continue;
                }
                $events[] = [
                    'id' => 'routine-' . $routine->id . '-' . $date->toDateString(),
                    'title' => __('order_routines.calendar.title', ['name' => $routine->name]),
                    'start' => $date->toDateString(),
                    'end' => null,
                    'tone' => self::TONE,
                    'url' => route('diary.routines.preview', ['routine' => $routine, 'on' => $date->toDateString()]),
                ];
            }
        }

        return $events;
    }
}
