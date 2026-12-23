/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : mailclient.spec.ts
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

/**
 * Mailclient (Feature 209, Abnahme MVP-2092) im echten Browser: formatierter
 * Text (TipTap als eigener Chunk) unter der Seiten-CSP im Verfassen- und im
 * Vorlagen-Dialog, Regeln mit Probelauf, Vertretung mit Pflichtfrist,
 * Umstieg mit Vorschau und die Einladungskarte aus dem Zwischenspeicher.
 *
 * Kein Mailserver: Das IMAP-Postfach liegt nur in der Datenbank, gesendet
 * wird nichts. Anfragen an fremde Hosts bricht der Test ab und meldet sie.
 */

import { test, expect, type Locator, type Page } from "@playwright/test";
import { execFileSync } from "node:child_process";
import path from "node:path";
import { fileURLToPath } from "node:url";

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), "../..");
const STAMP = Date.now();
const DEPUTY = "Vera Vertretung";

/** Was weder laufen noch gespeichert werden darf; jeder Handler setzte `window.__mailXss`. */
const HOSTILE = '<script>window.__mailXss = 1</script><p onclick="window.__mailXss = 2">Klick</p>'
    + '<img src="xss-bild" onerror="window.__mailXss = 3"><a href="javascript:window.__mailXss = 4">Falle</a>';
const FORBIDDEN = ["<script", "onclick", "onerror", "<img", "javascript:", "__mailXss"];

function tinker(code: string): string {
    return execFileSync("bash", ["scripts/artisan.sh", "tinker", `--execute=${code}`], {
        cwd: ROOT,
        env: { ...process.env, DB_DATABASE: path.join(ROOT, "database", "testing.sqlite-ui"), CACHE_STORE: "array", APP_INSTALLED: "true" },
        encoding: "utf8",
    });
}

/** Wert zwischen `MARKE=` und `=END`; base64, damit HTML die Ausgabe nicht zerlegt. */
function marked(out: string, mark: string): string {
    const value = out.match(new RegExp(`${mark}=([^\\n]*?)=END`))?.[1];
    if (value === undefined) throw new Error(`${mark} fehlt in der tinker-Ausgabe:\n${out}`);
    return value;
}

type Seed = { rules: string; message: string };

