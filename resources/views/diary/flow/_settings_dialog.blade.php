{{--
  Created on   : Sat Dec 19 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _settings_dialog.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Erinnerungsvorschlag nach Tagen (Feature 211, MVP-2051). Erwartet: $reminderAfterDays. --}}
<x-modal
    :title="__('order_flow.settings.title')"
    :eyebrow="__('order_flow.waiting.title')"
    icon="settings"
    tone="primary"
    :action="route('diary.waiting.settings.update')"
    method="PUT"
    :form-data="['data-entry-form' => '']"
    :submit-label="__('Speichern')">
    <input type="hidden" name="_dialog_url" value="{{ route('diary.waiting.settings.edit') }}?dialog=1">
    <x-form-group :legend="__('order_flow.settings.legend')" icon="notifications" tone="primary" cols="1"
                  :description="__('order_flow.settings.description')">
        <x-input-field name="reminder_after_days" type="number" min="1" max="365" required
                       :label="__('order_flow.settings.reminder_after_days')" :value="old('reminder_after_days', $reminderAfterDays)" />
    </x-form-group>
</x-modal>
