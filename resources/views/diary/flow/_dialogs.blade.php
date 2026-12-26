{{--
  Created on   : Sat Dec 19 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _dialogs.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Dialoge zu Parken und Positionen (Features 210/211). Erwartet: $diary, $flowSuffix, $flowPositions, $flowOpenPositions. --}}
@unless ($diary->isParked())
    <x-modal id="order-park-{{ $flowSuffix }}" :embedded="false" tone="warning" icon="local_parking"
        :eyebrow="__('Auftrag')" :title="__('order_flow.park.title')"
        :action="route('diary.park', $diary)" :submit-label="__('order_flow.action.park')" submit-class="btn-warning">
        <p class="mb-3 text-sm text-base-content/70">{{ __('order_flow.park.hint') }}</p>
        <x-form-group :legend="__('order_flow.park.legend')" icon="local_parking" tone="warning" cols="1">
            <x-select-field name="reason" id="park-reason-{{ $flowSuffix }}" :label="__('order_flow.park.reason')" required>
                @foreach (\App\Enums\Diary\ParkReason::cases() as $reason)
                    <option value="{{ $reason->value }}" @selected(old('reason') === $reason->value)>{{ $reason->label() }}</option>
                @endforeach
            </x-select-field>
            <x-textarea-field name="note" id="park-note-{{ $flowSuffix }}" :label="__('order_flow.park.note')" rows="2" :value="old('note')" />
            <div class="fieldset">
                <span class="fieldset-label">{{ __('order_flow.park.end') }} *</span>
                <label class="label cursor-pointer justify-start gap-3">
                    <input type="radio" name="end" value="date" class="radio radio-sm" @checked(old('end', 'date') === 'date')>
                    <span class="label-text">{{ __('order_flow.park.end_date') }}</span>
                </label>
                <x-input-field name="until" id="park-until-{{ $flowSuffix }}" type="date" :label="__('order_flow.park.until_label')"
                               :value="old('until', \App\Support\Tz::today()->addWeek()->toDateString())"
                               min="{{ \App\Support\Tz::today()->addDay()->toDateString() }}" />
                @if ($flowOpenPositions->isNotEmpty())
                    <label class="label cursor-pointer justify-start gap-3">
                        <input type="radio" name="end" value="document" class="radio radio-sm" @checked(old('end') === 'document')>
                        <span class="label-text">{{ __('order_flow.park.end_document') }}</span>
                    </label>
                    <x-select-field name="position" id="park-position-{{ $flowSuffix }}" :label="__('order_flow.park.position')">
                        @foreach ($flowOpenPositions as $position)
                            <option value="{{ $position->sqid }}" @selected(old('position') === $position->sqid)>{{ $position->title }}</option>
                        @endforeach
                    </x-select-field>
                @endif
            </div>
        </x-form-group>
    </x-modal>
@endunless

<x-modal id="order-document-add-{{ $flowSuffix }}" :embedded="false" tone="primary" icon="add"
    :eyebrow="__('order_flow.panel.title')" :title="__('order_flow.action.add_position')"
    :action="route('diary.documents.store', $diary)" :submit-label="__('Speichern')">
    <x-form-group :legend="__('order_flow.position.legend')" icon="description" tone="primary" cols="1">
        <x-input-field name="title" id="document-title-{{ $flowSuffix }}" :label="__('order_flow.position.title')" required maxlength="160" />
        <x-textarea-field name="note" id="document-note-{{ $flowSuffix }}" :label="__('order_flow.position.note')" rows="2" />
        <x-checkbox-field name="is_important" id="document-important-{{ $flowSuffix }}" :label="__('order_flow.position.important')" :hint="__('order_flow.position.important_hint')" />
    </x-form-group>
</x-modal>

@foreach ($flowPositions as $position)
    <x-modal id="order-document-edit-{{ $position->sqid }}" :embedded="false" tone="primary" icon="edit"
        :eyebrow="__('order_flow.panel.title')" :title="__('order_flow.action.edit_position')"
        :action="route('diary.documents.update', [$diary, $position])" method="PUT" :submit-label="__('Speichern')">
        <x-form-group :legend="__('order_flow.position.legend')" icon="description" tone="primary" cols="1">
            <x-input-field name="title" id="document-title-{{ $position->sqid }}" :label="__('order_flow.position.title')" required maxlength="160" :value="$position->title" />
            <x-textarea-field name="note" id="document-note-{{ $position->sqid }}" :label="__('order_flow.position.note')" rows="2" :value="$position->note" />
            <x-checkbox-field name="is_important" id="document-important-{{ $position->sqid }}" :label="__('order_flow.position.important')" :checked="$position->is_important" />
        </x-form-group>
    </x-modal>
@endforeach
