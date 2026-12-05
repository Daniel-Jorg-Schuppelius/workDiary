<?php
/*
 * Created on   : Tue May 26 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : TimeCorrectionController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Http\Controllers\Time;

use App\Enums\Project\ProjectStatus;
use App\Enums\TimeApproval\TimeCorrectionStatus;
use App\Enums\TimeEntry\TimeEntryActivityType;
use App\Enums\User\Permission;
use App\Http\Controllers\Concerns\{BuildsTimeEntryOptions, ResolvesGlobalDateRange};
use App\Http\Controllers\Controller;
use App\Http\Requests\Time\StoreTimeCorrectionRequest;
use App\Models\Diary\DiaryEntry;
use App\Models\Platform\User;
use App\Models\Project\{Project, Task};
use App\Models\Time\{Attendance, TimeCorrectionRequest, TimeEntry};
use App\Services\TimeApproval\{TimeCorrectionItemInput, TimeCorrectionService, TimeCorrectionWorkflowException};
use App\Support\{CarbonFmt, Formats, MorphMap, Sqid};
use App\Support\Query\DateRange;
use App\Support\Tz;
use Carbon\{CarbonImmutable, CarbonInterface};
use CommonToolkit\Helper\Data\{JsonHelper, StringHelper};
use Illuminate\Http\{JsonResponse, RedirectResponse, Request};
use Illuminate\Support\Facades\{Auth, Gate};
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Mitarbeiter-Ansicht für Zeit-Korrekturanträge (MVP-017).
 *
 * Listet eigene Anträge, erlaubt das Anlegen neuer Entwürfe sowie das
 * Einreichen und Zurückziehen. Admin-Entscheidungen liegen im
 * {@see Admin\TimeCorrectionInboxController}.
 */
class TimeCorrectionController extends Controller {
    use BuildsTimeEntryOptions;
    use ResolvesGlobalDateRange;

    private const array ALLOWED_SORTS = ['scope_date', 'status'];

    public function __construct(
        private readonly TimeCorrectionService $service,
        private readonly TimeCorrectionItemInput $input,
    ) {}

    public function index(Request $request): View {
        /** @var User $user */
        $user = Auth::user();
        Gate::authorize('viewAny', TimeCorrectionRequest::class);

        $statusFilter = (string) $request->input('status', '');

        // Whitelist-Auflösung zentral (C21; Vollaudit 2026-07, N26) — bei
        // ungültigem Key fallen Key UND Richtung auf die Defaults zurück.
        [$sort, $dir] = \App\Support\SortableQuery::resolve($request, self::ALLOWED_SORTS, 'scope_date');

        $query = TimeCorrectionRequest::query()
            ->where('organization_id', $user->organization_id)
            ->where(function ($q) use ($user) {
                $q->where('user_id', $user->id)->orWhere('requested_by_user_id', $user->id);
            })
            ->with(['user', 'items'])
            ->orderBy($sort, $dir)
            ->orderByDesc('id');

        if ($statusFilter !== '' && $statusFilter !== 'all') {
            $query->where('status', $statusFilter);
        }

        $requests = $query->paginate(25)->withQueryString();

        return view('time-approval.correction.index', [
            'requests' => $requests,
            'filters' => ['status' => $statusFilter],
            'statuses' => TimeCorrectionStatus::cases(),
            'sort' => $sort,
            'dir' => $dir,
        ]);
    }

    public function create(Request $request): View {
        Gate::authorize('create', TimeCorrectionRequest::class);
        /** @var User $user */
        $user = Auth::user();

        $scopeDate = $this->resolveDateParam($request, 'date', static fn (): CarbonImmutable => Tz::today()->subDay());

        // Personalverwaltung/Teamleitung dürfen im Namen von Mitarbeitenden nachtragen.
        $canCreateForOthers = $user->can(Permission::CorrectionCreateForOthers->value);
        $members = $canCreateForOthers
            ? User::query()
            ->where('organization_id', $user->organization_id)
            ->orderBy('name')
            ->get(['id', 'name'])
            : collect();

        return view('time-approval.correction._form_dialog', [
            'isDialog' => true,
            'scopeDate' => $scopeDate,
            'canCreateForOthers' => $canCreateForOthers,
            'members' => $members,
            // Dieselbe Auswahl, die store() annimmt: buchbare Projekte und aktive Kategorien.
            'projects' => TimeCorrectionItemInput::bookableProjects($user)->orderBy('name')->get(['id', 'name', 'customer_id', 'foreign_customer_id']),
            'categories' => TimeCorrectionItemInput::categories($user)->orderBy('sort_order')->orderBy('label')->get(['id', 'label']),
            'targetTypes' => [
                MorphMap::alias(TimeEntry::class) => __('Zeitbuchung'),
                MorphMap::alias(Attendance::class) => __('Anwesenheit'),
            ],
            'actions' => [
                'create' => __('Anlegen'),
                'update' => __('Ändern'),
                'delete' => __('Löschen'),
            ],
        ]);
    }

