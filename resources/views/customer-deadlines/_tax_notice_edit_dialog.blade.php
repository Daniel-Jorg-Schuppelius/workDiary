{{--
  Created on   : Wed Dec 23 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _tax_notice_edit_dialog.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Bescheid bearbeiten (Feature 197, MVP-2111). Variablen: $notice, $deadline (oder null), $productGroups, $periods, $explanation. --}}
@php
    $selectedGroup = (string) old('product_group_code', $notice->product_group_code);
    $canDelete = $deadline === null || $deadline->status->isOpen();
@endphp

<x-modal
    :title="__('customer_deadline.notice.edit.title')"
    :eyebrow="$notice->customer?->name ?? __('customer_deadline.title')"
    icon="gavel"
    tone="primary"
    :action="route('customer-deadlines.notices.update', $notice)"
    method="PUT"
    :form-data="['data-entry-form' => '']"
    :submit-label="__('customer_deadline.notice.edit.submit')">

    <input type="hidden" name="_dialog_url" value="{{ route('customer-deadlines.notices.edit', $notice) . '?dialog=1' }}">

    <x-form-group :legend="__('customer_deadline.notice.group_notice')" icon="description" tone="primary" cols="2">
        <x-select-field name="product_group_code" id="ctn-edit-tax" :label="__('customer_deadline.notice.tax')" required>
            @foreach ($productGroups as $group)
                <option value="{{ $group->code }}" @selected($selectedGroup === $group->code)>{{ $group->displayLabel() }}</option>
            @endforeach
            @if (! $productGroups->contains('code', $notice->product_group_code))
                <option value="{{ $notice->product_group_code }}" @selected($selectedGroup === $notice->product_group_code)>{{ $notice->product_group_code }}</option>
            @endif
        </x-select-field>
        <x-input-field id="ctn-edit-period" name="period_key" :label="__('customer_deadline.notice.period')" required maxlength="10" autocomplete="off" list="ctn-edit-period-options"
                       :value="old('period_key', $notice->period_key->key())" :hint="__('customer_deadline.notice.period_hint')" />
        <datalist id="ctn-edit-period-options">
            @foreach ($periods as $period)
                <option value="{{ $period }}"></option>
            @endforeach
        </datalist>
        <x-input-field type="date" id="ctn-edit-issued-on" name="issued_on" :label="__('customer_deadline.notice.issued_on')" required :value="old('issued_on', $notice->issued_on->toDateString())" />
        <x-input-field type="date" id="ctn-edit-posted-on" name="posted_on" :label="__('customer_deadline.notice.posted_on')" :value="old('posted_on', $notice->posted_on->toDateString())" :hint="__('customer_deadline.notice.posted_on_hint')" />
        <x-textarea-field id="ctn-edit-note" name="note" :label="__('customer_deadline.notice.note')" rows="2" :value="old('note', $notice->note)" span="2" />
        <p class="text-sm sm:col-span-2" data-tax-notice-explanation><x-icon name="calculate" class="align-middle" /> {{ $explanation }}</p>
        <p class="text-xs text-muted sm:col-span-2">{{ __('customer_deadline.notice.edit.hint') }}</p>
    </x-form-group>

    <x-validation-errors />

    @if ($canDelete)
        <x-slot:footerExtra>
            <x-button tone="ghost" icon="delete" class="text-error" data-entry-modal-trigger data-tax-notice-delete
                      :href="route('customer-deadlines.notices.delete', [$notice, 'dialog' => 1])">{{ __('customer_deadline.notice.delete.action') }}</x-button>
        </x-slot:footerExtra>
    @endif
</x-modal>
