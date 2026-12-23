<?php
/*
 * Created on   : Mon Oct 12 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ContactPersons.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Stammdaten;

use App\Enums\Stammdaten\ContactSalutation;
use App\Models\Audit\AuditLog;
use App\Models\Contacts\ContactArea;
use App\Models\Customer\Customer;
use App\Models\Supplier\Supplier;
use CommonToolkit\Helper\Data\{DateHelper, EmailHelper, JsonHelper, PersonNameHelper, StringHelper};

/**
 * Einträge der Liste weiterer Ansprechpartner (`contact_persons`, MVP-1137).
 * Ein Eintrag trägt Anrede und Namensteile; `name` wird daraus gebildet. Kommt
 * nur `name` (API, Abgleich, Altbestand), zerlegt der Namenszerleger ihn —
 * dieselbe Regel wie beim Hauptansprechpartner.
 *
 * Bereiche (`areas`) und Geburtsdatum (`birth_date`, Feature 217) führt nur
 * workDiary: Ein Eintrag nennt sie nur, wenn die Eingabe sie nennt, und ein
 * Fremdsystem, das sie nicht kennt, löscht sie beim Abgleich nicht.
 */
final class ContactPersons {
    private const array NAME_PARTS = ['title', 'first_name', 'middle_names', 'last_name'];

    /** Felder, die nur workDiary führt (Feature 217). */
    public const array LOCAL_FIELDS = ['areas', 'birth_date'];

    /** Höchstzahl der Bereiche je Eintrag; mehr hat der Katalog einer Organisation selten. */
    private const int MAX_AREAS = 20;

    /**
     * Vollständiger Eintrag oder null, wenn er weder Namen noch E-Mail oder
     * Telefon trägt.
     *
     * @param  array<string, mixed>  $row
     * @return array{salutation: ?string, title: ?string, first_name: ?string, middle_names: ?string, last_name: ?string, name: ?string, email: ?string, phone: ?string, primary: bool, areas?: list<string>, birth_date?: ?string}|null
     */
    public static function normalize(array $row): ?array {
        $parts = [];
        foreach (self::NAME_PARTS as $key) {
            $value = trim((string) ($row[$key] ?? ''));
            $parts[$key] = $value !== '' ? $value : null;
        }
        $salutation = ContactSalutation::tryFrom((string) ($row['salutation'] ?? ''))?->value;

        if (array_filter($parts) === []) {
            $split = PersonNameHelper::split(is_string($row['name'] ?? null) ? $row['name'] : null);
            $salutation ??= $split['salutation'];
            $parts = array_intersect_key($split, array_flip(self::NAME_PARTS));
        }

        $name = PersonNameHelper::join($parts);
        $email = trim((string) ($row['email'] ?? ''));
        $phone = trim((string) ($row['phone'] ?? ''));
        if ($name === '' && $email === '' && $phone === '') {
            return null;
        }

        $entry = [
            'salutation' => $salutation,
            ...$parts,
            'name' => $name !== '' ? $name : null,
            'email' => $email !== '' ? $email : null,
            'phone' => $phone !== '' ? $phone : null,
            'primary' => (bool) ($row['primary'] ?? false),
        ];
        if (array_key_exists('areas', $row)) {
            $entry['areas'] = self::areaKeys($row['areas']);
        }
        if (array_key_exists('birth_date', $row)) {
            $entry['birth_date'] = self::birthDate($row['birth_date']);
        }

        return $entry;
    }

    /**
     * Bereichsschlüssel eines Eintrags: Text oder Liste, ohne Leerwerte und Doppelte.
     *
     * @return list<string>
     */
    public static function areaKeys(mixed $areas): array {
        $keys = [];
        foreach (is_array($areas) ? $areas : [$areas] as $area) {
            $key = is_scalar($area) ? mb_substr(trim((string) $area), 0, 64) : '';
            if ($key !== '' && ! in_array($key, $keys, true)) {
                $keys[] = $key;
            }
        }

        return array_slice($keys, 0, self::MAX_AREAS);
    }

    /** Geburtsdatum als `Y-m-d`; alles andere zählt als leer. */
    public static function birthDate(mixed $value): ?string {
        $value = is_string($value) ? trim($value) : '';
        if ($value === '' || ! DateHelper::isValidDate($value, ['Y-m-d'])) {
            return null;
        }

        return DateHelper::normalizeToIso($value);
    }

