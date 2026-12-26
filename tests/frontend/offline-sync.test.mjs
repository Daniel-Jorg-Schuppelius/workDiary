/*
 * Created on   : Mon Aug 24 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : offline-sync.test.mjs
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

/**
 * Unit-Tests (node:test) für die pure Logik der Offline-Sync-Outbox
 * (resources/js/offline-sync.js): Payload-Ableitung, Outbox-Verwaltung,
 * Flush-Routing (applied/duplicate/conflict/rejected), Batching und
 * Foto-Nachreichung. IndexedDB/DOM/fetch werden minimal gefakt — genau
 * die API-Oberfläche, die das Modul nutzt.
 *
 * Lauf: npm run test:frontend  (bzw. node --test tests/frontend/)
 */

import { test, beforeEach } from "node:test";
import assert from "node:assert/strict";

/* ------------------------------------------------------------------ */
/* Fakes: IndexedDB (nur die genutzte Oberfläche)                      */
/* ------------------------------------------------------------------ */

/**
 * @typedef {import("../../resources/js/offline-sync.js").SyncEntry} SyncEntry
 *
 * @typedef {Record<string, unknown>} StoreValue
 * @typedef {Map<unknown, StoreValue>} Table
 * @typedef {{ keyPath: string, autoIncrement?: boolean, seq: number }} StoreDef
 */

class FakeRequest {
    constructor() {
        /** @type {(() => void) | null} */
        this.onsuccess = null;
        /** @type {(() => void) | null} */
        this.onerror = null;
        this.result = undefined;
    }

    /**
     * Ergebnis synchron setzen, Callback asynchron feuern (wie IDB).
     *
     * @param {unknown} result
     */
    _resolve(result) {
        this.result = result;
        queueMicrotask(() => this.onsuccess && this.onsuccess());
        return this;
    }
}

class FakeObjectStore {
    /**
     * @param {Table} table
     * @param {StoreDef} def
     */
    constructor(table, def) {
        this.table = table; // Map key → value
        this.def = def; // { keyPath, autoIncrement, seq }
    }

    /** @param {StoreValue} value */
    put(value) {
        let key = value[this.def.keyPath];
        if (key === undefined && this.def.autoIncrement) {
            key = ++this.def.seq;
            value = { ...value, [this.def.keyPath]: key };
        }
        this.table.set(key, value);
        return new FakeRequest()._resolve(key);
    }

    /** @param {unknown} key */
    get(key) {
        return new FakeRequest()._resolve(this.table.get(key));
    }

    /** @param {unknown} key */
    delete(key) {
        this.table.delete(key);
        return new FakeRequest()._resolve(undefined);
    }

    clear() {
        this.table.clear();
        return new FakeRequest()._resolve(undefined);
    }

    getAll() {
        return new FakeRequest()._resolve([...this.table.values()]);
    }

    count() {
        return new FakeRequest()._resolve(this.table.size);
    }

    createIndex() {}

    /** @param {string} name */
    index(name) {
        return {
            getAll: (/** @type {unknown} */ value) =>
                new FakeRequest()._resolve(
                    [...this.table.values()].filter((v) => v[name] === value),
                ),
        };
    }
}

class FakeTransaction {
    /**
     * @param {FakeDB} db
     * @param {string} name
     */
    constructor(db, name) {
        this._db = db;
        this._name = name;
        /** @type {(() => void) | null} */
        this.oncomplete = null;
        /** @type {(() => void) | null} */
        this.onerror = null;
        /** @type {Error | null} */
        this.error = null;
        queueMicrotask(() => this.oncomplete && this.oncomplete());
    }

    /** @param {string} name */
    objectStore(name) {
        return this._db._store(name);
    }
}

class FakeDB {
    constructor() {
        /** @type {Map<string, Table>} */
        this.tables = new Map();
        /** @type {Map<string, StoreDef>} */
        this.defs = new Map();
        this.objectStoreNames = { contains: (/** @type {string} */ n) => this.tables.has(n) };
    }

    /**
     * Das Modul legt jeden Store mit einem keyPath an.
     *
     * @param {string} name
     * @param {{ keyPath?: string, autoIncrement?: boolean }} [opts]
     */
    createObjectStore(name, opts = {}) {
        this.tables.set(name, new Map());
        this.defs.set(name, /** @type {StoreDef} */ ({ ...opts, seq: 0 }));
        return this._store(name);
    }

    /**
     * Das Modul öffnet nur Stores, die es im Upgrade angelegt hat.
     *
     * @param {string} name
     */
    _store(name) {
        return new FakeObjectStore(/** @type {Table} */ (this.tables.get(name)), /** @type {StoreDef} */ (this.defs.get(name)));
    }

    /** @param {string} name */
    transaction(name) {
        return new FakeTransaction(this, name);
    }

    /**
     * Testhelfer: Inhalt eines Stores als Array.
     *
     * @param {string} name
     */
    rows(name) {
        return [...(this.tables.get(name)?.values() ?? [])];
    }
}

