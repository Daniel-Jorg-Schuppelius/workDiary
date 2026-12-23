<?php
/*
 * Created on   : Mon Aug 24 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : AbstractSubjectSection.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Privacy\SubjectData;

use App\Models\Contracts\CustomFieldSubject;
use App\Models\Customer\Customer;
use App\Models\Supplier\Supplier;
use App\Services\Contacts\ContactAreas;
use App\Services\Fields\{CustomFieldService, FieldSchema, RetiredFieldValues};
use App\Services\Stammdaten\ContactPersons;
use App\Support\{MorphMap, Tz};
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\{Builder, Model};
use InvalidArgumentException;

/** Gemeinsame Wert-/Aggregat-Formatierung aller Auskunfts-Abschnitte. */
abstract class AbstractSubjectSection implements SubjectDataSection {
    /** Erwarteten Modelltyp erzwingen (Sections sind kind-spezifisch verdrahtet). */
    protected function expect(Model $subject, string $class): void {
        if (! $subject instanceof $class) {
            throw new InvalidArgumentException(static::class . ' erwartet ' . $class . ', erhielt ' . $subject::class . '.');
        }
    }

    /**
     * Eigene Felder des Trägers (MVP-868) — sie können personenbezogen sein und
     * gehören deshalb in die Auskunft (Feature 182), auch bei abgeschalteter
     * Liste und für entfernte Felder (MVP-1938): die Werte sind weiter gespeichert.
     *
     * @return array<string, array{label: string, value: string|null}>
     */
    protected function customFields(Model&CustomFieldSubject $subject): array {
        $values = $subject->customValues();
        $definition = app(CustomFieldService::class)->definition((int) $subject->getAttribute('organization_id'), MorphMap::alias($subject::class));
        $fields = [];
        foreach ($definition !== null ? $definition->schema : [] as $field) {
            if ($field->type->hasValue() && ! $values->isEmpty($field)) {
                $fields['custom_' . $field->key] = $this->field($field->label, $values->display($field));
            }
        }
        foreach (RetiredFieldValues::disclosed($definition !== null ? $definition->schema : new FieldSchema([]), $values) as $index => $entry) {
            $fields['custom_retired_' . $index] = $this->field((string) __('fields.custom.retired', ['label' => $entry['label']]), $entry['text']);
        }

        return $fields;
    }

    /**
     * Ansprechpartner als Liste — Bereiche als Bezeichnung und Geburtsdatum
     * (MVP-2066/2067) sind Teil der Auskunft, auch bei abgeschaltetem Schalter.
     *
     * @return array<string, list<array<string, string|null>>>
     */
    protected function contactPersonList(Customer|Supplier $party): array {
        $persons = ContactPersons::normalizeAll((array) ($party->contact_persons ?? []));
        if ($persons === []) {
            return [];
        }
        $labels = app(ContactAreas::class)->labels((int) $party->organization_id);
        $rows = array_map(function (array $person) use ($labels): array {
            $areas = array_map(static fn (string $key): string => $labels[$key] ?? $key, $person['areas'] ?? []);
            unset($person['areas']);
            $row = array_map(fn (mixed $v): ?string => $this->str($v), $person);
            if ($areas !== []) {
                $row['areas'] = implode(', ', $areas);
            }

            return $row;
        }, $persons);

        return [__('Ansprechpartner') => $rows];
    }

    /** @return array{label: string, value: string|null} */
    protected function field(string $label, mixed $value): array {
        return ['label' => $label, 'value' => $this->str($value)];
    }

    protected function str(mixed $value): ?string {
        if ($value === null) {
            return null;
        }
        if ($value instanceof CarbonInterface) {
            // Ein reines Datum steht auf Mitternacht UTC und bleibt, wie es ist.
            return ($value->format('H:i:s') === '00:00:00' ? $value : $value->copy()->setTimezone(Tz::current()))->format('Y-m-d H:i:s');
        }
        if (is_bool($value)) {
            return $value ? __('Ja') : __('Nein');
        }
        if ($value instanceof \BackedEnum) {
            return $value instanceof \App\Enums\Contracts\HasLabel ? $value->label() : (string) $value->value;
        }
        if (is_scalar($value) || $value instanceof \Stringable) {
            $s = trim((string) $value);

            return $s === '' ? null : $s;
        }

        return null;
    }

