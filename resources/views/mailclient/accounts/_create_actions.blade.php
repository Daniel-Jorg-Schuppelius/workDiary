{{--
  Created on   : Thu Dec 17 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _create_actions.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}

{{-- Anlegen-Knöpfe der Kontenliste (MVP-2035). Variablen: $kinds (Art → Anbieter-Schlüssel → Bezeichnung). Ein Anbieter: direkter Knopf, mehrere: Menü. --}}
@foreach ($kinds as $kind => $options)
    @php($tone = $kind === \App\Enums\MailClient\MailAccountKind::Personal->value ? 'primary' : 'ghost')
    @if (count($options) === 1)
        <x-icon-btn icon="add" :tone="$tone" size="sm" data-entry-modal-trigger
                    :href="route('mailclient.accounts.create', ['kind' => $kind, 'provider' => array_key_first($options)])"
                    show-label>{{ __('mailclient_accounts.action.connect_' . $kind) }}</x-icon-btn>
    @else
        <x-action-menu icon="add" :tone="$tone" :label="__('mailclient_accounts.action.connect_' . $kind)">
            @foreach ($options as $provider => $label)
                <x-icon-btn icon="mail" size="sm" data-entry-modal-trigger
                            :href="route('mailclient.accounts.create', ['kind' => $kind, 'provider' => $provider])"
                            show-label>{{ $label }}</x-icon-btn>
            @endforeach
        </x-action-menu>
    @endif
@endforeach
