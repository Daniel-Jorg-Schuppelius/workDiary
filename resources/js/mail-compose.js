/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : mail-compose.js
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

/*
 * Verfassen im Mailclient (Feature 209, MVP-2040): Der Dialog speichert kurz
 * nach jeder Eingabe selbst. Gespeichert wird immer nur ein Stand zugleich;
 * die Version aus der Antwort geht in den nächsten Stand. Antwortet der Server
 * mit 409, liegt ein neuerer Stand vor (zweiter Tab): Dann hält der Dialog an
 * und überschreibt nichts. „Entwurf speichern“ läuft über den gewöhnlichen
 * Dialogweg (app.js), wartet aber auf ein laufendes Speichern.
 *
 * Senden (MVP-2041) speichert zuerst den letzten Stand und beauftragt dann
 * genau diese Version. Der Schlüssel des Dialogs macht einen zweiten Klick
 * harmlos; erst eine Abweisung bringt einen neuen. Meldet der Server
 * Team-Konflikte, erscheint der Hinweis mit Bestätigung im Formular.
 *
 * MVP-2090: Ohne Termin wartet der Auftrag die Rückgängig-Frist; der Dialog
 * zählt herunter und kann bis zur Übergabe abbrechen. Mit Termin geht es
 * gleich zurück. Wartet beim Öffnen schon ein Auftrag, speichert der Dialog
 * nichts, bis er abgebrochen ist. Eine Vorlage wird in den gespeicherten
 * Entwurf eingefügt; ihren Text setzt der Editor an der Schreibmarke ein.
 */

import { request } from "./lib/http.js";
import { sameOriginPath, setHtml, trustedServerHtml } from "./lib/html.js";
// Empfängervorschläge an den Feldern An/Cc/Bcc (MVP-2086).
import "./mail-recipients.js";

const FORM = "form[data-mail-compose]";
const AUTOSAVE_HEADER = "X-Mail-Autosave";
const DEBOUNCE_MS = 1500;

/**
 * Antwort des Speicherns (MailDraftController::saved()) bzw. Fehlerantwort.
 *
 * @typedef {object} DraftAttachment
 * @property {string} id
 * @property {string} name
 * @property {string} size
 * @property {string|null} download_url
 * @property {string} delete_url
 * @property {boolean} from_source
 *
 * @typedef {object} SavedDraft
 * @property {string} [draft]
 * @property {number} [version]
 * @property {string} [update_url]
 * @property {string} [edit_url]
 * @property {string} [status]
 * @property {DraftAttachment[]} [attachments]
 * @property {string} [html]    Text einer eingefügten Vorlage
 * @property {string} [message]
 * @property {Record<string, string[]>} [errors]
 */

/**
 * @typedef {object} ComposeState
 * @property {number} changes   Eingaben seit dem Öffnen
 * @property {number} saved     Stand der Eingaben beim letzten Speichern
 * @property {number|undefined} timer
 * @property {Promise<void>|null} running
 * @property {boolean} again    während des Speicherns kam neue Eingabe
 * @property {boolean} stopped  Konflikt oder Löschen: nichts mehr speichern
 */

/** @type {WeakMap<HTMLFormElement, ComposeState>} */
const states = new WeakMap();

/** @param {HTMLFormElement} form @returns {ComposeState} */
function stateOf(form) {
    let state = states.get(form);
    if (!state) {
        state = { changes: 0, saved: 0, timer: undefined, running: null, again: false, stopped: form.dataset.mailComposeLocked === "1" };
        states.set(form, state);
    }
    return state;
}

/** @param {ComposeState} state */
const isDirty = (state) => state.changes !== state.saved;

/** @param {HTMLFormElement} form @param {string} text @param {boolean} [error] */
function setStatus(form, text, error = false) {
    const status = form.querySelector("[data-mail-compose-status]");
    if (!status) return;
    status.textContent = text;
    status.classList.toggle("text-error", error);
    status.classList.toggle("text-muted", !error);
}

