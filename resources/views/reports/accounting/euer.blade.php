{{--
  Created on   : Sat Aug 22 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : euer.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html

  EÜR-Vorschau (Feature 125, MVP-676/680) nach Zufluss/Abfluss, gegliedert nach
  den Zeilen der Anlage EÜR. Ungeklärte Fälle stehen sichtbar dabei —
  weggerechnet wären sie eine falsche Sicherheit.
--}}

@extends('layouts.app')

@section('title', __('accounting.reports.card.euer.title'))
@section('nav-title', __('accounting.reports.card.euer.title'))

@include('partials.page-fill')

@section('content')
    @php
        $money = static fn (mixed $value): string => $value === null ? '' : \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat((float) $value, 2, withThousandsSeparator: true);
    @endphp
    <x-index-page overflow="clip" :subtitle="__('accounting.reports.period', ['from' => $from->fdate(), 'to' => $to->fdate()])">
        <x-slot:actions>
            <x-report-export :url="fn (string $format) => route('reports.accounting.euer', ['export' => $format])" tone="ghost" />
        </x-slot:actions>

        <div class="alert bg-warning/10 border-warning/30 text-sm text-base-content" role="note">
            <x-icon name="info" />
            <span>{{ __('accounting.reports.euer_preview_hint') }}</span>
        </div>

        <div class="grid gap-3 sm:grid-cols-4">
            <x-kpi-tile :label="__('accounting.reports.section.income')" :value="$income" format="money" />
            <x-kpi-tile :label="__('accounting.reports.section.expense')" :value="$expense" format="money" />
            <x-kpi-tile :label="__('accounting.reports.column.result')" :value="$result" format="money" />
            <x-kpi-tile :label="__('accounting.reports.column.not_deductible')" :value="$not_deductible" format="money" />
        </div>

        <x-card :title="__('accounting.reports.unclear.title')" icon="help">
            @if ($unclear === [])
                <x-empty-state icon="check_circle" :title="__('accounting.reports.unclear.none')" compact />
            @else
                <ul class="list-disc pl-5 text-sm">
                    @foreach ($unclear as $item)
                        <li>{{ $item }}</li>
                    @endforeach
                </ul>
            @endif
        </x-card>

        <x-table scroll="flex" :zebra="true">
            <x-slot:head>
                <tr>
                    <th>{{ __('accounting.reports.column.euer_category') }}</th>
                    <th class="text-right">{{ __('accounting.reports.column.gross') }}</th>
                    <th class="text-right">{{ __('accounting.reports.column.deductible') }}</th>
                    <th class="text-right">{{ __('accounting.reports.column.not_deductible') }}</th>
                </tr>
            </x-slot:head>
            @forelse ($rows as $row)
                <tr class="hover">
                    <td>
                        <x-status-badge :tone="$row['category']->tone()">{{ $row['category']->label() }}</x-status-badge>
                        @if ($row['manual'])
                            <span class="ml-2 text-xs text-muted">{{ __('accounting.reports.euer_manual_hint') }}</span>
                        @endif
                    </td>
                    <td class="text-right font-mono">{{ $money($row['gross']) }}</td>
                    <td class="text-right font-mono">{{ $money($row['deductible']) }}</td>
                    <td class="text-right font-mono">{{ $money($row['not_deductible']) }}</td>
                </tr>
            @empty
                <x-table.empty :colspan="4" icon="summarize" :title="__('accounting.reports.empty')" compact />
            @endforelse
        </x-table>

    </x-index-page>
@endsection
