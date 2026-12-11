{{--
  Created on   : Fri Dec 11 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : nav-quick.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
@props([
    'bookmarks' => [],
    'recent' => [],
])

{{--
    <x-nav-quick> — Lesezeichen und zuletzt besuchte Seiten über einem
    Navigationsverzeichnis. Lesezeichen sind die des Benutzermenüs
    (\App\Models\Platform\UserBookmark); der Knopf an einer Kachel setzt eines.
--}}

@php
    /** @var iterable<\App\Models\Platform\UserBookmark> $bookmarks */
    /** @var list<array<string, mixed>> $recent */
    $bookmarks = collect($bookmarks);
@endphp

<div class="grid items-start gap-3 lg:grid-cols-2" data-nav-quick>
    <x-card :title="__('Lesezeichen')" icon="bookmark" :count="$bookmarks->count() ?: null">
        <x-slot:actions>
            <x-button href="{{ route('bookmarks.index') }}" tone="ghost" size="xs" icon="tune">{{ __('Verwalten') }}</x-button>
        </x-slot:actions>
        @if ($bookmarks->isEmpty())
            <p class="text-sm text-muted">{{ __('scope.area.bookmarks_empty') }}</p>
        @else
            <div class="grid gap-0.5 sm:grid-cols-2">
                @foreach ($bookmarks as $bookmark)
                    <a href="{{ $bookmark->url }}" class="flex min-w-0 items-center gap-2.5 rounded-field px-2 py-1.5 transition hover:bg-base-200">
                        <span class="flex size-7 shrink-0 items-center justify-center rounded-field bg-base-200 text-base-content/70">
                            <x-icon :name="$bookmark->icon ?: 'bookmark'" class="text-[1.05rem]" />
                        </span>
                        <span class="truncate text-sm">{{ $bookmark->label }}</span>
                    </a>
                @endforeach
            </div>
        @endif
    </x-card>
    <x-card :title="__('scope.area.recent')" icon="history">
        @if ($recent === [])
            <p class="text-sm text-muted">{{ __('scope.area.recent_empty') }}</p>
        @else
            <div class="grid gap-0.5 sm:grid-cols-2">
                @foreach ($recent as $item)
                    <x-nav-tile dense :item="$item" tone="neutral" :star="false" />
                @endforeach
            </div>
        @endif
    </x-card>
</div>
