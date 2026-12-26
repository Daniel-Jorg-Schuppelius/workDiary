{{--
  Created on   : Sat Dec 19 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : form.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{--
  Öffentliches Anfrageformular (Feature 219, MVP-2074), auch eingebettet.
  Ohne Sitzung und Cookies: Schutz über das versteckte Feld und den
  verschlüsselten Zeitstempel form_state. Erwartet: $form, $company, $core,
  $old, $formState.
--}}
@php
    use App\Http\Controllers\Sales\PublicWebInquiryController;
    /** @var \App\Models\Sales\WebInquiryForm $form */
    $ownOld = is_array($old['values'] ?? null) ? $old['values'] : [];
@endphp
<x-public-page :title="$form->name . ' · ' . $company" referrer="no-referrer" icons main="mx-auto flex max-w-2xl flex-col gap-4 p-4">
    <x-card class="flex flex-col gap-1">
        <h1 class="card-title">{{ $form->name }}</h1>
        <p class="text-sm text-muted">{{ $company }}</p>
    </x-card>

    <x-validation-errors />

    <x-card>
        <form method="POST" action="{{ route('web-inquiry.submit', ['key' => $form->public_key]) }}" class="wd-question-form flex flex-col gap-3">
            <input type="hidden" name="form_state" value="{{ $formState }}">
            {{-- Falle für Automaten: für Menschen und Hilfstechnik unsichtbar. --}}
            <div class="sr-only" aria-hidden="true">
                <label for="wi-{{ PublicWebInquiryController::HONEYPOT }}">{{ __('web_inquiry.public.honeypot') }}</label>
                <input type="text" id="wi-{{ PublicWebInquiryController::HONEYPOT }}" name="{{ PublicWebInquiryController::HONEYPOT }}" value="" tabindex="-1" autocomplete="off">
            </div>

            @foreach ($core as $field)
                @continue($field->key === 'privacy_consent')
                <x-field-input :field="$field" prefix="" :value="$old[$field->key] ?? null" id-prefix="wi-core" />
            @endforeach

            @foreach ($form->fields as $field)
                <x-field-input :field="$field" prefix="values" :value="$ownOld[$field->key] ?? null" id-prefix="wi-own" />
            @endforeach

            <section class="rounded-box border border-base-300 p-3 text-sm" aria-labelledby="wi-privacy-title">
                <h2 id="wi-privacy-title" class="font-semibold">{{ __('web_inquiry.public.privacy_title') }}</h2>
                <p class="mt-1 whitespace-pre-line text-base-content/80">{{ $form->privacy_notice }}</p>
                @php($consent = $core->get('privacy_consent'))
                @if ($consent !== null)
                    <div class="mt-2">
                        <x-field-input :field="new \App\Services\Fields\FieldDefinition($consent->key, $consent->type, $consent->label, required: true)" prefix="" :value="$old['privacy_consent'] ?? null" id-prefix="wi-core" />
                    </div>
                @endif
            </section>

            <div class="flex justify-end">
                <x-button type="submit" tone="primary" icon="send">{{ __('web_inquiry.public.submit') }}</x-button>
            </div>
        </form>
    </x-card>
</x-public-page>
