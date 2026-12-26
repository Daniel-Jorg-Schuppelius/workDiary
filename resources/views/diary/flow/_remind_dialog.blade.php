{{--
  Created on   : Sat Dec 19 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _remind_dialog.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- „Freundlich erinnern“ einzeln oder gesammelt je Kunde (Feature 211, MVP-2051). Erwartet: $customer, $orders, $draft, $areas. --}}
@php($remindQuery = ['customer' => $customer->sqid, 'orders' => $orders->pluck('sqid')->all()])
<x-modal
    :title="trans_choice('order_flow.remind.title', $orders->count(), ['count' => $orders->count()])"
    :eyebrow="$customer->name"
    icon="notifications"
    tone="primary"
    :action="route('diary.waiting.remind', $remindQuery)"
    :form-data="['data-entry-form' => '']"
    :submit-label="__('order_flow.remind.submit')">
    <input type="hidden" name="_dialog_url" value="{{ route('diary.waiting.remind-dialog', $remindQuery + ['area' => $areas['selected'], 'dialog' => 1]) }}">
    <p class="mb-3 text-sm text-base-content/70">{{ __('order_flow.remind.hint') }}</p>
    @include('diary.flow._area_choice', ['areas' => $areas, 'areaUrl' => static fn (string $key): string => route('diary.waiting.remind-dialog', $remindQuery + ['area' => $key])])
    <ul class="mb-3 list-inside list-disc text-sm">
        @foreach ($orders as $order)
            <li>{{ $order->title ?: '#' . $order->id }}</li>
        @endforeach
    </ul>

    <x-form-group :legend="__('order_flow.mail.legend')" icon="mail" tone="primary" cols="1">
        <x-input-field name="to" type="email" :label="__('order_flow.mail.to')" required :value="old('to', $draft['to'])"
                       :hint="$draft['to'] === null ? __('order_flow.mail.no_contact') : $areas['hint']" />
        <x-input-field name="subject" :label="__('order_flow.mail.subject')" required maxlength="255" :value="old('subject', $draft['subject'])" />
        <x-text-block-field name="body" :label="__('order_flow.mail.body')" :options="$draft['options']" :default="$draft['body']" :value="old('body', $draft['body'])" rows="10" maxlength="20000" />
    </x-form-group>
    @error('remind')<p class="text-sm text-error">{{ $message }}</p>@enderror
</x-modal>
