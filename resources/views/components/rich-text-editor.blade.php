{{--
  Created on   : Fri Dec 18 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : rich-text-editor.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
@props([
    'name',
    'id' => null,
    'label' => null,
    'value' => null,         // HTML im Schema des Editors; der Server bereinigt es vor dem Speichern ohnehin
    'placeholder' => null,
    'span' => null,
    'error' => null,
    'hint' => null,
    'insertions' => [],      // Wert => Bezeichnung; fügt den Wert als Text an der Schreibmarke ein (z. B. Platzhalter)
])

{{--
    <x-rich-text-editor> — formatierter Text mit festem Schema (MVP-2090):
    Absätze, Zeilenumbruch, Fett, Kursiv, Unterstrichen, Listen und Links
    (https, mailto). Das verborgene Feld trägt das HTML; rich-text-editor.js
    lädt TipTap erst, wenn ein Editor auf der Seite steht. Andere Skripte
    setzen Inhalt an der Schreibmarke über das Ereignis `rich-text:insert`
    ({ detail: { html } } bzw. { detail: { text } }) am Element mit
    `data-rich-text-editor`.
--}}

@php
    $errorKey = $error ?? $name;
    $hasError = $errorKey && $errors->has($errorKey);
    $fieldId = $id ?? $name;
    $labelId = $fieldId . '-label';
    $hintId = $hint ? $fieldId . '-hint' : null;
    $errorId = $hasError ? $fieldId . '-error' : null;
    $describedBy = implode(' ', array_filter([$hintId, $errorId]));
    $wrapperClass = 'fieldset' . ($span ? ' md:col-span-' . (int) $span : '');
    $commands = [
        ['bold', 'format_bold'],
        ['italic', 'format_italic'],
        ['underline', 'format_underlined'],
        ['bulletList', 'format_list_bulleted'],
        ['orderedList', 'format_list_numbered'],
        ['link', 'link'],
        ['unlink', 'link_off'],
        ['undo', 'undo'],
        ['redo', 'redo'],
    ];
@endphp

<div {{ $attributes->class([$wrapperClass]) }} data-rich-text-editor
     data-rich-text-placeholder="{{ $placeholder ?? '' }}"
     data-rich-text-labelledby="{{ $label ? $labelId : '' }}"
     data-rich-text-describedby="{{ $describedBy }}"
     data-rich-text-invalid="{{ $hasError ? '1' : '' }}">
    @if ($label)
        <span class="fieldset-label" id="{{ $labelId }}">{{ $label }}</span>
    @endif
    <input type="hidden" name="{{ $name }}" id="{{ $fieldId }}" value="{{ $value }}" data-rich-text-value>

    <div @class(['rounded-box border bg-base-100 focus-within:outline-2 focus-within:outline-offset-2 focus-within:outline-primary', 'border-error' => $hasError, 'border-base-300' => ! $hasError])>
        <div role="toolbar" aria-label="{{ __('rich_text.toolbar') }}" class="flex flex-wrap items-center gap-0.5 border-b border-base-300 p-1" data-rich-text-toolbar>
            @foreach ($commands as [$command, $icon])
                <x-icon-btn :icon="$icon" size="xs" :label="__('rich_text.command.' . $command)" disabled
                            class="aria-pressed:bg-base-300" data-rich-text-command="{{ $command }}" />
            @endforeach
            @if ($insertions !== [])
                <select class="select select-xs ms-auto w-auto" aria-label="{{ __('rich_text.insert') }}" data-rich-text-insert disabled>
                    <option value="">{{ __('rich_text.insert') }}</option>
                    @foreach ($insertions as $insertValue => $insertLabel)
                        <option value="{{ $insertValue }}">{{ $insertLabel }}</option>
                    @endforeach
                </select>
            @endif
        </div>

        <div class="flex flex-wrap items-center gap-2 border-b border-base-300 p-2" data-rich-text-link-panel hidden>
            <label class="sr-only" for="{{ $fieldId }}-link">{{ __('rich_text.link.label') }}</label>
            <input type="text" id="{{ $fieldId }}-link" class="input input-sm grow" inputmode="url" autocomplete="off"
                   placeholder="https://example.test" data-rich-text-link-input>
            <x-button size="sm" tone="primary" icon="check" data-rich-text-link-apply>{{ __('rich_text.link.apply') }}</x-button>
            <x-button size="sm" tone="ghost" icon="close" data-rich-text-link-cancel>{{ __('rich_text.link.cancel') }}</x-button>
            <p class="w-full text-xs text-error" role="alert" data-rich-text-link-error hidden>{{ __('rich_text.link.invalid') }}</p>
        </div>

        <div class="min-h-48 px-3 py-2" data-rich-text-surface>
            <p class="text-sm text-muted" data-rich-text-loading>{{ __('rich_text.loading') }}</p>
        </div>
    </div>

    @if ($hint)
        <p id="{{ $hintId }}" class="text-xs text-muted mt-1">{{ $hint }}</p>
    @endif
    @if ($hasError)
        <p id="{{ $errorId }}" class="text-error text-sm">{{ $errors->first($errorKey) }}</p>
    @endif
</div>
