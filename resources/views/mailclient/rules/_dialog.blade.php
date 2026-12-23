{{--
  Created on   : Fri Dec 18 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _dialog.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Regel oder Schnellaktion anlegen bzw. ändern (MVP-2089). Wirkungen stehen nur zur Wahl, wenn die Person sie selbst
     auslösen darf. Variablen: $account, $rule (null = neu), $kind, $match, $rows (Bedingungszeilen), $actions (Art → Parameter),
     $choices (erlaubte Wirkungen), $customers, $projects, $categories, $assignees, $folders. --}}
@php
    use App\Enums\MailClient\{MailRuleActionType, MailRuleField, MailRuleKind, MailRuleOperator};
    /** @var \App\Models\MailClient\MailRule|null $rule */
    $isRule = $kind === MailRuleKind::Rule;
    $selectedTypes = (array) old('actions', array_keys($actions));
    $param = static fn (string $type, string $key, mixed $default = null): mixed => $actions[$type][$key] ?? $default;
    $sqidOf = static fn (string $class, mixed $id): string => $id ? (string) \App\Support\Sqid::encode($class, (int) $id) : '';
    $fileKind = (string) $param('file', 'target_kind', '');
    $fileId = (int) $param('file', 'target_id', 0);
    $offered = static fn (MailRuleActionType $type): bool => in_array($type, $choices, true);
@endphp
<x-modal
    :title="__('mailclient_rules.dialog.' . ($rule === null ? 'create_' : 'edit_') . $kind->value)"
    :eyebrow="$account->name"
    :icon="$kind->icon()"
    tone="primary"
    :action="$rule === null ? route('mailclient.accounts.rules.store', $account) : route('mailclient.rules.update', $rule)"
    :method="$rule === null ? 'POST' : 'PUT'"
    :form-data="['data-entry-form' => '']"
    :submit-label="__('mailclient_rules.dialog.submit')"
