{{--
  Created on   : Fri Dec 18 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : show.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}

{{-- Abwesenheitsnotiz eines Postfachs (MVP-2089): immer der Stand beim Anbieter, nie ein gemerkter. Ohne Fähigkeit
     „nicht verfügbar“, ohne Zustimmung der Weg dorthin. Variablen: $account, $state, $current (MailAutoReplySetting|null),
     $error, $activeNow, $competing, $canManage, $consentAction. --}}

@extends('layouts.app')

@section('title', __('mailclient_rules.autoreply.title') . ' · ' . $account->name)
@section('nav-title', __('mailclient_rules.autoreply.title'))

@section('content')
<x-index-page :subtitle="$account->name . ' · ' . $account->email_address" back-route="mailclient.accounts.rules.index" :back-params="[$account]"
              :back-label="__('mailclient_rules.nav.rules')">
    <x-slot:actions>
        @if ($canManage && $current !== null)
            <x-icon-btn icon="edit" tone="primary" size="sm" placement="bar" show-label data-entry-modal-trigger
                        :href="route('mailclient.accounts.autoreply.edit', $account)">{{ __('mailclient_rules.autoreply.action.edit') }}</x-icon-btn>
        @endif
        <x-icon-btn icon="supervisor_account" size="sm" placement="menu" show-label :href="route('mailclient.delegations.index')">{{ __('mailclient_rules.nav.delegations') }}</x-icon-btn>
    </x-slot:actions>

    <x-card as="section" :title="__('mailclient_rules.autoreply.card')" icon="event_busy" data-mail-autoreply="{{ $state->value }}">
        <div class="flex flex-col gap-3">
            <div class="flex flex-wrap items-center gap-2">
                <x-status-badge size="sm" :tone="$state->tone()" outline>{{ $state->label() }}</x-status-badge>
                @if ($current !== null)
                    <x-status-badge size="sm" :tone="$activeNow ? 'success' : 'ghost'" data-mail-autoreply-active="{{ $activeNow ? '1' : '0' }}">
                        {{ __('mailclient_rules.autoreply.now.' . ($activeNow ? 'active' : 'inactive')) }}
                    </x-status-badge>
                @endif
            </div>

            @if ($state === \App\Enums\MailClient\MailMailboxSettingsState::Unsupported)
                <p class="text-sm text-muted" data-mail-autoreply-unsupported>{{ __('mailclient_rules.autoreply.unsupported.' . ($account->isPersonal() ? 'provider' : 'shared')) }}</p>
            @elseif ($state === \App\Enums\MailClient\MailMailboxSettingsState::ConsentRequired)
                <p class="text-sm text-muted">{{ __('mailclient_rules.autoreply.consent_hint') }}</p>
                @if ($consentAction !== null)
                    <div>
                        <x-action-form :action="$consentAction">
                            <x-icon-btn icon="verified_user" tone="primary" size="sm" type="submit" show-label>{{ __('mailclient_rules.server.action.consent') }}</x-icon-btn>
                        </x-action-form>
                    </div>
                @else
                    <p class="text-sm text-muted">{{ __('mailclient_rules.autoreply.consent_manager') }}</p>
                @endif
            @elseif ($error !== null)
                <p class="text-sm text-error">{{ __('mailclient_rules.autoreply.error.provider', ['error' => $error]) }}</p>
            @elseif ($current !== null)
                <x-detail-grid>
                    <x-detail-grid.row :label="__('mailclient_rules.autoreply.field.mode')" :value="$current->mode->label()" />
                    @if ($current->mode !== \App\Enums\MailClient\MailAutoReplyMode::Off)
                        @if ($current->startsAt !== null && $current->endsAt !== null)
                            <x-detail-grid.row :label="__('mailclient_rules.autoreply.field.period')"
                                               :value="__('mailclient_rules.autoreply.period', ['from' => $current->startsAt->orgTz()->fdatetime(), 'until' => $current->endsAt->orgTz()->fdatetime()])" />
                        @else
                            <x-detail-grid.row :label="__('mailclient_rules.autoreply.field.period')" :value="__('mailclient_rules.autoreply.no_period')" />
                        @endif
                        <x-detail-grid.row :label="__('mailclient_rules.autoreply.field.audience')" :value="$current->audience->label()" />
                        <x-detail-grid.row :label="__('mailclient_rules.autoreply.field.internal_text')" class="min-w-0 whitespace-pre-line break-words"
                                           :value="$current->internalText !== '' ? $current->internalText : '—'" />
                        @if ($current->audience !== \App\Enums\MailClient\MailAutoReplyAudience::None)
                            <x-detail-grid.row :label="__('mailclient_rules.autoreply.field.external_text')" class="min-w-0 whitespace-pre-line break-words"
                                               :value="$current->externalText !== '' ? $current->externalText : '—'" />
                        @endif
                    @endif
                </x-detail-grid>
                @if ($current->mode === \App\Enums\MailClient\MailAutoReplyMode::Always)
                    <p class="text-sm text-warning" data-mail-autoreply-always>{{ __('mailclient_rules.autoreply.always_hint') }}</p>
                @endif
                <p class="text-xs text-muted">{{ __('mailclient_rules.autoreply.source_hint') }}</p>
            @endif

            @if ($competing)
                <div role="note" class="alert alert-warning alert-soft" data-mail-autoreply-competing>
                    <x-icon name="warning" />
                    <span>{{ __('mailclient_rules.autoreply.competing') }}</span>
                </div>
            @endif
        </div>
    </x-card>
</x-index-page>
@endsection
