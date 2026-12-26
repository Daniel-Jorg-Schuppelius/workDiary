{{--
  Created on   : Sat Dec 19 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : show.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}

{{-- Übergabezettel einer Vertretung (Feature 202, MVP-2056). Variablen: $delegation, $scope (HandoverScope),
     $sections (Abschnitte mit Zeilen und verborgenen), $notes (alias:id → WorkDelegationNote), $canWriteNotes, $today. --}}

@extends('layouts.app')

@section('title', __('handover.title'))
@section('nav-title', __('handover.title'))

@section('content')
@php
    $hsPeriod = $delegation->valid_from->fdate() . ' – ' . ($delegation->valid_until?->fdate() ?? __('handover.open_end', ['date' => $scope->until->fdate()]));
@endphp
<x-index-page :subtitle="__('handover.subtitle', ['represented' => $delegation->represented?->name ?? '—', 'deputy' => $delegation->deputy?->name ?? '—', 'period' => $hsPeriod])"
              back-route="delegations.index" :back-label="__('delegation.title')">
    <x-slot:actions>
        <x-icon-btn icon="picture_as_pdf" size="sm" :href="route('delegations.sheet.pdf', $delegation)" show-label>{{ __('handover.pdf') }}</x-icon-btn>
    </x-slot:actions>

    <p class="text-sm text-muted">{{ __('handover.intro') }}</p>

    <div class="flex flex-col gap-4" data-handover-sheet>
        @foreach ($sections as $section)
            <x-card as="section" :id="'handover-' . $section['key']" :title="$section['label']" :icon="$section['icon']" :count="count($section['rows'])" data-handover-section="{{ $section['key'] }}">
                @if ($section['rows'] === [])
                    <p class="text-sm text-muted">{{ __('handover.empty_section') }}</p>
                @else
                    <ul class="divide-y divide-base-200">
                        @foreach ($section['rows'] as $row)
                            @php($hsNote = $row->subject !== null ? ($notes[\App\Services\Delegation\Handover\HandoverSheet::noteKey($row->subject)] ?? null) : null)
                            <li class="flex flex-wrap items-start justify-between gap-x-4 gap-y-1 py-2" data-handover-row>
                                <div class="min-w-0 flex-1">
                                    <p class="font-medium wrap-break-word">
                                        @if ($row->url !== null)
                                            <a href="{{ $row->url }}" class="link link-hover">{{ $row->title }}</a>
                                        @else
                                            {{ $row->title }}
                                        @endif
                                        @if ($row->statusLabel !== null)
                                            <x-status-badge size="sm" :tone="$row->statusTone" class="ml-1 align-middle">{{ $row->statusLabel }}</x-status-badge>
                                        @endif
                                    </p>
                                    @if ($row->context !== null || $row->due !== null)
                                        <p class="text-xs text-muted">
                                            {{ $row->context }}@if ($row->context !== null && $row->due !== null) · @endif
                                            @if ($row->due !== null)
                                                <span @class(['text-error font-medium' => $row->due->lessThan($today)])>{{ __('handover.column.due') }}: {{ $row->due->fdate() }}</span>
                                            @endif
                                        </p>
                                    @endif
                                    @if ($row->detail !== null)
                                        <p class="mt-0.5 whitespace-pre-line text-sm wrap-break-word text-base-content/80">{{ $row->detail }}</p>
                                    @endif
                                    @if ($hsNote !== null)
                                        <div class="mt-1 rounded-box border border-warning/40 bg-warning/10 px-2 py-1 text-sm" data-handover-note>
                                            <span class="font-medium">{{ __('handover.note.label') }}:</span>
                                            <span class="whitespace-pre-line wrap-break-word">{{ $hsNote->note }}</span>
                                            <span class="block text-xs text-muted">{{ __('handover.note.by', ['name' => $hsNote->author?->name ?? '—', 'date' => $hsNote->updated_at?->orgTz()->fdate() ?? '—']) }}</span>
                                        </div>
                                    @endif
                                </div>
                                @if ($canWriteNotes && $row->subject !== null)
                                    <x-icon-btn :icon="$hsNote !== null ? 'edit_note' : 'note_add'" size="xs"
                                                data-entry-modal-trigger
                                                :href="route('delegations.sheet.note.edit', [$delegation, 'subject' => \App\Services\Delegation\Handover\HandoverSheet::reference($row->subject), 'dialog' => 1])"
                                                :label="$hsNote !== null ? __('handover.note.edit') : __('handover.note.add')" />
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
                @if ($section['hidden'] > 0)
                    <p class="mt-2 text-xs text-muted" data-handover-hidden>{{ trans_choice('handover.hidden', $section['hidden'], ['count' => $section['hidden']]) }}</p>
                @endif
            </x-card>
        @endforeach
    </div>
</x-index-page>
@endsection
