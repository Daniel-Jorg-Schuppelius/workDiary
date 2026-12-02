{{--
  Created on   : Wed Dec 02 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _consume_dialog.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Dialog: Verbrauch einer Materialposition mit den verbauten Seriennummern (MVP-1904). Erwartet: $order, $material, $options (array|null). --}}
<x-modal :title="__('manufacturing.order.action.consume')" :eyebrow="$material->name_snapshot" icon="build" tone="primary"
         :action="route('manufacturing-orders.materials.consume', [$order, $material])" method="POST"
         :form-data="['data-entry-form' => '']" :submit-label="__('manufacturing.order.action.consume')">
    <x-input-field name="quantity" id="consume-quantity" type="number" step="0.0001" min="0.0001" :label="__('manufacturing.order.field.quantity')" :value="old('quantity')" required />
    @if ($options !== null)
        @include('serials._picker', ['options' => $options, 'required' => false])
    @endif
</x-modal>
