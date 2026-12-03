<?php
/*
 * Created on   : Wed Dec 02 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : RetiredFieldValues.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Fields;

use App\Enums\Fields\FieldType;
use CommonToolkit\Helper\Data\DateHelper;

/**
 * Werte entfernter eigener Felder (MVP-1938). Sie bleiben im Wertesatz unter
 * einem reservierten Schlüssel liegen, mit Bezeichnung und Anzeigetext von
 * damals: unsichtbar für Formular, Anzeige, Suche und Export, sichtbar in der
 * Auskunft.
 *
 * Zurück kommt ein Wert nur in dasselbe Feld: gleicher Schlüssel und gleiche
 * Bezeichnung, oder der Schlüssel ist ausdrücklich genannt (Branchenprofil).
 * Der Schlüssel allein genügt nicht — er entsteht aus der Bezeichnung, und ein
 * umbenanntes Feld behält seinen: Ein neues Feld „Kostenstelle“ zeigte sonst
 * die Werte eines Felds, das zuletzt „Projektnummer“ hieß.
 *
 * @phpstan-type RetiredEntry array{key: string, label: string, text: string, value: mixed}
 */
final class RetiredFieldValues {
    /** Reservierter Schlüssel im Wertesatz (Feldschlüssel beginnen mit einem Buchstaben). */
    public const string KEY = '_retired';

    /** @return list<RetiredEntry> */
    public static function of(FieldValues $values): array {
        $stored = $values->get(self::KEY);
        $entries = [];
        foreach (is_array($stored) ? $stored : [] as $entry) {
            if (is_array($entry) && is_string($entry['key'] ?? null)) {
                $entries[] = [
                    'key' => $entry['key'],
                    'label' => is_string($entry['label'] ?? null) ? $entry['label'] : $entry['key'],
                    'text' => is_string($entry['text'] ?? null) ? $entry['text'] : '',
                    'value' => $entry['value'] ?? null,
                ];
            }
        }

        return $entries;
    }

    /**
     * Alles Gespeicherte, was die Feldliste nicht führt — für die Auskunft.
     *
     * @return list<array{label: string, text: string}>
     */
    public static function disclosed(FieldSchema $schema, FieldValues $values): array {
        $out = [];
        foreach (self::unlisted($schema, $values) as $key => $value) {
            $out[] = ['label' => $key, 'text' => self::text($value)];
        }
        foreach (self::of($values) as $entry) {
            $out[] = ['label' => $entry['label'], 'text' => $entry['text']];
        }

        return $out;
    }

    /**
     * Wertesatz nach einer Änderung der Feldliste: Werte entfernter Felder und
     * solche, die nicht zum neuen Typ passen, treten zurück; Werte
     * zurückgekehrter Felder kommen wieder.
     *
     * @param  list<string>  $namedKeys  ausdrücklich genannte Schlüssel der neuen Liste
     */
    public static function rebase(FieldSchema $from, FieldSchema $to, FieldValues $values, array $namedKeys, ?FieldExtensionRegistry $extensions = null): FieldValues {
        $live = $values->toArray();
        $retired = self::of($values);
        unset($live[self::KEY]);

        foreach ($live as $key => $value) {
            $key = (string) $key;
            if (str_starts_with($key, '_')) {
                continue;
            }
            $old = $from->get($key);
            $new = self::valueField($to, $key);
            if ($old !== null && $new !== null && $old->type === $new->type && $old->extension === $new->extension) {
                continue;
            }
            if ($new !== null && self::fits($new, $value)) {
                $live[$key] = self::converted($new, $value);

                continue;
            }
            unset($live[$key]);
            if (! self::isBlank($value)) {
                $retired[] = [
                    'key' => $key,
                    'label' => $old !== null ? $old->label : $key,
                    'text' => $old !== null ? $values->display($old, $extensions) : self::text($value),
                    'value' => $value,
                ];
            }
        }

        foreach ($retired as $index => $entry) {
            $field = self::valueField($to, $entry['key']);
            if ($field === null || ! self::isBlank($live[$field->key] ?? null)) {
                continue;
            }
            $same = self::sameLabel($entry['label'], $field->label)
                || ($from->get($field->key) === null && in_array($field->key, $namedKeys, true));
            if ($same && self::fits($field, $entry['value'])) {
                $live[$field->key] = self::converted($field, $entry['value']);
                unset($retired[$index]);
            }
        }

        return new FieldValues($retired === [] ? $live : [...$live, self::KEY => array_values($retired)]);
    }

