// Ideenlandkarten-Canvas (Feature 054, MVP-136): Mind-Elixir-Mindmap als
// Canvas-Ansicht. Bewusst isoliert von der handgebauten Gliederung
// (idea-editor.js), die die barrierefreie zweite Sicht bleibt. **Die DB ist die
// Wahrheit:** der Canvas hydratisiert aus dem Server-Baum und speichert die
// GANZE Karte über den Sync-Endpunkt (karten-weite lock_version → 409 statt
// stillem Überschreiben). Knoten-Identität läuft über die Sqid (als Mind-Elixir-
// `id`); neue Knoten tragen die generierte Mind-Elixir-id als client_id, deren
// Sqid der Server zurückliefert.
// Mind Elixir wird dynamisch importiert (Code-Splitting): das Paket landet in
// einem eigenen Vite-Chunk und lädt erst beim Öffnen des Canvas, nicht im
// Haupt-Bundle aller Seiten. Den Bildexport rechnet eine zweite, ebenfalls erst
// beim Klick geladene Bibliothek aus den Kartendaten (lib/idea-image.js).
//
// Sicht-Synchronisation ohne F5: nach erfolgreichem Sync meldet der Canvas
// "idea-map-synced" (die Gliederung lädt den Serverbaum nach); umgekehrt setzt
// "idea-outline-changed" aus der Gliederung den Canvas auf stale — beim
// nächsten Anzeigen holt er den Serverbaum neu statt den Mount-Stand zu zeigen.

import { getJson, postJson } from "./lib/http.js";
import { escHtml } from "./lib/html.js";
import { rgbOf, svgToPng } from "./lib/idea-image.js";

const DEBOUNCE_MS = 1200;

/** @typedef {import("./idea-editor.js").IdeaMapConfig} IdeaMapConfig */
/** @typedef {import("./idea-editor.js").IdeaNode} IdeaNode */
/** @typedef {import("mind-elixir").default} MindElixirInstance */
/** @typedef {typeof import("mind-elixir").default} MindElixirClass */
/** @typedef {import("mind-elixir").MindElixirData} MindElixirData */
/** @typedef {import("mind-elixir").NodeObj} NodeObj */

/** @typedef {{color: string, status: string | null}} IdeaNodeMeta Knoten-`metadata`, die hydrate() setzt */

/**
 * Sync-Baum für IdeaMapSyncService: bekannte Knoten mit `sqid`, neue mit `client_id`.
 * @typedef {Object} CanonicalNode
 * @property {string} [sqid]
 * @property {string} [client_id]
 * @property {string} title
 * @property {string | null} note
 * @property {string} color
 * @property {string | null} node_status
 * @property {CanonicalNode[]} children
 */

/**
 * Was der Server von der Karte speichert (Zuklappen, Blickwinkel und Farben gehören nicht dazu).
 * @typedef {Object} IdeaMapContent
 * @property {CanonicalNode} tree
 * @property {Array<{from: string, to: string, label: string | null}>} links
 * @property {Array<{parent: string, start: number, end: number, label: string | null}>} summaries
 */

/**
 * Antwort von IdeaNodeController::sync (200: lock_version + created, sonst message/errors).
 * @typedef {Object} IdeaSyncResponse
 * @property {number} lock_version
 * @property {Record<string, string>} [created] client_id → Sqid
 * @property {string} [message]
 * @property {Record<string, string[]>} [errors]
 */

