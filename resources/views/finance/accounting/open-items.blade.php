{{--
  Created on   : Fri Aug 21 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : open-items.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html

  Offene Posten (Feature 125, MVP-674). Der Posten ist eine Projektion der
  Festbuchung — deshalb führt jede Zeile zurück auf ihre Buchung.
--}}

@extends('layouts.app')

@section('title', __('accounting.open_items.title'))
@section('nav-title', __('accounting.open_items.title'))

@include('partials.page-fill')

@section('content')
    <x-index-page overflow="clip" :subtitle="__('accounting.open_items.subtitle')">
        <x-accounting.sovereignty-note />

        <div role="tablist" class="tabs tabs-box w-fit">
            @foreach (\App\Enums\Finance\OpenItemDirection::cases() as $tab)
                <a role="tab" class="tab {{ $direction === $tab ? 'tab-active' : '' }}"
                   href="{{ route('finance.accounting.open-items.index', array_filter(['direction' => $tab->value, 'status' => $selectedStatus?->value])) }}">
                    {{ $tab->label() }}
                </a>
            @endforeach
        </div>

        <div class="grid gap-3 sm:grid-cols-5">
            @foreach (['not_due', 'd30', 'd60', 'd90', 'd90plus'] as $bucket)
                <x-kpi-tile :label="__('accounting.open_items.bucket.' . $bucket)" :value="$buckets[$bucket]" format="money" />
            @endforeach
        </div>

        <x-filter-bar :action="route('finance.accounting.open-items.index')" :reset="route('finance.accounting.open-items.index', ['direction' => $direction->value])">
            <input type="hidden" name="direction" value="{{ $direction->value }}">
            <select name="status" class="select select-sm select-bordered w-56 shrink-0" aria-label="{{ __('accounting.ledger.column.status') }}">
                <option value="">{{ __('accounting.dispute.filter_all') }}</option>
                @foreach ($statuses as $status)
                    <option value="{{ $status->value }}" @selected($selectedStatus === $status)>{{ $status->label() }}</option>
                @endforeach
            </select>
        </x-filter-bar>

        <x-table scroll="flex" :zebra="true">
            <x-slot:head>
                <tr>
                    <th>{{ __('accounting.ledger.column.document_reference') }}</th>
                    <th>{{ __('accounting.open_items.column.counterparty') }}</th>
                    <th>{{ __('accounting.ledger.column.document_on') }}</th>
                    <th>{{ __('accounting.open_items.column.due_date') }}</th>
                    <th class="text-right">{{ __('accounting.open_items.column.original') }}</th>
                    <th class="text-right">{{ __('accounting.open_items.column.open') }}</th>
                    <th>{{ __('accounting.ledger.column.status') }}</th>
                    <th class="text-right"></th>
                </tr>
            </x-slot:head>
            @forelse ($items as $item)
                @php($pendingDraft = $pendingDrafts[$item->id] ?? null)
                <tr class="hover">
                    <td class="font-medium">{{ $item->document_reference ?? '—' }}</td>
                    <td>{{ $item->counterparty?->name ?? '—' }}</td>
                    <td>{{ $item->document_date->fdate() }}</td>
                    <td>
                        {{ $item->due_date?->fdate() ?? '—' }}
                        @if (($item->ageInDays() ?? 0) > 0)
                            <x-status-badge tone="error" size="xs" class="ml-1">{{ trans_choice('accounting.open_items.overdue_days', $item->ageInDays(), ['days' => $item->ageInDays()]) }}</x-status-badge>
                        @endif
                    </td>
                    <td class="text-right font-mono">
                        {{ $item->original_amount?->format() }}
                        @if ($item->isForeignCurrency())
                            <div class="text-xs text-muted">{{ $item->document_amount->format() }}</div>
                        @endif
                    </td>
                    <td class="text-right font-mono">
                        {{ $item->open_amount?->format() }}
                        @if ($item->isForeignCurrency())
                            <div class="text-xs text-muted">{{ $item->document_open_amount?->format() }}</div>
                        @endif
                        @if ($hint = $exchangeHints[$item->id] ?? null)
                            {{-- Kurs seit dem Beleg gelaufen (MVP-2021): Anzeige, keine Bewertung. --}}
                            <x-status-badge :tone="$hint['adverse'] ? 'warning' : 'info'" size="xs"
                                            :title="__('accounting.open_items.exchange_hint', ['month' => $hint['period']->format('m/Y'), 'difference' => $hint['difference']->format()])">{{ __('accounting.open_items.exchange_value', ['value' => $hint['value']->format(), 'percent' => \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat($hint['percent'], 1)]) }}</x-status-badge>
                        @endif
                    </td>
                    <td>
                        <x-status-badge :tone="$item->status->tone()">{{ $item->status->label() }}</x-status-badge>
                        @if ($pendingDraft)
                            <x-status-badge tone="info" size="xs" class="ml-1">{{ __('accounting.open_items.awaiting_approval') }}</x-status-badge>
                        @endif
                        @if ($item->status === \App\Enums\Finance\OpenItemStatus::Disputed && $item->disputed_at)
                            <div class="text-xs text-base-content/70">{{ __('accounting.dispute.since', ['date' => $item->disputed_at->orgTz()->fdate(), 'reason' => (string) $item->dispute_note]) }}</div>
                        @endif
                    </td>
                    <td class="text-right">
                        <div class="flex justify-end gap-1">
                            <x-icon-btn icon="menu_book" size="xs" tone="ghost"
                                        :href="route('finance.accounting.journal.show', $item->entry)"
                                        :label="__('accounting.open_items.action.show_entry')" />
                            @if ($pendingDraft)
                                {{-- Wartende Gegenbuchung (E9): kein zweiter Ausgleich, sondern der Weg zur Freigabe. --}}
                                <x-icon-btn icon="pending_actions" size="xs" tone="ghost"
                                            :href="route('finance.accounting.journal.show', $pendingDraft)"
                                            :label="__('accounting.open_items.action.show_pending')" />
                            @elseif ($canPost && $item->status->isOpen())
                                <x-icon-btn icon="playlist_add_check" size="xs" tone="ghost"
                                            data-entry-modal-trigger
                                            :href="route('finance.accounting.open-items.settle-form', $item)"
                                            :label="__('accounting.open_items.action.settle')" />
                            @endif
                            @if ($canPost && $item->status === \App\Enums\Finance\OpenItemStatus::Disputed)
                                <x-action-form :action="route('finance.accounting.open-items.dispute.withdraw', $item)" method="POST"
                                               :confirm="__('accounting.dispute.confirm.withdraw')">
                                    <x-icon-btn icon="undo" size="xs" tone="ghost" type="submit"
                                                :label="__('accounting.dispute.action.withdraw')" />
                                </x-action-form>
                            @elseif ($canPost && $item->status->isOpen())
                                <x-icon-btn icon="gavel" size="xs" tone="ghost"
                                            data-entry-modal-trigger
                                            :href="route('finance.accounting.open-items.dispute-form', $item)"
                                            :label="__('accounting.dispute.action.mark')" />
                            @endif
                        </div>
                    </td>
                </tr>
            @empty
                <x-table.empty :colspan="8" icon="account_balance_wallet" :title="__('accounting.open_items.empty')" compact />
            @endforelse
        </x-table>

        <x-pagination :paginator="$items" standing />
    </x-index-page>
@endsection
