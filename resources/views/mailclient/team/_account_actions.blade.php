{{--
  Created on   : Fri Dec 18 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _account_actions.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Kontenliste: Weg zu den Mitgliedern eines gemeinsamen Postfachs (MVP-2043). Steht im Verwalten-Block der Zeile;
     die Seite prüft das Recht selbst. Variable: $account. --}}
@unless ($account->isPersonal())
    <x-icon-btn icon="group" size="xs" :href="route('mailclient.accounts.members.index', $account)" :label="__('mailclient_team.members.action.open')" />
@endunless
