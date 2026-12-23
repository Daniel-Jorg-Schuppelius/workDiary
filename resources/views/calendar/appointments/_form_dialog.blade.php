{{--
  Created on   : Fri Dec 18 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _form_dialog.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Termin im Kalender anlegen oder ändern (Feature 209, MVP-2084). Variablen: $event (null beim Anlegen), $isEdit,
     $categories, $owners (Kalender, in die angelegt werden darf), $canPrivate, $prefillStart, $prefillEnd,
     $rooms (buchbare Räume; null = Raumfeld nicht anbieten). --}}
@php
    /** @var \App\Models\Calendar\Event|null $event */
    /** @var \Illuminate\Support\Collection<int, \App\Models\Platform\User> $owners */
    $action = $isEdit ? route('calendar.appointments.update', $event) : route('calendar.appointments.store');
    $dialogUrl = $isEdit ? route('calendar.appointments.edit', $event) : route('calendar.appointments.create');
    // Zeiten liegen in UTC, das Formular zeigt sie in der Zeitzone des Termins (MVP-823).
    $formTz = \App\Support\Tz::isValid($event?->timezone) && $event?->timezone !== 'UTC' ? $event->timezone : \App\Support\Tz::current();
    $inFormTz = static fn ($value): ?string => $value === null ? null : \Illuminate\Support\Carbon::parse($value)->setTimezone($formTz)->format('Y-m-d\TH:i');
    $occurrence = $event?->series_id !== null;
    $currentRoom = $rooms !== null ? \App\Support\Sqid::encodeOrNull(\App\Models\Facility\Room::class, $event?->rooms->first()?->id) : null;
@endphp
<x-modal
    :title="$isEdit ? __('calendar_sharing.dialog.title_edit') : __('calendar_sharing.dialog.title_create')"
    :eyebrow="__('calendar_sharing.dialog.eyebrow')"
    icon="event"
    tone="primary"
    :action="$action"
    :method="$isEdit ? 'PUT' : 'POST'"
    :form-data="['data-entry-form' => '']"
    :submit-label="$isEdit ? __('calendar_sharing.dialog.save') : __('calendar_sharing.dialog.create')"
>
    <input type="hidden" name="_dialog_url" value="{{ $dialogUrl }}">
    @if ($isEdit)
        {{-- Stand beim Öffnen: hat jemand anderes inzwischen geändert, lehnt das Speichern ab. --}}
        <input type="hidden" name="version" value="{{ old('version', $event->version()) }}">
        @if ($occurrence)
            <div role="note" class="alert alert-info alert-soft">
                <x-icon name="event_repeat" />
                <span>{{ __('calendar_sharing.dialog.occurrence_hint') }}</span>
            </div>
        @elseif ($event->recurrence_rule)
            <div role="note" class="alert alert-info alert-soft">
                <x-icon name="event_repeat" />
                <span>{{ __('calendar_sharing.dialog.series_hint') }}</span>
            </div>
        @endif
    @endif

    <x-form-group :legend="__('calendar_sharing.dialog.group_appointment')" icon="event" tone="primary" cols="2">
        @if (! $isEdit && $owners->count() > 1)
            <x-select-field name="owner" :label="__('calendar_sharing.field.owner')" span="2">
                @foreach ($owners as $owner)
                    <option value="{{ $owner->sqid }}" @selected((string) old('owner', $owners->first()->sqid) === $owner->sqid)>{{ $loop->first && (int) $owner->id === (int) auth()->id() ? __('calendar_sharing.field.owner_self') : $owner->name }}</option>
                @endforeach
            </x-select-field>
        @elseif (! $isEdit && $owners->isNotEmpty())
            <input type="hidden" name="owner" value="{{ $owners->first()->sqid }}">
        @endif

        <x-input-field name="title" :label="__('calendar_sharing.field.title')" required span="2" :value="old('title', $event?->title)" />

        <div class="fieldset md:col-span-2">
            <span class="fieldset-label">{{ __('calendar_sharing.field.period') }} *</span>
            <x-date-range
                type="datetime-local"
                fromName="started_at"
                toName="ended_at"
                :from="old('started_at', $inFormTz($event?->started_at) ?? $prefillStart)"
                :to="old('ended_at', $inFormTz($event?->ended_at) ?? $prefillEnd)"
                :fromLabel="__('calendar_sharing.field.started_at')"
                :toLabel="__('calendar_sharing.field.ended_at')"
                :label="false"
                required
                class="w-full"
            />
            @error('started_at')<p class="text-error text-sm">{{ $message }}</p>@enderror
            @error('ended_at')<p class="text-error text-sm">{{ $message }}</p>@enderror
        </div>

        <x-checkbox-field name="is_all_day" :label="__('calendar_sharing.field.is_all_day')" :checked="(bool) old('is_all_day', $event?->is_all_day)"
                          :hint="__('calendar_sharing.field.is_all_day_hint')" />
        <x-input-field name="timezone" :label="__('calendar_sharing.field.timezone')" class="font-mono" :value="old('timezone', $formTz)" />

        @if ($canPrivate)
            <x-checkbox-field name="is_private" :label="__('calendar_sharing.field.is_private')" span="2"
                              :checked="(bool) old('is_private', $event?->isPrivate())" :hint="__('calendar_sharing.field.is_private_hint')" />
        @endif

        <x-select-field name="category_id" :label="__('calendar_sharing.field.category_id')">
            <option value="">—</option>
            @foreach ($categories as $category)
                <option value="{{ $category->sqid }}" @selected((string) old('category_id', \App\Support\Sqid::encodeOrNull(\App\Models\Calendar\EventCategory::class, $event?->category_id)) === $category->sqid)>{{ $category->name }}</option>
            @endforeach
        </x-select-field>

        @if ($rooms !== null)
            <x-select-field name="room_id" :label="__('calendar_sharing.field.room_id')" :hint="__('calendar_sharing.field.room_id_hint')">
                <option value="">—</option>
                @foreach ($rooms as $room)
                    <option value="{{ $room->sqid }}" @selected((string) old('room_id', $currentRoom) === $room->sqid)>{{ $room->name }}</option>
                @endforeach
            </x-select-field>
        @elseif ($event !== null && $event->rooms->isNotEmpty())
            <div class="fieldset">
                <span class="fieldset-label">{{ __('calendar_sharing.field.room_id') }}</span>
                <p>{{ $event->rooms->pluck('name')->join(', ') }}</p>
                <p class="text-xs text-base-content/70">{{ __('calendar_sharing.field.rooms_fixed') }}</p>
            </div>
        @endif

        <x-textarea-field name="description" :label="__('calendar_sharing.field.description')" rows="3" span="2" :value="old('description', $event?->description)" />
    </x-form-group>

    @unless ($occurrence)
        <x-form-group :legend="__('calendar_sharing.dialog.group_series')" icon="event_repeat" tone="info" cols="2">
            <x-input-field name="recurrence_rule" :label="__('calendar_sharing.field.recurrence_rule')" class="font-mono" span="2"
                           placeholder="FREQ=WEEKLY;BYDAY=MO" :hint="__('calendar_sharing.field.recurrence_rule_hint')"
                           :value="old('recurrence_rule', $event?->recurrence_rule)" />
            <x-input-field name="series_until" type="date" :label="__('calendar_sharing.field.series_until')"
                           :value="old('series_until', $event?->series_until?->format('Y-m-d'))" />
        </x-form-group>
    @endunless

    <x-validation-errors />
</x-modal>
