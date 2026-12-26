<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : VCardContacts.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Contacts\AddressBook\Transfer;

use App\Models\Contacts\AddressBookContact;
use CommonToolkit\Enums\CountryCode;
use CommonToolkit\Helper\Data\{PersonNameHelper, StringHelper};
use Sabre\VObject\Component\VCard;
use Sabre\VObject\{Document, EofException, Parameter, Property, Reader};
use Sabre\VObject\Parser\MimeDir;

/**
 * vCard 2.1/3.0/4.0 lesen und vCard 3.0 schreiben (sabre/vobject, wie das
 * CardDAV-Plugin). Der Mapper des Plugins bildet auf das Kundenschema ab;
 * das Adressbuch braucht die Namensteile aus `N` und die Funktion aus `TITLE`.
 */
final class VCardContacts {
    public static function looksLikeVCard(string $raw): bool {
        return preg_match('/^\xEF?\xBB?\xBF?\s*BEGIN:VCARD/i', $raw) === 1;
    }

    /**
     * @return list<array<string, string|null>> Zeilen in den Feldnamen des Formulars
     *
     * @throws \Sabre\VObject\ParseException
     */
    public function parse(string $raw, int $max): array {
        if (! mb_check_encoding($raw, 'UTF-8')) {
            $raw = StringHelper::convertToUtf8($raw, StringHelper::detectEncoding($raw) ?: 'Windows-1252');
        }

        // Wie sabre's Splitter, aber andere Komponenten werden übersprungen statt abgewiesen.
        $rows = [];
        $parser = new MimeDir($raw, Reader::OPTION_FORGIVING);
        while (count($rows) <= $max) {
            try {
                $card = $parser->parse();
            } catch (EofException) {
                break;
            }
            if ($card instanceof VCard) {
                $rows[] = $this->row($card);
            }
        }

        return $rows;
    }

    /** @param  iterable<AddressBookContact>  $contacts */
    public function build(iterable $contacts): string {
        $out = '';
        foreach ($contacts as $contact) {
            $card = new VCard([
                'FN' => $contact->displayName(),
                'N' => [(string) $contact->contact_last_name, (string) $contact->contact_first_name, (string) $contact->contact_middle_names, (string) $contact->contact_title, ''],
            ]);
            if (filled($contact->company)) {
                $card->add('ORG', [(string) $contact->company]);
            }
            if (filled($contact->job_title)) {
                $card->add('TITLE', (string) $contact->job_title);
            }
            if (filled($contact->email)) {
                $card->add('EMAIL', (string) $contact->email, ['TYPE' => 'work']);
            }
            if (filled($contact->phone)) {
                $card->add('TEL', (string) $contact->phone, ['TYPE' => ['work', 'voice']]);
            }
            if (filled($contact->mobile)) {
                $card->add('TEL', (string) $contact->mobile, ['TYPE' => 'cell']);
            }
            $address = $contact->postalAddress();
            if ($address['has_any'] || filled($address['country'])) {
                $card->add('ADR', ['', '', (string) $address['street'], (string) $address['city'], '', (string) $address['zip'], (string) $address['country']], ['TYPE' => 'work']);
            }
            if (filled($contact->note)) {
                $card->add('NOTE', (string) $contact->note);
            }
            $out .= $card->convert(Document::VCARD30)->serialize();
        }

        return $out;
    }

    /** @return array<string, string|null> */
    private function row(VCard $card): array {
        $row = [];
        $n = $card->select('N')[0] ?? null;
        if ($n instanceof Property) {
            $parts = $n->getParts(); // [Familienname, Vorname, weitere Vornamen, Präfix, Suffix]
            $prefix = PersonNameHelper::splitSalutation((string) ($parts[3] ?? ''));
            $row = [
                'contact_salutation' => $prefix['salutation'],
                'contact_title' => $prefix['title'],
                'contact_first_name' => (string) ($parts[1] ?? ''),
                'contact_middle_names' => (string) ($parts[2] ?? ''),
                'contact_last_name' => (string) ($parts[0] ?? ''),
            ];
        }
        if (trim(implode('', array_map('strval', $row))) === '') {
            $row = ['contact_name' => $this->text($card, 'FN')];
        }

        $org = $card->select('ORG')[0] ?? null;
        $address = $this->preferred($card, 'ADR');
        $adr = $address?->getParts() ?? [];

        return $row + [
            'company' => $org instanceof Property ? (string) ($org->getParts()[0] ?? '') : null,
            'job_title' => $this->text($card, 'TITLE'),
            'email' => $this->preferred($card, 'EMAIL')?->getValue(),
            'phone' => $this->phone($card, false),
            'mobile' => $this->phone($card, true),
            'note' => $this->text($card, 'NOTE'),
            'address_street' => (string) ($adr[2] ?? ''),
            'address_city' => (string) ($adr[3] ?? ''),
            'address_zip' => (string) ($adr[5] ?? ''),
            'country' => self::country((string) ($adr[6] ?? '')),
        ];
    }

    /** Länder stehen in vCards als Freitext; übernommen wird nur, was eindeutig ein Land ist. */
    public static function country(?string $value): ?string {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        $code = CountryCode::tryFrom(mb_strtoupper($value));
        if ($code === null) {
            try {
                $code = CountryCode::fromGermanName($value);
            } catch (\InvalidArgumentException) {
                return null;
            }
        }

        return $code->value;
    }

    private function text(VCard $card, string $name): ?string {
        $property = $card->select($name)[0] ?? null;

        return $property instanceof Property ? (string) $property->getValue() : null;
    }

    /** Geschäftlich getypte oder als bevorzugt markierte Werte zuerst, sonst der erste. */
    private function preferred(VCard $card, string $name): ?Property {
        $candidates = [];
        foreach ($card->select($name) as $property) {
            if ($property instanceof Property && trim((string) $property->getValue()) !== '') {
                $candidates[] = $property;
            }
        }
        foreach ($candidates as $property) {
            $types = $this->types($property);
            if (in_array('work', $types, true) || in_array('pref', $types, true) || isset($property['PREF'])) {
                return $property;
            }
        }

        return $candidates[0] ?? null;
    }

    private function phone(VCard $card, bool $mobile): ?string {
        $fallback = null;
        foreach ($card->select('TEL') as $property) {
            if (! $property instanceof Property || trim((string) $property->getValue()) === '') {
                continue;
            }
            $types = $this->types($property);
            if (in_array('fax', $types, true)) {
                continue;
            }
            if (in_array('cell', $types, true) === $mobile) {
                if (! $mobile && in_array('work', $types, true)) {
                    return (string) $property->getValue();
                }
                $fallback ??= (string) $property->getValue();
            }
        }

        return $fallback;
    }

    /** @return list<string> */
    private function types(Property $property): array {
        $types = [];
        foreach ($property->parameters() as $parameter) {
            if (! $parameter instanceof Parameter) {
                continue;
            }
            // vCard 2.1 schreibt Typen auch ohne Namen („TEL;WORK;VOICE“).
            if (strtoupper($parameter->name) === 'TYPE' || $parameter->noName) {
                foreach ($parameter->getParts() as $part) {
                    $types[] = strtolower((string) $part);
                }
            }
        }

        return $types;
    }
}
