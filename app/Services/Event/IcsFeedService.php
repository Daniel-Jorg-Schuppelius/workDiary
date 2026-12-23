<?php
/*
 * Created on   : Thu May 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : IcsFeedService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Services\Event;

use App\Enums\Event\EventVisibility;
use App\Enums\Vacation\VacationStatus;
use App\Models\Absence\Vacation;
use App\Models\Applications\JobApplicationInterview;
use App\Models\Calendar\{AppointmentRequest, Event};
use App\Models\Platform\{Organization, User};
use App\Models\Schedule\ScheduledShift;
use App\Services\Calendar\CalendarEventService;
use App\Support\Tz;
use Carbon\CarbonImmutable;
use DateTimeZone;
use Spatie\IcalendarGenerator\Components\{Calendar, Event as IcsEvent};
use Spatie\IcalendarGenerator\Enums\Classification;

/**
 * Generiert ICS-Feeds für Events. Berücksichtigt Sichtbarkeit (interne
 * Events nur für Mitarbeitende, externe für Mandant/Kunden-Sicht etc.)
 * und filtert auf einen sinnvollen Zeitraum (-30/+180 Tage).
 */
class IcsFeedService {
    public function feedForUser(User $user): string {
        $from = now()->subDays(30);
        $to = now()->addDays(180);
        $events = Event::query()
            ->with(['rooms', 'category'])
            ->whereNull('cancelled_at')
            ->forUser($user)
            ->where('started_at', '>=', $from)
            ->where('started_at', '<=', $to)
            ->orderBy('started_at')
            ->get();

        // Termine der Module wie im Kalender, etwa Ausschreibungsfristen (MVP-1299); `feed: false` bleibt im System (Geburtstage, Feature 217).
        $moduleEvents = array_map(
            fn (array $event): IcsEvent => $this->toIcsModuleEvent($event),
            array_values(array_filter(app(CalendarEventService::class)->moduleEvents($from, $to, $user), static fn (array $event): bool => ($event['feed'] ?? true) !== false)),
        );

        return $this->build($events->all(), 'workDiary – Persönlicher Kalender', $moduleEvents);
    }

    /**
     * Gemeinsamer Feed EINER Organisation: alle Termine mit Visibility=Public.
     *
     * Bis 2026-09-13 lief das ohne Anmeldung und über alle Mandanten hinweg —
     * Titel, Ort und Räume jedes als „öffentlich" markierten Termins lagen im
     * offenen Netz, und kein Mandant konnte verhindern, neben fremden zu
     * stehen. Der Feed hing an keiner Oberfläche; „öffentlich" wirkt sonst
     * nirgends mandantenübergreifend (Mandanten-Review 2026-09-13).
     */
    public function feedPublic(Organization $organization): string {
        $events = Event::query()
            ->withoutGlobalScopes()
            ->where('organization_id', $organization->id)
            ->with(['rooms', 'category'])
            ->whereNull('cancelled_at')
            ->where('visibility', EventVisibility::Public->value)
            ->where('started_at', '>=', now()->subDays(30))
            ->where('started_at', '<=', now()->addDays(365))
            ->orderBy('started_at')
            ->get();

        return $this->build($events->all(), 'workDiary – Öffentliche Veranstaltungen: ' . $organization->name);
    }

