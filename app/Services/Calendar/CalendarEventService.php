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

use App\Enums\Calendar\CalendarShareLevel;
use App\Models\Calendar\Event;
use App\Models\Diary\{DiaryEntry, EmergencyAssignment, OnCallShift};
use App\Models\Platform\User;
use App\Services\Calendar\Contracts\CalendarEventSource;
use App\Services\Calendar\Sharing\CalendarAccess;
use App\Services\Licensing\ModuleExtensions;
use App\Support\{OrganizationContext, Tz};
use Carbon\{CarbonImmutable, CarbonInterface};
use Illuminate\Support\Facades\{Gate, Log};
use Throwable;

/**
 * Was der Kalender zeigt, in Ebenen (Feature 209, MVP-2084): eigene Termine,
 * Dienste (Bereitschaft, Notdienst, Auftragsbuch), Fristen der Module und je
 * Freigabe der Kalender einer anderen Person. Bei „nur Verfügbarkeit“ und bei
 * privaten Terminen anderer steht nur „belegt“ ohne Titel und ohne Link.
 */
class CalendarEventService {
    public const string LAYER_OWN = 'own';

    public const string LAYER_DUTY = 'duty';

    public const string LAYER_MODULES = 'modules';

    /** Präfix der Ebene einer Freigabe; dahinter die Sqid der freigebenden Person. */
    public const string LAYER_SHARED_PREFIX = 'shared-';

    /** Dieselben Töne wie in der Wochenansicht (`wd-week-entry--*`). */
    private const array STAGE_TONES = ['done' => 'success', 'progress' => 'info', 'open' => 'warning', 'alert' => 'error'];

    public function __construct(private readonly CalendarAccess $access) {}

    /**
     * Termine der Ortstage $start bis $end. `tone` ist der Ton der Statusfarben (info, success, warning, error, accent,
     * primary, neutral), `dialog` öffnet die URL im Dialog statt als Seite. Ganztägige Termine tragen nur ein Datum, ihr Ende
     * ist exklusiv.
     *
     * @param list<string>|null $layers gezeigte Ebenen; null = alle
     * @return list<array{id: string, title: string, start: string, end: string|null, tone: string, url: string|null, dialog?: bool, feed?: bool}>
     */
    public function events(
        CarbonInterface $start,
        CarbonInterface $end,
        User $user,
        bool $teamScope = false,
        ?int $filterUserId = null,
        ?array $layers = null,
    ): array {
        $shows = static fn (string $layer): bool => $layers === null || in_array($layer, $layers, true);
        $events = $this->calendarEvents($start, $end, $user, $layers);
        if ($shows(self::LAYER_DUTY)) {
            array_push($events, ...$this->dutyEvents($start, $end, $user, $teamScope, $filterUserId));
        }
        if ($shows(self::LAYER_MODULES)) {
            array_push($events, ...$this->moduleEvents($start, $end, $user, $teamScope, $filterUserId));
        }

        return $events;
    }

    /**
     * Freigegebene Kalender, die $user einblenden kann: Ebenen-Schlüssel → Person und Stufe.
     *
     * @return array<string, array{user: User, level: CalendarShareLevel}>
     */
    public function sharedLayers(User $user): array {
        $levels = $this->access->sharesFor($user);
        if ($levels === []) {
            return [];
        }
        $layers = [];
        foreach (User::query()->whereKey(array_keys($levels))->whereNull('deactivated_at')->orderBy('name')->get() as $owner) {
            $layers[self::LAYER_SHARED_PREFIX . $owner->sqid] = ['user' => $owner, 'level' => $levels[(int) $owner->id]];
        }

        return $layers;
    }

    /**
     * Termine ({@see Event}) im eigenen und in freigegebenen Kalendern. Ein Termin steht nur einmal da,
     * mit dem weitesten Einblick, den $user hat.
     *
     * @param list<string>|null $layers
     * @return list<array{id: string, title: string, start: string, end: string|null, tone: string, url: string|null, dialog?: bool}>
     */
    private function calendarEvents(CarbonInterface $start, CarbonInterface $end, User $user, ?array $layers): array {
        $calendars = [];
        if ($layers === null || in_array(self::LAYER_OWN, $layers, true)) {
            $calendars[(int) $user->id] = null;
        }
        foreach ($this->sharedLayers($user) as $key => $layer) {
            if ($layers === null || in_array($key, $layers, true)) {
                $calendars[(int) $layer['user']->id] = $layer;
            }
        }
        if ($calendars === []) {
            return [];
        }

        $candidates = Event::query()
            ->inCalendarOf(array_keys($calendars))
            ->onDays(CarbonImmutable::instance($start), CarbonImmutable::instance($end))
            ->whereNull('cancelled_at')
            ->with(['participants' => fn ($q) => $q->select('users.id')])
            ->orderBy('started_at')
            ->get();

        $items = [];
        foreach ($candidates as $event) {
            $mine = $this->access->isOwnerOrParticipant($user, $event);
            $owners = $this->access->calendarOwners($event, array_keys($calendars));
            $detailed = $mine || (! $event->isPrivate() && array_filter(
                $owners,
                static fn (int $owner): bool => ($calendars[$owner]['level'] ?? null)?->covers(CalendarShareLevel::Read) === true,
            ) !== []);

            if ($detailed) {
                $items[] = [
                    'id' => 'event-' . $event->sqid,
                    'title' => (string) $event->title,
                    ...$this->span($event),
                    'tone' => $mine ? 'primary' : 'neutral',
                    'url' => route('calendar.appointments.show', $event),
                    'dialog' => true,
                ];

                continue;
            }

            $owner = $calendars[$owners[0] ?? 0]['user'] ?? null;
            $items[] = [
                'id' => 'busy-' . $event->sqid,
                'title' => $owner instanceof User ? __('calendar_sharing.busy_of', ['name' => $owner->name]) : __('calendar_sharing.busy'),
                ...$this->span($event),
                'tone' => 'neutral',
                'url' => null,
            ];
        }

        return $items;
    }

    /**
     * Beginn und Ende für den Kalender: ganztägig als Datum der Termin-Zeitzone mit exklusivem Ende, sonst ISO in UTC.
     *
     * @return array{start: string, end: string}
     */
    private function span(Event $event): array {
        if (! $event->is_all_day) {
            return ['start' => $event->started_at->toIso8601String(), 'end' => $event->ended_at->toIso8601String()];
        }
        $zone = Tz::isValid($event->timezone) && $event->timezone !== 'UTC' ? (string) $event->timezone : Tz::current();

        return [
            'start' => $event->started_at->copy()->setTimezone($zone)->toDateString(),
            'end' => $event->ended_at->copy()->setTimezone($zone)->addDay()->toDateString(),
        ];
    }

    /**
     * Bereitschaft, Notdienst und Auftragsbuch wie bisher.
     *
     * @return list<array{id: string, title: string, start: string, end: string|null, tone: string, url: string|null, dialog?: bool}>
     */
    private function dutyEvents(CarbonInterface $start, CarbonInterface $end, User $user, bool $teamScope, ?int $filterUserId): array {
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

        return $events;
    }

    /**
     * Termine der Module (MVP-1299) — auch für den persönlichen ICS-Feed; eine
     * fehlerhafte Quelle fällt einzeln aus.
     *
     * @return list<array{id: string, title: string, start: string, end: string|null, tone: string, url: string|null, feed?: bool}>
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
