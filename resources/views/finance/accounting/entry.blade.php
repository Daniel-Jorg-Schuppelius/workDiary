{{--
  Created on   : Fri Aug 21 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : entry.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html

  Einzelne Buchung (Feature 125, MVP-672): Kopf, Zeilen und — bei Storno —
  der Bezug in beide Richtungen. Eine Festbuchung wird hier nur gelesen.
--}}

@extends('layouts.app')

@section('title', __('accounting.ledger.entry.title'))
@section('nav-title', __('accounting.ledger.entry.title'))

@section('content')
    <x-page-toolbar :subtitle="$entry->memo">
        <x-slot:badges>
            <x-status-badge :tone="$entry->status->tone()">{{ $entry->status->label() }}</x-status-badge>
            @if ($directKind)
                <x-status-badge :tone="$directKind->tone()">{{ $directKind->label() }}</x-status-badge>
            @endif
        </x-slot:badges>
        <x-slot:actions>
            @if ($canPost && $entry->status->isMutable() && ! $awaitsSecondPerson)
                <x-action-form :action="route('finance.accounting.journal.post', $entry)" method="POST">
                    <x-button type="submit" tone="primary" size="sm">{{ __('accounting.ledger.action.post') }}</x-button>
                </x-action-form>
            @endif
            @if ($canPrepare && $entry->status->isMutable())
                @unless ($directKind)
                    <x-icon-btn icon="edit" size="sm" tone="ghost" show-label
                                data-entry-modal-trigger
                                :href="route('finance.accounting.journal.edit', $entry)"
                                :label="__('accounting.entry_form.action.edit')" />
                @endunless
                <x-icon-btn icon="account_tree" size="sm" tone="ghost" show-label
                            data-entry-modal-trigger
                            :href="route('finance.accounting.journal.cost-centers-form', $entry)"
                            :label="__('accounting.entry_form.action.cost_centers')" />
            @endif
            @if ($entry->status->isMutable() && ($directKind ? $canPost : $canPrepare))
                {{-- Nur Entwürfe (E24, MVP-1556); Festbuchungen bleiben unantastbar. --}}
                <x-action-form :action="route('finance.accounting.journal.discard', $entry)" method="POST"
                               :confirm="__('accounting.ledger.confirm.discard')" confirm-icon="delete" confirm-tone="error"
                               :confirm-label="__('accounting.ledger.action.discard')">
                    <x-icon-btn placement="danger" icon="delete" size="sm" tone="error" show-label type="submit"
                                :label="__('accounting.ledger.action.discard')" />
                </x-action-form>
            @endif
            @if ($canPost && $entry->status === \App\Enums\Finance\AccountingEntryStatus::Posted && ! $pendingReversal)
                <x-icon-btn icon="undo" size="sm" tone="warning" show-label
                            data-entry-modal-trigger
                            :href="route('finance.accounting.journal.reverse-form', $entry)"
                            :label="__('accounting.ledger.action.reverse')" />
            @endif
        </x-slot:actions>
    </x-page-toolbar>

    <div class="mt-4 grid gap-4">
        <x-card :title="__('accounting.ledger.entry.head')" icon="receipt_long">
            <x-detail-grid layout="cells" :cols="3" small-labels>
                <x-detail-grid.row :label="__('accounting.ledger.column.journal_no')" class="font-mono">{{ $entry->journal_no ?? '—' }}</x-detail-grid.row>
                <x-detail-grid.row :label="__('accounting.ledger.column.booked_on')">{{ $entry->booked_on->fdate() }}</x-detail-grid.row>
                <x-detail-grid.row :label="__('accounting.ledger.column.document_on')">{{ $entry->document_on?->fdate() ?? '—' }}</x-detail-grid.row>
                <x-detail-grid.row :label="__('accounting.ledger.column.document_reference')">{{ $entry->document_reference ?? '—' }}</x-detail-grid.row>
                <x-detail-grid.row :label="__('accounting.ledger.column.posted_by')">{{ $entry->postedBy?->name ?? '—' }}</x-detail-grid.row>
                <x-detail-grid.row :label="__('accounting.ledger.column.source')">
                    @if ($source === null)
                        —
                    @elseif ($source['url'] !== null)
                        <a href="{{ $source['url'] }}" class="link link-primary" title="{{ $source['key'] }}">{{ $source['label'] }}</a>
                    @else
                        <span title="{{ $source['key'] }}">{{ $source['label'] }}</span>
                    @endif
                </x-detail-grid.row>
            </x-detail-grid>

            @if ($directKind)
                <div class="alert bg-info/10 border-info/30 mt-3 text-sm" role="note">
                    <x-icon name="groups" />
                    <span>{{ __('accounting.ledger.entry.awaiting_approval', ['kind' => $directKind->label()]) }}</span>
                </div>
            @endif
            @if ($pendingReversal)
                <div class="alert bg-warning/10 border-warning/30 mt-3 text-sm" role="note">
                    <x-icon name="pending_actions" />
                    <span>
                        {{ __('accounting.ledger.entry.reversal_pending') }}
                        <a href="{{ route('finance.accounting.journal.show', $pendingReversal) }}" class="link">{{ __('accounting.ledger.action.show_pending') }}</a>
                    </span>
                </div>
            @endif
            @if ($entry->reverses)
                <div class="alert bg-warning/10 border-warning/30 mt-3 text-sm" role="note">
                    <x-icon name="undo" />
                    <span>{{ __('accounting.ledger.entry.is_reversal_of', ['no' => (string) $entry->reverses->journal_no]) }}</span>
                </div>
            @endif
            @if ($entry->reversedBy)
                <div class="alert bg-warning/10 border-warning/30 mt-3 text-sm" role="note">
                    <x-icon name="undo" />
                    <span>{{ __('accounting.ledger.entry.reversed_by', ['no' => (string) $entry->reversedBy->journal_no, 'reason' => (string) $entry->reversal_reason]) }}</span>
                </div>
            @endif
            @foreach ($budgetOverruns ?? [] as $overrun)
                <div class="alert bg-warning/10 border-warning/30 mt-3 text-sm" role="note">
                    <x-icon name="savings" />
                    <span>{{ __('accounting.budget.overrun', [
                        'account' => $overrun['account']->number . ' ' . $overrun['account']->name,
                        'center' => $overrun['cost_center'] !== null ? $overrun['cost_center']->code : '—',
                        'month' => $overrun['month']->translatedFormat('M Y'),
                        'actual' => $overrun['actual']->format(),
                        'budget' => $overrun['budget']->format(),
                    ]) }}</span>
                </div>
            @endforeach
        </x-card>

        <x-card :title="__('accounting.ledger.entry.lines')" icon="table_rows">
            <x-table :bare="true">
                <x-slot:head>
                    <tr>
                        <th>#</th>
                        <th>{{ __('accounting.ledger.column.account') }}</th>
                        <th>{{ __('accounting.ledger.column.memo') }}</th>
                        <th>{{ __('accounting.entry_form.tax_code') }}</th>
                        <th>{{ __('accounting.ledger.field.cost_center') }}</th>
                        <th>{{ __('accounting.entry_form.counterparty') }}</th>
                        <th class="text-right">{{ __('accounting.ledger.column.debit') }}</th>
                        <th class="text-right">{{ __('accounting.ledger.column.credit') }}</th>
                    </tr>
                </x-slot:head>
                @foreach ($entry->lines as $line)
                    <tr class="hover">
                        <td class="font-mono">{{ $line->line_no }}</td>
                        <td>{{ $line->account?->displayLabel() ?? '—' }}</td>
                        <td class="text-sm text-base-content/70">{{ $line->memo }}</td>
                        <td class="text-sm">{{ $line->taxCode?->code ?? '' }}</td>
                        <td class="text-sm">{{ $line->costCenter?->code ?? '' }}</td>
                        <td class="text-sm">{{ $line->counterparty?->name ?? '' }}</td>
                        <td class="text-right font-mono">{{ $line->debit?->format() ?? '' }}</td>
                        <td class="text-right font-mono">{{ $line->credit?->format() ?? '' }}</td>
                    </tr>
                @endforeach
                <tr class="font-semibold">
                    <td colspan="6">{{ __('accounting.ledger.entry.total') }}</td>
                    <td class="text-right font-mono">{{ $entry->debitTotal()->format() }}</td>
                    <td class="text-right font-mono">{{ $entry->creditTotal()->format() }}</td>
                </tr>
            </x-table>
        </x-card>
    </div>
@endsection
