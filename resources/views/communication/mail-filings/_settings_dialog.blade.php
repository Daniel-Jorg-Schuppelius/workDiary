{{--
  Created on   : Sat Dec 19 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _settings_dialog.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Automatische Ablage einstellen (Feature 215, MVP-2061). Erwartet: $mode, $threshold, $connections. --}}
<x-modal
    :title="__('mail_filing.settings.title')"
    :eyebrow="__('mail.title')"
    icon="settings"
    tone="primary"
    :action="route('admin.mail.auto-filing.update')"
    method="PUT"
    :form-data="['data-entry-form' => '']"
    :submit-label="__('Speichern')">
    <input type="hidden" name="_dialog_url" value="{{ route('admin.mail.auto-filing.edit') }}?dialog=1">
    <x-form-group :legend="__('mail_filing.settings.organization')" icon="domain" tone="primary" cols="2"
                  :description="__('mail_filing.settings.description')">
        <x-select-field name="mode" :label="__('mail_filing.settings.mode')" required>
            @foreach (\App\Enums\Mail\MailAutoFilingMode::cases() as $option)
                <option value="{{ $option->value }}" @selected(old('mode', $mode->value) === $option->value)>{{ $option->label() }}</option>
            @endforeach
        </x-select-field>
        <x-input-field name="threshold" type="number" required
                       :min="\App\Services\Communication\Mail\AutoFiling\MailAutoFiler::SCORE_SENDER_WAITING_ORDER"
                       :max="\App\Services\Communication\Mail\AutoFiling\MailAutoFiler::SCORE_ORDER_TAG"
                       :label="__('mail_filing.settings.threshold')" :hint="__('mail_filing.settings.threshold_hint')"
                       :value="old('threshold', $threshold)" />
    </x-form-group>
    @if ($connections->isNotEmpty())
        <x-form-group :legend="__('mail_filing.settings.mailboxes')" icon="inbox" tone="primary" cols="2"
                      :description="__('mail_filing.settings.mailboxes_hint')">
            @foreach ($connections as $connection)
                <x-select-field name="connections[{{ $connection->sqid }}]" id="auto-filing-{{ $connection->sqid }}" :label="$connection->name">
                    <option value="">{{ __('mail_filing.settings.inherit') }}</option>
                    @foreach (\App\Enums\Mail\MailAutoFilingMode::cases() as $option)
                        <option value="{{ $option->value }}" @selected(old('connections.' . $connection->sqid, $connection->auto_filing?->value) === $option->value)>{{ $option->label() }}</option>
                    @endforeach
                </x-select-field>
            @endforeach
        </x-form-group>
    @endif
</x-modal>
