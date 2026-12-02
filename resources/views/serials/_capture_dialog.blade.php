{{--
  Created on   : Wed Dec 02 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _capture_dialog.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Dialog: Seriennummern nacherfassen (MVP-1901). Erwartet: $variants, $warehouses, $variantId, $warehouseId. --}}
<x-modal :title="__('inventory.serial.action.capture')" icon="qr_code_2" tone="primary" :action="route('serials.capture')" method="POST"
         :form-data="['data-entry-form' => '']" :submit-label="__('Speichern')">
    <p class="text-sm text-muted">{{ __('inventory.serial.capture.hint') }}</p>
    <x-select-field name="variant" id="serial-capture-variant" :label="__('inventory.serial.field.variant')" required>
        @foreach ($variants as $variant)
            <option value="{{ $variant->sqid }}" @selected(old('variant') === $variant->sqid || (old('variant') === null && $variantId === $variant->id))>{{ trim(($variant->sku ? $variant->sku . ' · ' : '') . ($variant->article?->name ?? '') . ($variant->name ? ' — ' . $variant->name : '')) }}</option>
        @endforeach
    </x-select-field>
    <x-select-field name="warehouse" id="serial-capture-warehouse" :label="__('inventory.serial.field.warehouse')" required>
        @foreach ($warehouses as $warehouse)
            <option value="{{ $warehouse->sqid }}" @selected(old('warehouse') === $warehouse->sqid || (old('warehouse') === null && $warehouseId === $warehouse->id))>{{ $warehouse->name }}</option>
        @endforeach
    </x-select-field>
    <x-textarea-field name="serial_numbers" id="serial-capture-numbers" :label="__('inventory.serial.capture.numbers')" :hint="__('inventory.serial.capture.numbers_hint')" rows="6" maxlength="20000" required>{{ old('serial_numbers') }}</x-textarea-field>
</x-modal>
