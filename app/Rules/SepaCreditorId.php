<?php
/*
 * Created on   : Sat Dec 26 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SepaCreditorId.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Rules;

use Closure;
use CommonToolkit\ValueObjects\CreditorIdentifier;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Gläubiger-Identifikationsnummer: Aufbau und Prüfziffer. Ein Zahlendreher
 * fällt sonst erst auf, wenn die Bank die Lastschriftdatei zurückweist.
 */
final class SepaCreditorId implements ValidationRule {
    public function validate(string $attribute, mixed $value, Closure $fail): void {
        if ($value === null || $value === '') {
            return;
        }
        if (! is_string($value) || CreditorIdentifier::tryFrom($value) === null) {
            $fail('sepa.error.invalid_creditor_id')->translate();
        }
    }
}
