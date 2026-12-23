{{--
  Created on   : Sun May 03 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : show.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
@extends('layouts.app')
@section('title', $project->name . ' — ' . __('Projekt'))
@section('nav-title', $project->name)

@section('content')
<x-page-shell>

    <x-slot:toolbar>
        <x-page-toolbar :badge="$project->statusLabel()" :badge-tone="$project->statusTone()">
            @if ($project->description)
                <p class="max-w-prose">{{ $project->description }}</p>
            @endif
            <div class="mt-1 flex flex-wrap gap-3 text-xs text-muted">
                @if ($project->starts_on)
                    <span>{{ __('Start') }}: {{ $project->starts_on->fdate() }}</span>
                @endif
                @if ($project->ends_on)
                    <span>{{ __('Ende') }}: {{ $project->ends_on->fdate() }}</span>
                @endif
            </div>
            <x-slot:actions>
                @can('create', \App\Models\Protocol\Protocol::class)
                    <x-icon-btn icon="note_add" size="sm" data-entry-modal-trigger :href="route('protocols.create', ['subject_kind' => 'project', 'subject' => $project->sqid])" show-label>{{ __('protocol.title.create') }}</x-icon-btn>
                @endcan
                {{-- Tätigkeitsrecherche (Feature 153) im Projekt inkl. Unterprojekte. --}}
                <x-icon-btn icon="manage_search" size="sm" :href="route('search.index', ['project' => $project->sqid, 'focus' => 1])" show-label>{{ __('search.box.project_action') }}</x-icon-btn>
                {{-- Einstieg Feature 064: auch ohne Board sichtbar (Erst-Aktivierung liegt auf der Board-Seite). --}}
                @if (app(\App\Services\Licensing\FeatureFlagResolver::class)->isEnabled('module.agile_projects')
                    && \Illuminate\Support\Facades\Gate::allows(\App\Enums\User\Permission::AgileView->value))
                    <x-icon-btn icon="view_kanban" size="sm" :href="route('agile.board', $project)" show-label>{{ __('Projektboard') }}</x-icon-btn>
                @endif
                @can('update', $project)
                    <x-icon-btn icon="edit" size="sm"
                                data-entry-modal-trigger
                                :href="route('projects.edit', $project)"
                                show-label>{{ __('Bearbeiten') }}</x-icon-btn>
                @endcan
                @can('delete', $project)
                    <x-action-form :action="route('projects.destroy', $project)" method="DELETE"
                          :confirm="__('Verknüpfungen zu Einträgen werden gelöst.')"
                          :confirm-label="__('Löschen')"
                          data-confirm-title="{{ __('Projekt löschen') }}">
                        <x-icon-btn placement="danger" icon="delete" tone="error" size="sm" type="submit" show-label>{{ __('Löschen') }}</x-icon-btn>
                    </x-action-form>
                @endcan
            </x-slot:actions>
        </x-page-toolbar>
    </x-slot:toolbar>

    {{-- Phase 206: Kundenhinweise (Feature 213) --}}
    <x-party-notices :subject="$project" />

    @include('projects._tabs')

    <x-custom-fields-card :subject="$project" />

    {{-- Tabs --}}
    <div x-data="tabs({{ Js::from(request('tab', 'overview')) }})" data-tab-url-sync
         data-tab-allowed="overview,tasks,time,timesheets,diary,recurrence,billing"
         class="flex min-h-0 flex-col gap-4">
        {{-- sticky: bei langen Tab-Inhalten (z. B. große Zeiten-Tabelle) bleibt
             die Tab-Leiste beim Scrollen erreichbar; shrink-0 verhindert, dass
             der Flex-Container sie bei hohem Inhalt zusammenstaucht. --}}
        <div role="tablist" class="tabs tabs-box sticky top-0 z-20 w-full shrink-0 shadow-xs sm:w-auto">
            <button role="tab" @click="setTab('overview')" :class="tabClass('overview')" class="tab">
                {{ __('Übersicht') }}
            </button>
            <button role="tab" @click="setTab('tasks')" :class="tabClass('tasks')" class="tab">
                {{ __('Aufgaben') }}
                @php $openCount = ($taskStats->get('open') ?? 0) + ($taskStats->get('in_progress') ?? 0); @endphp
                @if ($openCount > 0)
                    <x-status-badge tone="primary" size="xs" class="ml-1">{{ $openCount }}</x-status-badge>
                @endif
            </button>
            <button role="tab" @click="setTab('time')" :class="tabClass('time')" class="tab">
                {{ __('Zeiterfassung') }}
            </button>
            <button role="tab" @click="setTab('timesheets')" :class="tabClass('timesheets')" class="tab">
                {{ __('Stundenzettel') }}
            </button>
            <button role="tab" @click="setTab('diary')" :class="tabClass('diary')" class="tab">
                {{ __('Aufträge') }}
                @if ($entries->total() > 0)
                    <x-status-badge tone="ghost" size="xs" class="ml-1">{{ $entries->total() }}</x-status-badge>
                @endif
            </button>
            <button role="tab" @click="setTab('timeline')" :class="tabClass('timeline')" class="tab">
                <x-icon name="timeline" class="text-base" />
                {{ __('Timeline') }}
            </button>
            <button role="tab" @click="setTab('recurrence')" :class="tabClass('recurrence')" class="tab">
                {{ __('Wiederkehr') }}
                @if ($recurrenceRules->isNotEmpty())
                    <x-status-badge tone="ghost" size="xs" class="ml-1">{{ $recurrenceRules->count() }}</x-status-badge>
                @endif
            </button>
            @can(\App\Enums\User\Permission::ProjectManageBilling->value)
                <button role="tab" @click="setTab('billing')" :class="tabClass('billing')" class="tab">
                    {{ __('Abrechnung') }}
                    @if ($billingRules->isNotEmpty())
                        <x-status-badge tone="ghost" size="xs" class="ml-1">{{ $billingRules->count() }}</x-status-badge>
                    @endif
                </button>
            @endcan
        </div>

        <div x-show="isTab('overview')" x-cloak>
            @include('projects._overview_tab')
        </div>
        <div x-show="isTab('tasks')" x-cloak>
            @include('projects._tasks_tab')
        </div>
        <div x-show="isTab('time')" x-cloak>
            @include('projects._time_tab')
        </div>
        <div x-show="isTab('timesheets')" x-cloak>
            @include('projects._timesheets_tab')
        </div>
        <div x-show="isTab('diary')" x-cloak>
            @include('projects._diary_tab')
        </div>
        <div x-show="isTab('timeline')" x-cloak>
            @include('projects._timeline_tab')
        </div>
        <div x-show="isTab('recurrence')" x-cloak>
            @include('projects._recurrence_tab')
        </div>
        @can(\App\Enums\User\Permission::ProjectManageBilling->value)
            <div x-show="isTab('billing')" x-cloak>
                @include('projects._billing_tab')
            </div>
        @endcan
    </div>
</x-page-shell>
@endsection
