{{--
  Created on   : Fri Jun 19 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : show.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
@extends('layouts.app')
@section('title', $order->number . ' — ' . config('app.name', 'WorkDiary'))
@section('nav-title', __('procurement.title'))

@php
    /** @var \App\Models\Procurement\PurchaseOrder $order */
    $status = $order->status->value;
    $isOpen = ! $order->status->isTerminal();
    $qty = static fn ($value): string => \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat((string) ($value ?? '0'), 4, withThousandsSeparator: true, trimTrailingZeros: true);
@endphp

@section('content')
<x-page-shell gap="4">
    <x-slot:toolbar>
        <x-page-toolbar :title="$order->supplier?->name" :subtitle="$order->number"
                        :badge="$order->status->label()" badge-tone="ghost">
            <span class="text-sm text-base-content/70">{{ __('procurement.field.warehouse') }}: <strong>{{ $order->warehouse?->name }}</strong></span>
            @if ($credentialStatus !== null)
                <a href="{{ route('suppliers.credentials.index') }}" class="inline-flex items-center gap-1 text-sm" title="{{ __('procurement.credentials.hint') }}">
                    <x-status-badge :tone="$credentialStatus->tone()" size="sm">{{ __('procurement.credentials.badge', ['status' => $credentialStatus->label()]) }}</x-status-badge>
                </a>
            @endif
            @if ($canManage)
                <x-slot:actions>
                    <x-button tone="ghost" icon="picture_as_pdf" :href="route('purchase-orders.pdf', $order)" target="_blank">{{ __('procurement.action.export_pdf') }}</x-button>
                    {{-- Feature 128 (MVP-692): Bestellung per E-Mail an den Lieferanten. --}}
                    <x-icon-btn icon="mail" tone="ghost" size="sm"
                                data-entry-modal-trigger
                                :href="route('purchase-orders.mail.form', $order)"
                                show-label>{{ __('Per E-Mail senden') }}</x-icon-btn>
                    @if ($status !== 'draft')
                        <x-action-menu icon="download" :label="__('Export')">
                            <x-button tone="ghost" icon="download" :href="route('purchase-orders.order-xml', $order)">{{ __('procurement.action.export_xbestellung') }}</x-button>
                            <x-button tone="ghost" icon="download" :href="route('purchase-orders.order-xml', ['purchaseOrder' => $order, 'format' => 'orderx'])">{{ __('procurement.action.export_orderx') }}</x-button>
                            <x-button tone="ghost" icon="download" :href="route('purchase-orders.order-xml', ['purchaseOrder' => $order, 'format' => 'opentrans'])">{{ __('procurement.action.export_opentrans') }}</x-button>
                            <x-button tone="ghost" icon="download" :href="route('purchase-orders.order-xml', ['purchaseOrder' => $order, 'format' => 'gaeb'])">{{ __('procurement.action.export_gaeb') }}</x-button>
                            <x-button tone="ghost" icon="download" :href="route('purchase-orders.order-xml', ['purchaseOrder' => $order, 'format' => 'ugl'])">{{ __('procurement.action.export_ugl') }}</x-button>
                        </x-action-menu>
                    @endif
                    @if ($status === 'draft')
                        {{-- Preisanfrage an den Händler; sein Angebot (X94) setzt die Preise des Entwurfs (MVP-1300). --}}
                        <x-button tone="ghost" icon="request_quote" :href="route('purchase-orders.order-xml', ['purchaseOrder' => $order, 'format' => 'x93'])">{{ __('procurement.action.export_gaeb_inquiry') }}</x-button>
                        <x-action-form :action="route('purchase-orders.submit', $order)">
                            <x-icon-btn icon="check_circle" tone="primary" size="sm" type="submit" placement="bar" show-label>{{ __('procurement.action.submit') }}</x-icon-btn>
                        </x-action-form>
                    @endif
                    @if ($isOpen)
                        <x-action-form :action="route('purchase-orders.cancel', $order)" :confirm="__('procurement.action.cancel').'?'">
                            <x-icon-btn placement="danger" icon="cancel" tone="error" size="sm" type="submit" :label="__('procurement.action.cancel')" />
                        </x-action-form>
                    @endif
                </x-slot:actions>
            @endif
        </x-page-toolbar>
    </x-slot:toolbar>

    {{-- Position hinzufügen --}}
    @if ($canManage && $status === 'draft')
        <x-card>
            <h2 class="font-semibold mb-3">{{ __('procurement.action.add_line') }}</h2>
            <form method="POST" action="{{ route('purchase-orders.lines.add', $order) }}" class="flex flex-wrap items-end gap-2">
                @csrf
                <div class="fieldset grow"><label for="article" class="fieldset-label">{{ __('procurement.field.article') }}</label>
                    <select id="article" name="article" class="select select-sm select-bordered w-full" required>
                        @foreach ($articles as $article)
                            <option value="{{ $article->sqid }}">{{ $article->name }}</option>
                        @endforeach
                    </select></div>
                <div class="fieldset"><label for="qty" class="fieldset-label">{{ __('procurement.field.qty') }}</label>
                    <input id="qty" name="qty" type="number" step="0.0001" min="0.0001" value="1" class="input input-sm input-bordered w-24"></div>
                {{-- Bestelleinheit (MVP-1584): Menge und Preis gelten je gewählter Einheit; der Wareneingang rechnet in die Basiseinheit um. --}}
                @if ($articles->contains(fn ($a) => $a->units->isNotEmpty()))
                    <div class="fieldset"><label for="line-unit" class="fieldset-label">{{ __('procurement.field.unit') }}</label>
                        <select id="line-unit" name="unit" class="select select-sm select-bordered" data-depends-on="article" data-depends-autoselect="off">
                            <option value="">{{ __('inventory.field.unit_base') }}</option>
                            @foreach ($articles as $article)
                                @foreach ($article->units as $unit)
                                    <option value="{{ $unit->code }}" data-parent="{{ $article->sqid }}">{{ __('inventory.field.unit_option', [
                                        'unit' => $unit->label ?: $unit->code,
                                        'factor' => \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat((string) $unit->factor_to_base, 4, trimTrailingZeros: true),
                                        'base' => $article->base_unit,
                                    ]) }}</option>
                                @endforeach
                            @endforeach
                        </select></div>
                @endif
                <div class="fieldset"><label for="unit_price" class="fieldset-label">{{ __('procurement.field.unit_price') }}</label>
                    <input id="unit_price" name="unit_price" type="number" step="0.0001" min="0" class="input input-sm input-bordered w-28"></div>
                <div class="fieldset grow"><label for="note" class="fieldset-label">{{ __('procurement.field.line_note') }}</label>
                    <input id="note" name="note" maxlength="500" class="input input-sm input-bordered w-full"></div>
                <x-button type="submit" tone="primary" size="sm">{{ __('procurement.action.add_line') }}</x-button>
            </form>
            <form method="POST" action="{{ route('purchase-orders.conditions', $order) }}" class="flex flex-wrap items-end gap-2 mt-3 pt-3 border-t border-base-300">
                @csrf
                <div class="fieldset"><label for="freight_cost" class="fieldset-label">{{ __('procurement.field.freight_cost') }}</label>
                    <input id="freight_cost" name="freight_cost" type="number" step="0.01" min="0" value="{{ $order->freight_cost !== null ? rtrim(rtrim(number_format(($order->freight_cost?->toFloat() ?? 0.0), 2, '.', ''), '0'), '.') : '' }}" class="input input-sm input-bordered w-32"></div>
                <x-button type="submit" tone="ghost" size="sm">{{ __('procurement.action.save_conditions') }}</x-button>
            </form>
        </x-card>
    @endif

    @if ($canManage && $status === 'draft' && $order->lines->isNotEmpty())
        <x-card>
            <form method="POST" action="{{ route('purchase-orders.confirmation.import', $order) }}" enctype="multipart/form-data" class="flex flex-wrap items-end gap-2">
                @csrf
                <div class="fieldset grow">
                    <label for="offer_xml" class="fieldset-label">{{ __('procurement.offer.import') }}</label>
                    <input id="offer_xml" name="confirmation_xml" type="file" accept=".x94,.xml,application/xml,text/xml" required class="file-input file-input-sm file-input-bordered">
                </div>
                <x-button type="submit" tone="secondary" size="sm">{{ __('procurement.offer.import_submit') }}</x-button>
            </form>
            <p class="text-xs text-muted mt-2">{{ __('procurement.offer.hint') }}</p>
        </x-card>
    @endif

    {{-- Positionen --}}
    <x-card padding="p-0">
        <x-table bare>
            <x-slot:head>
                <tr>
                    <th>{{ __('procurement.field.article') }}</th>
                    <th class="text-right">{{ __('procurement.field.ordered_qty') }}</th>
                    <th class="text-right">{{ __('procurement.field.received_qty') }}</th>
                    @if ($order->supplier_confirmed_at !== null)
                        <th>{{ __('procurement.confirmation.column') }}</th>
                    @endif
                    @if ($canManage && in_array($status, ['ordered', 'partially_received'], true))
                        <th class="text-right">{{ __('procurement.action.receive') }}</th>
                    @endif
                </tr>
            </x-slot:head>
            @forelse ($order->lines as $line)
                <tr>
                    <td>
                        {{ $line->description }}
                        @if (trim((string) $line->note) !== '')<div class="text-xs opacity-60">{{ $line->note }}</div>@endif
                    </td>
                    <td class="text-right tabular-nums">{{ $qty($line->ordered_qty?->getNumericValue()) }} {{ $line->unit }}</td>
                    <td class="text-right tabular-nums">{{ $qty($line->received_qty?->getNumericValue()) }} {{ $line->unit }}</td>
                    {{-- Auftragsbestätigung (MVP-964): bestätigte Werte, Abweichung markiert --}}
                    @if ($order->supplier_confirmed_at !== null)
                        <td class="text-sm">
                            @if ($line->confirmed_qty !== null)
                                @php($qtyDiffers = abs((float) $line->confirmed_qty - ($line->ordered_qty?->getValue()->toFloat() ?? 0.0)) > 0.00005)
                                <span class="{{ $qtyDiffers ? 'text-warning font-medium' : '' }}">{{ \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat((float) $line->confirmed_qty, 4, trimTrailingZeros: true) }}</span>
                                @if ($line->confirmed_unit_price !== null) · {{ \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat((float) $line->confirmed_unit_price, 2, withThousandsSeparator: true) }}@endif
                                @if ($line->confirmed_delivery_on !== null) · {{ $line->confirmed_delivery_on->fdate() }}@endif
                            @else
                                <span class="text-muted">—</span>
                            @endif
                        </td>
                    @endif
                    @if ($canManage && in_array($status, ['ordered', 'partially_received'], true))
                        <td class="text-right">
                            <form method="POST" action="{{ route('purchase-orders.receive', $order) }}" class="flex flex-wrap items-center justify-end gap-1">
                                @csrf
                                <input type="hidden" name="line" value="{{ $line->sqid }}">
                                @php($lineArticle = $line->variant?->article)
                                {{-- Vollaudit 2026-07 (M19): Pflichterfassung Charge/Serie/MHD (E2). --}}
                                @if ($lineArticle?->batch_required || $lineArticle?->shelf_life_required)
                                    <input aria-label="{{ __('inventory.lot.lot_no') }}" name="lot_no" required placeholder="{{ __('inventory.lot.lot_no') }}" class="input input-xs input-bordered w-24">
                                    <input name="best_before" type="date" aria-label="{{ __('inventory.lot.best_before') }}" title="{{ __('inventory.lot.best_before') }}" class="input input-xs input-bordered w-32" @required($lineArticle?->shelf_life_required)>
                                @endif
                                @if ($lineArticle?->serial_required)
                                    <input aria-label="{{ __('inventory.serial.field.serial_no') }}" name="serial_no" required placeholder="{{ __('inventory.serial.field.serial_no') }}" class="input input-xs input-bordered w-24">
                                @endif
                                {{-- Kurs am Eingang (MVP-1887): nur bei Bestellwährung ungleich Buchwährung, Monatskurs vorbelegt. --}}
                                @if (isset($conversions[$line->id]))
                                    @php($rateLabel = __('inventory.field.exchange_rate_for', ['from' => $line->currency->value, 'to' => $conversions[$line->id]['book']->value]))
                                    <input aria-label="{{ $rateLabel }}" title="{{ $rateLabel }}" name="exchange_rate" type="text" inputmode="decimal" autocomplete="off" maxlength="20"
                                           value="{{ $conversions[$line->id]['rate'] !== null ? \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat($conversions[$line->id]['rate']->getValue(), 6, trimTrailingZeros: true) : '' }}"
                                           placeholder="{{ $rateLabel }}" required class="input input-xs input-bordered w-36">
                                @endif
                                <input aria-label="{{ __('procurement.field.qty') }}" name="qty" type="number" step="0.0001" min="0.0001" value="{{ $lineArticle?->serial_required ? 1 : $line->openQty() }}" class="input input-xs input-bordered w-20">
                                <span class="text-xs text-muted">{{ $line->unit }}</span>
                                <x-button type="submit" tone="plain" size="xs">{{ __('procurement.action.receive') }}</x-button>
                            </form>
                        </td>
                    @endif
                </tr>
            @empty
                <x-table.empty :colspan="$canManage && in_array($status, ['ordered', 'partially_received'], true) ? 4 : 3"
                               icon="local_shipping" :title="__('procurement.lines_empty')" />
            @endforelse
        </x-table>
    </x-card>

    {{-- Lieferavis / ASN (E4) --}}
    @if (in_array($status, ['ordered', 'partially_received'], true))
        @if ($status !== 'draft')
            <x-card>
                <h2 class="font-semibold mb-3">{{ __('procurement.reconcile.title') }}</h2>
                <p class="text-sm opacity-60 mb-2">{{ __('procurement.reconcile.hint') }}</p>
                <form method="POST" action="{{ route('purchase-orders.reconcile-invoice', $order) }}" enctype="multipart/form-data" class="flex flex-wrap items-end gap-2">
                    @csrf
                    <div class="fieldset grow">
                        <label for="invoice_ugl" class="fieldset-label">{{ __('procurement.reconcile.upload') }}</label>
                        <input id="invoice_ugl" name="invoice_ugl" type="file" accept=".ugl,text/plain" required class="file-input file-input-sm file-input-bordered">
                    </div>
                    <x-button type="submit" tone="secondary" size="sm">{{ __('procurement.reconcile.submit') }}</x-button>
                </form>
            </x-card>
        @endif

        {{-- Inline- statt Block-Form: paart sonst mit der Inline-Form oben (lazy Raw-Block-Regex). --}}
        @php($openLines = $order->lines->filter(fn ($l) => bccomp($l->openQty(), '0', 4) > 0))
        @if ($canManage && $openLines->isNotEmpty())
            <x-card>
                <h2 class="font-semibold mb-3">{{ __('procurement.advice.announce') }}</h2>
                @if ($canImportAdvice)
                    <form method="POST" action="{{ route('purchase-orders.confirmation.import', $order) }}" enctype="multipart/form-data" class="flex flex-wrap items-end gap-2 mb-3">
                        @csrf
                        <div class="fieldset grow">
                            <label for="confirmation_xml" class="fieldset-label">{{ __('procurement.confirmation.import') }}@if ($order->supplier_confirmed_at !== null) <span class="text-xs text-muted">({{ __('procurement.confirmation.received', ['date' => $order->supplier_confirmed_at->orgTz()->isoFormat('L'), 'ref' => $order->supplier_order_ref ?? '—']) }})</span>@endif</label>
                            <input id="confirmation_xml" name="confirmation_xml" type="file" accept=".xml,.x94,.x97,application/xml,text/xml" required class="file-input file-input-sm file-input-bordered">
                        </div>
                        <x-button type="submit" tone="secondary" size="sm">{{ __('procurement.confirmation.import_submit') }}</x-button>
                    </form>
                    <form method="POST" action="{{ route('purchase-orders.advices.import', $order) }}" enctype="multipart/form-data" class="flex flex-wrap items-end gap-2 mb-3">
                        @csrf
                        <div class="fieldset grow">
                            <label for="advice_xml" class="fieldset-label">{{ __('procurement.advice.import') }}</label>
                            <input id="advice_xml" name="advice_xml" type="file" accept=".xml,application/xml,text/xml" required class="file-input file-input-sm file-input-bordered">
                        </div>
                        <x-button type="submit" tone="secondary" size="sm">{{ __('procurement.advice.import_submit') }}</x-button>
                    </form>
                @endif
                <form method="POST" action="{{ route('purchase-orders.advices.announce', $order) }}" class="flex flex-col gap-2">
                    @csrf
                    <div class="flex flex-wrap gap-2">
                        <div class="fieldset"><label for="reference" class="fieldset-label">{{ __('procurement.advice.reference') }}</label>
                            <input id="reference" name="reference" maxlength="128" class="input input-sm input-bordered"></div>
                        <div class="fieldset"><label for="expected_at" class="fieldset-label">{{ __('procurement.field.expected_at') }}</label>
                            <input id="expected_at" name="expected_at" type="date" class="input input-sm input-bordered"></div>
                    </div>
                    <x-table bare>
                        <x-slot:head>
                            <tr>
                                <th>{{ __('procurement.field.article') }}</th>
                                <th class="text-right">{{ __('procurement.ui.open') }}</th>
                                <th class="text-right">{{ __('procurement.advice.announced_qty') }}</th>
                            </tr>
                        </x-slot:head>
                        @foreach ($openLines as $line)
                            <tr>
                                <td>{{ $line->description }}</td>
                                <td class="text-right tabular-nums">{{ $qty($line->openQty()) }}</td>
                                <td class="text-right"><input name="qty[{{ $line->sqid }}]" type="number" step="0.0001" min="0" value="{{ $line->openQty() }}" class="input input-xs input-bordered w-24 text-right"></td>
                            </tr>
                        @endforeach
                    </x-table>
                    <x-button type="submit" tone="primary" size="sm" class="self-start">{{ __('procurement.advice.announce') }}</x-button>
                </form>
            </x-card>
        @endif

        @if ($order->advices->isNotEmpty())
            <x-card padding="p-0">
                <h2 class="font-semibold p-4 pb-0">{{ __('procurement.advice.title') }}</h2>
                <x-table bare>
                    <x-slot:head>
                        <tr>
                            <th>{{ __('procurement.advice.reference') }}</th>
                            <th>{{ __('procurement.field.expected_at') }}</th>
                            <th>{{ __('Status') }}</th>
                            @if ($canManage)<th></th>@endif
                        </tr>
                    </x-slot:head>
                    @foreach ($order->advices as $advice)
                        <tr>
                            <td>{{ $advice->reference ?? '—' }}</td>
                            <td>{{ $advice->expected_at?->fdate() ?? '—' }}</td>
                            <td><x-status-badge>{{ $advice->status->label() }}</x-status-badge></td>
                            @if ($canManage)
                                <td class="text-right">
                                    @if ($advice->status->isOpen())
                                        <form method="POST" action="{{ route('purchase-orders.advices.receive', $advice) }}" class="inline">@csrf
                                            {{-- Kurs am Eingang aus dem Avis (MVP-1908): je Währungspaar, Monatskurs vorbelegt. --}}
                                            @foreach ($adviceRates[$advice->id] ?? [] as $pair => $field)
                                                @php($rateLabel = __('inventory.field.exchange_rate_for', ['from' => $field['from']->value, 'to' => $field['to']->value]))
                                                <input aria-label="{{ $rateLabel }}" title="{{ $rateLabel }}" name="exchange_rate[{{ $pair }}]" type="text" inputmode="decimal" autocomplete="off" maxlength="20"
                                                       value="{{ $field['rate'] !== null ? \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat($field['rate']->getValue(), 6, trimTrailingZeros: true) : '' }}"
                                                       placeholder="{{ $rateLabel }}" required class="input input-xs input-bordered w-36">
                                            @endforeach
                                            <x-button type="submit" tone="primary" size="xs">{{ __('procurement.advice.receive') }}</x-button>
                                        </form>
                                        <form method="POST" action="{{ route('purchase-orders.advices.cancel', $advice) }}" class="inline">@csrf
                                            <x-button type="submit" tone="plain" size="xs">{{ __('procurement.action.cancel') }}</x-button>
                                        </form>
                                    @endif
                                </td>
                            @endif
                        </tr>
                    @endforeach
                </x-table>
            </x-card>
        @endif
    @endif

    {{-- Versandhistorie der Bestellung (MVP-876). --}}
    <x-dispatch-history :kinds="[\App\Enums\DocumentDesign\RenderDocumentKind::PurchaseOrder]" :ids="[(int) $order->id]" />
</x-page-shell>
@endsection
