{{--
  Created on   : Sat Dec 19 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _tax_notice_dialog.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Bescheid erfassen (Feature 197, MVP-2070). Variablen: $customer (oder null), $customers, $productGroups, $periods, $prefill (aus der Mail-Ablage), $document, $members, $responsibleId, $canCreateOrder. --}}
@php
    $selectedResponsible = (string) old('responsible_user_id', \App\Support\Sqid::encode(\App\Models\Platform\User::class, (int) $responsibleId));
    $selectedGroup = (string) old('product_group_code', $prefill['product_group_code'] ?? '');
    $selectedCustomer = (string) old('customer', $customer?->sqid ?? '');
    $dialogUrl = route('customer-deadlines.notices.create', array_filter(['customer' => $customer?->sqid, 'filing' => request()->query('filing'), 'dialog' => 1]));
@endphp

<x-modal
    :title="__('customer_deadline.notice.title')"
    :eyebrow="$customer?->name ?? __('customer_deadline.title')"
    icon="gavel"
    tone="primary"
    :action="route('customer-deadlines.notices.store')"
    method="POST"
    :form-data="['data-entry-form' => '']"
    :submit-label="__('customer_deadline.notice.submit')">

    <input type="hidden" name="_dialog_url" value="{{ $dialogUrl }}">

    <x-form-group :legend="__('customer_deadline.notice.group_notice')" icon="description" tone="primary" cols="2">
        @if ($customer !== null)
            <input type="hidden" name="customer" value="{{ $customer->sqid }}">
        @else
            <x-select-field name="customer" id="ctn-customer" :label="__('customer_deadline.column.customer')" required span="2">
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
        <x-select-field name="product_group_code" id="ctn-tax" :label="__('customer_deadline.notice.tax')" required :hint="$productGroups->isEmpty() ? __('customer_deadline.notice.no_tax_hint') : null">
            <option value="">—</option>
            @foreach ($productGroups as $group)
                <option value="{{ $group->code }}" @selected($selectedGroup === $group->code)>{{ $group->displayLabel() }}</option>
            @endforeach
        </x-select-field>
        <x-input-field id="ctn-period" name="period_key" :label="__('customer_deadline.notice.period')" required maxlength="10" autocomplete="off" list="ctn-period-options"
                       :value="old('period_key', $prefill['period_key'] ?? '')" :hint="__('customer_deadline.notice.period_hint')" />
        <datalist id="ctn-period-options">
            @foreach ($periods as $period)
                <option value="{{ $period }}"></option>
            @endforeach
        </datalist>
        <x-input-field type="date" id="ctn-issued-on" name="issued_on" :label="__('customer_deadline.notice.issued_on')" required :value="old('issued_on')" />
        <x-input-field type="date" id="ctn-posted-on" name="posted_on" :label="__('customer_deadline.notice.posted_on')" :value="old('posted_on')" :hint="__('customer_deadline.notice.posted_on_hint')" />
        @if ($document !== null)
            <input type="hidden" name="document" value="{{ $document->sqid }}">
            <p class="text-sm sm:col-span-2" data-tax-notice-document>
                <x-icon name="attach_file" class="align-middle" />
                {{ __('customer_deadline.notice.from_filing') }}
                <a class="link link-hover" href="{{ route('documents.show', $document) }}" target="_blank" rel="noopener">{{ $document->title }}</a>
            </p>
        @endif
        <p class="text-xs text-muted sm:col-span-2">{{ __('customer_deadline.notice.calculation_hint') }}</p>
    </x-form-group>

    <x-form-group :legend="__('customer_deadline.notice.group_follow_up')" icon="assignment_ind" tone="primary" cols="2">
        <x-select-field name="responsible_user_id" id="ctn-responsible" :label="__('customer_deadline.column.responsible')">
            <option value="">—</option>
            @foreach ($members as $member)
                @php($memberSqid = \App\Support\Sqid::encode(\App\Models\Platform\User::class, (int) $member->id))
                <option value="{{ $memberSqid }}" @selected($selectedResponsible === $memberSqid)>{{ $member->name }}</option>
            @endforeach
        </x-select-field>
        @if ($canCreateOrder)
            <x-checkbox-field name="review_order" id="ctn-review-order" :label="__('customer_deadline.notice.review_order')" :checked="(bool) old('review_order', true)" :hint="__('customer_deadline.notice.review_order_hint')" />
        @endif
        <x-textarea-field id="ctn-note" name="note" :label="__('customer_deadline.notice.note')" rows="2" :value="old('note')" span="2" />
    </x-form-group>

    <x-validation-errors />
</x-modal>
