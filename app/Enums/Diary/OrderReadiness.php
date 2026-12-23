<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : OrderReadiness.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Enums\Diary;

use App\Enums\Concerns\HasOptions;
use App\Enums\Contracts\HasLabel;

/**
 * Startklar-Ampel eines Auftrags aus seinen erwarteten Unterlagen (MVP-2047).
 * Ohne Anforderung bleibt die Spalte leer; beim Sortieren zählt das wie
 * startklar, denn auf nichts wartet der Auftrag nicht.
 */
enum OrderReadiness: int implements HasLabel {
    use HasOptions;

    case Ready = 1;
    case Partial = 2;
    case Missing = 3;

    public function label(): string {
        return (string) __('diary.readiness.' . $this->name);
    }

    /**
     * Sortierausdruck: startklar zuerst, leere Ampel wie startklar.
     *
     * @param literal-string $column
     *
     * @return literal-string
     */
    public static function orderExpression(string $column = 'diary_entries.readiness'): string {
        return 'COALESCE(' . $column . ', ' . self::Ready->value . ')';
    }

    // Phase 206: Unterlagen/Parken (MVP-2047) — Ampel aus den Positionen und Darstellung.

    /**
     * Ampel aus den Positionen der Anforderungsliste: ohne Position keine
     * Ampel, eine fehlende wichtige macht rot, sonst gelb, bis alle da oder
     * entfallen sind.
     */
    public static function assess(int $positions, int $open, int $openImportant): ?self {
        return match (true) {
            $positions <= 0 => null,
            $openImportant > 0 => self::Missing,
            $open > 0 => self::Partial,
            default => self::Ready,
        };
    }

    public function tone(): string {
        return match ($this) {
            self::Ready => 'success',
            self::Partial => 'warning',
            self::Missing => 'error',
        };
    }

    public function icon(): string {
        return match ($this) {
            self::Ready => 'task_alt',
            self::Partial => 'pending',
            self::Missing => 'report',
        };
    }
}
