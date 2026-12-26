{{--
  Created on   : Wed Apr 29 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : show.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
@extends('layouts.app')
@section('title', \CommonToolkit\Helper\Data\StringHelper::truncate($diary->content, 60) . ' — WorkDiary')
@section('nav-title', __('Eintrag') . ' #' . $diary->id)

@section('content')
    <x-page-shell>
        <div class="flex items-center justify-end gap-2">
            <x-icon-btn icon="folder_open" tone="outline" size="sm" show-label
                        :href="route('diary.case-file', $diary)">{{ __('timeline.action.case_file') }}</x-icon-btn>
            @can('create', \App\Models\Protocol\Protocol::class)
                <x-icon-btn icon="note_add" size="sm" data-entry-modal-trigger :href="route('protocols.create', ['subject_kind' => 'diary', 'subject' => $diary->sqid])" show-label>{{ __('protocol.title.create') }}</x-icon-btn>
            @endcan
            <x-help-button topic="diary-entries.edit" :label="__('Hilfe zu Auftrag')" />
            <x-help-button topic="protocols.create" :label="__('Hilfe zu Protokoll')" />
            <x-help-button topic="procedures.run" :label="__('Hilfe zu Prozedur')" />
        </div>
        <x-card padding="p-0" class="min-h-0 flex-1 overflow-hidden">
            <div class="h-full overflow-auto p-6 md:p-8 space-y-6">
                {{-- Phase 206: Kundenhinweise (Feature 213) --}}
                <x-party-notices :subject="$diary" />
                <x-since-last-visit :subject="$diary" />
                @include('diary._show_body', ['isDialog' => false])
                {{-- Phase 206: Fragen und Übergabe (MVP-2057) --}}
                <x-work-questions :subject="$diary" />
                @include('diary._dispatch_panel')
                @include('external-participants._panel', ['subject' => $diary, 'externalType' => 'diary'])
                @includeWhen(isset($procedureRuns), 'diary._procedure_panel')
                @include('takeoffs._carrier_panel', ['carrierType' => 'diary', 'carrier' => $diary])
                @include('chat._subject_panel', ['subjectType' => 'diary', 'subject' => $diary])
                @include('diary._timeline_panel')
                @include('diary._service_tickets_panel')
                <div class="text-center">
                    <x-icon-btn icon="arrow_back" size="sm" :href="route('diary.index')" show-label>{{ __('Zurück zur Liste') }}</x-icon-btn>
                </div>
            </div>
        </x-card>
    </x-page-shell>
@endsection
