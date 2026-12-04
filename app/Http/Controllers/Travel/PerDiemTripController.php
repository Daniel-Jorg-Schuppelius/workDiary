<?php
/*
 * Created on   : Fri May 22 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PerDiemTripController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Http\Controllers\Travel;

use App\Enums\Expense\PerDiemTripStatus;
use App\Http\Controllers\Concerns\{ResolvesCurrentOrganization, ResolvesGlobalDateRange};
use App\Http\Controllers\Controller;
use App\Http\Requests\Travel\{SavePerDiemDayRequest, SavePerDiemTripRequest};
use App\Models\Customer\Customer;
use App\Models\Platform\User;
use App\Models\Project\Project;
use App\Models\Travel\{PerDiemDay, PerDiemTrip, TravelLog};
use App\Services\Expense\{PerDiemEligibilityChecker, PerDiemTripService};
use App\Support\{SortableQuery, Tz};
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\{Auth, Gate};
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class PerDiemTripController extends Controller {
    use ResolvesCurrentOrganization;
    use ResolvesGlobalDateRange;

    public function __construct(
        private readonly PerDiemTripService $service,
        private readonly PerDiemEligibilityChecker $eligibility,
    ) {}

    public function index(Request $request): View {
        Gate::authorize('viewAny', PerDiemTrip::class);

        [$from, $to] = $this->resolveRange($request);

        $statusFilter = $request->string('status')->toString();
        $statusEnum = $statusFilter !== '' ? PerDiemTripStatus::tryFrom($statusFilter) : null;

        $query = PerDiemTrip::query()
            ->with(['project:id,name', 'customer:id,name', 'days'])
            ->where('user_id', Auth::id())
            ->whereBetween('started_at', Tz::dayBounds($from, $to));

        if ($statusEnum !== null) {
            $query->where('status', $statusEnum->value);
        }

        [$sort, $dir] = SortableQuery::apply($query, $request, [
            'started_at' => 'started_at',
            'location' => 'location',
            'status' => 'status',
        ], 'started_at', 'desc');

        $trips = $query->paginate(25)->withQueryString();

        $totals = [
            'count' => (int) PerDiemTrip::query()
                ->where('user_id', Auth::id())
                ->whereBetween('started_at', Tz::dayBounds($from, $to))
                ->count(),
            'amount' => (float) PerDiemTrip::query()
                ->where('user_id', Auth::id())
                ->whereBetween('started_at', Tz::dayBounds($from, $to))
                ->withSum('days as days_amount_sum', 'amount')
                ->get()
                ->sum('days_amount_sum'),
            'open' => (int) PerDiemTrip::query()
                ->where('user_id', Auth::id())
                ->where('status', PerDiemTripStatus::Draft->value)
                ->count(),
        ];

        return view('per-diem-trips.index', [
            'trips' => $trips,
            'from' => $from,
            'to' => $to,
            'totals' => $totals,
            'sort' => $sort,
            'dir' => $dir,
            'statusFilter' => $statusFilter,
            'statusOptions' => PerDiemTripStatus::cases(),
        ]);
    }

    public function create(): View {
        Gate::authorize('create', PerDiemTrip::class);

        return view('per-diem-trips._form_dialog', [
            'trip' => null,
            'date' => Tz::today()->toDateString(),
            'eligibility' => null,
        ] + $this->formData());
    }

    public function store(SavePerDiemTripRequest $request): RedirectResponse {
        Gate::authorize('create', PerDiemTrip::class);

        $data = $request->validated();
        $data['user_id'] = Auth::id();
        /** @var User $user */
        $user = Auth::user();
        $data['organization_id'] = $this->currentOrganization()->id;

        $trip = $this->service->create($data);

        return redirect()->route('per-diem-trips.show', $trip)
            ->with('success', __('Reise angelegt.'));
    }

    public function show(PerDiemTrip $perDiemTrip): View {
        Gate::authorize('view', $perDiemTrip);

        $perDiemTrip->load(['days', 'project:id,name', 'customer:id,name', 'expense:id,status', 'travelLog:id,started_at,ended_at']);
        $eligibility = $this->eligibility->check($perDiemTrip);

        return view('per-diem-trips.show', [
            'trip' => $perDiemTrip,
            'eligibility' => $eligibility,
        ]);
    }

    public function edit(PerDiemTrip $perDiemTrip): View {
        Gate::authorize('update', $perDiemTrip);

        return view('per-diem-trips._form_dialog', [
            'trip' => $perDiemTrip,
            'date' => Tz::day($perDiemTrip->started_at)->toDateString(),
            'eligibility' => $this->eligibility->check($perDiemTrip),
        ] + $this->formData());
    }

    public function update(SavePerDiemTripRequest $request, PerDiemTrip $perDiemTrip): RedirectResponse {
        Gate::authorize('update', $perDiemTrip);

        $this->service->update($perDiemTrip, $request->validated());

        return redirect()->route('per-diem-trips.show', $perDiemTrip)
            ->with('success', __('Reise aktualisiert.'));
    }

    public function destroy(PerDiemTrip $perDiemTrip): RedirectResponse {
        Gate::authorize('delete', $perDiemTrip);

        $this->service->delete($perDiemTrip);

        return redirect()->toList('per-diem-trips.index')
            ->with('success', __('Reise gelöscht.'));
    }

    public function updateDay(SavePerDiemDayRequest $request, PerDiemTrip $perDiemTrip, PerDiemDay $day): RedirectResponse {
        Gate::authorize('update', $perDiemTrip);

        abort_unless($day->per_diem_trip_id === $perDiemTrip->id, 404);

        $this->service->updateDay($day, $request->validated());

        return redirect()->route('per-diem-trips.show', $perDiemTrip)
            ->with('success', __('Tag aktualisiert.'));
    }

    public function convert(PerDiemTrip $perDiemTrip): RedirectResponse {
        Gate::authorize('convert', $perDiemTrip);

        $expense = $this->service->convertToExpense($perDiemTrip);

        return redirect()->toList('expenses.index')
            ->with('success', __('Spese :id aus Reise erzeugt und zur Genehmigung eingereicht.', ['id' => $expense->id]));
    }

    public function cancel(PerDiemTrip $perDiemTrip): RedirectResponse {
        Gate::authorize('cancel', $perDiemTrip);

        $this->service->cancel($perDiemTrip);

        return redirect()->toList('per-diem-trips.index')
            ->with('success', __('Reise storniert.'));
    }

    /**
     * Erzeugt die Reisekostenabrechnung als PDF (Verpflegungspauschale je Tag inkl. Kürzungen).
     */
    public function pdf(PerDiemTrip $perDiemTrip): SymfonyResponse {
        Gate::authorize('view', $perDiemTrip);

        $perDiemTrip->load(['days', 'user:id,name,email', 'project:id,name', 'customer:id,name']);

        $slug = Str::slug($perDiemTrip->location ?: 'reise');
        $date = $perDiemTrip->startDay()->toDateString();
        $filename = sprintf('verpflegungspauschale-%s-%s-%d.pdf', $date, $slug ?: 'reise', $perDiemTrip->id);

        // View→PDF über den zentralen Renderer (C15; Vollaudit 2026-07, N27) — design-frei.
        $bytes = app(\App\Services\DocumentDesign\DocumentDesignRenderer::class)->renderPdf(
            \App\Enums\DocumentDesign\RenderDocumentKind::Report,
            'per-diem-trips.pdf',
            ['trip' => $perDiemTrip],
            null,
        );

        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }

    public function fromTravelLog(TravelLog $travelLog): RedirectResponse {
        Gate::authorize('create', PerDiemTrip::class);
        abort_unless($travelLog->user_id === Auth::id(), 403);

        $trip = $this->service->createFromTravelLog($travelLog);

        // Auf die Reise, nicht auf die Liste: Die zeigt den laufenden Monat, eine ältere Fahrt stünde dort nicht (MVP-1969).
        return redirect()->route('per-diem-trips.show', $trip)
            ->with('success', __('Verpflegungspauschale aus Fahrt erzeugt – bitte Mahlzeiten prüfen.'))
            ->with('open_dialog', route('per-diem-trips.edit', $trip));
    }

    /** @return array<string, mixed> */
    private function formData(): array {
        $userId = Auth::id();

        return [
            'projects' => Project::query()->orderBy('name')->get(['id', 'name', 'customer_id', 'foreign_customer_id']),
            'customers' => Customer::query()->orderBy('name')->get(['id', 'name', 'address_city', 'country']),
            'travelLogs' => TravelLog::query()
                ->where('user_id', $userId)
                ->orderByDesc('started_at')
                ->limit(50)
                ->get(['id', 'started_at', 'ended_at', 'from_address', 'to_address']),
            'countries' => ['DE'],
            // Dreimonatsfrist (§ 9 Abs. 4a EStG) je Tätigkeitsstätte: bisherige Schlüssel zur Wiederverwendung.
            'workplaceKeys' => PerDiemTrip::query()
                ->where('user_id', $userId)
                ->whereNotNull('workplace_key')
                ->distinct()
                ->orderBy('workplace_key')
                ->limit(100)
                ->pluck('workplace_key')
                ->all(),
        ];
    }
}