/** @param {FakeDB} db */
function installIndexedDB(db) {
    Object.defineProperty(globalThis, "indexedDB", {
        configurable: true,
        writable: true,
        value: {
            open() {
                // Den Upgrade-Rückruf hängt das Modul an.
                const request = /** @type {FakeRequest & { onupgradeneeded?: () => void }} */ (new FakeRequest());
                request.result = db;
                queueMicrotask(() => {
                    if (db.tables.size === 0 && request.onupgradeneeded) {
                        request.onupgradeneeded();
                    }
                    if (request.onsuccess) request.onsuccess();
                });
                return request;
            },
        },
    });
}

/* ------------------------------------------------------------------ */
/* Fakes: DOM / navigator / fetch / FormData                           */
/* ------------------------------------------------------------------ */

function makeBadge() {
    const countEl = { textContent: "" };
    return {
        hidden: true,
        dataset: /** @type {DOMStringMap} */ ({}),
        countEl,
        querySelector: (/** @type {string} */ sel) =>
            sel === "[data-sync-pending-count]" ? countEl : null,
    };
}

/**
 * @param {{ syncEndpoint?: string | null, attachmentEndpoint?: string, badge?: ReturnType<typeof makeBadge> | null, owner?: string }} [options]
 */
function installDocument({
    syncEndpoint = "https://app.test/sync",
    attachmentEndpoint = "https://app.test/sync-att",
    badge = null,
    owner = "",
} = {}) {
    Object.defineProperty(globalThis, "document", {
        configurable: true,
        writable: true,
        value: {
            /** @param {string} sel */
            querySelector(sel) {
                if (sel === 'meta[name="sync-endpoint"]') {
                    return syncEndpoint
                        ? { getAttribute: () => syncEndpoint }
                        : null;
                }
                if (sel === 'meta[name="sync-attachment-endpoint"]') {
                    return attachmentEndpoint
                        ? { getAttribute: () => attachmentEndpoint }
                        : null;
                }
                if (sel === 'meta[name="sync-owner"]') {
                    return owner ? { getAttribute: () => owner } : null;
                }
                if (sel === "[data-sync-status]") return badge;
                return null; // csrf-token-Meta u. a.
            },
            addEventListener() {},
        },
    });
}

const fakeNavigator = { onLine: true };
Object.defineProperty(globalThis, "navigator", {
    configurable: true,
    writable: true,
    value: fakeNavigator,
});

globalThis.window = /** @type {Window & typeof globalThis} */ (/** @type {unknown} */ ({ addEventListener() {}, location: { reload() {} } }));

/** FormData-Ersatz: liest Einträge aus dem Fake-Formular (_entries). */
class FakeFormData {
    /** @param {{ _entries?: Array<[string, unknown]> }} [form] */
    constructor(form) {
        /** @type {Array<[string, unknown]>} */
        this._entries = form && form._entries ? [...form._entries] : [];
    }

    /**
     * @param {string} name
     * @param {unknown} value
     */
    append(name, value) {
        this._entries.push([name, value]);
    }

    entries() {
        return this._entries[Symbol.iterator]();
    }
}
globalThis.FormData = /** @type {typeof FormData} */ (/** @type {unknown} */ (FakeFormData));

/** @typedef {RequestInit & { body: string }} JsonInit Sync-Aufruf: der Rumpf ist JSON. */

/**
 * fetch-Stub: Antworten aus einer Warteschlange, Aufrufe protokolliert.
 *
 * @param {Array<Response | Error>} responses
 */
function installFetch(responses) {
    /** @type {Array<{ url: Parameters<typeof fetch>[0], init: Parameters<typeof fetch>[1] }>} */
    const calls = [];
    globalThis.fetch = async (url, init) => {
        calls.push({ url, init });
        const next = responses.shift();
        if (next instanceof Error) throw next;
        return next ?? jsonResponse(200, {});
    };
    return calls;
}

/**
 * @param {number} status
 * @param {unknown} body
 */
function jsonResponse(status, body) {
    return new Response(JSON.stringify(body), {
        status,
        headers: { "Content-Type": "application/json" },
    });
}

/* ------------------------------------------------------------------ */
/* Modul laden (nach den Globals; das Modul hat keine Import-Effekte)  */
/* ------------------------------------------------------------------ */

const { __testables } = await import(
    new URL("../../resources/js/offline-sync.js", import.meta.url).href
);
const {
    buildPayload, flush, updateBadge, uploadPhotos,
    outboxAll, outboxPut, outboxDelete, storeAll, storePut, clearAll,
    courseStore, courseGet, courseDelete, currentOwner, enforceOwner,
    resolveConflict, resendConflict, editorValue, serverStateText, offersNegativeStock,
} = __testables;

/**
 * Frische Umgebung: leere DB, Standard-Dokument, online.
 *
 * @type {FakeDB}
 */
let db;
beforeEach(() => {
    db = new FakeDB();
    installIndexedDB(db);
    installDocument();
    fakeNavigator.onLine = true;
    globalThis.fetch = async () => jsonResponse(200, {});
});

