{{--
  Created on   : Fri Dec 18 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _export_dialog.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{--
  Mail-Export (MVP-2091): ein Ordner, Zeitraum der Kopfzeile, Ergebnis als ZIP mit .eml-Dateien.
  Variablen: $folders (list<array{value, label}>), $from, $to (CarbonImmutable), $max
--}}
<x-modal
    :title="__('mailclient_migration.dialog.export.title')"
    :eyebrow="__('mailclient_migration.title')"
    icon="unarchive" tone="primary"
    :action="route('mailclient.migration.export.store', ['from' => $from->toDateString(), 'to' => $to->toDateString()])"
    method="POST"
    :submit-label="__('mailclient_migration.dialog.export.submit')">
    <x-form-group :legend="__('mailclient_migration.dialog.export.legend')" icon="folder_zip" tone="primary" cols="1"
                  :description="__('mailclient_migration.dialog.export.hint', ['from' => $from->fdate(), 'to' => $to->fdate(), 'max' => $max])">
        @if ($folders === [])
            <p class="text-sm text-warning">{{ __('mailclient_migration.dialog.export.no_source') }}</p>
        @else
            <x-select-field name="mail_folder_id" :label="__('mailclient_migration.field.folder')" required>
                @foreach ($folders as $option)
                    <option value="{{ $option['value'] }}">{{ $option['label'] }}</option>
                @endforeach
            </x-select-field>
        @endif
    </x-form-group>
</x-modal>