/** @param {HTMLFormElement} form @returns {HTMLFormElement|null} */
function deleteFormOf(form) {
    const dialog = form.closest(".wd-dialog");
    return dialog ? dialog.querySelector("form[data-mail-compose-delete]") : null;
}

/**
 * @param {HTMLFormElement} form
 * @param {DraftAttachment} item
 * @returns {HTMLElement|null}
 */
function attachmentNode(form, item) {
    const template = /** @type {HTMLTemplateElement|null} */ (form.querySelector("template[data-mail-compose-attachment-template]"));
    const node = template?.content.firstElementChild?.cloneNode(true);
    if (!(node instanceof HTMLElement)) return null;

    const link = node.querySelector("[data-attachment-link]");
    const name = node.querySelector("[data-attachment-name]");
    if (link instanceof HTMLAnchorElement) {
        link.textContent = item.name;
        link.hidden = item.download_url === null;
        if (item.download_url !== null) link.href = item.download_url;
    }
    if (name instanceof HTMLElement) {
        name.textContent = item.name;
        name.hidden = item.download_url !== null;
    }
    const source = node.querySelector("[data-attachment-source]");
    if (source instanceof HTMLElement) source.hidden = !item.from_source;
    const size = node.querySelector("[data-attachment-size]");
    if (size) size.textContent = item.size;
    const remove = node.querySelector("[data-mail-compose-remove]");
    if (remove instanceof HTMLElement) {
        remove.dataset.url = item.delete_url;
        const label = (remove.dataset.label ?? "").replace(":name", item.name);
        remove.setAttribute("aria-label", label);
        remove.setAttribute("title", label);
    }
    return node;
}

/**
 * Antwort eines gespeicherten Stands übernehmen: Version, Ziel und Anhänge.
 *
 * @param {HTMLFormElement} form
 * @param {SavedDraft} payload
 */
function applySaved(form, payload) {
    const version = /** @type {HTMLInputElement|null} */ (form.querySelector("[data-mail-compose-version]"));
    if (version && payload.version !== undefined) {
        version.value = String(payload.version);
        version.disabled = false;
    }
    if (typeof payload.update_url === "string" && form.getAttribute("action") !== payload.update_url) {
        // Erster Stand angelegt: ab jetzt wird dieser Entwurf fortgeschrieben.
        form.setAttribute("action", payload.update_url);
        const method = /** @type {HTMLInputElement|null} */ (form.querySelector("[data-mail-compose-method]"));
        if (method) method.disabled = false;
        form.querySelectorAll("[data-mail-compose-source]").forEach((source) => source.remove());
        const remover = deleteFormOf(form);
        if (remover) {
            remover.setAttribute("action", payload.update_url);
            remover.hidden = false;
        }
    }
    if (typeof payload.draft === "string") {
        form.dataset.draft = payload.draft;
        if (form.dataset.sendUrlTemplate) {
            form.dataset.sendUrl = form.dataset.sendUrlTemplate.replace("__draft__", encodeURIComponent(payload.draft));
        }
    }
    if (typeof payload.edit_url === "string") {
        form.dataset.editUrl = payload.edit_url;
        form.querySelector("[data-mail-compose-reload]")?.setAttribute("href", payload.edit_url);
    }
    const list = form.querySelector("[data-mail-compose-attachments]");
    if (list && Array.isArray(payload.attachments)) {
        list.replaceChildren(
            ...payload.attachments
                .map((item) => attachmentNode(form, item))
                .filter((node) => node !== null),
        );
    }
    if (typeof payload.status === "string") setStatus(form, payload.status);
}

/** @param {HTMLFormElement} form @param {SavedDraft|null} payload */
function showConflict(form, payload) {
    const state = stateOf(form);
    state.stopped = true;
    window.clearTimeout(state.timer);
    const banner = /** @type {HTMLElement|null} */ (form.querySelector("[data-mail-compose-conflict]"));
    if (banner) banner.hidden = false;
    setStatus(form, typeof payload?.message === "string" ? payload.message : "", true);
}

