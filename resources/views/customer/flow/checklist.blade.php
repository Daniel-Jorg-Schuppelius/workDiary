{{--
  Created on   : Sat Dec 19 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : checklist.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Angeforderte Unterlagen (Feature 218, MVP-2073): „liegt vor“ / „fehlt noch“ je Auftrag, Upload je Position. Erwartet: $groups. --}}
@extends('customer.layout')

@section('content')
    <x-page-toolbar :title="__('portal_flow.checklist.title')" :subtitle="__('portal_flow.checklist.subtitle')" class="mb-4" />

    @error('files')<div role="alert" class="alert alert-error mb-4 text-sm">{{ $message }}</div>@enderror
    @error('files.*')<div role="alert" class="alert alert-error mb-4 text-sm">{{ $message }}</div>@enderror

    <div class="space-y-4">
        @forelse ($groups as $positions)
            <x-card :title="$positions->first()->diaryEntry?->title ?: __('portal_flow.checklist.order')">
                <ul class="divide-y divide-base-200">
                    @foreach ($positions as $position)
                        @php($received = $position->status === \App\Enums\Diary\DocumentRequestStatus::Received)
                        <li class="flex flex-wrap items-center gap-3 py-3 text-sm">
                            <x-icon :name="$received ? 'check_circle' : 'radio_button_unchecked'" @class(['text-success' => $received, 'text-warning' => ! $received]) />
                            <span class="font-medium">{{ $position->title }}</span>
                            @if ($position->note)<span class="text-xs text-muted">{{ $position->note }}</span>@endif
                            <x-status-badge size="xs" :tone="$received ? 'success' : 'warning'">{{ $received ? __('portal_flow.checklist.present') : __('portal_flow.checklist.missing') }}</x-status-badge>
                            @unless ($received)
                                <form method="POST" action="{{ route('customer.checklist.upload', $position) }}" enctype="multipart/form-data" class="ms-auto flex flex-wrap items-center gap-2">
                                    @csrf
                                    <label class="sr-only" for="upload-{{ $position->sqid }}">{{ __('portal_flow.checklist.files', ['title' => $position->title]) }}</label>
                                    <input id="upload-{{ $position->sqid }}" name="files[]" type="file" multiple required class="file-input file-input-sm file-input-bordered">
                                    <x-button type="submit" tone="primary" size="sm" icon="upload"><span>{{ __('portal_flow.checklist.upload') }}</span></x-button>
                                </form>
                            @endunless
                        </li>
                    @endforeach
                </ul>
                <p class="mt-2 text-xs text-muted">{{ __('portal_flow.checklist.limits', ['max' => \App\Http\Controllers\CustomerPortal\PortalChecklistController::MAX_FILES, 'mb' => \App\Services\Attachments\FileAttacher::maxMb()]) }}</p>
            </x-card>
        @empty
            <x-empty-state framed icon="checklist" :title="__('portal_flow.checklist.empty')" :message="__('portal_flow.checklist.empty_hint')" />
        @endforelse
    </div>
@endsection
