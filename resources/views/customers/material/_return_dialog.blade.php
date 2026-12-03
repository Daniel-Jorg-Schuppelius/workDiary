{{--
  Created on   : Wed Dec 02 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _return_dialog.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Seriennummern einer Lagerentnahme zurückbuchen (MVP-1937). Erwartet: $customer, $allocation, $serials. --}}
<x-modal :title="__('customer-material.return_title')" :eyebrow="$customer->name" icon="undo" tone="primary"
         :action="$serials->isNotEmpty() ? route('customers.material-costs.return', [$customer, $allocation]) : null" method="POST"
         :form-data="['data-entry-form' => '']" :submit-label="__('customer-material.return_title')">
    <p class="text-sm">{{ $allocation->description }}</p>
    @if ($serials->isEmpty())
        <x-empty-state compact icon="qr_code_2" :title="__('customer-material.return_none')" />
    @else
        <fieldset class="fieldset">
            <legend class="fieldset-legend">{{ __('customer-material.return_legend') }}</legend>
            <p class="text-sm text-muted">{{ __('customer-material.return_hint') }}</p>
            <div class="max-h-64 space-y-1 overflow-y-auto">
                @foreach ($serials as $serial)
                    <label class="flex items-center gap-2 text-sm">
                        <input type="checkbox" name="serials[]" value="{{ $serial->sqid }}" class="checkbox checkbox-sm" @checked(in_array($serial->sqid, (array) old('serials', $serials->count() === 1 ? [$serial->sqid] : []), true))>
                        <code>{{ $serial->serial_no }}</code>
                    </label>
                @endforeach
            </div>
        </fieldset>
    @endif
</x-modal>
