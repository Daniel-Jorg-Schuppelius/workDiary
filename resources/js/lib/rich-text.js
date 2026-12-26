/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : rich-text.js
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

/*
 * Linkziele im formatierten Text (MVP-2090): nur `https://` mit Host und
 * `mailto:` mit Adresse vor einem `?` — dieselbe Regel wie
 * `HTMLSanitizer::allowsHref()` des php-common-toolkit auf dem Server, der
 * ohnehin noch einmal prüft.
 */

const MAX_HREF_LENGTH = 2048;

/**
 * @param {string|null|undefined} href
 * @returns {boolean}
 */
export function isAllowedHref(href) {
    const value = String(href ?? "").trim();
    if (value === "" || value.length > MAX_HREF_LENGTH || /[\u0000- \u007F]/.test(value)) return false;
    const colon = value.indexOf(":");
    if (colon < 1) return false;
    const scheme = value.slice(0, colon).toLowerCase();
    if (scheme === "mailto") return value.slice(colon + 1).split("?")[0] !== "";
    if (scheme !== "https" || !value.slice(colon + 1).startsWith("//")) return false;
    try {
        return new URL(value).hostname !== "";
    } catch {
        return false;
    }
}

/**
 * Eingabe aus dem Link-Feld: Adresse ohne Schema wird `mailto:`, ein Name
 * mit Punkt `https://`. Liefert null, wenn kein erlaubtes Ziel entsteht.
 *
 * @param {string} input
 * @returns {string|null}
 */
export function normalizeHref(input) {
    const value = input.trim();
    if (value === "") return null;
    if (/^[a-z][a-z0-9+.-]*:/i.test(value)) return isAllowedHref(value) ? value : null;
    const candidate = /^[^\s@/]+@[^\s@/]+\.[^\s@/]+$/.test(value)
        ? `mailto:${value}`
        : `https://${value.replace(/^\/+/, "")}`;
    return isAllowedHref(candidate) ? candidate : null;
}
