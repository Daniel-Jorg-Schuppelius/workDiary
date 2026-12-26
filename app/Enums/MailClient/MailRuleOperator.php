<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailRuleOperator.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Enums\MailClient;

use App\Enums\Concerns\HasOptions;
use App\Enums\Contracts\HasLabel;

/**
 * Vergleich einer Regelbedingung (MVP-2089), übersetzt in die Bedingungs-DSL
 * von {@see \App\Automation\ConditionEvaluator}. Texte vergleicht die Regel
 * ohne Groß-/Kleinschreibung.
 */
enum MailRuleOperator: string implements HasLabel {
    use HasOptions;

    case Contains = 'contains';
    case NotContains = 'not_contains';
    case Equals = 'equals';
    case StartsWith = 'starts_with';
    case EndsWith = 'ends_with';
    case IsTrue = 'is_true';
    case IsFalse = 'is_false';

    public function label(): string {
        return (string) __('mailclient_rules.enum.operator.' . $this->value);
    }

    public function needsValue(): bool {
        return ! in_array($this, [self::IsTrue, self::IsFalse], true);
    }

    /** @return array{field: string, op: string, value: mixed} */
    public function predicate(MailRuleField $field, string $value): array {
        return match ($this) {
            self::Equals => ['field' => $field->value, 'op' => '=', 'value' => $value],
            self::IsTrue => ['field' => $field->value, 'op' => '=', 'value' => true],
            self::IsFalse => ['field' => $field->value, 'op' => '=', 'value' => false],
            default => ['field' => $field->value, 'op' => $this->value, 'value' => $value],
        };
    }
}
