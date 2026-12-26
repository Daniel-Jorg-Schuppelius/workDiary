{{--
  Created on   : Sat Dec 19 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : index.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}

{{-- Protokoll „Automatisch abgelegt“ (Feature 215, MVP-2061). Variablen: $filings, $filters, $highlight, $recipients, $mode, $threshold, $canConfigure. --}}

@extends('layouts.app')

@section('title', __('mail_filing.title'))
@section('nav-title', __('mail_filing.title'))
@include('partials.page-fill')

@section('content')
<x-index-page overflow="clip" :subtitle="__('mail_filing.subtitle', ['mode' => $mode->label(), 'threshold' => $threshold])">
    <x-slot:actions>
        @if ($canConfigure)
            <x-icon-btn icon="settings" size="sm" tone="outline" data-entry-modal-trigger :href="route('admin.mail.auto-filing.edit')" show-label>{{ __('mail_filing.settings.title') }}</x-icon-btn>
        @endif
        <x-help-button topic="communication.mail-filing" />
    </x-slot:actions>
    @error('undo')<p class="text-sm text-error">{{ $message }}</p>@enderror

    <x-filter-bar :action="route('mail-filings.index')" :reset="route('mail-filings.index')">
        <x-filter-field :label="__('mail_filing.column.status')" for="mail-filing-status" class="min-w-40">
            <select id="mail-filing-status" name="status" class="select select-sm select-bordered w-full" data-autosubmit>
                <option value="">{{ __('mail_filing.filter.all') }}</option>
                @foreach (\App\Enums\Communication\MailFilingStatus::cases() as $option)
                    <option value="{{ $option->value }}" @selected($filters['status'] === $option->value)>{{ $option->label() }}</option>
                @endforeach
            </select>
        </x-filter-field>
        <x-filter-field :label="__('mail_filing.column.reason')" for="mail-filing-reason" class="min-w-40">
            <select id="mail-filing-reason" name="reason" class="select select-sm select-bordered w-full" data-autosubmit>
                <option value="">{{ __('mail_filing.filter.all') }}</option>
                @foreach (\App\Enums\Communication\MailFilingReason::cases() as $option)
                    <option value="{{ $option->value }}" @selected($filters['reason'] === $option->value)>{{ $option->label() }}</option>
                @endforeach
            </select>
        </x-filter-field>
        @if ($recipients->isNotEmpty())
            <x-filter-field :label="__('mail_filing.column.recipient')" for="mail-filing-recipient" class="min-w-44">
                <select id="mail-filing-recipient" name="recipient" class="select select-sm select-bordered w-full" data-autosubmit>
                    <option value="">{{ __('mail_filing.filter.all') }}</option>
                    @foreach ($recipients as $recipient)
                        <option value="{{ $recipient->sqid }}" @selected($filters['recipient'] === $recipient->sqid)>{{ $recipient->name }}</option>
                    @endforeach
                </select>
            </x-filter-field>
        @endif
    </x-filter-bar>

    <x-table scroll="flex" :pinRows="true" size="sm">
        <x-slot:head>
            <tr>
                <th>{{ __('mail_filing.column.filed_at') }}</th>
                <th>{{ __('mail_filing.column.subject') }}</th>
                <th>{{ __('mail_filing.column.customer') }}</th>
                <th>{{ __('mail_filing.column.order') }}</th>
                <th>{{ __('mail_filing.column.recipient') }}</th>
                <th>{{ __('mail_filing.column.reason') }}</th>
                <th>{{ __('mail_filing.column.checks') }}</th>
                <th>{{ __('mail_filing.column.status') }}</th>
                <th class="text-right">{{ __('mail_filing.column.actions') }}</th>
            </tr>
        </x-slot:head>
        @forelse ($filings as $filing)
            <tr class="hover {{ (int) $filing->id === $highlight ? 'bg-primary/5' : '' }}" id="mail-filing-{{ $filing->sqid }}">
                <td class="whitespace-nowrap text-sm">{{ $filing->filed_at->fdatetime() }}</td>
                <td class="max-w-xs">
                    <div class="truncate font-medium" title="{{ $filing->subject }}">{{ $filing->subject ?? __('mail.inbox.no_subject') }}</div>
                    <div class="truncate text-xs text-muted">{{ $filing->connection?->name }}</div>
                </td>
                <td class="text-sm">{{ $filing->customer?->name ?? '—' }}</td>
                <td class="text-sm">
                    @if ($filing->order !== null)
                        <x-order-link :entry="$filing->order" link-class="link link-hover">{{ $filing->order->title ?: '#' . $filing->order->id }}</x-order-link>
                    @else
                        —
                    @endif
                </td>
                <td class="whitespace-nowrap text-sm">{{ $filing->recipient?->name ?? '—' }}</td>
                <td class="whitespace-nowrap text-sm">
                    {{ $filing->reason->label() }}
                    <div class="text-xs text-muted tabular-nums">{{ __('mail_filing.score', ['score' => $filing->score]) }}</div>
                </td>
                <td class="whitespace-nowrap">
                    <x-status-badge :tone="$filing->trust_level?->tone() ?? 'ghost'" class="whitespace-nowrap">{{ $filing->trust_level?->label() ?? __('mail_filing.trust_missing') }}</x-status-badge>
                    @if ($filing->tone_level !== null)
                        <x-status-badge :tone="$filing->tone_level->tone()" class="whitespace-nowrap">{{ $filing->tone_level->label() }}</x-status-badge>
                    @endif
                </td>
                <td class="whitespace-nowrap"><x-status-badge :tone="$filing->status->tone()" class="whitespace-nowrap">{{ $filing->status->label() }}</x-status-badge></td>
                <td class="whitespace-nowrap text-right">
                    @can('acknowledge', $filing)
                        <x-action-form :action="route('mail-filings.acknowledge', $filing)" class="inline">
                            <x-icon-btn icon="done" size="xs" tone="outline" type="submit" show-label>{{ __('mail_filing.action.acknowledge') }}</x-icon-btn>
                        </x-action-form>
                    @endcan
                    @can('undo', $filing)
                        <x-icon-btn icon="undo" size="xs" tone="outline" show-label data-entry-modal-trigger
                                    :href="route('mail-filings.undo.dialog', $filing)">{{ __('mail_filing.action.undo') }}</x-icon-btn>
                    @endcan
                    {{-- Phase 206: Kundenfristen (Feature 197, MVP-2070) — erkannter Bescheid im Anhang. --}}
                    @if (isset($taxNotices[$filing->id]) && $filing->customer !== null)
                        <x-icon-btn icon="gavel" size="xs" tone="outline" show-label data-entry-modal-trigger data-tax-notice-suggestion
                                    :href="route('customer-deadlines.notices.create', ['customer' => $filing->customer->sqid, 'filing' => $filing->sqid, 'dialog' => 1])">{{ __('customer_deadline.notice.suggest') }}</x-icon-btn>
                    @endif
                </td>
            </tr>
        @empty
            <x-table.empty icon="move_to_inbox" :colspan="9" :title="__('mail_filing.empty_title')" :message="__('mail_filing.empty_message')" />
        @endforelse
    </x-table>
    <x-pagination :paginator="$filings" standing />
</x-index-page>
@endsection
