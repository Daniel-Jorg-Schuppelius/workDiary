{{--
  Created on   : Sat Dec 19 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : index.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Routinen ohne Projekt (Feature 210). Variablen: $routines, $next (Regel-ID → nächster Termin), $descriptions (Regel-ID → Auswahl), $canConfigureStack. --}}

@extends('layouts.app')

@section('title', __('order_routines.title'))
@section('nav-title', __('order_routines.title'))
@include('partials.page-fill')

@section('content')
    <x-index-page overflow="clip" :subtitle="__('order_routines.subtitle')">
        <x-slot:actions>
            <x-icon-btn icon="add" tone="primary" size="sm" data-entry-modal-trigger :href="route('diary.routines.create')" show-label>{{ __('order_routines.new') }}</x-icon-btn>
            @if ($canConfigureStack)
                <x-icon-btn icon="tune" tone="outline" size="sm" data-entry-modal-trigger :href="route('diary.stack.settings.edit')" :label="__('order_routines.actions.settings')" />
            @endif
        </x-slot:actions>

        <x-table scroll="flex" :pinRows="true">
            <x-slot:head>
                <tr>
                    <th>{{ __('order_routines.columns.name') }}</th>
                    <th>{{ __('order_routines.columns.customers') }}</th>
                    <th>{{ __('order_routines.columns.rhythm') }}</th>
                    <th>{{ __('order_routines.columns.next') }}</th>
                    <th>{{ __('order_routines.columns.assignee') }}</th>
                    <th>{{ __('order_routines.columns.procedure') }}</th>
                    <th>{{ __('order_routines.columns.status') }}</th>
                    <th></th>
                </tr>
            </x-slot:head>
            @forelse ($routines as $routine)
                @php
                    /** @var \App\Models\Project\RecurrenceRule $routine */
                    $selection = $descriptions[$routine->id] ?? null;
                    $nextDate = $next[$routine->id] ?? null;
                    $fallback = $routine->assignedUser?->name;
                @endphp
                <tr @class(['hover', 'opacity-60' => ! $routine->is_active]) data-routine="{{ $routine->sqid }}">
                    <td>
                        <div class="font-medium">{{ $routine->name }}</div>
                        @if ($routine->entryType)
                            <div class="text-xs text-muted">{{ $routine->entryType->label }}</div>
                        @endif
                    </td>
                    <td>
                        @if ($selection !== null)
                            {{ $selection }}
                        @elseif ($routine->customer)
                            {{ __('order_routines.fixed_customer', ['name' => $routine->customer->name]) }}
                        @else
                            <span class="text-muted">{{ __('order_routines.no_customer') }}</span>
                        @endif
                    </td>
                    <td>{{ $routine->frequencyLabel() }}</td>
                    <td class="tabular-nums">{{ $nextDate?->fdate() ?? '—' }}</td>
                    <td>
                        @if ($selection !== null)
                            {{ $fallback !== null ? __('order_routines.assignee_responsibility', ['name' => $fallback]) : __('order_routines.assignee_responsibility_stack') }}
                        @else
                            {{ $fallback ?? __('order_routines.assignee_stack') }}
                        @endif
                    </td>
                    <td>{{ $routine->procedureTemplate?->displayName() ?? '—' }}</td>
                    <td>
                        @if ($routine->is_active)
                            <x-status-badge tone="success" size="sm">{{ __('order_routines.status.active') }}</x-status-badge>
                        @elseif ($routine->suggestion_key !== null && $routine->created_by === null)
                            <x-status-badge tone="info" size="sm">{{ __('order_routines.status.suggestion') }}</x-status-badge>
                        @else
                            <x-status-badge tone="ghost" size="sm">{{ __('order_routines.status.inactive') }}</x-status-badge>
                        @endif
                    </td>
                    <td class="text-right">
                        <div class="flex justify-end gap-1">
                            <x-icon-btn icon="group_search" tone="outline" size="xs" data-entry-modal-trigger :href="route('diary.routines.preview', $routine)" :label="__('order_routines.actions.preview')" />
                            <x-icon-btn icon="edit" tone="outline" size="xs" data-entry-modal-trigger :href="route('diary.routines.edit', $routine)" :label="__('order_routines.edit')" />
                            <x-action-form :action="route('diary.routines.destroy', $routine)" method="DELETE"
                                           :confirm="__('order_routines.actions.delete_confirm')" confirm-icon="delete" confirm-tone="error"
                                           :confirm-label="__('order_routines.actions.delete')">
                                <x-icon-btn icon="delete" tone="error" size="xs" type="submit" :label="__('order_routines.actions.delete')" />
                            </x-action-form>
                        </div>
                    </td>
                </tr>
            @empty
                <x-table.empty :colspan="8" icon="event_repeat" :title="__('order_routines.empty')" :message="__('order_routines.empty_hint')" />
            @endforelse
        </x-table>

        <x-pagination :paginator="$routines" standing />
    </x-index-page>
@endsection
