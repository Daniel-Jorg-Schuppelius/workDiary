{{--
  Created on   : Mon Jun 01 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : index.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
@extends('layouts.app')
@section('title', __('Lieferanten') . ' — ' . config('app.name', 'WorkDiary'))
@section('nav-title', __('Lieferanten'))
@include('partials.page-fill')

@php
    /** @var \Illuminate\Pagination\LengthAwarePaginator $suppliers */
    $sort = $sort ?? 'name';
    $dir = $dir ?? 'asc';
    $status = $status ?? 'active';
    $search = $search ?? '';
@endphp

@section('content')
<x-index-page overflow="clip" :subtitle="__('Lieferanten des Mandanten verwalten.')">
    {{-- Arbeitsplatz-Leiste des Mailclients (Feature 209, MVP-2083); leer ohne eigenes Postfach. --}}
    <x-mailclient.workspace-tabs />
    <x-slot:actions>
        @can('export', App\Models\Supplier\Supplier::class)
            <x-icon-btn icon="download" size="sm"
                        :href="route('suppliers.export', array_filter(['status' => $status, 'q' => $search]))"
                        show-label>{{ __('CSV-Export') }}</x-icon-btn>
        @endcan
        @if (auth()->user()?->canManageBilling())
            <x-icon-btn icon="merge" size="sm"
                        :href="route('suppliers.duplicates.index')"
                        show-label>{{ __('Lieferanten-Abgleich') }}</x-icon-btn>
        @endif
        <x-icon-btn icon="fact_check" size="sm" :href="route('supplier-questionnaires.index')" show-label>{{ __('supplier_questionnaire.title') }}</x-icon-btn>
        <x-icon-btn icon="verified" size="sm" :href="route('suppliers.credentials.index')" show-label>{{ __('procurement.credentials.title') }}</x-icon-btn>
        @can('create', App\Models\Supplier\Supplier::class)
            <x-icon-btn icon="add" tone="primary" size="sm"
                        data-entry-modal-trigger
                        :href="route('suppliers.create')"
                        show-label>{{ __('Lieferant anlegen') }}</x-icon-btn>
        @endcan
    </x-slot:actions>

    <x-filter-bar :action="route('suppliers.index')" :reset="$search !== '' ? route('suppliers.index', ['status' => $status]) : null">
        <input type="hidden" name="status" value="{{ $status }}">
        <x-filter-field :label="__('Suche')" for="supp-q" class="flex-1 min-w-60">
            <input id="supp-q" type="text" name="q" value="{{ $search }}" placeholder="{{ __('Suche…') }}"
                   class="input input-sm input-bordered">
        </x-filter-field>
    </x-filter-bar>

    {{-- Tabs: Status --}}
    {{-- Status-Tabs über die gemeinsame Komponente (D5; Vollaudit 2026-07, N44). --}}
    <x-tab-nav :items="[
        ['label' => __('Aktiv'), 'route' => 'suppliers.index', 'params' => ['status' => 'active', 'q' => $search], 'active' => $status === 'active'],
        ['label' => __('Archiv'), 'route' => 'suppliers.index', 'params' => ['status' => 'archived', 'q' => $search], 'active' => $status === 'archived'],
    ]" />

    @if ($suppliers->total() === 0)
        <x-empty-state framed icon="local_shipping" :title="$search !== '' ? __('Keine Lieferanten für „:q“ gefunden.', ['q' => $search]) : __('Noch keine Lieferanten in dieser Ansicht')" />
    @else
        <x-table :zebra="true" table-sort="server"
                 :route="route('suppliers.index')"
                 :current-sort="$sort"
                 :current-dir="$dir"
                 :sort-params="['status' => $status, 'q' => $search]"
                 scroll="flex" :pinRows="true">
            <x-slot:head>
                <tr>
                    <th></th>
                    <x-table.th sort="name" default>{{ __('Name') }}</x-table.th>
                    <x-table.th sort="number">{{ __('Nr.') }}</x-table.th>
                    <x-table.th sort="company">{{ __('Firma') }}</x-table.th>
                    <th>{{ __('E-Mail') }}</th>
                    <th>{{ __('Ort') }}</th>
                    <x-custom-field-heads :columns="$customColumns" />
                    <th></th>
                </tr>
            </x-slot:head>
            @foreach ($suppliers as $supplier)
                <tr class="hover">
                    <td>
                        <span class="inline-block h-3 w-3 rounded-full"
                              style="background:{{ $supplier->color ?: '#94a3b8' }}"></span>
                    </td>
                    <td>
                        <a class="link link-hover font-medium" href="{{ route('suppliers.show', $supplier) }}">{{ $supplier->name }}</a>
                        @if ($supplier->is_collective)
                            <x-status-badge tone="info">{{ __('Sammelkontakt') }}</x-status-badge>
                        @endif
                        @if ($supplier->isArchived())
                            <x-status-badge tone="ghost" size="xs" class="ml-1">{{ __('archiviert') }}</x-status-badge>
                        @endif
                        @if (! $supplier->active)
                            <x-status-badge tone="warning" size="xs" class="ml-1">{{ __('inaktiv') }}</x-status-badge>
                        @endif
                    </td>
                    <td class="text-base-content/70 tabular-nums">{{ $supplier->number }}</td>
                    <td class="text-base-content/70">{{ $supplier->company }}</td>
                    <td class="text-base-content/70">{{ $supplier->email }}</td>
                    <td class="text-base-content/70">
                        {{ trim(($supplier->address_zip ? $supplier->address_zip.' ' : '').($supplier->address_city ?? '')) }}
                    </td>
                    <x-custom-field-cells :columns="$customColumns" :model="$supplier" />
                    <td class="text-right">
                        @can('update', $supplier)
                            <x-icon-btn icon="edit"
                                        data-entry-modal-trigger
                                        :href="route('suppliers.edit', $supplier)"
                                        :label="__('Bearbeiten')" />
                        @endcan
                    </td>
                </tr>
            @endforeach
        </x-table>

        <x-pagination :paginator="$suppliers" standing />
    @endif
</x-index-page>
@endsection
