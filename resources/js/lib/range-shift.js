/*
 * Created on   : Thu Dec 03 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : range-shift.js
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

const DATE = /^\d{4}-\d{2}-\d{2}(T\d{2}:\d{2})?$/;

/** @param {string} value */
const time = (value) => (DATE.test(value) ? Date.parse(value.length === 10 ? `${value}T00:00Z` : `${value}Z`) : Number.NaN);

/**
 * Ende eines Von-Bis-Paars, nachdem der Beginn verschoben wurde (MVP-1970): Liegt das Ende jetzt davor, wandert es um
 * dieselbe Dauer mit. Gerechnet wird mit der Uhr, nicht mit einer Zeitzone.
 * @param {string} oldFrom „2027-07-12“ oder „2027-07-12T08:00“
 * @param {string} newFrom
 * @param {string} to
 * @returns {string}
 */
export function shiftedEnd(oldFrom, newFrom, to) {
    if (newFrom === "" || to === "" || to >= newFrom) return to;
    const [before, after, end] = [time(oldFrom), time(newFrom), time(to)];
    if (Number.isNaN(before) || Number.isNaN(after) || Number.isNaN(end) || end < before) return newFrom;
    return new Date(after + (end - before)).toISOString().slice(0, to.length);
}
