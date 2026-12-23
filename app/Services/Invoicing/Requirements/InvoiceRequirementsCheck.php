<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : InvoiceRequirementsCheck.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Invoicing\Requirements;

use CommonToolkit\Enums\Month;
use CommonToolkit\Helper\Data\{DateTokenizer, NumberHelper, StringHelper, TaxNumberHelper, VatNumberHelper};

/**
 * Pflichtangaben einer Rechnung als PDF oder Bild (Feature 208, MVP-2079):
 * § 14 Abs. 4 Satz 1 UStG, bis 250 Euro die verkürzte Liste nach § 33 UStDV,
 * dazu der Übergang zur E-Rechnung nach § 27 Abs. 38 UStG. Reine
 * Textauswertung ohne Datenbank; die Fälle unter
 * tests/Fixtures/invoice-requirements frieren sie ein.
 *
 * Nicht geprüft: der Aufbewahrungshinweis (§ 14 Abs. 4 Satz 1 Nr. 9, nur
 * gegenüber Privatpersonen) und § 3c UStG, den der Text nicht verrät.
 *
 * @phpstan-type RequirementItem array{key: string, status: string, value: mixed, format: string, note: ?string}
 * @phpstan-type AddressBlock array{name: string, street: string, zip: string, city: string, country: ?string, inline: bool}
 */
final class InvoiceRequirementsCheck {
    public const string FOUND = 'found';

    public const string MISSING = 'missing';

    public const string UNCERTAIN = 'uncertain';

    public const string SCOPE_FULL = 'full';

    public const string SCOPE_SMALL_AMOUNT = 'small_amount';

    /** § 33 UStDV: Gesamtbetrag bis einschließlich 250 Euro. */
    public const float SMALL_AMOUNT_LIMIT = 250.0;

    /** § 27 Abs. 38 UStG: ab Leistungen dieses Jahres nur noch übergangsweise ohne E-Rechnung. */
    public const int TRANSITION_NOTICE_YEAR = 2027;

    public const int TRANSITION_WARNING_YEAR = 2028;

    /** Befreiungshinweise; die Reihenfolge entscheidet, § 13b und § 6a schließen § 33 UStDV aus. */
    private const array EXEMPTIONS = [
        'reverse_charge' => '/Steuerschuldnerschaft\s+des\s+Leistungsempf(?:ä|ae)ngers|Reverse[\s-]?Charge|§\s*13b\s*UStG|Umkehr\s+der\s+Steuerschuld/iu',
        'intra_community' => '/innergemeinschaftliche\s+Lieferung|§\s*6a\s*UStG|§\s*4\s*Nr\.?\s*1\s*b(?![\p{L}])/iu',
        'export' => '/Ausfuhrlieferung|steuerfreie\s+Ausfuhr|§\s*4\s*Nr\.?\s*1\s*a(?![\p{L}])|§\s*6\s+UStG/iu',
        'small_business' => '/§\s*19\s*(?:Abs\.?\s*1\s*)?UStG|Kleinunternehmer/iu',
        'exempt' => '/steuerfrei(?:e[nr]?)?\s+(?:nach|gem(?:\.|äß|aess))\s*§\s*4|§\s*4\s*Nr\.?\s*\d+\s*[a-z]?\s*UStG|umsatzsteuerfrei|von\s+der\s+Umsatzsteuer\s+befreit/iu',
    ];

    private const string CREDIT_NOTE_TITLE = '/^[ \t]*Gutschrift(?![\p{L}])/imu';

    private const string SUPPLY_EQUALS_ISSUE = '/(?:Leistungs|Liefer(?:ungs)?)(?:datum|zeitpunkt)\s+(?:entspricht|ist|=|gleich)\s+(?:dem\s+)?(?:Rechnungs|Ausstellungs)datum/iu';

    private const string SUPPLY_LABEL = '/(?<![\p{L}])(?:Leistungsdatum|Leistungszeitpunkt|Liefer(?:ungs)?datum|Liefertag|Leistungs(?:zeitraum|zeit|monat)|Liefer(?:zeitraum|monat)|Abrechnungszeitraum|Zeitraum|Datum\s+der\s+(?:Leistung|Lieferung)|Leistung(?:\s+erbracht)?\s+(?:am|vom|im))\s*[:.]?\s*(?<rest>[^\n]*)/iu';

    private const string RATE = '/(?<![\d,.])(\d{1,2}(?:[.,]\d{1,2})?)\s*%\s*(?:MwSt|USt|Umsatzsteuer|Mehrwertsteuer|VAT)|(?:MwSt|USt|Umsatzsteuer|Mehrwertsteuer|Steuersatz|VAT)\.?\s*(?:\(\s*)?(?:von\s+)?(\d{1,2}(?:[.,]\d{1,2})?)\s*%/iu';

    private const string QUANTITY = '/(?<![\d.,])\d{1,6}(?:[.,]\d{1,3})?\s*(?:Stk\.?|Stück|St\.|Std\.?|Stunden?|h|kg|l|Liter|m²|m2|m³|m3|lfm|km|m|Pausch(?:ale)?\.?|pauschal|psch\.?|Monate?|Mon\.|Tage?|Lizenz(?:en)?|Einheit(?:en)?|ME|pcs\.?|x)(?![\p{L}\d²³])/iu';

