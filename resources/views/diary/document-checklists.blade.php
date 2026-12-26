{{--
  Created on   : Sat Dec 19 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : document-checklists.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}

{{-- Datenblatt der erwarteten Unterlagen (Feature 211, MVP-2049). Variablen: $customer (oder null = Vorlagen), $rows, $canManage, $entryTypes, $productGroups, $templateCount. --}}

@extends('layouts.app')

@section('title', __('order_flow.checklist.title'))
@section('nav-title', __('order_flow.checklist.title'))
@include('partials.page-fill')

@section('content')
<x-index-page overflow="clip" :subtitle="$customer !== null ? __('order_flow.checklist.subtitle_customer', ['customer' => $customer->name]) : __('order_flow.checklist.subtitle_templates')">
    <div class="flex flex-wrap items-center justify-end gap-2">
        @if ($canManage)
            <x-icon-btn type="button" icon="add" size="sm" tone="primary" show-label data-open-dialog="expectation-new">{{ __('order_flow.checklist.add') }}</x-icon-btn>
        @endif
        @if ($customer !== null && $canManage)
            <x-icon-btn icon="list_alt" size="sm" tone="outline" show-label :href="route('diary.document-checklists.index')">{{ __('order_flow.checklist.templates') }}</x-icon-btn>
        @endif
        <x-help-button topic="diary-entries.edit" />
    </div>
    @if ($customer !== null && $rows->isEmpty() && $templateCount > 0)
        <p class="text-sm text-muted">{{ trans_choice('order_flow.checklist.uses_templates', $templateCount, ['count' => $templateCount]) }}</p>
    @endif

    @if ($rows->isEmpty())
        <x-empty-state framed icon="checklist" :title="__('order_flow.checklist.empty_title')" :message="__('order_flow.checklist.empty_message')" />
    @else
        <x-table scroll="flex" :pinRows="true">
            <x-slot:head>
                <tr>
                    <th>{{ __('order_flow.checklist.column.service') }}</th>
                    <th>{{ __('order_flow.checklist.column.title') }}</th>
                    <th>{{ __('order_flow.checklist.column.period') }}</th>
                    <th>{{ __('order_flow.checklist.column.state') }}</th>
                    <th class="text-right">{{ __('order_flow.checklist.column.actions') }}</th>
                </tr>
            </x-slot:head>
            @foreach ($rows as $row)
                <tr class="hover">
                    <td class="text-sm">
                        {{ $row->entryType?->label ?? '—' }}
                        @if ($row->product_group_code !== null)
                            <div class="text-xs text-muted">{{ $productGroups->firstWhere('code', $row->product_group_code)?->label ?? $row->product_group_code }}</div>
                        @endif
                    </td>
                    <td>
                        <span class="font-medium">{{ $row->title }}</span>
                        @if ($row->is_important)
                            <x-status-badge size="xs" tone="error" outline icon="priority_high">{{ __('order_flow.position.important') }}</x-status-badge>
                        @endif
                        @if ($row->note)
                            <div class="text-xs text-muted">{{ $row->note }}</div>
                        @endif
                    </td>
                    <td class="whitespace-nowrap text-sm">{{ $row->period_kind?->label() ?? __('order_flow.checklist.every_order') }}</td>
                    <td class="whitespace-nowrap text-sm">
                        <x-status-badge size="xs" :tone="$row->is_active ? 'success' : 'ghost'">{{ $row->is_active ? __('order_flow.checklist.active') : __('order_flow.checklist.inactive') }}</x-status-badge>
                    </td>
                    <td class="whitespace-nowrap text-right">
                        @if ($canManage)
                            <x-icon-btn type="button" icon="edit" size="xs" :label="__('order_flow.checklist.edit')" data-open-dialog="expectation-{{ $row->sqid }}" />
                            <x-action-form :action="route('diary.document-checklists.destroy', $row)" method="DELETE" class="inline"
                                           :confirm="__('order_flow.confirm.remove_expectation')" confirm-icon="delete" confirm-tone="error"
                                           :confirm-label="__('order_flow.checklist.remove')">
                                <x-icon-btn type="submit" icon="delete" size="xs" tone="error" :label="__('order_flow.checklist.remove')" />
                            </x-action-form>
                        @endif
                    </td>
                </tr>
            @endforeach
        </x-table>
    @endif
</x-index-page>

@if ($canManage)
    @include('diary.flow._expectation_dialog', ['dialogId' => 'expectation-new', 'row' => null])
    @foreach ($rows as $row)
        @include('diary.flow._expectation_dialog', ['dialogId' => 'expectation-' . $row->sqid, 'row' => $row])
    @endforeach
@endif
@endsection
