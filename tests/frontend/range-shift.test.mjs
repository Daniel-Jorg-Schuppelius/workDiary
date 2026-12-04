/*
 * Created on   : Thu Dec 03 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : range-shift.test.mjs
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

/**
 * Unit-Tests (node:test) für resources/js/lib/range-shift.js.
 *
 * Lauf: npm run test:frontend
 */
import test from "node:test";
import assert from "node:assert/strict";
import { shiftedEnd } from "../../resources/js/lib/range-shift.js";

test("ein Ende nach dem Beginn bleibt stehen", () => {
    assert.equal(shiftedEnd("2027-07-12T08:00", "2027-07-12T10:00", "2027-07-12T18:00"), "2027-07-12T18:00");
    assert.equal(shiftedEnd("2027-07-12", "2027-07-15", "2027-07-15"), "2027-07-15");
});

test("ein überholtes Ende wandert um dieselbe Dauer mit", () => {
    assert.equal(shiftedEnd("2026-12-03T08:00", "2026-12-18T20:00", "2026-12-03T18:00"), "2026-12-19T06:00");
    assert.equal(shiftedEnd("2026-12-01", "2027-01-30", "2026-12-03"), "2027-02-01");
    assert.equal(shiftedEnd("2027-07-12", "2027-07-20", "2027-07-12"), "2027-07-20");
});

test("die Zeitumstellung ändert die Uhrzeit nicht", () => {
    assert.equal(shiftedEnd("2027-03-20T08:00", "2027-03-28T01:00", "2027-03-20T12:00"), "2027-03-28T05:00");
});

test("ohne brauchbaren alten Beginn gilt der neue", () => {
    assert.equal(shiftedEnd("", "2027-07-20", "2027-07-12"), "2027-07-20");
    assert.equal(shiftedEnd("2027-07-15", "2027-07-20", "2027-07-12"), "2027-07-20");
    assert.equal(shiftedEnd("08:00", "19:00", "18:00"), "19:00");
});

test("leere Felder bleiben leer", () => {
    assert.equal(shiftedEnd("2027-07-12", "", "2027-07-13"), "2027-07-13");
    assert.equal(shiftedEnd("2027-07-12", "2027-07-20", ""), "");
});
