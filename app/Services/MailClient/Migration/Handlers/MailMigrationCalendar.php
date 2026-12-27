<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailMigrationCalendar.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Migration\Handlers;

use App\Enums\Event\{EventStatus, EventType, EventVisibility};
use App\Enums\MailClient\{MailMigrationItemState, MailMigrationKind};
use App\Models\Calendar\Event;
use App\Models\MailClient\{MailMigrationItem, MailMigrationRun};
use App\Models\Platform\User;
use App\Models\Scopes\OrganizationScope;
use App\Rules\RecurrenceRule;
use App\Services\Event\EventService;
use App\Services\MailClient\Migration\Contracts\MailMigrationHandler;
use App\Services\MailClient\Migration\Dto\{MailMigrationEntry, MailMigrationOutcome};
use App\Services\MailClient\Migration\{MailMigrationOrigin, MailMigrationUpload};
use App\Support\Tz;
use Carbon\CarbonImmutable;
use CommonToolkit\Entities\ICalendar\Event as IcsEvent;
use CommonToolkit\Helper\Data\{CryptoHelper, StringHelper};
use CommonToolkit\Helper\FileSystem\File;
use CommonToolkit\Parsers\ICalendarParser;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{Gate, Validator};
use Throwable;

/**
 * Termine aus einer ICS-Datei in den eigenen Kalender. Eine Serie bleibt eine
 * Serie (RRULE, EXDATE); geänderte Einzeltermine (RECURRENCE-ID) werden eigene
 * Termine und fallen in der Serie aus; Zusatztermine (RDATE) kennt der eigene
 * Kalender nicht, die Vorschau weist darauf hin. Dubletten erkennt der Import an der UID:
 * eigene Termine aus dem workDiary-Feed (`event-<id>@workdiary`) und früher
 * übernommene über ihre Herkunft. Ort steht mangels Spalte im Text. VTODOs
 * derselben Datei übernimmt {@see MailMigrationTasks}.
 */
final class MailMigrationCalendar implements MailMigrationHandler {
    public const int MAX_BYTES = 8 * 1024 * 1024;

    private const int TITLE_MAX = 200;

    private const int DESCRIPTION_MAX = 5000;

    private const string NATIVE_UID = '/^event-(\d+)@workdiary$/';

    public function __construct(
        private readonly EventService $events,
        private readonly MailMigrationOrigin $origin,
    ) {}

    public function read(User $owner, MailMigrationRun $run, UploadedFile $file): array {
        if (! Gate::forUser($owner)->allows('createIn', [Event::class, $owner])) {
            throw MailMigrationUpload::reject('forbidden');
        }
        if (strtolower($file->getClientOriginalExtension()) !== 'ics') {
            throw MailMigrationUpload::reject('format');
        }
        if ((int) $file->getSize() > self::MAX_BYTES) {
            throw MailMigrationUpload::reject('too_large');
        }
        try {
            $document = ICalendarParser::fromString(File::read((string) $file->getRealPath()));
        } catch (Throwable) {
            throw MailMigrationUpload::reject('unreadable');
        }
        $events = $document->getEvents();
        $todos = count($document->getTodos());
        if ($events === []) {
            throw MailMigrationUpload::reject($todos > 0 ? 'only_tasks' : 'empty');
        }
        if (count($events) > MailMigrationUpload::MAX_ENTRIES) {
            throw MailMigrationUpload::reject('too_many', ['max' => MailMigrationUpload::MAX_ENTRIES]);
        }
        // Aufgaben derselben Datei übernimmt der Aufgabenweg; die Vorschau nennt ihre Zahl.
        if ($todos > 0) {
            $run->options = [...($run->options ?? []), 'elsewhere' => $todos];
        }

        $zone = new DateTimeZone(Tz::ofUser($owner));
        // Geänderte Einzeltermine fallen in ihrer Serie aus.
        $moved = [];
        foreach ($events as $event) {
            $rid = $event->getRecurrenceId($zone);
            if ($rid !== null && trim($event->getUid()) !== '') {
                $moved[trim($event->getUid())][] = CarbonImmutable::instance($rid)->utc()->format('Y-m-d H:i:s');
            }
        }

        $entries = [];
        $seen = [];
        foreach ($events as $event) {
            $entry = $this->entry($owner, $run, $event, $zone, $moved);
            if ($entry->state === MailMigrationItemState::Pending && isset($seen[(string) $entry->identity])) {
                $entry = MailMigrationEntry::duplicate($entry->preview + ['duplicate_of' => 'file'], $entry->identity);
            }
            $seen[(string) $entry->identity] = true;
            $entries[] = $entry;
        }

        return $entries;
    }

