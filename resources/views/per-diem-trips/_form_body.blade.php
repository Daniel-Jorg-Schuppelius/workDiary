{{--
  Created on   : Fri May 22 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _form_body.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Shared form fields for PerDiemTrip --}}

@php
    $overnight = (string) old('is_overnight', $trip?->is_overnight === null ? '' : (int) $trip->is_overnight);
    // Offene Angabe einer Reise über Mitternacht: ausdrücklich fragen statt vorbelegen, die Beträge hängen daran (MVP-1962).
    $overnightDefault = $trip === null || ($trip->is_overnight === null && ! $trip->crossesMidnight());
@endphp

@if (! empty($eligibility) && ! $eligibility['eligible'])
    <div role="alert" class="alert alert-warning mb-3">
        <x-icon name="warning" />
        <div class="flex-1 text-sm">
            {{ $eligibility['reason'] }}
            ({{ $eligibility['used_days'] }} / {{ $eligibility['limit_days'] }} {{ __('Tage') }})
        </div>
    </div>
@endif

<x-form-group :legend="__('Reise')" icon="restaurant_menu" tone="primary" cols="2">
    <x-select-field name="country" :label="__('Land')" required class="uppercase" data-prefill-from="customer_id" data-prefill-key="country">
        @foreach ($countries as $iso)
            <option value="{{ $iso }}" @selected(old('country', $trip?->country ?? 'DE') === $iso)>{{ $iso }}</option>
        @endforeach
    </x-select-field>
    <x-input-field name="location" :label="__('Ort / Tätigkeitsstätte')" required maxlength="255" :value="old('location', $trip?->location)" :placeholder="__('z. B. Frankfurt am Main')"
                   data-prefill-from="customer_id" data-prefill-key="location" data-prefill-guard :data-prefill-on-load="$trip === null" />
    <x-input-field name="workplace_key" :label="__('Tätigkeitsstätte für die Dreimonatsfrist')" span="2" maxlength="100" list="per-diem-workplaces"
                   :value="old('workplace_key', $trip?->workplace_key)"
                   :hint="__('Leer lassen: der Ort zählt. Bei verschiedenen Schreibweisen derselben Stätte hier denselben Eintrag wählen, damit die Frist richtig zählt.')" />
    <datalist id="per-diem-workplaces">
        @foreach ($workplaceKeys ?? [] as $workplace)
            <option value="{{ $workplace }}"></option>
        @endforeach
    </datalist>
    <x-input-field name="purpose" :label="__('Zweck')" required span="2" maxlength="255" :value="old('purpose', $trip?->purpose)" :placeholder="__('z. B. Workshop, Onsite-Termin, Schulung …')" />
    <x-date-range layout="split" grid-class="contents" form-control size="" type="datetime-local"
                  from-name="started_at" to-name="ended_at"
                  from-id="started_at" to-id="ended_at" required
                  :from-label="__('Beginn')" :to-label="__('Ende')"
                  :from="old('started_at', $trip ? $trip->started_at->orgTz()->format('Y-m-d\\TH:i') : $date . 'T08:00')"
                  :to="old('ended_at', $trip ? $trip->ended_at->orgTz()->format('Y-m-d\\TH:i') : $date . 'T18:00')"
                  :from-error="$errors->first('started_at') ?: null"
                  :to-error="$errors->first('ended_at') ?: null" />
    <x-select-field name="is_overnight" :label="__('expenses.per_diem.overnight')" span="2" :hint="__('expenses.per_diem.overnight_hint')"
                    data-overnight-from="started_at" data-overnight-to="ended_at" :data-overnight-default="$overnightDefault">
        <option value="" @selected($overnight === '')>{{ __('Bitte wählen') }}</option>
        <option value="1" @selected($overnight === '1')>{{ __('Ja') }}</option>
        <option value="0" @selected($overnight === '0')>{{ __('Nein') }}</option>
    </x-select-field>
    <x-checkbox-field name="accommodation_provided" :label="__('Übernachtung wurde vom Arbeitgeber gestellt')" :checked="old('accommodation_provided', $trip?->accommodation_provided ?? false)" :toggle="false" span="2" />
    <x-textarea-field name="notes" :label="__('Notizen')" rows="2" maxlength="5000" span="2" :value="old('notes', $trip?->notes)" />
</x-form-group>

<x-form-group :legend="__('Zuordnung')" icon="link" tone="success" cols="2">
    <x-project-select :label="__('Projekt')" :projects="$projects"
        :selected="(string) old('project_id', \App\Support\Sqid::encode(\App\Models\Project\Project::class, $trip?->project_id))"
        data-depends-on="customer_id" :data-parent="true" />
    <x-select-field name="customer_id" :label="__('Kunde')">
        <option value="">—</option>
        @foreach ($customers as $c)
            {{-- Ort und Land aus der Kundenanschrift (Projektion), Pilot 2026-11-03 --}}
            <option value="{{ $c->sqid }}" @selected((string) old('customer_id', \App\Support\Sqid::encode(\App\Models\Customer\Customer::class, $trip?->customer_id)) === $c->sqid)
                    data-prefill-location="{{ $c->address_city }}" data-prefill-country="{{ strtoupper((string) $c->country) }}">{{ $c->name }}</option>
        @endforeach
    </x-select-field>
    <x-select-field name="travel_log_id" :label="__('Bezug zum Fahrtenbuch')" span="2">
        <option value="">—</option>
        @foreach ($travelLogs as $tl)
            <option value="{{ $tl->sqid }}" @selected((string) old('travel_log_id', \App\Support\Sqid::encode(\App\Models\Travel\TravelLog::class, $trip?->travel_log_id)) === $tl->sqid)>
                {{ $tl->started_at?->fdate() }} · {{ $tl->from_address ?: '?' }} → {{ $tl->to_address ?: '?' }}
            </option>
        @endforeach
    </x-select-field>
</x-form-group>
