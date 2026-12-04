/*
 * Created on   : Thu Dec 03 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : correction-items.js
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

/**
 * Positionen des Korrekturantrags (MVP-1973): reine Entscheidungslogik ohne
 * DOM, damit sie unter node:test läuft. Die Alpine-Komponente correctionItems
 * ruft sie auf; gerechnet und geprüft wird auf dem Server.
 */

/**
 * Zeile aus time-approval/correction/_form_dialog ($itemTemplate).
 * @typedef {Object} CorrectionItem
 * @property {string} target_type Morph-Alias, Schlüssel der Einträge
 * @property {string} target_id
 * @property {string} action create | update | delete
 * @property {string} date
 * @property {string} start
 * @property {string} end
 * @property {string} end_date nur bei Einträgen über 24 Stunden
 * @property {string} break_minutes
 * @property {string} minutes
 * @property {string} description
 * @property {string} project
 * @property {string} task
 * @property {string} diary_entry "-" = ohne Auftrag
 * @property {string} activity_type
 * @property {string} category
 * @property {string} billable
 * @property {string} note
 */

/** @typedef {{id: string, label: string}} CorrectionOption */

/**
 * @typedef {Object} CorrectionCandidate
 * @property {string} id
 * @property {string} label
 * @property {Record<string, string>} values heutige Werte als Formularwerte
 * @property {string} [order] Sqid des aktuellen Auftrags
 * @property {CorrectionOption[]} [tasks]
 * @property {CorrectionOption[]} [orders] Aufträge des Projekts
 * @property {Record<string, string>} [current] Namen, die in der Auswahl fehlen
 */

/** Auswahl, die beim Wechsel der Werte nicht aus der Vorlage kommt. */
const SELECTION = ["target_type", "target_id", "action"];

/**
 * Felder auf die Vorlage zurücksetzen, die Auswahl der Zeile bleibt.
 * @param {CorrectionItem} item
 * @param {CorrectionItem} template
 */
export function resetFields(item, template) {
    for (const [key, value] of Object.entries(template)) {
        if (!SELECTION.includes(key)) /** @type {Record<string, string>} */ (/** @type {unknown} */ (item))[key] = value;
    }
}

/**
 * Felder mit den heutigen Werten des Eintrags füllen; was er nicht kennt, bleibt die Vorlage.
 * @param {CorrectionItem} item
 * @param {CorrectionItem} template
 * @param {CorrectionCandidate | null} candidate
 */
export function fillFields(item, template, candidate) {
    resetFields(item, template);
    if (candidate) Object.assign(item, candidate.values);
}

/**
 * @param {Record<string, CorrectionCandidate[]>} candidates
 * @param {CorrectionItem} item
 * @returns {CorrectionCandidate | null}
 */
export function candidateFor(candidates, item) {
    const { action, target_id: targetId } = item;
    if (action === "create" || !targetId) return null;
    return (candidates[item.target_type] || []).find((c) => c.id === targetId) || null;
}

/**
 * Zeigt die Zeile Eingabefelder? Löschen braucht keine, Ändern erst nach der Wahl des Eintrags.
 * @param {CorrectionItem} item
 */
export function showsFields(item) {
    const { action, target_id: targetId } = item;
    return action === "create" || (action === "update" && Boolean(targetId));
}

/**
 * Neuer Bezugstag oder andere Person: Einträge, die es dort nicht gibt, werden abgewählt; neue Einträge folgen dem Tag,
 * solange sie noch auf dem alten standen.
 * @param {CorrectionItem[]} items
 * @param {Record<string, CorrectionCandidate[]>} candidates
 * @param {CorrectionItem} template
 * @param {string} previousDate
 */
export function adoptTargets(items, candidates, template, previousDate) {
    for (const item of items) {
        const { action } = item;
        if (action === "create") {
            if (item.date === previousDate || item.date === "") item.date = template.date;
        } else if (item.target_id && !candidateFor(candidates, item)) {
            item.target_id = "";
            resetFields(item, template);
        }
    }
}

/**
 * Projektwechsel: Aufgabe und Auftrag gehören zum alten Projekt, der Typ „Projekt“ zu einer Buchung mit Projekt.
 * @param {CorrectionItem} item
 * @param {CorrectionItem} template
 */
export function projectSwitched(item, template) {
    item.task = "";
    item.diary_entry = template.diary_entry;
    if (!item.project && item.activity_type === "project") item.activity_type = template.activity_type;
}

/**
 * Erste Fehlermeldung eines Felds aus der Antwort des Servers.
 * @param {Record<string, string[]>} errors
 * @param {string} prefix
 * @param {number} index
 * @param {string} field leer: Fehler der ganzen Zeile
 */
export function errorFor(errors, prefix, index, field) {
    const key = prefix + "." + index + (field ? "." + field : "");
    return (errors[key] || [])[0] || "";
}

/**
 * Feldname "items[0][start]" als Fehlerschlüssel "items.0.start".
 * @param {string} name
 */
export function errorKey(name) {
    return name.replace(/\[([^\]]*)\]/g, ".$1");
}