/**
 * @param {string} uuid
 * @param {Partial<SyncEntry>} [extra]
 */
const command = (uuid, extra = {}) => ({
    client_uuid: uuid,
    type: "attendance.clock-in",
    payload: { started_at: "2026-08-24T10:00:00.000Z" },
    captured_at: "2026-08-24T10:00:00.000Z",
    ...extra,
});

/* ------------------------------------------------------------------ */
/* buildPayload                                                        */
/* ------------------------------------------------------------------ */

/**
 * Formular-Attrappe: nur, was buildPayload() und FakeFormData lesen.
 *
 * @typedef {object} FakeForm
 * @property {DOMStringMap} [dataset]
 * @property {(sel: string) => unknown} querySelector
 * @property {(sel: string) => unknown[]} [querySelectorAll]
 * @property {Array<[string, unknown]>} [_entries]
 */

test("buildPayload: attendance.clock-in liefert started_at (ISO)", () => {
    const payload = buildPayload("attendance.clock-in", {});
    assert.ok(payload);
    assert.ok(!Number.isNaN(Date.parse(payload.started_at)));
    assert.deepEqual(Object.keys(payload), ["started_at"]);
});

test("buildPayload: attendance.clock-out übernimmt break_minutes als Zahl", () => {
    /** @type {FakeForm} */
    const form = {
        querySelector: (sel) =>
            sel === '[name="break_minutes"]' ? { value: "15" } : null,
    };
    const payload = buildPayload("attendance.clock-out", form);
    assert.ok(!Number.isNaN(Date.parse(payload.ended_at)));
    assert.equal(payload.break_minutes, 15);
});

test("buildPayload: attendance.clock-out ohne Pausenwert lässt break_minutes weg", () => {
    /** @type {FakeForm} */
    const form = {
        querySelector: (sel) =>
            sel === '[name="break_minutes"]' ? { value: "" } : null,
    };
    const payload = buildPayload("attendance.clock-out", form);
    assert.equal("break_minutes" in payload, false);
});

test("buildPayload: learning.unit-complete nimmt Einschreibung + Einheit mit", () => {
    /** @type {FakeForm} */
    const form = {
        dataset: { syncPayloadEnrollment: "enr1", syncPayloadUnit: "unit1" },
        querySelector: () => null,
    };
    const payload = buildPayload("learning.unit-complete", form);
    assert.deepEqual(payload, { enrollment: "enr1", unit: "unit1" });
});

test("buildPayload: comment.diary nimmt Diary-Sqid + Body mit", () => {
    /** @type {FakeForm} */
    const form = {
        dataset: { syncPayloadDiary: "sq1d" },
        querySelector: (sel) =>
            sel === '[name="body"]' ? { value: "Hallo Welt" } : null,
    };
    assert.deepEqual(buildPayload("comment.diary", form), {
        diary: "sq1d",
        body: "Hallo Welt",
    });
});

test("buildPayload: inventory.count nimmt Inventur-Sqid, Code und Menge mit (MVP-898)", () => {
    /** @type {Record<string, { value: string }>} */
    const values = { '[name="code"]': { value: "DUE-8" }, '[name="qty"]': { value: "2" } };
    /** @type {FakeForm} */
    const form = {
        dataset: { syncPayloadCount: "sqc1" },
        querySelector: (sel) => values[sel] || null,
    };
    assert.deepEqual(buildPayload("inventory.count", form), {
        count: "sqc1",
        code: "DUE-8",
        qty: "2",
    });
});

test("buildPayload: inventory.count sendet die gewählte Einheit mit (MVP-1626)", () => {
    /** @type {Record<string, { value: string }>} */
    const values = { '[name="code"]': { value: "DUE-8" }, '[name="qty"]': { value: "3" }, '[name="unit"]': { value: "KAR" } };
    /** @type {FakeForm} */
    const form = {
        dataset: { syncPayloadCount: "sqc1" },
        querySelector: (sel) => values[sel] || null,
    };
    assert.deepEqual(buildPayload("inventory.count", form), {
        count: "sqc1",
        code: "DUE-8",
        qty: "3",
        unit: "KAR",
    });
});

test("buildPayload: unbekannter Typ liefert null (kein Abfangen)", () => {
    assert.equal(buildPayload("unbekannt.typ", {}), null);
});

test("buildPayload: form.submission serialisiert values[…] inkl. Mehrfachwerten", () => {
    /** @type {Record<string, string>} */
    const fields = {
        form_template_id: "tpl-1",
        subject_kind: "customer",
        subject_id: "42",
    };
    /** @type {FakeForm} */
    const form = {
        dataset: {},
        querySelector(sel) {
            const m = sel.match(/^\[name="(.+)"\]$/);
            return m && fields[m[1]] !== undefined
                ? { value: fields[m[1]] }
                : null;
        },
        querySelectorAll: () => [],
        _entries: [
            ["values[frei]", "Text"],
            ["values[mehrfach][]", "a"],
            ["values[mehrfach][]", "b"],
            ["fremdfeld", "wird ignoriert"],
            ["values[datei]", { keineZeichenkette: true }], // Files überspringen
        ],
    };
    const payload = buildPayload("form.submission", form);
    assert.equal(payload.template, "tpl-1");
    assert.equal(payload.subject_kind, "customer");
    assert.equal(payload.subject_id, "42");
    assert.deepEqual(payload.values, {
        frei: "Text",
        mehrfach: ["a", "b"],
    });
    assert.equal("pending_files" in payload, false);
});

