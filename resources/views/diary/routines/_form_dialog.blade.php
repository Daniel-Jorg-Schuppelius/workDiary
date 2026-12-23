{{--
  Created on   : Sat Dec 19 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _form_dialog.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Routine anlegen/bearbeiten (Feature 210). Variablen aus OrderRoutineController::formData(). --}}
@php
    /**
     * @var \App\Models\Project\RecurrenceRule $routine
     * @var \Illuminate\Support\Collection<int, \App\Models\Classification\EntryType> $entryTypes
     * @var \Illuminate\Support\Collection<int, \App\Models\Customer\Customer> $customers
     * @var \Illuminate\Support\Collection<int, \App\Models\Platform\User> $users
     * @var \Illuminate\Support\Collection<int, \App\Models\Procedure\ProcedureTemplate> $procedureTemplates
     * @var \Illuminate\Support\Collection<int, \App\Models\Platform\UserFilterPreset> $filterPresets
     * @var array<string, array<string, string>> $traitOptions
     * @var array<string, string> $serviceOptions
     * @var string|null $currentFilter
     * @var string|null $currentTrait
     * @var string|null $currentService
     * @var string $keepFilter
     */
    $isEdit = $routine->exists;
    $action = $isEdit ? route('diary.routines.update', $routine) : route('diary.routines.store');
    $weekdays = $isEdit ? $routine->weekdays() : [];
    $kind = (string) old('customer_selection_kind', $routine->customer_selection_kind?->value ?? '');
    $filterValue = (string) old('selection_filter', $currentFilter !== null ? $keepFilter : '');
    $traitValue = (string) old('selection_trait', $currentTrait ?? '');
    $serviceValue = (string) old('selection_service', $currentService ?? '');
@endphp
<x-modal
    :title="$isEdit ? __('order_routines.edit') : __('order_routines.new')"
    :eyebrow="__('order_routines.title')"
    icon="event_repeat"
    tone="primary"
    :action="$action"
    :method="$isEdit ? 'PUT' : 'POST'"
    :form-data="['data-entry-form' => '']"
    :submit-label="__('order_routines.save')"
