/*
 * Created on   : Fri Dec 11 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : empty-next.js
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

/*
 * Leerzustand mit nächstem Schritt (Phase 201): Steht auf einer Seite genau
 * eine leere Liste, bietet sie „Filter zurücksetzen“ an, wenn ein Filter
 * gesetzt ist, sonst die Anlegen-Aktion der Seiten-Toolbar. Der Knopf löst
 * das Original aus — Rechte, Dialog und Ziel bleiben dessen Sache.
 */

const IGNORED_PARAMS = new Set(["page", "sort", "dir", "preset", "tab"]);

/** @returns {boolean} */
function hasActiveFilter() {
    for (const [key, value] of new URLSearchParams(window.location.search)) {
        if (!IGNORED_PARAMS.has(key) && value !== "") {
            return true;
        }
    }
    return false;
}

/** @param {Element} element @returns {boolean} */
function opensCreate(element) {
    const href = element.getAttribute("href") ?? element.getAttribute("data-href") ?? "";
    try {
        return /\/create$/.test(new URL(href, window.location.href).pathname);
    } catch {
        return false;
    }
}

/** @param {HTMLElement} original @param {string} tone @returns {HTMLButtonElement} */
function proxy(original, tone) {
    const button = document.createElement("button");
    button.type = "button";
    button.className = `btn btn-sm ${tone}`;
    const label = /** @type {HTMLElement} */ (original.cloneNode(true));
    label.querySelectorAll(".material-symbols-outlined").forEach((icon) => icon.remove());
    button.textContent = (label.textContent ?? "").trim() || (original.getAttribute("aria-label") ?? "");
    button.addEventListener("click", () => original.click());
    return button;
}

function initEmptyNext() {
    const slots = document.querySelectorAll("main [data-empty-next]");
    if (slots.length !== 1) {
        return;
    }
    const slot = slots[0];
    if (!(slot instanceof HTMLElement)) {
        return;
    }
    const reset = document.querySelector("a[data-filter-reset]");
    /** @type {HTMLElement | null} */
    let target = null;
    let tone = "btn-primary";
    if (reset instanceof HTMLElement && hasActiveFilter()) {
        target = reset;
        tone = "btn-ghost border-base-300";
    } else {
        target = /** @type {HTMLElement | null} */ (
            [...document.querySelectorAll("[data-toolbar] a.btn-primary")].find(opensCreate) ?? null
        );
    }
    if (target === null) {
        return;
    }
    slot.append(proxy(target, tone));
    slot.hidden = false;
}

document.addEventListener("DOMContentLoaded", initEmptyNext);
