<?php
/*
 * Created on   : Thu May 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : RecurrenceService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Services\Event;

use App\Enums\Event\EventStatus;
use App\Models\Calendar\Event;
use App\Support\Tz;
use Carbon\{CarbonImmutable, CarbonInterface};
use DateTimeImmutable;
use Illuminate\Support\Carbon;
use Recurr\Rule;
use Recurr\Transformer\ArrayTransformer;
use Recurr\Transformer\Constraint\BetweenConstraint;

/**
 * Expandiert RFC-5545-RRULEs des Master-Events und materialisiert daraus
 * konkrete Event-Datensätze (kopiert Felder, setzt series_id=Master).
 *
 * Ausnahmen (Feature 209, MVP-2084): Jede Instanz merkt sich ihren
 * ursprünglichen Beginn (`original_started_at`); verschobene oder abgesagte
 * Instanzen bleiben so stehen. Gelöschte Instanzen stehen als EXDATE in
 * `recurrence_exceptions` am Master. Recurr statt der iCalendar-Klassen des
 * common-toolkit, weil die Regelprüfung ({@see \App\Rules\RecurrenceRule})
 * auch Wiederholungen unter einem Tag zulässt.
 */
class RecurrenceService {
    /** Ändern sie sich am Master, beginnt die Serie ab jetzt neu. */
    private const array TIMING_FIELDS = ['started_at', 'ended_at', 'timezone', 'is_all_day', 'recurrence_rule', 'series_until'];

    /** Folgen dem Master an künftigen Instanzen, die dieses Feld nicht einzeln geändert haben. */
    private const array CONTENT_FIELDS = [
        'title', 'description', 'topic', 'event_type', 'category_id', 'responsible_user_id', 'customer_id',
        'external_contact_note', 'max_participants', 'is_mandatory', 'certificate_valid_months',
    ];

    public function __construct(
        private readonly ArrayTransformer $transformer = new ArrayTransformer(),
    ) {}

    /**
     * @return list<DateTimeImmutable>
     */
    public function expand(Event $master, ?Carbon $until = null): array {
        if (empty($master->recurrence_rule)) {
            return [];
        }

        // In der Zeitzone des Termins rechnen: „wöchentlich 9 Uhr“ bleibt über den
        // Sommerzeitwechsel 9 Uhr Ortszeit; gespeichert wird UTC (MVP-823).
        $timezone = $this->timezoneOf($master);
        $startDate = $master->started_at->copy()->setTimezone($timezone)->toDateTimeImmutable();
        $rule = new Rule($master->recurrence_rule, $startDate, null, $timezone);
        $exceptions = array_map(
            static fn (string $utc): string => CarbonImmutable::parse($utc, 'UTC')->format('Ymd\THis\Z'),
            $this->exceptionsOf($master),
        );
        if ($exceptions !== []) {
            $rule->setExDates([...($rule->getExDates() ?? []), ...$exceptions]);
        }

        $upperBound = $until?->toDateTimeImmutable()
            ?? (new DateTimeImmutable())->modify('+' . (int) config('events.materialization_days', 90) . ' days');
        if ($master->series_until !== null) {
            $lastDay = CarbonImmutable::parse($master->series_until->format('Y-m-d'), $timezone)->endOfDay()->toDateTimeImmutable();
            $upperBound = min($upperBound, $lastDay);
        }
        $lowerBound = $master->series_from !== null
            ? max($startDate, $master->series_from->toDateTimeImmutable())
            : $startDate;

        $constraint = new BetweenConstraint($lowerBound, $upperBound, true);
        $recurrences = $this->transformer->transform($rule, $constraint);

        $dates = [];
        foreach ($recurrences as $recurrence) {
            $dates[] = DateTimeImmutable::createFromInterface($recurrence->getStart());
        }

        return $dates;
    }

