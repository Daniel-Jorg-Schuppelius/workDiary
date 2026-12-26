<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailRuleConditions.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Rules;

use App\Automation\ConditionEvaluator;
use App\Enums\MailClient\{MailRuleField, MailRuleOperator};
use App\Models\MailClient\MailMessage;
use App\Services\MailClient\Rules\Exceptions\MailRuleRefusedException;
use CommonToolkit\Helper\Data\StringHelper;

/**
 * Bedingungen einer Mailregel (MVP-2089) in der DSL des
 * {@see ConditionEvaluator} — keine zweite Bedingungssprache. Geprüft werden
 * nur Kopfangaben aus dem Zwischenspeicher, kleingeschrieben; Text und
 * Anhangsnamen nie. Der Kontext lebt nur für die Auswertung und wird weder
 * gespeichert noch protokolliert.
 */
final class MailRuleConditions {
    public const int MAX_ROWS = 10;

    public const int MAX_VALUE = 200;

    public const string MATCH_ALL = 'all';

    public const string MATCH_ANY = 'any';

    public function __construct(private readonly ConditionEvaluator $evaluator) {}

    /**
     * Formularzeilen in die DSL. Leere Zeilen fallen weg; ohne Zeile null.
     *
     * @param  list<array{field?: mixed, operator?: mixed, value?: mixed}>  $rows
     * @return array<string, list<array{field: string, op: string, value: mixed}>>|null
     *
     * @throws MailRuleRefusedException
     */
    public static function fromRows(string $match, array $rows): ?array {
        $predicates = [];
        foreach ($rows as $row) {
            $field = MailRuleField::tryFrom((string) ($row['field'] ?? ''));
            $operator = MailRuleOperator::tryFrom((string) ($row['operator'] ?? ''));
            $value = mb_strtolower(StringHelper::truncate(trim((string) ($row['value'] ?? '')), self::MAX_VALUE, ''));
            if ($field === null && $operator === null && $value === '') {
                continue;
            }
            if ($field === null || $operator === null || ! in_array($operator, $field->operators(), true)) {
                throw new MailRuleRefusedException('condition', 'conditions');
            }
            if ($operator->needsValue() && $value === '') {
                throw new MailRuleRefusedException('condition_value', 'conditions');
            }
            $predicates[] = $operator->predicate($field, $value);
        }
        if (count($predicates) > self::MAX_ROWS) {
            throw new MailRuleRefusedException('condition_limit', 'conditions');
        }

        return $predicates === [] ? null : [$match === self::MATCH_ANY ? self::MATCH_ANY : self::MATCH_ALL => $predicates];
    }

    /**
     * Rückweg fürs Formular.
     *
     * @param  array<string, mixed>|null  $conditions
     * @return array{match: string, rows: list<array{field: string, operator: string, value: string}>}
     */
    public static function toRows(?array $conditions): array {
        $match = is_array($conditions) && array_key_exists(self::MATCH_ANY, $conditions) ? self::MATCH_ANY : self::MATCH_ALL;
        $rows = [];
        foreach ((array) ($conditions[$match] ?? []) as $predicate) {
            if (! is_array($predicate)) {
                continue;
            }
            $value = $predicate['value'] ?? '';
            $operator = match (true) {
                $value === true => MailRuleOperator::IsTrue,
                $value === false => MailRuleOperator::IsFalse,
                ($predicate['op'] ?? '') === '=' => MailRuleOperator::Equals,
                default => MailRuleOperator::tryFrom((string) ($predicate['op'] ?? '')) ?? MailRuleOperator::Contains,
            };
            $rows[] = [
                'field' => (string) ($predicate['field'] ?? ''),
                'operator' => $operator->value,
                'value' => is_string($value) ? $value : '',
            ];
        }

        return ['match' => $match, 'rows' => $rows];
    }

    /** @param  array<string, mixed>|null  $conditions */
    public function matches(?array $conditions, MailMessage $message): bool {
        return $conditions !== null && $conditions !== [] && $this->evaluator->matches($conditions, self::context($message));
    }

    /** @return array{from: string, recipients: string, subject: string, has_attachments: bool} */
    private static function context(MailMessage $message): array {
        // Nur Adressen: „endet auf @domain“ soll auf die Adresse zielen, nicht auf den Anzeigenamen.
        $recipients = [];
        foreach ([...(array) $message->to_addresses, ...(array) $message->cc_addresses] as $address) {
            if (trim($address['address']) !== '') {
                $recipients[] = trim($address['address']);
            }
        }

        return [
            'from' => mb_strtolower(trim((string) $message->from_address)),
            'recipients' => mb_strtolower(implode(', ', $recipients)),
            'subject' => mb_strtolower((string) $message->subject),
            'has_attachments' => (bool) $message->has_attachments,
        ];
    }
}
