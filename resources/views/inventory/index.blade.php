{{--
  Created on   : Fri Jun 19 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : index.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
@extends('layouts.app')
@section('title', __('inventory.stock') . ' — ' . config('app.name', 'WorkDiary'))
@section('nav-title', __('inventory.stock'))

@php
    /** @var \App\Models\Inventory\Warehouse|null $selected */
    // MVP-1585: Buchen und Reservieren sind getrennte Rechte.
    $movements = array_filter([
        'receipt' => ($canPost ?? false) ? __('inventory.movement.receipt') : null,
        'issue' => ($canPost ?? false) ? __('inventory.movement.issue') : null,
        'reserve' => ($canReserve ?? false) ? __('inventory.movement.reserve') : null,
        'release' => ($canReserve ?? false) ? __('inventory.movement.release_reservation') : null,
    ]);
    // Anzeige wie im Lagerjournal; Eingabefelder bleiben maschinenlesbar.
    $qty = static fn ($value): string => \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat((string) $value, 4, withThousandsSeparator: true, trimTrailingZeros: true);
@endphp

@section('content')
{{-- Kein Voll-Höhe-Layout (scroll=flex): unter der Bestandstabelle folgen
     Reservierungen/Beschaffungsbedarf/Bestandsgrenzen — die Seite scrollt
     normal (Vollscan 2026-08 I10). --}}
<x-index-page :subtitle="__('inventory.stock')">

    @if ($canConfigure)
        <x-slot:actions>
            <x-icon-btn icon="settings" size="sm" data-entry-modal-trigger :href="route('inventory.settings.edit')" show-label>{{ __('inventory.settings.title') }}</x-icon-btn>
        </x-slot:actions>
    @endif

    @include('inventory._tabs')

    @if ($warehouses->isEmpty())
        <x-empty-state framed :title="__('inventory.empty.warehouses')" />
    @else
        {{-- Lagerort-Auswahl --}}
        {{-- Tab-Strip über die gemeinsame Komponente (D5; Vollaudit 2026-07, N44). --}}
        <x-tab-nav :items="$warehouses->map(fn($wh) => [
            'label' => $wh->name,
            'route' => 'inventory.stock',
            'params' => ['warehouse' => $wh->sqid],
            'active' => $selected && $selected->id === $wh->id,
        ])->all()" />

        @if (! $selected)
            <x-empty-state framed :title="__('inventory.empty.no_selection')" />
        @else
            {{-- Buchungsformular --}}
            @if ($canPost || $canReserve)
                <x-card>
                    <h2 class="font-semibold mb-3">{{ __('inventory.action.book') }} — {{ $selected->name }}</h2>
                    <form method="POST" action="{{ route('inventory.movements.store') }}" class="flex flex-wrap items-end gap-3">
                        @csrf
                        <input type="hidden" name="warehouse" value="{{ $selected->sqid }}">
                        <div class="fieldset">
                            <label for="variant" class="fieldset-label">{{ __('inventory.field.variant') }}</label>
                            <select id="variant" name="variant" class="select select-sm select-bordered" required>
                                @foreach ($pickerVariants as $v)
                                    <option value="{{ $v->sqid }}">{{ $v->article?->name }} — {{ $v->name ?? $v->option_signature }} ({{ $v->sku ?? '—' }})</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="fieldset">
                            <label for="movement" class="fieldset-label">{{ __('inventory.field.movement') }}</label>
                            <select id="movement" name="movement" class="select select-sm select-bordered">
                                @foreach ($movements as $key => $label)
                                    <option value="{{ $key }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        @if ($bins->isNotEmpty())
                            {{-- Lagerplatz (MVP-706), optional --}}
                            <div class="fieldset">
                                <label class="fieldset-label" for="movement-bin">{{ __('inventory.field.bin') }}</label>
                                <select name="bin" id="movement-bin" class="select select-sm select-bordered">
                                    <option value="">{{ __('inventory.field.no_bin') }}</option>
                                    @foreach ($bins as $bin)
                                        <option value="{{ $bin->sqid }}" @disabled(! $bin->isUsable())>{{ $bin->displayLabel() }}</option>
                                    @endforeach
                                </select>
                            </div>
                        @endif
                        @if ($lotOptions !== [])
                            {{-- Charge der Entnahme: leer = FEFO; Optionen nach der gewählten Variante gefiltert. --}}
                            <div class="fieldset">
                                <label for="movement-lot" class="fieldset-label">{{ __('inventory.field.lot_for_issue') }}</label>
                                <select id="movement-lot" name="lot" class="select select-sm select-bordered" data-depends-on="variant" data-depends-autoselect="off">
                                    <option value="">{{ __('inventory.field.lot_fefo') }}</option>
                                    @foreach ($lotOptions as [$lot, $lotBalance])
                                        <option value="{{ $lot->sqid }}" data-parent="{{ $lot->variant?->sqid }}">{{ $lot->lot_no }}@if ($lot->best_before) · {{ __('inventory.lot.best_before') }} {{ $lot->best_before->fdate() }}@endif — {{ $lotBalance->getValue() }}</option>
                                    @endforeach
                                </select>
                            </div>
                        @endif
                        <div class="fieldset">
                            <label for="qty" class="fieldset-label">{{ __('inventory.field.quantity') }}</label>
                            <input id="qty" name="qty" type="number" step="0.0001" min="0.0001" required class="input input-sm input-bordered w-28">
                        </div>
                        {{-- Einheit der Eingabe (MVP-1584): gepflegte Einheiten der gewählten Variante; gebucht wird in Basiseinheit. --}}
                        @if ($pickerVariants->contains(fn ($v) => $v->article?->units->isNotEmpty()))
                            <div class="fieldset">
                                <label for="movement-unit" class="fieldset-label">{{ __('inventory.field.unit') }}</label>
                                <select id="movement-unit" name="unit" class="select select-sm select-bordered" data-depends-on="variant" data-depends-autoselect="off">
                                    <option value="">{{ __('inventory.field.unit_base') }}</option>
                                    @foreach ($pickerVariants as $v)
                                        @foreach ($v->article?->units ?? [] as $unit)
                                            <option value="{{ $unit->code }}" data-parent="{{ $v->sqid }}">{{ __('inventory.field.unit_option', [
                                                'unit' => $unit->label ?: $unit->code,
                                                'factor' => \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat((string) $unit->factor_to_base, 4, trimTrailingZeros: true),
                                                'base' => $v->article->base_unit,
                                            ]) }}</option>
                                        @endforeach
                                    @endforeach
                                </select>
                            </div>
                        @endif
                        {{-- Einstandspreis je erfasster Einheit (MVP-1709); wirkt nur beim Eingang in Eigenbestand. --}}
                        @if ($canPost)
                            <div class="fieldset">
                                <label for="movement-unit-cost" class="fieldset-label">{{ __('inventory.field.unit_cost') }}</label>
                                <input id="movement-unit-cost" name="unit_cost" type="text" inputmode="decimal" autocomplete="off" maxlength="30"
                                       value="{{ old('unit_cost') }}" aria-describedby="movement-unit-cost-hint" class="input input-sm input-bordered w-32">
                            </div>
                            {{-- Währung und Kurs des Einstandspreises (MVP-1887): leer = Buchwährung bzw. Monatskurs. --}}
                            <div class="fieldset">
                                <label for="movement-cost-currency" class="fieldset-label">{{ __('inventory.field.cost_currency') }}</label>
                                <select id="movement-cost-currency" name="cost_currency" class="select select-sm select-bordered" aria-describedby="movement-unit-cost-hint">
                                    <x-currency-options :selected="old('cost_currency')" nullable :null-label="__('inventory.field.cost_currency_book')" />
                                </select>
                            </div>
                            <div class="fieldset">
                                <label for="movement-exchange-rate" class="fieldset-label">{{ __('inventory.field.exchange_rate') }}</label>
                                <input id="movement-exchange-rate" name="exchange_rate" type="text" inputmode="decimal" autocomplete="off" maxlength="20"
                                       value="{{ old('exchange_rate') }}" placeholder="{{ __('inventory.field.exchange_rate_placeholder') }}"
                                       aria-describedby="movement-exchange-rate-hint" class="input input-sm input-bordered w-28">
                            </div>
                        @endif
                        <div class="fieldset">
                            <label for="ownership" class="fieldset-label">{{ __('inventory.field.ownership') }}</label>
                            <select id="ownership" name="ownership" class="select select-sm select-bordered">
                                @foreach ($ownerships as $own)
                                    <option value="{{ $own->value }}">{{ $own->label() }}</option>
                                @endforeach
                            </select>
                        </div>
                        {{-- Eigentümer von Kundenware (MVP-1877): Abgang und Reservierung prüfen dann nur dessen Ware. --}}
                        <div class="fieldset">
                            <label for="owner_customer" class="fieldset-label">{{ __('inventory.field.owner_customer') }}</label>
                            <select id="owner_customer" name="owner_customer" class="select select-sm select-bordered" aria-describedby="movement-owner-hint">
                                <option value="">{{ __('inventory.field.owner_none') }}</option>
                                @foreach ($costCustomers as $c)
                                    <option value="{{ $c->sqid }}" @selected(old('owner_customer') === $c->sqid)>{{ $c->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="fieldset">
                            <label for="cost_customer" class="fieldset-label">{{ __('customer-material.book_to_customer') }}</label>
                            <select id="cost_customer" name="cost_customer" class="select select-sm select-bordered">
                                <option value="">{{ __('customer-material.no_customer') }}</option>
                                @foreach ($costCustomers as $c)
                                    <option value="{{ $c->sqid }}">{{ $c->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <label class="label cursor-pointer gap-2">
                            <input type="hidden" name="allow_negative" value="0">
                            <input type="checkbox" name="allow_negative" value="1" class="checkbox checkbox-sm">
                            <span class="label-text">{{ __('inventory.field.allow_negative') }}</span>
                        </label>
                        <x-button type="submit" tone="primary" size="sm">{{ __('inventory.action.book') }}</x-button>
                        @if ($canPost)
                            <p id="movement-unit-cost-hint" class="basis-full text-xs text-muted">{{ __('inventory.field.unit_cost_hint') }}</p>
                            <p id="movement-exchange-rate-hint" class="basis-full text-xs text-muted">{{ __('inventory.field.exchange_rate_hint') }}</p>
                        @endif
                        <p id="movement-owner-hint" class="basis-full text-xs text-muted">{{ __('inventory.field.owner_customer_hint') }}</p>
                    </form>
                </x-card>
            @endif

            {{-- Bestandstabelle --}}
            {{-- shrink-0: in der Flex-Spalte der Seite schrumpft die Tabelle sonst vor dem Scrollen auf null. --}}
            <x-table :zebra="true" :pinRows="true" class="shrink-0">
                <x-slot:head>
                    <tr>
                        <th>{{ __('inventory.field.variant') }}</th>
                        <th>{{ __('article.field.sku') }}</th>
                        <th class="text-right">{{ __('inventory.field.available') }}</th>
                        <th class="text-right">{{ __('inventory.field.physical') }}</th>
                        @if ($bins->isNotEmpty())<th>{{ __('inventory.field.bin') }}</th>@endif
                        <th class="text-right">{{ __('inventory.field.reserved') }}</th>
                        @if ($showBlocked)<th class="text-right">{{ __('inventory.state.blocked') }}</th>@endif
                        <th class="text-right">{{ __('inventory.overview.avg') }}</th>
                        <th class="text-right">{{ __('inventory.overview.value') }}</th>
                    </tr>
                </x-slot:head>
                @forelse ($rows as $row)
                    @php $short = $row['reorder'] !== null && bccomp($row['available'], (string) $row['reorder'], 4) < 0; @endphp
                    <tr>
                        <td>{{ $row['variant']->article?->name }} — {{ $row['variant']->name ?? $row['variant']->option_signature }}</td>
                        <td class="font-mono text-sm">{{ $row['variant']->sku ?? '—' }}</td>
                        <td class="text-right tabular-nums font-medium {{ $short ? 'text-warning' : '' }}">{{ $qty($row['available']) }}</td>
                        <td class="text-right tabular-nums">{{ $qty($row['physical']) }}</td>
                        @if ($bins->isNotEmpty())
                            <td class="font-mono text-xs">
                                @forelse ($row['bins'] as $code => $sum)
                                    <x-status-badge class="mr-1">{{ $code }}: {{ $qty($sum) }}</x-status-badge>
                                @empty
                                    —
                                @endforelse
                            </td>
                        @endif
                        <td class="text-right tabular-nums">{{ $qty($row['reserved']) }}</td>
                        @if ($showBlocked)
                            <td class="text-right tabular-nums">{{ $row['blocked'] !== null ? $qty($row['blocked']) : '—' }}</td>
                        @endif
                        <td class="text-right tabular-nums whitespace-nowrap">{{ $row['avg']?->format() ?? '—' }}</td>
                        <td class="text-right tabular-nums whitespace-nowrap">{{ $row['value']?->format() ?? '—' }}</td>
                    </tr>
                    {{-- Fremdbestand je Eigentumsart und Eigentümer (MVP-1888): in den Zahlen der Variante enthalten, unbewertet. --}}
                    @foreach ($row['foreign'] as $pot)
                        <tr class="text-sm text-muted" data-foreign-stock>
                            <td colspan="2" class="pl-8">
                                {{ __('inventory.overview.thereof') }} {{ $pot['ownership']->label() }} ·
                                @if ($pot['owner_ref'] === null)
                                    {{ __('inventory.field.owner_none') }}
                                @else
                                    {{ $ownerNames[\App\Services\Inventory\StockOwner::customerId($pot['owner_ref']) ?? 0] ?? __('inventory.overview.owner_unresolved') }}
                                @endif
                            </td>
                            <td class="text-right tabular-nums">{{ $qty($pot['available']) }}</td>
                            <td class="text-right tabular-nums">{{ $qty($pot['physical']) }}</td>
                            @if ($bins->isNotEmpty())<td></td>@endif
                            <td class="text-right tabular-nums">{{ $qty($pot['reserved']) }}</td>
                            @if ($showBlocked)
                                <td class="text-right tabular-nums">{{ bccomp($pot['blocked'], '0', 4) !== 0 ? $qty($pot['blocked']) : '—' }}</td>
                            @endif
                            <td class="text-right">—</td>
                            <td class="text-right">—</td>
                        </tr>
                    @endforeach
                @empty
                    <x-table.empty :colspan="7 + ($bins->isNotEmpty() ? 1 : 0) + ($showBlocked ? 1 : 0)" :title="__('inventory.empty.stock')" />
                @endforelse
            </x-table>
            <x-pagination :paginator="$rows" standing />

            {{-- Aktive Reservierungen --}}
            <x-card>
                <h2 class="font-semibold mb-3">{{ __('inventory.overview.reservations') }}</h2>
                <x-table bare>
                    <x-slot:head>
                        <tr>
                            <th>{{ __('inventory.field.variant') }}</th>
                            <th class="text-right">{{ __('inventory.field.reserved') }}</th>
                            <th class="text-right">{{ __('inventory.overview.priority') }}</th>
                            <th></th>
                        </tr>
                    </x-slot:head>
                    @forelse ($reservations as $reservation)
                        <tr>
                            <td>{{ $reservation->variant?->article?->name }} — {{ $reservation->variant?->name ?? $reservation->variant?->option_signature }}</td>
                            <td class="text-right tabular-nums">{{ $qty($reservation->openQuantity()) }}</td>
                            <td class="text-right tabular-nums">{{ $reservation->priority }}</td>
                            <td class="text-right">
                                @if ($canReserve)
                                    <x-icon-btn icon="edit" size="xs" data-entry-modal-trigger :href="route('inventory.reservations.edit', $reservation)" :label="__('inventory.reservation.edit')" />
                                @endif
                            </td>
                        </tr>
                    @empty
                        <x-table.empty :colspan="4" :title="__('inventory.overview.no_reservations')" />
                    @endforelse
                </x-table>
            </x-card>

            {{-- Beschaffungsbedarf (unter Meldebestand) --}}
            @if ($belowReorder !== [])
                <x-card>
                    <h2 class="font-semibold mb-3 text-warning">{{ __('inventory.overview.below_reorder') }}</h2>
                    <x-table bare>
                        <x-slot:head>
                            <tr>
                                <th>{{ __('inventory.field.variant') }}</th>
                                <th class="text-right">{{ __('inventory.field.available') }}</th>
                                <th class="text-right">{{ __('inventory.overview.reorder_point') }}</th>
                                <th class="text-right">{{ __('inventory.overview.shortfall') }}</th>
                            </tr>
                        </x-slot:head>
                        @foreach ($belowReorder as $entry)
                            <tr>
                                <td>{{ $entry['setting']->variant?->article?->name }} — {{ $entry['setting']->variant?->name ?? $entry['setting']->variant?->option_signature }}</td>
                                <td class="text-right tabular-nums">{{ $qty($entry['available']) }}</td>
                                <td class="text-right tabular-nums">{{ $qty($entry['setting']->reorder_point) }}</td>
                                <td class="text-right tabular-nums text-warning font-medium">{{ $qty($entry['shortfall']) }}</td>
                            </tr>
                        @endforeach
                    </x-table>
                </x-card>
            @endif

            {{-- Mindest-/Meldebestand festlegen --}}
            @if ($canConfigure)
                <x-card>
                    <h2 class="font-semibold mb-3">{{ __('inventory.overview.set_levels') }}</h2>
                    <form method="POST" action="{{ route('inventory.levels.set') }}" class="flex flex-wrap items-end gap-3">
                        @csrf
                        <input type="hidden" name="warehouse" value="{{ $selected->sqid }}">
                        <div class="fieldset">
                            <label for="variant-2" class="fieldset-label">{{ __('inventory.field.variant') }}</label>
                            <select id="variant-2" name="variant" class="select select-sm select-bordered" required>
                                @foreach ($pickerVariants as $v)
                                    <option value="{{ $v->sqid }}">{{ $v->article?->name }} — {{ $v->name ?? $v->option_signature }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="fieldset">
                            <label for="min_stock" class="fieldset-label">{{ __('inventory.overview.min_stock') }}</label>
                            <input id="min_stock" name="min_stock" type="number" step="0.0001" min="0" value="0" required class="input input-sm input-bordered w-24">
                        </div>
                        <div class="fieldset">
                            <label for="reorder_point" class="fieldset-label">{{ __('inventory.overview.reorder_point') }}</label>
                            <input id="reorder_point" name="reorder_point" type="number" step="0.0001" min="0" value="0" required class="input input-sm input-bordered w-24">
                        </div>
                        <x-button type="submit" tone="plain">{{ __('inventory.overview.set_levels') }}</x-button>
                    </form>
                </x-card>
            @endif
        @endif
    @endif
</x-index-page>
@endsection
