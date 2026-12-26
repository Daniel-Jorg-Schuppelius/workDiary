{{--
  Created on   : Fri Dec 18 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _move_dialog.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}

{{-- Verschieben in einen Ordner desselben Postfachs (MVP-2042), einzeln oder als Auswahl.
     Variablen: $action (Ziel-URL), $folder (gezeigter Ordner), $ids (Sqids der Auswahl, leer bei einer Nachricht),
     $count, $targets (wählbare Ordner ohne den gezeigten). --}}
<x-modal
    :title="trans_choice('mailclient_actions.dialog.title', $count)"
    icon="drive_file_move"
    tone="primary"
    size="md"
    :action="$action"
    method="POST"
    :form-data="['data-entry-form' => '']"
    :submit-label="__('mailclient_actions.dialog.submit')"
    :hide-footer="$targets->isEmpty()"
>
    <input type="hidden" name="action" value="{{ \App\Enums\MailClient\MailMessageAction::Move->value }}">
    @if ($ids === [])
        <input type="hidden" name="folder" value="{{ $folder->sqid }}">
    @endif
    @foreach ($ids as $sqid)
        <input type="hidden" name="ids[]" value="{{ $sqid }}">
    @endforeach

    @if ($targets->isEmpty())
        <div role="status" class="alert alert-info alert-soft">
            <x-icon name="folder_off" />
            <span>{{ __('mailclient_actions.dialog.no_targets') }}</span>
        </div>
    @else
        <x-select-field name="target_folder" :label="__('mailclient_actions.dialog.target')" required :hint="__('mailclient_actions.dialog.hint')">
            @foreach ($targets as $target)
                <option value="{{ $target->sqid }}" @selected(old('target_folder') === $target->sqid)>{{ $target->role === \App\Enums\MailClient\MailFolderRole::Custom ? $target->path : $target->role->label() }}</option>
            @endforeach
        </x-select-field>
    @endif
</x-modal>