>
    @if ($rule === null)
        <input type="hidden" name="kind" value="{{ $kind->value }}">
    @endif

    <div role="note" class="alert alert-info alert-soft">
        <x-icon name="info" />
        <span>{{ __('mailclient_rules.dialog.hint.' . $kind->value) }}</span>
    </div>

    <x-form-group :legend="__('mailclient_rules.dialog.group.general')" icon="tune" tone="primary">
        <x-input-field name="name" :label="__('mailclient_rules.field.name')" :value="old('name', $rule?->name)" required maxlength="{{ \App\Services\MailClient\Rules\MailRules::MAX_NAME }}" />
        <x-input-field name="priority" type="number" :label="__('mailclient_rules.field.priority')" :value="old('priority', $rule?->priority ?? 100)" min="1" max="999"
                       :hint="__('mailclient_rules.dialog.priority_hint')" />
        @if ($isRule)
            <x-checkbox-field name="is_active" :label="__('mailclient_rules.field.is_active')" :checked="(bool) old('is_active', $rule?->is_active ?? true)" />
            <x-checkbox-field name="is_final" :label="__('mailclient_rules.field.is_final')" :checked="(bool) old('is_final', $rule?->is_final ?? false)"
                              :hint="__('mailclient_rules.dialog.final_hint')" />
        @else
            <input type="hidden" name="is_active" value="1">
        @endif
    </x-form-group>

    @if ($isRule)
        <x-form-group :legend="__('mailclient_rules.dialog.group.conditions')" :description="__('mailclient_rules.dialog.conditions_hint')" icon="filter_alt" tone="primary">
            <x-select-field name="match" :label="__('mailclient_rules.field.match')">
                @foreach (['all', 'any'] as $option)
                    <option value="{{ $option }}" @selected(old('match', $match) === $option)>{{ __('mailclient_rules.dialog.match.' . $option) }}</option>
                @endforeach
            </x-select-field>
            @foreach ($rows as $i => $row)
                <fieldset class="grid gap-2 sm:grid-cols-3" data-mail-rule-condition="{{ $i }}">
                    <legend class="sr-only">{{ __('mailclient_rules.dialog.condition_row', ['number' => $i + 1]) }}</legend>
                    <x-select-field :name="'conditions[' . $i . '][field]'" :id="'mail-rule-field-' . $i" :label="__('mailclient_rules.field.condition_field')">
                        <option value="">—</option>
                        @foreach (MailRuleField::cases() as $field)
                            <option value="{{ $field->value }}" @selected(old('conditions.' . $i . '.field', $row['field']) === $field->value)>{{ $field->label() }}</option>
                        @endforeach
                    </x-select-field>
                    <x-select-field :name="'conditions[' . $i . '][operator]'" :id="'mail-rule-operator-' . $i" :label="__('mailclient_rules.field.condition_operator')">
                        <option value="">—</option>
                        @foreach (MailRuleOperator::cases() as $operator)
                            <option value="{{ $operator->value }}" @selected(old('conditions.' . $i . '.operator', $row['operator']) === $operator->value)>{{ $operator->label() }}</option>
                        @endforeach
                    </x-select-field>
                    <x-input-field :name="'conditions[' . $i . '][value]'" :id="'mail-rule-value-' . $i" :label="__('mailclient_rules.field.condition_value')"
                                   :value="old('conditions.' . $i . '.value', $row['value'])" maxlength="{{ \App\Services\MailClient\Rules\MailRuleConditions::MAX_VALUE }}" />
                </fieldset>
            @endforeach
        </x-form-group>
    @endif

    <x-form-group :legend="__('mailclient_rules.dialog.group.actions')" :description="__('mailclient_rules.dialog.actions_hint')" icon="bolt" tone="primary">
        @error('actions')
            <p class="text-error text-sm" role="alert">{{ $message }}</p>
        @enderror
        @foreach (MailRuleActionType::cases() as $type)
            @continue(! $offered($type))
            <div class="flex flex-col gap-2 rounded-box border border-base-300 p-3" data-mail-rule-action="{{ $type->value }}">
                <x-checkbox-field name="actions[]" :id="'mail-rule-action-' . $type->value" :value="$type->value" :with-hidden="false" :toggle="false"
                                  :checked="in_array($type->value, $selectedTypes, true)" :label="$type->label()" />
                @switch($type)
                    @case(MailRuleActionType::File)
                        <div class="grid gap-2 sm:grid-cols-2">
                            <x-select-field name="file_customer_id" id="mail-rule-file-customer" :label="__('mailclient_rules.field.file_customer_id')">
                                <option value="">—</option>
                                @foreach ($customers as $customer)
                                    <option value="{{ $customer->sqid }}" @selected(old('file_customer_id', $fileKind === 'customer' ? $sqidOf(\App\Models\Customer\Customer::class, $fileId) : '') === $customer->sqid)>{{ $customer->name }}</option>
                                @endforeach
                            </x-select-field>
                            <x-project-select name="file_project_id" id="mail-rule-file-project" :projects="$projects" :label="__('mailclient_rules.field.file_project_id')"
                                              :selected="old('file_project_id', $fileKind === 'project' ? $sqidOf(\App\Models\Project\Project::class, $fileId) : '')" searchable
                                              :hint="__('mailclient_rules.dialog.file_hint')" />
                        </div>
                        @break
                    @case(MailRuleActionType::Task)
                        <div class="grid gap-2 sm:grid-cols-2">
                            <x-project-select name="task_project_id" id="mail-rule-task-project" :projects="$projects" :label="__('mailclient_rules.field.task_project_id')"
                                              :selected="old('task_project_id', $sqidOf(\App\Models\Project\Project::class, $param('task', 'project_id')))" searchable />
                            <x-input-field name="task_due_days" type="number" min="0" max="{{ \App\Services\MailClient\Rules\MailRules::MAX_DUE_DAYS }}" :label="__('mailclient_rules.field.task_due_days')"
                                           :value="old('task_due_days', $param('task', 'due_days', 1))" />
                            <x-input-field name="task_title" :label="__('mailclient_rules.field.task_title')" :value="old('task_title', $param('task', 'title'))"
                                           maxlength="{{ \App\Services\MailClient\Rules\MailRules::MAX_TITLE }}" />
                            <x-checkbox-field name="task_take_subject" :label="__('mailclient_rules.field.task_take_subject')" :checked="(bool) old('task_take_subject', $param('task', 'take_subject', false))"
                                              :hint="__('mailclient_rules.dialog.take_subject_hint')" />
                        </div>
                        @break
                    @case(MailRuleActionType::Forward)
                        <x-input-field name="forward_to" type="email" :label="__('mailclient_rules.field.forward_to')" :value="old('forward_to', $param('forward', 'to'))"
                                       :hint="__('mailclient_rules.dialog.forward_hint')" autocomplete="off" />
                        @break
                    @case(MailRuleActionType::Category)
                        <x-select-field name="category_id" id="mail-rule-category" :label="__('mailclient_rules.field.category_id')">
                            <option value="">—</option>
                            @foreach ($categories as $category)
                                <option value="{{ $category->sqid }}" @selected(old('category_id', $sqidOf(\App\Models\MailClient\MailCategory::class, $param('category', 'category_id'))) === $category->sqid)>{{ $category->name }}</option>
                            @endforeach
                        </x-select-field>
                        @break
                    @case(MailRuleActionType::Assign)
                        <x-select-field name="assign_user_id" id="mail-rule-assign" :label="__('mailclient_rules.field.assign_user_id')">
                            <option value="">—</option>
                            @foreach ($assignees as $assignee)
                                <option value="{{ $assignee->sqid }}" @selected(old('assign_user_id', $sqidOf(\App\Models\Platform\User::class, $param('assign', 'user_id'))) === $assignee->sqid)>{{ $assignee->name }}</option>
                            @endforeach
                        </x-select-field>
                        @break
                    @case(MailRuleActionType::Move)
                        <x-select-field name="move_folder_id" id="mail-rule-move" :label="__('mailclient_rules.field.move_folder_id')">
                            <option value="">—</option>
                            @foreach ($folders as $folder)
                                <option value="{{ $folder->sqid }}" @selected(old('move_folder_id', $sqidOf(\App\Models\MailClient\MailFolder::class, $param('move', 'folder_id'))) === $folder->sqid)>{{ $folder->path }}</option>
                            @endforeach
                        </x-select-field>
                        @break
                    @default
                @endswitch
            </div>
        @endforeach
    </x-form-group>
</x-modal>
