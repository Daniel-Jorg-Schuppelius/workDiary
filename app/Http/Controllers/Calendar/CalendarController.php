<?php
/*
 * Created on   : Sun May 25 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : CalendarController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Http\Controllers\Calendar;

use App\Http\Controllers\Concerns\ResolvesGlobalDateRange;
use App\Http\Controllers\Controller;
use App\Models\Platform\User;
use App\Services\Calendar\{CalendarEventService, CalendarPeriods, HolidayService};
use App\Support\{Sqid, Tz};
use Carbon\CarbonImmutable;
use Illuminate\Http\{JsonResponse, Request};
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class CalendarController extends Controller {
    use ResolvesGlobalDateRange;

    /** Zeitraum aus der Kopfzeile; die Reiter wählen darin Monat, Woche oder Tag. */
    public function index(Request $request, HolidayService $holidays): View {
        [$from, $to] = $this->globalDateRangeBounds();

        $requestedView = (string) $request->query('view', '');
        $view = in_array($requestedView, CalendarPeriods::VIEWS, true) ? $requestedView : CalendarPeriods::defaultView($from, $to);
        $periods = CalendarPeriods::split($view, $from, $to, (string) $request->query('period', ''));

        // Das Monatsraster zeigt auch die Randtage der Nachbarmonate.
        $day = CarbonImmutable::parse($periods['active']['start'], 'UTC')->startOfWeek();
        $last = CarbonImmutable::parse($periods['active']['end'], 'UTC')->addWeek();
        $holidayNames = [];
        for (; $day->lt($last); $day = $day->addDay()) {
            if (($name = $holidays->nameFor($day)) !== null) {
                $holidayNames[$day->toDateString()] = $name;
            }
        }

        return view('calendar.index', [
            'view' => $view,
            'periods' => $periods,
            'holidayNames' => $holidayNames,
            'workHours' => (array) config('app.work_hours'),
        ]);
    }

    public function events(Request $request, CalendarEventService $service): JsonResponse {
        /** @var User|null $user */
        $user = Auth::user();
        abort_if($user === null, 401);

        // Guard statt Roh-Parse (Vollscan 2026-08-23, B10): Müll-Input fällt
        // auf den Monat zurück statt als 500 zu enden.
        [$start, $end] = $this->resolveNamedRangeWithDefault($request, 'start', 'end', static fn (): array => [
            Tz::today()->startOfMonth(),
            Tz::today()->endOfMonth(),
        ]);

        $teamScope = $request->boolean('team') && $user->isAdmin();
        $rawFilterUser = (string) $request->query('user', '');
        $filterUserId = Sqid::decodeOrNumeric(User::class, $rawFilterUser);

        $events = $service->events($start, $end, $user, $teamScope, $filterUserId);

        // Der Kalender zeigt die Wanduhr der Anzeige-Zeitzone; ganztägige Termine tragen nur ein Datum.
        $wallClock = static fn (?string $at): ?string => $at !== null && str_contains($at, 'T')
            ? Tz::toLocal(CarbonImmutable::parse($at))?->format('Y-m-d\TH:i:s')
            : $at;

        return response()->json(array_map(
            static fn (array $event): array => [...$event, 'start' => $wallClock($event['start']), 'end' => $wallClock($event['end'])],
            $events,
        ));
    }
}