    public function import(User $owner, MailMigrationRun $run, MailMigrationItem $item): MailMigrationOutcome {
        if (! Gate::forUser($owner)->allows('createIn', [Event::class, $owner])) {
            return MailMigrationOutcome::failed('forbidden');
        }
        $data = is_array($item->payload) ? $item->payload : [];
        $existing = $this->duplicateOf($owner, (int) $run->organization_id, (string) ($data['uid'] ?? ''), (string) $item->identity_key);
        if ($existing !== null) {
            return MailMigrationOutcome::duplicate($existing);
        }

        $private = (bool) $run->option('private', true);
        $values = $this->events->withUtcTimes([
            'organization_id' => (int) $run->organization_id,
            'title' => (string) ($data['title'] ?? ''),
            'description' => $data['description'] ?? null,
            'started_at' => (string) ($data['start'] ?? ''),
            'ended_at' => (string) ($data['end'] ?? ''),
            'is_all_day' => (bool) ($data['all_day'] ?? false),
            'recurrence_rule' => $data['rule'] ?? null,
            'recurrence_exceptions' => ($data['exceptions'] ?? []) !== [] ? $data['exceptions'] : null,
            'visibility' => ($private ? EventVisibility::Private : EventVisibility::Internal)->value,
            'event_type' => EventType::Meeting->value,
            'status' => EventStatus::Confirmed->value,
            'responsible_user_id' => (int) $owner->getKey(),
            'created_by' => (int) $owner->getKey(),
        ], Tz::isValid($data['timezone'] ?? null) ? (string) $data['timezone'] : Tz::ofUser($owner));

        $event = $this->events->create($values);
        $this->origin->record($owner, MailMigrationKind::Calendar, $item, $event);

        return MailMigrationOutcome::done($event);
    }

