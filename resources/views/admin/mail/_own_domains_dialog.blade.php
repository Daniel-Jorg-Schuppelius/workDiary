{{--
  Created on   : Mon Dec 21 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _own_domains_dialog.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Weitere eigene Domains der Echtheitsprüfung (Feature 214, MVP-2082); Konflikte abgeleiteter Domains mit Partei-Domains (MVP-2103).
     Erwartet: $configured, $detected, $conflicts. --}}
<x-modal
    :title="__('mail_trust.own_domains.title')"
    :eyebrow="__('mail.title')"
    icon="domain"
    tone="primary"
    :action="route('admin.mail.own-domains.update')"
    method="PUT"
    :form-data="['data-entry-form' => '']"
    :submit-label="__('Speichern')">
    <input type="hidden" name="_dialog_url" value="{{ route('admin.mail.own-domains.edit') }}?dialog=1">
    <x-validation-errors />
    <x-form-group :legend="__('mail_trust.own_domains.legend')" icon="domain" tone="primary"
                  :description="__('mail_trust.own_domains.description')">
        <x-textarea-field name="domains" :label="__('mail_trust.own_domains.field')" :rows="5"
                          :hint="__('mail_trust.own_domains.hint')"
                          :value="old('domains', implode(PHP_EOL, $configured))" />
        @if ($detected !== [])
            <p class="text-sm text-base-content/70">{{ __('mail_trust.own_domains.detected', ['domains' => implode(', ', $detected)]) }}</p>
        @endif
        @if (($conflicts ?? []) !== [])
            <div role="alert" class="alert alert-warning text-sm" data-own-domain-conflicts>
                <x-icon name="warning" />
                <span>{{ __('mail_trust.own_domains.conflicts', ['domains' => implode(', ', $conflicts)]) }}</span>
            </div>
        @endif
    </x-form-group>
</x-modal>