    private const string PAYMENT_TERMS = '/zahlbar|Zahlungsziel|Skonto|f(?:ä|ae)llig|netto\s+Kasse/iu';

    private const string LINE_HEADER = '/(?<![\p{L}])(?:Pos\.?|Position|Menge|Anzahl|Bezeichnung|Beschreibung|Artikel|Leistung)(?![\p{L}])/iu';

    /** PLZ und Ort; vierstellige Postleitzahlen nur mit Länderkennung oder Länderzeile darunter. */
    private const string POSTAL = '/(?<![\p{L}\d\/.\-])(?:(?<cc>D|DE|A|AT|CH|B|BE|L|LU|DK)-\s?)?(?<zip>\d{4,5})\s+(?<city>\p{Lu}[\p{L}.\-]*(?:[ ][\p{L}.\-()\/]+){0,3}?)(?=\s{2,}|\s*[·•|,;]|\s*$)/mu';

    private const array COUNTRY_PREFIXES = ['D' => 'DE', 'DE' => 'DE', 'A' => 'AT', 'AT' => 'AT', 'CH' => 'CH', 'B' => 'BE', 'BE' => 'BE', 'L' => 'LU', 'LU' => 'LU', 'DK' => 'DK'];

    private const array COUNTRY_LINES = [
        'DE' => '/^(?:Deutschland|Germany)$/iu',
        'AT' => '/^(?:Österreich|Oesterreich|Austria)$/iu',
        'CH' => '/^(?:Schweiz|Switzerland|Suisse)$/iu',
        'FR' => '/^(?:Frankreich|France)$/iu',
        'IT' => '/^(?:Italien|Italia|Italy)$/iu',
        'NL' => '/^(?:Niederlande|Nederland|Netherlands)$/iu',
        'BE' => '/^(?:Belgien|Belgique|Belgium)$/iu',
        'LU' => '/^(?:Luxemburg|Luxembourg)$/iu',
        'DK' => '/^(?:Dänemark|Danmark|Denmark)$/iu',
        'PL' => '/^(?:Polen|Polska|Poland)$/iu',
        'ES' => '/^(?:Spanien|España|Spain)$/iu',
    ];

    /** Wörter nach einer Zahl, die kein Ort sind („12 Stunden“, „250 Euro“). */
    private const string NOT_A_CITY = '/^(?:Stk|Stück|Std|Stunden?|Euro|EUR|Tage?n?|Monate?n?|Lizenzen|Pauschal|Positionen|Seiten?|Kunden|Artikel)(?![\p{L}])/iu';

    private const string STREET = '/(?:stra(?:ß|ss)e|str\.|weg|platz|allee|gasse|ring|damm|ufer|chaussee|markt|Postfach)|\d+\s*[a-zA-Z]?(?:\s*[-\/]\s*\d+\s*[a-zA-Z]?)?$/iu';

    private const string NOT_A_NAME = '/^(?:Herrn?|Frau|Firma|z\.?\s?Hd\.?.*|Attn\.?.*|c\/o.*|An|To|Rechnungs(?:empfänger|anschrift|adresse)\s*:?)$/iu';

    /** Rechtsformen und Füllwörter zählen beim Namensvergleich nicht. */
    private const array LEGAL_FORMS = [
        'gmbh', 'mbh', 'ag', 'kg', 'ohg', 'ug', 'gbr', 'ek', 'e', 'k', 'kfm', 'co', 'haftungsbeschraenkt', 'se', 'kgaa',
        'partg', 'mbb', 'ev', 'v', 'ltd', 'inc', 'llc', 'sarl', 'sas', 'srl', 'spa', 'bv', 'nv', 'gesellschaft', 'mit',
        'beschraenkter', 'haftung', 'und',
    ];

