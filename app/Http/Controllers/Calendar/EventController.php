<?php
/*
 * Created on   : Thu May 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : EventController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Http\Controllers\Calendar;

use App\Enums\Event\{EventStatus, EventType, EventVisibility, ParticipantRole, ParticipantStatus};
use App\Http\Controllers\Concerns\{ParsesIndexQuery, ResolvesGlobalDateRange};
use App\Http\Controllers\Controller;
use App\Models\Calendar\{Event, EventCategory};
use App\Models\Customer\Customer;
use App\Models\Facility\Room;
use App\Models\Platform\User;
use App\Services\Calendar\{CalendarPeriods, HolidayService};
use App\Services\Event\EventService;
use App\Support\ErrorText;
use App\Support\{LookupCache, Sqid, Tz};
use Carbon\CarbonImmutable;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\{Auth, Gate};
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;

class EventController extends Controller {
    use ParsesIndexQuery;
    use ResolvesGlobalDateRange;

    private const array ALLOWED_SORTS = ['title', 'event_type', 'started_at', 'status'];

    public function __construct(
        private readonly EventService $events,
    ) {}

    // ── Index / Calendar ────────────────────────────────────────────────────

    public function index(Request $request): View {
        Gate::authorize('viewAny', Event::class);
        /** @var User $auth */
        $auth = Auth::user();

        ['sort' => $sort, 'dir' => $dir] = $this->parseIndexQuery($request, self::ALLOWED_SORTS, 'started_at');

        $rawCategoryId = $request->query('category_id');
        $categoryId = Sqid::decodeOrNumeric(EventCategory::class, $rawCategoryId);

        $view = $request->query('view', 'list');
        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'event_type' => $request->query('event_type'),
            'status' => $request->query('status'),
            'visibility' => $request->query('visibility'),
            'category_id' => $categoryId,
            'only_mandatory' => $request->boolean('only_mandatory'),
            // Kachelfilter (ux-pattern-katalog §4): anstehend bzw. heute, dieselben Mengen wie die Zähler.
            'show' => in_array($request->query('show'), ['upcoming', 'today'], true) ? (string) $request->query('show') : '',
        ];

        $range = $this->globalDateRangeBounds();
        // Nur Termine, deren Details die Person sehen darf (Feature 209, MVP-2084) — Liste und Zähler zählen dieselbe Menge.
        $visible = fn () => Event::query()->visibleTo($auth)->onDays(...$range);
        $query = $visible()
            ->with(['category', 'responsibleUser', 'customer', 'rooms'])
            // Teilnehmerzahl mitladen — die View fällt sonst je Zeile auf
            // participants()->count() zurück (Vollscan 2026-08-23, A11).
            ->withCount('participants')
            ->when($filters['q'] !== '', fn($q) => $q->search($filters['q']))
            ->when($filters['event_type'], fn($q) => $q->where('event_type', $filters['event_type']))
            ->when($filters['status'], fn($q) => $q->where('status', $filters['status']))
            ->when($filters['visibility'], fn($q) => $q->where('visibility', $filters['visibility']))
            ->when($filters['category_id'], fn($q) => $q->where('category_id', $filters['category_id']))
            ->when($filters['only_mandatory'], fn($q) => $q->where('is_mandatory', true))
            ->when($filters['show'] === 'upcoming', fn($q) => $q->where('started_at', '>=', now())->whereNull('cancelled_at'))
            ->when($filters['show'] === 'today', fn($q) => $q->whereBetween('started_at', Tz::dayBounds(Tz::today(), Tz::today())))
            ->orderBy($sort, $dir);

        $events = $query->paginate(25)->withQueryString();

        $counts = [
            'upcoming' => $visible()->where('started_at', '>=', now())->whereNull('cancelled_at')->count(),
            // Lokaler Kalendertag als UTC-Bereich (started_at ist UTC).
            'today' => $visible()->whereBetween('started_at', Tz::dayBounds(Tz::today(), Tz::today()))->count(),
            'mandatory' => $visible()->where('is_mandatory', true)->where('started_at', '>=', now())->whereNull('cancelled_at')->count(),
            'total' => $visible()->count(),
        ];

        return view('events.index', [
            'events' => $events,
            'counts' => $counts,
            'filters' => $filters,
            'auth' => $auth,
            'view' => $view,
            'sort' => $sort,
            'dir' => $dir,
            'categories' => EventCategory::query()->active()->orderBy('name')->get(),
            'types' => EventType::options(),
            'statuses' => EventStatus::options(),
            'visibilities' => EventVisibility::options(),
        ]);
    }

    public function calendar(Request $request, HolidayService $holidays): View {
        Gate::authorize('viewAny', Event::class);
        /** @var User $auth */
        $auth = Auth::user();

        [$from, $to] = $this->globalDateRangeBounds();
        $periods = CalendarPeriods::split(CalendarPeriods::VIEW_MONTH, $from, $to, (string) $request->query('period', ''));

        // Das Raster zeigt auch die Randtage der Nachbarmonate.
        $monthStart = CarbonImmutable::parse($periods['active']['start']);
        $gridStart = $monthStart->startOfWeek(CarbonImmutable::MONDAY);
        $gridEnd = $monthStart->endOfMonth()->endOfWeek(CarbonImmutable::SUNDAY)->startOfDay();

        $events = Event::query()
            ->visibleTo($auth)
            ->with(['category', 'rooms'])
            ->onDays($gridStart, $gridEnd)
            ->orderBy('started_at')
            ->get();

        // Mehrtägige Veranstaltungen stehen an jedem ihrer Tage.
        $eventsByDay = [];
        foreach ($events as $event) {
            $first = Tz::day($event->started_at)->max($gridStart);
            $last = Tz::day($event->ended_at->copy()->subSecond()->max($event->started_at))->min($gridEnd);
            for ($day = $first; $day->lte($last); $day = $day->addDay()) {
                $eventsByDay[$day->toDateString()][] = $event;
            }
        }

        return view('events.calendar', [
            'periods' => $periods,
            'monthStart' => $monthStart,
            'eventsByDay' => $eventsByDay,
            'holidays' => $holidays,
        ]);
    }

    public function show(Event $event): View {
        Gate::authorize('view', $event);
        $event->load(['category', 'responsibleUser', 'customer', 'rooms', 'participants', 'reminders', 'series']);

        return view('events.show', compact('event'));
    }

    // ── Create / Store ──────────────────────────────────────────────────────

    public function create(Request $request): View {
        Gate::authorize('create', Event::class);

        return view('events._form_dialog', $this->formData(null, $request));
    }

    public function store(Request $request): RedirectResponse {
        Gate::authorize('create', Event::class);
        $data = $this->validateEvent($request);
        $rooms = $this->extractRooms($request);
        $participants = $this->extractParticipants($request);

        try {
            $event = $this->events->create($data, $rooms, $participants);
        } catch (RuntimeException $e) {
            return back()->withErrors(['rooms' => ErrorText::for($e)])->withInput();
        }

        return redirect()->route('events.show', $event)
            ->with('success', __('Veranstaltung angelegt.'));
    }

    // ── Edit / Update ───────────────────────────────────────────────────────

    public function edit(Event $event, Request $request): View {
        Gate::authorize('update', $event);

        return view('events._form_dialog', $this->formData($event, $request));
    }

    public function update(Request $request, Event $event): RedirectResponse {
        Gate::authorize('update', $event);
        $data = $this->validateEvent($request, $event);
        $rooms = $this->extractRooms($request);
        $participants = $this->extractParticipants($request);

        try {
            $this->events->update($event, $data, $rooms, $participants, $this->submittedVersion($request));
        } catch (RuntimeException $e) {
            return back()->withErrors(['rooms' => ErrorText::for($e)])->withInput();
        }

        return redirect()->route('events.show', $event)
            ->with('success', __('Veranstaltung aktualisiert.'));
    }

    public function destroy(Event $event): RedirectResponse {
        Gate::authorize('delete', $event);
        $this->events->delete($event);

        return redirect()->toList('events.index')
            ->with('success', __('Veranstaltung gelöscht.'));
    }

    public function cancel(Request $request, Event $event): RedirectResponse {
        Gate::authorize('cancel', $event);
        $data = $request->validate([
            'cancel_reason' => ['nullable', 'string', 'max:500'],
        ]);
        $this->events->cancel($event, $data['cancel_reason'] ?? null);

        return back()->with('success', __('Veranstaltung abgesagt.'));
    }

    // ── Helpers ─────────────────────────────────────────────────────────────

    /** @return array<string, mixed> */
    private function validateEvent(Request $request, ?Event $event = null): array {
        /** @var User $auth */
        $auth = Auth::user();

        $rawCategoryId = $request->input('category_id');
        $categoryId = Sqid::decodeOrNumeric(EventCategory::class, $rawCategoryId);

        $rawResponsibleUserId = $request->input('responsible_user_id');
        $responsibleUserId = Sqid::decodeOrNumeric(User::class, $rawResponsibleUserId);

        $rawCustomerId = $request->input('customer_id');
        $customerId = Sqid::decodeOrNumeric(Customer::class, $rawCustomerId);

        $request->merge([
            'category_id' => $categoryId,
            'responsible_user_id' => $responsibleUserId,
            'customer_id' => $customerId,
        ]);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:5000'],
            'topic' => ['nullable', 'string', 'max:200'],
            'event_type' => ['required', Rule::enum(EventType::class)],
            'category_id' => ['nullable', 'integer', new \App\Rules\ExistsInCurrentOrganization('event_categories')],
            'started_at' => ['required', 'date'],
            'ended_at' => ['required', 'date', 'after_or_equal:started_at'],
            'is_all_day' => ['sometimes', 'boolean'],
            'timezone' => ['nullable', 'string', 'max:64'],
            'status' => ['required', Rule::enum(EventStatus::class)],
            'visibility' => ['required', Rule::enum(EventVisibility::class)],
            'responsible_user_id' => ['nullable', 'integer', new \App\Rules\ExistsInCurrentOrganization()],
            'customer_id' => ['nullable', 'integer', new \App\Rules\ExistsInCurrentOrganization('customers')],
            'external_contact_note' => ['nullable', 'string', 'max:255'],
            'max_participants' => ['nullable', 'integer', 'min:1', 'max:9999'],
            'is_mandatory' => ['sometimes', 'boolean'],
            'certificate_valid_months' => ['nullable', 'integer', 'min:1', 'max:120'],
            'recurrence_rule' => ['nullable', 'string', 'max:1000', new \App\Rules\RecurrenceRule],
            'series_until' => ['nullable', 'date'],
            'reminder_overrides' => ['nullable', 'array'],
            'reminder_overrides.*' => ['integer', 'min:0'],
        ]);

        // Pflichtschulungs-Flag separat absichern.
        if (! empty($data['is_mandatory']) && ! Gate::forUser($auth)->allows('manageMandatory', Event::class)) {
            $data['is_mandatory'] = false;
        }

        // Privat heißt: eigener Kalender (Feature 209, MVP-2084). Ein privater Termin gehört immer der Person, die ihn verantwortet.
        if (($data['visibility'] ?? null) === EventVisibility::Private->value) {
            $data['responsible_user_id'] = $event?->isPrivate() ? $event->responsible_user_id : $auth->id;
        }

        $data['is_all_day'] ??= false;
        $data['is_mandatory'] ??= false;
        // Das Formular sendet die Liste immer; leer heißt Vorgabe der Kategorie.
        $offsets = array_values(array_unique(array_map('intval', (array) ($data['reminder_overrides'] ?? []))));
        rsort($offsets);
        $data['reminder_overrides'] = $offsets === [] ? null : $offsets;

        return $this->events->withUtcTimes($data, $this->inputTimezone($request));
    }

    /** Stand, den das Formular beim Öffnen gezeigt hat; fehlt er (ältere Formulare, API), prüft das Speichern nicht. */
    private function submittedVersion(Request $request): ?string {
        $version = $request->input('version');

        return is_string($version) && $version !== '' ? $version : null;
    }

    /** Zeitzone des Formulars: gesetzte gültige Termin-Zeitzone, sonst die Anzeige-Zeitzone. */
    private function inputTimezone(Request $request): string {
        $tz = trim((string) $request->input('timezone', ''));

        return Tz::isValid($tz) && $tz !== 'UTC' ? $tz : Tz::current();
    }

    /** @return array<int, array{room_id: int, started_at?: \Illuminate\Support\Carbon|string, ended_at?: \Illuminate\Support\Carbon|string, setup_minutes_before?: int, teardown_minutes_after?: int}> */
    private function extractRooms(Request $request): array {
        $rows = (array) $request->input('rooms', []);
        $out = [];
        foreach ($rows as $row) {
            if (empty($row['room_id'])) {
                continue;
            }

            $roomId = Sqid::decodeOrNumeric(Room::class, $row['room_id']);
            if ($roomId === null) {
                continue;
            }

            $entry = [
                'room_id' => $roomId,
                'setup_minutes_before' => (int) ($row['setup_minutes_before'] ?? 0),
                'teardown_minutes_after' => (int) ($row['teardown_minutes_after'] ?? 0),
            ];
            foreach (['started_at', 'ended_at'] as $key) {
                if (! empty($row[$key])) {
                    $entry[$key] = CarbonImmutable::parse((string) $row[$key], $this->inputTimezone($request))->utc()->format('Y-m-d H:i:s');
                }
            }
            $out[] = $entry;
        }

        return $out;
    }

    /** @return array<int, array{user_id: int, role?: string, status?: string}> */
    private function extractParticipants(Request $request): array {
        $rows = (array) $request->input('participants', []);

        // **Nur Mitglieder der eigenen Organisation** (Sicherheitsscan
        // 2026-08-23, S-24). Die Sqid ist Verschleierung, keine Grenze — und
        // `decodeOrNumeric` nimmt zusätzlich rohe IDs an. Ohne diese Prüfung
        // landete ein fremder Nutzer im Teilnehmer-Pivot: sein Name erschien
        // in der Veranstaltung, er bekam die Erinnerungen (Mail/Push), und
        // Anwesenheits-/Zertifikatsaktionen liefen auf ihn.
        $allowed = User::query()
            ->inCurrentOrganization()
            ->pluck('id')
            ->all();

        $out = [];
        foreach ($rows as $row) {
            if (empty($row['user_id'])) {
                continue;
            }

            $participantUserId = Sqid::decodeOrNumeric(User::class, $row['user_id']);
            if ($participantUserId === null || ! in_array($participantUserId, $allowed, true)) {
                continue;
            }

            $out[] = [
                'user_id' => $participantUserId,
                'role' => $row['role'] ?? ParticipantRole::Attendee->value,
                'status' => $row['status'] ?? ParticipantStatus::Invited->value,
            ];
        }

        return $out;
    }

    /** @return array<string, mixed> */
    private function formData(?Event $event, Request $request): array {
        return [
            'event' => $event,
            'isEdit' => $event !== null,
            'types' => EventType::options(),
            'statuses' => EventStatus::options(),
            'visibilities' => EventVisibility::options(),
            'roles' => ParticipantRole::options(),
            'categories' => EventCategory::query()->active()->orderBy('name')->get(),
            'rooms' => Room::query()->active()->orderBy('name')->get(),
            'users' => LookupCache::userDropdown(),
            'customers' => Customer::query()->orderBy('name')->get(['id', 'name']),
            'prefillStart' => $request->query('start') ?? '',
            'prefillEnd' => $request->query('end') ?? '',
        ];
    }
}
