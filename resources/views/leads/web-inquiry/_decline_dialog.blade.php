{{--
  Created on   : Sat Dec 19 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _decline_dialog.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Website-Anfrage absagen (Feature 219, MVP-2074): Text aus dem Baustein, vor dem Senden prüfbar. Erwartet: $lead, $draft --}}
<x-modal
    :title="__('web_inquiry.decline.title')"
    :eyebrow="$lead->displayName()"
    icon="cancel_schedule_send"
    tone="warning"
    size="lg"
    :action="route('leads.web-inquiry.decline', $lead)"
    method="POST"
    :form-data="['data-entry-form' => '']"
    :submit-label="__('web_inquiry.decline.submit')"
>
    <x-form-group :legend="__('web_inquiry.decline.preview')" icon="mail" tone="warning" cols="2">
        <p class="text-sm md:col-span-2">
            {{ __('web_inquiry.decline.to') }}: <span class="font-mono">{{ $draft['to'] !== '' ? $draft['to'] : '—' }}</span>
        </p>
        <x-input-field name="subject" :label="__('web_inquiry.decline.subject')" :value="old('subject', $draft['subject'])" required maxlength="{{ \App\Services\Sales\WebInquiry\WebInquiryLeads::SUBJECT_MAX }}" span="2" />
        <x-text-block-select for="body" :options="$draft['options']" span="2" />
        <x-textarea-field name="body" :label="__('web_inquiry.decline.body')" rows="10" required span="2"
                          :hint="__('web_inquiry.decline.hint')"
                          data-prefill-from="text_block_for_body" data-prefill-key="text">{{ old('body', $draft['body']) }}</x-textarea-field>
    </x-form-group>
    <x-validation-errors />
</x-modal>
