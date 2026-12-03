{{--
  Created on   : Sat Jul 11 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : index.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
@extends('layouts.app')

@section('title', __('Leasing & Asset-Verträge'))
@section('nav-title', __('Leasing'))
@include('partials.page-fill')

@section('content')
<x-index-page overflow="clip" :subtitle="__('Leasing-, Mietkauf-, Finanzierungs- und Nutzungsverträge mit Fristen, Konditionen und Soll-Ist-Sicht — ohne Bilanzierung.')">
    <x-slot:actions>
        @can('create', \App\Models\AssetFinance\AssetFinanceContract::class)
            <x-icon-btn icon="add" tone="primary" size="sm"
                        data-entry-modal-trigger
                        :href="route('asset-finance.create')"
                        show-label>{{ __('Neue Leasingakte') }}</x-icon-btn>
        @endcan
    </x-slot:actions>

    @include('asset-finance._tabs')

    <div class="grid gap-4 sm:grid-cols-2">
        <x-kpi-tile :label="__('Laufende Verträge')" :value="$openCount" :href="route('asset-finance.index', ['show' => 'open'])" :active="$show === 'open'" />
        <x-kpi-tile :label="__('Enden in ≤ 6 Monaten')" :value="$endingSoonCount" :href="route('asset-finance.index', ['show' => 'ending_soon'])" :active="$show === 'ending_soon'" />
    </div>

    <x-filter-bar :action="route('asset-finance.index')" :reset="route('asset-finance.index')">
        <select name="show" class="select select-sm select-bordered w-52 shrink-0" aria-label="{{ __('Filter') }}">
            <option value="">{{ __('Alle') }}</option>
            <option value="open" @selected($show === 'open')>{{ __('Laufende Verträge') }}</option>
            <option value="ending_soon" @selected($show === 'ending_soon')>{{ __('Enden in ≤ 6 Monaten') }}</option>
        </select>
        <select name="status" class="select select-sm select-bordered w-44 shrink-0" aria-label="{{ __('Status') }}">
            <option value="">{{ __('Alle Status') }}</option>
            @foreach (\App\Enums\AssetFinance\AssetFinanceStatus::cases() as $s)
                <option value="{{ $s->value }}" @selected(request('status') === $s->value)>{{ $s->label() }}</option>
            @endforeach
        </select>
        <select name="kind" class="select select-sm select-bordered w-52 shrink-0" aria-label="{{ __('Vertragsart') }}">
            <option value="">{{ __('Alle Vertragsarten') }}</option>
            @foreach (\App\Enums\AssetFinance\AssetFinanceKind::cases() as $k)
                <option value="{{ $k->value }}" @selected(request('kind') === $k->value)>{{ $k->label() }}</option>
            @endforeach
        </select>
    </x-filter-bar>


    <x-table scroll="flex">
        <x-slot:head>
            <tr>
                <th>{{ __('Nummer') }}</th>
                <th>{{ __('Vertragspartner') }}</th>
                <th>{{ __('Art') }}</th>
                <th>{{ __('Assets') }}</th>
                <th>{{ __('Laufzeit') }}</th>
                <th>{{ __('Status') }}</th>
                <th></th>
            </tr>
        </x-slot:head>
        @forelse ($contracts as $contract)
            <tr class="hover">
                <td><a href="{{ route('asset-finance.show', $contract) }}" class="link font-mono">{{ $contract->number }}</a></td>
                <td>{{ $contract->partner_name }}</td>
                <td>{{ $contract->kind->label() }}</td>
                <td>{{ $contract->contractAssets->map(fn($ca) => $ca->asset?->name)->filter()->implode(', ') ?: '—' }}</td>
                <td>
                    {{ $contract->starts_on->fdate() }} – {{ optional($contract->ends_on)->fdate() ?? __('unbefristet') }}
                    @if ($contract->ends_on !== null && $contract->status->isOpen() && $contract->ends_on <= \App\Support\Tz::today()->addMonths(6))
                        <x-status-badge tone="warning" outline>{{ __('endet bald') }}</x-status-badge>
                    @endif
                </td>
                <td><x-status-badge size="md" outline>{{ $contract->status->label() }}</x-status-badge></td>
                <td class="text-right"><x-icon-btn icon="visibility" :href="route('asset-finance.show', $contract)" :label="__('Anzeigen')" /></td>
            </tr>
        @empty
            <x-table.empty icon="request_quote" :colspan="7" :title="__('Keine Leasingakten — Verträge über den Dialog anlegen.')" compact />
        @endforelse
    </x-table>

    <x-pagination :paginator="$contracts" standing />
</x-index-page>
@endsection
