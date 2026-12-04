<?php
/*
 * Created on   : Thu Dec 03 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : TimeCorrectionItemInput.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\TimeApproval;

use App\Enums\Project\ProjectStatus;
use App\Enums\Task\TaskStatus;
use App\Enums\TimeEntry\{TimeEntryActivityType, TimeEntryKind};
use App\Models\Classification\ActivityCategory;
use App\Models\Diary\DiaryEntry;
use App\Models\Platform\User;
use App\Models\Project\{Project, Task};
use App\Models\Time\{Attendance, TimeEntry};
use App\Support\{Setting, Sqid, Tz};
use Carbon\{CarbonImmutable, CarbonInterface};
use CommonToolkit\Helper\Data\StringHelper;
use Illuminate\Database\Eloquent\Builder;

/**
 * Felder des Korrekturdialogs (MVP-1973): die aktuellen Werte eines Eintrags in der Ortszeit der betroffenen Person und
 * zurück die Nachher-Werte in UTC — beim Ändern nur, was vom Eintrag abweicht.
 *
 * Nicht im Formular: `kind` (Art bestimmt Lohn und Höchstdauer), `status`, `duration_minutes` und `source` der
 * Anwesenheit (leitet der Beobachter bzw. das Anwenden ab). Als JSON (Alt-Clients) bleiben sie möglich.
 */
final class TimeCorrectionItemInput {
    /** Auswahl „ohne Auftrag“; leer heißt beim Auftrag „unverändert“ (MVP-1552). */
    public const string NO_ORDER = '-';

    private const int MAX_BREAK = 600;

    private const int MAX_DESCRIPTION = 500;

    private const array COLUMNS = [
        TimeEntry::class => ['date', 'started_at', 'ended_at', 'break_minutes', 'minutes', 'description', 'project_id', 'task_id', 'diary_entry_id', 'activity_type', 'activity_category_id', 'billable'],
        Attendance::class => ['date', 'started_at', 'ended_at', 'break_minutes_manual', 'note'],
    ];

    /**
     * Aktuelle Werte als Formularwerte.
     *
     * @return array<string, string>
     */
    public function values(TimeEntry|Attendance $target, User $owner): array {
        return Tz::within(Tz::ofUser($owner), static function () use ($target): array {
            $start = Tz::toLocal($target->started_at);
            $end = Tz::toLocal($target->ended_at);
            $values = [
                'date' => ($start ?? $target->date)?->format('Y-m-d') ?? '',
                'start' => $start?->format('H:i') ?? '',
                'end' => $end?->format('H:i') ?? '',
                // Nur wenn sich das Ende nicht aus Tag und Uhrzeiten ergibt (über 24 Stunden).
                'end_date' => $start !== null && $end !== null && $end->format('Y-m-d') !== self::impliedEndDate($start->format('Y-m-d'), $start->format('H:i'), $end->format('H:i'))
                    ? $end->format('Y-m-d') : '',
            ];
            if ($target instanceof Attendance) {
                return $values + ['break_minutes' => (string) (int) $target->break_minutes_manual, 'note' => (string) $target->note];
            }

            return $values + [
                'break_minutes' => (string) (int) $target->break_minutes,
                'minutes' => (string) (int) $target->minutes,
                'description' => (string) $target->description,
                'project' => Sqid::encode(Project::class, $target->project_id),
                'task' => Sqid::encode(Task::class, $target->task_id),
                'diary_entry' => Sqid::encode(DiaryEntry::class, $target->diary_entry_id) ?: self::NO_ORDER,
                'activity_type' => $target->activity_type->value,
                'category' => Sqid::encode(ActivityCategory::class, $target->activity_category_id),
                'billable' => $target->billable ? '1' : '0',
            ];
        });
    }

    /**
     * Vorher-Werte vom Eintrag selbst, nie aus dem Browser. Leere Felder nur, wenn die Änderung sie nennt.
     *
     * @param  array<string, mixed>  $after
     * @return array<string, mixed>
     */
    public function before(TimeEntry|Attendance $target, array $after = []): array {
        return array_filter(
            self::snapshot($target),
            static fn (mixed $value, string $column): bool => ($value !== null && $value !== '') || array_key_exists($column, $after),
            ARRAY_FILTER_USE_BOTH,
        );
    }

