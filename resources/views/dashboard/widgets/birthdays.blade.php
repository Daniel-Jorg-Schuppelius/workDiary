{{--
  Created on   : Sat Dec 19 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : birthdays.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html

  Kachel „Geburtstage diese Woche“ (Feature 217) — Daten: BirthdaysWidget ($rows, $from, $to). Ohne Jahr.
--}}
@php
    $weekHref = route('calendar.index', ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'view' => \App\Services\Calendar\CalendarPeriods::VIEW_WEEK]);
@endphp
<x-card :title="__('contact_areas.birthdays.widget.title')" icon="cake">
    <x-kpi-tile :label="__('contact_areas.birthdays.widget.count')" :value="count($rows)" tone="success" :href="$weekHref" />

    @if ($rows !== [])
        <ul class="mt-3 divide-y divide-base-300 text-sm">
            @foreach ($rows as $row)
                <li class="flex flex-wrap items-center justify-between gap-2 py-1.5">
                    <span class="min-w-0">
                        @if ($row['name'] === $row['party'])
                            <a class="link link-hover font-medium" href="{{ $row['url'] }}">{{ $row['name'] }}</a>
                        @else
                            <span class="font-medium">{{ $row['name'] }}</span>
                            <a class="link link-hover text-muted" href="{{ $row['url'] }}">{{ $row['party'] }}</a>
                        @endif
                    </span>
                    <span class="whitespace-nowrap text-xs tabular-nums text-muted">{{ \Carbon\CarbonImmutable::parse($row['date'], 'UTC')->locale(app()->getLocale())->isoFormat(__('contact_areas.birthdays.day_format')) }}</span>
                </li>
            @endforeach
        </ul>
    @else
        <x-empty-state compact icon="cake" class="mt-3" :title="__('contact_areas.birthdays.widget.empty')" />
    @endif
</x-card>
