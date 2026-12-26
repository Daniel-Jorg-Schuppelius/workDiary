<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : NamesSubjects.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Privacy\SubjectData;

use App\Models\Platform\User;
use App\Support\{EntityType, MorphMap};
use Illuminate\Database\Eloquent\Model;

/**
 * Lesbare Namen für Morph-Verweise (Kunde, Lieferant, Auftrag) und Personen
 * in der Auskunft — nie IDs. Ein Datensatz außerhalb der Organisation oder ein
 * gelöschter erscheint nur mit seiner Art.
 *
 * @mixin AbstractSubjectSection
 */
trait NamesSubjects {
    /**
     * @param  iterable<array{0: string, 1: int}>  $references  Morph-Alias und ID
     * @return array<string, string> `alias:id` → „Name (Art)“
     */
    protected function subjectLabels(int $organizationId, iterable $references): array {
        $ids = [];
        foreach ($references as [$type, $id]) {
            $ids[$type][$id] = true;
        }

        $labels = [];
        foreach ($ids as $type => $keys) {
            $kind = EntityType::label($type);
            $class = MorphMap::classFor($type);
            $names = [];
            if ($class !== null && is_subclass_of($class, Model::class)) {
                foreach (array_chunk(array_keys($keys), 1000) as $chunk) {
                    foreach ($class::query()->withoutGlobalScopes()->whereKey($chunk)->get() as $record) {
                        if ((int) $record->getAttribute('organization_id') === $organizationId) {
                            $names[(int) $record->getKey()] = $this->recordName($record);
                        }
                    }
                }
            }
            foreach (array_keys($keys) as $id) {
                $name = $names[$id] ?? null;
                $labels[$type . ':' . $id] = $name !== null ? $name . ' (' . $kind . ')' : $kind;
            }
        }

        return $labels;
    }

    /**
     * @param  iterable<int|string|null>  $ids
     * @return array<int, string>
     */
    protected function userNames(iterable $ids): array {
        $keys = [];
        foreach ($ids as $id) {
            if ($id !== null && (int) $id > 0) {
                $keys[(int) $id] = true;
            }
        }
        if ($keys === []) {
            return [];
        }

        $names = [];
        foreach (array_chunk(array_keys($keys), 1000) as $chunk) {
            foreach (User::query()->withoutGlobalScopes()->whereKey($chunk)->pluck('name', 'id') as $id => $name) {
                $names[(int) $id] = (string) $name;
            }
        }

        return $names;
    }

    private function recordName(Model $record): ?string {
        foreach (['name', 'company', 'title', 'number'] as $attribute) {
            $value = array_key_exists($attribute, $record->getAttributes()) ? $record->getAttribute($attribute) : null;
            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        return null;
    }
}
