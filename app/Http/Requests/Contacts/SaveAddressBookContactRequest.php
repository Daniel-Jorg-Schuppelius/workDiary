<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SaveAddressBookContactRequest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Requests\Contacts;

use App\Http\Requests\BaseFormRequest;
use App\Http\Requests\Concerns\{ContactNameFields, ContactSatelliteFields};
use Illuminate\Validation\Validator;

/**
 * Kontakt im Adressbuch (MVP-2086). `version` ist der Stand beim Öffnen des
 * Formulars; weicht er beim Speichern ab, hat jemand anderes geändert.
 */
class SaveAddressBookContactRequest extends BaseFormRequest {
    use ContactNameFields;
    use ContactSatelliteFields;

    /** @return array<string, mixed> */
    public function rules(): array {
        return self::fieldRules() + [
            'version' => ['nullable', 'integer', 'min:1', 'max:4294967295'],
        ];
    }

    /**
     * Regeln je Kontaktfeld; der Import prüft jede Zeile mit denselben.
     *
     * @return array<string, mixed>
     */
    public static function fieldRules(): array {
        $request = new self;

        return $request->contactNameRules() + $request->addressRules(true) + [
            'company' => ['nullable', 'string', 'max:160'],
            'job_title' => ['nullable', 'string', 'max:120'],
            'email' => ['nullable', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:64'],
            'mobile' => ['nullable', 'string', 'max:64'],
            'note' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /**
     * Ohne Name, Firma und Adresse gibt es nichts, wonach man den Kontakt fände.
     *
     * @return list<callable(Validator): void>
     */
    public function after(): array {
        return [
            function (Validator $validator): void {
                $identifying = ['contact_first_name', 'contact_last_name', 'company', 'email'];
                foreach ($identifying as $field) {
                    if (trim((string) $this->input($field)) !== '') {
                        return;
                    }
                }
                $validator->errors()->add('contact_last_name', (string) __('address_book.validation.identity_required'));
            },
        ];
    }

    protected function prepareForValidation(): void {
        foreach (['country' => $this->string('country')->trim()->upper()->value(), 'email' => $this->string('email')->trim()->value()] as $field => $value) {
            if ($this->has($field)) {
                $this->merge([$field => $value !== '' ? $value : null]);
            }
        }
    }
}
