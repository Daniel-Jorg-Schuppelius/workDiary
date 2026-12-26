{{--
  Created on   : Wed Jun 03 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _entry_card.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{--
    Auftragsbuch-Eintragskarte — gemeinsame Darstellung für /diary und
    /duties?tab=diary. Erwartet:
      - $entry   : DiaryEntry
      - $filters : array (für Such-Highlight, optional)
--}}
@php($needle = trim((string) ($filters['q'] ?? '')))
<x-card as="article" class="grid gap-4 transition hover:border-primary/30 md:grid-cols-[minmax(0,1fr)_auto]">
    <div class="min-w-0">
        <div class="flex flex-wrap items-center gap-3 mb-3">
            {{-- Mehrfachauswahl „Zuständigkeit ändern“ (Feature 202, MVP-1648); nur in der Auftragsliste. --}}
            @if (($bulkAssign ?? false) && Gate::allows('update', $entry))
                <input type="checkbox" class="checkbox checkbox-sm" data-bulk-checkbox name="ids[]" value="{{ $entry->sqid }}"
                       aria-label="{{ __('delegation.reassign.select_entry', ['title' => \CommonToolkit\Helper\Data\StringHelper::truncate((string) $entry->content, 60)]) }}">
            @endif
            <x-status-badge :tone="$entry->status->tone()">{{ $entry->statusLabel() }}</x-status-badge>
            @php($dispatchStatus = app(\App\Services\Dispatch\DispatchStatusResolver::class)->resolve($entry))
            @if ($dispatchStatus !== \App\Enums\Diary\DispatchStatus::Unplanned)
                <x-status-badge :tone="$dispatchStatus->tone()" outline>{{ $dispatchStatus->label() }}</x-status-badge>
            @endif
            @if ($entry->mode && $entry->mode !== \App\Enums\Diary\Mode::Fixed)
                <x-status-badge tone="ghost" outline>{{ $entry->modeLabel() }}</x-status-badge>
            @endif
            @if ($entry->location_mode === \App\Enums\Diary\LocationMode::Remote)
                <x-status-badge tone="ghost" outline>{{ __('Remote') }}</x-status-badge>
            @elseif ($entry->location_mode === \App\Enums\Diary\LocationMode::Hybrid)
                <x-status-badge tone="ghost" outline>{{ __('Hybrid') }}</x-status-badge>
            @endif
            @if ($entry->period_key)
                {{-- Periode (Feature 198) --}}
                <x-status-badge tone="info" outline :title="__('diary.period.label')">{{ $entry->period_key->label() }}</x-status-badge>
            @endif
            @if ($entry->is_archived)
                <x-status-badge tone="neutral">{{ __('Archiviert') }}</x-status-badge>
            @endif
            {{-- Phase 206: Unterlagen/Parken (Features 210/211) — Ampel, Parkvermerk, Warten auf den Kunden. --}}
            @if ($entry->readiness !== null)
                <x-status-badge :tone="$entry->readiness->tone()" :icon="$entry->readiness->icon()" outline :title="__('order_flow.filter.readiness')">{{ $entry->readiness->label() }}</x-status-badge>
            @endif
            @if ($entry->park_reason !== null)
                <x-status-badge :tone="$entry->isParkedAway() ? 'neutral' : 'warning'" icon="local_parking" outline :title="$entry->park_reason->label()">{{ $entry->isParkedAway() ? __('order_flow.park.badge') : __('order_flow.park.due') }}</x-status-badge>
            @endif
            @if ($entry->waiting_since !== null)
                <x-status-badge tone="info" icon="hourglass_top" outline>{{ __('order_flow.waiting.badge') }}</x-status-badge>
            @endif
            <span class="text-sm text-base-content/70">{{ $entry->user?->name ?? '—' }}</span>
        </div>
        {{-- Titel und Text sieht jeder in der Liste; den Kunden nur, wer den Auftrag öffnen darf (MVP-1968). --}}
        <h3 class="text-base font-semibold text-base-content wrap-break-word"><span class="font-normal text-muted tabular-nums">#{{ $entry->id }}</span> <x-highlight :text="$entry->title" :needle="$needle" /></h3>
        <p class="text-base leading-relaxed text-base-content wrap-break-word"><x-highlight :text="\CommonToolkit\Helper\Data\StringHelper::truncate((string) $entry->content, 240)" :needle="$needle" /></p>
        @if ($entry->tags->isNotEmpty())
            <div class="mt-2 flex flex-wrap gap-1">
                @foreach ($entry->tags as $tag)
                    <x-status-badge tone="plain" outline :style="$tag->color ? 'border-color: '.$tag->color.'; color: '.$tag->color.';' : null">#{{ $tag->displayName() }}</x-status-badge>
                @endforeach
            </div>
        @endif
        <div class="mt-3 flex flex-wrap gap-x-5 gap-y-1 text-sm text-base-content/65">
            @if ($entry->customer !== null && Gate::allows('view', $entry))
                <span class="inline-flex min-w-0 items-center gap-1"><x-icon name="apartment" class="text-sm" /><span class="min-w-0 wrap-break-word"><x-highlight :text="$entry->customer->name" :needle="$needle" /></span></span>
            @endif
            @switch($entry->mode)
                @case(\App\Enums\Diary\Mode::Deadline)
                    @if ($entry->due_date)<span>{{ __('Fällig bis') }} {{ $entry->due_date->fdate() }}</span>@endif
                    @break
                @case(\App\Enums\Diary\Mode::Window)
                    @if ($entry->window_start_date)<span>{{ __('Fenster') }} {{ $entry->window_start_date->fdate() }}@if ($entry->window_end_date) – {{ $entry->window_end_date->fdate() }}@endif</span>@endif
                    @break
                @case(\App\Enums\Diary\Mode::Backlog)
                    <span>{{ __('Backlog — kein Datum') }}</span>
                    @break
                @default
                    @if ($entry->start_at)<span class="{{ $entry->start_at->orgTz()->isSunday() ? 'text-error font-semibold' : '' }}">{{ __('Von') }} {{ $entry->start_at->fdatetime() }}</span>@endif
                    @if ($entry->end_at)<span class="{{ $entry->end_at->orgTz()->isSunday() ? 'text-error font-semibold' : '' }}">{{ __('Bis') }} {{ $entry->end_at->fdatetime() }}</span>@endif
            @endswitch
            <span>{{ __('Erstellt') }} {{ $entry->created_at->diffForHumans() }}</span>
        </div>
        <x-custom-field-summary class="mt-2" :columns="$customColumns ?? []" :model="$entry" />
    </div>
    <div class="flex flex-col gap-2 md:items-end md:justify-between">
        {{-- Team-Sicht: fremde Aufträge stehen in der Liste, öffnen darf sie nur, wer sie sehen darf. --}}
        @can('view', $entry)
            <x-icon-btn icon="visibility" tone="outline" size="sm"
                        data-entry-modal-trigger
                        :href="route('diary.show', $entry)"
                        class="btn-primary"
                        show-label>{{ __('Details') }}</x-icon-btn>
        @endcan
        @can('update', $entry)
            <x-icon-btn icon="edit" size="sm"
                        data-entry-modal-trigger
                        :href="route('diary.edit', $entry)"
                        show-label>{{ __('Bearbeiten') }}</x-icon-btn>
        @endcan
    </div>
</x-card>
