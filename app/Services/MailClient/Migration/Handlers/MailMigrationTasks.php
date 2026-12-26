<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailMigrationTasks.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Migration\Handlers;

use App\Enums\MailClient\MailMigrationKind;
use App\Models\MailClient\MailMigrationRun;
use App\Models\Platform\User;
use App\Services\MailClient\Migration\Dto\MailMigrationEntry;
use App\Services\MailClient\Migration\MailMigrationUpload;
use App\Support\Tz;
use Carbon\CarbonImmutable;
use CommonToolkit\Entities\ICalendar\Todo;
use CommonToolkit\Helper\Data\StringHelper;
use CommonToolkit\Helper\FileSystem\File;
use CommonToolkit\Parsers\ICalendarParser;
use DateTimeZone;
use Illuminate\Http\UploadedFile;
use Throwable;

/**
 * Aufgaben aus einer CSV-Ausfuhr (Outlook „Aufgaben“, deutsch oder englisch,
 * oder eine Tabelle mit Titel und Fälligkeit) oder aus den VTODOs einer
 * `.ics` als private Wiedervorlagen. Erledigte Aufgaben werden Notizen ohne
 * Wiedervorlage und sind nicht vorausgewählt. Termine derselben `.ics`
 * übernimmt der Kalenderweg.
 */
final class MailMigrationTasks extends PrivateNoteMigration {
    private const array COLUMNS = [
        'title' => ['betreff', 'subject', 'titel', 'title', 'aufgabe', 'task'],
        'due' => ['fällig am', 'due date', 'fälligkeitsdatum', 'fällig', 'due'],
        'start' => ['beginnt am', 'start date', 'beginn', 'start'],
        'body' => ['notizen', 'notes', 'beschreibung', 'description', 'text'],
        'status' => ['status'],
        'completed_on' => ['erledigt am', 'date completed'],
        'complete' => ['erledigt', 'complete', '% erledigt', '% complete'],
    ];

    /** Werte, an denen eine Aufgabe als erledigt erkennbar ist (klein). */
    private const array DONE_VALUES = ['erledigt', 'abgeschlossen', 'completed', 'complete', 'ja', 'yes', 'true', '1', '100', '100%', '100 %'];

    /** So schreiben Outlook CalDav Synchronizer und andere „fällig am Tag“ mit Uhrzeit. */
    private const string END_OF_DAY = '23:59:59';

    protected function kind(): MailMigrationKind {
        return MailMigrationKind::Tasks;
    }

    public function read(User $owner, MailMigrationRun $run, UploadedFile $file): array {
        $this->assertAllowed($owner);
        $extension = strtolower($file->getClientOriginalExtension());
        if ($extension === 'ics') {
            return $this->fromIcs($owner, $run, $file);
        }
        if (! in_array($extension, ['csv', 'txt'], true)) {
            throw MailMigrationUpload::reject('format');
        }
        $table = MigrationCsv::read((string) $file->getRealPath(), self::COLUMNS, MailMigrationUpload::MAX_ENTRIES);
        $entries = [];
        $seen = [];
        foreach ($table['rows'] as $row) {
            $completed = ($row['completed_on'] ?? '') !== ''
                || in_array(mb_strtolower($row['status'] ?? ''), self::DONE_VALUES, true)
                || in_array(mb_strtolower($row['complete'] ?? ''), self::DONE_VALUES, true);
            $entries[] = $this->entry($owner, $run, [
                'title' => $row['title'] ?? null,
                'body' => $row['body'] ?? null,
                'date' => MigrationCsv::day($row['start'] ?? null, $table['english']),
                'due' => MigrationCsv::day($row['due'] ?? null, $table['english']),
                'completed' => $completed,
            ], $seen);
        }

        return $entries;
    }

