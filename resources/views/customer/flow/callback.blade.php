{{--
  Created on   : Sat Dec 19 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : callback.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Rückrufbitte (Feature 218, MVP-2072). Erwartet: $phone, $minWish. --}}
@extends('customer.layout')

@section('content')
    <div class="mx-auto max-w-xl space-y-4">
        <x-page-toolbar :title="__('portal_flow.callback.title')" :subtitle="__('portal_flow.callback.subtitle')" />
        <x-card padding="p-6">
            <form method="POST" action="{{ route('customer.callback.store') }}" class="space-y-3">
                @csrf
                <x-input-field name="topic" :label="__('portal_flow.callback.topic')" required maxlength="120" :value="old('topic')" />
                <x-input-field name="wish_at" type="datetime-local" :label="__('portal_flow.callback.wish_at')" :min="$minWish" :value="old('wish_at')" :hint="__('portal_flow.callback.wish_hint')" />
                <x-input-field name="phone" type="tel" :label="__('portal_flow.callback.phone')" required maxlength="40" :value="old('phone', $phone)" />
                <x-textarea-field name="message" :label="__('portal_flow.callback.message')" rows="4" maxlength="2000" :value="old('message')" />
                <div class="flex justify-end">
                    <x-button type="submit" tone="primary" icon="phone_callback"><span>{{ __('portal_flow.callback.submit') }}</span></x-button>
                </div>
            </form>
        </x-card>
    </div>
@endsection