    /**
     * @param  array<string, mixed>  $fields  Werte der Erkennung: number, issued_on, net, tax, gross, tax_rate,
     *                                        currency, tax_breakdown, lines (Anzahl), number_hint, ai (Felder aus dem KI-Rückfall)
     * @param  array<string, mixed>  $own  Stammdaten der Organisation: name, street, zip, city, country, vat_id, tax_number
     * @return array{scope: string, scope_reason: ?string, items: list<RequirementItem>, transition: array{level: string, year: int, basis: string}|null}
     */
    public static function analyze(string $text, array $fields, array $own): array {
        $text = str_replace(["\r\n", "\r", "\u{00A0}"], ["\n", "\n", ' '], $text);
        $lines = StringHelper::lines($text);
        $ai = array_values(array_filter((array) ($fields['ai'] ?? []), 'is_string'));
        $creditNote = preg_match(self::CREDIT_NOTE_TITLE, mb_substr($text, 0, 4000)) === 1;
        $exemption = self::exemption($text);
        $gross = self::decimal($fields['gross'] ?? null);
        $currency = strtoupper(trim((string) ($fields['currency'] ?? ''))) ?: 'EUR';

        $parties = self::parties($lines, $text, $own, $creditNote);
        $taxId = self::taxId($text, $own, $creditNote);
        $supplyDate = self::supplyDate($lines, $text, $fields);

        $scopeReason = null;
        $small = false;
        if ($gross !== null && abs($gross) <= self::SMALL_AMOUNT_LIMIT) {
            $scopeReason = match (true) {
                $currency !== 'EUR' => 'currency',
                in_array($exemption, ['reverse_charge', 'intra_community'], true) => $exemption,
                default => null,
            };
            $small = $scopeReason === null;
        }

        if ($small) {
            $items = [
                $parties['supplier'],
                self::issueDate($fields, $ai),
                self::supply($lines, $fields),
                self::total($fields, $ai, $currency),
                self::taxRate($text, $fields, $exemption),
            ];
        } else {
            $items = [
                $parties['supplier'],
                $parties['recipient'],
                $taxId['item'],
                self::issueDate($fields, $ai),
                self::invoiceNumber($fields, $ai),
                self::supply($lines, $fields),
                $supplyDate['item'],
                self::netByRate($text, $fields, $ai, $exemption, $currency),
                self::tax($text, $fields, $ai, $exemption, $currency),
            ];
            if ($creditNote) {
                $items[] = self::item('credit_note', self::FOUND, 'Gutschrift', 'text', 'credit_note_roles');
            }
        }

        $country = $taxId['foreign_country'] ?? $parties['counterparty_country'];

        return [
            'scope' => $small ? self::SCOPE_SMALL_AMOUNT : self::SCOPE_FULL,
            'scope_reason' => $scopeReason,
            'items' => $items,
            'transition' => $small ? null : self::transition($country, $own, $gross, $currency, $supplyDate['year'], $fields),
        ];
    }

    /** Erster Befreiungshinweis im Text (Schlüssel aus {@see EXEMPTIONS}). */
    public static function exemption(string $text): ?string {
        foreach (self::EXEMPTIONS as $kind => $pattern) {
            if (preg_match($pattern, $text) === 1) {
                return $kind;
            }
        }

        return null;
    }

    /**
     * Inländische B2B-Rechnung über 250 Euro mit Leistung ab 2027 (§ 27 Abs. 38 UStG).
     * Der Empfänger kennt den Vorjahresumsatz des Ausstellers nicht: 2027 Hinweis, ab 2028 Warnung.
     *
     * @param  array<string, mixed>  $own
     * @param  array<string, mixed>  $fields
     * @return array{level: string, year: int, basis: string}|null
     */
    private static function transition(?string $country, array $own, ?float $gross, string $currency, ?int $supplyYear, array $fields): ?array {
        $ownCountry = strtoupper(trim((string) ($own['country'] ?? ''))) ?: 'DE';
        if ($gross === null || $currency !== 'EUR' || abs($gross) <= self::SMALL_AMOUNT_LIMIT || $ownCountry !== 'DE' || $country !== 'DE') {
            return null;
        }
        $basis = 'supply_date';
        $year = $supplyYear;
        if ($year === null) {
            $issued = self::text($fields['issued_on'] ?? null);
            $year = $issued !== null && preg_match('/^(\d{4})-/', $issued, $m) === 1 ? (int) $m[1] : null;
            $basis = 'issue_date';
        }
        if ($year === null || $year < self::TRANSITION_NOTICE_YEAR) {
            return null;
        }

        return ['level' => $year >= self::TRANSITION_WARNING_YEAR ? 'warning' : 'notice', 'year' => $year, 'basis' => $basis];
    }

    /**
     * Leistender Unternehmer und Leistungsempfänger. Bei einer Gutschrift rechnet
     * der Empfänger ab: Die eigene Organisation gilt dann als leistender Unternehmer.
     *
     * @param  list<string>  $lines
     * @param  array<string, mixed>  $own
     * @return array{supplier: RequirementItem, recipient: RequirementItem, counterparty_country: ?string}
     */
    private static function parties(array $lines, string $text, array $own, bool $creditNote): array {
        $ownName = trim((string) ($own['name'] ?? ''));
        $ownZip = trim((string) ($own['zip'] ?? ''));
        $ownCity = self::key((string) ($own['city'] ?? ''));
        $ownBlock = null;
        $foreign = [];
        foreach (self::addressBlocks($lines) as $block) {
            $isOwn = ($ownZip !== '' && $block['zip'] === $ownZip && self::key($block['city']) === $ownCity)
                || ($ownName !== '' && $block['name'] !== '' && self::sameName($block['name'], $ownName));
            if ($isOwn) {
                $ownBlock ??= $block;
            } else {
                $foreign[] = $block;
            }
        }
        // Absenderzeile zuerst; ohne eigene Anschrift steht der Empfänger meist oben, der Aussteller im Fuß.
        $inline = array_values(array_filter($foreign, static fn (array $block): bool => $block['inline']));
        $counterparty = $inline[0] ?? ($ownBlock !== null ? ($foreign[0] ?? null) : ($foreign !== [] ? $foreign[array_key_last($foreign)] : null));
        $other = null;
        foreach ($foreign as $block) {
            if ($counterparty === null || self::blockKey($block) !== self::blockKey($counterparty)) {
                $other = $block;

                break;
            }
        }

        $ownKey = $creditNote ? 'supplier' : 'recipient';
        $counterKey = $creditNote ? 'recipient' : 'supplier';
        $ownItem = self::ownPartyItem($ownKey, $ownBlock, $other, $text, $own);
        $counterItem = match (true) {
            $counterparty === null => self::item($counterKey, self::MISSING),
            $counterparty['name'] !== '' && $counterparty['street'] !== '' => self::item($counterKey, self::FOUND, self::formatBlock($counterparty)),
            default => self::item($counterKey, self::UNCERTAIN, self::formatBlock($counterparty), 'text', 'address_incomplete'),
        };

        return [
            'supplier' => $creditNote ? $ownItem : $counterItem,
            'recipient' => $creditNote ? $counterItem : $ownItem,
            'counterparty_country' => $counterparty['country'] ?? null,
        ];
    }

