// Alpine-Build-Switch (CSP Stufe 2, MVP-346): welcher Build hier landet,
// entscheidet die ENV ALPINE_CSP_BUILD über den Vite-Alias in vite.config.js
// (alpinejs → @alpinejs/csp). Der gesamte Code ist CSP-konform refactored
// (alle Komponenten via Alpine.data in resources/js/alpine/components.js,
// keine vom CSP-Parser abgelehnten Inline-Ausdrücke in Direktiven; Gate:
// CspNonceTest + Sweep). Produktiv umschalten erst nach Browser-Smoke-Test
// aller interaktiven Seiten (zusammen mit CSP_SCRIPT_NONCE, dann rebuild).
import Alpine from "alpinejs";
import { registerAlpineComponents } from "./alpine/components.js";
import { registerEntryBar } from "./alpine/entry-bar.js";
import { registerIdeaEditor } from "./idea-editor.js";
import { registerIdeaCanvas } from "./idea-canvas.js";
import { registerDesignEditor } from "./design-editor.js";
import flatpickr from "flatpickr";
import "flatpickr/dist/flatpickr.min.css";
import { German } from "flatpickr/dist/l10n/de.js";
import weekSelect from "flatpickr/dist/plugins/weekSelect/weekSelect.js";
import { bindPushToggle } from "./push.js";
import { mergePrefill, valuesFromDataset } from "./lib/option-prefill.js";
import { registerServiceWorker, bindInstallPrompt } from "./pwa.js";
import { initOfflineSync } from "./offline-sync.js";
import { initVideoPositions } from "./video-position.js";
import { initVideoProgress } from "./video-progress.js";
import { initStorageEstimate } from "./storage-estimate.js";
import { initVideoQuality } from "./video-quality.js";
import { initNfc } from "./nfc.js";
import { initDialogForms } from "./dialog-forms.js";
import { initOvernightField } from "./overnight-field.js";
import { initSubmitBusy } from "./submit-busy.js";
import { __ } from "./i18n.js";
import { clearHtml, html, setHtml, safeUrl, sameOriginPath, trustedServerHtml } from "./lib/html.js";
import { postJson, request } from "./lib/http.js";
import { toMinutes } from "./lib/time.js";
import {
    DRAG_MEDIA_QUERY,
    baseRect,
    clampOffset,
    dragOffset,
    isDragBlocked,
    translateValue,
} from "./lib/dialog-drag.js";
import { initCharts } from "./charts.js";
import "./sortable-tables.js";
import "./bulk-selection.js";
import "./zone-editor.js";
import "./guide-editor.js";
import "./inline-actions.js";
import "./contact-persons.js";
import "./global-search.js";
import "./header-autohide.js";
import "./help-drawer.js";
import "./help-center.js";
import "./shortcuts.js";
import "./quick-book.js";
import "./agile-backlog.js";
import "./dashboard-customize.js";
import "./workspace-editor.js";
import "./kanban.js";
import "./tour-stops.js";
import "./protocol-item-order.js";
import "./layout.js";
import "./oauth-popup.js";
import "./action-menu.js";
import "./toolbar-overflow.js";
import "./dictation.js";
import "./upload-form.js";
import "./attachment-drop.js";
import "./chunk-upload.js";
import "./collapsible-section.js";
// facility-picker.js / tag-picker.js / work-schedule-form.js wurden in
// alpine/components.js als Alpine.data-Komponenten überführt (CSP-konform).

// PWA: Service Worker registrieren + Install-Button binden.
if (typeof window !== "undefined") {
    window.addEventListener("load", () => {
        registerServiceWorker();
        bindInstallPrompt();
        // Offline-Sync-Outbox (Feature 035, Phase 2): fängt markierte
        // Formulare nur im Offline-Fall ab und flusht bei Online/Fokus.
        initOfflineSync();
        initVideoPositions();
        initVideoQuality();
        initVideoProgress();
        initSubmitBusy();
        initStorageEstimate();
    });
}

window.Alpine = Alpine;
registerAlpineComponents(Alpine);
registerEntryBar(Alpine);
registerIdeaEditor(Alpine);
registerIdeaCanvas(Alpine);
registerDesignEditor(Alpine);
Alpine.start();

// Interaktive Diagramme (Progressive Enhancement): lädt Chart.js nur, wenn
// enhancebare `figure.wd-chart` auf der Seite sind. Ohne JS / im PDF bleibt das
// serverseitige SVG die Darstellung.
initCharts();
initNfc();

const htmlLang = (document.documentElement.lang || "de").toLowerCase();
const isGerman = htmlLang.startsWith("de");
const locale = isGerman ? German : "default";

// Sichtbares Eingabeformat je Oberflächensprache (deutsch TT.MM.JJJJ, englisch
// MM/TT/JJJJ usw.), während das tatsächlich abgeschickte (versteckte) Feld
// stets ISO `Y-m-d` bleibt — via Flatpickrs altInput/altFormat. Ohne altFormat
// zeigt das Feld sonst das ISO-Format, das viele als „englisch" empfinden.
// Bevorzugt das organisations-/benutzerseitig konfigurierte Format
// (window.__formats, im Layout gesetzt); fällt sonst auf die Sprach-Ableitung
// zurück. So zeigt der Datepicker dasselbe Format wie die serverseitige Anzeige.
/** @type {Record<string, string>} */
const dateFormatByLang = { de: "d.m.Y", en: "m/d/Y", fr: "d/m/Y", it: "d/m/Y" };
const cfgFormats = (typeof window !== "undefined" && window.__formats) || {};
// PHP-Token → flatpickr-Token: identisch bis auf AM/PM (PHP "A" → flatpickr "K").
/** @param {string | null | undefined} fmt */
const toFlatpickrFormat = (fmt) => String(fmt || "").replace(/A/g, "K");
const dateAltFormat =
    cfgFormats.date || dateFormatByLang[htmlLang.slice(0, 2)] || "Y-m-d";
const timeAltFormat = toFlatpickrFormat(cfgFormats.time || "H:i");
// 12-Stunden-Format erkennen (PHP "h"=12h, "H"=24h; "K"=AM/PM nach Konvertierung).
const timeIs24h = !/[hK]/.test(timeAltFormat);
const datetimeAltFormat = dateAltFormat + " " + timeAltFormat;


/** @param {string} rawValue */
const normalizeCompactTimeValue = (rawValue) => {
    const raw = String(rawValue || "").trim();
    if (!raw) return null;

    // Bereits im gewünschten Format: HH:MM
    const colonMatch = raw.match(/^(\d{1,2}):(\d{1,2})$/);
    if (colonMatch) {
        const hour = Number.parseInt(colonMatch[1], 10);
        const minute = Number.parseInt(colonMatch[2], 10);
        if (hour >= 0 && hour <= 23 && minute >= 0 && minute <= 59) {
            return `${String(hour).padStart(2, "0")}:${String(minute).padStart(2, "0")}`;
        }
        return null;
    }

    // Komfort-Eingaben ohne Doppelpunkt: 7 -> 07:00, 930 -> 09:30, 1130 -> 11:30
    const compact = raw.replace(/\D+/g, "");
    if (!compact || compact.length > 4) return null;

    let hour = 0;
    let minute = 0;
    if (compact.length <= 2) {
        hour = Number.parseInt(compact, 10);
        minute = 0;
    } else if (compact.length === 3) {
        hour = Number.parseInt(compact.slice(0, 1), 10);
        minute = Number.parseInt(compact.slice(1), 10);
    } else {
        hour = Number.parseInt(compact.slice(0, 2), 10);
        minute = Number.parseInt(compact.slice(2), 10);
    }

    if (hour < 0 || hour > 23 || minute < 0 || minute > 59) return null;
    return `${String(hour).padStart(2, "0")}:${String(minute).padStart(2, "0")}`;
};

/** @param {Element} el */
const applyNormalizedTimeInput = (el) => {
    if (!(el instanceof HTMLInputElement)) return;
    const isTimeField =
        el.type === "time" || el.dataset.wdOriginalType === "time";
    if (!isTimeField) return;

    const preferredRaw = el.dataset.wdRawTimeValue || "";
    const normalized = normalizeCompactTimeValue(preferredRaw || el.value);
    if (!normalized) return;

    const currentValue = String(el.value || "").trim();
    if (currentValue === normalized) {
        el.dataset.wdRawTimeValue = "";
        return;
    }

    if (el._flatpickr) {
        // Kein triggerChange hier, sonst kann ein change->normalize->setDate-Loop entstehen.
        el._flatpickr.setDate(normalized, false, "H:i");
        el.dispatchEvent(new Event("input", { bubbles: true }));
        el.dispatchEvent(new Event("change", { bubbles: true }));
    } else {
        el.value = normalized;
        el.dispatchEvent(new Event("input", { bubbles: true }));
        el.dispatchEvent(new Event("change", { bubbles: true }));
    }

    el.dataset.wdRawTimeValue = "";
};