/**
 * Speichert den aktuellen Stand. Dateien gehen nur mit, wenn sie gerade
 * gewählt wurden; danach leert sich das Feld, damit sie nicht doppelt kommen.
 *
 * @param {HTMLFormElement} form
 * @param {{ files?: boolean }} [options]
 * @returns {Promise<void>}
 */
function save(form, { files = false } = {}) {
    const state = stateOf(form);
    if (state.stopped) return Promise.resolve();
    if (state.running) {
        state.again = true;
        return state.running;
    }
    window.clearTimeout(state.timer);

    const body = new FormData(form);
    const fileInput = /** @type {HTMLInputElement|null} */ (form.querySelector("[data-mail-compose-files]"));
    if (!files) body.delete("attachments[]");
    const startedAt = state.changes;
    setStatus(form, form.dataset.textSaving ?? "");

    state.running = (async () => {
        try {
            const response = await request(form.getAttribute("action") ?? "", {
                method: "POST",
                body,
                headers: { [AUTOSAVE_HEADER]: "1" },
            });
            const payload = /** @type {SavedDraft|null} */ (await response.json().catch(() => null));
            if (response.ok) {
                state.saved = startedAt;
                if (files && fileInput) fileInput.value = "";
                applySaved(form, payload ?? {});
            } else if (response.status === 409) {
                showConflict(form, payload);
            } else if (response.status === 422) {
                const first = payload?.errors ? Object.values(payload.errors).flat()[0] : payload?.message;
                setStatus(form, (form.dataset.textInvalid ?? ":error").replace(":error", String(first ?? "")), true);
            } else {
                setStatus(form, form.dataset.textFailed ?? "", true);
            }
        } catch {
            setStatus(form, form.dataset.textFailed ?? "", true);
        } finally {
            state.running = null;
        }
        if (state.again && !state.stopped) {
            state.again = false;
            if (isDirty(state)) await save(form);
        }
    })();

    return state.running;
}

/** @param {HTMLFormElement} form */
function schedule(form) {
    const state = stateOf(form);
    if (state.stopped) return;
    state.changes += 1;
    window.clearTimeout(state.timer);
    state.timer = window.setTimeout(() => void save(form), DEBOUNCE_MS);
}

/** @param {Event} event @returns {HTMLFormElement|null} */
function composeFormOf(event) {
    const target = event.target;
    return target instanceof Element ? /** @type {HTMLFormElement|null} */ (target.closest(FORM)) : null;
}

document.addEventListener("input", (event) => {
    const form = composeFormOf(event);
    if (!form || (event.target instanceof HTMLInputElement && event.target.type === "file")) return;
    schedule(form);
});

document.addEventListener("change", (event) => {
    const form = composeFormOf(event);
    if (!form) return;
    const target = event.target;
    if (target instanceof HTMLInputElement && target.type === "file") {
        if (target.files && target.files.length > 0) {
            stateOf(form).changes += 1;
            void save(form, { files: true });
        }
        return;
    }
    if (target instanceof HTMLSelectElement || (target instanceof HTMLInputElement && target.type === "checkbox")) {
        schedule(form);
    }
});

/**
 * Antwort des Sendens (MailDispatchController::store()).
 *
 * @typedef {object} SendAnswer
 * @property {string} [status]
 * @property {string} [message]
 * @property {string} [redirect]
 * @property {string} [next_key]
 * @property {string} [notice]
 * @property {number} [version]
 * @property {{ cancel_url: string, seconds: number }|null} [undo]
 *
 * Antwort des Abbrechens (MailDispatchController::cancel()).
 *
 * @typedef {object} CancelAnswer
 * @property {boolean} [cancelled]
 * @property {string} [message]
 * @property {string|null} [next_key]
 * @property {string|null} [redirect]
 */

/** @type {WeakMap<HTMLFormElement, { timer: number, url: string, redirect: string|undefined }>} */
const undos = new WeakMap();

