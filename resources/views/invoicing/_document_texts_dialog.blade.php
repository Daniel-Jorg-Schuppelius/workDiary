{{--
  Created on   : Mon Dec 14 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _document_texts_dialog.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Dialog: Einleitung, Bedingungen und Schluss am Belegentwurf (Feature 186, MVP-2009).
     Variablen: $document, $number, $action, $slots, $options (Position → Bausteine), $placeholders. --}}
<x-modal
    :title="__('textblocks.document.edit')"
    :eyebrow="$number"
    icon="text_snippet"
    tone="primary"
    size="wide"
    :action="$action"
    method="PUT"
    :form-data="['data-entry-form' => '']"
    :submit-label="__('textblocks.action.submit')">
    <div class="space-y-4">
        <p class="text-xs text-muted">{{ __('textblocks.document.hint') }}</p>
        @foreach ($slots as $slot)
            @php $text = (string) old($slot->column(), $document->getAttribute($slot->column())); @endphp
            {{-- Der gespeicherte Text gilt als unberührt: Eine ausdrücklich gewählte Vorlage ersetzt ihn, ohne Auswahl kehrt er zurück. --}}
            <x-text-block-field :name="$slot->column()" :label="$slot->label()" :options="$options[$slot->value]" :default="$text" :value="$text" />
        @endforeach
        @include('invoicing._text_placeholders', ['placeholders' => $placeholders])
    </div>
</x-modal>
