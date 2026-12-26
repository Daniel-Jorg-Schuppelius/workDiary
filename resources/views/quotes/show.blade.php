{{--
  Created on   : Sat Jul 11 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : show.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
@extends('layouts.app')

@section('title', __('Angebot :nr', ['nr' => $quote->number]))
@section('nav-title', $quote->number)

@section('content')
<x-page-shell>
    @if (session('acceptance_url'))
        <div role="status" class="alert alert-info">
            <x-icon name="link" />
            <div class="min-w-0">
                <div class="font-bold">{{ __('Annahme-Link für den Kunden (wird nur EINMAL angezeigt):') }}</div>
                <div class="break-all font-mono text-xs">{{ session('acceptance_url') }}</div>
                <div class="text-xs">{{ __('Nur der Hash ist gespeichert — Link jetzt kopieren und mit dem Angebot versenden.') }}</div>
            </div>
        </div>
    @endif

    @if ($numberIssuer !== null)
        <div role="status" class="alert alert-info text-sm">
            <x-icon name="tag" />
            {{ __('numbering.issue.quote_pending', ['program' => $numberIssuer]) }}
        </div>
    @endif

    @if ($quote->isExpired())
        <div role="alert" class="alert alert-warning text-sm">
            <x-icon name="timer_off" />
            {{ __('Die Bindefrist (:date) ist abgelaufen.', ['date' => optional($quote->valid_until)->fdate()]) }}
        </div>
    @endif

    <x-slot:toolbar>
        <x-page-toolbar :title="__('Angebot') . ' ' . $quote->number . ' · V' . $quote->version" :badge="$quote->status->label()" badge-tone="outline">
            <div class="text-sm text-base-content/70">{{ $quote->customer->name }}</div>
            @if ($quote->valid_until)
                <div class="text-sm text-base-content/70">{{ __('Bindefrist: :date', ['date' => $quote->valid_until->fdate()]) }}</div>
            @endif
            @if ($quote->viewed_at !== null)
                <div class="text-sm text-base-content/70">{{ __('quotes.viewed', ['date' => $quote->viewed_at->fdatetime()]) }}</div>
            @endif
            @if ($quote->invoiced_externally_at !== null)
                <div class="text-sm text-base-content/70">{{ $quote->external_invoice_number !== null
                    ? __('quotes.external_invoice.marked_with_number', ['date' => $quote->invoiced_externally_at->orgTz()->fdate(), 'number' => $quote->external_invoice_number])
                    : __('quotes.external_invoice.marked_on', ['date' => $quote->invoiced_externally_at->orgTz()->fdate()]) }}</div>
            @endif
            <x-slot:actions>
                {{-- MVP-650: Angebots-PDF + Auftragsbestätigung (Design-Pipeline). --}}
                <x-icon-btn icon="picture_as_pdf" tone="ghost" size="sm"
                            :href="route('quotes.pdf', $quote)"
                            show-label>{{ __('PDF') }}</x-icon-btn>
                {{-- Feature 128 (MVP-692): PDF-Mailversand — getrennt vom Annahme-Token-Flow („Versenden"). --}}
                @if ($quote->status !== \App\Enums\Sales\QuoteStatus::Draft)
                    <x-icon-btn icon="mail" tone="ghost" size="sm"
                                data-entry-modal-trigger
                                :href="route('quotes.mail.form', $quote)"
                                show-label>{{ __('Per E-Mail senden') }}</x-icon-btn>
                @endif
                {{-- Auftragsbestätigung als eigener Beleg (Phase 145, MVP-1162). --}}
                @if ($quote->status->isWon())
                    @if ($orderConfirmation !== null)
                        <x-icon-btn icon="assignment_turned_in" size="sm"
                                    :href="route('order-confirmations.show', $orderConfirmation)"
                                    show-label>{{ __('quotes.order_confirmation.open', ['number' => $orderConfirmation->number]) }}</x-icon-btn>
                    @else
                        @can('convert', $quote)
                            <x-action-form :action="route('quotes.order-confirmation.store', $quote)">
                                <x-icon-btn icon="assignment_turned_in" size="sm" type="submit" show-label>{{ __('quotes.order_confirmation.create') }}</x-icon-btn>
                            </x-action-form>
                        @endcan
                    @endif
                @endif
                @can('approve', $quote)
                    <x-action-form :action="route('quotes.approve', $quote)">
                        <x-icon-btn icon="verified" tone="info" size="sm" type="submit" show-label>{{ __('Freigeben') }}</x-icon-btn>
                    </x-action-form>
                @endcan
                @can('send', $quote)
                    <x-action-form :action="route('quotes.send', $quote)"
                          :confirm="__('Angebot als versendet markieren? Danach sind Änderungen nur noch als neue Version möglich.')"
                          confirm-icon="send"
                          confirm-tone="primary"
                          :confirm-label="__('Versenden')">
                        <x-icon-btn icon="send" tone="primary" size="sm" type="submit" placement="bar" show-label>{{ __('Versenden') }}</x-icon-btn>
                    </x-action-form>
                @endcan
                @if ($quote->status->isVersionable())
                    @can('decide', $quote)
                        <x-action-form :action="route('quotes.new-version', $quote)">
                            <x-icon-btn icon="difference" tone="info" size="sm" type="submit" placement="menu" show-label>{{ __('Neue Version') }}</x-icon-btn>
                        </x-action-form>
                    @endcan
                @endif
                @can('convert', $quote)
                    @if ($localInvoicing)
                        <x-action-form :action="route('quotes.convert', $quote)"
                              :confirm="__('Angenommene Positionen in eine Entwurfsrechnung überführen?')"
                              confirm-icon="receipt_long"
                              confirm-tone="primary"
                              :confirm-label="__('Überführen')">
                            <x-icon-btn icon="receipt_long" tone="primary" size="sm" type="submit" placement="bar" show-label>{{ __('In Rechnung überführen') }}</x-icon-btn>
                        </x-action-form>
                    @endif
                    {{-- MVP-1124: abgerechnet im Buchhaltungsprogramm — nur ohne lokale Rechnung. --}}
                    @if ($quote->invoiced_externally_at !== null)
                        <x-action-form :action="route('quotes.external-invoice.destroy', $quote)" method="DELETE"
                              :confirm="__('quotes.external_invoice.unmark_confirm')"
                              confirm-icon="undo"
                              confirm-tone="primary"
                              :confirm-label="__('quotes.external_invoice.unmark')">
                            <x-icon-btn icon="undo" tone="ghost" size="sm" type="submit" placement="menu" show-label>{{ __('quotes.external_invoice.unmark') }}</x-icon-btn>
                        </x-action-form>
                    @elseif ($invoices->doesntContain(fn ($invoice) => $invoice->status !== \App\Enums\Invoicing\InvoiceStatus::Cancelled))
                        <x-icon-btn icon="task_alt" tone="ghost" size="sm" placement="menu"
                                    data-entry-modal-trigger
                                    :href="route('quotes.external-invoice.form', $quote)"
                                    show-label>{{ __('quotes.external_invoice.action') }}</x-icon-btn>
                    @endif
                @endcan
                @can('delete', $quote)
                    <x-action-form :action="route('quotes.destroy', $quote)" method="DELETE"
                          :confirm="__('Angebots-Entwurf wirklich löschen?')"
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
    <x-party-notices :subject="$quote" />

    @include('customer-intakes._origin', ['subject' => $quote])

    @if ($previousVersion !== null || $newerVersions->isNotEmpty() || $invoices->isNotEmpty())
        <div class="flex flex-wrap gap-4 text-sm text-base-content/70">
            @if ($previousVersion !== null)
                <span>{{ __('Vorherige Version:') }} <a class="link" href="{{ route('quotes.show', $previousVersion) }}">V{{ $previousVersion->version }}</a></span>
            @endif
            @foreach ($newerVersions as $newer)
                <span>{{ __('Neuere Version:') }} <a class="link" href="{{ route('quotes.show', $newer) }}">V{{ $newer->version }} ({{ $newer->status->label() }})</a></span>
            @endforeach
            @foreach ($invoices as $inv)
                <span>{{ __('Rechnung:') }} <a class="link" href="{{ route('invoices.show', $inv) }}">{{ $inv->number }}</a></span>
            @endforeach
        </div>
    @endif

    {{-- KI-Leistungstexte (Feature 084, MVP-405): Vorschläge nur im Entwurf. --}}
    @php
        $aiViewData = app(\App\Services\Ai\Contracts\SuggestionView::class);
        $aiDraft = $quote->status === \App\Enums\Sales\QuoteStatus::Draft && auth()->user()?->can('update', $quote);
        $aiSuggestEnabled = $aiDraft && $aiViewData->capabilityUsable(\App\Services\Ai\Contracts\ItemTextSuggester::CAPABILITY_QUOTE_ITEM);
        $aiSuggestions = $aiSuggestEnabled
            ? $aiViewData->openSuggestionsFor((new \App\Models\Sales\QuoteItem)->getMorphClass(), $quote->items, \App\Services\Ai\Contracts\ItemTextSuggester::CAPABILITY_QUOTE_ITEM)
            : collect();
        $aiColspan = 7 + ($quote->decided_at !== null ? 1 : 0);
        // Belegsprache-Übersetzung (Feature 148, MVP-732): nur wenn die
        // Belegsprache des Kunden von der Organisationssprache abweicht.
        $aiTranslateEnabled = $aiDraft
            && $aiViewData->capabilityUsable(\App\Services\Ai\Suggestions\DocumentTranslationSuggestionService::CAPABILITY)
            && \App\Services\Ai\Suggestions\DocumentTranslationSuggestionService::isTranslatable($quote);
        $aiTranslations = $aiTranslateEnabled
            ? $aiViewData->openSuggestionsFor((new \App\Models\Sales\QuoteItem)->getMorphClass(), $quote->items, \App\Services\Ai\Suggestions\DocumentTranslationSuggestionService::CAPABILITY)
            : collect();
        $aiTermsSuggestion = $aiTranslateEnabled
            ? $aiViewData->openSuggestionsFor((new \App\Models\Sales\Quote)->getMorphClass(), collect([$quote]), \App\Services\Ai\Suggestions\DocumentTranslationSuggestionService::CAPABILITY)->get($quote->id)
            : null;
    @endphp
    @include('ai._learn_prompt')

    {{-- Belegpositionen werden an der Tabelle angelegt, nicht im Seitenkopf (MVP-968). --}}
    <x-card :title="__('Positionen')" padding="p-0">
        @can('update', $quote)
            <x-slot:actions>
                <x-action-menu icon="add" tone="primary" :label="__('Hinzufügen')">
                    <x-icon-btn icon="add" size="sm" data-entry-modal-trigger
                                :href="route('quotes.items.create', $quote)"
                                show-label>{{ __('Position hinzufügen') }}</x-icon-btn>
                    {{-- MVP-1054: Gliederung und Wahlpositionen --}}
                    <x-icon-btn icon="alt_route" size="sm" data-entry-modal-trigger
                                :href="route('quotes.items.create', [$quote, 'kind' => 'alternative'])"
                                show-label>{{ __('invoicing.line_kind.add_alternative') }}</x-icon-btn>
                    <x-icon-btn icon="title" size="sm" data-entry-modal-trigger
                                :href="route('quotes.items.create', [$quote, 'kind' => 'title'])"
                                show-label>{{ __('invoicing.line_kind.add_title') }}</x-icon-btn>
                    <x-icon-btn icon="notes" size="sm" data-entry-modal-trigger
                                :href="route('quotes.items.create', [$quote, 'kind' => 'text'])"
                                show-label>{{ __('invoicing.line_kind.add_text') }}</x-icon-btn>
                    @if ($quote->status === \App\Enums\Sales\QuoteStatus::Draft)
                        {{-- MVP-1055: Zuschlag verteilen --}}
                        <x-icon-btn icon="percent" size="sm" data-entry-modal-trigger
                                    :href="route('quotes.markup.form', $quote)"
                                    show-label>{{ __('article.calculation.markup_title') }}</x-icon-btn>
                    @endif
                </x-action-menu>
            </x-slot:actions>
        @endcan
        <x-table bare>
            <x-slot:head>
                <tr>
                    <th>#</th>
                    <th>{{ __('Beschreibung') }}</th>
                    <th class="text-right">{{ __('Menge') }}</th>
                    <th class="text-right">{{ __('Einzelpreis') }}</th>
                    <th class="text-right">{{ __('USt %') }}</th>
                    <th>{{ __('Art') }}</th>
                    @if ($quote->decided_at !== null)<th>{{ __('Annahme') }}</th>@endif
                    @can('update', $quote)<th class="text-right">{{ __('Aktionen') }}</th>@endcan
                </tr>
            </x-slot:head>
            <x-slot:foot>
                <tr><td colspan="4" class="text-right">{{ __('Zwischensumme') }}</td><td class="text-right" colspan="3">{{ \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat(($quote->subtotal?->toFloat() ?? 0.0), 2, withThousandsSeparator: true) }} EUR</td></tr>
                <tr><td colspan="4" class="text-right">{{ __('USt.') }}</td><td class="text-right" colspan="3">{{ \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat(($quote->tax_amount?->toFloat() ?? 0.0), 2, withThousandsSeparator: true) }} EUR</td></tr>
                <tr><td colspan="4" class="text-right font-bold">{{ __('Gesamt') }}</td><td class="text-right font-bold" colspan="3">{{ \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat(($quote->total?->toFloat() ?? 0.0), 2, withThousandsSeparator: true) }} EUR</td></tr>
                @php
                    $labourCosts = $quote->disclosedLabourCosts();
                    // MVP-1055: Deckungsbeitrag nur intern.
                    $contribution = $quote->contribution();
                @endphp
                @if ($contribution !== null)
                    @can('update', $quote)
                        <tr><td colspan="7" class="text-right text-xs text-muted">
                            {{ __('article.calculation.contribution', [
                                'cost' => \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat($contribution['cost']->toFloat(), 2, withThousandsSeparator: true),
                                'margin' => \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat($contribution['margin']->toFloat(), 2, withThousandsSeparator: true),
                                'ratio' => $contribution['ratio'] === null ? '—' : \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat($contribution['ratio'], 1),
                                'lines' => $contribution['lines'],
                            ]) }}
                        </td></tr>
                    @endcan
                @endif
                @if ($labourCosts !== null)
                    <tr><td colspan="7" class="text-right text-xs text-muted">
                        {{ __('invoicing.labour_costs.pdf_line_quote', [
                            'gross' => \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat($labourCosts['gross']->toFloat(), 2, withThousandsSeparator: true),
                            'tax' => \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat($labourCosts['tax']->toFloat(), 2, withThousandsSeparator: true),
                            'currency' => 'EUR',
                        ]) }}@if ($labourCosts['undetermined'] > 0) — {{ trans_choice('invoicing.labour_costs.undetermined', $labourCosts['undetermined'], ['count' => $labourCosts['undetermined']]) }}@endif
                    </td></tr>
                @endif
            </x-slot:foot>
            @php
                // MVP-1054: Gliederung; Titelsummen zählen wie die Angebotssumme.
                $decidedCols = $quote->decided_at !== null ? 1 : 0;
            @endphp
            @forelse (\App\Services\Billing\DocumentOutline::rows($quote->items, fn ($line): bool => $line->countsInTotal()) as $outlineRow)
                @if ($outlineRow['type'] === 'subtotal')
                    <tr class="bg-base-200/40">
                        <td></td>
                        <td colspan="{{ 5 + $decidedCols }}" class="text-right text-sm">{{ __('invoicing.line_kind.subtotal', ['number' => $outlineRow['number'], 'title' => $outlineRow['title']->description]) }}: <span class="font-semibold">{{ \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat($outlineRow['amount']->toFloat(), 2, withThousandsSeparator: true) }} EUR</span></td>
                        @can('update', $quote)<td></td>@endcan
                    </tr>
                    @continue
                @endif
                @php
                    $item = $outlineRow['line'];
                    $kind = $item->lineKind();
                @endphp
                <tr>
                    <td>{{ $outlineRow['number'] }}</td>
                    @if (! $kind->isPriced())
                        <td colspan="{{ 5 + $decidedCols }}" class="{{ $kind === \App\Enums\Billing\DocumentLineKind::Title ? 'font-semibold' : 'italic text-base-content/80 whitespace-pre-line' }}">{{ $item->description }}</td>
                    @else
                    <td>{{ $item->description }}@if ($item->article) <x-status-badge size="xs" title="{{ __('Artikel') }}">{{ $item->article->number ?: $item->article->name }}</x-status-badge>@endif</td>
                    <td class="text-right">{{ \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat((float) $item->quantity, 2, withThousandsSeparator: true) }} {{ $item->unit }}</td>
                    <td class="text-right">{{ \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat(($item->unit_price?->toFloat() ?? 0.0), 2, withThousandsSeparator: true) }} EUR</td>
                    <td class="text-right">{{ $item->tax_rate !== null ? rtrim(rtrim($item->tax_rate?->getNumericValue() ?? '0', '0'), '.') : '—' }}</td>
                    <td>{{ $kind === \App\Enums\Billing\DocumentLineKind::Alternative ? $kind->label() : ($item->optional ? __('Option') : __('Pflicht')) }}</td>
                    @if ($quote->decided_at !== null)
                        <td>{{ $item->accepted === null ? '—' : ($item->accepted ? __('angenommen') : __('nicht angenommen')) }}</td>
                    @endif
                    @endif
                    @can('update', $quote)
                        <td class="text-right whitespace-nowrap">
                            @if ($aiSuggestEnabled)
                                <x-action-form :action="route('ai.suggestions.quote-item', [$quote, $item])">
                                    <x-icon-btn icon="auto_awesome" size="xs" tone="info" type="submit" :title="__('ai.suggestion.suggest')" />
                                </x-action-form>
                            @endif
                            @if ($aiTranslateEnabled)
                                <x-action-form :action="route('ai.assist.quote-item-translate', [$quote, $item])">
                                    <x-icon-btn icon="translate" size="xs" tone="info" type="submit" :title="__('ai.assist.translate_document')" />
                                </x-action-form>
                            @endif
                            <x-icon-btn icon="edit" size="xs" tone="ghost"
                                        data-entry-modal-trigger
                                        :href="route('quotes.items.edit', [$quote, $item])"
                                        :title="__('Bearbeiten')" />
                            <x-action-form :action="route('quotes.items.destroy', [$quote, $item])" method="DELETE"
                                  :confirm="__('Position wirklich entfernen?')"
                                  confirm-icon="delete"
                                  confirm-tone="error"
                                  :confirm-label="__('Entfernen')">
                                <x-icon-btn icon="delete" size="xs" tone="error" type="submit" :title="__('Entfernen')" />
                            </x-action-form>
                        </td>
                    @endcan
                </tr>
                @if ($aiDraft && ($aiSuggestions[$item->id] ?? null) !== null)
                    <tr data-ai-suggestion-row>
                        <td colspan="{{ $aiColspan }}">
                            <x-ai-suggestion
                                :original="$aiSuggestions[$item->id]->original"
                                :suggestion="$aiSuggestions[$item->id]->suggestion"
                                :provider="$aiSuggestions[$item->id]->provider"
                                :fallback="$aiSuggestions[$item->id]->fallback_used"
                                :cached="$aiSuggestions[$item->id]->from_cache"
                                :accept-action="route('ai.suggestions.accept', $aiSuggestions[$item->id])"
                                :reject-action="route('ai.suggestions.reject', $aiSuggestions[$item->id])"
                                :capability="$aiSuggestions[$item->id]->capability"
                                :regenerate-action="route('ai.suggestions.quote-item', [$quote, $item])"
                                field-name="text"
                            />
                        </td>
                    </tr>
                @endif
                @if ($aiDraft && ($aiTranslations[$item->id] ?? null) !== null)
                    <tr data-ai-translation-row>
                        <td colspan="{{ $aiColspan }}">
                            <x-ai-suggestion
                                :original="$aiTranslations[$item->id]->original"
                                :suggestion="$aiTranslations[$item->id]->suggestion"
                                :provider="$aiTranslations[$item->id]->provider"
                                :fallback="$aiTranslations[$item->id]->fallback_used"
                                :cached="$aiTranslations[$item->id]->from_cache"
                                :instruction="$aiTranslations[$item->id]->instructionLabel()"
                                :accept-action="route('ai.assist.accept', $aiTranslations[$item->id])"
                                :reject-action="route('ai.assist.reject', $aiTranslations[$item->id])"
                                :capability="$aiTranslations[$item->id]->capability"
                                :regenerate-action="route('ai.assist.quote-item-translate', [$quote, $item])"
                                field-name="text"
                            />
                        </td>
                    </tr>
                @endif
            @empty
                <x-table.empty icon="request_quote" :colspan="6" :title="__('Keine Positionen.')" compact />
            @endforelse
        </x-table>
    </x-card>

    {{-- Einleitung und Schluss (Feature 186); die Bedingungen stehen mit der KI-Übersetzung darunter. --}}
    <x-document-texts-card :document="$quote" :edit-url="route('quotes.texts.form', $quote)" :except="[\App\Enums\Invoicing\TextBlockSlot::Terms]" />

    @if ($quote->terms)
        <x-card :title="__('Bedingungen / Leistungsumfang')">
            @if ($aiTranslateEnabled)
                <x-slot:actions>
                    <x-action-form :action="route('ai.assist.quote-terms-translate', $quote)">
                        <x-icon-btn icon="translate" size="xs" tone="info" type="submit" show-label
                                    :title="__('ai.assist.translate_terms')">{{ __('ai.assist.translate_terms') }}</x-icon-btn>
                    </x-action-form>
                </x-slot:actions>
            @endif
            <p class="whitespace-pre-line text-sm">{{ $quote->documentText(\App\Enums\Invoicing\TextBlockSlot::Terms) }}</p>
            @if ($aiTermsSuggestion !== null)
                @include('ai._insight', [
                    'suggestion' => $aiTermsSuggestion,
                    'acceptAction' => route('ai.assist.accept', $aiTermsSuggestion),
                    'regenerateAction' => route('ai.assist.quote-terms-translate', $quote),
                    'showOriginal' => true,
                ])
            @endif
        </x-card>
    @endif

    {{-- Interne Entscheidung dokumentieren (MVP-170): Annahme/Teilannahme/Ablehnung ohne Portal --}}
    @if ($quote->status === \App\Enums\Sales\QuoteStatus::Sent)
        @can('decide', $quote)
            <x-card :title="__('Entscheidung dokumentieren (telefonisch/schriftlich erhalten)')">
                <form method="POST" action="{{ route('quotes.decide', $quote) }}" class="space-y-3">
                    @csrf
                    @include('quotes._decision_items')
                    <input aria-label="{{ __('Grund (bei Ablehnung)') }}" name="reason" maxlength="1000" class="input input-sm input-bordered w-full" placeholder="{{ __('Grund (bei Ablehnung)') }}">
                    <div class="flex gap-2">
                        <x-button type="submit" name="decision" value="accept">{{ __('Annahme dokumentieren') }}</x-button>
                        <x-button type="submit" tone="outline" name="decision" value="reject">{{ __('Ablehnung dokumentieren') }}</x-button>
                    </div>
                    <p class="text-xs text-muted">{{ __('Die Auswahl der Positionen bestimmt Voll- oder Teilannahme; der Stand wird eingefroren (kein Rückfluss).') }}</p>
                </form>
            </x-card>
        @endcan
    @endif

    @if ($quote->decided_at !== null)
        <div class="text-sm text-base-content/70">{{ __('Entschieden am :date.', ['date' => $quote->decided_at->fdatetime()]) }}</div>
        @php $signature = $quote->decision_snapshot['signature'] ?? null; @endphp
        @if (is_array($signature))
            <div class="text-sm text-base-content/70">
                {{ ($signature['name'] ?? null) !== null ? __('quotes.signature.signed_by', ['name' => $signature['name']]) : __('quotes.signature.signed') }}
                @if (($signature['attachment_id'] ?? null) !== null && ($signatureFile = $quote->attachments->firstWhere('id', $signature['attachment_id'])) !== null)
                    · <a href="{{ \Illuminate\Support\Facades\URL::signedRoute('attachments.download', $signatureFile) }}" class="link link-hover" target="_blank">{{ __('quotes.signature.show') }}</a>
                @endif
            </div>
        @endif
    @endif

    {{-- Zugehörige Belege lokal und im Buchhaltungsprogramm (MVP-1159). --}}
    <x-billing.document-relations :document="$quote" />

    {{-- Versandhistorie von Angebot und Auftragsbestätigung (MVP-876). --}}
    {{-- AB-Versände vor Phase 145 hängen an der Angebots-ID; eine spätere AB mit derselben ID zeigt ihre eigenen. --}}
    <x-dispatch-history :kinds="[\App\Enums\DocumentDesign\RenderDocumentKind::Quote, \App\Enums\DocumentDesign\RenderDocumentKind::OrderConfirmation]" :ids="[(int) $quote->id]"
                        :before="[\App\Enums\DocumentDesign\RenderDocumentKind::OrderConfirmation->value => \App\Models\Sales\OrderConfirmation::query()->whereKey($quote->id)->value('created_at')]" />
</x-page-shell>
@endsection
