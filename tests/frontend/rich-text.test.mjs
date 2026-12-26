/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : rich-text.test.mjs
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

/**
 * Unit-Tests (node:test) für die Linkziele des formatierten Texts
 * (resources/js/lib/rich-text.js, MVP-2090).
 *
 * Lauf: npm run test:frontend
 */

import { test } from "node:test";
import assert from "node:assert/strict";
import { isAllowedHref, normalizeHref } from "../../resources/js/lib/rich-text.js";

test("nur https mit Host und mailto mit Adresse", () => {
    assert.equal(isAllowedHref("https://example.test/a?b=1"), true);
    assert.equal(isAllowedHref("HTTPS://example.test"), true);
    assert.equal(isAllowedHref("mailto:info@example.test"), true);
    assert.equal(isAllowedHref("mailto:"), false);
    assert.equal(isAllowedHref("mailto:?subject=Hallo"), false);
    assert.equal(isAllowedHref("mailto:info@example.test?subject=Hallo"), true);
    assert.equal(isAllowedHref("https:example.test"), false);
    assert.equal(isAllowedHref("http://example.test"), false);
    assert.equal(isAllowedHref("javascript:alert(1)"), false);
    assert.equal(isAllowedHref("java\tscript:alert(1)"), false);
    assert.equal(isAllowedHref("data:text/html,x"), false);
    assert.equal(isAllowedHref("/relativ"), false);
    assert.equal(isAllowedHref("https://"), false);
    assert.equal(isAllowedHref(""), false);
});

test("Eingabe ohne Schema wird ergänzt, Verbotenes abgewiesen", () => {
    assert.equal(normalizeHref("example.test/preise"), "https://example.test/preise");
    assert.equal(normalizeHref(" info@example.test "), "mailto:info@example.test");
    assert.equal(normalizeHref("https://example.test"), "https://example.test");
    assert.equal(normalizeHref("javascript:alert(1)"), null);
    assert.equal(normalizeHref("ftp://example.test"), null);
    assert.equal(normalizeHref("   "), null);
});