    /**
     * Stellt sicher, dass für jedes RRULE-Vorkommen im Materialization-Fenster
     * ein Event existiert. Idempotent über (series_id, ursprünglicher Beginn).
     *
     * @return int  Anzahl neu erzeugter Events.
     */
    public function materialize(Event $master, ?Carbon $until = null): int {
        if ($master->series_id !== null || $master->isCancelled()) {
            return 0;
        }
        $occurrences = $this->expand($master, $until);
        if ($occurrences === []) {
            return 0;
        }

        $timezone = $this->timezoneOf($master);
        $duration = $master->started_at->diffInSeconds($master->ended_at);
        $allDaySpan = (int) CarbonImmutable::parse($master->started_at->copy()->setTimezone($timezone)->format('Y-m-d'))
            ->diffInDays(CarbonImmutable::parse($master->ended_at->copy()->setTimezone($timezone)->format('Y-m-d')));
        $created = 0;

        $existing = Event::query()
            ->where('series_id', $master->getKey())
            ->toBase()
            ->get(['original_started_at', 'started_at'])
            ->map(static fn (object $row): string => Carbon::parse($row->original_started_at ?? $row->started_at)->format('Y-m-d H:i:s'))
            ->all();

        foreach ($occurrences as $occurrence) {
            $start = Carbon::instance($occurrence)->utc();
            // Master selbst auslassen
            if ($start->equalTo($master->started_at)) {
                continue;
            }
            if (in_array($start->format('Y-m-d H:i:s'), $existing, true)) {
                continue;
            }

            // Ganztägig endet am Ende des Ortstags — ein Tag mit Zeitumstellung hat 23 oder 25 Stunden.
            $end = $master->is_all_day
                ? Carbon::instance($occurrence)->setTimezone($timezone)->addDays($allDaySpan)->endOfDay()->utc()
                : $start->copy()->addSeconds($duration);
            Event::create([
                'organization_id' => $master->organization_id,
                'title' => $master->title,
                'description' => $master->description,
                'topic' => $master->topic,
                'event_type' => $master->event_type,
                'category_id' => $master->category_id,
                'started_at' => $start,
                'ended_at' => $end,
                'is_all_day' => $master->is_all_day,
                'timezone' => $master->timezone,
                'status' => $master->status,
                'visibility' => $master->visibility,
                'responsible_user_id' => $master->responsible_user_id,
                'customer_id' => $master->customer_id,
                'external_contact_note' => $master->external_contact_note,
                'max_participants' => $master->max_participants,
                'is_mandatory' => $master->is_mandatory,
                'certificate_valid_months' => $master->certificate_valid_months,
                'series_id' => $master->getKey(),
                'original_started_at' => $start,
                'recurrence_rule' => null, // nur Master trägt die Regel
                'reminder_overrides' => $master->reminder_overrides,
            ]);
            $created++;
        }

        return $created;
    }

