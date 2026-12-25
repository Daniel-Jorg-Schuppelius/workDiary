<?php
/*
 * Created on   : Fri Dec 25 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : CleanableRichText.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Rules;

use Closure;
use CommonToolkit\Exceptions\Parsers\DocumentLimitExceededException;
use CommonToolkit\Helper\Data\HTML\{HTMLSanitizer, HTMLSanitizerPolicy};
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Formatierter Text, den der Sanitizer vollständig liest: Zu viele oder zu tief
 * verschachtelte Tags weist die Eingabeprüfung ab, statt beim Bereinigen mit
 * einem Serverfehler zu enden. `max:` am Feld zählt nur die Zeichen.
 */
final class CleanableRichText implements ValidationRule {
    public function validate(string $attribute, mixed $value, Closure $fail): void {
        try {
            (new HTMLSanitizer(HTMLSanitizerPolicy::richText()))->clean(is_string($value) ? $value : null);
        } catch (DocumentLimitExceededException) {
            $fail((string) __('rich_text.error.too_complex'));
        }
    }
}