/** IMAP-Postfach ohne Server, zwei Rechnungsmails für den Probelauf, eine Einladung samt Text im Zwischenspeicher, eine Vertreterin. */
function seed(): Seed {
    const out = tinker(`
        $user = \\App\\Models\\Platform\\User::where('email', 'test@example.com')->firstOrFail();
        app()->instance('currentOrganization', $user->organization);
        $org = (int) $user->organization_id;
        $deputy = \\App\\Models\\Platform\\User::withoutGlobalScopes()->where('email', 'vera.vertretung@example.test')->first()
            ?? \\App\\Models\\Platform\\User::factory()->user()->create(['organization_id' => $org, 'name' => '${DEPUTY}', 'email' => 'vera.vertretung@example.test']);
        // Ein wiederverwendeter Server kann eine Vertretung aus einem abgebrochenen Lauf tragen.
        \\App\\Models\\Calendar\\CalendarShare::withoutGlobalScopes()->where('owner_user_id', $user->id)->where('grantee_user_id', $deputy->id)->delete();
        $account = \\App\\Models\\MailClient\\MailAccount::withoutGlobalScopes()->where('email_address', 'buero.muster@example.test')->first()
            ?? \\App\\Models\\MailClient\\MailAccount::create([
                'organization_id' => $org, 'kind' => \\App\\Enums\\MailClient\\MailAccountKind::Personal, 'provider' => 'imap',
                'owner_user_id' => $user->id, 'name' => 'Büro Muster', 'email_address' => 'buero.muster@example.test',
                'status' => \\App\\Enums\\MailClient\\MailAccountStatus::Active,
                'imap_host' => 'imap.example.test', 'imap_port' => 993, 'imap_encryption' => 'ssl',
                'smtp_host' => 'smtp.example.test', 'smtp_port' => 465, 'smtp_encryption' => 'ssl',
                'username' => 'buero.muster@example.test', 'password' => 'nicht-echt', 'initial_sync_days' => 30,
                'last_synced_at' => now(), 'created_by' => $user->id,
            ]);
        $inbox = \\App\\Models\\MailClient\\MailFolder::withoutGlobalScopes()->where('mail_account_id', $account->id)->where('path', 'INBOX')->first()
            ?? \\App\\Models\\MailClient\\MailFolder::factory()->create(['mail_account_id' => $account->id, 'organization_id' => $org, 'remote_id' => 'INBOX']);
        // Gelesen: Öffnen setzte sonst „gelesen“ beim Anbieter.
        $mail = fn (array $a) => \\App\\Models\\MailClient\\MailMessage::factory()->create([...$a, 'mail_folder_id' => $inbox->id, 'mail_account_id' => $account->id, 'organization_id' => $org, 'is_read' => true]);
        $mail(['subject' => 'Rechnung R-${STAMP}-1', 'received_at' => now()->subHours(2)]);
        $mail(['subject' => 'Rechnung R-${STAMP}-2', 'received_at' => now()->subHour()]);
        $invite = $mail(['subject' => 'Einladung: Abstimmung ${STAMP}', 'from_address' => 'berta@example.test', 'from_name' => 'Berta Beispiel', 'received_at' => now()->subMinutes(10)]);
        \\App\\Models\\MailClient\\MailMessageBody::factory()->create(['mail_message_id' => $invite->id, 'organization_id' => $org, 'body_text' => "Hallo,\\n\\nbitte zur Abstimmung kommen.\\n\\nBerta"]);
        \\App\\Models\\MailClient\\MailMessageInvitation::factory()->create(['mail_message_id' => $invite->id, 'organization_id' => $org]);
        echo 'SEED=' . base64_encode(json_encode([
            'rules' => route('mailclient.accounts.rules.index', $account, false),
            'message' => route('mailclient.messages.show', $invite, false),
        ])) . '=END';
    `);
    return JSON.parse(Buffer.from(marked(out, "SEED"), "base64").toString("utf8")) as Seed;
}

function draftHtml(subject: string): string {
    const out = tinker(`
        $draft = \\App\\Models\\MailClient\\MailDraft::withoutGlobalScopes()->where('subject', '${subject}')->latest('id')->first();
        echo 'HTML=' . base64_encode((string) $draft?->body_html) . '=END';
    `);
    return Buffer.from(marked(out, "HTML"), "base64").toString("utf8");
}

function templateHtml(name: string): string {
    const out = tinker(`
        $block = \\App\\Models\\Invoicing\\TextBlock::withoutGlobalScopes()->where('name', '${name}')->latest('id')->first();
        echo 'HTML=' . base64_encode((string) collect((array) $block?->texts)->first()) . '=END';
    `);
    return Buffer.from(marked(out, "HTML"), "base64").toString("utf8");
}

/** Antworten auf Einladungen und Versandaufträge: Beides darf ein bloß geöffneter Dialog nicht anlegen. */
function invitationSideEffects(): string {
    const out = tinker(`
        echo 'COUNT=' . \\App\\Models\\MailClient\\MailInvitationLink::withoutGlobalScopes()->count() . '/' . \\App\\Models\\MailClient\\MailDispatch::withoutGlobalScopes()->count() . '=END';
    `);
    return marked(out, "COUNT");
}

type Watch = { csp: string[]; pageErrors: string[]; consoleErrors: string[]; external: string[]; failed: string[] };