    /**
     * Nachher-Werte einer Position und Fehler je Feld. Ein Feld, das die Zeile nicht nennt, bleibt, wie es ist.
     *
     * @param  class-string<TimeEntry|Attendance>  $class
     * @param  array<string, mixed>  $row
     * @return array{after: array<string, mixed>, errors: array<string, string>}
     */
    public function read(string $class, array $row, TimeEntry|Attendance|null $target, User $owner): array {
        $current = $target !== null ? $this->values($target, $owner) : [];
        $input = [];
        foreach ([...array_keys($current), 'date', 'start', 'end', 'end_date', 'break_minutes', 'minutes', 'description', 'note'] as $field) {
            $input[$field] = array_key_exists($field, $row) ? trim((string) $row[$field]) : ($current[$field] ?? '');
        }

        [$after, $errors] = $this->times($class, $input, $target, $owner);
        $errors += $class === TimeEntry::class
            ? $this->booking($after, $row, $input, $target instanceof TimeEntry ? $target : null, $owner)
            : $this->note($after, $input, $target);

        if ($target !== null && $errors === [] && $after === []) {
            $errors['target_id'] = (string) __('time-correction.error.no_change');
        }

        return ['after' => $after, 'errors' => $errors];
    }

    /**
     * Tag, Beginn, Ende, Pause und — ohne Uhrzeiten — die Dauer. Minuten aus Beginn und Ende rechnet der Beobachter.
     *
     * @param  class-string<TimeEntry|Attendance>  $class
     * @param  array<string, string>  $input
     * @return array{0: array<string, mixed>, 1: array<string, string>}
     */
    private function times(string $class, array $input, TimeEntry|Attendance|null $target, User $owner): array {
        ['date' => $date, 'start' => $startTime, 'end' => $endTime] = $input;
        $errors = [];
        $after = [];
        if ($date === '') {
            return [[], ['date' => self::required('date')]];
        }

        $start = $startTime !== '' ? $this->start($input, $target, $owner) : null;
        $end = $start !== null && $endTime !== '' ? $this->end($input, $start, $target?->ended_at, $owner) : null;
        // Ein laufender Eintrag darf offen bleiben; ein neuer und ein beendeter brauchen das Ende.
        $mayStayOpen = $target !== null && $target->started_at !== null && $target->ended_at === null;

        if ($startTime === '' && ($endTime !== '' || $class === Attendance::class)) {
            $errors['start'] = $endTime !== '' ? (string) __('Startzeit erforderlich, wenn eine Endzeit angegeben ist.') : self::required('started_at');
        } elseif ($startTime !== '' && $start === null) {
            $errors['start'] = (string) __('time-correction.error.no_such_time');
        } elseif ($startTime !== '' && $endTime === '' && ! $mayStayOpen) {
            $errors['end'] = self::required('ended_at');
        } elseif ($start !== null && $endTime !== '' && $end === null) {
            $errors['end'] = (string) __('time-correction.error.no_such_time');
        }
        if ($errors !== []) {
            return [[], $errors];
        }

        $this->put($after, $target, 'started_at', $start?->utc()->toDateTimeString());
        $this->put($after, $target, 'ended_at', $end?->utc()->toDateTimeString());
        if ($target === null || $date !== ($this->values($target, $owner)['date']) || isset($after['started_at'])) {
            $this->put($after, $target, 'date', $date);
        }

        if ($start !== null && $end !== null && (isset($after['started_at']) || isset($after['ended_at']))) {
            $kind = $target instanceof TimeEntry ? $target->kind : TimeEntryKind::Work;
            if ($end->lessThanOrEqualTo($start)) {
                $errors['end'] = (string) __('„Bis" muss nach „Von" liegen.');
            } elseif ($class === TimeEntry::class && $end->greaterThan($start->addMinutes($kind->maxMinutes()))) {
                $errors['end'] = self::durationLimit($kind);
            }
        }

        if ($start !== null) {
            $this->put($after, $target, $class === TimeEntry::class ? 'break_minutes' : 'break_minutes_manual', (int) $input['break_minutes']);
            if ((int) $input['break_minutes'] > self::MAX_BREAK && array_intersect(['break_minutes', 'break_minutes_manual'], array_keys($after)) !== []) {
                $errors['break_minutes'] = (string) __('validation.max.numeric', ['attribute' => TimeCorrectionItemRows::label('break_minutes'), 'max' => self::MAX_BREAK]);
            }

            return [$after, $errors];
        }

        // Die Pause gehört zu Beginn und Ende; ohne sie ist die Dauer schon netto.
        if ($target?->started_at !== null) {
            $this->put($after, $target, 'break_minutes', 0);
        }
        $this->put($after, $target, 'minutes', (int) $input['minutes']);
        $kind = $target instanceof TimeEntry ? $target->kind : TimeEntryKind::Work;
        if ((int) $input['minutes'] < 1) {
            $errors['minutes'] = (string) __('time-correction.error.times_or_duration');
        } elseif (isset($after['minutes']) && (int) $input['minutes'] > $kind->maxMinutes()) {
            $errors['minutes'] = self::durationLimit($kind);
        }

        return [$after, $errors];
    }

