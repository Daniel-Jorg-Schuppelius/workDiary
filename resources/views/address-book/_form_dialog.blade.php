{{--
  Created on   : Fri Dec 18 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _form_dialog.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{--
  Kontakt anlegen/bearbeiten (MVP-2086) — Modal. Neue Kontakte sind persönlich;
  `version` ist der Stand beim Öffnen und deckt konkurrierende Änderungen auf.
  Variablen: $contact (AddressBookContact|null; ungespeichert = Vorbelegung aus einer Mail)
--}}
@php
    $existing = $contact?->exists === true;
@endphp
<x-modal
    :title="$existing ? __('address_book.action.edit') : __('address_book.action.create')"
    :eyebrow="$existing && ! $contact->isPersonal() ? __('address_book.book.shared') : __('address_book.book.personal')"
    icon="contacts"
    tone="primary"
    size="lg"
    :action="$existing ? route('address-book.update', $contact) : route('address-book.store')"
    :method="$existing ? 'PUT' : 'POST'"
    :form-data="['data-entry-form' => '']"
    :submit-label="__('address_book.action.save')">

    @if ($existing)
        <input type="hidden" name="version" value="{{ $contact->version }}">
    @endif

    <x-contact-name-fields :model="$contact" />

    <x-form-group :legend="__('address_book.group.contact')" icon="contact_mail" tone="primary" cols="2">
        <x-input-field name="company" :label="__('address_book.field.company')" maxlength="160" :value="old('company', $contact?->company)" />
        <x-input-field name="job_title" :label="__('address_book.field.job_title')" maxlength="120" :value="old('job_title', $contact?->job_title)" />
        <x-input-field name="email" type="email" span="2" :label="__('address_book.field.email')" maxlength="190" :value="old('email', $contact?->email)" />
        <x-input-field name="phone" type="tel" :label="__('address_book.field.phone')" maxlength="64" :value="old('phone', $contact?->phone)" />
        <x-input-field name="mobile" type="tel" :label="__('address_book.field.mobile')" maxlength="64" :value="old('mobile', $contact?->mobile)" />
    </x-form-group>

    <x-form-group :legend="__('address_book.group.address')" icon="home_pin" tone="ghost" cols="2">
        <x-contact-address-fields :subject="$existing ? $contact : null" with-country />
    </x-form-group>

    <x-form-group :legend="__('address_book.field.note')" icon="sticky_note_2" tone="ghost" cols="1">
        <x-textarea-field name="note" :label="__('address_book.field.note')" rows="3" maxlength="5000" :value="old('note', $contact?->note)" />
    </x-form-group>
</x-modal>
