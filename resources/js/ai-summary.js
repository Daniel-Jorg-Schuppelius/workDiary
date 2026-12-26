/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ai-summary.js
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

/**
 * Kurzfassung von „Neu seit letztem Öffnen“ (MVP-2076): holt sie auf Klick
 * und zeigt sie unter dem Panel. Gespeichert wird nichts; der Text kommt als
 * reiner Text, nie als HTML in die Seite.
 */

import { postJson } from "./lib/http.js";

/** @typedef {{ text?: string, instruction?: string | null, message?: string }} AiSummaryResponse */

const ROOT = "[data-ai-summary]";

/** @param {HTMLElement} root @param {string} name @returns {HTMLElement | null} */
function part(root, name) {
    const node = root.querySelector(`[data-ai-summary-${name}]`);
    return node instanceof HTMLElement ? node : null;
}

/** @param {HTMLElement} root @param {HTMLButtonElement} button */
async function summarize(root, button) {
    const url = root.dataset.url || "";
    const status = part(root, "status");
    const output = part(root, "output");
    const instruction = part(root, "instruction");
    if (url === "" || !output) return;

    const select = root.querySelector("[data-ai-instruction]");
    /** @type {Record<string, string>} */
    const body = { news_since: root.dataset.choice || "" };
    if (select instanceof HTMLSelectElement && select.value !== "") body.ai_instruction = select.value;

    button.disabled = true;
    if (status) status.textContent = root.dataset.textBusy || "";
    try {
        const result = /** @type {import("./lib/http.js").JsonResult<AiSummaryResponse>} */ (await postJson(url, body));
        if (!result.ok || !result.data || typeof result.data.text !== "string") {
            if (status) status.textContent = result.data?.message || root.dataset.textFailed || "";
            return;
        }
        if (status) status.textContent = "";
        output.textContent = result.data.text;
        output.hidden = false;
        if (instruction) {
            instruction.textContent = result.data.instruction || root.dataset.textBuiltin || "";
            instruction.hidden = instruction.textContent === "";
        }
    } catch {
        if (status) status.textContent = root.dataset.textFailed || "";
    } finally {
        button.disabled = false;
    }
}

document.addEventListener("click", (event) => {
    const button = event.target instanceof Element ? event.target.closest("[data-ai-summary-trigger]") : null;
    const root = button?.closest(ROOT);
    if (!(button instanceof HTMLButtonElement) || !(root instanceof HTMLElement)) return;
    event.preventDefault();
    void summarize(root, button);
});
