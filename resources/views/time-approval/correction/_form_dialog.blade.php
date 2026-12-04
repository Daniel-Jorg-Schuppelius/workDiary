{{--
  Created on   : Fri Jul 10 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _form_dialog.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html

  Erwartet: $scopeDate, $canCreateForOthers, $members, $projects, $categories, $targetTypes, $actions, $isDialog
--}}
@php
    $isDialog = $isDialog ?? false;
    $timeType = \App\Support\MorphMap::alias(\App\Models\Time\TimeEntry::class);
    $itemTemplate = [
        'target_type' => array_key_first($targetTypes),
        'target_id' => '',
        'action' => array_key_first($actions),
        'date' => old('scope_date', $scopeDate->format('Y-m-d')),
        'start' => '',
        'end' => '',
        'end_date' => '',
        'break_minutes' => '0',
        'minutes' => '',
        'description' => '',
        'project' => '',
        'task' => '',
        'diary_entry' => \App\Services\TimeApproval\TimeCorrectionItemInput::NO_ORDER,
        'activity_type' => \App\Enums\TimeEntry\TimeEntryActivityType::Admin->value,
        'category' => '',
        'billable' => '',
        'note' => '',
    ];
    $itemItems = old('items');
    $itemItems = is_array($itemItems) && $itemItems !== []
        ? array_map(static fn ($row) => array_map(strval(...), array_filter((array) $row, is_scalar(...))) + $itemTemplate, array_values($itemItems))
        : [$itemTemplate];
@endphp

