<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PortalChangeFields.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Customer\PortalChanges;

use App\Enums\Customer\PortalChangeKind;
use App\Enums\Stammdaten\ContactSalutation;
use App\Models\Customer\Customer;
use App\Rules\{Bic, Iban};
use App\Services\Stammdaten\{ContactDetailsWriter, ContactPersons};
use CommonToolkit\Enums\CountryCode;
use CommonToolkit\Helper\Data\{BankHelper, StringHelper};
use Illuminate\Validation\Rule;

/**
 * Felder einer Änderungsmeldung je Art (Feature 218, MVP-2071): Stand des
 * Stamms, Regeln der Portal-Eingabe, eine gemeinsame Normalform für Vergleich
 * und Anzeige und der Schreibweg in den Stamm — Anschrift und Bank nur über
 * den {@see ContactDetailsWriter}, alles andere über das auditierte Modell.
 */
final class PortalChangeFields {
    /** Höchstzahl weiterer Ansprechpartner aus dem Portal, wie im internen Formular. */
    public const int MAX_PERSONS = 20;

    /** Felder eines weiteren Ansprechpartners, die der Kunde pflegt; Bereiche und Geburtstag bleiben intern. */
    public const array PERSON_FIELDS = ['salutation', 'title', 'first_name', 'middle_names', 'last_name', 'email', 'phone', 'primary'];

    public function __construct(private readonly ContactDetailsWriter $writer) {}

    /**
     * Stand des Stamms in der Normalform einer Meldung.
     *
     * @return array<string, mixed>
     */
    public function current(Customer $customer, PortalChangeKind $kind): array {
        $values = match ($kind) {
            PortalChangeKind::Address => (static function (array $address): array {
                return ['address_street' => $address['street'], 'address_zip' => $address['zip'], 'address_city' => $address['city'], 'country' => $address['country']];
            })($customer->postalAddress()),
            PortalChangeKind::ShippingAddress => $customer->shippingAddressFields(),
            PortalChangeKind::BankAccount => (static function (array $bank): array {
                return ['bank_account_holder' => $bank['holder'], 'bank_iban' => $bank['iban'], 'bank_bic' => $bank['bic'], 'bank_name' => $bank['bank']];
            })($customer->bankDetails()),
            PortalChangeKind::Contact, PortalChangeKind::ContactPersons => $customer->only($kind->fields()),
        };
        if ($kind === PortalChangeKind::ContactPersons) {
            $values['contact_persons'] = $customer->contact_persons ?? [];
        }

        return $this->normalize($kind, $values);
    }

    /**
     * Regeln der Portal-Eingabe; Namen wie im internen Formular.
     *
     * @return array<string, list<mixed>>
     */
    public function rules(PortalChangeKind $kind): array {
        $note = ['note' => ['nullable', 'string', 'max:1000']];

        return $note + match ($kind) {
            PortalChangeKind::Address => [
                'address_street' => ['required', 'string', 'max:255'],
                'address_zip' => ['required', 'string', 'max:32'],
                'address_city' => ['required', 'string', 'max:128'],
                'country' => ['nullable', 'string', Rule::enum(CountryCode::class)],
            ],
            PortalChangeKind::ShippingAddress => [
                'shipping_street' => ['nullable', 'string', 'max:255'],
                'shipping_supplement' => ['nullable', 'string', 'max:255'],
                'shipping_zip' => ['nullable', 'string', 'max:32'],
                'shipping_city' => ['nullable', 'string', 'max:128'],
                'shipping_country' => ['nullable', 'string', Rule::enum(CountryCode::class)],
            ],
            PortalChangeKind::BankAccount => [
                'bank_account_holder' => ['required', 'string', 'max:200'],
                'bank_iban' => ['required', 'string', 'max:64', new Iban],
                'bank_bic' => ['nullable', 'string', 'max:32', new Bic],
                'bank_name' => ['nullable', 'string', 'max:200'],
            ],
            PortalChangeKind::Contact => [
                'email' => ['nullable', 'email', 'max:255'],
                'phone' => ['nullable', 'string', 'max:64'],
                'mobile' => ['nullable', 'string', 'max:64'],
                'fax' => ['nullable', 'string', 'max:64'],
                'homepage' => ['nullable', 'url', 'max:255'],
            ],
            PortalChangeKind::ContactPersons => [
                'contact_salutation' => ['nullable', Rule::enum(ContactSalutation::class)],
                'contact_title' => ['nullable', 'string', 'max:64'],
                'contact_first_name' => ['nullable', 'string', 'max:128'],
                'contact_middle_names' => ['nullable', 'string', 'max:128'],
                'contact_last_name' => ['nullable', 'string', 'max:128'],
                'contact_persons' => ['nullable', 'array', 'max:' . self::MAX_PERSONS],
                'contact_persons.*.salutation' => ['nullable', Rule::enum(ContactSalutation::class)],
                'contact_persons.*.title' => ['nullable', 'string', 'max:64'],
                'contact_persons.*.first_name' => ['nullable', 'string', 'max:128'],
                'contact_persons.*.middle_names' => ['nullable', 'string', 'max:128'],
                'contact_persons.*.last_name' => ['nullable', 'string', 'max:128'],
                'contact_persons.*.email' => ['nullable', 'email', 'max:255'],
                'contact_persons.*.phone' => ['nullable', 'string', 'max:64'],
                'contact_persons.*.primary' => ['nullable', 'boolean'],
            ],
        };
    }

