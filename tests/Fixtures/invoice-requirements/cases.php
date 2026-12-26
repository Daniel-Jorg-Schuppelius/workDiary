<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : cases.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

/*
 * Eingefrorene Prüflisten der Pflichtangaben (Feature 208, MVP-2079), von Hand
 * geprüft am 2026-12-21. Die Werte der Erkennung liefert der Test aus
 * InvoicePdfImportService::analyzeText(), wie der Lauf in der Warteschlange.
 *
 * Rechtsstand (Plan Phase 206, „Festlegungen vor Welle 4“):
 * - § 14 Abs. 4 Satz 1 Nr. 1–8 und 10 UStG (Nr. 9 nur gegenüber Privatpersonen)
 * - § 33 UStDV: bis 250 Euro verkürzte Liste, nicht bei §§ 6a, 13b UStG
 * - § 27 Abs. 38 UStG: inländische B2B-Rechnung über 250 Euro, Leistung 2027
 *   Hinweis, ab 2028 Warnung
 *
 * Alle Namen, Anschriften und Nummern sind erfunden. Die USt-IdNr. sind per
 * Prüfziffer erzeugt (DE123456788, DE271828180, DE314159262, ATU12345675),
 * DE123456789 hat bewusst eine falsche Prüfziffer, die Steuernummer
 * 21/815/08150 ist ein Formatmuster.
 *
 * Schlüssel der Fälle: Name. Erwartet: Umfang, Status je Angabe, ausgewählte
 * Werte und Hinweise, Übergangshinweis.
 */

$recipient = "Musterfirma GmbH\nHauptstraße 1\n10115 Berlin";
$invoice = static fn (string $head, string $number, string $issued, string $supplyLine, string $footer): string => <<<TXT
    {$head}

    {$recipient}

    Rechnung
    Rechnungsnummer: {$number}
    Rechnungsdatum: {$issued}
    {$supplyLine}

    Pos. Menge Bezeichnung Einzelpreis Gesamt
    1 2 Stk. Toner schwarz 50,00 100,00
    2 3 Std. Wartung Drucker 100,00 300,00

    Nettobetrag 400,00 EUR
    zzgl. 19 % USt 76,00 EUR
    Gesamtbetrag 476,00 EUR

    {$footer}
    TXT;
$sender = 'Beispiel Bürotechnik GmbH · Lindenweg 4 · 34117 Kassel';
$vatFooter = 'Beispiel Bürotechnik GmbH · USt-IdNr.: DE123456788';