/** CSP-Verletzungen (Ereignis und Konsole), Skriptfehler, fehlgeschlagene und fremde Anfragen. */
async function watch(page: Page): Promise<Watch> {
    const seen: Watch = { csp: [], pageErrors: [], consoleErrors: [], external: [], failed: [] };
    await page.exposeFunction("__reportCsp", (line: string) => seen.csp.push(line));
    await page.addInitScript(() => {
        document.addEventListener("securitypolicyviolation", (event) => {
            const report = (window as unknown as { __reportCsp?: (line: string) => void }).__reportCsp;
            report?.(`${event.violatedDirective} ${event.blockedURI} ${event.sourceFile}:${event.lineNumber}`);
        });
    });
    page.on("console", (message) => {
        if (message.type() !== "error") return;
        const text = message.text();
        if (/Content[- ]Security[- ]Policy|Refused to/i.test(text)) seen.csp.push(text);
        else seen.consoleErrors.push(`${text} @ ${message.location().url}`);
    });
    page.on("pageerror", (error) => seen.pageErrors.push(error.message));
    page.on("requestfailed", (request) => {
        const reason = request.failure()?.errorText ?? "";
        // Abgebrochen durch Navigation oder durch die Sperre unten: kein Befund.
        if (!reason.includes("ERR_ABORTED")) seen.failed.push(`${request.method()} ${request.url()} ${reason}`);
    });
    await page.route(
        (url) => url.protocol.startsWith("http") && url.hostname !== "127.0.0.1",
        (route) => {
            seen.external.push(route.request().url());
            return route.abort();
        },
    );
    return seen;
}

let seen: Watch;
let data: Seed;

test.beforeAll(() => {
    data = seed();
});

test.beforeEach(async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 900 });
    seen = await watch(page);
});

test.afterEach(async ({}, testInfo) => {
    for (const line of seen.consoleErrors) testInfo.annotations.push({ type: "Konsole", description: line });
    for (const line of seen.failed) testInfo.annotations.push({ type: "Anfrage fehlgeschlagen", description: line });
    expect(seen.csp, "CSP-Verletzungen").toEqual([]);
    expect(seen.pageErrors, "Skriptfehler").toEqual([]);
    expect(seen.external, "Anfragen an fremde Hosts").toEqual([]);
});

const DIALOG = "dialog[open]#entry-modal";
/** Das Formular des Dialogs, nicht das des Hintergrunds (`method="dialog"`) oder ein verborgenes daneben. */
const FORM = 'form:not([method="dialog"]):not([hidden])';

async function openDialog(page: Page, href: string): Promise<Locator> {
    const trigger = page.locator(`a[data-entry-modal-trigger][href*="${href}"]`).filter({ visible: true }).first();
    if (!(await trigger.count())) {
        // Einträge mit placement="menu" stehen im ⋯-Menü der Werkzeugleiste.
        await page.locator("[data-toolbar] [data-toolbar-more] summary").click();
    }
    await page.locator(`a[data-entry-modal-trigger][href*="${href}"]`).filter({ visible: true }).first().click();
    const dialog = page.locator(DIALOG);
    await expect(dialog.locator(FORM).first()).toBeVisible();
    // daisyUI blendet die Box mit einer 0,3-s-Transition ein.
    await page.waitForTimeout(400);
    return dialog;
}

/** Wartet, bis TipTap geladen ist (dynamischer Import) und die Werkzeugleiste freigibt. */
async function editorIn(scope: Locator) {
    const root = scope.locator("[data-rich-text-editor]");
    const surface = root.locator('.ProseMirror[contenteditable="true"]');
    await expect(surface).toBeVisible();
    await expect(root.locator("[data-rich-text-loading]")).toHaveCount(0);
    await expect(root.locator('[data-rich-text-command="bold"]')).toBeEnabled();
    return { root, surface, field: root.locator("input[data-rich-text-value]") };
}

