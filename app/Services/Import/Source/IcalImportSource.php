<?php
/*
 * Created on   : Sun Jul 20 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : IcalImportSource.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Import\Source;

use App\Enums\Import\ImportErrorCode;
use App\Services\Import\{EntitySpec, ValidationIssue};
use App\Services\Import\Source\Ical\IcalEvent;
use App\Support\IcalSeries;
use CommonToolkit\Entities\ICalendar\{Document, Event};
use CommonToolkit\Helper\Data\EmailHelper;
use CommonToolkit\Helper\FileSystem\File as ToolkitFile;
use CommonToolkit\Parsers\ICalendarParser;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;

/**
 * iCal-Quelle (MVP-438) auf dem iCalendar-Parser des common-toolkit (MVP-965).
 *
 * Liest `VEVENT`s aus einer `.ics`-Datei (insbesondere Outlook-Exporte) und
 * bildet sie über einen {@see IcalEventMapper} auf die kanonischen Spalten der
 * Ziel-Entität ab. Bewusst konservativ:
 *
 * - **Ganztags-Events** und Events **ohne Uhrzeit** werden übersprungen
 *   (Hinweiszeile) — sie sind keine belastbaren Kommen/Gehen-Intervalle.
 * - **`TRANSP:TRANSPARENT`** (frei/OOF) wird für Stempelungen übersprungen
 *   ({@see IcalEventMapper::skipsTransparent()}).
 * - **Serien (`RRULE`, `RDATE`)** werden im gewählten Zeitraum aufgelöst; ohne
 *   Zeitraum kommt nur die Basisinstanz (Hinweiszeile im Preflight).
 * - **Kategorie-Allowlist** (optional je Lauf): nur Events mit passender
 *   `CATEGORIES`-Angabe werden übernommen — damit ein voller Kalender nicht
 *   pauschal als Anwesenheit gilt.
 *
 * Zeitzonen: `DTSTART;TZID=…`/`Z` werden über die übergebene Org-Zeitzone in
 * lokale `date`/`time` überführt (keine stille UTC-Verschiebung).
 */
final class IcalImportSource implements ImportSource {
    /** Obergrenze je Serie, damit eine fehlerhafte Regel den Import nicht aufbläht. */
    private const int MAX_OCCURRENCES = 1000;

    /**
     * @param  list<string>  $categoryAllowlist  normalisierte (lowercase) Kategorien; leer = keine Einschränkung
     * @param  array{0: DateTimeImmutable, 1: DateTimeImmutable}|null  $recurrenceWindow  Zeitraum der Serien-Auflösung (MVP-885); null = nur Basisinstanz
     */
    public function __construct(
        private readonly string $absolutePath,
        private readonly IcalEventMapper $mapper,
        private readonly string $timezone,
        private readonly array $categoryAllowlist = [],
        private readonly ?array $recurrenceWindow = null,
        // Abgerufener Kalender (MVP-1516) statt einer gespeicherten Datei.
        private readonly ?string $content = null,
    ) {}

    public function headerIssues(EntitySpec $spec): array {
        return [];
    }

    public function rows(EntitySpec $spec): iterable {
        $number = 0;
        foreach ($this->items() as [$event, $issue]) {
            yield $issue !== null ? SourceRow::warning(++$number, $issue) : SourceRow::data(++$number, $this->mapper->toRow($event));
        }
    }

    /**
     * Übernehmbare Termine mit ihrer Zeile — für den Dauer-Sync (MVP-1516), der
     * je Termin den Änderungsstand der Quelle braucht. Hinweiszeilen entfallen.
     *
     * @return iterable<array{0: IcalEvent, 1: array<string, mixed>}>
     */
    public function eventRows(): iterable {
        foreach ($this->items() as [$event, $issue]) {
            if ($issue === null) {
                yield [$event, $this->mapper->toRow($event)];
            }
        }
    }

    /** @return iterable<array{0: IcalEvent, 1: ValidationIssue|null}> */
    private function items(): iterable {
        try {
            $document = ICalendarParser::fromString($this->content ?? ToolkitFile::read($this->absolutePath));
        } catch (Throwable $e) {
            throw new \RuntimeException((string) __('import.error.format.parse', ['reason' => $e->getMessage()]), 0, $e);
        }

        // Serie und ihre abweichenden Einzeltermine teilen die UID.
        foreach ($document->getSeries() as $group) {
            $master = null;
            foreach ($group as $event) {
                if (IcalSeries::isMaster($event)) {
                    $master = $event;
                }
            }

            if ($master === null || $this->recurrenceWindow === null) {
                foreach ($group as $event) {
                    yield from $this->emit($this->extract($event));
                }

                continue;
            }

            $occurrences = $this->occurrences($group, $master);
            if (IcalSeries::isUnresolved($group)) {
                $series = $this->extract($master);
                yield [$series, $this->skip('import.error.ical.recurringUnresolved', $series)];
            } elseif ($occurrences === []) {
                $outside = $this->extract($master);
                yield [$outside, $this->skip('import.error.ical.recurringOutside', $outside)];
            }
            foreach ($occurrences as $occurrence) {
                yield from $this->emit($occurrence);
            }
        }
    }

