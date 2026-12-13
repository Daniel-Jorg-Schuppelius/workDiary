{{--
  Created on   : Tue Jul 07 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : calendar.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html

  Kalender-/Tagesansicht des Dispositionsstatus (Feature 028, Rang 52):
  Zeilen = Mitarbeitende, Zellen = geplante Aufträge mit Status-Tone +
  SLA-Risiko-Marker; Klick öffnet den Auftrag. Kein Drag — Statuswechsel
  bleiben fachliche Aktionen am Auftrag.
--}}

@extends('layouts.app')
@section('title', __('Disposition — Kalender'))
@section('nav-title', __('Disposition — Kalender'))
@include('partials.page-fill')

@section('content')
<x-index-page overflow="clip" :subtitle="__('Geplante Aufträge je Mitarbeiter und Tag.') . ' ' . trans_choice(':count Auftrag|:count Aufträge', $total, ['count' => $total])">
    @include('dispatch._tabs')

    <x-period-tabs :periods="$periods" route="dispatch.calendar" :params="request()->only(['from', 'to', 'user'])" />

    <x-table scroll="flex">
        <x-slot:head>
            <tr>
                <th class="wd-pin-col">{{ __('Mitarbeiter:in') }}</th>
                @foreach ($days as $day)
                    <th class="w-[12.5%] min-w-28 text-center tabular-nums">{{ \Illuminate\Support\Carbon::parse($day)->isoFormat('dd DD.MM.') }}</th>
                @endforeach
            </tr>
        </x-slot:head>
            @forelse ($rows as $row)
                <tr>
                    <td class="wd-pin-col font-medium">{{ $row['name'] }}</td>
                    @foreach ($days as $day)
                        <td class="max-w-0 align-top">
                            <div class="flex flex-col gap-1">
                                @foreach ($row['byDay'][$day] ?? [] as $item)
                                    @php
                                        $entry = $item['entry'];
                                        $tone = $item['dispatch']->tone();
                                    @endphp
                                    <x-order-link :entry="$entry"
                                       :class="\Illuminate\Support\Arr::toCssClasses([
                                           'badge badge-sm w-full justify-start gap-1 truncate',
                                           'badge-success' => $tone === 'done',
                                           'badge-info' => $tone === 'progress',
                                           'badge-warning' => $tone === 'open',
                                           'badge-ghost' => $tone === 'neutral',
                                       ])"
                                       :title="$entry->title . ' — ' . $item['dispatch']->label()">
                                        @if (in_array($item['sla']->value, ['atRisk', 'breached'], true))
                                            <x-icon name="warning" class="text-xs" aria-label="{{ __('SLA-Risiko') }}" />
                                        @endif
                                        @if ($item['hasHardConflict'])
                                            <x-icon name="block" class="text-xs" aria-label="{{ __('Konflikt') }}" />
                                        @endif
                                        <span class="truncate">{{ $entry->title }}</span>
                                    </x-order-link>
                                @endforeach
                            </div>
                        </td>
                    @endforeach
                </tr>
            @empty
                <x-table.empty :colspan="count($days) + 1" icon="event_busy" :title="__('Keine terminierten Aufträge im Zeitraum.')" compact />
            @endforelse
    </x-table>
</x-index-page>
@endsection
