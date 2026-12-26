<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ExternalIntakeForm.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Sales\Intake;

use App\Enums\Fields\FieldType;
use App\Models\Platform\Organization;
use App\Models\Sales\LeadIntake;
use App\Services\Fields\{FieldDefinition, FieldSchema, FieldValues};
use App\Services\Sales\Intake\Contracts\OffersExternalIntake;

/**
 * Was der Interessent über den befristeten Link sieht und schreibt (Feature
 * 219, MVP-2075): nur Felder und Unterlagen, die ein aktives Prüfpaket der
 * Akte dafür freigibt ({@see OffersExternalIntake}) — nie Grundteil,
 * Fristmerkmale, Prüfung oder Entscheidung. Hängt ein Feld an einem nicht
 * freigegebenen, entfällt es. Enge Angaben (Ausweis, Gesundheit) lassen sich
 * schreiben, die Seite zeigt sie aber nicht wieder an.
 */
final class ExternalIntakeForm {
    public function __construct(private readonly IntakePackages $packages) {}

    /**
     * Freigegebene Schlüssel der Akte (mit Paketpräfix).
     *
     * @return array<string, true>
     */
    public function keys(LeadIntake $intake): array {
        $organization = Organization::query()->withoutGlobalScopes()->find($intake->organization_id);
        if (! $organization instanceof Organization) {
            return [];
        }
        $available = $this->packages->available($organization);
        $full = $intake->fullSchema();
        $keys = [];
        foreach ($intake->packageSnapshots() as $snapshot) {
            $package = $available[$snapshot->key] ?? null;
            if (! $package instanceof OffersExternalIntake) {
                continue;
            }
            foreach ($package->externalFields() as $field) {
                $key = IntakeKeys::package($snapshot->key, $field);
                if ($full->has($key)) {
                    $keys[$key] = true;
                }
            }
        }

        do {
            $changed = false;
            foreach (array_keys($keys) as $key) {
                $condition = $full->get($key)?->visibleIf['field'] ?? null;
                if (is_string($condition) && ! isset($keys[$condition])) {
                    unset($keys[$key]);
                    $changed = true;
                }
            }
        } while ($changed);

        return $keys;
    }

    /** Felder der Seite mit ihren Abschnitten, ohne Unterlagen. */
    public function schema(LeadIntake $intake): FieldSchema {
        $keys = $this->keys($intake);
        $out = [];
        $section = null;
        foreach ($intake->fullSchema() as $field) {
            if ($field->type === FieldType::Section) {
                $section = $field;

                continue;
            }
            if (! isset($keys[$field->key]) || IntakeKeys::isDocument($field->key)) {
                continue;
            }
            if ($section !== null) {
                $out[] = $section;
                $section = null;
            }
            $out[] = $field;
        }

        return new FieldSchema($out);
    }

    /** @return list<FieldDefinition> Unterlagen, die der Interessent hochladen darf */
    public function documents(LeadIntake $intake): array {
        $keys = $this->keys($intake);

        return array_values(array_filter(
            $intake->fullSchema()->all(),
            static fn (FieldDefinition $field): bool => isset($keys[$field->key]) && IntakeKeys::isDocument($field->key),
        ));
    }

    /** Werte, die die Seite zeigen darf: freigegebene ohne enge Angaben. */
    public function visibleValues(LeadIntake $intake): FieldValues {
        $keys = array_diff_key($this->keys($intake), $intake->sensitiveMap());
        $values = array_intersect_key($intake->fieldDocumentValues()->toArray(), $keys);

        return new FieldValues($values);
    }

    /** @return list<string> enge Felder der Seite, die schon eine Angabe tragen (nur Hinweis, kein Wert) */
    public function answeredSensitive(LeadIntake $intake): array {
        $values = $intake->fieldDocumentValues();
        $sensitive = $intake->sensitiveMap();
        $out = [];
        foreach ($this->schema($intake) as $field) {
            if (isset($sensitive[$field->key]) && $values->isAnswered($field)) {
                $out[] = $field->key;
            }
        }

        return $out;
    }
}
