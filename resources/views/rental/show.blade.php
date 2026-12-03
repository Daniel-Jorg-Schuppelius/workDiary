{{--
  Created on   : Sat Jul 11 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : show.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
@extends('layouts.app')

@section('title', $case->number)
@section('nav-title', __('Verleihakte'))

@section('content')
<x-page-shell>
    <x-validation-errors />

    <x-slot:toolbar>
        <x-page-toolbar :title="$case->number . ' — ' . ($case->customer->name ?? '')"
                        back-route="rental.index" :back-label="__('Zur Liste')">
            <div class="flex flex-wrap items-center gap-2 text-sm">
                <x-status-badge size="md" outline>{{ $case->status->label() }}</x-status-badge>
                <x-status-badge tone="plain" size="md" outline>{{ $case->starts_at->fdatetime() }} – {{ $case->ends_at->fdatetime() }}</x-status-badge>
                @if ($case->isOverdue())
                    <x-status-badge tone="error" size="md">{{ __('Rückgabe überfällig') }}</x-status-badge>
                @endif
                @if ($case->rateCard !== null)
                    <x-status-badge tone="plain" size="md" outline>{{ __('Preisliste :name (v:version)', ['name' => $case->rateCard->name, 'version' => $case->rateCard->version]) }}</x-status-badge>
                @endif
            </div>
            <x-slot:actions>
                @can('update', $case)
                    @if ($case->status->isOpen())
                        <x-icon-btn placement="bar" icon="edit" size="sm" data-entry-modal-trigger :href="route('rental.edit', $case)" show-label>{{ __('Bearbeiten') }}</x-icon-btn>
                    @endif
                    @if ($case->status === \App\Enums\Rental\RentalCaseStatus::Draft)
                        <form method="POST" action="{{ route('rental.reserve', $case) }}">@csrf
                            <x-button type="submit" tone="primary">{{ __('Reservieren') }}</x-button>
                        </form>
                    @endif
                    @if ($case->status === \App\Enums\Rental\RentalCaseStatus::Returned)
                        <form method="POST" action="{{ route('rental.close', $case) }}">@csrf
                            <x-button type="submit" tone="ghost">{{ __('Abschließen') }}</x-button>
                        </form>
                    @endif
                    @if ($case->status->isOpen())
                        <form method="POST" action="{{ route('rental.cancel', $case) }}" data-confirm-dialog data-confirm-message="{{ __('Verleihakte wirklich stornieren?') }}" data-confirm-tone="error">@csrf
                            <x-button type="submit" tone="ghost" class="text-error">{{ __('Stornieren') }}</x-button>
                        </form>
                    @endif
                @endcan
            </x-slot:actions>
        </x-page-toolbar>
    </x-slot:toolbar>

    {{-- Weiche Vormerkungen anderer Vorgänge im Zeitraum (MVP-1604): Hinweis, keine Sperre. --}}
    @if ($softConflicts->isNotEmpty())
        <div role="status" class="alert alert-warning alert-soft items-start">
            <x-icon name="event_busy" />
            <div class="text-sm">
                <p class="font-medium">{{ __('rental.soft.title') }}</p>
                <ul class="mt-1 list-disc pl-5">
                    @foreach ($softConflicts as $soft)
                        <li>
                            {{ $soft->asset->name ?? '—' }}: {{ $soft->starts_at->fdatetime() }} – {{ $soft->ends_at->fdatetime() }}
                            @if ($soft->rentalCase !== null)
                                · <a class="link" href="{{ route('rental.show', $soft->rentalCase) }}">{{ $soft->rentalCase->number }}</a>
                                @if ($soft->rentalCase->customer !== null) ({{ $soft->rentalCase->customer->name }}) @endif
                            @elseif (filled($soft->note))
                                · {{ $soft->note }}
                            @endif
                        </li>
                    @endforeach
                </ul>
                <p class="mt-1 text-xs">{{ __('rental.soft.hint') }}</p>
            </div>
        </div>
    @endif

    <div class="grid gap-4 lg:grid-cols-2">
        <x-card :title="__('Akte')">
            <x-detail-grid class="grid-cols-2">
                <x-detail-grid.row :label="__('Kunde')">{{ $case->customer->name ?? '—' }} {{ $case->contact_name !== null ? '(' . $case->contact_name . ')' : '' }}</x-detail-grid.row>
                <x-detail-grid.row :label="__('Projekt')">{{ $case->project->name ?? '—' }}</x-detail-grid.row>
                <x-detail-grid.row :label="__('Übergabeort')">{{ $case->handover_location ?? '—' }}</x-detail-grid.row>
                <x-detail-grid.row :label="__('Rückgabeort')">{{ $case->return_location ?? '—' }}</x-detail-grid.row>
                <x-detail-grid.row :label="__('Verantwortlich')">{{ $case->responsible->name ?? '—' }}</x-detail-grid.row>
                <x-detail-grid.row :label="__('Kaution (vereinbart)')">{{ $case->deposit_amount !== null ? \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat((float) $case->deposit_amount, 2, withThousandsSeparator: true) . ' €' : '—' }}</x-detail-grid.row>
                <x-detail-grid.row :label="__('Versicherung')">{{ $case->insurance_note ?? '—' }}</x-detail-grid.row>
                <x-detail-grid.row :label="__('Tatsächliche Rückgabe')">{{ optional($case->actual_return_at)->fdatetime() ?? '—' }}</x-detail-grid.row>
            </x-detail-grid>
            @if ($case->notes !== null)
                <p class="mt-2 whitespace-pre-line text-sm">{{ $case->notes }}</p>
            @endif

            @can('update', $case)
                @if ($case->status->isOpen() && $case->status !== \App\Enums\Rental\RentalCaseStatus::Draft)
                    <details class="mt-3">
                        <summary class="cursor-pointer text-sm font-medium">{{ __('Laufzeit verlängern') }}</summary>
                        <form method="POST" action="{{ route('rental.extend', $case) }}" class="mt-2 flex flex-wrap items-end gap-2">
                            @csrf
                            <x-input-field name="ends_at" type="datetime-local" :label="__('Neues Ende')" required
                                           :value="old('ends_at', $case->ends_at?->orgTz()->format('Y-m-d\TH:i'))" />
                            <x-input-field name="reason" :label="__('Grund')" />
                            <x-button type="submit" tone="plain">{{ __('Verlängern') }}</x-button>
                        </form>
                    </details>
                @endif
            @endcan
        </x-card>

        <x-card :title="__('Konditionen (Snapshot, D10)')">
            @if ($case->terms_snapshot !== null)
                <x-table bare>
                    <x-slot:head>
                        <tr><th>{{ __('Kondition') }}</th><th>{{ __('Art') }}</th><th class="text-right">{{ __('Betrag') }}</th></tr>
                    </x-slot:head>
                    @foreach ((array) data_get($case->terms_snapshot, 'items', []) as $item)
                        <tr>
                            <td>{{ $item['label'] ?? '—' }}</td>
                            <td>{{ \App\Enums\Rental\RentalChargeKind::tryFrom($item['kind'] ?? '')?->label() ?? ($item['kind'] ?? '—') }}</td>
                            <td class="text-right font-mono">{{ \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat((float) ($item['amount'] ?? 0), 2, withThousandsSeparator: true) }} € / {{ $item['unit'] ?? '—' }}</td>
                        </tr>
                    @endforeach
                </x-table>
                <p class="mt-2 text-xs text-muted">
                    {{ __('Eingefroren aus :name (Version :version) — spätere Preisänderungen bewerten diese Akte nicht um.', ['name' => data_get($case->terms_snapshot, 'name'), 'version' => data_get($case->terms_snapshot, 'version')]) }}
                </p>
            @else
                {{-- raw-markup-ok: Hinweis mit Folge für die Erfassung, kein Leerzustand einer Liste --}}
                <p class="text-sm text-muted">{{ __('Keine Preisliste hinterlegt — Positionen werden manuell erfasst.') }}</p>
            @endif
            {{-- Mietbedingungen (MVP-895): unterschriebene Fassung des Kunden. --}}
            <div class="mt-3 border-t border-base-300 pt-2 text-sm">
                <p class="text-xs font-semibold uppercase tracking-wider text-muted">{{ __('rental.terms.title') }}</p>
                @if ($terms = data_get($case->terms_snapshot, 'rental_terms'))
                    <p>{{ __('rental.terms.signed', ['contract' => $terms['contract_number'] ?? '—', 'revision' => $terms['revision_no'] ?? '—', 'date' => isset($terms['signed_at']) ? \Carbon\CarbonImmutable::parse($terms['signed_at'])->orgTz()->fdate() : '—']) }}</p>
                    <p class="font-mono text-xs text-muted" title="{{ $terms['manifest_hash'] ?? '' }}">{{ \Illuminate\Support\Str::limit((string) ($terms['manifest_hash'] ?? ''), 16, '…') }}</p>
                @else
                    <p class="text-warning">{{ (bool) \App\Support\Setting::get('rental.require_signed_terms', false) ? __('rental.terms.missing_required') : __('rental.terms.missing') }}</p>
                    @if ($case->customer && \Illuminate\Support\Facades\Route::has('contracts.create'))
                        @can('create', \App\Models\Contract\Contract::class)
                            <x-button size="xs" tone="ghost" data-entry-modal-trigger :href="route('contracts.create', ['agreement' => 1, 'customer' => $case->customer->sqid])">{{ __('rental.terms.create_agreement') }}</x-button>
                        @endcan
                    @endif
                @endif
            </div>
        </x-card>
    </div>

    {{-- Schadensfälle (MVP-920) --}}
    <x-damage-cases-card :subject="$case" />

    <x-card :title="__('Leihobjekte')" padding="p-0">
        <x-table bare>
            <x-slot:head>
                <tr>
                    <th>{{ __('Asset') }}</th>
                    <th>{{ __('Status') }}</th>
                    <th>{{ __('Zubehör') }}</th>
                    <th class="text-right">{{ __('Aktionen') }}</th>
                </tr>
            </x-slot:head>
            @forelse ($case->caseAssets as $caseAsset)
                <tr>
                    <td>{{ $caseAsset->asset->name ?? '—' }}</td>
                    <td>
                        <x-status-badge size="md" outline>{{ $caseAsset->status->label() }}</x-status-badge>
                        @if ($caseAsset->status->isOpen() && $caseAsset->asset?->rentalProfile?->isBelowMinCondition())
                            <x-status-badge tone="error" size="md" outline>{{ __('rental.condition.below_badge') }}</x-status-badge>
                        @endif
                        @if ($caseAsset->replacedBy !== null)
                            <span class="text-xs text-muted">{{ __('ersetzt durch :name', ['name' => $caseAsset->replacedBy->asset->name ?? '—']) }}</span>
                        @endif
                    </td>
                    <td class="text-sm">{{ collect($caseAsset->accessories ?: $caseAsset->asset?->rentalProfile?->accessories)->implode(', ') ?: '—' }}</td>
                    <td class="text-right">
                        @can('handover', $case)
                            @if ($caseAsset->status === \App\Enums\Rental\RentalCaseAssetStatus::Planned && in_array($case->status, [\App\Enums\Rental\RentalCaseStatus::Reserved, \App\Enums\Rental\RentalCaseStatus::HandedOver], true))
                                <details class="inline-block text-left">
                                    <summary class="btn btn-xs btn-primary">{{ __('Übergabe') }}</summary>
                                    @include('rental._report_form', ['case' => $case, 'caseAsset' => $caseAsset, 'mode' => 'handover'])
                                </details>
                            @endif
                            @if ($caseAsset->status === \App\Enums\Rental\RentalCaseAssetStatus::HandedOver && in_array($case->status, [\App\Enums\Rental\RentalCaseStatus::HandedOver, \App\Enums\Rental\RentalCaseStatus::Overdue], true))
                                <details class="inline-block text-left">
                                    <summary class="btn btn-xs">{{ __('Rücknahme') }}</summary>
                                    @include('rental._report_form', ['case' => $case, 'caseAsset' => $caseAsset, 'mode' => 'return'])
                                </details>
                            @endif
                        @endcan
                        @can('update', $case)
                            @if ($caseAsset->status->isOpen() && $case->status->isOpen() && $case->status !== \App\Enums\Rental\RentalCaseStatus::Draft)
                                <details class="inline-block text-left">
                                    <summary class="btn btn-xs btn-ghost">{{ __('Tausch') }}</summary>
                                    <form method="POST" action="{{ route('rental.swap', $case) }}" class="mt-2 flex flex-wrap items-end gap-2 rounded-box border border-base-300 p-3">
                                        @csrf
                                        <input type="hidden" name="case_asset_id" value="{{ $caseAsset->sqid }}">
                                        <x-select-field name="asset_id" :label="__('Ersatzgerät')" required>
                                            @foreach ($rentableAssets as $a)
                                                @if ($a->id !== $caseAsset->asset_id)
                                                    <option value="{{ $a->sqid }}">{{ $a->name }}</option>
                                                @endif
                                            @endforeach
                                        </x-select-field>
                                        {{-- :id — Tausch-Formular wiederholt sich pro Leihobjekt (doppelte ids, I13) --}}
                                        <x-input-field name="note" :id="'swap-note-' . $caseAsset->sqid" :label="__('Grund')" />
                                        <x-button type="submit" tone="plain">{{ __('Tauschen') }}</x-button>
                                    </form>
                                </details>
                            @endif
                        @endcan
                    </td>
                </tr>
            @empty
                <x-table.empty :colspan="4" :title="__('Keine Leihobjekte zugeordnet.')" compact />
            @endforelse
        </x-table>
    </x-card>

    <div class="grid gap-4 lg:grid-cols-2">
        <x-card :title="__('Übergabeprotokolle')" padding="p-0">
            <x-table bare>
                <x-slot:head>
                    <tr><th>{{ __('Asset') }}</th><th>{{ __('Zeitpunkt') }}</th><th>{{ __('Zustand') }}</th><th>{{ __('Unterschrift') }}</th><th>{{ __('Portal') }}</th></tr>
                </x-slot:head>
                @forelse ($case->handoverReports as $report)
                    <tr>
                        <td>{{ $report->asset->name ?? '—' }}</td>
                        <td>{{ $report->reported_at->fdatetime() }}</td>
                        <td>{{ $report->condition->label() }}
                            @if ($report->meter_value !== null)<span class="text-xs text-muted"> · {{ __('Zähler') }} {{ $report->meter_value }}</span>@endif
                            @if ($report->operating_hours !== null)<span class="text-xs text-muted"> · {{ $report->operating_hours }} h</span>@endif
                            @include('rental.partials._report_details', ['report' => $report])
                        </td>
                        <td>{{ $report->signature_name ?? '—' }}</td>
                        <td>{{ $report->portal_confirmed_at !== null ? $report->portal_confirmed_at->fdatetime() : '—' }}</td>
                    </tr>
                @empty
                    <x-table.empty :colspan="5" :title="__('Noch keine Übergabe protokolliert.')" compact />
                @endforelse
            </x-table>
        </x-card>

        <x-card :title="__('Rücknahmeprotokolle')" padding="p-0">
            <x-table bare>
                <x-slot:head>
                    <tr><th>{{ __('Asset') }}</th><th>{{ __('Zeitpunkt') }}</th><th>{{ __('Zustand') }}</th><th>{{ __('Folge') }}</th></tr>
                </x-slot:head>
                @forelse ($case->returnReports as $report)
                    <tr>
                        <td>{{ $report->asset->name ?? '—' }}</td>
                        <td>{{ $report->reported_at->fdatetime() }}</td>
                        <td>{{ $report->condition->label() }}
                            @if (filled($report->damages))<span class="text-error text-xs"> · {{ __('Schaden') }}</span>@endif
                            @if (filled($report->missing_parts))<span class="text-warning text-xs"> · {{ __('Fehlteile') }}</span>@endif
                            @include('rental.partials._report_details', ['report' => $report])
                        </td>
                        <td>
                            <x-status-badge size="md" outline>{{ $report->follow_up->label() }}</x-status-badge>
                            @if ($report->cleaning_required && $report->follow_up !== \App\Enums\Rental\RentalReturnFollowUp::Cleaning)
                                <x-status-badge tone="warning" size="md" outline>{{ __('Reinigung erforderlich') }}</x-status-badge>
                            @endif
                        </td>
                    </tr>
                @empty
                    <x-table.empty :colspan="4" :title="__('Noch keine Rücknahme protokolliert.')" compact />
                @endforelse
            </x-table>
        </x-card>
    </div>

    @can('finance', $case)
        @if (($prepaid ?? null) !== null)
            <div role="status" class="alert alert-info alert-soft">
                <x-icon name="credit_card" />
                <span>{{ __('rental.prepayment.on_case', ['amount' => $prepaid->format()]) }}</span>
            </div>
        @endif
        @if (($prepaidCredited ?? null) !== null)
            <div role="status" class="alert alert-soft">
                <x-icon name="credit_card" />
                <span>{{ __('rental.prepayment.credited_on_case', ['amount' => $prepaidCredited->format()]) }}</span>
            </div>
        @endif
        <x-card :title="__('Mietpositionen & Abrechnung')" padding="p-0">
            <x-table bare>
                <x-slot:head>
                    <tr>
                        <th>{{ __('Position') }}</th>
                        <th>{{ __('Art') }}</th>
                        <th class="text-right">{{ __('Menge × Preis') }}</th>
                        <th class="text-right">{{ __('Betrag') }}</th>
                        <th>{{ __('Status') }}</th>
                        <th>{{ __('Beleg') }}</th>
                        <th class="text-right">{{ __('Aktionen') }}</th>
                    </tr>
                </x-slot:head>
                @forelse ($case->charges as $charge)
                    <tr>
                        <td>{{ $charge->label }}</td>
                        <td>{{ $charge->kind->label() }}</td>
                        <td class="text-right font-mono">{{ $charge->quantity }} × {{ \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat((float) $charge->unit_price, 2, withThousandsSeparator: true) }} €</td>
                        <td class="text-right font-mono">{{ \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat((float) $charge->amount, 2, withThousandsSeparator: true) }} €</td>
                        <td><x-status-badge size="md" outline>{{ $charge->status->label() }}</x-status-badge></td>
                        <td>
                            @if ($charge->invoice !== null)
                                <span class="font-mono text-sm">{{ $charge->invoice->number }}</span>
                            @elseif ($charge->external_reference !== null)
                                <span class="font-mono text-sm">{{ $charge->external_reference }}</span>
                            @elseif ($charge->status === \App\Enums\Rental\RentalChargeStatus::Transferred)
                                <form method="POST" action="{{ route('rental.charges.reference', $charge) }}" class="flex items-center gap-1">
                                    @csrf
                                    <input aria-label="{{ __('Belegnr.') }}" type="text" name="external_reference" class="input input-xs input-bordered w-32" placeholder="{{ __('Belegnr.') }}" required>
                                    <x-button type="submit" tone="plain" size="xs">{{ __('OK') }}</x-button>
                                </form>
                            @else
                                —
                            @endif
                        </td>
                        <td class="text-right">
                            @if ($charge->status === \App\Enums\Rental\RentalChargeStatus::Draft)
                                <form method="POST" action="{{ route('rental.charges.release', $charge) }}" class="inline">@csrf
                                    <x-button type="submit" size="xs">{{ __('Freigeben') }}</x-button>
                                </form>
                            @endif
                            @if (! $charge->status->isSettled() && $charge->status !== \App\Enums\Rental\RentalChargeStatus::Cancelled)
                                <form method="POST" action="{{ route('rental.charges.cancel', $charge) }}" class="inline">@csrf
                                    <x-button type="submit" tone="ghost" size="xs" class="text-error">{{ __('Stornieren') }}</x-button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <x-table.empty :colspan="7" :title="__('Noch keine Positionen — aus den Konditionen übernehmen oder manuell erfassen.')" compact />
                @endforelse
            </x-table>
            <div class="flex flex-wrap items-center gap-2 border-t border-base-300 p-3">
                @if ($chargeSuggestions !== [])
                    <form method="POST" action="{{ route('rental.charges.suggest', $case) }}">@csrf
                        <x-button type="submit" tone="plain">{{ __(':count Positionen aus Konditionen übernehmen', ['count' => count($chargeSuggestions)]) }}</x-button>
                    </form>
                @endif
                <form method="POST" action="{{ route('rental.invoice', $case) }}">@csrf
                    <x-button type="submit">{{ __('Freigegebene Positionen abrechnen') }}</x-button>
                </form>
                <details class="inline-block">
                    <summary class="btn btn-sm btn-ghost">{{ __('Position erfassen') }}</summary>
                    <form method="POST" action="{{ route('rental.charges.store', $case) }}" class="mt-2 flex flex-wrap items-end gap-2 rounded-box border border-base-300 p-3">
                        @csrf
                        <x-select-field name="kind" :label="__('Art')" required>
                            @foreach (\App\Enums\Rental\RentalChargeKind::cases() as $kind)
                                <option value="{{ $kind->value }}">{{ $kind->label() }}</option>
                            @endforeach
                        </x-select-field>
                        <x-input-field name="label" :label="__('Bezeichnung')" required />
                        <x-input-field name="quantity" type="number" step="0.01" min="0.01" :label="__('Menge')" value="1" required />
                        <x-input-field name="unit" :label="__('Einheit')" value="Tag" required />
                        <x-input-field name="unit_price" type="number" step="0.01" :label="__('Einzelpreis')" required />
                        <x-input-field name="reason_text" :label="__('Begründung (Pflicht bei Schaden/Verlust/Minderung)')" />
                        <x-button type="submit" tone="plain">{{ __('Erfassen') }}</x-button>
                    </form>
                </details>
            </div>
        </x-card>

        <x-card :title="__('Kaution (eigener Finanzvorgang)')" padding="p-0">
            <x-table bare>
                <x-slot:head>
                    <tr>
                        <th class="text-right">{{ __('Betrag') }}</th>
                        <th>{{ __('Status') }}</th>
                        <th>{{ __('Erhalten') }}</th>
                        <th>{{ __('Abgerechnet') }}</th>
                        <th class="text-right">{{ __('Aktionen') }}</th>
                    </tr>
                </x-slot:head>
                @forelse ($case->deposits as $deposit)
                    <tr>
                        <td class="text-right font-mono">{{ \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat((float) $deposit->amount, 2, withThousandsSeparator: true) }} €
                            @if ($deposit->retained_amount !== null)
                                <span class="text-xs text-error">({{ __('einbehalten') }}: {{ \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat((float) $deposit->retained_amount, 2, withThousandsSeparator: true) }} €)</span>
                            @endif
                        </td>
                        <td><x-status-badge size="md" outline>{{ $deposit->status->label() }}</x-status-badge></td>
                        <td>{{ optional($deposit->received_at)->fdatetime() ?? '—' }}</td>
                        <td>{{ optional($deposit->refunded_at)->fdatetime() ?? '—' }}</td>
                        <td class="text-right">
                            @if ($deposit->status === \App\Enums\Rental\RentalDepositStatus::Requested)
                                <form method="POST" action="{{ route('rental.deposits.receive', $deposit) }}" class="inline">@csrf
                                    <x-button type="submit" size="xs">{{ __('Erhalten') }}</x-button>
                                </form>
                                {{-- Erlass einer nicht gezahlten Kaution, nur mit Begründung (MVP-1620) --}}
                                <details class="inline-block text-left">
                                    <summary class="btn btn-xs btn-ghost">{{ __('rental.deposit.waive') }}</summary>
                                    <form method="POST" action="{{ route('rental.deposits.waive', $deposit) }}" class="mt-2 flex flex-wrap items-end gap-2 rounded-box border border-base-300 p-3">
                                        @csrf
                                        <x-input-field name="reason" :id="'deposit-waive-reason-' . $deposit->sqid" :label="__('rental.deposit.waive_reason')" required maxlength="2000" />
                                        <x-button type="submit" tone="plain">{{ __('rental.deposit.waive') }}</x-button>
                                    </form>
                                </details>
                            @endif
                            @if ($deposit->status === \App\Enums\Rental\RentalDepositStatus::Received)
                                <details class="inline-block text-left">
                                    <summary class="btn btn-xs">{{ __('Abrechnen') }}</summary>
                                    <form method="POST" action="{{ route('rental.deposits.settle', $deposit) }}" class="mt-2 flex flex-wrap items-end gap-2 rounded-box border border-base-300 p-3">
                                        @csrf
                                        {{-- :id — Abrechnungs-Formular wiederholt sich pro Kaution (doppelte ids, I13) --}}
                                        <x-input-field name="retained_amount" type="number" step="0.01" min="0" :id="'deposit-retained-' . $deposit->sqid" :label="__('Einbehalt (0 = volle Erstattung)')" value="0" />
                                        <x-input-field name="reason" :id="'deposit-reason-' . $deposit->sqid" :label="__('Begründung (Pflicht bei Einbehalt)')" />
                                        <x-button type="submit" tone="plain">{{ __('Abrechnen') }}</x-button>
                                    </form>
                                </details>
                            @endif
                        </td>
                    </tr>
                @empty
                    <x-table.empty :colspan="5" :title="__('Keine Kaution erfasst.')" compact />
                @endforelse
            </x-table>
            <div class="border-t border-base-300 p-3">
                <details class="inline-block">
                    <summary class="btn btn-sm btn-ghost">{{ __('Kaution anfordern') }}</summary>
                    <form method="POST" action="{{ route('rental.deposits.store', $case) }}" class="mt-2 flex flex-wrap items-end gap-2 rounded-box border border-base-300 p-3">
                        @csrf
                        <x-input-field name="amount" type="number" step="0.01" min="0.01" :label="__('Betrag')" :value="$case->deposit_amount" required />
                        <x-input-field name="note" id="deposit-note" :label="__('Notiz')" />
                        <x-button type="submit" tone="plain">{{ __('Anfordern') }}</x-button>
                    </form>
                </details>
            </div>
        </x-card>
    @endcan

    <x-card :title="__('Belegungsfenster')" padding="p-0">
        <x-table bare>
            <x-slot:head>
                <tr><th>{{ __('Asset') }}</th><th>{{ __('Art') }}</th><th>{{ __('Zeitraum (inkl. Puffer)') }}</th><th>{{ __('Status') }}</th><th class="text-right">{{ __('Aktionen') }}</th></tr>
            </x-slot:head>
            {{-- Ohne Storno: Fenster einer Akte enden über Rücknahme, Tausch oder Storno der Akte. --}}
            @forelse ($case->reservations as $reservation)
                <tr>
                    <td>{{ $reservation->asset->name ?? '—' }}</td>
                    <td>{{ $reservation->kind->label() }}</td>
                    <td>{{ $reservation->blockedFrom()->fdatetime() }} – {{ $reservation->blockedUntil()->fdatetime() }}</td>
                    <td><x-status-badge size="md" outline>{{ $reservation->status->label() }}</x-status-badge></td>
                    <td class="text-right">
                        {{-- Reinigung erledigt (MVP-1604): gibt das Gerät vor Ablauf des Fensters frei. --}}
                        @can('handover', $case)
                            @if ($reservation->kind === \App\Enums\Rental\RentalReservationKind::Cleaning && $reservation->status === \App\Enums\Rental\RentalReservationStatus::Active && $reservation->ends_at->isFuture())
                                <form method="POST" action="{{ route('rental.cleaning.done', $reservation) }}" class="inline">@csrf
                                    <x-button type="submit" size="xs">{{ __('rental.cleaning.mark_done') }}</x-button>
                                </form>
                            @endif
                        @endcan
                    </td>
                </tr>
            @empty
                <x-table.empty :colspan="5" :title="__('Keine Belegungsfenster — entstehen mit der Reservierung.')" compact />
            @endforelse
        </x-table>
    </x-card>
</x-page-shell>
@endsection