    /**
     * Die Organisation auf der Rechnung, verglichen mit ihren Stammdaten.
     *
     * @param  AddressBlock|null  $block
     * @param  AddressBlock|null  $other
     * @param  array<string, mixed>  $own
     * @return RequirementItem
     */
    private static function ownPartyItem(string $key, ?array $block, ?array $other, string $text, array $own): array {
        $ownName = trim((string) ($own['name'] ?? ''));
        $ownZip = trim((string) ($own['zip'] ?? ''));
        $ownStreet = self::streetKey((string) ($own['street'] ?? ''));
        if ($block !== null) {
            $nameOk = $ownName === '' || ($block['name'] !== '' && self::sameName($block['name'], $ownName)) || self::mentions($text, $ownName);
            $addressOk = $ownZip === '' || (
                $block['zip'] === $ownZip
                && self::key($block['city']) === self::key((string) ($own['city'] ?? ''))
                && ($ownStreet === '' || $block['street'] === '' || self::streetKey($block['street']) === $ownStreet)
            );

            return match (true) {
                $nameOk && $addressOk => self::item($key, self::FOUND, self::formatBlock($block), 'text', $ownZip === '' ? 'no_master_address' : null),
                ! $nameOk => self::item($key, self::UNCERTAIN, self::formatBlock($block), 'text', 'name_differs'),
                default => self::item($key, self::UNCERTAIN, self::formatBlock($block), 'text', 'address_differs'),
            };
        }
        if ($ownName !== '' && self::mentions($text, $ownName)) {
            return self::item($key, self::UNCERTAIN, $ownName, 'text', 'address_missing');
        }
        if ($other !== null) {
            return self::item($key, self::UNCERTAIN, self::formatBlock($other), 'text', 'other_party');
        }

        return self::item($key, self::MISSING);
    }

    /**
     * Anschriften im Text: Absenderzeile („Name · Straße 1 · 12345 Ort“) oder
     * Block aus Name, Straße und PLZ/Ort untereinander.
     *
     * @param  list<string>  $lines
     * @return list<AddressBlock>
     */
    private static function addressBlocks(array $lines): array {
        $blocks = [];
        foreach ($lines as $index => $line) {
            if (preg_match_all(self::POSTAL, $line, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE) < 1) {
                continue;
            }
            foreach ($matches as $match) {
                $city = trim((string) $match['city'][0]);
                $zip = (string) $match['zip'][0];
                $prefix = strtoupper($match['cc'][0]);
                $country = self::COUNTRY_PREFIXES[$prefix] ?? null;
                $next = self::nextLine($lines, $index);
                foreach (self::COUNTRY_LINES as $code => $pattern) {
                    if (preg_match($pattern, $next) === 1) {
                        $country = $code;
                    }
                }
                // Fünfstellig ohne Kennung ist eine deutsche PLZ; vierstellig braucht einen Hinweis aufs Ausland.
                $valid = strlen($zip) === 5 ? in_array($country, [null, 'DE', 'FR', 'IT', 'ES', 'PL'], true) : $country !== null && $country !== 'DE';
                if (! $valid || preg_match(self::NOT_A_CITY, $city) === 1) {
                    continue;
                }
                $country ??= 'DE';

                $before = trim(substr($line, 0, (int) $match[0][1]), " \t·•|,;-–");
                $segments = $before === '' ? [] : array_values(array_filter(
                    array_map('trim', preg_split('/\s*[·•|]\s*|\s*,\s*|\s+[-–]\s+|\s{3,}/u', $before) ?: []),
                    static fn (string $segment): bool => $segment !== '',
                ));
                if (count($segments) >= 2) {
                    $street = '';
                    foreach (array_reverse($segments) as $segment) {
                        if (preg_match(self::STREET, $segment) === 1) {
                            $street = $segment;

                            break;
                        }
                    }
                    $name = $segments[0] !== $street ? $segments[0] : '';
                    $blocks[] = ['name' => $name, 'street' => $street, 'zip' => $zip, 'city' => $city, 'country' => $country, 'inline' => true];

                    continue;
                }

                [$name, $street] = self::blockAbove($lines, $index);
                $blocks[] = ['name' => $name, 'street' => $street, 'zip' => $zip, 'city' => $city, 'country' => $country, 'inline' => false];
            }
        }

        $unique = [];
        foreach ($blocks as $block) {
            $unique[self::blockKey($block)] ??= $block;
        }

        return array_values($unique);
    }

