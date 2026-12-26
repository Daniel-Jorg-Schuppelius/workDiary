/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : reply-draft.js
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

/**
 * „Entwurf vorschlagen“ (Feature 216, MVP-2064): holt den Antwortentwurf und
 * setzt ihn ins Antwortfeld. Der Vermerk „KI-Entwurf“ bleibt, bis jemand den
 * Text ändert; gesendet wird nur über das Formular.
 */

import { postJson } from "./lib/http.js";

/** @typedef {{ text?: string, html?: string, instruction?: string | null, message?: string }} ReplyDraftResponse */

const ROOT = "[data-reply-draft]";

/** @param {HTMLElement} root @param {string} text */
function status(root, text) {
    const node = root.querySelector("[data-reply-draft-status]");
    if (node) node.textContent = text;
}

/**
 * Ziel im selben Dialog bzw. Formular; Felder mit gleicher ID gibt es in
 * Listen mehrfach, deshalb erst im nächsten Formular suchen.
 *
 * @param {HTMLElement} root
 * @returns {HTMLTextAreaElement | HTMLElement | null}
 */
function targetOf(root) {
    const selector = root.dataset.target || "";
    if (selector === "") return null;
    const scope = root.closest("form, dialog") ?? document;
    const found = scope.querySelector(selector) ?? document.querySelector(selector);
    return found instanceof HTMLElement ? found : null;
}

/** @param {HTMLElement} root @param {HTMLElement} watched */
function markUntilChanged(root, watched) {
    const badge = root.querySelector("[data-reply-draft-badge]");
    if (!(badge instanceof HTMLElement)) return;
    badge.hidden = false;
    watched.addEventListener("input", () => { badge.hidden = true; }, { once: true });
}

/**
 * @param {HTMLElement} root
 * @param {HTMLTextAreaElement | HTMLElement} target
 * @param {ReplyDraftResponse} draft
 */
async function apply(root, target, draft) {
    if (target instanceof HTMLTextAreaElement) {
        if (target.value.trim() !== "" && window.confirmAction) {
            const ok = await window.confirmAction({ message: root.dataset.textReplace || "", icon: "edit_note" });
            if (!ok) return;
        }
        target.value = draft.text ?? "";
        target.focus();
        markUntilChanged(root, target);
        return;
    }
    // Rich-Text-Editor (Ziel ist sein verstecktes Feld): Einfügen an der Schreibmarke.
    // Der Abgleich läuft synchron im Einfügen, erst danach zählt eine Eingabe als Änderung.
    const editor = target.closest("[data-rich-text-editor]");
    if (!(editor instanceof HTMLElement)) return;
    editor.dispatchEvent(new CustomEvent("rich-text:insert", { detail: { html: draft.html ?? "" } }));
    markUntilChanged(root, target);
}

/** @param {HTMLElement} root @param {HTMLButtonElement} button */
async function suggest(root, button) {
    const target = targetOf(root);
    const url = root.dataset.url || "";
    if (!target || url === "") return;

    // Gewählte Anweisung (MVP-2076); ohne Wahl nimmt der Server den Standard.
    const select = root.querySelector("[data-ai-instruction]");
    /** @type {Record<string, string>} */
    const body = {};
    if (select instanceof HTMLSelectElement && select.value !== "") body.ai_instruction = select.value;

    button.disabled = true;
    status(root, root.dataset.textBusy || "");
    try {
        const result = /** @type {import("./lib/http.js").JsonResult<ReplyDraftResponse>} */ (await postJson(url, body));
        if (!result.ok || !result.data || typeof result.data.text !== "string") {
            status(root, result.data?.message || root.dataset.textFailed || "");
            return;
        }
        status(root, result.data.instruction || "");
        await apply(root, target, result.data);
    } catch {
        status(root, root.dataset.textFailed || "");
    } finally {
        button.disabled = false;
    }
}

document.addEventListener("click", (event) => {
    const button = event.target instanceof Element ? event.target.closest("[data-reply-draft-trigger]") : null;
    const root = button?.closest(ROOT);
    if (!(button instanceof HTMLButtonElement) || !(root instanceof HTMLElement)) return;
    event.preventDefault();
    void suggest(root, button);
});
