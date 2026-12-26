{{--
  Created on   : Sat Dec 19 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _note_dialog.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Übergabenotiz zu einem Vorgang (Feature 202, MVP-2056). Variablen: $delegation, $reference (alias:sqid), $title, $note (?WorkDelegationNote). --}}
<x-modal
    :title="__('handover.note.dialog_title')"
    :eyebrow="__('handover.title')"
    icon="note_add"
    tone="primary"
    :action="route('delegations.sheet.note.update', $delegation)"
    method="PUT"
    :form-data="['data-entry-form' => '']"
    :submit-label="__('handover.note.submit')">

    <input type="hidden" name="_dialog_url" value="{{ route('delegations.sheet.note.edit', [$delegation, 'subject' => $reference, 'dialog' => 1]) }}">
    <input type="hidden" name="subject" value="{{ $reference }}">

    <x-form-group :legend="$title !== '' ? $title : __('handover.title')" icon="assignment" tone="primary">
        <x-textarea-field name="note" id="handover-note" :label="__('handover.note.label')" rows="5"
                          :maxlength="\App\Models\Delegation\WorkDelegationNote::MAX_NOTE"
                          :hint="__('handover.note.hint')"
                          :value="old('note', $note?->note)" />
    </x-form-group>

    <x-validation-errors />
</x-modal>
