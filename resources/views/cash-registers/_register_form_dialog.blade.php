{{--
  Created on   : Fri Jul 17 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _register_form_dialog.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- MVP-414: Kasse anlegen. Variablen: $register (immer null — Kassen sind nach Anlage fix) --}}
<x-modal
    :title="__('Kasse anlegen')"
    :eyebrow="__('Kassenbuch')"
    icon="point_of_sale"
    tone="primary"
    :action="route('cash-registers.store')"
    method="POST"
    :form-data="['data-entry-form' => '']"
    :submit-label="__('Anlegen')">

    <x-form-group :legend="__('Kasse')" icon="point_of_sale" tone="primary">
        <x-input-field name="name" :label="__('Bezeichnung')" required maxlength="120" :value="old('name', '')" />
        <x-input-field name="opening_balance" type="number" :label="__('Anfangsbestand (EUR)')" required min="0" step="0.01" :value="old('opening_balance', '0.00')" />
        <x-input-field name="opened_on" type="date" :label="__('Eröffnet am')" required :value="old('opened_on', \App\Support\Tz::today()->format('Y-m-d'))" />
        <p class="text-xs text-muted">{{ __('Hinweis: Buchungen sind unveränderlich (GoBD) — Korrekturen nur als Storno-Gegenbuchung.') }}</p>
    </x-form-group>

    <x-validation-errors />
</x-modal>
