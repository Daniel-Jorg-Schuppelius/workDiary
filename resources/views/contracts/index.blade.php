{{--
  Created on   : Sat Jul 11 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : index.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
@extends('layouts.app')

@section('title', __('Vertragsverwaltung'))
@section('nav-title', __('Verträge'))
@include('partials.page-fill')

@section('content')
@php($legacyFilter = \App\Services\Contract\WorkQueue\CounsellingVisitObligationNoticeSource::LIST_FILTER)
<x-index-page overflow="clip" :subtitle="__('Verträge beliebiger Art mit Laufzeit, Kündigungsfrist, Indexierung und Vertragskalender — mit nächstmöglichem Kündigungstermin.')">
    <x-slot:actions>
        @can('create', \App\Models\Contract\Contract::class)
            <x-icon-btn icon="add" tone="primary" size="sm"
                        data-entry-modal-trigger
                        :href="route('contracts.create')"
                        show-label>{{ __('Neuer Vertrag') }}</x-icon-btn>
        @endcan
    </x-slot:actions>

    @include('contracts._tabs')

    <div class="grid gap-4 sm:grid-cols-2">
        <x-kpi-tile :label="__('Laufende Verträge')" :value="$openCount" :href="route('contracts.index', ['show' => 'open'])" :active="$show === 'open'" />
        <x-kpi-tile :label="__('Enden in ≤ 3 Monaten')" :value="$endingSoonCount" :href="route('contracts.index', ['show' => 'ending_soon'])" :active="$show === 'ending_soon'" />
    </div>

    <x-filter-bar :action="route('contracts.index')" :reset="route('contracts.index')">
        <select name="show" class="select select-sm select-bordered w-52 shrink-0" aria-label="{{ __('Filter') }}">
            <option value="">{{ __('Alle') }}</option>
            <option value="open" @selected($show === 'open')>{{ __('Laufende Verträge') }}</option>
            <option value="ending_soon" @selected($show === 'ending_soon')>{{ __('Enden in ≤ 3 Monaten') }}</option>
            @if ($legacyObligationCount > 0 || $show === $legacyFilter)
                <option value="{{ $legacyFilter }}" @selected($show === $legacyFilter)>{{ __('contract.obligation.legacy_filter') }}</option>
            @endif
        </select>
        <select name="status" class="select select-sm select-bordered w-44 shrink-0" aria-label="{{ __('Status') }}">
            <option value="">{{ __('Alle Status') }}</option>
            @foreach (\App\Enums\Contract\ContractStatus::cases() as $s)
                <option value="{{ $s->value }}" @selected(request('status') === $s->value)>{{ $s->label() }}</option>
            @endforeach
        </select>
        <select name="kind" class="select select-sm select-bordered w-52 shrink-0" aria-label="{{ __('Vertragsart') }}">
            <option value="">{{ __('Alle Vertragsarten') }}</option>
            @foreach (\App\Enums\Contract\ContractKind::cases() as $k)
                <option value="{{ $k->value }}" @selected(request('kind') === $k->value)>{{ $k->label() }}</option>
            @endforeach
        </select>
    </x-filter-bar>

    {{-- Hinweis aus dem Arbeitsvorrat (Feature 197): Altpflichten gesammelt schließen. --}}
    @if ($show === $legacyFilter)
        <div role="status" class="alert alert-info flex-wrap text-sm" data-legacy-obligations>
            <span class="flex-1">{{ __('contract.obligation.legacy_hint', ['count' => $legacyObligationCount]) }}</span>
            @if ($legacyObligationCount > 0)
                @can('create', \App\Models\Contract\Contract::class)
                    <x-action-form :action="route('contracts.obligations.close-legacy')"
                                   :confirm="__('contract.obligation.legacy_close_confirm', ['count' => $legacyObligationCount])"
                                   :confirm-label="__('contract.obligation.legacy_close')" confirm-tone="warning">
                        <x-icon-btn icon="event_busy" tone="primary" size="sm" type="submit" show-label>{{ __('contract.obligation.legacy_close') }}</x-icon-btn>
                    </x-action-form>
                @endcan
            @endif
        </div>
    @endif

    <x-table scroll="flex">
        <x-slot:head>
            <tr>
                <th>{{ __('Nummer') }}</th>
                <th>{{ __('Titel') }}</th>
                <th>{{ __('Vertragspartner') }}</th>
                <th>{{ __('Art') }}</th>
                <th>{{ __('Laufzeit') }}</th>
                <th>{{ __('Nächste Kündigung zum') }}</th>
                <th>{{ __('Status') }}</th>
                <th></th>
            </tr>
        </x-slot:head>
        @forelse ($contracts as $contract)
            <tr class="hover">
                <td><a href="{{ route('contracts.show', $contract) }}" class="link font-mono">{{ $contract->number }}</a></td>
                <td>{{ $contract->title }}</td>
                <td>{{ $contract->partnerLabel() ?: '—' }}</td>
                <td>{{ $contract->kind->label() }}</td>
                <td>{{ $contract->starts_on->fdate() }} – {{ optional($contract->ends_on)->fdate() ?? __('unbefristet') }}</td>
                <td>{{ optional($nextTermination[$contract->id] ?? null)->fdate() ?? '—' }}</td>
                <td><x-status-badge size="md" outline>{{ $contract->status->label() }}</x-status-badge></td>
                <td class="text-right"><x-icon-btn icon="visibility" :href="route('contracts.show', $contract)" :label="__('Anzeigen')" /></td>
            </tr>
        @empty
            <x-table.empty icon="contract" :colspan="8" :title="__('Keine Verträge — über den Dialog anlegen.')" compact />
        @endforelse
    </x-table>

    <x-pagination :paginator="$contracts" standing />
</x-index-page>
@endsection
