{{--
  Created on   : Sun Nov 29 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : index.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Leistungsvorlagen der Organisation (Feature 199). Variablen: $templates, $usage (Vorlagen-ID → Einträge im Leistungsumfang), $productGroups (Code → Klassifikation). --}}

@extends('layouts.app')

@section('title', __('service_plan.templates.title'))
@section('nav-title', __('service_plan.templates.title'))
@include('partials.page-fill')

@section('content')
    <x-index-page overflow="clip" :subtitle="__('service_plan.templates.subtitle')" back-route="service-plan.index" :back-label="__('service_plan.title')">
        <x-slot:actions>
            <x-icon-btn icon="add" tone="primary" size="sm" data-entry-modal-trigger :href="route('service-plan.templates.create')" show-label>{{ __('service_plan.templates.add') }}</x-icon-btn>
        </x-slot:actions>

        <x-table scroll="flex" :pinRows="true">
            <x-slot:head>
                <tr>
                    <th>{{ __('service_plan.templates.field.label') }}</th>
                    <th>{{ __('service_plan.column.service') }}</th>
                    <th>{{ __('service_plan.templates.field.period_kind') }}</th>
                    <th>{{ __('service_plan.column.mandatory') }}</th>
                    <th class="text-right">{{ __('service_plan.templates.field.sort') }}</th>
                    <th class="text-right">{{ __('service_plan.templates.column.usage') }}</th>
                    <th>{{ __('service_plan.templates.field.active') }}</th>
                    <th></th>
                </tr>
            </x-slot:head>
            @forelse ($templates as $template)
                @php($used = (int) ($usage[$template->id] ?? 0))
                <tr @class(['hover', 'opacity-60' => ! $template->is_active]) data-service-template="{{ $template->sqid }}">
                    <td class="font-medium">{{ $template->displayLabel() }}</td>
                    <td>
                        {{ $template->entryType?->label ?? __('service_plan.unknown_service') }}@if ($template->product_group_code !== null) · {{ $productGroups->get($template->product_group_code)?->displayLabel() ?? $template->product_group_code }}@endif
                    </td>
                    <td>{{ $template->period_kind->label() }}</td>
                    <td>{{ $template->is_mandatory ? __('service_plan.mandatory') : __('service_plan.optional') }}</td>
                    <td class="text-right tabular-nums">{{ $template->sort }}</td>
                    <td class="text-right tabular-nums">{{ $used }}</td>
                    <td><x-status-badge :tone="$template->is_active ? 'success' : 'ghost'" size="sm">{{ $template->is_active ? __('service_plan.yes') : __('service_plan.no') }}</x-status-badge></td>
                    <td class="text-right">
                        <div class="flex justify-end gap-1">
                            <x-action-form :action="route('service-plan.templates.update', $template)" method="PUT">
                                <input type="hidden" name="is_active" value="{{ $template->is_active ? 0 : 1 }}">
                                <x-icon-btn :icon="$template->is_active ? 'toggle_on' : 'toggle_off'" tone="outline" size="xs" type="submit"
                                            :label="$template->is_active ? __('service_plan.templates.deactivate') : __('service_plan.templates.activate')" />
                            </x-action-form>
                            <x-icon-btn icon="edit" tone="outline" size="xs" data-entry-modal-trigger :href="route('service-plan.templates.edit', $template)" :label="__('service_plan.templates.edit')" />
                            @if ($used === 0)
                                <x-action-form :action="route('service-plan.templates.destroy', $template)" method="DELETE"
                                               :confirm="__('service_plan.templates.delete_confirm', ['name' => $template->displayLabel()])" confirm-icon="delete" confirm-tone="error"
                                               :confirm-label="__('service_plan.templates.delete')">
                                    <x-icon-btn icon="delete" tone="error" size="xs" type="submit" :label="__('service_plan.templates.delete')" />
                                </x-action-form>
                            @endif
                        </div>
                    </td>
                </tr>
            @empty
                <x-table.empty :colspan="8" icon="calendar_view_month" :title="__('service_plan.templates.empty_title')" :message="__('service_plan.templates.empty')" />
            @endforelse
        </x-table>

        <x-pagination :paginator="$templates" standing />
    </x-index-page>
@endsection
