/*
 * Created on   : Thu Dec 10 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : settings-hub.js
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

/*
 * Einstellungsseite (Phase 200): das Suchfeld blendet Einträge und leere
 * Gruppen aus. Der Server rendert immer alles; ohne Skript bleibt die Seite
 * vollständig bedienbar.
 */

function initSettingsHub() {
    const input = document.querySelector("input[data-settings-filter]");
    const hub = document.querySelector("[data-settings-hub]");
    if (!(input instanceof HTMLInputElement) || !(hub instanceof HTMLElement)) {
        return;
    }
    const empty = hub.querySelector("[data-settings-empty]");

    const apply = () => {
        const words = input.value.toLowerCase().split(/\s+/).filter((word) => word !== "");
        let visible = 0;
        hub.querySelectorAll("[data-settings-group]").forEach((group) => {
            if (!(group instanceof HTMLElement)) {
                return;
            }
            let groupVisible = 0;
            group.querySelectorAll("[data-settings-item]").forEach((item) => {
                if (!(item instanceof HTMLElement)) {
                    return;
                }
                const text = item.dataset.settingsItem ?? "";
                const match = words.every((word) => text.includes(word));
                item.hidden = !match;
                groupVisible += match ? 1 : 0;
            });
            group.hidden = groupVisible === 0;
            const outline = hub.querySelector(`[data-settings-outline="${group.dataset.settingsGroup ?? ""}"]`);
            if (outline instanceof HTMLElement) {
                outline.hidden = groupVisible === 0;
            }
            visible += groupVisible;
        });
        if (empty instanceof HTMLElement) {
            empty.hidden = visible > 0;
        }
    };

    input.addEventListener("input", apply);
}

document.addEventListener("DOMContentLoaded", initSettingsHub);
