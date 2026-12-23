{{--
  Created on   : Sat Dec 19 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _ask_dialog.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Frage an eine Person stellen (Feature 179, MVP-2057). Variablen: $subject, $reference, $members. --}}
<x-modal
    :title="__('work_questions.dialog.ask_title')"
    :eyebrow="\App\Services\WorkQueue\Questions\WorkQuestionService::subjectTitle($subject)"
    icon="contact_support"
    tone="primary"
    :action="route('work-questions.store')"
    method="POST"
    :form-data="['data-entry-form' => '']"
    :submit-label="__('work_questions.dialog.ask_submit')">

    <input type="hidden" name="_dialog_url" value="{{ route('work-questions.create', ['subject' => $reference, 'dialog' => 1]) }}">
    <input type="hidden" name="subject" value="{{ $reference }}">

    <div role="note" class="alert alert-info mb-3 text-sm">
        <x-icon name="info" />
        <span>{{ __('work_questions.dialog.ask_hint') }}</span>
    </div>

    <x-form-group :legend="__('work_questions.dialog.ask_legend')" icon="contact_support" tone="primary">
        <x-select-field name="addressee_user_id" id="wq-addressee" :label="__('work_questions.field.addressee')" required>
            <option value="">{{ __('work_questions.dialog.choose_person') }}</option>
            @foreach ($members as $member)
                @php($memberSqid = \App\Support\Sqid::encode(\App\Models\Platform\User::class, (int) $member->id))
                <option value="{{ $memberSqid }}" @selected((string) old('addressee_user_id') === $memberSqid)>{{ $member->name }}</option>
            @endforeach
        </x-select-field>
        <x-textarea-field name="question" id="wq-question" :label="__('work_questions.field.question')" rows="4" required
                          :value="old('question')" :hint="__('work_questions.dialog.question_hint')" />
    </x-form-group>

    <x-validation-errors />
</x-modal>
