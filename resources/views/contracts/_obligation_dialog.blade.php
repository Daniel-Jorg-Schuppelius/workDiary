{{--
  Created on   : Sun Nov 29 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _obligation_dialog.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Eine offene oder versäumte Vertragspflicht ändern oder löschen. Variablen: $contract, $obligation, $usage (reminders, notes, predecessors), $reminded (für den jetzigen Termin schon erinnert), $deletable, $users. --}}
@php
    $selectedUser = old('responsible_user_id', $obligation->responsible?->sqid);
    $rescheduleHint = match (true) {
        $obligation->status === \App\Enums\Contract\ContractObligationStatus::Missed => __('contract.obligation.reschedule_missed'),
        $reminded => __('contract.obligation.reschedule_reminded'),
        default => null,
    };
@endphp

<x-modal
    :title="__('contract.obligation.edit_title')"
    :eyebrow="$contract->number . ' · ' . $obligation->kind->label()"
    icon="edit"
    tone="primary"
    size="wide"
    :action="route('contracts.obligations.update', $obligation)"
    method="PUT"
    :form-data="['data-entry-form' => '']">

    <x-form-group :legend="__('contract.obligation.edit_title')" icon="event_upcoming" tone="primary" cols="2">
        <x-input-field name="title" id="coe-title" :label="__('Titel')" :value="old('title', $obligation->title)" maxlength="255" required span="2" />
        <x-input-field name="due_on" id="coe-due-on" type="date" :label="__('Fällig am')" :value="old('due_on', $obligation->due_on->format('Y-m-d'))"
                       required :hint="$rescheduleHint" />
        <x-input-field name="warn_days_before" id="coe-warn-days" type="number" min="0" max="3650" :label="__('Vorwarnung (Tage)')"
                       :value="old('warn_days_before', $obligation->warn_days_before)" required />
        <x-checkbox-field name="recurring" id="coe-recurring" :label="__('Wiederkehrend')" :checked="(bool) old('recurring', $obligation->recurring)" :hint="__('contract.obligation.recurring_hint')" />
        <x-input-field name="recurrence_months" id="coe-recurrence-months" type="number" min="1" max="120" :label="__('Wiederholung (Monate)')"
                       :value="old('recurrence_months', $obligation->recurrence_months)" />
        <x-select-field name="responsible_user_id" id="coe-responsible" :label="__('Verantwortlich')" span="2">
            <option value="">{{ __('-- optional --') }}</option>
            @foreach ($users as $user)
                <option value="{{ $user->sqid }}" @selected($selectedUser === $user->sqid)>{{ $user->name }}</option>
            @endforeach
        </x-select-field>
        <x-textarea-field name="note" id="coe-note" :label="__('Notiz')" rows="2" maxlength="2000" :value="old('note', $obligation->note)" span="2" />
    </x-form-group>

    @unless ($deletable)
        <p class="text-sm text-muted" data-contract-obligation-usage>
            {{ $obligation->status === \App\Enums\Contract\ContractObligationStatus::Open
                ? __('contract.obligation.in_use', ['reminders' => $usage['reminders'], 'notes' => $usage['notes'], 'predecessors' => $usage['predecessors']])
                : __('contract.obligation.missed_kept') }}
        </p>
    @endunless

    <x-validation-errors />

    <x-slot:footerExtra>
        @if ($deletable)
            <x-action-form :action="route('contracts.obligations.destroy', $obligation)" method="DELETE"
                           :confirm="__('contract.obligation.delete_confirm')" confirm-tone="error"
                           :confirm-label="__('contract.obligation.delete')">
                <x-icon-btn icon="delete" tone="error" size="sm" type="submit" show-label>{{ __('contract.obligation.delete') }}</x-icon-btn>
            </x-action-form>
        @else
            {{-- Was nicht mehr zu löschen ist, lässt sich ohne Erfüllung schließen; es entsteht keine Folgepflicht. --}}
            <x-action-form :action="route('contracts.obligations.close', $obligation)"
                           :confirm="__('contract.obligation.close_confirm')" confirm-tone="warning"
                           :confirm-label="__('contract.obligation.close')">
                <x-icon-btn icon="event_busy" tone="ghost" size="sm" type="submit" show-label>{{ __('contract.obligation.close') }}</x-icon-btn>
            </x-action-form>
        @endif
    </x-slot:footerExtra>
</x-modal>