    /**
     * Einträge des Bezugstags für den Antragsdialog, mit ihren aktuellen Werten zum Vorfüllen (MVP-1973) — statt einer
     * internen Ziel-ID (UI-Fuzz 2026-09-21).
     */
    public function targets(Request $request): JsonResponse {
        Gate::authorize('create', TimeCorrectionRequest::class);
        $date = CarbonImmutable::parse($this->resolveDateParam($request, 'date', static fn (): CarbonImmutable => Tz::today()->subDay())->toDateString());
        $owner = $this->owner($request->filled('user') ? Sqid::decodeOrNumeric(User::class, (string) $request->input('user')) : null);
        $zone = Tz::ofUser($owner);

        $span = static fn (?CarbonInterface $from, ?CarbonInterface $to): string => Tz::within($zone, static fn (): string => ($from !== null ? CarbonFmt::ftime($from) : '…')
            . '–' . ($to !== null ? CarbonFmt::ftime($to) : '…'));

        return response()->json([
            MorphMap::alias(TimeEntry::class) => TimeEntry::query()->where('user_id', $owner->id)->whereBetween('date', DateRange::days($date, $date))
                ->with(['project', 'task:id,title', 'activityCategory:id,label,active', 'diaryEntry:id,title,content'])->orderBy('started_at')->get()
                ->map(fn (TimeEntry $e): array => [
                    'id' => $e->sqid,
                    'label' => implode(' · ', array_filter([
                        $e->started_at !== null ? $span($e->started_at, $e->ended_at) : Formats::duration((int) $e->minutes, 'clock'),
                        $e->project?->name,
                        StringHelper::truncate((string) $e->description, 60),
                    ])),
                    'values' => $this->input->values($e, $owner),
                    // Auftrag der Buchung ändern (MVP-1552): die Aufträge des Projekts zur Auswahl.
                    'order' => $e->diary_entry_id !== null ? Sqid::encode(DiaryEntry::class, (int) $e->diary_entry_id) : '',
                    ...$this->choices($e->project, $e),
                    // Was heute an der Buchung steht, in der Auswahl aber fehlt (stillgelegtes Projekt, alte Kategorie).
                    'current' => [
                        'project' => $e->project !== null && $e->project->status !== ProjectStatus::Active ? (string) $e->project->name : '',
                        'category' => $e->activityCategory !== null && ! $e->activityCategory->active ? (string) $e->activityCategory->label : '',
                        'activity_type' => in_array($e->activity_type, [TimeEntryActivityType::Project, ...TimeEntryActivityType::withoutProject()], true) ? '' : $e->activity_type->label(),
                    ],
                ])->values(),
            MorphMap::alias(Attendance::class) => Attendance::query()->where('user_id', $owner->id)->whereBetween('date', DateRange::days($date, $date))->orderBy('started_at')->get()
                ->map(fn (Attendance $a): array => ['id' => $a->sqid, 'label' => $span($a->started_at, $a->ended_at), 'values' => $this->input->values($a, $owner)])->values(),
            'zone_note' => $zone !== Tz::current() ? __('time-correction.items.zone_note', ['name' => $owner->name, 'zone' => $zone]) : '',
        ]);
    }

    /** Aufgaben und Aufträge eines im Dialog gewählten Projekts. */
    public function options(Request $request): JsonResponse {
        Gate::authorize('create', TimeCorrectionRequest::class);
        $project = TimeCorrectionItemInput::bookableProjects($this->authUser())
            ->findOrFail(Sqid::decode(Project::class, $request->string('project')->toString()) ?? 0);

        return response()->json($this->choices($project));
    }