/** @param {import("alpinejs").Alpine} Alpine */
export function registerIdeaCanvas(Alpine) {
    Alpine.data("ideaCanvas", (/** @type {string} */ configElId) => ({
        cfg: /** @type {IdeaMapConfig} */ ({}),
        /** @type {MindElixirInstance | null} */
        me: null, // Mind-Elixir-Instanz; gelesen wird sie über mind()
        /** @type {MindElixirClass | null} */
        ME: null, // Mind-Elixir-Konstruktor (dynamisch geladen)
        lockVersion: 1,
        /** @type {Set<string>} */
        knownSqids: new Set(), // ids, die bereits echte Sqids sind (bestehende Knoten)
        /** @type {Record<string, string>} */
        idMap: {}, // Mind-Elixir-id (neu) → vom Server vergebene Sqid
        savedContent: "", // zuletzt gespeicherter Inhalt als JSON
        /** @type {number | undefined} */
        saveTimer: undefined,
        busy: false,
        /** @type {string | null} */
        error: null,
        conflict: false,
        mounted: false,
        stale: false, // Gliederung hat den Serverstand geändert → vor Anzeige neu laden

        init() {
            const el = document.getElementById(configElId);
            this.cfg = JSON.parse(el?.textContent || "{}");
            this.lockVersion = this.cfg.map?.lock_version || 1;
            // Lazy-Mount, sobald der Canvas-Tab sichtbar wird (vorher hat der
            // Container keine Maße): primär über das Fenster-Event aus dem
            // umschließenden ideaEditor, zusätzlich abgesichert per x-effect
            // im Blade. mount() ist idempotent.
            window.addEventListener("idea-canvas-show", () => this.show());
            // Gliederungs-Änderungen invalidieren den Canvas-Stand (auch vor
            // dem Erst-Mount: dann ist das eingebettete cfg bereits veraltet).
            window.addEventListener("idea-outline-changed", () => {
                this.stale = true;
            });
            // Bei Fenster-Resize die Resthöhe neu berechnen und die Karte
            // zentrieren (Mind Elixir rendert in den Container).
            window.addEventListener("resize", () => {
                if (!this.mounted) return;
                this.fitHeight();
                this.mind()?.toCenter();
            });
        },

        // Alpine reicht `this.me` nur als Proxy heraus. Mind Elixir vergleicht seine
        // Knoten aber auf Identität und bekommt deshalb immer die Instanz selbst.
        /** @returns {MindElixirInstance | null} */
        mind() {
            return /** @type {MindElixirInstance | null} */ (Alpine.raw(this.me));
        },

        // Wird bei jedem Wechsel auf den Canvas-Tab aufgerufen: mountet einmalig
        // und passt die Höhe an den aktuell verfügbaren Platz an. Hat die
        // Gliederung zwischenzeitlich gespeichert, kommt vorher der frische
        // Serverbaum (statt des Mount-/Seitenlade-Stands).
        async show() {
            if (this.stale) {
                this.stale = false;
                if (this.mounted) {
                    await this.refresh();
                } else {
                    await this.refetchTree(); // frisches cfg VOR dem Erst-Mount
                }
            }
            await this.mount();
            this.$nextTick(() => {
                this.fitHeight();
                this.mind()?.toCenter();
            });
        },

        // Füllt den Restplatz, OHNE Scroll zu erzeugen. Wichtig: auf Desktop ist
        // NICHT das Dokument der Scroll-Container, sondern `main.wd-surface`
        // (feste Höhe, overflow:auto) — deshalb gegen dessen Unterkante messen.
        // Untere Grenze = das Näherliegende von main-Unterkante und Viewport
        // (mobil scrollt das Dokument, da hat `main` Höhe auto). Anschließend
        // einen Rest-Überhang im tatsächlich scrollenden Container abziehen
        // (Karten-/main-Padding unter dem Canvas). Untergrenze 24rem (Smartphone).
        fitHeight() {
            const host = this.$refs.meHost;
            if (!host || host.offsetParent === null) return; // nur wenn sichtbar
            const scroller = host.closest("main") || document.documentElement;
            const sRect = scroller.getBoundingClientRect();
            const hostTop = host.getBoundingClientRect().top;
            const GAP = 40; // kleiner Sicherheitsabstand, damit kein Rest-Scroll bleibt
            const bottom = Math.min(
                window.innerHeight,
                sRect.top + scroller.clientHeight,
            );
            const h = Math.max(384, Math.round(bottom - hostTop - GAP));
            host.style.height = h + "px";
            // scrollHeight-Lesen erzwingt Reflow → Messung ist aktuell.
            const overflow = Math.max(
                scroller.scrollHeight - scroller.clientHeight,
                document.documentElement.scrollHeight -
                    document.documentElement.clientHeight,
            );
            if (overflow > 0) {
                host.style.height = Math.max(384, h - overflow - GAP) + "px";
            }
        },

        async mount() {
            if (this.mounted) return;
            this.mounted = true;

            const [{ default: MindElixir }, , i18n] = await Promise.all([
                import("mind-elixir"),
                import("mind-elixir/style"),
                import("mind-elixir/i18n"),
            ]);
            this.ME = MindElixir;

            // Kontextmenü in der App-Sprache: Mind Elixir bringt Sprachpakete
            // mit (de/fr/it/es/…); Auswahl über das <html lang>-Attribut,
            // Fallback Englisch.
            const lang = (document.documentElement.lang || "en")
                .slice(0, 2)
                .toLowerCase();
            const locale =
                /** @type {Record<string, import("mind-elixir/i18n").LangPack | undefined>} */ (i18n)[lang] || i18n.en;

            this.fitHeight(); // Container-Höhe VOR init setzen, damit ME korrekt layoutet
            const host = /** @type {HTMLElement} */ (
                this.$refs.meHost.querySelector("[data-idea-canvas]")
            );
            const mind = new MindElixir({
                el: host,
                direction: MindElixir.SIDE,
                editable: !!this.cfg.can_update, // gilt auch für das Ziehen von Knoten
                contextMenu: this.cfg.can_update
                    ? { focus: true, link: true, locale }
                    : false,
                toolBar: true,
                keypress: !!this.cfg.can_update,
                allowUndo: true, // Undo/Redo aus der Bibliothek
                newTopicName: this.cfg.labels?.new_node || undefined,
                // Mind Elixir setzt mit diesem Hook alle Beschriftungen per innerHTML;
                // er macht sie zu Text.
                markdown: (text) => String(escHtml(text ?? "")),
                // Von Anfang an, sonst zeichnet Mind Elixir die Äste in eigenen Farben.
                theme: this.theme(),
            });
            this.me = mind;
            await mind.init(this.hydrate());
            this.savedContent = JSON.stringify(this.content(mind.getData()));

            if (this.cfg.can_update) {
                // Jede Änderung stößt einen gedrosselten Whole-Map-Sync an. Rückgängig
                // und Wiederholen melden sich nur über "refresh".
                mind.bus.addListener("operation", () => this.scheduleSave());
                mind.bus.addListener("refresh", () => this.scheduleSave());
            }

            // Dem Hell-/Dunkel-Umschalter der App folgen.
            new MutationObserver(() => mind.changeTheme(this.theme())).observe(
                document.documentElement,
                { attributes: true, attributeFilter: ["data-theme"] },
            );
        },

        // ── Hydrate: Server-Baum → Mind-Elixir-Daten ────────────────────
        /** @returns {MindElixirData} */
        hydrate() {
            const nodes = this.cfg.nodes || [];
            /** @type {Record<string, IdeaNode[]>} */
            const byParent = {};
            /** @type {IdeaNode | null} */
            let root = null;
            nodes.forEach((n) => {
                this.knownSqids.add(n.sqid);
                if (n.is_root) root = n;
                (byParent[n.parent || "__root__"] ||= []).push(n);
            });

            /**
             * @param {IdeaNode} n
             * @returns {import("mind-elixir").NodeObj<IdeaNodeMeta>}
             */
            const build = (n) => ({
                topic: n.title || "—",
                id: n.sqid,
                note: n.note || undefined,
                metadata: {
                    color: n.color || "default",
                    status: n.node_status || null,
                },
                style: this.colorStyle(n.color),
                children: (byParent[n.sqid] || [])
                    .sort((a, b) => a.sort_order - b.sort_order)
                    .map(build),
            });

            const rootObj = root
                ? build(root)
                : { topic: this.cfg.map?.title || "Idee", id: "root" };
            return {
                nodeData: rootObj,
                arrows: this.hydrateArrows(),
                summaries: this.hydrateSummaries(),
                // hydrate() läuft erst nach dem Laden in mount().
                direction: /** @type {MindElixirClass} */ (this.ME).SIDE,
            };
        },

        // Querverbindungen (MVP-137) → Mind-Elixir-`arrows`. from/to sind
        // Knoten-Sqids (= Mind-Elixir-`id`).
        hydrateArrows() {
            return (this.cfg.links || []).map((l) => ({
                id: `${l.from}-${l.to}`,
                from: l.from,
                to: l.to,
                label: l.label || "",
            }));
        },

        // Boundaries (MVP-137) → Mind-Elixir-`summaries`. parent ist ein
        // Knoten-Sqid; start/end sind Kinder-Indizes.
        hydrateSummaries() {
            return (this.cfg.summaries || []).map((s) => ({
                id: `${s.parent}-${s.start}-${s.end}`,
                parent: s.parent,
                start: s.start,
                end: s.end,
                label: s.label || "",
            }));
        },

        // Server-Identifikator für einen Mind-Elixir-Knoten: Sqid (bestehend)
        // oder die Mind-Elixir-id (neu, = client_id). Der Sync-Endpunkt löst
        // beides über dieselbe refToId-Tabelle auf.
        /** @param {string} meId */
        nodeRef(meId) {
            const realId = this.idMap[meId] || meId;
            return this.knownSqids.has(realId) ? realId : meId;
        },

        /** @param {string} color */
        colorStyle(color) {
            if (!color || color === "default") return undefined;
            const bg = this.cssColor(`bg-${color}`);
            return bg
                ? {
                      background: bg,
                      color:
                          this.cssColor(`text-${color}-content`) || undefined,
                  }
                : undefined;
        },

        // Liest die konkrete Farbe einer DaisyUI-Utility-Klasse über eine
        // unsichtbare Sonde (robust über DaisyUI-Versionen/Theme hinweg), als
        // rgb(): DaisyUI rechnet in oklch(), das der Bildexport nicht versteht.
        /**
         * @param {string} utility
         * @returns {string | null}
         */
        cssColor(utility) {
            const probe = document.createElement("span");
            probe.className = utility;
            probe.style.cssText =
                "position:absolute;visibility:hidden;pointer-events:none";
            document.body.appendChild(probe);
            const cs = getComputedStyle(probe);
            const value = utility.startsWith("text-")
                ? cs.color
                : cs.backgroundColor;
            const visible = value && value !== "rgba(0, 0, 0, 0)";
            const rgb = visible ? rgbOf(probe, value) : null;
            probe.remove();
            return rgb;
        },

        // ── Theming-Bridge: DaisyUI → Mind-Elixir-Theme ─────────────────
        /** @returns {import("mind-elixir").Theme} */
        theme() {
            const base100 = this.cssColor("bg-base-100");
            const base200 = this.cssColor("bg-base-200");
            const baseContent = this.cssColor("text-base-content");
            const primary = this.cssColor("bg-primary");
            const primaryContent = this.cssColor("text-primary-content");
            const accent = this.cssColor("bg-accent") || primary;

            // cssColor() kann null liefern; das geht unverändert an Mind Elixir.
            return /** @type {import("mind-elixir").Theme} */ ({
                name: "workdiary",
                type: document.documentElement.dataset.scheme === "dark" ? "dark" : "light",
                palette: [
                    primary,
                    accent,
                    this.cssColor("bg-success"),
                    this.cssColor("bg-warning"),
                    this.cssColor("bg-info"),
                    this.cssColor("bg-error"),
                ].filter(Boolean),
                cssVar: {
                    "--main-color": baseContent,
                    "--main-bgcolor": base100,
                    "--color": baseContent,
                    "--bgcolor": base200,
                    "--selected": primary,
                    "--accent-color": accent,
                    "--root-color": primaryContent,
                    "--root-bgcolor": primary,
                    "--root-border-color": primary,
                },
            });
        },

        // ── Sync: Mind-Elixir-Daten → Server ────────────────────────────
        scheduleSave() {
            clearTimeout(this.saveTimer);
            this.saveTimer = setTimeout(() => this.save(), DEBOUNCE_MS);
        },

        async save() {
            const mind = this.mind();
            if (!mind) return;
            if (this.busy) {
                this.scheduleSave(); // Änderung während des laufenden Speicherns
                return;
            }
            const data = mind.getData();
            const content = this.content(data);
            // Zuklappen, Fokus oder ein geöffnetes Textfeld ändern keinen Inhalt. Ein
            // Speichern würde nur die Kartenversion hochzählen und andere aussperren.
            if (JSON.stringify(content) === this.savedContent) return;

            this.busy = true;
            this.error = null;
            try {
                const res = await postJson(this.cfg.urls.sync, {
                    lock_version: this.lockVersion,
                    ...content,
                });
                const json = /** @type {IdeaSyncResponse} */ (res.data ?? {});
                if (res.status === 409) {
                    this.conflict = true;
                    return;
                }
                if (!res.ok) {
                    this.error =
                        (json.errors && Object.values(json.errors)[0]?.[0]) ||
                        json.message ||
                        `HTTP ${res.status}`;
                    return;
                }
                this.lockVersion = json.lock_version;
                // Neue Knoten: client_id (Mind-Elixir-id) → vergebene Sqid merken.
                Object.entries(json.created || {}).forEach(
                    ([clientId, sqid]) => {
                        this.idMap[clientId] = sqid;
                        this.knownSqids.add(sqid);
                    },
                );
                this.savedContent = JSON.stringify(this.content(data));
                // Gliederung nachziehen (kein F5 nötig): sie lädt den
                // Serverbaum sofort bzw. beim nächsten Tab-Wechsel.
                window.dispatchEvent(new CustomEvent("idea-map-synced"));
            } catch (e) {
                this.error = String(e);
            } finally {
                this.busy = false;
            }
        },

        // Querverbindungen und Klammern gehen immer mit (leeres Array = alle löschen).
        // Endpunkte über nodeRef, damit auch im selben Sync neu angelegte Knoten passen.
        /**
         * @param {MindElixirData} data
         * @returns {IdeaMapContent}
         */
        content(data) {
            return {
                tree: this.toCanonical(data.nodeData),
                links: (data.arrows || []).map((a) => ({
                    from: this.nodeRef(a.from),
                    to: this.nodeRef(a.to),
                    label: a.label || null,
                })),
                summaries: (data.summaries || []).map((s) => ({
                    parent: this.nodeRef(s.parent),
                    start: s.start,
                    end: s.end,
                    label: s.label || null,
                })),
            };
        },

        // Baut den kanonischen Sync-Baum. Bekannte Knoten → {sqid}, neue → {client_id}.
        /**
         * @param {NodeObj} node
         * @returns {CanonicalNode}
         */
        toCanonical(node) {
            const realId = this.idMap[node.id] || node.id;
            const isExisting = this.knownSqids.has(realId);
            // Im Canvas neu angelegte Knoten tragen keine metadata.
            const meta = /** @type {Partial<IdeaNodeMeta>} */ (node.metadata || {});
            return {
                ...(isExisting ? { sqid: realId } : { client_id: node.id }),
                title: node.topic || "—",
                note: node.note || null,
                color: meta.color || "default",
                node_status: meta.status || null,
                children: (node.children || []).map((c) => this.toCanonical(c)),
            };
        },

        // ── Export (MVP-138): clientseitig aus den Kartendaten ──
        // Gezeichnet wird, was zu sehen ist: zugeklappte Äste bleiben zu, in der
        // Fokusansicht nur der gewählte Ast.
        /** @param {"svg" | "png"} format */
        async exportImage(format) {
            const mind = this.mind();
            if (!mind) return;
            this.error = null;
            try {
                const { renderSvg } = await import("@erseco/mind-elixir-export-svg");
                const { svg, width, height } = await renderSvg({
                    ...mind.getData(),
                    nodeData: mind.nodeData,
                });
                const blob = format === "png"
                    ? await svgToPng(svg, width, height)
                    : new Blob([svg], { type: "image/svg+xml;charset=utf-8" });
                this.download(blob, this.exportName(format));
            } catch (e) {
                console.error(e);
                this.error = this.cfg.labels.export_failed;
            }
        },
        /** @param {string} ext */
        exportName(ext) {
            const base =
                (this.cfg.map?.title || "idea-map")
                    .replace(/[^\p{L}\p{N}_-]+/gu, "-")
                    .replace(/^-+|-+$/g, "")
                    .slice(0, 60) || "idea-map";
            return `${base}.${ext}`;
        },
        /**
         * @param {Blob} blob
         * @param {string} name
         */
        download(blob, name) {
            const url = URL.createObjectURL(blob);
            const a = document.createElement("a");
            a.href = url;
            a.download = name;
            document.body.appendChild(a);
            a.click();
            a.remove();
            URL.revokeObjectURL(url);
        },

        // Holt den aktuellen Serverbaum ins cfg (inkl. karten-weiter
        // lock_version) und setzt die Identitäts-Tabellen zurück — hydrate()
        // befüllt sie beim nächsten Aufbau neu.
        async refetchTree() {
            const res = /** @type {import("./lib/http.js").JsonResult<Pick<IdeaMapConfig, "nodes" | "links" | "summaries" | "map">> | null} */ (
                await getJson(this.cfg.urls.tree).catch(() => null)
            );
            const json = res?.ok ? res.data : null;
            if (!json) return false;
            this.cfg.nodes = json.nodes;
            this.cfg.links = json.links;
            this.cfg.summaries = json.summaries;
            this.cfg.map = json.map;
            this.lockVersion = json.map?.lock_version || 1;
            this.knownSqids = new Set();
            this.idMap = {};
            return true;
        },

        // Serverbaum neu laden und den gemounteten Canvas darauf umstellen.
        // clearHistory verhindert, dass Undo in den alten Stand zurückführt.
        async refresh() {
            if (!(await this.refetchTree())) return;
            const mind = this.mind();
            if (!mind) return;
            mind.refresh(this.hydrate());
            mind.clearHistory?.();
            this.savedContent = JSON.stringify(this.content(mind.getData()));
        },

        async reloadFromConflict() {
            this.conflict = false;
            await this.refresh();
            // Der fremde Stand gilt jetzt auch für die Gliederung.
            window.dispatchEvent(new CustomEvent("idea-map-synced"));
        },
    }));
}