/** Senden und Speichern sperren, solange ein Auftrag wartet. @param {HTMLFormElement} form @param {boolean} locked */
function lockActions(form, locked) {
    const dialog = form.closest(".wd-dialog") ?? form;
    dialog.querySelectorAll("[data-mail-compose-send], button[type=submit]").forEach((button) => {
        if (button instanceof HTMLButtonElement && (button.form === form || button.closest(FORM) === form)) button.disabled = locked;
    });
}

/** @param {string|null|undefined} target */
function leave(target) {
    const path = sameOriginPath(target ?? undefined);
    if (path !== null) window.location.assign(path);
}

/**
 * Bricht einen wartenden Auftrag ab. Gelingt es, ist der Entwurf wieder frei
 * und ein nächstes Senden braucht einen neuen Schlüssel.
 *
 * @param {HTMLFormElement} form
 * @param {string} url
 * @returns {Promise<CancelAnswer|null>} Antwort bei Erfolg, sonst null
 */
async function cancelDispatch(form, url) {
    try {
        const response = await request(url, { method: "POST" });
        const payload = /** @type {CancelAnswer|null} */ (await response.json().catch(() => null));
        if (response.ok && payload?.cancelled) {
            const key = /** @type {HTMLInputElement|null} */ (form.querySelector("[data-mail-compose-send-key]"));
            if (key && typeof payload.next_key === "string") key.value = payload.next_key;
            delete form.dataset.mailComposeLocked;
            stateOf(form).stopped = false;
            lockActions(form, false);
            setStatus(form, payload.message ?? "");
            return payload;
        }
        setStatus(form, payload?.message ?? form.dataset.textCancelFailed ?? "", true);
        if (payload?.redirect) leave(payload.redirect);
    } catch {
        setStatus(form, form.dataset.textCancelFailed ?? "", true);
    }
    return null;
}

/**
 * Rückgängig-Frist: zählt herunter und geht danach wie gewohnt zurück.
 *
 * @param {HTMLFormElement} form
 * @param {SendAnswer} payload
 */
function startUndo(form, payload) {
    const bar = /** @type {HTMLElement|null} */ (form.querySelector("[data-mail-compose-undo]"));
    const text = bar?.querySelector("[data-mail-compose-undo-text]");
    if (!bar || !text || !payload.undo) {
        leave(payload.redirect);
        return;
    }
    let remaining = Math.max(1, payload.undo.seconds);
    const show = () => {
        text.textContent = (form.dataset.textUndo ?? ":seconds").replace(":seconds", String(remaining));
    };
    show();
    bar.hidden = false;
    lockActions(form, true);
    const timer = window.setInterval(() => {
        remaining -= 1;
        if (remaining > 0) {
            show();
            return;
        }
        window.clearInterval(timer);
        undos.delete(form);
        leave(payload.redirect);
    }, 1000);
    undos.set(form, { timer, url: payload.undo.cancel_url, redirect: payload.redirect });
}

/**
 * @param {HTMLFormElement} form
 * @param {HTMLButtonElement} button
 * @returns {Promise<void>}
 */
