/*
 * Created on   : Thu Dec 03 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : correction-items.test.mjs
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

/**
 * Unit-Tests (node:test) für die Positionen des Korrekturantrags
 * (resources/js/lib/correction-items.js, MVP-1973): Vorfüllen aus dem Eintrag,
 * Wechsel von Tag, Person und Projekt, Fehlerschlüssel der Felder.
 *
 * Lauf: npm run test:frontend
 */

import { test } from "node:test";
import assert from "node:assert/strict";
import { adoptTargets, candidateFor, errorFor, errorKey, fillFields, projectSwitched, showsFields } from "../../resources/js/lib/correction-items.js";

const template = { target_type: "time_entries", target_id: "", action: "create", date: "2027-07-05", start: "", end: "", end_date: "", break_minutes: "0", minutes: "", description: "", project: "", task: "", diary_entry: "-", activity_type: "admin", category: "", billable: "", note: "" };
const candidates = { time_entries: [{ id: "abc", label: "08:00–10:00", values: { date: "2027-07-05", start: "08:00", end: "10:00", project: "p1", diary_entry: "o1", billable: "1" } }] };

test("Die Wahl des Eintrags füllt die Felder, die Auswahl der Zeile bleibt", () => {
    const item = { ...template, action: "update", target_id: "abc", note: "alt" };
    fillFields(item, template, candidateFor(candidates, item));
    assert.deepEqual(item, { ...template, action: "update", target_id: "abc", start: "08:00", end: "10:00", project: "p1", diary_entry: "o1", billable: "1" });

    item.target_id = "";
    fillFields(item, template, candidateFor(candidates, item));
    assert.deepEqual(item, { ...template, action: "update" });
});

test("Felder: beim Anlegen immer, beim Ändern nach der Wahl, beim Löschen nie", () => {
    assert.equal(showsFields({ ...template }), true);
    assert.equal(showsFields({ ...template, action: "update" }), false);
    assert.equal(showsFields({ ...template, action: "update", target_id: "abc" }), true);
    assert.equal(showsFields({ ...template, action: "delete", target_id: "abc" }), false);
    assert.equal(candidateFor(candidates, { ...template, target_id: "abc" }), null);
});

test("Neuer Bezugstag: neue Einträge folgen, fremde Einträge werden abgewählt, eigene Tage bleiben", () => {
    const fresh = { ...template };
    const own = { ...template, date: "2027-07-01" };
    const gone = { ...template, action: "update", target_id: "weg", start: "09:00" };
    const kept = { ...template, action: "update", target_id: "abc", start: "09:00" };
    const next = { ...template, date: "2027-07-06" };
    adoptTargets([fresh, own, gone, kept], candidates, next, "2027-07-05");
    assert.deepEqual([fresh.date, own.date], ["2027-07-06", "2027-07-01"]);
    assert.deepEqual(gone, { ...next, action: "update" });
    assert.deepEqual([kept.target_id, kept.start, kept.date], ["abc", "09:00", "2027-07-05"]);
});

test("Projektwechsel räumt Aufgabe und Auftrag; ohne Projekt gilt ein Typ ohne Projekt", () => {
    const item = { ...template, project: "p2", task: "t1", diary_entry: "o1", activity_type: "project" };
    projectSwitched(item, template);
    assert.deepEqual([item.task, item.diary_entry, item.activity_type], ["", "-", "project"]);
    item.project = "";
    projectSwitched(item, template);
    assert.equal(item.activity_type, "admin");
});

test("Fehler stehen am Feld oder an der Zeile", () => {
    const errors = { "items.1.start": ["Beginn fehlt."], "items.0": ["Nicht möglich."] };
    assert.equal(errorFor(errors, "items", 1, "start"), "Beginn fehlt.");
    assert.equal(errorFor(errors, "items", 0, "start"), "");
    assert.equal(errorFor(errors, "items", 0, ""), "Nicht möglich.");
    assert.equal(errorKey("items[1][start]"), "items.1.start");
    assert.equal(errorKey("reason"), "reason");
});
