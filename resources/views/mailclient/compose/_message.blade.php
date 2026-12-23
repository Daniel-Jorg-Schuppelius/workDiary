{{--
  Created on   : Fri Dec 18 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _message.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Antworten und Weiterleiten an der Nachricht (MVP-2040); legt nur einen Entwurf an, gesendet wird in MVP-2041. Variable: $message. --}}
@can('edit', $message->account)
    <x-icon-btn icon="reply" size="sm" placement="bar" data-entry-modal-trigger
                :href="route('mailclient.drafts.respond', ['message' => $message, 'mode' => 'reply'])" show-label>{{ __('mailclient_compose.action.reply') }}</x-icon-btn>
    <x-icon-btn icon="reply_all" size="sm" placement="bar" data-entry-modal-trigger
                :href="route('mailclient.drafts.respond', ['message' => $message, 'mode' => 'reply_all'])" show-label>{{ __('mailclient_compose.action.reply_all') }}</x-icon-btn>
    <x-icon-btn icon="forward" size="sm" placement="bar" data-entry-modal-trigger
                :href="route('mailclient.drafts.respond', ['message' => $message, 'mode' => 'forward'])" show-label>{{ __('mailclient_compose.action.forward') }}</x-icon-btn>
@endcan
