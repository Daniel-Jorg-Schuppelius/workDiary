<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : tax-notice-objection.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

/*
 * Eingefrorene Einspruchsfristen (Feature 197, MVP-2070), von Hand gegen
 * Wortlaut und Kalender geprüft am 2026-12-19.
 *
 * Quellen:
 * - § 122 Abs. 2 Nr. 1 und Abs. 2a AO: Bekanntgabe am vierten Tag nach der
 *   Aufgabe zur Post bzw. Absendung, für Verwaltungsakte nach dem 31.12.2024;
 *   davor am dritten Tag — https://www.gesetze-im-internet.de/ao_1977/__122.html
 * - Fällt der Bekanntgabetag auf Samstag, Sonntag oder einen gesetzlichen
 *   Feiertag, ist er der nächste Werktag (BFH, Urteil vom 14.10.2003, IX R 68/98).
 * - § 355 Abs. 1 AO: Einspruch binnen eines Monats nach Bekanntgabe —
 *   https://www.gesetze-im-internet.de/ao_1977/__355.html
 * - § 108 Abs. 1 und 3 AO, § 188 Abs. 2 und 3 BGB: gleicher Tag des
 *   Folgemonats, fehlt er, Monatsende; Ende am Wochenende oder Feiertag am
 *   nächsten Werktag — https://www.gesetze-im-internet.de/ao_1977/__108.html
 *
 * Schlüssel: Yasumi-Provider des Finanzamts | Aufgabe zur Post.
 * Wert: Bekanntgabe | Ende der Einspruchsfrist.
 */

return [
    // Dreitagesregel bis 31.12.2024.
    'Germany\Berlin|2024-12-10' => '2024-12-13|2025-01-13',
    'Germany\Berlin|2024-12-31' => '2025-01-03|2025-02-03',
    // Dreitagesregel, dritter Tag ein Samstag → Montag.
    'Germany\Berlin|2024-11-27' => '2024-12-02|2025-01-02',
    // Viertagesregel ab 01.01.2025.
    'Germany\Berlin|2025-01-02' => '2025-01-06|2025-02-06',
    // Regional: Heilige Drei Könige nur in Bayern → Bekanntgabe am Dienstag.
    'Germany\Bavaria|2025-01-02' => '2025-01-07|2025-02-07',
    // Bekanntgabe am Sonntag → Montag.
    'Germany\Berlin|2025-03-05' => '2025-03-10|2025-04-10',
    // Bekanntgabe Karfreitag → über Ostern auf Dienstag.
    'Germany\Berlin|2025-04-14' => '2025-04-22|2025-05-22',
    // Bekanntgabe am 31.03., der April hat keinen 31. → 30.04.
    'Germany\Berlin|2025-03-27' => '2025-03-31|2025-04-30',
    // Bekanntgabe am 31.01. → letzter Februartag.
    'Germany\Berlin|2025-01-27' => '2025-01-31|2025-02-28',
    // Ende an Neujahr → 02.01. (Beispiel der Oberfläche).
    'Germany\Berlin|2025-11-27' => '2025-12-01|2026-01-02',
    // Ende an Fronleichnam: gesetzlich in Nordrhein-Westfalen, nicht in Berlin.
    'Germany\Berlin|2025-05-15' => '2025-05-19|2025-06-19',
    'Germany\NorthRhineWestphalia|2025-05-15' => '2025-05-19|2025-06-20',
];
