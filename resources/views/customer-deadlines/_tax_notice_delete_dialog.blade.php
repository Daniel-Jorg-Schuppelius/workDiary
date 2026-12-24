{{--
  Created on   : Wed Dec 23 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _tax_notice_delete_dialog.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Bescheid löschen (Feature 197, MVP-2111), nur solange die Einspruchsfrist offen ist. Variablen: $notice, $deadline (oder null), $reviewOrder (offener Prüfauftrag oder null), $taxLabel. --}}
@php
    $canDelete = $deadline === null || $deadline->status->isOpen();
@endphp

<x-modal
    :title="__('customer_deadline.notice.delete.title')"
    :eyebrow="$notice->customer?->name ?? __('customer_deadline.title')"
    icon="delete"
    tone="error"
    :action="$canDelete ? route('customer-deadlines.notices.destroy', $notice) : null"
    method="DELETE"
    :form-data="['data-entry-form' => '']"
    submit-class="btn-error"
    :submit-label="__('customer_deadline.notice.delete.submit')">

    @if ($canDelete)
        <input type="hidden" name="_dialog_url" value="{{ route('customer-deadlines.notices.delete', $notice) . '?dialog=1' }}">
    @endif

    <x-form-group :legend="__('customer_deadline.notice.group_notice')" icon="gavel" tone="ghost" cols="2">
        <x-detail-grid class="sm:col-span-2">
            <x-detail-grid.row :label="__('customer_deadline.notice.tax')">{{ $taxLabel }}</x-detail-grid.row>
            <x-detail-grid.row :label="__('customer_deadline.notice.period')">{{ $notice->period_key->label() }}</x-detail-grid.row>
            <x-detail-grid.row :label="__('customer_deadline.notice.issued_on')">{{ $notice->issued_on->fdate() }}</x-detail-grid.row>
            @if ($deadline !== null)
                <x-detail-grid.row :label="__('customer_deadline.column.due_on')">{{ $deadline->due_on->fdate() }} · {{ $deadline->status->label() }}</x-detail-grid.row>
            @endif
        </x-detail-grid>
    </x-form-group>

    @if ($canDelete)
        <x-form-group :legend="__('customer_deadline.notice.delete.consequences')" icon="warning" tone="warning" cols="2">
            <ul class="list-disc space-y-1 pl-5 text-sm sm:col-span-2" data-tax-notice-consequences>
                <li>{{ __('customer_deadline.notice.delete.waives') }}</li>
                <li>{{ __('customer_deadline.notice.delete.audit') }}</li>
                @if ($reviewOrder !== null)
                    <li data-tax-notice-review-order>
                        {{ __('customer_deadline.notice.delete.review_order') }}
                        <x-order-link :entry="$reviewOrder" link-class="link link-hover">{{ $reviewOrder->title ?: '#' . $reviewOrder->id }}</x-order-link>
                    </li>
                @endif
            </ul>
            <x-textarea-field id="ctn-delete-reason" name="reason" :label="__('customer_deadline.notice.delete.reason')" rows="2" required :value="old('reason')" span="2"
                              :hint="__('customer_deadline.notice.delete.reason_hint')" />
        </x-form-group>
    @else
        <p class="text-sm" data-tax-notice-kept>{{ __('customer_deadline.notice.delete.closed') }}</p>
    @endif

    <x-validation-errors />
</x-modal>
