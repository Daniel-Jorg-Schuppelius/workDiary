{{--
  Created on   : Thu Dec 10 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : area.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
@extends('layouts.app')

@section('title', $group['label'])
@section('nav-title', $group['label'])

@php
    /** @var array<string, mixed> $section */
    /** @var array<string, mixed> $group */
    /** @var list<array<string, mixed>> $siblings */
@endphp

@section('content')
    <x-page-shell>
        <x-slot:toolbar>
            <x-page-toolbar :subtitle="__('scope.area.subtitle', ['section' => $section['label']])">
                <x-slot:actions>
                    <x-button href="{{ route('me.functions') }}" tone="ghost" size="sm" icon="apps">{{ __('scope.nav.functions') }}</x-button>
                </x-slot:actions>
            </x-page-toolbar>
        </x-slot:toolbar>

        @if (count($siblings) > 1)
            <x-tab-nav :items="array_map(static fn (array $g): array => [
                'label' => $g['label'],
                'icon' => $g['icon'] ?? null,
                'route' => 'nav.area',
                'params' => [$g['key']],
                'active' => $g['key'] === $group['key'],
            ], $siblings)" />
        @endif

        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-4">
            @foreach ($group['items'] as $item)
                <x-card as="a" padding="px-4 py-3" :href="route($item['route'], $item['route_params'] ?? [])"
                        :data-entry-modal-trigger="! empty($item['modal'])"
                        class="flex items-center gap-3 transition hover:border-primary hover:shadow-md">
                    <span class="flex size-10 shrink-0 items-center justify-center rounded-field bg-primary/10 text-primary">
                        <x-icon :name="$item['icon'] ?? 'circle'" class="text-[1.4rem]" />
                    </span>
                    <span class="min-w-0 flex-1 font-medium">{{ $item['label'] }}</span>
                    <x-icon name="chevron_right" class="shrink-0 text-base opacity-40" />
                </x-card>
            @endforeach
        </div>
    </x-page-shell>
@endsection
