<?php
/*
 * Created on   : Thu Dec 03 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : TimeCorrectionItemRows.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\TimeApproval;

use App\Models\Classification\ActivityCategory;
use App\Models\Diary\DiaryEntry;
use App\Models\Platform\User;
use App\Models\Project\{Project, Task};
use App\Models\Time\{TimeCorrectionItem, TimeEntry};
use App\Support\{CarbonFmt, Trans, Tz};
use BackedEnum;
use Carbon\CarbonImmutable;
use CommonToolkit\Helper\Data\{JsonHelper, StringHelper};
use Illuminate\Database\Eloquent\Model;

/** Vorher- und Nachher-Werte einer Korrekturposition als lesbare Zeilen, Uhrzeiten in der Ortszeit der betroffenen Person (MVP-1960). */
final class TimeCorrectionItemRows {
    private const string EMPTY = '—';

    /** @var array<string, array{0: class-string<Model>, 1: string}> */
    private const array REFERENCES = [
        'project_id' => [Project::class, 'name'],
        'task_id' => [Task::class, 'title'],
        'diary_entry_id' => [DiaryEntry::class, 'title'],
        'activity_category_id' => [ActivityCategory::class, 'label'],
    ];

    /** @return list<array{label: string, before: string, after: string, changed: bool}> */
    public function for(TimeCorrectionItem $item, ?User $owner = null): array {
        // Dieselbe Ortszeit, in der das Formular die Eingaben liest ({@see TimeCorrectionItemInput}).
        return Tz::within($owner !== null ? Tz::ofUser($owner) : Tz::current(), fn (): array => $this->rows($item));
    }

    /** @return list<array{label: string, before: string, after: string, changed: bool}> */
    private function rows(TimeCorrectionItem $item): array {
        $before = $item->before ?? [];
        $after = $item->after ?? [];
        $class = TimeCorrectionService::targetClass((string) $item->target_type);
        if ($class === TimeEntry::class && $item->action !== 'delete') {
            $after = $this->withMinutes($before, $after);
        }
        $casts = $class !== null ? (new $class)->getCasts() : [];

        $rows = [];
        foreach (array_keys($before + $after) as $field) {
            $field = (string) $field;
            $cast = (string) ($casts[$field] ?? '');
            $old = array_key_exists($field, $before) ? $this->value($field, $before[$field], $cast) : self::EMPTY;
            // Ein Feld, das die Änderung nicht nennt, bleibt, wie es ist.
            $new = match (true) {
                array_key_exists($field, $after) => $this->value($field, $after[$field], $cast),
                $item->action === 'update' => $old,
                default => self::EMPTY,
            };
            $rows[] = ['label' => self::label($field), 'before' => $old, 'after' => $new, 'changed' => $old !== $new];
        }

        return $rows;
    }

    public static function label(string $field): string {
        return Trans::or('time-correction.field.' . $field, Trans::or('validation.attributes.' . $field, $field));
    }

    /**
     * Aus Beginn und Ende rechnet der Beobachter die Minuten; die Ansicht zeigt dem Prüfer dieselbe Zahl.
     *
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @return array<string, mixed>
     */
    private function withMinutes(array $before, array $after): array {
        $new = $after + $before;
        if (array_intersect_key($after, array_flip(['started_at', 'ended_at', 'break_minutes', 'minutes'])) === []
            || ! is_string($new['started_at'] ?? null) || ! is_string($new['ended_at'] ?? null)) {
            return $after;
        }
        try {
            $gross = (int) CarbonImmutable::parse($new['started_at'], 'UTC')->diffInMinutes(CarbonImmutable::parse($new['ended_at'], 'UTC'), false);
        } catch (\Throwable) {
            return $after; // Unlesbare Altwerte zeigt die Zeile, wie sie sind.
        }

        return ['minutes' => max(0, $gross - (int) ($new['break_minutes'] ?? 0))] + $after;
    }

    private function value(string $field, mixed $value, string $cast): string {
        if ($value === null || $value === '') {
            return self::EMPTY;
        }
        if (! is_scalar($value)) {
            return JsonHelper::encode($value);
        }
        if (isset(self::REFERENCES[$field])) {
            [$class, $column] = self::REFERENCES[$field];

            return StringHelper::trimToNull((string) $class::query()->whereKey((int) $value)->value($column)) ?? '#' . (int) $value;
        }
        if (is_subclass_of($cast, BackedEnum::class)) {
            $case = $cast::tryFrom(is_int($cast::cases()[0]->value) ? (int) $value : (string) $value);

            return $case !== null && method_exists($case, 'label') ? (string) $case->label() : (string) $value;
        }

        return match ($cast) {
            'boolean' => (string) ($value ? __('Ja') : __('Nein')),
            'date' => $this->time((string) $value, static fn (CarbonImmutable $at): string => CarbonFmt::fdate($at)),
            'datetime' => $this->time((string) $value, static fn (CarbonImmutable $at): string => CarbonFmt::fdatetime($at)),
            default => (string) $value,
        };
    }

    /** @param \Closure(CarbonImmutable): string $format */
    private function time(string $value, \Closure $format): string {
        try {
            // Gespeichert werden die Ziffern als UTC, ein Versatz im Text zählt nicht — so zeigt die Ansicht, was geschrieben wird.
            return $format(CarbonImmutable::parse(CarbonImmutable::parse($value)->format('Y-m-d H:i:s'), 'UTC'));
        } catch (\Throwable) {
            return $value;
        }
    }
}
