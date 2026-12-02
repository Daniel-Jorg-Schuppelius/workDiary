{{--
  Created on   : Wed Dec 02 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _deliver_dialog.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Dialog: Fertigerzeugnis ausliefern mit Seriennummern (MVP-1901). Erwartet: $order, $options (array|null). --}}
@php $required = $options !== null && $options['required']; @endphp
<x-modal :title="__('manufacturing.order.action.deliver')" :eyebrow="$order->number" icon="local_shipping" tone="primary"
         :action="$options !== null ? route('manufacturing-orders.deliver', $order) : null" method="POST"
         :form-data="['data-entry-form' => '']" :submit-label="__('manufacturing.order.action.deliver')">
    @if ($options === null)
        <div class="alert alert-warning text-sm" role="alert"><x-icon name="warning" /><span>{{ __('manufacturing.order.flash.deliver_needs_variant_warehouse') }}</span></div>
    @else
        <x-input-field name="quantity" id="deliver-quantity" type="number" :step="$required ? '1' : '0.0001'" :min="$required ? '1' : '0.0001'" :label="__('manufacturing.order.field.quantity')" :value="old('quantity')" required />
        @if ($required || $options['total'] > 0)
            @include('serials._picker', ['options' => $options, 'required' => $required])
        @endif
    @endif
</x-modal>
