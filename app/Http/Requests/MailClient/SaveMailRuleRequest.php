<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SaveMailRuleRequest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Requests\MailClient;

use App\Enums\MailClient\{MailRuleActionType, MailRuleField, MailRuleKind, MailRuleOperator};
use App\Http\Requests\BaseFormRequest;
use App\Http\Requests\Concerns\DecodesSqidInputs;
use App\Models\Customer\Customer;
use App\Models\MailClient\{MailCategory, MailFolder};
use App\Models\Platform\User;
use App\Models\Project\Project;
use App\Services\MailClient\Rules\{MailRuleConditions, MailRuleInput, MailRules};
use Illuminate\Validation\Rule;

/**
 * Eingaben einer Regel oder Schnellaktion (MVP-2089). Formfragen prüft die
 * Anfrage; Rechte, Ziele und Schleifen prüft {@see MailRules::save()}.
 */
final class SaveMailRuleRequest extends BaseFormRequest {
    use DecodesSqidInputs;

    /** @var array<string, class-string> */
    protected array $sqidFields = [
        'file_customer_id' => Customer::class,
        'file_project_id' => Project::class,
        'task_project_id' => Project::class,
        'category_id' => MailCategory::class,
        'assign_user_id' => User::class,
        'move_folder_id' => MailFolder::class,
    ];

    /** @return array<string, mixed> */
    public function rules(): array {
        return [
            'name' => ['required', 'string', 'max:' . MailRules::MAX_NAME],
            'kind' => ['nullable', Rule::enum(MailRuleKind::class)],
            'priority' => ['nullable', 'integer', 'min:1', 'max:999'],
            'is_active' => ['nullable', 'boolean'],
            'is_final' => ['nullable', 'boolean'],
            'match' => ['nullable', Rule::in([MailRuleConditions::MATCH_ALL, MailRuleConditions::MATCH_ANY])],
            'conditions' => ['nullable', 'array', 'max:' . MailRuleConditions::MAX_ROWS],
            'conditions.*.field' => ['nullable', Rule::enum(MailRuleField::class)],
            'conditions.*.operator' => ['nullable', Rule::enum(MailRuleOperator::class)],
            'conditions.*.value' => ['nullable', 'string', 'max:' . MailRuleConditions::MAX_VALUE],
            'actions' => ['required', 'array', 'min:1'],
            'actions.*' => ['distinct', Rule::enum(MailRuleActionType::class)],
            'file_customer_id' => ['nullable', 'integer', 'min:1'],
            'file_project_id' => ['nullable', 'integer', 'min:1'],
            'task_project_id' => ['nullable', 'integer', 'min:1'],
            'task_due_days' => ['nullable', 'integer', 'min:0', 'max:' . MailRules::MAX_DUE_DAYS],
            'task_title' => ['nullable', 'string', 'max:' . MailRules::MAX_TITLE],
            'task_take_subject' => ['nullable', 'boolean'],
            'forward_to' => ['nullable', 'string', 'max:255'],
            'category_id' => ['nullable', 'integer', 'min:1'],
            'assign_user_id' => ['nullable', 'integer', 'min:1'],
            'move_folder_id' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array {
        $out = [];
        foreach (['name', 'kind', 'priority', 'is_active', 'is_final', 'match', 'conditions', 'actions', 'file_customer_id', 'file_project_id', 'task_project_id', 'task_due_days', 'task_title', 'task_take_subject', 'forward_to', 'category_id', 'assign_user_id', 'move_folder_id'] as $field) {
            $out[$field] = (string) __('mailclient_rules.field.' . $field);
        }

        return $out;
    }

    /** @throws \App\Services\MailClient\Rules\Exceptions\MailRuleRefusedException */
    public function toInput(MailRuleKind $kind): MailRuleInput {
        $data = $this->validated();
        /** @var list<array{field?: mixed, operator?: mixed, value?: mixed}> $rows */
        $rows = array_values(array_filter((array) ($data['conditions'] ?? []), 'is_array'));

        return new MailRuleInput(
            kind: $kind,
            name: (string) $data['name'],
            priority: (int) ($data['priority'] ?? 100),
            isActive: (bool) ($data['is_active'] ?? false),
            isFinal: (bool) ($data['is_final'] ?? false),
            conditions: MailRuleConditions::fromRows((string) ($data['match'] ?? MailRuleConditions::MATCH_ALL), $rows),
            actions: array_map(fn (string $type): array => $this->action(MailRuleActionType::from($type), $data), array_values((array) $data['actions'])),
        );
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function action(MailRuleActionType $type, array $data): array {
        return ['type' => $type->value] + match ($type) {
            // Projekt vor Kunde: abgelegt wird beim genaueren Ziel.
            MailRuleActionType::File => filled($data['file_project_id'] ?? null)
                ? ['target_kind' => 'project', 'target_id' => (int) $data['file_project_id']]
                : ['target_kind' => 'customer', 'target_id' => (int) ($data['file_customer_id'] ?? 0)],
            MailRuleActionType::Task => [
                'project_id' => (int) ($data['task_project_id'] ?? 0),
                'due_days' => (int) ($data['task_due_days'] ?? 0),
                'title' => $data['task_title'] ?? null,
                'take_subject' => (bool) ($data['task_take_subject'] ?? false),
            ],
            MailRuleActionType::Forward => ['to' => (string) ($data['forward_to'] ?? '')],
            MailRuleActionType::Category => ['category_id' => (int) ($data['category_id'] ?? 0)],
            MailRuleActionType::Assign => ['user_id' => (int) ($data['assign_user_id'] ?? 0)],
            MailRuleActionType::Move => ['folder_id' => (int) ($data['move_folder_id'] ?? 0)],
            default => [],
        };
    }
}