    /**
     * Zieht die Instanzen nach einer Änderung am Master nach.
     *
     * - Sichtbarkeit gilt für die ganze Serie, auch rückwirkend: ein privat
     *   gestellter Termin darf in keiner Instanz mehr Details zeigen.
     * - Zeit oder Regel geändert: künftige Instanzen und künftige Ausnahmen
     *   entfallen, die Serie wird ab jetzt neu erzeugt (wie Outlook).
     *   Vergangene Instanzen bleiben Geschichte.
     * - Inhalt geändert: künftige, nicht abgesagte Instanzen übernehmen ein
     *   Feld nur, wenn sie noch den alten Wert des Masters tragen; einzeln
     *   geänderte Felder bleiben.
     *
     * Direkt nach dem Speichern des Masters aufrufen: gelesen wird `getChanges()`.
     *
     * @param array<string, mixed> $before Rohwerte des Masters vor der Änderung
     */
    public function followMaster(Event $master, array $before): void {
        if ($master->series_id !== null) {
            return;
        }
        $changes = array_keys($master->getChanges());
        $changed = static fn (string $field): bool => in_array($field, $changes, true);
        $now = Carbon::now();

        if ($changed('visibility')) {
            $master->occurrences()->get()->each(fn (Event $occurrence): bool => $occurrence->update(['visibility' => $master->visibility]));
        }

        if (array_filter(self::TIMING_FIELDS, $changed) !== []) {
            $master->occurrences()
                ->where(fn ($q) => $q->where('started_at', '>=', $now)->orWhere('original_started_at', '>=', $now))
                ->get()
                ->each(fn (Event $occurrence): ?bool => $occurrence->delete());
            $past = array_values(array_filter($this->exceptionsOf($master), static fn (string $utc): bool => $utc < $now->format('Y-m-d H:i:s')));
            $master->forceFill([
                'recurrence_exceptions' => $past === [] ? null : $past,
                'series_from' => $master->started_at->lt($now) ? $now : null,
            ])->save();
            $this->materialize($master);

            return;
        }

        foreach (self::CONTENT_FIELDS as $field) {
            if (! $changed($field)) {
                continue;
            }
            $master->occurrences()
                ->where('started_at', '>=', $now)
                ->whereNull('cancelled_at')
                ->when(
                    ($before[$field] ?? null) === null,
                    fn ($q) => $q->whereNull($field),
                    fn ($q) => $q->where($field, $before[$field]),
                )
                ->get()
                ->each(fn (Event $occurrence): bool => $occurrence->update([$field => $master->getAttribute($field)]));
        }
    }

    /** Eine Instanz der Serie fällt weg: als EXDATE am Master festhalten, sonst legt die Materialisierung sie wieder an. */
    public function excludeOccurrence(Event $occurrence): void {
        $master = $occurrence->series;
        if ($master === null) {
            return;
        }
        $this->excludeSlot($master, Carbon::parse($occurrence->getRawOriginal('original_started_at') ?? $occurrence->getRawOriginal('started_at'), 'UTC'));
    }

    /** Ein Vorkommen (UTC-Beginn), das noch nicht angelegt ist, fällt weg — etwa auf eine Absage per Mail (MVP-2085). */
    public function excludeSlot(Event $master, CarbonInterface $slot): void {
        $slot = Carbon::instance($slot)->utc()->format('Y-m-d H:i:s');
        $exceptions = $this->exceptionsOf($master);
        if (! in_array($slot, $exceptions, true)) {
            $exceptions[] = $slot;
            sort($exceptions);
            $master->forceFill(['recurrence_exceptions' => $exceptions])->save();
        }
    }

    /** Eine abgesagte Serie sagt auch ihre künftigen Instanzen ab. */
    public function cancelFutureOccurrences(Event $master, ?string $reason): void {
        if ($master->series_id !== null || empty($master->recurrence_rule)) {
            return;
        }
        $master->occurrences()
            ->where('started_at', '>=', Carbon::now())
            ->whereNull('cancelled_at')
            ->get()
            ->each(fn (Event $occurrence): bool => $occurrence->update([
                'status' => EventStatus::Cancelled,
                'cancelled_at' => Carbon::now(),
                'cancel_reason' => $reason,
            ]));
    }

    /** Gelöschte Serie: künftige Instanzen gehen mit, vergangene bleiben als Einzeltermine stehen. */
    public function deleteFutureOccurrences(Event $master): void {
        if ($master->series_id !== null) {
            return;
        }
        $master->occurrences()
            ->where('started_at', '>=', Carbon::now())
            ->get()
            ->each(fn (Event $occurrence): ?bool => $occurrence->delete());
    }

    /** @return list<string> UTC-Beginne ausgenommener Instanzen (`Y-m-d H:i:s`) */
    private function exceptionsOf(Event $master): array {
        return array_values(array_filter($master->recurrence_exceptions ?? [], static fn (string $value): bool => $value !== ''));
    }

    private function timezoneOf(Event $master): string {
        return Tz::isValid($master->timezone) && $master->timezone !== 'UTC'
            ? (string) $master->timezone
            : ($master->organization !== null ? Tz::ofOrganization($master->organization) : Tz::current());
    }
}
