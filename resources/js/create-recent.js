/*
 * Created on   : Thu Dec 10 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : create-recent.js
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

/*
 * „Neu …“ in der Sidebar (Phase 200): die zuletzt genutzten Einträge stehen
 * oben. Gemerkt wird je Browser; ohne Skript bleibt das Menü vollständig.
 */

const STORAGE_KEY = "workDiaryCreateRecent";
const MAX_RECENT = 5;
// Darunter lohnt die Abkürzung nicht: das Menü ist ohnehin kurz.
const MIN_ENTRIES = 8;

/** @returns {string[]} */
function readRecent() {
    try {
        const stored = JSON.parse(window.localStorage.getItem(STORAGE_KEY) ?? "[]");
        return Array.isArray(stored) ? stored.filter((entry) => typeof entry === "string") : [];
    } catch {
        return [];
    }
}

/** @param {string} path */
function remember(path) {
    const next = [path, ...readRecent().filter((entry) => entry !== path)].slice(0, MAX_RECENT);
    try {
        window.localStorage.setItem(STORAGE_KEY, JSON.stringify(next));
    } catch {
        // Privater Modus oder gesperrter Speicher: die Reihenfolge bleibt die des Servers.
    }
}

/** @param {HTMLAnchorElement} link */
const pathOf = (link) => new URL(link.href, window.location.origin).pathname;

function initCreateRecent() {
    const menu = document.querySelector(".sidebar-cta-menu");
    const title = menu?.querySelector("[data-create-recent]");
    if (!(menu instanceof HTMLElement) || !(title instanceof HTMLElement)) {
        return;
    }
    /** @type {Map<string, HTMLAnchorElement>} */
    const byPath = new Map();
    menu.querySelectorAll("a[href]").forEach((link) => {
        if (link instanceof HTMLAnchorElement) {
            byPath.set(pathOf(link), link);
        }
    });

    if (byPath.size >= MIN_ENTRIES) {
        let anchor = title;
        readRecent().forEach((path) => {
            const item = byPath.get(path)?.closest("li");
            if (!item) {
                return;
            }
            const copy = item.cloneNode(true);
            anchor.after(copy);
            anchor = /** @type {HTMLElement} */ (copy);
            title.hidden = false;
        });
    }

    menu.addEventListener("click", (event) => {
        const link = event.target instanceof Element ? event.target.closest("a[href]") : null;
        if (link instanceof HTMLAnchorElement) {
            remember(pathOf(link));
        }
    });
}

document.addEventListener("DOMContentLoaded", initCreateRecent);
