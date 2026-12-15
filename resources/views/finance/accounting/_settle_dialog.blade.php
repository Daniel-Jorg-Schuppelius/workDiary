{{--
  Created on   : Fri Aug 21 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _settle_dialog.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html

  Manueller Ausgleich (Feature 125, MVP-674) — nur für Fälle ohne Geldfluss:
  Skonto, Einbehalt, Ausbuchung. Zahlungen kommen aus dem Zahlungsabgleich.
--}}
<x-modal
    :title="__('accounting.open_items.action.settle')"
    :eyebrow="$item->document_reference"
    icon="playlist_add_check"
    :action="route('finance.accounting.open-items.settle', $item)"
    method="POST"
    :submit-label="__('Speichern')"
>
    <p class="text-sm text-base-content/70">
        {{ __('accounting.open_items.settle_hint', ['open' => ($item->open_amount?->format() ?? '—') . ($item->isForeignCurrency() ? ' (' . $item->document_open_amount?->format() . ')' : '')]) }}
    </p>

    @if ($item->isForeignCurrency())
        <p class="text-xs text-muted">{{ __('accounting.open_items.exchange_settle_hint', ['currency' => $item->currency->value]) }}</p>
    @endif

    <p class="text-xs text-muted">
        @php($rateList = implode(' / ', array_map(fn (string $rate): string => \CommonToolkit\Helper\Data\NumberHelper::toGermanFormat((float) $rate, 0) . ' %', $taxRates ?? [])))
        {{ match (true) {
            ($selfAssessed ?? false) => __('accounting.open_items.self_assessed_hint', ['rates' => $rateList]),
            ($taxRates ?? []) !== [] => __('accounting.open_items.tax_hint', ['rates' => $rateList]),
            default => __('accounting.open_items.no_tax_hint'),
        } }}
    </p>

    @if (($taxRates ?? []) !== [] && ! ($selfAssessed ?? false))
        {{-- Uneinbringlichkeit: Die Voranmeldung nennt die Minderung zusätzlich (MVP-2030). --}}
        <p class="text-xs text-muted">
            {{ $item->direction === \App\Enums\Finance\OpenItemDirection::Receivable ? __('accounting.open_items.write_off_receivable_hint') : __('accounting.open_items.write_off_payable_hint') }}
        </p>
    @endif
    @if ($blocksDunning ?? false)
        <p class="text-xs text-muted">{{ __('accounting.open_items.write_off_dunning_hint') }}</p>
    @endif

    <x-accounting.four-eyes-note :text="__('accounting.open_items.four_eyes_hint')" />

    @foreach ($missingCounterAccounts ?? [] as $kindValue => $number)
        <div class="alert bg-warning/10 border-warning/30 text-sm" role="note">
            <x-icon name="warning" />
            <span>{{ __('accounting.open_items.error.counter_account_missing', ['kind' => \App\Enums\Finance\SettlementKind::from($kindValue)->label(), 'account' => $number]) }}</span>
        </div>
    @endforeach

    <x-select-field name="kind" :label="__('accounting.open_items.column.kind')">
        @foreach ($kinds as $kind)
            <option value="{{ $kind->value }}" @selected(old('kind') === $kind->value)>{{ $kind->label() }}</option>
        @endforeach
    </x-select-field>

    <x-input-field name="amount" type="number" step="0.01" min="0.01" required
                   :label="__('accounting.ledger.column.amount')"
                   :value="old('amount', '')" />

    <x-input-field name="note" type="text" maxlength="191"
                   :label="__('accounting.ledger.field.note')"
                   :value="old('note', '')" />
</x-modal>
