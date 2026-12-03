{{--
  Created on   : Thu Sep 24 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : custom-fields-group.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html

  Formularabschnitt „Weitere Felder" (MVP-868): Eingaben custom[<key>] nach
  dem Schema der Organisation für den Träger; ohne Schema kein Markup.
--}}
@props([
    'model',                 // Trägerklasse (class-string) — Schema der aktuellen Organisation
    'subject' => null,       // vorhandener Datensatz (Werte), null beim Anlegen
])

@php
    $organizationId = $subject?->getAttribute('organization_id') ?? auth()->user()?->getAttribute('organization_id');
    $schema = app(\App\Services\Fields\CustomFieldService::class)->schemaFor($model, $organizationId !== null ? (int) $organizationId : null);
    $values = $subject?->customValues() ?? new \App\Services\Fields\FieldValues;
@endphp
@if (! $schema->isEmpty())
    <x-form-group :legend="__('fields.custom.legend')" icon="dashboard_customize" tone="ghost" cols="2">
        {{-- Nicht angekreuzte Auswahlen senden nichts; die Marke sagt „Abschnitt war im Formular“. --}}
        <input type="hidden" name="custom[_sent]" value="1">
        @foreach ($schema as $field)
            {{-- Ein Wert aus der Zeit eines anderen Feldtyps passt nicht in die Eingabe und bleibt leer. --}}
            <x-field-input :field="$field" prefix="custom" :value="$field->extension !== null || \App\Services\Fields\RetiredFieldValues::fits($field, $values->get($field->key)) ? $values->get($field->key) : null" />
        @endforeach
    </x-form-group>
@endif
