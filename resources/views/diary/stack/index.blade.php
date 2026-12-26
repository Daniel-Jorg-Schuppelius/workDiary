{{--
  Created on   : Sat Dec 19 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : index.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Stapel „Zu vergeben“ (Feature 212). Variablen: $entries, $counts, $teams, $entryTypes, $teamId, $entryTypeId, $readyOnly, $filterParams, $canConfigure. --}}

@extends('layouts.app')

@section('title', __('order_stack.title'))
@section('nav-title', __('order_stack.title'))
@include('partials.page-fill')

@section('content')
<x-index-page overflow="clip" :subtitle="__('order_stack.subtitle')">
    <x-slot:actions>
        <x-action-form :action="route('diary.stack.take')">
            @foreach ($filterParams as $name => $value)
                <input type="hidden" name="{{ $name }}" value="{{ $value }}">
            @endforeach
            <x-icon-btn icon="move_to_inbox" tone="primary" size="sm" type="submit" show-label>{{ __('order_stack.take') }}</x-icon-btn>
        </x-action-form>
        @if ($canConfigure)
            <x-icon-btn icon="tune" tone="outline" size="sm" data-entry-modal-trigger :href="route('diary.stack.settings.edit')" :label="__('order_stack.settings.open')" />
        @endif
        <x-help-button topic="diary-entries.create" />
    </x-slot:actions>

    <x-filter-bar :action="route('diary.stack.index')" :reset="$filterParams !== [] || $readyOnly ? route('diary.stack.index') : null">
        @if ($teams->isNotEmpty())
            <select name="team" class="select select-sm select-bordered w-48 shrink-0" aria-label="{{ __('order_stack.filter.team') }}">
                <option value="">{{ __('order_stack.filter.all_teams') }}</option>
                @foreach ($teams as $team)
                    <option value="{{ $team->sqid }}" @selected($teamId === (int) $team->id)>{{ $team->name }}</option>
                @endforeach
            </select>
        @endif
        <select name="entry_type" class="select select-sm select-bordered w-48 shrink-0" aria-label="{{ __('order_stack.filter.entry_type') }}">
            <option value="">{{ __('order_stack.filter.all_types') }}</option>
            @foreach ($entryTypes as $type)
                <option value="{{ $type->sqid }}" @selected($entryTypeId === (int) $type->id)>{{ $type->label }}</option>
            @endforeach
        </select>
        @if ($readyOnly)
            <input type="hidden" name="readiness" value="ready">
        @endif
    </x-filter-bar>

    <div class="flex-none grid gap-3 sm:grid-cols-2">
        <x-kpi-tile :label="__('order_stack.kpi.total')" :value="$counts['total']" tone="primary"
                    :href="route('diary.stack.index', $filterParams)" :active="! $readyOnly" />
        <x-kpi-tile :label="__('order_stack.kpi.ready')" :value="$counts['ready']" tone="success"
                    :href="route('diary.stack.index', [...$filterParams, 'readiness' => 'ready'])" :active="$readyOnly" />
    </div>

    <x-table scroll="flex" :pinRows="true">
        <x-slot:head>
            <tr>
                <th>{{ __('order_stack.columns.order') }}</th>
                <th>{{ __('order_stack.columns.deadline') }}</th>
                <th>{{ __('order_stack.columns.readiness') }}</th>
                <th>{{ __('order_stack.columns.created') }}</th>
            </tr>
        </x-slot:head>
        @forelse ($entries as $entry)
            @php($deadline = $entry->due_date ?? $entry->window_end_date)
            <tr class="hover" data-stack-entry="{{ $entry->sqid }}">
                <td>
                    <x-order-link :entry="$entry" link-class="link link-hover font-medium">{{ $entry->title ?? __('order_stack.untitled') }}</x-order-link>
                    <div class="text-xs text-muted">{{ implode(' · ', array_filter([$entry->customer?->name, $entry->entryType?->label])) }}</div>
                </td>
                <td class="whitespace-nowrap text-sm tabular-nums {{ \App\Support\Tz::isDayOver($deadline) ? 'text-error font-semibold' : '' }}">{{ $deadline?->fdate() ?? '—' }}</td>
                <td class="whitespace-nowrap">
                    @if ($entry->readiness !== null)
                        <x-status-badge :tone="$entry->readiness->tone()" size="sm">{{ $entry->readiness->label() }}</x-status-badge>
                    @else
                        <span class="text-sm text-muted">{{ __('order_stack.readiness_none') }}</span>
                    @endif
                </td>
                <td class="whitespace-nowrap text-sm tabular-nums">{{ $entry->created_at?->orgTz()->fdate() ?? '—' }}</td>
            </tr>
        @empty
            <x-table.empty :colspan="4" icon="move_to_inbox" :title="__('order_stack.empty_title')" :message="__('order_stack.empty_message')" />
        @endforelse
    </x-table>

    <x-pagination :paginator="$entries" standing />
</x-index-page>
@endsection
