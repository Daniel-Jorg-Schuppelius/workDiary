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
                        <input type="search" class="grow" data-nav-filter autocomplete="off"
                               placeholder="{{ __('scope.settings.search') }}" aria-label="{{ __('scope.settings.search') }}">
                    </label>
                </x-slot:actions>
            </x-page-toolbar>
        </x-slot:toolbar>

        <div class="grid gap-4 lg:grid-cols-[14rem_minmax(0,1fr)]" data-nav-directory data-favorite-url="{{ route('me.navigation.favorite') }}">
            <nav class="hidden lg:block" aria-label="{{ __('scope.settings.outline') }}">
                <ul class="menu sticky top-4 w-full rounded-box border border-base-300 bg-base-100 p-2 shadow-xs">
                    @foreach ($groups as $group)
                        <li data-nav-outline="{{ $group['key'] }}">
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
                    <section id="settings-{{ $group['key'] }}" class="scroll-mt-4" data-nav-group="{{ $group['key'] }}">
                        <x-card :title="$group['label']" :icon="$group['icon']" :count="count($group['items'])">
                            <div class="grid gap-x-3 gap-y-0.5 sm:grid-cols-2 xl:grid-cols-3">
                                @foreach ($group['items'] as $item)
                                    <x-nav-tile dense :item="$item" tone="neutral" :context="$group['label']" />
                                @endforeach
                            </div>
                        </x-card>
                    </section>
                @endforeach
                <x-empty-state icon="search_off" :title="__('scope.settings.empty')" data-nav-empty hidden />
            </div>
        </div>
    </x-page-shell>
@endsection
