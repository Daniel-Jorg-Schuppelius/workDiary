/*
 * Created on   : Mon Dec 14 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : exchange-difference.spec.ts
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

/**
 * Fremdwährungsrechnung im Zahlungsabgleich (Feature 187): Der Dialog belegt
 * den Belegbetrag mit der Auswahl vor, und die Zahlung bringt ihre
 * Kursdifferenz bis in den Bericht. Nur der Browser zeigt die Vorbelegung.
 */

import { test, expect, type Page } from "@playwright/test";
import { execFileSync } from "node:child_process";
import path from "node:path";
import { fileURLToPath } from "node:url";

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), "../..");
const STAMP = Date.now();
const SETUP = `
    $user = \\App\\Models\\Platform\\User::where('email', 'test@example.com')->firstOrFail();
    $org = $user->organization;
    app()->instance('currentOrganization', $org);
    auth()->login($user);
`;

function tinker(code: string): string {
    return execFileSync("bash", ["scripts/artisan.sh", "tinker", `--execute=${SETUP}${code}`], {
        cwd: ROOT,
        env: { ...process.env, DB_DATABASE: path.join(ROOT, "database", "testing.sqlite-ui"), CACHE_STORE: "array", APP_INSTALLED: "true" },
        encoding: "utf8",
    });
}

/** Lokale Buchhaltung, Monatskurs, gebuchte Rechnung über 1.190 USD und zwei Geldeingänge in Euro. */
function seed(): string {
    const out = tinker(`
        $start = now()->toImmutable()->startOfYear();
        $profiles = app(\\App\\Services\\Accounting\\AccountingProfileService::class);
        $profiles->configure($org, ['profit_determination' => \\App\\Enums\\Finance\\ProfitDetermination::DoubleEntry, 'base_currency' => \\CommonToolkit\\Enums\\CurrencyCode::Euro, 'fiscal_year_start_month' => 1, 'starts_on' => $start, 'note' => null]);
        app(\\App\\Services\\Accounting\\FiscalYearService::class)->create($org, $start);
        $profiles->activateLocal($org, $user);
        app(\\App\\Services\\Accounting\\ChartOfAccountsTemplateService::class)->apply($org, 'skr03', $start);
        \\App\\Models\\Accounting\\AccountingExchangeRate::query()->create(['organization_id' => $org->id, 'currency' => 'USD', 'period' => now()->startOfMonth()->toDateString(), 'rate' => '1.10', 'source' => 'E2E']);
        $customer = \\App\\Models\\Customer\\Customer::factory()->create(['organization_id' => $org->id, 'name' => 'E2E Übersee ${STAMP}']);
        $invoice = \\App\\Models\\Invoicing\\Invoice::query()->create(['organization_id' => $org->id, 'customer_id' => $customer->id, 'number' => 'USD-${STAMP}', 'status' => \\App\\Enums\\Invoicing\\InvoiceStatus::Issued,
            'issued_on' => now()->toDateString(), 'due_on' => now()->addMonth()->toDateString(), 'currency' => 'USD', 'subtotal' => '1000.00', 'tax_amount' => '190.00', 'total' => '1190.00', 'tax_breakdown' => [['rate' => '19.00', 'net' => '1000.00', 'tax' => '190.00']]]);
        $inbox = app(\\App\\Services\\Accounting\\Posting\\PostingInboxService::class);
        $proposal = app(\\App\\Services\\Accounting\\Posting\\PostingSourceRegistry::class)->for(\\App\\Enums\\Finance\\PostingSourceKind::SalesInvoice)->proposalFor($org, $invoice->refresh());
        app(\\App\\Services\\Accounting\\JournalService::class)->post($inbox->prepare($org, $proposal, $user), $user);
        $statement = \\App\\Models\\Finance\\BankStatement::factory()->create(['organization_id' => $org->id]);
        \\App\\Models\\Finance\\BankTransaction::factory()->create(['organization_id' => $org->id, 'bank_statement_id' => $statement->id, 'booking_date' => now()->toDateString(), 'amount' => '1120.00', 'direction' => 'credit', 'currency' => 'EUR', 'purpose' => 'Zahlung USD-${STAMP}']);
        echo 'URL=' . route('finance.reconciliation.show', $statement, false) . '=';
    `);
    const url = out.match(/URL=([^=]+)=/)?.[1];
    if (!url) throw new Error(`Auszug nicht angelegt:\n${out}`);
    return url;
}

/** Bucht die zugeordnete Zahlung wie die Buchungs-Inbox. */
function postPayment(): void {
    const out = tinker(`
        $payment = \\App\\Models\\Finance\\PaymentAllocation::query()->where('organization_id', $org->id)->latest('id')->firstOrFail();
        $proposal = app(\\App\\Services\\Accounting\\Posting\\PostingSourceRegistry::class)->for(\\App\\Enums\\Finance\\PostingSourceKind::Payment)->proposalFor($org, $payment);
        app(\\App\\Services\\Accounting\\JournalService::class)->post(app(\\App\\Services\\Accounting\\Posting\\PostingInboxService::class)->prepare($org, $proposal, $user), $user);
        echo 'GEBUCHT';
    `);
    if (!out.includes("GEBUCHT")) throw new Error(`Zahlung nicht gebucht:\n${out}`);
}

async function shot(page: Page, name: string) {
    if (process.env.E2E_SHOTS) await page.screenshot({ path: path.join(process.env.E2E_SHOTS, `${name}.png`), fullPage: false });
}

test("Dollarrechnung in Euro bezahlt: Belegbetrag, Zuordnung und Kursdifferenz", async ({ page }) => {
    test.setTimeout(120_000);
    await page.setViewportSize({ width: 1400, height: 900 });
    const url = seed();

    // Der offene Posten trägt beide Beträge.
    await page.goto("/finanzen/buchhaltung/offene-posten");
    await shot(page, "1-offene-posten");
    await page.goto(url);
    await shot(page, "2-auszug");
    const documentAmount = page.locator('input[name="allocations[0][document_amount]"]').filter({ visible: true }).first();
    await expect(documentAmount).toHaveValue("1190.00");

    // Freie Belegsuche: Die Auswahl füllt den Belegbetrag, eine eigene Eingabe bleibt stehen.
    await page.locator('a[data-entry-modal-trigger][href$="/zuordnen"]').filter({ visible: true }).first().click();
    const dialog = page.locator("dialog[open]");
    const option = dialog.locator("#assign-target option", { hasText: `USD-${STAMP}` });
    await dialog.locator("#assign-target").selectOption((await option.getAttribute("value")) ?? "");
    await expect(dialog.locator("#assign-document-amount")).toHaveValue("1190.00");
    await shot(page, "3-dialog");
    await dialog.locator('button[type="submit"]').click();
    await expect(page.getByText("1.190,00 USD").first()).toBeVisible();
    await shot(page, "4-zugeordnet");

    postPayment();
    await page.goto("/reports/buchhaltung/kursdifferenzen");
    await expect(page.getByText("38,18").first()).toBeVisible();
    await shot(page, "5-bericht");
});