/** Fett, Aufzählung und Link über die Werkzeugleiste; der Editor zeigt sie sofort. */
async function format(page: Page, root: Locator, surface: Locator) {
    const command = (name: string) => root.locator(`[data-rich-text-command="${name}"]`);
    await surface.click();
    await page.keyboard.type("Guten Tag, ");
    await command("bold").click();
    await expect(command("bold")).toHaveAttribute("aria-pressed", "true");
    await page.keyboard.type("wichtig");
    await command("bold").click();
    await page.keyboard.type(" und normal");
    await page.keyboard.press("Enter");
    await command("bulletList").click();
    await page.keyboard.type("Punkt eins");
    await page.keyboard.press("Enter");
    await page.keyboard.type("Punkt zwei");
    await page.keyboard.press("Enter");
    await page.keyboard.press("Enter");

    // Unerlaubtes Linkziel: Hinweis statt Link.
    await command("link").click();
    const target = root.locator("[data-rich-text-link-input]");
    await expect(target).toBeFocused();
    await target.fill("javascript:alert(1)");
    await root.locator("[data-rich-text-link-apply]").click();
    await expect(root.locator("[data-rich-text-link-error]")).toBeVisible();
    await target.fill("example.test/info");
    await target.press("Enter");
    await expect(root.locator("[data-rich-text-link-panel]")).toBeHidden();

    await expect(surface.locator("strong")).toHaveText("wichtig");
    await expect(surface.locator("ul > li")).toHaveCount(2);
    await expect(surface.locator('a[href="https://example.test/info"]')).toHaveText("https://example.test/info");
    await expect(surface.locator('a[href^="javascript"]')).toHaveCount(0);

    await insertHostile(page, root, surface);
}

/**
 * Eingefügtes HTML (Ereignis `rich-text:insert`) parst TipTap in einem trägen
 * Dokument: nichts läuft, nichts bleibt. Chrome meldet die Inline-Handler
 * dabei schon beim Parsen als CSP-Verstoß, auch ohne Ausführung — nur diese
 * Meldungen gehören zu diesem Schritt und werden hier abgehakt.
 */
async function insertHostile(page: Page, root: Locator, surface: Locator) {
    const before = seen.csp.length;
    await root.evaluate((node, html) => node.dispatchEvent(new CustomEvent("rich-text:insert", { detail: { html } })), HOSTILE);
    await expect(surface.getByText("Klick")).toBeVisible();
    await expect(surface.locator("img, script, [onclick], [onerror]")).toHaveCount(0);
    await page.waitForTimeout(500);
    expect(await page.evaluate(() => (window as unknown as { __mailXss?: number }).__mailXss)).toBeUndefined();
    for (const line of seen.csp.splice(before)) expect(line).toMatch(/script-src-attr|inline event handler/);
}

/** Am Editor vorbei ins Formularfeld: So käme eine manipulierte Anfrage an, der Server muss bereinigen. */
async function smuggle(field: Locator) {
    await field.evaluate((input, extra) => {
        (input as HTMLInputElement).value += extra;
    }, HOSTILE);
}

function expectClean(html: string) {
    expect(html).toContain("<strong>wichtig</strong>");
    expect(html).toMatch(/<ul>\s*<li>(<p>)?Punkt eins/);
    expect(html).toContain('<a href="https://example.test/info">');
    expect(html).toContain("Klick");
    for (const needle of FORBIDDEN) expect(html, `„${needle}“ im gespeicherten HTML`).not.toContain(needle);
}

