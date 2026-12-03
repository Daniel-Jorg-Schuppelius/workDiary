{{--
  Created on   : Tue Jul 14 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : show.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
@extends('layouts.app')

@section('title', $contract->number)
@section('nav-title', __('Vertragsakte'))

@section('content')
<x-page-shell>
    <x-validation-errors />

    <x-slot:toolbar>
        <x-page-toolbar :title="$contract->number . ' — ' . $contract->title"
                        back-route="contracts.index" :back-label="__('Zur Liste')">
            <div class="flex flex-wrap items-center gap-2 text-sm">
                <x-status-badge size="md" outline>{{ $contract->status->label() }}</x-status-badge>
                <x-status-badge tone="plain" size="md" outline>{{ $contract->kind->label() }}</x-status-badge>
                <x-status-badge tone="plain" size="md" outline>{{ $contract->term_kind->label() }}</x-status-badge>
                <x-status-badge tone="plain" size="md" outline>{{ $contract->starts_on->fdate() }} – {{ optional($contract->ends_on)->fdate() ?? __('unbefristet') }}</x-status-badge>
            </div>
            @php
                // Kundenvereinbarungen (Feature 157): Aktivierung erst nach vollständiger Unterzeichnung — der Service blockt serverseitig.
                $activationBlocked = $contract->status === \App\Enums\Contract\ContractStatus::Draft
                    && $contract->kind->requiresSigning() && $contract->signedRevision() === null;
            @endphp
            @can('update', $contract)
                @if ($activationBlocked)
                    <x-slot:badges>
                        <x-status-badge tone="warning" size="sm" outline :title="__('contract-signing.error.activate_unsigned')">{{ __('contract-signing.panel.activation_blocked') }}</x-status-badge>
                    </x-slot:badges>
                @endif
            @endcan
            <x-slot:actions>
                @can('update', $contract)
                    @if ($contract->status->isOpen() && $contract->kind !== \App\Enums\Contract\ContractKind::Employment)
                        <x-icon-btn placement="bar" icon="edit" size="sm" data-entry-modal-trigger :href="route('contracts.edit', $contract)" show-label>{{ __('Bearbeiten') }}</x-icon-btn>
                    @endif
                    @if ($contract->status === \App\Enums\Contract\ContractStatus::Draft && ! $activationBlocked)
                        <x-action-form :action="route('contracts.activate', $contract)">
                            <x-button type="submit" placement="bar">{{ __('Aktivieren') }}</x-button>
                        </x-action-form>
                    @endif
                    @if ($contract->status->isOpen())
                        <x-action-form :action="route('contracts.end', $contract)">
                            <x-button type="submit" tone="ghost" placement="danger">{{ __('Beenden') }}</x-button>
                        </x-action-form>
                    @endif
                    @if (in_array($contract->status, [\App\Enums\Contract\ContractStatus::Draft, \App\Enums\Contract\ContractStatus::Active], true))
                        <details class="inline-block text-left" data-toolbar-placement="danger">
                            <summary class="btn btn-sm btn-ghost text-error">{{ __('Kündigen') }}</summary>
                            <form method="POST" action="{{ route('contracts.terminate', $contract) }}" class="mt-2 flex items-end gap-2 rounded-box border border-base-300 p-3">
                                @csrf
                                <x-input-field name="reason" :label="__('Begründung (Pflicht)')" required />
                                <x-button type="submit" tone="error">{{ __('Kündigen') }}</x-button>
                            </form>
                        </details>
                    @endif
                @endcan
                @can('create', \App\Models\Contract\Contract::class)
                    <x-icon-btn icon="library_add" size="sm" data-entry-modal-trigger :href="route('contracts.templates.from-contract.form', $contract)" show-label>{{ __('contract.template.save_title') }}</x-icon-btn>
                @endcan
            </x-slot:actions>
        </x-page-toolbar>
    </x-slot:toolbar>

    <div class="grid gap-4 lg:grid-cols-2">
        <x-card :title="__('Vertragsdaten')">
            <x-detail-grid class="grid-cols-2">
                <x-detail-grid.row :label="__('Vertragspartner')">{{ $contract->partnerLabel() ?: '—' }} <span class="text-muted">({{ $contract->partner_type->label() }})</span></x-detail-grid.row>
                <x-detail-grid.row :label="__('Kündigungsfrist')">{{ $contract->notice_period_days !== null ? $contract->notice_period_days . ' ' . __('Tage') : '—' }}</x-detail-grid.row>
                <x-detail-grid.row :label="__('Mindestlaufzeit')">{{ $contract->min_term_months !== null ? $contract->min_term_months . ' ' . __('Monate') : '—' }}</x-detail-grid.row>
                <x-detail-grid.row :label="__('Automatische Verlängerung')">{{ $contract->auto_renew ? __('ja, um :n Monate', ['n' => $contract->renew_period_months ?? '—']) : __('nein') }}</x-detail-grid.row>
                <x-detail-grid.row :label="__('Vertragswert')">{{ $contract->value_amount !== null ? \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat((float) $contract->value_amount, 2, withThousandsSeparator: true) . ' ' . $contract->currency->value : '—' }}</x-detail-grid.row>
                <x-detail-grid.row :label="__('contract.cost_center.field')">{{ $contract->costCenter ? $contract->costCenter->code . ' · ' . $contract->costCenter->label : '—' }}</x-detail-grid.row>
                <x-detail-grid.row :label="__('Verantwortlich')">{{ $contract->responsible->name ?? '—' }}</x-detail-grid.row>
                <x-detail-grid.row :label="__('Dokument')">{{ $contract->document->title ?? '—' }}</x-detail-grid.row>
            </x-detail-grid>
            <div class="mt-3 border-t border-base-300 pt-2 text-sm">
                <div class="font-medium">{{ __('Indexierung') }}: {{ $contract->indexation_method->label() }}</div>
                @if ($contract->indexation_method !== \App\Enums\Contract\IndexationMethod::None)
                    <div class="text-base-content/70">
                        {{ $contract->indexation_value !== null ? rtrim(rtrim(\CommonToolkit\Helper\Data\NumberHelper::toGermanFormat((float) $contract->indexation_value, 4, withThousandsSeparator: true), '0'), ',') : '' }}
                        @if ($contract->indexation_review_on) · {{ __('Stichtag') }} {{ $contract->indexation_review_on->fdate() }} @endif
                        @if ($contract->indexation_note) · {{ $contract->indexation_note }} @endif
                    </div>
                @endif
            </div>
            @if ($contract->notes !== null)
                <p class="mt-2 whitespace-pre-line text-sm">{{ $contract->notes }}</p>
            @endif
        </x-card>

        <x-card :title="__('Kündigung & Laufzeit')">
            @if ($nextTermination !== null)
                <div class="rounded-box bg-base-200 p-4">
                    <div class="text-xs uppercase text-muted">{{ __('Nächstmöglich kündbar zum') }}</div>
                    <div class="text-2xl font-semibold">{{ $nextTermination->fdate() }}</div>
                    @if ($noticeDeadline !== null)
                        <div class="mt-1 text-sm text-base-content/70">
                            {{ __('Kündigung muss bis :date eingehen.', ['date' => $noticeDeadline->fdate()]) }}
                            @if ($noticeDeadline->lte(\App\Support\Tz::today()))
                                <x-status-badge tone="error">{{ __('Frist erreicht') }}</x-status-badge>
                            @elseif ($noticeDeadline->lte(\App\Support\Tz::today()->addDays(30)))
                                <x-status-badge tone="warning">{{ __('Frist bald') }}</x-status-badge>
                            @endif
                        </div>
                    @endif
                </div>
                <p class="mt-3 text-xs text-muted">
                    {{ __('Berechnet aus Laufzeitmodell, Kündigungsfrist und automatischer Verlängerung. Kein Rechtsrat — maßgeblich bleibt der Vertragstext.') }}
                </p>
            @else
                <x-empty-state icon="event_busy" :title="__('Kein Kündigungstermin — Vertrag beendet/storniert.')" compact />
            @endif
        </x-card>
    </div>

    @if ($contract->indexation_method === \App\Enums\Contract\IndexationMethod::ConsumerPriceIndex)
        @include('contracts._indexation_card', ['contract' => $contract, 'indexationPreview' => $indexationPreview])
    @endif

    <x-card :title="__('Vertragskalender & Obligationen')">
        <x-table bare>
            <x-slot:head>
                <tr>
                    <th>{{ __('Art') }}</th>
                    <th>{{ __('Titel') }}</th>
                    <th>{{ __('Fällig am') }}</th>
                    <th>{{ __('Vorwarnung') }}</th>
                    <th>{{ __('Status') }}</th>
                    <th></th>
                </tr>
            </x-slot:head>
            @forelse ($contract->obligations as $obligation)
                <tr @class(['opacity-60' => $obligation->status->isSettled()])>
                    <td>{{ $obligation->kind->label() }}</td>
                    <td>{{ $obligation->title }} @if ($obligation->recurring) <x-status-badge>{{ __('wiederkehrend') }}</x-status-badge> @endif
                        @if ($obligation->note)<div class="text-xs text-muted">{{ $obligation->note }}</div>@endif
                    </td>
                    <td>
                        @if (! $obligation->status->isSettled() && \App\Support\Tz::isDayOver($obligation->due_on))
                            <span class="text-error">{{ $obligation->due_on->fdate() }}</span>
                            @if ($obligation->status === \App\Enums\Contract\ContractObligationStatus::Open)
                                <x-status-badge tone="error">{{ __('Überfällig') }}</x-status-badge>
                            @endif
                        @else
                            {{ $obligation->due_on->fdate() }}
                        @endif
                    </td>
                    <td>{{ $obligation->warn_days_before }} {{ __('Tage') }}</td>
                    <td>
                        <x-status-badge :tone="$obligation->status->tone()" :outline="$obligation->status === \App\Enums\Contract\ContractObligationStatus::Open">{{ $obligation->status->label() }}</x-status-badge>
                    </td>
                    <td class="text-right">
                        @if (! $obligation->status->isSettled())
                            @can('update', $contract)
                                <div class="flex items-center justify-end gap-1">
                                    <form method="POST" action="{{ route('contracts.obligations.complete', $obligation) }}">@csrf
                                        <x-button type="submit" tone="plain" size="xs">{{ __('Erledigt') }}</x-button>
                                    </form>
                                    {{-- Erledigen legt bei wiederkehrenden Pflichten die Folgepflicht an; „Serie beenden“ schließt ohne sie. --}}
                                    @if ($obligation->recurring)
                                        <x-action-form :action="route('contracts.obligations.close', $obligation)"
                                                       :confirm="__('contract.obligation.end_series_confirm')"
                                                       :confirm-label="__('contract.obligation.end_series')" confirm-tone="warning">
                                            <x-button type="submit" tone="plain" size="xs">{{ __('contract.obligation.end_series') }}</x-button>
                                        </x-action-form>
                                    @endif
                                    @unless ($obligation->isSourceManaged())
                                        <x-icon-btn icon="edit" tone="outline" size="xs" data-entry-modal-trigger
                                                    :href="route('contracts.obligations.edit', $obligation)" :label="__('contract.obligation.edit')" />
                                    @endunless
                                </div>
                            @endcan
                        @endif
                    </td>
                </tr>
            @empty
                <x-table.empty icon="event_upcoming" :colspan="6" :title="__('Keine Obligationen — Termine über das Formular ergänzen.')" compact />
            @endforelse
        </x-table>

        @can('update', $contract)
            <form method="POST" action="{{ route('contracts.obligations.store', $contract) }}" class="mt-4 grid gap-2 rounded-box border border-base-300 p-3 sm:grid-cols-2 lg:grid-cols-4">
                @csrf
                <x-select-field name="kind" :label="__('Art')" required>
                    @foreach ($obligationKinds as $ok)
                        <option value="{{ $ok->value }}">{{ $ok->label() }}</option>
                    @endforeach
                </x-select-field>
                <x-input-field name="title" :label="__('Titel')" required />
                <x-input-field name="due_on" type="date" :label="__('Fällig am')" required />
                <x-input-field name="warn_days_before" type="number" min="0" :label="__('Vorwarnung (Tage)')" value="30" />
                <x-select-field name="responsible_user_id" :label="__('Verantwortlich')">
                    <option value="">{{ __('-- optional --') }}</option>
                    @foreach ($users as $u)
                        <option value="{{ $u->sqid }}">{{ $u->name }}</option>
                    @endforeach
                </x-select-field>
                <x-input-field name="recurrence_months" type="number" min="1" :label="__('Wiederholung (Monate)')" />
                <x-checkbox-field name="recurring" :label="__('Wiederkehrend')" :toggle="false" />
                <x-input-field name="note" :label="__('Notiz')" maxlength="2000" span="2" />
                <div class="flex items-end"><x-button type="submit">{{ __('Obligation ergänzen') }}</x-button></div>
            </form>
        @endcan
    </x-card>

    {{-- Merker für die nächste Periode (Feature 201, MVP-1646): je offener wiederkehrender Pflicht; Reihe = Vertrag × Pflichtart. --}}
    @foreach ($contract->obligations as $obligation)
        @if ($obligation->status === \App\Enums\Contract\ContractObligationStatus::Open && $obligation->carryForwardSeries() !== null)
            <x-carry-forward-notes :subject="$obligation" :anchor="'carry-forward-' . $obligation->sqid"
                                   :subtitle="$obligation->kind->label() . ' · ' . $obligation->title . ' · ' . $obligation->due_on->fdate()" />
        @endif
    @endforeach

    {{-- Unterzeichnung (Feature 157, MVP-822): nur bei AVV/NDA ($signingRevisions sonst null). --}}
    @if ($signingRevisions !== null)
        @include('contracts.signing._panel', ['contract' => $contract, 'signingRevisions' => $signingRevisions])
    @endif

    {{-- Vertrags-PDF und Anlagen liegen als Dokumente an der Akte (Feature 031) — Grundlage der Fassungen. --}}
    @include('documents._panel', ['documentable' => $contract, 'documentableKind' => 'contract'])

    {{-- Abos des Reselling-Registers (Feature 152) mit diesem Vertrag als Fristenrahmen — nur mit Modul und Recht ($resaleSubscriptions sonst null). --}}
    @if ($resaleSubscriptions !== null)
        <x-card :title="__('resale.contract.panel.title')" padding="p-0">
            <x-table bare>
                <x-slot:head>
                    <tr>
                        <th>{{ __('resale.field.label') }}</th>
                        <th>{{ __('resale.field.holder') }}</th>
                        <th class="text-right">{{ __('resale.field.quantity') }}</th>
                        <th>{{ __('resale.section.terms') }}</th>
                        <th>{{ __('resale.field.status') }}</th>
                        <th></th>
                    </tr>
                </x-slot:head>
                @forelse ($resaleSubscriptions as $subscription)
                    <tr>
                        <td>
                            {{ $subscription->label }}
                            <span class="block text-xs text-muted">{{ $subscription->kind->label() }} · {{ $subscription->provider->label() }}</span>
                        </td>
                        <td>{{ $subscription->holderLabel() }}</td>
                        <td class="text-right tabular-nums">{{ $subscription->quantity }}</td>
                        <td class="tabular-nums whitespace-nowrap">{{ $subscription->starts_on->fdate() }} – {{ $subscription->ends_on?->fdate() ?? __('resale.value.open_end') }}</td>
                        <td><x-status-badge size="xs" :tone="$subscription->status->tone()" :label="$subscription->status->label()" /></td>
                        <td class="text-right">
                            <x-icon-btn icon="open_in_new" size="xs" tone="ghost" :href="route('finance.resale.show', $subscription->sqid)" show-label>{{ __('resale.contract.panel.open') }}</x-icon-btn>
                        </td>
                    </tr>
                @empty
                    <x-table.empty icon="subscriptions" :colspan="6" :title="__('resale.contract.panel.empty')" compact />
                @endforelse
            </x-table>
        </x-card>
    @endif

    <x-card :title="__('Verknüpfte Leasing-/Finanzierungsverträge')">
        <p class="text-sm text-muted">{{ __('Ein Leasing-/Finanzierungsvertrag (Feature 074) kann optional auf diesen allgemeinen Vertrag verweisen. Der Spezialfall bleibt eigenständig.') }}</p>
        @if ($linkedAssetFinance->isNotEmpty())
            <ul class="mt-2 list-disc pl-5 text-sm">
                @foreach ($linkedAssetFinance as $af)
                    <li><span class="font-mono">{{ $af->number }}</span> — {{ $af->partner_name }}</li>
                @endforeach
            </ul>
        @endif
        @can('update', $contract)
            <form method="POST" action="{{ route('contracts.asset-finance.link', $contract) }}" class="mt-3 flex flex-wrap items-end gap-2">
                @csrf
                <x-select-field name="asset_finance_id" :label="__('Leasingvertrag')">
                    <option value="">{{ __('— auswählen —') }}</option>
                    @foreach ($assetFinanceOptions as $af)
                        <option value="{{ $af->sqid }}">{{ $af->number }} — {{ $af->partner_name }}</option>
                    @endforeach
                </x-select-field>
                <x-button type="submit" tone="plain">{{ __('Verknüpfen') }}</x-button>
            </form>
        @endcan
    </x-card>
</x-page-shell>
@endsection
