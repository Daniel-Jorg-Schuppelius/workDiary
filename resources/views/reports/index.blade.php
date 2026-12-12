{{--
  Created on   : Fri Jul 31 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : index.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
@extends('layouts.app')
@section('title', __('Auswertungen'))
@section('nav-title', __('Auswertungen'))

@section('content')
@php
    /** @var int $totalMinutes */
    /** @var int $bookedDays */
    /** @var int $activeProjects */
    /** @var int $avgMinutesPerDay */
    $fmtHours = fn (int $minutes): string => \App\Support\Formats::duration($minutes, 'clock');
@endphp

<x-page-shell>
    <x-slot:toolbar>
        <x-page-toolbar :subtitle="__('Kennzahlen im gewählten Zeitraum und Einstieg in alle Auswertungen.')">
            <x-slot:actions>
                <label class="input input-sm input-bordered flex w-64 max-w-full items-center gap-2" data-toolbar-placement="bar">
                    <x-icon name="search" class="text-base opacity-60" />
                    <input type="search" class="grow" data-nav-filter autocomplete="off"
                           placeholder="{{ __('scope.area.search') }}" aria-label="{{ __('scope.area.search') }}">
                </label>
                <x-help-button topic="reports.overview" />
            </x-slot:actions>
        </x-page-toolbar>
    </x-slot:toolbar>

    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <x-kpi-tile :label="__('Meine Stunden')" :value="$fmtHours($totalMinutes)" tone="primary" :hint="__('Im gewählten Zeitraum')" :href="route('reports.my-month')" />
        <x-kpi-tile :label="__('Erfasste Tage')" :value="$bookedDays" tone="info" :href="route('reports.my-month')" />
        <x-kpi-tile :label="__('Ø pro Tag')" :value="$fmtHours($avgMinutesPerDay)" tone="neutral" :hint="__('Bezogen auf erfasste Tage')" />
        <x-kpi-tile :label="__('Aktive Projekte')" :value="$activeProjects" tone="secondary" :href="route('projects.index', ['status' => \App\Enums\Project\ProjectStatus::Active->value])" />
    </div>

    <div class="chart-grid grid gap-3 xl:grid-cols-2">
        <x-charts.bar :title="$hoursSeriesLabel" unit="h" :series="$hoursSeries" :x-label="__('Zeitraum')" :y-label="__('Stunden')" />
        <x-charts.bar-h :title="__('Top-Projekte nach Stunden')" unit="h" :series="$topProjects" :x-label="__('Projekt')" :y-label="__('Stunden')" />
    </div>

    <div class="flex flex-col gap-3" data-nav-directory data-favorite-url="{{ route('me.navigation.favorite') }}">
        <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
            @foreach ($groups as $group)
                @php($items = array_values(array_filter((array) ($group['items'] ?? []), 'is_array')))
                @if ($items !== [])
                    <section class="grid" data-nav-group="{{ $group['key'] ?? $loop->index }}">
                        <x-card :title="$group['label']" :icon="$group['icon'] ?? null" :count="count($items)">
                            <div class="grid gap-0.5">
                                @foreach ($items as $item)
                                    <x-nav-tile dense :item="['icon' => $item['icon'] ?? 'insights'] + $item"
                                                :tone="['primary', 'secondary', 'accent', 'info'][$loop->parent->index % 4]" :context="$group['label']" />
                                @endforeach
                            </div>
                        </x-card>
                    </section>
                @endif
            @endforeach
        </div>
        <x-empty-state icon="search_off" :title="__('scope.area.empty')" data-nav-empty hidden />
    </div>
</x-page-shell>
@endsection