test("buildPayload: form.submission ohne vollständiges Subjekt lässt es weg", () => {
    /** @type {Record<string, string>} */
    const fields = { form_template_id: "tpl-1", subject_kind: "customer" };
    /** @type {FakeForm} */
    const form = {
        dataset: {},
        querySelector(sel) {
            const m = sel.match(/^\[name="(.+)"\]$/);
            return m && fields[m[1]] !== undefined
                ? { value: fields[m[1]] }
                : null;
        },
        querySelectorAll: () => [],
        _entries: [],
    };
    const payload = buildPayload("form.submission", form);
    assert.equal("subject_kind" in payload, false);
    assert.equal("subject_id" in payload, false);
});

test("buildPayload: form.submission kündigt gefüllte Dateifelder als pending_files an", () => {
    /** @type {FakeForm} */
    const form = {
        dataset: {},
        querySelector: () => null,
        querySelectorAll: () => [
            { name: "files[foto]", files: [{}] },
            { name: "files[leer]", files: [] }, // leer → nicht ankündigen
            { name: "anderes_feld", files: [{}] }, // falsches Namensschema
        ],
        _entries: [],
    };
    const payload = buildPayload("form.submission", form);
    assert.deepEqual(payload.pending_files, ["foto"]);
});

test("buildPayload: takeoff.line nimmt Blatt, Formel, Werte und angekündigtes Foto mit (MVP-1059)", () => {
    /** @type {Record<string, string>} */
    const fields = { formula: "04", factor: "-1", label: "Tür" };
    const photo = { files: [{}] };
    /** @type {FakeForm} */
    const form = {
        dataset: { syncPayloadTakeoff: "sqt1" },
        querySelector(sel) {
            if (sel === 'input[type="file"][name="files[photo]"]') return photo;
            const m = sel.match(/^\[name="(.+)"\]$/);
            return m && fields[m[1]] !== undefined ? { value: fields[m[1]] } : null;
        },
        querySelectorAll: (sel) =>
            sel === '[name^="values["]' ? [{ value: "0,88" }, { value: "2,01" }, { value: "" }] : [],
    };
    assert.deepEqual(buildPayload("takeoff.line", form), {
        takeoff: "sqt1",
        formula: "04",
        values: ["0,88", "2,01", ""],
        factor: "-1",
        label: "Tür",
        pending_files: ["photo"],
    });
});

/* ------------------------------------------------------------------ */
/* Outbox-Verwaltung                                                   */
/* ------------------------------------------------------------------ */

test("Outbox: put/getAll/delete-Roundtrip über die IndexedDB-Naht", async () => {
    await outboxPut(command("a"));
    await outboxPut(command("b"));
    assert.deepEqual(
        (await outboxAll()).map((/** @type {SyncEntry} */ c) => c.client_uuid),
        ["a", "b"],
    );

    await outboxDelete("a");
    assert.deepEqual(
        (await outboxAll()).map((/** @type {SyncEntry} */ c) => c.client_uuid),
        ["b"],
    );
});

test("Outbox: put mit gleicher client_uuid überschreibt (idempotent)", async () => {
    await outboxPut(command("a"));
    await outboxPut(command("a", { type: "attendance.clock-out" }));
    const all = await outboxAll();
    assert.equal(all.length, 1);
    assert.equal(all[0].type, "attendance.clock-out");
});

test("clearAll leert Outbox, rejected, conflicts und photos (§3.4 Logout)", async () => {
    await outboxPut(command("a"));
    await storePut("rejected", command("r"));
    await storePut("conflicts", command("k"));
    await storePut("photos", { client_uuid: "a", field: "foto", blob: {} });

    await clearAll();

    assert.equal((await outboxAll()).length, 0);
    assert.equal((await storeAll("rejected")).length, 0);
    assert.equal((await storeAll("conflicts")).length, 0);
    assert.equal(db.rows("photos").length, 0);
});

/* ------------------------------------------------------------------ */
/* flush: Routing der Server-Ergebnisse                                */
/* ------------------------------------------------------------------ */

test("flush: applied/duplicate räumen die Outbox", async () => {
    await outboxPut(command("a"));
    await outboxPut(command("b"));
    const calls = installFetch([
        jsonResponse(200, {
            results: [
                { client_uuid: "a", status: "applied" },
                { client_uuid: "b", status: "duplicate" },
            ],
        }),
    ]);

    await flush();

    assert.equal(calls.length, 1);
    assert.equal(calls[0].url, "https://app.test/sync");
    /** @type {{ commands: SyncEntry[] }} */
    const body = JSON.parse(/** @type {JsonInit} */ (calls[0].init).body);
    assert.deepEqual(
        body.commands.map((c) => c.client_uuid),
        ["a", "b"],
    );
    assert.equal((await outboxAll()).length, 0);
});