    protected function date(mixed $value): ?string {
        return $value instanceof CarbonInterface ? $value->format('Y-m-d') : null;
    }

    /**
     * Familienzeile: Anzahl + Zeitraum (min/max der Datumsspalte) in einem
     * Query; mit `$columns` zusätzlich die Einzelzeilen als Detailauszug
     * (MVP-877) — nur die genannten Spalten, chronologisch.
     *
     * @param  Builder<covariant Model>  $query
     * @param  literal-string  $dateColumn
     * @param  array<string, int|string>  $details
     * @param  array<string, string>  $columns  Spalte → Beschriftung des Auszugs
     * @return array{table: string, label: string, count: int, from: string|null, to: string|null, details?: array<string, int|string>, columns?: array<string, string>, rows?: list<list<string|null>>}
     */
    protected function family(string $table, string $label, Builder $query, string $dateColumn, array $details = [], array $columns = []): array {
        $rowsQuery = clone $query;
        /** @var object{cnt: int|string|null, min_d: string|null, max_d: string|null}|null $agg */
        $agg = (clone $query)->toBase()
            ->reorder() // Relations-Sortierung entfernen — Aggregat + ORDER BY bricht unter ONLY_FULL_GROUP_BY
            ->selectRaw('COUNT(*) as cnt, MIN(' . $dateColumn . ') as min_d, MAX(' . $dateColumn . ') as max_d')
            ->first();

        $row = [
            'table' => $table,
            'label' => $label,
            'count' => (int) ($agg->cnt ?? 0),
            'from' => $this->dateString($agg->min_d ?? null),
            'to' => $this->dateString($agg->max_d ?? null),
        ];
        if ($details !== []) {
            $row['details'] = $details;
        }
        if ($columns !== []) {
            $row['columns'] = $columns;
            $row['rows'] = [];
            foreach ($rowsQuery->reorder()->orderBy($dateColumn)->orderBy($rowsQuery->getModel()->getKeyName())->cursor() as $record) {
                $row['rows'][] = array_map(fn (string $column): ?string => $this->str($record->getAttribute($column)), array_keys($columns));
            }
        }

        return $row;
    }

    /**
     * Familie aus berechneten Zeilen (Nachschlagewerte, zusammengesetzte Spalten),
     * wo {@see family()} nur Attribute lesen kann; Zeitraum aus dem Datum je Datensatz.
     *
     * @template TRecord
     * @param  array<string, string>  $columns  Schlüssel → Beschriftung
     * @param  iterable<TRecord>  $records
     * @param  \Closure(TRecord): list<string|null>  $row
     * @param  \Closure(TRecord): mixed  $date  Datumswert für den Zeitraum
     * @param  array<string, int|string>  $details
     * @return array{table: string, label: string, count: int, from: string|null, to: string|null, details?: array<string, int|string>, columns: array<string, string>, rows: list<list<string|null>>}
     */
    protected function rowFamily(string $table, string $label, array $columns, iterable $records, \Closure $row, \Closure $date, array $details = []): array {
        $rows = [];
        $from = null;
        $to = null;
        foreach ($records as $record) {
            $rows[] = $row($record);
            $day = $this->date($date($record));
            if ($day !== null) {
                $from = $from === null || $day < $from ? $day : $from;
                $to = $to === null || $day > $to ? $day : $to;
            }
        }

        $family = ['table' => $table, 'label' => $label, 'count' => count($rows), 'from' => $from, 'to' => $to];
        if ($details !== []) {
            $family['details'] = $details;
        }

        return [...$family, 'columns' => $columns, 'rows' => $rows];
    }

    private function dateString(mixed $value): ?string {
        if ($value === null || $value === '') {
            return null;
        }

        return substr((string) $value, 0, 10);
    }
}
