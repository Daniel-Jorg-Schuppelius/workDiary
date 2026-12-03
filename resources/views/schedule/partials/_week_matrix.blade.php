{{--
  Created on   : Mon May 11 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _week_matrix.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{--
    Week matrix — server-side Blade, no Alpine.js.
    Available: $from, $to, $shifts, $users, $holidays (HolidayService), $canManageShifts
--}}
@php
    /** @var \Carbon\Carbon $from */
    /** @var \Carbon\Carbon $to */
    /** @var \Illuminate\Support\Collection<int, \App\Models\Diary\OnCallShift> $shifts */
    /** @var \Illuminate\Support\Collection<int, \App\Models\Platform\User> $users */
    /** @var \App\Services\Calendar\HolidayService $holidays */
    /** @var bool $canManageShifts */
    $weekDays = [];
    $cursor   = $from->copy();
    while ($cursor->lte($to)) {
        $holidayName = $holidays->nameFor($cursor);
        $weekDays[] = [
            'date'        => $cursor->toDateString(),
            'label'       => $cursor->translatedFormat('D d.m.'),
            'isToday'     => $cursor->isSameDay(\App\Support\Tz::today()),
            'isWeekend'   => $cursor->isWeekend(),
            'isSunday'    => $cursor->isSunday(),
            'isHoliday'   => $holidayName !== null,
            'holidayName' => $holidayName ?? '',
        ];
        $cursor = $cursor->addDay();
    }

    $rowUsers = $canManageShifts
        ? $users
        : $users->filter(fn($u) => $shifts->contains('user_id', $u->id));
    if ($rowUsers->isEmpty()) { $rowUsers = $users; }
@endphp

<div class="schedule-matrix w-full select-none">

    {{-- ── Header ── --}}
    <div class="sticky top-0 z-20 flex border-b border-base-300 bg-base-100 shadow-xs">
        <div class="w-36 shrink-0 border-r border-base-300 px-3 py-2 text-xs font-semibold uppercase tracking-wider text-muted">
            {{ __('Mitarbeiter') }}
        </div>
        @foreach ($weekDays as $day)
            @php
                if ($day['isToday']) {
                    $headerStateClass = 'bg-primary/10 text-primary font-bold';
                } elseif ($day['isSunday']) {
                    $headerStateClass = 'bg-base-200/60 text-error';
                } elseif ($day['isWeekend']) {
                    $headerStateClass = 'bg-base-200/60 text-muted';
                } else {
                    $headerStateClass = '';
                }
                $headerHolidayClass = $day['isHoliday'] ? 'bg-warning/10' : '';
            @endphp
            <div class="flex min-w-32 flex-1 flex-col items-center border-r border-base-300 px-1 py-1.5 text-center text-xs font-medium {{ $headerStateClass }} {{ $headerHolidayClass }}">
                <span>{{ $day['label'] }}</span>
                @if ($day['isHoliday'])
                    <span class="mt-0.5 max-w-full truncate text-[0.6rem] text-warning" title="{{ $day['holidayName'] }}">
                        {{ \CommonToolkit\Helper\Data\StringHelper::truncate($day['holidayName'], 14) }}
                    </span>
                @endif
            </div>
        @endforeach
    </div>

    {{-- ── Rows ── --}}
    @forelse ($rowUsers as $rowUser)
        @php $userShifts = $shifts->where('user_id', $rowUser->id); @endphp
        <div class="flex border-b border-base-300 hover:bg-base-200/20">

            {{-- User label --}}
            <div class="sticky left-0 z-10 flex w-36 shrink-0 items-center border-r border-base-300 bg-base-100 px-3 py-2 text-sm font-medium">
                <span class="truncate" title="{{ $rowUser->name }}">{{ \CommonToolkit\Helper\Data\StringHelper::truncate($rowUser->name, 18) }}</span>
            </div>

            {{-- Day cells --}}
            @foreach ($weekDays as $day)
                @php
                    $cellShifts = $userShifts->filter(fn($s) => $s->date->toDateString() === $day['date']);
                    if ($day['isToday']) {
                        $cellStateClass = 'bg-primary/5';
                    } elseif ($day['isWeekend']) {
                        $cellStateClass = 'bg-base-200/40';
                    } else {
                        $cellStateClass = '';
                    }
                    $cellHolidayClass = $day['isHoliday'] ? 'bg-warning/5' : '';
                    $cellCursorClass = $canManageShifts ? 'cursor-pointer' : '';
                @endphp
                <div class="schedule-cell group relative min-h-16 min-w-32 flex-1 border-r border-base-300 p-1 {{ $cellStateClass }} {{ $cellHolidayClass }} {{ $cellCursorClass }}"
                     @if ($canManageShifts)
                         data-schedule-cell
                         data-date="{{ $day['date'] }}"
                         data-user-id="{{ $rowUser->sqid }}"
                         data-schedule-drop
                         data-drop-user="{{ $rowUser->sqid }}"
                     @endif>

                    {{-- Shift badges --}}
                    @foreach ($cellShifts as $shift)
                        @php
                            $compl = $complianceByShift[$shift->id] ?? null;
                            $complTitle = $compl ? "\n⚠ ".implode("\n⚠ ", $compl['messages']) : '';
                            $qualGap = ($qualificationGapByShift ?? [])[$shift->id] ?? null;
                            $qualTitle = $qualGap ? "\n⛔ ".__('schedule.qualification.missing').': '.implode(', ', $qualGap) : '';
                            $shiftPayload = [
                                'id' => $shift->sqid,
                                'user_id' => $shift->user?->sqid,
                                'date' => $shift->date?->toDateString(),
                                'shift_type_id' => $shift->shiftType?->sqid,
                                'start_time' => $shift->resolvedStartTime(),
                                'end_time' => $shift->resolvedEndTime(),
                                'note' => $shift->note,
                                'status' => $shift->status,
                            ];
                        @endphp
                        <div class="schedule-shift-badge mb-0.5 flex items-center gap-1 rounded px-1.5 py-0.5 text-xs font-semibold leading-tight shadow-xs
                                    @if ($canManageShifts) cursor-pointer hover:opacity-80 @endif"
                             style="background:{{ $shift->shiftType?->color ?? '#6b7280' }};color:#fff;"
                             @if ($canManageShifts)
                                 data-shift-drag="{{ $shift->sqid }}"
                                 data-shift-edit="{{ $shift->sqid }}"
                                 data-shift-payload="{{ json_encode($shiftPayload) }}"
                             @endif
                             title="{{ $shift->shiftType?->name ?? __('Schicht') }}{{ $shift->resolvedStartTime() ? ': '.$shift->resolvedStartTime() : '' }}{{ $shift->resolvedEndTime() ? '–'.$shift->resolvedEndTime() : '' }}{{ $shift->note ? ' · '.$shift->note : '' }}{{ $complTitle }}{{ $qualTitle }}">
                            @if ($canManageShifts)
                                {{-- Griff für Finger und Stift; die Maus zieht am ganzen Abzeichen.
                                     Trefferfläche: app.css ([data-shift-handle]::before). --}}
                                <x-icon name="drag_indicator" size="1.1em" data-shift-handle
                                        class="-ml-1.5 -mr-1 cursor-grab touch-none opacity-70" />
                            @endif
                            <span>{{ $shift->shiftType?->abbreviation ?? '?' }}</span>
                            @if ($shift->resolvedStartTime() || $shift->resolvedEndTime())
                                <span class="font-normal opacity-80">{{ $shift->resolvedStartTime() ?? '' }}–{{ $shift->resolvedEndTime() ?? '' }}</span>
                            @endif
                            <span class="ml-auto inline-flex items-center gap-0.5">
                                @if ($qualGap)
                                    <span class="inline-flex h-3.5 w-3.5 items-center justify-center rounded-full bg-white/90 text-[0.6rem] font-bold text-error" aria-hidden="true" title="{{ __('schedule.qualification.missing') }}: {{ implode(', ', $qualGap) }}">Q</span>
                                @endif
                                @if ($compl)
                                    <span class="inline-flex h-3.5 w-3.5 items-center justify-center rounded-full bg-white/90 text-[0.6rem] font-bold {{ $compl['severity'] === 'error' ? 'text-error' : 'text-warning' }}" aria-hidden="true">!</span>
                                @endif
                            </span>
                        </div>
                    @endforeach

                    {{-- Visual add hint --}}
                    @if ($canManageShifts)
                        <div class="absolute inset-0 hidden items-center justify-center text-2xl text-base-content/20 group-hover:flex pointer-events-none select-none">+</div>
                    @endif
                </div>
            @endforeach
        </div>
    @empty
        <x-empty-state icon="calendar_month" :title="__('Keine Schichten in diesem Zeitraum.')" />
    @endforelse

    {{-- ── Open-slot row (Soll vs Ist) ── --}}
    @php
        $hasOpenSlots = collect($weekDays)->contains(fn($d) => ! empty($openSlotsByDate[$d['date']] ?? []));
    @endphp
    @if ($hasOpenSlots)
        <div class="flex border-b border-base-300 bg-base-200/30">
            <div class="sticky left-0 z-10 flex w-36 shrink-0 items-center border-r border-base-300 bg-base-200/60 px-3 py-2 text-sm font-semibold text-base-content/70">
                {{ __('Offen') }}
            </div>
            @foreach ($weekDays as $day)
                @php $slots = $openSlotsByDate[$day['date']] ?? []; @endphp
                <div class="schedule-cell relative min-h-12 min-w-32 flex-1 border-r border-base-300 p-1">
                    @foreach ($slots as $slot)
                        @for ($i = 0; $i < $slot['missing']; $i++)
                            <button type="button"
                                    @if ($canManageShifts)
                                        data-slot-open
                                        data-date="{{ $day['date'] }}"
                                        data-slot-type="{{ $slot['shift_type_id'] }}"
                                    @else
                                        disabled
                                    @endif
                                    class="schedule-shift-badge mb-0.5 flex w-full items-center gap-1 rounded border-2 border-dashed px-1.5 py-0.5 text-xs font-semibold leading-tight text-base-content/70 hover:bg-base-100 @if ($canManageShifts) cursor-pointer @endif"
                                    style="border-color:{{ $slot['color'] }};color:{{ $slot['color'] }};"
                                    title="{{ __('Offene Schicht') }}: {{ $slot['name'] }}">
                                <span>{{ $slot['abbreviation'] }}</span>
                                <span class="ml-auto text-[0.6rem] opacity-70">+</span>
                            </button>
                        @endfor
                    @endforeach
                </div>
            @endforeach
        </div>
    @endif

</div>
