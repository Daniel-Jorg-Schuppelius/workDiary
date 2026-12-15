{{--
  Created on   : Sat Aug 22 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : vat.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html

  Umsatzsteuer-Vorschau (Feature 125, MVP-676). Bewusst eine Vorschau: Der
  MVP übermittelt keine UStVA — eine betriebliche Auswertung darf nicht
  aussehen wie eine abgegebene Erklärung.
--}}

@extends('layouts.app')

@section('title', __('accounting.reports.card.vat.title'))
@section('nav-title', __('accounting.reports.card.vat.title'))

@include('partials.page-fill')

@section('content')
    @php
        $money = static fn (mixed $value): string => $value === null ? '' : \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat((float) $value, 2, withThousandsSeparator: true);
    @endphp
    <x-index-page overflow="clip" :subtitle="$period?->label() ?? __('accounting.reports.period', ['from' => $from->fdate(), 'to' => $to->fdate()])">
        <x-slot:actions>
            <x-report-export :url="fn (string $format) => route('reports.accounting.vat', array_filter(['export' => $format, 'period' => $period?->key]))" tone="ghost" />
        </x-slot:actions>

        <div class="alert bg-warning/10 border-warning/30 text-sm text-base-content" role="note">
            <x-icon name="info" />
            <span>{{ __('accounting.reports.vat_preview_hint') }}</span>
        </div>

        @if ($period === null)
            {{-- Kleinunternehmer (§ 19 UStG): kein Voranmeldungszeitraum. --}}
            <div class="alert bg-info/10 border-info/30 text-sm text-base-content" role="note">
                <x-icon name="info" />
                <span>{{ __('accounting.filing.no_period') }}</span>
            </div>
        @else
            <x-period-tabs :periods="$periodTabs" route="reports.accounting.vat" />
            <p class="text-xs text-muted">
                {{ $interval->label() }}@if ($has_extension) · {{ __('accounting.filing.extension.short') }}@endif
            </p>
        @endif

        <div class="grid gap-3 sm:grid-cols-3">
            <x-kpi-tile :label="__('enums.finance.tax-code-direction.output')" :value="$output" format="money" />
            <x-kpi-tile :label="__('enums.finance.tax-code-direction.input')" :value="$input" format="money" />
            <x-kpi-tile :label="__('accounting.reports.column.payable')" :value="$payable" format="money" />
        </div>

        @if ((float) $special_prepayment !== 0.0)
            {{-- Anrechnung der Sondervorauszahlung (KZ 39) in der letzten Periode. --}}
            <div class="grid gap-3 sm:grid-cols-2">
                <x-kpi-tile :label="__('accounting.filing.field.special_prepayment')" :value="'-' . $special_prepayment" format="money" />
                <x-kpi-tile :label="__('accounting.filing.field.remaining')" :value="$remaining" format="money" />
            </div>
        @endif

        @if ($unclear !== [])
            {{-- Ist-Versteuerung: Zahlungen, deren Steueranteil die Vorschau nicht kennt. --}}
            <x-card :title="__('accounting.reports.unclear.title')" icon="help">
                <ul class="list-disc pl-5 text-sm">
                    @foreach ($unclear as $item)
                        <li>{{ $item }}</li>
                    @endforeach
                </ul>
            </x-card>
        @endif

        @if ($period !== null && ($fields ?? []) !== [])
            {{-- Kennziffern der Voranmeldung (MVP-688) — Abgleichhilfe, kein Vordruck. --}}
            <x-card :title="__('accounting.filing.fields.title')" icon="tag" :subtitle="__('accounting.filing.fields.subtitle')">
                <x-table :bare="true">
                    <x-slot:head>
                        <tr>
                            <th>{{ __('accounting.filing.fields.column.field') }}</th>
                            <th class="text-right">{{ __('accounting.filing.fields.column.base') }}</th>
                            <th class="text-right">{{ __('accounting.filing.fields.column.tax') }}</th>
                        </tr>
                    </x-slot:head>
                    @foreach ($fields as $field)
                        <tr class="hover">
                            <td class="font-mono">{{ $field['field'] }}</td>
                            <td class="text-right font-mono">{{ $money($field['base']) }}</td>
                            <td class="text-right font-mono">{{ $money($field['tax']) }}</td>
                        </tr>
                    @endforeach
                    <tr>
                        <td class="font-medium">{{ __('accounting.filing.fields.remaining') }}</td>
                        <td></td>
                        <td class="text-right font-mono font-medium">{{ $money($remaining) }}</td>
                    </tr>
                </x-table>

                @if (($field_unclear ?? []) !== [])
                    <ul class="mt-2 list-disc pl-5 text-xs text-warning">
                        @foreach ($field_unclear as $item)
                            <li>{{ $item }}</li>
                        @endforeach
                    </ul>
                @endif
            </x-card>
        @endif

        <x-table scroll="flex" :zebra="true">
            <x-slot:head>
                <tr>
                    <th>{{ __('accounting.ledger.column.account') }}</th>
                    <th>{{ __('accounting.reports.column.direction') }}</th>
                    <th class="text-right">{{ __('accounting.ledger.column.amount') }}</th>
                </tr>
            </x-slot:head>
            @forelse ($rows as $row)
                <tr class="hover">
                    <td>
                        <a class="link" href="{{ route('reports.accounting.account-ledger', ['account' => $row['account']->sqid]) }}">
                            {{ $row['account']->displayLabel() }}
                        </a>
                    </td>
                    <td>{{ __('enums.finance.tax-code-direction.' . $row['direction']) }}</td>
                    <td class="text-right font-mono">{{ $money($row['amount']) }}</td>
                </tr>
            @empty
                <x-table.empty :colspan="3" icon="percent" :title="__('accounting.reports.empty')" compact />
            @endforelse
        </x-table>
    </x-index-page>
@endsection
