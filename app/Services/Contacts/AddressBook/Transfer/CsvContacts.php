<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : CsvContacts.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Contacts\AddressBook\Transfer;

use App\Enums\Stammdaten\ContactSalutation;
use App\Models\Contacts\AddressBookContact;
use App\Support\CsvExport;
use App\Support\Toolkit\CsvFacade;
use CommonToolkit\Helper\Data\PersonNameHelper;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Kontakte als CSV. Gelesen werden die Kopfzeilen der Exporte von Outlook
 * (englisch und deutsch) und Google; geschrieben wird im Outlook-Schema, das
 * beide wieder einlesen.
 */
final class CsvContacts {
    /** Formularfeld → Spaltennamen (klein), geschäftliche vor privaten. */
    private const array COLUMNS = [
        'prefix' => ['title', 'titel', 'anrede', 'name prefix'],
        'contact_first_name' => ['first name', 'vorname', 'given name', 'firstname'],
        'contact_middle_names' => ['middle name', 'weitere vornamen', 'additional name', 'zweiter vorname'],
        'contact_last_name' => ['last name', 'nachname', 'family name', 'lastname', 'surname'],
        'contact_name' => ['name', 'full name', 'display name', 'anzeigename', 'vollständiger name'],
        'company' => ['company', 'firma', 'organization name', 'organization 1 - name', 'organisation', 'unternehmen'],
        'job_title' => ['job title', 'position', 'organization title', 'organization 1 - title', 'funktion'],
        'email' => ['e-mail address', 'e-mail-adresse', 'email', 'e-mail', 'email address', 'e-mail 1 - value', 'primary email'],
        'phone' => ['business phone', 'telefon geschäftlich', 'phone', 'telefon', 'phone 1 - value', 'primary phone', 'home phone', 'telefon privat'],
        'mobile' => ['mobile phone', 'mobiltelefon', 'mobile', 'mobil', 'handy'],
        'note' => ['notes', 'notizen', 'note', 'notiz'],
        'address_street' => ['business street', 'straße geschäftlich', 'street', 'straße', 'strasse', 'address 1 - street', 'home street', 'straße privat'],
        'address_zip' => ['business postal code', 'postleitzahl geschäftlich', 'postal code', 'zip', 'plz', 'postleitzahl', 'address 1 - postal code', 'home postal code', 'postleitzahl privat'],
        'address_city' => ['business city', 'ort geschäftlich', 'city', 'ort', 'stadt', 'address 1 - city', 'home city', 'ort privat'],
        'country' => ['business country/region', 'land/region geschäftlich', 'country', 'land', 'address 1 - country', 'home country/region', 'land/region privat'],
    ];

    /** Kopfzeile des Exports (Outlook, englisch). */
    private const array EXPORT_HEADER = ['Title', 'First Name', 'Middle Name', 'Last Name', 'Company', 'Job Title', 'E-mail Address', 'Business Phone', 'Mobile Phone', 'Business Street', 'Business City', 'Business Postal Code', 'Business Country/Region', 'Notes'];

    /**
     * @return list<array<string, string|null>> Zeilen in den Feldnamen des Formulars
     *
     * @throws \Throwable wenn die Datei kein CSV ist
     */
    public function parse(string $path, int $max): array {
        $rows = [];
        foreach (CsvFacade::streamAssoc($path) as $raw) {
            $lower = [];
            foreach ($raw as $column => $value) {
                $lower[mb_strtolower(trim((string) $column, " \t\n\r\0\x0B\u{FEFF}\""))] ??= trim($value);
            }
            $row = [];
            foreach (self::COLUMNS as $field => $aliases) {
                foreach ($aliases as $alias) {
                    if (($lower[$alias] ?? '') !== '') {
                        $row[$field] = $lower[$alias];
                        break;
                    }
                }
            }
            if ($row === []) {
                continue;
            }
            $rows[] = $this->withPrefix($row);
            if (count($rows) > $max) {
                break;
            }
        }

        return $rows;
    }

    /** @param  iterable<AddressBookContact>  $contacts */
    public function export(string $filename, iterable $contacts): StreamedResponse {
        $rows = (static function () use ($contacts): \Generator {
            foreach ($contacts as $contact) {
                $address = $contact->postalAddress();
                $salutation = $contact->contact_salutation instanceof ContactSalutation && $contact->contact_salutation !== ContactSalutation::Diverse
                    ? $contact->contact_salutation->label() : '';
                yield [
                    trim($salutation . ' ' . (string) $contact->contact_title),
                    (string) $contact->contact_first_name,
                    (string) $contact->contact_middle_names,
                    (string) $contact->contact_last_name,
                    (string) $contact->company,
                    (string) $contact->job_title,
                    (string) $contact->email,
                    (string) $contact->phone,
                    (string) $contact->mobile,
                    (string) $address['street'],
                    (string) $address['city'],
                    (string) $address['zip'],
                    (string) $address['country'],
                    (string) $contact->note,
                ];
            }
        })();

        return CsvExport::streamFromRows($filename, self::EXPORT_HEADER, $rows);
    }

    /**
     * „Herr Dr.“ in Anrede und Titel trennen.
     *
     * @param  array<string, string>  $row
     * @return array<string, string|null>
     */
    private function withPrefix(array $row): array {
        $prefix = $row['prefix'] ?? null;
        unset($row['prefix']);
        if ($prefix !== null) {
            $split = PersonNameHelper::splitSalutation($prefix);
            $row['contact_salutation'] = $split['salutation'];
            $row['contact_title'] = $split['title'];
        }
        if (isset($row['country'])) {
            $row['country'] = VCardContacts::country($row['country']);
        }

        return $row;
    }
}
