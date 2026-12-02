{{--
  Created on   : Mon Nov 30 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _outbox_resend_dialog.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Gescheiterte Übertragung mit unklarem Ausgang erneut senden (MVP-1892). Erwartet: $item, $entry, $pluginName --}}
@php
    /** @var \App\Models\Integration\IntegrationInboxItem $item */
    /** @var \App\Models\Integration\IntegrationOutboxEntry $entry */
@endphp
<x-modal
    :title="__('integration.outbox.resend.unclear_title')"
    :eyebrow="$item->displayTitleText($pluginName)"
    icon="send"
    tone="warning"
    size="md"
    :action="route('admin.integration.inbox.resend-outbox', $item)"
    method="POST"
    :form-data="['data-entry-form' => '']"
    :submit-label="__('integration.outbox.resend.action')">
    <p class="mb-2 text-sm text-base-content/70">{{ __('integration.outbox.resend.unclear_warning', ['plugin' => $pluginName]) }}</p>
    @if (trim((string) $entry->last_error) !== '')
        <p class="mb-2 text-sm text-muted">{{ __('integration.outbox.resend.last_error', ['reason' => __((string) $entry->last_error)]) }}</p>
    @endif
    <x-checkbox-field name="confirmed" :toggle="false" :checked="(bool) old('confirmed')"
                      :label="__('integration.outbox.resend.confirmed', ['plugin' => $pluginName])" />
</x-modal>