    /**
     * Normalform: leere Texte als null, IBAN und BIC über die Toolkit-Normalisierer,
     * Länder groß, Ansprechpartner ohne die intern geführten Felder.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function normalize(PortalChangeKind $kind, array $input): array {
        $values = [];
        foreach ($kind->fields() as $field) {
            $value = StringHelper::trimToNull($input[$field] ?? null);
            $values[$field] = $value === null ? null : match ($field) {
                'country', 'shipping_country' => mb_strtoupper($value),
                'bank_iban' => BankHelper::normalizeIBAN($value),
                'bank_bic' => BankHelper::normalizeBIC($value),
                default => $value,
            };
        }
        if ($kind === PortalChangeKind::ContactPersons) {
            $values['contact_persons'] = $this->persons(is_array($input['contact_persons'] ?? null) ? $input['contact_persons'] : []);
        }

        return $values;
    }

    /**
     * Weichen zwei Stände voneinander ab?
     *
     * @param  array<string, mixed>  $a
     * @param  array<string, mixed>  $b
     */
    public function differs(PortalChangeKind $kind, array $a, array $b): bool {
        return $this->normalize($kind, $a) != $this->normalize($kind, $b);
    }

    /**
     * Schreibt die gemeldeten Werte in den Stamm (Teil-Update, nur Felder der Art).
     *
     * @param  array<string, mixed>  $values
     */
    public function apply(Customer $customer, PortalChangeKind $kind, array $values): void {
        $values = $this->normalize($kind, $values);
        switch ($kind) {
            case PortalChangeKind::Address:
            case PortalChangeKind::ShippingAddress:
            case PortalChangeKind::BankAccount:
                $this->writer->writeInline($customer, $values);
                break;
            case PortalChangeKind::Contact:
                $customer->forceFill($values)->save();
                break;
            case PortalChangeKind::ContactPersons:
                // Bereiche und Geburtstag ergänzt das Modell beim Speichern aus dem bisherigen Eintrag.
                $customer->forceFill($values)->save();
                break;
        }
    }

    /**
     * Zeilen für Prüfung und Portal: Feld, vorher, nachher, geändert. Die IBAN
     * erscheint nur, wenn `$revealIban` gesetzt ist, sonst mit den letzten vier
     * Stellen; `$maskPrevious` hält die frühere IBAN auch dann verdeckt (Auskunft
     * an eine Portalperson: der Stamm gehört dem Kunden, nicht ihr).
     *
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @return list<array{label: string, before: string, after: string, changed: bool}>
     */
    public function rows(PortalChangeKind $kind, array $before, array $after, bool $revealIban = false, bool $maskPrevious = false): array {
        $before = $this->normalize($kind, $before);
        $after = $this->normalize($kind, $after);
        $rows = [];
        foreach ($kind->fields() as $field) {
            $rows[] = $this->row(
                (string) __('validation.attributes.' . $field),
                $this->show($field, $before[$field] ?? null, $revealIban && ! $maskPrevious),
                $this->show($field, $after[$field] ?? null, $revealIban),
                (string) ($before[$field] ?? '') !== (string) ($after[$field] ?? ''),
            );
        }
        if ($kind === PortalChangeKind::ContactPersons) {
            $beforeLines = $this->personLines($before['contact_persons']);
            $afterLines = $this->personLines($after['contact_persons']);
            $rows[] = $this->row((string) __('portal_changes.fields.persons'), $beforeLines, $afterLines, $beforeLines !== $afterLines);
        }

        return $rows;
    }

