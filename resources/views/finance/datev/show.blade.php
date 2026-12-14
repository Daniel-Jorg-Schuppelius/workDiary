{{--
  Created on   : Sun Jun 14 2026
  Author       : Daniel Jörg Schuppelius
  License      : AGPL-3.0-or-later

  Vorschau eines DATEV-Buchungsstapels (Feature 045, Priorität 2): Buchungssätze
  (Soll/Haben/Konto/Gegenkonto/Steuerschlüssel/Betrag/Beleg), Summen,
  Preflight-Warnungen sowie Aktionen Finalisieren und Download. MVP-334:
  Teilauswahl am Draft (Quellsätze entfernen, Zuschnitt wird am Nachweis
  persistiert), Draft verwerfen und Generalumkehr-Kennzeichen (Storno).
--}}

@extends('layouts.app')

@section('title', __('finance.datev.title') . ' #' . $batch->batch_no)
@section('nav-title', __('finance.datev.menu'))

@section('content')
    <x-index-page :subtitle="$batch->period_from?->toDateString() . ' – ' . $batch->period_to?->toDateString()"
                  :badge="$importAvailable ? null : __('finance.datev.error.unavailable_badge')"
                  badge-tone="warning"
                  :badge-title="$importAvailable ? null : \App\Services\Billing\FinancialFormatsSupport::unavailableMessage('finance.datev.error.unavailable')">
        <x-slot:actions>
            @if ($batch->file_path)
                <x-icon-btn icon="download" tone="ghost" size="sm"
                            :href="route('finance.datev.download', $batch)"
                            show-label>{{ __('finance.datev.action.download') }}</x-icon-btn>
            @endif
            @if ($batch->isFinal())
                @can('download', $batch)
                    <x-icon-btn icon="picture_as_pdf" tone="ghost" size="sm"
                                :href="route('finance.datev.report', $batch)"
                                show-label>{{ __('finance.datev.action.report') }}</x-icon-btn>
                @endcan
            @endif
            @if ($canTransmit && $transmission->allowedTransitions() !== [])
                <x-icon-btn icon="send" tone="primary" size="sm"
                            data-entry-modal-trigger
                            :href="route('finance.datev.transmission.dialog', $batch)"
                            show-label>{{ __('finance.datev.action.transmission') }}</x-icon-btn>
            @endif
            @if ($canReshape)
                <x-action-form :action="route('finance.datev.destroy', $batch)" method="DELETE"
                               :confirm="__('finance.datev.action.discard') . '?'">
                    <x-icon-btn placement="danger" type="submit" icon="delete" tone="error" size="sm"
                                show-label>{{ __('finance.datev.action.discard') }}</x-icon-btn>
                </x-action-form>
            @endif
            @if ($canFinalize)
                <form method="POST" action="{{ route('finance.datev.finalize', $batch) }}" class="inline">
                    @csrf
                    <x-icon-btn type="submit" icon="lock" tone="primary" size="sm"
                                show-label
                                :disabled="! $importAvailable || $preflight['errors'] !== [] || ($taxCheck?->isBlocked() ?? false)">
                        {{ __('finance.datev.action.finalize') }}
                    </x-icon-btn>
                </form>
            @endif
        </x-slot:actions>

        <div class="grid grid-cols-1 sm:grid-cols-4 gap-3 mb-4">
            <x-card>
                <div class="text-sm text-muted">{{ __('finance.datev.field.status') }}</div>
                <div class="flex flex-wrap gap-1">
                    <x-status-badge :tone="$batch->status->tone()" :label="$batch->status->label()" />
                    @if ($batch->isFinal())
                        {{-- Übermittlungsstand aus dem Journal (MVP-1277). --}}
                        <x-status-badge :tone="$transmission->tone()" :label="$transmission->label()" outline />
                    @endif
                </div>
            </x-card>
            <x-card>
                <div class="text-sm text-muted">{{ __('finance.datev.field.booking_count') }}</div>
                <div class="text-xl font-semibold">{{ $preflight['count'] }}</div>
            </x-card>
            <x-card>
                <div class="text-sm text-muted">{{ __('finance.datev.field.total') }}</div>
                <div class="text-xl font-semibold">{{ \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat($preflight['total'], 2, withThousandsSeparator: true) }}</div>
            </x-card>
            <x-card>
                <div class="text-sm text-muted">{{ __('finance.datev.field.lock_flag') }}</div>
                <div>{{ $batch->finalized_locked ? __('finance.datev.lock.on') : __('finance.datev.lock.off') }}</div>
            </x-card>
        </div>

        <div class="flex flex-wrap items-center gap-2 mb-4 text-xs">
            <x-status-badge size="md">{{ __('finance.datev.format.label') }}: {{ __('finance.datev.format.value') }}</x-status-badge>
            @if ($batch->selection_mode === 'manual')
                {{-- Persistierter Zuschnitt (MVP-334): Teilauswahl statt kompletter Zeitraum. --}}
                <x-status-badge tone="warning" size="md" outline>{{ __('finance.datev.selection.manual') }}</x-status-badge>
            @endif
            @if ($batch->file_hash)
                {{-- Ein finalisierter Stapel hat die Write→Read-Validierung zwingend bestanden. --}}
                <x-status-badge tone="success" size="md" outline class="gap-1">
                    <x-icon name="check_circle" class="w-3 h-3" />{{ __('finance.datev.format.verified') }}
                </x-status-badge>
            @endif
        </div>

        @if ($batch->file_hash)
            <div class="text-xs text-muted mb-4 font-mono break-all">
                {{ __('finance.datev.field.hash') }}: {{ $batch->file_hash }}
            </div>
        @endif

        {{-- Konvertierungs-Hinweis (Kriterium 045): abgeleitete/vereinfachte Felder vor der Übergabe sichtbar machen. --}}
        <div role="status" class="alert alert-info text-sm mb-3 block">
            <div class="font-medium mb-1">{{ __('finance.datev.loss.title') }}</div>
            <p class="text-xs text-base-content/70 mb-1">{{ __('finance.datev.loss.hint') }}</p>
            <ul class="list-disc pl-5 text-xs">
                <li>{{ __('finance.datev.loss.booking_date') }}</li>
                <li>{{ __('finance.datev.loss.expense_account') }}</li>
                <li>{{ __('finance.datev.loss.missing_tax_key') }}</li>
            </ul>
        </div>

        @if ($preflight['errors'] !== [])
            <div role="alert" class="alert alert-error text-sm mb-3">
                <ul class="list-disc pl-5">@foreach ($preflight['errors'] as $e)<li>{{ $e }}</li>@endforeach</ul>
            </div>
        @endif
        @if ($preflight['warnings'] !== [])
            <div role="alert" class="alert alert-warning text-sm mb-3">
                <ul class="list-disc pl-5">@foreach ($preflight['warnings'] as $w)<li>{{ $w }}</li>@endforeach</ul>
            </div>
        @endif

        @if ($taxCheck)
            {{-- Steuerprüfung vor dem Schreiben (Feature 207, MVP-1661). --}}
            <div class="mb-4">
                @include('finance.datev._tax_check', [
                    'check' => $taxCheck,
                    'canRelease' => $canReleaseTaxCheck,
                    'releaseAction' => route('finance.datev.tax-check.release', $batch),
                    'releaseFields' => [],
                ])
            </div>
        @endif

        @if ($canReshape)
            {{-- Teilauswahl (MVP-334): markierte Quellsätze aus dem Draft nehmen —
                 sie sind sofort wieder buchungsreif (z. B. für einen zweiten Stapel). --}}
            <form method="POST" action="{{ route('finance.datev.sources.remove', $batch) }}">
                @csrf
        @endif
        <x-table>
            <x-slot:head>
                <tr>
                    @if ($canReshape)
                        <x-table.th></x-table.th>
                    @endif
                    <x-table.th>{{ __('finance.datev.field.document_ref') }}</x-table.th>
                    <x-table.th>{{ __('finance.datev.field.soll_haben') }}</x-table.th>
                    <x-table.th>{{ __('finance.datev.field.account') }}</x-table.th>
                    <x-table.th>{{ __('finance.datev.field.contra_account') }}</x-table.th>
                    <x-table.th>{{ __('finance.datev.field.tax_key') }}</x-table.th>
                    <x-table.th>{{ __('finance.datev.field.reversal') }}</x-table.th>
                    <x-table.th class="text-right">{{ __('finance.datev.field.amount') }}</x-table.th>
                </tr>
            </x-slot:head>

            @forelse ($batch->sources as $source)
                <tr>
                    @if ($canReshape)
                        <td><input type="checkbox" name="sources[]" value="{{ $source->sqid }}" class="checkbox checkbox-xs" aria-label="{{ __('finance.datev.action.select_source') }}"></td>
                    @endif
                    <td class="font-mono text-xs">{{ $source->document_ref }}</td>
                    <td>{{ $source->soll_haben }}</td>
                    <td class="font-mono">{{ $source->debtor_account }}</td>
                    <td class="font-mono">{{ $source->revenue_account }}</td>
                    <td>{{ $source->tax_key ?? '—' }}</td>
                    <td>
                        @if ($source->is_reversal)
                            <x-status-badge tone="error" size="xs" outline>{{ __('finance.datev.field.reversal_badge') }}</x-status-badge>
                        @else
                            —
                        @endif
                    </td>
                    <td class="text-right">
                        {{ \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat((float) $source->amount, 2, withThousandsSeparator: true) }}
                        @if ($source->document_currency !== null && $source->document_amount !== null)
                            <div class="text-xs text-muted tabular-nums">{{ __('finance.datev.foreign_amount', [
                                'amount' => \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat((float) $source->document_amount, 2, withThousandsSeparator: true) . ' ' . $source->document_currency->value,
                                'rate' => \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat((float) $source->exchange_rate, 4),
                            ]) }}</div>
                        @endif
                    </td>
                </tr>
            @empty
                <x-table.empty :colspan="$canReshape ? 8 : 7" :title="__('finance.datev.empty_sources')" compact />
            @endforelse
        </x-table>
        @if ($canReshape)
                <div class="flex justify-end mt-3">
                    <x-icon-btn type="submit" icon="playlist_remove" tone="warning" size="sm"
                                show-label>{{ __('finance.datev.action.remove_selected') }}</x-icon-btn>
                </div>
            </form>
        @endif

        <x-card :title="__('finance.datev.report.history')" class="mt-4">
            <x-journal :entries="$batch->journal" />
        </x-card>
    </x-index-page>
@endsection