    /**
     * Projekt, Aufgabe, Auftrag, Tätigkeit, Abrechenbarkeit und Beschreibung einer Zeitbuchung.
     *
     * @param  array<string, mixed>  $after
     * @param  array<string, mixed>  $row
     * @param  array<string, string>  $input
     * @return array<string, string>
     */
    private function booking(array &$after, array $row, array $input, ?TimeEntry $target, User $owner): array {
        $errors = [];
        $projectId = $target?->project_id;
        if (array_key_exists('project', $row)) {
            $projectId = $this->reference(Project::class, $row['project']);
            if ($projectId !== null && $projectId !== $target?->project_id && ! self::bookableProjects($owner)->whereKey($projectId)->exists()) {
                return ['project' => self::notAvailable('project_id')];
            }
        }
        $this->put($after, $target, 'project_id', $projectId);
        $projectChanged = array_key_exists('project_id', $after);

        $type = $this->activityType($input['activity_type'] ?? (string) ($row['activity_type'] ?? ''), $projectId, $target);
        if ($type === null) {
            $errors['activity_type'] = self::notAvailable('activity_type');
        } elseif ($type !== '') {
            $this->put($after, $target, 'activity_type', $type);
        }

        // Eine Aufgabe gehört zu ihrem Projekt: mit dem Projekt fällt sie weg, wenn keine andere gewählt ist.
        $taskId = array_key_exists('task', $row) ? $this->reference(Task::class, $row['task']) : ($projectChanged ? null : $target?->task_id);
        if ($projectId === null && $projectChanged) {
            $taskId = null;
        }
        if ($taskId !== null && ($projectChanged || $taskId !== $target?->task_id)
            && ! Task::query()->whereKey($taskId)->where('project_id', $projectId)->where('status', '!=', TaskStatus::Done)->exists()) {
            $errors['task'] = self::notAvailable('task_id');
        }
        $this->put($after, $target, 'task_id', $taskId);

        $order = trim((string) ($row['diary_entry'] ?? ''));
        if ($order === '' && $projectChanged && $target?->diary_entry_id !== null
            && ($projectId === null || ! DiaryEntry::query()->whereKey($target->diary_entry_id)->where('project_id', $projectId)->exists())) {
            // Ohne Aufträge des neuen Projekts gibt es kein Feld; der alte Auftrag gehört zum alten Projekt.
            $this->put($after, $target, 'diary_entry_id', null);
        } elseif ($order !== '') {
            // Unlesbare Auswahl wird 0 und scheitert an der Organisationsprüfung, statt den Auftrag still zu entfernen.
            $this->put($after, $target, 'diary_entry_id', $order === self::NO_ORDER ? null : Sqid::decodeOrNumeric(DiaryEntry::class, $order, 0));
        }

        if (array_key_exists('category', $row)) {
            $categoryId = $this->reference(ActivityCategory::class, $row['category']);
            if ($categoryId !== null && $categoryId !== $target?->activity_category_id && ! self::categories($owner)->whereKey($categoryId)->exists()) {
                $errors['category'] = self::notAvailable('activity_category_id');
            }
            $this->put($after, $target, 'activity_category_id', $categoryId);
        }

        // Ohne Angabe erbt eine neue Buchung die Vorgabe des Projekts (TimeEntryObserver).
        if (($row['billable'] ?? null) !== null && $row['billable'] !== '') {
            $this->put($after, $target, 'billable', StringHelper::parseBool((string) $row['billable'], false));
        }

        $this->put($after, $target, 'description', $this->text($input['description']));
        if (isset($after['description']) && mb_strlen((string) $after['description']) > self::MAX_DESCRIPTION) {
            $errors['description'] = (string) __('validation.max.string', ['attribute' => TimeCorrectionItemRows::label('description'), 'max' => self::MAX_DESCRIPTION]);
        }

        return $errors;
    }