    /**
     * Ansprechpartner, die nach der Übernahme Bereiche behalten, aber eine
     * Mailadresse tragen, die bisher keine Person mit Bereichen hatte. Der
     * Abgleich ordnet auch über den Namen zu ({@see ContactPersons::keepLocalFields()}):
     * Rechnungen und Mahnungen gingen dann an die gemeldete Adresse.
     *
     * @param  array<string, mixed>  $proposed
     * @return list<array{name: string, email: string, areas: list<string>}>
     */
    public function areaRecipientChanges(Customer $customer, array $proposed): array {
        $known = [];
        foreach (ContactPersons::normalizeAll($customer->contact_persons ?? []) as $person) {
            if (($person['areas'] ?? []) !== [] && ($person['email'] ?? null) !== null) {
                $known[mb_strtolower((string) $person['email'])] = true;
            }
        }
        $changes = [];
        foreach (ContactPersons::keepLocalFields((array) ($customer->contact_persons ?? []), $this->persons((array) ($proposed['contact_persons'] ?? []))) as $person) {
            $areas = ContactPersons::areaKeys($person['areas'] ?? []);
            $email = mb_strtolower(trim((string) ($person['email'] ?? '')));
            if ($areas !== [] && $email !== '' && ! isset($known[$email])) {
                $changes[] = ['name' => (string) ($person['name'] ?? ''), 'email' => $email, 'areas' => $areas];
            }
        }

        return $changes;
    }

    /** Letzte vier Stellen einer IBAN für Listen, Benachrichtigungen und Protokolle. */
    public static function last4(?string $iban): ?string {
        $normalized = BankHelper::normalizeIBAN((string) $iban);

        return $normalized === null ? null : substr($normalized, -4);
    }

    /**
     * @param  array<int|string, mixed>  $rows
     * @return list<array<string, mixed>>
     */
    private function persons(array $rows): array {
        $list = [];
        foreach (ContactPersons::normalizeAll(array_values(array_filter($rows, 'is_array'))) as $entry) {
            $list[] = array_intersect_key($entry, array_flip([...self::PERSON_FIELDS, 'name']));
        }

        return array_slice($list, 0, self::MAX_PERSONS);
    }

    /** @return array{label: string, before: string, after: string, changed: bool} */
    private function row(string $label, string $before, string $after, bool $changed): array {
        return ['label' => $label, 'before' => $before, 'after' => $after, 'changed' => $changed];
    }

    private function show(string $field, mixed $value, bool $revealIban): string {
        $text = (string) ($value ?? '');
        if ($field === 'bank_iban' && $text !== '') {
            return $revealIban ? BankHelper::formatIBAN($text) : (string) __('portal_changes.iban_masked', ['last4' => self::last4($text)]);
        }
        if ($field === 'contact_salutation' && $text !== '') {
            return ContactSalutation::tryFrom($text)?->label() ?? $text;
        }

        return $text;
    }

    /** @param  list<array<string, mixed>>  $persons */
    private function personLines(array $persons): string {
        $lines = [];
        foreach ($persons as $person) {
            $parts = array_filter([
                (string) ($person['name'] ?? ''),
                (string) ($person['email'] ?? ''),
                (string) ($person['phone'] ?? ''),
            ], static fn (string $part): bool => $part !== '');
            $lines[] = implode(' · ', $parts) . (($person['primary'] ?? false) === true ? ' (' . __('portal_changes.fields.primary') . ')' : '');
        }

        return implode("\n", $lines);
    }
}