/** @param {Element} el */
const bindCompactTimeSupport = (el) => {
    if (!(el instanceof HTMLInputElement)) return;
    const isTimeField =
        el.type === "time" || el.dataset.wdOriginalType === "time";
    if (!isTimeField) return;
    if (el.dataset.wdCompactTimeBound === "1") return;

    el.dataset.wdCompactTimeBound = "1";
    el.addEventListener("input", () => {
        const raw = String(el.value || "").trim();
        if (/^\d{1,4}$/.test(raw) || /^\d{1,2}:\d{1,2}$/.test(raw)) {
            el.dataset.wdRawTimeValue = raw;
        }
    });
    el.addEventListener("blur", () => applyNormalizedTimeInput(el));
    el.addEventListener("change", () => applyNormalizedTimeInput(el));
    el.addEventListener("keydown", (event) => {
        if (event.key !== "Enter") return;
        applyNormalizedTimeInput(el);
    });
};

flatpickr('input[type="date"]', {
    locale,
    dateFormat: "Y-m-d",
    altInput: true,
    altFormat: dateAltFormat,
    weekNumbers: true,
    allowInput: true,
    disableMobile: true,
});

flatpickr('input[type="datetime-local"]', {
    locale,
    enableTime: true,
    time_24hr: timeIs24h,
    minuteIncrement: 1,
    dateFormat: "Y-m-d\\TH:i",
    altInput: true,
    altFormat: datetimeAltFormat,
    weekNumbers: true,
    allowInput: true,
    disableMobile: true,
});

/** @param {Element} el */
const prepareTimeInputForFlatpickr = (el) => {
    if (!(el instanceof HTMLInputElement)) return;
    if (el.dataset.wdOriginalType === "time") return;
    if (el.type !== "time") return;

    // Native <input type="time"> normalisiert Zeichenfolgen browserabhängig
    // (z. B. 1121 -> 11:01). Für konsistente Eingabe wird auf text umgestellt.
    el.dataset.wdOriginalType = "time";
    el.type = "text";
    el.inputMode = "numeric";
    if (!el.placeholder) el.placeholder = "HH:MM";
};

document.querySelectorAll('input[type="time"]').forEach((el) => {
    prepareTimeInputForFlatpickr(el);
    flatpickr(el, {
        locale,
        enableTime: true,
        noCalendar: true,
        time_24hr: true,
        minuteIncrement: 1,
        dateFormat: "H:i",
        allowInput: true,
        disableMobile: true,
    });
    bindCompactTimeSupport(el);
});

// Für dynamisch nachgeladene Felder (z. B. im Entry-Dialog)
/** @param {HTMLInputElement} el */
window.__initFlatpickr = (el) => {
    if (!el || el._flatpickr) return;
    const originalType = el.dataset?.wdOriginalType || "";
    let t = el.getAttribute("type");
    if (t === "text" && originalType === "time") t = "time";
    const dialogEl = el.closest("dialog");

    const common = dialogEl
        ? {
              // Im Modal: Picker direkt am <dialog>-Element anhängen, nicht
              // im scrollbaren modal-box. So wird der Picker nicht geclippt
              // und das Top-Layer-Rendering des Dialogs lässt ihn korrekt
              // über dem Backdrop erscheinen.
              static: false,
              appendTo: dialogEl,
          }
        : {};
    if (t === "date") {
        flatpickr(el, {
            locale,
            dateFormat: "Y-m-d",
            altInput: true,
            altFormat: dateAltFormat,
            weekNumbers: true,
            allowInput: true,
            disableMobile: true,
            ...common,
        });
    } else if (t === "datetime-local") {
        flatpickr(el, {
            locale,
            enableTime: true,
            time_24hr: timeIs24h,
            minuteIncrement: 1,
            dateFormat: "Y-m-d\\TH:i",
            altInput: true,
            altFormat: datetimeAltFormat,
            weekNumbers: true,
            allowInput: true,
            disableMobile: true,
            ...common,
        });
    } else if (t === "time") {
        prepareTimeInputForFlatpickr(el);
        flatpickr(el, {
            locale,
            enableTime: true,
            noCalendar: true,
            time_24hr: true,
            minuteIncrement: 1,
            dateFormat: "H:i",
            allowInput: true,
            disableMobile: true,
            ...common,
        });
        bindCompactTimeSupport(el);
    }
};

// Wochen-Auswahl: type="week" -> type="text" + weekSelect-Plugin (lokalisiert)
/** @type {NodeListOf<HTMLInputElement>} */ (
    document.querySelectorAll('input[type="week"]')
).forEach((el) => {
    const original = el.getAttribute("value") || ""; // z. B. "2026-W18"
    el.setAttribute("type", "text");

    let initialDate = null;
    const m = original.match(/^(\d{4})-W(\d{2})$/);
    if (m) {
        const year = parseInt(m[1], 10);
        const week = parseInt(m[2], 10);
        const simple = new Date(year, 0, 1 + (week - 1) * 7);
        const dow = simple.getDay();
        const isoMonday = new Date(simple);
        isoMonday.setDate(simple.getDate() - ((dow + 6) % 7));
        initialDate = isoMonday;
    }

    flatpickr(el, {
        locale,
        // Plugin<PlusWeeks> erweitert die Instanz; flatpickrs plugins-Liste kennt nur Plugin<{}>.
        plugins: [/** @type {import("flatpickr/dist/types/options").Plugin} */ (weekSelect())],
        dateFormat: "Y-\\WW",
        defaultDate: /** @type {import("flatpickr/dist/types/options").DateOption} */ (initialDate),
        weekNumbers: true,
        allowInput: true,
        disableMobile: true,
        onChange: (selectedDates, _dateStr, instance) => {
            if (!selectedDates.length) return;
            const d = selectedDates[0];
            const tmp = new Date(
                Date.UTC(d.getFullYear(), d.getMonth(), d.getDate()),
            );
            const dayNum = tmp.getUTCDay() || 7;
            tmp.setUTCDate(tmp.getUTCDate() + 4 - dayNum);
            const yearStart = new Date(Date.UTC(tmp.getUTCFullYear(), 0, 1));
            const weekNo = Math.ceil(
                ((Number(tmp) - Number(yearStart)) / 86400000 + 1) / 7,
            );
            const isoYear = tmp.getUTCFullYear();
            const isoWeek = String(weekNo).padStart(2, "0");
            instance.input.value = `${isoYear}-W${isoWeek}`;
        },
    });

    if (initialDate) {
        el.value = original;
    }
});

// "An Bildschirm anpassen"-Toggle für die Wochenansicht (persistiert in localStorage)
(() => {
    const STORAGE_KEY = "weekTableFit";
    /** @param {boolean} on */
    const apply = (on) => {
        document.documentElement.dataset.weekFit = on ? "1" : "0";
    };
    const stored = localStorage.getItem(STORAGE_KEY) === "1";
    apply(stored);
    /** @type {NodeListOf<HTMLInputElement>} */ (
        document.querySelectorAll("input[data-week-fit]")
    ).forEach((cb) => {
        cb.checked = stored;
        cb.addEventListener("change", () => {
            apply(cb.checked);
            localStorage.setItem(STORAGE_KEY, cb.checked ? "1" : "0");
            // andere Checkboxen synchronisieren (falls mehrere im DOM)
            /** @type {NodeListOf<HTMLInputElement>} */ (
                document.querySelectorAll("input[data-week-fit]")
            ).forEach((other) => {
                if (other !== cb) other.checked = cb.checked;
            });
        });
    });
})();

// Web-Push Toggle (Glocken-Icon im Layout, data-push-toggle)
if (typeof document !== "undefined") {
    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", () => bindPushToggle());
    } else {
        bindPushToggle();
    }
}

// Recurrence-Mode-Toggle: delegierter Listener für [data-recurrence-select]-Selects
// (funktioniert sowohl für statisch geladene als auch per Dialog nachgeladene Formulare)
document.addEventListener("change", (e) => {
    const sel = /** @type {HTMLSelectElement} */ (
        /** @type {HTMLElement} */ (e.target).closest(
            "select[data-recurrence-select]",
        )
    );
    if (!sel) return;
    const form = sel.closest("[data-recurrence-form]");
    if (!form) return;
    const val = sel.value;
    /** @type {NodeListOf<HTMLElement>} */ (
        form.querySelectorAll("[data-recurrence-show]")
    ).forEach((el) => {
        const modes = /** @type {string} */ (el.getAttribute("data-recurrence-show")).split(" ");
        el.hidden = !modes.includes(val);
    });
});

