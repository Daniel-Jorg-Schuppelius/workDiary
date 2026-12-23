{{--
  Created on   : Fri Dec 18 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _message.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Kategorien an der Nachricht ändern (MVP-2088), nur mit Recht „Bearbeiten“. Variable: $message. --}}
@can('update', $message)
    <x-icon-btn icon="label" size="sm" placement="menu" data-entry-modal-trigger data-mail-categories-open
                :href="route('mailclient.messages.categories.edit', $message)" show-label>{{ __('mailclient_organize.action.categories') }}</x-icon-btn>
@endcan
