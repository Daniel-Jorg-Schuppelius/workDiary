{{--
  Created on   : Fri Dec 18 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _toolbar.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Verfassen in der Postfachseite (MVP-2040). Variablen: $account (gewähltes Postfach), $accounts (lesbare Postfächer).
     Ist das gewählte Postfach nur lesbar, verfasst man im ersten bearbeitbaren. --}}
@inject('composeAccess', 'App\Services\MailClient\MailAccountAccess')
@php
    $composeUser = auth()->user();
    $composeAccount = $composeUser?->can('edit', $account)
        ? $account
        : ($composeUser instanceof \App\Models\Platform\User ? $composeAccess->accounts($composeUser, \App\Enums\MailClient\MailRight::Edit)->first() : null);
@endphp
@if ($composeAccount !== null)
    <x-icon-btn icon="edit_square" tone="primary" size="sm" placement="bar" data-entry-modal-trigger
                :href="route('mailclient.drafts.create', ['account' => $composeAccount->sqid])" show-label>{{ __('mailclient_compose.action.compose') }}</x-icon-btn>
    <x-icon-btn icon="drafts" size="sm" placement="menu" :href="route('mailclient.drafts.index')" show-label>{{ __('mailclient_compose.action.drafts') }}</x-icon-btn>
    <x-icon-btn icon="outbox" size="sm" placement="menu" :href="route('mailclient.outbox.index')" show-label>{{ __('mailclient_send.title') }}</x-icon-btn>
    <x-icon-btn icon="article" size="sm" placement="menu" :href="route('mailclient.templates.index')" show-label>{{ __('mailclient_templates.title') }}</x-icon-btn>
@endif
