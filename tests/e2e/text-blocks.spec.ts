/*
 * Created on   : Mon Dec 14 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : text-blocks.spec.ts
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

/**
 * Textbausteine (Feature 186): anlegen, als Standard ins Angebot übernehmen,
 * im Dialog „Texte bearbeiten“ einen anderen Baustein wählen. Nur der Browser
 * zeigt, ob die Auswahl den Text belegt und eine eigene Eingabe stehen lässt.
 */

import { test, expect, type Page } from "@playwright/test";
import { execFileSync } from "node:child_process";
import path from "node:path";
import { fileURLToPath } from "node:url";

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), "../..");
const STAMP = Date.now();

function tinker(code: string): string {
    return execFileSync("bash", ["scripts/artisan.sh", "tinker", `--execute=${code}`], {
        cwd: ROOT,
        env: { ...process.env, DB_DATABASE: path.join(ROOT, "database", "testing.sqlite-ui"), CACHE_STORE: "array", APP_INSTALLED: "true" },
        encoding: "utf8",
    });
}

/** Zweiter Baustein und ein Positionstext zur Auswahl, dazu ein Angebot mit übernommenem Standard. */
function seedQuote(): string {
    const out = tinker(`
        $user = \\App\\Models\\Platform\\User::where('email', 'test@example.com')->firstOrFail();
        app()->instance('currentOrganization', $user->organization);
        \\App\\Models\\Invoicing\\TextBlock::factory()->forSlot(\\App\\Enums\\Invoicing\\TextBlockSlot::Intro, \\App\\Enums\\Invoicing\\TextBlockDocument::Quote, ['de' => 'Hallo {{customer_name}}'])
            ->create(['organization_id' => $user->organization_id, 'key' => 'kurz_${STAMP}', 'name' => 'Kurz ${STAMP}', 'is_default' => false]);
        \\App\\Models\\Invoicing\\TextBlock::factory()->forSlot(\\App\\Enums\\Invoicing\\TextBlockSlot::Line, \\App\\Enums\\Invoicing\\TextBlockDocument::Quote, ['de' => 'Aufwand für {{customer_name}}'])
            ->create(['organization_id' => $user->organization_id, 'key' => 'zeile_${STAMP}', 'name' => 'Zeile ${STAMP}', 'is_default' => false]);
        $customer = \\App\\Models\\Customer\\Customer::factory()->create(['organization_id' => $user->organization_id, 'name' => 'E2E Textkunde ${STAMP}']);
        $quote = app(\\App\\Services\\Invoicing\\QuoteService::class)->create(['customer_id' => $customer->id, 'valid_until' => now()->addMonth()->toDateString()],
            [['description' => 'Grundpaket', 'quantity' => 1, 'unit_price' => 100, 'tax_rate' => '19.00']], $user);
        echo 'URL=' . route('quotes.show', $quote, false) . '=';
    `);
    const url = out.match(/URL=([^=]+)=/)?.[1];
    if (!url) throw new Error(`Angebot nicht angelegt:\n${out}`);
    return url;
}

async function shot(page: Page, name: string) {
    if (process.env.E2E_SHOTS) await page.screenshot({ path: path.join(process.env.E2E_SHOTS, `${name}.png`), fullPage: false });
}

test("Baustein anlegen, im Angebot übernehmen und austauschen", async ({ page }) => {
    test.setTimeout(90_000);
    await page.setViewportSize({ width: 1280, height: 900 });
    await page.goto("/admin/textbausteine");
    await shot(page, "1-liste-leer");
    await page.locator('a[data-entry-modal-trigger][href$="/admin/textbausteine/neu"]').filter({ visible: true }).first().click();

    const form = page.locator("dialog[open] form[data-entry-form]");
    await expect(form.locator('input[name="name"]')).toBeVisible();
    await form.locator('input[name="name"]').fill(`Einleitung ${STAMP}`);

    // Die Belegarten folgen der Position: Nachfassen gibt es nur am Angebot.
    await form.locator('select[name="slot"]').selectOption("follow_up");
    await expect(form.locator('input[name="document_kinds[]"]:visible')).toHaveCount(1);
    await form.locator('select[name="slot"]').selectOption("line");
    await expect(form.locator('input[name="is_default"][type="checkbox"]')).toBeHidden();
    await form.locator('select[name="slot"]').selectOption("intro");
    await form.locator('input[name="document_kinds[]"][value="quote"]').check();
    await form.locator('textarea[name="texts[de]"]').fill("{{salutation}},\nwir bieten Ihnen an:");
    await form.locator('input[name="is_default"][type="checkbox"]').check();
    await shot(page, "2-dialog");
    await page.locator('dialog[open] button[type="submit"]').click();
    await expect(page.getByText(`Einleitung ${STAMP}`).first()).toBeVisible();
    await shot(page, "3-liste");

    const url = seedQuote();
    await page.goto(url);
    await expect(page.getByText("wir bieten Ihnen an:").first()).toBeVisible();
    await expect(page.getByText("{{salutation}}")).toHaveCount(0);
    await shot(page, "4-angebot");

    await page.locator(`a[data-entry-modal-trigger][href$="${url}/texte"]`).filter({ visible: true }).first().click();
    const texts = page.locator("dialog[open] form[data-entry-form]");
    const intro = texts.locator('textarea[name="intro_text"]');
    await expect(intro).toHaveValue("{{salutation}},\nwir bieten Ihnen an:");
    await shot(page, "5-texte");

    await texts.locator('select[name="text_block_for_intro_text"]').selectOption(`kurz_${STAMP}`);
    await expect(intro).toHaveValue("Hallo {{customer_name}}");
    await page.locator('dialog[open] button[type="submit"]').click();
    await expect(page.getByText(`Hallo E2E Textkunde ${STAMP}`).first()).toBeVisible();
    await shot(page, "6-angebot-neu");

    // Eine eigene Eingabe überschreibt die Auswahl nie.
    await page.locator(`a[data-entry-modal-trigger][href$="${url}/texte"]`).filter({ visible: true }).first().click();
    await intro.fill("Eigener Text");
    await texts.locator('select[name="text_block_for_intro_text"]').selectOption(`kurz_${STAMP}`);
    await expect(intro).toHaveValue("Eigener Text");

    // Positionstexte kommen gefüllt an: Positionen kennen keine Platzhalter.
    await page.goto(url);
    await page.evaluate((href) => document.dispatchEvent(new CustomEvent("entry-dialog:open", { detail: { url: href } })), `${url}/positionen/neu`);
    const line = page.locator("dialog[open]");
    await line.locator('select[name="text_block_for_description"]').selectOption(`zeile_${STAMP}`);
    await expect(line.locator('input[name="description"]')).toHaveValue(`Aufwand für E2E Textkunde ${STAMP}`);
    await shot(page, "7-position");
});
