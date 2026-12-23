{{--
  Created on   : Sun Dec 13 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _grid.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
<x-period-tabs :periods="$days" route="rooms.index" :params="['view' => 'grid']" param="day" />

<x-table scroll="flex" :pinRows="true">
    <x-slot:head>
        <tr>
            <th class="w-40">{{ __('Raum') }} · {{ $day->isoFormat('dd DD.MM.') }}</th>
            @for ($h = 6; $h <= 22; $h++)
                <th class="text-center font-normal tabular-nums">{{ sprintf('%02d', $h) }}</th>
            @endfor
        </tr>
    </x-slot:head>
    @forelse ($gridRooms as $room)
        @php $bookings = $grid[$room->id] ?? []; @endphp
        <tr class="hover">
            <td class="font-semibold">
                <div class="flex items-center gap-2">
                    <span class="inline-block w-3 h-3 rounded" style="background:{{ $room->color ?? 'var(--color-neutral)' }}"></span>
                    {{ $room->name }}
                </div>
                @if ($room->capacity)
                    <div class="text-xs opacity-70">{{ $room->capacity }} {{ __('Plätze') }}</div>
                @endif
            </td>
            <td colspan="17" class="relative p-0" style="height:48px">
                @foreach ($bookings as $b)
                    @php
                        $start = $b['started_at'];
                        $end   = $b['ended_at'];
                        $ev    = $b['event'];
                        $fromH = $start->toDateString() < $day->toDateString() ? 6 : max(6, min(22, $start->hour + $start->minute / 60));
                        $toH   = $end->toDateString() > $day->toDateString() ? 23 : max(6, min(23, $end->hour + $end->minute / 60));
                        $left  = (($fromH - 6) / 17) * 100;
                        $width = max(0.5, (($toH - $fromH) / 17) * 100);
                        // Private Termine zeigen anderen nur „belegt“ (MVP-2084).
                        $masked = $ev->isPrivate() && ! (auth()->user()?->can('view', $ev) ?? false);
                    @endphp
                    @if ($masked)
                        <span class="absolute top-1 bottom-1 rounded px-1 text-xs overflow-hidden whitespace-nowrap bg-neutral text-neutral-content"
                              style="left:{{ $left }}%;width:{{ $width }}%"
                              title="{{ __('calendar_sharing.busy') }} ({{ $start->fdatetime() }} – {{ $end->fdatetime() }})">
                            {{ __('calendar_sharing.busy') }}
                        </span>
                    @else
                        <a href="{{ route('events.show', $ev) }}"
                           class="absolute top-1 bottom-1 rounded px-1 text-xs text-white overflow-hidden whitespace-nowrap"
                           style="left:{{ $left }}%;width:{{ $width }}%;background:{{ $ev->category?->color ?? 'var(--color-primary)' }}"
                           title="{{ $ev->title }} ({{ $start->fdatetime() }} – {{ $end->fdatetime() }})">
                            {{ $ev->title }}
                        </a>
                    @endif
                @endforeach
            </td>
        </tr>
    @empty
        <x-table.empty :colspan="18" :title="__('Keine aktiven Räume')" compact />
    @endforelse
</x-table>
