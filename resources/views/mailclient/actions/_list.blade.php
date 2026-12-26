{{--
  Created on   : Fri Dec 18 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _list.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}

{{-- Auswahlaktionen der Postfachliste (MVP-2042). Steht in [data-bulk-form]; die gewählten Sqids spiegelt
     bulk-selection.js als ids[] in dieses Formular. Der Ordner steht im Pfad, damit der Server eine veraltete
     Ansicht erkennt. Variablen: $account, $folder, $folders. --}}
@if ($folder !== null)
    @php
        $options = app(\App\Services\MailClient\Actions\MailMessageActions::class)->options(auth()->user(), $account);
        $action = \App\Enums\MailClient\MailMessageAction::class;
        $buttons = array_filter([
            $options->canMarkRead ? $action::Read : null,
            $options->canMarkRead ? $action::Unread : null,
            $options->canFlag ? $action::Flag : null,
            $options->canFlag ? $action::Unflag : null,
            $options->archive !== null && ! $folder->is($options->archive) ? $action::Archive : null,
            $options->trash !== null && ! $folder->is($options->trash) ? $action::Trash : null,
        ]);
    @endphp
    <form method="POST" action="{{ route('mailclient.actions.bulk', $folder) }}" data-bulk-ids-form class="contents">
        @csrf
        <x-bulk-toolbar :label="__('mailclient_actions.bulk.selected')" icon="checklist">
            <x-slot:actions>
                @foreach ($buttons as $button)
                    <x-icon-btn :icon="$button->icon()" :icon-filled="$button === $action::Flag" size="sm" type="submit" name="action" :value="$button->value" show-label>{{ $button->label() }}</x-icon-btn>
                @endforeach
                @if ($options->canMove)
                    <x-icon-btn :icon="$action::Move->icon()" size="sm" :href="route('mailclient.actions.move', $folder)" data-entry-modal-trigger data-bulk-dialog-link show-label>{{ $action::Move->label() }}</x-icon-btn>
                @endif
                @if ($options->notice !== null)
                    <span class="text-xs">{{ __('mailclient_actions.notice.' . $options->notice) }}</span>
                @endif
            </x-slot:actions>
        </x-bulk-toolbar>
    </form>
@endif