test("flush: rejected wandert mit Fehlern in den rejected-Store", async () => {
    await outboxPut(command("a"));
    installFetch([
        jsonResponse(200, {
            results: [
                {
                    client_uuid: "a",
                    status: "rejected",
                    errors: { started_at: ["ungültig"] },
                },
            ],
        }),
    ]);

    await flush();

    assert.equal((await outboxAll()).length, 0);
    const rejected = await storeAll("rejected");
    assert.equal(rejected.length, 1);
    assert.equal(rejected[0].client_uuid, "a");
    assert.equal(rejected[0].type, "attendance.clock-in");
    assert.deepEqual(rejected[0].payload, {
        started_at: "2026-08-24T10:00:00.000Z",
    });
    assert.deepEqual(rejected[0].errors, { started_at: ["ungültig"] });
    assert.ok(rejected[0].rejected_at);
});

test("flush: conflict wandert mit Server-Stand in den conflicts-Store (nicht rejected)", async () => {
    await outboxPut(command("a"));
    installFetch([
        jsonResponse(200, {
            results: [
                {
                    client_uuid: "a",
                    status: "conflict",
                    conflict: {
                        server: { started_at: "2026-08-24T09:00:00Z" },
                        current_version: 7,
                    },
                },
            ],
        }),
    ]);

    await flush();

    assert.equal((await outboxAll()).length, 0);
    assert.equal((await storeAll("rejected")).length, 0);
    const conflicts = await storeAll("conflicts");
    assert.equal(conflicts.length, 1);
    assert.deepEqual(conflicts[0].server, {
        started_at: "2026-08-24T09:00:00Z",
    });
    assert.equal(conflicts[0].current_version, 7);
    assert.ok(conflicts[0].detected_at);
});

test("flush: nicht-ok-Antwort (z. B. 419) lässt die Outbox unangetastet", async () => {
    await outboxPut(command("a"));
    const calls = installFetch([jsonResponse(419, {})]);

    await flush();

    assert.equal(calls.length, 1);
    assert.equal((await outboxAll()).length, 1);
});

test("flush: Netzfehler mitten im Flush lässt den Rest in der Outbox", async () => {
    await outboxPut(command("a"));
    installFetch([new TypeError("Failed to fetch")]);

    await flush();

    assert.equal((await outboxAll()).length, 1);
});

test("flush: offline wird gar nicht erst gesendet", async () => {
    fakeNavigator.onLine = false;
    await outboxPut(command("a"));
    const calls = installFetch([]);

    await flush();

    assert.equal(calls.length, 0);
    assert.equal((await outboxAll()).length, 1);
});

test("flush: ohne sync-endpoint-Meta bleibt die Outbox liegen", async () => {
    installDocument({ syncEndpoint: null });
    await outboxPut(command("a"));
    const calls = installFetch([]);

    await flush();

    assert.equal(calls.length, 0);
    assert.equal((await outboxAll()).length, 1);
});

test("flush: sendet Batches von 50, sequentiell", async () => {
    for (let i = 0; i < 60; i++) {
        await outboxPut(command(`cmd-${String(i).padStart(2, "0")}`));
    }
    /**
     * @param {number} from
     * @param {number} to
     */
    const results = (from, to) =>
        Array.from({ length: to - from }, (_, i) => ({
            client_uuid: `cmd-${String(from + i).padStart(2, "0")}`,
            status: "applied",
        }));
    const calls = installFetch([
        jsonResponse(200, { results: results(0, 50) }),
        jsonResponse(200, { results: results(50, 60) }),
    ]);

    await flush();

    assert.equal(calls.length, 2);
    assert.equal(JSON.parse(/** @type {JsonInit} */ (calls[0].init).body).commands.length, 50);
    assert.equal(JSON.parse(/** @type {JsonInit} */ (calls[1].init).body).commands.length, 10);
    assert.equal((await outboxAll()).length, 0);
});

test("flush: bricht nach fehlgeschlagenem Batch ab (kein zweiter Request)", async () => {
    for (let i = 0; i < 60; i++) {
        await outboxPut(command(`cmd-${String(i).padStart(2, "0")}`));
    }
    const calls = installFetch([jsonResponse(500, {})]);

    await flush();

    assert.equal(calls.length, 1);
    assert.equal((await outboxAll()).length, 60);
});

/* ------------------------------------------------------------------ */
/* uploadPhotos: Nachreich-Semantik (W4.1)                             */
/* ------------------------------------------------------------------ */

test("uploadPhotos: ok und 410 räumen das Foto, 409 lässt es liegen", async () => {
    await storePut("photos", { client_uuid: "a", field: "f1", blob: {} });
    await storePut("photos", { client_uuid: "a", field: "f2", blob: {} });
    await storePut("photos", { client_uuid: "a", field: "f3", blob: {} });
    installFetch([
        jsonResponse(200, {}), // f1 → angewendet
        jsonResponse(409, {}), // f2 → Befehl noch nicht da: behalten
        jsonResponse(410, {}), // f3 → Abgabe weg: verwerfen
    ]);

    await uploadPhotos("a");

    assert.deepEqual(
        db.rows("photos").map((p) => p.field),
        ["f2"],
    );
});