    /**
     * Name und Straße über einer PLZ-Zeile (erste Spalte, höchstens vier Zeilen).
     *
     * @param  list<string>  $lines
     * @return array{0: string, 1: string}
     */
    private static function blockAbove(array $lines, int $index): array {
        $name = '';
        $street = '';
        for ($i = $index - 1, $seen = 0; $i >= 0 && $seen < 4; $i--) {
            $cell = trim((string) (preg_split('/\s{3,}/u', trim($lines[$i]))[0] ?? ''));
            if ($cell === '') {
                if ($seen > 0) {
                    break;
                }

                continue;
            }
            $seen++;
            if ($street === '' && preg_match(self::STREET, $cell) === 1) {
                $street = $cell;

                continue;
            }
            if (preg_match('/\p{L}/u', $cell) !== 1 || preg_match(self::NOT_A_NAME, $cell) === 1) {
                continue;
            }
            $name = $cell;

            break;
        }

        return [$name, $street];
    }

    /** @param  list<string>  $lines */
    private static function nextLine(array $lines, int $index): string {
        for ($i = $index + 1; $i < count($lines); $i++) {
            $cell = trim((string) (preg_split('/\s{3,}/u', trim($lines[$i]))[0] ?? ''));
            if ($cell !== '') {
                return $cell;
            }
        }

        return '';
    }

    /**
     * Steuernummer oder USt-IdNr. des leistenden Unternehmers (§ 14 Abs. 4 Satz 1 Nr. 2 UStG).
     *
     * @param  array<string, mixed>  $own
     * @return array{item: RequirementItem, foreign_country: ?string}
     */
    private static function taxId(string $text, array $own, bool $creditNote): array {
        $vatIds = self::vatIds($text);
        $taxNumbers = self::taxNumbers($text);
        $ownVat = VatNumberHelper::normalize(trim((string) ($own['vat_id'] ?? '')));
        $ownTaxNumber = TaxNumberHelper::normalize(trim((string) ($own['tax_number'] ?? '')));

        $foreignVat = array_filter($vatIds, static fn (string $vat): bool => $vat !== $ownVat, ARRAY_FILTER_USE_KEY);
        $foreignTaxNumbers = array_filter($taxNumbers, static fn (string $normalized): bool => $normalized !== $ownTaxNumber, ARRAY_FILTER_USE_KEY);
        $ownFound = $ownVat !== '' && isset($vatIds[$ownVat]) ? $ownVat : ($ownTaxNumber !== '' && isset($taxNumbers[$ownTaxNumber]) ? $taxNumbers[$ownTaxNumber] : null);
        $foreignCountry = $foreignVat !== [] ? substr((string) array_key_first($foreignVat), 0, 2) : ($foreignTaxNumbers !== [] ? 'DE' : null);

        $validForeign = array_keys(array_filter($foreignVat));
        $item = match (true) {
            $creditNote && $ownFound !== null => self::item('tax_id', self::FOUND, $ownFound),
            $creditNote && ($foreignVat !== [] || $foreignTaxNumbers !== []) => self::item('tax_id', self::UNCERTAIN, $validForeign[0] ?? array_key_first($foreignVat) ?? reset($foreignTaxNumbers), 'text', 'credit_note_roles'),
            $creditNote => self::item('tax_id', self::MISSING),
            $validForeign !== [] => self::item('tax_id', self::FOUND, $validForeign[0]),
            $foreignTaxNumbers !== [] => self::item('tax_id', self::FOUND, reset($foreignTaxNumbers)),
            $foreignVat !== [] => self::item('tax_id', self::UNCERTAIN, array_key_first($foreignVat), 'text', 'checksum'),
            $ownFound !== null => self::item('tax_id', self::MISSING, null, 'text', 'only_own'),
            default => self::item('tax_id', self::MISSING),
        };

        return ['item' => $item, 'foreign_country' => $foreignCountry];
    }

    /**
     * USt-IdNr. im Text, normalisiert, mit Ergebnis der Prüfziffer. Überlappend
     * gesucht, damit ein Wort davor („RECHNUNG DE…“) die Nummer nicht verschluckt.
     *
     * @return array<string, bool>
     */
    private static function vatIds(string $text): array {
        $found = [];
        if (preg_match_all('/(?<![A-Za-z0-9])(?=([A-Z]{2}[ ]?[0-9A-Z][0-9A-Z .]{1,18}))/', $text, $matches) < 1) {
            return [];
        }
        foreach ($matches[1] as $window) {
            $parts = array_values(array_filter(preg_split('/[ .]/', substr($window, 2)) ?: [], static fn (string $part): bool => $part !== ''));
            for ($n = count($parts); $n >= 1; $n--) {
                $candidate = VatNumberHelper::normalize(substr($window, 0, 2) . implode('', array_slice($parts, 0, $n)));
                if (VatNumberHelper::isVatId($candidate)) {
                    $found[$candidate] = VatNumberHelper::validateVatId($candidate, strict: true);

                    break;
                }
            }
        }

        return $found;
    }

