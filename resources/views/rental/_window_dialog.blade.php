{{--
  Created on   : Sun Dec 13 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _window_dialog.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html

  Belegungsfenster ohne Akte eintragen (MVP-260). Erwartet: $assets, $kinds, $start
--}}
<x-modal
    :title="__('Belegungsfenster eintragen')"
    :eyebrow="__('Verfügbarkeitskalender')"
    icon="event_busy"
    :action="route('rental.reservations.store')"
    :form-data="['data-entry-form' => '']"
    :submit-label="__('Eintragen')"
>
    <div class="grid gap-3 sm:grid-cols-2">
        <x-select-field name="asset_id" :label="__('Gerät')" required>
            @foreach ($assets as $asset)
                <option value="{{ $asset->sqid }}" @selected(old('asset_id') === $asset->sqid)>{{ $asset->name }}</option>
            @endforeach
        </x-select-field>
        <x-select-field name="kind" :label="__('Art')" required>
            @foreach ($kinds as $kind)
                <option value="{{ $kind->value }}" @selected(old('kind') === $kind->value)>{{ $kind->label() }}</option>
            @endforeach
        </x-select-field>
        <x-input-field name="starts_at" type="datetime-local" :label="__('Beginn')" required
                       :value="old('starts_at', $start->format('Y-m-d\TH:i'))" />
        <x-input-field name="ends_at" type="datetime-local" :label="__('Ende')" required
                       :value="old('ends_at', $start->copy()->addDay()->format('Y-m-d\TH:i'))" />
        <div class="sm:col-span-2">
            <x-input-field name="note" :label="__('Notiz')" maxlength="255" :value="old('note')" />
        </div>
    </div>
</x-modal>