test("uploadPhotos: dauerhafte Ablehnung (413) verwirft statt endlos zu wiederholen", async () => {
    await storePut("photos", { client_uuid: "a", field: "f1", blob: {} });
    installFetch([jsonResponse(413, {})]);

    await uploadPhotos("a");

    assert.equal(db.rows("photos").length, 0);
});

test("uploadPhotos: Netzfehler lässt die restliche Queue stehen", async () => {
    await storePut("photos", { client_uuid: "a", field: "f1", blob: {} });
    await storePut("photos", { client_uuid: "a", field: "f2", blob: {} });
    installFetch([new TypeError("Failed to fetch")]);

    await uploadPhotos("a");

    assert.equal(db.rows("photos").length, 2);
});

/* ------------------------------------------------------------------ */
/* updateBadge                                                         */
/* ------------------------------------------------------------------ */

test("updateBadge: zeigt offene Befehle mit Zähler", async () => {
    const badge = makeBadge();
    installDocument({ badge });
    await outboxPut(command("a"));

    await updateBadge();

    assert.equal(badge.hidden, false);
    assert.equal(badge.countEl.textContent, "1");
    assert.equal(badge.dataset.syncOffline, "0");
    assert.equal(badge.dataset.syncRejected, "0");
    assert.equal(badge.dataset.syncConflicts, "0");
});

test("updateBadge: offline sichtbar auch ohne offene Befehle", async () => {
    const badge = makeBadge();
    installDocument({ badge });
    fakeNavigator.onLine = false;

    await updateBadge();

    assert.equal(badge.hidden, false);
    assert.equal(badge.dataset.syncOffline, "1");
});

test("updateBadge: leer und online → versteckt", async () => {
    const badge = makeBadge();
    installDocument({ badge });

    await updateBadge();

    assert.equal(badge.hidden, true);
});

/* ------------------------------------------------------------------ */
/* Kurse offline lesen (Feature 149, MVP-748)                          */
/* ------------------------------------------------------------------ */

test("courseStore legt das Bündel ab und courseGet liest es zurück", async () => {
    globalThis.fetch = async () =>
        jsonResponse(200, { course: { title: "Brandschutz" }, units: [] });

    await courseStore("enr1", "/meine-schulungen/enr1/offline");
    const stored = await courseGet("enr1");

    assert.equal(stored.enrollment, "enr1");
    assert.equal(stored.course.title, "Brandschutz");
});

test("courseDelete entfernt den Kurs wieder", async () => {
    globalThis.fetch = async () => jsonResponse(200, { units: [] });

    await courseStore("enr1", "/x");
    await courseDelete("enr1");

    assert.equal(await courseGet("enr1"), undefined);
});

test("Abmelden löscht auch die offline gespeicherten Kurse", async () => {
    globalThis.fetch = async () => jsonResponse(200, { units: [] });

    await courseStore("enr1", "/x");
    await clearAll();

    // Der Stoff darf auf einem geteilten Gerät nicht zurückbleiben.
    assert.equal(await courseGet("enr1"), undefined);
});

test("courseStore wirft bei Fehlerantwort und legt nichts ab", async () => {
    globalThis.fetch = async () => jsonResponse(500, {});

    await assert.rejects(() => courseStore("enr1", "/x"));
    assert.equal(await courseGet("enr1"), undefined);
});

/* ------------------------------------------------------------------ */
/* Kontobindung der Outbox (Sicherheitsaudit 2026-09-17, storage-1)    */
/* ------------------------------------------------------------------ */

test("flush: Befehle eines anderen Kontos werden nicht gesendet", async () => {
    installDocument({ owner: "ich" });
    await outboxPut(command("eigen", { owner: "ich" }));
    await outboxPut(command("fremd", { owner: "jemand-anders" }));

    const calls = installFetch([jsonResponse(200, { results: [] })]);
    await flush();

    assert.equal(calls.length, 1);
    /** @type {SyncEntry[]} */
    const gesendet = JSON.parse(/** @type {JsonInit} */ (calls[0].init).body).commands;
    assert.deepEqual(
        gesendet.map((c) => c.client_uuid),
        ["eigen"],
    );
    // Der fremde Befehl bleibt liegen, wird aber nie übertragen.
    assert.equal((await outboxAll()).length, 2);
});

test("Kontowechsel auf dem Gerät leert die lokale Ablage", async () => {
    const store = new Map();
    globalThis.window.localStorage = /** @type {Storage} */ (/** @type {Pick<Storage, "getItem" | "setItem">} */ ({
        getItem: (k) => (store.has(k) ? store.get(k) : null),
        setItem: (k, v) => store.set(k, String(v)),
    }));

    installDocument({ owner: "person-a" });
    await outboxPut(command("a", { owner: "person-a" }));
    await enforceOwner();
    assert.equal((await outboxAll()).length, 1);

    installDocument({ owner: "person-b" });
    assert.equal(currentOwner(), "person-b");
    await enforceOwner();

    assert.equal((await outboxAll()).length, 0);
});