    /**
     * Beim Speichern eines Datensatzes: Was die Feldliste nicht führt, bleibt
     * stehen. Ein neuer Wert ersetzt den zurückgetretenen desselben Felds.
     */
    public static function keep(FieldSchema $schema, FieldValues $stored, FieldValues $new): FieldValues {
        $kept = self::unlisted($schema, $stored);
        $retired = array_values(array_filter(self::of($stored), static function (array $entry) use ($schema, $new): bool {
            $field = self::valueField($schema, $entry['key']);

            return $field === null || ! self::sameLabel($entry['label'], $field->label) || $new->isEmpty($field);
        }));
        if ($retired !== []) {
            $kept[self::KEY] = $retired;
        }

        return $kept === [] ? $new : $new->with($kept);
    }

    /**
     * Werte ohne Feld in der Liste (Altbestand vor MVP-1938).
     *
     * @return array<string, mixed>
     */
    private static function unlisted(FieldSchema $schema, FieldValues $values): array {
        $unlisted = [];
        foreach ($values->toArray() as $key => $value) {
            if (! str_starts_with((string) $key, '_') && ! self::isBlank($value) && ! $schema->has((string) $key)) {
                $unlisted[(string) $key] = $value;
            }
        }

        return $unlisted;
    }

    private static function valueField(FieldSchema $schema, string $key): ?FieldDefinition {
        $field = $schema->get($key);

        return $field !== null && $field->type->hasValue() ? $field : null;
    }

    /** Passt ein gespeicherter Wert zum Typ des Felds? Werte von Fachtypen kennt nur ihr eigener Typ. */
    public static function fits(FieldDefinition $field, mixed $value): bool {
        if ($field->extension !== null) {
            return false;
        }
        $items = is_array($value) ? array_values($value) : [$value];
        if ($items === [] || array_filter($items, static fn (mixed $item): bool => ! is_scalar($item)) !== []) {
            return false;
        }
        if ($field->type === FieldType::Multichoice) {
            return array_diff(array_map(strval(...), $items), $field->options) === [];
        }
        if (is_array($value)) {
            return false;
        }

        return match ($field->type) {
            FieldType::Boolean => is_bool($value),
            FieldType::Number, FieldType::Measurement => is_numeric($value),
            FieldType::Scale => is_numeric($value) && (float) $value >= ($field->min ?? 1) && (float) $value <= ($field->max ?? 5),
            FieldType::Date, FieldType::DateTime => is_string($value) && DateHelper::isDateTime($value),
            FieldType::Choice => in_array((string) $value, $field->options, true),
            default => ! is_bool($value),
        };
    }

    /** Wert in der Speicherform des Felds. */
    private static function converted(FieldDefinition $field, mixed $value): mixed {
        return FieldValues::normalize(new FieldSchema([$field]), [$field->key => $value])->get($field->key);
    }

    private static function sameLabel(string $a, string $b): bool {
        return mb_strtolower(trim($a)) === mb_strtolower(trim($b));
    }

    private static function isBlank(mixed $value): bool {
        return $value === null || $value === '' || $value === [] || $value === false;
    }

    private static function text(mixed $value): string {
        return implode(', ', array_map(
            static fn (mixed $item): string => is_scalar($item) ? (string) $item : '',
            is_array($value) ? $value : [$value],
        ));
    }
}
