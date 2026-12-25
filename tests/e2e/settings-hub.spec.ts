/*
 * Created on   : Mon Dec 14 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : settings-hub.spec.ts
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

import { test, expect } from "@playwright/test";

test("Gliederung der Einstellungen folgt Klick, Blättern und Suche", async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto("/einstellungen");
    const current = page.locator("[data-nav-outline] a[aria-current]");
    await expect(current).toHaveAttribute("href", "#settings-organization");

    await page.locator('[data-nav-outline="operations"] a').click();
    await expect(current).toHaveAttribute("href", "#settings-operations");
    await expect(page.locator("#settings-operations")).toBeInViewport();

    // Der weiche Bildlauf nach dem Klick muss enden, sonst überschreibt er das Mausrad.
    let last = -1;
    await expect.poll(async () => {
        const top = await page.locator(".wd-page-shell").first().evaluate((shell) => shell.scrollTop);
        const still = top === last;
        last = top;
        return still;
    }, { intervals: [200] }).toBe(true);

    // Die Seite steht schon am Ende: erst zurück, dann bis unten blättern.
    await page.mouse.move(1000, 600);
    await page.mouse.wheel(0, -20000);
    await expect(current).toHaveAttribute("href", "#settings-organization");
    await page.mouse.wheel(0, 20000);
    await expect(current).toHaveAttribute("href", "#settings-plugins");

    await page.locator("input[data-nav-filter]").fill("feiertage");
    await expect(page.locator("[data-nav-outline]:visible")).toHaveCount(1);
    await expect(page.locator('[data-nav-outline="time"] [data-nav-count]')).toHaveText("1");
    await expect(current).toHaveAttribute("href", "#settings-time");
});

test("auf dem Handy bleibt die Gliederung beim Blättern stehen", async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto("/einstellungen");
    await page.locator('[data-nav-outline="time"] a').click();
    await expect(page.locator("#settings-time")).toBeInViewport();
    await expect(page.locator('[data-nav-outline="time"] a')).toBeInViewport({ ratio: 0.9 });
});
