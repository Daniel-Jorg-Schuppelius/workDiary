{{--
  Created on   : Mon Dec 14 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : text-block-field.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
@props([
    'name',
    'id' => null,
    'label' => null,
    'options' => [],    // [{key, name, text}] aus DocumentTexts; ohne Bausteine bleibt das einfache Textfeld
    'default' => '',    // Text der Standardbausteine: gilt als unberührt und kehrt ohne Auswahl zurück
    'value' => null,
    'rows' => 4,
    'maxlength' => 5000,
    'error' => null,
    'hint' => null,
    'placeholder' => null,
])
{{-- Textfeld mit Auswahl eines Textbausteins (Feature 186). Die Auswahl belegt das Feld über den
     Binder `data-prefill-from`; eine eigene Eingabe überschreibt sie nie. --}}
@php
    $fieldId = $id ?? 'text-block-' . trim((string) preg_replace('/[^a-z0-9]+/i', '-', $name), '-');
    $picker = 'text_block_for_' . str_replace(['[', ']'], ['_', ''], $name);
@endphp
<div class="space-y-2">
    <x-text-block-select :for="$name" :id="$fieldId . '-block'" :options="$options" :label="($label ? $label . ': ' : '') . __('textblocks.document.choose')" />
    {{-- Ohne Bausteine gibt es keine Auswahl; der Binder bleibt dann ohne Wirkung. --}}
    <x-textarea-field :name="$name" :id="$fieldId" :label="$label" :rows="$rows" :maxlength="$maxlength" :error="$error" :hint="$hint"
                      :placeholder="$placeholder" :value="$value ?? $default"
                      :data-prefill-from="$picker" data-prefill-key="text" :data-prefill-default="$default" />
</div>