async function send(form, button) {
    const state = stateOf(form);
    if (state.stopped) return;
    button.disabled = true;
    try {
        window.clearTimeout(state.timer);
        if (state.running) await state.running;
        if (isDirty(state) || !form.dataset.sendUrl) await save(form);
        // Ohne gespeicherten Stand wird nichts gesendet: Der Server sendet nur, was er kennt.
        if (state.stopped || isDirty(state) || !form.dataset.sendUrl) return;

        const body = new FormData(form);
        body.delete("attachments[]");
        body.delete("_method");
        // Ohne Termin hält der Server den Auftrag die Rückgängig-Frist lang zurück.
        if (String(body.get("scheduled_at") ?? "") === "") {
            body.delete("scheduled_at");
            body.set("undo", "1");
        }
        setStatus(form, form.dataset.textSending ?? "");
        const response = await request(form.dataset.sendUrl, { method: "POST", body });
        const payload = /** @type {SendAnswer|null} */ (await response.json().catch(() => null));
        const notice = form.querySelector("[data-mail-compose-send-notice]");
        if (response.status === 409) {
            showConflict(form, payload);
            return;
        }
        if (response.status === 422 && typeof payload?.notice === "string" && notice) {
            setHtml(notice, trustedServerHtml(payload.notice));
            // Der Haken gilt nur fürs Senden (Server prüft ihn); „Entwurf speichern“ soll er nicht sperren.
            notice.querySelectorAll("[required]").forEach((field) => field.removeAttribute("required"));
            setStatus(form, payload.message ?? "", true);
            return;
        }
        if (!response.ok || !payload) {
            setStatus(form, payload?.message ?? form.dataset.textSendFailed ?? "", true);
            return;
        }
        if (payload.status === "rejected") {
            // Abgewiesen: Der Entwurf bleibt; ein neuer Versuch braucht einen neuen Schlüssel.
            const key = /** @type {HTMLInputElement|null} */ (form.querySelector("[data-mail-compose-send-key]"));
            if (key && typeof payload.next_key === "string") key.value = payload.next_key;
            setStatus(form, payload.message ?? "", true);
            return;
        }
        state.stopped = true;
        if (payload.undo) {
            setStatus(form, "");
            startUndo(form, payload);
            return;
        }
        leave(payload.redirect);
    } catch {
        setStatus(form, form.dataset.textSendFailed ?? "", true);
    } finally {
        if (!undos.has(form)) button.disabled = false;
    }
}

/**
 * Vorlage einfügen: erst den Stand speichern, dann Dateien und Text holen.
 *
 * @param {HTMLFormElement} form
 * @param {HTMLButtonElement} button
 * @returns {Promise<void>}
 */
async function applyTemplate(form, button) {
    const select = form.querySelector("[data-mail-compose-template]");
    const state = stateOf(form);
    if (!(select instanceof HTMLSelectElement) || select.value === "" || state.stopped) return;
    button.disabled = true;
    try {
        window.clearTimeout(state.timer);
        if (state.running) await state.running;
        if (isDirty(state) || !form.dataset.draft) await save(form);
        if (state.stopped || isDirty(state) || !form.dataset.draft || !form.dataset.templateUrlTemplate) return;

        const version = /** @type {HTMLInputElement|null} */ (form.querySelector("[data-mail-compose-version]"));
        const url = form.dataset.templateUrlTemplate.replace("__draft__", encodeURIComponent(form.dataset.draft));
        const response = await request(url, { method: "POST", json: { template: select.value, version: Number(version?.value ?? 0) } });
        const payload = /** @type {SavedDraft|null} */ (await response.json().catch(() => null));
        if (response.status === 409) {
            showConflict(form, payload);
            return;
        }
        if (!response.ok || !payload) {
            const first = payload?.errors ? Object.values(payload.errors).flat()[0] : payload?.message;
            setStatus(form, (form.dataset.textInvalid ?? ":error").replace(":error", String(first ?? "")), true);
            return;
        }
        applySaved(form, payload);
        if (typeof payload.html === "string" && payload.html !== "") {
            form.querySelector("[data-rich-text-editor]")?.dispatchEvent(new CustomEvent("rich-text:insert", { detail: { html: payload.html } }));
        }
        select.value = "";
        setStatus(form, form.dataset.textTemplateApplied ?? "");
    } catch {
        setStatus(form, form.dataset.textFailed ?? "", true);
    } finally {
        button.disabled = false;
    }
}