    /**
     * Empfänger für einen Bereich (Feature 217, MVP-2066): der Ansprechpartner
     * mit diesem Bereich und gültiger Adresse — ein als primär markierter
     * zuerst —, sonst der Hauptkontakt der Partei. Ein abgeschalteter oder
     * unbekannter Bereich zählt wie keiner. `area` nennt den getroffenen
     * Bereich, beim Rückfall auf den Hauptkontakt ist er null.
     *
     * Hauptkontakt wie {@see \App\Models\Concerns\HasContactAndBankDetails::primaryContact()}:
     * der als primär markierte, sonst der erste Eintrag der Liste; hat er
     * keine gültige Adresse, die Partei mit ihrem Ansprechpartner, zuletzt
     * der erste Eintrag mit Adresse.
     *
     * @return array{salutation: ?string, title: ?string, first_name: ?string, middle_names: ?string, last_name: ?string, name: ?string, email: string, phone: ?string, primary: bool, areas?: list<string>, birth_date?: ?string, area: ?string}|null
     */
    public static function recipientFor(Customer|Supplier $party, ?string $area = null): ?array {
        $entries = self::normalizeAll($party->contact_persons ?? []);
        $reachable = [];
        foreach ($entries as $entry) {
            $email = self::validEmail($entry['email']);
            if ($email !== null) {
                $reachable[] = ['email' => $email] + $entry;
            }
        }

        if ($area !== null && $area !== '') {
            $matches = array_values(array_filter($reachable, static fn (array $entry): bool => in_array($area, $entry['areas'] ?? [], true)));
            if ($matches !== [] && ContactArea::query()->withoutGlobalScopes()->where('organization_id', $party->organization_id)->where('key', $area)->where('is_active', true)->exists()) {
                usort($matches, static fn (array $a, array $b): int => (int) $b['primary'] <=> (int) $a['primary']);

                return [...$matches[0], 'area' => $area];
            }
        }

        $lead = null;
        foreach ($entries as $entry) {
            if ($entry['primary']) {
                $lead = $entry;
                break;
            }
        }
        $lead ??= $entries[0] ?? null;
        $leadEmail = $lead !== null ? self::validEmail($lead['email']) : null;
        if ($lead !== null && $leadEmail !== null) {
            return [...$lead, 'email' => $leadEmail, 'area' => null];
        }

        $email = self::validEmail($party->email);
        if ($email !== null) {
            $main = self::normalize([
                'salutation' => $party->contact_salutation?->value,
                'title' => $party->contact_title,
                'first_name' => $party->contact_first_name,
                'middle_names' => $party->contact_middle_names,
                'last_name' => $party->contact_last_name,
                'name' => $party->contact_name,
                'email' => $email,
                'phone' => $party->phone ?: $party->mobile,
                'primary' => true,
            ]);

            return $main !== null ? [...$main, 'email' => $email, 'area' => null] : null;
        }

        return isset($reachable[0]) ? [...$reachable[0], 'area' => null] : null;
    }

    /**
     * Übernimmt Bereiche und Geburtsdatum aus der bisherigen Liste in Einträge,
     * die sie nicht nennen — Fremdsysteme liefern sie nicht und dürfen sie beim
     * Abgleich nicht löschen. Zugeordnet wird über die E-Mail, sonst den Namen.
     *
     * @param  array<mixed>  $previous
     * @param  array<mixed>  $next
     * @return array<mixed>
     */
    public static function keepLocalFields(array $previous, array $next): array {
        $known = [];
        foreach ($previous as $entry) {
            if (! is_array($entry)) {
                continue;
            }
            $local = array_intersect_key($entry, array_flip(self::LOCAL_FIELDS));
            if ($local === []) {
                continue;
            }
            foreach (self::identities($entry) as $identity) {
                $known[$identity] ??= $local;
            }
        }
        if ($known === []) {
            return $next;
        }

        foreach ($next as $index => $entry) {
            if (! is_array($entry)) {
                continue;
            }
            foreach (self::identities($entry) as $identity) {
                if (isset($known[$identity])) {
                    $next[$index] = $entry + $known[$identity];

                    break;
                }
            }
        }

        return $next;
    }

    /**
     * Audit ohne Geburtsdaten: Das Protokoll steht zehn Jahre und lässt sich
     * wegen der Hash-Kette nicht bereinigen; dass sich ein Datum geändert hat,
     * bleibt sichtbar.
     *
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    public static function redactBirthDates(array $attributes): array {
        if (($attributes['birth_date'] ?? null) !== null) {
            $attributes['birth_date'] = AuditLog::REDACTED;
        }
        $persons = $attributes['contact_persons'] ?? null;
        $list = is_string($persons) && JsonHelper::isValid($persons) ? JsonHelper::decode($persons) : $persons;
        if (! is_array($list)) {
            return $attributes;
        }
        foreach ($list as $index => $entry) {
            if (is_array($entry) && ($entry['birth_date'] ?? null) !== null) {
                $list[$index]['birth_date'] = AuditLog::REDACTED;
            }
        }
        $attributes['contact_persons'] = is_string($persons) ? JsonHelper::encode($list, JSON_UNESCAPED_UNICODE) : $list;

        return $attributes;
    }

    /**
     * @param  array<mixed>  $entry
     * @return list<string>
     */
    private static function identities(array $entry): array {
        $out = [];
        $email = is_string($entry['email'] ?? null) ? mb_strtolower(trim($entry['email'])) : '';
        if ($email !== '') {
            $out[] = 'mail:' . $email;
        }
        $name = is_string($entry['name'] ?? null) ? mb_strtolower(StringHelper::normalizeWhitespace(trim($entry['name']))) : '';
        if ($name !== '') {
            $out[] = 'name:' . $name;
        }

        return $out;
    }

