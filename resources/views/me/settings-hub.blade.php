{{--
  Created on   : Thu Dec 10 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : settings-hub.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
@extends('layouts.app')

@section('title', __('scope.settings.title'))
@section('nav-title', __('scope.settings.title'))

@php
    /** @var list<array{key: string, label: string, icon: string, items: list<array<string, mixed>>}> $groups */
@endphp

@section('content')
    <x-page-shell>
        <x-slot:toolbar>
            <x-page-toolbar :subtitle="__('scope.settings.subtitle')">
                <x-slot:actions>
                    <label class="input input-sm input-bordered flex w-64 max-w-full items-center gap-2" data-toolbar-placement="bar">
                        <x-icon name="search" class="text-base opacity-60" />
                        <input type="search" class="grow" data-settings-filter autocomplete="off"
                               placeholder="{{ __('scope.settings.search') }}" aria-label="{{ __('scope.settings.search') }}">
                    </label>
                </x-slot:actions>
            </x-page-toolbar>
        </x-slot:toolbar>

        <div class="grid gap-4 lg:grid-cols-[14rem_minmax(0,1fr)]" data-settings-hub>
            <nav class="hidden lg:block" aria-label="{{ __('scope.settings.outline') }}">
                <ul class="menu sticky top-4 w-full rounded-box border border-base-300 bg-base-100 p-2 shadow-xs">
                    @foreach ($groups as $group)
                        <li data-settings-outline="{{ $group['key'] }}">
                            <a href="#settings-{{ $group['key'] }}" class="flex items-center gap-2">
                                <x-icon :name="$group['icon']" class="text-base opacity-70" />
                                <span class="truncate">{{ $group['label'] }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            </nav>

            <div class="flex min-w-0 flex-col gap-4">
                @foreach ($groups as $group)
                    <section id="settings-{{ $group['key'] }}" class="scroll-mt-4" data-settings-group="{{ $group['key'] }}">
                        <x-card :title="$group['label']" :icon="$group['icon']">
                            <div class="grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
                                @foreach ($group['items'] as $item)
                                    <a href="{{ route($item['route'], $item['route_params'] ?? []) }}"
                                       @if (! empty($item['modal'])) data-entry-modal-trigger @endif
                                       data-settings-item="{{ mb_strtolower($item['label'] . ' ' . $group['label']) }}"
                                       class="flex items-center gap-3 rounded-field border border-base-300 px-3 py-2 transition hover:border-primary hover:bg-base-200">
                                        <x-icon :name="$item['icon'] ?? 'tune'" class="text-[1.2rem] shrink-0 opacity-70" />
                                        <span class="min-w-0 flex-1 truncate text-sm font-medium">{{ $item['label'] }}</span>
                                        @if (! empty($item['badge']))
                                            <x-status-badge tone="warning" class="shrink-0">{{ $item['badge'] > 99 ? '99+' : $item['badge'] }}</x-status-badge>
                                        @endif
                                    </a>
                                @endforeach
                            </div>
                        </x-card>
                    </section>
                @endforeach
                <x-empty-state icon="search_off" :title="__('scope.settings.empty')" data-settings-empty hidden />
            </div>
        </div>
    </x-page-shell>
@endsection
