<?php
/*
 * Created on   : Fri Jul 10 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : RentalCalendarController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\Rental;

use App\Enums\Rental\{RentalReservationKind, RentalReservationStatus};
use App\Http\Controllers\Concerns\ResolvesGlobalDateRange;
use App\Http\Controllers\Controller;
use App\Models\Asset\Asset;
use App\Models\Rental\{RentalCase, RentalProfile, RentalReservation};
use App\Rules\ExistsInCurrentOrganization;
use App\Services\Calendar\{CalendarPeriods, HolidayService};
use App\Services\Rental\RentalAvailabilityService;
use App\Services\UI\DateRangeContext;
use App\Support\{ErrorText, Sqid, Tz};
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\{Rule, ValidationException};

/**
 * Verfügbarkeitskalender (MVP-260): Monatssicht über Belegungsfenster
 * (Reservierung/Verleih/Wartung/Reinigung/Transport) je Gerät oder
 * Gerätegruppe; manuelle Fenster (z. B. Wartung) werden hier gepflegt.
 */
class RentalCalendarController extends Controller {
    use ResolvesGlobalDateRange;

    public function __construct(private readonly RentalAvailabilityService $availability) {}

    public function index(Request $request, HolidayService $holidays): View {
        Gate::authorize('viewAny', RentalCase::class);

        $bookmarked = DateRangeContext::monthFromQuery($request);
        if ($bookmarked !== null) {
            app(DateRangeContext::class)->show(...$bookmarked);
        }
        [$from, $to] = $this->globalDateRangeBounds();
        $periods = CalendarPeriods::split(CalendarPeriods::VIEW_MONTH, $from, $to, (string) $request->query('period', ''));
        $month = Carbon::parse($periods['active']['start']);

        $groupCode = $request->string('group')->toString() ?: null;
        $assetId = $request->filled('asset_id')
            ? Sqid::decodeOrNumeric(Asset::class, $request->input('asset_id'))
            : null;

        $reservations = RentalReservation::query()
            ->active()
            ->with(['asset', 'rentalCase.customer'])
            ->where('starts_at', '<', $month->copy()->endOfMonth()->addDays(14))
            ->where('ends_at', '>', $month->copy()->subDays(14))
            ->when($assetId !== null, fn($q) => $q->where('asset_id', $assetId))
            ->when($groupCode !== null, fn($q) => $q->whereHas(
                'asset.rentalProfile',
                fn($p) => $p->where('group_code', $groupCode),
            ))
            ->orderBy('starts_at')
            ->get();

        // Belegungsfenster (inkl. Puffer) auf Kalendertage verteilen.
        $itemsByDay = [];
        $shown = [];
        foreach ($reservations as $reservation) {
            // Kalendertage sind Ortszeit, die Belegung UTC (MVP-823).
            $cursor = $reservation->blockedFrom()->copy()->setTimezone(Tz::current())->startOfDay();
            $last = $reservation->blockedUntil()->copy()->setTimezone(Tz::current());

            while ($cursor <= $last) {
                if ($cursor->isSameMonth($month)) {
                    $itemsByDay[$cursor->toDateString()][] = $reservation;
                    $shown[$reservation->id] = true;
                }
                $cursor->addDay();
            }
        }

        return view('rental.calendar', [
            'holidays' => $holidays,
            'month' => $month,
            'periods' => $periods,
            'itemsByDay' => $itemsByDay,
            // Fenster ohne Akte enden nur hier (Storno); Aktenfenster steuert die Akte.
            'freeWindows' => $reservations
                ->filter(fn (RentalReservation $reservation): bool => $reservation->rental_case_id === null && isset($shown[$reservation->id]))
                ->values(),
            'assets' => $this->rentableAssets(),
            'groups' => RentalProfile::query()
                ->whereNotNull('group_code')
                ->distinct()
                ->orderBy('group_code')
                ->pluck('group_code'),
            'filterAsset' => $assetId,
            'filterGroup' => $groupCode,
        ]);
    }

    /** Dialog „Belegungsfenster eintragen"; Beginn ist die volle Stunde, Dauer ein Tag. */
    public function create(): View {
        Gate::authorize('create', RentalCase::class);

        return view('rental._window_dialog', [
            'assets' => $this->rentableAssets(),
            'kinds' => array_filter(
                RentalReservationKind::cases(),
                static fn (RentalReservationKind $kind): bool => ! in_array($kind, [RentalReservationKind::Rental, RentalReservationKind::Hard], true),
            ),
            'start' => Tz::now()->startOfHour(),
        ]);
    }

    /**
     * Manuelles Belegungsfenster (Wartung/Reinigung/Transport/Vormerkung).
     */
    public function store(Request $request): RedirectResponse {
        Gate::authorize('create', RentalCase::class);

        if ($request->filled('asset_id')) {
            $request->merge(['asset_id' => Sqid::decodeOrNumeric(Asset::class, $request->input('asset_id'))]);
        }

        $data = $request->validate([
            'asset_id' => ['required', 'integer', new ExistsInCurrentOrganization('assets')],
            'kind' => ['required', Rule::enum(RentalReservationKind::class)],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $kind = RentalReservationKind::from($data['kind']);
        $asset = Asset::query()->whereKey($data['asset_id'])->firstOrFail();

        // Schreibstelle im Service (MVP-714): Kind-Regel + Konfliktprüfung
        // gelten identisch für manuelle Fenster und Portal-Anfragen.
        try {
            $this->availability->createWindow(
                $asset,
                $kind,
                Carbon::instance(Tz::parse((string) $data['starts_at'])),
                Carbon::instance(Tz::parse((string) $data['ends_at'])),
                $data['note'] ?? null,
                $request->user()?->id,
            );
        } catch (\InvalidArgumentException $e) {
            throw ValidationException::withMessages(['kind' => ErrorText::for($e)]);
        } catch (\App\Exceptions\RentalConflictException $e) {
            throw ValidationException::withMessages(['starts_at' => $e->getMessage()]);
        }

        return back()->with('status', __('Belegungsfenster eingetragen.'));
    }

    public function cancel(Request $request, RentalReservation $reservation): RedirectResponse {
        Gate::authorize('create', RentalCase::class);

        if ($reservation->rental_case_id !== null) {
            return back()->withErrors(['reservation' => __('Aktenreservierungen werden über die Verleihakte gesteuert.')]);
        }

        if ($reservation->status !== RentalReservationStatus::Active) {
            return back()->withErrors(['reservation' => __('Das Belegungsfenster ist nicht mehr aktiv.')]);
        }

        $reservation->forceFill(['status' => RentalReservationStatus::Cancelled, 'cancelled_at' => now()])->save();

        return back()->with('status', __('Belegungsfenster storniert.'));
    }

    /** @return Collection<int, Asset> */
    private function rentableAssets(): Collection {
        return Asset::query()
            ->inOperation()
            ->whereHas('rentalProfile', fn ($q) => $q->where('is_rentable', true))
            ->orderBy('name')
            ->get(['id', 'name']);
    }
}