document.addEventListener("click", (event) => {
    const target = event.target instanceof Element ? event.target : null;
    const form = target?.closest(FORM);
    if (!(form instanceof HTMLFormElement)) return;

    const apply = target?.closest("[data-mail-compose-template-apply]");
    if (apply instanceof HTMLButtonElement && !apply.disabled) {
        event.preventDefault();
        void applyTemplate(form, apply);
        return;
    }

    // Abbrechen eines beim Öffnen schon wartenden Auftrags.
    const cancel = target?.closest("[data-mail-compose-cancel]");
    if (cancel instanceof HTMLButtonElement && !cancel.disabled && cancel.dataset.url) {
        event.preventDefault();
        cancel.disabled = true;
        void cancelDispatch(form, cancel.dataset.url).then((answer) => {
            if (answer) form.querySelector("[data-mail-compose-waiting]")?.remove();
            else cancel.disabled = false;
        });
        return;
    }

    // Rückgängig innerhalb der Frist nach „Senden“.
    const undo = target?.closest("[data-mail-compose-undo-cancel]");
    const pending = undos.get(form);
    if (undo instanceof HTMLButtonElement && !undo.disabled && pending) {
        event.preventDefault();
        window.clearInterval(pending.timer);
        undos.delete(form);
        undo.disabled = true;
        void cancelDispatch(form, pending.url).then((answer) => {
            undo.disabled = false;
            const bar = /** @type {HTMLElement|null} */ (form.querySelector("[data-mail-compose-undo]"));
            if (answer && bar) bar.hidden = true;
            else if (!answer) leave(pending.redirect);
        });
    }
});

document.addEventListener("click", (event) => {
    const button = event.target instanceof Element ? event.target.closest("[data-mail-compose-send]") : null;
    if (!(button instanceof HTMLButtonElement) || button.disabled) return;
    const form = button.form;
    if (!(form instanceof HTMLFormElement) || !form.matches(FORM)) return;
    event.preventDefault();
    void send(form, button);
});

// Anhang entfernen, ohne den Stand des Textes anzufassen.
document.addEventListener("click", async (event) => {
    const target = event.target instanceof Element ? event.target.closest("[data-mail-compose-remove]") : null;
    if (!(target instanceof HTMLElement)) return;
    const url = target.dataset.url;
    const item = target.closest("[data-mail-compose-attachment]");
    if (!url || !item) return;
    event.preventDefault();
    if (target instanceof HTMLButtonElement) target.disabled = true;
    try {
        const response = await request(url, { method: "DELETE" });
        if (response.ok || response.status === 404) {
            item.remove();
            return;
        }
    } catch {
        // Bleibt stehen; der nächste Versuch entscheidet.
    }
    if (target instanceof HTMLButtonElement) target.disabled = false;
});

// „Entwurf speichern“ wartet auf ein laufendes Speichern, damit die Version stimmt.
document.addEventListener(
    "submit",
    (event) => {
        const form = event.target;
        if (form instanceof HTMLFormElement && form.matches("form[data-mail-compose-delete]")) {
            const compose = form.closest(".wd-dialog")?.querySelector(FORM);
            if (compose instanceof HTMLFormElement) {
                const state = stateOf(compose);
                state.stopped = true;
                window.clearTimeout(state.timer);
            }
            return;
        }
        if (!(form instanceof HTMLFormElement) || !form.matches(FORM)) return;
        const state = stateOf(form);
        window.clearTimeout(state.timer);
        if (!state.running) {
            state.saved = state.changes;
            return;
        }
        event.preventDefault();
        event.stopImmediatePropagation();
        const submitter = /** @type {SubmitEvent} */ (event).submitter;
        void state.running.then(() => {
            if (state.stopped) return;
            form.requestSubmit(submitter instanceof HTMLButtonElement && submitter.form === form ? submitter : undefined);
        });
    },
    true,
);

// Schließen des Dialogs sichert den letzten Stand noch.
document.addEventListener(
    "close",
    (event) => {
        const dialog = event.target;
        if (!(dialog instanceof HTMLDialogElement)) return;
        dialog.querySelectorAll(FORM).forEach((form) => {
            const state = stateOf(/** @type {HTMLFormElement} */ (form));
            if (!state.stopped && isDirty(state)) void save(/** @type {HTMLFormElement} */ (form));
        });
    },
    true,
);

window.addEventListener("beforeunload", (event) => {
    const pending = Array.from(document.querySelectorAll(FORM)).some((form) => {
        const state = stateOf(/** @type {HTMLFormElement} */ (form));
        return !state.stopped && (isDirty(state) || state.running !== null);
    });
    if (pending) event.preventDefault();
});
