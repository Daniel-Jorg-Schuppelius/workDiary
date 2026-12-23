{{--
  Created on   : Sat Dec 19 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _form_dialog.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Hinweis an Kunde oder Lieferant anlegen bzw. bearbeiten (Feature 213, MVP-2054). Variablen: $party, $notice (PartyNotice|null), $acknowledgements. --}}
@php
    $selectedLevel = (string) old('level', $notice?->level->value ?? \App\Enums\Customer\PartyNoticeLevel::Info->value);
@endphp

<x-modal
    :title="$notice ? __('party_notice.action.edit') : __('party_notice.action.create')"
    :eyebrow="$party->name"
    icon="add_alert"
    tone="primary"
    :action="$notice ? route('party-notices.update', $notice) : route('party-notices.store')"
    :method="$notice ? 'PUT' : 'POST'"
    :form-data="['data-entry-form' => '']"
    :submit-label="__('Speichern')">

    @unless ($notice)
        @foreach (\App\Services\Customer\Notices\PartyNotices::partyParams($party) as $paramName => $paramValue)
            <input type="hidden" name="{{ $paramName }}" value="{{ $paramValue }}">
        @endforeach
    @endunless

    <x-form-group :legend="__('party_notice.title')" icon="campaign" tone="primary" cols="2">
        <x-select-field name="level" id="party-notice-level" :label="__('party_notice.field.level')" required :hint="__('party_notice.field.level_hint')">
            @foreach (\App\Enums\Customer\PartyNoticeLevel::cases() as $level)
                <option value="{{ $level->value }}" @selected($selectedLevel === $level->value)>{{ $level->label() }}</option>
            @endforeach
        </x-select-field>
        <x-input-field type="date" id="party-notice-valid-until" name="valid_until" :label="__('party_notice.field.valid_until')"
                       :value="old('valid_until', $notice?->valid_until?->format('Y-m-d'))" :hint="__('party_notice.field.valid_until_hint')" />
        <x-textarea-field name="body" id="party-notice-body" :label="__('party_notice.field.body')" rows="3" span="2" required
                          :value="old('body', $notice?->body)" :hint="__('party_notice.field.body_hint')" />
    </x-form-group>

    @if ($notice && $notice->level->requiresAcknowledgement())
        <x-form-group :legend="__('party_notice.acknowledgements.title')" icon="task_alt" tone="ghost">
            @if ($acknowledgements->isEmpty())
                <x-empty-state compact icon="task_alt" :title="__('party_notice.acknowledgements.empty')" />
            @else
                <ul class="space-y-1 text-sm" data-party-notice-acknowledgements>
                    @foreach ($acknowledgements as $acknowledgement)
                        <li>{{ __('party_notice.acknowledgements.row', [
                            'name' => $acknowledgement->user?->name ?? '—',
                            'at' => \App\Support\CarbonFmt::fdatetime($acknowledgement->acknowledged_at),
                            'version' => $acknowledgement->notice_version,
                        ]) }}</li>
                    @endforeach
                </ul>
            @endif
        </x-form-group>
    @endif

    <x-validation-errors />

    @if ($notice)
        <x-slot:footerExtra>
            <x-action-form :action="route('party-notices.destroy', $notice)" method="DELETE"
                           :confirm="__('party_notice.confirm.delete')" confirm-icon="delete" confirm-tone="error"
                           :confirm-label="__('party_notice.action.delete')">
                <x-icon-btn icon="delete" tone="error" size="sm" type="submit" show-label>{{ __('party_notice.action.delete') }}</x-icon-btn>
            </x-action-form>
        </x-slot:footerExtra>
    @endif
</x-modal>
