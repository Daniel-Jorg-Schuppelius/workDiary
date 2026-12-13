{{--
  Created on   : Tue Jun 02 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : index.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}

@extends('layouts.app')
@section('title', __('Räume'))
@section('nav-title', __('Räume'))
@include('partials.page-fill')

@php
    /** @var \Illuminate\Pagination\LengthAwarePaginator $rooms */
    /** @var string $view */
    /** @var \Carbon\CarbonImmutable $day */
    /** @var array $grid */
    /** @var \Illuminate\Support\Collection $gridRooms */
@endphp

@section('content')
    <x-index-page overflow="clip" :subtitle="__('Räume und Standorte des Mandanten verwalten.')">
        <x-slot:actions>
            @can('create', App\Models\Facility\Room::class)
                <x-icon-btn icon="add" tone="primary" size="sm"
                            data-entry-modal-trigger
                            :href="route('rooms.create').'?dialog=1'"
                            show-label>{{ __('Neuer Raum') }}</x-icon-btn>
            @endcan
        </x-slot:actions>

        <x-tab-nav :items="[
            ['route' => 'rooms.index', 'params' => ['view' => 'list'], 'active' => $view === 'list', 'icon' => 'list', 'label' => __('Liste')],
            ['route' => 'rooms.index', 'params' => ['view' => 'grid'], 'active' => $view === 'grid', 'icon' => 'grid_view', 'label' => __('Tages-Belegung')],
        ]" />

        @if ($view === 'grid')
            @include('rooms._grid')
        @else
            <x-filter-bar :action="route('rooms.index')" method="GET" :reset="route('rooms.index')">
                <input type="hidden" name="view" value="list" />
                <input type="text" name="q" value="{{ $search ?? '' }}"
                       class="input input-sm input-bordered w-48 shrink-0"
                       placeholder="{{ __('Suche') }}" aria-label="{{ __('Suche') }}" />
            </x-filter-bar>

            <x-table scroll="flex" :pinRows="true" :zebra="true" table-sort="server"
                     :route="route('rooms.index')" :current-sort="$sort" :current-dir="$dir"
                     :sort-params="['view' => 'list', 'q' => $search ?: null]">
                <x-slot:head>
                    <tr>
                        <x-table.th sort="name">{{ __('Name') }}</x-table.th>
                        <x-table.th sort="code">{{ __('Code') }}</x-table.th>
                        <th>{{ __('Gebäude / Etage') }}</th>
                        <x-table.th sort="capacity" align="right">{{ __('Kapazität') }}</x-table.th>
                        <th>{{ __('Ausstattung') }}</th>
                        <x-table.th sort="is_active">{{ __('Status') }}</x-table.th>
                        <th class="w-32 text-right">{{ __('Aktion') }}</th>
                    </tr>
                </x-slot:head>
                    @forelse ($rooms as $room)
                        <tr class="hover">
                            <td>
                                <div class="flex items-center gap-2 font-semibold">
                                    <span class="inline-block w-3 h-3 rounded" style="background:{{ $room->color ?? 'var(--color-neutral)' }}"></span>
                                    {{ $room->name }}
                                </div>
                            </td>
                            <td><span class="font-mono">{{ $room->code }}</span></td>
                            <td class="whitespace-nowrap">
                                {{ $room->building }}@if ($room->floor) · {{ $room->floor }} @endif
                            </td>
                            <td class="text-right tabular-nums">{{ $room->capacity }}</td>
                            <td>
                                <div class="flex flex-wrap gap-1">
                                    @foreach (($room->equipment ?? []) as $eq)
                                        <x-status-badge tone="ghost">{{ __("values.$eq") }}</x-status-badge>
                                    @endforeach
                                    @foreach ($room->requirements as $req)
                                        <x-status-badge tone="warning" :title="$req->note ?? ''">
                                            {{ $req->kind->label() }}@if ($req->level): {{ $req->level }}@endif
                                        </x-status-badge>
                                    @endforeach
                                </div>
                            </td>
                            <td>
                                @if ($room->is_active)
                                    <x-status-badge tone="success">{{ __('Aktiv') }}</x-status-badge>
                                @else
                                    <x-status-badge tone="ghost">{{ __('Inaktiv') }}</x-status-badge>
                                @endif
                            </td>
                            <td class="text-right whitespace-nowrap">
                                @can('update', $room)
                                    <x-icon-btn icon="edit"
                                                data-entry-modal-trigger
                                                :href="route('rooms.edit', $room).'?dialog=1'"
                                                :label="__('Bearbeiten')" />
                                @endcan
                                @can('delete', $room)
                                    <x-action-form :action="route('rooms.destroy', $room)" method="DELETE"
                                          :confirm="__('Raum wirklich löschen?')"
                                          :confirm-label="__('Löschen')">
                                        <x-icon-btn icon="delete" tone="error" type="submit" :label="__('Löschen')" />
                                    </x-action-form>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <x-table.empty :colspan="7"
                            icon="meeting_room"
                            :title="__('Noch keine Räume angelegt')" compact />
                    @endforelse
            </x-table>

            <x-pagination :paginator="$rooms" standing />
        @endif
    </x-index-page>
@endsection
