/*
 * Created on   : Thu Dec 03 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : overnight.test.mjs
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

/**
 * Unit-Tests (node:test) für resources/js/lib/overnight.js.
 *
 * Lauf: npm run test:frontend
 */
import test from "node:test";
import assert from "node:assert/strict";
import { overnightDefault } from "../../resources/js/lib/overnight.js";

test("an einem Kalendertag gibt es nichts zu fragen", () => {
    assert.equal(overnightDefault("2027-07-12T08:00", "2027-07-12T18:00"), "");
    assert.equal(overnightDefault("2027-07-12T15:00", "2027-07-13T00:00"), "");
    assert.equal(overnightDefault("2027-07-12T00:00", "2027-07-13T00:00"), "");
});

test("über Mitternacht gilt unter 24 Stunden Nein", () => {
    assert.equal(overnightDefault("2027-07-12T20:00", "2027-07-13T06:00"), "0");
    assert.equal(overnightDefault("2027-07-12T15:00", "2027-07-13T00:01"), "0");
    assert.equal(overnightDefault("2027-07-12T08:00", "2027-07-13T07:59"), "0");
});

test("ab 24 Stunden gilt Ja", () => {
    assert.equal(overnightDefault("2027-07-12T08:00", "2027-07-13T08:00"), "1");
    assert.equal(overnightDefault("2027-07-12T08:00", "2027-07-14T18:00"), "1");
});

test("unvollständige oder vertauschte Zeiten ergeben keine Vorgabe", () => {
    assert.equal(overnightDefault("", "2027-07-13T08:00"), "");
    assert.equal(overnightDefault("2027-07-12T08:00", ""), "");
    assert.equal(overnightDefault("2027-07-13T08:00", "2027-07-12T08:00"), "");
});
