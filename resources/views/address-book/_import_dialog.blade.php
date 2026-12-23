{{--
  Created on   : Fri Dec 18 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _import_dialog.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{--
  Kontakte importieren (MVP-2086): vCard oder CSV ins persönliche Adressbuch.
  Normales Formular — die Vorschau ist eine eigene Seite, gespeichert wird erst danach.
  Variablen: $maxRows
--}}
<x-modal
    :title="__('address_book.import.title')"
    :eyebrow="__('address_book.book.personal')"
    icon="upload" tone="primary"
    :action="route('address-book.import.preview')"
    method="POST" enctype="multipart/form-data"
    :submit-label="__('address_book.import.preview')">
    <x-form-group :legend="__('address_book.import.title')" icon="upload" tone="primary" cols="1"
                  :description="__('address_book.import.hint', ['max' => $maxRows])">
        <x-input-field name="file" type="file" accept=".vcf,.vcard,.csv,text/vcard,text/csv,text/plain" :label="__('address_book.import.file')" required />
    </x-form-group>
</x-modal>
