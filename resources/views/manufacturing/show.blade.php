{{--
  Created on   : Fri Jun 19 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : show.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
@extends('layouts.app')
@section('title', ($order->number ?? __('manufacturing.order.title')) . ' — ' . config('app.name', 'WorkDiary'))
@section('nav-title', __('manufacturing.order.title'))

@php
    /** @var \App\Models\Manufacturing\ManufacturingOrder $order */
    $status = $order->status->value;
    $isOpen = ! $order->status->isTerminal();
    $canConsume = $canManage && in_array($status, ['released', 'in_progress'], true);
    $qty = static fn ($value): string => \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat((string) ($value ?? '0'), 4, withThousandsSeparator: true, trimTrailingZeros: true);
@endphp

@section('content')
<x-page-shell gap="4">
    <x-slot:toolbar>
        <x-page-toolbar :title="$order->article?->name . ($order->variant ? ' — ' . ($order->variant->name ?? $order->variant->option_signature) : '')">
            <x-slot:actions>
                @if ($order->procedureRun)
                    <x-icon-btn placement="menu" icon="checklist" size="sm" :href="route('procedure-runs.show', $order->procedureRun)" show-label>{{ __('manufacturing.order.action.procedure_run') }}</x-icon-btn>
                @endif
                <x-icon-btn icon="picture_as_pdf" size="sm" :href="route('manufacturing-orders.record.pdf', $order)" target="_blank" show-label>{{ __('manufacturing.record.title') }}</x-icon-btn>
                @if ($canManage)
                    @if ($status === 'draft')
                        <form method="POST" action="{{ route('manufacturing-orders.release', $order) }}">@csrf
                            <x-icon-btn placement="bar" icon="check_circle" tone="primary" size="sm" type="submit" show-label>{{ __('manufacturing.order.action.release') }}</x-icon-btn>
                        </form>
                    @endif
                    @if ($status === 'released')
                        <form method="POST" action="{{ route('manufacturing-orders.start', $order) }}">@csrf
                            <x-icon-btn placement="bar" icon="play_arrow" tone="primary" size="sm" type="submit" show-label>{{ __('manufacturing.order.action.start') }}</x-icon-btn>
                        </form>
                    @endif
                    {{-- Abschluss, Warten, Sperren, Wiederaufnahme nur bei erlaubtem Übergang (MVP-1493). --}}
                    @if ($order->status->canTransitionTo(\App\Enums\Manufacturing\ManufacturingOrderStatus::Completed))
                        <x-action-form :action="route('manufacturing-orders.complete', $order)" :confirm="__('manufacturing.order.action.complete_confirm')">
                            <x-icon-btn placement="bar" icon="task_alt" tone="primary" size="sm" type="submit" show-label>{{ __('manufacturing.order.action.complete') }}</x-icon-btn>
                        </x-action-form>
                    @endif
                    @if (in_array($status, ['waiting', 'blocked'], true) && $order->status->canTransitionTo(\App\Enums\Manufacturing\ManufacturingOrderStatus::InProgress))
                        <x-action-form :action="route('manufacturing-orders.resume', $order)">
                            <x-icon-btn placement="bar" icon="play_arrow" tone="primary" size="sm" type="submit" show-label>{{ __('manufacturing.order.action.resume') }}</x-icon-btn>
                        </x-action-form>
                    @endif
                    @if ($order->status->canTransitionTo(\App\Enums\Manufacturing\ManufacturingOrderStatus::Waiting))
                        <x-action-form :action="route('manufacturing-orders.wait', $order)">
                            <x-icon-btn placement="menu" icon="pause_circle" size="sm" type="submit" show-label>{{ __('manufacturing.order.action.wait') }}</x-icon-btn>
                        </x-action-form>
                    @endif
                    @if ($order->status->canTransitionTo(\App\Enums\Manufacturing\ManufacturingOrderStatus::Blocked))
                        <x-action-form :action="route('manufacturing-orders.block', $order)" :confirm="__('manufacturing.order.action.block_confirm')">
                            <x-icon-btn placement="menu" icon="block" size="sm" type="submit" show-label>{{ __('manufacturing.order.action.block') }}</x-icon-btn>
                        </x-action-form>
                    @endif
                    @if (in_array($status, ['released', 'in_progress'], true))
                        <form method="POST" action="{{ route('manufacturing-orders.reserve', $order) }}">@csrf
                            <x-icon-btn icon="inventory" size="sm" type="submit" show-label>{{ __('manufacturing.order.action.reserve') }}</x-icon-btn>
                        </form>
                        {{-- Kommissionierliste aus den aktiven Reservierungen (Feature 048, MVP-706). --}}
                        <x-icon-btn icon="checklist" size="sm" :href="route('inventory.pick-lists.show', ['source' => 'manufacturing-order', 'sqid' => $order->sqid])" show-label>{{ __('inventory.action.pick_list') }}</x-icon-btn>
                    @endif
                    {{-- Belegübergabe an das Buchhaltungsprogramm (MVP-1040). --}}
                    {!! app(\App\Plugins\PluginManager::class)->renderSlot('manufacturing-show.actions', $order) !!}
                    @if ($isOpen)
                        <x-action-form :action="route('manufacturing-orders.cancel', $order)" :confirm="__('manufacturing.order.action.cancel').'?'">
                            <x-icon-btn placement="danger" icon="cancel" tone="error" size="sm" type="submit" :label="__('manufacturing.order.action.cancel')" />
                        </x-action-form>
                    @endif
                @endif
            </x-slot:actions>
        </x-page-toolbar>
    </x-slot:toolbar>

    {{-- Kopfdaten --}}
    <x-card>
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <div class="font-mono text-sm opacity-70">{{ $order->number ?? '—' }}</div>
                <div class="text-sm opacity-70 mt-1">{{ __('manufacturing.order.field.target_qty') }}: <strong>{{ $qty($order->target_qty?->getNumericValue()) }} {{ $order->unit }}</strong>
                    · {{ __('manufacturing.order.field.good') }}: <strong>{{ $qty($order->goodTotal()) }}</strong></div>
            </div>
            <x-status-badge tone="plain">{{ $order->status->label() }}</x-status-badge>
        </div>
    </x-card>

    {{-- Material --}}
    <x-card padding="p-0">
        <h2 class="font-semibold p-4 pb-0">{{ __('manufacturing.order.field.materials') }}</h2>
        <x-table bare>
            <x-slot:head>
                <tr>
                    <th>{{ __('Artikel') }}</th>
                    <th class="text-right">{{ __('manufacturing.order.field.target_qty') }}</th>
                    <th class="text-right">{{ __('inventory.field.reserved') }}</th>
                    <th class="text-right">{{ __('manufacturing.order.field.consumed') }}</th>
                    <th class="text-right">{{ __('manufacturing.order.field.actual_cost') }}</th>
                    @if ($canConsume)
                        <th class="text-right">{{ __('manufacturing.order.action.consume') }}</th>
                    @endif
                </tr>
            </x-slot:head>
            @forelse ($order->materials as $material)
                <tr>
                    <td>{{ $material->name_snapshot }}
                        @if ($installedSerials->has($material->article_id))
                            <div class="text-xs text-muted">{{ __('manufacturing.order.field.installed_serials', ['serials' => $installedSerials->get($material->article_id)->pluck('serial_no')->implode(', ')]) }}</div>
                        @endif
                    </td>
                    <td class="text-right tabular-nums">{{ $qty($material->target_qty) }} {{ $material->unit_snapshot }}</td>
                    <td class="text-right tabular-nums">{{ $qty($material->reserved_qty) }}</td>
                    <td class="text-right tabular-nums">{{ $qty($material->consumed_qty) }}</td>
                    <td class="text-right tabular-nums">{{ \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat(($material->actual_cost?->toFloat() ?? 0.0), 2, withThousandsSeparator: true) }}</td>
                    @if ($canConsume)
                        <td class="text-right">
                            @if (! $material->is_tool && $material->article?->serial_required)
                                <x-button :href="route('manufacturing-orders.materials.consume.form', [$order, $material])" tone="plain" size="xs" data-entry-modal-trigger>{{ __('manufacturing.order.action.consume') }}</x-button>
                            @elseif (! $material->is_tool)
                                <form method="POST" action="{{ route('manufacturing-orders.materials.consume', [$order, $material]) }}" class="inline-flex items-center justify-end gap-1">
                                    @csrf
                                    <input name="quantity" type="number" step="0.0001" min="0.0001" required
                                           class="input input-xs input-bordered w-20" aria-label="{{ __('manufacturing.order.field.quantity') }}">
                                    <x-button type="submit" tone="plain" size="xs">{{ __('manufacturing.order.action.consume') }}</x-button>
                                </form>
                            @endif
                        </td>
                    @endif
                </tr>
            @empty
                <x-table.empty :colspan="$canConsume ? 6 : 5" icon="build" :title="__('manufacturing.order.materials_empty')" />
            @endforelse
        </x-table>
    </x-card>

    {{-- Vollaudit 2026-07 (M20): Fehlmaterial-/Ersatzmaterialprozess (MVP-068). --}}
    @if ($canManage && in_array($status, ['released', 'in_progress'], true))
        <x-card :title="__('Ersatzmaterial')" icon="swap_horiz" :count="$substitutes->count()">
            <form method="POST" action="{{ route('manufacturing-orders.substitutes.request', $order) }}" class="mb-3 flex flex-wrap items-end gap-2">
                @csrf
                <div class="fieldset"><label for="material" class="fieldset-label">{{ __('Materialposition') }}</label>
                    <select id="material" name="material" class="select select-sm select-bordered" required>
                        @foreach ($order->materials->where('is_tool', false) as $material)
                            <option value="{{ $material->sqid }}">{{ $material->name_snapshot }}</option>
                        @endforeach
                    </select></div>
                <div class="fieldset grow"><label for="substitute_article" class="fieldset-label">{{ __('Ersatzartikel') }}</label>
                    <select id="substitute_article" name="substitute_article" class="select select-sm select-bordered w-full" required>
                        @foreach ($substituteArticles as $subArticle)
                            <option value="{{ $subArticle->sqid }}">{{ $subArticle->name }}</option>
                        @endforeach
                    </select></div>
                <div class="fieldset"><label for="quantity" class="fieldset-label">{{ __('manufacturing.order.field.quantity') }}</label>
                    <input id="quantity" name="quantity" type="number" step="0.0001" min="0.0001" required class="input input-sm input-bordered w-24"></div>
                <div class="fieldset grow"><label for="reason" class="fieldset-label">{{ __('Begründung') }}</label>
                    <input id="reason" name="reason" required minlength="5" maxlength="500" class="input input-sm input-bordered w-full"></div>
                <x-button type="submit" tone="plain">{{ __('Ersatz beantragen') }}</x-button>
            </form>

            @if ($substitutes->isNotEmpty())
                <ul class="divide-y divide-base-300 text-sm">
                    @foreach ($substitutes as $substitute)
                        <li class="flex flex-wrap items-center justify-between gap-2 py-2">
                            <span>
                                {{ $substitute->plannedArticle?->name ?? '—' }} → <strong>{{ $substitute->substituteArticle?->name ?? '—' }}</strong>
                                · {{ $substitute->quantity }} · {{ $substitute->reason }}
                            </span>
                            @if ($substitute->status->value === 'requested')
                                <span class="flex items-center gap-1">
                                    <x-action-form :action="route('manufacturing-orders.substitutes.decide', [$order, $substitute])">
                                        <input type="hidden" name="decision" value="approve">
                                        <x-button type="submit" tone="success" size="xs">{{ __('Genehmigen') }}</x-button>
                                    </x-action-form>
                                    <x-action-form :action="route('manufacturing-orders.substitutes.decide', [$order, $substitute])">
                                        <input type="hidden" name="decision" value="reject">
                                        <x-button type="submit" tone="error" size="xs">{{ __('Ablehnen') }}</x-button>
                                    </x-action-form>
                                </span>
                            @else
                                <x-status-badge size="sm" :tone="$substitute->status === \App\Enums\Manufacturing\SubstituteStatus::Approved ? 'success' : 'error'">{{ $substitute->status->label() }}</x-status-badge>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-card>
    @endif

    {{-- Fremdfertigung (E7) --}}
    @if ($canManage && $status === 'draft' && $suppliers->isNotEmpty())
        <x-card>
            <h2 class="font-semibold mb-3">{{ __('manufacturing.order.action.subcontract') }}</h2>
            <form method="POST" action="{{ route('manufacturing-orders.subcontract', $order) }}" class="flex flex-wrap items-end gap-2">
                @csrf
                <div class="fieldset grow"><label for="supplier" class="fieldset-label">{{ __('procurement.field.supplier') }}</label>
                    <select id="supplier" name="supplier" class="select select-sm select-bordered w-full" required>
                        @foreach ($suppliers as $supplier)
                            <option value="{{ $supplier->sqid }}">{{ $supplier->name }}</option>
                        @endforeach
                    </select></div>
                <x-button type="submit" tone="plain">{{ __('manufacturing.order.action.subcontract') }}</x-button>
            </form>
        </x-card>
    @endif

    {{-- Arbeitsplatz / Kapazität (E7) --}}
    @if ($canManage && $isOpen && $workCenters->isNotEmpty())
        <x-card>
            <h2 class="font-semibold mb-3">{{ __('manufacturing.capacity.assign') }}</h2>
            <form method="POST" action="{{ route('manufacturing-orders.work-center', $order) }}" class="flex flex-wrap items-end gap-2">
                @csrf
                <div class="fieldset grow"><label for="work_center" class="fieldset-label">{{ __('manufacturing.capacity.work_center') }}</label>
                    <select id="work_center" name="work_center" class="select select-sm select-bordered w-full" required>
                        @foreach ($workCenters as $wc)
                            <option value="{{ $wc->sqid }}" @selected($order->work_center_id === $wc->id)>{{ $wc->name }}</option>
                        @endforeach
                    </select></div>
                <div class="fieldset"><label for="minutes" class="fieldset-label">{{ __('manufacturing.capacity.minutes') }}</label>
                    <input id="minutes" name="minutes" type="number" min="0" value="{{ $order->planned_minutes ?? 0 }}" class="input input-sm input-bordered w-24"></div>
                <div class="fieldset"><label for="day" class="fieldset-label">{{ __('manufacturing.capacity.day') }}</label>
                    <input id="day" name="day" type="date" value="{{ $order->planned_start?->toDateString() }}" class="input input-sm input-bordered"></div>
                <x-button type="submit" tone="plain">{{ __('manufacturing.capacity.assign') }}</x-button>
            </form>
        </x-card>
    @endif

    {{-- Rückmeldung + Auslieferung --}}
    @if ($canManage && in_array($status, ['in_progress', 'released'], true))
        <div class="grid md:grid-cols-2 gap-4">
            <x-card>
                <h2 class="font-semibold mb-3">{{ __('manufacturing.order.action.report') }}</h2>
                <form method="POST" action="{{ route('manufacturing-orders.report', $order) }}" class="flex flex-wrap items-end gap-2">
                    @csrf
                    <div class="fieldset"><label for="produced_qty" class="fieldset-label">{{ __('manufacturing.order.field.produced') }}</label>
                        <input id="produced_qty" name="produced_qty" type="number" step="0.0001" min="0" value="0" class="input input-sm input-bordered w-24"></div>
                    <div class="fieldset"><label for="good_qty" class="fieldset-label">{{ __('manufacturing.order.field.good') }}</label>
                        <input id="good_qty" name="good_qty" type="number" step="0.0001" min="0" value="0" class="input input-sm input-bordered w-24"></div>
                    <div class="fieldset"><label for="scrap_qty" class="fieldset-label">{{ __('manufacturing.order.field.scrap') }}</label>
                        <input id="scrap_qty" name="scrap_qty" type="number" step="0.0001" min="0" value="0" class="input input-sm input-bordered w-24"></div>
                    <div class="fieldset"><label for="rework_qty" class="fieldset-label">{{ __('manufacturing.order.field.rework') }}</label>
                        <input id="rework_qty" name="rework_qty" type="number" step="0.0001" min="0" value="0" class="input input-sm input-bordered w-24"></div>
                    <x-button type="submit" tone="primary" size="sm">{{ __('manufacturing.order.action.report') }}</x-button>
                </form>
            </x-card>
            <x-card>
                <h2 class="font-semibold mb-3">{{ __('manufacturing.order.action.deliver') }}</h2>
                <x-button :href="route('manufacturing-orders.deliver.form', $order)" tone="plain" data-entry-modal-trigger>{{ __('manufacturing.order.action.deliver') }}</x-button>
            </x-card>
        </div>
    @endif

    {{-- Rückmeldungen --}}
    @if ($order->reports->isNotEmpty())
        <x-card padding="p-0">
            <h2 class="font-semibold p-4 pb-0">{{ __('manufacturing.order.field.reports') }}</h2>
            <x-table bare class="table-sm">
                <x-slot:head>
                    <tr>
                        <th>{{ __('manufacturing.order.field.produced') }}</th>
                        <th>{{ __('manufacturing.order.field.good') }}</th>
                        <th>{{ __('manufacturing.order.field.scrap') }}</th>
                        <th>{{ __('manufacturing.order.field.rework') }}</th>
                        <th>{{ __('Zeitpunkt') }}</th>
                    </tr>
                </x-slot:head>
                @foreach ($order->reports as $report)
                    <tr>
                        <td class="tabular-nums">{{ $qty($report->produced_qty) }}</td>
                        <td class="tabular-nums">{{ $qty($report->good_qty) }}</td>
                        <td class="tabular-nums">{{ $qty($report->scrap_qty) }}</td>
                        <td class="tabular-nums">{{ $qty($report->rework_qty) }}</td>
                        <td>{{ $report->reported_at?->fdatetime() }}</td>
                    </tr>
                @endforeach
            </x-table>
            @if ($quality !== null)
                <div class="flex flex-wrap gap-x-6 gap-y-1 p-4 pt-3 text-sm border-t border-base-200">
                    <div>{{ __('manufacturing.planning.yield') }}: <strong>{{ \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat((float) $quality['yield'] * 100, 1) }} %</strong></div>
                    <div>{{ __('manufacturing.planning.scrap_rate') }}: <strong>{{ \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat((float) $quality['scrap_rate'] * 100, 1) }} %</strong></div>
                    <div>{{ __('manufacturing.planning.rework_rate') }}: <strong>{{ \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat((float) $quality['rework_rate'] * 100, 1) }} %</strong></div>
                </div>
            @endif
        </x-card>
    @endif

    {{-- Auslieferungen (E4/045: Lieferschein ans Buchhaltungsprogramm über Plugin-Slot) --}}
    @if ($order->deliveries->isNotEmpty())
        <x-card padding="p-0">
            <h2 class="font-semibold p-4 pb-0">{{ __('manufacturing.order.field.deliveries') }}</h2>
            <x-table bare class="table-sm">
                <x-slot:head>
                    <tr>
                        <th>{{ __('manufacturing.order.field.article') }}</th>
                        <th class="text-right">{{ __('manufacturing.order.field.quantity') }}</th>
                        <th>{{ __('manufacturing.order.field.facturation_status') }}</th>
                        <th></th>
                    </tr>
                </x-slot:head>
                @foreach ($order->deliveries as $delivery)
                    <tr>
                        <td>{{ $delivery->name_snapshot }}</td>
                        <td class="text-right tabular-nums">{{ $qty($delivery->quantity?->getNumericValue()) }} {{ $delivery->unit }}</td>
                        <td><x-status-badge tone="plain">{{ $delivery->facturation_status->label() }}</x-status-badge>
                            {{-- Feature 160 (MVP-858): lokale Abrechnung — aktive Reservierung oder Historie mit Belegnummer. --}}
                            @foreach ($delivery->invoiceItems->sortByDesc('id')->take(2) as $billedItem)
                                @if ($billedItem->invoice !== null)
                                    <div class="text-xs text-muted">
                                        @can('view', $billedItem->invoice)<a href="{{ route('invoices.show', $billedItem->invoice) }}" class="link">{{ $billedItem->invoice->number }}</a>@else{{ $billedItem->invoice->number }}@endcan
                                        · {{ $billedItem->invoice->status === \App\Enums\Invoicing\InvoiceStatus::Draft ? __('invoicing.free.label.reserved') : $billedItem->invoice->status->label() }}
                                    </div>
                                @endif
                            @endforeach
                        </td>
                        <td class="text-right">
                            <div class="flex flex-wrap items-center justify-end gap-2">
                                {{-- Lieferschein als Beleg (MVP-1163); Versand per E-Mail (Feature 128, MVP-692). --}}
                                @php($deliveryNote = $delivery->deliveryNoteItem?->deliveryNote)
                                @if ($deliveryNote !== null)
                                    <x-button :href="route('delivery-notes.show', $deliveryNote)" tone="ghost" size="xs">{{ __('manufacturing.delivery_note.title') }} {{ $deliveryNote->number }}</x-button>
                                    @if ($deliveryNote->status === \App\Enums\Billing\DeliveryNoteStatus::Delivered)
                                        <x-button :href="route('delivery-notes.pdf', $deliveryNote)" tone="ghost" size="xs" target="_blank">{{ __('PDF') }}</x-button>
                                        <x-button :href="route('delivery-notes.mail.form', $deliveryNote)" tone="ghost"
                                                size="xs" data-entry-modal-trigger>{{ __('Per E-Mail senden') }}</x-button>
                                    @else
                                        <x-status-badge tone="plain">{{ $deliveryNote->status->label() }}</x-status-badge>
                                    @endif
                                @else
                                    <x-button :href="route('manufacturing-orders.deliveries.pdf', [$order, $delivery])" tone="ghost" size="xs"
                                            target="_blank">{{ __('manufacturing.delivery_note.title') }}</x-button>
                                @endif
                                {{-- MVP-1007: Handels- bzw. Proformarechnung für den Export. --}}
                                @if ($canManage && $delivery->customer_id)
                                    <x-button :href="route('manufacturing-orders.deliveries.customs.form', [$order, $delivery])" tone="ghost"
                                            size="xs" data-entry-modal-trigger>{{ __('shipping.customs.action') }}</x-button>
                                @endif
                                {!! app(\App\Plugins\PluginManager::class)->renderSlot('manufacturing-delivery.actions', $delivery) !!}

                                {{-- Packstücke mit Seriennummern (MVP-900) --}}
                                @foreach ($delivery->parcels as $parcel)
                                    <x-status-badge title="{{ $parcel->serials->pluck('serial_no')->implode(', ') }}">
                                        {{ __('shipping.parcel.label', ['no' => $parcel->position, 'of' => $delivery->parcels->count()]) }} · {{ \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat($parcel->weight_grams / 1000, 2) }} kg · {{ __('shipping.parcel.serial_count', ['count' => $parcel->serials->count()]) }}
                                    </x-status-badge>
                                    @if ($canManage && ! $delivery->shipment)
                                        <x-icon-btn icon="edit" size="xs" data-entry-modal-trigger :href="route('manufacturing-orders.deliveries.parcels.edit', [$order, $delivery, $parcel])" :label="__('shipping.parcel.edit', ['no' => $parcel->position])" />
                                        <x-action-form :action="route('manufacturing-orders.deliveries.parcels.destroy', [$order, $delivery, $parcel])" method="DELETE" :confirm="__('shipping.parcel.confirm_delete', ['no' => $parcel->position])" confirm-icon="delete" confirm-tone="error">
                                            <x-icon-btn icon="delete" tone="error" size="xs" type="submit" :label="__('shipping.parcel.delete')" />
                                        </x-action-form>
                                    @endif
                                @endforeach
                                @if ($canManage && ! $delivery->shipment)
                                    <x-icon-btn icon="package_2" size="xs" data-entry-modal-trigger :href="route('manufacturing-orders.deliveries.parcels.create', [$order, $delivery])" show-label>{{ __('shipping.parcel.add') }}</x-icon-btn>
                                @endif

                                {{-- Versandauftrag (Feature 059, Rang 20) --}}
                                @if ($delivery->shipment)
                                    @php($shipment = $delivery->shipment)
                                    <x-status-badge tone="plain" :title="$shipment->last_tracked_at ? __('shipping.last_tracked', ['time' => $shipment->last_tracked_at->fdatetime()]) : null">{{ __('shipping.label_short') }}: {{ $shipment->status->label() }}</x-status-badge>
                                    @if ($shipment->tracking_number)
                                        <span class="text-xs text-muted">{{ strtoupper($shipment->carrier) }}: {{ $shipment->tracking_number }}</span>
                                    @endif
                                    @if ($shipment->labelAttachment())
                                        <x-icon-btn icon="download" size="xs" :href="route('manufacturing-orders.deliveries.shipment.label', [$order, $delivery])" :label="__('shipping.action.download_label')" />
                                    @endif
                                    @if ($canManage && $shipment->tracking_number && ! $shipment->status->isTerminal())
                                        <x-action-form :action="route('manufacturing-orders.deliveries.shipment.track', [$order, $delivery])">
                                            <x-icon-btn icon="sync" size="xs" type="submit" :label="__('shipping.action.track_now')" />
                                        </x-action-form>
                                    @endif
                                    @if ($canManage && $shipment->status->isCancellable())
                                        <x-action-form :action="route('manufacturing-orders.deliveries.shipment.cancel', [$order, $delivery])" :confirm="__('shipping.confirm_cancel')" confirm-icon="cancel" confirm-tone="error">
                                            <x-icon-btn icon="cancel" tone="error" size="xs" type="submit" :label="__('shipping.action.cancel_shipment')" />
                                        </x-action-form>
                                    @endif
                                @elseif ($canManage && $delivery->customer_id && $carriers->isNotEmpty())
                                    <form method="POST" action="{{ route('manufacturing-orders.deliveries.shipment', [$order, $delivery]) }}" class="flex max-w-full flex-wrap items-center justify-end gap-1">@csrf
                                        <select name="carrier" required class="select select-xs select-bordered w-auto max-w-full">
                                            @foreach ($carriers as $carrier)
                                                <option value="{{ $carrier->carrier }}">{{ $carrier->name }}</option>
                                            @endforeach
                                        </select>
                                        @if ($delivery->parcels->isEmpty())
                                        <input type="number" name="weight_grams" value="1000" min="1" step="1"
                                               class="input input-xs input-bordered w-20"
                                               title="{{ __('shipping.field.weight_grams') }}" required>
                                        {{-- Optionale Packstück-Maße (cm) — für UPS/FedEx-Dimensions --}}
                                        <input aria-label="{{ __('Länge in cm') }}" type="number" name="length_cm" min="1" max="400" step="1" placeholder="L"
                                               class="input input-xs input-bordered w-12"
                                               title="{{ __('shipping.field.length_cm') }}">
                                        <input aria-label="{{ __('Breite in cm') }}" type="number" name="width_cm" min="1" max="400" step="1" placeholder="B"
                                               class="input input-xs input-bordered w-12"
                                               title="{{ __('shipping.field.width_cm') }}">
                                        <input aria-label="{{ __('Höhe in cm') }}" type="number" name="height_cm" min="1" max="400" step="1" placeholder="H"
                                               class="input input-xs input-bordered w-12"
                                               title="{{ __('shipping.field.height_cm') }}">
                                        @endif
                                        <x-button type="submit" tone="plain" size="xs">{{ __('shipping.action.create') }}</x-button>
                                    </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforeach
            </x-table>
        </x-card>
        {{-- Versandhistorie der Lieferscheine (MVP-876). --}}
        @php($deliveryNotes = $order->deliveries->map(fn ($delivery) => $delivery->deliveryNoteItem?->deliveryNote)->filter())
        <x-dispatch-history :kinds="[\App\Enums\DocumentDesign\RenderDocumentKind::DeliveryNote]"
                            :ids="$deliveryNotes->map(fn ($note) => (int) $note->id)->values()->all()"
                            :labels="$deliveryNotes->mapWithKeys(fn ($note) => [(int) $note->id => $note->number])->all()" />
    @endif

    {{-- Lieferscheine, Rechnungen und Belege im Buchhaltungsprogramm (MVP-1159). --}}
    <x-billing.document-relations :document="$order" />
</x-page-shell>
@endsection
