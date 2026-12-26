{{--
  Created on   : Sat Dec 19 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : waiting.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}

{{-- Wartet auf Kunde (Feature 211, MVP-2050/2051). Variablen: $rows (WaitingForCustomer::rows), $settled, $filters, $reminderAfterDays, $canConfigure. --}}

@extends('layouts.app')

@section('title', __('order_flow.waiting.title'))
@section('nav-title', __('order_flow.waiting.title'))
@include('partials.page-fill')

@section('content')
@php($perCustomer = $rows->groupBy(fn ($row) => (int) $row['entry']->customer_id)->map->count())
<x-index-page overflow="clip" :subtitle="__('order_flow.waiting.subtitle', ['days' => $reminderAfterDays])">
    <div class="flex flex-wrap items-center justify-end gap-2">
        <x-icon-btn icon="person" size="sm" :tone="$filters['mine'] ? 'primary' : 'outline'" show-label
                    :href="\App\Services\UI\DateRangeContext::keep(route('diary.waiting', array_filter(['customer' => $filters['customer'], 'mine' => $filters['mine'] ? null : 1])))">{{ __('order_flow.waiting.mine') }}</x-icon-btn>
        @if ($canConfigure)
            <x-icon-btn icon="checklist" size="sm" tone="outline" :href="route('diary.document-checklists.index', array_filter(['customer' => $filters['customer']]))" show-label>{{ __('order_flow.checklist.title') }}</x-icon-btn>
            <x-icon-btn icon="settings" size="sm" tone="outline" data-entry-modal-trigger :href="route('diary.waiting.settings.edit')" show-label>{{ __('order_flow.settings.title') }}</x-icon-btn>
        @endif
        <x-help-button topic="diary-entries.edit" />
    </div>
    @error('remind')<p class="text-sm text-error">{{ $message }}</p>@enderror

    {{-- Erledigtes im Zeitraum, vor der Liste: die Tabelle füllt die restliche Höhe. --}}
    @if ($settled->isNotEmpty())
        <x-collapsible-section class="flex-none" :title="__('order_flow.waiting.settled_title')" icon="inventory" :count="$settled->count()" key="diary-waiting-settled">
            <ul class="divide-y divide-base-300">
                @foreach ($settled as $entry)
                    <li class="flex flex-wrap items-center justify-between gap-2 py-2 text-sm">
                        <x-order-link :entry="$entry" link-class="link link-hover font-medium">{{ $entry->title ?: '#' . $entry->id }}</x-order-link>
                        <span class="text-xs text-muted">{{ $entry->customer?->name ?? '—' }}</span>
                    </li>
                @endforeach
            </ul>
        </x-collapsible-section>
    @endif

    @if ($rows->isEmpty())
        <x-empty-state framed icon="hourglass_empty" :title="__('order_flow.waiting.empty_title')" :message="__('order_flow.waiting.empty_message')" />
    @else
        <x-table scroll="flex" :pinRows="true">
            <x-slot:head>
                <tr>
                    <th>{{ __('order_flow.waiting.column.customer') }}</th>
                    <th>{{ __('order_flow.waiting.column.order') }}</th>
                    <th>{{ __('order_flow.waiting.column.missing') }}</th>
                    <th class="text-right">{{ __('order_flow.waiting.column.since') }}</th>
                    <th>{{ __('order_flow.waiting.column.last_reminder') }}</th>
                    <th>{{ __('order_flow.waiting.column.assignee') }}</th>
                    <th class="text-right">{{ __('order_flow.waiting.column.actions') }}</th>
                </tr>
            </x-slot:head>
            @foreach ($rows as $row)
                @php($entry = $row['entry'])
                <tr class="hover">
                    <td class="text-sm">{{ $entry->customer?->name ?? '—' }}</td>
                    <td>
                        <x-order-link :entry="$entry" link-class="link link-hover font-medium">{{ $entry->title ?: '#' . $entry->id }}</x-order-link>
                        @if ($row['answered'])
                            <div><x-order-link :entry="$entry" link-class="badge badge-success badge-sm whitespace-nowrap">{{ __('order_flow.waiting.answered') }}</x-order-link></div>
                        @endif
                    </td>
                    <td class="text-sm">{{ $row['missing'] !== [] ? implode(', ', $row['missing']) : '—' }}</td>
                    <td class="whitespace-nowrap text-right text-sm tabular-nums">{{ $row['days'] !== null ? trans_choice('order_flow.waiting.days', $row['days'], ['count' => $row['days']]) : '—' }}</td>
                    <td class="whitespace-nowrap text-sm">
                        {{ $row['last_reminder_at']?->fdatetime() ?? '—' }}
                        @if ($row['reminder_count'] > 0)
                            <div class="text-xs text-muted">{{ trans_choice('order_flow.waiting.reminder_count', $row['reminder_count'], ['count' => $row['reminder_count']]) }}</div>
                        @endif
                    </td>
                    <td class="whitespace-nowrap text-sm">{{ $entry->assignedUser?->name ?? $entry->user?->name ?? '—' }}</td>
                    <td class="whitespace-nowrap text-right">
                        @if ($entry->customer_id !== null)
                            @can('pause', $entry)
                                <x-icon-btn icon="notifications" size="xs" tone="outline" show-label data-entry-modal-trigger
                                            :href="route('diary.waiting.remind-dialog', ['customer' => $entry->customer?->sqid, 'orders' => [$entry->sqid]])">{{ __('order_flow.action.remind') }}</x-icon-btn>
                                @if (($perCustomer[(int) $entry->customer_id] ?? 0) > 1)
                                    <x-icon-btn icon="notifications_active" size="xs" tone="outline" show-label data-entry-modal-trigger
                                                :href="route('diary.waiting.remind-dialog', ['customer' => $entry->customer?->sqid])">{{ trans_choice('order_flow.action.remind_all', $perCustomer[(int) $entry->customer_id], ['count' => $perCustomer[(int) $entry->customer_id]]) }}</x-icon-btn>
                                @endif
                            @endcan
                        @endif
                    </td>
                </tr>
            @endforeach
        </x-table>
    @endif

</x-index-page>
@endsection
