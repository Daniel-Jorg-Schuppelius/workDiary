{{--
  Created on   : Sun Nov 29 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _service_dialog.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Eine Leistung des Leistungsumfangs ändern oder löschen (Feature 197). Variablen: $customer, $service, $usage (orders, annotations, deadlines), $entryTypes, $productGroups. --}}
@php
    $inUse = array_sum($usage) > 0;
    $selectedType = old('entry_type_id', $service->entryType?->sqid);
    $selectedGroup = old('product_group_code', $service->product_group_code);
@endphp

<x-modal
    :title="__('customer_deadline.service.edit_title')"
    :eyebrow="$customer->name"
    icon="edit"
    tone="primary"
    size="wide"
    :action="route('customers.services.update', [$customer, $service])"
    method="PUT"
    :form-data="['data-entry-form' => '']">

    <x-form-group :legend="__('customer_deadline.service.edit_title')" icon="playlist_add_check" tone="primary" cols="2">
        {{-- Gesperrt wird nicht gesendet: die Eintragsart bleibt, wie sie ist. --}}
        <x-select-field name="entry_type_id" id="cse-entry-type" :label="__('customer_deadline.service.entry_type')" :required="! $inUse" :disabled="$inUse"
                        :hint="$inUse ? __('customer_deadline.service.entry_type_locked') : null">
            @foreach ($entryTypes as $type)
                <option value="{{ $type->sqid }}" @selected($selectedType === $type->sqid)>{{ $type->label }}</option>
            @endforeach
        </x-select-field>
        <x-select-field name="product_group_code" id="cse-product-group" :label="__('customer_deadline.service.product_group')" :hint="__('customer_deadline.service.product_group_hint')">
            <option value="">{{ __('customer_deadline.service.any_product_group') }}</option>
            @foreach ($productGroups as $group)
                <option value="{{ $group->code }}" @selected($selectedGroup === $group->code)>{{ $group->displayLabel() }}</option>
            @endforeach
            @if ($service->product_group_code !== null && $productGroups->firstWhere('code', $service->product_group_code) === null)
                <option value="{{ $service->product_group_code }}" @selected($selectedGroup === $service->product_group_code)>{{ $service->product_group_code }}</option>
            @endif
        </x-select-field>
        <x-select-field name="period_kind" id="cse-period-kind" :label="__('customer_deadline.service.period_kind')" required>
            @foreach (\App\Enums\Period\PeriodKind::cases() as $kind)
                <option value="{{ $kind->value }}" @selected(old('period_kind', $service->period_kind->value) === $kind->value)>{{ $kind->label() }}</option>
            @endforeach
        </x-select-field>
        <x-checkbox-field name="is_mandatory" id="cse-mandatory" :label="__('customer_deadline.service.mandatory')" :checked="(bool) old('is_mandatory', $service->is_mandatory)" :hint="__('customer_deadline.service.mandatory_hint')" />
        <div class="fieldset sm:col-span-2">
            <span class="fieldset-label">{{ __('customer_deadline.service.validity') }} *</span>
            <x-date-range
                type="date"
                :from="old('valid_from', $service->valid_from->format('Y-m-d'))"
                :to="old('valid_until', $service->valid_until?->format('Y-m-d'))"
                fromName="valid_from"
                toName="valid_until"
                :fromLabel="__('customer_deadline.profile.valid_from')"
                :toLabel="__('customer_deadline.service.valid_until')"
                :label="false"
                :fromRequired="true"
                :toRequired="false"
                class="w-full"
            />
            <p class="text-xs text-muted mt-1">{{ __('customer_deadline.service.reopen_hint') }}</p>
        </div>
        <x-textarea-field name="note" id="cse-note" :label="__('customer_deadline.column.note')" rows="2" :value="old('note', $service->note)" span="sm:col-span-2" />
    </x-form-group>

    @if ($inUse)
        <p class="text-sm text-muted" data-customer-service-usage>
            {{ __('customer_deadline.service.in_use', ['orders' => $usage['orders'], 'annotations' => $usage['annotations'], 'deadlines' => $usage['deadlines']]) }}
        </p>
    @endif

    <x-validation-errors />

    <x-slot:footerExtra>
        <x-icon-btn icon="arrow_back" tone="ghost" size="sm" data-entry-modal-trigger
                    :href="route('customers.services.index', $customer) . '?dialog=1'" show-label>{{ __('customer_deadline.service.title') }}</x-icon-btn>
        @unless ($inUse)
            <x-action-form :action="route('customers.services.destroy', [$customer, $service])" method="DELETE"
                           :confirm="__('customer_deadline.service.delete_confirm')" confirm-tone="error"
                           :confirm-label="__('customer_deadline.service.delete')">
                <x-icon-btn icon="delete" tone="error" size="sm" type="submit" show-label>{{ __('customer_deadline.service.delete') }}</x-icon-btn>
            </x-action-form>
        @endunless
    </x-slot:footerExtra>
</x-modal>
