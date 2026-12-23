{{--
  Created on   : Fri Dec 18 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : members.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}

{{-- Mitglieder eines gemeinsamen Postfachs (Feature 209, MVP-2043). Variablen: $account, $members (mit user), $withoutModule (Mitglieds-ID → true ohne Modulrecht), $selfId. --}}

@extends('layouts.app')

@section('title', __('mailclient_team.members.title') . ' · ' . $account->name)
@section('nav-title', __('mailclient_team.members.title'))
@include('partials.page-fill')

@section('content')
<x-index-page overflow="clip" :subtitle="$account->name . ' · ' . $account->email_address" back-route="mailclient.accounts.index" :back-label="__('mailclient_team.members.back')">
    <x-slot:actions>
        <x-icon-btn icon="person_add" tone="primary" size="sm" placement="bar" show-label data-entry-modal-trigger
                    :href="route('mailclient.accounts.members.create', $account)">{{ __('mailclient_team.members.action.add') }}</x-icon-btn>
    </x-slot:actions>

    <div role="note" class="alert alert-info alert-soft">
        <x-icon name="info" />
        <span>{{ __('mailclient_team.members.hint') }}</span>
    </div>

    <x-table scroll="flex" :pinRows="true" :caption="__('mailclient_team.members.title')">
        <x-slot:head>
            <tr>
                <x-table.th>{{ __('mailclient_team.members.column.person') }}</x-table.th>
                @foreach (\App\Enums\MailClient\MailRight::cases() as $right)
                    <x-table.th align="center">{{ $right->label() }}</x-table.th>
                @endforeach
                <x-table.th align="right"><span class="sr-only">{{ __('mailclient_team.members.column.actions') }}</span></x-table.th>
            </tr>
        </x-slot:head>
        @foreach ($members as $member)
            @php
                /** @var \App\Models\MailClient\MailAccountMember $member */
                $name = $member->user?->name ?? '—';
                $grantHolder = (int) $account->oauth_user_id === (int) $member->user_id;
                $confirm = $grantHolder ? __('mailclient_team.members.confirm.remove_grant_holder', ['name' => $name]) : __('mailclient_team.members.confirm.remove', ['name' => $name]);
            @endphp
            <tr class="hover" data-mail-member="{{ $member->sqid }}">
                <td class="font-medium">
                    <span class="flex flex-wrap items-center gap-2">
                        {{ $name }}
                        @if ((int) $member->user_id === $selfId)
                            <x-status-badge tone="ghost" size="xs" outline>{{ __('mailclient_team.members.badge.you') }}</x-status-badge>
                        @endif
                        @if ($member->user?->isDeactivated())
                            <x-status-badge tone="ghost" size="xs">{{ __('mailclient_team.members.badge.deactivated') }}</x-status-badge>
                        @endif
                        @isset($withoutModule[$member->id])
                            <x-status-badge tone="warning" size="xs" outline :title="__('mailclient_team.members.badge.without_module_hint')">{{ __('mailclient_team.members.badge.without_module') }}</x-status-badge>
                        @endisset
                        @if ($grantHolder)
                            <x-status-badge tone="info" size="xs" outline :title="__('mailclient_team.members.badge.grant_holder_hint')">{{ __('mailclient_team.members.badge.grant_holder') }}</x-status-badge>
                        @endif
                        @if ($member->valid_until !== null)
                            @if ($member->valid_until->isPast())
                                <x-status-badge tone="ghost" size="xs" outline>{{ __('mailclient_team.members.badge.delegate_expired') }}</x-status-badge>
                            @else
                                <x-status-badge tone="warning" size="xs" outline>{{ __('mailclient_team.members.badge.delegate_until', ['date' => $member->valid_until->orgTz()->fdatetime()]) }}</x-status-badge>
                            @endif
                        @endif
                    </span>
                </td>
                @foreach (\App\Enums\MailClient\MailRight::cases() as $right)
                    <td class="text-center">
                        @if ($member->getAttribute($right->column()) === true)
                            <x-icon name="check" class="text-success" /><span class="sr-only">{{ __('mailclient_team.members.granted') }}</span>
                        @else
                            <span class="text-muted" aria-hidden="true">—</span><span class="sr-only">{{ __('mailclient_team.members.not_granted') }}</span>
                        @endif
                    </td>
                @endforeach
                <td class="text-right whitespace-nowrap">
                    <div class="flex items-center justify-end gap-1">
                        <x-icon-btn icon="edit" size="xs" data-entry-modal-trigger :href="route('mailclient.accounts.members.edit', [$account, $member])"
                                    :label="__('mailclient_team.members.action.edit', ['name' => $name])" />
                        <x-action-form :action="route('mailclient.accounts.members.destroy', [$account, $member])" method="DELETE"
                                       :confirm="$confirm" confirm-icon="person_remove" confirm-tone="error" :confirm-label="__('mailclient_team.members.action.remove_short')">
                            <x-icon-btn icon="person_remove" tone="error" size="xs" type="submit" :label="__('mailclient_team.members.action.remove', ['name' => $name])" />
                        </x-action-form>
                    </div>
                </td>
            </tr>
        @endforeach
    </x-table>
</x-index-page>
@endsection
