{{--
  Created on   : Sat May 23 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : index.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
@extends('layouts.app')

@section('title', __('Klassifikationen'))
@section('nav-title', __('Klassifikationen'))

@section('content')
<x-index-page :subtitle="__('Plattform-Defaults vergleichen und organisationsspezifische Werte pflegen für :org.', ['org' => $organization->name])">
    <x-slot:actions>
        @can('create', \App\Models\Classification\Classification::class)
            <x-icon-btn icon="upload" size="sm"
                        data-entry-modal-trigger
                        :href="route('admin.classifications.import.form')"
                        show-label>{{ __('CSV-Import') }}</x-icon-btn>
            <x-icon-btn icon="add" tone="primary" size="sm"
                        data-entry-modal-trigger
                        :href="route('admin.classifications.create')"
                        show-label>{{ __('Klassifikation anlegen') }}</x-icon-btn>
        @endcan
    </x-slot:actions>

    @foreach ($domains as $domain)
        @php
            /** @var \Illuminate\Support\Collection<int, \App\Models\Classification\Classification> $platformRows */
            /** @var \Illuminate\Support\Collection<int, \App\Models\Classification\Classification> $orgRows */
            $platformRows = $platformByDomain->get($domain->value, collect());
            $orgRows = $orgByDomain->get($domain->value, collect());
            $orgRowsByCode = $orgRows->keyBy('code');
        @endphp
        <section class="space-y-4">
            <div class="flex items-center justify-between gap-4">
                <div>
                    <h2 class="text-lg font-semibold">{{ $domain->label() }}</h2>
                    <p class="text-sm text-muted">{{ __('Domain: :domain', ['domain' => $domain->value]) }}</p>
                </div>
                @can('create', \App\Models\Classification\Classification::class)
                    <x-icon-btn icon="add_circle" size="xs" tone="primary"
                                data-entry-modal-trigger
                                :href="route('admin.classifications.create', ['domain' => $domain->value])"
                                show-label>{{ __('Org-Wert anlegen') }}</x-icon-btn>
                @endcan
            </div>

            <div class="grid grid-cols-1 xl:grid-cols-2 gap-6">
                <section class="space-y-3">
                    <h3 class="text-base font-semibold">{{ __('Organisationswerte') }}</h3>
                    <form id="classification-reorder-{{ $domain->value }}" method="POST" action="{{ route('admin.classifications.reorder', $domain->value) }}">
                        @csrf
                    </form>
                    <x-table>
                        <x-slot:head>
                            <tr>
                                <th>{{ __('Code') }}</th>
                                <th>{{ __('Bezeichnung') }}</th>
                                <th>{{ __('Sortierung') }}</th>
                                <th>{{ __('Status') }}</th>
                                <th></th>
                            </tr>
                        </x-slot:head>
                        @forelse ($orgRows as $classification)
                            <tr>
                                <td class="font-mono text-sm">{{ $classification->code }}</td>
                                <td>
                                    <div class="font-medium">{{ $classification->label }}</div>
                                    @if ($classification->description)
                                        <div class="text-xs text-muted">{{ $classification->description }}</div>
                                    @endif
                                </td>
                                <td>{{ $classification->sort_order }}</td>
                                <td>
                                    <input type="number" @cannot('create', \App\Models\Classification\Classification::class) disabled @endcannot
                                           form="classification-reorder-{{ $domain->value }}"
                                           name="sort_map[{{ $classification->id }}]"
                                           value="{{ old('sort_map.' . $classification->id, $classification->sort_order) }}"
                                           class="input input-bordered input-sm w-24"
                                           min="0"
                                           max="100000" />
                                </td>
                                <td>
                                    <x-status-badge size="xs" :tone="$classification->active ? 'success' : 'ghost'">
                                        {{ $classification->active ? __('Aktiv') : __('Inaktiv') }}
                                    </x-status-badge>
                                    @if (! $classification->active && $classification->deprecated_at)
                                        <div class="mt-1 text-xs text-muted" title="{{ __('Nicht mehr neu wählbar, für historische Daten weiterhin lesbar.') }}">
                                            {{ __('Stillgelegt am :date', ['date' => $classification->deprecated_at->orgTz()->fdate()]) }}
                                        </div>
                                    @endif
                                </td>
                                <td class="text-right whitespace-nowrap">
                                    @can('update', $classification)
                                        <x-icon-btn icon="edit" size="xs"
                                                    data-entry-modal-trigger
                                                    :href="route('admin.classifications.edit', $classification)"
                                                    :title="__('Bearbeiten')" />
                                    @endcan
                                    @can('update', $classification)
                                        @if ($classification->active)
                                            <form method="POST" action="{{ route('admin.classifications.deactivate', $classification) }}" class="inline">
                                                @csrf
                                                <x-icon-btn type="submit" icon="block" size="xs"
                                                            :title="__('classification.action.deactivate')"
                                                            data-confirm-dialog data-confirm-message="{{ __('classification.action.deactivate_confirm') }}" />
                                            </form>
                                        @endif
                                    @endcan
                                    @can('delete', $classification)
                                        <form method="POST" action="{{ route('admin.classifications.destroy', $classification) }}" class="inline">
                                            @csrf @method('DELETE')
                                            <x-icon-btn type="submit" icon="delete" size="xs" tone="error"
                                                        :title="__('Löschen')"
                                                        data-confirm-dialog data-confirm-message="{{ __('Klassifikation wirklich löschen?') }}" data-confirm-tone="error" />
                                        </form>
                                    @endcan
                                </td>
                            </tr>
                        @empty
                            <x-table.empty :colspan="5" icon="category" :title="__('Noch keine organisationsspezifischen Werte vorhanden.')" compact />
                        @endforelse
                    </x-table>
                    @can('create', \App\Models\Classification\Classification::class)
                        @if ($orgRows->isNotEmpty())
                            <div class="flex justify-end">
                                <x-button type="submit" tone="outline" icon="swap_vert" class="gap-2"
                                        form="classification-reorder-{{ $domain->value }}">
                                    {{ __('Reihenfolge speichern') }}
                                </x-button>
                            </div>
                        @endif
                    @endcan
                </section>

                <section class="space-y-3">
                    <h3 class="text-base font-semibold">{{ __('Plattform-Defaults') }}</h3>
                    <x-table>
                        <x-slot:head>
                            <tr>
                                <th>{{ __('Code') }}</th>
                                <th>{{ __('Standard') }}</th>
                                <th>{{ __('Org-Stand') }}</th>
                                <th></th>
                            </tr>
                        </x-slot:head>
                        @forelse ($platformRows as $classification)
                            @php $override = $orgRowsByCode->get($classification->code); @endphp
                            <tr>
                                <td class="font-mono text-sm">{{ $classification->code }}</td>
                                <td>
                                    <div class="font-medium">{{ $classification->label }}</div>
                                    <div class="text-xs text-muted">{{ __('Sortierung: :sort', ['sort' => $classification->sort_order]) }}</div>
                                </td>
                                <td>
                                    @if ($override)
                                        <div class="font-medium">{{ $override->label }}</div>
                                        <x-status-badge size="xs" :tone="$override->active ? 'info' : 'warning'">
                                            {{ $override->active ? __('Override') : __('Deaktiviert') }}
                                        </x-status-badge>
                                    @else
                                        <span class="text-sm text-muted">{{ __('Kein Override') }}</span>
                                    @endif
                                </td>
                                <td class="text-right whitespace-nowrap">
                                    @can('create', \App\Models\Classification\Classification::class)
                                        <x-icon-btn icon="edit_square" size="xs"
                                                    data-entry-modal-trigger
                                                    :href="route('admin.classifications.create', ['source' => $classification->sqid])"
                                                    :title="__('Override anlegen')" />
                                    @endcan
                                    @can('deactivateDefault', \App\Models\Classification\Classification::class)
                                    <form method="POST" action="{{ route('admin.classifications.deactivate-default', $classification) }}" class="inline">
                                        @csrf
                                        <x-icon-btn type="submit" icon="block" size="xs" tone="warning"
                                                    :title="__('Standard deaktivieren')"
                                                    data-confirm-dialog data-confirm-message="{{ __('Plattform-Default für diese Organisation deaktivieren?') }}" data-confirm-tone="error" />
                                    </form>
                                    @endcan
                                </td>
                            </tr>
                        @empty
                            <x-table.empty :colspan="4" icon="category" :title="__('Keine Plattform-Defaults vorhanden.')" compact />
                        @endforelse
                    </x-table>
                </section>
            </div>
        </section>
    @endforeach
</x-index-page>
@endsection
