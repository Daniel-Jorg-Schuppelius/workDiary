{{--
  Created on   : Thu Dec 17 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _state.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}

{{-- Abrufstand und Suchumfang des gewählten Postfachs (MVP-2038): nie mehr behaupten, als abgeglichen ist. Über
     alle Postfächer (MVP-2088) entfallen die Hinweise je Postfach; die Grenze gilt dann für alle zugleich. --}}

@php
    $status = $account?->status;
    $errorCode = $account?->last_sync_error;
    $errorText = $errorCode === null ? null : \App\Services\MailClient\MailErrorText::forSync($errorCode);
    $scopeUnread = match (true) {
        $folder !== null => $unreadByFolder[$folder->id] ?? 0,
        $scope->allAccounts => $unreadTotal,
        $account !== null => $unreadByAccount[$account->id] ?? 0,
        default => 0,
    };
@endphp

@if ($account === null)
    {{-- Ansicht über alle Postfächer: Stand je Postfach steht in dessen Ansicht. --}}
@elseif ($status === \App\Enums\MailClient\MailAccountStatus::AuthFailed)
    <div role="alert" class="alert alert-error text-sm" data-mail-state="auth_failed">
        <x-icon name="key_off" />
        <span class="grow">{{ __('mailclient.mailbox.notice.auth_failed') }}</span>
        @if ($accountsUrl !== null)
            <x-icon-btn icon="login" size="sm" :href="$accountsUrl" show-label>{{ __('mailclient.mailbox.action.reauth') }}</x-icon-btn>
        @endif
    </div>
@elseif ($status === \App\Enums\MailClient\MailAccountStatus::Pending)
    <div role="status" class="alert bg-info/10 border-info/30 text-sm text-base-content" data-mail-state="pending">
        <x-icon name="pending" />
        <span class="grow">{{ __('mailclient.mailbox.notice.pending') }}</span>
        @if ($accountsUrl !== null)
            <x-icon-btn icon="manage_accounts" size="sm" :href="$accountsUrl" show-label>{{ __('mailclient.mailbox.action.accounts') }}</x-icon-btn>
        @endif
    </div>
@elseif (! $status->allowsSync())
    <div role="alert" class="alert alert-warning text-sm" data-mail-state="{{ $status->value }}">
        <x-icon name="pause_circle" />
        <span class="grow">{{ __('mailclient.mailbox.notice.' . ($status === \App\Enums\MailClient\MailAccountStatus::Paused ? 'paused' : 'disconnected')) }}</span>
        @if ($accountsUrl !== null)
            <x-icon-btn icon="manage_accounts" size="sm" :href="$accountsUrl" show-label>{{ __('mailclient.mailbox.action.accounts') }}</x-icon-btn>
        @endif
    </div>
@elseif ($errorText !== null)
    <div role="alert" class="alert alert-warning text-sm" data-mail-state="error">
        <x-icon name="sync_problem" />
        <span class="grow">{{ __('mailclient.mailbox.notice.error', ['error' => $errorText]) }}</span>
        <x-action-form :action="route('mailclient.sync', $account)">
            <x-icon-btn icon="refresh" size="sm" type="submit" show-label>{{ __('mailclient.mailbox.action.retry') }}</x-icon-btn>
        </x-action-form>
    </div>
@elseif ($account->last_synced_at === null)
    <div role="status" class="alert bg-info/10 border-info/30 text-sm text-base-content" data-mail-state="first_sync">
        <x-icon name="hourglass_top" />
        <span class="grow">{{ __('mailclient.mailbox.notice.first_sync') }}</span>
    </div>
@endif

<div role="status" class="flex flex-wrap items-center gap-x-4 gap-y-1 px-1 text-xs text-muted" data-mail-scope>
    <span>{{ $syncedFrom !== null ? __('mailclient.mailbox.scope.synced_from', ['date' => $syncedFrom->orgTz()->fdate()]) : __('mailclient.mailbox.scope.synced_nothing') }}</span>
    @if ($account !== null)
        <span>{{ $account->last_synced_at !== null ? __('mailclient.mailbox.scope.last_sync', ['time' => $account->last_synced_at->orgTz()->fdatetime()]) : __('mailclient.mailbox.scope.never_synced') }}</span>
    @endif
    @if ($folder !== null || $scope->spansFolders())
        <a class="link link-hover rounded-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary"
           href="{{ \App\Services\UI\DateRangeContext::keep(route('mailclient.index', $listParams + ['unread' => 1])) }}">{{ __('mailclient.mailbox.scope.unread', ['count' => $scopeUnread]) }}</a>
    @endif
    <span>{{ $filters['q'] !== null ? __('mailclient.mailbox.scope.search') : __('mailclient.mailbox.scope.period') }}</span>
</div>
