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

use App\Enums\Calendar\CalendarShareLevel;
use App\Http\Controllers\Concerns\ResolvesGlobalDateRange;
use App\Http\Controllers\Controller;
use App\Models\Calendar\Event;
use App\Models\Platform\User;
use App\Services\Calendar\{CalendarEventService, CalendarPeriods, HolidayService};
use App\Support\{Sqid, Tz};
use Carbon\CarbonImmutable;
use Illuminate\Http\{JsonResponse, Request};
use Illuminate\Support\Facades\{Auth, Gate};
use Illuminate\View\View;

class CalendarController extends Controller {
    use ResolvesGlobalDateRange;

    /** Zeitraum aus der Kopfzeile; die Reiter wählen darin Monat, Woche oder Tag. */
    public function index(Request $request, HolidayService $holidays, CalendarEventService $service): View {
        [$from, $to] = $this->globalDateRangeBounds();
        $user = $this->authUser();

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

        // Ebenen (MVP-2084): ohne Auswahl alle; die Auswahl reist als `layers[]` in Reitern und Datenabruf mit.
        $shared = $service->sharedLayers($user);
        $labels = [
            CalendarEventService::LAYER_OWN => __('calendar_sharing.layer.own'),
            CalendarEventService::LAYER_DUTY => __('calendar_sharing.layer.duty'),
            CalendarEventService::LAYER_MODULES => __('calendar_sharing.layer.modules'),
        ];
        foreach ($shared as $key => $layer) {
            $labels[$key] = $layer['user']->name . ' · ' . $layer['level']->label();
        }
        $active = $this->requestedLayers($request);
        $active = $active === null ? null : array_values(array_intersect(array_keys($labels), $active));
        $shown = $active ?? array_keys($labels);
        $layers = [];
        foreach ($labels as $key => $label) {
            $on = in_array($key, $shown, true);
            $next = $on ? array_values(array_diff($shown, [$key])) : [...$shown, $key];
            $layers[] = [
                'key' => $key,
                'label' => $label,
                'active' => $on,
                'shared' => isset($shared[$key]),
                // Leere Auswahl bleibt leer, statt auf „alle“ zurückzufallen.
                'href' => route('calendar.index', [
                    'view' => $view,
                    'period' => $periods['active']['key'],
                    'layers' => count($next) === count($labels) ? null : ($next === [] ? ['none'] : $next),
                ]),
            ];
        }
        $layerParam = $active === null ? [] : ['layers' => $active === [] ? ['none'] : $active];

        return view('calendar.index', [
            'view' => $view,
            'periods' => $periods,
            'holidayNames' => $holidayNames,
            'workHours' => (array) config('app.work_hours'),
            'layers' => $layers,
            'layerParam' => $layerParam,
            // Eigene Termine mit Recht, fremde mit Freigabe „bearbeiten“.
            'canCreate' => Gate::allows('createAppointment', Event::class)
                || array_filter($shared, static fn (array $layer): bool => $layer['level']->covers(CalendarShareLevel::Edit)) !== [],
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

        $events = $service->events($start, $end, $user, $teamScope, $filterUserId, $this->requestedLayers($request));

        // Der Kalender zeigt die Wanduhr der Anzeige-Zeitzone; ganztägige Termine tragen nur ein Datum.
        $wallClock = static fn (?string $at): ?string => $at !== null && str_contains($at, 'T')
            ? Tz::toLocal(CarbonImmutable::parse($at))?->format('Y-m-d\TH:i:s')
            : $at;

        return response()->json(array_map(
            static fn (array $event): array => [...$event, 'start' => $wallClock($event['start']), 'end' => $wallClock($event['end'])],
            $events,
        ));
    }

    /** @return list<string>|null null = alle Ebenen */
    private function requestedLayers(Request $request): ?array {
        $layers = $request->query('layers');

        return is_array($layers) ? array_values(array_filter($layers, 'is_string')) : null;
    }
}
