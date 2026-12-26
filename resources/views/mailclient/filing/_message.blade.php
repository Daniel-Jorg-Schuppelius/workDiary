{{--
  Created on   : Fri Dec 18 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _message.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Übernahme in die Fachakte (MVP-2044): öffnet den Dialog „Zuordnen“. Nur mit Recht, Notizen anzulegen. Variable: $message. --}}
@can('create', \App\Models\Communication\CommunicationNote::class)
    <x-icon-btn icon="drive_file_move" size="sm" placement="bar" data-entry-modal-trigger data-mail-filing-open
                :href="route('mailclient.messages.filing.create', $message)" show-label>{{ __('mailclient_filing.action.open') }}</x-icon-btn>
@endcan
