{{--
  Created on   : Sat Dec 19 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _custom_dialog.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Eigene Kundenfrist anlegen (Feature 197, MVP-2070). Variablen: $customer (oder null), $customers, $members, $responsibleId. --}}
@php
    $selectedResponsible = (string) old('responsible_user_id', \App\Support\Sqid::encode(\App\Models\Platform\User::class, (int) $responsibleId));
    $selectedCustomer = (string) old('customer', $customer?->sqid ?? '');
@endphp

<x-modal
    :title="__('customer_deadline.custom.title')"
    :eyebrow="$customer?->name ?? __('customer_deadline.title')"
    icon="edit_calendar"
    tone="primary"
    :action="route('customer-deadlines.custom.store')"
    method="POST"
    :form-data="['data-entry-form' => '']"
    :submit-label="__('customer_deadline.custom.submit')">

    <input type="hidden" name="_dialog_url" value="{{ route('customer-deadlines.custom.create', array_filter(['customer' => $customer?->sqid, 'dialog' => 1])) }}">

    <x-form-group :legend="__('customer_deadline.custom.group')" icon="event_upcoming" tone="primary" cols="2">
        @if ($customer !== null)
            <input type="hidden" name="customer" value="{{ $customer->sqid }}">
        @else
            <x-select-field name="customer" id="ccd-customer" :label="__('customer_deadline.column.customer')" required span="2">
                <x-slot:beforeSelect>
                    <input type="search" data-select-search="customer" autocomplete="off"
                           class="input input-sm input-bordered mb-1 w-full"
                           placeholder="{{ __('customer_deadline.notice.customer_search') }}" aria-label="{{ __('customer_deadline.notice.customer_search') }}">
                </x-slot:beforeSelect>
                <option value="">—</option>
                @foreach ($customers as $option)
                    <option value="{{ $option->sqid }}" @selected($selectedCustomer === $option->sqid)>{{ $option->name }}@if ($option->number) ({{ $option->number }})@endif</option>
                @endforeach
            </x-select-field>
        @endif
        <x-input-field id="ccd-title" name="title" :label="__('customer_deadline.custom.field_title')" required maxlength="200" :value="old('title')" span="2" />
        <x-input-field type="date" id="ccd-due-on" name="due_on" :label="__('customer_deadline.column.due_on')" required :value="old('due_on')" />
        <x-input-field type="number" id="ccd-lead-days" name="lead_days" :label="__('customer_deadline.custom.lead_days')" min="0" max="{{ \App\Services\Customer\Deadlines\CustomerDeadlineRuleSets::MAX_WARN_DAYS }}" step="1" :value="old('lead_days')" :hint="__('customer_deadline.custom.lead_days_hint')" />
        <x-select-field name="responsible_user_id" id="ccd-responsible" :label="__('customer_deadline.column.responsible')">
            <option value="">—</option>
            @foreach ($members as $member)
                @php($memberSqid = \App\Support\Sqid::encode(\App\Models\Platform\User::class, (int) $member->id))
                <option value="{{ $memberSqid }}" @selected($selectedResponsible === $memberSqid)>{{ $member->name }}</option>
            @endforeach
        </x-select-field>
        <x-textarea-field id="ccd-note" name="note" :label="__('customer_deadline.custom.note')" rows="2" :value="old('note')" span="2" />
    </x-form-group>

    <x-validation-errors />
</x-modal>
