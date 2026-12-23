{{--
  Created on   : Fri Dec 18 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : index.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}

{{-- Vertretungen für Postfach und Kalender mit Frist (MVP-2089). Eine Vertretung im Personalbereich gibt hier keine Rechte;
     was gilt, steht ausdrücklich in dieser Liste. Variablen: $grantedMail, $receivedMail, $grantedCalendar,
     $receivedCalendar, $canGrantMail, $now. --}}

@extends('layouts.app')

@section('title', __('mailclient_rules.delegation.title'))
@section('nav-title', __('mailclient_rules.delegation.title'))

@php
    $untilText = static fn (?\Illuminate\Support\Carbon $until): string => $until?->orgTz()->fdatetime() ?? '—';
    $expired = static fn (?\Illuminate\Support\Carbon $until): bool => $until !== null && $until->lessThan($now);
    $rightsOf = static fn (\App\Models\MailClient\MailAccountMember $member): string => collect([
        \App\Enums\MailClient\MailRight::Read->value => $member->can_read,
        \App\Enums\MailClient\MailRight::Edit->value => $member->can_edit,
        \App\Enums\MailClient\MailRight::Send->value => $member->can_send,
    ])->filter()->keys()->map(static fn (string $right): string => \App\Enums\MailClient\MailRight::from($right)->label())->implode(', ');
@endphp

@section('content')
<x-index-page :subtitle="__('mailclient_rules.delegation.subtitle')" back-route="mailclient.index" :back-label="__('mailclient_rules.rules.back')">
    <x-slot:actions>
        @if ($canGrantMail)
            <x-icon-btn icon="mail" tone="primary" size="sm" placement="bar" show-label data-entry-modal-trigger
                        :href="route('mailclient.delegations.create', ['type' => 'mail'])">{{ __('mailclient_rules.delegation.action.add_mail') }}</x-icon-btn>
        @endif
        <x-icon-btn icon="calendar_month" size="sm" placement="bar" show-label data-entry-modal-trigger
                    :href="route('mailclient.delegations.create', ['type' => 'calendar'])">{{ __('mailclient_rules.delegation.action.add_calendar') }}</x-icon-btn>
    </x-slot:actions>

    <div role="note" class="alert alert-info alert-soft" data-mail-delegation-hr-note>
        <x-icon name="info" />
        <span>{{ __('mailclient_rules.delegation.hint') }}</span>
    </div>

    <x-table :caption="__('mailclient_rules.delegation.granted_title')" :empty-title="__('mailclient_rules.delegation.empty.granted')" :empty-message="__('mailclient_rules.delegation.empty.granted_text')" empty-icon="supervisor_account">
        <x-slot:head>
            <tr>
                <x-table.th>{{ __('mailclient_rules.delegation.column.kind') }}</x-table.th>
                <x-table.th>{{ __('mailclient_rules.delegation.column.deputy') }}</x-table.th>
                <x-table.th>{{ __('mailclient_rules.delegation.column.scope') }}</x-table.th>
                <x-table.th>{{ __('mailclient_rules.delegation.column.until') }}</x-table.th>
                <x-table.th align="right"><span class="sr-only">{{ __('mailclient_rules.delegation.column.actions') }}</span></x-table.th>
            </tr>
        </x-slot:head>
        @foreach ($grantedMail as $member)
            <tr class="hover" data-mail-delegation="mail:{{ $member->sqid }}">
                <td><x-status-badge size="sm" tone="info" outline icon="mail">{{ __('mailclient_rules.delegation.kind.mail') }}</x-status-badge></td>
                <td>{{ $member->user?->name ?? '—' }}</td>
                <td class="text-sm">{{ $member->account?->name ?? '—' }} <span class="text-muted">· {{ $rightsOf($member) }}</span></td>
                <td class="whitespace-nowrap text-sm">
                    {{ $untilText($member->valid_until) }}
                    @if ($expired($member->valid_until))
                        <x-status-badge size="xs" tone="ghost" outline>{{ __('mailclient_rules.delegation.expired') }}</x-status-badge>
                    @endif
                </td>
                <td class="text-right whitespace-nowrap">
                    <x-action-form :action="route('mailclient.delegations.mail.destroy', $member)" method="DELETE"
                                   :confirm="__('mailclient_rules.delegation.confirm.end', ['name' => $member->user?->name ?? '—'])" confirm-icon="person_remove" confirm-tone="error"
                                   :confirm-label="__('mailclient_rules.delegation.action.end_short')">
                        <x-icon-btn icon="person_remove" tone="error" size="xs" type="submit" :label="__('mailclient_rules.delegation.action.end', ['name' => $member->user?->name ?? '—'])" />
                    </x-action-form>
                </td>
            </tr>
        @endforeach
        @foreach ($grantedCalendar as $share)
            <tr class="hover" data-mail-delegation="calendar:{{ $share->sqid }}">
                <td><x-status-badge size="sm" tone="secondary" outline icon="calendar_month">{{ __('mailclient_rules.delegation.kind.calendar') }}</x-status-badge></td>
                <td>{{ $share->grantee?->name ?? '—' }}</td>
                <td class="text-sm">{{ $share->level->label() }}</td>
                <td class="whitespace-nowrap text-sm">
                    {{ $untilText($share->valid_until) }}
                    @if ($expired($share->valid_until))
                        <x-status-badge size="xs" tone="ghost" outline>{{ __('mailclient_rules.delegation.expired') }}</x-status-badge>
                    @endif
                </td>
                <td class="text-right whitespace-nowrap">
                    <x-action-form :action="route('mailclient.delegations.calendar.destroy', $share)" method="DELETE"
                                   :confirm="__('mailclient_rules.delegation.confirm.end', ['name' => $share->grantee?->name ?? '—'])" confirm-icon="person_remove" confirm-tone="error"
                                   :confirm-label="__('mailclient_rules.delegation.action.end_short')">
                        <x-icon-btn icon="person_remove" tone="error" size="xs" type="submit" :label="__('mailclient_rules.delegation.action.end', ['name' => $share->grantee?->name ?? '—'])" />
                    </x-action-form>
                </td>
            </tr>
        @endforeach
    </x-table>

    <x-table :caption="__('mailclient_rules.delegation.received_title')" :empty-title="__('mailclient_rules.delegation.empty.received')" :empty-message="__('mailclient_rules.delegation.empty.received_text')" empty-icon="supervisor_account">
        <x-slot:head>
            <tr>
                <x-table.th>{{ __('mailclient_rules.delegation.column.kind') }}</x-table.th>
                <x-table.th>{{ __('mailclient_rules.delegation.column.from') }}</x-table.th>
                <x-table.th>{{ __('mailclient_rules.delegation.column.scope') }}</x-table.th>
                <x-table.th>{{ __('mailclient_rules.delegation.column.until') }}</x-table.th>
                <x-table.th align="right"><span class="sr-only">{{ __('mailclient_rules.delegation.column.actions') }}</span></x-table.th>
            </tr>
        </x-slot:head>
        @foreach ($receivedMail as $member)
            <tr class="hover" data-mail-delegation-received="mail:{{ $member->sqid }}">
                <td><x-status-badge size="sm" tone="info" outline icon="mail">{{ __('mailclient_rules.delegation.kind.mail') }}</x-status-badge></td>
                <td>{{ $member->creator?->name ?? '—' }}</td>
                <td class="text-sm">{{ $member->account?->name ?? '—' }} <span class="text-muted">· {{ $rightsOf($member) }}</span></td>
                <td class="whitespace-nowrap text-sm">
                    {{ $untilText($member->valid_until) }}
                    @if ($expired($member->valid_until))
                        <x-status-badge size="xs" tone="ghost" outline>{{ __('mailclient_rules.delegation.expired') }}</x-status-badge>
                    @endif
                </td>
                <td class="text-right whitespace-nowrap">
                    <x-action-form :action="route('mailclient.delegations.mail.destroy', $member)" method="DELETE"
                                   :confirm="__('mailclient_rules.delegation.confirm.return')" confirm-icon="logout" confirm-tone="error"
                                   :confirm-label="__('mailclient_rules.delegation.action.end_short')">
                        <x-icon-btn icon="logout" size="xs" type="submit" :label="__('mailclient_rules.delegation.action.return')" />
                    </x-action-form>
                </td>
            </tr>
        @endforeach
        @foreach ($receivedCalendar as $share)
            <tr class="hover" data-mail-delegation-received="calendar:{{ $share->sqid }}">
                <td><x-status-badge size="sm" tone="secondary" outline icon="calendar_month">{{ __('mailclient_rules.delegation.kind.calendar') }}</x-status-badge></td>
                <td>{{ $share->owner?->name ?? '—' }}</td>
                <td class="text-sm">{{ $share->level->label() }}</td>
                <td class="whitespace-nowrap text-sm">
                    {{ $untilText($share->valid_until) }}
                    @if ($expired($share->valid_until))
                        <x-status-badge size="xs" tone="ghost" outline>{{ __('mailclient_rules.delegation.expired') }}</x-status-badge>
                    @endif
                </td>
                <td class="text-right whitespace-nowrap">
                    <x-action-form :action="route('mailclient.delegations.calendar.destroy', $share)" method="DELETE"
                                   :confirm="__('mailclient_rules.delegation.confirm.return')" confirm-icon="logout" confirm-tone="error"
                                   :confirm-label="__('mailclient_rules.delegation.action.end_short')">
                        <x-icon-btn icon="logout" size="xs" type="submit" :label="__('mailclient_rules.delegation.action.return')" />
                    </x-action-form>
                </td>
            </tr>
        @endforeach
    </x-table>
</x-index-page>
@endsection