>
    <x-form-group :legend="__('order_routines.form.description')" icon="event_repeat" tone="primary" cols="2">
        <x-input-field span="2" name="name"
                       :label="__('Bezeichnung')"
                       type="text"
                       value="{{ old('name', $routine->name) }}"
                       required
                       maxlength="160" />
        <x-input-field name="title_template"
                       :label="__('Titel-Template')"
                       type="text"
                       value="{{ old('title_template', $routine->title_template) }}"
                       :hint="__('order_routines.form.title_hint')"
                       maxlength="200"
                       placeholder="{{ __('order_routines.form.title_placeholder') }}" />
        <x-select-field name="entry_type_id" :label="__('Eintragstyp')">
            <option value="">—</option>
            @foreach ($entryTypes as $t)
                <option value="{{ $t->sqid }}" @selected((string) old('entry_type_id', \App\Support\Sqid::encode(\App\Models\Classification\EntryType::class, $routine->entry_type_id)) === $t->sqid)>{{ $t->label }}</option>
            @endforeach
        </x-select-field>
        <x-textarea-field span="2" name="content_template" :label="__('Inhalts-Template')" rows="3" required>{{ old('content_template', $routine->content_template) }}</x-textarea-field>
    </x-form-group>

    <x-form-group :legend="__('order_routines.selection.legend')" icon="groups" tone="accent" cols="2">
        <div class="contents" x-data="reveal(@js($kind))">
            <x-select-field span="2" name="customer_selection_kind" :label="__('order_routines.selection.kind')" :hint="__('order_routines.selection.kind_hint')" x-model="value">
                <option value="" @selected($kind === '')>{{ __('order_routines.selection.kind_none') }}</option>
                @foreach (\App\Enums\Recurrence\RoutineCustomerSelection::cases() as $case)
                    <option value="{{ $case->value }}" @selected($kind === $case->value)>{{ $case->label() }}</option>
                @endforeach
            </x-select-field>

            <div class="md:col-span-2" x-show="is('')" x-cloak>
                <x-select-field name="customer_id" :label="__('order_routines.selection.customer')">
                    <option value="">—</option>
                    @foreach ($customers as $c)
                        <option value="{{ $c->sqid }}" @selected((string) old('customer_id', \App\Support\Sqid::encode(\App\Models\Customer\Customer::class, $routine->customer_id)) === $c->sqid)>{{ $c->name }}</option>
                    @endforeach
                </x-select-field>
            </div>

            <div class="md:col-span-2" x-show="is('filter')" x-cloak>
                <x-select-field name="selection_filter" :label="__('order_routines.selection.filter')" :hint="__('order_routines.selection.filter_hint')">
                    <option value="" @selected($filterValue === '')>{{ __('order_routines.selection.filter_all') }}</option>
                    @if ($currentFilter !== null)
                        <option value="{{ $keepFilter }}" @selected($filterValue === $keepFilter)>{{ $currentFilter }}</option>
                    @endif
                    @foreach ($filterPresets as $preset)
                        <option value="{{ $preset->sqid }}" @selected($filterValue === $preset->sqid)>{{ $preset->name }}</option>
                    @endforeach
                </x-select-field>
            </div>

            <div class="md:col-span-2" x-show="is('deadline_trait')" x-cloak>
                @if ($traitOptions === [])
                    <p class="text-sm text-muted">{{ __('order_routines.selection.trait_none') }}</p>
                @else
                    <x-select-field name="selection_trait" :label="__('order_routines.selection.trait')">
                        <option value="">—</option>
                        @foreach ($traitOptions as $ruleSetLabel => $options)
                            <optgroup label="{{ $ruleSetLabel }}">
                                @foreach ($options as $value => $label)
                                    <option value="{{ $value }}" @selected($traitValue === $value)>{{ $label }}</option>
                                @endforeach
                            </optgroup>
                        @endforeach
                    </x-select-field>
                @endif
            </div>

            <div class="md:col-span-2" x-show="is('service')" x-cloak>
                @if ($serviceOptions === [])
                    <p class="text-sm text-muted">{{ __('order_routines.selection.service_none') }}</p>
                @else
                    <x-select-field name="selection_service" :label="__('order_routines.selection.service')">
                        <option value="">—</option>
                        @foreach ($serviceOptions as $value => $label)
                            <option value="{{ $value }}" @selected($serviceValue === (string) $value)>{{ $label }}</option>
                        @endforeach
                    </x-select-field>
                @endif
            </div>
        </div>
    </x-form-group>

    <x-form-group :legend="__('order_routines.form.defaults')" icon="settings" tone="info" cols="3">
        <x-select-field span="2" name="assigned_user_id" :label="__('order_routines.form.assignee')" :hint="__('order_routines.form.assignee_hint')">
            <option value="">—</option>
            @foreach ($users as $u)
                <option value="{{ $u->sqid }}" @selected((string) old('assigned_user_id', \App\Support\Sqid::encode(\App\Models\Platform\User::class, $routine->assigned_user_id)) === $u->sqid)>{{ $u->name }}</option>
            @endforeach
        </x-select-field>
        <x-select-field name="procedure_template_id" :label="__('order_routines.form.procedure')" :hint="__('order_routines.form.procedure_hint')">
            <option value="">—</option>
            @foreach ($procedureTemplates as $template)
                <option value="{{ $template->sqid }}" @selected((string) old('procedure_template_id', \App\Support\Sqid::encode(\App\Models\Procedure\ProcedureTemplate::class, $routine->procedure_template_id)) === $template->sqid)>{{ $template->displayName() }}</option>
            @endforeach
        </x-select-field>
        <x-input-field name="default_service_minutes"
                       :label="__('Servicedauer (Min.)')"
                       type="number"
                       value="{{ old('default_service_minutes', $routine->default_service_minutes) }}"
                       min="0"
                       max="10080" />
        <x-select-field name="default_priority" :label="__('Priorität')">
            <option value="">—</option>
            @foreach (\App\Enums\Diary\Priority::cases() as $p)
                <option value="{{ $p->value }}" @selected(old('default_priority', $routine->default_priority?->value) === $p->value)>{{ $p->label() }}</option>
            @endforeach
        </x-select-field>
        <x-select-field name="default_location_mode" :label="__('Standort')" required>
            @php($currentLocation = old('default_location_mode', $routine->default_location_mode?->value ?? 'onsite'))
            @foreach (\App\Enums\Diary\LocationMode::cases() as $lm)
                <option value="{{ $lm->value }}" @selected($currentLocation === $lm->value)>{{ $lm->label() }}</option>
            @endforeach
        </x-select-field>
    </x-form-group>

    <x-form-group :legend="__('Wiederholung')" icon="event_repeat" tone="accent" cols="3">
        <x-select-field name="frequency" :label="__('Häufigkeit')" required>
            @php($currentFrequency = old('frequency', $routine->frequency?->value ?? 'monthly'))
            @foreach (\App\Enums\Recurrence\RecurrenceFrequency::cases() as $freq)
                <option value="{{ $freq->value }}" @selected($currentFrequency === $freq->value)>{{ $freq->label() }}</option>
            @endforeach
        </x-select-field>
        <x-input-field name="interval"
                       :label="__('Intervall')"
                       type="number"
                       value="{{ old('interval', $routine->interval ?: 1) }}"
                       required
                       :hint="__('z.B. 2 = alle 2 Wochen/Monate')"
                       min="1"
                       max="365" />
        <div class="fieldset">
            <span class="fieldset-label">{{ __('Wochentage (nur wöchentlich)') }}</span>
            <div class="flex flex-wrap gap-2">
                @foreach (\App\Models\Project\RecurrenceRule::WEEKDAY_CODES as $code)
                    <label class="cursor-pointer">
                        <input type="checkbox" name="byweekday[]" value="{{ $code }}"
                               @checked(in_array($code, (array) old('byweekday', $weekdays), true))
                               class="peer sr-only">
                        <x-status-badge tone="plain" size="md" outline
                                class="transition-colors peer-checked:bg-primary peer-checked:border-primary peer-checked:text-primary-content">
                            {{ __($code) }}
                        </x-status-badge>
                    </label>
                @endforeach
            </div>
        </div>
        <x-input-field name="bymonthday"
                       :label="__('Tag im Monat (1–31)')"
                       type="number"
                       value="{{ old('bymonthday', $routine->bymonthday) }}"
                       :hint="__('Nur bei monatlich/jährlich; klemmt am Monatsende.')"
                       min="1"
                       max="31" />
        <x-input-field name="bymonth"
                       :label="__('Monat (1–12, nur jährlich)')"
                       type="number"
                       value="{{ old('bymonth', $routine->bymonth) }}"
                       min="1"
                       max="12" />
        <div class="fieldset flex items-center gap-2 pt-7">
            <input type="hidden" name="is_active" value="0">
            <input type="checkbox" name="is_active" id="routine_is_active" value="1"
                   @checked(old('is_active', $routine->exists ? $routine->is_active : true))
                   class="checkbox checkbox-primary">
            <label for="routine_is_active" class="text-sm">{{ __('Aktiv') }}</label>
        </div>
        <x-date-range class="md:col-span-2" layout="split" form-control size="md"
                      from-name="starts_on" to-name="ends_on" from-required
                      :from="old('starts_on', $routine->starts_on?->format('Y-m-d') ?? \App\Support\Tz::today()->format('Y-m-d'))"
                      :to="old('ends_on', $routine->ends_on?->format('Y-m-d'))"
                      :from-label="__('Beginnt am') . ' *'"
                      :to-label="__('Endet am (optional, für befristete Generierung)')"
                      :from-error="$errors->first('starts_on')"
                      :to-error="$errors->first('ends_on')" />
    </x-form-group>
</x-modal>