    /**
     * @param  array<string, mixed>  $after
     * @param  array<string, string>  $input
     * @return array<string, string>
     */
    private function note(array &$after, array $input, TimeEntry|Attendance|null $target): array {
        $max = (int) Setting::get('validation.attendance.note_max', 1000);
        $this->put($after, $target, 'note', $this->text($input['note']));

        return isset($after['note']) && mb_strlen((string) $after['note']) > $max
            ? ['note' => (string) __('validation.max.string', ['attribute' => TimeCorrectionItemRows::label('note'), 'max' => $max])]
            : [];
    }

    /**
     * Tätigkeitstyp passend zum Projekt: ohne Projekt lehnt der Beobachter „Projekt“ ab. Leer heißt unverändert
     * (neu: Vorgabe des Beobachters), null heißt nicht wählbar.
     */
    private function activityType(string $choice, ?int $projectId, ?TimeEntry $target): ?string {
        $currentType = $target?->activity_type;
        if ($projectId !== null) {
            return $target !== null && $target->project_id === null ? TimeEntryActivityType::Project->value : '';
        }
        if ($choice === '' || $choice === TimeEntryActivityType::Project->value) {
            return $currentType === TimeEntryActivityType::Project ? TimeEntryActivityType::Admin->value : '';
        }
        $type = TimeEntryActivityType::tryFrom($choice);

        return $type !== null && ($type === $currentType || in_array($type, TimeEntryActivityType::withoutProject(), true)) ? $type->value : null;
    }

    /**
     * Zeitpunkt zu Tag und Uhrzeit in Ortszeit. Zeigt der Eintrag dieselbe Uhrzeit, bleibt sein Zeitpunkt (Sekunden,
     * zweite Stunde der Umstellungsnacht). Null, wenn es die Uhrzeit an dem Tag nicht gibt.
     */
    private function instant(string $date, string $time, ?CarbonInterface $original, User $owner): ?CarbonImmutable {
        return Tz::within(Tz::ofUser($owner), static function () use ($date, $time, $original): ?CarbonImmutable {
            if ($original !== null && Tz::toLocal($original)?->format('Y-m-d H:i') === $date . ' ' . $time) {
                return CarbonImmutable::instance($original);
            }
            $at = Tz::parse($date . ' ' . $time);

            return Tz::toLocal($at)?->format('Y-m-d H:i') === $date . ' ' . $time ? $at : null;
        });
    }

    /**
     * Beginn. Die Stunde, die es in der Umstellungsnacht zweimal gibt, liest PHP als die zweite; liegt das Ende davor
     * (02:30 bis 02:15 Uhr), ist die erste gemeint und nicht der Folgetag.
     *
     * @param  array<string, string>  $input
     */
    private function start(array $input, TimeEntry|Attendance|null $target, User $owner): ?CarbonImmutable {
        ['date' => $date, 'start' => $time, 'end' => $endTime, 'end_date' => $endDate] = $input;
        $start = $this->instant($date, $time, $target?->started_at, $owner);
        if ($start === null || $endTime === '' || $endDate !== '' || $endTime >= $time) {
            return $start;
        }
        $first = $start->subHour();
        $sameClock = Tz::within(Tz::ofUser($owner), static fn (): bool => Tz::toLocal($first)?->format('Y-m-d H:i') === $date . ' ' . $time);

        return $sameClock && $this->instant($date, $endTime, $target?->ended_at, $owner)?->greaterThan($first) ? $first : $start;
    }

