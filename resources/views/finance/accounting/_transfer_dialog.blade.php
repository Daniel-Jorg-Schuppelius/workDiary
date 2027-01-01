{{--
  Created on   : Sat Aug 22 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _transfer_dialog.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html

  Interne Umbuchung zwischen Geldkonten (Feature 125, MVP-681). Bankabhebung
  und Kasseneinzahlung sind ein Geldfluss — der Vorgang erzeugt genau eine
  Buchung, damit der Betrag nicht zweimal im Ergebnis landet. Mit einem Beleg
  geöffnet (Kassenbeleg, Bankumsatz) koppelt der Vorgang ihn an die Buchung;
  er wird dann nicht noch einmal einzeln gebucht.
--}}
<x-modal
    :title="__('accounting.transfer.action.record')"
    icon="swap_horiz"
    :action="route('finance.accounting.inbox.transfer.store')"
    method="POST"
    :submit-label="__('accounting.transfer.action.record_submit')"
>
    @if ($source)
        <input type="hidden" name="source" value="{{ $source['token'] }}">
        <p class="text-sm text-base-content/70">{{ __('accounting.transfer.hint.source', ['document' => $source['label']]) }}</p>
    @endif

    <div class="grid gap-3 sm:grid-cols-2">
        <x-select-field name="from_account" :label="__('accounting.transfer.field.from_account')">
            @foreach ($accounts as $account)
                <option value="{{ $account->sqid }}" @selected(old('from_account', $source['from_account'] ?? null) === $account->sqid)>{{ $account->displayLabel() }}</option>
            @endforeach
        </x-select-field>

        <x-select-field name="to_account" :label="__('accounting.transfer.field.to_account')">
            @foreach ($accounts as $account)
                <option value="{{ $account->sqid }}" @selected(old('to_account', $source['to_account'] ?? null) === $account->sqid)>{{ $account->displayLabel() }}</option>
            @endforeach
        </x-select-field>
    </div>

    @if ($counterparts !== [])
        <x-select-field name="counter_source" :label="__('accounting.transfer.field.counter_source')"
                        :hint="__('accounting.transfer.hint.counter_source')">
            <option value="">{{ __('accounting.transfer.field.counter_source_none') }}</option>
            @foreach ($counterparts as $counterpart)
                <option value="{{ $counterpart['token'] }}" @selected(old('counter_source') === $counterpart['token'])>{{ $counterpart['label'] }}</option>
            @endforeach
        </x-select-field>
    @endif

    <div class="grid gap-3 sm:grid-cols-2">
        <x-input-field name="amount" type="number" step="0.01" min="0.01" required
                       :label="__('accounting.ledger.column.amount')"
                       :value="old('amount', $source['amount'] ?? null)"
                       :readonly="$source !== null" />
        <x-input-field name="booked_on" type="date" required
                       :label="__('accounting.ledger.column.booked_on')"
                       :value="old('booked_on', $source['booked_on'] ?? \App\Support\Tz::today()->toDateString())" />
    </div>

    <x-input-field name="note" type="text" required minlength="3" maxlength="500"
                   :label="__('accounting.ledger.field.note')"
                   :value="old('note', $source['note'] ?? null)"
                   :hint="__('accounting.transfer.hint.note')" />

    <x-accounting.four-eyes-note />
</x-modal>
