{{--
  Created on   : Mon Dec 21 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _instruction_dialog.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Dialog: Anweisung anlegen oder Entwurf bearbeiten (MVP-2076). Gespeichert wird immer ein Entwurf; die Fähigkeit bleibt nach dem Anlegen fest. --}}
@php $isEdit = $instruction->exists; @endphp
<x-modal
    :title="$isEdit ? __('ai_instructions.action.edit_draft') : __('ai_instructions.action.new')"
    :eyebrow="__('ai_instructions.title')"
    icon="rule"
    tone="primary"
    :action="$isEdit ? route('admin.ai.instructions.update', $instruction) : route('admin.ai.instructions.store')"
    :method="$isEdit ? 'PUT' : 'POST'"
    :form-data="['data-entry-form' => '']"
    :submit-label="__('ai_instructions.action.save_draft')">

    <div class="space-y-4">
        @if ($isEdit)
            <div class="fieldset">
                <span class="fieldset-label">{{ __('ai_instructions.field.capability') }}</span>
                <span class="py-2 text-sm">{{ $instruction->capability->label() }}</span>
            </div>
        @else
            <x-select-field name="capability" :label="__('ai_instructions.field.capability')" required>
                @foreach (\App\Enums\Ai\AiInstructionCapability::options() as $value => $label)
                    <option value="{{ $value }}" @selected(old('capability') === $value)>{{ $label }}</option>
                @endforeach
            </x-select-field>
        @endif
        <x-input-field name="purpose" :label="__('ai_instructions.field.purpose')" required
                       maxlength="{{ \App\Services\Ai\Instructions\AiInstructionLibrary::PURPOSE_MAX }}"
                       :value="old('purpose', $instruction->purpose)" :hint="__('ai_instructions.help.purpose')" />
        <x-textarea-field name="body" :label="__('ai_instructions.field.body')" required :rows="8"
                          maxlength="{{ \App\Services\Ai\Instructions\AiInstructionLibrary::BODY_MAX }}"
                          :value="old('body', $body)" :hint="__('ai_instructions.help.body')" />
        <p class="text-xs text-muted">{{ __('ai_instructions.help.four_eyes') }}</p>
    </div>
    <x-validation-errors />
</x-modal>
