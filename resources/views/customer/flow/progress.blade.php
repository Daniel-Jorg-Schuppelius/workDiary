{{--
  Created on   : Sat Dec 19 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : progress.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- „Wo steht meine Sache?“ (Feature 218, MVP-2072): Stufenbalken je Auftrag; nur Titel, Stufen und Ansprechpartner. Erwartet: $rows. --}}
@extends('customer.layout')

@section('content')
    <x-page-toolbar :title="__('portal_flow.progress.title')" :subtitle="__('portal_flow.progress.subtitle')" class="mb-4" />

    <div class="space-y-3">
        @forelse ($rows as $row)
            <x-card>
                <div class="mb-3 flex flex-wrap items-center gap-2">
                    <span class="font-medium">{{ $row['title'] }}</span>
                    {{-- Stufe statt internem Status (Feature 218). --}}
                    @if ($row['current'] !== null)
                        <x-status-badge size="xs" :tone="$row['closed'] ? 'success' : 'info'">{{ $row['stages'][$row['current']] }}</x-status-badge>
                    @endif
                    @if ($row['contact'] !== null)
                        <span class="ms-auto text-xs text-muted">{{ __('portal_flow.progress.contact', ['name' => $row['contact']]) }}</span>
                    @endif
                </div>
                <ol class="steps steps-horizontal w-full text-xs" aria-label="{{ __('portal_flow.progress.stages') }}">
                    @foreach ($row['stages'] as $index => $label)
                        <li class="step {{ $row['current'] !== null && $index <= $row['current'] ? 'step-primary' : '' }}"
                            @if ($row['current'] === $index) aria-current="step" @endif>{{ $label }}</li>
                    @endforeach
                </ol>
            </x-card>
        @empty
            <x-empty-state framed icon="timeline" :title="__('portal_flow.progress.empty')" :message="__('portal_flow.progress.empty_hint')" />
        @endforelse
    </div>
@endsection
