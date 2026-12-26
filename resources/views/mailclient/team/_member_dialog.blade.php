{{--
  Created on   : Fri Dec 18 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _member_dialog.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Mitglied hinzufügen oder Rechte ändern (Feature 209, MVP-2043). Variablen: $account, $member (null beim Hinzufügen), $candidates (beim Hinzufügen). --}}
@php
    /** @var \App\Models\MailClient\MailAccount $account */
    /** @var \App\Models\MailClient\MailAccountMember|null $member */
    $isEdit = $member !== null;
    $empty = ! $isEdit && $candidates->isEmpty();
    $granted = static fn (\App\Enums\MailClient\MailRight $right): bool => (bool) old($right->column(), $isEdit ? $member->getAttribute($right->column()) : $right === \App\Enums\MailClient\MailRight::Read);
@endphp
<x-modal
    :title="$isEdit ? __('mailclient_team.dialog.title_edit') : __('mailclient_team.dialog.title_add')"
    :eyebrow="$account->name"
    icon="group"
    tone="primary"
    :action="$isEdit ? route('mailclient.accounts.members.update', [$account, $member]) : route('mailclient.accounts.members.store', $account)"
    :method="$isEdit ? 'PUT' : 'POST'"
    :form-data="['data-entry-form' => '']"
    :submit-label="$isEdit ? __('mailclient_team.dialog.save') : __('mailclient_team.dialog.add')"
    :hide-footer="$empty"
>
    @if ($empty)
        <div role="note" class="alert alert-info alert-soft">
            <x-icon name="info" />
            <span>{{ __('mailclient_team.dialog.no_candidates') }}</span>
        </div>
    @else
        <x-form-group :legend="__('mailclient_team.dialog.group_person')" icon="person" tone="primary">
            @if ($isEdit)
                <p class="font-medium">{{ $member->user?->name }}</p>
            @else
                <x-select-field name="user" :label="__('mailclient_team.field.user')" required>
                    <option value="">—</option>
                    @foreach ($candidates as $candidate)
                        <option value="{{ $candidate->sqid }}" @selected((string) old('user') === $candidate->sqid)>{{ $candidate->name }}</option>
                    @endforeach
                </x-select-field>
            @endif
        </x-form-group>

        <x-form-group :legend="__('mailclient_team.dialog.group_rights')" :description="__('mailclient_team.dialog.rights_hint')" icon="key" tone="primary" cols="2">
            @foreach (\App\Enums\MailClient\MailRight::cases() as $right)
                <x-checkbox-field :name="$right->column()" :label="$right->label()" :checked="$granted($right)" :error="$loop->first ? 'rights' : null" />
            @endforeach
        </x-form-group>
    @endif
</x-modal>