    /** @param  array<string, list<string>>  $moved */
    private function entry(User $owner, MailMigrationRun $run, IcsEvent $event, DateTimeZone $zone, array $moved): MailMigrationEntry {
        $uid = trim($event->getUid());
        $start = $event->getStart($zone);
        $title = StringHelper::trimToNull($event->getSummary()) ?? (string) __('mailclient_migration.calendar.untitled');
        $preview = ['uid' => $uid, 'title' => StringHelper::truncate($title, self::TITLE_MAX, '…')];
        if ($start === null) {
            return MailMigrationEntry::failed($preview, 'no_start');
        }
        $rid = $event->getRecurrenceId($zone);
        $identity = (string) CryptoHelper::hash(($uid !== '' ? $uid : $title . '|' . $start->format(DATE_ATOM)) . '|' . ($rid !== null ? CarbonImmutable::instance($rid)->utc()->format('Y-m-d H:i:s') : ''));

        $allDay = $event->isAllDay();
        $timezone = self::zoneOf($start, $zone);
        $local = new DateTimeZone($timezone);
        $end = $event->getEnd($zone) ?? $start;
        if ($allDay) {
            // DTEND ist bei ganztägigen Terminen exklusiv; gespeichert wird der letzte Tag.
            $last = $end > $start ? $end->modify('-1 day') : $start;
            $startText = $start->format('Y-m-d');
            $endText = $last->format('Y-m-d');
        } else {
            $startText = $start->setTimezone($local)->format('Y-m-d H:i:s');
            $endText = ($end >= $start ? $end : $start)->setTimezone($local)->format('Y-m-d H:i:s');
        }

        $rule = $rid === null ? StringHelper::trimToNull($event->getText('RRULE')) : null;
        if ($rule !== null && Validator::make(['recurrence_rule' => $rule], ['recurrence_rule' => [new RecurrenceRule]])->fails()) {
            return MailMigrationEntry::failed($preview + ['start' => $startText, 'all_day' => $allDay], 'rrule_unsupported');
        }
        $exceptions = [];
        if ($rule !== null) {
            foreach ($event->getExceptionDates($zone) as $date) {
                $exceptions[] = CarbonImmutable::instance($date)->utc()->format('Y-m-d H:i:s');
            }
            $exceptions = array_values(array_unique([...$exceptions, ...($moved[$uid] ?? [])]));
            sort($exceptions);
        }

        $description = implode("\n\n", array_filter([
            StringHelper::trimToNull($event->getDescription()),
            ($location = StringHelper::trimToNull($event->getLocation())) !== null ? (string) __('mailclient_migration.calendar.location', ['location' => $location]) : null,
        ]));
        $preview += [
            'description' => $description !== '' ? StringHelper::truncate($description, self::DESCRIPTION_MAX, '…') : null,
            'start' => $startText,
            'end' => $endText,
            'all_day' => $allDay,
            'timezone' => $timezone,
            'rule' => $rule,
            'exceptions' => $exceptions,
            'notices' => match (true) {
                $rid !== null => ['moved_occurrence'],
                self::hasAdditionalDates($event, $start, $zone, $moved[$uid] ?? []) => ['additional_dates'],
                default => [],
            },
        ];

        $existing = $this->duplicateOf($owner, (int) $run->organization_id, $uid, $identity);

        return $existing !== null ? MailMigrationEntry::duplicate($preview + ['duplicate_of' => 'calendar'], $identity) : new MailMigrationEntry($preview, $identity);
    }

    /**
     * Zusatztermine, die beim Umstieg verloren gehen: weder der Beginn selbst noch
     * ausgenommen, noch als geänderter Einzeltermin ohnehin in der Datei.
     *
     * @param  list<string>  $moved
     */
    private static function hasAdditionalDates(IcsEvent $event, DateTimeImmutable $start, DateTimeZone $zone, array $moved): bool {
        $utc = static fn (DateTimeImmutable $date): string => CarbonImmutable::instance($date)->utc()->format('Y-m-d H:i:s');
        $known = [$utc($start), ...array_map($utc, $event->getExceptionDates($zone)), ...$moved];

        return array_diff(array_map(static fn (array $date): string => $utc($date['start']), $event->getRecurrenceDates($zone)), $known) !== [];
    }

    /** Eigener Termin aus dem workDiary-Feed oder früher übernommen. */
    private function duplicateOf(User $owner, int $organizationId, string $uid, string $identity): ?Event {
        if (preg_match(self::NATIVE_UID, $uid, $match) === 1) {
            $native = Event::query()->withoutGlobalScope(OrganizationScope::class)
                ->where('organization_id', $organizationId)
                ->whereKey((int) $match[1])
                ->forUser($owner)
                ->first();
            if ($native instanceof Event) {
                return $native;
            }
        }
        $previous = $this->origin->existing($owner, MailMigrationKind::Calendar, $organizationId, $identity);

        return $previous instanceof Event ? $previous : null;
    }

    /** Zeitzone des Beginns, wenn die Datei eine nennt; sonst die der Person. */
    private static function zoneOf(DateTimeImmutable $start, DateTimeZone $fallback): string {
        $name = $start->getTimezone()->getName();

        return Tz::isValid($name) && ! in_array($name, ['UTC', 'Z', '+00:00'], true) ? $name : $fallback->getName();
    }
}
