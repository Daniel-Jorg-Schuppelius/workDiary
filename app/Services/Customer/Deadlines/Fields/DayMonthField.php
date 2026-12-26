<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : DayMonthField.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Customer\Deadlines\Fields;

use App\Services\Fields\Contracts\FieldExtension;
use App\Services\Fields\FieldDefinition;
use Closure;

/**
 * Fachtyp „Tag und Monat“ (Feature 197, MVP-2069) für den Abschlussstichtag:
 * Eingabe `TT.MM`, gespeichert `MM-TT`, angezeigt `TT.MM.`. Der 29.02. ist
 * erlaubt — der Rechner nimmt außerhalb von Schaltjahren den 28.02.
 */
final class DayMonthField implements FieldExtension {
    public const string KEY = 'day_month';

    public function key(): string {
        return self::KEY;
    }

    public function rules(FieldDefinition $field): array {
        return ['string', 'max:6', static function (string $attribute, mixed $value, Closure $fail): void {
            if (self::parse($value) === null) {
                $fail((string) __('customer_deadline.error.day_month'));
            }
        }];
    }

    public function normalize(FieldDefinition $field, mixed $raw): mixed {
        $parsed = self::parse($raw);

        return $parsed !== null ? sprintf('%02d-%02d', $parsed[0], $parsed[1]) : null;
    }

    public function display(FieldDefinition $field, mixed $value): string {
        $parsed = self::parse($value);

        return $parsed !== null ? sprintf('%02d.%02d.', $parsed[1], $parsed[0]) : '—';
    }

    public function inputView(): ?string {
        return null;
    }

    /**
     * Monat und Tag aus `TT.MM(.)` oder dem Speicherwert `MM-TT`; null bei
     * leerem oder unmöglichem Wert.
     *
     * @return array{0: int, 1: int}|null
     */
    public static function parse(mixed $value): ?array {
        if (! is_string($value)) {
            return null;
        }
        $value = trim($value);
        if (preg_match('/^(\d{1,2})\.(\d{1,2})\.?$/', $value, $m) === 1) {
            [$day, $month] = [(int) $m[1], (int) $m[2]];
        } elseif (preg_match('/^(\d{2})-(\d{2})$/', $value, $m) === 1) {
            [$month, $day] = [(int) $m[1], (int) $m[2]];
        } else {
            return null;
        }

        // Schaltjahr als Prüfjahr, damit der 29.02. gilt.
        return checkdate($month, $day, 2028) ? [$month, $day] : null;
    }
}
