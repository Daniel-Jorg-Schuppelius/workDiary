{{--
  Created on   : Sun Dec 13 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : period-tabs.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{--
    Reiter für die Abschnitte (Monate, Wochen, Tage) des Zeitraums der Kopfzeile. Ein einzelner Abschnitt braucht
    keine Reiter.

    periods  Ergebnis von App\Services\Calendar\CalendarPeriods::split()
    route    Routenname der Seite · params weitere Query-Parameter (Ansicht, Filter)
    param    Name des Query-Parameters für den Abschnitt
--}}
@props(['periods', 'route', 'params' => [], 'param' => 'period'])

@if ($periods['total'] > count($periods['tabs']))
    <div role="status" class="alert alert-info alert-soft shrink-0 text-sm">
        {{ __('calendar.tabs_truncated', ['total' => $periods['total'], 'shown' => count($periods['tabs'])]) }}
    </div>
@endif

@if (count($periods['tabs']) > 1)
    <div role="tablist" {{ $attributes->merge(['class' => 'tabs tabs-box shrink-0 flex-nowrap overflow-x-auto']) }}>
        @foreach ($periods['tabs'] as $period)
            @php($isActive = $period['key'] === $periods['active']['key'])
            <a role="tab" href="{{ \App\Services\UI\DateRangeContext::keep(route($route, [...$params, $param => $period['key']])) }}"
               @class(['tab whitespace-nowrap gap-1.5', 'tab-active' => $isActive])
               @if ($isActive) aria-current="page" @endif>
                <span class="font-semibold">{{ $period['label'] }}</span>
                @if ($period['hint'])
                    <span class="text-[0.65rem] text-muted tabular-nums">{{ $period['hint'] }}</span>
                @endif
            </a>
        @endforeach
    </div>
@endif
