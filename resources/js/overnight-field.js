/*
 * Created on   : Thu Dec 03 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : overnight-field.js
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

import { overnightDefault } from "./lib/overnight.js";

/**
 * „Auswärts übernachtet?“ in der Reisekostenreise: ein Select mit
 * `data-overnight-from`/`data-overnight-to` (Namen der Zeitfelder) erscheint
 * nur bei Reisen über Mitternacht. Mit `data-overnight-default` folgt es der
 * Dauer, bis jemand selbst wählt; ohne das Attribut wird gefragt.
 * @param {ParentNode} root
 */
export function initOvernightField(root) {
    /** @type {NodeListOf<HTMLSelectElement>} */ (root.querySelectorAll("select[data-overnight-from]")).forEach((select) => {
        if (select.dataset.overnightBound === "1") return;
        const form = select.closest("form");
        const from = form?.querySelector(`input[name="${select.dataset.overnightFrom}"]`);
        const to = form?.querySelector(`input[name="${select.dataset.overnightTo}"]`);
        if (!(from instanceof HTMLInputElement) || !(to instanceof HTMLInputElement)) return;
        select.dataset.overnightBound = "1";

        let chosen = !select.hasAttribute("data-overnight-default") || select.value !== "";
        const apply = () => {
            const value = overnightDefault(from.value, to.value);
            const field = select.closest(".fieldset");
            if (field instanceof HTMLElement) field.hidden = value === "";
            select.disabled = value === "";
            select.required = value !== "";
            if (!chosen && value !== "") select.value = value;
        };
        select.addEventListener("change", () => {
            chosen = true;
        });
        from.addEventListener("change", apply);
        to.addEventListener("change", apply);
        apply();
    });
}
