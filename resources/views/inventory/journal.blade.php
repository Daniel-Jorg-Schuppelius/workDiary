{{--
  Created on   : Tue Nov 10 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : journal.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Lagerjournal (MVP-1584): Bewegungen in Basiseinheit samt Eingabe in der erfassten Einheit. --}}
@extends('layouts.app')
@section('title', __('inventory.journal.title') . ' — ' . config('app.name', 'WorkDiary'))
@section('nav-title', __('inventory.journal.title'))
@include('partials.page-fill')

@php
    $qty = static fn ($value): string => \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat((string) $value, 4, withThousandsSeparator: true, trimTrailingZeros: true);
@endphp

@section('content')
<x-index-page overflow="clip" :subtitle="__('inventory.journal.subtitle')">

    @include('inventory._tabs')

    <x-filter-bar :action="route('inventory.journal')" :reset="route('inventory.journal')">
        <x-filter-field :label="__('Suche')" for="journal-q" class="flex-1 min-w-60">
            <input id="journal-q" type="text" name="q" value="{{ $search }}" placeholder="{{ __('inventory.journal.search_placeholder') }}"
                   class="input input-sm input-bordered">
        </x-filter-field>
        <x-filter-field :label="__('inventory.field.warehouse')" for="journal-warehouse">
            <select id="journal-warehouse" name="warehouse" class="select select-sm select-bordered">
                <option value="">{{ __('Alle') }}</option>
                @foreach ($warehouses as $warehouse)
                    <option value="{{ $warehouse->sqid }}" @selected($selected?->id === $warehouse->id)>{{ $warehouse->name }}</option>
                @endforeach
            </select>
        </x-filter-field>
    </x-filter-bar>

    <x-table :zebra="true" scroll="flex" :pinRows="true">
        <x-slot:head>
            <tr>
                <th>{{ __('inventory.journal.col.occurred_at') }}</th>
                <th>{{ __('inventory.field.variant') }}</th>
                <th>{{ __('inventory.field.warehouse') }}</th>
                <th>{{ __('inventory.field.movement') }}</th>
                <th>{{ __('inventory.journal.col.state') }}</th>
                <th class="text-right">{{ __('inventory.journal.col.qty_base') }}</th>
                <th class="text-right">{{ __('inventory.journal.col.entered') }}</th>
                <th class="text-right">{{ __('inventory.journal.col.value') }}</th>
                <th>{{ __('inventory.journal.col.lot') }} / {{ __('inventory.serial.field.serial_no') }}</th>
                <th>{{ __('inventory.journal.col.actor') }}</th>
            </tr>
        </x-slot:head>
        @forelse ($movements as $movement)
            <tr>
                <td class="whitespace-nowrap">{{ $movement->occurred_at?->fdatetime() }}</td>
                <td>
                    {{ $movement->variant?->article?->name ?? '—' }}
                    <div class="text-xs text-muted font-mono">{{ $movement->variant?->sku ?? $movement->variant?->name }}</div>
                </td>
                <td>{{ $movement->warehouse?->name }}@if ($movement->bin) · {{ $movement->bin->code }}@endif</td>
                <td><x-status-badge>{{ $movement->movement_type->label() }}</x-status-badge></td>
                <td>
                    {{ $movement->stock_state->label() }}
                    {{-- Fremdbestand mit Eigentümer (MVP-1877). --}}
                    @if ($movement->ownership_type !== \App\Enums\Inventory\OwnershipType::Own)
                        <div class="text-xs text-muted">{{ $movement->ownership_type->label() }}@if ($movement->owner_ref !== null) · {{ $owners[\App\Services\Inventory\StockOwner::customerId($movement->owner_ref)] ?? $movement->owner_ref }}@endif</div>
                    @endif
                </td>
                <td class="text-right tabular-nums whitespace-nowrap">{{ $qty($movement->qty_base) }} {{ $movement->variant?->article?->base_unit }}</td>
                <td class="text-right tabular-nums whitespace-nowrap">
                    @if ($movement->original_qty !== null && $movement->original_unit !== null)
                        {{ $qty($movement->original_qty->getNumericValue()) }} {{ $movement->original_unit }}
                    @else
                        <span class="text-muted">—</span>
                    @endif
                </td>
                {{-- Kostenstand der Bewegung, Einstand in Belegwährung mit Kurs (MVP-1874), Bewertungsdifferenz (MVP-1875). --}}
                <td class="text-right tabular-nums whitespace-nowrap">
                    @if ($movement->cost_total !== null)
                        {{ $movement->cost_total->format() }}
                        @if ($movement->foreign_unit_amount !== null && $movement->exchange_rate !== null)
                            <div class="text-xs text-muted">{{ __('inventory.journal.converted', [
                                'amount' => $movement->foreign_unit_amount->format(),
                                'rate' => \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat($movement->exchange_rate->getValue(), 6, trimTrailingZeros: true),
                            ]) }}</div>
                        @endif
                        @if ($movement->valuation_difference_amount !== null)
                            <div class="text-xs text-muted">{{ __('inventory.journal.valuation_difference', ['amount' => $movement->valuation_difference_amount->format()]) }}</div>
                        @endif
                    @else
                        <span class="text-muted">—</span>
                    @endif
                </td>
                <td class="font-mono text-sm whitespace-nowrap">{{ $movement->lot?->lot_no ?? '—' }}
                    @if ($movement->serialNumbers() !== [])
                        <div class="max-w-48 whitespace-normal break-all text-xs text-muted">{{ implode(', ', $movement->serialNumbers()) }}</div>
                    @endif
                </td>
                <td>{{ $movement->actor?->name ?? '—' }}</td>
            </tr>
        @empty
            <x-table.empty :colspan="10" icon="receipt_long" :title="__('inventory.journal.empty')" />
        @endforelse
    </x-table>
    <x-pagination :paginator="$movements" standing />
</x-index-page>
@endsection