    private static function validEmail(mixed $value): ?string {
        $email = is_string($value) ? StringHelper::trimToNull($value) : null;

        return $email !== null && EmailHelper::isEmail($email) ? $email : null;
    }

    /**
     * @param  iterable<mixed>  $rows
     * @return list<array{salutation: ?string, title: ?string, first_name: ?string, middle_names: ?string, last_name: ?string, name: ?string, email: ?string, phone: ?string, primary: bool, areas?: list<string>, birth_date?: ?string}>
     */
    public static function normalizeAll(iterable $rows): array {
        $list = [];
        foreach ($rows as $row) {
            $entry = is_array($row) ? self::normalize($row) : null;
            if ($entry !== null) {
                $list[] = $entry;
            }
        }

        return $list;
    }

    /**
     * Eintrag aus den Feldern eines Fremdsystems: Anrede als Text („Herr Dr.“,
     * „Frau“) oder Enum-Wert, alle Vornamen in einem Feld (weitere Vornamen
     * dahinter), ein getrennter Titel wird mit dem aus der Anrede zusammengeführt.
     *
     * @return array{salutation: ?string, title: ?string, first_name: ?string, middle_names: ?string, last_name: ?string, name: ?string, email: ?string, phone: ?string, primary: bool}|null
     */
    public static function fromExternal(
        ?string $salutation,
        ?string $firstNames,
        ?string $lastName,
        ?string $title = null,
        ?string $email = null,
        ?string $phone = null,
        bool $primary = false,
    ): ?array {
        $names = explode(' ', StringHelper::normalizeWhitespace(trim((string) $firstNames)), 2);
        $title = trim(((string) $title) . ' ' . ((string) PersonNameHelper::splitSalutation($salutation)['title']));

        return self::normalize([
            'salutation' => ContactSalutation::fromText($salutation)?->value,
            'title' => $title !== '' ? $title : null,
            'first_name' => $names[0] !== '' ? $names[0] : null,
            'middle_names' => $names[1] ?? null,
            'last_name' => $lastName,
            'email' => $email,
            'phone' => $phone,
            'primary' => $primary,
        ]);
    }

    /**
     * Füllt den leeren Hauptansprechpartner einer Partei aus einem Fremdsystem:
     * mit der übergebenen Person, sonst mit dem als primär markierten, sonst
     * dem ersten Eintrag der Liste. Ein gepflegter Hauptansprechpartner bleibt,
     * gespeichert wird nicht.
     *
     * @param  array<string, mixed>|null  $person  normalisierter Eintrag
     */
    public static function adoptPrimary(Customer|Supplier $party, ?array $person = null): bool {
        if (trim((string) $party->contact_name) !== '' || array_filter([$party->contact_first_name, $party->contact_last_name]) !== []) {
            return false;
        }
        $entry = $person;
        if ($entry === null) {
            $list = self::normalizeAll($party->contact_persons ?? []);
            foreach ($list as $candidate) {
                if ($candidate['primary']) {
                    $entry = $candidate;
                    break;
                }
            }
            $entry ??= $list[0] ?? null;
        }
        if ($entry === null || trim((string) ($entry['name'] ?? '')) === '') {
            return false;
        }

        $party->contact_salutation = ContactSalutation::tryFrom((string) ($entry['salutation'] ?? ''));
        $party->contact_title = $entry['title'] ?? null;
        $party->contact_first_name = $entry['first_name'] ?? null;
        $party->contact_middle_names = $entry['middle_names'] ?? null;
        $party->contact_last_name = $entry['last_name'] ?? null;

        return true;
    }

    /**
     * Hauptansprechpartner einer Partei für Fremdsysteme: der Ansprechpartner
     * des Formulars, sonst der als primär markierte, sonst der erste Eintrag
     * der Liste.
     *
     * @return array<string, mixed>|null
     */
    public static function primaryOf(Customer|Supplier $party): ?array {
        if (trim((string) $party->contact_name) !== '') {
            return self::normalize([
                'salutation' => $party->contact_salutation?->value,
                'title' => $party->contact_title,
                'first_name' => $party->contact_first_name,
                'middle_names' => $party->contact_middle_names,
                'last_name' => $party->contact_last_name,
                'name' => $party->contact_name,
                'email' => $party->email,
                'phone' => $party->phone ?: $party->mobile,
                'primary' => true,
            ]);
        }

        $list = self::normalizeAll($party->contact_persons ?? []);
        foreach ($list as $entry) {
            if ($entry['primary']) {
                return $entry;
            }
        }

        return $list[0] ?? null;
    }

    /**
     * Name mit Anrede für die Anzeige, z. B. „Frau Dr. Anna Müller“.
     *
     * @param  array<string, mixed>  $row
     */
    public static function displayName(array $row): string {
        $salutation = ContactSalutation::tryFrom((string) ($row['salutation'] ?? ''));
        $label = $salutation !== null && $salutation !== ContactSalutation::Diverse ? $salutation->label() : '';

        return trim($label . ' ' . (string) ($row['name'] ?? ''));
    }
}