// Radio-Aktivierung per Fokus: in „Radio + Eingabefeld"-Zeilen (z. B.
// Zuordnungs-Inbox bestehend/neu) wählt der Fokus im Feld automatisch den
// zugehörigen Radio — verhindert stille required_if-Fehlschläge, wenn der
// Nutzer nur das vorbefüllte Feld nutzt, ohne den Radio umzuschalten.
document.addEventListener("focusin", (e) => {
    const label = /** @type {HTMLElement} */ (e.target).closest(
        "label[data-radio-activate]",
    );
    if (
        !label ||
        /** @type {HTMLElement} */ (e.target).matches("input[type=radio]")
    )
        return;
    const radio = /** @type {HTMLInputElement} */ (
        label.querySelector("input[type=radio]")
    );
    if (radio && !radio.checked) {
        radio.checked = true;
        radio.dispatchEvent(new Event("change", { bubbles: true }));
    }
});

// Kunden-abhängige Filterung in der Zuordnungs-Inbox-Gruppenbuchung
// (form[data-customer-filter]): der gewählte Kunde bzw. Kunden-Modus blendet
// fremde Optgroups in Projekt-/Fremdkunden-Selects aus — verhindert die
// 422-Ablehnung „Projekt gehört nicht zum gewählten Kunden".
/** @param {Element} form */
const applyInboxCustomerFilter = (form) => {
    const mode = /** @type {HTMLInputElement | null} */ (form.querySelector(
        'input[name="customer_mode"]:checked',
    ))?.value;
    const customer = /** @type {HTMLSelectElement | null} */ (form.querySelector('select[name="customer"]'))?.value || "";
    // internal → nur kundenlose Gruppen; new → keine Bestandsauswahl;
    // existing mit Kunde → nur dieser; sonst alles zeigen.
    const wanted =
        mode === "internal"
            ? ""
            : mode === "new"
              ? "__none__"
              : mode === "existing" && customer !== ""
                ? customer
                : null;

    // Gewählter Fremdkunde (Endkunde) schränkt die Projektauswahl zusätzlich
    // ein: „neu" → keine Bestandsprojekte (gehören nie dem neuen Endkunden),
    // „bestehend" mit Auswahl → nur dessen Projekte, sonst keine Einschränkung.
    const foreignMode = /** @type {HTMLInputElement | null} */ (form.querySelector(
        'input[name="foreign_mode"]:checked',
    ))?.value;
    const foreignSel =
        /** @type {HTMLSelectElement | null} */ (form.querySelector('select[name="foreign_customer"]'))?.value || "";
    const wantedForeign =
        wanted === null || wanted === "" || wanted === "__none__"
            ? null
            : foreignMode === "new"
              ? "__none__"
              : foreignMode === "existing" && foreignSel !== ""
                ? foreignSel
                : foreignMode === "none"
                  ? ""
                  : null;

    ["project", "foreign_customer"].forEach((name) => {
        const sel = /** @type {HTMLSelectElement | null} */ (form.querySelector(`select[name="${name}"]`));
        if (!sel) return;
        let cleared = false;
        /** @type {NodeListOf<HTMLOptGroupElement>} */ (sel.querySelectorAll("optgroup[data-customer]")).forEach((group) => {
            const groupShow =
                wanted === null || group.dataset.customer === wanted;
            let anyVisible = false;
            group.querySelectorAll("option").forEach((opt) => {
                let show = groupShow;
                if (show && name === "project" && wantedForeign !== null) {
                    show = (opt.dataset.foreign || "") === wantedForeign;
                }
                opt.hidden = !show;
                opt.disabled = !show;
                if (show) anyVisible = true;
                if (!show && opt.selected) {
                    opt.selected = false;
                    cleared = true;
                }
            });
            group.hidden = !anyVisible;
        });
        if (cleared) sel.value = "";

        // Fremdkunden-Fieldset: sichtbar machen, dass der gewählte Kunde
        // Endkunden hat (Hinweis mit Anzahl); ohne Treffer ist „bestehend" sinnlos.
        if (name === "foreign_customer") {
            const visible = sel.querySelectorAll(
                "optgroup[data-customer]:not([hidden]) option:not([hidden])",
            ).length;
            const fieldset = sel.closest("fieldset");
            const hint = /** @type {HTMLElement | null | undefined} */ (fieldset?.querySelector("[data-foreign-hint]"));
            const existingRadio = /** @type {HTMLInputElement | null | undefined} */ (fieldset?.querySelector(
                'input[name="foreign_mode"][value="existing"]',
            ));
            if (hint) {
                const showHint =
                    wanted !== null &&
                    wanted !== "__none__" &&
                    wanted !== "" &&
                    visible > 0;
                hint.hidden = !showHint;
                if (showHint)
                    hint.textContent = (
                        hint.dataset.hintTemplate || ":count"
                    ).replace(":count", String(visible));
            }
            if (existingRadio) {
                existingRadio.disabled = visible === 0;
                if (visible === 0 && existingRadio.checked) {
                    const none = /** @type {HTMLInputElement | null} */ (/** @type {HTMLFieldSetElement} */ (fieldset).querySelector(
                        'input[name="foreign_mode"][value="none"]',
                    ));
                    if (none) none.checked = true;
                }
            }
        }
    });
};
document.addEventListener("change", (e) => {
    const trigger = /** @type {HTMLElement} */ (e.target).closest(
        'select[name="customer"], select[name="foreign_customer"], input[name="customer_mode"], input[name="foreign_mode"]',
    );
    const form = trigger?.closest("form[data-customer-filter]");
    if (form) applyInboxCustomerFilter(form);
});
document.addEventListener("DOMContentLoaded", () => {
    document
        .querySelectorAll("form[data-customer-filter]")
        .forEach(applyInboxCustomerFilter);
});

// Generischer Dialog-Close-Handler:
// Schließt den nächsten umgebenden <dialog> für jedes [data-entry-modal-close]-Element.
// Ergänzt den entry-modal-spezifischen Handler weiter unten und greift für alle
// Standalone-<x-modal :embedded="false">-Dialoge (action-confirm, shift-dialog, …).
document.addEventListener("click", (event) => {
    // Der Entry-Dialog hat schon entschieden (Rückkehr in die Ursprungsmaske).
    if (event.defaultPrevented) return;
    const close = /** @type {HTMLElement} */ (event.target).closest(
        "[data-entry-modal-close]",
    );
    if (!close) return;
    const dialog = /** @type {HTMLDialogElement} */ (close.closest("dialog"));
    if (!dialog) {
        // Fragment als Seite (layouts.dialog-page): zurück, woher man kam.
        const page = /** @type {HTMLElement|null} */ (close.closest("[data-dialog-page]"));
        if (!page) return;
        event.preventDefault();
        if (window.history.length > 1) {
            window.history.back();
        } else {
            window.location.assign(sameOriginPath(page.dataset.dialogPageFallback) ?? "/");
        }
        return;
    }
    event.preventDefault();
    if (typeof dialog.close === "function") {
        dialog.close();
    }
});

