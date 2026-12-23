{{--
  Created on   : Fri Dec 18 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _dialog.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Kalender freigeben oder Stufe ändern (Feature 209, MVP-2084). Variablen: $share (null beim Freigeben), $candidates (beim Freigeben). --}}
@php
    /** @var \App\Models\Calendar\CalendarShare|null $share */
    $isEdit = $share !== null;
    $empty = ! $isEdit && $candidates->isEmpty();
    $current = (string) old('level', $share?->level->value ?? \App\Enums\Calendar\CalendarShareLevel::Availability->value);
@endphp
<x-modal
    :title="$isEdit ? __('calendar_sharing.shares.dialog.title_edit') : __('calendar_sharing.shares.dialog.title_add')"
    :eyebrow="__('calendar_sharing.shares.title')"
    icon="share"
    tone="primary"
    :action="$isEdit ? route('calendar.shares.update', $share) : route('calendar.shares.store')"
    :method="$isEdit ? 'PUT' : 'POST'"
    :form-data="['data-entry-form' => '']"
    :submit-label="$isEdit ? __('calendar_sharing.shares.dialog.save') : __('calendar_sharing.shares.dialog.add')"
    :hide-footer="$empty"
>
    @if ($empty)
        <div role="note" class="alert alert-info alert-soft">
            <x-icon name="info" />
            <span>{{ __('calendar_sharing.shares.dialog.no_candidates') }}</span>
        </div>
    @else
        <x-form-group :legend="__('calendar_sharing.field.grantee')" icon="person" tone="primary">
            @if ($isEdit)
                <p class="font-medium">{{ $share->grantee?->name }}</p>
            @else
                <x-select-field name="grantee" :label="__('calendar_sharing.field.grantee')" required>
                    <option value="">—</option>
                    @foreach ($candidates as $candidate)
                        <option value="{{ $candidate->sqid }}" @selected((string) old('grantee') === $candidate->sqid)>{{ $candidate->name }}</option>
                    @endforeach
                </x-select-field>
            @endif
        </x-form-group>

        <x-form-group :legend="__('calendar_sharing.field.level')" icon="key" tone="primary">
            <fieldset class="space-y-2">
                <legend class="sr-only">{{ __('calendar_sharing.field.level') }}</legend>
                @foreach (\App\Enums\Calendar\CalendarShareLevel::cases() as $level)
                    <label class="flex cursor-pointer items-start gap-3 rounded-box border border-base-300 p-3">
                        <input type="radio" name="level" value="{{ $level->value }}" class="radio radio-primary radio-sm mt-0.5" @checked($current === $level->value)>
                        <span>
                            <span class="block font-medium">{{ $level->label() }}</span>
                            <span class="block text-xs text-base-content/70">{{ __('calendar_sharing.level_hint.' . $level->value) }}</span>
                        </span>
                    </label>
                @endforeach
            </fieldset>
            @error('level')<p class="text-error text-sm">{{ $message }}</p>@enderror
        </x-form-group>
    @endif
</x-modal>