    /** @return list<MailMigrationEntry> */
    private function fromIcs(User $owner, MailMigrationRun $run, UploadedFile $file): array {
        if ((int) $file->getSize() > MailMigrationCalendar::MAX_BYTES) {
            throw MailMigrationUpload::reject('too_large');
        }
        try {
            $document = ICalendarParser::fromString(File::read((string) $file->getRealPath()));
        } catch (Throwable) {
            throw MailMigrationUpload::reject('unreadable');
        }
        $todos = $document->getTodos();
        $events = count($document->getEvents());
        if ($todos === []) {
            throw MailMigrationUpload::reject($events > 0 ? 'only_events' : 'empty');
        }
        if (count($todos) > MailMigrationUpload::MAX_ENTRIES) {
            throw MailMigrationUpload::reject('too_many', ['max' => MailMigrationUpload::MAX_ENTRIES]);
        }
        if ($events > 0) {
            $run->options = [...($run->options ?? []), 'elsewhere' => $events];
        }

        $zone = new DateTimeZone(Tz::ofUser($owner));
        $entries = [];
        $seen = [];
        foreach ($todos as $todo) {
            $entries[] = $this->entry($owner, $run, self::todoValues($todo, $zone), $seen);
        }

        return $entries;
    }

    /**
     * Felder einer VTODO. Priorität und Kategorien kennt die Notiz nicht; sie
     * stehen wie der Ort eines Termins im Text.
     *
     * @return array{title: string|null, body: string|null, date: string|null, due: string|null, due_at: string|null, completed: bool, notices: list<string>, uid: string|null}
     */
    private static function todoValues(Todo $todo, DateTimeZone $zone): array {
        $due = $todo->getDue($zone);
        $dueDay = null;
        $dueAt = null;
        if ($due !== null && $todo->dueHasTime() && $due->format('H:i:s') !== self::END_OF_DAY) {
            $at = CarbonImmutable::instance($due);
            $dueAt = $at->utc()->toIso8601String();
            $dueDay = $at->setTimezone($zone)->toDateString();
        } elseif ($due !== null) {
            $dueDay = $due->format('Y-m-d');
        }

        $start = $todo->getStart($zone);
        $completedAt = $todo->getCompleted();
        $date = match (true) {
            $start !== null => $todo->isAllDay() ? $start->format('Y-m-d') : $start->setTimezone($zone)->format('Y-m-d'),
            $completedAt !== null => $completedAt->setTimezone($zone)->format('Y-m-d'),
            default => null,
        };

        $notices = [];
        $cancelled = $todo->getStatus() === 'CANCELLED';
        if ($cancelled) {
            $notices[] = 'task_cancelled';
        }
        if (StringHelper::trimToNull($todo->getText('RRULE')) !== null) {
            $notices[] = 'task_series';
        }

        $description = StringHelper::trimToNull($todo->getDescription());
        $title = StringHelper::trimToNull($todo->getSummary()) ?? self::firstLine($description);
        $priority = $todo->getPriority();
        $categories = array_values(array_filter(array_map(StringHelper::trimToNull(...), $todo->getCategories())));
        $body = $title === null ? null : implode("\n\n", array_filter([
            $description,
            match (true) {
                $priority >= 1 && $priority <= 4 => (string) __('mailclient_migration.tasks.priority', ['priority' => __('mailclient_migration.tasks.priority_high')]),
                $priority >= 6 => (string) __('mailclient_migration.tasks.priority', ['priority' => __('mailclient_migration.tasks.priority_low')]),
                default => null,
            },
            $categories !== [] ? (string) __('mailclient_migration.tasks.categories', ['categories' => implode(', ', $categories)]) : null,
        ]));

        return [
            'title' => $title,
            'body' => $body,
            'date' => $date,
            'due' => $dueDay,
            'due_at' => $dueAt,
            'completed' => $cancelled || $todo->isCompleted(),
            'notices' => $notices,
            'uid' => StringHelper::trimToNull($todo->getUid()),
        ];
    }
}
