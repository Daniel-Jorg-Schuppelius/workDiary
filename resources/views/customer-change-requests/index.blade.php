{{--
  Created on   : Sat Dec 19 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : index.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Änderungsmeldungen aus dem Portal (Feature 218, MVP-2071): offene immer, erledigte im globalen Zeitraum. IBAN nur mit den letzten vier Stellen. --}}
@extends('layouts.app')

@section('title', __('portal_changes.title'))
@section('nav-title', __('portal_changes.title'))
@include('partials.page-fill')

@section('content')
<x-index-page overflow="clip" :subtitle="__('portal_changes.subtitle')">
    <div class="grid gap-4 sm:grid-cols-2">
        <x-kpi-tile :label="__('portal_changes.kpi.open')" :value="$openCount" :href="route('customer-change-requests.index', ['show' => 'open'])" :active="$showOpen" />
    </div>

    <x-filter-bar :action="route('customer-change-requests.index')" :reset="route('customer-change-requests.index')">
        <select name="kind" class="select select-sm select-bordered w-52 shrink-0" aria-label="{{ __('portal_changes.field.kind') }}">
            <option value="">{{ __('portal_changes.filter.all_kinds') }}</option>
            @foreach (\App\Enums\Customer\PortalChangeKind::cases() as $k)
                <option value="{{ $k->value }}" @selected(request('kind') === $k->value)>{{ $k->label() }}</option>
            @endforeach
        </select>
        <x-filter-toggle name="show" value="open" :label="__('portal_changes.kpi.open')" :checked="$showOpen" />
    </x-filter-bar>

    <x-table :zebra="true" scroll="flex" :pinRows="true">
        <x-slot:head>
            <tr>
                <th>{{ __('portal_changes.field.customer') }}</th>
                <th>{{ __('portal_changes.field.kind') }}</th>
                <th>{{ __('portal_changes.field.status') }}</th>
                <th>{{ __('portal_changes.field.submitted_at') }}</th>
                <th>{{ __('portal_changes.field.confirmed_by') }}</th>
                <th></th>
            </tr>
        </x-slot:head>
        @forelse ($requests as $change)
            <tr>
                <td><a href="{{ route('customer-change-requests.show', $change) }}" class="link">{{ $change->customer?->name ?? '—' }}</a></td>
                <td>
                    {{ $change->kind->label() }}
                    @if ($change->iban_last4 !== null)
                        <span class="text-xs text-muted">{{ __('portal_changes.iban_masked', ['last4' => $change->iban_last4]) }}</span>
                    @endif
                </td>
                <td><x-status-badge size="md" outline :tone="$change->status->tone()">{{ $change->status->label() }}</x-status-badge></td>
                <td class="whitespace-nowrap">{{ $change->created_at?->fdatetime() }}</td>
                <td>{{ $change->confirmer?->name ?? '—' }}</td>
                <td class="text-right"><x-icon-btn icon="visibility" :href="route('customer-change-requests.show', $change)" :label="__('portal_changes.action.review')" /></td>
            </tr>
        @empty
            <x-table.empty icon="manage_accounts" :colspan="6" :title="__('portal_changes.empty')" compact />
        @endforelse
    </x-table>

    <x-pagination :paginator="$requests" standing />
</x-index-page>
@endsection
