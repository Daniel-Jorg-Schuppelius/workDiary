{{--
  Created on   : Mon Nov 30 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _time_export_dialog.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html

  Vorschau des Lexoffice-Zeitbelegs (MVP-1864): Positionen, Summen, Warnungen und
  offene Belege vor dem Senden. Erwartet: $customer, $from, $to (CarbonImmutable),
  $preview aus LexofficePlugin::previewCustomerTime().
--}}
@php
    $hasLines = $preview['lines'] !== [];
    $sendable = $preview['blocked'] === null && ($hasLines || $preview['open']->isNotEmpty());
    $amount = static fn (float $value): string => \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat($value, 2, withThousandsSeparator: true);
    $repeats = $preview['flat_repeats'];
@endphp
<x-modal
    :title="__('lexoffice::finance.time_voucher.preview.title')"
    :eyebrow="$customer->name"
    icon="receipt_long"
    :tone="$preview['blocked'] !== null || $repeats !== [] ? 'warning' : 'primary'"
    :action="$sendable ? route('customers.lexoffice.time-export', $customer) : null"
    :form-data="['data-entry-form' => '']"
    :submit-label="$hasLines ? __('lexoffice::finance.time_voucher.preview.submit') : __('lexoffice::finance.time_voucher.preview.submit_open')"
>
    @if ($sendable)
        <input type="hidden" name="from" value="{{ $from->toDateString() }}">
        <input type="hidden" name="to" value="{{ $to->toDateString() }}">
        <input type="hidden" name="confirmed" value="1">
    @endif

    <div class="space-y-3">
        <p class="text-sm">
            {{ __('lexoffice::finance.time_voucher.preview.period', ['from' => $from->format(\App\Support\Formats::date()), 'to' => $to->format(\App\Support\Formats::date())]) }}
        </p>

        @foreach ($preview['open'] as $openVoucher)
            <div role="alert" class="rounded-box border border-warning/40 bg-warning/5 px-3 py-2 text-sm" data-open-time-voucher>
                {{ __('lexoffice::finance.time_voucher.incomplete', ['number' => $openVoucher->voucher_number]) }}
                {{ __('lexoffice::finance.time_voucher.preview.open_note') }}
            </div>
        @endforeach

        @if ($preview['blocked'] !== null)
            <div role="alert" class="rounded-box border border-warning/40 bg-warning/5 px-3 py-2 text-sm" data-time-voucher-blocked>{{ $preview['blocked'] }}</div>
        @elseif (! $hasLines)
            <x-empty-state icon="receipt_long" :message="__('Keine abrechenbaren, noch nicht übertragenen Zeiten im Zeitraum.')" compact />
        @else
            @if ($repeats !== [])
                <div role="alert" class="rounded-box border border-warning/40 bg-warning/5 px-3 py-2 text-sm" data-flat-repeat-warning>
                    {{ trans_choice('lexoffice::finance.time_voucher.preview.flat_repeat', count($repeats), ['count' => count($repeats), 'orders' => implode(', ', $repeats)]) }}
                </div>
            @endif

            <x-table size="sm" :pin-rows="false">
                <x-slot:head>
                    <tr>
                        <th>{{ __('lexoffice::finance.time_voucher.preview.column.position') }}</th>
                        <th class="text-right">{{ __('lexoffice::finance.time_voucher.preview.column.quantity') }}</th>
                        <th class="text-right">{{ __('lexoffice::finance.time_voucher.preview.column.unit_price') }}</th>
                        <th class="text-right">{{ __('lexoffice::finance.time_voucher.preview.column.vat') }}</th>
                        <th class="text-right">{{ __('lexoffice::finance.time_voucher.preview.column.net') }}</th>
                    </tr>
                </x-slot:head>
                <x-slot:foot>
                    <tr>
                        <td colspan="4" class="text-right">
                            {{ trans_choice('lexoffice::finance.time_voucher.preview.entry_count', $preview['totals']['entries'], ['count' => $preview['totals']['entries']]) }}
                            · <x-duration :minutes="$preview['totals']['minutes']" />
                            · {{ __('lexoffice::finance.time_voucher.preview.total.net') }}
                        </td>
                        <td class="text-right tabular-nums" data-time-voucher-net>{{ $amount($preview['totals']['net']) }} €</td>
                    </tr>
                    <tr>
                        <td colspan="4" class="text-right">{{ __('lexoffice::finance.time_voucher.preview.total.tax') }}</td>
                        <td class="text-right tabular-nums">{{ $amount($preview['totals']['tax']) }} €</td>
                    </tr>
                    <tr class="font-semibold">
                        <td colspan="4" class="text-right">{{ __('lexoffice::finance.time_voucher.preview.total.gross') }}</td>
                        <td class="text-right tabular-nums" data-time-voucher-gross>{{ $amount($preview['totals']['gross']) }} €</td>
                    </tr>
                </x-slot:foot>
                @foreach ($preview['lines'] as $line)
                    @php
                        $label = $line['top_up'] ?? implode(' · ', array_filter([$line['project'], $line['order'], $line['kind']], static fn (?string $part): bool => $part !== null && $part !== ''));
                    @endphp
                    <tr>
                        <td class="max-w-sm truncate" title="{{ $label }}">
                            {{ $label }}
                            @if ($line['top_up'] !== null && $line['project'] !== null)
                                <span class="text-xs text-muted">· {{ $line['project'] }}</span>
                            @endif
                        </td>
                        <td class="whitespace-nowrap text-right tabular-nums">
                            {{ \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat($line['quantity'], $line['flat'] ? 0 : 2) }}
                            {{ $line['flat'] ? __('invoicing.unit_flat') : __('invoicing.unit_hour') }}
                        </td>
                        <td class="text-right tabular-nums">{{ $amount($line['unit_price']) }}</td>
                        <td class="whitespace-nowrap text-right tabular-nums">{{ \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat($line['vat_rate'], 2, trimTrailingZeros: true) }} %</td>
                        <td class="text-right tabular-nums">{{ $amount($line['net']->toFloat()) }}</td>
                    </tr>
                @endforeach
            </x-table>
            <p class="text-xs text-muted">{{ __('lexoffice::finance.time_voucher.preview.hint') }}</p>
        @endif
    </div>
</x-modal>