    /**
     * Ende: ohne eigenes Datum am selben Tag oder, wenn es sonst vor dem Beginn läge, am Folgetag — wie in der
     * Eingabeleiste auf „Heute“.
     *
     * @param  array<string, string>  $input
     */
    private function end(array $input, CarbonImmutable $start, ?CarbonInterface $original, User $owner): ?CarbonImmutable {
        ['date' => $date, 'start' => $startTime, 'end' => $time, 'end_date' => $endDate] = $input;
        if ($endDate !== '') {
            return $this->instant($endDate, $time, $original, $owner);
        }
        $end = $this->instant($date, $time, $original, $owner);
        if ($time === $startTime || ($end !== null ? $end->greaterThan($start) : $time > $startTime)) {
            return $end;
        }

        return $this->instant(CarbonImmutable::parse($date)->addDay()->toDateString(), $time, $original, $owner);
    }

    private static function impliedEndDate(string $date, string $start, string $end): string {
        return $end >= $start ? $date : CarbonImmutable::parse($date)->addDay()->toDateString();
    }

    /**
     * Projekte, die sich buchen lassen — dieselbe Auswahl wie in der Eingabeleiste auf „Heute“.
     *
     * @return Builder<Project>
     */
    public static function bookableProjects(User $owner): Builder {
        return Project::query()->where('organization_id', $owner->organization_id)->where('status', ProjectStatus::Active);
    }

    /** @return Builder<ActivityCategory> */
    public static function categories(User $owner): Builder {
        return ActivityCategory::query()->where('organization_id', $owner->organization_id)->active();
    }

    /**
     * Beim Ändern nur Abweichungen, beim Anlegen nur belegte Felder.
     *
     * @param  array<string, mixed>  $after
     */
    private function put(array &$after, TimeEntry|Attendance|null $target, string $column, mixed $value): void {
        if ($target === null) {
            if ($value !== null && $value !== '' && ! ($value === 0 && str_starts_with($column, 'break_minutes'))) {
                $after[$column] = $value;
            }

            return;
        }
        $old = self::snapshot($target)[$column] ?? null;
        if ((in_array($column, ['description', 'note'], true) ? $this->text((string) $old) : $old) !== $value) {
            $after[$column] = $value;
        }
    }

    /** @return array<string, mixed> Werte in der Form, in der `before`/`after` sie speichern (Zeitpunkte in UTC) */
    private static function snapshot(TimeEntry|Attendance $target): array {
        $values = [];
        foreach (self::COLUMNS[$target::class] as $column) {
            $value = $target->getAttribute($column);
            $values[$column] = match (true) {
                $value instanceof CarbonInterface => $column === 'date' ? $value->toDateString() : $value->toDateTimeString(),
                $value instanceof \BackedEnum => $value->value,
                $value !== null && str_ends_with($column, '_id') => (int) $value,
                default => $value,
            };
        }

        return $values;
    }

    /** @param  class-string<\Illuminate\Database\Eloquent\Model>  $class */
    private function reference(string $class, mixed $value): ?int {
        $value = StringHelper::trimToNull($value);

        return $value === null ? null : (Sqid::decode($class, $value) ?? 0);
    }

    private function text(string $value): ?string {
        return StringHelper::trimToNull(StringHelper::normalizeLineEndings($value, "\n"));
    }

    private static function required(string $column): string {
        return (string) __('validation.required', ['attribute' => TimeCorrectionItemRows::label($column)]);
    }

    private static function notAvailable(string $column): string {
        return (string) __('time-correction.error.not_available', ['field' => TimeCorrectionItemRows::label($column)]);
    }

    private static function durationLimit(TimeEntryKind $kind): string {
        return (string) ($kind === TimeEntryKind::Machine
            ? __('Eine Gerätelaufzeit darf höchstens 31 Tage umfassen.')
            : __('Ein Zeiteintrag darf höchstens 24 Stunden umfassen.'));
    }
}
