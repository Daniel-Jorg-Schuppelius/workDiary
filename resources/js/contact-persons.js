/*
 * contact-persons.js — Zeileneditor für Ansprechpartner in den Kunden-/
 * Lieferanten-Dialogen (Vollaudit 2026-07, N43). Ersetzt zwei identische
 * Inline-Skripte in customers/_form_dialog und suppliers/_form_dialog.
 * Event-Delegation auf document (Konvention inline-actions.js) — funktioniert
 * dadurch auch in per AJAX nachgeladenen Dialog-Inhalten.
 *
 * Markup-Kontrakt:
 *   [data-contact-persons]  Wurzel des Editors
 *   [data-contact-rows]     Container der Zeilen
 *   [data-contact-row]      eine Personenzeile (Anrede, Namensteile, email/phone/primary)
 *   [data-contact-add]      Button: neue (geleerte) Zeile per Klon anhängen
 *   [data-contact-remove]   Button: Zeile entfernen; letzte Zeile wird geleert
 */

/** @param {ParentNode} rows */
function renumber(rows) {
    rows.querySelectorAll('[data-contact-row]').forEach((row, idx) => {
        /** @type {NodeListOf<HTMLInputElement | HTMLSelectElement>} */ (row.querySelectorAll('input[name], select[name]')).forEach(field => {
            field.name = field.name.replace(/contact_persons\[\d+\]/, 'contact_persons[' + idx + ']');
        });
    });
}

/** @param {ParentNode} row */
function clearInputs(row) {
    // Verdeckt mitgeführte Werte der Ursprungszeile (abgeschaltete Bereiche) gehören nicht in die neue Zeile.
    row.querySelectorAll('[data-contact-clone-drop]').forEach(el => el.remove());
    row.querySelectorAll('input').forEach(inp => {
        if (inp.type === 'checkbox') { inp.checked = false; }
        else if (inp.type !== 'hidden') { inp.value = ''; }
    });
    row.querySelectorAll('select').forEach(sel => { sel.selectedIndex = 0; });
}

document.addEventListener('click', (e) => {
    const target = e.target instanceof Element ? e.target : null;
    if (!target) return;

    const addBtn = target.closest('[data-contact-add]');
    if (addBtn) {
        const rows = addBtn.closest('[data-contact-persons]')?.querySelector('[data-contact-rows]');
        const first = rows?.querySelector('[data-contact-row]');
        if (!rows || !first) return;
        const clone = /** @type {Element} */ (first.cloneNode(true));
        clearInputs(clone);
        rows.appendChild(clone);
        renumber(rows);
        return;
    }

    const removeBtn = target.closest('[data-contact-remove]');
    if (removeBtn) {
        const rows = removeBtn.closest('[data-contact-rows]');
        const row = removeBtn.closest('[data-contact-row]');
        if (!rows || !row) return;
        if (rows.querySelectorAll('[data-contact-row]').length > 1) {
            row.remove();
            renumber(rows);
        } else {
            // Letzte Zeile: nur leeren
            clearInputs(row);
        }
    }
});
