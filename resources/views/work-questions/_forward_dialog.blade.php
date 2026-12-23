{{--
  Created on   : Sat Dec 19 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _forward_dialog.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Frage an eine andere Person weitergeben (Feature 179, MVP-2057). Variablen: $question, $members. --}}
<x-modal
    :title="__('work_questions.dialog.forward_title')"
    :eyebrow="__('work_questions.title')"
    icon="forward"
    tone="primary"
    :action="route('work-questions.forward.store', $question)"
    method="POST"
    :form-data="['data-entry-form' => '']"
    :submit-label="__('work_questions.dialog.forward_submit')">

    <input type="hidden" name="_dialog_url" value="{{ route('work-questions.forward.create', $question) . '?dialog=1' }}">

    <x-form-group :legend="__('work_questions.dialog.forward_legend')" icon="forward" tone="primary">
        <x-select-field name="forward_to" id="wq-forward-to" :label="__('work_questions.field.forward_to')" required
                        :hint="__('work_questions.dialog.forward_hint')">
            <option value="">{{ __('work_questions.dialog.choose_person') }}</option>
            @foreach ($members as $member)
                @php($memberSqid = \App\Support\Sqid::encode(\App\Models\Platform\User::class, (int) $member->id))
                <option value="{{ $memberSqid }}" @selected((string) old('forward_to') === $memberSqid)>{{ $member->name }}</option>
            @endforeach
        </x-select-field>
    </x-form-group>

    <x-validation-errors />
</x-modal>
