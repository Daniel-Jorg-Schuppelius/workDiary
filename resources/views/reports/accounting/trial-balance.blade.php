{{--
  Created on   : Sat Aug 22 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : trial-balance.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html

  Summen- und Saldenliste (Feature 125, MVP-676): Vortrag, Periodenbewegung
  und Saldo je Konto — Grundlage jeder weiteren Auswertung.
--}}

@extends('layouts.app')

@section('title', __('accounting.reports.card.trial_balance.title'))
@section('nav-title', __('accounting.reports.card.trial_balance.title'))

@include('partials.page-fill')

@section('content')
    @php
        $money = static fn (mixed $value): string => $value === null ? '' : \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat((float) $value, 2, withThousandsSeparator: true);
    @endphp
    <x-index-page overflow="clip" :subtitle="__('accounting.reports.period', ['from' => $from->fdate(), 'to' => $to->fdate()])">
        <x-slot:actions>
            <x-report-export :url="fn (string $format) => route('reports.accounting.trial-balance', ['export' => $format])" tone="ghost" />
        </x-slot:actions>

        <x-table scroll="flex" :zebra="true">
            <x-slot:head>
                <tr>
                    <th>{{ __('accounting.ledger.column.number') }}</th>
                    <th>{{ __('accounting.ledger.column.name') }}</th>
                    <th class="text-right">{{ __('accounting.reports.column.opening') }}</th>
                    <th class="text-right">{{ __('accounting.ledger.column.debit') }}</th>
                    <th class="text-right">{{ __('accounting.ledger.column.credit') }}</th>
                    <th class="text-right">{{ __('accounting.reports.column.balance') }}</th>
                </tr>
            </x-slot:head>
            @forelse ($rows as $row)
                <tr class="hover">
                    <td class="font-mono">
                        <a class="link" href="{{ route('reports.accounting.account-ledger', ['account' => $row['account']->sqid]) }}">
                            {{ $row['account']->number }}
                        </a>
                    </td>
                    <td>{{ $row['account']->name }}</td>
                    <td class="text-right font-mono">{{ $money($row['opening']) }}</td>
                    <td class="text-right font-mono">{{ $money($row['debit']) }}</td>
                    <td class="text-right font-mono">{{ $money($row['credit']) }}</td>
                    <td class="text-right font-mono">{{ $money($row['balance']) }}</td>
                </tr>
            @empty
                <x-table.empty :colspan="6" icon="table_rows" :title="__('accounting.reports.empty')" compact />
            @endforelse
            @if ((float) $carried_result !== 0.0)
                <tr title="{{ __('accounting.reports.carried_result_hint') }}">
                    <td></td>
                    <td>{{ __('accounting.reports.carried_result') }}</td>
                    <td class="text-right font-mono">{{ $money($carried_result) }}</td>
                    <td></td>
                    <td></td>
                    <td class="text-right font-mono">{{ $money($carried_result) }}</td>
                </tr>
            @endif
            <tr class="font-semibold">
                <td colspan="2">{{ __('accounting.ledger.entry.total') }}</td>
                <td class="text-right font-mono">{{ $money($totals['opening']) }}</td>
                <td class="text-right font-mono">{{ $money($totals['debit']) }}</td>
                <td class="text-right font-mono">{{ $money($totals['credit']) }}</td>
                <td class="text-right font-mono">{{ $money($totals['balance']) }}</td>
            </tr>
        </x-table>
    </x-index-page>
@endsection
