{{--
  Created on   : Sat Jul 11 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : reports.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
@extends('layouts.app')

@section('title', __('Auditbericht Prüfwesen'))
@section('nav-title', __('Auditbericht'))

@section('content')
<x-index-page :subtitle="__('Fällige und überfällige Prüfungen, Sperren, Abweichungen und Prüfquote mit Drilldown.')">
    <x-slot:actions>
        {{-- CSV-Export (MVP-292; Vollaudit 2026-07, M33). --}}
        <x-report-export :url="fn (string $format) => route('asset-compliance.reports.index', ['export' => $format, 'from' => $from->toDateString(), 'to' => $to->toDateString()])" :formats="['csv', 'xlsx']" tone="ghost" />
        <form method="POST" action="{{ route('asset-compliance.reports.snapshot', ['from' => $from->toDateString(), 'to' => $to->toDateString()]) }}">
            @csrf
            <x-button type="submit" tone="ghost">{{ __('Stand einfrieren') }}</x-button>
        </form>
    </x-slot:actions>

    @include('asset-compliance._tabs')

    <x-filter-bar :action="route('asset-compliance.reports.index')" :reset="route('asset-compliance.reports.index')">
        <x-date-range class="w-80 shrink-0" :label="false" from-name="from" to-name="to"
                      :from="$from->toDateString()" :to="$to->toDateString()" />
    </x-filter-bar>


    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <x-kpi-tile :label="__('Prüfpflichten')" :value="$assignmentCount" :href="route('asset-compliance.index')" />
        <x-kpi-tile :label="__('Überfällig')" :value="$overdueCount" :href="route('asset-compliance.index', ['show' => 'overdue'])" />
        <x-kpi-tile :label="__('Gesperrt (Prüfwesen)')" :value="$blockedCount" :href="route('asset-compliance.index') . '#compliance-blocks'" />
        <x-kpi-tile :label="__('Prüfquote')" :value="$passRate !== null ? $passRate . ' %' : '—'" />
    </div>

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <x-kpi-tile :label="__('Prüfungen im Zeitraum')" :value="$inspectionCount" href="#inspections-by-inspector" />
        <x-kpi-tile :label="__('Nicht bestanden')" :value="$failedCount" href="#failed-inspections" />
        <x-kpi-tile :label="__('Zertifikate')" :value="$certificateCount" />
        <x-kpi-tile :label="__('Bald fällig')" :value="$dueSoonCount" :href="route('asset-compliance.index', ['show' => 'due_soon'])" />
    </div>

    {{-- Prüfkosten (MVP-291; Vollaudit 2026-07, M33). --}}
    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <x-kpi-tile :label="__('Prüfkosten im Zeitraum')" :value="\CommonToolkit\Helper\Data\NumberHelper::toGermanFormat((float) $totalCost, 2, withThousandsSeparator: true) . ' €'" />
        @foreach (collect($costByKind)->take(3) as $kind => $kindCost)
            <x-kpi-tile :label="__('Kosten') . ' · ' . (\App\Enums\AssetCompliance\AssetInspectionKind::tryFrom($kind)?->label() ?? $kind)" :value="\CommonToolkit\Helper\Data\NumberHelper::toGermanFormat((float) $kindCost, 2, withThousandsSeparator: true) . ' €'" />
        @endforeach
    </div>

    <div class="grid gap-4 lg:grid-cols-2">
        <x-card :title="__('Prüfpflichten nach Prüfart')" padding="p-0">
            <x-table bare>
                <x-slot:head><tr><th>{{ __('Prüfart') }}</th><th class="text-right">{{ __('Pflichten') }}</th></tr></x-slot:head>
                @forelse ($byKind as $kind => $count)
                    <tr>
                        <td>{{ \App\Enums\AssetCompliance\AssetInspectionKind::tryFrom($kind)?->label() ?? $kind }}</td>
                        <td class="text-right font-mono">{{ $count }}</td>
                    </tr>
                @empty
                    <x-table.empty :colspan="2" :title="__('Keine Prüfpflichten.')" compact />
                @endforelse
            </x-table>
        </x-card>

        <x-card :title="__('Prüfungen nach Prüfer (Top 10)')" padding="p-0" id="inspections-by-inspector" class="scroll-mt-24">
            <x-table bare>
                <x-slot:head><tr><th>{{ __('Prüfer') }}</th><th class="text-right">{{ __('Prüfungen') }}</th></tr></x-slot:head>
                @forelse ($byInspector as $inspector => $count)
                    <tr>
                        <td>{{ $inspector }}</td>
                        <td class="text-right font-mono">{{ $count }}</td>
                    </tr>
                @empty
                    <x-table.empty :colspan="2" :title="__('Keine Prüfungen im Zeitraum.')" compact />
                @endforelse
            </x-table>
        </x-card>
    </div>

    <x-card :title="__('Abweichungen (nicht bestanden)')" padding="p-0" id="failed-inspections" class="scroll-mt-24">
        <x-table bare>
            <x-slot:head><tr><th>{{ __('Asset') }}</th><th>{{ __('Zeitpunkt') }}</th><th>{{ __('Bemerkung') }}</th></tr></x-slot:head>
            @forelse ($deviations as $row)
                <tr>
                    <td>{{ $row['asset'] }}</td>
                    <td>{{ \App\Models\AssetCompliance\AssetInspectionEvent::performedLabel(\Illuminate\Support\Carbon::parse($row['performed_at'])) }}</td>
                    <td class="text-sm">{{ $row['note'] ?? '—' }}</td>
                </tr>
            @empty
                <x-table.empty :colspan="3" :title="__('Keine Abweichungen im Zeitraum.')" compact />
            @endforelse
        </x-table>
    </x-card>

    <x-card :title="__('Eingefrorene Snapshots (P2)')" padding="p-0">
        <x-table bare>
            <x-slot:head><tr><th>{{ __('Zeitraum') }}</th><th>{{ __('Erstellt') }}</th><th class="text-right">{{ __('Überfällig') }}</th><th class="text-right">{{ __('Prüfquote') }}</th></tr></x-slot:head>
            @forelse ($snapshots as $snapshot)
                <tr>
                    <td>{{ $snapshot->period_start->fdate() }} – {{ $snapshot->period_end->fdate() }}</td>
                    <td>{{ $snapshot->created_at?->fdatetime() }}</td>
                    <td class="text-right font-mono">{{ data_get($snapshot->payload, 'overdueCount', 0) }}</td>
                    <td class="text-right font-mono">{{ data_get($snapshot->payload, 'passRate') !== null ? data_get($snapshot->payload, 'passRate') . ' %' : '—' }}</td>
                </tr>
            @empty
                <x-table.empty :colspan="4" :title="__('Noch keine Snapshots eingefroren.')" compact />
            @endforelse
        </x-table>
    </x-card>
</x-index-page>
@endsection
