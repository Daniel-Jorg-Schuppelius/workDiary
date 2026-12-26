{{--
  Created on   : Fri May 15 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : show.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
@extends('layouts.app')

@section('title', __('Rechnung :nr', ['nr' => $invoice->number]))
@section('nav-title', $invoice->number)

@section('content')
<x-page-shell>

    @if ($invoice->isCancelled())
        <div role="alert" class="alert alert-error">
            <x-icon name="block" />
            <div>
                <div class="font-bold">{{ __('Storniert') }}@if ($invoice->cancelled_at) – {{ $invoice->cancelled_at->fdatetime() }}@endif</div>
                @if ($invoice->cancel_reason)
                    <div class="text-sm">{{ $invoice->cancel_reason }}</div>
                @endif
            </div>
        </div>
    @endif

    @if ($invoice->isProforma())
        <div role="alert" class="alert alert-warning">
            <x-icon name="info" />
            <div>
                <div class="font-bold">{{ __('Pro-forma-Rechnung — keine Rechnung im umsatzsteuerlichen Sinn.') }}</div>
                {{-- raw-markup-ok: Satz im Hinweisblock (alert), kein eigener Leerzustand --}}
                <div class="text-sm">{{ __('Kein Umsatz, keine Forderung, keine E-Rechnung. Für die Abrechnung in eine echte Rechnung umwandeln.') }}</div>
            </div>
        </div>
    @endif

    @if (($cancellationBlocked ?? null) !== null)
        <div role="status" class="alert alert-info text-sm">
            <x-icon name="info" />
            {{ $cancellationBlocked }}
        </div>
    @endif

    @if ($placeOfSupplyMixed ?? false)
        {{-- MVP-1688: Positionen mit verschiedenen Leistungsorten — die Rechnung ist zu teilen. --}}
        <div role="alert" class="alert alert-warning text-sm">
            <x-icon name="call_split" />
            {{ __('invoicing.tax_case.place_of_supply_mixed') }}
        </div>
    @endif

    @if ((int) $invoice->dunning_level > 0)
        <div role="alert" class="alert alert-warning text-sm">
            <x-icon name="notification_important" />
            {{ __('Mahnstufe :level — zuletzt gemahnt am :date.', [
                'level' => (int) $invoice->dunning_level,
                'date' => optional($invoice->dunned_at)->fdatetime() ?? '—',
            ]) }}
        </div>
    @endif

    @if ($invoice->isCreditNote() && $invoice->parent)
        <div role="status" class="alert alert-info">
            <x-icon name="undo" />
            <div>
                {{ __('Korrekturrechnung (Gutschrift) zu') }}
                <a class="link" href="{{ route('invoices.show', $invoice->parent) }}">{{ $invoice->parent->number }}</a>
            </div>
        </div>
    @endif

    {{-- Vollaudit 2026-07 (M27): § 14 Abs. 2 UStG — Widerspruch dokumentieren/anzeigen. --}}
    @if ($invoice->isCreditNote())
        @if ($invoice->objection_at !== null)
            <div role="alert" class="alert alert-warning">
                <x-icon name="gavel" />
                <div>
                    {{ __('Widerspruch dokumentiert am :date', ['date' => $invoice->objection_at->fdatetime()]) }}
                    @if ($invoice->objection_note)<br><span class="text-sm">{{ $invoice->objection_note }}</span>@endif
                </div>
            </div>
        @elseif (auth()->user()?->canManageBilling())
            <x-card as="details" padding="p-3">
                <summary class="cursor-pointer text-sm font-medium">{{ __('Widerspruch dokumentieren (§ 14 Abs. 2 UStG)') }}</summary>
                <form method="POST" action="{{ route('invoices.objection', $invoice) }}" class="mt-2 space-y-2">
                    @csrf
                    <textarea aria-label="{{ __('Begründung des Empfänger-Widerspruchs (Pflicht)') }}" name="objection_note" required minlength="10" maxlength="1000" rows="2"
                              class="textarea textarea-bordered w-full text-sm"
                              placeholder="{{ __('Begründung des Empfänger-Widerspruchs (Pflicht)') }}"></textarea>
                    <x-button type="submit" tone="warning" icon="gavel">{{ __('Widerspruch dokumentieren') }}</x-button>
                </form>
            </x-card>
        @endif
    @endif

    @if ($invoice->isDownPayment() && ($settledByInvoice ?? null) !== null)
        <div role="status" class="alert alert-info">
            <x-icon name="functions" />
            <div>
                {{ __('Angerechnet in Schlussrechnung') }}
                <a class="link" href="{{ route('invoices.show', $settledByInvoice) }}">{{ $settledByInvoice->number }}</a>
            </div>
        </div>
    @endif

    {{-- Blockform statt @php(...): Inline-@php + späterer @php…@endphp-Block in derselben Datei
         erzeugt über Blades storePhpBlocks ein ungültiges "<?php(" (kein Open-Tag) — View bricht. --}}
    @php $childCredits = $invoice->isCreditNote() ? collect() : $invoice->creditNotes()->get(); @endphp
    @if ($childCredits->isNotEmpty())
        <div role="alert" class="alert alert-warning">
            <x-icon name="undo" />
            <div>
                {{ __('Es existieren Korrekturrechnungen:') }}
                @foreach ($childCredits as $cn)
                    <a class="link" href="{{ route('invoices.show', $cn) }}">{{ $cn->number }}</a>@if (! $loop->last), @endif
                @endforeach
            </div>
        </div>
    @endif

    @if ($invoice->sent_at)
        <div role="status" class="alert alert-success/40 text-sm">
            <x-icon name="mark_email_read" />
            {{ __('Zuletzt versendet: :date (:count Versand(e))', [
                'date' => $invoice->sent_at->fdatetime(),
                'count' => $invoice->sent_count,
            ]) }}
        </div>
    @endif

    @if (in_array(($invoice->import_metadata['source'] ?? null), ['pdf', 'docx', 'doc', 'xlsx', 'xls', 'xml'], true))
        @php
            $importExtraction = (array) ($invoice->import_metadata['extraction'] ?? []);
            $importValidation = is_array($importExtraction['validation'] ?? null) ? $importExtraction['validation'] : null;
        @endphp
        <div role="status" class="alert alert-info">
            <x-icon name="document_scanner" />
            <div class="grow">
                <div class="font-bold">{{ __('invoice-import.imported_notice') }}</div>
                @if (($importExtraction['structured'] ?? false) === true)
                    <div class="text-sm">{{ __('invoice-import.structured_detail', ['profile' => $importExtraction['profile'] ?? '—', 'lines' => count($importExtraction['lines'] ?? [])]) }}</div>
                    @if ($importValidation !== null)
                        <div class="text-sm">
                            @if (($importValidation['kosit_valid'] ?? null) === true)
                                <span class="text-success">{{ __('invoice-import.validation.passed') }}</span>
                            @elseif (($importValidation['kosit_valid'] ?? null) === false)
                                <span class="text-error">{{ __('invoice-import.validation.failed', ['count' => count($importValidation['kosit_errors'] ?? [])]) }}</span>
                            @else
                                <span class="text-muted">{{ __('invoice-import.validation.unavailable') }}</span>
                            @endif
                        </div>
                    @endif
                @else
                    <div class="text-sm">{{ __('invoice-import.imported_detail', ['confidence' => (int) ($importExtraction['confidence'] ?? 0)]) }}</div>
                    @if (count($importExtraction['lines'] ?? []) > 0)
                        <div class="text-sm">{{ __('invoice-import.table_lines_detail', ['lines' => count($importExtraction['lines'])]) }}</div>
                    @endif
                @endif
                @if (($importExtraction['warnings'] ?? []) !== [])
                    <ul class="mt-1 list-inside list-disc text-xs">
                        @foreach ($importExtraction['warnings'] as $warning)
                            <li>{{ __("invoice-import.warning.$warning") }}</li>
                        @endforeach
                    </ul>
                @endif
            </div>
            <div class="flex flex-col items-end gap-2">
                @can('update', $invoice)
                    @if (($invoice->import_metadata['reviewed'] ?? false) !== true)
                        <x-icon-btn icon="fact_check" tone="primary" size="sm"
                                    :href="route('invoices.import-review', $invoice)"
                                    show-label>{{ __('invoice-import.review_action') }}</x-icon-btn>
                    @else
                        <x-icon-btn icon="task_alt" tone="ghost" size="sm"
                                    :href="route('invoices.import-review', $invoice)"
                                    show-label>{{ __('invoice-import.review_badge_done') }}</x-icon-btn>
                    @endif
                @endcan
                <x-icon-btn icon="download" tone="ghost" size="sm"
                            :href="route('invoices.pdf-import.source', $invoice)"
                            show-label>{{ __('invoice-import.original') }}</x-icon-btn>
            </div>
        </div>
    @endif

    <x-slot:toolbar>
        @php
            $isDraft = $invoice->status === \App\Enums\Invoicing\InvoiceStatus::Draft;
            $billingInternal = ! app(\App\Services\Billing\BillingModeResolver::class)->effectiveFor($invoice->customer)->isExternal();
            // E-Rechnung (Feature 045): XRechnung nur im Pfad „WorkDiary führt" und für gestellte/bezahlte Rechnungen.
            $einvoiceVisible = in_array($invoice->status, [\App\Enums\Invoicing\InvoiceStatus::Issued, \App\Enums\Invoicing\InvoiceStatus::Paid], true) && $billingInternal;
            // Export-Einträge der Plugins (MVP-1039), z. B. Einzelübergabe an Lexware.
            $pluginExports = app(\App\Plugins\PluginManager::class)->renderSlot('invoice-show.exports', $invoice);
            // Mahnsperre (Feature 127, MVP-691): nimmt die Rechnung aus Einzeldialog UND Mahnlauf; Umschalten wird auditiert.
            $dunningBlockVisible = in_array($invoice->status, [\App\Enums\Invoicing\InvoiceStatus::Issued, \App\Enums\Invoicing\InvoiceStatus::PartiallyPaid], true) && (auth()->user()?->canManageBilling() ?? false);
        @endphp
        <x-page-toolbar :title="$invoice->documentLabel() . ' ' . $invoice->number" :badge="$invoice->status->label()" badge-tone="outline">
            <x-slot:badges>
                {!! app(\App\Plugins\PluginManager::class)->renderSlot('invoice-show.badges', $invoice) !!}
                @if ($dunningBlockVisible && $invoice->isDunningBlocked())
                    <x-status-badge tone="warning" outline :title="$invoice->dunning_block_reason">{{ __('finance.dunning.badge_blocked') }}</x-status-badge>
                @endif
            </x-slot:badges>
            <div class="text-sm text-base-content/70">{{ $invoice->customer->name }}</div>
            @if ($invoice->hasServicePeriod())
                <div class="text-sm text-base-content/70">{{ $invoice->dateLabelPeriod() }}: {{ $invoice->serviceDateFrom()->fdate() }} – {{ $invoice->serviceDateTo()->fdate() }}</div>
            @elseif ($invoice->serviceDateSingle())
                <div class="text-sm text-base-content/70">{{ $invoice->dateLabelSingle() }}: {{ $invoice->serviceDateSingle()->fdate() }}</div>
            @endif
            <x-slot:actions>
                <x-icon-btn icon="picture_as_pdf" size="sm" :href="route('invoices.pdf', $invoice)" show-label>{{ __('PDF') }}</x-icon-btn>
                @can('send', $invoice)
                    <x-icon-btn icon="mail" tone="primary" size="sm"
                                data-entry-modal-trigger
                                :href="route('invoices.send.form', $invoice)"
                                show-label>{{ __('Per E-Mail senden') }}</x-icon-btn>
                    {{-- Peppol (Feature 066, MVP-734): nur sichtbar, wenn ein Access-Point-
                         Provider konfiguriert ist UND der Kunde eine Teilnehmer-ID hat. --}}
                    @if (app(\App\Services\Peppol\PeppolInvoiceDispatcher::class)->isOfferable($invoice))
                        <x-action-form :action="route('invoices.peppol.send', $invoice)">
                            <x-icon-btn icon="hub" tone="info" size="sm" type="submit" show-label
                                        :title="__('peppol.action.send_title')">{{ __('peppol.action.send') }}</x-icon-btn>
                        </x-action-form>
                    @endif
                @endcan
                @can('issue', $invoice)
                    @if (! $invoice->isProforma() && $invoice->approved_at === null)
                        <x-action-form :action="route('invoices.approve', $invoice)">
                            <x-icon-btn icon="verified" tone="info" size="sm" type="submit" show-label
                                        :title="__('Fachliche Freigabe vor der Ausstellung (Vier-Augen-Option)')">{{ __('Freigeben') }}</x-icon-btn>
                        </x-action-form>
                    @endif
                @endcan
                @if ($invoice->isOverdue() && (int) $invoice->dunning_level < 3 && ! $invoice->isDunningBlocked() && (auth()->user()?->canManageBilling() ?? false))
                    <x-icon-btn icon="notification_important" tone="warning" size="sm"
                                data-entry-modal-trigger
                                :href="route('invoices.dun.form', $invoice)"
                                show-label>{{ __('Mahnen') }}</x-icon-btn>
                @endif
                @if ($directDebitOffer ?? false)
                    <x-icon-btn icon="account_balance" size="sm" :href="route('finance.payment-runs.index', ['invoice' => $invoice->sqid])"
                                show-label>{{ __('sepa.direct_debit_from_invoice') }}</x-icon-btn>
                @endif
                @if ($einvoiceVisible || $pluginExports !== '')
                    <x-action-menu icon="download" :label="__('Export')">
                        @if ($einvoiceVisible)
                            <x-icon-btn icon="receipt" size="sm" :href="route('invoices.einvoice', $invoice)" show-label
                                        :title="__('invoicing.einvoice.button_title')">{{ __('invoicing.einvoice.button') }}</x-icon-btn>
                            <x-icon-btn icon="receipt" size="sm" :href="route('invoices.zugferd', $invoice)" show-label
                                        :title="__('invoicing.einvoice.zugferd.button_title')">{{ __('invoicing.einvoice.zugferd.button') }}</x-icon-btn>
                            {{-- GAEB X89: Ausgabeformat für Bau-Auftraggeber, kein zweiter Rechnungskreis (D8). --}}
                            <x-icon-btn icon="receipt_long" size="sm" :href="route('invoices.gaeb', $invoice)" show-label
                                        :title="__('invoicing.einvoice.gaeb.button_title')">{{ __('invoicing.einvoice.gaeb.button') }}</x-icon-btn>
                        @endif
                        {!! $pluginExports !!}
                    </x-action-menu>
                @endif
                @can('update', $invoice)
                    @if (($openDownPaymentCount ?? 0) > 0 && $invoice->type === \App\Models\Invoicing\Invoice::TYPE_INVOICE)
                        <x-action-form :action="route('invoices.final', $invoice)"
                              :confirm="__('Offene Abschlagsrechnungen (:n) anrechnen und Entwurf :nr zur Schlussrechnung machen?', ['n' => $openDownPaymentCount, 'nr' => $invoice->number])"
                              confirm-icon="functions"
                              confirm-tone="primary"
                              :confirm-label="__('Schlussrechnung erstellen')">
                            <x-icon-btn icon="functions" tone="primary" size="sm" type="submit" show-label>{{ __('Zur Schlussrechnung (:n Abschläge)', ['n' => $openDownPaymentCount]) }}</x-icon-btn>
                        </x-action-form>
                    @endif
                @endcan
                @can('issue', $invoice)
                    @if (! $invoice->isProforma())
                        <x-action-form :action="route('invoices.issue', $invoice)">
                            <x-icon-btn icon="send" tone="primary" size="sm" type="submit" placement="bar" show-label>{{ __('Stellen') }}</x-icon-btn>
                        </x-action-form>
                    @endif
                @endcan
                @if ($invoice->isProforma() && $billingInternal)
                    @can('create', \App\Models\Invoicing\Invoice::class)
                        <x-action-form :action="route('invoices.proforma-convert', $invoice)"
                              :confirm="__('Pro-forma :nr in eine echte Rechnung mit neuer Rechnungsnummer umwandeln?', ['nr' => $invoice->number])"
                              confirm-icon="swap_horiz"
                              confirm-tone="primary"
                              :confirm-label="__('Umwandeln')">
                            <x-icon-btn icon="swap_horiz" tone="primary" size="sm" type="submit" placement="bar" show-label>{{ __('In Rechnung umwandeln') }}</x-icon-btn>
                        </x-action-form>
                    @endcan
                @endif
                @can('pay', $invoice)
                    <x-action-form :action="route('invoices.pay', $invoice)">
                        <x-icon-btn icon="check_circle" tone="success" size="sm" type="submit" placement="bar" show-label>{{ __('Bezahlt markieren') }}</x-icon-btn>
                    </x-action-form>
                @endcan
                @can('issue', $invoice)
                    {{-- Plugin-Slot: Plugins klinken hier eigene Aktionen ein (z. B. Übergabe an das Buchhaltungsprogramm) --}}
                    {!! app(\App\Plugins\PluginManager::class)->renderSlot('invoice-show.actions', $invoice) !!}
                @endcan

                {{-- Seltene Aktionen: immer im ⋯-Menü. --}}
                @can('update', $invoice)
                    @if ($isDraft)
                        <x-icon-btn icon="data_object" size="sm" placement="menu"
                                    data-entry-modal-trigger
                                    :href="route('invoices.einvoice-options.edit', $invoice)"
                                    show-label>{{ __('invoice-import.options_action') }}</x-icon-btn>
                        {{-- MVP-416: Belegrabatt + Skonto am Entwurf --}}
                        <x-icon-btn icon="percent" size="sm" placement="menu"
                                    data-entry-modal-trigger
                                    :href="route('invoices.conditions.form', $invoice)"
                                    show-label>{{ __('Konditionen') }}</x-icon-btn>
                        {{-- MVP-602: Sicherheitseinbehalt § 17 VOB/B — nur am
                             Entwurf, danach ist er Teil des eingefrorenen Stands. --}}
                        @if ($invoice->acceptsRetention())
                            {{-- MVP-979: Abschläge tragen keinen Einbehalt, erst die Schlussrechnung. --}}
                            <x-icon-btn icon="savings" size="sm" placement="menu"
                                        data-entry-modal-trigger
                                        :href="route('invoices.retentions.dialog', $invoice)"
                                        show-label>{{ __('invoicing.retention.action') }}</x-icon-btn>
                        @endif
                    @endif
                @endcan
                @if (! $invoice->isProforma() && $billingInternal)
                    <x-icon-btn icon="rule" size="sm" placement="menu" :href="route('invoices.einvoice-validation', $invoice)" show-label
                                :title="__('Preflight, XSD und KoSIT vor der Ausstellung prüfen')">{{ __('E-Rechnungs-Prüfung') }}</x-icon-btn>
                @endif
                @if ($dunningBlockVisible)
                    @if ($invoice->isDunningBlocked())
                        <x-action-form :action="route('invoices.dunning-unblock', $invoice)">
                            <x-icon-btn icon="notifications_active" size="sm" type="submit" placement="menu"
                                        show-label>{{ __('finance.dunning.action_unblock') }}</x-icon-btn>
                        </x-action-form>
                    @else
                        <x-icon-btn icon="notifications_off" size="sm" placement="menu"
                                    data-entry-modal-trigger
                                    :href="route('invoices.dunning-block.form', $invoice)"
                                    show-label>{{ __('finance.dunning.action_block') }}</x-icon-btn>
                    @endif
                @endif

                @unless ($invoice->isCreditNote())
                    <x-claim-open-link :params="['invoice' => $invoice->sqid]" />
                @endunless

                {{-- Destruktiv: immer im ⋯-Menü, abgesetzt am Ende. --}}
                @can('cancel', $invoice)
                    <x-action-form :action="route('invoices.cancel', $invoice)"
                          :confirm="__('Rechnung wirklich stornieren?')"
                          confirm-icon="block"
                          confirm-tone="warning"
                          :confirm-label="__('Stornieren')">
                        <x-icon-btn icon="block" tone="warning" size="sm" type="submit" placement="danger" show-label>{{ __('Stornieren') }}</x-icon-btn>
                    </x-action-form>
                @endcan
                @can('createCreditNote', $invoice)
                    <x-action-form :action="route('invoices.credit-note', $invoice)"
                          :confirm="__('Korrekturrechnung (Gutschrift) zu :nr erstellen?', ['nr' => $invoice->number])"
                          confirm-icon="undo"
                          confirm-tone="warning"
                          :confirm-label="__('Korrekturrechnung erstellen')">
                        <x-icon-btn icon="undo" tone="warning" size="sm" type="submit" placement="danger" show-label>{{ __('Korrekturrechnung') }}</x-icon-btn>
                    </x-action-form>
                @endcan
                @can('delete', $invoice)
                    <x-action-form :action="route('invoices.destroy', $invoice)" method="DELETE"
                          :confirm="__('Wirklich löschen?')"
                          confirm-icon="delete"
                          confirm-tone="error"
                          :confirm-label="__('Löschen')">
                        <x-icon-btn icon="delete" tone="error" size="sm" type="submit" placement="danger" show-label>{{ __('Löschen') }}</x-icon-btn>
                    </x-action-form>
                @endcan
            </x-slot:actions>
        </x-page-toolbar>
    </x-slot:toolbar>

    {{-- Phase 206: Kundenhinweise (Feature 213) --}}
    <x-party-notices :subject="$invoice" />

    @if ($numberIssuer !== null)
        <div role="status" class="alert alert-info text-sm">
            <x-icon name="tag" />
            {{ __('numbering.issue.invoice_pending', ['program' => $numberIssuer]) }}
        </div>
    @endif

    @php $showServiceDates = $invoice->hasServicePeriod(); $footColspan = $showServiceDates ? 5 : 4; @endphp

    <div class="flex flex-wrap items-center gap-2 text-sm">
        <span class="text-muted">{{ __('invoice-import.preferred_format') }}</span>
        <x-status-badge :label="$invoice->delivery_format->label()" tone="info" size="xs" />
        <span class="text-xs text-muted">{{ __('invoice-import.flexibility_hint') }}</span>
    </div>
    @if (filled($invoice->property_country))
        {{-- MVP-1706: Ort des Grundstücks geht dem Einsatzort vor; mit der Ausstellung festgeschrieben. --}}
        <div class="flex flex-wrap items-center gap-2 text-sm">
            <span class="text-muted">{{ __('invoicing.property_country.shown') }}</span>
            <span>{{ \CommonToolkit\Enums\CountryCode::tryFrom((string) $invoice->property_country)?->getLabel(app()->getLocale()) ?? $invoice->property_country }} ({{ $invoice->property_country }})</span>
        </div>
    @endif

    {{-- KI-Leistungstexte (Feature 084): Vorschläge nur im Entwurf, nie stille Änderungen. --}}
    @php
        $aiViewData = app(\App\Services\Ai\Contracts\SuggestionView::class);
        $aiDraft = $invoice->status === \App\Enums\Invoicing\InvoiceStatus::Draft && auth()->user()?->can('update', $invoice);
        $aiSuggestEnabled = $aiDraft && $aiViewData->capabilityUsable(\App\Services\Ai\Contracts\ItemTextSuggester::CAPABILITY_ITEM);
        $aiTranslateEnabled = $aiDraft && $aiViewData->capabilityUsable(\App\Services\Ai\Contracts\ItemTextSuggester::CAPABILITY_TRANSLATE);
        $aiSuggestions = ($aiSuggestEnabled || $aiTranslateEnabled)
            ? $aiViewData->openSuggestionsFor((new \App\Models\Invoicing\InvoiceItem)->getMorphClass(), $invoice->items)
            : collect();
    @endphp
    @include('ai._learn_prompt')
    @include('invoicing._text_correction_learn')
    {{-- Belegpositionen werden an der Tabelle angelegt, nicht im Seitenkopf (MVP-968). --}}
    @php $canAddItems = $isDraft && auth()->user()?->can('update', $invoice); @endphp
    <x-card :title="__('Positionen')" padding="p-0">
        @if ($canAddItems || (($aiSuggestEnabled || $aiTranslateEnabled) && $invoice->items->isNotEmpty()))
            <x-slot:actions>
                @if ($aiSuggestEnabled && $invoice->items->isNotEmpty())
                    <x-action-form :action="route('ai.suggestions.invoice-all', $invoice)">
                        <x-icon-btn icon="auto_awesome" tone="info" size="sm" type="submit" show-label
                                    :title="__('ai.suggestion.suggest_all_title')">{{ __('ai.suggestion.suggest_all') }}</x-icon-btn>
                    </x-action-form>
                @endif
                {{-- Sammelübersetzung (MVP-1006): je Position ein Vorschlag, einzeln zu übernehmen. --}}
                @if ($aiTranslateEnabled && $invoice->items->isNotEmpty())
                    <x-icon-btn icon="translate" tone="info" size="sm" show-label data-entry-modal-trigger
                                :href="route('ai.suggestions.invoice-all-translate-form', $invoice)"
                                :title="__('ai.suggestion.translate_all_title')">{{ __('ai.suggestion.translate_all') }}</x-icon-btn>
                @endif
                @if ($canAddItems)
                    <x-action-menu icon="add" tone="primary" :label="__('Hinzufügen')">
                        <x-icon-btn icon="add" size="sm"
                                    data-entry-modal-trigger
                                    :href="route('invoices.items.create', $invoice)"
                                    show-label>{{ __('Position hinzufügen') }}</x-icon-btn>
                        {{-- MVP-1054: Gliederung --}}
                        <x-icon-btn icon="title" size="sm" data-entry-modal-trigger
                                    :href="route('invoices.items.create', [$invoice, 'kind' => 'title'])"
                                    show-label>{{ __('invoicing.line_kind.add_title') }}</x-icon-btn>
                        <x-icon-btn icon="notes" size="sm" data-entry-modal-trigger
                                    :href="route('invoices.items.create', [$invoice, 'kind' => 'text'])"
                                    show-label>{{ __('invoicing.line_kind.add_text') }}</x-icon-btn>
                        {{-- Feature 160 (MVP-858): Fertigungsauslieferungen übernehmen — nur mit Lagermodul und Leserecht. --}}
                        @feature('module.lager')
                            @if (in_array($invoice->type, [\App\Models\Invoicing\Invoice::TYPE_INVOICE, \App\Models\Invoicing\Invoice::TYPE_PARTIAL, \App\Models\Invoicing\Invoice::TYPE_FINAL], true))
                                @can('viewAny', \App\Models\Manufacturing\ManufacturingOrder::class)
                                    <x-icon-btn icon="local_shipping" size="sm"
                                                data-entry-modal-trigger
                                                :href="route('invoices.deliveries.form', $invoice)"
                                                show-label>{{ __('invoicing.free.action.attach_deliveries') }}</x-icon-btn>
                                @endcan
                            @endif
                        @endfeature
                        <x-icon-btn icon="receipt_long" size="sm"
                                    data-entry-modal-trigger
                                    :href="route('invoices.expenses.form', $invoice)"
                                    show-label>{{ __('Spesen hinzufügen') }}</x-icon-btn>
                    </x-action-menu>
                @endif
            </x-slot:actions>
        @endif
        @php
            // MVP-1054: Gliederung (Ordnungszahlen, Titelsummen); mit Titeln ergibt Umsortieren keinen Sinn.
            $outlineRows = \App\Services\Billing\DocumentOutline::rows($invoice->items);
            $hasStructure = $invoice->items->contains(fn ($line): bool => ! $line->lineKind()->isPriced());
            $canEditItems = auth()->user()?->can('update', $invoice) && $invoice->status === \App\Enums\Invoicing\InvoiceStatus::Draft;
        @endphp
        <x-table :table-sort="$hasStructure ? 'none' : 'client'" bare>
            <x-slot:head>
                <tr>
                    <th>#</th>
                    <x-table.th sort>{{ __('Beschreibung') }}</x-table.th>
                    @if ($showServiceDates)<x-table.th sort type="date">{{ $invoice->dateLabelSingle() }}</x-table.th>@endif
                    <x-table.th sort type="number" align="right">{{ __('Menge') }}</x-table.th>
                    <x-table.th sort type="number" align="right">{{ __('Einzelpreis') }}</x-table.th>
                    <x-table.th sort type="number" align="right">{{ __('Betrag') }}</x-table.th>
                    @can('update', $invoice)
                        @if ($invoice->status === \App\Enums\Invoicing\InvoiceStatus::Draft)
                            <th class="text-right">{{ __('Aktionen') }}</th>
                        @endif
                    @endcan
                </tr>
            </x-slot:head>
            <x-slot:foot>
                @php $docDiscount = $invoice->documentDiscountTotal(); @endphp
                @if (!$docDiscount->isZero())
                    {{-- MVP-416: Positionssumme, Belegrabatt, Netto getrennt ausweisen. --}}
                    <tr><td colspan="{{ $footColspan }}" class="text-right">{{ __('Zwischensumme') }}</td><td class="text-right">{{ \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat($invoice->lineSubtotal()->toFloat(), 2, withThousandsSeparator: true) }} {{ $invoice->currency->value }}</td></tr>
                    <tr><td colspan="{{ $footColspan }}" class="text-right">{{ __('Rabatt') }}@if ($invoice->discount_percent !== null) ({{ rtrim(rtrim($invoice->discount_percent?->getNumericValue() ?? '0', '0'), '.') }}%)@endif</td><td class="text-right">−{{ \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat(abs($docDiscount->toFloat()), 2, withThousandsSeparator: true) }} {{ $invoice->currency->value }}</td></tr>
                    <tr><td colspan="{{ $footColspan }}" class="text-right">{{ __('Netto') }}</td><td class="text-right">{{ \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat(($invoice->subtotal?->toFloat() ?? 0.0), 2, withThousandsSeparator: true) }} {{ $invoice->currency->value }}</td></tr>
                @else
                    <tr><td colspan="{{ $footColspan }}" class="text-right">{{ __('Zwischensumme') }}</td><td class="text-right">{{ \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat(($invoice->subtotal?->toFloat() ?? 0.0), 2, withThousandsSeparator: true) }} {{ $invoice->currency->value }}</td></tr>
                @endif
                <tr><td colspan="{{ $footColspan }}" class="text-right">{{ __('USt.') }} {{ rtrim(rtrim($invoice->tax_rate?->getNumericValue() ?? '0', '0'), '.') }}%</td><td class="text-right">{{ \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat(($invoice->tax_amount?->toFloat() ?? 0.0), 2, withThousandsSeparator: true) }} {{ $invoice->currency->value }}</td></tr>
                @if ($invoice->is_reverse_charge)
                    <tr><td colspan="{{ $footColspan + 1 }}" class="text-right text-xs text-muted">{{ __('Steuerschuldnerschaft des Leistungsempfängers (Reverse Charge).') }}</td></tr>
                @endif
                <tr><td colspan="{{ $footColspan }}" class="text-right font-bold">{{ __('Gesamt') }}</td><td class="text-right font-bold">{{ \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat(($invoice->total?->toFloat() ?? 0.0), 2, withThousandsSeparator: true) }} {{ $invoice->currency->value }}</td></tr>
                @php
                    // Sicherheitseinbehalte (Feature 113, MVP-602).
                    $openRetentions = $invoice->retentions->where('status', \App\Enums\Invoicing\RetentionStatus::Open);
                @endphp
                @foreach ($openRetentions as $retention)
                    <tr>
                        @php
                            $retentionLabel = $retention->kind->label();
                            if ($retention->percent !== null) {
                                $retentionLabel .= ' (' . \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat((float) $retention->percent->getNumericValue(), 2) . ' %)';
                            }
                            if ($retention->due_on !== null) {
                                $retentionLabel .= ' — ' . __('invoicing.retention.due_on') . ' ' . $retention->due_on->fdate();
                            }
                        @endphp
                        <td colspan="{{ $footColspan }}" class="text-right text-xs text-base-content/70">{{ $retentionLabel }}</td>
                        <td class="text-right text-xs">−{{ \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat($retention->amount->toFloat(), 2, withThousandsSeparator: true) }} {{ $invoice->currency->value }}</td>
                    </tr>
                @endforeach
                @if ($openRetentions->isNotEmpty())
                    <tr><td colspan="{{ $footColspan }}" class="text-right font-bold">{{ __('invoicing.retention.payable') }}</td><td class="text-right font-bold">{{ \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat(app(\App\Services\Invoicing\RetentionService::class)->payableAmountOf($invoice), 2, withThousandsSeparator: true) }} {{ $invoice->currency->value }}</td></tr>
                @endif
                @if ($invoice->hasSkonto())
                    <tr><td colspan="{{ $footColspan + 1 }}" class="text-right text-xs text-muted">
                        {{ __(':percent % Skonto bei Zahlung innerhalb von :days Tagen', ['percent' => rtrim(rtrim($invoice->skonto_percent?->getNumericValue() ?? '0', '0'), '.'), 'days' => (int) $invoice->skonto_days]) }}@if ($invoice->skontoDeadline() !== null) ({{ __('bis :date', ['date' => $invoice->skontoDeadline()->fdate()]) }} = {{ \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat(($invoice->total?->toFloat() ?? 0.0) - $invoice->skontoAmount()->toFloat(), 2, withThousandsSeparator: true) }} {{ $invoice->currency->value }})@endif
                    </td></tr>
                @endif
                @php
                    $labourCosts = $invoice->disclosedLabourCosts();
                @endphp
                @if ($labourCosts !== null)
                    {{-- MVP-1053: Ausweis wie im PDF; offene Positionen ohne Anteil werden genannt. --}}
                    <tr><td colspan="{{ $footColspan + 1 }}" class="text-right text-xs text-muted">
                        {{ __('invoicing.labour_costs.pdf_line', [
                            'gross' => \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat($labourCosts['gross']->toFloat(), 2, withThousandsSeparator: true),
                            'tax' => \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat($labourCosts['tax']->toFloat(), 2, withThousandsSeparator: true),
                            'currency' => $invoice->currency->value,
                        ]) }}@if ($labourCosts['undetermined'] > 0) — {{ trans_choice('invoicing.labour_costs.undetermined', $labourCosts['undetermined'], ['count' => $labourCosts['undetermined']]) }}@endif
                    </td></tr>
                @endif
            </x-slot:foot>
            @forelse ($outlineRows as $outlineRow)
                @if ($outlineRow['type'] === 'subtotal')
                    <tr class="bg-base-200/40">
                        <td></td>
                        <td colspan="{{ $footColspan - 1 }}" class="text-right text-sm">{{ __('invoicing.line_kind.subtotal', ['number' => $outlineRow['number'], 'title' => $outlineRow['title']->description]) }}</td>
                        <td class="text-right text-sm font-semibold">{{ \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat($outlineRow['amount']->toFloat(), 2, withThousandsSeparator: true) }} {{ $invoice->currency->value }}</td>
                        @if ($canEditItems)<td></td>@endif
                    </tr>
                    @continue
                @endif
                @php
                    $item = $outlineRow['line'];
                @endphp
                @if (! $item->lineKind()->isPriced())
                    <tr>
                        <td>{{ $outlineRow['number'] }}</td>
                        <td colspan="{{ $footColspan }}" class="{{ $item->lineKind() === \App\Enums\Billing\DocumentLineKind::Title ? 'font-semibold' : 'italic text-base-content/80 whitespace-pre-line' }}">{{ $item->description }}</td>
                        @if ($canEditItems)
                            <td class="text-right whitespace-nowrap">
                                <x-icon-btn icon="edit" size="xs" tone="ghost" data-entry-modal-trigger :href="route('invoices.items.edit', [$invoice, $item])" :title="__('Bearbeiten')" />
                                <x-action-form :action="route('invoices.items.destroy', [$invoice, $item])" method="DELETE"
                                      :confirm="__('Position wirklich entfernen?')" confirm-icon="delete" confirm-tone="error" :confirm-label="__('Entfernen')">
                                    <x-icon-btn icon="delete" size="xs" tone="error" type="submit" :title="__('Entfernen')" />
                                </x-action-form>
                            </td>
                        @endif
                    </tr>
                    @continue
                @endif
                <tr>
                    <td>{{ $outlineRow['number'] }}</td>
                    <td>{{ $item->description }}@if ($item->article_number_snapshot) <x-status-badge size="xs" title="{{ __('Artikel') }}">{{ $item->article_number_snapshot }}</x-status-badge>@elseif ($item->article) <x-status-badge size="xs" title="{{ __('Artikel') }}">{{ $item->article->number ?: $item->article->name }}</x-status-badge>@endif
                        @if ($item->service_from !== null)<div class="text-xs text-muted">{{ __('invoicing.item.service_period') }}: {{ $item->servicePeriodLabel() }}</div>@endif</td>
                    @if ($showServiceDates)<td data-sort-value="{{ optional($item->service_date)->toDateString() }}">{{ optional($item->service_date)->fdate() ?: '—' }}</td>@endif
                    <td class="text-right" data-sort-value="{{ (float) $item->quantity }}">{{ \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat((float) $item->quantity, ((int) round((float) $item->quantity * 1000)) % 10 !== 0 ? 3 : 2, withThousandsSeparator: true) }} {{ $item->unit }}@if ($item->unit === __('invoicing.unit_hour')) <span class="whitespace-nowrap text-xs text-muted">({{ \App\Support\Formats::duration((int) round((float) $item->quantity * 60), 'clock') }})</span>@endif</td>
                    <td class="text-right" data-sort-value="{{ ($item->unit_price?->toFloat() ?? 0.0) }}">{{ \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat(($item->unit_price?->toFloat() ?? 0.0), ((int) round(($item->unit_price?->toFloat() ?? 0.0) * 10000)) % 100 !== 0 ? 4 : 2, withThousandsSeparator: true) }} {{ $invoice->currency->value }}</td>
                    <td class="text-right" data-sort-value="{{ ($item->amount?->toFloat() ?? 0.0) }}">{{ \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat(($item->amount?->toFloat() ?? 0.0), 2, withThousandsSeparator: true) }} {{ $invoice->currency->value }}</td>
                    @can('update', $invoice)
                        @if ($invoice->status === \App\Enums\Invoicing\InvoiceStatus::Draft)
                            <td class="text-right whitespace-nowrap">
                                @if ($aiSuggestEnabled)
                                    <x-action-form :action="route('ai.suggestions.invoice-item', [$invoice, $item])">
                                        <x-icon-btn icon="auto_awesome" size="xs" tone="info" type="submit" :title="__('ai.suggestion.suggest')" />
                                    </x-action-form>
                                @endif
                                @if ($aiTranslateEnabled)
                                    <x-icon-btn icon="translate" size="xs" tone="ghost"
                                                data-entry-modal-trigger
                                                :href="route('ai.suggestions.invoice-item-translate-form', [$invoice, $item])"
                                                :title="__('ai.suggestion.translate')" />
                                @endif
                                <x-icon-btn icon="edit" size="xs" tone="ghost"
                                            data-entry-modal-trigger
                                            :href="route('invoices.items.edit', [$invoice, $item])"
                                            :title="__('Bearbeiten')" />
                                <x-action-form :action="route('invoices.items.destroy', [$invoice, $item])" method="DELETE"
                                      :confirm="__('Position wirklich entfernen?')"
                                      confirm-icon="delete"
                                      confirm-tone="error"
                                      :confirm-label="__('Entfernen')">
                                    <x-icon-btn icon="delete" size="xs" tone="error" type="submit" :title="__('Entfernen')" />
                                </x-action-form>
                            </td>
                        @endif
                    @endcan
                </tr>
                @if ($item->timeEntries->isNotEmpty())
                    {{-- Quell-Zeiten der Position (MVP-462): Herkunft je Block sichtbar machen. --}}
                    <tr>
                        <td colspan="{{ $footColspan + 2 }}" class="py-1">
                            <details>
                                <summary class="cursor-pointer text-xs text-muted">
                                    {{ trans_choice('invoicing.source_times', $item->timeEntries->count(), ['count' => $item->timeEntries->count()]) }}
                                </summary>
                                <ul class="mt-1 space-y-0.5 pl-4">
                                    @foreach ($item->timeEntries as $sourceEntry)
                                        <li class="flex flex-wrap items-center gap-2 text-xs text-base-content/70">
                                            <span class="whitespace-nowrap">{{ $sourceEntry->date?->format(\App\Support\Formats::date()) ?? '—' }}</span>
                                            <span>{{ $sourceEntry->user->name ?? '—' }}</span>
                                            <span class="max-w-md truncate" title="{{ $sourceEntry->description }}">{{ $sourceEntry->description }}</span>
                                            <x-duration :minutes="$sourceEntry->minutes" class="ml-auto" />
                                        </li>
                                    @endforeach
                                </ul>
                            </details>
                        </td>
                    </tr>
                @endif
                @if ($item->stockDelivery !== null)
                    {{-- Feature 160 (MVP-858): Herkunft der Position — Menge quellengebunden, Preis aus der Auslieferung vorbelegt. --}}
                    <tr>
                        <td colspan="{{ $footColspan + 2 }}" class="py-1 text-xs text-muted">
                            <x-icon name="local_shipping" class="mr-1" />{{ __('invoicing.free.label.source_delivery', ['date' => $item->stockDelivery->delivered_at?->orgTz()->fdate() ?? '—', 'order' => $item->stockDelivery->order?->number ?? '—', 'quantity' => $item->stockDelivery->quantity?->getNumericValue() . ' ' . $item->stockDelivery->unit]) }}
                            @if ($item->stockDelivery->order !== null)
                                @can('view', $item->stockDelivery->order)
                                    · <a href="{{ route('manufacturing-orders.show', $item->stockDelivery->order) }}" class="link">{{ __('invoicing.free.action.open_order') }}</a>
                                @endcan
                            @endif
                        </td>
                    </tr>
                @endif
                @if ($aiDraft && ($aiSuggestions[$item->id] ?? null) !== null)
                    <tr data-ai-suggestion-row>
                        <td colspan="{{ $footColspan + 2 }}">
                            <x-ai-suggestion
                                :original="$aiSuggestions[$item->id]->original"
                                :suggestion="$aiSuggestions[$item->id]->suggestion"
                                :provider="$aiSuggestions[$item->id]->provider"
                                :fallback="$aiSuggestions[$item->id]->fallback_used"
                                :cached="$aiSuggestions[$item->id]->from_cache"
                                :accept-action="route('ai.suggestions.accept', $aiSuggestions[$item->id])"
                                :reject-action="route('ai.suggestions.reject', $aiSuggestions[$item->id])"
                                :capability="$aiSuggestions[$item->id]->capability"
                                :regenerate-action="$aiSuggestions[$item->id]->capability === \App\Services\Ai\Suggestions\ItemTextSuggestionService::CAPABILITY_TRANSLATE ? null : route('ai.suggestions.invoice-item', [$invoice, $item])"
                                field-name="text"
                            />
                        </td>
                    </tr>
                @endif
            @empty
                <x-table.empty icon="receipt_long" :colspan="5" :title="__('Keine Positionen.')" :message="$invoice->status === \App\Enums\Invoicing\InvoiceStatus::Draft ? __('invoicing.free.hint.empty_draft') : null" compact />
            @endforelse
        </x-table>
    </x-card>

    <x-document-texts-card :document="$invoice" :edit-url="route('invoices.texts.form', $invoice)" />

    @include('invoices._retentions', ['invoice' => $invoice])

    {{-- Rechnungsbegründende Unterlagen der E-Rechnung (Feature 196). --}}
    @include('invoices._supporting_documents', ['carrier' => $invoice, 'routePrefix' => 'invoices.supporting-documents'])

    <div class="grid gap-2 text-sm text-base-content/70 sm:grid-cols-3">
        <div>{{ __('Zahlungsziel: :days Tage', ['days' => (int) ($invoice->payment_terms_days ?? 14) ]) }}@if ($invoice->due_on) · {{ __('fällig am :date', ['date' => $invoice->due_on->fdate()]) }}@endif</div>
        @if ($invoice->approved_at)
            <div>{{ __('Freigegeben am :date', ['date' => $invoice->approved_at->fdatetime()]) }}</div>
        @endif
    </div>

    {{-- Zugehörige Belege lokal und im Buchhaltungsprogramm (MVP-1159). --}}
    <x-billing.document-relations :document="$invoice" />

    @include('invoices._inquiries', ['invoice' => $invoice])

    {{-- Zustellnachweis (MVP-168): jeder Versand/Download ist ein eigener Versuch --}}
    @php $dispatches = $invoice->dispatches()->with([])->limit(50)->get(); @endphp
    @if ($dispatches->isNotEmpty())
        <details class="collapse collapse-arrow border border-base-300 bg-base-100">
            <summary class="collapse-title text-sm font-medium">{{ __('Zustellversuche (:count)', ['count' => $dispatches->count()]) }}</summary>
            <div class="collapse-content overflow-x-auto">
                <x-table>
                    <x-slot:head>
                        <tr>
                            <th>{{ __('Zeitpunkt') }}</th>
                            <th>{{ __('Kanal') }}</th>
                            <th>{{ __('Format') }}</th>
                            <th>{{ __('Empfänger') }}</th>
                            <th>{{ __('Status') }}</th>
                            <th>{{ __('SHA-256') }}</th>
                        </tr>
                    </x-slot:head>
                        @foreach ($dispatches as $dispatch)
                            <tr>
                                <td>{{ $dispatch->created_at->fdatetime() }}</td>
                                <td>{{ __('values.' . $dispatch->channel) }}</td>
                                <td>{{ $dispatch->format ?? '—' }}</td>
                                <td class="max-w-xs truncate">{{ $dispatch->recipient ?? '—' }}</td>
                                <td>{{ $dispatch->status->label() }}</td>
                                <td class="font-mono text-xs">{{ $dispatch->sha256 !== null ? substr($dispatch->sha256, 0, 16) . '…' : '—' }}</td>
                            </tr>
                        @endforeach
                </x-table>
            </div>
        </details>
    @endif
</x-page-shell>
@endsection