    public function store(StoreTimeCorrectionRequest $request): RedirectResponse {
        $user = $this->authUser();
        $data = $request->validated();

        // „Im Namen von": Eigentümer = Mitarbeiter, Antragsteller = aktueller Nutzer.
        $owner = $this->owner($data['user_id'] ?? null);

        $items = [];
        $errors = [];
        foreach ($data['items'] as $i => $row) {
            /** @var class-string<TimeEntry|Attendance> $class */
            $class = TimeCorrectionService::targetClass($row['target_type']);
            $target = null;
            if ($row['action'] !== 'create') {
                $target = isset($row['target_id']) ? $this->service->ownedTarget($class, (int) $row['target_id'], $owner) : null;
                if ($target === null) {
                    $errors["items.$i.target_id"] = __(isset($row['target_id']) ? 'time-correction.error.target_missing' : 'time-correction.error.target_required');

                    continue;
                }
                // Übergebene Buchungen lassen sich nie anwenden; das soll nicht erst der Prüfer merken.
                if ($target instanceof TimeEntry && $target->exported) {
                    $errors["items.$i.target_id"] = __('finance.error.entry_already_transferred');

                    continue;
                }
            }

            // Alt-Clients nennen die Werte als JSON-Text, der Dialog als Felder.
            $after = self::decodeJson($row['after'] ?? null);
            if ($after !== null) {
                $after = $this->withDiaryEntry($after, $row, $class);
            } elseif ($row['action'] !== 'delete') {
                ['after' => $after, 'errors' => $failed] = $this->input->read($class, $row, $target, $owner);
                foreach ($failed as $field => $message) {
                    $errors["items.$i.$field"] = $message;
                }
            }

            $items[] = [
                'target_type' => $row['target_type'],
                'target_id' => $target !== null ? (int) $target->getKey() : null,
                'action' => $row['action'],
                'before' => self::decodeJson($row['before'] ?? null) ?? ($target !== null ? $this->input->before($target, $after ?? []) : null),
                'after' => $after,
            ];
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        try {
            $req = $this->service->createDraft($owner, CarbonImmutable::parse($data['scope_date']), $data['reason'], $items, $user);
        } catch (TimeCorrectionWorkflowException $e) {
            // Als Prüffehler statt als Meldung auf der Liste: der Dialog bleibt offen und behält die Eingaben.
            throw ValidationException::withMessages([isset($e->context['index']) ? 'items.' . $e->context['index'] : 'items' => $e->getMessage()]);
        }

        return redirect()
            ->route('corrections.show', $req)
            ->with('status', __('Korrekturantrag als Entwurf gespeichert.'));
    }

    /** Betroffene Person: der angemeldete Nutzer oder, mit Recht und in derselben Organisation, eine andere. */
    private function owner(?int $id): User {
        $user = $this->authUser();
        if ($id === null || $id === (int) $user->id) {
            return $user;
        }
        Gate::authorize(Permission::CorrectionCreateForOthers->value);

        return User::query()->where('organization_id', $user->organization_id)->findOrFail($id);
    }

    /**
     * Aufgaben und Aufträge zur Auswahl; die der Buchung stehen immer dabei.
     *
     * @return array{tasks: list<array{id: string, label: string}>, orders: list<array{id: string, label: string}>}
     */
    private function choices(?Project $project, ?TimeEntry $entry = null): array {
        $tasks = $project !== null ? array_values($this->taskOptions($project)->all()) : [];
        $current = $entry?->task;
        if ($current !== null && ! in_array((int) $current->id, array_map(static fn (Task $t): int => (int) $t->id, $tasks), true)) {
            $tasks[] = $current;
        }
        $orders = $project !== null ? array_values($this->diaryOptions($project, $entry?->diary_entry_id)->all()) : array_filter([$entry?->diaryEntry]);

        return [
            'tasks' => array_map(static fn (Task $t): array => ['id' => $t->sqid, 'label' => (string) $t->title], $tasks),
            'orders' => array_map(static fn (DiaryEntry $d): array => ['id' => $d->sqid, 'label' => $d->title ?: StringHelper::truncate((string) $d->content, 60)], $orders),
        ];
    }

    /**
     * Auftragswahl neben JSON-Werten: der Auftrag kommt als Sqid, gespeichert wird `diary_entry_id`
     * (Organisationsprüfung im Dienst).
     *
     * @param  array<string, mixed>  $after
     * @param  array<string, mixed>  $row
     * @param  class-string  $class
     * @return array<string, mixed>
     */
    private function withDiaryEntry(array $after, array $row, string $class): array {
        $choice = (string) ($row['diary_entry'] ?? '');
        if ($choice === '' || $row['action'] === 'delete' || $class !== TimeEntry::class) {
            return $after;
        }

        // Unlesbare Auswahl wird 0 und scheitert an der Organisationsprüfung, statt den Auftrag still zu entfernen.
        return ['diary_entry_id' => $choice === TimeCorrectionItemInput::NO_ORDER ? null : Sqid::decodeOrNumeric(DiaryEntry::class, $choice, 0)] + $after;
    }

    public function show(TimeCorrectionRequest $correction): View {
        Gate::authorize('view', $correction);

        return view('time-approval.correction.show', [
            'request' => $correction->load(['items', 'user', 'requestedBy', 'decidedBy']),
            'lockedDays' => $correction->status->isTerminal() ? [] : $this->service->lockedDays($correction),
        ]);
    }

    public function submit(TimeCorrectionRequest $correction): RedirectResponse {
        Gate::authorize('submit', $correction);
        /** @var User $user */
        $user = Auth::user();

        try {
            $correction = $this->service->submit($correction, $user);

            // Selbstkorrektur-Modus: Eigenkorrekturen direkt anwenden (Manual).
            if ($this->service->selfApplicable($correction)) {
                $this->service->selfApply($correction);

                return back()->with('status', __('Vergessene Stempelung wurde nachgetragen (manuell, selbst nachgetragen).'));
            }
        } catch (TimeCorrectionWorkflowException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', __('Antrag eingereicht.'));
    }

    public function withdraw(TimeCorrectionRequest $correction): RedirectResponse {
        Gate::authorize('withdraw', $correction);
        /** @var User $user */
        $user = Auth::user();

        try {
            $this->service->withdraw($correction, $user);
        } catch (TimeCorrectionWorkflowException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', __('Antrag zurückgezogen.'));
    }

    /** @return array<string, mixed>|null */
    private static function decodeJson(?string $raw): ?array {
        if ($raw === null || trim($raw) === '') {
            return null;
        }
        try {
            $decoded = JsonHelper::decode($raw);

            return is_array($decoded) ? $decoded : null;
        } catch (\InvalidArgumentException) {
            return null;
        }
    }
}