    /**
     * Beschriftete Steuernummern (Ziffernfolge => Schreibweise im Text).
     *
     * @return array<string, string>
     */
    private static function taxNumbers(string $text): array {
        $found = [];
        if (preg_match_all('/(?<![\p{L}])(?:Steuer\s?-?\s?Nr\.?|Steuernummer|St\.?\s?-?\s?Nr\.?)\s*[:.]?\s*(\d[\d \/]{8,16}\d)/iu', $text, $matches) < 1) {
            return [];
        }
        foreach ($matches[1] as $raw) {
            $raw = trim($raw);
            if (TaxNumberHelper::isStNr($raw)) {
                $found[TaxNumberHelper::normalize($raw)] = $raw;
            }
        }

        return $found;
    }

    /**
     * @param  array<string, mixed>  $fields
     * @param  list<string>  $ai
     * @return RequirementItem
     */
    private static function issueDate(array $fields, array $ai): array {
        $value = self::text($fields['issued_on'] ?? null);

        return match (true) {
            $value === null => self::item('issue_date', self::MISSING, null, 'date'),
            in_array('issued_on', $ai, true) => self::item('issue_date', self::UNCERTAIN, $value, 'date', 'ai'),
            default => self::item('issue_date', self::FOUND, $value, 'date'),
        };
    }

    /**
     * @param  array<string, mixed>  $fields
     * @param  list<string>  $ai
     * @return RequirementItem
     */
    private static function invoiceNumber(array $fields, array $ai): array {
        $value = self::text($fields['number'] ?? null);

        return match (true) {
            $value === null => self::item('invoice_number', self::MISSING),
            ($fields['number_hint'] ?? null) === 'order_reference' => self::item('invoice_number', self::UNCERTAIN, $value, 'text', 'order_reference'),
            in_array('number', $ai, true) => self::item('invoice_number', self::UNCERTAIN, $value, 'text', 'ai'),
            default => self::item('invoice_number', self::FOUND, $value),
        };
    }

    /**
     * Menge und Art der Leistung: eine Zeile mit Menge und Einheit, sonst
     * erkannte Positionen; eine Positionsüberschrift allein ist unsicher.
     *
     * @param  list<string>  $lines
     * @param  array<string, mixed>  $fields
     * @return RequirementItem
     */
    private static function supply(array $lines, array $fields): array {
        foreach ($lines as $line) {
            if (preg_match(self::PAYMENT_TERMS, $line) !== 1 && preg_match(self::QUANTITY, $line) === 1) {
                return self::item('supply', self::FOUND, mb_substr(StringHelper::normalizeWhitespace($line), 0, 120));
            }
        }
        $count = is_array($fields['lines'] ?? null) ? count($fields['lines']) : (int) ($fields['lines'] ?? 0);
        if ($count > 0) {
            return self::item('supply', self::FOUND, $count, 'lines');
        }
        foreach ($lines as $line) {
            if (preg_match(self::LINE_HEADER, $line) === 1) {
                return self::item('supply', self::UNCERTAIN, null, 'text', 'descriptive');
            }
        }

        return self::item('supply', self::MISSING);
    }

    /**
     * Zeitpunkt der Leistung: Datum oder Zeitraum hinter einer Beschriftung,
     * ein Leistungsmonat oder der Satz „Leistungsdatum entspricht Rechnungsdatum“.
     *
     * @param  list<string>  $lines
     * @param  array<string, mixed>  $fields
     * @return array{item: RequirementItem, year: ?int}
     */
    private static function supplyDate(array $lines, string $text, array $fields): array {
        $issued = self::text($fields['issued_on'] ?? null);
        $issueYear = $issued !== null && preg_match('/^(\d{4})-/', $issued, $m) === 1 ? (int) $m[1] : null;
        if (preg_match(self::SUPPLY_EQUALS_ISSUE, $text) === 1) {
            return ['item' => self::item('supply_date', self::FOUND, $issued, 'date', 'equals_issue_date'), 'year' => $issueYear];
        }
        foreach ($lines as $index => $line) {
            if (preg_match(self::SUPPLY_LABEL, $line, $match) !== 1) {
                continue;
            }
            $dates = self::dates((string) $match['rest'], $issueYear);
            if ($dates === [] && trim((string) $match['rest']) === '') {
                $dates = self::dates(self::nextLine($lines, $index), $issueYear);
            }
            if ($dates !== []) {
                $from = min($dates);
                $to = max($dates);

                return [
                    'item' => $from === $to ? self::item('supply_date', self::FOUND, $from, 'date') : self::item('supply_date', self::FOUND, [$from, $to], 'period'),
                    'year' => (int) substr($to, 0, 4),
                ];
            }
            $month = self::monthYear((string) $match['rest']);
            if ($month !== null) {
                return ['item' => self::item('supply_date', self::FOUND, $month, 'month'), 'year' => (int) substr($month, 0, 4)];
            }
        }

        return ['item' => self::item('supply_date', self::MISSING, null, 'date'), 'year' => null];
    }

