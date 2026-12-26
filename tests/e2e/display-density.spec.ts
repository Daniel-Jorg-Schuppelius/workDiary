/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : display-density.spec.ts
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

import { test, expect, type Page } from "@playwright/test";

/**
 * Darstellungsdichte (Feature 081, MVP-2080): „kompakt“ steht schon im
 * ausgelieferten HTML am <body> (kein Springen nach dem ersten Zeichnen) und
 * verkleinert die einheitliche Zeilenhöhe der Tabellen von 2.75rem auf
 * 2.25rem. Die Wahl wird am Ende zurückgesetzt — alle Specs teilen eine DB.
 */
async function saveDensity(page: Page, density: "normal" | "compact") {
    const profile = await (await page.request.get("/account/profile")).text();
    const name = profile.match(/name="name"[^>]*value="([^"]*)"/)?.[1] ?? profile.match(/value="([^"]*)"[^>]*name="name"/)?.[1];
    const email = profile.match(/name="email"[^>]*value="([^"]*)"/)?.[1] ?? profile.match(/value="([^"]*)"[^>]*name="email"/)?.[1];
    expect(name, "Name im Profil").toBeTruthy();
    expect(email, "E-Mail im Profil").toBeTruthy();
    const xsrf = (await page.context().cookies()).find((c) => c.name === "XSRF-TOKEN")?.value;
    expect(xsrf, "XSRF-TOKEN-Cookie").toBeTruthy();

    const response = await page.request.put("/account/profile", {
        headers: { "X-XSRF-TOKEN": decodeURIComponent(xsrf ?? "") },
        form: { name: decodeHtml(name ?? ""), email: decodeHtml(email ?? ""), "preferences[density]": density },
        maxRedirects: 0,
    });
    expect(response.status()).toBe(302);
}

function decodeHtml(value: string): string {
    return value.replace(/&amp;/g, "&").replace(/&quot;/g, '"').replace(/&#039;/g, "'").replace(/&lt;/g, "<").replace(/&gt;/g, ">");
}

async function headerRowHeight(page: Page): Promise<number> {
    await page.goto("/org/members");
    const cell = page.locator("table.table thead th:not([colspan])").first();
    await expect(cell).toBeVisible();

    return cell.evaluate((el) => el.getBoundingClientRect().height);
}

test("kompakt verkleinert die Zeilenhöhe und steht vor dem ersten Zeichnen am body", async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto("/dashboard");
    await saveDensity(page, "normal");
    try {
        const normal = await headerRowHeight(page);
        await expect(page.locator("body")).not.toHaveClass(/density-compact/);
        expect(normal).toBeGreaterThanOrEqual(43.5);

        await saveDensity(page, "compact");
        const html = await (await page.request.get("/org/members")).text();
        expect(html).toMatch(/<body class="[^"]*\bdensity-compact\b/);

        const compact = await headerRowHeight(page);
        await expect(page.locator("body")).toHaveClass(/density-compact/);
        expect(compact).toBeGreaterThanOrEqual(35.5);
        expect(compact).toBeLessThan(normal - 6);

        // Kartenpolster: p-4 (16px) wird kompakt zu 0.75rem.
        const cards = page.locator(".wd-card.p-4");
        if ((await cards.count()) > 0) {
            expect(await cards.first().evaluate((el) => getComputedStyle(el).paddingTop)).toBe("12px");
        }
    } finally {
        await saveDensity(page, "normal");
    }
});
