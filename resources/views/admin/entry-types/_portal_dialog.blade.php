{{--
  Created on   : Sat Dec 19 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _portal_dialog.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Eintragsart im Kundenportal (Feature 218, MVP-2072/2073). Erwartet: $entryType, $stages, $defaults, $statuses, $targets. --}}
<x-modal
    :title="__('portal_flow.entry_type.title')"
    :eyebrow="$entryType->label"
    icon="timeline"
    tone="primary"
    :action="route('admin.entry-types.portal.update', $entryType)"
    method="PUT"
    :form-data="['data-entry-form' => '']"
    :submit-label="__('Speichern')">
    <x-form-group :legend="__('portal_flow.entry_type.visibility')" icon="visibility" tone="primary" cols="1">
        <x-checkbox-field name="is_portal_visible" :label="__('portal_flow.entry_type.visible')" :hint="__('portal_flow.entry_type.visible_hint')" :checked="(bool) old('is_portal_visible', $entryType->is_portal_visible)" />
    </x-form-group>

    <x-form-group :legend="__('portal_flow.entry_type.stages')" icon="timeline" tone="primary" cols="1">
        <p class="text-xs text-muted">{{ __('portal_flow.entry_type.stages_hint', ['default' => implode(' → ', array_column($defaults, 'label'))]) }}</p>
        @foreach ($stages as $index => $stage)
            <div class="rounded-box border border-base-300 p-3">
                <x-input-field name="stages[{{ $index }}][label]" id="stage-label-{{ $index }}" :label="__('portal_flow.entry_type.stage_label', ['number' => $index + 1])" maxlength="60"
                               :value="old('stages.' . $index . '.label', $stage['label'])" />
                <div class="mt-2 flex flex-wrap gap-x-4 gap-y-1">
                    @foreach ($statuses as $status)
                        <label class="label cursor-pointer gap-2 text-xs">
                            <input type="checkbox" class="checkbox checkbox-xs" name="stages[{{ $index }}][statuses][]" value="{{ $status['slug'] }}"
                                   @checked(in_array($status['slug'], (array) old('stages.' . $index . '.statuses', $stage['statuses']), true))>
                            <span>{{ $status['label'] }}</span>
                        </label>
                    @endforeach
                </div>
            </div>
        @endforeach
    </x-form-group>

    <x-form-group :legend="__('portal_flow.entry_type.after_approval')" icon="task_alt" tone="primary" cols="1">
        <x-select-field name="approval_next_status" :label="__('portal_flow.entry_type.next_status')" :hint="__('portal_flow.entry_type.next_status_hint')">
            <option value="">{{ __('portal_flow.entry_type.next_status_none') }}</option>
            @foreach ($targets as $target)
                <option value="{{ $target->value }}" @selected((string) old('approval_next_status', $entryType->approval_next_status) === (string) $target->value)>{{ $target->label() }}</option>
            @endforeach
        </x-select-field>
    </x-form-group>

    <x-validation-errors />
</x-modal>
