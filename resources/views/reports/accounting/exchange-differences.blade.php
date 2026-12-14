{{--
  Created on   : Mon Dec 14 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : exchange-differences.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html

  Realisierte Kursdifferenzen (Feature 187, MVP-2020): je Währung und je Zahlung.
  Differenzen stehen in Buchwährung; Belegbeträge werden nie über Währungen
  hinweg addiert.
--}}

@extends('layouts.app')

@section('title', __('accounting.reports.card.exchange_differences.title'))
@section('nav-title', __('accounting.reports.card.exchange_differences.title'))

@include('partials.page-fill')

@section('content')
    @php
        $num = static fn ($value, int $scale = 2): string => \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat((float) $value, $scale, withThousandsSeparator: true);
        $tone = static fn (\CommonToolkit\ValueObjects\Money $money): string => $money->isNegative() ? 'text-error' : ($money->isPositive() ? 'text-success' : '');
    @endphp
    <x-index-page overflow="clip" :subtitle="__('accounting.reports.period', ['from' => $from->fdate(), 'to' => $to->fdate()])">
        <x-slot:actions>
            <x-report-export :url="fn (string $format) => route('reports.accounting.exchange-differences', array_filter(['export' => $format, 'currency' => $currency?->value]))" tone="ghost" />
        </x-slot:actions>

        <p class="text-sm text-muted">{{ __('accounting.reports.exchange.hint') }}</p>

        <div class="grid gap-3 sm:grid-cols-4">
            <x-kpi-tile :label="__('accounting.reports.exchange.gain')" :value="$totals['gain']->getAmount()" format="money" href="#exchange-rows" />
            <x-kpi-tile :label="__('accounting.reports.exchange.loss')" :value="$totals['loss']->getAmount()" format="money" href="#exchange-rows" />
            <x-kpi-tile :label="__('accounting.reports.exchange.net')" :value="$totals['net']->getAmount()" format="money" :tone="$totals['net']->isNegative() ? 'error' : 'neutral'" href="#exchange-rows" />
            <x-kpi-tile :label="__('accounting.reports.exchange.count')" :value="$totals['count']" href="#exchange-rows" />
        </div>

        @if (count($currencies) > 0)
            <x-card :title="__('accounting.reports.exchange.by_currency')" icon="currency_exchange" padding="p-0">
                <ul class="divide-y divide-base-300">
                    @foreach ($currencies as $code => $sum)
                        <li class="flex flex-wrap items-center justify-between gap-x-6 gap-y-1 px-4 py-2 text-sm {{ $currency?->value === $code ? 'bg-base-200' : '' }}">
                            <a class="link link-hover font-medium" href="{{ \App\Services\UI\DateRangeContext::keep(route('reports.accounting.exchange-differences', $currency?->value === $code ? [] : ['currency' => $code])) }}" @if ($currency?->value === $code) aria-current="true" @endif>{{ $code }}</a>
                            <span class="flex flex-wrap gap-x-6 gap-y-1 tabular-nums">
                                <span>{{ trans_choice('accounting.reports.exchange.payments', $sum['count'], ['count' => $sum['count']]) }}</span>
                                <span>{{ __('accounting.reports.exchange.gain') }}: {{ $sum['gain']->format() }}</span>
                                <span>{{ __('accounting.reports.exchange.loss') }}: {{ $sum['loss']->format() }}</span>
                                <span class="font-medium {{ $tone($sum['net']) }}">{{ __('accounting.reports.exchange.net') }}: {{ $sum['net']->format() }}</span>
                            </span>
                        </li>
                    @endforeach
                </ul>
            </x-card>
        @endif

        <x-table scroll="flex" :zebra="true" id="exchange-rows" class="scroll-mt-24">
            <x-slot:head>
                <tr>
                    <th>{{ __('accounting.ledger.column.booked_on') }}</th>
                    <th>{{ __('accounting.ledger.column.document_reference') }}</th>
                    <th>{{ __('accounting.open_items.column.counterparty') }}</th>
                    <th>{{ __('accounting.open_items.column.kind') }}</th>
                    <th class="text-right">{{ __('accounting.reports.exchange.document_amount') }}</th>
                    <th class="text-right">{{ __('accounting.reports.exchange.document_rate') }}</th>
                    <th class="text-right">{{ __('accounting.reports.exchange.payment_rate') }}</th>
                    <th class="text-right">{{ __('accounting.reports.exchange.difference') }}</th>
                    <th class="text-right"></th>
                </tr>
            </x-slot:head>
            @forelse ($rows as $row)
                <tr class="hover">
                    <td class="whitespace-nowrap">{{ $row->booked_on->fdate() }}</td>
                    <td class="font-medium">{{ $row->openItem?->document_reference ?? '—' }}</td>
                    <td>{{ $row->openItem?->counterparty?->name ?? '—' }}</td>
                    <td>{{ $row->kind->label() }}</td>
                    <td class="text-right font-mono whitespace-nowrap">{{ $row->document_amount !== null ? $num($row->document_amount) . ' ' . $row->openItem?->document_currency?->value : '—' }}</td>
                    <td class="text-right font-mono">{{ $row->openItem?->exchange_rate !== null ? $num($row->openItem->exchange_rate->getValue(), 4) : '—' }}</td>
                    <td class="text-right font-mono">{{ $row->exchange_rate !== null ? $num($row->exchange_rate, 4) : '—' }}</td>
                    <td class="text-right font-mono whitespace-nowrap {{ $tone($row->exchange_difference) }}">{{ $row->exchange_difference->format() }}</td>
                    <td class="text-right">
                        @if ($row->entry !== null)
                            <x-icon-btn icon="menu_book" size="xs" tone="ghost"
                                        :href="route('finance.accounting.journal.show', $row->entry)"
                                        :label="__('accounting.open_items.action.show_entry')" />
                        @endif
                    </td>
                </tr>
            @empty
                <x-table.empty :colspan="9" icon="currency_exchange" :title="__('accounting.reports.exchange.empty')" compact />
            @endforelse
        </x-table>
    </x-index-page>
@endsection
