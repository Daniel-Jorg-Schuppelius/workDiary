{{--
  Created on   : Tue Jun 02 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : show.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}

@extends('layouts.app')

@section('title', __('Reise :location', ['location' => $trip->location]))
@section('nav-title', __('Verpflegungspauschalen'))

@section('content')
    <x-page-shell>
        <x-slot:toolbar>
            <x-page-toolbar :title="$trip->location . ' · ' . $trip->started_at->orgTz()->fdate()">
                <x-slot:badges>
                    <x-status-badge :tone="$trip->status->tone()">{{ $trip->status->label() }}</x-status-badge>
                </x-slot:badges>
                <x-slot:actions>
                    <x-icon-btn icon="picture_as_pdf" tone="ghost" size="sm"
                                :href="route('per-diem-trips.pdf', $trip)"
                                show-label>{{ __('PDF') }}</x-icon-btn>
                    @can('update', $trip)
                        <x-icon-btn icon="edit" tone="ghost" size="sm"
                                    data-entry-modal-trigger
                                    :href="route('per-diem-trips.edit', $trip)"
                                    show-label>{{ __('Bearbeiten') }}</x-icon-btn>
                    @endcan
                    @can('cancel', $trip)
                        <x-action-form :action="route('per-diem-trips.cancel', $trip)"
                              :confirm="__('Reise wirklich stornieren?')"
                              :confirm-label="__('Stornieren')">
                            <x-icon-btn icon="block" tone="ghost" size="sm" placement="menu" type="submit" show-label>{{ __('Stornieren') }}</x-icon-btn>
                        </x-action-form>
                    @endcan
                    @can('convert', $trip)
                        <x-action-form :action="route('per-diem-trips.convert', $trip)"
                              :confirm="__('Reise als Spese einreichen?')"
                              :confirm-label="__('Einreichen')">
                            <x-icon-btn icon="send" tone="primary" size="sm" type="submit" show-label>{{ __('Als Spese einreichen') }}</x-icon-btn>
                        </x-action-form>
                    @endcan
                    @if ($trip->expense)
                        <x-icon-btn icon="receipt_long" tone="ghost" size="sm"
                                    :href="route('expenses.index')"
                                    show-label>{{ __('Zur Spese #:id', ['id' => $trip->expense->id]) }}</x-icon-btn>
                    @endif
                </x-slot:actions>
            </x-page-toolbar>
        </x-slot:toolbar>

        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <x-kpi-tile :label="__('Tage')" :value="(string) $trip->days->count()" href="#trip-days" />
            <x-kpi-tile :label="__('Pauschale gesamt')"
                        :value="\CommonToolkit\Helper\Data\NumberHelper::toGermanFormat((float) $trip->totalAmount(), 2, withThousandsSeparator: true) . ' €'" tone="success" />
            <x-kpi-tile :label="__('Land')" :value="$trip->country" />
            <x-kpi-tile :label="__('3-Monats-Regel')"
                        :value="$eligibility['ends_on'] !== null ? __('expenses.per_diem.limit.until', ['date' => $eligibility['ends_on']->fdate()]) : __('expenses.per_diem.limit.not_running')"
                        :tone="$eligibility['eligible'] ? 'success' : 'error'" />
        </div>

        @unless ($eligibility['eligible'])
            <div role="alert" class="alert alert-warning">
                <x-icon name="warning" />
                <span>{{ $eligibility['reason'] }} {{ __('Bitte Anspruch vor der Abrechnung prüfen.') }}</span>
            </div>
        @endunless

        @if ($trip->status === \App\Enums\Expense\PerDiemTripStatus::Draft && $trip->lacksOvernightAnswer())
            <div role="alert" class="alert alert-info">
                <x-icon name="info" />
                <span>{{ __('expenses.per_diem.overnight_open') }}</span>
            </div>
        @endif

        <x-card :title="__('Zweck')" icon="info">
            <p class="text-base-content/80">{{ $trip->purpose }}</p>
            @if ($trip->notes)
                <p class="mt-2 text-sm text-muted whitespace-pre-line">{{ $trip->notes }}</p>
            @endif
            <p class="mt-2 text-xs text-muted">
                {{ $trip->started_at->fdatetime() }} – {{ $trip->ended_at->fdatetime() }}
                @if ($trip->is_overnight !== null)
                    · <x-status-badge tone="ghost" size="xs">{{ $trip->is_overnight ? __('expenses.per_diem.with_overnight') : __('expenses.per_diem.without_overnight') }}</x-status-badge>
                @endif
                @if ($trip->accommodation_provided)
                    · <x-status-badge tone="ghost" size="xs">{{ __('Übernachtung gestellt') }}</x-status-badge>
                @endif
            </p>
        </x-card>

        <x-card :title="__('Tage & Mahlzeitenkürzung')" icon="restaurant_menu" padding="p-0" id="trip-days" class="scroll-mt-24">
            <x-table bare table-sort="client">
                <x-slot:head>
                    <tr>
                        <x-table.th sort type="date" default="asc">{{ __('Datum') }}</x-table.th>
                        <x-table.th sort type="string">{{ __('Art') }}</x-table.th>
                        <x-table.th sort type="number" align="right">{{ __('Basis') }}</x-table.th>
                        <x-table.th align="center">{{ __('Frühstück') }}</x-table.th>
                        <x-table.th align="center">{{ __('Mittag') }}</x-table.th>
                        <x-table.th align="center">{{ __('Abend') }}</x-table.th>
                        <x-table.th sort type="number" align="right">{{ __('Kürzung') }}</x-table.th>
                        <x-table.th sort type="number" align="right">{{ __('Auszahlung') }}</x-table.th>
                        <th></th>
                    </tr>
                </x-slot:head>
                @foreach ($trip->days as $day)
                    @php($fid = 'pd-day-form-' . $day->id)
                    <tr>
                        <td class="whitespace-nowrap" data-sort-value="{{ $day->date->format('Y-m-d') }}">{{ $day->date->fdate() }}</td>
                        <td><x-status-badge tone="ghost" size="sm">{{ $day->kind->label() }}</x-status-badge></td>
                        <td class="text-right whitespace-nowrap" data-sort-value="{{ $day->base_amount }}">{{ \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat(($day->base_amount?->toFloat() ?? 0.0), 2, withThousandsSeparator: true) }} €</td>
                        <td class="text-center">
                            <input type="hidden" name="meal_breakfast" value="0" form="{{ $fid }}">
                            <input type="checkbox" name="meal_breakfast" value="1" form="{{ $fid }}"
                                   class="checkbox checkbox-sm"
                                   @checked($day->meal_breakfast)
                                   @cannot('update', $trip) disabled @endcannot>
                        </td>
                        <td class="text-center">
                            <input type="hidden" name="meal_lunch" value="0" form="{{ $fid }}">
                            <input type="checkbox" name="meal_lunch" value="1" form="{{ $fid }}"
                                   class="checkbox checkbox-sm"
                                   @checked($day->meal_lunch)
                                   @cannot('update', $trip) disabled @endcannot>
                        </td>
                        <td class="text-center">
                            <input type="hidden" name="meal_dinner" value="0" form="{{ $fid }}">
                            <input type="checkbox" name="meal_dinner" value="1" form="{{ $fid }}"
                                   class="checkbox checkbox-sm"
                                   @checked($day->meal_dinner)
                                   @cannot('update', $trip) disabled @endcannot>
                        </td>
                        <td class="text-right whitespace-nowrap text-warning" data-sort-value="{{ $day->deductions_total }}">
                            @if (($day->deductions_total?->toFloat() ?? 0.0)> 0)
                                − {{ \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat(($day->deductions_total?->toFloat() ?? 0.0), 2, withThousandsSeparator: true) }} €
                            @else
                                —
                            @endif
                        </td>
                        <td class="text-right whitespace-nowrap font-semibold" data-sort-value="{{ $day->amount }}">{{ \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat(($day->amount?->toFloat() ?? 0.0), 2, withThousandsSeparator: true) }} €</td>
                        <td class="text-right whitespace-nowrap">
                            @can('update', $trip)
                                <x-button type="submit" form="{{ $fid }}" tone="primary" icon="save">{{ __('Speichern') }}</x-button>
                            @endcan
                        </td>
                    </tr>
                @endforeach
            </x-table>
            @if ($trip->is_overnight === false)
                <p class="p-3 text-sm text-muted">{{ __('expenses.per_diem.without_overnight_note') }}</p>
            @endif
        </x-card>

        @can('update', $trip)
            @foreach ($trip->days as $day)
                <form id="pd-day-form-{{ $day->id }}" method="POST"
                      action="{{ route('per-diem-trips.days.update', [$trip, $day]) }}" class="hidden">
                    @csrf @method('PUT')
                </form>
            @endforeach
        @endcan
    </x-page-shell>
@endsection
