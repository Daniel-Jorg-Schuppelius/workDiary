/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : mail-recipients.js
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

/*
 * Empfängervorschläge im Verfassen-Dialog (MVP-2086): Felder mit
 * `data-mail-recipients` fragen beim Tippen den Eintrag unter dem Cursor ab
 * und bieten eine Liste an (Combobox nach WAI-ARIA). Die Auswahl ersetzt nur
 * diesen Eintrag; danach löst das Feld `input` aus, damit der Entwurf
 * gespeichert wird. Vorschläge bleiben im Speicher dieser Seite, kein Cache.
 */

import { getJson } from "./lib/http.js";
import { replaceToken, tokenAt } from "./lib/recipient-tokens.js";

const FIELD = "input[data-mail-recipients]";
const DEBOUNCE_MS = 200;
const MIN_TERM = 2;

/**
 * @typedef {object} Suggestion
 * @property {string} address
 * @property {string|null} name
 * @property {string} source_label
 * @property {string|null} hint
 * @property {string} value
 */

/**
 * @typedef {object} PickerState
 * @property {HTMLUListElement} list
 * @property {Suggestion[]} items
 * @property {number} active
 * @property {number|undefined} timer
 * @property {AbortController|null} pending
 */

/** @type {WeakMap<HTMLInputElement, PickerState>} */
const pickers = new WeakMap();

/** @param {HTMLInputElement} input @returns {PickerState} */
function pickerOf(input) {
    let state = pickers.get(input);
    if (state) return state;

    const list = document.createElement("ul");
    list.id = `${input.id || input.name}-suggestions`;
    list.setAttribute("role", "listbox");
    list.setAttribute("aria-label", input.dataset.mailRecipientsLabel ?? "");
    list.className = "absolute left-0 right-0 top-full z-50 mt-1 max-h-64 overflow-y-auto rounded-box border border-base-300 bg-base-100 p-1 text-sm shadow-lg";
    list.hidden = true;
    input.parentElement?.classList.add("relative");
    input.parentElement?.append(list);

    input.setAttribute("role", "combobox");
    input.setAttribute("aria-autocomplete", "list");
    input.setAttribute("aria-expanded", "false");
    input.setAttribute("aria-controls", list.id);

    state = { list, items: [], active: -1, timer: undefined, pending: null };
    pickers.set(input, state);
    return state;
}

/** @param {HTMLInputElement} input @param {PickerState} state */
function close(input, state) {
    state.items = [];
    state.active = -1;
    state.list.hidden = true;
    state.list.replaceChildren();
    input.setAttribute("aria-expanded", "false");
    input.removeAttribute("aria-activedescendant");
}

/** @param {HTMLInputElement} input @param {PickerState} state */
function render(input, state) {
    if (state.items.length === 0) {
        close(input, state);
        return;
    }
    const options = state.items.map((item, index) => {
        const option = document.createElement("li");
        option.id = `${state.list.id}-${index}`;
        option.setAttribute("role", "option");
        option.setAttribute("aria-selected", index === state.active ? "true" : "false");
        option.dataset.index = String(index);
        option.className = "cursor-pointer rounded px-2 py-1" + (index === state.active ? " bg-base-200" : "");

        const title = document.createElement("span");
        title.className = "block truncate font-medium";
        title.textContent = item.name || item.address;
        const detail = document.createElement("span");
        detail.className = "block truncate text-xs text-muted";
        detail.textContent = [item.name ? item.address : null, item.source_label, item.hint].filter(Boolean).join(" · ");
        option.append(title, detail);
        return option;
    });
    state.list.replaceChildren(...options);
    state.list.hidden = false;
    input.setAttribute("aria-expanded", "true");
    if (state.active >= 0) {
        input.setAttribute("aria-activedescendant", `${state.list.id}-${state.active}`);
        options[state.active]?.scrollIntoView({ block: "nearest" });
    } else {
        input.removeAttribute("aria-activedescendant");
    }
}

/** @param {HTMLInputElement} input */
async function lookup(input) {
    const state = pickerOf(input);
    const token = tokenAt(input.value, input.selectionStart ?? input.value.length);
    state.pending?.abort();
    if (token.text.length < MIN_TERM) {
        close(input, state);
        return;
    }
    const controller = new AbortController();
    state.pending = controller;
    try {
        const url = `${input.dataset.mailRecipients}?q=${encodeURIComponent(token.text)}`;
        const result = /** @type {import("./lib/http.js").JsonResult<{ items?: Suggestion[] }>} */ (await getJson(url, { signal: controller.signal }));
        if (controller.signal.aborted || document.activeElement !== input) return;
        state.items = result.ok && Array.isArray(result.data?.items) ? result.data.items : [];
        state.active = -1;
        render(input, state);
    } catch {
        // Abgebrochen oder offline: das Feld bleibt ein freies Textfeld.
    } finally {
        if (state.pending === controller) state.pending = null;
    }
}

/** @param {HTMLInputElement} input @param {PickerState} state @param {number} index */
function choose(input, state, index) {
    const item = state.items[index];
    if (!item) return;
    const token = tokenAt(input.value, input.selectionStart ?? input.value.length);
    const next = replaceToken(input.value, token, item.value);
    close(input, state);
    input.value = next.value;
    input.setSelectionRange(next.caret, next.caret);
    input.dispatchEvent(new Event("input", { bubbles: true }));
}

/** @param {Event} event @returns {HTMLInputElement|null} */
function fieldOf(event) {
    const target = event.target;
    return target instanceof HTMLInputElement && target.matches(FIELD) ? target : null;
}

document.addEventListener("input", (event) => {
    const input = fieldOf(event);
    if (!input) return;
    const state = pickerOf(input);
    window.clearTimeout(state.timer);
    state.timer = window.setTimeout(() => void lookup(input), DEBOUNCE_MS);
});

document.addEventListener("keydown", (event) => {
    const input = fieldOf(event);
    if (!input) return;
    const state = pickers.get(input);
    if (!state || state.list.hidden || state.items.length === 0) return;
    const key = /** @type {KeyboardEvent} */ (event).key;
    if (key === "ArrowDown" || key === "ArrowUp") {
        event.preventDefault();
        const step = key === "ArrowDown" ? 1 : -1;
        state.active = (state.active + step + state.items.length) % state.items.length;
        render(input, state);
    } else if (key === "Enter" && state.active >= 0) {
        // Enter wählt nur aus, statt den Entwurf abzuschicken.
        event.preventDefault();
        choose(input, state, state.active);
    } else if (key === "Escape") {
        // Escape schließt erst die Liste, nicht den Dialog.
        event.preventDefault();
        event.stopPropagation();
        close(input, state);
    }
});

// mousedown statt click: das Feld behält den Fokus, blur schließt die Liste nicht vorher.
document.addEventListener("mousedown", (event) => {
    const option = event.target instanceof Element ? event.target.closest("[role=option]") : null;
    const list = option?.closest("ul[role=listbox]");
    const input = list?.parentElement?.querySelector(FIELD);
    if (!(option instanceof HTMLElement) || !(input instanceof HTMLInputElement)) return;
    const state = pickers.get(input);
    if (!state || state.list !== list) return;
    event.preventDefault();
    choose(input, state, Number(option.dataset.index));
});

document.addEventListener(
    "blur",
    (event) => {
        const input = fieldOf(event);
        const state = input ? pickers.get(input) : undefined;
        if (input && state) {
            state.pending?.abort();
            close(input, state);
        }
    },
    true,
);
