{{--
  Created on   : Sat Dec 19 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _request_dialog.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- „Unterlagen anfordern“ (Feature 211, MVP-2050). Erwartet: $diary, $positions, $draft, $areas, $canPause. --}}
<x-modal
    :title="__('order_flow.request.title')"
    :eyebrow="$diary->title ?: __('Auftrag')"
    icon="outgoing_mail"
    tone="primary"
    :action="route('diary.documents.request', $diary)"
    :form-data="['data-entry-form' => '']"
    :submit-label="__('order_flow.request.submit')">
    <input type="hidden" name="_dialog_url" value="{{ route('diary.documents.request-dialog', [$diary, 'area' => $areas['selected'], 'dialog' => 1]) }}">
    <p class="mb-3 text-sm text-base-content/70">{{ __('order_flow.request.hint') }}</p>
    @include('diary.flow._area_choice', ['areas' => $areas, 'areaUrl' => static fn (string $key): string => route('diary.documents.request-dialog', [$diary, 'area' => $key])])

    <x-form-group :legend="__('order_flow.request.positions')" icon="checklist" tone="primary" cols="1">
        @foreach ($positions as $position)
            <label class="label cursor-pointer justify-start gap-3">
                <input type="checkbox" name="positions[]" value="{{ $position->sqid }}" class="checkbox checkbox-sm"
                       @checked(in_array($position->sqid, (array) old('positions', $positions->pluck('sqid')->all()), true))>
                <span class="label-text">{{ $position->title }}@if ($position->is_important) <span class="text-error">*</span>@endif</span>
            </label>
        @endforeach
        @error('positions')<p class="text-sm text-error">{{ $message }}</p>@enderror
    </x-form-group>

    <x-form-group :legend="__('order_flow.mail.legend')" icon="mail" tone="primary" cols="1">
        <x-input-field name="to" type="email" :label="__('order_flow.mail.to')" required :value="old('to', $draft['to'])"
                       :hint="$draft['to'] === null ? __('order_flow.mail.no_contact') : $areas['hint']" />
        <x-input-field name="subject" :label="__('order_flow.mail.subject')" required maxlength="255" :value="old('subject', $draft['subject'])" />
        <x-text-block-field name="body" :label="__('order_flow.mail.body')" :options="$draft['options']" :default="$draft['body']" :value="old('body', $draft['body'])" rows="10" maxlength="20000" />
        @if ($canPause)
            <x-checkbox-field name="pause" :label="__('order_flow.request.pause')" :hint="__('order_flow.request.pause_hint')" :checked="(bool) old('pause', true)" />
        @endif
    </x-form-group>
    @error('documents')<p class="text-sm text-error">{{ $message }}</p>@enderror
</x-modal>
