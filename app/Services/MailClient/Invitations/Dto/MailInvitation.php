<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailInvitation.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Invitations\Dto;

use App\Support\Tz;
use Carbon\CarbonImmutable;
use CommonToolkit\Entities\ICalendar\Event as CalendarEvent;
use CommonToolkit\Helper\Data\WebLinkHelper;
use CommonToolkit\Parsers\ICalendarParser;
use DateTimeImmutable;
use DateTimeZone;
use Recurr\{Exception as RecurrException, Rule};
use RuntimeException;

/**
 * Einladung aus dem Kalenderteil einer Mail (iTIP, RFC 5546): die erste
 * Besprechung (UID) des Teils, bei einer Serie mit ihren geänderten Instanzen.
 * Zeiten stehen in der Zeitzone der Besprechung; ganztägig endet `end`
 * exklusiv wie DTEND. Inhalt ist ungeprüfte Angabe des Absenders.
 */
final readonly class MailInvitation {
    public const string METHOD_REQUEST = 'REQUEST';

    public const string METHOD_CANCEL = 'CANCEL';

    public const string METHOD_REPLY = 'REPLY';

    private const int MAX_TITLE = 200;

    private const int MAX_DESCRIPTION = 5000;

    private const int MAX_LOCATION = 500;

    private const int MAX_URL = 2000;

    /** Online-Besprechungen nach Anbieter; andere Links bleiben Text der Beschreibung. */
    private const array ONLINE_DOMAINS = [
        'teams' => ['teams.microsoft.com', 'teams.live.com'],
        'zoom' => ['zoom.us', 'zoom.com', 'zoomgov.com'],
        'google_meet' => ['meet.google.com'],
        'webex' => ['webex.com'],
        'jitsi' => ['meet.jit.si'],
        'goto' => ['gotomeeting.com', 'goto.com'],
    ];

    /** Zuerst die Felder, in denen Anbieter den Beitrittslink ausdrücklich ablegen. */
    private const array ONLINE_FIELDS = ['X-MICROSOFT-SKYPETEAMSMEETINGURL', 'X-GOOGLE-CONFERENCE', 'URL', 'LOCATION', 'DESCRIPTION'];

    /**
     * @param list<CarbonImmutable> $exceptionDates EXDATE in UTC
     * @param list<InvitationAttendee> $attendees
     * @param list<self> $overrides geänderte Instanzen einer Serie
     * @param list<CarbonImmutable> $additionalDates Zusatztermine (RDATE), die der Kalender nicht führt
     * @param bool $unreadableRule Regel vorhanden, aber für den Kalender nicht auflösbar
     */
    public function __construct(
        public string $method,
        public string $uid,
        public int $sequence,
        public ?CarbonImmutable $recurrenceId,
        public string $summary,
        public string $description,
        public ?string $location,
        public ?CarbonImmutable $start,
        public ?CarbonImmutable $end,
        public bool $allDay,
        public string $timezone,
        public ?string $rrule,
        public array $exceptionDates,
        public bool $cancelled,
        public string $organizer,
        public ?string $organizerName,
        public array $attendees,
        public ?string $onlineUrl,
        public ?string $onlineProvider,
        public array $overrides = [],
        public array $additionalDates = [],
        public bool $unreadableRule = false,
    ) {}

    /** null = kein lesbarer Kalender oder keine Besprechung mit UID. */
    public static function parse(string $calendar, string $fallbackZone): ?self {
        try {
            $document = ICalendarParser::fromString($calendar);
        } catch (RuntimeException) {
            return null;
        }
        $group = $document->getSeries()[0] ?? [];
        $main = null;
        foreach ($group as $event) {
            if (! $event->has('RECURRENCE-ID')) {
                $main = $event;
                break;
            }
        }
        $main ??= $group[0] ?? null;
        if (! $main instanceof CalendarEvent || $main->getUid() === '') {
            return null;
        }
        $method = $document->getMethod() ?? '';
        $overrides = [];
        if (! $main->has('RECURRENCE-ID')) {
            foreach ($group as $event) {
                if ($event !== $main && $event->has('RECURRENCE-ID')) {
                    $overrides[] = self::fromEvent($event, $method, $fallbackZone, []);
                }
            }
        }

        return self::fromEvent($main, $method, $fallbackZone, $overrides);
    }

    /** Schlüssel der Instanz: RECURRENCE-ID in UTC, '' für die ganze Besprechung. */
    public function recurrenceKey(): string {
        return $this->recurrenceId?->utc()->format('Ymd\THis\Z') ?? '';
    }

    public function isSeries(): bool {
        return $this->rrule !== null && $this->recurrenceId === null;
    }

    /** Der Kalender übernimmt nicht alle Termine dieser Einladung; die Person muss es vor der Antwort sehen. */
    public function isIncomplete(): bool {
        return $this->method === self::METHOD_REQUEST && ($this->unreadableRule || $this->additionalDates !== []);
    }

    public function attendee(string $address): ?InvitationAttendee {
        $address = mb_strtolower(trim($address));
        foreach ($this->attendees as $attendee) {
            if ($attendee->address === $address) {
                return $attendee;
            }
        }

        return null;
    }

    /** @return list<InvitationAttendee> */
    public function people(): array {
        return array_values(array_filter($this->attendees, static fn (InvitationAttendee $a): bool => ! $a->isRoom()));
    }

    /** @return list<InvitationAttendee> */
    public function rooms(): array {
        return array_values(array_filter($this->attendees, static fn (InvitationAttendee $a): bool => $a->isRoom()));
    }

    /** Ende für den Kalender: ganztägig der letzte Tag (DTEND ist exklusiv), sonst DTEND. */
    public function lastMoment(): ?CarbonImmutable {
        if ($this->start === null || $this->end === null) {
            return null;
        }
        if (! $this->allDay) {
            return $this->end;
        }
        $last = $this->end->subDay();

        return $last->lessThan($this->start) ? $this->start : $last;
    }

    /** @param list<self> $overrides */
    private static function fromEvent(CalendarEvent $event, string $method, string $fallbackZone, array $overrides): self {
        $tzid = $event->getProperty('DTSTART')?->getParameter('TZID');
        $named = CalendarEvent::zoneOf($tzid)?->getName();
        $zone = $named !== null && Tz::isValid($named) ? $named : $fallbackZone;
        $tz = new DateTimeZone($zone);
        $allDay = $event->isAllDay();

        $start = $event->getStart($tz);
        $start = $start !== null ? CarbonImmutable::instance($start)->setTimezone($zone) : null;
        $end = $event->getEnd($tz);
        $end = $end !== null ? CarbonImmutable::instance($end)->setTimezone($zone) : null;
        if ($start !== null && ($end === null || $end->lessThan($start))) {
            $end = $allDay ? $start->addDay() : $start;
        }
        $recurrenceId = $event->getRecurrenceId($tz);
        $organizerName = trim((string) $event->getProperty('ORGANIZER')?->getParameter('CN'), " \"");
        $attendees = [];
        foreach ($event->getProperties('ATTENDEE') as $property) {
            $attendee = InvitationAttendee::fromProperty($property);
            if ($attendee !== null) {
                $attendees[] = $attendee;
            }
        }
        [$onlineUrl, $onlineProvider] = self::onlineMeeting($event);
        $location = $event->getLocation();
        $rule = self::rule($event);
        $exceptionDates = array_map(static fn (DateTimeImmutable $d): CarbonImmutable => CarbonImmutable::instance($d)->utc(), $event->getExceptionDates($tz));

        return new self(
            strtoupper($method),
            $event->getUid(),
            $event->getSequence(),
            $recurrenceId !== null ? CarbonImmutable::instance($recurrenceId)->utc() : null,
            mb_substr($event->getSummary(), 0, self::MAX_TITLE),
            mb_substr($event->getDescription(), 0, self::MAX_DESCRIPTION),
            $location !== null ? mb_substr($location, 0, self::MAX_LOCATION) : null,
            $start,
            $end,
            $allDay,
            $zone,
            $rule,
            $exceptionDates,
            strtoupper($event->getText('STATUS') ?? '') === 'CANCELLED',
            mb_strtolower(trim($event->getOrganizer() ?? '')),
            $organizerName !== '' ? $organizerName : null,
            $attendees,
            $onlineUrl,
            $onlineProvider,
            $overrides,
            $recurrenceId === null ? self::additionalDates($event, $tz, $start, $exceptionDates, $overrides, $rule !== null) : [],
            $recurrenceId === null && $rule === null && trim((string) $event->getProperty('RRULE')?->getValue()) !== '',
        );
    }

    /**
     * Zusatztermine ohne die ausgenommenen und abgesagten. Ein verschobener steht
     * in einer Serie schon als geänderte Instanz im Kalender, sonst zählt sein neuer Beginn.
     *
     * @param list<CarbonImmutable> $exceptionDates
     * @param list<self> $overrides
     * @return list<CarbonImmutable>
     */
    private static function additionalDates(CalendarEvent $event, DateTimeZone $tz, ?CarbonImmutable $start, array $exceptionDates, array $overrides, bool $series): array {
        $slot = static fn (CarbonImmutable $date): string => $date->utc()->format('Y-m-d H:i:s');
        $skip = array_map($slot, $exceptionDates);
        if ($start !== null) {
            $skip[] = $slot($start);
        }
        $moved = [];
        foreach ($overrides as $override) {
            if ($override->recurrenceId === null) {
                continue;
            }
            if ($series || $override->cancelled || $override->start === null) {
                $skip[] = $slot($override->recurrenceId);
            } else {
                $moved[$slot($override->recurrenceId)] = $override->start;
            }
        }
        $dates = [];
        foreach ($event->getRecurrenceDates($tz) as $additional) {
            $date = CarbonImmutable::instance($additional['start'])->setTimezone($tz);
            $key = $slot($date);
            if (! in_array($key, $skip, true)) {
                $dates[$key] = $moved[$key] ?? $date;
            }
        }
        ksort($dates);

        return array_values($dates);
    }

    /** Nur eine Regel, die auch die Serienrechnung des Kalenders versteht. */
    private static function rule(CalendarEvent $event): ?string {
        $value = trim((string) $event->getProperty('RRULE')?->getValue());
        if ($value === '' || strlen($value) > 1000) {
            return null;
        }
        try {
            new Rule($value);
        } catch (RecurrException) {
            return null;
        }

        return $value;
    }

    /** @return array{0: string|null, 1: string|null} Link und Anbieter */
    private static function onlineMeeting(CalendarEvent $event): array {
        foreach (self::ONLINE_FIELDS as $field) {
            foreach (WebLinkHelper::extractUrls((string) $event->getText($field)) as $url) {
                if (strlen($url) > self::MAX_URL || ! WebLinkHelper::isSecure($url)) {
                    continue;
                }
                foreach (self::ONLINE_DOMAINS as $provider => $domains) {
                    foreach ($domains as $domain) {
                        if (WebLinkHelper::belongsToDomain($url, $domain)) {
                            return [$url, $provider];
                        }
                    }
                }
            }
        }

        return [null, null];
    }
}
