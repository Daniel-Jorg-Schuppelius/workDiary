<?php
/*
 * Created on   : Sun Jun 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PartyFormFields.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Http\Requests\Concerns;

use App\Models\Platform\Organization;
use App\Services\Stammdaten\ContactPersons;
use Illuminate\Support\Facades\Auth;

/**
 * Gemeinsame Validierungs-/Normalisierungslogik für "Party"-FormRequests
 * (Kunde, Lieferant, …): Stammdaten, Adresse, Kontakt, Bankverbindung und
 * Kontaktpersonen. Entitätsspezifische Felder (z. B. number-Unique, billable,
 * vendor_number) ergänzt der jeweilige Request über array_merge.
 */
trait PartyFormFields {
    use ContactNameFields;
    use ContactSatelliteFields;

    /**
     * Geteilte Regeln (ohne das entitätsspezifische `number`-Unique).
     *
     * @return array<string, mixed>
     */
    protected function partyBaseRules(): array {
        return $this->addressRules(withCountry: true) + $this->contactNameRules() + [
            'name' => ['required', 'string', 'max:200'],
            'company' => ['nullable', 'string', 'max:200'],
            'vat_id' => ['nullable', 'string', 'max:64'],
            'contact_name' => ['nullable', 'string', 'max:200'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:64'],
            'mobile' => ['nullable', 'string', 'max:64'],
            'fax' => ['nullable', 'string', 'max:64'],
            'homepage' => ['nullable', 'url', 'max:255'],
            'address' => ['nullable', 'string', 'max:1000'],
            // Fehlt das Feld (API-Teil-Update), bleibt die Währung; neu angelegt gilt die Spaltenvorgabe EUR.
            'currency' => ['sometimes', 'required', \Illuminate\Validation\Rule::enum(\CommonToolkit\Enums\CurrencyCode::class)],
            'timezone' => ['nullable', 'string', 'max:64', 'timezone'],
            'color' => ['nullable', 'string', 'max:16', new \App\Rules\ColorValue],
            'comment' => ['nullable', 'string', 'max:5000'],
            'bank_account_holder' => ['nullable', 'string', 'max:200'],
            // Gemeinsame Format-Rules (Vollaudit 2026-07, M39).
            'bank_iban' => ['nullable', 'string', 'max:64', new \App\Rules\Iban()],
            'bank_bic' => ['nullable', 'string', 'max:32', new \App\Rules\Bic()],
            'bank_name' => ['nullable', 'string', 'max:200'],
            'contact_persons' => ['nullable', 'array', 'max:20'],
            'contact_persons.*.salutation' => ['nullable', \Illuminate\Validation\Rule::enum(\App\Enums\Stammdaten\ContactSalutation::class)],
            'contact_persons.*.title' => ['nullable', 'string', 'max:64'],
            'contact_persons.*.first_name' => ['nullable', 'string', 'max:128'],
            'contact_persons.*.middle_names' => ['nullable', 'string', 'max:128'],
            'contact_persons.*.last_name' => ['nullable', 'string', 'max:128'],
            'contact_persons.*.name' => ['nullable', 'string', 'max:200'],
            'contact_persons.*.email' => ['nullable', 'email', 'max:255'],
            'contact_persons.*.phone' => ['nullable', 'string', 'max:64'],
            'contact_persons.*.primary' => ['nullable', 'boolean'],
            // Bereiche und Geburtsdatum (Feature 217): nur Schlüssel des eigenen Katalogs, abgeschaltete bleiben gültig.
            'contact_persons.*.areas' => ['nullable', 'array', 'max:20'],
            'contact_persons.*.areas.*' => ['nullable', 'string', \Illuminate\Validation\Rule::in($this->contactAreaKeys())],
            'contact_persons.*.birth_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:' . \App\Support\Tz::today()->toDateString()],
            'tag_ids' => ['nullable', 'array'],
            'tag_ids.*' => ['integer', new \App\Rules\ExistsInCurrentOrganization('tags')],
            'new_tags' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * Kontaktpersonen normalisieren: leere Zeilen entfernen, Name aus den Teilen
     * bilden bzw. einen bloßen Namen zerlegen (MVP-1137), primary als bool.
     *
     * @return list<array<string, mixed>>
     */
    protected function normalizedContactPersons(): array {
        $persons = $this->input('contact_persons', []);
        $persons = is_array($persons) ? ContactPersons::normalizeAll($persons) : [];
        // Ohne Schalter gibt es kein Geburtsdatum; der Eintrag behält dann den gespeicherten Stand (leer).
        if (! $this->birthdaysEnabled()) {
            $persons = array_map(static function (array $entry): array {
                unset($entry['birth_date']);

                return $entry;
            }, $persons);
        }

        return $persons;
    }

    /** @return list<string> Schlüssel aller Bereiche der Organisation */
    protected function contactAreaKeys(): array {
        $organizationId = $this->currentOrganizationId();

        return $organizationId === null ? [] : array_keys(app(\App\Services\Contacts\ContactAreas::class)->labels($organizationId));
    }

    protected function birthdaysEnabled(): bool {
        $organizationId = $this->currentOrganizationId();

        return $organizationId !== null
            && app(\App\Services\Contacts\ContactAreas::class)->birthdaysEnabled(Organization::query()->find($organizationId));
    }

    /**
     * Geteilte Normalisierung für prepareForValidation (Currency/Country in
     * Großbuchstaben, Kontaktpersonen gefiltert, IBAN/BIC ohne Leerzeichen).
     *
     * @return array<string, mixed>
     */
    protected function partyNormalizedData(): array {
        // Nur Gesendetes: ein API-Teil-Update ohne Währung, Ansprechpartner, Land
        // oder Bank lässt sie stehen (MVP-1700, MVP-1724). Das Formular sendet die
        // Ansprechpartner immer, mindestens eine geleerte Zeile.
        $normalized = [];
        if ($this->has('currency')) {
            $normalized['currency'] = $this->string('currency')->upper()->value() ?: 'EUR';
        }
        if ($this->has('contact_persons')) {
            $normalized['contact_persons'] = $this->normalizedContactPersons();
        }
        // IBAN/BIC über die Toolkit-Normalisierer (Vollaudit 2026-07, N40): Leerzeichen raus, Großbuchstaben, leer → null.
        if ($this->has('country')) {
            $normalized['country'] = $this->string('country')->upper()->value() ?: null;
        }
        if ($this->has('bank_iban')) {
            $normalized['bank_iban'] = \CommonToolkit\Helper\Data\BankHelper::normalizeIBAN((string) $this->input('bank_iban', ''));
        }
        if ($this->has('bank_bic')) {
            $normalized['bank_bic'] = \CommonToolkit\Helper\Data\BankHelper::normalizeBIC((string) $this->input('bank_bic', ''));
        }

        return $normalized;
    }

    protected function currentOrganizationId(): ?int {
        if (app()->bound('currentOrganization')) {
            $organization = app('currentOrganization');
            if ($organization instanceof Organization) {
                return (int) $organization->id;
            }
        }

        $user = Auth::user();

        return $user?->organization_id !== null ? (int) $user->organization_id : null;
    }
}
