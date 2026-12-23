<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : invoice_requirements.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

// Pflichtangaben einer Eingangsrechnung als PDF oder Bild (Feature 208, MVP-2079).
return [
    'title' => 'Pflichtangaben (§ 14 UStG)',
    'intro' => 'Prüfliste aus dem Text der PDF bzw. des Bilds. Ein Hinweis für die Buchhaltung — sie sperrt weder Freigabe noch Zahlung.',
    'action' => 'Pflichtangaben prüfen',
    'checked_at' => 'Geprüft am :date.',
    'stale' => 'Das Dokument hat eine neue Fassung; die Liste wird für sie neu erstellt.',
    'lines' => '{1} :count Position|[2,*] :count Positionen',
    'status' => [
        'found' => 'gefunden',
        'missing' => 'nicht gefunden',
        'uncertain' => 'unsicher',
    ],
    'item' => [
        'supplier' => 'Name und Anschrift des leistenden Unternehmers',
        'recipient' => 'Name und Anschrift des Leistungsempfängers',
        'tax_id' => 'Steuernummer oder USt-IdNr. des leistenden Unternehmers',
        'issue_date' => 'Ausstellungsdatum',
        'invoice_number' => 'Rechnungsnummer',
        'supply' => 'Menge und Art der Leistung',
        'supply_date' => 'Zeitpunkt der Lieferung oder Leistung',
        'net_by_rate' => 'Entgelt nach Steuersätzen',
        'tax' => 'Steuersatz und Steuerbetrag oder Hinweis auf die Befreiung',
        'credit_note' => 'Angabe „Gutschrift“',
        'total' => 'Entgelt und Steuer in einer Summe',
        'tax_rate' => 'Steuersatz oder Hinweis auf die Befreiung',
    ],
    'scope' => [
        'small_amount' => 'Kleinbetragsrechnung bis 250 Euro: verkürzte Liste nach § 33 UStDV.',
    ],
    'scope_reason' => [
        'currency' => 'Gesamtbetrag bis 250, aber nicht in Euro: geprüft wird die volle Liste nach § 14 Abs. 4 UStG.',
        'reverse_charge' => 'Bis 250 Euro, aber mit Steuerschuldnerschaft des Leistungsempfängers (§ 13b UStG): § 33 UStDV gilt nicht, geprüft wird die volle Liste.',
        'intra_community' => 'Bis 250 Euro, aber innergemeinschaftliche Lieferung (§ 6a UStG): § 33 UStDV gilt nicht, geprüft wird die volle Liste.',
    ],
    'exemption' => [
        'reverse_charge' => 'Steuerschuldnerschaft des Leistungsempfängers (§ 13b UStG)',
        'intra_community' => 'Steuerfreie innergemeinschaftliche Lieferung',
        'export' => 'Steuerfreie Ausfuhrlieferung',
        'small_business' => 'Kleinunternehmer (§ 19 UStG)',
        'exempt' => 'Steuerbefreiung (§ 4 UStG)',
    ],
    'note' => [
        'name_differs' => 'Der Name weicht von den Stammdaten Ihrer Organisation ab.',
        'address_differs' => 'Die Anschrift weicht von den Stammdaten Ihrer Organisation ab.',
        'address_missing' => 'Der Name Ihrer Organisation steht auf der Rechnung, eine Anschrift dazu wurde nicht gefunden.',
        'other_party' => 'Gefunden wurde nur eine andere Anschrift — ist die Rechnung an Ihre Organisation gerichtet?',
        'no_master_address' => 'Ohne Anschrift in den Stammdaten der Organisation (Einstellungen der E-Rechnung) wurde nur der Name verglichen.',
        'address_incomplete' => 'Name oder Straße fehlen; verlangt ist die vollständige Anschrift.',
        'checksum' => 'Die Nummer hat das Format einer USt-IdNr., die Prüfziffer stimmt aber nicht.',
        'only_own' => 'Gefunden wurde nur die Nummer Ihrer Organisation, nicht die des leistenden Unternehmers.',
        'ai' => 'Der Wert stammt aus der KI-Erkennung — bitte am Original prüfen.',
        'order_reference' => 'Gefunden wurde nur eine Auftrags- oder Bestellnummer.',
        'equals_issue_date' => 'Die Rechnung nennt das Rechnungsdatum als Zeitpunkt der Leistung.',
        'several_rates' => 'Mehrere Steuersätze, aber keine Aufteilung des Entgelts gefunden.',
        'descriptive' => 'Positionen gefunden, aber keine Menge mit Einheit.',
        'partial' => 'Nur ein Teil gefunden: Steuersatz und Steuerbetrag müssen beide auf der Rechnung stehen.',
        'zero_tax' => 'Keine Steuer ausgewiesen und kein Hinweis auf eine Befreiung gefunden.',
        'credit_note_roles' => 'Bei einer Gutschrift rechnet der Leistungsempfänger ab: Die Liste prüft Ihre Organisation als leistenden Unternehmer.',
    ],
    'transition' => [
        'notice' => 'Leistung :year: Zwischen inländischen Unternehmern ist eine PDF- oder Papierrechnung über 250 Euro nur noch zulässig, wenn der Aussteller im Vorjahr höchstens 800 000 Euro Gesamtumsatz hatte oder per EDI abrechnet (§ 27 Abs. 38 UStG). Den Umsatz des Ausstellers kennt workDiary nicht; fordern Sie bei Bedarf eine E-Rechnung an.',
        'warning' => 'Leistung :year: Zwischen inländischen Unternehmern genügt über 250 Euro keine PDF- oder Papierrechnung mehr, die Rechnung muss als E-Rechnung kommen (§ 27 Abs. 38 UStG). Fordern Sie eine E-Rechnung an.',
        'basis_issue_date' => 'Ohne Leistungsdatum zählt hier das Rechnungsdatum.',
    ],
    'state' => [
        'none' => 'Für diesen Eingang liegt noch keine Prüfliste vor.',
        'pending' => 'Die Pflichtangaben werden geprüft …',
        'no_text' => 'Im Dokument wurde kein lesbarer Text gefunden.',
        'failed' => 'Der Text des Dokuments konnte nicht gelesen werden.',
        'too_large' => 'Die Datei ist größer als die Grenze der Texterkennung.',
        'too_many_pages' => 'Die PDF hat keine Textebene und mehr Seiten, als die Texterkennung liest.',
        'unsupported' => 'Aus diesem Dateiformat lässt sich kein Text lesen.',
    ],
    'flash' => [
        'queued' => 'Die Pflichtangaben werden geprüft; das Ergebnis erscheint in Kürze.',
        'not_applicable' => 'Die Prüfliste gilt nur für Rechnungen als PDF oder Bild.',
    ],
];
