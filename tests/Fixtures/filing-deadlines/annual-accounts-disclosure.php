<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : annual-accounts-disclosure.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

/*
 * Eingefrorene Offenlegungsfristen (Feature 197, MVP-2069), von Hand geprüft
 * am 2026-12-19; vier Monate (MVP-2112) am 2026-12-23.
 *
 * Quellen:
 * - § 325 Abs. 1a HGB: Offenlegung spätestens ein Jahr nach dem
 *   Abschlussstichtag — https://www.gesetze-im-internet.de/hgb/__325.html
 * - § 325 Abs. 4 HGB: Kapitalgesellschaft im Sinn des § 264d (kapitalmarkt-
 *   orientiert) längstens vier Monate; Wortlaut am 2026-12-23 ohne Ausnahme
 *   nach § 327a.
 * - § 326 Abs. 2 HGB: Hinterlegung der Kleinstkapitalgesellschaft, gleiche
 *   Frist — https://www.gesetze-im-internet.de/hgb/__326.html
 * - § 188 Abs. 2 und 3 BGB: Ende am Tag gleicher Zahl, fehlt er, Monatsende.
 * - Keine Verschiebung auf den nächsten Werktag (Entscheidung Phase 206).
 *
 * Schlüssel: Jahr des Stichtags | Stichtag (MM-TT) [| Monate, Vorgabe 12].
 * Wert: Fristende.
 */

return [
    '2025|12-31' => '2026-12-31',
    '2026|06-30' => '2027-06-30',
    // Ende an einem Sonntag: bleibt.
    '2027|12-31' => '2028-12-31',
    // Ende Sonntag und Reformationstag: bleibt.
    '2026|10-31' => '2027-10-31',
    // Stichtag 29.02. im Schaltjahr → 28.02. des Folgejahres.
    '2028|02-29' => '2029-02-28',
    // Stichtag „29.02.“ außerhalb des Schaltjahres ist der 28.02.
    '2027|02-29' => '2028-02-28',
    // Kapitalmarktorientiert: vier Monate (§ 325 Abs. 4 HGB).
    '2025|12-31|4' => '2026-04-30',
    // Tag gleicher Zahl, nicht Monatsende: 30.06. → 30.10.
    '2026|06-30|4' => '2026-10-30',
    // Ende an einem Samstag: bleibt.
    '2026|09-30|4' => '2027-01-30',
    // Der 31.02. fehlt → Monatsende, im Schaltjahr der 29.02.
    '2026|10-31|4' => '2027-02-28',
    '2027|10-31|4' => '2028-02-29',
    '2028|02-29|4' => '2028-06-29',
    // Ende an einem Sonntag: bleibt.
    '2027|12-31|4' => '2028-04-30',
];
