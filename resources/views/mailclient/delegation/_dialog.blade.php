{{--
  Created on   : Fri Dec 18 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _dialog.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Vertretung für ein gemeinsames Postfach oder den eigenen Kalender anlegen (MVP-2089). Die Frist ist Pflicht und gilt
     bis zum Ende des Tages. Variablen: $type (mail|calendar), $accounts, $candidates, $today. --}}
@php
    use App\Enums\Calendar\CalendarShareLevel;
    use App\Enums\MailClient\MailRight;
    use App\Services\MailClient\Delegation\MailDelegations;
    $isMail = $type === \App\Http\Controllers\MailClient\MailDelegationController::TYPE_MAIL;
    $selectedRights = (array) old('rights', [MailRight::Read->value]);
@endphp
<x-modal
    :title="__('mailclient_rules.delegation.dialog.title_' . $type)"
    :icon="$isMail ? 'mail' : 'calendar_month'"
    tone="primary"
    :action="route('mailclient.delegations.store')"
    :form-data="['data-entry-form' => '']"
    :submit-label="__('mailclient_rules.delegation.dialog.submit')"
>
    <input type="hidden" name="type" value="{{ $type }}">

    <div role="note" class="alert alert-info alert-soft">
        <x-icon name="info" />
        <span>{{ __('mailclient_rules.delegation.dialog.hint_' . $type) }}</span>
    </div>

    <x-form-group :legend="__('mailclient_rules.delegation.dialog.group')" icon="supervisor_account" tone="primary">
        <x-select-field name="user" :label="__('mailclient_rules.delegation.field.user')" required>
            <option value="">—</option>
            @foreach ($candidates as $candidate)
                <option value="{{ $candidate->sqid }}" @selected(old('user') === $candidate->sqid)>{{ $candidate->name }}</option>
            @endforeach
        </x-select-field>

        @if ($isMail)
            <x-select-field name="account" :label="__('mailclient_rules.delegation.field.account')" required>
                <option value="">—</option>
                @foreach ($accounts as $mailAccount)
                    <option value="{{ $mailAccount->sqid }}" @selected(old('account') === $mailAccount->sqid)>{{ $mailAccount->name }} · {{ $mailAccount->email_address }}</option>
                @endforeach
            </x-select-field>
            <fieldset class="flex flex-col gap-1">
                <legend class="text-sm font-medium">{{ __('mailclient_rules.delegation.field.rights') }}</legend>
                @foreach (MailDelegations::MAIL_RIGHTS as $right)
                    <x-checkbox-field name="rights[]" :id="'mail-delegation-right-' . $right->value" :value="$right->value" :with-hidden="false" :toggle="false"
                                      :checked="in_array($right->value, $selectedRights, true)" :label="$right->label()" />
                @endforeach
                <p class="text-xs text-muted">{{ __('mailclient_rules.delegation.dialog.rights_hint') }}</p>
            </fieldset>
        @else
            <x-select-field name="level" :label="__('mailclient_rules.delegation.field.level')" required>
                @foreach (CalendarShareLevel::cases() as $level)
                    <option value="{{ $level->value }}" @selected(old('level', CalendarShareLevel::Read->value) === $level->value)>{{ $level->label() }}</option>
                @endforeach
            </x-select-field>
        @endif

        <x-input-field name="valid_until" type="date" required :label="__('mailclient_rules.delegation.field.valid_until')"
                       :value="old('valid_until')" min="{{ $today->toDateString() }}" :hint="__('mailclient_rules.delegation.dialog.until_hint')" />
    </x-form-group>
</x-modal>
