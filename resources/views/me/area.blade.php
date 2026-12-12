{{--
  Created on   : Thu Dec 10 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : area.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
@extends('layouts.app')

@php
    /** @var array<string, mixed> $section */
    /** @var list<array<string, mixed>> $groups */
    /** @var string|null $current */
    /** @var \Illuminate\Support\Collection<int, \App\Models\Platform\UserBookmark> $bookmarks */
    /** @var list<array<string, mixed>> $recent */
    $tones = ['primary', 'secondary', 'accent', 'info'];
    $toneOf = [];
    foreach ($groups as $i => $g) {
        $toneOf[$g['key']] = $tones[$i % count($tones)];
    }
    $focused = array_values(array_filter($groups, static fn (array $g): bool => $current === null || $g['key'] === $current));
    $others = array_values(array_filter($groups, static fn (array $g): bool => $current !== null && $g['key'] !== $current));
    $pageTitle = $current !== null ? $focused[0]['label'] : $section['label'];
@endphp

@section('title', $pageTitle)
@section('nav-title', $pageTitle)

@section('content')
    <x-page-shell>
        <x-slot:toolbar>
            <x-page-toolbar :subtitle="$current !== null ? __('scope.area.subtitle', ['section' => $section['label']]) : __('scope.area.subtitle_section')">
                <x-slot:actions>
                    <label class="input input-sm input-bordered flex w-64 max-w-full items-center gap-2" data-toolbar-placement="bar">
                        <x-icon name="search" class="text-base opacity-60" />
                        <input type="search" class="grow" data-nav-filter autocomplete="off"
                               placeholder="{{ __('scope.area.search') }}" aria-label="{{ __('scope.area.search') }}">
                        <kbd class="kbd kbd-xs opacity-60" aria-hidden="true">/</kbd>
                    </label>
                    <x-button href="{{ route('me.functions') }}" tone="ghost" size="sm" icon="apps">{{ __('scope.nav.functions') }}</x-button>
                </x-slot:actions>
            </x-page-toolbar>
        </x-slot:toolbar>

        <div class="flex flex-col gap-4" data-nav-directory data-favorite-url="{{ route('me.navigation.favorite') }}">
            <x-nav-quick :bookmarks="$bookmarks" :recent="$recent" />

            @if ($current !== null && count($groups) > 1)
                <x-tab-nav :items="array_map(static fn (array $g): array => [
                    'label' => $g['label'],
                    'icon' => $g['icon'] ?? null,
                    'route' => 'nav.area',
                    'params' => [$g['key']],
                    'active' => $g['key'] === $current,
                ], $groups)" />
            @endif

            @foreach ($focused as $group)
                <section data-nav-group="{{ $group['key'] }}">
                    <x-card :title="$group['label']" :icon="$group['icon'] ?? null" :count="count($group['items'])">
                        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-4">
                            @foreach ($group['items'] as $item)
                                <x-nav-tile :item="$item" :tone="$toneOf[$group['key']]" :context="$group['label']" />
                            @endforeach
                        </div>
                    </x-card>
                </section>
            @endforeach

            @if ($others !== [])
                <div class="flex flex-col gap-3" data-nav-wrap>
                    <h2 class="px-1 text-xs font-semibold uppercase tracking-wider text-muted">{{ __('scope.area.more', ['section' => $section['label']]) }}</h2>
                    <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                        @foreach ($others as $other)
                            <section class="grid" data-nav-group="{{ $other['key'] }}">
                                <x-card :title="$other['label']" :icon="$other['icon'] ?? null" :count="count($other['items'])">
                                    <x-slot:actions>
                                        <x-button href="{{ route('nav.area', $other['key']) }}" tone="ghost" size="xs" icon="arrow_forward">{{ __('scope.area.open') }}</x-button>
                                    </x-slot:actions>
                                    <div class="grid gap-0.5">
                                        @foreach ($other['items'] as $item)
                                            <x-nav-tile dense :item="$item" :tone="$toneOf[$other['key']]" :context="$other['label']" />
                                        @endforeach
                                    </div>
                                </x-card>
                            </section>
                        @endforeach
                    </div>
                </div>
            @endif

            <x-empty-state icon="search_off" :title="__('scope.area.empty')" data-nav-empty hidden />
        </div>
    </x-page-shell>
@endsection
