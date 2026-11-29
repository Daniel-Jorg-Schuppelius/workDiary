{{--
  Created on   : Sun Nov 29 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _dialog.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Leistungsvorlage anlegen oder ändern (Feature 199). Variablen: $template (null = neu), $usage (Einträge im Leistungsumfang), $entryTypes, $productGroups. --}}
@php
    $locked = $template !== null && $usage > 0;
    $selectedType = old('entry_type_id', $template?->entryType?->sqid);
    $selectedGroup = old('product_group_code', $template?->product_group_code);
    $title = $template !== null ? __('service_plan.templates.edit_title') : __('service_plan.templates.create_title');
@endphp

<x-modal
    :title="$title"
    :eyebrow="$template?->displayLabel()"
    :icon="$template !== null ? 'edit' : 'add'"
    tone="primary"
    size="wide"
    :action="$template !== null ? route('service-plan.templates.update', $template) : route('service-plan.templates.store')"
    :method="$template !== null ? 'PUT' : 'POST'"
    :form-data="['data-entry-form' => '']">

    <x-form-group :legend="$title" icon="calendar_view_month" tone="primary" cols="2">
        <x-input-field name="label" id="spt-label" :label="__('service_plan.templates.field.label')" :value="old('label', $template?->label)" maxlength="150" required span="2"
                       :hint="__('service_plan.templates.field.label_hint')" />
        <div class="md:col-span-2">
            <x-translation-fields name="label_i18n" :values="$template?->label_i18n" />
        </div>
        {{-- Gesperrt wird nicht gesendet: die Leistung bleibt, wie sie ist. --}}
        <x-select-field name="entry_type_id" id="spt-entry-type" :label="__('service_plan.templates.field.entry_type')" :required="! $locked" :disabled="$locked"
                        :hint="$locked ? __('service_plan.templates.service_locked_hint', ['count' => $usage]) : null">
            @if ($template === null)
                <option value="">{{ __('service_plan.templates.field.choose') }}</option>
            @endif
            @foreach ($entryTypes as $type)
                <option value="{{ $type->sqid }}" @selected($selectedType === $type->sqid)>{{ $type->label }}</option>
            @endforeach
        </x-select-field>
        <x-select-field name="product_group_code" id="spt-product-group" :label="__('service_plan.templates.field.product_group')" :disabled="$locked">
            <option value="">{{ __('service_plan.templates.field.any_product_group') }}</option>
            @foreach ($productGroups as $group)
                <option value="{{ $group->code }}" @selected($selectedGroup === $group->code)>{{ $group->displayLabel() }}</option>
            @endforeach
            @if ($template?->product_group_code !== null && $productGroups->firstWhere('code', $template->product_group_code) === null)
                <option value="{{ $template->product_group_code }}" @selected($selectedGroup === $template->product_group_code)>{{ $template->product_group_code }}</option>
            @endif
        </x-select-field>
        <x-select-field name="period_kind" id="spt-period-kind" :label="__('service_plan.templates.field.period_kind')" required>
            @foreach (\App\Enums\Period\PeriodKind::cases() as $kind)
                <option value="{{ $kind->value }}" @selected(old('period_kind', $template?->period_kind->value ?? \App\Enums\Period\PeriodKind::Year->value) === $kind->value)>{{ $kind->label() }}</option>
            @endforeach
        </x-select-field>
        <x-input-field name="sort" id="spt-sort" type="number" min="0" max="100000" :label="__('service_plan.templates.field.sort')" :value="old('sort', $template?->sort)"
                       :hint="__('service_plan.templates.field.sort_hint')" />
        <x-checkbox-field name="is_mandatory" id="spt-mandatory" :label="__('service_plan.templates.field.mandatory')" :checked="(bool) old('is_mandatory', $template?->is_mandatory ?? true)"
                          :hint="__('service_plan.templates.field.mandatory_hint')" />
        <x-checkbox-field name="is_active" id="spt-active" :label="__('service_plan.templates.field.active')" :checked="(bool) old('is_active', $template?->is_active ?? true)"
                          :hint="__('service_plan.templates.field.active_hint')" />
    </x-form-group>

    <x-validation-errors />

    @if ($template !== null && ! $locked)
        <x-slot:footerExtra>
            <x-action-form :action="route('service-plan.templates.destroy', $template)" method="DELETE"
                           :confirm="__('service_plan.templates.delete_confirm', ['name' => $template->displayLabel()])" confirm-tone="error"
                           :confirm-label="__('service_plan.templates.delete')">
                <x-icon-btn icon="delete" tone="error" size="sm" type="submit" show-label>{{ __('service_plan.templates.delete') }}</x-icon-btn>
            </x-action-form>
        </x-slot:footerExtra>
    @endif
</x-modal>
