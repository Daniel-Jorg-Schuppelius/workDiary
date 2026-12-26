{{--
  Created on   : Fri Dec 18 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _share_dialog.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{--
  Persönlichen Kontakt in das gemeinsame Adressbuch geben (MVP-2086). Gibt es
  dort schon dieselbe Person, entscheidet die Person: eigener Eintrag oder den
  vorhandenen ergänzen (nur leere Felder; der persönliche Kontakt entfällt).
  Variablen: $contact (AddressBookContact), $duplicates (list<AddressBookContact>)
--}}
<x-modal
    :title="__('address_book.share.title')"
    :eyebrow="$contact->displayName()"
    icon="group_add"
    tone="primary"
    size="md"
    :action="route('address-book.share.store', $contact)"
    method="POST"
    :form-data="['data-entry-form' => '']"
    :submit-label="__('address_book.share.submit')">

    <input type="hidden" name="version" value="{{ $contact->version }}">

    <p class="text-sm">{{ __('address_book.share.intro') }}</p>

    @if ($duplicates !== [])
        <div class="alert alert-warning text-sm" role="status">
            <x-icon name="content_copy" />
            <span>{{ __('address_book.share.duplicates', ['count' => count($duplicates)]) }}</span>
        </div>
        <x-form-group :legend="__('address_book.share.decision')" icon="rule" tone="warning" cols="1">
            <label class="flex items-start gap-2 text-sm">
                <input type="radio" name="resolution" value="{{ \App\Services\Contacts\AddressBook\AddressBook::SHARE_SEPARATE }}" class="radio radio-sm mt-0.5" required>
                <span>{{ __('address_book.share.separate') }}</span>
            </label>
            @foreach ($duplicates as $duplicate)
                <label class="flex items-start gap-2 text-sm">
                    <input type="radio" name="resolution" value="{{ \App\Services\Contacts\AddressBook\AddressBook::SHARE_MERGE }}:{{ $duplicate->sqid }}" class="radio radio-sm mt-0.5" required>
                    <span>
                        {{ __('address_book.share.merge', ['name' => $duplicate->displayName()]) }}
                        <span class="block text-xs text-muted">{{ implode(' · ', array_filter([$duplicate->company, $duplicate->email])) }}</span>
                    </span>
                </label>
            @endforeach
        </x-form-group>
    @endif
</x-modal>
