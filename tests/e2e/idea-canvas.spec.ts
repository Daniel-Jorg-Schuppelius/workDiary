/*
 * Created on   : Sat Dec 26 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : idea-canvas.spec.ts
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

/**
 * Canvas der Ideenkarten (Feature 054) mit Mind Elixir: Was die Bibliothek
 * meldet und zeichnet, sieht nur der Browser — Autospeichern, Zuklappen,
 * Rückgängig und der Bildexport hängen an ihren Ereignissen und Daten.
 */

import { test, expect, type Download, type Page, type Response } from "@playwright/test";
import { execFileSync } from "node:child_process";
import { readFileSync } from "node:fs";
import path from "node:path";
import { fileURLToPath } from "node:url";

// In WebKit gehen Anfragen über den Service Worker sonst an page.route vorbei.
test.use({ serviceWorkers: "block" });

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), "../..");

function tinker(code: string): string {
    return execFileSync("bash", ["scripts/artisan.sh", "tinker", `--execute=${code}`], {
        cwd: ROOT,
        env: { ...process.env, DB_DATABASE: path.join(ROOT, "database", "testing.sqlite-ui"), CACHE_STORE: "array", APP_INSTALLED: "true" },
        encoding: "utf8",
    });
}

/** Karte mit farbigem Zweig, Unterknoten, Querverbindung und Klammer. */
function seedMap(title: string): string {
    const out = tinker(`
        $user = \\App\\Models\\Platform\\User::where('email', 'test@example.com')->firstOrFail();
        app()->instance('currentOrganization', $user->organization);
        $nodes = app(\\App\\Services\\Ideas\\IdeaNodeService::class);
        $map = app(\\App\\Services\\Ideas\\IdeaMapService::class)->create($user->organization, $user, '${title}');
        $root = $map->rootNode()->firstOrFail();
        $a = $nodes->create($map, $root, 'Vertrieb & <Einkauf>');
        $a->forceFill(['color' => 'primary'])->save();
        $b = $nodes->create($map, $root, 'Büro größer denken');
        $c = $nodes->create($map, $a, 'Messe Köln');
        $d = $nodes->create($map, $a, 'Angebote');
        \\App\\Models\\Ideas\\IdeaNodeLink::create(['organization_id' => $user->organization_id, 'idea_map_id' => $map->id, 'source_node_id' => $b->id, 'target_node_id' => $c->id, 'label' => 'hängt zusammen', 'color' => 'default']);
        \\App\\Models\\Ideas\\IdeaNodeSummary::create(['organization_id' => $user->organization_id, 'idea_map_id' => $map->id, 'parent_node_id' => $a->id, 'start_index' => 0, 'end_index' => 1, 'label' => 'Quartal 1']);
        echo 'URL=' . route('ideas.show', $map, false) . '=';
    `);
    const url = out.match(/URL=([^=]+)=/)?.[1];
    if (!url) throw new Error(`Karte nicht angelegt:\n${out}`);
    return url;
}

async function shot(page: Page, name: string) {
    if (process.env.E2E_SHOTS) await page.screenshot({ path: path.join(process.env.E2E_SHOTS, `${name}.png`), fullPage: false });
}

const topic = (page: Page, text: string) => page.locator("[data-nodeid]").filter({ hasText: text });
const isSync = (r: Response) => r.request().method() === "POST" && r.url().endsWith("/sync");

async function openCanvas(page: Page, url: string) {
    await page.setViewportSize({ width: 1280, height: 900 });
    await page.goto(url);
    await page.getByRole("tab", { name: "Karte" }).click();
    await expect(page.locator("[data-nodeid]").first()).toBeVisible();
}

async function bytesOf(download: Download): Promise<Buffer> {
    return readFileSync(await download.path());
}

test("Zuklappen speichert nicht, Löschen und Rückgängig schon", async ({ page }) => {
    test.setTimeout(60_000);
    const errors: string[] = [];
    // Die ResizeObserver-Meldung ist in WebKit ein Hinweis, kein Fehler der Seite.
    page.on("pageerror", (e) => { if (!e.message.includes("ResizeObserver loop")) errors.push(String(e)); });
    const syncs: number[] = [];
    page.on("response", (r) => { if (isSync(r)) syncs.push(r.status()); });

    const url = seedMap("E2E Canvas");
    await openCanvas(page, url);
    await shot(page, "1-canvas");

    // Zuklappen ist nur eine Ansicht: Es darf die Kartenversion nicht hochzählen.
    const branch = topic(page, "Vertrieb");
    await branch.locator("xpath=following-sibling::*[1]").click();
    await expect(topic(page, "Messe Köln")).toHaveCount(0);
    await page.waitForTimeout(2_000);
    expect(syncs).toEqual([]);
    await branch.locator("xpath=following-sibling::*[1]").click();
    await expect(topic(page, "Messe Köln")).toBeVisible();

    await topic(page, "Büro größer denken").click();
    const removed = page.waitForResponse(isSync);
    await page.keyboard.press("Delete");
    await expect(topic(page, "Büro größer denken")).toHaveCount(0);
    expect((await removed).status()).toBe(200);

    // Der Server hat den Knoten schon gelöscht; Rückgängig holt ihn dort zurück.
    const restored = page.waitForResponse(isSync);
    await page.keyboard.press("Control+z");
    await expect(topic(page, "Büro größer denken")).toBeVisible();
    expect((await restored).status()).toBe(200);

    await openCanvas(page, url);
    await expect(topic(page, "Büro größer denken")).toBeVisible();
    await shot(page, "2-nach-rueckgaengig");
    expect(errors).toEqual([]);
});

