{{--
  Created on   : Sun Oct 04 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : contact-persons-editor.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
@props([
    'persons' => [],   // gespeicherte Ansprechpartner (Anrede, Namensteile, E-Mail, Telefon, primär)
])

{{--
    <x-contact-persons-editor> — Zeileneditor der Ansprechpartner im Kunden-
    und Lieferantenformular (Felder `contact_persons[i][…]`). Hinzufügen und
    Entfernen übernimmt `contact-persons.js`; die Anzeige ist `<x-contact-persons>`.
--}}
@php
    // Mindestens eine leere Zeile als Eingabehilfe.
    $contactPersons = old('contact_persons', $persons);
    if (empty($contactPersons)) {
        $contactPersons = [['email' => '', 'phone' => '', 'primary' => true]];
    }
    // Bereiche und Geburtsdatum (Feature 217). Abgeschaltete Bereiche gehen verdeckt mit, damit sie nicht verloren gehen.
    $areaOrganization = \App\Support\OrganizationContext::current();
    $areaCatalog = app(\App\Services\Contacts\ContactAreas::class);
    $areaOptions = $areaOrganization !== null ? $areaCatalog->active($areaOrganization->id)->pluck('label', 'key')->all() : [];
    $withBirthDate = $areaCatalog->birthdaysEnabled($areaOrganization);
@endphp

<div class="rounded-box border border-base-300 p-3" data-contact-persons>
    <div class="mb-2 flex items-center justify-between">
        <h3 class="font-medium text-sm">{{ __('Ansprechpartner') }}</h3>
        <x-icon-btn icon="person_add" type="button" data-contact-add show-label>{{ __('Person') }}</x-icon-btn>
    </div>
    <div class="space-y-2" data-contact-rows>
        @foreach ($contactPersons as $i => $cp)
            <div class="grid grid-cols-1 gap-2 sm:grid-cols-12 items-center border-b border-base-300 pb-2 last:border-b-0" data-contact-row>
                <select aria-label="{{ __('stammdaten.contact.salutation') }}" name="contact_persons[{{ $i }}][salutation]"
                        class="select select-bordered sm:col-span-2">
                    <option value="">{{ __('stammdaten.contact.salutation') }}</option>
                    @foreach (\App\Enums\Stammdaten\ContactSalutation::cases() as $case)
                        <option value="{{ $case->value }}" @selected(($cp['salutation'] ?? '') === $case->value)>{{ $case->label() }}</option>
                    @endforeach
                </select>
                <input aria-label="{{ __('Titel') }}" type="text" name="contact_persons[{{ $i }}][title]" value="{{ $cp['title'] ?? '' }}"
                       placeholder="{{ __('Titel') }}" maxlength="64"
                       class="input input-bordered sm:col-span-2">
                <input aria-label="{{ __('Vorname') }}" type="text" name="contact_persons[{{ $i }}][first_name]" value="{{ $cp['first_name'] ?? '' }}"
                       placeholder="{{ __('Vorname') }}" maxlength="128"
                       class="input input-bordered sm:col-span-2">
                <input aria-label="{{ __('Weitere Vornamen') }}" type="text" name="contact_persons[{{ $i }}][middle_names]" value="{{ $cp['middle_names'] ?? '' }}"
                       placeholder="{{ __('Weitere Vornamen') }}" maxlength="128"
                       class="input input-bordered sm:col-span-3">
                <input aria-label="{{ __('Nachname') }}" type="text" name="contact_persons[{{ $i }}][last_name]" value="{{ $cp['last_name'] ?? '' }}"
                       placeholder="{{ __('Nachname') }}" maxlength="128"
                       class="input input-bordered sm:col-span-3">
                <input aria-label="{{ __('E-Mail') }}" type="email" name="contact_persons[{{ $i }}][email]" value="{{ $cp['email'] ?? '' }}"
                       placeholder="{{ __('E-Mail') }}" maxlength="255"
                       class="input input-bordered sm:col-span-5">
                <input aria-label="{{ __('Telefon') }}" type="text" name="contact_persons[{{ $i }}][phone]" value="{{ $cp['phone'] ?? '' }}"
                       placeholder="{{ __('Telefon') }}" maxlength="64"
                       class="input input-bordered sm:col-span-4">
                <label class="label cursor-pointer gap-1 text-xs sm:col-span-2">
                    <input type="hidden" name="contact_persons[{{ $i }}][primary]" value="0">
                    <input type="checkbox" name="contact_persons[{{ $i }}][primary]" value="1"
                           class="checkbox checkbox-xs"
                           @checked($cp['primary'] ?? false)>
                    <span>{{ __('Primär') }}</span>
                </label>
                <x-icon-btn icon="close" type="button" data-contact-remove class="sm:col-span-1" :label="__('Entfernen')" />
                @php $personAreas = \App\Services\Stammdaten\ContactPersons::areaKeys($cp['areas'] ?? []); @endphp
                <div class="flex flex-wrap items-center gap-x-4 gap-y-1 sm:col-span-12">
                    <input type="hidden" name="contact_persons[{{ $i }}][areas][]" value="">
                    @foreach ($personAreas as $hiddenArea)
                        @continue(array_key_exists($hiddenArea, $areaOptions))
                        <input type="hidden" name="contact_persons[{{ $i }}][areas][]" value="{{ $hiddenArea }}" data-contact-clone-drop>
                    @endforeach
                    @if ($areaOptions !== [])
                        <span class="text-xs text-muted">{{ __('contact_areas.field.areas') }}:</span>
                        @foreach ($areaOptions as $areaKey => $areaLabel)
                            <label class="label cursor-pointer gap-1 text-xs">
                                <input type="checkbox" name="contact_persons[{{ $i }}][areas][]" value="{{ $areaKey }}" class="checkbox checkbox-xs"
                                       @checked(in_array($areaKey, $personAreas, true))>
                                <span>{{ $areaLabel }}</span>
                            </label>
                        @endforeach
                    @endif
                    @if ($withBirthDate)
                        <label class="label gap-2 text-xs sm:ml-auto">
                            <span>{{ __('contact_areas.field.birth_date') }}</span>
                            <input type="date" name="contact_persons[{{ $i }}][birth_date]" value="{{ $cp['birth_date'] ?? '' }}"
                                   max="{{ \App\Support\Tz::today()->toDateString() }}" class="input input-bordered input-sm w-40">
                        </label>
                        @error('contact_persons.' . $i . '.birth_date')<p class="w-full text-error text-xs">{{ $message }}</p>@enderror
                    @endif
                </div>
            </div>
        @endforeach
    </div>
    @error('contact_persons')<p class="text-error text-sm mt-1">{{ $message }}</p>@enderror
    @if ($withBirthDate)
        <p class="mt-2 text-xs text-muted">{{ __('contact_areas.help.birth_date') }}</p>
    @endif
</div>
