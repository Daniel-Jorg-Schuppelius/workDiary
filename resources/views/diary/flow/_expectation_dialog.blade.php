{{--
  Created on   : Sat Dec 19 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _expectation_dialog.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Zeile des Datenblatts anlegen oder ändern. Erwartet: $dialogId, $row (oder null), $customer, $entryTypes, $productGroups. --}}
<x-modal id="{{ $dialogId }}" :embedded="false" tone="primary" icon="checklist"
    :eyebrow="__('order_flow.checklist.title')" :title="$row === null ? __('order_flow.checklist.add') : __('order_flow.checklist.edit')"
    :action="$row === null ? route('diary.document-checklists.store') : route('diary.document-checklists.update', $row)"
    :method="$row === null ? 'POST' : 'PUT'" :submit-label="__('Speichern')">
    @if ($row === null && $customer !== null)
        <input type="hidden" name="customer" value="{{ $customer->sqid }}">
    @endif
    <x-form-group :legend="__('order_flow.checklist.legend')" icon="checklist" tone="primary" cols="2">
        <x-select-field name="entry_type" :id="$dialogId . '-entry-type'" :label="__('order_flow.checklist.column.service')" required>
            @foreach ($entryTypes as $type)
                <option value="{{ $type->sqid }}" @selected($row?->entry_type_id === $type->id)>{{ $type->label }}</option>
            @endforeach
        </x-select-field>
        <x-select-field name="product_group_code" :id="$dialogId . '-group'" :label="__('order_flow.checklist.product_group')">
            <option value="">{{ __('order_flow.checklist.any_group') }}</option>
            @foreach ($productGroups as $group)
                <option value="{{ $group->code }}" @selected($row?->product_group_code === $group->code)>{{ $group->label }}</option>
            @endforeach
        </x-select-field>
        <x-input-field name="title" :id="$dialogId . '-title'" :label="__('order_flow.checklist.column.title')" required maxlength="160" :value="$row?->title" span="2" />
        <x-textarea-field name="note" :id="$dialogId . '-note'" :label="__('order_flow.position.note')" rows="2" :value="$row?->note" span="2" />
        <x-select-field name="period_kind" :id="$dialogId . '-period'" :label="__('order_flow.checklist.column.period')" :hint="__('order_flow.checklist.period_hint')">
            <option value="">{{ __('order_flow.checklist.every_order') }}</option>
            @foreach (\App\Enums\Period\PeriodKind::cases() as $kind)
                <option value="{{ $kind->value }}" @selected($row?->period_kind === $kind)>{{ $kind->label() }}</option>
            @endforeach
        </x-select-field>
        <div class="flex flex-col gap-2">
            <x-checkbox-field name="is_important" :id="$dialogId . '-important'" :label="__('order_flow.position.important')" :checked="(bool) $row?->is_important" />
            <x-checkbox-field name="is_active" :id="$dialogId . '-active'" :label="__('order_flow.checklist.active')" :checked="$row === null || $row->is_active" />
        </div>
    </x-form-group>
</x-modal>
