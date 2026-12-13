{{--
  Created on   : Thu Oct 22 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : report.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Lead-Auswertung nach Quelle und Konversion (MVP-1296). --}}
@extends('layouts.app')
@section('title', __('lead.report.title'))
@section('nav-title', __('lead.report.title'))

@section('content')
<x-index-page :subtitle="__('lead.report.subtitle')">
    <x-slot:actions>
        <x-report-export :url="fn (string $format) => route('leads.report', ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'export' => $format])" :formats="['csv', 'xlsx']" tone="ghost" />
    </x-slot:actions>

    <div class="grid grid-cols-2 gap-3 md:grid-cols-3">
        <x-kpi-tile :label="__('lead.report.total')" :value="$totals['total']" href="#lead-sources" />
        <x-kpi-tile :label="__('lead.report.converted')" :value="$totals['converted']" tone="success" href="#lead-sources" />
        <x-kpi-tile :label="__('lead.report.rate')" :value="$totals['rate'] !== null ? $totals['rate'] . ' %' : '—'" />
    </div>

    <x-table id="lead-sources">
        <x-slot:head>
            <th>{{ __('Quelle') }}</th>
            <th class="text-right">{{ __('lead.report.total') }}</th>
            <th class="text-right">{{ __('lead.report.open') }}</th>
            <th class="text-right">{{ __('lead.report.converted') }}</th>
            <th class="text-right">{{ __('lead.report.discarded') }}</th>
            <th class="text-right">{{ __('lead.report.rate') }}</th>
            <th class="text-right">{{ __('lead.report.avgDays') }}</th>
        </x-slot:head>
        @forelse ($rows as $row)
            <tr>
                <td><a class="link" href="{{ route('leads.index', ['source' => $row['source']->value]) }}">{{ $row['source']->label() }}</a></td>
                <td class="text-right tabular-nums">{{ $row['total'] }}</td>
                <td class="text-right tabular-nums">{{ $row['open'] }}</td>
                <td class="text-right tabular-nums">{{ $row['converted'] }}</td>
                <td class="text-right tabular-nums">{{ $row['discarded'] }}</td>
                <td class="text-right tabular-nums">{{ $row['rate'] }} %</td>
                <td class="text-right tabular-nums">{{ $row['avg_days'] ?? '—' }}</td>
            </tr>
        @empty
            <x-table.empty :colspan="7" compact :title="__('lead.report.empty')" />
        @endforelse
    </x-table>
</x-index-page>
@endsection
