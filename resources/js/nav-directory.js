/*
 * Created on   : Thu Dec 10 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : nav-directory.js
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

/*
 * Verzeichnisseiten der Navigation (Einstellungen, Bereichsseiten,
 * Berichtsübersicht): das Suchfeld blendet Einträge und leere Gruppen aus,
 * „/“ springt hinein, Enter öffnet den ersten Treffer, der Knopf an einer Kachel setzt ein
 * Lesezeichen, die Gliederung markiert die sichtbare Gruppe. Der Server rendert immer alles; ohne Skript bleibt die Seite
 * bedienbar.
 */

import { postJson } from "./lib/http.js";

/** @param {HTMLElement} directory @param {HTMLInputElement} input */
function initFilter(directory, input) {
    const empty = directory.querySelector("[data-nav-empty]");

    const apply = () => {
        const words = input.value.toLowerCase().split(/\s+/).filter((word) => word !== "");
        let visible = 0;
        directory.querySelectorAll("[data-nav-group]").forEach((group) => {
            if (!(group instanceof HTMLElement)) {
                return;
            }
            let groupVisible = 0;
            group.querySelectorAll("[data-nav-item]").forEach((item) => {
                if (!(item instanceof HTMLElement)) {
                    return;
                }
                const text = item.dataset.navItem ?? "";
                const match = words.every((word) => text.includes(word));
                item.hidden = !match;
                groupVisible += match ? 1 : 0;
            });
            group.hidden = groupVisible === 0;
            const outline = directory.querySelector(`[data-nav-outline="${group.dataset.navGroup ?? ""}"]`);
            if (outline instanceof HTMLElement) {
                outline.hidden = groupVisible === 0;
            }
            directory.querySelectorAll(`[data-nav-count="${group.dataset.navGroup ?? ""}"]`).forEach((count) => {
                count.textContent = String(groupVisible);
            });
            visible += groupVisible;
        });
        directory.querySelectorAll("[data-nav-wrap]").forEach((wrap) => {
            if (wrap instanceof HTMLElement) {
                wrap.hidden = wrap.querySelector("[data-nav-group]:not([hidden])") === null;
            }
        });
        // Favoriten und Verlauf stören beim Suchen.
        const quick = directory.querySelector("[data-nav-quick]");
        if (quick instanceof HTMLElement) {
            quick.hidden = words.length > 0;
        }
        if (empty instanceof HTMLElement) {
            empty.hidden = visible > 0;
        }
    };

    input.addEventListener("input", apply);
    input.addEventListener("keydown", (event) => {
        if (event.key === "Enter") {
            const first = directory.querySelector("[data-nav-group]:not([hidden]) [data-nav-item]:not([hidden]) a");
            if (first instanceof HTMLAnchorElement) {
                event.preventDefault();
                first.click();
            }
        } else if (event.key === "Escape" && input.value !== "") {
            event.preventDefault();
            input.value = "";
            apply();
        }
    });
    document.addEventListener("keydown", (event) => {
        const target = event.target;
        const typing = target instanceof HTMLElement
            && (target.isContentEditable || ["INPUT", "TEXTAREA", "SELECT"].includes(target.tagName));
        if (event.key !== "/" || typing || event.ctrlKey || event.metaKey || event.altKey || document.querySelector("dialog[open]")) {
            return;
        }
        event.preventDefault();
        input.focus();
        input.select();
    });
}

/**
 * Markiert in der Gliederung die Gruppe, die oben im Bild steht. Nach einem
 * Klick gilt die gewählte Gruppe, bis der Nutzer selbst blättert: die letzten
 * Gruppen erreichen den oberen Rand nicht.
 *
 * @param {HTMLElement} directory
 */
