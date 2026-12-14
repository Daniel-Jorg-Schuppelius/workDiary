{{--
  Created on   : Mon Dec 14 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : document-texts-card.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
@props([
    'document',              // Beleg mit DocumentTextHolder
    'editUrl' => null,       // Dialog „Texte bearbeiten“; nur mit Recht `editTexts` angeboten
    'except' => [],          // Positionen, die die Seite selbst zeigt (Angebot: Bedingungen mit KI-Übersetzung)
])
{{-- Einleitung, Bedingungen und Schluss, wie sie auf dem Beleg stehen (Feature 186, MVP-2009). --}}
@php
    $canEdit = $editUrl !== null && $document->textDocument() !== null && auth()->user()?->can('editTexts', $document);
    $texts = [];
    $hasText = false;
    foreach (\App\Enums\Invoicing\TextBlockSlot::onDocument() as $slot) {
        $text = $document->documentText($slot);
        $hasText = $hasText || $text !== null;
        if ($text !== null && ! in_array($slot, $except, true)) {
            $texts[$slot->label()] = $text;
        }
    }
@endphp
@if ($texts !== [] || $canEdit)
    <x-card :title="__('textblocks.document.title')">
        @if ($canEdit)
            <x-slot:actions>
                <x-icon-btn icon="edit" size="xs" data-entry-modal-trigger :href="$editUrl" show-label>{{ __('textblocks.document.edit') }}</x-icon-btn>
            </x-slot:actions>
        @endif
        @forelse ($texts as $label => $text)
            <div class="{{ $loop->first ? '' : 'mt-3' }}">
                <p class="text-xs font-medium text-muted">{{ $label }}</p>
                <p class="whitespace-pre-line text-sm">{{ $text }}</p>
            </div>
        @empty
            @unless ($hasText)
                <p class="text-sm text-muted">{{ __('textblocks.document.empty') }}</p>
            @endunless
        @endforelse
    </x-card>
@endif
