{{--
  Created on   : Wed Aug 06 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _stock_form_dialog.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}

{{-- Lagerentnahme zugunsten eines Kunden (bucht Materialkosten, bewertet nach dem
     Verfahren der Variante). Erwartet: $customer, $options (array|null, Auswahl der Seriennummern), $serialStock,
     $warehouses, $variants, $projects. --}}

<x-modal
    :title="__('customer-material.stock_title')"
    :eyebrow="$customer->name"
    icon="inventory_2"
    tone="primary"
    :action="route('customers.material-costs.stock.store', $customer)"
    method="POST"
    :form-data="['data-entry-form' => '']"
    :submit-label="__('customer-material.stock_issue')">

    <x-form-group :legend="__('customer-material.stock_source')" icon="inventory_2" tone="primary" cols="2"
                  :description="__('customer-material.stock_hint')">
        @if ($options !== null)
            <input type="hidden" name="variant_id" value="{{ $options['variant']->sqid }}">
            <input type="hidden" name="warehouse_id" value="{{ $options['warehouse']->sqid }}">
            <p class="text-sm md:col-span-2">{{ $options['variant']->article?->name ?? $options['variant']->sku }} · {{ $options['warehouse']->name }}</p>
        @else
        <x-select-field name="variant_id" :label="__('customer-material.article')" required>
            <option value="">{{ __('customer-material.choose') }}</option>
            @foreach ($variants as $variant)
                <option value="{{ $variant->sqid }}" @selected(old('variant_id') === $variant->sqid)>
                    {{ $variant->article?->name ?? $variant->sku }}
                    @if ($variant->option_signature) · {{ $variant->option_signature }} @endif
                </option>
            @endforeach
        </x-select-field>
        <x-select-field name="warehouse_id" :label="__('customer-material.warehouse')" required>
            @foreach ($warehouses as $warehouse)
                <option value="{{ $warehouse->sqid }}" @selected(old('warehouse_id', $warehouses->firstWhere('is_default', true)?->sqid) === $warehouse->sqid)>{{ $warehouse->name }}</option>
            @endforeach
        </x-select-field>
        @endif
        <x-input-field name="qty" type="number" :step="$options !== null ? '1' : '0.0001'" :min="$options !== null ? '1' : '0.0001'" required
                       :label="__('customer-material.qty')"
                       :hint="__('customer-material.qty_hint')"
                       :value="old('qty')" />
        <x-input-field name="allocated_on" type="date"
                       :label="__('customer-material.date')"
                       :value="old('allocated_on', \App\Support\Tz::today()->toDateString())" />
        <x-project-select :label="__('customer-material.project')" :hint="__('customer-material.project_hint')"
            :placeholder="__('customer-material.no_project')" :group="false"
            :projects="$projects" :selected="(string) old('project_id')" />
    </x-form-group>

    @if ($options !== null)
        @include('serials._picker', ['options' => $options, 'required' => true])
    @elseif ($serialStock !== [])
        <x-form-group :legend="__('customer-material.serial_stock')" icon="qr_code_2" tone="primary" :description="__('customer-material.serial_stock_hint')">
            <ul class="space-y-1 text-sm">
                @foreach ($serialStock as $row)
                    <li>
                        <a class="link link-primary" data-entry-modal-trigger href="{{ route('customers.material-costs.stock.create', ['customer' => $customer, 'variant' => $row['variant']->sqid, 'warehouse' => $row['warehouse']->sqid]) }}">{{ $row['variant']->article?->name ?? $row['variant']->sku }}@if ($row['variant']->sku) ({{ $row['variant']->sku }})@endif</a>
                        · {{ $row['warehouse']->name }}: {{ \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat($row['qty'], 4, trimTrailingZeros: true) }}
                    </li>
                @endforeach
            </ul>
        </x-form-group>
    @endif
</x-modal>
