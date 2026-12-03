{{--
  Created on   : Wed Dec 02 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _picker.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Seriennummern am Abgang (MVP-1901/1904). Erwartet: $options aus SelectsSerials::serialOptions(), $required. --}}
@php
    /** @var array{variant: \App\Models\Article\ArticleVariant, warehouse: \App\Models\Inventory\Warehouse, serials: \Illuminate\Database\Eloquent\Collection<int, \App\Models\Inventory\StockSerial>, total: int, stock: string, surplus: bool} $options */
    $chosen = (array) old('serials', []);
@endphp
<fieldset class="fieldset">
    <legend class="fieldset-legend">{{ __('inventory.serial.issue.legend') }}</legend>
    <p class="text-sm text-muted">{{ $required ? __('inventory.serial.issue.hint_required') : __('inventory.serial.issue.hint_optional') }}</p>
    <div data-entry-refresh="serial-picker">
        @if ($options['surplus'])
            <div class="alert alert-warning text-sm" role="status"><x-icon name="warning" /><span>{{ trans_choice('inventory.serial.issue.surplus', $options['total'], ['serials' => $options['total'], 'stock' => \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat($options['stock'], 4, trimTrailingZeros: true)]) }}</span></div>
        @endif
        @if ($options['serials']->isEmpty())
            <x-empty-state compact icon="qr_code_2" :title="__('inventory.serial.issue.none')" />
        @else
            <div class="max-h-64 space-y-1 overflow-y-auto">
                @foreach ($options['serials'] as $serial)
                    <label class="flex items-center gap-2 text-sm">
                        <input type="checkbox" name="serials[]" value="{{ $serial->sqid }}" class="checkbox checkbox-sm" @checked(in_array($serial->sqid, $chosen, true))>
                        <code>{{ $serial->serial_no }}</code>
                    </label>
                @endforeach
            </div>
            @if ($options['total'] > $options['serials']->count())
                <p class="text-sm text-muted">{{ __('inventory.serial.issue.more', ['shown' => $options['serials']->count(), 'total' => $options['total']]) }}</p>
            @endif
        @endif
    </div>
    <x-textarea-field name="serial_numbers" id="serial-picker-numbers" :label="__('inventory.serial.issue.numbers')" :hint="__('inventory.serial.issue.numbers_hint')" rows="2" maxlength="20000">{{ old('serial_numbers') }}</x-textarea-field>
    <a href="{{ route('serials.capture.form', ['variant' => $options['variant']->sqid, 'warehouse' => $options['warehouse']->sqid]) }}" data-entry-modal-trigger data-entry-modal-stack
       class="link link-primary inline-flex items-center gap-1 text-sm"><x-icon name="qr_code_2" class="text-[1rem]" /> {{ __('inventory.serial.action.capture') }}</a>
</fieldset>
