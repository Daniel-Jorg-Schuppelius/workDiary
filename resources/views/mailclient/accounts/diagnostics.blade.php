{{--
  Created on   : Fri Dec 18 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : diagnostics.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}

{{-- Diagnose eines Postfachs (Feature 209, MVP-2045), ohne Inhalt und ohne Geheimnisse. Variablen: $diagnosis (MailAccountDiagnosis),
     $journal (Kontojournal im Zeitraum der Kopfzeile, `note` = übersetzter Code bzw. Ursache), $overview (Übersicht aller Postfächer erlaubt). --}}

@extends('layouts.app')

@php
    /** @var \App\Services\MailClient\Diagnostics\MailAccountDiagnosis $diagnosis */
    $account = $diagnosis->account;
    $status = $account->status;
    $bytes = static fn (int $value): string => \CommonToolkit\Helper\Data\NumberHelper::formatBytes($value, 1);
    $count = static fn (int $value): string => \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat($value, 0, withThousandsSeparator: true);
@endphp

@section('title', __('mailclient_lifecycle.diagnostics.title_account', ['name' => $account->name]))
@section('nav-title', __('mailclient_lifecycle.diagnostics.title'))

@section('content')
<x-page-shell>
    <x-entity-header :title="$account->name" :back-route="route('mailclient.accounts.index')" :back-label="__('mailclient_lifecycle.diagnostics.back')">
        <x-slot:badges>
            <x-status-badge :tone="$status->tone()">{{ $status->label() }}</x-status-badge>
        </x-slot:badges>
        <x-slot:meta>{{ $account->kind->label() }} · {{ $diagnosis->providerLabel ?? __('mailclient_accounts.provider_unavailable') }}@if ($diagnosis->ownerName !== null) · {{ $diagnosis->ownerName }}@endif</x-slot:meta>
        @if ($overview)
            <x-slot:actions>
                <x-icon-btn icon="monitor_heart" size="sm" :href="route('mailclient.diagnostics.index')" show-label>{{ __('mailclient_lifecycle.diagnostics.overview_title') }}</x-icon-btn>
            </x-slot:actions>
        @endif
    </x-entity-header>

    <p class="text-sm text-muted" data-mail-diagnostics-note>{{ __('mailclient_lifecycle.diagnostics.no_content_note') }}</p>

    <div class="grid gap-4 lg:grid-cols-2">
        <x-card :title="__('mailclient_lifecycle.diagnostics.section.sync')" data-mail-diagnostics-sync>
            <x-detail-grid>
                <x-detail-grid.row :label="__('mailclient_lifecycle.diagnostics.field.last_synced')" class="tabular-nums"
                                   :value="$account->last_synced_at?->orgTz()->fdatetime() ?? __('mailclient_accounts.never_synced')" />
                <x-detail-grid.row :label="__('mailclient_lifecycle.diagnostics.field.next_run')" class="tabular-nums">
                    @if ($diagnosis->nextRunAt === null)
                        {{ __('mailclient_lifecycle.diagnostics.next_run_none') }}
                    @elseif ($diagnosis->nextRunAt->isPast())
                        {{ __('mailclient_lifecycle.diagnostics.next_run_due') }}
                    @else
                        {{ $diagnosis->nextRunAt->orgTz()->fdatetime() }}
                    @endif
                </x-detail-grid.row>
                <x-detail-grid.row :label="__('mailclient_lifecycle.diagnostics.field.interval')"
                                   :value="(int) $account->consecutive_failures > 0
                                       ? trans_choice('mailclient_lifecycle.diagnostics.backoff', (int) $account->consecutive_failures, ['count' => (int) $account->consecutive_failures, 'minutes' => $diagnosis->intervalMinutes])
                                       : __('mailclient_lifecycle.diagnostics.interval', ['minutes' => $diagnosis->intervalMinutes])" />
                <x-detail-grid.row :label="__('mailclient_lifecycle.diagnostics.field.last_error')">
                    @if ($diagnosis->lastErrorText !== null)
                        <span class="text-error">{{ $diagnosis->lastErrorText }}</span>
                        <span class="font-mono text-xs text-muted">{{ \App\Services\MailClient\Diagnostics\MailAccountDiagnostics::safeCode($account->last_sync_error) }}</span>
                    @else
                        —
                    @endif
                </x-detail-grid.row>
                @if ($account->paused_at !== null)
                    <x-detail-grid.row :label="__('mailclient_lifecycle.diagnostics.field.paused_at')" class="tabular-nums" :value="$account->paused_at->orgTz()->fdatetime()" />
                @endif
                @if ($account->disconnected_at !== null)
                    <x-detail-grid.row :label="__('mailclient_lifecycle.diagnostics.field.disconnected_at')" class="tabular-nums" :value="$account->disconnected_at->orgTz()->fdatetime()" />
                @endif
                <x-detail-grid.row :label="__('mailclient_lifecycle.diagnostics.field.initial_sync')"
                                   :value="__('mailclient_accounts.field.sync_days', ['days' => (int) $account->initial_sync_days])" />
            </x-detail-grid>
        </x-card>

        <x-card :title="__('mailclient_lifecycle.diagnostics.section.queue')" data-mail-diagnostics-queue>
            <x-detail-grid layout="split" divided>
                @foreach (['queued', 'sending', 'unknown', 'rejected', 'cancelled'] as $state)
                    <x-detail-grid.row :label="\App\Enums\MailClient\MailDispatchStatus::from($state)->label()" class="tabular-nums" :value="$count($diagnosis->dispatches[$state])" />
                @endforeach
                <x-detail-grid.row :label="__('mailclient_lifecycle.diagnostics.field.sent_copy_pending')" class="tabular-nums" :value="$count($diagnosis->sentCopies['pending'])" />
                <x-detail-grid.row :label="__('mailclient_lifecycle.diagnostics.field.sent_copy_failed')" class="tabular-nums" :value="$count($diagnosis->sentCopies['failed'])" />
            </x-detail-grid>
        </x-card>

        <x-card :title="__('mailclient_lifecycle.diagnostics.section.cache')" data-mail-diagnostics-cache>
            <x-detail-grid layout="split" divided>
                <x-detail-grid.row :label="__('mailclient_lifecycle.diagnostics.field.folders')" class="tabular-nums" :value="$count($diagnosis->cache['folders'])" />
                <x-detail-grid.row :label="__('mailclient_lifecycle.diagnostics.field.messages')" class="tabular-nums"
                                   :value="__('mailclient_lifecycle.diagnostics.of_limit', ['value' => $count($diagnosis->cache['messages']), 'limit' => $count($diagnosis->limits['max_messages_per_account'])])" />
                <x-detail-grid.row :label="__('mailclient_lifecycle.diagnostics.field.removed')" class="tabular-nums" :value="$count($diagnosis->cache['removed'])" />
                <x-detail-grid.row :label="__('mailclient_lifecycle.diagnostics.field.bodies')" class="tabular-nums"
                                   :value="$count($diagnosis->cache['bodies']) . ' · ' . __('mailclient_lifecycle.diagnostics.of_limit', ['value' => $bytes($diagnosis->cache['body_bytes']), 'limit' => $bytes($diagnosis->limits['cache_bytes'])])" />
                <x-detail-grid.row :label="__('mailclient_lifecycle.diagnostics.field.attachments')" class="tabular-nums" :value="$count($diagnosis->cache['attachments'])" />
                <x-detail-grid.row :label="__('mailclient_lifecycle.diagnostics.field.drafts')" class="tabular-nums" :value="$count($diagnosis->cache['drafts'])" />
                <x-detail-grid.row :label="__('mailclient_lifecycle.diagnostics.field.open_handlings')" class="tabular-nums" :value="$count($diagnosis->cache['open_handlings'])" />
                <x-detail-grid.row :label="__('mailclient_lifecycle.diagnostics.field.oldest')" class="tabular-nums" :value="$diagnosis->oldestMessageAt?->orgTz()->fdate() ?? '—'" />
            </x-detail-grid>
            <p class="mt-3 text-xs text-muted">
                {{ __('mailclient_lifecycle.diagnostics.limits', [
                    'message_days' => max($diagnosis->limits['message_days'], $diagnosis->limits['initial_sync_days']),
                    'body_days' => $diagnosis->limits['body_days'],
                    'removed_days' => $diagnosis->limits['removed_days'],
                    'disconnected_days' => $diagnosis->limits['disconnected_days'],
                    'attachment' => $bytes($diagnosis->limits['attachment_bytes']),
                ]) }}
            </p>
        </x-card>

        <x-card :title="__('mailclient_lifecycle.diagnostics.section.network')" data-mail-diagnostics-network>
            <x-detail-grid>
                @forelse ($diagnosis->servers as $server)
                    <x-detail-grid.row :label="__('mailclient_lifecycle.diagnostics.server.' . $server['role'])">
                        <span class="font-mono text-xs">{{ $server['host'] }}:{{ $server['port'] }}</span>
                        · {{ \App\Support\Trans::or('mailclient_accounts.encryption.' . $server['encryption'], $server['encryption']) }}
                        @if ($server['problem'] !== null)
                            <div class="text-error text-xs">{{ $server['problem'] }}</div>
                        @endif
                    </x-detail-grid.row>
                @empty
                    <x-detail-grid.row :label="__('mailclient_lifecycle.diagnostics.field.provider')" :value="__('mailclient_lifecycle.diagnostics.provider_managed')" />
                @endforelse
                <x-detail-grid.row :label="__('mailclient_lifecycle.diagnostics.field.certificate')" :value="__('mailclient_lifecycle.diagnostics.certificate_always')" />
                <x-detail-grid.row :label="__('mailclient_lifecycle.diagnostics.field.private_network')"
                                   :value="__($diagnosis->privateNetworkAllowed ? 'mailclient_lifecycle.diagnostics.private_network_on' : 'mailclient_lifecycle.diagnostics.private_network_off')
                                       . ($diagnosis->privateNetworkPermitted ? '' : ' · ' . __('mailclient_lifecycle.diagnostics.private_network_operator_off'))" />
                @if ($diagnosis->tokenExpiresAt !== null || $diagnosis->grantHolderName !== null)
                    <x-detail-grid.row :label="__('mailclient_lifecycle.diagnostics.field.token_expires')" class="tabular-nums" :value="$diagnosis->tokenExpiresAt?->orgTz()->fdatetime() ?? '—'" />
                    <x-detail-grid.row :label="__('mailclient_lifecycle.diagnostics.field.grant_holder')" :value="$diagnosis->grantHolderName ?? '—'" />
                @endif
            </x-detail-grid>
        </x-card>
    </div>

    <x-card :title="__('mailclient_lifecycle.diagnostics.section.errors')" padding="p-0" data-mail-diagnostics-errors>
        @if ($diagnosis->recentErrors === [])
            <p class="p-4 text-sm text-muted">{{ __('mailclient_lifecycle.diagnostics.no_errors') }}</p>
        @else
            <x-table :bare="true" size="sm">
                <x-slot:head>
                    <tr>
                        <th>{{ __('mailclient_lifecycle.diagnostics.column.at') }}</th>
                        <th>{{ __('mailclient_lifecycle.diagnostics.column.source') }}</th>
                        <th>{{ __('mailclient_lifecycle.diagnostics.column.code') }}</th>
                        <th>{{ __('mailclient_lifecycle.diagnostics.column.text') }}</th>
                    </tr>
                </x-slot:head>
                @foreach ($diagnosis->recentErrors as $error)
                    <tr>
                        <td class="whitespace-nowrap tabular-nums text-sm">{{ $error['at']?->orgTz()->fdatetime() ?? '—' }}</td>
                        <td class="text-sm">{{ __('mailclient_lifecycle.diagnostics.source.' . $error['source']) }}</td>
                        <td class="font-mono text-xs">{{ $error['code'] }}</td>
                        <td class="text-sm">{{ $error['text'] }}</td>
                    </tr>
                @endforeach
            </x-table>
        @endif
    </x-card>

    <x-card :title="__('mailclient_lifecycle.diagnostics.section.journal')" data-mail-diagnostics-journal>
        <x-journal :entries="$journal" :payload-keys="[]" :empty-text="__('mailclient_lifecycle.diagnostics.journal_empty')" />
    </x-card>
</x-page-shell>
@endsection