function initOutline(directory) {
    const links = /** @type {HTMLAnchorElement[]} */ ([...directory.querySelectorAll("[data-nav-outline] a")]);
    if (links.length === 0) {
        return;
    }
    const keyOf = (/** @type {HTMLAnchorElement} */ link) => link.closest("[data-nav-outline]")?.getAttribute("data-nav-outline") ?? "";
    const shell = directory.closest(".wd-page-shell");
    // Breit blättert der Seitenrahmen, schmal das Dokument.
    const frameOf = () => (shell && shell.scrollHeight > shell.clientHeight + 1 ? shell : document.scrollingElement ?? document.documentElement);
    let chosen = "";
    let frame = 0;
    let shown = "";

    const mark = () => {
        frame = 0;
        const groups = /** @type {HTMLElement[]} */ ([...directory.querySelectorAll("[data-nav-group]:not([hidden])")]);
        const scroller = frameOf();
        const range = scroller.scrollHeight - scroller.clientHeight;
        // Die Messlinie wandert mit dem Stand der Seite von oben nach unten: so
        // kommt jede Gruppe an die Reihe, auch die letzten.
        const progress = range > 0 ? scroller.scrollTop / range : 0;
        const top = scroller === document.scrollingElement ? 0 : scroller.getBoundingClientRect().top;
        const line = top + 48 + progress * (scroller.clientHeight - 48);
        const reached = groups.filter((group) => group.getBoundingClientRect().top <= line);
        const key = chosen || (reached.at(-1) ?? groups[0])?.dataset.navGroup || "";
        if (key === shown) {
            return;
        }
        shown = key;
        links.forEach((link) => {
            if (keyOf(link) !== key) {
                link.removeAttribute("aria-current");
                return;
            }
            link.setAttribute("aria-current", "true");
            const list = link.closest("ul");
            if (list instanceof HTMLElement && list.scrollWidth > list.clientWidth) {
                list.scrollLeft = link.offsetLeft - list.offsetLeft - 8;
            }
        });
    };
    const schedule = () => {
        frame ||= requestAnimationFrame(mark);
    };
    const release = () => {
        chosen = "";
    };

    links.forEach((link) => link.addEventListener("click", () => {
        chosen = keyOf(link);
        schedule();
    }));
    ["wheel", "touchmove", "keydown"].forEach((type) => document.addEventListener(type, release, { passive: true }));
    // Der Seitenrahmen blättert selbst; sein Ereignis kommt nur in der Einfangphase an.
    document.addEventListener("scroll", schedule, { passive: true, capture: true });
    document.querySelector("input[data-nav-filter]")?.addEventListener("input", () => {
        release();
        schedule();
    });
    window.addEventListener("resize", schedule, { passive: true });
    mark();
}

/** @param {HTMLElement} directory */
function initFavorites(directory) {
    const url = directory.dataset.favoriteUrl;
    if (!url) {
        return;
    }
    directory.addEventListener("click", async (event) => {
        const button = event.target instanceof Element ? event.target.closest("button[data-nav-favorite]") : null;
        if (!(button instanceof HTMLButtonElement) || button.disabled) {
            return;
        }
        button.disabled = true;
        const result = await postJson(url, { route: button.dataset.navFavorite });
        button.disabled = false;
        const data = /** @type {{ favorite?: unknown } | null} */ (result.data);
        if (!result.ok || !data || typeof data.favorite !== "boolean") {
            return;
        }
        // Derselbe Eintrag kann mehrfach auf der Seite stehen (Favoritenleiste, Gruppe).
        directory.querySelectorAll("button[data-nav-favorite]").forEach((other) => {
            if (!(other instanceof HTMLButtonElement) || other.dataset.navFavorite !== button.dataset.navFavorite) {
                return;
            }
            const on = data.favorite === true;
            other.setAttribute("aria-pressed", on ? "true" : "false");
            other.classList.toggle("text-primary", on);
            other.classList.toggle("opacity-100", on);
            other.classList.toggle("opacity-0", !on);
            const label = (on ? other.dataset.labelUnpin : other.dataset.labelPin) ?? "";
            other.title = label;
            other.setAttribute("aria-label", label);
            const icon = other.querySelector(".material-symbols-outlined");
            if (icon instanceof HTMLElement) {
                icon.style.fontVariationSettings = `'FILL' ${on ? 1 : 0}, 'wght' 400`;
            }
        });
    });
}

function initNavDirectory() {
    const directory = document.querySelector("[data-nav-directory]");
    if (!(directory instanceof HTMLElement)) {
        return;
    }
    const input = document.querySelector("input[data-nav-filter]");
    if (input instanceof HTMLInputElement) {
        initFilter(directory, input);
    }
    initOutline(directory);
    initFavorites(directory);
}

document.addEventListener("DOMContentLoaded", initNavDirectory);
