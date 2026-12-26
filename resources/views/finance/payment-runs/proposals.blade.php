{{--
  Created on   : Thu Aug 21 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : proposals.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html

  Zahlungsvorschlag (Feature 120, MVP-609): Vorschlag heisst Vorschlag — jede
  Position ist abwählbar, bevor ein Lauf entsteht.
--}}

@extends('layouts.app')

@section('title', __('sepa.proposal.title'))
@section('nav-title', __('sepa.proposal.title'))

@section('content')
    <x-index-page :subtitle="__('sepa.proposal.subtitle')">
        <form method="POST" action="{{ route('finance.payment-runs.store') }}" class="space-y-4">
            @csrf

            <div class="grid gap-3 sm:grid-cols-3">
                <x-select-field name="bank_account" :label="__('sepa.column.account')" required>
                    @foreach ($accounts as $account)
                        <option value="{{ $account->sqid }}">{{ $account->label }}</option>
                    @endforeach
                </x-select-field>
                <x-input-field name="execution_date" type="date" :label="__('sepa.column.execution_date')"
                               :value="old('execution_date', \App\Support\Tz::today()->toDateString())"
                               :hint="__('sepa.execution_hint')" />
                <x-input-field name="label" type="text" maxlength="191" :label="__('sepa.column.label')"
                               :value="old('label', '')" />
            </div>

            <x-table :pin-rows="true" :zebra="true" table-sort="client">
                <x-slot:head>
                    <tr>
                        <th class="w-10"></th>
                        <x-table.th sort type="string">{{ __('sepa.column.creditor') }}</x-table.th>
                        <x-table.th sort type="string">{{ __('sepa.column.invoice_number') }}</x-table.th>
                        <x-table.th sort type="date">{{ __('sepa.column.due_date') }}</x-table.th>
                        <x-table.th sort type="date">{{ __('sepa.column.execute_on') }}</x-table.th>
                        <x-table.th sort type="number" align="right">{{ __('sepa.column.gross') }}</x-table.th>
                        <x-table.th sort type="number" align="right">{{ __('sepa.column.amount') }}</x-table.th>
                        <x-table.th sort type="string">{{ __('sepa.column.note') }}</x-table.th>
                    </tr>
                </x-slot:head>
                @forelse ($proposals as $proposal)
                    @php($invoice = $proposal['invoice'])
                    <tr class="hover">
                        <td>
                            <input type="checkbox" class="checkbox checkbox-sm" name="invoices[]"
                                   value="{{ $invoice->sqid }}"
                                   @checked($proposal['blocked'] === null)
                                   @disabled($proposal['blocked'] !== null)>
                        </td>
                        <td class="font-medium">{{ $invoice->seller_name ?? '—' }}</td>
                        <td>{{ $invoice->invoice_number ?? '—' }}</td>
                        <td class="whitespace-nowrap">{{ optional($invoice->due_date)->fdate() ?? '—' }}</td>
                        <td class="whitespace-nowrap">{{ $proposal['execute_on']->format('d.m.Y') }}</td>
                        <td class="text-right tabular-nums">{{ \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat($proposal['gross'], 2, withThousandsSeparator: true) }}{{ $proposal['blocked'] === 'foreign_currency' ? ' ' . $invoice->currency?->value : '' }}</td>
                        <td class="text-right tabular-nums font-medium">{{ \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat($proposal['amount'], 2, withThousandsSeparator: true) }}{{ $proposal['blocked'] === 'foreign_currency' ? ' ' . $invoice->currency?->value : '' }}</td>
                        <td class="text-xs">
                            @if ($proposal['blocked'] !== null)
                                <x-status-badge tone="error" outline>{{ __('sepa.blocked.' . $proposal['blocked']) }}</x-status-badge>
                                @if (in_array($proposal['blocked'], ['iban_differs', 'girocode_differs'], true) && \Illuminate\Support\Facades\Gate::allows(\App\Enums\User\Permission::FinancePaymentRelease->value))
                                    <x-button type="submit" tone="ghost" size="xs" form="confirm-iban-{{ $invoice->sqid }}">{{ __('sepa.action.confirm_iban') }}</x-button>
                                @endif
                                {{-- GiroCode (MVP-1663): vor dem Bestätigen die gelesenen Werte am Beleg ansehen. --}}
                                @if ($proposal['blocked'] === 'girocode_differs' && $invoice->document !== null)
                                    <a class="link text-xs" href="{{ route('finance.incoming-invoices.show', $invoice->document) }}">{{ __('incoming_pdf.girocode.title') }}</a>
                                @endif
                                {{-- Phase 206: Echtheit (Feature 214, MVP-2096) — freigegeben wird am Beleg, mit Grund. --}}
                                @if ($proposal['blocked'] === 'mail_trust_red' && $invoice->document !== null)
                                    <a class="link text-xs" href="{{ route('finance.incoming-invoices.show', $invoice->document) }}">{{ __('mail_trust.invoice.open') }}</a>
                                @endif
                            @elseif ($proposal['uses_discount'])
                                <x-status-badge tone="success" outline>{{ __('sepa.discount_used', ['percent' => \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat((float) $proposal['discount_percent'], 2)]) }}</x-status-badge>
                            @endif
                            @if ($proposal['blocked'] !== 'mail_trust_red')
                                @include('finance.incoming-invoices._mail_trust_badge', ['incoming' => $invoice])
                            @endif
                            @if ($proposal['paid'] > 0)
                                <x-status-badge tone="info" outline>{{ __('sepa.partial_payment.paid', ['amount' => \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat($proposal['paid'], 2, withThousandsSeparator: true)]) }}</x-status-badge>
                            @endif
                            @if ($proposal['retained'] > 0)
                                <x-status-badge tone="warning" outline>{{ __('sepa.retention.retained', ['amount' => \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat($proposal['retained'], 2, withThousandsSeparator: true)]) }}</x-status-badge>
                            @endif
                        </td>
                    </tr>
                @empty
                    <x-table.empty :colspan="8" icon="task_alt" :title="__('sepa.proposal.empty')" compact />
                @endforelse
            </x-table>

            {{-- Freigegebene Einbehalte (MVP-953) als eigene Posten. --}}
            @if ($retentions->isNotEmpty())
                <x-card :title="__('sepa.retention.payable_title')" padding="p-0">
                    <x-table bare>
                        <x-slot:head>
                            <tr>
                                <th class="w-10"></th>
                                <th>{{ __('sepa.column.creditor') }}</th>
                                <th>{{ __('sepa.column.invoice_number') }}</th>
                                <th>{{ __('sepa.retention.field.kind') }}</th>
                                <th>{{ __('sepa.retention.field.released_on') }}</th>
                                <th class="text-right">{{ __('sepa.column.amount') }}</th>
                            </tr>
                        </x-slot:head>
                        @foreach ($retentions as $retention)
                            <tr>
                                <td><input type="checkbox" class="checkbox checkbox-sm" name="retentions[]" value="{{ $retention->sqid }}" checked aria-label="{{ __('sepa.retention.select') }}"></td>
                                <td class="font-medium">{{ $retention->incomingEInvoice?->seller_name ?? '—' }}</td>
                                <td>{{ $retention->incomingEInvoice?->invoice_number ?? '—' }}</td>
                                <td>{{ $retention->kind->label() }}</td>
                                <td>{{ $retention->released_on?->fdate() ?? '—' }}</td>
                                <td class="text-right tabular-nums font-medium">{{ \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat((float) $retention->amount, 2, withThousandsSeparator: true) }}</td>
                            </tr>
                        @endforeach
                    </x-table>
                </x-card>
            @endif

            @if ($proposals->isNotEmpty() || $retentions->isNotEmpty())
                <div class="flex justify-end">
                    <x-button type="submit">{{ __('sepa.action.create_run') }}</x-button>
                </div>
            @endif
        </form>

        {{-- Bestätigungs-Formulare außerhalb des Hauptformulars (kein Nesting);
             die Buttons in der Tabelle verweisen per form="…"-Attribut hierher. --}}
        @foreach ($proposals as $proposal)
            @if (in_array($proposal['blocked'], ['iban_differs', 'girocode_differs'], true))
                <form id="confirm-iban-{{ $proposal['invoice']->sqid }}" method="POST"
                      action="{{ route('finance.payment-runs.proposals.confirm-iban', ['invoice' => $proposal['invoice']]) }}"
                      class="hidden">@csrf
                    {{-- Abdruck der gezeigten Lage (Feature 208): ändert sie sich bis zum Klick, gilt die Bestätigung nicht. --}}
                    <input type="hidden" name="token" value="{{ app(\App\Services\Billing\Sepa\PaymentProposalService::class)->confirmationToken($proposal['invoice']) }}">
                </form>
            @endif
        @endforeach
    </x-index-page>
@endsection
