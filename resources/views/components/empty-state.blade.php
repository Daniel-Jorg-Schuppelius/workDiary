{{--
  Created on   : Thu May 14 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : empty-state.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
@props([
    'icon'    => null,
    'title'   => null,
    'message' => null,
    'tone'    => 'ghost',
    'compact' => false,
    'framed'  => false,
    'wide'    => false,
])

{{--
    <x-empty-state> — Standard-Anzeige für „keine Daten".

    Vereinheitlichter Default (tone="ghost"): graues Feld (bg-base-200) im
    umgebenden weißen Karten-Container. Andere `tone`-Werte (primary, success,
    warning, error, info) behalten die akzentuierten Varianten.

    Wird kein umgebender weißer Container verwendet, kann `framed` gesetzt
    werden – dann rendert die Komponente sich selbst als weiße `<x-card>`-artige
    Box (border + bg-base-100 + shadow-xs) und zeichnet das Empty-State-Feld
    als grauen Akzent darin. So muss man nicht zusätzlich `<x-card>` außen
    herum schreiben.

    Props:
      - icon    : optional, HTML/SVG-Icon-Markup
      - title   : optionale Überschrift
      - message : optionaler Beschreibungstext
      - tone    : ghost (Default, grau) | primary | success | warning | error | info
      - compact : kleinere Variante (geringeres Padding, ohne Standard-Message), z. B. innerhalb Tabellenzellen
      - framed  : true = umgibt sich selbst mit der weißen Karten-Optik
--}}

@php
    $icon = $icon ?? '<span class="material-symbols-outlined" aria-hidden="true">inbox</span>';
    // Komfort: ein bloßer Name („receipt_long") wird als Material-Symbol
    // interpretiert; volles Markup ('<span …>') wird unverändert gerendert.
    if ($icon !== null && ! str_contains($icon, '<')) {
        $icon = '<span class="material-symbols-outlined" aria-hidden="true">' . e($icon) . '</span>';
    }
    $title = $title ?? __('Keine Einträge vorhanden');
    // Kompakt (Kachel, Tabellenzeile, Seitenleiste) ohne Standardzeile — dort steht sie meist unter einer Aussage, zu der sie nicht passt.
    $message = $message ?? ($compact ? null : __('Für die aktuelle Auswahl wurden keine Daten gefunden.'));

    $toneClass = [
        'primary' => 'bg-primary/5 text-primary',
        'success' => 'bg-success/5 text-success',
        'warning' => 'bg-warning/5 text-warning',
        'error'   => 'bg-error/5 text-error',
        'info'    => 'bg-info/5 text-info',
        'ghost'   => 'bg-base-200 text-base-content/70',
    ][$tone] ?? 'bg-base-200 text-base-content/70';

    $padding = $compact ? 'px-4 py-6' : 'px-6 py-10';
@endphp

@if ($framed)
<div class="wd-card rounded-box border border-base-300 bg-base-100 p-4 shadow-xs">
@endif

<div {{ $attributes->class([
    "wd-empty-state flex flex-col items-center justify-center gap-2 rounded-box text-center",
    $padding,
    $toneClass,
]) }}>
    @if ($icon)
        <div class="text-3xl opacity-70">
            {!! $icon !!}
        </div>
    @endif

    @if ($title)
        <h3 class="font-['Space_Grotesk'] text-base font-semibold text-base-content">{{ $title }}</h3>
    @endif

    @if ($message)
        <p class="{{ $wide ? 'max-w-3xl' : 'max-w-prose' }} text-sm text-base-content/70">{{ $message }}</p>
    @endif

    @isset($action)
        <div class="mt-2">
            {{ $action }}
        </div>
    @elseif (! $compact)
        {{-- Nächster Schritt (Phase 201): empty-next.js setzt hier „Filter zurücksetzen“
             oder die Anlegen-Aktion der Seiten-Toolbar ein. --}}
        <div class="mt-2" data-empty-next hidden></div>
    @endisset

    {{ $slot }}
</div>

@if ($framed)
</div>
@endif