// Dialoge am Header verschieben. Delegiert über document, damit alle
// <x-modal>-Dialoge (eingebettet im #entry-modal wie standalone) abgedeckt
// sind. Die Lage wird als `translate` auf der .modal-box gesetzt — dieselbe
// Eigenschaft, über die daisyUI die Box beim Öffnen animiert. Beim Schließen
// wird zurückgesetzt, damit der (wiederverwendete) Dialog zentriert öffnet.
// Pure Logik: resources/js/lib/dialog-drag.js.
(() => {
    if (typeof document === "undefined" || typeof window.matchMedia !== "function") return;

    const media = window.matchMedia(DRAG_MEDIA_QUERY);
    /** @type {WeakMap<HTMLElement, {x: number, y: number}>} */
    const applied = new WeakMap();
    /** @type {null | {box: HTMLElement, header: HTMLElement, pointerId: number, start: {x: number, y: number}, base: {x: number, y: number}, rect: {left: number, top: number, width: number, height: number}}} */
    let drag = null;

    const viewport = () => ({ width: window.innerWidth, height: window.innerHeight });

    /** @param {HTMLElement} box */
    const reset = (box) => {
        box.style.removeProperty("translate");
        applied.delete(box);
    };

    /** Alle Boxen offener Dialoge. */
    const openBoxes = () =>
        /** @type {HTMLElement[]} */ ([
            ...document.querySelectorAll("dialog[open] > .modal-box"),
        ]);

    document.addEventListener("pointerdown", (event) => {
        if (event.button !== 0 || !media.matches) return;
        const target = /** @type {HTMLElement} */ (event.target);
        const header = /** @type {HTMLElement|null} */ (target.closest(".wd-dialog__header"));
        if (!header) return;
        const box = /** @type {HTMLElement|null} */ (header.closest(".modal-box"));
        const dialog = /** @type {HTMLDialogElement|null} */ (box?.closest("dialog"));
        if (!box || !dialog || !dialog.open) return;
        if (isDragBlocked(target, header)) return;

        const base = applied.get(box) ?? { x: 0, y: 0 };
        drag = {
            box,
            header,
            pointerId: event.pointerId,
            start: { x: event.clientX, y: event.clientY },
            base,
            rect: baseRect(box.getBoundingClientRect(), base),
        };
        header.setPointerCapture(event.pointerId);
        box.dataset.wdDragging = "";
        // Flatpickr hängt am <dialog> und berechnet seine Lage nur beim Öffnen —
        // nach dem Verschieben stünde er neben dem Feld.
        dialog.querySelectorAll("input").forEach((input) => {
            input._flatpickr?.close();
        });
        event.preventDefault();
    });

    document.addEventListener("pointermove", (event) => {
        if (!drag || event.pointerId !== drag.pointerId) return;
        const offset = dragOffset({
            start: drag.start,
            current: { x: event.clientX, y: event.clientY },
            base: drag.base,
            box: drag.rect,
            viewport: viewport(),
        });
        drag.box.style.translate = translateValue(offset);
        applied.set(drag.box, offset);
    });

    /** @param {PointerEvent} event */
    const end = (event) => {
        if (!drag || event.pointerId !== drag.pointerId) return;
        delete drag.box.dataset.wdDragging;
        drag = null;
    };
    document.addEventListener("pointerup", end);
    document.addEventListener("pointercancel", end);

    // `close` bubbelt nicht → Capture-Phase.
    document.addEventListener(
        "close",
        (event) => {
            const dialog = event.target;
            if (!(dialog instanceof HTMLDialogElement)) return;
            dialog.querySelectorAll(".modal-box").forEach((box) => reset(/** @type {HTMLElement} */ (box)));
        },
        true,
    );

    // Fenster verkleinert: Lage neu begrenzen, damit der Header erreichbar bleibt.
    window.addEventListener("resize", () => {
        if (drag) return;
        openBoxes().forEach((box) => {
            const current = applied.get(box);
            if (!current) return;
            const offset = clampOffset(current, baseRect(box.getBoundingClientRect(), current), viewport());
            box.style.translate = translateValue(offset);
            applied.set(box, offset);
        });
    });

    // Unter 640 px gilt das Bottom-Sheet-Layout: Verschiebung aufheben.
    media.addEventListener("change", () => {
        if (media.matches) return;
        openBoxes().forEach(reset);
    });
})();