<x-modal
    :title="__('Korrekturantrag anlegen')"
    :eyebrow="__('Korrekturantrag')"
    icon="edit_note"
    tone="primary"
    size="wide"
    :action="route('corrections.store')"
    method="POST"
    :form-data="['data-entry-form' => '']"
    :submit-label="__('Als Entwurf speichern')">
    @if ($isDialog)
        <input type="hidden" name="_dialog_url" value="{{ route('corrections.create') }}">
    @endif

    <x-form-group :legend="__('Antragsdaten')" icon="edit_note" tone="primary" cols="2">
        @if ($canCreateForOthers ?? false)
            <x-select-field name="user_id" span="2" :label="__('Für Mitarbeiter:in')">
                <option value="">{{ __('— mich selbst —') }}</option>
                @foreach ($members as $m)
                    <option value="{{ $m->sqid }}" @selected((string) old('user_id') === $m->sqid)>{{ $m->name }}</option>
                @endforeach
            </x-select-field>
        @endif
        <x-input-field name="scope_date" type="date" :label="__('Bezugsdatum')"
                       :value="old('scope_date', $scopeDate->format('Y-m-d'))" required />
        <x-textarea-field name="reason" span="2" :label="__('Begründung (≥ 20 Zeichen)')"
                          rows="3" minlength="20" maxlength="4000" :value="old('reason')" required />
    </x-form-group>

    <x-form-group :legend="__('time-correction.items.title')" icon="checklist" tone="info">
        <div x-data="correctionItems"
             data-prefix="items"
             data-items="{{ json_encode($itemItems) }}"
             data-template="{{ json_encode($itemTemplate) }}"
             data-errors="{{ json_encode($errors->getMessages()) }}"
             data-time-type="{{ $timeType }}"
             data-targets-url="{{ route('corrections.targets') }}"
             data-options-url="{{ route('corrections.options') }}"
             data-current-order-suffix=" · {{ __('time-correction.order.current') }}"
             class="space-y-3">
            <p class="text-sm text-muted">{{ __('time-correction.items.intro') }}</p>
            <p class="text-sm text-warning" x-show="zoneNote" x-text="zoneNote" x-cloak></p>

            <template x-for="(it, i) in items" :key="i">
                <div class="rounded-box border border-base-300 bg-base-200/40 p-3 space-y-2">
                    <p class="text-error text-sm" x-show="errorFor(i, '')" x-text="errorFor(i, '')" x-cloak></p>
                    <div class="grid gap-2 md:grid-cols-3">
                        <div class="fieldset">
                            <label :for="fieldName(i, 'action')" class="fieldset-label">{{ __('Aktion') }}</label>
                            <select :id="fieldName(i, 'action')" :name="fieldName(i, 'action')" x-model="it.action" @change="actionChanged(it)"
                                    class="select select-sm select-bordered w-full">
                                @foreach ($actions as $val => $label)
                                    <option value="{{ $val }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="fieldset">
                            <label :for="fieldName(i, 'target_type')" class="fieldset-label">{{ __('time-correction.items.kind') }}</label>
                            <select :id="fieldName(i, 'target_type')" :name="fieldName(i, 'target_type')" x-model="it.target_type" @change="typeChanged(it)"
                                    class="select select-sm select-bordered w-full">
                                @foreach ($targetTypes as $cls => $label)
                                    <option value="{{ $cls }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <template x-if="needsTarget(it)">
                            <div class="fieldset">
                                <label :for="fieldName(i, 'target_id')" class="fieldset-label">{{ __('Betroffener Eintrag') }} *</label>
                                <select :id="fieldName(i, 'target_id')" :name="fieldName(i, 'target_id')" x-model="it.target_id" @change="targetChanged(it)"
                                        :aria-describedby="errorId(i, 'target_id')"
                                        class="select select-sm select-bordered w-full">
                                    <option value="">{{ __('Bitte wählen') }}</option>
                                    <template x-for="c in optionsFor(it)" :key="c.id">
                                        <option :value="c.id" x-text="c.label" :selected="c.id === it.target_id"></option>
                                    </template>
                                </select>
                                <p class="text-xs text-muted" x-show="optionsFor(it).length === 0" x-cloak>{{ __('time-correction.items.no_targets') }}</p>
                                @include('time-approval.correction._item_error', ['field' => 'target_id'])
                            </div>
                        </template>
                    </div>

                    <template x-if="showsFields(it)">
                        <div class="space-y-2">
                            <div class="grid gap-2 sm:grid-cols-2 md:grid-cols-4">
                                @include('time-approval.correction._item_input', ['field' => 'date', 'type' => 'date', 'label' => __('Datum')])
                                @include('time-approval.correction._item_input', ['field' => 'start', 'type' => 'time', 'label' => __('Beginn (Uhrzeit)')])
                                @include('time-approval.correction._item_input', ['field' => 'end', 'type' => 'time', 'label' => __('Ende (Uhrzeit)')])
                                @include('time-approval.correction._item_input', ['field' => 'break_minutes', 'type' => 'number', 'label' => __('Pause (Minuten)'), 'min' => 0, 'max' => 600])
                                <template x-if="isLong(it)">
                                    @include('time-approval.correction._item_input', ['field' => 'end_date', 'type' => 'date', 'label' => __('time-correction.items.end_date')])
                                </template>
                            </div>
                            <p class="text-xs text-muted">{{ __('Tipp: Endet die Zeit nach Mitternacht? Einfach die kleinere Uhrzeit eintragen — der Folgetag wird automatisch ergänzt.') }}</p>

                            <template x-if="isBooking(it)">
                                <div class="space-y-2">
                                    <div class="grid gap-2 md:grid-cols-2">
                                        <template x-if="hasNoTimes(it)">
                                            @include('time-approval.correction._item_input', ['field' => 'minutes', 'type' => 'number', 'label' => __('time-correction.items.duration'), 'min' => 1])
                                        </template>
                                        <div class="fieldset">
                                            <label :for="fieldName(i, 'project')" class="fieldset-label">{{ __('Projekt') }}</label>
                                            <select :id="fieldName(i, 'project')" :name="fieldName(i, 'project')" x-model="it.project" @change="projectChanged(it)"
                                                    :aria-describedby="errorId(i, 'project')"
                                                    class="select select-sm select-bordered w-full">
                                                <option value="">{{ __('time-correction.items.no_project') }}</option>
                                                <template x-for="o in currentOption(it, 'project')" :key="o.id">
                                                    <option :value="o.id" x-text="o.label" :selected="o.id === it.project"></option>
                                                </template>
                                                <x-project-options :projects="$projects" />
                                            </select>
                                            @include('time-approval.correction._item_error', ['field' => 'project'])
                                        </div>
                                        <template x-if="tasksFor(it).length > 0">
                                            <div class="fieldset">
                                                <label :for="fieldName(i, 'task')" class="fieldset-label">{{ __('Aufgabe') }}</label>
                                                <select :id="fieldName(i, 'task')" :name="fieldName(i, 'task')" x-model="it.task"
                                                        :aria-describedby="errorId(i, 'task')"
                                                        class="select select-sm select-bordered w-full">
                                                    <option value="">{{ __('Keine Aufgabe') }}</option>
                                                    <template x-for="o in tasksFor(it)" :key="o.id">
                                                        <option :value="o.id" x-text="o.label" :selected="o.id === it.task"></option>
                                                    </template>
                                                </select>
                                                @include('time-approval.correction._item_error', ['field' => 'task'])
                                            </div>
                                        </template>
                                        {{-- Auftrag der Buchung (MVP-1552). --}}
                                        <template x-if="ordersFor(it).length > 0">
                                            <div class="fieldset">
                                                <label :for="fieldName(i, 'diary_entry')" class="fieldset-label">{{ __('Auftrag') }}</label>
                                                <select :id="fieldName(i, 'diary_entry')" :name="fieldName(i, 'diary_entry')" x-model="it.diary_entry"
                                                        :aria-describedby="errorId(i, 'diary_entry')"
                                                        class="select select-sm select-bordered w-full">
                                                    <option value="{{ \App\Services\TimeApproval\TimeCorrectionItemInput::NO_ORDER }}">{{ __('time-correction.order.none') }}</option>
                                                    <template x-for="o in ordersFor(it)" :key="o.id">
                                                        <option :value="o.id" x-text="orderLabel(it, o)" :selected="o.id === it.diary_entry"></option>
                                                    </template>
                                                </select>
                                                @include('time-approval.correction._item_error', ['field' => 'diary_entry'])
                                            </div>
                                        </template>
                                        <template x-if="hasNoProject(it)">
                                            <div class="fieldset">
                                                <label :for="fieldName(i, 'activity_type')" class="fieldset-label">{{ __('Tätigkeitstyp') }}</label>
                                                <select :id="fieldName(i, 'activity_type')" :name="fieldName(i, 'activity_type')" x-model="it.activity_type"
                                                        :aria-describedby="errorId(i, 'activity_type')"
                                                        class="select select-sm select-bordered w-full">
                                                    <template x-for="o in currentOption(it, 'activity_type')" :key="o.id">
                                                        <option :value="o.id" x-text="o.label" :selected="o.id === it.activity_type"></option>
                                                    </template>
                                                    @foreach (\App\Enums\TimeEntry\TimeEntryActivityType::withoutProject() as $type)
                                                        <option value="{{ $type->value }}">{{ $type->label() }}</option>
                                                    @endforeach
                                                </select>
                                                @include('time-approval.correction._item_error', ['field' => 'activity_type'])
                                            </div>
                                        </template>
                                        <div class="fieldset">
                                            <label :for="fieldName(i, 'category')" class="fieldset-label">{{ __('Kategorie') }}</label>
                                            <select :id="fieldName(i, 'category')" :name="fieldName(i, 'category')" x-model="it.category"
                                                    :aria-describedby="errorId(i, 'category')"
                                                    class="select select-sm select-bordered w-full">
                                                <option value="">— {{ __('keine Kategorie') }} —</option>
                                                <template x-for="o in currentOption(it, 'category')" :key="o.id">
                                                    <option :value="o.id" x-text="o.label" :selected="o.id === it.category"></option>
                                                </template>
                                                @foreach ($categories as $c)
                                                    <option value="{{ $c->sqid }}">{{ $c->label }}</option>
                                                @endforeach
                                            </select>
                                            @include('time-approval.correction._item_error', ['field' => 'category'])
                                        </div>
                                        <div class="fieldset">
                                            <label :for="fieldName(i, 'billable')" class="fieldset-label">{{ __('Abrechenbar') }}</label>
                                            <select :id="fieldName(i, 'billable')" :name="fieldName(i, 'billable')" x-model="it.billable"
                                                    :aria-describedby="errorId(i, 'billable')"
                                                    class="select select-sm select-bordered w-full">
                                                <template x-if="isNew(it)">
                                                    <option value="">{{ __('time-correction.items.billable_default') }}</option>
                                                </template>
                                                <option value="1">{{ __('Ja') }}</option>
                                                <option value="0">{{ __('Nein') }}</option>
                                            </select>
                                            @include('time-approval.correction._item_error', ['field' => 'billable'])
                                        </div>
                                    </div>
                                    @include('time-approval.correction._item_textarea', ['field' => 'description', 'label' => __('Beschreibung'), 'maxlength' => 500])
                                </div>
                            </template>
                            <template x-if="!isBooking(it)">
                                @include('time-approval.correction._item_textarea', ['field' => 'note', 'label' => __('Notiz'), 'maxlength' => null])
                            </template>
                        </div>
                    </template>

                    <div class="text-right">
                        <x-icon-btn icon="delete" tone="ghost" size="xs" type="button"
                                    x-show="items.length > 1" @click="remove(i)"
                                    show-label>{{ __('time-correction.items.remove') }}</x-icon-btn>
                    </div>
                </div>
            </template>

            <x-icon-btn icon="add" tone="ghost" size="sm" type="button" show-label @click="add()">
                {{ __('time-correction.items.add') }}
            </x-icon-btn>
        </div>
    </x-form-group>

    <x-validation-errors />
</x-modal>