    /**
     * Daten einer Zeile als Y-m-d; Tag und Monat ohne Jahr nehmen das Jahr der Zeile bzw. der Rechnung.
     *
     * @return list<string>
     */
    private static function dates(string $line, ?int $issueYear): array {
        $tokens = DateTokenizer::tokens($line);
        $lineYear = null;
        foreach ($tokens as $token) {
            $lineYear ??= $token->year;
        }
        $dates = [];
        foreach ($tokens as $token) {
            $date = $token->resolve($lineYear ?? $issueYear);
            if ($date !== null) {
                $dates[] = $date->format('Y-m-d');
            }
        }

        return $dates;
    }

    /** Leistungsmonat („Oktober 2027“, „10/2027“) als Y-m. */
    private static function monthYear(string $line): ?string {
        if (preg_match_all('/(?<![\p{L}])(\p{L}{3,10})\.?\s+(\d{4})(?!\d)/u', $line, $named, PREG_SET_ORDER) > 0) {
            foreach ($named as $match) {
                $month = Month::fromName($match[1]);
                if ($month !== null) {
                    return sprintf('%04d-%02d', (int) $match[2], $month->value);
                }
            }
        }
        if (preg_match('/(?<![\d.\/])(\d{1,2})[\/.](\d{4})(?!\d)/', $line, $numeric) === 1 && (int) $numeric[1] >= 1 && (int) $numeric[1] <= 12) {
            return sprintf('%04d-%02d', (int) $numeric[2], (int) $numeric[1]);
        }

        return null;
    }

    /**
     * Entgelt nach Steuersätzen aufgeschlüsselt (§ 14 Abs. 4 Satz 1 Nr. 7 UStG).
     *
     * @param  array<string, mixed>  $fields
     * @param  list<string>  $ai
     * @return RequirementItem
     */
    private static function netByRate(string $text, array $fields, array $ai, ?string $exemption, string $currency): array {
        $rows = self::breakdown($fields);
        if ($rows !== []) {
            return self::item('net_by_rate', self::FOUND, $rows, 'rates');
        }
        $net = self::text($fields['net'] ?? null);
        if ($net !== null) {
            $value = ['amount' => $net, 'currency' => $currency];

            return match (true) {
                in_array('net', $ai, true) => self::item('net_by_rate', self::UNCERTAIN, $value, 'amount', 'ai'),
                count(self::ratesInText($text)) > 1 => self::item('net_by_rate', self::UNCERTAIN, $value, 'amount', 'several_rates'),
                default => self::item('net_by_rate', self::FOUND, $value, 'amount'),
            };
        }
        $gross = self::text($fields['gross'] ?? null);
        if ($exemption !== null && $gross !== null) {
            return self::item('net_by_rate', self::FOUND, ['amount' => $gross, 'currency' => $currency], 'amount');
        }

        return self::item('net_by_rate', self::MISSING);
    }

    /**
     * Steuersatz und Steuerbetrag oder Hinweis auf die Befreiung (§ 14 Abs. 4 Satz 1 Nr. 8 UStG).
     *
     * @param  array<string, mixed>  $fields
     * @param  list<string>  $ai
     * @return RequirementItem
     */
    private static function tax(string $text, array $fields, array $ai, ?string $exemption, string $currency): array {
        if ($exemption !== null) {
            return self::item('tax', self::FOUND, $exemption, 'exemption');
        }
        $rows = self::breakdown($fields);
        if ($rows !== []) {
            return self::item('tax', self::FOUND, $rows, 'rates');
        }
        $rate = self::text($fields['tax_rate'] ?? null);
        $tax = self::text($fields['tax'] ?? null);
        if ($tax !== null && (float) $tax === 0.0) {
            return self::item('tax', self::MISSING, null, 'text', 'zero_tax');
        }
        // Ein abgeleiteter Satz zählt nur, wenn er im Text steht.
        $printed = self::ratesInText($text) !== [];
        if ($rate !== null && $tax !== null && $printed) {
            $value = ['rate' => $rate, 'amount' => $tax, 'currency' => $currency];

            return array_intersect(['tax', 'tax_rate'], $ai) !== []
                ? self::item('tax', self::UNCERTAIN, $value, 'tax', 'ai')
                : self::item('tax', self::FOUND, $value, 'tax');
        }
        if ($rate !== null || $tax !== null || $printed) {
            return self::item('tax', self::UNCERTAIN, $tax !== null ? ['amount' => $tax, 'currency' => $currency] : null, $tax !== null ? 'amount' : 'text', 'partial');
        }

        return self::item('tax', self::MISSING);
    }

