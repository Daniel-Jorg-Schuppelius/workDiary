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
    /** @var list<array{key: string, label: string, hint: string, icon: string, tone: string, items: list<array<string, mixed>>}> $groups */
    /** @var list<array{tone: string, context: string, item: array<string, mixed>}> $bookmarked */
@endphp

@section('content')
    <x-page-shell class="motion-safe:scroll-smooth max-md:overflow-visible">
        <x-slot:toolbar>
            <x-page-toolbar :subtitle="__('scope.settings.subtitle')">
                <x-slot:actions>
                    <label class="input input-sm input-bordered flex w-72 max-w-full items-center gap-2" data-toolbar-placement="bar">
                        <x-icon name="search" class="text-base opacity-60" />
                        <input type="search" class="grow" data-nav-filter autocomplete="off"
                               placeholder="{{ __('scope.settings.search') }}" aria-label="{{ __('scope.settings.search') }}">
                        <kbd class="kbd kbd-xs opacity-60" aria-hidden="true">/</kbd>
                    </label>
                </x-slot:actions>
            </x-page-toolbar>
        </x-slot:toolbar>

        <div class="flex flex-col gap-4 lg:grid lg:grid-cols-[15rem_minmax(0,1fr)]" data-nav-directory data-favorite-url="{{ route('me.navigation.favorite') }}">
            {{-- Breit: stehende Spalte; schmal: waagerechte Leiste über den Gruppen. --}}
            <nav class="sticky top-0 z-10 min-w-0 max-w-full max-md:top-1.5 lg:self-start" aria-label="{{ __('scope.settings.outline') }}">
                <ul class="nav-outline">
                    @foreach ($groups as $group)
                        <li data-nav-outline="{{ $group['key'] }}" class="nav-tone-{{ $group['tone'] }}">
                            <a href="#settings-{{ $group['key'] }}" title="{{ $group['hint'] }}">
                                <span class="nav-chip flex size-7 shrink-0 items-center justify-center rounded-field"><x-icon :name="$group['icon']" class="text-[1.05rem]" /></span>
                                <span class="min-w-0 flex-1 truncate">{{ $group['label'] }}</span>
                                <span class="text-xs tabular-nums text-muted max-lg:hidden" data-nav-count="{{ $group['key'] }}">{{ count($group['items']) }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            </nav>

            <div class="@container flex min-w-0 flex-col gap-4">
                @if ($bookmarked !== [])
                    <x-card :title="__('Lesezeichen')" icon="bookmark" data-nav-quick>
                        <x-slot:actions>
                            <x-button href="{{ route('bookmarks.index') }}" tone="ghost" size="xs" icon="tune">{{ __('Verwalten') }}</x-button>
                        </x-slot:actions>
                        <div class="grid gap-1 @lg:grid-cols-2 @4xl:grid-cols-3">
                            @foreach ($bookmarked as $mark)
                                <x-nav-tile dense describe tone="group" :class="'nav-tone-' . $mark['tone']" :item="$mark['item']" :context="$mark['context']" />
                            @endforeach
                        </div>
                    </x-card>
                @endif

                @foreach ($groups as $group)
                    <section id="settings-{{ $group['key'] }}" class="nav-section nav-tone-{{ $group['tone'] }}" data-nav-group="{{ $group['key'] }}" aria-labelledby="settings-{{ $group['key'] }}-title">
                        <x-card>
                            <div class="mb-3 flex items-center gap-3">
                                <span class="nav-chip-solid flex size-11 shrink-0 items-center justify-center rounded-box"><x-icon :name="$group['icon']" class="text-[1.5rem]" /></span>
                                <div class="min-w-0">
                                    <h2 id="settings-{{ $group['key'] }}-title" class="font-['Space_Grotesk'] text-base font-semibold text-base-content">
                                        {{ $group['label'] }} <span class="font-normal text-muted">(<span data-nav-count="{{ $group['key'] }}">{{ count($group['items']) }}</span>)</span>
                                    </h2>
                                    <p class="text-xs text-muted">{{ $group['hint'] }}</p>
                                </div>
                            </div>
                            <div class="grid gap-1 @lg:grid-cols-2 @4xl:grid-cols-3">
                                @foreach ($group['items'] as $item)
                                    <x-nav-tile dense describe tone="group" :item="$item" :context="$group['label']" />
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