test("Abmelde-Erkennung übersteht ein Formularfeld namens action", () => {
    const { isLogoutForm } = __testables;
    // name="action" überdeckt form.action mit dem Feld — nur das Attribut zählt.
    const clobbered = { action: { tagName: "SELECT" }, getAttribute: () => "/inventory/scan" };
    assert.equal(isLogoutForm(clobbered), false);
    assert.equal(isLogoutForm({ getAttribute: () => "https://app.example.test/logout" }), true);
    assert.equal(isLogoutForm({ getAttribute: () => null }), false);
});

/* ------------------------------------------------------------------ */
/* Projektzeit, Material und Stempelkorrektur offline (MVP-1593–1595)  */
/* ------------------------------------------------------------------ */

test("buildPayload: time.entry nimmt die Felder der Eingabeleiste, Tags als Liste, kein Token", () => {
    /** @type {FakeForm} */
    const form = {
        dataset: {},
        querySelector: () => null,
        _entries: [
            ["_token", "geheim"],
            ["project_id", "prj1"],
            ["date", "2030-01-15"],
            ["minutes", "90"],
            ["description", "Wartung"],
            ["task_id", ""],
            ["tag_ids[]", "t1"],
            ["tag_ids[]", "t2"],
        ],
    };
    assert.deepEqual(buildPayload("time.entry", form), {
        project_id: "prj1",
        date: "2030-01-15",
        minutes: "90",
        description: "Wartung",
        tag_ids: ["t1", "t2"],
    });
});

test("buildPayload: time.entry im Timer-Modus (ohne Zeitangabe) wird nicht abgefangen", () => {
    /** @type {FakeForm} */
    const form = { dataset: {}, querySelector: () => null, _entries: [["project_id", "prj1"], ["description", "läuft"]] };
    assert.equal(buildPayload("time.entry", form), null);
});

test("buildPayload: time.entry mit Von/Bis braucht keine Dauer", () => {
    /** @type {FakeForm} */
    const form = {
        dataset: {},
        querySelector: () => null,
        _entries: [["project_id", "prj1"], ["date", "2030-01-15"], ["start_time", "08:00"], ["end_time", "09:30"], ["break_minutes", "15"]],
    };
    assert.deepEqual(buildPayload("time.entry", form), {
        project_id: "prj1", date: "2030-01-15", start_time: "08:00", end_time: "09:30", break_minutes: "15",
    });
});

test("buildPayload: material.usage nimmt Projekt, Tag, Material, Menge und Einheit", () => {
    /** @type {FakeForm} */
    const form = {
        dataset: {},
        querySelector: () => null,
        _entries: [["project_id", "prj1"], ["date", "2030-01-15"], ["material_id", ""], ["description", "Dübel"], ["quantity", "8"], ["unit", "Stk."], ["fremd", "x"]],
    };
    assert.deepEqual(buildPayload("material.usage", form), {
        project_id: "prj1", date: "2030-01-15", description: "Dübel", quantity: "8", unit: "Stk.",
    });
});

test("buildPayload: material.usage nimmt Variante und „Negativen Bestand zulassen“ mit (MVP-1690/1691)", () => {
    /** @type {FakeForm} */
    const form = {
        dataset: {},
        querySelector: () => null,
        _entries: [["project_id", "prj1"], ["date", "2030-01-15"], ["material_id", "mat1"], ["article_variant_id", "var1"], ["description", "Dose"], ["quantity", "2"], ["unit", "Stk."], ["allow_negative", "0"], ["allow_negative", "1"]],
    };
    assert.deepEqual(buildPayload("material.usage", form), {
        project_id: "prj1", date: "2030-01-15", material_id: "mat1", article_variant_id: "var1", description: "Dose", quantity: "2", unit: "Stk.", allow_negative: "1",
    });
});

test("offersNegativeStock: nur Fehlbestand beim Materialverbrauch, nur mit Recht, nur mit eigener Fassung (MVP-1691)", () => {
    /** @type {SyncEntry} */
    const shortage = { client_uuid: "k1", type: "material.usage", payload: { quantity: "8" }, server: { field: "quantity", stock: "zu wenig", shortage: true } };
    assert.equal(offersNegativeStock(shortage, true), true);
    assert.equal(offersNegativeStock(shortage, false), false);
    assert.equal(offersNegativeStock({ ...shortage, server: { field: "unit", stock: "Einheit" } }, true), false);
    assert.equal(offersNegativeStock({ ...shortage, remote: true }, true), false);
    assert.equal(offersNegativeStock({ ...shortage, payload: null }, true), false);
    assert.equal(offersNegativeStock({ ...shortage, type: "time.entry" }, true), false);
});