    /**
     * Persönlicher Schedule-Feed: genehmigte Urlaube + veröffentlichte
     * Schichten des Users. Wird via Token öffentlich abgerufen, damit
     * externe Kalender (Google/Outlook/Apple) per URL-Subscribe synchronisieren.
     */
    public function feedPersonalSchedule(User $user): string {
        $tz = new DateTimeZone((string) config('app.timezone', 'Europe/Berlin'));

        $calendar = Calendar::create('workDiary – ' . $user->name)
            ->productIdentifier((string) config('events.ics.product_id', '-//workDiary//Schedule//DE'))
            ->refreshInterval(60);

        $vacations = Vacation::query()
            ->where('user_id', $user->id)
            ->where('status', VacationStatus::Approved->value)
            ->where('end_date', '>=', Tz::today()->subYear()->toDateString())
            ->orderBy('start_date')
            ->get();

        foreach ($vacations as $v) {
            // DTEND ist bei VALUE=DATE exklusiv → +1 Tag (intern via fullDay())
            $vac = IcsEvent::create(__('Urlaub: :name', ['name' => $user->name]))
                ->uniqueIdentifier('vacation-' . $v->id . '@workdiary')
                ->fullDay()
                ->startsAt($v->start_date->copy()->toDateTimeImmutable())
                ->endsAt($v->end_date->copy()->addDay()->toDateTimeImmutable());

            $calendar->event($vac);
        }

        $shifts = ScheduledShift::query()
            ->with('shiftType')
            ->where('user_id', $user->id)
            ->where('date', '>=', Tz::today()->subMonths(2)->toDateString())
            ->orderBy('date')
            ->get();

        foreach ($shifts as $s) {
            if (! $s->start_time || ! $s->end_time) {
                continue;
            }
            $date = $s->date->format('Y-m-d');
            $start = CarbonImmutable::parse($date . ' ' . $s->start_time, $tz);
            $end = CarbonImmutable::parse($date . ' ' . $s->end_time, $tz);
            if ($end->lessThanOrEqualTo($start)) {
                $end = $end->addDay();
            }

            $label = $s->shiftType->name ?? __('Schicht');
            $ics = IcsEvent::create((string) $label)
                ->uniqueIdentifier('shift-' . $s->id . '@workdiary')
                ->startsAt($start->toDateTimeImmutable())
                ->endsAt($end->toDateTimeImmutable())
                ->withoutTimezone();

            $calendar->event($ics);
        }

        return $calendar->get();
    }

    /**
     * Einzel-Event-ICS-Dokument (VCALENDAR mit genau einem VEVENT) für das
     * idempotente CalDAV-Publish (Feature 058, MVP-126). Nutzt dieselbe TZ-/
     * UID-/Sichtbarkeits-Abbildung wie die Lese-Feeds.
     */
    public function documentForEvent(Event $event): string {
        $tz = new DateTimeZone((string) config('app.timezone', 'Europe/Berlin'));

        return Calendar::create($event->title)
            ->productIdentifier((string) config('events.ics.product_id', '-//workDiary//Events//DE'))
            ->event($this->toIcsEvent($event, $tz))
            ->get();
    }

    /**
     * Stabile ICS-UID eines Terminwunsches (Feature 095) — für die
     * Invitee-Bestätigung eines bestätigten Calendly-Termins.
     */
    public static function appointmentUid(AppointmentRequest $appointment): string {
        return 'appointment-' . $appointment->sqid . '@workdiary';
    }

    /**
     * Einzel-Termin-ICS-Dokument (VCALENDAR mit genau einem VEVENT) für die
     * Invitee-Bestätigung eines bestätigten Calendly-Terminwunsches (Feature 095).
     */
    public function documentForAppointment(AppointmentRequest $appointment): string {
        $start = $appointment->start_at?->copy() ?? CarbonImmutable::now();
        $end = $appointment->end_at?->copy() ?? $start->copy()->addMinutes(30);
        $title = (string) ($appointment->service_label ?? __('Termin'));

        $event = IcsEvent::create($title)
            ->uniqueIdentifier(self::appointmentUid($appointment))
            ->startsAt($start->toDateTimeImmutable())
            ->endsAt($end->toDateTimeImmutable());

        return Calendar::create($title)
            ->productIdentifier((string) config('events.ics.product_id', '-//workDiary//Appointments//DE'))
            ->event($event)
            ->get();
    }

