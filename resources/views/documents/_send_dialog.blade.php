{{--
  Created on   : Mon Aug 24 2026
  Author       : Daniel Jörg Schuppelius
  Filename     : _send_dialog.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Generischer Beleg-Versanddialog (Feature 128, MVP-692): Vorlage, Multi-Recipient (To/CC/BCC), Freitext, Queue-Dispatch --}}
<x-modal
    :title="$title"
    :eyebrow="$eyebrow"
    icon="mail"
    tone="primary"
    :action="$action"
    method="POST"
    :form-data="['data-entry-form' => '']"
    :submit-label="__('Senden')"
>
    <div class="space-y-4">

        {{-- Vorlagen-Auswahl (leer = eingebauter Fallback der Belegart) --}}
        <x-select-field name="template_id" :label="__('Vorlage')">
            @if ($templates->isEmpty())
                <option value="">{{ __('Standardtext (keine Vorlage hinterlegt)') }}</option>
            @endif
            @foreach ($templates as $tpl)
                <option value="{{ $tpl->sqid }}" @selected($tpl->id === $defaultTemplateId)>
                    {{ $tpl->name }}@if ($tpl->is_default) ({{ __('Standard') }})@endif
                </option>
            @endforeach
        </x-select-field>

        {{-- An (To) --}}
        <x-input-field name="to[]" :label="__('An (To, mehrere mit Komma)')" required :value="old('to') ? implode(', ', (array) old('to')) : $defaultTo"
                       placeholder="empfaenger@firma.de"
                       :hint="__('Mehrere Empfänger durch Komma trennen.')" />

        {{-- CC --}}
        <x-input-field name="cc[]" :label="__('CC (optional)')"
                       placeholder="cc@firma.de" />

        {{-- BCC --}}
        <x-input-field name="bcc[]" :label="__('BCC (optional)')"
                       placeholder="bcc@firma.de" />

        <label class="label cursor-pointer justify-start gap-2">
            <input type="checkbox" name="bcc_sender" value="1" checked class="checkbox checkbox-sm">
            <span class="label-text">{{ __('Kopie an Absender (:from)', ['from' => config('mail.from.address')]) }}</span>
        </label>

        {{-- Freitext --}}
        <x-text-block-field name="custom_text" id="custom_text" :label="__('Individueller Begleittext (optional)')"
                            :options="$mailText['options']" :default="$mailText['default']" :value="old('custom_text')"
                            :placeholder="__('Wird als Platzhalter custom_text im Template eingesetzt.')" />

        @if ($followUp ?? false)
            <x-input-field name="next_at" type="date" :label="__('textblocks.follow_up.next')" :value="old('next_at', '')"
                           :hint="__('textblocks.follow_up.next_help')" />
        @endif

        <details class="text-xs">
            <summary class="cursor-pointer text-muted">{{ __('Verfügbare Variablen') }}</summary>
            <ul class="mt-2 grid grid-cols-2 gap-x-4 gap-y-1">
                @foreach ($variables as $key => $label)
                    <li><code>&#123;&#123;{{ $key }}&#125;&#125;</code> – {{ $label }}</li>
                @endforeach
            </ul>
        </details>

    </div>

</x-modal>
