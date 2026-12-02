<?php
/*
 * Created on   : Mon Nov 30 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PositiveDecimal.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Rules;

use Closure;
use CommonToolkit\ValueObjects\Decimal;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Zahl größer null in deutscher oder englischer Schreibweise („1,0823“, „0.95“) für Textfelder mit
 * `inputmode="decimal"`. Gelesen wie später gerechnet wird ({@see Decimal::ofNullable()} auf der Zielskala): ein
 * Wert, der dort zu null rundet, gilt nicht.
 */
final class PositiveDecimal implements ValidationRule {
    public function __construct(private readonly int $scale) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void {
        $number = is_string($value) || is_int($value) ? Decimal::ofNullable($value, $this->scale) : null;
        if ($number === null) {
            $fail((string) __('validation.numeric'));

            return;
        }
        if (! $number->isPositive()) {
            $fail((string) __('validation.gt.numeric', ['value' => '0']));
        }
    }
}
