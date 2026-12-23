{{--
  Created on   : Fri Dec 18 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _message.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}

{{-- Aktionen der Einzelansicht (MVP-2042) im Seitenkopf: je Aktion ein Formular, damit das Überlaufmenü sie einzeln verteilt.
     Jedes sendet den gezeigten Ordner mit; liegt die Nachricht inzwischen anderswo, ändert der Server nichts. Variable: $message. --}}
@php
    $options = app(\App\Services\MailClient\Actions\MailMessageActions::class)->options(auth()->user(), $message->account);
    $action = \App\Enums\MailClient\MailMessageAction::class;
    $entries = array_filter([
        $options->canMarkRead ? [$message->is_read ? $action::Unread : $action::Read, 'bar'] : null,
        $options->canFlag ? [$message->is_flagged ? $action::Unflag : $action::Flag, 'bar'] : null,
        $options->archive !== null && (int) $message->mail_folder_id !== (int) $options->archive->id ? [$action::Archive, 'bar'] : null,
        $options->trash !== null && (int) $message->mail_folder_id !== (int) $options->trash->id ? [$action::Trash, 'danger'] : null,
    ]);
@endphp
@foreach ($entries as [$entry, $placement])
    <x-action-form :action="route('mailclient.messages.action', $message)">
        <input type="hidden" name="folder" value="{{ $message->folder->sqid }}">
        <x-icon-btn :icon="$entry->icon()" :icon-filled="$entry === $action::Flag" size="sm" type="submit" name="action" :value="$entry->value" :placement="$placement" show-label>{{ $entry->label() }}</x-icon-btn>
    </x-action-form>
@endforeach
@if ($options->canMove)
    <x-icon-btn :icon="$action::Move->icon()" size="sm" :href="route('mailclient.messages.move', $message)" data-entry-modal-trigger placement="menu" show-label>{{ $action::Move->label() }}</x-icon-btn>
@endif
