/*
 * Created on   : Sat Dec 26 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : idea-image.test.mjs
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

/**
 * Unit-Tests (node:test) für Farben und Bildgröße des Ideenkarten-Exports
 * (resources/js/lib/idea-image.js).
 *
 * Lauf: npm run test:frontend
 */

import assert from "node:assert/strict";
import { test } from "node:test";
import { pngScale, srgbToRgb } from "../../resources/js/lib/idea-image.js";

test("Kleine Karten werden doppelt so groß gezeichnet", () => {
    assert.equal(pngScale(1200, 800), 2);
});

test("Große Karten bleiben unter den Grenzen der Browser", () => {
    for (const [width, height] of [[20_000, 300], [5_000, 5_000], [900, 40_000]]) {
        const scale = pngScale(width, height);
        assert.ok(width * scale <= 8192.5 && height * scale <= 8192.5, `${width}×${height}: Kante`);
        assert.ok(width * scale * height * scale <= 16_000_001, `${width}×${height}: Fläche`);
    }
});

test("color(srgb …) wird rgb()", () => {
    assert.equal(srgbToRgb("color(srgb 0 0.5 1)"), "rgb(0, 128, 255)");
    assert.equal(srgbToRgb("color(srgb 1.04 -0.02 none / 0.5)"), "rgba(255, 0, 0, 0.5)");
    assert.equal(srgbToRgb("color(srgb 0.2 0.2 0.2 / 1)"), "rgb(51, 51, 51)");
});

test("Andere Schreibweisen bleiben dem Aufrufer", () => {
    assert.equal(srgbToRgb("rgb(1, 2, 3)"), null);
    assert.equal(srgbToRgb("color(display-p3 1 0 0)"), null);
    assert.equal(srgbToRgb("color(srgb a b c)"), null);
});
