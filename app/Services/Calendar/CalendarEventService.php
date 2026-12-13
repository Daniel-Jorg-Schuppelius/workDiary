<?php
/*
 * Created on   : Sun May 25 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : CalendarEventService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Services\Calendar;

use App\Models\Diary\{DiaryEntry, EmergencyAssignment, OnCallShift};
use App\Models\Platform\User;
use App\Services\Calendar\Contracts\CalendarEventSource;
use App\Services\Licensing\ModuleExtensions;
use App\Support\{OrganizationContext, Tz};
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\{Gate, Log};
use Throwable;

class CalendarEventService {
    /** Dieselben Töne wie in der Wochenansicht (`wd-week-entry--*`). */
    private const array STAGE_TONES = ['done' => 'success', 'progress' => 'info', 'open' => 'warning', 'alert' => 'error'];

    /**
     * Termine der Ortstage $start bis $end. `tone` ist der Ton der Statusfarben (info, success, warning, error, accent,
     * neutral), `dialog` öffnet die URL im Dialog statt als Seite.
     *
     * @return list<array{id: string, title: string, start: string, end: string|null, tone: string, url: string|null, dialog?: bool}>
     */
    public function events(
        CarbonInterface $start,
        CarbonInterface $end,
        User $user,
        bool $teamScope = false,
        ?int $filterUserId = null,
    ): array {
        $events = [];
        $gate = Gate::forUser($user);
        [$startUtc, $endUtc] = Tz::dayBounds($start, $end);

        $shifts = OnCallShift::query()
            ->with('user:id,name')
            ->overlapping($startUtc, $endUtc)
            ->where('is_archived', false)
            ->when(! $teamScope, fn($q) => $q->where('user_id', $user->id))
            ->when($teamScope && $filterUserId, fn($q) => $q->where('user_id', $filterUserId))
            ->get();
        foreach ($shifts as $shift) {
            $events[] = [
                'id' => 'shift-' . $shift->id,
                'title' => __('Bereitschaft') . ' · ' . ($shift->user->name ?? '—'),
                'start' => $shift->start_at->toIso8601String(),
                'end' => $shift->end_at->toIso8601String(),
                'tone' => 'info',
                'url' => $gate->allows('update', $shift) ? route('shifts.edit', $shift) : null,
                'dialog' => true,
            ];
        }

        $assignments = EmergencyAssignment::query()
            ->with('user:id,name')
            ->overlapping($startUtc, $endUtc)
            ->where('is_archived', false)
            ->when(! $teamScope, fn($q) => $q->where('user_id', $user->id))
            ->when($teamScope && $filterUserId, fn($q) => $q->where('user_id', $filterUserId))
            ->get();
        foreach ($assignments as $assignment) {
            $events[] = [
                'id' => 'emergency-' . $assignment->id,
                'title' => __('Notdienst') . ' · ' . ($assignment->user->name ?? '—'),
                'start' => $assignment->start_at->toIso8601String(),
                'end' => $assignment->end_at->toIso8601String(),
                'tone' => 'error',
                'url' => $gate->allows('update', $assignment) ? route('assignments.edit', $assignment) : null,
                'dialog' => true,
            ];
        }

        $entries = DiaryEntry::query()
            ->with('user:id,name')
            ->where('is_archived', false)
            ->whereNotNull('start_at')
            ->where(function ($q) use ($startUtc, $endUtc) {
                $q->whereBetween('start_at', [$startUtc, $endUtc])
                    ->orWhere(function ($q2) use ($startUtc, $endUtc) {
                        $q2->whereNotNull('end_at')
                            ->where('start_at', '<', $endUtc)
                            ->where('end_at', '>', $startUtc);
                    });
            })
            ->when(! $teamScope, fn($q) => $q->where('user_id', $user->id))
            ->when($teamScope && $filterUserId, fn($q) => $q->where('user_id', $filterUserId))
            ->get();
        foreach ($entries as $entry) {
            $events[] = [
                'id' => 'entry-' . $entry->id,
                'title' => $entry->title ?: __('Auftragsbucheintrag'),
                'start' => $entry->start_at?->toIso8601String() ?? '',
                'end' => $entry->end_at?->toIso8601String(),
                'tone' => self::STAGE_TONES[$entry->statusStage()] ?? 'neutral',
                'url' => $gate->allows('view', $entry) ? route('diary.show', $entry) : null,
                'dialog' => true,
            ];
        }

        array_push($events, ...$this->moduleEvents($start, $end, $user, $teamScope, $filterUserId));

        return $events;
    }

    /**
     * Termine der Module (MVP-1299) — auch für den persönlichen ICS-Feed; eine
     * fehlerhafte Quelle fällt einzeln aus.
     *
     * @return list<array{id: string, title: string, start: string, end: string|null, tone: string, url: string|null}>
     */
    public function moduleEvents(CarbonInterface $start, CarbonInterface $end, User $user, bool $teamScope = false, ?int $filterUserId = null): array {
        $events = [];
        foreach (app(ModuleExtensions::class)->activeFor(CalendarEventSource::class, OrganizationContext::currentId() ?? $user->organization_id) as $class) {
            try {
                /** @var CalendarEventSource $source */
                $source = app($class);
                array_push($events, ...$source->events($start, $end, $user, $teamScope, $filterUserId));
            } catch (Throwable $e) {
                Log::warning('calendar event source failed', ['source' => $class, 'error' => $e->getMessage()]);
            }
        }

        return $events;
    }
}
