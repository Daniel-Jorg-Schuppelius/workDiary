<?php
/*
 * Created on   : Sun Jun 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : Searchable.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;

/**
 * Einheitliche Freitext-Suche (LIKE) über eine pro Modell definierte
 * Spaltenliste. Modelle überschreiben searchableColumns().
 */
trait Searchable {
    /**
     * Durchsuchte Spalten. Standard nur „name"; Modelle überschreiben dies.
     *
     * @return list<string>
     */
    protected function searchableColumns(): array {
        return ['name'];
    }

    /**
     * Optional: durchsuchbare Relationen (Relation => Spalten, via orWhereHas).
     *
     * @return array<string, list<string>>
     */
    protected function searchableRelations(): array {
        return [];
    }

    /** Schlüssel, den der Suchbegriff direkt nennt (etwa „#123“); null ohne Nummernsuche. */
    protected function searchableKey(string $term): ?int {
        return null;
    }

    /**
     * Freitextsuche über searchableColumns(); leerer Term lässt die Query
     * unverändert.
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeSearch(Builder $query, ?string $term): Builder {
        $term = trim((string) $term);
        if ($term === '') {
            return $query;
        }

        return $query->where(function (Builder $q) use ($term): void {
            foreach ($this->searchableColumns() as $i => $column) {
                $i === 0
                    ? $q->whereLikeEscaped($column, $term)
                    : $q->orWhereLikeEscaped($column, $term);
            }

            foreach ($this->searchableRelations() as $relation => $columns) {
                $q->orWhereHas($relation, function (Builder $r) use ($columns, $term): void {
                    $r->where(function (Builder $w) use ($columns, $term): void {
                        foreach ($columns as $i => $column) {
                            $i === 0
                                ? $w->whereLikeEscaped($column, $term)
                                : $w->orWhereLikeEscaped($column, $term);
                        }
                    });
                });
            }

            $key = $this->searchableKey($term);
            if ($key !== null) {
                $q->orWhere($this->getQualifiedKeyName(), $key);
            }
        });
    }
}
