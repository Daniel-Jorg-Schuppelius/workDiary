{{--
  Created on   : Fri Dec 18 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _message.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Eigene Schnellaktionen an der Nachricht (MVP-2089); jede läuft je Nachricht einmal. Variable: $message. --}}
@php
    /** @var \App\Models\MailClient\MailMessage $message */
    $quickViewer = auth()->user();
    $quickActions = $quickViewer instanceof \App\Models\Platform\User
        ? app(\App\Services\MailClient\Rules\MailRules::class)->quickActionsFor($quickViewer, $message)
        : collect();
@endphp
@foreach ($quickActions as $quickAction)
    <x-action-form :action="route('mailclient.messages.quick-actions.run', [$message, $quickAction])">
        <x-icon-btn icon="bolt" size="sm" type="submit" placement="menu" show-label data-mail-quick-action="{{ $quickAction->sqid }}">{{ $quickAction->name }}</x-icon-btn>
    </x-action-form>
@endforeach