    /**
     * § 33 UStDV: Entgelt und Steuerbetrag in einer Summe.
     *
     * @param  array<string, mixed>  $fields
     * @param  list<string>  $ai
     * @return RequirementItem
     */
    private static function total(array $fields, array $ai, string $currency): array {
        $gross = self::text($fields['gross'] ?? null);

        return match (true) {
            $gross === null => self::item('total', self::MISSING),
            in_array('gross', $ai, true) => self::item('total', self::UNCERTAIN, ['amount' => $gross, 'currency' => $currency], 'amount', 'ai'),
            default => self::item('total', self::FOUND, ['amount' => $gross, 'currency' => $currency], 'amount'),
        };
    }

    /**
     * § 33 UStDV: Steuersatz oder Hinweis auf die Befreiung.
     *
     * @param  array<string, mixed>  $fields
     * @return RequirementItem
     */
    private static function taxRate(string $text, array $fields, ?string $exemption): array {
        if ($exemption !== null) {
            return self::item('tax_rate', self::FOUND, $exemption, 'exemption');
        }
        $printed = self::ratesInText($text);
        if ($printed !== []) {
            return self::item('tax_rate', self::FOUND, $printed[0], 'percent');
        }
        $rate = self::text($fields['tax_rate'] ?? null);

        return $rate !== null
            ? self::item('tax_rate', self::UNCERTAIN, $rate, 'percent', 'partial')
            : self::item('tax_rate', self::MISSING);
    }

    /**
     * Gedruckte Steuersätze, ohne 0 %.
     *
     * @return list<string>
     */
    private static function ratesInText(string $text): array {
        $rates = [];
        if (preg_match_all(self::RATE, $text, $matches, PREG_SET_ORDER) > 0) {
            foreach ($matches as $match) {
                $raw = ($match[1] ?? '') !== '' ? $match[1] : ($match[2] ?? '');
                $rate = (float) str_replace(',', '.', $raw);
                if ($rate > 0.0 && $rate < 100.0) {
                    $rates[NumberHelper::toUSFormat($rate, 2)] = true;
                }
            }
        }

        return array_map('strval', array_keys($rates));
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return list<array{percent: string, net: string, tax: string}>
     */
    private static function breakdown(array $fields): array {
        $rows = [];
        foreach ((array) ($fields['tax_breakdown'] ?? []) as $row) {
            if (is_array($row) && is_numeric($row['percent'] ?? null) && is_numeric($row['net'] ?? null)) {
                $rows[] = ['percent' => (string) $row['percent'], 'net' => (string) $row['net'], 'tax' => is_numeric($row['tax'] ?? null) ? (string) $row['tax'] : '0.00'];
            }
        }

        return $rows;
    }

    /** @param  AddressBlock  $block */
    private static function formatBlock(array $block): string {
        return implode(', ', array_filter([$block['name'], $block['street'], trim($block['zip'] . ' ' . $block['city'])], static fn (string $part): bool => $part !== ''));
    }

    /** @param  AddressBlock  $block */
    private static function blockKey(array $block): string {
        return $block['zip'] . '|' . self::key($block['city']) . '|' . self::key($block['name']);
    }

    /** Kleinbuchstaben, ASCII, Satzzeichen als Leerzeichen. */
    private static function key(string $value): string {
        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', mb_strtolower(StringHelper::toAscii($value))));
    }

    private static function streetKey(string $street): string {
        return str_replace(' ', '', (string) preg_replace('/str(?:asse)?(?![a-z])/', 'str', self::key($street)));
    }

    /** @return list<string> */
    private static function nameTokens(string $name): array {
        return array_values(array_filter(
            explode(' ', self::key($name)),
            static fn (string $token): bool => $token !== '' && ! in_array($token, self::LEGAL_FORMS, true),
        ));
    }

    /** Alle Kernwörter des kürzeren Namens stehen im längeren, eines davon mit mindestens vier Zeichen. */
    private static function sameName(string $a, string $b): bool {
        $left = self::nameTokens($a);
        $right = self::nameTokens($b);
        [$short, $long] = count($left) <= count($right) ? [$left, $right] : [$right, $left];
        if ($short === [] || array_diff($short, $long) !== []) {
            return false;
        }
        foreach ($short as $token) {
            if (strlen($token) >= 4) {
                return true;
            }
        }

        return false;
    }

    /** Nennt der Text den Namen (alle Kernwörter als Wörter)? */
    private static function mentions(string $text, string $name): bool {
        $tokens = self::nameTokens($name);
        if ($tokens === []) {
            return false;
        }
        $words = array_flip(explode(' ', self::key($text)));
        foreach ($tokens as $token) {
            if (! isset($words[$token])) {
                return false;
            }
        }

        return max(array_map('strlen', $tokens)) >= 4;
    }

    private static function text(mixed $value): ?string {
        return is_scalar($value) && trim((string) $value) !== '' ? trim((string) $value) : null;
    }

    private static function decimal(mixed $value): ?float {
        return is_numeric($value) ? (float) $value : null;
    }

    /** @return RequirementItem */
    private static function item(string $key, string $status, mixed $value = null, string $format = 'text', ?string $note = null): array {
        return ['key' => $key, 'status' => $status, 'value' => $value, 'format' => $format, 'note' => $note];
    }
}