test("Verfassen: Fett, Liste und Link landen bereinigt im Entwurf", async ({ page }) => {
    test.setTimeout(90_000);
    const subject = `Angebot Muster ${STAMP}`;
    const scripts: string[] = [];
    page.on("response", (response) => {
        if (/\/build\/assets\/[^/]+\.js$/.test(response.url())) scripts.push(response.url());
    });
    await page.goto("/mail/drafts");
    await page.waitForLoadState("networkidle");
    const pageScripts = scripts.length;
    const dialog = await openDialog(page, "/mail/drafts/create");
    await expect(dialog.getByRole("heading", { name: "Neue Nachricht" })).toBeVisible();
    await dialog.locator("#mail-compose-to").fill("kunde.muster@example.test");
    await dialog.locator("#mail-compose-subject").fill(subject);

    const { root, surface, field } = await editorIn(dialog);
    expect(scripts.length, "TipTap kommt als eigener Chunk erst mit dem Editor").toBeGreaterThan(pageScripts);
    await format(page, root, surface);
    await expect(dialog.locator("[data-mail-compose-status]")).toContainText(/gespeichert/i);
    await smuggle(field);

    await dialog.getByRole("button", { name: "Entwurf speichern" }).click();
    await expect(page.locator(DIALOG)).toHaveCount(0);
    await expect(page.getByRole("link", { name: subject })).toBeVisible();
    expectClean(draftHtml(subject));

    // Wieder geöffnet zeigt der Editor die gespeicherte Formatierung.
    await page.getByRole("link", { name: subject }).click();
    const reopened = await editorIn(page.locator(DIALOG));
    await expect(reopened.surface.locator("strong")).toHaveText("wichtig");
    await expect(reopened.surface.locator('a[href="https://example.test/info"]')).toBeVisible();
    await page.keyboard.press("Escape");
});

test("Vorlage: Platzhalter, Formatierung, bereinigt gespeichert", async ({ page }) => {
    test.setTimeout(90_000);
    const name = `Rückfrage ${STAMP}`;
    await page.goto("/mail/templates");
    const dialog = await openDialog(page, "/mail/templates/create");
    await dialog.locator("#mail-template-name").fill(name);

    const { root, surface, field } = await editorIn(dialog);
    await format(page, root, surface);
    const insert = root.locator("select[data-rich-text-insert]");
    await expect(insert).toBeEnabled();
    const placeholder = await insert.locator("option").nth(1).getAttribute("value");
    expect(placeholder).toMatch(/^\{\{\w+\}\}$/);
    await insert.selectOption(placeholder ?? "");
    await expect(surface).toContainText(placeholder ?? "");
    await smuggle(field);

    await dialog.getByRole("button", { name: "Vorlage speichern" }).click();
    await expect(page.locator(DIALOG)).toHaveCount(0);
    await expect(page.getByText(name).first()).toBeVisible();
    const html = templateHtml(name);
    expectClean(html);
    expect(html).toContain(placeholder ?? "");
});

test("Regeln: im Dialog anlegen, Probelauf zeigt Treffer ohne Wirkung", async ({ page }) => {
    const name = `Rechnungen markieren ${STAMP}`;
    await page.goto(data.rules);
    await expect(page.getByText("Büro Muster · buero.muster@example.test").first()).toBeVisible();
    const dialog = await openDialog(page, "/rules/create?kind=rule");
    await dialog.locator('input[name="name"]').fill(name);
    await dialog.locator("#mail-rule-field-0").selectOption("subject");
    await dialog.locator("#mail-rule-operator-0").selectOption("contains");
    await dialog.locator("#mail-rule-value-0").fill(`R-${STAMP}`);
    await dialog.locator("#mail-rule-action-flag").check();
    await dialog.getByRole("button", { name: "Speichern" }).click();
    await expect(page.locator(DIALOG)).toHaveCount(0);

    const row = page.locator("tr[data-mail-rule]", { hasText: name });
    await expect(row).toBeVisible();
    await row.locator('a[data-entry-modal-trigger][href$="/preview"]').click();
    const preview = page.locator(DIALOG);
    await expect(preview.locator("[data-mail-rule-preview]")).toHaveAttribute("data-mail-rule-preview", "2");
    await expect(preview.locator("[data-mail-rule-match]")).toHaveCount(2);
    await page.keyboard.press("Escape");
    await expect(page.locator(DIALOG)).toHaveCount(0);
    await expect(row).toContainText("noch nicht ausgeführt");
});

