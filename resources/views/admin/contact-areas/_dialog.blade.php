{{--
  Created on   : Sat Dec 19 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _dialog.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Dialog: Bereich anlegen/bearbeiten (Feature 217, MVP-2066). Der Schlüssel bleibt nach dem Anlegen fest. --}}
@php $isEdit = $area->exists; @endphp
<x-modal
    :title="$isEdit ? __('contact_areas.action.edit') : __('contact_areas.action.new')"
    :eyebrow="__('contact_areas.title')"
    icon="contacts"
    tone="primary"
    :action="$isEdit ? route('admin.contact-areas.update', $area) : route('admin.contact-areas.store')"
    :method="$isEdit ? 'PATCH' : 'POST'"
    :form-data="['data-entry-form' => '']"
    :submit-label="__('contact_areas.action.submit')">

    <div class="space-y-4">
        <x-input-field name="label" :label="__('contact_areas.field.label')" required maxlength="120" :value="old('label', $area->label)" />
        @if ($isEdit)
            <div class="fieldset">
                <span class="fieldset-label">{{ __('contact_areas.field.key') }}</span>
                <code class="py-2 text-sm">{{ $area->key }}</code>
            </div>
        @else
            <x-input-field name="key" :label="__('contact_areas.field.key')" required maxlength="64" class="font-mono"
                           :value="old('key')" :hint="__('contact_areas.help.key')" />
        @endif
        <x-input-field name="sort_order" type="number" min="0" max="65535" :label="__('contact_areas.field.sort_order')"
                       :value="old('sort_order', $area->sort_order)" />
    </div>
</x-modal>
