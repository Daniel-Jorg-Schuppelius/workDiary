{{--
  Created on   : Fri Dec 18 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _import_dialog.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{--
  Umstieg (MVP-2091): Datei hochladen, danach folgt die Vorschau als eigene Seite — übernommen wird erst nach dem Start.
  Variablen: $kind (MailMigrationKind), $folders (list<array{value, label}>), $unavailable (Konten ohne Mail-Import), $maxMb
--}}
@php
    $accept = implode(',', array_map(static fn (string $ext): string => '.' . $ext, $kind->extensions()));
@endphp
<x-modal
    :title="__('mailclient_migration.dialog.import.title', ['kind' => $kind->label()])"
    :eyebrow="__('mailclient_migration.title')"
    icon="move_to_inbox" tone="primary"
    :action="route('mailclient.migration.store', $kind->value)"
    method="POST" enctype="multipart/form-data"
    :submit-label="__('mailclient_migration.dialog.import.submit')">
    <x-form-group :legend="__('mailclient_migration.dialog.import.legend')" icon="upload" tone="primary" cols="1"
                  :description="__('mailclient_migration.dialog.import.hint.' . $kind->value, ['max' => $maxMb])">
        <x-input-field name="file" type="file" :accept="$accept" :label="__('mailclient_migration.field.file')" required />

        @if ($kind === \App\Enums\MailClient\MailMigrationKind::Mail)
            @if ($folders === [])
                <p class="text-sm text-warning" data-mail-migration-no-target>{{ __('mailclient_migration.dialog.import.no_target') }}</p>
            @else
                <x-select-field name="mail_folder_id" :label="__('mailclient_migration.field.folder')" :hint="__('mailclient_migration.dialog.import.folder_hint')" required>
                    @foreach ($folders as $option)
                        <option value="{{ $option['value'] }}">{{ $option['label'] }}</option>
                    @endforeach
                </x-select-field>
                <x-checkbox-field name="mark_read" :label="__('mailclient_migration.field.mark_read')" :checked="true" />
            @endif
            @if ($unavailable->isNotEmpty())
                <div class="text-xs text-muted" data-mail-migration-unavailable>
                    <p class="font-medium">{{ __('mailclient_migration.capability.unavailable_title') }}</p>
                    <ul class="list-disc pl-4">
                        @foreach ($unavailable as $account)
                            <li>{{ $account->name }} — {{ __('mailclient_migration.capability.import_unavailable', ['provider' => $account->provider]) }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif
        @endif

        @if ($kind === \App\Enums\MailClient\MailMigrationKind::Calendar)
            <x-checkbox-field name="is_private" :label="__('mailclient_migration.field.private')" :hint="__('mailclient_migration.dialog.import.private_hint')" :checked="true" />
        @endif
    </x-form-group>
</x-modal>