    /** @return iterable<array{0: IcalEvent, 1: ValidationIssue|null}> */
    private function emit(IcalEvent $event): iterable {
        if ($event->allDay) {
            yield [$event, $this->skip('import.error.ical.allDay', $event)];

            return;
        }
        if (! $event->hasTime()) {
            yield [$event, $this->skip('import.error.ical.noTime', $event)];

            return;
        }
        if ($this->categoryAllowlist !== [] && ! $this->matchesAllowlist($event)) {
            yield [$event, $this->skip('import.error.ical.category', $event)];

            return;
        }
        if ($this->mapper->skipsTransparent() && $event->transparent) {
            yield [$event, $this->skip('import.error.ical.transparent', $event)];

            return;
        }
        if ($event->recurring) {
            // Ohne Auflösungszeitraum: Basisinstanz importieren, Hinweis melden.
            yield [$event, $this->skip('import.error.ical.recurring', $event)];
        }

        yield [$event, null];
    }

    /**
     * Vorkommen einer Serie im Zeitraum; EXDATE und abweichende Einzeltermine
     * (RECURRENCE-ID) löst das Toolkit auf. Jedes Vorkommen bekommt eine
     * eigene UID `uid#JJJJMMTTTHHMMSS`, damit ein erneuter Import idempotent bleibt.
     * Der erste Termin einer Serie ohne Regel behält die einfache UID: Bis App 1.18.6
     * kam er als Einzeltermin herein und würde sonst ein zweites Mal angelegt.
     *
     * @param  list<Event>  $group
     * @return list<IcalEvent>
     */
    private function occurrences(array $group, Event $master): array {
        [$from, $until] = $this->recurrenceWindow ?? throw new \LogicException('no recurrence window');
        $tz = new DateTimeZone($this->timezone);
        try {
            $instances = Document::expand($group, $from, $until, $tz, self::MAX_OCCURRENCES);
        } catch (Throwable) {
            return [];
        }

        $plainStart = $master->has('RRULE') ? null : $master->getStart($tz);
        $out = [];
        foreach ($instances as $instance) {
            $suffix = $plainStart !== null && $instance->getRecurrenceStart() == $plainStart
                ? ''
                : '#' . $instance->getStart()->setTimezone(new DateTimeZone('UTC'))->format('Ymd\THis');
            $base = $this->extract($instance->getEvent(), $instance->getStart(), $instance->getEnd());
            $out[] = new IcalEvent(
                uid: $instance->getEvent()->getUid() . $suffix,
                date: $base->date,
                startTime: $base->startTime,
                endTime: $base->endTime,
                summary: $base->summary,
                description: $base->description,
                email: $base->email,
                categories: $base->categories,
                allDay: $base->allDay,
                transparent: $base->transparent,
                recurring: false,
                sequence: $base->sequence,
                lastModified: $base->lastModified,
            );
        }

        return $out;
    }

    private function skip(string $key, IcalEvent $event): ValidationIssue {
        $label = $event->summary !== '' ? $event->summary : $event->uid;

        return new ValidationIssue(
            ImportErrorCode::Skipped,
            null,
            (string) __($key, ['event' => $label]),
        );
    }

    private function matchesAllowlist(IcalEvent $event): bool {
        foreach ($event->categories as $category) {
            if (in_array(mb_strtolower(trim($category)), $this->categoryAllowlist, true)) {
                return true;
            }
        }

        return false;
    }

    /** Ohne $start/$end gelten DTSTART/DTEND bzw. DURATION des Termins; ein Serienvorkommen übergibt seine Zeiten. */
    private function extract(Event $event, ?DateTimeImmutable $start = null, ?DateTimeImmutable $end = null): IcalEvent {
        $tz = new DateTimeZone($this->timezone);
        $uid = $event->getUid();
        // Einzeltermin einer Serie ohne Serie in der Datei: eigene Kennung je Vorkommen.
        $recurrenceId = $event->getRecurrenceId($tz);
        if ($recurrenceId !== null) {
            $uid .= '#' . $recurrenceId->setTimezone(new DateTimeZone('UTC'))->format('Ymd\THis');
        }
        $allDay = $event->isAllDay();

        $date = $startTime = $endTime = null;
        $start ??= $event->getStart($tz);
        if ($start !== null && ! $allDay) {
            $start = $start->setTimezone($tz);
            $date = $start->format('Y-m-d');
            $startTime = $start->format('H:i');
            if ($end === null) {
                $duration = $event->getDuration();
                $end = $event->endHasTime() ? $event->getEnd($tz) : ($duration !== null ? $start->add($duration) : null);
            }
            if ($end !== null) {
                $endTime = $end->setTimezone($tz)->format('H:i');
            }
        } elseif ($allDay && $start !== null) {
            $date = $start->format('Y-m-d');
        }

        return new IcalEvent(
            uid: $uid,
            date: $date,
            startTime: $startTime,
            endTime: $endTime,
            summary: $event->getSummary(),
            description: $event->getDescription(),
            email: $this->resolveEmail($event),
            categories: $event->getCategories(),
            allDay: $allDay,
            transparent: $event->isTransparent(),
            recurring: IcalSeries::isMaster($event),
            sequence: max(0, (int) ($event->getText('SEQUENCE') ?? 0)),
            // Nur LAST-MODIFIED: der Ersatz DTSTAMP ändert sich bei vielen Diensten mit jedem Abruf.
            lastModified: $event->has('LAST-MODIFIED') ? $event->getLastModified() : null,
        );
    }

    private function resolveEmail(Event $event): ?string {
        foreach (array_filter([$event->getOrganizer(), ...$event->getAttendees()]) as $candidate) {
            $value = trim($candidate);
            if (EmailHelper::isEmail($value)) {
                return mb_strtolower($value);
            }
        }

        return null;
    }
}
