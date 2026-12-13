{{--
  Created on   : Sat Aug 22 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : liquidity.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html

  Bank/Kasse und Liquidität (Feature 125, MVP-676). Ist-Salden und Vorschau
  stehen getrennt — eine Summe aus beidem sähe aus wie ein Kontostand.
--}}

@extends('layouts.app')

@section('title', __('accounting.reports.card.liquidity.title'))
@section('nav-title', __('accounting.reports.card.liquidity.title'))

@section('content')
    @php
        $money = static fn (mixed $value): string => $value === null ? '' : \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat((float) $value, 2, withThousandsSeparator: true);
    @endphp
    <x-index-page :subtitle="__('accounting.reports.as_of', ['date' => $to->fdate()])">
        <x-slot:actions>
            <x-icon-btn icon="timeline" size="sm" tone="outline" show-label
                        :href="route('reports.accounting.liquidity-forecast')" :label="__('accounting.reports.card.liquidity_forecast.title')" />
            <x-report-export :url="fn (string $format) => route('reports.accounting.liquidity', ['export' => $format])" tone="ghost" />
        </x-slot:actions>

        <div class="grid gap-3 sm:grid-cols-4">
            <x-kpi-tile :label="__('accounting.reports.kpi.cash')" :value="$cash_total" format="money" href="#liquidity-balances" />
            <x-kpi-tile :label="__('accounting.reports.kpi.receivable')" :value="$receivable" format="money" href="#liquidity-aging-receivable" />
            <x-kpi-tile :label="__('accounting.reports.kpi.payable')" :value="$payable" format="money" href="#liquidity-aging-payable" />
            <x-kpi-tile :label="__('accounting.reports.kpi.forecast')" :value="$forecast" format="money" :href="route('reports.accounting.liquidity-forecast')" />
        </div>

        <x-card :title="__('accounting.reports.section.balances')" icon="account_balance" id="liquidity-balances" class="scroll-mt-24">
            <x-table :bare="true">
                <x-slot:head>
                    <tr>
                        <th>{{ __('accounting.ledger.column.account') }}</th>
                        <th class="text-right">{{ __('accounting.reports.column.balance') }}</th>
                    </tr>
                </x-slot:head>
                @forelse ($accounts as $row)
                    <tr class="hover">
                        <td>
                            <a class="link" href="{{ route('reports.accounting.account-ledger', ['account' => $row['account']->sqid]) }}">
                                {{ $row['account']->displayLabel() }}
                            </a>
                        </td>
                        <td class="text-right font-mono">{{ $money($row['balance']) }}</td>
                    </tr>
                @empty
                    <x-table.empty :colspan="2" icon="account_balance" :title="__('accounting.reports.empty')" compact />
                @endforelse
            </x-table>
        </x-card>

        <div class="grid gap-4 lg:grid-cols-2">
            @foreach ([['buckets' => $receivableAging, 'key' => 'receivable'], ['buckets' => $payableAging, 'key' => 'payable']] as $aging)
                <x-card :title="__('accounting.reports.aging.' . $aging['key'])" icon="schedule" id="liquidity-aging-{{ $aging['key'] }}" class="scroll-mt-24">
                    <x-table :bare="true">
                        @foreach (['not_due', 'd30', 'd60', 'd90', 'd90plus'] as $bucket)
                            <tr>
                                <td>{{ __('accounting.open_items.bucket.' . $bucket) }}</td>
                                <td class="text-right font-mono">{{ $money($aging['buckets'][$bucket]) }}</td>
                            </tr>
                        @endforeach
                    </x-table>
                </x-card>
            @endforeach
        </div>
    </x-index-page>
@endsection
