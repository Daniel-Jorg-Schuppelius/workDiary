<?php
/*
 * Created on   : Sun May 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : invoicing.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 *
 * Defaults for invoice generation. Override per organization via
 * Organization::settings['invoicing'].
 */

return [
    // Girocode/EPC-QR auf Rechnungs-PDFs (Feature 111, MVP-600). Standard AUS:
    // der Code verändert das Druckbild, das ist eine bewusste Entscheidung des
    // Betriebs. Org-Übersteuerung über die Einstellung 'invoicing.girocode_enabled'.
    'girocode_enabled' => env('INVOICING_GIROCODE_ENABLED', false),

    // Nachfassen (Feature 112, MVP-601): Vorbelegung in WERKTAGEN ab Versand.
    // 0 schaltet die Vorbelegung ab — der Termin lässt sich dann weiterhin von
    // Hand setzen.
    'quote_follow_up_days' => (int) env('INVOICING_QUOTE_FOLLOW_UP_DAYS', 7),

    // Bindefrist eines Angebots in Kalendertagen ab Belegdatum: Vorbelegung von
    // „gültig bis“ und Ablaufdatum bei Lexware, das dort Pflicht ist.
    'quote_validity_days' => (int) env('INVOICING_QUOTE_VALIDITY_DAYS', 30),

    // Abgelehnte Rechnungseingänge („Keine Rechnung“, Phase 150, MVP-1213):
    // nach so vielen Tagen schlägt die Aufbewahrung die Vernichtung vor; 0 = nie.
    'rejected_retention_days' => (int) env('INVOICING_REJECTED_RETENTION_DAYS', 30),

    // Text der Herkunfts-Mail am Rechnungseingang (Betreff, Absendername, Anhangsnamen, Mailtext):
    // so viele Tage nach der Entscheidung über den Beleg leert ihn der tägliche Aufräumlauf; 0 = nie.
    'mail_text_retention_days' => (int) env('INVOICING_MAIL_TEXT_RETENTION_DAYS', 2557),

    /** Standard VAT/tax rate applied to new invoices, e.g. "19.00". */
    'default_tax_rate' => (string) env('INVOICING_DEFAULT_TAX_RATE', '19.00'),

    /** ISO-4217 fallback currency when a customer has none configured. */
    'default_currency' => (string) env('INVOICING_DEFAULT_CURRENCY', 'EUR'),

    /** Default unit for time-based invoice positions. */
    'time_unit' => (string) env('INVOICING_TIME_UNIT', 'h'),

    /*
     * Organisationsweiter Standard-Stundensatz (Erlös), letzte Stufe der
     * Satzhierarchie im RateCalculator. null = kein Fallback (Zeiten ohne
     * gepflegten Satz bleiben bei 0,00 €).
     */
    'default_hourly_rate' => env('INVOICING_DEFAULT_HOURLY_RATE') !== null
        ? (float) env('INVOICING_DEFAULT_HOURLY_RATE')
        : null,

    /*
     * Stundensatz für Gerätelaufzeit (Feature 193): Laufzeit eines Geräts
     * oder Prozesses, etwa das Auslesen einer Platte. null = kein Satz.
     */
    'machine_hourly_rate' => env('INVOICING_MACHINE_HOURLY_RATE') !== null
        ? (float) env('INVOICING_MACHINE_HOURLY_RATE')
        : null,

    /*
     * Kalkulationsstundensatz für Montagezeiten (Feature 107, MVP-602):
     * bewertet articles.assembly_minutes im Verkaufspreisvorschlag.
     * null = Rückfall auf default_hourly_rate.
     */
    'assembly_hourly_rate' => env('INVOICING_ASSEMBLY_HOURLY_RATE') !== null
        ? (float) env('INVOICING_ASSEMBLY_HOURLY_RATE')
        : null,

    /*
     * Vorlagen für die Rechnungstexte einer Faktura-Übergabe (MVP-491).
     * Platzhalter: :customer, :from, :to, :channel. Leer = der bisherige
     * Standardtext je Ziel (finance.<ziel>.introduction).
     */
    'transfer_intro_text' => null,
    'transfer_closing_text' => null,

    /*
     * Mahnwesen (Feature 127, MVP-691): Stufen-Defaults für Einzelmahnung
     * (Dialog-Vorbelegung) und Mahnlauf. grace_days = Karenz seit Fälligkeit
     * (Stufe 1) bzw. seit der letzten Mahnung (Stufen 2/3); fee in EUR;
     * pay_days = Zahlungsfrist des Mahnschreibens. interest_rate = Verzugszins
     * in % p. a. auf den offenen Betrag (0 = aus; § 288 BGB als Anhalt, KEIN
     * Basiszins-Feed — der Satz wird bewusst von Hand gepflegt).
     */
    'dunning' => [
        'level1' => ['grace_days' => 7, 'fee' => 0.0, 'pay_days' => 14],
        'level2' => ['grace_days' => 7, 'fee' => 0.0, 'pay_days' => 10],
        'level3' => ['grace_days' => 7, 'fee' => 0.0, 'pay_days' => 7],
        'interest_rate' => 0.0,
    ],
];
