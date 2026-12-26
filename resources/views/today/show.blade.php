{{--
  Created on   : Sun May 17 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : show.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
@extends('layouts.app')
@section('title', __('Heute') . ' — WorkDiary')
@section('nav-title', __('Heute'))

@php
    /** @var \Carbon\CarbonInterface $day */
    /** @var \App\Models\Time\Attendance|null $current */
    /** @var \Illuminate\Support\Collection $attendances */
    /** @var \Illuminate\Support\Collection $entries */
    /** @var int $targetMinutes */
    /** @var int $attendanceMinutes */
    /** @var int $entriesMinutes */
    /** @var int $untrackedMinutes */
    /** @var \Illuminate\Support\Collection $byActivity */

    $fmt = fn (int $m): string => \App\Support\Formats::duration($m, 'clock');
    // Vom gemeinsamen Tagesabschluss-Partial _balance erwartet.
    $fmtMin = function (int $m): string {
        $sign = $m < 0 ? '−' : '';
        $m = abs($m);
        return sprintf('%s%d:%02d h', $sign, intdiv($m, 60), $m % 60);
    };
    $balance = $attendanceMinutes - $targetMinutes;
    $progress = $targetMinutes > 0 ? min(100, (int) round($attendanceMinutes / $targetMinutes * 100)) : 0;

    // Live-Ticker (Folgeproblem: ohne JS bleiben Anwesenheit/Saldo/Progress
    // bei laufender Stempelung auf dem Render-Zeitpunkt eingefroren).
    $isLive = $current !== null && $current->started_at !== null;
    $renderedAt = now()->toIso8601String();
    $currentStartedAt = $isLive ? $current->started_at->toIso8601String() : null;
@endphp

@section('content')
    <x-page-shell
        x-data="todayCounters({{ $isLive ? 'true' : 'false' }}, {{ $attendanceMinutes }}, {{ $entriesMinutes }}, {{ $targetMinutes }}, '{{ $renderedAt }}')">
        <x-slot:toolbar>
            <x-page-toolbar :subtitle="$day->translatedFormat('l, d.m.Y')"
                            :badge="$effectiveStatus->label()" :badgeTone="$effectiveStatus->tone()"
                            :back="route('today.show', ['date' => $day->copy()->subDay()->toDateString()])" :back-label="__('Vortag')">
                <x-slot:actions>
                    <x-icon-btn icon="today" size="sm"
                                :href="route('today.show')"
                                show-label>{{ __('Heute') }}</x-icon-btn>
                    <x-icon-btn icon="arrow_forward" size="sm"
                                :href="route('today.show', ['date' => $day->copy()->addDay()->toDateString()])"
                                show-label>{{ __('Folgetag') }}</x-icon-btn>
                    <x-icon-btn icon="badge" size="sm"
                                :href="route('attendance.index')"
                                show-label>{{ __('Stempelungen') }}</x-icon-btn>
                    {{-- Material des Tages (MVP-1594): Dialog liegt in der Seite, öffnet also auch offline. --}}
                    @if (! $isFuture)
                        @can(\App\Enums\User\Permission::TimesheetUpdate->value)
                            <x-icon-btn icon="category" size="sm"
                                        data-open-dialog="today-material-dialog"
                                        show-label>{{ __('timesheet.day_material.action') }}</x-icon-btn>
                        @endcan
                    @endif
                    {{-- Abgeschlossener Tag: Buchungen nur noch über den Korrekturantrag (MVP-1551). --}}
                    @if ($effectiveStatus === \App\Enums\TimeApproval\DayClosureStatus::Open)
                        <x-icon-btn icon="add" tone="primary" size="sm"
                                    data-entry-modal-trigger
                                    :href="route('admin-time-entries.create', ['date' => $day->toDateString()])"
                                    show-label>{{ __('Verwaltungszeit') }}</x-icon-btn>
                    @endif

                    {{-- Tagesabschluss-Aktionen (Speichern / Tag abschließen / …):
                         in die Toolbar gezogen statt sticky unten. Dialoge am Seitenende. --}}
                    @include('time-approval.day._action_buttons')
                </x-slot:actions>
            </x-page-toolbar>
        </x-slot:toolbar>

        {{-- Arbeitsplatz-Leiste des Mailclients (Feature 209, MVP-2083); leer ohne eigenes Postfach. --}}
        <x-mailclient.workspace-tabs />

        {{-- Flash (Status sitzt jetzt als Badge in der Toolbar). --}}
        <x-validation-errors first tone="warning" />
        @if ($monthLocked)
            <div role="alert" class="alert alert-info">
                <x-icon name="lock" />
                <span>{{ __('day-close.hint.month_locked') }}</span>
            </div>
        @endif

        @if (! $monthLocked && $effectiveStatus !== \App\Enums\TimeApproval\DayClosureStatus::Open)
            <div role="alert" class="alert alert-info">
                <x-icon name="lock" />
                <span>{{ __('day-close.hint.day_closed') }}</span>
            </div>
        @endif

        @include('time-approval.day._plan_ist', ['planIst' => $planIst ?? null])

        {{-- Eingabeleiste (Toggl-artig): Timer/Manuell-Buchung direkt mit Projektwahl. --}}
        @if (! $isFuture && $effectiveStatus === \App\Enums\TimeApproval\DayClosureStatus::Open)
            @include('today._entry_bar')
        @endif

        {{-- Kernblock (Feature 165, MVP-1192): drei Kennzahlen und die Aktionen
             des Tages; Soll, Unverteilt, Fortschritt, Bilanz, Tätigkeiten und
             Stempelungen liegen unter „Weitere Details" (für alle, kein Modus). --}}
        <section class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-5">
            <x-kpi-tile :label="__('Erfasst')" :value="$fmt($entriesMinutes)" tone="info" href="#today-entries" />

            {{-- Anwesenheit-Tile: tickert live mit dem Header-Stempel-Timer mit. --}}
            <div class="rounded-box border border-success/40 bg-base-100 px-4 py-3 shadow-xs">
                <p class="text-xs uppercase tracking-[0.18em] text-muted">{{ __('Anwesenheit') }}</p>
                <p class="mt-2 font-['Space_Grotesk'] text-3xl font-semibold text-success"
                   x-text="attendanceFmt">{{ $fmt($attendanceMinutes) }}</p>
            </div>

            {{-- Saldo zum Soll: leitet sich aus der Anwesenheit ab, also auch live. --}}
            {{-- raw-markup-ok: Live-Kennzahl mit Alpine x-text/:class wie die Anwesenheits-Kachel; x-kpi-tile trägt keine Bindungen --}}
            <div class="rounded-box border border-base-300 bg-base-100 px-4 py-3 shadow-xs">
                <p class="text-xs uppercase tracking-[0.18em] text-muted">{{ __('Saldo') }} <span class="normal-case tracking-normal">({{ __('Soll') }} {{ $fmt($targetMinutes) }})</span></p>
                <p class="mt-2 font-['Space_Grotesk'] text-3xl font-semibold"
                   :class="balanceTextClass"
                   x-text="balanceFmt">{{ $fmt($balance) }}</p>
            </div>

            {{-- Doppelte Spaltenbreite für die Aktionsleiste; grid-Wrapper streckt das Panel auf Zeilenhöhe. --}}
            <div class="grid sm:col-span-2">
                @include('attendances._panel', ['current' => $current])
            </div>
        </section>

        {{-- Tagesabschluss: Warnungen und Sperren bleiben immer im Kernblock. --}}
        @include('time-approval.day._issues')

        {{-- Quick-Buchung offener Zeitblöcke (Rang 37) — nur bei offenen Blöcken. --}}
        @include('today._quick_book')

        {{-- shrink-0 (Tabellen-Karten): als Flex-Kind der scrollenden
             page-shell darf die Karte nicht unter ihre Inhaltshöhe schrumpfen —
             overflow-hidden würde sonst ohne Scrollbalken abschneiden; bei
             Platzmangel scrollt stattdessen der Seiten-Container. --}}
        <x-card as="section" padding="p-0" class="shrink-0 overflow-hidden scroll-mt-24" id="today-entries">
            <header class="flex items-center justify-between gap-2 border-b border-base-300 p-3">
                <h2 class="font-['Space_Grotesk'] text-sm font-semibold">{{ __('Zeiteinträge') }}</h2>
                <span class="text-xs text-muted">{{ $entries->count() }}</span>
            </header>
            <x-table table-sort="client" bare>
                <x-slot:head>
                    <tr>
                        <x-table.th sort type="string">{{ __('Zeit') }}</x-table.th>
                        <x-table.th sort type="string">{{ __('Tätigkeit') }}</x-table.th>
                        <x-table.th sort type="string">{{ __('Projekt / Beschreibung') }}</x-table.th>
                        <x-table.th sort type="number" align="right">{{ __('Min.') }}</x-table.th>
                        <th class="w-16 text-right">{{ __('Aktion') }}</th>
                    </tr>
                </x-slot:head>
                @forelse ($entries as $e)
                    <tr>
                        <td class="tabular-nums text-xs">
                            @if ($e->started_at)
                                {{ $e->started_at->ftime() }}–{{ $e->ended_at?->ftime() ?? '…' }}
                            @else
                                —
                            @endif
                        </td>
                        <td>
                            <x-status-badge tone="ghost">{{ $e->activity_type?->label() ?? '—' }}</x-status-badge>
                        </td>
                        <td class="text-sm">
                            @if ($e->project)
                                <span class="font-medium">{{ $e->project->name }}</span>
                            @elseif ($e->activityCategory)
                                <span class="text-base-content/70">{{ $e->activityCategory->label }}</span>
                            @endif
                            @if ($e->description)
                                <span class="block text-xs text-muted">{{ \Illuminate\Support\Str::limit($e->description, 80) }}</span>
                            @endif
                            @if ($e->tags->isNotEmpty())
                                <span class="mt-0.5 flex flex-wrap gap-1">
                                    @foreach ($e->tags as $tag)
                                        <x-status-badge tone="plain" size="xs" style="background:{{ $tag->color ?? '#94a3b8' }};color:#fff">{{ $tag->displayName() }}</x-status-badge>
                                    @endforeach
                                </span>
                            @endif
                        </td>
                        <td class="text-right tabular-nums">{{ $e->minutes }}</td>
                        <td class="text-right whitespace-nowrap">
                            {{-- Verwaltungszeit (ohne Projekt) bearbeitet der eigene Dialog; Projektzeiten hängen am Auftrag. --}}
                            @if ($e->project_id === null)
                                @can('update', $e)
                                    <x-icon-btn icon="edit"
                                                data-entry-modal-trigger
                                                :href="route('admin-time-entries.edit', $e)"
                                                :label="__('Bearbeiten')" />
                                @endcan
                            @endif
                        </td>
                    </tr>
                @empty
                    <x-table.empty :colspan="5"
                                   icon="edit_note"
                                   :title="__('Noch keine Einträge')"
                                   :message="__('Für diesen Tag wurden noch keine Zeiteinträge erfasst.')" />
                @endforelse
            </x-table>
        </x-card>

        <x-collapsible-section :title="__('Weitere Details')" key="today.details" icon="analytics" class="shrink-0">
            <section class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <x-kpi-tile :label="__('Soll')" :value="$fmt($targetMinutes)" />

                {{-- Unverteilt-Tile: leitet sich aus Anwesenheit ab, also auch live. --}}
                <div class="rounded-box border bg-base-100 px-4 py-3 shadow-xs"
                     :class="untrackedBorderClass">
                    <p class="text-xs uppercase tracking-[0.18em] text-muted">{{ __('Unverteilt') }}</p>
                    <p class="mt-2 font-['Space_Grotesk'] text-3xl font-semibold"
                       :class="untrackedTextClass"
                       x-text="untrackedFmt">{{ $fmt($untrackedMinutes) }}</p>
                </div>
            </section>

            <x-card as="section">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="font-['Space_Grotesk'] text-sm font-semibold uppercase tracking-widest text-muted">{{ __('Tagesfortschritt') }}</h2>
                    <span class="text-xs text-muted">
                        <span x-text="attendanceFmt">{{ $fmt($attendanceMinutes) }}</span>
                        / {{ $fmt($targetMinutes) }}
                        (<span x-text="progress">{{ $progress }}</span>%)
                        · {{ __('Saldo') }}:
                        <strong :class="balanceTextClass"
                                x-text="balanceFmt">{{ $fmt($balance) }}</strong>
                    </span>
                </div>
                <progress class="progress mt-2 w-full"
                          :class="balanceProgressClass"
                          :value="progress"
                          max="100"
                          value="{{ $progress }}"></progress>
            </x-card>

            {{-- Tagesabschluss: Bilanz (kompakt — Anwesenheit/Erfasst stehen bereits
                 als Kacheln) inkl. Pausen. --}}
            @include('time-approval.day._balance', ['compact' => true])

            @if ($byActivity->isNotEmpty())
                <x-card as="section">
                    <h2 class="font-['Space_Grotesk'] text-sm font-semibold">{{ __('Aufteilung nach Tätigkeit') }}</h2>
                    <ul class="mt-2 grid gap-2 text-sm sm:grid-cols-2 lg:grid-cols-4">
                        @foreach ($byActivity as $key => $info)
                            <li class="flex items-center justify-between gap-2 rounded-box bg-base-200/70 px-3 py-2">
                                <span>{{ \App\Enums\TimeEntry\TimeEntryActivityType::tryFrom((string) $key)?->label() ?? (string) $key }}</span>
                                <span class="tabular-nums text-base-content/70">{{ $fmt($info['minutes']) }} <span class="text-xs text-muted">({{ $info['count'] }})</span></span>
                            </li>
                        @endforeach
                    </ul>
                </x-card>
            @endif

            <x-card as="section" padding="p-0" class="shrink-0 overflow-hidden">
                <header class="flex items-center justify-between gap-2 border-b border-base-300 p-3">
                    <h2 class="font-['Space_Grotesk'] text-sm font-semibold">{{ __('Stempelungen') }}</h2>
                    <span class="text-xs text-muted">{{ $attendances->count() }}</span>
                </header>
                <x-table table-sort="client" bare>
                    <x-slot:head>
                        <tr>
                            <x-table.th sort type="string">{{ __('Beginn') }}</x-table.th>
                            <x-table.th sort type="string">{{ __('Ende') }}</x-table.th>
                            <x-table.th sort type="number" align="right">{{ __('Pause') }}</x-table.th>
                            <x-table.th sort type="duration" align="right">{{ __('attendance.intermediate.homeoffice') }}</x-table.th>
                            <x-table.th sort type="duration" align="right">{{ __('attendance.intermediate.errand') }}</x-table.th>
                            <x-table.th sort type="duration" align="right">{{ __('Dauer') }}</x-table.th>
                            <x-table.th sort type="string">{{ __('Status') }}</x-table.th>
                            <th class="w-16 text-right">{{ __('Aktion') }}</th>
                        </tr>
                    </x-slot:head>
                    @forelse ($attendances as $a)
                        <tr>
                            <td class="tabular-nums">{{ $a->started_at?->ftime() }}</td>
                            <td class="tabular-nums">{{ $a->ended_at?->ftime() ?? '—' }}</td>
                            <td class="text-right tabular-nums">{{ $a->break_minutes_total }}</td>
                            <td class="text-right tabular-nums" data-sort-value="{{ (int) $a->homeoffice_minutes }}">{{ $a->homeoffice_minutes > 0 ? $fmt((int) $a->homeoffice_minutes) : '—' }}</td>
                            <td class="text-right tabular-nums" data-sort-value="{{ (int) $a->errand_minutes }}">{{ $a->errand_minutes > 0 ? $fmt((int) $a->errand_minutes) : '—' }}</td>
                            <td class="text-right tabular-nums" data-sort-value="{{ (int) ($a->duration_minutes ?? 0) }}">{{ $fmt((int) ($a->duration_minutes ?? 0)) }}</td>
                            <td><x-status-badge :tone="$a->isOpen() ? 'success' : 'ghost'">{{ $a->statusLabel() }}</x-status-badge></td>
                            <td class="text-right whitespace-nowrap">
                                @can('create', \App\Models\Time\TimeCorrectionRequest::class)
                                    <x-icon-btn icon="edit_note" data-open-dialog="attendance-correct-{{ $a->sqid }}"
                                                :label="__('time-correction.attendance.action')" />
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <x-table.empty :colspan="8"
                                       icon="schedule"
                                       :title="__('Noch keine Stempelung')"
                                       :message="__('Für diesen Tag ist noch keine Stempelung erfasst.')" />
                    @endforelse
                </x-table>
            </x-card>
        </x-collapsible-section>

        {{-- Tagesabschluss: Korrekturanträge (Bilanz steht oben; Aktionen in der
             Toolbar; hier nur noch die zugehörigen Dialoge). --}}
        @include('time-approval.day._corrections')
        @include('time-approval.day._correction_dialog')
        @include('time-approval.day._reopen_dialog')

        {{-- Offline-fähige Dialoge (MVP-1594/1595): in der Seite statt nachgeladen. --}}
        @if (! $isFuture)
            @can(\App\Enums\User\Permission::TimesheetUpdate->value)
                @include('today._material_dialog')
            @endcan
        @endif
        @can('create', \App\Models\Time\TimeCorrectionRequest::class)
            @foreach ($attendances as $a)
                @include('today._attendance_correct_dialog', ['attendance' => $a])
            @endforeach
        @endcan
    </x-page-shell>
@endsection
