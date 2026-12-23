/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : recipient-tokens.test.mjs
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

/**
 * Unit-Tests (node:test) für die Einträge im Empfängerfeld
 * (resources/js/lib/recipient-tokens.js, MVP-2086).
 *
 * Lauf: npm run test:frontend
 */

import { test } from "node:test";
import assert from "node:assert/strict";
import { replaceToken, tokenAt } from "../../resources/js/lib/recipient-tokens.js";

test("Eintrag unter dem Cursor, Trennzeichen Komma und Semikolon", () => {
    const value = "anna@example.test, be; carl@example.test";
    assert.equal(tokenAt(value, 20).text, "be");
    assert.equal(tokenAt(value, 3).text, "anna@example.test");
    assert.equal(tokenAt(value, value.length).text, "carl@example.test");
});

test("Komma in Anführungszeichen und spitzen Klammern trennt nicht", () => {
    const value = '"Muster, Anna" <anna@example.test>, mu';
    assert.equal(tokenAt(value, 5).text, '"Muster, Anna" <anna@example.test>');
    assert.equal(tokenAt(value, value.length).text, "mu");
    assert.equal(tokenAt('"A \\" , B" <x@example.test>', 4).text, '"A \\" , B" <x@example.test>');
});

test("Auswahl ersetzt nur den Eintrag und hängt ein Trennzeichen an", () => {
    const value = "anna@example.test, be";
    const next = replaceToken(value, tokenAt(value, value.length), '"Bernd Beispiel" <bernd@example.test>');
    assert.equal(next.value, 'anna@example.test, "Bernd Beispiel" <bernd@example.test>, ');
    assert.equal(next.caret, next.value.length);
});

test("Auswahl in der Mitte lässt die folgenden Einträge stehen", () => {
    const value = "an, carl@example.test";
    const next = replaceToken(value, tokenAt(value, 2), "anna@example.test");
    assert.equal(next.value, "anna@example.test, carl@example.test");
    assert.equal(next.caret, "anna@example.test, ".length);
});
