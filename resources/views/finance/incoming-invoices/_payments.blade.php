{{--
  Created on   : Mon Dec 14 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _payments.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html

  Zahlungen aus dem Bankabgleich an der Eingangsrechnung (Feature 187,
  MVP-2016). Erwartet: $payments, $openAmount
--}}
@php
    $num = static fn ($v, int $scale = 2): string => \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat((float) $v, $scale, withThousandsSeparator: true);
@endphp
<x-card :title="__('bank.incoming.payments')" icon="account_balance" :count="$payments->count()" padding="p-0">
    <ul class="divide-y divide-base-300">
        @foreach ($payments as $payment)
            @php
                $transaction = $payment->transaction;
                $statement = $transaction?->statement;
            @endphp
            <li class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 px-4 py-3 text-sm">
                <div class="min-w-0">
                    <div class="font-medium">{{ $payment->kind->label() }}</div>
                    <div class="text-xs text-muted tabular-nums">
                        {{ $transaction?->booking_date?->fdate() ?? '—' }}
                        @if ($payment->isForeignCurrency())
                            · {{ __('bank.assign.settles', ['amount' => $num($payment->document_amount) . ' ' . $payment->document_currency?->value, 'rate' => $num($payment->exchange_rate, 4)]) }}
                        @endif
                    </div>
                    @if ($payment->note)
                        <div class="truncate text-xs text-muted">{{ $payment->note }}</div>
                    @endif
                </div>
                <div class="flex items-center gap-3">
                    <span class="whitespace-nowrap font-medium tabular-nums">{{ $num($payment->amount) }} {{ $transaction?->currency?->value }}</span>
                    @if ($statement !== null)
                        @can('view', $statement)
                            <x-icon-btn icon="open_in_new" size="xs" tone="ghost" :href="route('finance.reconciliation.show', $statement)" :label="__('bank.incoming.show_statement')" />
                        @endcan
                    @endif
                </div>
            </li>
        @endforeach
        <li class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 px-4 py-3 text-sm">
            <span class="text-muted">{{ __('bank.incoming.open_amount') }}</span>
            @if ($openAmount->isPositive())
                <span class="whitespace-nowrap font-medium tabular-nums">{{ $openAmount->format() }}</span>
            @else
                <x-status-badge tone="success">{{ __('bank.incoming.paid') }}</x-status-badge>
            @endif
        </li>
    </ul>
</x-card>
