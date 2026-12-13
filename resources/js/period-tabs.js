/*
 * Created on   : Sun Dec 13 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : period-tabs.js
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

/** Einzeilige Reiterleisten laufen seitlich aus dem Bild; der aktive Reiter soll beim Öffnen zu sehen sein. */
document.querySelectorAll('[role="tablist"].overflow-x-auto').forEach((list) => {
    const active = list.querySelector(".tab-active");
    if (!(active instanceof HTMLElement) || !(list instanceof HTMLElement)) return;
    list.scrollLeft = active.offsetLeft - list.offsetLeft - (list.clientWidth - active.offsetWidth) / 2;
});
