/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : recipient-tokens.js
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

/*
 * Empfängerfeld als Liste (MVP-2086): Komma oder Semikolon trennen, aber nicht
 * in Anführungszeichen („"Muster, Anna" <a@example.test>“) und nicht in
 * spitzen Klammern — wie MailAddressList auf dem Server.
 */

/**
 * @typedef {object} RecipientToken
 * @property {number} start  Beginn im Feldwert (nach dem Trennzeichen)
 * @property {number} end    Ende (vor dem nächsten Trennzeichen)
 * @property {string} text   Eintrag ohne Leerraum am Rand
 */

/**
 * Eintrag, in dem der Cursor steht.
 *
 * @param {string} value
 * @param {number} caret
 * @returns {RecipientToken}
 */
export function tokenAt(value, caret) {
    const position = Math.max(0, Math.min(caret, value.length));
    let start = 0;
    let end = value.length;
    let quoted = false;
    let angle = false;
    for (let i = 0; i < value.length; i++) {
        const char = value[i];
        if (quoted && char === "\\") {
            i++;
            continue;
        }
        if (char === '"') quoted = !quoted;
        else if (!quoted && char === "<") angle = true;
        else if (!quoted && char === ">") angle = false;
        else if (!quoted && !angle && (char === "," || char === ";")) {
            if (i < position) start = i + 1;
            else {
                end = i;
                break;
            }
        }
    }
    return { start, end, text: value.slice(start, end).trim() };
}

/**
 * Ersetzt den Eintrag durch die Auswahl und setzt den Cursor hinter das neue
 * Trennzeichen, bereit für den nächsten Empfänger.
 *
 * @param {string} value
 * @param {RecipientToken} token
 * @param {string} replacement  fertiger Eintrag, z. B. `"Anna Muster" <anna@example.test>`
 * @returns {{ value: string, caret: number }}
 */
export function replaceToken(value, token, replacement) {
    const head = value.slice(0, token.start).replace(/\s+$/, "");
    const tail = value.slice(token.end).replace(/^[\s,;]+/, "");
    const inserted = (head === "" ? "" : head + " ") + replacement + ", ";
    return { value: inserted + tail, caret: inserted.length };
}
