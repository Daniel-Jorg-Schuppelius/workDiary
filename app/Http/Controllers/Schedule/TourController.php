<?php
/*
 * Created on   : Sun May 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : TourController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Http\Controllers\Schedule;

use App\Enums\Diary\{Mode, Status as DiaryStatus};
use App\Enums\Tour\TourStatus;
use App\Enums\User\Permission;
use App\Exceptions\{LogbookViolationException, TourAlreadyMaterializedException};
use App\Http\Controllers\Concerns\{ResolvesGlobalDateRange, ResolvesRequestedUser};
use App\Http\Controllers\Controller;
use App\Http\Requests\Diary\SaveTourRequest;
use App\Jobs\Routing\ResolveTourCoordinates;
use App\Models\Customer\Customer;
use App\Models\Diary\{DiaryEntry, Tour};
use App\Models\Facility\Site;
use App\Models\Fleet\Vehicle;
use App\Models\Platform\User;
use App\Services\Routing\TourService;
use App\Support\ErrorText;
use App\Support\Query\DateRange;
use App\Support\{Setting, SortableQuery, Tz};
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\{Auth, Gate};
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class TourController extends Controller {
    use ResolvesGlobalDateRange, ResolvesRequestedUser;

    /** Marker je Stammdaten-Layer der Karte; mehr wird gekürzt und angezeigt (MVP-1173). */
    public const int MAX_LAYER_MARKERS = 1000;

    public function __construct(private readonly TourService $tours) {}

    public function index(Request $request): View {
        Gate::authorize('viewAny', Tour::class);

        /** @var User $auth */
        $auth = Auth::user();
        $target = $this->resolveTargetUser($request, $auth);
        [$from, $to] = $this->resolveRange($request);

        $query = Tour::query()
            ->with(['user:id,name', 'vehicle:id,license_plate,label'])
            ->whereBetween('tour_date', [$from->toDateTimeString(), $to->toDateTimeString()]);

        if ($target !== null) {
            $query->where('user_id', $target->id);
        }
        if ($request->filled('status')) {
            $query->where('status', (string) $request->query('status'));
        }

        [$sort, $dir] = SortableQuery::apply($query, $request, [
            'tour_date' => 'tour_date',
            'name' => 'name',
            'distance' => 'planned_distance_km',
            'duration' => 'planned_duration_minutes',
            'status' => 'status',
        ], 'tour_date', 'desc');

        $tours = $query->paginate((int) Setting::get('pagination.tours', 25))->withQueryString();

        return view('tours.index', [
            'tours' => $tours,
            'from' => $from,
            'to' => $to,
            'targetUser' => $target,
            'selectableUsers' => $this->managesTours($auth) ? $this->loadSelectableUsers() : null,
            'statuses' => TourStatus::options(),
            'selectedStatus' => $request->query('status'),
            'sort' => $sort,
            'dir' => $dir,
        ]);
    }

    public function create(Request $request): View {
        Gate::authorize('create', Tour::class);

        return view('tours._form_dialog', [
            'tour' => null,
            'date' => $request->date('date')?->toDateString() ?? Tz::today()->toDateString(),
            'users' => $this->loadSelectableUsers(),
            'vehicles' => $this->loadVehicles(),
            'statuses' => TourStatus::options(),
        ]);
    }

    public function store(SaveTourRequest $request): RedirectResponse {
        Gate::authorize('create', Tour::class);

        /** @var User $auth */
        $auth = Auth::user();
        $data = $request->validated();

        // Mandantengrenze: der Fahrer muss zur eigenen Org gehören (kein globaler OrganizationScope auf User — Whitebox 2026-07).
        $driver = User::query()
            ->where('organization_id', $auth->organization_id)
            ->findOrFail((int) $data['user_id']);
        if (! $this->managesTours($auth) && (int) $driver->id !== (int) $auth->id) {
            throw new AccessDeniedHttpException('Touren für andere Fahrer verlangen tour.manage.');
        }

        $tour = $this->tours->createDraft(
            $driver,
            CarbonImmutable::parse((string) $data['tour_date']),
            [],
        );
        $tour->fill(array_intersect_key($data, array_flip([
            'vehicle_id',
            'name',
            'start_address',
            'start_lat',
            'start_lng',
            'end_address',
            'end_lat',
            'end_lng',
            'notes',
        ])));
        $tour->save();
        ResolveTourCoordinates::queueIfMissing($tour);

        return redirect()->route('tours.edit', $tour)
            ->with('success', __('Tour angelegt.'));
    }

    public function show(Tour $tour): View {
        Gate::authorize('view', $tour);

        $tour->load([
            'user:id,name',
            'vehicle:id,license_plate,label',
            'diaryEntries' => fn($q) => $q->orderByRaw('tour_position IS NULL')->orderBy('tour_position'),
            'diaryEntries.customer:id,name,address_lat,address_lng',
            'stops',
            'proposals',
            'journal.actor:id,name',
        ])->loadCount('travelLogs');

        return view('tours.show', [
            'tour' => $tour,
            'stopRows' => $tour->stops->keyBy('diary_entry_id'),
        ]);
    }

    public function edit(Tour $tour): View {
        Gate::authorize('update', $tour);

        $tour->load([
            'diaryEntries' => fn($q) => $q->orderByRaw('tour_position IS NULL')->orderBy('tour_position'),
            'diaryEntries.customer:id,name,address_lat,address_lng',
        ]);

        $tourDate = $tour->tour_date?->toDateString() ?? Tz::today()->toDateString();

        // Fix terminierte Aufträge für diesen Tag (heutiges Verhalten).
        $available = DiaryEntry::query()
            ->whereNull('tour_id')
            ->whereIn('status', [DiaryStatus::Open->value, DiaryStatus::Problem->value])
            ->where('is_archived', false)
            ->whereHas('entryType', fn($q) => $q->where('allow_tour', true))
            ->whereDate('scheduled_for', $tourDate)
            ->with('customer:id,name,address_lat,address_lng')
            ->orderBy('time_window_start')
            ->orderBy('id')
            ->get();

        // Flex-Backlog: Aufträge ohne festen Termin, deren Modus den Tour-Tag trifft (Deadline offen / Tag im
        // Fenster / Backlog jederzeit / Wiederkehr fällig) — als Lückenfüller einplanbar (`service_minutes` hilft).
        $flexBacklog = DiaryEntry::query()
            ->whereNull('tour_id')
            ->whereIn('status', [DiaryStatus::Open->value, DiaryStatus::Problem->value])
            ->where('is_archived', false)
            ->whereHas('entryType', fn($q) => $q->where('allow_tour', true))
            ->where(function ($q) use ($tourDate): void {
                $q->where(function ($sub) use ($tourDate): void {
                    $sub->where('mode', Mode::Deadline->value)
                        ->whereDate('due_date', '>=', $tourDate);
                });
                $q->orWhere(function ($sub) use ($tourDate): void {
                    $sub->where('mode', Mode::Window->value)
                        ->whereDate('window_start_date', '<=', $tourDate)
                        ->whereDate('window_end_date', '>=', $tourDate);
                });
                $q->orWhere('mode', Mode::Backlog->value);
                $q->orWhere(function ($sub) use ($tourDate): void {
                    $sub->where('mode', Mode::Recurring->value)
                        ->whereDate('due_date', '<=', $tourDate);
                });
            })
            ->with('customer:id,name,address_lat,address_lng')
            ->orderByRaw('service_minutes IS NULL')
            ->orderBy('service_minutes')
            ->orderBy('id')
            ->limit(50)
            ->get();

        return view('tours.edit', [
            'tour' => $tour,
            'available' => $available,
            'flexBacklog' => $flexBacklog,
            'users' => $this->loadSelectableUsers(),
            'vehicles' => $this->loadVehicles(),
            'sites' => Site::query()->whereNotNull('geo_lat')->whereNotNull('geo_lng')->orderBy('name')->get(['id', 'name', 'geo_lat', 'geo_lng', 'address_street', 'address_zip', 'address_city']),
        ]);
    }

    public function update(SaveTourRequest $request, Tour $tour): RedirectResponse {
        Gate::authorize('update', $tour);

        // Statuswechsel laufen über start()/complete() (Transition-Guards), nicht übers Formular.
        $data = $request->validated();
        // Die Betriebsstätte geht vor: das Formular sendet die Adressfelder immer mit.
        $data = [...$data, ...$this->resolveStartAnchor($tour, $data)];

        /** @var User $auth */
        $auth = Auth::user();
        // Fahrerwechsel wie beim Anlegen: eigene Org, fremde Fahrer nur als Admin (Audit 2026-09-17, authz-tour-1).
        if (isset($data['user_id']) && (int) $data['user_id'] !== (int) $tour->user_id) {
            $driver = User::query()->where('organization_id', $auth->organization_id)->findOrFail((int) $data['user_id']);
            if (! $this->managesTours($auth) && (int) $driver->id !== (int) $auth->id) {
                throw new AccessDeniedHttpException('Touren für andere Fahrer verlangen tour.manage.');
            }
        }
        $tour->fill($data)->save();

        $orderIds = $request->input('order_ids', []);
        if (is_array($orderIds)) {
            // Sqids aus dem Formular (W3.3); Alt-Aufrufe mit roher ID bleiben lesbar.
            $ids = array_values(array_filter(array_map(
                static fn ($id): ?int => \App\Support\Sqid::decodeOrNumeric(\App\Models\Diary\DiaryEntry::class, (string) $id),
                $orderIds,
            )));
            // Nur Aufträge, die der Nutzer auch bearbeiten dürfte; bereits in der Tour hängende bleiben erhalten.
            $ids = array_values(array_filter($ids, static fn (int $id): bool => ($entry = DiaryEntry::query()->find($id)) instanceof DiaryEntry
                && ((int) $entry->tour_id === (int) $tour->id || Gate::allows('update', $entry))));
            $this->tours->assignOrders($tour, $ids);
        }
        ResolveTourCoordinates::queueIfMissing($tour);

        return redirect()->route('tours.edit', $tour)
            ->with('success', __('Tour aktualisiert.'));
    }

    public function destroy(Tour $tour): RedirectResponse {
        Gate::authorize('delete', $tour);

        $this->tours->releaseEntries(DiaryEntry::query()->where('tour_id', $tour->id));
        $tour->delete();

        return redirect()->toList('tours.index')
            ->with('success', __('Tour gelöscht.'));
    }

    public function start(Tour $tour): RedirectResponse {
        Gate::authorize('update', $tour);
        try {
            $this->tours->start($tour);
        } catch (RuntimeException $e) {
            return back()->withErrors(['status' => ErrorText::for($e)]);
        }

        return back()->with('success', __('Tour gestartet.'));
    }

    public function complete(Tour $tour): RedirectResponse {
        Gate::authorize('update', $tour);
        try {
            $this->tours->complete($tour);
        } catch (RuntimeException $e) {
            return back()->withErrors(['status' => ErrorText::for($e)]);
        }

        return back()->with('success', __('Tour abgeschlossen.'));
    }

    /** Dialog „Als Fahrten übernehmen“ (MVP-1172): Tachostand nur für Fahrzeuge im Fahrtenbuch-Modus. */
    public function materializeForm(Tour $tour): View {
        Gate::authorize('update', $tour);
        $tour->load('vehicle:id,license_plate,label,logbook_mode,odometer_km');

        return view('tours._materialize_dialog', [
            'tour' => $tour,
            'requiresOdometer' => $tour->vehicle?->logbook_mode === true,
        ]);
    }

    public function materialize(Request $request, Tour $tour): RedirectResponse {
        Gate::authorize('update', $tour);

        if (! in_array($tour->status, [TourStatus::InProgress, TourStatus::Completed], true)) {
            return back()->withErrors(['tour' => (string) __('Fahrten lassen sich erst ab einer gestarteten Tour übernehmen.')]);
        }

        $requiresOdometer = $tour->vehicle?->logbook_mode === true;
        $data = $request->validate([
            'odometer_start_km' => [$requiresOdometer ? 'required' : 'nullable', 'integer', 'min:0'],
        ]);

        try {
            $logs = $this->tours->materializeToTravelLogs(
                $tour,
                isset($data['odometer_start_km']) ? (int) $data['odometer_start_km'] : null,
            );
        } catch (TourAlreadyMaterializedException $e) {
            return back()->withErrors(['tour' => ErrorText::for($e)]);
        } catch (LogbookViolationException $e) {
            return back()->withErrors($e->errors);
        }

        return redirect()->route('tours.show', $tour)
            ->with('success', trans_choice(':count Fahrt erzeugt.|:count Fahrten erzeugt.', count($logs)));
    }

    /**
     * Übersichtskarte: alle Touren eines Zeitraums (farbige Routen + Stopps),
     * offene Aufträge mit Koordinaten sowie zuschaltbare Stammdaten-Layer
     * (Kunden, Standorte, Fahrer-Zuhause).
     */
    public function map(Request $request): View {
        Gate::authorize('viewAny', Tour::class);

        /** @var User $auth */
        $auth = Auth::user();
        $target = $this->resolveTargetUser($request, $auth);
        [$from, $to] = $this->resolveRange($request);

        // Farbpalette für Touren (zyklisch).
        $palette = ['#2563eb', '#dc2626', '#16a34a', '#d97706', '#7c3aed', '#0891b2', '#db2777', '#65a30d'];

        $tourQuery = Tour::query()
            ->with(['user:id,name', 'orderedStops:id,tour_id,tour_position,title,address_lat,address_lng,address_city'])
            ->whereBetween('tour_date', [$from->toDateTimeString(), $to->toDateTimeString()]);
        if ($target !== null) {
            $tourQuery->where('user_id', $target->id);
        }
        if ($request->filled('status')) {
            $tourQuery->where('status', (string) $request->query('status'));
        }
        /** @var Collection<int, Tour> $tours */
        $tours = $tourQuery->orderBy('tour_date')->get();

        $routes = [];
        $markers = [];
        foreach ($tours as $i => $tour) {
            $color = $palette[$i % count($palette)];
            $label = ($tour->name ?? ('#' . $tour->id)) . ' · ' . ($tour->user->name ?? '');

            $geometry = $tour->geometryArray();
            if ($geometry !== null) {
                $routes[] = ['geometry' => $geometry, 'color' => $color, 'label' => $label, 'layer' => 'tours'];
            }

            if ($tour->start_lat !== null && $tour->start_lng !== null) {
                $markers[] = [
                    'lat' => (float) $tour->start_lat,
                    'lng' => (float) $tour->start_lng,
                    'label' => __('Start') . ' · ' . $label,
                    'layer' => 'tours',
                    'color' => $color,
                ];
            }
            foreach ($tour->orderedStops as $pos => $stop) {
                if ($stop->address_lat === null || $stop->address_lng === null) {
                    continue;
                }
                $markers[] = [
                    'lat' => (float) $stop->address_lat,
                    'lng' => (float) $stop->address_lng,
                    'label' => ($stop->tour_position ?? ($pos + 1)) . '. ' . $stop->title,
                    // Vollaudit 2026-07 (M14): Kartenpunkt führt zum Auftrag.
                    // Popup ist HTML (Leaflet setzt innerHTML): auch Tour- und Fahrername escapen (S-18-Rest).
                    'popup' => e($label) . '<br><a href="' . e(route('diary.show', $stop)) . '" class="link">' . e((string) $stop->title) . '</a><br>' . e((string) $stop->address_city),
                    'layer' => 'tours',
                    'color' => $color,
                ];
            }
        }

        // Offene, nicht zugewiesene Aufträge mit Koordinaten.
        $openQuery = DiaryEntry::query()
            ->whereNull('tour_id')
            ->whereNotNull('address_lat')
            ->whereNotNull('address_lng')
            ->whereIn('status', [DiaryStatus::Open->value, DiaryStatus::Problem->value])
            ->where('is_archived', false)
            ->whereBetween('scheduled_for', DateRange::days($from, $to));
        foreach ($openQuery->limit(500)->get(['id', 'title', 'address_lat', 'address_lng', 'address_city']) as $entry) {
            $markers[] = [
                'lat' => (float) $entry->address_lat,
                'lng' => (float) $entry->address_lng,
                'label' => $entry->title,
                'layer' => 'open',
                'color' => '#f59e0b',
                // Vollaudit 2026-07 (M14): Kartenpunkt führt zum Auftrag.
                'popup' => __('Offener Auftrag') . '<br><a href="' . e(route('diary.show', $entry)) . '" class="link">' . e((string) $entry->title) . '</a>',
            ];
        }

        // Stammdaten-Layer (zuschaltbar), je Layer gedeckelt (MVP-1173).
        $truncatedLayers = [];
        $customers = Customer::query()->whereNotNull('address_lat')->whereNotNull('address_lng')->orderBy('name')->limit(self::MAX_LAYER_MARKERS + 1)->get(['id', 'name', 'address_lat', 'address_lng']);
        if ($customers->count() > self::MAX_LAYER_MARKERS) {
            $truncatedLayers[] = (string) __('Kunden');
            $customers = $customers->take(self::MAX_LAYER_MARKERS);
        }
        foreach ($customers as $customer) {
            $markers[] = [
                'lat' => (float) $customer->address_lat,
                'lng' => (float) $customer->address_lng,
                'label' => $customer->name,
                'layer' => 'customers',
                'color' => '#0d9488',
            ];
        }
        $sites = Site::query()->whereNotNull('geo_lat')->whereNotNull('geo_lng')->orderBy('name')->limit(self::MAX_LAYER_MARKERS + 1)->get(['id', 'name', 'geo_lat', 'geo_lng']);
        if ($sites->count() > self::MAX_LAYER_MARKERS) {
            $truncatedLayers[] = (string) __('Standorte');
            $sites = $sites->take(self::MAX_LAYER_MARKERS);
        }
        foreach ($sites as $site) {
            $markers[] = [
                'lat' => (float) $site->geo_lat,
                'lng' => (float) $site->geo_lng,
                'label' => $site->name,
                'layer' => 'sites',
                'color' => '#9333ea',
            ];
        }
        // Heimadressen sind Beschäftigtendaten: alle nur für Disposition und Admin, sonst die eigene (MVP-1173).
        $drivers = User::inCurrentOrganization()->whereNotNull('home_lat')->whereNotNull('home_lng');
        if (! $auth->isAdmin() && ! $auth->can(Permission::DispatchManage->value)) {
            $drivers->whereKey($auth->id);
        }
        foreach ($drivers->get(['id', 'name', 'home_lat', 'home_lng']) as $driver) {
            $markers[] = [
                'lat' => (float) $driver->home_lat,
                'lng' => (float) $driver->home_lng,
                'label' => __('Zuhause') . ' · ' . $driver->name,
                'layer' => 'drivers',
                'color' => '#475569',
            ];
        }

        $layers = [
            ['key' => 'tours', 'label' => __('Touren'), 'color' => '#2563eb'],
            ['key' => 'open', 'label' => __('Offene Aufträge'), 'color' => '#f59e0b'],
            ['key' => 'customers', 'label' => __('Kunden'), 'color' => '#0d9488'],
            ['key' => 'sites', 'label' => __('Standorte'), 'color' => '#9333ea'],
            ['key' => 'drivers', 'label' => __('Fahrer (Zuhause)'), 'color' => '#475569'],
        ];

        return view('tours.map', [
            'from' => $from,
            'to' => $to,
            'targetUser' => $target,
            'selectableUsers' => $this->managesTours($auth) ? $this->loadSelectableUsers() : null,
            'statuses' => TourStatus::options(),
            'selectedStatus' => $request->query('status'),
            'markers' => $markers,
            'routes' => $routes,
            'layers' => $layers,
            'tourCount' => $tours->count(),
            'truncatedLayers' => $truncatedLayers,
        ]);
    }

    /**
     * Startzeit (Ortszeit `HH:MM` am Tourtag → UTC) und Startanker aus der
     * Betriebsstätte (Adresse und Koordinaten der Site) (MVP-1174).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function resolveStartAnchor(Tour $tour, array $data): array {
        $resolved = [];
        $tz = $tour->organization !== null ? Tz::ofOrganization($tour->organization) : Tz::current();
        $date = (string) ($data['tour_date'] ?? $tour->tour_date?->toDateString() ?? CarbonImmutable::today($tz)->toDateString());
        if (array_key_exists('planned_start_time', $data)) {
            $time = (string) ($data['planned_start_time'] ?? '');
            $resolved['planned_start_at'] = $time !== '' ? CarbonImmutable::parse($date . ' ' . $time, $tz)->utc() : null;
            unset($data['planned_start_time']);
        }
        if (! empty($data['start_site_id'])) {
            $site = Site::query()->find((int) $data['start_site_id']);
            if ($site instanceof Site && $site->geo_lat !== null && $site->geo_lng !== null) {
                $resolved['start_address'] = trim(implode(' ', array_filter([$site->address_street, $site->address_zip, $site->address_city])) ?: $site->name);
                $resolved['start_lat'] = (string) $site->geo_lat;
                $resolved['start_lng'] = (string) $site->geo_lng;
            }
        }

        return $resolved;
    }

    private function resolveTargetUser(Request $request, User $authUser): ?User {
        return $this->resolveRequestedUserOrAll(
            $request,
            $authUser,
            'Alle Touren verlangen tour.manage.',
            'Fremde Touren verlangen tour.manage.',
            $this->managesTours($authUser),
        );
    }

    /** Touren anderer Fahrer planen und einsehen (Disposition). */
    private function managesTours(User $user): bool {
        return $user->isAdmin() || $user->can(Permission::TourManage->value);
    }

    /** @return Collection<int, User> */
    private function loadSelectableUsers(): Collection {
        /** @var Collection<int, User> $users */
        $users = User::inCurrentOrganization()->orderBy('name')->get(['id', 'name']);

        return $users;
    }

    /** @return Collection<int, Vehicle> */
    private function loadVehicles(): Collection {
        /** @var Collection<int, Vehicle> $vehicles */
        $vehicles = Vehicle::query()->active()->orderBy('label')->get(['id', 'license_plate', 'label']);

        return $vehicles;
    }
}
