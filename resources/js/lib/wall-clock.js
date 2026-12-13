/*
 * Created on   : Sun Dec 13 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : wall-clock.js
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

/**
 * Wanduhr eines Zeitpunkts in einer Zeitzone als "YYYY-MM-DDTHH:mm:ss" ohne
 * Versatz. Der Kalender rechnet in der Anzeige-Zeitzone der App, nicht in der
 * des Browsers.
 *
 * @param {Date} at
 * @param {string} timeZone IANA-Name
 * @returns {string}
 */
export function wallClock(at, timeZone) {
    /** @type {Record<string, string>} */
    const parts = {};
    const format = new Intl.DateTimeFormat("en-CA", {
        timeZone,
        hourCycle: "h23",
        year: "numeric",
        month: "2-digit",
        day: "2-digit",
        hour: "2-digit",
        minute: "2-digit",
        second: "2-digit",
    });
    for (const { type, value } of format.formatToParts(at)) parts[type] = value;

    return `${parts.year}-${parts.month}-${parts.day}T${parts.hour}:${parts.minute}:${parts.second}`;
}
