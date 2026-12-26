{{--
  Created on   : Sat Dec 19 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _form_dialog.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Anfrageformular anlegen/bearbeiten (Feature 219, MVP-2074). Erwartet: $form, $teams, $confirmationBlocks, $declineBlocks --}}
@php
    /** @var \App\Models\Sales\WebInquiryForm|null $form */
    $types = array_values(array_filter(\App\Enums\Fields\FieldType::cases(), static fn (\App\Enums\Fields\FieldType $type): bool => ! $type->storesAttachment()));
    $items = old('fields', $form?->fields->toRows());
    $selectedTeam = old('team_id', $form?->team?->sqid);
    $selectedConfirmation = old('confirmation_text_block_id', $form?->confirmationTextBlock?->sqid);
    $selectedDecline = old('decline_text_block_id', $form?->declineTextBlock?->sqid);
@endphp
<x-modal
    :title="$form ? __('web_inquiry.admin.edit') : __('web_inquiry.admin.create')"
    :eyebrow="__('web_inquiry.admin.title')"
    icon="contact_mail"
    tone="primary"
    size="lg"
    :action="$form ? route('leads.web-forms.update', $form) : route('leads.web-forms.store')"
    :method="$form ? 'PUT' : 'POST'"
    :form-data="['data-entry-form' => '']"
    :submit-label="__('web_inquiry.admin.save')"
>
    <x-form-group :legend="__('web_inquiry.admin.group.base')" icon="contact_mail" tone="primary" cols="2">
        <x-input-field name="name" :label="__('web_inquiry.admin.field.name')" :value="old('name', $form?->name)" required maxlength="160" />
        <x-select-field name="team_id" :label="__('web_inquiry.admin.field.team')" :hint="__('web_inquiry.admin.hint.team')">
            <option value="">{{ __('web_inquiry.admin.no_team') }}</option>
            @foreach ($teams as $team)
                <option value="{{ $team->sqid }}" @selected($selectedTeam === $team->sqid)>{{ $team->name }}</option>
            @endforeach
        </x-select-field>
        <x-select-field name="confirmation_text_block_id" :label="__('web_inquiry.admin.field.confirmation_block')" :hint="__('web_inquiry.admin.hint.confirmation_block')">
            <option value="">{{ __('web_inquiry.admin.default_text') }}</option>
            @foreach ($confirmationBlocks as $block)
                <option value="{{ $block->sqid }}" @selected($selectedConfirmation === $block->sqid)>{{ $block->name }}</option>
            @endforeach
        </x-select-field>
        <x-select-field name="decline_text_block_id" :label="__('web_inquiry.admin.field.decline_block')" :hint="__('web_inquiry.admin.hint.decline_block')">
            <option value="">{{ __('web_inquiry.admin.default_text') }}</option>
            @foreach ($declineBlocks as $block)
                <option value="{{ $block->sqid }}" @selected($selectedDecline === $block->sqid)>{{ $block->name }}</option>
            @endforeach
        </x-select-field>
        <x-textarea-field name="privacy_notice" :label="__('web_inquiry.admin.field.privacy_notice')" rows="4" span="2"
                          :hint="__('web_inquiry.admin.hint.privacy_notice')">{{ old('privacy_notice', $form?->privacy_notice) }}</x-textarea-field>
        <x-textarea-field name="embed_origins" :label="__('web_inquiry.admin.field.embed_origins')" rows="2" span="2"
                          :hint="__('web_inquiry.admin.hint.embed_origins')">{{ old('embed_origins', $form?->embed_origins) }}</x-textarea-field>
        <x-checkbox-field name="is_active" :label="__('web_inquiry.admin.field.is_active')" :checked="(bool) old('is_active', $form?->is_active ?? false)" />
    </x-form-group>
    <x-form-group :legend="__('web_inquiry.admin.group.fields')" icon="list" tone="primary">
        <p class="text-xs text-muted">{{ __('web_inquiry.admin.hint.fields') }}</p>
        <x-field-schema-editor prefix="fields" :items="$items" :types="$types" />
    </x-form-group>
</x-modal>
