/*
 * Created on   : Thu Dec 03 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : overnight.js
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

const DAY_MS = 24 * 60 * 60 * 1000;

/**
 * Vorgabe für „Auswärts übernachtet?“ (MVP-1962): leer, solange die Reise an
 * einem Kalendertag bleibt, sonst ab 24 Stunden Ja. Eine Rückkehr genau um
 * Mitternacht beginnt keinen neuen Tag.
 * @param {string} from „2027-07-12T20:00“
 * @param {string} to
 * @returns {"" | "0" | "1"}
 */
export function overnightDefault(from, to) {
    const start = Date.parse(`${from.slice(0, 16)}Z`);
    const end = Date.parse(`${to.slice(0, 16)}Z`);
    if (Number.isNaN(start) || Number.isNaN(end) || end <= start) return "";
    if (new Date(end - 1).toISOString().slice(0, 10) === from.slice(0, 10)) return "";
    return end - start >= DAY_MS ? "1" : "0";
}