test("serverStateText: beschriftet und lässt interne Schlüssel aus", () => {
    assert.equal(
        serverStateText({ field: "quantity", stock: "Nur 5 Stk verfügbar.", shortage: true }, { stock: "Lager" }),
        "Lager: Nur 5 Stk verfügbar.",
    );
    assert.equal(serverStateText({ missing: "Menge" }, { missing: "Es fehlt" }), "Es fehlt: Menge");
});

test("buildPayload: attendance.correct trägt Stempelung und gezeigten Stand mit", () => {
    /** @type {FakeForm} */
    const form = {
        dataset: { syncPayloadAttendance: "att1", syncPayloadBaseVersion: "v1" },
        querySelector: () => null,
        _entries: [["base_version", "v1"], ["started_at", "2030-01-16T07:30"], ["ended_at", "2030-01-16T16:00"], ["break_minutes", ""], ["reason", "Vergessen auszustempeln, kein Empfang."]],
    };
    assert.deepEqual(buildPayload("attendance.correct", form), {
        attendance: "att1",
        base_version: "v1",
        started_at: "2030-01-16T07:30",
        ended_at: "2030-01-16T16:00",
        reason: "Vergessen auszustempeln, kein Empfang.",
    });
});

test("resolveConflict: meldet die Entscheidung und räumt erst danach", async () => {
    await storePut("conflicts", { client_uuid: "k1", type: "time.entry", payload: { minutes: "30" } });
    const calls = installFetch([jsonResponse(200, { resolved: true })]);

    assert.equal(await resolveConflict("https://app.test/resolve", "k1", "discarded"), true);

    assert.equal(calls.length, 1);
    assert.deepEqual(JSON.parse(/** @type {JsonInit} */ (calls[0].init).body), { client_uuid: "k1", resolution: "discarded" });
    assert.equal((await storeAll("conflicts")).length, 0);
});

test("resolveConflict: ohne Bestätigung bleibt der Konflikt, 404 räumt trotzdem", async () => {
    await storePut("conflicts", { client_uuid: "k1", type: "time.entry" });
    installFetch([jsonResponse(500, {})]);
    assert.equal(await resolveConflict("https://app.test/resolve", "k1", "server"), false);
    assert.equal((await storeAll("conflicts")).length, 1);

    installFetch([new Error("offline")]);
    assert.equal(await resolveConflict("https://app.test/resolve", "k1", "server"), false);
    assert.equal((await storeAll("conflicts")).length, 1);

    installFetch([jsonResponse(404, { resolved: false })]);
    assert.equal(await resolveConflict("https://app.test/resolve", "k1", "server"), true);
    assert.equal((await storeAll("conflicts")).length, 0);
});

test("resendConflict: neuer Befehl in der Outbox, Konflikt als erneut gesendet gemeldet", async () => {
    /** @type {SyncEntry} */
    const item = { client_uuid: "k1", type: "attendance.correct", payload: { attendance: "a1", base_version: "alt" }, captured_at: "2030-01-16T12:00:00Z", current_version: "neu" };
    await storePut("conflicts", item);
    // Meldung ok, danach der Flush ohne Ergebnisse — der Befehl bleibt ausstehend.
    const calls = installFetch([jsonResponse(200, { resolved: true }), jsonResponse(200, { results: [] })]);

    assert.equal(await resendConflict("https://app.test/resolve", item, { attendance: "a1", base_version: "neu" }, true), true);

    const outbox = await outboxAll();
    assert.equal(outbox.length, 1);
    assert.equal(outbox[0].type, "attendance.correct");
    assert.deepEqual(outbox[0].payload, { attendance: "a1", base_version: "neu" });
    assert.equal(outbox[0].captured_at, "2030-01-16T12:00:00Z");
    const resolve = JSON.parse(/** @type {JsonInit} */ (calls[0].init).body);
    assert.equal(resolve.resolution, "resent");
    assert.equal(resolve.resent_client_uuid, outbox[0].client_uuid);
    assert.equal(resolve.edited, true);
    assert.equal((await storeAll("conflicts")).length, 0);
});

test("resendConflict: scheitert die Meldung, verschwindet der neue Befehl wieder", async () => {
    /** @type {SyncEntry} */
    const item = { client_uuid: "k1", type: "time.entry", payload: { minutes: "30" } };
    await storePut("conflicts", item);
    installFetch([jsonResponse(503, {})]);

    assert.equal(await resendConflict("https://app.test/resolve", item, { minutes: "45" }, true), false);

    assert.equal((await outboxAll()).length, 0);
    assert.equal((await storeAll("conflicts")).length, 1);
});

test("editorValue: Zeitstempel mit Zone wird zur Wanduhrzeit des Eingabefelds", () => {
    const d = new Date("2030-01-16T07:30:00Z");
    const pad = (/** @type {number} */ n) => String(n).padStart(2, "0");
    const local = `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
    assert.equal(editorValue("started_at", "2030-01-16T07:30:00Z"), local);
    assert.equal(editorValue("started_at", "2030-01-16T07:30"), "2030-01-16T07:30");
    assert.equal(editorValue("minutes", 45), "45");
    assert.equal(editorValue("reason", null), "");
});