test("Ein neuer Knoten übersteht Rückgängig und Wiederholen", async ({ page }) => {
    test.setTimeout(60_000);
    const url = seedMap("E2E Neu");
    await openCanvas(page, url);
    const synced = async (action: () => Promise<unknown>) => {
        const response = page.waitForResponse(isSync);
        await action();
        expect((await response).status()).toBe(200);
    };

    await topic(page, "Büro größer denken").click();
    await synced(async () => {
        await page.keyboard.press("Tab");
        await expect(page.locator("#input-box")).toBeFocused();
        await page.keyboard.type("Homeoffice");
        await page.keyboard.press("Enter");
        await expect(topic(page, "Homeoffice")).toBeVisible();
    });
    await synced(async () => {
        await page.keyboard.press("Control+z");
        await page.keyboard.press("Control+z");
        await expect(topic(page, "Homeoffice")).toHaveCount(0);
    });
    await synced(async () => {
        await page.keyboard.press("Control+y");
        await page.keyboard.press("Control+y");
        await expect(topic(page, "Homeoffice")).toBeVisible();
    });

    await openCanvas(page, url);
    await expect(topic(page, "Homeoffice")).toBeVisible();
});

test("Eine Änderung während des Speicherns geht nicht verloren", async ({ page }) => {
    test.setTimeout(60_000);
    const url = seedMap("E2E Langsam");
    await openCanvas(page, url);
    const syncs: number[] = [];
    page.on("response", (r) => { if (isSync(r)) syncs.push(r.status()); });
    let release = () => {};
    const held = new Promise<void>((resolve) => { release = resolve; });
    await page.route("**/sync", async (route) => {
        await held;
        await route.continue();
    });

    await topic(page, "Büro größer denken").click();
    const first = page.waitForRequest((r) => r.url().endsWith("/sync"));
    await page.keyboard.press("Delete");
    await first;
    await topic(page, "Vertrieb").click();
    await page.keyboard.press("Delete");
    await page.waitForTimeout(2_000); // die Speicherfrist läuft ab, solange das erste Speichern hängt
    expect(syncs).toEqual([]);
    release();
    await expect.poll(() => syncs).toEqual([200, 200]);

    await page.unroute("**/sync");
    await openCanvas(page, url);
    await expect(page.locator("[data-nodeid]")).toHaveCount(1);
});

test("SVG und PNG enthalten die ganze Karte in ihren Farben", async ({ page }) => {
    test.setTimeout(60_000);
    const external: string[] = [];
    await openCanvas(page, seedMap("E2E Export"));
    page.on("request", (r) => {
        const target = new URL(r.url());
        if (target.protocol.startsWith("http") && target.host !== new URL(page.url()).host) external.push(r.url());
    });

    const svgDownload = page.waitForEvent("download");
    await page.getByRole("button", { name: "SVG" }).click();
    const svgFile = await svgDownload;
    expect(svgFile.suggestedFilename()).toBe("E2E-Export.svg");
    const svg = (await bytesOf(svgFile)).toString("utf8");
    for (const text of ["E2E Export", "Vertrieb &amp; &lt;Einkauf>", "Büro größer denken", "Messe Köln", "hängt zusammen", "Quartal 1"]) {
        expect(svg.replaceAll("&gt;", ">").replace(/<\/?tspan[^>]*>/g, "")).toContain(text);
    }
    expect(svg).not.toContain("foreignObject");

    const pngDownload = page.waitForEvent("download");
    await page.getByRole("button", { name: "PNG" }).click();
    const pngFile = await pngDownload;
    expect(pngFile.suggestedFilename()).toBe("E2E-Export.png");
    const png = await bytesOf(pngFile);
    expect(png.subarray(0, 8).toString("hex")).toBe("89504e470d0a1a0a");
    expect(png.readUInt32BE(16)).toBeGreaterThan(600);

    // Die gezeichnete Wurzel trägt die Themenfarbe, nicht den Ersatz der Bibliothek.
    const rootColor = await page.locator("[data-nodeid]").first().evaluate((el) => {
        const canvas = document.createElement("canvas");
        canvas.width = canvas.height = 1;
        const ctx = canvas.getContext("2d")!;
        ctx.fillStyle = getComputedStyle(el).backgroundColor;
        ctx.fillRect(0, 0, 1, 1);
        return "#" + [...ctx.getImageData(0, 0, 1, 1).data].slice(0, 3).map((v) => v.toString(16).padStart(2, "0")).join("");
    });
    expect(svg).toContain(rootColor);
    expect(external).toEqual([]);

    // Umschalten auf dunkel färbt die offene Karte und den nächsten Export mit um.
    await page.evaluate(() => {
        document.documentElement.setAttribute("data-scheme", "dark");
        document.documentElement.setAttribute("data-theme", "corporate-dark");
    });
    const darkDownload = page.waitForEvent("download");
    await page.getByRole("button", { name: "SVG" }).click();
    const background = (text: string) => text.match(/<rect [^>]*fill="(#[0-9a-f]{6})"/)?.[1];
    const dark = (await bytesOf(await darkDownload)).toString("utf8");
    expect(background(dark)).toBeTruthy();
    expect(background(dark)).not.toBe(background(svg));
    await shot(page, "3-dunkel");

    if (process.env.E2E_SHOTS) {
        await svgFile.saveAs(path.join(process.env.E2E_SHOTS, "export.svg"));
        await pngFile.saveAs(path.join(process.env.E2E_SHOTS, "export.png"));
    }
});
