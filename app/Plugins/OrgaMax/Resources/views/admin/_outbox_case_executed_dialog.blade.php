{{--
  Created on   : Mon Nov 30 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _outbox_case_executed_dialog.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Stehenden orgaMAX-Vorgang von Hand als ausgeführt markieren (MVP-1878). Erwartet: $item, $entry --}}
@php
    /** @var \App\Models\Integration\IntegrationInboxItem $item */
    /** @var \App\Models\Integration\IntegrationOutboxEntry $entry */
    $payload = (array) $entry->payload;
    $isConversion = (string) $entry->operation === 'invoice.convert';
@endphp
<x-modal
    :title="__('orgamax::orgamax.outbox_case.executed_title')"
    :eyebrow="$isConversion
        ? __('orgamax::orgamax.outbox_case.subject_conversion', ['order' => (string) ($payload['order_id'] ?? '')])
        : __('orgamax::orgamax.outbox_case.subject_payment', ['invoice' => (string) ($payload['invoice_id'] ?? ''), 'amount' => (string) ($payload['amount'] ?? ''), 'date' => (string) ($payload['date'] ?? '')])"
    icon="task_alt"
    tone="warning"
    size="md"
    :action="route('admin.orgamax.outbox-cases.executed.store', $item)"
    method="POST"
    :form-data="['data-entry-form' => '']"
    :submit-label="__('orgamax::orgamax.outbox_case.executed')">
    <p class="mb-2 text-sm text-base-content/70">{{ __('orgamax::orgamax.outbox_case.executed_intro') }}</p>
    @if ($isConversion)
        <x-input-field name="invoice_number" required maxlength="64" :value="old('invoice_number')"
                       :label="__('validation.attributes.invoice_number')"
                       :hint="__('orgamax::orgamax.outbox_case.executed_number_hint')" />
    @else
        <x-checkbox-field name="confirmed" :toggle="false" :checked="(bool) old('confirmed')"
                          :label="__('orgamax::orgamax.outbox_case.executed_confirmed')" />
    @endif
</x-modal>
