{{--
  Created on   : Fri Dec 18 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _list_head.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Spalte „Zuständig“ der Postfachliste (MVP-2043); erscheint mit _list_cell und nur im gemeinsamen Postfach. Variable: $account. --}}
@if (isset($account) && ! $account->isPersonal())
    <x-table.th class="max-lg:hidden">{{ __('mailclient_team.list.column') }}</x-table.th>
@endif
