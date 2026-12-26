{{--
  Created on   : Sat Dec 19 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _list_dialog.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Verteiler anlegen/bearbeiten (Feature 119, MVP-2068). Erwartet: $list, $customers, $areas. Nur Kunden. --}}
@php
    $isEdit = $list->exists;
    $filters = (array) ($list->filters ?? []);
    $sqidsOf = static fn (array $ids): array => array_map(static fn (int $id): string => \App\Support\Sqid::encode(\App\Models\Customer\Customer::class, $id), array_map('intval', $ids));
    $included = (array) old('included', $sqidsOf((array) ($list->included_customer_ids ?? [])));
    $excluded = (array) old('excluded', $sqidsOf((array) ($list->excluded_customer_ids ?? [])));
@endphp
<x-modal
    :title="$isEdit ? __('circular.list.edit') : __('circular.list.new')"
    :eyebrow="__('circular.list.heading')"
    icon="groups"
    tone="primary"
    :action="$isEdit ? route('circulars.lists.update', $list) : route('circulars.lists.store')"
    :method="$isEdit ? 'PATCH' : 'POST'"
    :form-data="['data-entry-form' => '']"
    :submit-label="__('Speichern')">

    <div class="space-y-4">
        <x-input-field name="name" :label="__('circular.list.name')" required maxlength="120" :value="old('name', $list->name)" />

        <div class="grid gap-3 sm:grid-cols-3">
            <x-input-field name="search" type="text" maxlength="191" :label="__('circular.filter.search')" :value="old('search', $filters['search'] ?? '')" />
            <x-input-field name="city" type="text" maxlength="191" :label="__('circular.filter.city')" :value="old('city', $filters['city'] ?? '')" />
            <x-input-field name="zip_prefix" type="text" maxlength="10" :label="__('circular.filter.zip_prefix')"
                           :value="old('zip_prefix', $filters['zip_prefix'] ?? '')" :hint="__('circular.filter.zip_hint')" />
        </div>
        <x-checkbox-field name="with_active_projects" :label="__('circular.filter.with_active_projects')"
                          :checked="(bool) old('with_active_projects', $filters['with_active_projects'] ?? false)" />

        <x-select-field name="included[]" error="included" :label="__('circular.list.included')" :hint="__('circular.list.included_hint')" multiple size="6">
            @foreach ($customers as $customer)
                <option value="{{ $customer->sqid }}" @selected(in_array($customer->sqid, $included, true))>{{ $customer->name }}@if ($customer->number) ({{ $customer->number }})@endif</option>
            @endforeach
        </x-select-field>
        <x-select-field name="excluded[]" error="excluded" :label="__('circular.list.excluded')" :hint="__('circular.list.excluded_hint')" multiple size="6">
            @foreach ($customers as $customer)
                <option value="{{ $customer->sqid }}" @selected(in_array($customer->sqid, $excluded, true))>{{ $customer->name }}@if ($customer->number) ({{ $customer->number }})@endif</option>
            @endforeach
        </x-select-field>

        @if ($areas->isNotEmpty())
            <x-select-field name="area" :label="__('circular.area.field')" :hint="__('circular.area.hint')">
                <option value="">{{ __('circular.area.main') }}</option>
                @foreach ($areas as $area)
                    <option value="{{ $area->key }}" @selected(old('area', $list->contact_area_key) === $area->key)>{{ $area->label }}</option>
                @endforeach
            </x-select-field>
        @endif
    </div>
</x-modal>
