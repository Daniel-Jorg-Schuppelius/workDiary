{{--
  Created on   : Fri Dec 18 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _show_dialog.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{--
  Kontakt ansehen (MVP-2086) — Modal ohne Formular, auch für gemeinsame
  Kontakte, die die Person nicht ändern darf.
  Variablen: $contact (AddressBookContact)
--}}
@php
    $address = implode(', ', array_filter([...$contact->postalAddressLines(), $contact->postalAddress()['country']]));
@endphp
<x-modal
    :title="$contact->displayName()"
    :eyebrow="$contact->isPersonal() ? __('address_book.book.personal') : __('address_book.book.shared')"
    icon="contacts"
    tone="primary"
    size="md">

    <x-detail-grid>
        <x-detail-grid.row :label="__('address_book.field.company')" :value="$contact->company" class="wrap-break-word" />
        <x-detail-grid.row :label="__('address_book.field.job_title')" :value="$contact->job_title" class="wrap-break-word" />
        <x-detail-grid.row :label="__('address_book.field.email')" :value="$contact->email" class="wrap-break-word" />
        <x-detail-grid.row :label="__('address_book.field.phone')" :value="$contact->phone" />
        <x-detail-grid.row :label="__('address_book.field.mobile')" :value="$contact->mobile" />
        <x-detail-grid.row :label="__('address_book.group.address')" :value="$address" class="wrap-break-word" />
        @if (! $contact->isPersonal())
            <x-detail-grid.row :label="__('address_book.field.shared_by')"
                               :value="($contact->sharer?->name ?? '—') . ($contact->shared_at ? ' · ' . $contact->shared_at->orgTz()->fdate() : '')" />
        @endif
    </x-detail-grid>
    @if (filled($contact->note))
        <p class="mt-4 whitespace-pre-line text-sm">{{ $contact->note }}</p>
    @endif

    @can('update', $contact)
        <x-slot:footerExtra>
            <x-icon-btn icon="edit" size="sm" data-entry-modal-trigger :href="route('address-book.edit', $contact)" show-label>{{ __('address_book.action.edit') }}</x-icon-btn>
        </x-slot:footerExtra>
    @endcan
</x-modal>
