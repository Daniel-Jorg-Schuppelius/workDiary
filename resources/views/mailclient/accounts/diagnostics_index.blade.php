{{--
  Created on   : Fri Dec 18 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : diagnostics_index.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}

{{-- Diagnose aller Postfächer der Organisation (Feature 209, MVP-2045), nur mit `mailclient.diagnostics.view`. Ohne Adressen und ohne Inhalt.
     Variablen: $accounts (Seite der Konten), $rows (ID → Anbieter, nächster Lauf, Fehlertext, offene Aufträge, offene Ablage). --}}

@extends('layouts.app')

@section('title', __('mailclient_lifecycle.diagnostics.overview_title'))
@section('nav-title', __('mailclient_lifecycle.diagnostics.overview_title'))
@include('partials.page-fill')

@section('content')
<x-index-page overflow="clip" :subtitle="__('mailclient_lifecycle.diagnostics.subtitle')" back-route="mailclient.accounts.index" :back-label="__('mailclient_lifecycle.diagnostics.back')">
    @if ($accounts->isEmpty())
        <x-empty-state framed icon="mail" :title="__('mailclient_lifecycle.diagnostics.empty')" />
    @else
        <x-table scroll="flex" :pinRows="true">
            <x-slot:head>
                <tr>
                    <th>{{ __('mailclient_accounts.column.name') }}</th>
                    <th>{{ __('mailclient_accounts.column.kind') }}</th>
                    <th>{{ __('mailclient_accounts.column.provider') }}</th>
                    <th>{{ __('mailclient_accounts.column.status') }}</th>
                    <th>{{ __('mailclient_accounts.column.last_synced') }}</th>
                    <th>{{ __('mailclient_lifecycle.diagnostics.field.next_run') }}</th>
                    <th class="text-right">{{ __('mailclient_lifecycle.diagnostics.column.failures') }}</th>
                    <th>{{ __('mailclient_accounts.column.last_error') }}</th>
                    <th class="text-right">{{ __('mailclient_lifecycle.diagnostics.column.queue') }}</th>
                    <th class="w-px"></th>
                </tr>
            </x-slot:head>
            @foreach ($accounts as $account)
                @php
                    /** @var \App\Models\MailClient\MailAccount $account */
                    $row = $rows[$account->id];
                @endphp
                <tr class="hover" data-mail-diagnostics-row="{{ $account->sqid }}">
                    <td class="font-medium">
                        <x-icon :name="$account->isPersonal() ? 'person' : 'group'" class="align-middle text-muted" />
                        {{ $account->name }}
                        @if ($account->isPersonal() && $account->owner !== null)
                            <div class="text-xs text-muted truncate">{{ $account->owner->name }}</div>
                        @endif
                    </td>
                    <td>{{ $account->kind->label() }}</td>
                    <td>{{ $row['provider'] ?? __('mailclient_accounts.provider_unavailable') }}</td>
                    <td><x-status-badge size="sm" :tone="$account->status->tone()">{{ $account->status->label() }}</x-status-badge></td>
                    <td class="text-sm whitespace-nowrap tabular-nums">{{ $account->last_synced_at?->orgTz()->fdatetime() ?? __('mailclient_accounts.never_synced') }}</td>
                    <td class="text-sm whitespace-nowrap tabular-nums">
                        @if ($row['next_run_at'] === null)
                            <span class="text-muted">—</span>
                        @elseif ($row['next_run_at']->isPast())
                            {{ __('mailclient_lifecycle.diagnostics.next_run_due') }}
                        @else
                            {{ $row['next_run_at']->orgTz()->fdatetime() }}
                        @endif
                    </td>
                    <td class="text-right tabular-nums">{{ (int) $account->consecutive_failures }}</td>
                    <td class="text-sm">
                        @if ($row['error_text'] !== null)
                            <span class="text-error">{{ $row['error_text'] }}</span>
                        @else
                            <span class="text-muted">—</span>
                        @endif
                    </td>
                    <td class="text-right text-sm whitespace-nowrap tabular-nums">
                        {{ __('mailclient_lifecycle.diagnostics.queue_summary', ['dispatches' => $row['open_dispatches'], 'copies' => $row['open_copies']]) }}
                    </td>
                    <td class="text-right whitespace-nowrap">
                        <x-icon-btn icon="monitor_heart" size="xs" :href="route('mailclient.accounts.diagnostics', $account)" :label="__('mailclient_accounts.action.diagnostics')" />
                    </td>
                </tr>
            @endforeach
        </x-table>

        <x-pagination :paginator="$accounts" standing />
    @endif
</x-index-page>
@endsection