    /** Einzel-ICS eines Bewerbungsgesprächs (MVP-925) für die Bestätigung an den Bewerber. */
    public function documentForInterview(JobApplicationInterview $interview, int $durationMinutes = 60): string {
        $start = CarbonImmutable::instance($interview->scheduled_at);
        $title = (string) __('recruiting.offer.ics_title');

        return Calendar::create($title)
            ->productIdentifier((string) config('events.ics.product_id', '-//workDiary//Recruiting//DE'))
            ->event(IcsEvent::create($title)
                ->uniqueIdentifier('interview-' . $interview->sqid . '@workdiary')
                ->startsAt($start->toDateTimeImmutable())
                ->endsAt($start->addMinutes(max(15, $durationMinutes))->toDateTimeImmutable()))
            ->get();
    }

    /**
     * Stabile CalDAV-/ICS-UID einer Schicht bzw. eines Urlaubs (Feature 058,
     * Rang 17). Sqid-basiert (opake ID, verrät der externen Collection keine
     * laufenden Zähler).
     */
    public static function shiftUid(ScheduledShift $shift): string {
        return 'shift-' . $shift->sqid . '@workdiary';
    }

    public static function vacationUid(Vacation $vacation): string {
        return 'vacation-' . $vacation->sqid . '@workdiary';
    }

    /**
     * Einzel-ICS-Dokument (ein VEVENT) einer Schicht für das CalDAV-Publish
     * (Feature 058, Rang 17). Zeitbasiert, lokale TZ; über Mitternacht → +1 Tag.
     * Voraussetzung: Start-/Endzeit gesetzt (der Aufrufer filtert das).
     */
    public function documentForShift(ScheduledShift $shift): string {
        $tz = new DateTimeZone((string) config('app.timezone', 'Europe/Berlin'));
        $date = $shift->date->format('Y-m-d');
        $start = CarbonImmutable::parse($date . ' ' . $shift->start_time, $tz);
        $end = CarbonImmutable::parse($date . ' ' . $shift->end_time, $tz);
        if ($end->lessThanOrEqualTo($start)) {
            $end = $end->addDay();
        }

        $label = $shift->shiftType->name ?? __('Schicht');
        $ics = IcsEvent::create((string) $label)
            ->uniqueIdentifier(self::shiftUid($shift))
            ->startsAt($start->toDateTimeImmutable())
            ->endsAt($end->toDateTimeImmutable())
            ->createdAt(($shift->updated_at ?? $shift->created_at ?? $start)->toDateTimeImmutable())
            ->withoutTimezone();

        return Calendar::create((string) $label)
            ->productIdentifier((string) config('events.ics.product_id', '-//workDiary//Schedule//DE'))
            ->event($ics)
            ->get();
    }

    /**
     * Einzel-ICS-Dokument (ein Ganztags-VEVENT) eines Urlaubs für das
     * CalDAV-Publish (Feature 058, Rang 17). DTEND ist bei VALUE=DATE exklusiv
     * → +1 Tag (über fullDay()).
     */
    public function documentForVacation(Vacation $vacation): string {
        $name = (string) __('Urlaub: :name', ['name' => $vacation->user->name ?? '']);
        $vac = IcsEvent::create($name)
            ->uniqueIdentifier(self::vacationUid($vacation))
            ->fullDay()
            ->startsAt($vacation->start_date->copy()->toDateTimeImmutable())
            ->endsAt($vacation->end_date->copy()->addDay()->toDateTimeImmutable())
            // DTSTAMP an den Datensatz binden — wie beim Schicht-Dokument.
            ->createdAt(($vacation->updated_at ?? $vacation->created_at ?? $vacation->start_date)->toDateTimeImmutable());

        return Calendar::create($name)
            ->productIdentifier((string) config('events.ics.product_id', '-//workDiary//Schedule//DE'))
            ->event($vac)
            ->get();
    }

