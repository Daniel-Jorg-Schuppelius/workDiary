{{--
  Created on   : Thu Dec 17 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : index.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}

{{-- Postfächer verbinden (Feature 209, MVP-2035). Variablen: $accounts (eigene und freigegebene Konten), $providerLabels (Schlüssel → Bezeichnung),
     $manageable (ID → true bei Recht „Verwalten“), $authorize (ID → Start der Anmeldung beim Anbieter), $errorTexts (ID → letzter Fehler als Text),
     $creatable (Art → Anbieter → Bezeichnung), $noProviders, $highlight (Konto, dessen Anmeldung nach dem Anlegen ansteht),
     $diagnosticsOverview (Übersicht der Diagnose erlaubt, MVP-2045). --}}

@extends('layouts.app')

@section('title', __('mailclient_accounts.title'))
@section('nav-title', __('mailclient_accounts.title'))
@include('partials.page-fill')

@section('content')
<x-index-page overflow="clip" :subtitle="__('mailclient_accounts.subtitle')" back-route="mailclient.index" :back-label="__('mailclient_accounts.back')">
    <x-slot:actions>
        @if ($diagnosticsOverview)
            <x-icon-btn icon="monitor_heart" size="sm" :href="route('mailclient.diagnostics.index')" show-label>{{ __('mailclient_accounts.action.diagnostics_overview') }}</x-icon-btn>
        @endif
        @include('mailclient.accounts._create_actions', ['kinds' => $creatable])
    </x-slot:actions>

    @if ($highlight !== null)
        <div role="status" class="alert alert-info alert-soft" data-mail-account-authorize-notice>
            <x-icon name="login" />
            <span>{{ __('mailclient_accounts.authorize_notice', ['name' => $highlight->name]) }}</span>
            <x-action-form :action="$authorize[$highlight->id]">
                <x-icon-btn icon="login" tone="primary" size="sm" type="submit" show-label>{{ __('mailclient_accounts.action.authorize') }}</x-icon-btn>
            </x-action-form>
        </div>
    @endif

    @if ($noProviders)
        <div role="note" class="alert alert-warning alert-soft">
            <x-icon name="warning" />
            <span>{{ __('mailclient_accounts.no_providers') }}</span>
        </div>
    @endif

    @if ($accounts->isEmpty())
        <x-empty-state framed icon="mail" :title="__('mailclient_accounts.empty.title')" :message="__('mailclient_accounts.empty.message')">
            @if (isset($creatable['personal']))
                <x-slot:action>
                    @include('mailclient.accounts._create_actions', ['kinds' => ['personal' => $creatable['personal']]])
                </x-slot:action>
            @endif
        </x-empty-state>
    @else
        <x-table scroll="flex" :pinRows="true">
            <x-slot:head>
                <tr>
                    <th>{{ __('mailclient_accounts.column.name') }}</th>
                    <th>{{ __('mailclient_accounts.column.address') }}</th>
                    <th>{{ __('mailclient_accounts.column.kind') }}</th>
                    <th>{{ __('mailclient_accounts.column.provider') }}</th>
                    <th>{{ __('mailclient_accounts.column.status') }}</th>
                    <th>{{ __('mailclient_accounts.column.last_synced') }}</th>
                    <th>{{ __('mailclient_accounts.column.last_error') }}</th>
                    <th class="w-px"></th>
                </tr>
            </x-slot:head>
            @foreach ($accounts as $account)
                @php
                    /** @var \App\Models\MailClient\MailAccount $account */
                    $status = $account->status;
                    $providerKnown = isset($providerLabels[$account->provider]);
                @endphp
                <tr class="hover" data-mail-account="{{ $account->sqid }}">
                    <td class="font-medium">
                        <x-icon :name="$account->isPersonal() ? 'person' : 'group'" class="align-middle text-muted" />
                        {{ $account->name }}
                    </td>
                    <td class="text-sm">
                        @if ($account->email_address !== '')
                            <div class="truncate">{{ $account->email_address }}</div>
                            @if ($account->display_name)
                                <div class="text-xs text-muted truncate">{{ $account->display_name }}</div>
                            @endif
                        @else
                            <span class="text-muted">{{ __('mailclient_accounts.address_pending') }}</span>
                        @endif
                    </td>
                    <td>{{ $account->kind->label() }}</td>
                    <td>{{ $providerLabels[$account->provider] ?? __('mailclient_accounts.provider_unavailable') }}</td>
                    <td><x-status-badge size="sm" :tone="$status->tone()">{{ $status->label() }}</x-status-badge></td>
                    <td class="text-sm whitespace-nowrap">{{ $account->last_synced_at?->orgTz()->fdatetime() ?? __('mailclient_accounts.never_synced') }}</td>
                    <td class="text-sm">
                        @isset($errorTexts[$account->id])
                            <span class="text-error">{{ $errorTexts[$account->id] }}</span>
                        @else
                            <span class="text-muted">—</span>
                        @endisset
                    </td>
                    <td class="text-right whitespace-nowrap">
                        @isset($manageable[$account->id])
                            <div class="flex items-center justify-end gap-1">
                                <x-icon-btn icon="monitor_heart" size="xs" :href="route('mailclient.accounts.diagnostics', $account)" :label="__('mailclient_accounts.action.diagnostics')" />
                                @includeIf('mailclient.team._account_actions', ['account' => $account])
                                @isset($authorize[$account->id])
                                    <x-action-form :action="$authorize[$account->id]">
                                        <x-icon-btn icon="login" tone="primary" size="xs" type="submit" show-label>{{ __('mailclient_accounts.action.authorize') }}</x-icon-btn>
                                    </x-action-form>
                                @elseif ($providerKnown && $status !== \App\Enums\MailClient\MailAccountStatus::Disconnected)
                                    <x-action-form :action="route('mailclient.accounts.test', $account)">
                                        <x-icon-btn icon="network_check" size="xs" type="submit" :label="__('mailclient_accounts.action.test')" />
                                    </x-action-form>
                                @endisset
                                @if ($providerKnown)
                                    @if ($status === \App\Enums\MailClient\MailAccountStatus::Disconnected)
                                        <x-icon-btn icon="link" size="xs" data-entry-modal-trigger :href="route('mailclient.accounts.edit', $account)"
                                                    :label="__('mailclient_accounts.action.reconnect')" />
                                    @else
                                        <x-icon-btn icon="edit" size="xs" data-entry-modal-trigger :href="route('mailclient.accounts.edit', $account)"
                                                    :label="__('mailclient_accounts.action.edit')" />
                                    @endif
                                @endif
                                @if ($status === \App\Enums\MailClient\MailAccountStatus::Paused)
                                    <x-action-form :action="route('mailclient.accounts.resume', $account)">
                                        <x-icon-btn icon="play_arrow" size="xs" type="submit" :label="__('mailclient_accounts.action.resume')" />
                                    </x-action-form>
                                @elseif ($status === \App\Enums\MailClient\MailAccountStatus::Active || $status === \App\Enums\MailClient\MailAccountStatus::AuthFailed)
                                    <x-action-form :action="route('mailclient.accounts.pause', $account)">
                                        <x-icon-btn icon="pause" size="xs" type="submit" :label="__('mailclient_accounts.action.pause')" />
                                    </x-action-form>
                                @endif
                                @if ($status !== \App\Enums\MailClient\MailAccountStatus::Disconnected)
                                    <x-action-form :action="route('mailclient.accounts.disconnect', $account)"
                                                   :confirm="__('mailclient_accounts.confirm.disconnect', ['name' => $account->name])"
                                                   confirm-icon="link_off" confirm-tone="error"
                                                   :confirm-label="__('mailclient_accounts.action.disconnect')">
                                        <x-icon-btn icon="link_off" tone="error" size="xs" type="submit" :label="__('mailclient_accounts.action.disconnect')" />
                                    </x-action-form>
                                @else
                                    <x-action-form :action="route('mailclient.accounts.destroy', $account)" method="DELETE"
                                                   :confirm="__('mailclient_accounts.confirm.delete', ['name' => $account->name])"
                                                   confirm-icon="delete_forever" confirm-tone="error"
                                                   :confirm-label="__('mailclient_accounts.action.delete')">
                                        <x-icon-btn icon="delete_forever" tone="error" size="xs" type="submit" :label="__('mailclient_accounts.action.delete')" />
                                    </x-action-form>
                                @endif
                            </div>
                        @endisset
                    </td>
                </tr>
            @endforeach
        </x-table>

        <x-pagination :paginator="$accounts" standing />
    @endif
</x-index-page>
@endsection
