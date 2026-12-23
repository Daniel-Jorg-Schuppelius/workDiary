{{--
  Created on   : Sat Dec 19 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _dialog.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Dialog „Änderung melden“ je Art. Erwartet: $kind, $values (Normalform des Stamms), $personRows, $salutations.
     Die IBAN wird nie vorbelegt; Eingaben nach einem Fehler nur im Dialog derselben Art. --}}
@php
    use App\Enums\Customer\PortalChangeKind;

    $dialogId = 'change-dialog-' . $kind->value;
    $own = old('_kind') === $kind->value;
    $value = static fn (string $field): ?string => $own ? old($field) : (is_scalar($values[$field] ?? null) ? (string) $values[$field] : null);
    $action = $kind === PortalChangeKind::BankAccount ? route('customer.changes.store-bank') : route('customer.changes.store', ['kind' => $kind->value]);
@endphp
<x-modal :id="$dialogId" :embedded="false" tone="primary" :icon="$kind->icon()"
    :eyebrow="__('portal_changes.portal.report')" :title="$kind->label()"
    :action="$action" method="POST" :submit-label="__('portal_changes.portal.submit')" autocomplete="off">
    <input type="hidden" name="_kind" value="{{ $kind->value }}">

    @if ($kind === PortalChangeKind::BankAccount)
        <div role="note" class="alert alert-warning mb-3 text-sm">{{ __('portal_changes.portal.bank_notice') }}</div>
    @else
        <p class="mb-3 text-sm text-muted">{{ __('portal_changes.portal.review_notice') }}</p>
    @endif

    <x-form-group :legend="$kind->label()" :icon="$kind->icon()" tone="primary" cols="2">
        @switch($kind)
            @case(PortalChangeKind::Address)
                <x-input-field name="address_street" :id="$dialogId . '-street'" :label="__('validation.attributes.address_street')" :value="$value('address_street')" required maxlength="255" span="2" />
                <x-input-field name="address_zip" :id="$dialogId . '-zip'" :label="__('validation.attributes.address_zip')" :value="$value('address_zip')" required maxlength="32" />
                <x-input-field name="address_city" :id="$dialogId . '-city'" :label="__('validation.attributes.address_city')" :value="$value('address_city')" required maxlength="128" />
                <x-input-field name="country" :id="$dialogId . '-country'" :label="__('validation.attributes.country')" :value="$value('country')" maxlength="2" class="uppercase" />
                @break
            @case(PortalChangeKind::ShippingAddress)
                <x-input-field name="shipping_street" :id="$dialogId . '-street'" :label="__('validation.attributes.shipping_street')" :value="$value('shipping_street')" maxlength="255" span="2" />
                <x-input-field name="shipping_supplement" :id="$dialogId . '-supplement'" :label="__('validation.attributes.shipping_supplement')" :value="$value('shipping_supplement')" maxlength="255" span="2" />
                <x-input-field name="shipping_zip" :id="$dialogId . '-zip'" :label="__('validation.attributes.shipping_zip')" :value="$value('shipping_zip')" maxlength="32" />
                <x-input-field name="shipping_city" :id="$dialogId . '-city'" :label="__('validation.attributes.shipping_city')" :value="$value('shipping_city')" maxlength="128" />
                <x-input-field name="shipping_country" :id="$dialogId . '-country'" :label="__('validation.attributes.shipping_country')" :value="$value('shipping_country')" maxlength="2" class="uppercase"
                    :hint="__('portal_changes.portal.shipping_hint')" />
                @break
            @case(PortalChangeKind::BankAccount)
                <x-input-field name="bank_account_holder" :id="$dialogId . '-holder'" :label="__('validation.attributes.bank_account_holder')" :value="$value('bank_account_holder')" required maxlength="200" span="2" />
                <x-input-field name="bank_iban" :id="$dialogId . '-iban'" :label="__('validation.attributes.bank_iban')" :value="$own ? old('bank_iban') : null" required maxlength="64" span="2" />
                <x-input-field name="bank_bic" :id="$dialogId . '-bic'" :label="__('validation.attributes.bank_bic')" :value="$value('bank_bic')" maxlength="32" />
                <x-input-field name="bank_name" :id="$dialogId . '-bank'" :label="__('validation.attributes.bank_name')" :value="$value('bank_name')" maxlength="200" />
                @break
            @case(PortalChangeKind::Contact)
                <x-input-field name="email" type="email" :id="$dialogId . '-email'" :label="__('validation.attributes.email')" :value="$value('email')" maxlength="255" span="2" />
                <x-input-field name="phone" :id="$dialogId . '-phone'" :label="__('validation.attributes.phone')" :value="$value('phone')" maxlength="64" />
                <x-input-field name="mobile" :id="$dialogId . '-mobile'" :label="__('validation.attributes.mobile')" :value="$value('mobile')" maxlength="64" />
                <x-input-field name="fax" :id="$dialogId . '-fax'" :label="__('validation.attributes.fax')" :value="$value('fax')" maxlength="64" />
                <x-input-field name="homepage" type="url" :id="$dialogId . '-homepage'" :label="__('validation.attributes.homepage')" :value="$value('homepage')" maxlength="255" />
                @break
            @case(PortalChangeKind::ContactPersons)
                <x-select-field name="contact_salutation" :id="$dialogId . '-salutation'" :label="__('validation.attributes.contact_salutation')">
                    <option value="">—</option>
                    @foreach ($salutations as $salutation)
                        <option value="{{ $salutation->value }}" @selected($value('contact_salutation') === $salutation->value)>{{ $salutation->label() }}</option>
                    @endforeach
                </x-select-field>
                <x-input-field name="contact_title" :id="$dialogId . '-title'" :label="__('validation.attributes.contact_title')" :value="$value('contact_title')" maxlength="64" />
                <x-input-field name="contact_first_name" :id="$dialogId . '-first'" :label="__('validation.attributes.contact_first_name')" :value="$value('contact_first_name')" maxlength="128" />
                <x-input-field name="contact_middle_names" :id="$dialogId . '-middle'" :label="__('validation.attributes.contact_middle_names')" :value="$value('contact_middle_names')" maxlength="128" />
                <x-input-field name="contact_last_name" :id="$dialogId . '-last'" :label="__('validation.attributes.contact_last_name')" :value="$value('contact_last_name')" maxlength="128" span="2" />
                @break
        @endswitch
    </x-form-group>

    @if ($kind === PortalChangeKind::ContactPersons)
        <x-form-group :legend="__('validation.attributes.contact_persons')" icon="groups" tone="primary" :description="__('portal_changes.portal.persons_hint')">
            @foreach ($personRows as $index => $person)
                @php
                    $personValue = static fn (string $field): ?string => $own
                        ? (is_scalar(old('contact_persons.' . $index . '.' . $field)) ? (string) old('contact_persons.' . $index . '.' . $field) : null)
                        : (is_scalar($person[$field] ?? null) ? (string) $person[$field] : null);
                    $rowId = $dialogId . '-person-' . $index;
                @endphp
                <fieldset class="grid grid-cols-1 gap-2 rounded-box border border-base-300 p-3 md:grid-cols-3">
                    <legend class="px-1 text-xs font-semibold">{{ __('portal_changes.portal.person', ['number' => $index + 1]) }}</legend>
                    <x-select-field name="contact_persons[{{ $index }}][salutation]" :id="$rowId . '-salutation'" :label="__('stammdaten.contact.salutation')" :error="'contact_persons.' . $index . '.salutation'">
                        <option value="">—</option>
                        @foreach ($salutations as $salutation)
                            <option value="{{ $salutation->value }}" @selected($personValue('salutation') === $salutation->value)>{{ $salutation->label() }}</option>
                        @endforeach
                    </x-select-field>
                    <x-input-field name="contact_persons[{{ $index }}][title]" :id="$rowId . '-title'" :label="__('Titel')" :error="'contact_persons.' . $index . '.title'" :value="$personValue('title')" maxlength="64" />
                    <x-input-field name="contact_persons[{{ $index }}][first_name]" :id="$rowId . '-first'" :label="__('Vorname')" :error="'contact_persons.' . $index . '.first_name'" :value="$personValue('first_name')" maxlength="128" />
                    <x-input-field name="contact_persons[{{ $index }}][middle_names]" :id="$rowId . '-middle'" :label="__('Weitere Vornamen')" :error="'contact_persons.' . $index . '.middle_names'" :value="$personValue('middle_names')" maxlength="128" />
                    <x-input-field name="contact_persons[{{ $index }}][last_name]" :id="$rowId . '-last'" :label="__('Nachname')" :error="'contact_persons.' . $index . '.last_name'" :value="$personValue('last_name')" maxlength="128" />
                    <x-input-field name="contact_persons[{{ $index }}][email]" type="email" :id="$rowId . '-email'" :label="__('E-Mail')" :error="'contact_persons.' . $index . '.email'" :value="$personValue('email')" maxlength="255" />
                    <x-input-field name="contact_persons[{{ $index }}][phone]" :id="$rowId . '-phone'" :label="__('Telefon')" :error="'contact_persons.' . $index . '.phone'" :value="$personValue('phone')" maxlength="64" />
                    <x-checkbox-field name="contact_persons[{{ $index }}][primary]" :id="$rowId . '-primary'" :label="__('Primär')" value="1" :checked="$personValue('primary') === '1'" />
                </fieldset>
            @endforeach
        </x-form-group>
    @endif

    <x-form-group :legend="__('portal_changes.portal.note_legend')" icon="notes" tone="primary">
        <x-textarea-field name="note" :id="$dialogId . '-note'" :label="__('validation.attributes.note')" :value="$own ? old('note') : null" rows="2" maxlength="1000" :hint="__('portal_changes.portal.note_hint')" />
    </x-form-group>
</x-modal>