    /**
     * @param array<int, Event> $events
     * @param list<IcsEvent> $extra
     */
    private function build(array $events, string $name, array $extra = []): string {
        $calendar = Calendar::create($name)
            ->productIdentifier((string) config('events.ics.product_id', '-//workDiary//Events//DE'))
            ->refreshInterval(60);

        $tz = new DateTimeZone((string) config('app.timezone', 'Europe/Berlin'));

        foreach ($events as $event) {
            $calendar->event($this->toIcsEvent($event, $tz));
        }
        foreach ($extra as $event) {
            $calendar->event($event);
        }

        return $calendar->get();
    }

    /**
     * Modultermin als ICS: Fristen (nur Datum) ganztägig, sonst ein Zeitpunkt.
     * DTSTAMP am Termin, damit der Feed bei unverändertem Stand gleich bleibt.
     *
     * @param  array{id: string, title: string, start: string, end: string|null, tone: string, url: string|null}  $event
     */
    private function toIcsModuleEvent(array $event): IcsEvent {
        $start = CarbonImmutable::parse($event['start'])->toDateTimeImmutable();
        $ics = IcsEvent::create($event['title'])
            ->uniqueIdentifier($event['id'] . '@workdiary')
            ->startsAt($start)
            ->createdAt($start)
            ->withoutTimezone();
        if (strlen($event['start']) === 10) {
            $ics->fullDay();
        }
        if ($event['url'] !== null) {
            $ics->url($event['url']);
        }

        return $ics;
    }

    /** Bildet ein Event auf eine ICS-Event-Komponente ab (Feed + CalDAV-Publish teilen diese Abbildung). */
    private function toIcsEvent(Event $event, DateTimeZone $tz): IcsEvent {
        $start = $event->started_at->copy()->setTimezone($tz);
        $end = $event->ended_at->copy()->setTimezone($tz);

        $location = $event->rooms
            ->map(fn($r) => trim($r->building . ' ' . $r->name))
            ->filter()
            ->implode(', ');

        // Ganztägig als Datum in der Zeitzone des Termins; DTEND ist bei VALUE=DATE exklusiv (MVP-2084).
        if ($event->is_all_day) {
            $eventTz = Tz::isValid($event->timezone) && $event->timezone !== 'UTC' ? (string) $event->timezone : $tz->getName();
            $start = CarbonImmutable::parse($event->started_at->copy()->setTimezone($eventTz)->format('Y-m-d'), $tz);
            $end = CarbonImmutable::parse($event->ended_at->copy()->setTimezone($eventTz)->format('Y-m-d'), $tz)->addDay();
        }

        $ics = IcsEvent::create($event->title)
            ->uniqueIdentifier($event->icsUid())
            ->startsAt($start->toDateTimeImmutable())
            ->endsAt($end->toDateTimeImmutable())
            // DTSTAMP an den Termin binden, nicht an den Erzeugungszeitpunkt:
            // Die Bibliothek setzt sonst `now()`, und damit unterscheidet sich
            // dasselbe unveränderte Ereignis bei jedem Aufruf. Der Publish
            // vergleicht das Dokument über einen Hash — mit wanderndem DTSTAMP
            // gälte jeder Termin bei JEDEM Lauf als geändert und würde erneut
            // hochgeladen (Befund 2026-08-21).
            // Ohne withoutTimezone(): started_at ist UTC und wird mit „Z“ ausgegeben; eine
            // schwebende Zeit läse der Kalender des Abonnenten als seine Ortszeit.
            ->createdAt(($event->updated_at ?? $event->created_at ?? $start)->toDateTimeImmutable());
        if ($event->is_all_day) {
            $ics->fullDay();
        }

        if (! empty($event->description)) {
            $ics->description($event->description);
        }
        if ($location !== '') {
            $ics->address($location);
        }
        $ics->classification(match ($event->visibility) {
            EventVisibility::Public => Classification::Public,
            EventVisibility::External => Classification::Public,
            EventVisibility::Internal, EventVisibility::Private => Classification::Private,
        });

        return $ics;
    }
}
