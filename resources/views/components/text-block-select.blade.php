{{--
  Created on   : Mon Dec 14 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : text-block-select.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
@props([
    'for',              // Name des Textfelds; es trägt data-prefill-from="text_block_for_<name>" und data-prefill-key="text"
    'options' => [],    // [{key, name, text}] aus DocumentTexts; ohne Bausteine erscheint nichts
    'id' => null,
    'label' => null,
    'span' => null,
])
{{-- Auswahl eines Textbausteins für ein Textfeld (Feature 186). Eine eigene Eingabe überschreibt sie nie. --}}
@if ($options !== [])
    @php $picker = 'text_block_for_' . str_replace(['[', ']'], ['_', ''], $for); @endphp
    <x-select-field :name="$picker" :id="$id ?? $picker" :label="$label ?? __('textblocks.document.choose')" :span="$span">
        <option value="">{{ __('textblocks.document.choose_none') }}</option>
        @foreach ($options as $option)
            <option value="{{ $option['key'] }}" data-prefill-text="{{ $option['text'] }}">{{ $option['name'] }}</option>
        @endforeach
    </x-select-field>
@endif
