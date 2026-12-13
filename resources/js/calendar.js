/*
 * Created on   : Sun May 25 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : calendar.js
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

import { Calendar } from "@fullcalendar/core";
import deLocale from "@fullcalendar/core/locales/de";
import enLocale from "@fullcalendar/core/locales/en-gb";
import esLocale from "@fullcalendar/core/locales/es";
import frLocale from "@fullcalendar/core/locales/fr";
import itLocale from "@fullcalendar/core/locales/it";
import dayGridPlugin from "@fullcalendar/daygrid";
import timeGridPlugin from "@fullcalendar/timegrid";
import listPlugin from "@fullcalendar/list";
import { sameOriginPath } from "./lib/html.js";
import { wallClock } from "./lib/wall-clock.js";

/** @typedef {{ start?: string, end?: string, days?: Record<string, number> | number[] }} WorkWindow */

/** @type {Record<string, string>} */
const VIEW_TYPES = {
    month: "dayGridMonth",
    week: "timeGridWeek",
    day: "timeGridDay",
    list: "listPeriod",
};

/** @type {Record<string, string>} */
const LOCALES = { de: "de", en: "en-gb", es: "es", fr: "fr", it: "it" };

/**
 * @param {string | undefined} json
 * @param {any} fallback
 * @returns {any}
 */
function parseJson(json, fallback) {
    try {
        return JSON.parse(json || "");
    } catch {
        return fallback;
    }
}

/**
 * Randstunden außerhalb der Kernzeit als getönte Bänder, wie in der
 * Wochenansicht; außerhalb der erweiterten Zeit schattiert `businessHours`.
 *
 * @param {WorkWindow} core
 * @param {WorkWindow} extended
 */
function extendedBands(core, extended) {
    const daysOfWeek = weekdays(extended);
    const bands = [
        { startTime: extended.start, endTime: core.start },
        { startTime: core.end, endTime: extended.end },
    ];

    return bands
        .filter((band) => band.startTime && band.endTime && band.startTime < band.endTime)
        .map((band) => ({ ...band, daysOfWeek, display: "background", classNames: ["wd-calendar-extended"] }));
}

/**
 * ISO-Wochentage (7 = Sonntag) in die Zählung von FullCalendar (0 = Sonntag).
 *
 * @param {WorkWindow} hours
 * @returns {number[]}
 */
function weekdays(hours) {
    return Object.values(hours.days || {}).map((day) => Number(day) % 7);
}

document.addEventListener("DOMContentLoaded", () => {
    const el = document.getElementById("calendar");
    if (!el) return;

    const { eventsUrl = "", timezone = "UTC", view = "week", start = "", end = "" } = el.dataset;
    const language = (el.dataset.locale || "de").slice(0, 2);
    /** @type {Record<string, string>} */
    const holidays = parseJson(el.dataset.holidays, {});
    /** @type {{ core?: WorkWindow, extended?: WorkWindow }} */
    const hours = parseJson(el.dataset.workHours, {});
    const extended = hours.extended || {};
    const timed = view === "week" || view === "day";

    /** @param {Date} date */
    const dayKey = (date) => date.toISOString().slice(0, 10);
    /** @param {Date} date */
    const dayClasses = (date) => [
        ...(date.getUTCDay() === 0 ? ["is-sunday"] : []),
        ...(holidays[dayKey(date)] ? ["is-holiday"] : []),
    ];
    const weekday = new Intl.DateTimeFormat(language, { weekday: "short", timeZone: "UTC" });
    const dayMonth = new Intl.DateTimeFormat(language, { day: "2-digit", month: "2-digit", timeZone: "UTC" });

    /**
     * @param {string} className
     * @param {string} text
     */
    const line = (className, text) => {
        const node = document.createElement("div");
        node.className = className;
        node.textContent = text;
        return node;
    };

    const calendar = new Calendar(el, {
        plugins: [dayGridPlugin, timeGridPlugin, listPlugin],
        locales: [deLocale, enLocale, esLocale, frLocale, itLocale],
        locale: LOCALES[language] || "de",
        // Der Server liefert Wanduhrzeiten der Anzeige-Zeitzone ohne Versatz.
        timeZone: "UTC",
        now: () => wallClock(new Date(), timezone),
        initialView: VIEW_TYPES[view] || VIEW_TYPES.week,
        initialDate: start,
        views: {
            listPeriod: {
                type: "list",
                visibleRange: { start, end },
                listDayFormat: { weekday: "long", day: "numeric", month: "long", year: "numeric" },
                listDaySideFormat: false,
            },
        },
        // Zeitraum und Ansicht wählt die App: Kopfzeile und Reiter.
        headerToolbar: false,
        firstDay: 1,
        height: "100%",
        expandRows: true,
        fixedWeekCount: false,
        nowIndicator: true,
        scrollTime: extended.start || "06:00",
        slotDuration: "00:30:00",
        slotLabelInterval: "01:00",
        slotLabelFormat: { hour: "2-digit", minute: "2-digit", hourCycle: "h23" },
        eventTimeFormat: { hour: "2-digit", minute: "2-digit", hourCycle: "h23" },
        dayMaxEvents: true,
        moreLinkText: (count) => `+${count}`,
        eventDisplay: "block",
        slotEventOverlap: false,
        businessHours: timed && extended.start
            ? { daysOfWeek: weekdays(extended), startTime: extended.start, endTime: extended.end }
            : false,
        dayHeaderClassNames: (arg) => (view === "month" ? [] : dayClasses(arg.date)),
        dayHeaderContent: (arg) => {
            if (view === "list") return true;
            const nodes = [line("wd-calendar-weekday", weekday.format(arg.date))];
            if (view !== "month") {
                nodes.push(line("wd-calendar-date", dayMonth.format(arg.date)));
                const holiday = holidays[dayKey(arg.date)];
                if (holiday) nodes.push(line("wd-calendar-holiday", holiday));
            }
            return { domNodes: nodes };
        },
        dayCellClassNames: (arg) => dayClasses(arg.date),
        dayCellContent: (arg) => {
            if (view !== "month") return true;
            const nodes = [line("wd-calendar-daynumber", String(arg.date.getUTCDate()))];
            const holiday = holidays[dayKey(arg.date)];
            if (holiday) nodes.push(line("wd-calendar-holiday", holiday));
            return { domNodes: nodes };
        },
        noEventsContent: el.dataset.emptyLabel,
        eventSources: [
            {
                url: eventsUrl,
                method: "GET",
                failure: () => {
                    console.error("Konnte Kalender-Ereignisse nicht laden.");
                },
                eventDataTransform: (event) => ({
                    ...event,
                    classNames: [`wd-calendar-event--${event.tone || "neutral"}`],
                }),
            },
            { events: timed ? extendedBands(hours.core || {}, extended) : [] },
        ],
        eventDidMount: (info) => {
            if (info.event.display !== "background") info.el.title = info.event.title;
        },
        eventClick: (info) => {
            if (!info.event.url) return;
            info.jsEvent.preventDefault();
            const target = sameOriginPath(info.event.url);
            if (target === null) return;
            if (info.event.extendedProps.dialog) {
                document.dispatchEvent(new CustomEvent("entry-dialog:open", { detail: { url: target } }));
            } else {
                window.location.href = target;
            }
        },
    });

    calendar.render();
});
