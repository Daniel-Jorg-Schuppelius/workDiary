{{--
  Created on   : Sat Dec 19 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _give_back_dialog.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- „Zurück in den Stapel“ mit Pflichtgrund (Feature 212). Variablen: $entry. --}}
@php /** @var \App\Models\Diary\DiaryEntry $entry */ @endphp
<x-modal
    :title="__('order_stack.give_back.title')"
    :eyebrow="$entry->title ?? __('order_stack.untitled')"
    icon="move_to_inbox"
    tone="warning"
    :action="route('diary.stack.give-back', $entry)"
    :submit-label="__('order_stack.give_back.submit')"
>
    <x-textarea-field name="reason" :label="__('order_stack.give_back.reason')" :hint="__('order_stack.give_back.reason_hint')" rows="3" maxlength="500" required>{{ old('reason') }}</x-textarea-field>
</x-modal>