test("Vertretung: Frist ist Pflicht, anlegen und beenden", async ({ page }) => {
    await page.goto("/mail/delegations");
    const dialog = await openDialog(page, "/mail/delegations/create?type=calendar");
    await dialog.locator('select[name="user"]').selectOption({ label: DEPUTY });
    // Flatpickr: das Feld mit Namen ist verborgen, geprüft und angezeigt wird das Feld dahinter.
    const until = dialog.locator('input[name="valid_until"]');
    const shown = until.locator("xpath=following-sibling::input[1]");
    const submit = dialog.getByRole("button", { name: "Vertretung erteilen" });

    // Ohne Frist hält schon der Browser an …
    await submit.click();
    expect(await shown.evaluate((input) => (input as HTMLInputElement).validity.valueMissing)).toBe(true);
    await expect(shown).toBeFocused();
    await expect(dialog.locator(FORM)).toBeVisible();

    // … und am Browser vorbei weist der Server ab.
    await shown.evaluate((input) => input.removeAttribute("required"));
    await submit.click();
    const notice = page.locator("dialog[open]#action-notify-dialog");
    await expect(notice).toContainText("Gilt bis einschließlich");
    await notice.locator("#action-notify-ok").click();
    await expect(dialog.locator(FORM)).toBeVisible();
    await expect(page.locator("tr[data-mail-delegation]", { hasText: DEPUTY })).toHaveCount(0);

    const day = new Date(Date.now() + 7 * 86_400_000).toISOString().slice(0, 10);
    await until.evaluate((input, value) => {
        (input as HTMLInputElement & { _flatpickr?: { setDate(date: string, triggerChange: boolean): void } })._flatpickr?.setDate(value, true);
    }, day);
    await expect(until).toHaveValue(day);
    await expect(shown).toHaveValue(day.split("-").reverse().join("."));
    await submit.click();
    await expect(page.locator(DIALOG)).toHaveCount(0);
    const row = page.locator('tr[data-mail-delegation^="calendar:"]', { hasText: DEPUTY });
    await expect(row).toBeVisible();

    await row.locator('button[type="submit"]').click();
    await expect(page.locator("#action-confirm-dialog")).toBeVisible();
    await page.locator("#action-confirm-submit").click();
    await expect(page.locator('tr[data-mail-delegation^="calendar:"]', { hasText: DEPUTY })).toHaveCount(0);
});

test("Umstieg: Seite rendert, vCard und eml zeigen die Vorschau", async ({ page }) => {
    await page.goto("/mail/migration");
    await expect(page.getByText("Umstieg und Export").first()).toBeVisible();

    const contacts = await openDialog(page, "/mail/migration/import/contacts");
    await contacts.locator('input[name="file"]').setInputFiles({
        name: "kontakte.vcf",
        mimeType: "text/vcard",
        buffer: Buffer.from(
            "BEGIN:VCARD\r\nVERSION:3.0\r\nFN:Mara Musterfrau\r\nN:Musterfrau;Mara;;;\r\nEMAIL:mara.musterfrau@example.test\r\nEND:VCARD\r\n"
                + "BEGIN:VCARD\r\nVERSION:3.0\r\nFN:Otto Beispiel\r\nN:Beispiel;Otto;;;\r\nEMAIL:otto.beispiel@example.test\r\nTEL:+49 30 1234567\r\nEND:VCARD\r\n",
        ),
    });
    await contacts.getByRole("button", { name: "Vorschau erstellen" }).click();
    await expect(page).toHaveURL(/\/mail\/migration\/[^/]+$/);
    await expect(page.locator("tr[data-mail-migration-item]")).toHaveCount(2);
    await expect(page.locator("tr[data-mail-migration-item]", { hasText: "Mara Musterfrau" })).toBeVisible();

    await page.goto("/mail/migration");
    const mail = await openDialog(page, "/mail/migration/import/mail");
    await expect(mail.locator('select[name="mail_folder_id"]')).toBeVisible();
    await mail.locator('input[name="file"]').setInputFiles({
        name: "anfrage.eml",
        mimeType: "message/rfc822",
        buffer: Buffer.from(
            `From: Erika Beispiel <erika@example.test>\r\nTo: buero.muster@example.test\r\nSubject: Altmail ${STAMP}\r\n`
                + `Date: Tue, 01 Dec 2026 09:00:00 +0100\r\nMessage-ID: <alt-${STAMP}@example.test>\r\nMIME-Version: 1.0\r\n`
                + "Content-Type: text/plain; charset=utf-8\r\n\r\nGuten Tag,\r\nbitte um Rückruf.\r\n",
        ),
    });
    await mail.getByRole("button", { name: "Vorschau erstellen" }).click();
    await expect(page).toHaveURL(/\/mail\/migration\/[^/]+$/);
    await expect(page.locator("tr[data-mail-migration-item]", { hasText: `Altmail ${STAMP}` })).toBeVisible();
});

