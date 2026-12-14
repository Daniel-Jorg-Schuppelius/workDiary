{{--
  Created on   : Mon May 25 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _item_form_dialog.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Variablen: $invoice (Invoice), $item (InvoiceItem|null) --}}
@php
    $isEdit = $item->exists ?? false;
    $action = $isEdit
        ? route('invoices.items.update', [$invoice, $item])
        : route('invoices.items.store', $invoice);
    $method = $isEdit ? 'PUT' : 'POST';
    $title = $isEdit ? __('Position bearbeiten') : __('Position hinzufügen');
    // MVP-1054: Titel und Text fragen nur Bezeichnung und Position ab.
    $lineKind = $item->lineKind();
@endphp
@if (! $lineKind->isPriced())
<x-modal
    :title="$lineKind->label()"
    :eyebrow="$invoice->number"
    :icon="$lineKind === \App\Enums\Billing\DocumentLineKind::Title ? 'title' : 'notes'"
    tone="primary"
    :action="$action"
    :method="$method"
    :submit-label="__('Speichern')"
    size="md">
    <input type="hidden" name="line_kind" value="{{ $lineKind->value }}">
    <x-form-group :legend="$lineKind->label()" icon="receipt_long" tone="primary" cols="2">
        @if ($lineKind === \App\Enums\Billing\DocumentLineKind::Title)
            <x-input-field name="description" :label="__('invoicing.line_kind.title')" required maxlength="1000" span="2" :value="old('description', $item->description ?? '')" />
        @else
            <x-text-block-select for="description" :options="$textBlocks ?? []" span="2" />
            <x-textarea-field name="description" :label="__('invoicing.line_kind.text')" required rows="4" maxlength="1000" span="2"
                              data-prefill-from="text_block_for_description" data-prefill-key="text">{{ old('description', $item->description ?? '') }}</x-textarea-field>
        @endif
        <x-input-field name="position" type="number" :label="__('Position')" min="0" step="1" :value="old('position', (string) ($item->position ?? ''))" :hint="__('invoicing.line_kind.position_hint')" />
    </x-form-group>
    <x-validation-errors />
</x-modal>
@else
<x-modal
    :title="$title"
    :eyebrow="$invoice->number"
    icon="add"
    tone="primary"
    :action="$action"
    :method="$method"
    :submit-label="__('Speichern')"
    size="md">

    <x-form-group :legend="__('Position')" icon="receipt_long" tone="primary" cols="2">
        <x-article-picker :articles="$articles ?? collect()" :selected="$item->article_id ?? null" :selected-variant="$item->article_variant_id ?? null" :currency="$invoice->currency->value" />
        <p class="md:col-span-2 text-xs text-muted">{{ __('invoicing.free.hint.no_stock_movement') }}</p>
        {{-- Kupferzuschlag zum Tagespreis als eigene Position (MVP-804) — nur beim Anlegen. --}}
        @unless ($item->exists)
            <x-checkbox-field name="add_copper_surcharge" span="2" :checked="(bool) old('add_copper_surcharge', true)"
                              :label="__('Kupferzuschlag (Tagespreis) als eigene Position anfügen')"
                              :hint="__('Nur bei Artikeln mit Kupfergewicht und -basis und einer gepflegten DEL-Notierung; sonst entsteht keine Position.')" />
        @endunless
        <x-text-block-select for="description" :options="$textBlocks ?? []" span="2" />
        <x-input-field name="description" :label="__('Beschreibung')" required maxlength="1000" span="2" :value="old('description', $item->description ?? '')"
                       data-prefill-from="text_block_for_description" data-prefill-key="text" />
        <x-input-field name="service_date" type="date" :label="__('Leistungsdatum')" :value="old('service_date', optional($item->service_date ?? null)->format('Y-m-d'))" :hint="__('Bei mehreren Tagen Pflicht je Position.')" />
        {{-- Leistungszeitraum (Feature 152): optional, eigene Zeile unter der Position. --}}
        <x-date-range layout="split" form-control grid-class="contents" size=""
                      from-name="service_from" to-name="service_to" type="date"
                      :from="old('service_from', optional($item->service_from ?? null)->toDateString())"
                      :to="old('service_to', optional($item->service_to ?? null)->toDateString())"
                      :from-label="__('invoicing.item.service_from')" :to-label="__('invoicing.item.service_to')"
                      :from-error="$errors->first('service_from')" :to-error="$errors->first('service_to')" />
        <x-input-field name="quantity" type="number" :label="__('Menge')" required min="0" step="0.01" :value="old('quantity', (string) ($item->quantity ?? '1.00'))" />
        <x-input-field name="unit" :label="__('Einheit')" maxlength="32" :value="old('unit', $item->unit ?? __('invoicing.unit_hour'))" />
        <x-input-field name="unit_price" :label="__('Einzelpreis') . ' (' . $invoice->currency->value . ')'" type="number" required min="0" step="0.01" :value="old('unit_price', ($item->unit_price?->getAmount() ?? ''))" :hint="__('invoicing.free.hint.price_required')" />
        <x-input-field name="position" type="number" :label="__('Position')" min="0" step="1" :value="old('position', (string) ($item->position ?? ''))" />
        {{-- MVP-416: Positionsrabatt — Prozent ODER Betrag, nie beides. --}}
        <x-input-field name="discount_percent" type="number" :label="__('Rabatt %')" min="0" max="100" step="0.01" :value="old('discount_percent', $item->discount_percent?->getNumericValue() ?? '')" :hint="__('Prozent oder Betrag — nicht beides.')" />
        <x-input-field name="discount_amount" type="number" :label="__('Rabatt (Betrag)')" min="0" step="0.01" :value="old('discount_amount', $item->discount_amount?->getAmount() ?? '')" />
        {{-- MVP-1623: Kategorien ohne Steuer setzen 0 % (Binder data-prefill-from, Server ZeroesRateOfUntaxedCategory). --}}
        <x-input-field name="tax_rate" type="number" :label="__('USt-Satz % (leer = Kopfsatz)')" min="0" max="99.99" step="0.01" :value="old('tax_rate', $item->tax_rate?->getNumericValue() ?? '')"
                       data-prefill-from="tax_category" data-prefill-key="rate" data-prefill-on-load />
        <x-select-field name="tax_category" :label="__('Steuerkategorie (EN 16931)')" :hint="__('invoicing.item.tax_category_hint')">
            <option value="">{{ __('— automatisch —') }}</option>
            @foreach (['S' => 'S — Standard', 'AE' => 'AE — Reverse Charge', 'Z' => 'Z — Nullsatz', 'E' => 'E — befreit', 'G' => 'G — Export', 'K' => 'K — ig. Lieferung', 'O' => 'O — nicht steuerbar'] as $code => $label)
                <option value="{{ $code }}" @selected(old('tax_category', $item->tax_category ?? '') === $code) @if ($code !== 'S') data-prefill-rate="0" @endif>{{ $label }}</option>
            @endforeach
        </x-select-field>
        @if ($invoice->is_labour_cost_disclosed ?? \App\Models\Invoicing\Invoice::labourCostDisclosureRule($invoice->organization) !== \App\Enums\Invoicing\LabourCostDisclosure::Off)
            <x-input-field name="labour_share_percent" type="number" :label="__('invoicing.labour_costs.share')" min="0" max="100" step="0.01"
                           :value="old('labour_share_percent', $item->labour_share_percent?->getNumericValue() ?? '')" :hint="__('invoicing.labour_costs.share_hint')" />
        @endif
    </x-form-group>
</x-modal>
@endif
