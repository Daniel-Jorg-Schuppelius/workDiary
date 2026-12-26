{{--
  Created on   : Fri Dec 18 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _toolbar.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- ⋯-Menü der Postfachseite: Regeln, Abwesenheit, Vertretungen (MVP-2089). Die Zielseiten prüfen das Recht selbst.
     Variable: $account. --}}
<x-icon-btn icon="rule" size="sm" placement="menu" :href="route('mailclient.accounts.rules.index', $account)" show-label>{{ __('mailclient_rules.nav.rules') }}</x-icon-btn>
<x-icon-btn icon="event_busy" size="sm" placement="menu" :href="route('mailclient.accounts.autoreply.show', $account)" show-label>{{ __('mailclient_rules.nav.autoreply') }}</x-icon-btn>
<x-icon-btn icon="supervisor_account" size="sm" placement="menu" :href="route('mailclient.delegations.index')" show-label>{{ __('mailclient_rules.nav.delegations') }}</x-icon-btn>