return [
    'organization' => [
        'name' => 'Musterfirma GmbH',
        'street' => 'Hauptstraße 1',
        'zip' => '10115',
        'city' => 'Berlin',
        'country' => 'DE',
        'vat_id' => 'DE271828180',
        'tax_number' => '',
    ],
    'cases' => [
        'vollstaendig' => [
            'text' => $invoice($sender, 'RE-2026-0815', '15.12.2026', 'Leistungsdatum: 10.12.2026', $vatFooter),
            'scope' => 'full',
            'items' => [
                'supplier' => 'found', 'recipient' => 'found', 'tax_id' => 'found', 'issue_date' => 'found',
                'invoice_number' => 'found', 'supply' => 'found', 'supply_date' => 'found', 'net_by_rate' => 'found', 'tax' => 'found',
            ],
            'values' => [
                'supplier' => 'Beispiel Bürotechnik GmbH, Lindenweg 4, 34117 Kassel',
                'recipient' => 'Musterfirma GmbH, Hauptstraße 1, 10115 Berlin',
                'tax_id' => 'DE123456788',
                'supply_date' => '2026-12-10',
            ],
            'transition' => null,
        ],
        'kleinbetrag' => [
            'text' => <<<'TXT'
                Café Beispiel · Marktplatz 3 · 34117 Kassel
                Rechnung
                Datum: 03.03.2027
                2 Stück Kaffee 7,60
                1 Stück Kuchen 3,90
                Gesamtbetrag 11,50 EUR
                inkl. 7 % MwSt
                TXT,
            'scope' => 'small_amount',
            'items' => ['supplier' => 'found', 'issue_date' => 'found', 'supply' => 'found', 'total' => 'found', 'tax_rate' => 'found'],
            'values' => ['tax_rate' => '7.00'],
            'transition' => null,
        ],
        'ohne-ust-idnr' => [
            'text' => $invoice($sender, 'RE-2026-0816', '15.12.2026', 'Leistungsdatum: 10.12.2026', 'Vielen Dank für Ihren Auftrag.'),
            'scope' => 'full',
            'items' => [
                'supplier' => 'found', 'recipient' => 'found', 'tax_id' => 'missing', 'issue_date' => 'found',
                'invoice_number' => 'found', 'supply' => 'found', 'supply_date' => 'found', 'net_by_rate' => 'found', 'tax' => 'found',
            ],
            'transition' => null,
        ],
        'ust-idnr-pruefziffer' => [
            'text' => $invoice($sender, 'RE-2026-0817', '15.12.2026', 'Leistungsdatum: 10.12.2026', 'USt-IdNr.: DE123456789'),
            'scope' => 'full',
            'items' => [
                'supplier' => 'found', 'recipient' => 'found', 'tax_id' => 'uncertain', 'issue_date' => 'found',
                'invoice_number' => 'found', 'supply' => 'found', 'supply_date' => 'found', 'net_by_rate' => 'found', 'tax' => 'found',
            ],
            'notes' => ['tax_id' => 'checksum'],
            'transition' => null,
        ],
        'falscher-empfaenger' => [
            'text' => str_replace($recipient, "Andere Handels GmbH\nGartenstraße 9\n80331 München", $invoice($sender, 'RE-2026-0818', '15.12.2026', 'Leistungsdatum: 10.12.2026', $vatFooter)),
            'scope' => 'full',
            'items' => [
                'supplier' => 'found', 'recipient' => 'uncertain', 'tax_id' => 'found', 'issue_date' => 'found',
                'invoice_number' => 'found', 'supply' => 'found', 'supply_date' => 'found', 'net_by_rate' => 'found', 'tax' => 'found',
            ],
            'values' => ['recipient' => 'Andere Handels GmbH, Gartenstraße 9, 80331 München'],
            'notes' => ['recipient' => 'other_party'],
            'transition' => null,
        ],
        'gutschrift' => [
            'text' => <<<'TXT'
                Beispiel Verlag GmbH · Am Hafen 12 · 20457 Hamburg

                Musterfirma GmbH
                Hauptstraße 1
                10115 Berlin

                Gutschrift
                Belegnummer: GS-2027-0042
                Datum: 05.02.2027
                Abrechnungszeitraum: 01.01.2027 – 31.01.2027

                12 Einheiten Vermittlungsprovision 1.200,00

                Nettobetrag 1.200,00 EUR
                zzgl. 19 % USt 228,00 EUR
                Gesamtbetrag 1.428,00 EUR

                Ihre USt-IdNr.: DE271828180
                Unsere USt-IdNr.: DE314159262
                TXT,
            'scope' => 'full',
            'items' => [
                'supplier' => 'found', 'recipient' => 'found', 'tax_id' => 'found', 'issue_date' => 'found',
                'invoice_number' => 'found', 'supply' => 'found', 'supply_date' => 'found', 'net_by_rate' => 'found', 'tax' => 'found',
                'credit_note' => 'found',
            ],
            'values' => [
                'supplier' => 'Musterfirma GmbH, Hauptstraße 1, 10115 Berlin',
                'recipient' => 'Beispiel Verlag GmbH, Am Hafen 12, 20457 Hamburg',
                'tax_id' => 'DE271828180',
                'supply_date' => ['2027-01-01', '2027-01-31'],
            ],
            'transition' => ['level' => 'notice', 'year' => 2027, 'basis' => 'supply_date'],
        ],
        'steuerbefreiung-kleinunternehmer' => [
            'text' => <<<'TXT'
                Erika Beispiel Grafikdesign · Rosenweg 7 · 34119 Kassel

                Musterfirma GmbH
                Hauptstraße 1
                10115 Berlin

                Rechnung
                Rechnungsnummer: 2026-17
                Rechnungsdatum: 20.11.2026
                Leistungszeitraum: Oktober 2026

                1 Pauschale Logo-Entwurf 600,00
                Gesamtbetrag 600,00 EUR

                Gemäß § 19 UStG wird keine Umsatzsteuer berechnet.
                Steuernummer: 21/815/08150
                TXT,
            'scope' => 'full',
            'items' => [
                'supplier' => 'found', 'recipient' => 'found', 'tax_id' => 'found', 'issue_date' => 'found',
                'invoice_number' => 'found', 'supply' => 'found', 'supply_date' => 'found', 'net_by_rate' => 'found', 'tax' => 'found',
            ],
            'values' => ['tax_id' => '21/815/08150', 'supply_date' => '2026-10', 'tax' => 'small_business'],
            'transition' => null,
        ],
        'leistung-2027' => [
            'text' => $invoice($sender, 'RE-2027-0101', '15.06.2027', 'Leistungsdatum: 10.06.2027', $vatFooter),
            'scope' => 'full',
            'items' => [
                'supplier' => 'found', 'recipient' => 'found', 'tax_id' => 'found', 'issue_date' => 'found',
                'invoice_number' => 'found', 'supply' => 'found', 'supply_date' => 'found', 'net_by_rate' => 'found', 'tax' => 'found',
            ],
            'transition' => ['level' => 'notice', 'year' => 2027, 'basis' => 'supply_date'],
        ],
        'leistung-2028' => [
            'text' => $invoice($sender, 'RE-2028-0007', '20.01.2028', 'Liefer- und Leistungsdatum entspricht dem Rechnungsdatum.', $vatFooter),
            'scope' => 'full',
            'items' => [
                'supplier' => 'found', 'recipient' => 'found', 'tax_id' => 'found', 'issue_date' => 'found',
                'invoice_number' => 'found', 'supply' => 'found', 'supply_date' => 'found', 'net_by_rate' => 'found', 'tax' => 'found',
            ],
            'notes' => ['supply_date' => 'equals_issue_date'],
            'transition' => ['level' => 'warning', 'year' => 2028, 'basis' => 'supply_date'],
        ],
        'auslandsrechnung' => [
            'text' => <<<'TXT'
                Beispiel Software GmbH · Ringstraße 5 · A-1010 Wien

                Musterfirma GmbH
                Hauptstraße 1
                10115 Berlin

                Rechnung
                Rechnungsnummer: AT-2028-0099
                Rechnungsdatum: 05.02.2028
                Leistungsdatum: 31.01.2028

                1 Lizenz Software Jahresabo 900,00

                Nettobetrag 900,00 EUR
                Steuerschuldnerschaft des Leistungsempfängers (Reverse Charge)
                UID: ATU12345675
                Ihre USt-IdNr.: DE271828180
                TXT,
            'scope' => 'full',
            'items' => [
                'supplier' => 'found', 'recipient' => 'found', 'tax_id' => 'found', 'issue_date' => 'found',
                'invoice_number' => 'found', 'supply' => 'found', 'supply_date' => 'found', 'net_by_rate' => 'found', 'tax' => 'found',
            ],
            'values' => ['supplier' => 'Beispiel Software GmbH, Ringstraße 5, 1010 Wien', 'tax_id' => 'ATU12345675', 'tax' => 'reverse_charge'],
            'transition' => null,
        ],
        'kleinbetrag-innergemeinschaftlich' => [
            'text' => <<<'TXT'
                Beispiel Werkzeug B.V. · Kerkstraat 8 · 1012 Amsterdam
                Niederlande

                Musterfirma GmbH
                Hauptstraße 1
                10115 Berlin

                Rechnung
                Rechnungsnummer: NL-2027-0003
                Rechnungsdatum: 12.04.2027
                Lieferdatum: 08.04.2027
                3 Stk. Bohrer 90,00
                Nettobetrag 90,00 EUR
                Gesamtbetrag 90,00 EUR
                Steuerfreie innergemeinschaftliche Lieferung
                BTW: NL123456782B01
                Ihre USt-IdNr.: DE271828180
                TXT,
            'scope' => 'full',
            'scope_reason' => 'intra_community',
            'items' => [
                'supplier' => 'found', 'recipient' => 'found', 'tax_id' => 'found', 'issue_date' => 'found',
                'invoice_number' => 'found', 'supply' => 'found', 'supply_date' => 'found', 'net_by_rate' => 'found', 'tax' => 'found',
            ],
            'values' => ['tax_id' => 'NL123456782B01', 'tax' => 'intra_community'],
            'transition' => null,
        ],
    ],
];
