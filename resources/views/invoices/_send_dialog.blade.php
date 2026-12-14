{{--
  Created on   : Mon May 25 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _send_dialog.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Versand-Dialog: Multi-Recipient (To/CC/BCC), Template-Auswahl, Freitext, Queue-Dispatch --}}
<x-modal
    :title="__('Rechnung :nr per E-Mail senden', ['nr' => $invoice->number])"
    :eyebrow="$invoice->documentLabel()"
    icon="mail"
    tone="primary"
    :action="route('invoices.send', $invoice)"
    method="POST"
    :form-data="['data-entry-form' => '']"
    :submit-label="__('Senden')"
>
    <div class="space-y-4">

        <div class="text-sm text-base-content/70">
            {{ __('invoice-import.mail_hint') }}
        </div>

        @php
            // Behördenempfänger (Feature 196): nur reine XRechnung, kein PDF daneben.
            $xmlOnly = app(\App\Services\Invoicing\EInvoice\RecipientProfiles::class)->for($invoice->customer, $invoice->organization)->xmlOnlyMail();
            $sendFormats = $xmlOnly
                ? [\App\Enums\Invoicing\InvoiceDeliveryFormat::XRechnung, \App\Enums\Invoicing\InvoiceDeliveryFormat::XRechnungCii]
                : \App\Enums\Invoicing\InvoiceDeliveryFormat::cases();
            $selectedFormat = old('delivery_format', in_array($invoice->delivery_format, $sendFormats, true) ? $invoice->delivery_format->value : $sendFormats[0]->value);
        @endphp
        <x-select-field name="delivery_format" :label="__('invoice-import.delivery_format')" required
                        :hint="$xmlOnly ? __('invoicing.recipient_profile.xml_only_hint') : null">
            @foreach ($sendFormats as $format)
                <option value="{{ $format->value }}" @selected($selectedFormat === $format->value)>{{ $format->label() }}</option>
            @endforeach
        </x-select-field>

        {{-- Template-Auswahl --}}
        <x-select-field name="template_id" :label="__('Vorlage')" required>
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
                            :options="$mailText['options']" :default="$mailText['default']" :value="old('custom_text', $aiText ?? null)"
                            :placeholder="__('Wird als Platzhalter custom_text im Template eingesetzt.')" />

        {{-- KI-Begleittext-Entwurf (Feature 084, MVP-405-Rest): lädt den Dialog mit
             Vorschlag im Feld neu — Entwurf, nie Auto-Versand. --}}
        @if ($aiUsable ?? false)
            <div class="flex items-center gap-2">
                <x-icon-btn icon="auto_awesome" size="xs" tone="ghost"
                            data-entry-modal-trigger
                            :href="route('invoices.send.form', [$invoice, 'ki' => 1])"
                            show-label>{{ __('ai.covering.suggest_mail') }}</x-icon-btn>
                @if (! empty($aiText))
                    <span class="text-xs text-muted">{{ __('ai.covering.draft_hint') }}</span>
                @elseif (! empty($aiError))
                    <span class="text-xs text-warning">{{ $aiError }}</span>
                @endif
            </div>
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