test("Einladung: Karte aus dem Zwischenspeicher, Zusagen-Dialog öffnet ohne Versand", async ({ page }) => {
    const before = invitationSideEffects();
    await page.goto(data.message);
    const panel = page.locator("[data-mail-invitation-panel]");
    await expect(panel).toBeVisible();
    await expect(panel).toHaveAttribute("data-state", "new");
    await expect(panel).toContainText("Abstimmung");
    await expect(page.getByText("bitte zur Abstimmung kommen.")).toBeVisible();

    await panel.locator('[data-mail-invitation-respond="accepted"]').click();
    const dialog = page.locator(DIALOG);
    await expect(dialog.locator('form[data-mail-invitation-form="accepted"]')).toBeVisible();
    await expect(dialog.getByRole("heading", { name: "Einladung annehmen" })).toBeVisible();
    await expect(dialog.locator("[data-mail-invitation-effect]")).toBeVisible();
    await page.waitForTimeout(400);
    await page.keyboard.press("Escape");
    await expect(page.locator(DIALOG)).toHaveCount(0);
    expect(invitationSideEffects()).toBe(before);
});

test.describe("ohne Seiten-CSP", () => {
    // Die CSP ist nur die zweite Linie: Auch ohne sie läuft im Editor kein eingesetztes Skript.
    test.use({ bypassCSP: true });

    test("Editor führt eingesetztes und eingefügtes HTML nicht aus", async ({ page }) => {
        const loads: string[] = [];
        page.on("request", (request) => {
            if (request.url().includes("xss-bild")) loads.push(request.url());
        });
        await page.goto("/mail/templates");
        const dialog = await openDialog(page, "/mail/templates/create");
        const { root, surface } = await editorIn(dialog);
        await insertHostile(page, root, surface);

        await surface.click();
        await page.evaluate((html) => {
            const data = new DataTransfer();
            data.setData("text/html", html);
            data.setData("text/plain", "Klick Falle");
            document.querySelector("dialog[open] .ProseMirror")?.dispatchEvent(new ClipboardEvent("paste", { clipboardData: data, bubbles: true, cancelable: true }));
        }, HOSTILE);
        // Einmal per Ereignis, einmal aus der Zwischenablage: der Text bleibt, das Linkziel nicht.
        await expect(surface.getByText("Falle")).toHaveCount(2);
        await expect(surface.locator('img, script, [onclick], [onerror], a[href^="javascript"]')).toHaveCount(0);
        await page.waitForTimeout(500);
        expect(await page.evaluate(() => (window as unknown as { __mailXss?: number }).__mailXss)).toBeUndefined();
        expect(loads, "Bild aus eingefügtem HTML geladen").toEqual([]);
    });
});
