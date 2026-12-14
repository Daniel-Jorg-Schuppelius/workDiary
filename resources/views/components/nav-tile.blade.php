{{--
  Created on   : Fri Dec 11 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : nav-tile.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
@props([
    'item',
    'tone' => 'primary',
    'dense' => false,
    'describe' => false,
    'context' => '',
    'star' => true,
])

{{--
    <x-nav-tile> — ein Eintrag der Navigation als Kachel: Bereichsseiten,
    Einstellungsseite und Berichtsübersicht. `dense` ist die Zeile für Listen
    in Karten, mit `describe` samt Kurzbeschreibung. `tone="group"` nimmt die
    Farbe der umgebenden Gruppe (`nav-tone-*`).
    `context` ergänzt den Suchtext des Verzeichnis-Filters.
    Der Eintrag kann `hint` (Kurzbeschreibung), `badge` (offene Vorgänge) und
    `favorite` (Lesezeichen gesetzt) tragen (\App\Services\Navigation\NavigationDirectory::decorate()).
--}}

@php
    /** @var array<string, mixed> $item */
    $chip = match ($tone) {
        'secondary' => 'bg-secondary/10 text-secondary',
        'accent' => 'bg-accent/10 text-accent',
        'info' => 'bg-info/10 text-info',
        'neutral' => 'bg-base-200 text-base-content/70',
        'group' => 'nav-chip',
        default => 'bg-primary/10 text-primary',
    };
    $describe = $describe && $dense;
    $iconSize = $describe ? 'text-[1.25rem]' : ($dense ? 'text-[1.05rem]' : 'text-[1.4rem]');
    $badge = (int) ($item['badge'] ?? 0);
    $hint = (string) ($item['hint'] ?? '');
    $favorite = (bool) ($item['favorite'] ?? false);
    $starLabel = $favorite ? __('scope.area.unpin', ['name' => $item['label']]) : __('scope.area.pin', ['name' => $item['label']]);
@endphp

<div data-nav-item="{{ mb_strtolower(trim($item['label'] . ' ' . $context . ' ' . $hint)) }}"
     {{ $attributes->class([
         'group flex items-center transition',
         'rounded-box border border-base-300 bg-base-100 shadow-xs hover:-translate-y-px hover:border-primary hover:shadow-md' => ! $dense,
         'rounded-field hover:bg-base-200' => $dense,
     ]) }}>
    <a href="{{ route($item['route'], $item['route_params'] ?? []) }}"
       @if (! empty($item['modal'])) data-entry-modal-trigger @endif
       @if ($dense && $hint !== '') title="{{ $hint }}" @endif
       @class(['flex min-w-0 flex-1 items-center', 'gap-3 py-3 pl-4' => ! $dense, 'gap-2.5 py-1.5 pl-2' => $dense && ! $describe, 'gap-3 p-2' => $describe])>
        <span @class(['flex shrink-0 items-center justify-center rounded-field', $chip, 'size-10' => ! $dense, 'size-7' => $dense && ! $describe, 'size-9' => $describe])>
            <x-icon :name="$item['icon'] ?? 'arrow_forward'" :class="$iconSize" />
        </span>
        <span class="flex min-w-0 flex-1 flex-col">
            <span @class(['truncate', 'font-medium' => ! $dense || $describe, 'text-sm' => $dense])>{{ $item['label'] }}</span>
            @if ((! $dense || $describe) && $hint !== '')
                <span class="line-clamp-2 text-xs text-muted">{{ $hint }}</span>
            @endif
        </span>
        @if ($badge > 0)
            <x-status-badge tone="warning" class="shrink-0" :title="__('scope.area.open_items', ['count' => $badge])">{{ $badge > 99 ? '99+' : $badge }}</x-status-badge>
        @endif
    </a>
    @if ($star)
        <button type="button" data-nav-favorite="{{ $item['route'] }}" aria-pressed="{{ $favorite ? 'true' : 'false' }}"
                data-label-pin="{{ __('scope.area.pin', ['name' => $item['label']]) }}"
                data-label-unpin="{{ __('scope.area.unpin', ['name' => $item['label']]) }}"
                title="{{ $starLabel }}" aria-label="{{ $starLabel }}"
                @class([
                    'flex shrink-0 items-center justify-center rounded-field transition hover:text-primary focus-visible:opacity-100 group-hover:opacity-100',
                    'size-9 mr-2' => ! $dense,
                    'size-7 mr-1' => $dense,
                    'text-primary opacity-100' => $favorite,
                    'opacity-0' => ! $favorite,
                ])>
            <x-icon name="bookmark" :filled="$favorite" class="text-[1.15rem]" />
        </button>
    @endif
</div>
