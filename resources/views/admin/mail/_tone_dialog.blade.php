{{--
  Created on   : Sat Dec 19 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _tone_dialog.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Ton-Ampel eingehender Mails ein- oder ausschalten (Feature 216, MVP-2065). Erwartet: $enabled. --}}
<x-modal
    :title="__('mail_tone.settings.title')"
    :eyebrow="__('mail.title')"
    icon="sentiment_neutral"
    tone="primary"
    :action="route('admin.mail.tone.update')"
    method="PUT"
    :form-data="['data-entry-form' => '']"
    :submit-label="__('Speichern')">
    <input type="hidden" name="_dialog_url" value="{{ route('admin.mail.tone.edit') }}?dialog=1">
    <x-form-group :legend="__('mail_tone.settings.legend')" icon="sentiment_neutral" tone="primary"
                  :description="__('mail_tone.settings.description')">
        <x-checkbox-field name="enabled" :label="__('mail_tone.settings.enabled')" :hint="__('mail_tone.settings.hint')"
                          :checked="(bool) old('enabled', $enabled)" />
    </x-form-group>
</x-modal>
