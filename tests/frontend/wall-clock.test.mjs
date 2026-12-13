/*
 * Created on   : Sun Dec 13 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : wall-clock.test.mjs
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

import { test } from "node:test";
import assert from "node:assert/strict";
import { wallClock } from "../../resources/js/lib/wall-clock.js";

test("rechnet in die Anzeige-Zeitzone um, auch über Mitternacht", () => {
    const at = new Date("2026-12-12T23:30:05Z");
    assert.equal(wallClock(at, "Europe/Berlin"), "2026-12-13T00:30:05");
    assert.equal(wallClock(at, "America/New_York"), "2026-12-12T18:30:05");
});

test("berücksichtigt die Sommerzeit", () => {
    assert.equal(wallClock(new Date("2026-07-01T12:00:00Z"), "Europe/Berlin"), "2026-07-01T14:00:00");
});