// Entry-Dialog: lädt Form/Detailansichten mit ?dialog=1 in ein globales <dialog>
(() => {
    if (typeof document === "undefined") return;

    /** @type {HTMLDialogElement | null} */
    let dialog = null;
    /** @type {HTMLElement | null} */
    let dialogBody = null;

    // Folgedialoge (Trigger mit data-entry-modal-stack): die Ursprungsmaske
    // wird samt Eingaben abgehängt und bei Abbruch oder Speichern wieder
    // eingesetzt. mutateDom hält Alpine davon ab, sie dabei abzubauen.
    /** @type {{url: string|null, nodes: ChildNode[]}[]} */
    const dialogStack = [];
    /** @type {string | null} */
    let currentUrl = null;
    let stackSaved = false;

    /** @param {() => void} fn */
    const withoutAlpine = (fn) =>
        typeof window.Alpine?.mutateDom === "function"
            ? window.Alpine.mutateDom(fn)
            : fn();

    const pushCurrentDialog = () => {
        const nodes = [.../** @type {HTMLElement} */ (dialogBody).childNodes];
        withoutAlpine(() => nodes.forEach((node) => node.remove()));
        dialogStack.push({ url: currentUrl, nodes });
    };

    const popToParentDialog = () => {
        const parent = dialogStack.pop();
        if (!parent) return false;
        clearHtml(dialogBody);
        withoutAlpine(() => /** @type {HTMLElement} */ (dialogBody).append(...parent.nodes));
        currentUrl = parent.url;
        return true;
    };

    const ensureDialog = () => {
        if (dialog && dialogBody) return { dialog, dialogBody };

        dialog = document.createElement("dialog");
        dialog.id = "entry-modal";
        dialog.className = "modal";
        setHtml(
            dialog,
            html`
                <div class="modal-box wd-modal-box wd-modal-box--standard p-0">
                    <div id="entry-modal-body"></div>
                </div>
                <form method="dialog" class="modal-backdrop">
                    <button aria-label="Close" data-entry-modal-close>close</button>
                </form>
            `,
        );
        document.body.appendChild(dialog);
        dialogBody = /** @type {HTMLElement} */ (dialog.querySelector("#entry-modal-body"));

        dialog.addEventListener("click", (event) => {
            const close = /** @type {HTMLElement} */ (event.target).closest(
                "[data-entry-modal-close]",
            );
            if (close) {
                event.preventDefault();
                if (!popToParentDialog()) /** @type {HTMLDialogElement} */ (dialog).close();
            }
        });
        dialog.addEventListener("cancel", (event) => {
            if (dialogStack.length === 0) return;
            event.preventDefault();
            popToParentDialog();
        });
        dialog.addEventListener("close", () => {
            dialogStack
                .splice(0)
                .forEach(({ nodes }) =>
                    nodes.forEach((node) => {
                        if (node instanceof Element) window.Alpine?.destroyTree?.(/** @type {HTMLElement} */ (node));
                    }),
                );
            currentUrl = null;
            // Ein gespeicherter Folgedialog hat Daten der Seite darunter geändert.
            if (stackSaved) {
                stackSaved = false;
                window.location.reload();
            }
        });

        return { dialog, dialogBody };
    };

    /** @param {string} url */
    const withDialogParam = (url) => {
        const target = new URL(url, window.location.origin);
        target.searchParams.set("dialog", "1");
        return target.toString();
    };

    /** @param {HTMLSelectElement} sel */
    const applyRecurrenceToggle = (sel) => {
        const form = sel.closest("[data-recurrence-form]");
        if (!form) return;
        const val = sel.value;
        /** @type {NodeListOf<HTMLElement>} */ (form.querySelectorAll("[data-recurrence-show]")).forEach((el) => {
            const modes = /** @type {string} */ (el.getAttribute("data-recurrence-show")).split(" ");
            el.hidden = !modes.includes(val);
        });
    };

    // Date-Range Linking: "Bis" darf nicht vor "Von" liegen. Wirkt sowohl
    // auf native Inputs (min/max-Constraint) als auch auf Flatpickr-
    // Instanzen (minDate/maxDate). Beim Setzen von "Von" wird "Bis" auch
    // korrigiert, falls es jetzt davor liegen würde.
    /** @param {ParentNode} root */
    const bindRangeLinks = (root) => {
        if (!root) return;
        /** @type {NodeListOf<HTMLElement>} */ (root.querySelectorAll("[data-range-link]")).forEach((wrap) => {
            if (wrap.dataset.rangeLinkBound === "1") return;
            wrap.dataset.rangeLinkBound = "1";
            const fromInput = /** @type {HTMLInputElement | null} */ (wrap.querySelector("[data-range-from]"));
            const toInput = /** @type {HTMLInputElement | null} */ (wrap.querySelector("[data-range-to]"));
            if (!fromInput || !toInput) return;

            const syncFromChanged = () => {
                const v = fromInput.value;
                if (toInput._flatpickr) {
                    toInput._flatpickr.set("minDate", v || null);
                }
                if (v) toInput.setAttribute("min", v);
                else toInput.removeAttribute("min");
                if (v && toInput.value && toInput.value < v) {
                    if (toInput._flatpickr) {
                        toInput._flatpickr.setDate(v, true);
                    } else {
                        toInput.value = v;
                    }
                }
            };
            const syncToChanged = () => {
                const v = toInput.value;
                if (fromInput._flatpickr) {
                    fromInput._flatpickr.set("maxDate", v || null);
                }
                if (v) fromInput.setAttribute("max", v);
                else fromInput.removeAttribute("max");
            };

            fromInput.addEventListener("change", syncFromChanged);
            fromInput.addEventListener("input", syncFromChanged);
            toInput.addEventListener("change", syncToChanged);
            toInput.addEventListener("input", syncToChanged);

            // Initial sync, falls bereits Werte vorhanden sind oder
            // Flatpickr nach diesem Handler initialisiert wird.
            queueMicrotask(() => {
                syncFromChanged();
                syncToChanged();
            });
        });
    };
    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", () =>
            bindRangeLinks(document),
        );
    } else {
        bindRangeLinks(document);
    }

    // Select-Suche (x-project-select searchable / Quick-Buchung): ein
    // `input[data-select-search="<select-id>"]` filtert die Optionen des
    // Selects live — Treffer über Options-Text UND Optgroup-Label (Kunde),
    // Nichttreffer werden versteckt+deaktiviert, leere Optgroups ausgeblendet.
    // Die Leer-Option und die aktuelle Auswahl bleiben unangetastet.
    document.addEventListener("input", (e) => {
        const input = /** @type {HTMLElement} */ (e.target).closest(
            "input[data-select-search]",
        );
        if (!(input instanceof HTMLInputElement)) return;
        const select = document.getElementById(input.dataset.selectSearch || "");
        if (!(select instanceof HTMLSelectElement)) return;
        const term = input.value.trim().toLowerCase();
        select.querySelectorAll("option").forEach((opt) => {
            if (opt.value === "") return;
            const group = opt.closest("optgroup");
            const hay = (
                (opt.textContent || "") +
                " " +
                (group ? group.label : "")
            ).toLowerCase();
            const show = term === "" || hay.includes(term) || opt.selected;
            opt.hidden = !show;
            opt.disabled = !show;
        });
        select.querySelectorAll("optgroup").forEach((group) => {
            group.hidden = !group.querySelector("option:not([hidden])");
        });
    });

    // Abhängige Dropdowns: ein "Kind"-Select (z. B. Projekt) mit
    // `data-depends-on="<name des Eltern-Selects>"` (z. B. "customer_id") wird
    // nach dem Eltern-Wert (Kunde) gefiltert. Jede Kind-<option> trägt
    // `data-parent="<eltern-wert>"` (z. B. die customer_id des Projekts).
    //  - Eltern-Wechsel  → Kind-Optionen filtern; bleibt genau eine übrig, wird
    //                      sie automatisch gewählt; ungültige Auswahl wird geleert.
    //  - Kind-Wechsel    → setzt den (eindeutigen) Eltern-Wert aus data-parent.
    // Leeres data-parent = "passt zu jedem Elternwert" (z. B. Org-Projekt).
    // `data-depends-autoselect="off"`: die leere Option bleibt gewählt, auch wenn
    // nur eine passt (Charge der Entnahme: leer = FEFO).
    // `data-depends-strict`: ohne Eltern-Wert passt keine Option, und das Feld
    // (`.fieldset`) verschwindet, solange nur die leere Option bleibt
    // (Variante des Materials: nur bei mehreren Varianten wählbar); verborgen
    // sendet es nichts, damit eine nicht wählbare gespeicherte Variante bleibt.
    // `data-depends-readonly`: gesperrtes Anzeigefeld, das nur ein- und ausblendet.
    /** @param {ParentNode} root */
    const bindDependentSelects = (root) => {
        if (!root) return;
        /** @type {NodeListOf<HTMLSelectElement>} */ (root.querySelectorAll("select[data-depends-on]")).forEach((child) => {
            if (child.dataset.dependentBound === "1") return;
            const scope = child.closest("form") || root;
            const parent = /** @type {HTMLSelectElement | null} */ (scope.querySelector(
                `select[name="${child.dataset.dependsOn}"]`,
            ));
            if (!parent) return;
            child.dataset.dependentBound = "1";

            /** @param {boolean} autoSelectSingle */
            const apply = (autoSelectSingle) => {
                const pv = parent.value;
                const strict = child.dataset.dependsStrict !== undefined;
                /** @type {HTMLOptionElement[]} */
                const visible = [];
                child.querySelectorAll("option").forEach((opt) => {
                    if (opt.value === "") {
                        opt.hidden = false;
                        opt.disabled = false;
                        return;
                    }
                    const ov = opt.dataset.parent ?? "";
                    const match = ov === "" || ov === pv || (pv === "" && !strict);
                    opt.hidden = !match;
                    opt.disabled = !match;
                    if (match) visible.push(opt);
                });
                // Kundengruppen (x-project-options) ohne sichtbare Option mit ausblenden.
                child.querySelectorAll("optgroup").forEach((group) => {
                    const any = group.querySelector("option:not([hidden])");
                    group.hidden = !any;
                    group.disabled = !any;
                });
                const sel = child.selectedOptions[0];
                if (child.value && sel && sel.hidden) {
                    child.value = "";
                }
                if (strict) {
                    const field = /** @type {HTMLElement | null} */ (child.closest(".fieldset"));
                    if (field) field.hidden = visible.length === 0;
                    if (child.dataset.dependsReadonly === undefined) child.disabled = visible.length === 0;
                }
                if (
                    autoSelectSingle &&
                    child.dataset.dependsAutoselect !== "off" &&
                    !child.value &&
                    pv !== "" &&
                    visible.length === 1
                ) {
                    child.value = visible[0].value;
                }
            };

            parent.addEventListener("change", () => apply(true));

            child.addEventListener("change", () => {
                const opt = child.selectedOptions[0];
                const ov = opt && opt.dataset ? opt.dataset.parent : "";
                if (ov && parent.value !== ov) {
                    parent.value = ov;
                    parent.dispatchEvent(
                        new Event("change", { bubbles: true }),
                    );
                }
            });

            apply(true);
        });
    };

    // Vorbelegung aus der Elternauswahl: ein Select mit
    // `data-default-from="<name des Eltern-Selects>"` übernimmt beim Eltern-
    // Wechsel den Wert aus `data-default` der gewählten Eltern-<option>, sofern
    // er als wählbare Option vorhanden ist (Übergabeziel folgt dem
    // Fakturierungsweg des Kunden). Alle Optionen bleiben wählbar.
    /** @param {ParentNode} root */
    const bindDefaultFromParent = (root) => {
        if (!root) return;
        /** @type {NodeListOf<HTMLSelectElement>} */ (root.querySelectorAll("select[data-default-from]")).forEach((child) => {
            if (child.dataset.defaultFromBound === "1") return;
            const scope = child.closest("form") || root;
            const parent = /** @type {HTMLSelectElement | null} */ (scope.querySelector(
                `select[name="${child.dataset.defaultFrom}"]`,
            ));
            if (!parent) return;
            child.dataset.defaultFromBound = "1";

            parent.addEventListener("change", () => {
                const value = parent.selectedOptions[0]?.dataset.default ?? "";
                if (value === "") return;
                const option = Array.from(child.options).find((opt) => opt.value === value);
                if (option && !option.disabled) child.value = value;
            });
        });
    };

    // Vorbelegung aus der Elternauswahl für Eingabefelder: ein Feld mit
    // `data-prefill-from="<name des Eltern-Selects>"` und `data-prefill-key="<schlüssel>"`
    // übernimmt beim Eltern-Wechsel `data-prefill-<schlüssel>` der gewählten
    // <option>. Felder derselben Eltern bilden eine Gruppe; belegt wird nur,
    // wenn die Wächterfelder (`data-prefill-guard`, sonst alle) leer sind oder
    // noch den zuletzt übernommenen Stand tragen — eigene Eingaben bleiben.
    // `data-prefill-on-load` belegt schon beim Laden (neue Datensätze).
    // Entscheidungslogik: resources/js/lib/option-prefill.js.
    /** @param {ParentNode} root */
    const bindPrefillFromParent = (root) => {
        if (!root) return;
        /** @type {Map<HTMLSelectElement, Array<HTMLInputElement | HTMLSelectElement | HTMLTextAreaElement>>} */
        const groups = new Map();
        root.querySelectorAll("[data-prefill-from]").forEach((el) => {
            if (!(el instanceof HTMLInputElement || el instanceof HTMLSelectElement || el instanceof HTMLTextAreaElement)) return;
            if (el.dataset.prefillBound === "1") return;
            const scope = el.closest("form") || root;
            const parent = scope.querySelector(`select[name="${el.dataset.prefillFrom}"]`);
            if (!(parent instanceof HTMLSelectElement)) return;
            el.dataset.prefillBound = "1";
            const fields = groups.get(parent) ?? [];
            fields.push(el);
            groups.set(parent, fields);
        });
        groups.forEach((fields, parent) => {
            /** @type {Record<string, string>} */
            const keys = {};
            fields.forEach((field) => {
                const key = field.dataset.prefillKey ?? field.name;
                keys[field.name] = "prefill" + key.replace(/(^|-)([a-z])/g, (_, __, c) => c.toUpperCase());
            });
            const guard = fields.filter((field) => field.hasAttribute("data-prefill-guard")).map((field) => field.name);
            // `data-prefill-default`: Vorgabe eines Pflichtfelds (etwa „heute“). Sie gilt als
            // unberührt und kehrt zurück, wenn die Elternauswahl keinen Wert liefert.
            /** @type {Record<string, string>} */
            const defaults = {};
            fields.forEach((field) => {
                if (field.dataset.prefillDefault !== undefined) defaults[field.name] = field.dataset.prefillDefault;
            });
            const hasDefaults = Object.keys(defaults).length > 0;
            /** @type {Partial<Record<string, string>> | null} */
            let previous = hasDefaults ? { ...defaults } : null;
            const apply = () => {
                const incoming = valuesFromDataset(parent.selectedOptions[0]?.dataset, keys) ?? (hasDefaults ? { ...defaults } : null);
                /** @type {Record<string, string>} */
                const current = {};
                fields.forEach((field) => {
                    current[field.name] = field.value;
                });
                const { values, applied } = mergePrefill(current, incoming, previous, guard.length > 0 ? guard : undefined);
                if (!applied) return;
                fields.forEach((field) => {
                    const next = values[field.name];
                    if (next === undefined || field.value === next) return;
                    // Ein Select übernimmt nur Werte, die es als Option kennt.
                    if (field instanceof HTMLSelectElement && next !== "" && !Array.from(field.options).some((opt) => opt.value === next)) return;
                    field.value = next;
                    field.dispatchEvent(new Event("input", { bubbles: true }));
                    field.dispatchEvent(new Event("change", { bubbles: true }));
                });
                previous = incoming ? values : null;
            };
            parent.addEventListener("change", apply);
            if (fields.some((field) => field.hasAttribute("data-prefill-on-load"))) apply();
        });
    };
    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", () => {
            bindDependentSelects(document);
            bindDefaultFromParent(document);
            bindPrefillFromParent(document);
            initDialogForms(document);
            initOvernightField(document);
        });
    } else {
        bindDependentSelects(document);
        bindDefaultFromParent(document);
        bindPrefillFromParent(document);
        initDialogForms(document);
        initOvernightField(document);
    }

    /** @param {ParentNode} root */
    const initDynamicFields = (root) => {
        if (!root) return;
        if (typeof window.__initFlatpickr === "function") {
            /** @type {NodeListOf<HTMLInputElement>} */ (root.querySelectorAll(
                'input[type="date"], input[type="datetime-local"], input[type="time"]',
            )).forEach((el) => {
                /** @type {(el: HTMLInputElement) => void} */ (window.__initFlatpickr)(el);
            });
        }
        /** @type {NodeListOf<HTMLSelectElement>} */ (root.querySelectorAll("select[data-recurrence-select]")).forEach(
            applyRecurrenceToggle,
        );
        bindDependentSelects(root);
        bindDefaultFromParent(root);
        bindPrefillFromParent(root);
        // Inline-<script>-Tags aus AJAX-Inhalten führt der Browser nicht aus.
        // Stattdessen binden wir hier die Listener für bekannte Form-Bausteine.
        bindRangeLinks(root);
        initDialogForms(root);
        initOvernightField(root);

        root.querySelectorAll("[data-time-mode-toggle]").forEach((toggle) => {
            const form = toggle.closest("form");
            if (!form || form.dataset.timeModeBound === "1") return;
            form.dataset.timeModeBound = "1";

            const radios = /** @type {NodeListOf<HTMLInputElement>} */ (toggle.querySelectorAll("[data-time-mode-radio]"));
            const panes = /** @type {NodeListOf<HTMLElement>} */ (form.querySelectorAll("[data-time-mode-pane]"));
            const hhmm = /** @type {HTMLInputElement | null} */ (form.querySelector("[data-time-hhmm]"));
            const hidden = /** @type {HTMLInputElement | null} */ (form.querySelector("[data-time-minutes]"));

            /** @param {string | undefined} mode */
            const applyMode = (mode) => {
                panes.forEach((p) => {
                    const active = p.dataset.timeModePane === mode;
                    p.hidden = !active;
                    // Inaktive Inputs nicht mitschicken: disabled = ignoriert
                    // beim Form-Submit, aber bleibt im DOM editierbar, falls
                    // der User wieder umschaltet.
                    /** @type {NodeListOf<HTMLInputElement | HTMLSelectElement>} */ (p.querySelectorAll("input, select")).forEach((inp) => {
                        inp.disabled = !active;
                    });
                });
            };

            radios.forEach((r) => {
                r.addEventListener("change", () => {
                    if (r.checked) applyMode(r.dataset.target);
                });
            });
            const initial = Array.from(radios).find((r) => r.checked);
            applyMode(initial?.dataset.target || "duration");

            hhmm?.addEventListener("input", () => {
                const min = toMinutes(hhmm.value);
                if (hidden) hidden.value = min !== null ? String(min) : "";
            });

            form.addEventListener("submit", () => {
                if (hhmm && !hhmm.disabled && hidden) {
                    const min = toMinutes(hhmm.value);
                    if (min !== null) hidden.value = String(min);
                }
            });
        });

        root.querySelectorAll("[data-filter-list]").forEach((list) => {
            const scope = list.closest("[data-filter-scope]") || root;
            const search = /** @type {HTMLInputElement | null} */ (scope.querySelector("[data-filter-search]"));
            const select = /** @type {HTMLSelectElement | null} */ (scope.querySelector("[data-filter-customer]"));
            const empty = scope.querySelector("[data-filter-empty]");
            const apply = () => {
                const q = (search?.value || "").trim().toLowerCase();
                const cust = select?.value || "";
                let visibleCards = 0;
                const cards = /** @type {NodeListOf<HTMLElement>} */ (list.querySelectorAll("[data-card]"));
                if (cards.length > 0) {
                    // Karten-Modus: Parent-Header und Subprojekte separat
                    // prüfen. Wenn ein Subprojekt matched, bleibt der Header
                    // als Kontext-Zeile sichtbar — auch wenn der Header selbst
                    // weder Such- noch Kundenfilter matched. Damit verliert
                    // man bei gefilterten Subprojekten nicht die Kunden-/
                    // Eltern-Zuordnung.
                    /** @param {HTMLElement} item */
                    const matches = (item) => {
                        const matchText =
                            q === "" || /** @type {string} */ (item.dataset.haystack).includes(q);
                        const matchCust =
                            cust === "" || item.dataset.customer === cust;
                        return matchText && matchCust;
                    };
                    cards.forEach((card) => {
                        const parentLink = /** @type {HTMLElement | null} */ (card.querySelector(
                            ":scope > [data-haystack]",
                        ));
                        const childItems = /** @type {NodeListOf<HTMLElement>} */ (card.querySelectorAll(
                            ":scope > ul > li[data-haystack]",
                        ));

                        let visibleChildren = 0;
                        childItems.forEach((item) => {
                            const show = matches(item);
                            item.hidden = !show;
                            if (show) visibleChildren++;
                        });

                        let parentVisible = false;
                        if (parentLink) {
                            parentVisible =
                                matches(parentLink) || visibleChildren > 0;
                            parentLink.hidden = !parentVisible;
                            // Wenn der Header nur als Kontext sichtbar ist,
                            // dezent ausgrauen, damit erkennbar bleibt, dass
                            // der Treffer eines der Sub-Projekte ist.
                            const isContextOnly =
                                parentVisible &&
                                !matches(parentLink) &&
                                visibleChildren > 0;
                            parentLink.classList.toggle(
                                "opacity-60",
                                isContextOnly,
                            );
                        }

                        const visibleInCard =
                            (parentVisible ? 1 : 0) + visibleChildren;
                        card.hidden = visibleInCard === 0;
                        if (visibleInCard > 0) visibleCards++;
                    });
                } else {
                    /** @type {NodeListOf<HTMLElement>} */ (list.querySelectorAll("[data-haystack]")).forEach((item) => {
                        const matchText =
                            q === "" || /** @type {string} */ (item.dataset.haystack).includes(q);
                        const matchCust =
                            cust === "" || item.dataset.customer === cust;
                        const show = matchText && matchCust;
                        item.hidden = !show;
                        if (show) visibleCards++;
                    });
                }
                if (empty) empty.classList.toggle("hidden", visibleCards > 0);
            };
            search?.addEventListener("input", apply);
            select?.addEventListener("change", apply);
        });
    };

    /**
     * JSON-Antwort eines Dialog-Formulars (DialogRedirectAsJson).
     * @typedef {Object} DialogPayload
     * @property {boolean} [stay]
     * @property {string} [redirect]
     * @property {{tone?: string, message?: string}[]} [messages]
     */

    /** @param {DialogPayload} payload */
    const notifyMessages = (payload) => {
        if (typeof window.notifyAction !== "function") return;
        (Array.isArray(payload.messages) ? payload.messages : []).forEach(
            ({ tone, message }) => {
                if (message) /** @type {NonNullable<Window["notifyAction"]>} */ (window.notifyAction)({ tone: tone || "success", message });
            },
        );
    };

    // Bereiche der Ursprungsmaske, die ein Folgedialog verändert
    // (data-entry-refresh), frisch vom Server holen; Eingaben bleiben.
    const refreshParentRegions = async () => {
        const regions = [.../** @type {NodeListOf<HTMLElement>} */ (/** @type {HTMLElement} */ (dialogBody).querySelectorAll("[data-entry-refresh]"))];
        if (regions.length === 0 || !currentUrl) return;
        const response = await request(withDialogParam(currentUrl), {
            headers: { Accept: "*/*" },
        }).catch(() => null);
        if (!response?.ok) return;
        const template = document.createElement("template");
        setHtml(template, trustedServerHtml(await response.text()));
        regions.forEach((region) => {
            const fresh = template.content.querySelector(
                `[data-entry-refresh="${CSS.escape(region.dataset.entryRefresh || "")}"]`,
            );
            if (!fresh) return;
            // Gesetzte Haken überleben das Auffrischen; was es nicht mehr gibt, fällt weg.
            /** @type {NodeListOf<HTMLInputElement>} */ (region.querySelectorAll("input[type=checkbox]:checked")).forEach((box) => {
                const kept = /** @type {HTMLInputElement|null} */ (fresh.querySelector(`input[type=checkbox][name="${CSS.escape(box.name)}"][value="${CSS.escape(box.value)}"]`));
                if (kept) kept.checked = true;
            });
            region.replaceWith(fresh);
            initDynamicFields(fresh);
        });
    };

    // Antwort mit stay (DialogRedirectAsJson): Folgedialog → zurück in die
    // Ursprungsmaske, sonst denselben Dialog neu laden statt auf das nackte
    // Fragment zu navigieren.
    /** @param {DialogPayload} payload */
    const stayInDialog = async (payload) => {
        notifyMessages(payload);
        if (popToParentDialog()) {
            stackSaved = true;
            await refreshParentRegions();
            return;
        }
        if (currentUrl) await openEntryDialog(currentUrl);
    };

    /** @param {ParentNode} root */
    const bindDialogForms = (root) => {
        if (!root) return;

        /** @type {NodeListOf<HTMLFormElement>} */ (root.querySelectorAll("form[data-entry-form]")).forEach((form) => {
            if (form.dataset.entryFormBound === "1") return;
            form.dataset.entryFormBound = "1";

            // "Aktiv"-Toggle im Header sperrt/entsperrt den Dialog-Body.
            const activeToggle = /** @type {HTMLInputElement | null} */ (form.querySelector(
                'input[type="checkbox"][data-dialog-active-toggle]',
            ));
            const dialogBody = form.querySelector(".wd-dialog__body");
            if (activeToggle && dialogBody) {
                const applyLock = () => {
                    const locked = !activeToggle.checked;
                    dialogBody.toggleAttribute("inert", locked);
                    dialogBody.classList.toggle(
                        "wd-dialog__body--locked",
                        locked,
                    );
                };
                activeToggle.addEventListener("change", applyLock);
                applyLock();
            }

            form.addEventListener("submit", async (event) => {
                event.preventDefault();

                const action =
                    form.getAttribute("action") || window.location.href;
                const methodRaw = (
                    form.getAttribute("method") || "POST"
                ).toUpperCase();
                const method = methodRaw === "GET" ? "GET" : "POST";
                const formData = new FormData(form);
                const submitButton = /** @type {HTMLButtonElement | null} */ (form.querySelector(
                    'button[type="submit"]',
                ));
                if (submitButton) submitButton.disabled = true;

                const inEntryDialog = form.closest("#entry-modal-body") !== null;
                const stacked = inEntryDialog && dialogStack.length > 0;
                /** @type {Record<string, string>} */
                const headers = { "X-Entry-Dialog": "1" };
                if (inEntryDialog && currentUrl) {
                    headers["X-Entry-Dialog-Url"] = currentUrl;
                }
                if (stacked) headers["X-Entry-Dialog-Stacked"] = "1";

                try {
                    const response = await request(action, {
                        method,
                        body: formData,
                        headers,
                    });

                    if (response.ok) {
                        const contentType =
                            response.headers.get("content-type") || "";
                        /** @type {DialogPayload} */
                        const payload =
                            (contentType.includes("application/json")
                                ? await response.json().catch(() => null)
                                : null) ?? {};
                        if (payload.stay === true || stacked) {
                            await stayInDialog(payload);
                            return;
                        }
                        const redirect = sameOriginPath(payload.redirect);
                        if (redirect !== null) {
                            window.location.href = redirect;
                            return;
                        }
                        window.location.reload();
                        return;
                    }

                    if (response.status === 422) {
                        const payload = await response.json().catch(() => null);
                        // Feldfehler an Komponenten melden (lange Formulare zeigen sie am Feld, Feature 203).
                        form.dispatchEvent(
                            new CustomEvent("entry-form:invalid", {
                                detail: { errors: (payload && payload.errors) || {} },
                            }),
                        );
                        const firstError =
                            payload && payload.errors
                                ? Object.values(payload.errors).flat()[0]
                                : null;
                        const checkInputMsg = __("js.dialog.check_input");
                        if (typeof window.notifyAction === "function") {
                            window.notifyAction({
                                tone: "warning",
                                message: firstError || checkInputMsg,
                            });
                        }
                        return;
                    }

                    // JSON-Fehlerantworten (z. B. 409 Kompatibilitätssperre)
                    // als Meldung anzeigen statt sie im HTML-Fallback zu verlieren.
                    const errorContentType =
                        response.headers.get("content-type") || "";
                    if (errorContentType.includes("application/json")) {
                        const payload = await response.json().catch(() => null);
                        if (typeof window.notifyAction === "function") {
                            window.notifyAction({
                                tone: "error",
                                message:
                                    (payload && payload.message) ||
                                    __("js.dialog.save_failed"),
                            });
                        }
                        return;
                    }

                    // Fallback: Falls ein Controller HTML statt JSON zurückgibt.
                    // Blade-gerendertes Dialog-Fragment, daher als Markup gesetzt.
                    const markup = await response.text();
                    if (dialogBody) {
                        setHtml(dialogBody, trustedServerHtml(markup));
                        initDynamicFields(dialogBody);
                        bindDialogForms(dialogBody);
                    }
                } catch (_error) {
                    const saveFailedMsg = __("js.dialog.save_failed");
                    if (typeof window.notifyAction === "function") {
                        window.notifyAction({
                            tone: "error",
                            message: saveFailedMsg,
                        });
                    }
                } finally {
                    if (submitButton) submitButton.disabled = false;
                }
            });
        });
    };

    /**
     * @param {string} rawUrl
     * @param {{stack?: boolean}} [options]
     */
    const openEntryDialog = async (rawUrl, { stack = false } = {}) => {
        const { dialog: modal, dialogBody: body } = ensureDialog();
        if (stack && modal.open) pushCurrentDialog();
        currentUrl = rawUrl;
        const url = withDialogParam(rawUrl);

        const loadingMsg = __("js.dialog.loading");
        const loadFailedMsg = __("js.dialog.load_failed");
        setHtml(
            body,
            html`
                <div
                    class="flex flex-col items-center justify-center gap-3 p-12 text-base-content/70"
                >
                    <span
                        class="loading loading-spinner loading-lg text-primary"
                        aria-hidden="true"
                    ></span>
                    <span class="text-sm">${loadingMsg}</span>
                </div>
            `,
        );
        if (!modal.open && typeof modal.showModal === "function") {
            modal.showModal();
        }

        const renderLoadError = () => {
            setHtml(
                body,
                html`
                    <div class="p-6 space-y-3">
                        <p class="text-sm text-error">${loadFailedMsg}</p>
                        <a
                            href="${safeUrl(rawUrl)}"
                            target="_blank"
                            rel="noopener"
                            class="btn btn-sm btn-ghost"
                            >${__("js.dialog.open_in_new_tab")}</a
                        >
                    </div>
                `,
            );
        };

        // Modus-Konflikt (HTTP 409 aus EnsureNewSystemAccess bzw.
        // EnsureLegacyAccess): der aktive Arbeitsmodus passt nicht zum Bereich
        // des angeforderten Dialogs. Statt eines stillen Konsolenfehlers die
        // (serverseitig lokalisierte) Meldung zeigen und einen Direkt-Wechsel in
        // den jeweils benötigten Modus anbieten. `targetMode` kommt aus der
        // 409-Antwort ('new' = Dialog gehört zum neuen System, 'legacy' = zum
        // Legacy-Bereich).
        /**
         * @param {string} message
         * @param {string} targetMode
         */
        const renderModeConflict = (message, targetMode) => {
            const mode = targetMode === "legacy" ? "legacy" : "new";
            const label =
                mode === "legacy"
                    ? __("js.dialog.switch_to_legacy")
                    : __("js.dialog.switch_to_new");
            // `message` stammt aus der 409-JSON-Nutzlast und wird escaped —
            // eine JSON-Antwort ist kein gerendertes Blade-Markup.
            setHtml(
                body,
                html`
                    <div class="p-6 space-y-3">
                        <p class="text-sm text-warning">${message}</p>
                        <button
                            type="button"
                            data-mode-switch-retry
                            class="btn btn-sm btn-primary"
                        >
                            ${label}
                        </button>
                    </div>
                `,
            );
            const retryBtn = /** @type {HTMLButtonElement | null} */ (body.querySelector("[data-mode-switch-retry]"));
            if (!retryBtn) return;
            retryBtn.addEventListener("click", async () => {
                retryBtn.disabled = true;
                try {
                    const res = await request(`/mode/${mode}`, {
                        method: "POST",
                    });
                    if (!res.ok && res.status !== 302) {
                        retryBtn.disabled = false;
                        return;
                    }
                } catch (_e) {
                    retryBtn.disabled = false;
                    return;
                }
                // Modus ist jetzt umgeschaltet – Dialog frisch laden.
                openEntryDialog(rawUrl);
            });
        };

        try {
            // Dialog-Fragmente kommen als HTML — Accept bewusst offen lassen.
            const response = await request(url, {
                headers: { Accept: "*/*" },
            });
            const markup = await response.text();

            if (!response.ok) {
                if (response.status === 409) {
                    let message = "";
                    let targetMode = "new";
                    try {
                        const parsed = JSON.parse(markup);
                        message = parsed?.message ?? "";
                        targetMode = parsed?.target_mode ?? "new";
                    } catch (_e) {
                        message = "";
                    }
                    if (message) {
                        renderModeConflict(message, targetMode);
                        return;
                    }
                }
                renderLoadError();
                return;
            }

            // Blade-gerendertes Dialog-Fragment (siehe openEntryDialog-Kommentar).
            setHtml(body, trustedServerHtml(markup));
            initDynamicFields(body);
            bindDialogForms(body);
        } catch (_error) {
            renderLoadError();
        }
    };

    /** @param {MouseEvent} event */
    const findModalTrigger = (event) => {
        if (event.target instanceof Element) {
            return event.target.closest("a[data-entry-modal-trigger]");
        }

        if (typeof event.composedPath === "function") {
            const path = event.composedPath();
            for (const node of path) {
                if (
                    node instanceof Element &&
                    node.matches("a[data-entry-modal-trigger]")
                ) {
                    return node;
                }
            }
        }

        return null;
    };

    document.addEventListener(
        "click",
        (event) => {
            if (event.defaultPrevented) return;
            if (event.button !== 0) return;
            if (
                event.metaKey ||
                event.ctrlKey ||
                event.shiftKey ||
                event.altKey
            )
                return;

            const trigger = findModalTrigger(event);
            if (!trigger) return;

            const href = trigger.getAttribute("href");
            if (!href) return;

            event.preventDefault();
            openEntryDialog(href, {
                stack:
                    trigger.hasAttribute("data-entry-modal-stack") &&
                    Boolean(dialogBody?.contains(trigger)),
            });
        },
        true,
    );

    // Für Module ohne Trigger-Link im DOM (Befehlspalette).
    document.addEventListener("entry-dialog:open", (event) => {
        const url = /** @type {CustomEvent<{ url?: string }>} */ (event).detail?.url;
        if (url) openEntryDialog(url);
    });

    // Folgedialog nach einer Weiterleitung ohne Extraklick öffnen: die Zielseite
    // hinterlegt dafür nur einen Marker (z. B. der frisch angelegte Stundenzettel,
    // damit direkt eingetragen werden kann, was gemacht wurde). Der auslösende
    // Query-Parameter fliegt danach aus der Adresszeile — sonst springt der Dialog
    // bei jedem Reload (auch nach `back()` aus dem Dialog heraus) erneut auf.
    const autoOpenEntryDialog = () => {
        const trigger = document.querySelector(
            "a[data-entry-modal-autoopen][href]",
        );
        if (!trigger) return;

        const param = trigger.getAttribute("data-entry-modal-autoopen");
        if (param) {
            const url = new URL(window.location.href);
            if (url.searchParams.has(param)) {
                url.searchParams.delete(param);
                window.history.replaceState({}, "", url.toString());
            }
        }

        openEntryDialog(/** @type {string} */ (trigger.getAttribute("href")));
    };
    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", autoOpenEntryDialog);
    } else {
        autoOpenEntryDialog();
    }

    // Delegated geocoding handler for travel-log inputs.
    // Works both in static pages and within AJAX-injected dialog content.
    /** @param {HTMLInputElement} input */
    const geocodeAddressInput = async (input) => {
        const url = document
            .querySelector('meta[name="geocode-url"]')
            ?.getAttribute("content");
        if (!url) return;
        const q = input.value.trim();
        if (q.length < 3) return;
        input.classList.add("opacity-70");
        try {
            // GeocodeController: GeocodeResult::toArray() ohne from_cache.
            const res = /** @type {import("./lib/http.js").JsonResult<{ lat: number, lng: number, display_name?: string | null }>} */ (
                await postJson(url, { query: q })
            );
            if (!res.ok || !res.data) {
                input.dataset.geocode = "miss";
                return;
            }
            const data = res.data;
            input.dataset.geocode = "hit";
            input.dataset.lat = String(data.lat);
            input.dataset.lng = String(data.lng);
            input.title = data.display_name || `${data.lat}, ${data.lng}`;
        } catch (_error) {
            input.dataset.geocode = "error";
        } finally {
            input.classList.remove("opacity-70");
        }
    };

    // blur für eigene Eingaben; change für Werte, die die Vorbelegung setzt (kein Fokus).
    /** @param {Event} event */
    const geocodeTravelInput = (event) => {
        const target = event.target;
        if (!(target instanceof HTMLInputElement)) return;
        if (!target.matches("input[data-travel-geocode]")) return;
        // Eigene Eingaben lösen change noch mit Fokus aus; die kodiert erst der blur.
        if (event.type === "change" && document.activeElement === target) return;
        geocodeAddressInput(target);
    };
    document.addEventListener("blur", geocodeTravelInput, true);
    document.addEventListener("change", geocodeTravelInput);

    // Adresse aus Teilfeldern → versteckte Koordinaten (MVP-1170): Felder mit
    // data-geocode-part="<gruppe>", Ziele data-geocode-lat/-lng="<gruppe>",
    // Anzeige data-geocode-status="<gruppe>" (Texte in data-hit/data-miss/data-down).
    // Laufende Suche je Formular: überholte Suchen und das Absenden brechen sie ab —
    // offene Anfragen belegen sonst die Verbindungen, auf die das Speichern wartet (MVP-1954).
    /** @type {WeakMap<ParentNode, Map<string, AbortController>>} */
    const geocodeRuns = new WeakMap();
    /** @param {ParentNode} root */
    const geocodeRunsOf = (root) => {
        const runs = geocodeRuns.get(root) ?? new Map();
        geocodeRuns.set(root, runs);
        return runs;
    };
    /**
     * @param {ParentNode} root
     * @param {string} group
     */
    const geocodeGroup = async (root, group) => {
        const lat = root.querySelector(`[data-geocode-lat="${group}"]`);
        const lng = root.querySelector(`[data-geocode-lng="${group}"]`);
        if (!(lat instanceof HTMLInputElement) || !(lng instanceof HTMLInputElement)) return;
        const status = root.querySelector(`[data-geocode-status="${group}"]`);
        const url = document
            .querySelector('meta[name="geocode-url"]')
            ?.getAttribute("content");
        const query = Array.from(root.querySelectorAll(`[data-geocode-part="${group}"]`))
            .map((el) => (el instanceof HTMLInputElement || el instanceof HTMLSelectElement ? el.value.trim() : ""))
            .filter((value) => value !== "")
            .join(", ");
        const runs = geocodeRunsOf(root);
        runs.get(group)?.abort();
        if (!url) return;
        // Sofort leeren: Koordinaten der alten Adresse dürfen nicht mit der neuen gespeichert werden.
        lat.value = "";
        lng.value = "";
        if (query.length < 3) return;
        const run = new AbortController();
        runs.set(group, run);
        /** @param {string} key */
        const show = (key) => {
            if (status instanceof HTMLElement) status.textContent = status.dataset[key] || "";
        };
        try {
            const res = /** @type {import("./lib/http.js").JsonResult<{ lat: number, lng: number }>} */ (
                await postJson(url, { query }, { signal: run.signal })
            );
            if (run.signal.aborted) return;
            if (!res.ok || !res.data) {
                show(res.status === 503 ? "down" : "miss");
                return;
            }
            lat.value = String(res.data.lat);
            lng.value = String(res.data.lng);
            show("hit");
        } catch (_error) {
            if (!run.signal.aborted) show("down");
        }
    };
    document.addEventListener("submit", (event) => {
        if (!(event.target instanceof HTMLFormElement)) return;
        geocodeRuns.get(event.target)?.forEach((run) => run.abort());
    });

    document.addEventListener(
        "change",
        (event) => {
            const target = event.target;
            if (!(target instanceof HTMLInputElement || target instanceof HTMLSelectElement)) return;
            const group = target.dataset.geocodePart;
            if (!group) return;
            geocodeGroup(target.closest("form") ?? document, group);
        },
        true,
    );
})();
