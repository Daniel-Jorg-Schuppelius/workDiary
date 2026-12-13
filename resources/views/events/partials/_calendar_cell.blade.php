{{--
  Created on   : Mon May 25 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _calendar_cell.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{--
    Tag-Zellen-Renderer für <x-month-calendar item-view="events.partials._calendar_cell" />.
    Erhält pro Tag: $day (CarbonImmutable), $items (Collection<Event>), $isOther, $isToday.
--}}
@foreach ($items as $event)
    <a href="{{ route('events.show', $event) }}"
       class="block truncate rounded px-1 py-0.5 text-xs text-white"
       style="background:{{ $event->category?->color ?? 'var(--color-primary)' }}"
       title="{{ $event->title }} – {{ $event->started_at->fdatetime() }}">
        @if (\App\Support\Tz::day($event->started_at)->isSameDay($day))
            <strong>{{ $event->started_at->orgTz()->format('H:i') }}</strong>
        @endif
        {{ $event->title }}
    </a>
@endforeach
