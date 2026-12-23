<?php
/*
 * Created on   : Mon Oct 26 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : RecurringPlanTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Reselling;

use App\Enums\Reselling\LinkOrigin;
use App\Models\Customer\{Customer, ForeignCustomer};
use App\Models\Integration\ExternalReference;
use App\Models\Reselling\{ResalePeriodLink, ResalePlanLink, ResaleSubscription};
use App\Plugins\Lexoffice\LexofficePlugin;
use App\Plugins\Lexoffice\Models\{LexofficeArticle, LexofficeRecurringTemplate, LexofficeVoucher, LexofficeVoucherLine};
use App\Plugins\Lexoffice\Services\{LexofficeRecurringTemplateSync, LexofficeVoucherLineSync};
use App\Services\Reselling\Plan\{PlanAudit, PlanLinkProposer, PlanWorkItemSource, RecurringPlans};
use App\Services\Reselling\Register\{LicenseAccounts, PeriodPlanner, ResaleDraftRun, ResaleInvoiceDraftService, ResaleOverview};
use App\Settings\SettingScope;
use App\Support\Setting;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\Concerns\WithOrganization;
use Tests\Support\{FakePluginHttp, InteractsWithPlugins};
use Tests\TestCase;

/**
 * Serienvorlagen als Plan-Quelle (Feature 185, MVP-1409–1413): Lexoffice-
 * Vorlagen spiegeln, Vorlagenverweis je Rechnung, Zuordnung Abo ↔
 * Vorlagenposition, Prüfregeln Bestand ↔ Plan, Abo aus Vorlage anlegen.
 */
class RecurringPlanTest extends TestCase {
    use InteractsWithPlugins;
    use RefreshDatabase;
    use WithOrganization;

    private const string CONTACT = '7c6b5a49-3827-4e16-9f05-e4d3c2b1a098';

    private const string ARTICLE = '9d6e1f32-5b8a-4c7d-9e0f-1a2b3c4d5e6f';

    private LexofficeArticle $exchange;

    private Customer $schub;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        $this->travelTo('2026-10-26');
        $this->enablePluginFor($this->organization, LexofficePlugin::ID, ['api_key' => 'lex-key', 'request_interval' => '0']);
        $this->exchange = LexofficeArticle::create([
            'organization_id' => $this->organization->id, 'external_id' => self::ARTICLE, 'name' => 'Exchange Online (Plan 1)', 'article_number' => 'EXO',
            'type' => 'SERVICE', 'unit_name' => 'Monat', 'net_unit_price' => '3.95', 'currency' => 'EUR', 'vat_rate' => '19', 'synced_at' => now(),
        ]);
        $this->schub = Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Hafen- und Schleppbetrieb']);
        ExternalReference::create([
            'organization_id' => $this->organization->id, 'plugin_id' => LexofficePlugin::ID, 'external_type' => LexofficePlugin::EXT_TYPE_CONTACT,
            'external_id' => self::CONTACT, 'referenceable_type' => $this->schub->getMorphClass(), 'referenceable_id' => $this->schub->getKey(),
        ]);
    }

    private function subscription(string $externalId, string $label, int $quantity, string $startsOn, ?string $articleRef): ResaleSubscription {
        $subscription = ResaleSubscription::query()->create([
            'organization_id' => $this->organization->id, 'kind' => 'license', 'provider' => 'qualityhosting', 'external_id' => $externalId, 'provider_account' => 'CNL00010',
            'company_name' => 'Hafen- und Schleppbetrieb M. Seewind GmbH & Co.KG', 'label' => $label, 'customer_id' => $this->schub->id, 'article_ref' => $articleRef,
            'quantity' => $quantity, 'starts_on' => $startsOn, 'term_months' => 12, 'interval' => 'yearly', 'renewal' => 'auto', 'status' => 'active', 'currency' => 'EUR', 'sale_unit_price' => '47.40',
        ]);
        (new PeriodPlanner)->sync($subscription);

        return $subscription;
    }

    /** @return array<string, mixed> */
    private function templateEntry(string $id, string $status = 'ACTIVE', ?string $next = '2027-10-18', bool $failed = false, ?string $error = null): array {
        return [
            'id' => $id, 'organizationId' => 'org', 'title' => 'Rechnung Exchange', 'createdDate' => '2025-10-01T10:00:00.000+02:00', 'updatedDate' => '2026-10-01T10:00:00.000+02:00',
            'address' => ['contactId' => self::CONTACT, 'name' => 'Hafen- und Schleppbetrieb M. Seewind GmbH & CO. KG'],
            'totalPrice' => ['currency' => 'EUR', 'totalNetAmount' => 237.0, 'totalGrossAmount' => 282.03],
            'paymentConditions' => ['paymentTermLabel' => '14 Tage', 'paymentTermDuration' => 14],
            'recurringTemplateSettings' => [
                'id' => 'settings-' . $id, 'startDate' => '2025-10-18T00:00:00.000+02:00', 'endDate' => null, 'finalize' => false, 'shippingType' => 'service',
                'executionInterval' => 'ANNUALLY', 'nextExecutionDate' => $next !== null ? $next . 'T00:00:00.000+02:00' : null, 'lastExecutionDate' => '2026-10-18T00:00:00.000+02:00',
                'lastExecutionFailed' => $failed, 'lastExecutionErrorMessage' => $error, 'executionStatus' => $status,
            ],
        ];
    }

    /** Domain-Abo des Hafenbetriebs (direkter Kunde). */
    private function domainSubscription(string $domain): ResaleSubscription {
        $subscription = ResaleSubscription::query()->create([
            'organization_id' => $this->organization->id, 'kind' => 'domain', 'provider' => 'domainreselling', 'external_id' => $domain, 'label' => $domain,
            'customer_id' => $this->schub->id, 'quantity' => 1, 'starts_on' => '2025-10-18', 'term_months' => 12, 'interval' => 'yearly', 'renewal' => 'auto',
            'status' => 'active', 'currency' => 'EUR', 'sale_unit_price' => '9.00',
        ]);
        (new PeriodPlanner)->sync($subscription);

        return $subscription;
    }

    public function test_domain_templates_count_as_plan_lines_and_link_only_by_exact_domain(): void {
        // MVP-1442: Elf Lexoffice-Vorlagen auf Prod tragen „Top-Level-Domain“ mit der Domain im Text; ohne Einstufung
        // sah das Register keine Lizenzposition und meldete jede Domain als „Abo ohne Serienvorlage“.
        $tld = LexofficeArticle::create([
            'organization_id' => $this->organization->id, 'external_id' => 'art-tld', 'name' => 'Top-Level-Domain', 'article_number' => 'TLD-DE',
            'type' => 'SERVICE', 'unit_name' => 'Jahr', 'net_unit_price' => '8.55', 'currency' => 'EUR', 'vat_rate' => '19', 'synced_at' => now(),
        ]);
        $this->assertSame(\App\Enums\Reselling\ResaleArticleRole::License, app(\App\Services\Reselling\Register\LicenseArticleClassifier::class)->detected('Top-Level-Domain'), 'Domain-Artikel gelten als Abo-Artikel');
        $kanzlei = $this->domainSubscription('beispiel-kanzlei.de');
        $berlin = $this->domainSubscription('beispiel-kanzlei-berlin.de');
        $hamburg = $this->domainSubscription('beispiel-kanzlei-hamburg.de');
        $line = static fn(string $domain): array => ['type' => 'service', 'id' => 'art-tld', 'name' => 'Top-Level-Domain', 'description' => '.de-Domain inkl. Verwaltung (' . $domain . ')', 'quantity' => 1, 'unitName' => 'Jahr', 'unitPrice' => ['currency' => 'EUR', 'netAmount' => 8.55, 'taxRatePercentage' => 19.0]];
        $this->fakeApi([$this->templateEntry('tpl-dom')], [$line('beispiel-kanzlei.de'), $line('beispiel-kanzlei-berlin.de')]);
        (new LexofficeRecurringTemplateSync($this->organization->id))->sync($this->organization);

        $template = app(RecurringPlans::class)->templateByKey($this->organization, 'lexoffice:tpl-dom');
        $this->assertNotNull($template);
        $this->assertCount(2, $template->licenceLines(), 'Domainzeilen sind Vorlagenpositionen');
        $this->assertSame($tld->id, (int) LexofficeRecurringTemplate::query()->firstOrFail()->lines()->first()?->lexoffice_article_id);

        $proposal = app(PlanLinkProposer::class)->propose($this->organization);
        $this->assertSame(2, $proposal['links']);
        $links = ResalePlanLink::query()->orderBy('line_position')->get();
        $this->assertSame([$kanzlei->id, $berlin->id], $links->map(static fn(ResalePlanLink $l): int => (int) $l->subscription_id)->all(), 'exakte Nennung: „beispiel-kanzlei.de“ nimmt nicht die Zeile von beispiel-kanzlei-berlin.de');
        $this->assertSame(0, ResalePlanLink::query()->where('subscription_id', $hamburg->id)->count());
        $kinds = array_count_values(array_column(app(PlanAudit::class)->findings($this->organization), 'kind'));
        $this->assertSame(1, $kinds[PlanAudit::SUBSCRIPTION_WITHOUT_PLAN] ?? 0, 'nur die Domain ohne Zeile bleibt ohne Vorlage');
        $this->assertArrayNotHasKey(PlanAudit::QUANTITY_MISMATCH, $kinds);
    }

    public function test_failed_execution_shows_whether_the_invoice_exists_and_is_paid(): void {
        // MVP-1441: Lexoffice meldet nur „fehlgeschlagen“ mit Text; ob die Rechnung dabei entstand, sagt der Spiegel.
        $admin = $this->orgAdmin();
        $exchange = $this->subscription('CNLCON00111', 'Exchange Online Plan 1', 1, '2025-10-18', 'lex:' . $this->exchange->id);
        $mailError = 'Die Serienrechnung konnte nicht per E-Mail versendet werden.';
        $this->fakeApi([
            $this->templateEntry('tpl-paid', 'ACTIVE', '2027-01-13', true, $mailError),
            $this->templateEntry('tpl-none', 'ACTIVE', '2027-02-01', true, $mailError),
            $this->templateEntry('tpl-paused', 'PAUSED', null, true, 'Mindestens eine Empfänger-E-Mail wurde aus dem Kontakt gelöscht.'),
        ], $this->exchangeLines(1));
        (new LexofficeRecurringTemplateSync($this->organization->id))->sync($this->organization);
        $voucher = static function (string $template, string $number, string $date, string $status) {
            $voucher = LexofficeVoucher::create([
                'organization_id' => app('currentOrganization')->id, 'external_id' => 'v-' . $number, 'contact_external_id' => self::CONTACT, 'voucher_type' => 'invoice', 'recurring_template_id' => $template,
                'voucher_status' => $status, 'voucher_number' => $number, 'voucher_date' => $date, 'total_amount' => 56.41, 'currency' => 'EUR', 'archived' => false, 'lines_synced_at' => now(),
            ]);
            LexofficeVoucherLine::create([
                'organization_id' => $voucher->organization_id, 'voucher_id' => $voucher->id, 'position' => 1, 'type' => 'service', 'external_article_id' => self::ARTICLE,
                'name' => 'Exchange Online (Plan 1)', 'quantity' => 12, 'unit_name' => 'Monat', 'unit_net' => '3.95', 'total_net' => '47.40', 'tax_rate' => 19, 'currency' => 'EUR',
            ]);
        };
        $voucher('tpl-paid', 'RE/2026/0501', '2026-01-13', 'paid');
        $voucher('tpl-paid', 'RE/2025/0499', '2025-01-13', 'paid');
        $voucher('tpl-paused', 'RE/2026/0500', '2026-05-01', 'open');

        $plans = app(RecurringPlans::class);
        $states = app(\App\Services\Reselling\Plan\TemplateExecutions::class)->statesFor($this->organization, $plans->templatesFor($this->organization));
        $this->assertSame('paid', $states['lexoffice:tpl-paid']->state);
        $this->assertSame('RE/2026/0501', $states['lexoffice:tpl-paid']->voucherNumber, 'die Rechnung im Fenster um „nächste Ausführung minus ein Jahr“, nicht die vom Vorjahr');
        $this->assertSame('missing', $states['lexoffice:tpl-none']->state);
        $this->assertSame('2026-02-01', $states['lexoffice:tpl-none']->expectedOn?->toDateString());
        $this->assertSame('open', $states['lexoffice:tpl-paused']->state, 'ohne nächste Ausführung zählt die jüngste Rechnung');

        // Befunde tragen den Stand, die Kontoseite zeigt ihn neben dem Abzeichen mit der Meldung als Tooltip.
        foreach (['tpl-paid', 'tpl-none', 'tpl-paused'] as $i => $key) {
            ResalePlanLink::query()->create(['organization_id' => $this->organization->id, 'subscription_id' => $exchange->id, 'plan_key' => 'lexoffice:' . $key, 'line_position' => 2, 'quantity' => 1, 'origin' => LinkOrigin::Confirmed,
                'note' => $key === 'tpl-none' ? 'RE/2025/0499' : null]);
        }
        $findings = array_values(array_filter(app(PlanAudit::class)->findings($this->organization), static fn(array $f): bool => $f['kind'] === PlanAudit::LAST_FAILED));
        $this->assertCount(3, $findings);
        $byKey = [];
        foreach ($findings as $finding) {
            $byKey[$finding['template']?->key] = $finding['params']['state'];
        }
        $this->assertSame(__('resale.plan.execution.paid', ['number' => 'RE/2026/0501', 'date' => '13.01.2026']), $byKey['lexoffice:tpl-paid']);
        $this->assertSame(__('resale.plan.execution.missing_expected', ['expected' => '01.02.2026']), $byKey['lexoffice:tpl-none']);
        $this->assertSame(__('resale.plan.execution.open', ['number' => 'RE/2026/0500', 'date' => '01.05.2026']), $byKey['lexoffice:tpl-paused']);
        $this->actingAs($admin)->get(route('finance.resale.accounts.show', 'qualityhosting:CNL00010'))->assertOk()
            ->assertSee(__('resale.plan.execution.paid', ['number' => 'RE/2026/0501', 'date' => '13.01.2026']))
            ->assertSee(__('resale.plan.execution.missing_expected', ['expected' => '01.02.2026']))
            ->assertSee('title="' . $mailError . '"', false)
            // Belege sind erreichbar (Pilot 2026-11-01): Stand und Notiz am Bezug öffnen den Belegdialog.
            ->assertSee(route('finance.resale.vouchers.show', ['source' => $states['lexoffice:tpl-paid']->sourceKey, 'voucher' => $states['lexoffice:tpl-paid']->voucherKey]), false)
            ->assertSee('RE/2025/0499</a>', false);
        $this->assertNotNull($states['lexoffice:tpl-paid']->voucherKey);
    }

    /**
     * @param  list<array<string, mixed>>  $entries
     * @param  list<array<string, mixed>>  $lineItems
     * @param  array<string, mixed>  $extra
     */
    private function fakeApi(array $entries, array $lineItems, array $extra = []): void {
        $stubs = [];
        foreach ($entries as $entry) {
            $stubs['https://api.lexware.io/v1/recurring-templates/' . $entry['id']] = FakePluginHttp::response($entry + ['lineItems' => $lineItems, 'taxConditions' => ['taxType' => 'net'], 'introduction' => 'Microsoft Dienste']);
        }
        $stubs['https://api.lexware.io/v1/recurring-templates?*'] = FakePluginHttp::response([
            'content' => $entries, 'first' => true, 'last' => true, 'totalPages' => 1, 'totalElements' => count($entries), 'numberOfElements' => count($entries), 'size' => 250, 'number' => 0, 'sort' => [],
        ]);
        FakePluginHttp::fake($stubs + $extra);
    }

    /** @return list<array<string, mixed>> */
    private function exchangeLines(int $count): array {
        $lines = [['type' => 'text', 'name' => 'Lizenzen für das laufende Jahr']];
        for ($i = 0; $i < $count; $i++) {
            $lines[] = ['type' => 'service', 'id' => self::ARTICLE, 'name' => 'Exchange Online (Plan 1)', 'quantity' => 12, 'unitName' => 'Monat', 'unitPrice' => ['currency' => 'EUR', 'netAmount' => 3.95, 'taxRatePercentage' => 19.0]];
        }

        return $lines;
    }

    public function test_templates_are_mirrored_linked_to_subscriptions_and_audited(): void {
        $admin = $this->orgAdmin();
        $exchange = $this->subscription('CNLCON00111', 'Exchange Online Plan 1', 5, '2025-10-18', 'lex:' . $this->exchange->id);
        $teams = $this->subscription('CNLCON00108', 'Microsoft Teams Essentials', 1, '2025-11-09', null);
        $this->fakeApi([$this->templateEntry('tpl-1')], $this->exchangeLines(5));

        $result = (new LexofficeRecurringTemplateSync($this->organization->id))->sync($this->organization);

        $this->assertSame(1, $result['read']);
        $this->assertSame(1, $result['created']);
        $this->assertSame(5, $result['lines'], 'die Textposition zählt nicht');
        $template = LexofficeRecurringTemplate::query()->firstOrFail();
        $this->assertSame($this->schub->id, $template->customer_id, 'Kunde über die Kontaktverknüpfung');
        $this->assertSame('ACTIVE', $template->execution_status->value);
        $this->assertSame('2027-10-18', $template->next_execution_on?->toDateString());
        $this->assertSame('2026-10-18', $template->last_execution_on?->toDateString(), 'lexoffice-php-sdk < 2.1 verwarf lastExecutionDate');
        $this->assertSame(5, $template->lines()->count());
        $this->assertSame($this->exchange->id, (int) $template->lines()->first()?->lexoffice_article_id);

        // Plan-Quelle: eine Vorlage mit fünf Lizenzpositionen à einer Lizenz.
        $plans = app(RecurringPlans::class);
        $planTemplate = $plans->templateByKey($this->organization, 'lexoffice:tpl-1');
        $this->assertNotNull($planTemplate);
        $this->assertCount(5, $planTemplate->licenceLines());
        $this->assertSame(1.0, $planTemplate->licenceLines()[0]->licences(12));
        $this->assertSame(12, $planTemplate->intervalMonths());

        // Zuordnung: alle fünf Positionen an das Exchange-Abo (Artikelschlüssel), Teams bleibt ohne Vorlage.
        $proposal = app(PlanLinkProposer::class)->propose($this->organization);
        $this->assertSame(5, $proposal['links']);
        $this->assertSame(0, $proposal['unmatched']);
        $links = ResalePlanLink::query()->where('subscription_id', $exchange->id)->get();
        $this->assertCount(5, $links);
        $this->assertSame(5, (int) $links->sum('quantity'));
        $this->assertSame(LinkOrigin::Proposed, $links->first()?->origin);
        $this->assertSame([$exchange->id], array_keys($plans->plannedShares($this->organization)));

        // Prüfregeln: Teams ohne Vorlage; Exchange vollständig (keine Mengenabweichung).
        $findings = app(PlanAudit::class)->findings($this->organization);
        $kinds = array_count_values(array_column($findings, 'kind'));
        $this->assertSame(1, $kinds[PlanAudit::SUBSCRIPTION_WITHOUT_PLAN] ?? 0);
        $this->assertArrayNotHasKey(PlanAudit::QUANTITY_MISMATCH, $kinds);
        $this->assertArrayNotHasKey(PlanAudit::PLAN_WITHOUT_SUBSCRIPTION, $kinds);
        $items = iterator_to_array(app(PlanWorkItemSource::class)->items($admin, $this->organization), false);
        $this->assertCount(1, $items);
        $this->assertSame(1, $items[0]->count);
        // MVP-1439: entwirft der Serienlauf des Registers die Rechnungen des Empfängers, fehlt keine Vorlage.
        Setting::set(ResaleDraftRun::SETTING_ENABLED, true, SettingScope::Organization, $this->organization);
        Setting::set(ResaleDraftRun::SETTING_EXTERNAL_ENABLED, true, SettingScope::Organization, $this->organization);
        $covered = array_count_values(array_column(app(PlanAudit::class)->findings($this->organization), 'kind'));
        $this->assertArrayNotHasKey(PlanAudit::SUBSCRIPTION_WITHOUT_PLAN, $covered, 'Serienlauf des Registers deckt das Abo ohne Vorlage');
        Setting::set(ResaleDraftRun::SETTING_ENABLED, false, SettingScope::Organization, $this->organization);
        Setting::set(ResaleDraftRun::SETTING_EXTERNAL_ENABLED, false, SettingScope::Organization, $this->organization);
        $this->assertSame(1, array_count_values(array_column(app(PlanAudit::class)->findings($this->organization), 'kind'))[PlanAudit::SUBSCRIPTION_WITHOUT_PLAN] ?? 0);

        // Rechnungsvorschlag lässt die geplanten Perioden aus — Teams bleibt drin.
        $open = app(ResaleInvoiceDraftService::class)->openPeriodsFor($this->schub);
        $this->assertSame([$teams->id], $open->pluck('subscription_id')->unique()->values()->all());

        // Lizenzkonto zeigt die Vorlage; bestätigen und lösen.
        $page = $this->actingAs($admin)->get(route('finance.resale.accounts.show', 'qualityhosting:CNL00010'))->assertOk();
        $page->assertSee(__('resale.plan.title'))->assertSee('Rechnung Exchange')->assertSee(__('resale.plan.finding.subscription_without_plan_short'));
        // Voll zugeordnete Positionen bieten keine Auswahl mehr an (Pilot 2026-10-31); die Zuordnung steht als Block mit dem Abo als Titel.
        $page->assertSee(__('resale.plan.fully_assigned'))->assertDontSee('<select name="subscription_id" class="select select-xs', false)->assertSee('Exchange Online Plan 1');
        $first = $links->first();
        $this->actingAs($admin)->post(route('finance.resale.accounts.plan.store', 'qualityhosting:CNL00010'), [
            'subscription_id' => $exchange->sqid, 'plan_key' => 'lexoffice:tpl-1', 'line_position' => $first->line_position, 'quantity' => 1,
        ])->assertRedirect()->assertSessionHas('success');
        $this->assertSame(LinkOrigin::Confirmed, $first->fresh()?->origin);
        // Ein zweiter Vorschlagslauf lässt die bestätigte Zuordnung stehen und ersetzt nur Vorschläge.
        app(PlanLinkProposer::class)->propose($this->organization);
        $this->assertSame(1, ResalePlanLink::query()->where('origin', LinkOrigin::Confirmed->value)->count());
        $this->assertSame(5, ResalePlanLink::query()->where('subscription_id', $exchange->id)->count());
        $this->actingAs($admin)->delete(route('finance.resale.accounts.plan.destroy', $first->sqid))->assertRedirect();
        $this->assertNull($first->fresh());

        // Zweiter Sync ohne Änderung: kein Detailabruf nötig, nichts doppelt; verschwundene Vorlage → beendet.
        $this->assertSame(1, (new LexofficeRecurringTemplateSync($this->organization->id))->sync($this->organization)['updated']);
        $this->fakeApi([], []);
        $gone = (new LexofficeRecurringTemplateSync($this->organization->id))->sync($this->organization);
        $this->assertSame(1, $gone['ended']);
        $this->assertSame('ENDED', $template->fresh()?->execution_status->value);
        $kinds = array_count_values(array_column(app(PlanAudit::class)->findings($this->organization), 'kind'));
        $this->assertSame(1, $kinds[PlanAudit::PLAN_PAUSED] ?? 0, 'beendete Vorlage bei laufendem Abo');
    }

    public function test_rump_term_line_is_one_licence_and_an_oversized_auto_link_is_trimmed(): void {
        $exchange = $this->subscription('CNLCON00140', 'Exchange Online Plan 1', 4, '2025-10-18', 'lex:' . $this->exchange->id);
        // Vorlage auf eine Rumpflaufzeit umgebaut: halbjährlich, je Position sieben Monate.
        $entry = $this->templateEntry('tpl-rump');
        $entry['recurringTemplateSettings']['executionInterval'] = 'BIANNUALLY';
        $lines = array_map(static fn(array $line): array => isset($line['quantity']) ? ['quantity' => 7] + $line : $line, $this->exchangeLines(4));
        $this->fakeApi([$entry], $lines);
        (new LexofficeRecurringTemplateSync($this->organization->id))->sync($this->organization);

        $template = app(RecurringPlans::class)->templateByKey($this->organization, 'lexoffice:tpl-rump');
        $this->assertNotNull($template);
        $this->assertSame(6, $template->intervalMonths());
        $first = $template->licenceLines()[0];
        $this->assertSame(1.0, $first->licences(6), 'sieben Monate sind eine Lizenz, nicht sieben');
        $this->assertSame(7.0, $first->licences(1), 'monatlich bleibt die Menge die Lizenzzahl');

        // Altbestand: die erste Position trägt automatisch alle vier Lizenzen des Abos.
        ResalePlanLink::query()->create([
            'organization_id' => $this->organization->id, 'subscription_id' => $exchange->id, 'plan_key' => 'lexoffice:tpl-rump',
            'line_position' => $first->position, 'quantity' => 4, 'origin' => LinkOrigin::Auto, 'confirmed_at' => now(),
        ]);

        app(PlanLinkProposer::class)->propose($this->organization);

        $links = ResalePlanLink::query()->where('subscription_id', $exchange->id)->orderBy('line_position')->get();
        $this->assertCount(4, $links, 'jede Position trägt eine Lizenz');
        $this->assertSame([1, 1, 1, 1], $links->pluck('quantity')->map(static fn($q): int => (int) $q)->all());
    }

    public function test_template_ending_soon_is_reported_while_the_subscription_continues(): void {
        $running = $this->subscription('CNLCON00150', 'Exchange Online Plan 1', 1, '2025-10-18', 'lex:' . $this->exchange->id);
        $ending = $this->subscription('CNLCON00151', 'Exchange Online Plan 1', 1, '2025-11-01', 'lex:' . $this->exchange->id);
        $ending->forceFill(['ends_on' => '2026-12-20', 'status' => 'cancelled'])->save();
        $entry = $this->templateEntry('tpl-end');
        $entry['recurringTemplateSettings']['endDate'] = '2026-12-15T00:00:00.000+01:00';
        $this->fakeApi([$entry], $this->exchangeLines(2));
        (new LexofficeRecurringTemplateSync($this->organization->id))->sync($this->organization);
        app(PlanLinkProposer::class)->propose($this->organization);
        $this->assertSame(2, ResalePlanLink::query()->count());

        $ends = static fn(array $findings): array => array_values(array_filter($findings, static fn(array $f): bool => $f['kind'] === PlanAudit::PLAN_ENDS));
        $found = $ends(app(PlanAudit::class)->findings($this->organization));
        $this->assertCount(1, $found, 'das Abo, das mit der Vorlage endet, fehlt nichts');
        $this->assertSame($running->id, $found[0]['subscription']?->id);
        $this->assertSame('15.12.2026', $found[0]['params']['date']);

        // Mehr als die Vorwarnzeit entfernt: noch kein Befund.
        $this->assertSame([], $ends(app(PlanAudit::class)->findings($this->organization, null, \Carbon\CarbonImmutable::parse('2026-07-18'))));
    }

    public function test_cancelled_subscription_reports_a_template_running_after_its_end_from_the_cancellation(): void {
        $admin = $this->orgAdmin();
        // Gekündigt zum Ende des nächsten Lizenzjahrs: die Ausführung am 18.10.2027 ist noch richtig, erst die am
        // 18.10.2028 nicht. Gemeldet wird ab der Kündigung, nicht erst nach dem letzten regulären Lauf (MVP-2033).
        $first = $this->subscription('CNLCON00170', 'Exchange Online Plan 1', 1, '2025-10-18', 'lex:' . $this->exchange->id);
        $second = $this->subscription('CNLCON00171', 'Exchange Online Plan 1', 1, '2025-10-18', 'lex:' . $this->exchange->id);
        $first->forceFill(['ends_on' => '2028-10-17', 'status' => 'cancelled', 'renewal' => 'cancel'])->save();
        $this->fakeApi([$this->templateEntry('tpl-kuendigung')], $this->exchangeLines(2));
        (new LexofficeRecurringTemplateSync($this->organization->id))->sync($this->organization);
        app(PlanLinkProposer::class)->propose($this->organization);
        $this->assertSame(2, ResalePlanLink::query()->count());

        $afterEnd = fn(): array => array_values(array_filter(app(PlanAudit::class)->findings($this->organization), static fn(array $f): bool => $f['kind'] === PlanAudit::PLAN_AFTER_END));
        $found = $afterEnd();
        $this->assertCount(1, $found);
        $this->assertSame($first->id, $found[0]['subscription']?->id);
        $this->assertSame('18.10.2028', $found[0]['params']['date']);
        $this->assertSame('2028-10-18', $found[0]['due']?->toDateString(), 'fällig zur ersten Ausführung nach dem Ende');
        $this->assertSame(__('resale.plan.finding.plan_after_end_shared', ['count' => 1]), $found[0]['params']['decision'], 'das zweite Abo läuft über dieselbe Vorlage weiter');

        $this->actingAs($admin)->get(route('finance.resale.show', $first->sqid))->assertOk()
            ->assertSee(__('resale.plan.runs_after_end', ['date' => '18.10.2028']));
        $this->actingAs($admin)->get(route('finance.resale.show', $second->sqid))->assertOk()
            ->assertDontSee(__('resale.plan.runs_after_end', ['date' => '18.10.2028']));

        // Beide gekündigt: die Vorlage kann enden.
        $second->forceFill(['ends_on' => '2028-10-17', 'status' => 'cancelled', 'renewal' => 'cancel'])->save();
        app(\App\Services\Reselling\Register\ResaleRequestMemo::class)->forget(); // neuer Request: die Bestandssignatur sieht die eingefrorene Zeit nicht
        $found = $afterEnd();
        $this->assertCount(2, $found);
        foreach ($found as $finding) {
            $this->assertSame(__('resale.plan.finding.plan_after_end_alone', ['end' => '17.10.2028']), $finding['params']['decision']);
        }
        $this->actingAs($admin)->get(route('finance.resale.accounts.show', 'qualityhosting:CNL00010'))->assertOk()
            ->assertSee(__('resale.plan.finding.plan_after_end_short'))
            ->assertSee(__('resale.plan.finding.plan_after_end_alone', ['end' => '17.10.2028']));

        // Enddatum der Vorlage zum Vertragsende: kein Befund mehr.
        $entry = $this->templateEntry('tpl-kuendigung');
        $entry['updatedDate'] = '2026-10-26T10:00:00.000+02:00';
        $entry['recurringTemplateSettings']['endDate'] = '2028-10-17T00:00:00.000+02:00';
        $this->fakeApi([$entry], $this->exchangeLines(2));
        (new LexofficeRecurringTemplateSync($this->organization->id))->sync($this->organization);
        $this->assertSame('2028-10-17', app(RecurringPlans::class)->templateByKey($this->organization, 'lexoffice:tpl-kuendigung')?->endsOn?->toDateString());
        $this->assertSame([], $afterEnd());
    }

    public function test_template_billing_an_ended_product_is_reported_with_the_switch_and_before_the_run(): void {
        // Produktwechsel: das Postfach endete im Sommer, seitdem läuft ein anderes Produkt — die Vorlage berechnet weiter das alte.
        $old = $this->subscription('CNLCON00160', 'Exchange Online Plan 1', 1, '2024-07-01', 'lex:' . $this->exchange->id);
        $old->forceFill(['ends_on' => '2026-06-30', 'status' => 'ended'])->save();
        $standard = LexofficeArticle::create([
            'organization_id' => $this->organization->id, 'external_id' => 'art-bs', 'name' => 'Microsoft 365 Business Standard', 'article_number' => 'ART-BS',
            'type' => 'SERVICE', 'unit_name' => 'Monat', 'net_unit_price' => '11.70', 'currency' => 'EUR', 'vat_rate' => '19', 'synced_at' => now(),
        ]);
        $this->subscription('CNLCON00161', 'Microsoft 365 Business Standard', 1, '2026-07-01', 'lex:' . $standard->id);
        $this->fakeApi([$this->templateEntry('tpl-alt', 'ACTIVE', '2026-11-10')], $this->exchangeLines(1));
        (new LexofficeRecurringTemplateSync($this->organization->id))->sync($this->organization);
        app(PlanLinkProposer::class)->propose($this->organization);

        $audit = app(PlanAudit::class);
        $byKind = collect($audit->findings($this->organization))->groupBy('kind');
        $this->assertFalse($byKind->has(PlanAudit::PLAN_WITHOUT_SUBSCRIPTION), 'der genauere Befund ersetzt „Vorlage ohne Abo“');
        $finding = $byKind->get(PlanAudit::PLAN_ENDED_PRODUCT)?->first();
        $this->assertNotNull($finding);
        $this->assertSame('30.06.2026', $finding['params']['end']);
        $this->assertStringContainsString('Microsoft 365 Business Standard', (string) $finding['params']['hint']);
        $this->assertSame('2026-11-10', $finding['due']?->toDateString());
        $this->assertSame(47.40, $finding['amount']);

        // Die Vorlage führt in 15 Tagen aus: Aufgabe im Überblick mit Betrag.
        $due = $audit->dueSoon($this->organization);
        $this->assertGreaterThanOrEqual(1, $due['count']);
        $this->assertSame(47.40, $due['amount'], 'die Position zählt mit ihrem Betrag einmal');
        $this->assertSame($this->schub->id, $due['customer_id']);
        $task = collect(app(\App\Services\Reselling\Register\ResaleOverview::class)->build($this->organization)['tasks'])->firstWhere('key', 'plan_due');
        $this->assertNotNull($task);
        $this->assertStringContainsString('47,40', (string) $task['detail']);
    }

    public function test_template_price_differing_from_the_subscription_is_reported(): void {
        $this->subscription('CNLCON00170', 'Exchange Online Plan 1', 1, '2025-10-18', 'lex:' . $this->exchange->id);
        $lines = array_map(static fn(array $line): array => isset($line['unitPrice']) ? ['unitPrice' => ['currency' => 'EUR', 'netAmount' => 3.0, 'taxRatePercentage' => 19.0]] + $line : $line, $this->exchangeLines(1));
        $this->fakeApi([$this->templateEntry('tpl-preis')], $lines);
        (new LexofficeRecurringTemplateSync($this->organization->id))->sync($this->organization);
        app(PlanLinkProposer::class)->propose($this->organization);

        $finding = collect(app(PlanAudit::class)->findings($this->organization))->firstWhere('kind', PlanAudit::PRICE_OFF);
        $this->assertNotNull($finding, '12 × 3,00 € gegen 47,40 € Verkaufspreis');
        $this->assertStringContainsString('36,00', (string) $finding['params']['plan']);
        $this->assertStringContainsString('47,40', (string) $finding['params']['subscription']);
    }

    public function test_mismatched_quantity_and_template_without_subscription_are_reported(): void {
        $this->subscription('CNLCON00111', 'Exchange Online Plan 1', 9, '2025-10-18', 'lex:' . $this->exchange->id);
        $this->fakeApi([$this->templateEntry('tpl-1')], $this->exchangeLines(5));
        (new LexofficeRecurringTemplateSync($this->organization->id))->sync($this->organization);
        app(PlanLinkProposer::class)->propose($this->organization);

        $kinds = array_count_values(array_column(app(PlanAudit::class)->findings($this->organization), 'kind'));
        $this->assertSame(1, $kinds[PlanAudit::QUANTITY_MISMATCH] ?? 0, 'Vorlage berechnet 5, Abo hat 9');

        // Vorlage für einen Kontakt ohne Kunde und ohne Abo → Position ohne Abo.
        $this->fakeApi([$this->templateEntry('tpl-1'), ['title' => 'Rechnung Andere', 'address' => ['contactId' => 'c-other', 'name' => 'Andere GmbH']] + $this->templateEntry('tpl-2')], $this->exchangeLines(1));
        (new LexofficeRecurringTemplateSync($this->organization->id))->sync($this->organization);
        app(PlanLinkProposer::class)->propose($this->organization);
        $kinds = array_count_values(array_column(app(PlanAudit::class)->findings($this->organization), 'kind'));
        $this->assertGreaterThanOrEqual(1, $kinds[PlanAudit::PLAN_WITHOUT_SUBSCRIPTION] ?? 0);
    }

    public function test_subscription_can_be_created_from_a_template_line_and_keeps_the_link(): void {
        $admin = $this->orgAdmin();
        $this->fakeApi([$this->templateEntry('tpl-1')], $this->exchangeLines(2));
        (new LexofficeRecurringTemplateSync($this->organization->id))->sync($this->organization);

        $planTemplate = app(RecurringPlans::class)->templateByKey($this->organization, 'lexoffice:tpl-1');
        $this->assertNotNull($planTemplate);
        $position = $planTemplate->licenceLines()[0]->position;
        // Beginn = nächste Ausführung minus Intervall (18.10.2027 → 18.10.2026), Preis je Lizenz und Jahr = 12 × 3,95.
        $dialog = $this->actingAs($admin)->get(route('finance.resale.create', ['plan' => 'lexoffice:tpl-1', 'position' => $position]))->assertOk();
        $dialog->assertSee('Exchange Online (Plan 1)')->assertSee('name="plan_key"', false)->assertSee('value="2026-10-18"', false)->assertSee('value="47.40"', false);

        $this->actingAs($admin)->post(route('finance.resale.store'), [
            'kind' => 'license', 'provider' => 'manual', 'label' => 'Exchange Online (Plan 1)', 'holder' => 'customer', 'customer_id' => $this->schub->sqid,
            'quantity' => 1, 'starts_on' => '2025-10-18', 'term_months' => 12, 'interval' => 'yearly', 'renewal' => 'auto', 'status' => 'active', 'sale_unit_price' => '47.40',
            'plan_key' => 'lexoffice:tpl-1', 'plan_position' => $position,
        ])->assertRedirect();
        $subscription = ResaleSubscription::query()->where('provider', 'manual')->firstOrFail();
        $link = ResalePlanLink::query()->where('subscription_id', $subscription->id)->firstOrFail();
        $this->assertSame('lexoffice:tpl-1', $link->plan_key);
        $this->assertSame($position, $link->line_position);
        $this->assertSame(LinkOrigin::Manual, $link->origin);
        $this->actingAs($admin)->get(route('finance.resale.show', $subscription->sqid))->assertOk()->assertSee(__('resale.plan.planned_by', ['title' => 'Rechnung Exchange', 'date' => '18.10.2027']));
        // Über den Editor angelegt (Sicherheitsaudit 2026-11-02, sec-04): bestätigt und mit Audit.
        $this->assertNotNull($link->confirmed_at);
        $this->assertDatabaseHas('audit_logs', ['event' => 'resale_plan_link.saved', 'auditable_id' => $link->id]);
    }

    /** Sicherheitsaudit 2026-11-02, sec-04: „Abo aus Vorlage anlegen“ schreibt die Zuordnung nicht mehr am Editor vorbei. */
    public function test_subscription_from_a_template_line_respects_the_free_licences_and_known_positions(): void {
        $admin = $this->orgAdmin();
        $this->fakeApi([$this->templateEntry('tpl-1')], $this->exchangeLines(2));
        (new LexofficeRecurringTemplateSync($this->organization->id))->sync($this->organization);
        $planTemplate = app(RecurringPlans::class)->templateByKey($this->organization, 'lexoffice:tpl-1');
        $this->assertNotNull($planTemplate);
        $position = $planTemplate->licenceLines()[0]->position;
        $payload = [
            'kind' => 'license', 'provider' => 'manual', 'label' => 'Exchange Online (Plan 1)', 'holder' => 'customer', 'customer_id' => $this->schub->sqid,
            'starts_on' => '2025-10-18', 'term_months' => 12, 'interval' => 'yearly', 'renewal' => 'auto', 'status' => 'active', 'sale_unit_price' => '47.40',
            'plan_key' => 'lexoffice:tpl-1',
        ];

        // Die Position hat eine Lizenz (12 Monate): drei Lizenzen übersteigen sie, Position 99 gibt es nicht, ohne Position fehlt die Angabe.
        $this->actingAs($admin)->post(route('finance.resale.store'), $payload + ['quantity' => 3, 'plan_position' => $position])
            ->assertSessionHasErrors(['quantity' => __('resale.plan.error.quantity', ['free' => 1])]);
        $this->actingAs($admin)->post(route('finance.resale.store'), $payload + ['quantity' => 1, 'plan_position' => 99])
            ->assertSessionHasErrors(['plan_key' => __('resale.plan.error.line')]);
        $this->actingAs($admin)->post(route('finance.resale.store'), $payload + ['quantity' => 1])->assertSessionHasErrors('plan_position');
        $this->assertSame(0, ResaleSubscription::query()->where('provider', 'manual')->count(), 'kein Abo ohne gültige Zuordnung');
        $this->assertSame(0, ResalePlanLink::query()->count());

        // Eine Lizenz passt; das zweite Abo an derselben Position findet nichts mehr frei.
        $this->actingAs($admin)->post(route('finance.resale.store'), $payload + ['quantity' => 1, 'plan_position' => $position])->assertSessionHasNoErrors();
        $this->assertSame(1, (int) ResalePlanLink::query()->where('plan_key', 'lexoffice:tpl-1')->sum('quantity'));
        $this->actingAs($admin)->post(route('finance.resale.store'), $payload + ['quantity' => 1, 'plan_position' => $position, 'external_id' => 'zweit'])
            ->assertSessionHasErrors(['quantity' => __('resale.plan.error.quantity', ['free' => 0])]);
        $this->assertSame(1, ResaleSubscription::query()->where('provider', 'manual')->count());
    }

    public function test_voucher_line_sync_stores_the_recurring_template_reference(): void {
        $voucher = LexofficeVoucher::create([
            'organization_id' => $this->organization->id, 'external_id' => 'v-9011', 'contact_external_id' => self::CONTACT, 'voucher_type' => 'invoice',
            'voucher_status' => 'open', 'voucher_number' => 'RE/2026/9011', 'voucher_date' => '2026-10-18', 'total_amount' => 282.03, 'currency' => 'EUR', 'archived' => false,
        ]);
        FakePluginHttp::fake([
            'https://api.lexware.io/v1/invoices/v-9011' => FakePluginHttp::response([
                'id' => 'v-9011', 'voucherNumber' => 'RE/2026/9011', 'recurringTemplateId' => 'tpl-1', 'totalPrice' => ['currency' => 'EUR', 'totalNetAmount' => 237.0],
                'taxConditions' => ['taxType' => 'net'], 'lineItems' => $this->exchangeLines(5), 'address' => ['contactId' => self::CONTACT, 'name' => 'Schub'],
            ]),
        ]);

        (new LexofficeVoucherLineSync($this->organization->id))->syncVoucher($voucher);

        $this->assertSame('tpl-1', $voucher->fresh()?->recurring_template_id);
        $line = app(\App\Services\Reselling\Mirror\InvoiceMirror::class)->linesFor($this->organization, [$this->schub->id])->first();
        $this->assertSame('lexoffice:tpl-1', $line?->planKey);
    }

    /**
     * Partner mit mehreren Endkunden (Pilot 2026-10-27, Nordlicht Systems): Name und
     * Artikel reichen nicht, die Rechnung aus der Vorlage führt zum Abo; das
     * Konto heißt nach dem Halter und zeigt nur Vorlagen mit Bezug zu ihm; ein
     * beendetes Altabo „über Partner" zieht die Partner-Vorlagen nicht in ein
     * fremdes Konto.
     */
    public function test_partner_templates_are_linked_through_their_invoices_and_stay_out_of_other_accounts(): void {
        $admin = $this->orgAdmin();
        $nordlicht = Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Nordlicht Systems GmbH']);
        ExternalReference::create([
            'organization_id' => $this->organization->id, 'plugin_id' => LexofficePlugin::ID, 'external_type' => LexofficePlugin::EXT_TYPE_CONTACT,
            'external_id' => 'c-nordlicht', 'referenceable_type' => $nordlicht->getMorphClass(), 'referenceable_id' => $nordlicht->getKey(),
        ]);
        $badhaus = ForeignCustomer::factory()->create(['organization_id' => $this->organization->id, 'customer_id' => $nordlicht->id, 'name' => 'Badhaus Bäder', 'company' => 'Badhaus Bäder GmbH']);
        $meyer = ForeignCustomer::factory()->create(['organization_id' => $this->organization->id, 'customer_id' => $nordlicht->id, 'name' => 'Berg und Tal', 'company' => 'Berg und Tal GmbH']);
        $zahlenwerk = Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Steuerberater C. Zahlenwerk']);
        $zahlenwerkViaNordlicht = ForeignCustomer::factory()->create(['organization_id' => $this->organization->id, 'customer_id' => $nordlicht->id, 'name' => 'Steuerbüro Zahlenwerk', 'company' => 'Steuerbüro Zahlenwerk']);
        $endCustomer = function (string $externalId, string $account, ForeignCustomer $holder): ResaleSubscription {
            $subscription = ResaleSubscription::query()->create([
                'organization_id' => $this->organization->id, 'kind' => 'license', 'provider' => 'qualityhosting', 'external_id' => $externalId, 'provider_account' => $account,
                'company_name' => $holder->company, 'label' => 'Exchange Online Plan 1', 'foreign_customer_id' => $holder->id, 'article_ref' => 'lex:' . $this->exchange->id,
                'quantity' => 1, 'starts_on' => '2025-10-18', 'term_months' => 12, 'interval' => 'yearly', 'renewal' => 'auto', 'status' => 'active', 'currency' => 'EUR', 'sale_unit_price' => '47.40',
            ]);
            (new PeriodPlanner)->sync($subscription);

            return $subscription;
        };
        $badhausSubscription = $endCustomer('CNLCON00160', 'CNL00020', $badhaus);
        $meyerSubscription = $endCustomer('CNLCON00170', 'CNL00021', $meyer);
        // Zahlenwerk: aktiv direkt, dazu ein beendetes Altabo als Endkunde von Nordlicht im selben Konto.
        ResaleSubscription::query()->create([
            'organization_id' => $this->organization->id, 'kind' => 'license', 'provider' => 'qualityhosting', 'external_id' => 'CNLCON00121', 'provider_account' => 'CNL00022',
            'company_name' => 'Steuerbüro Zahlenwerk', 'label' => 'Exchange Online Plan 1', 'customer_id' => $zahlenwerk->id, 'article_ref' => 'lex:' . $this->exchange->id,
            'quantity' => 1, 'starts_on' => '2025-09-17', 'term_months' => 12, 'interval' => 'yearly', 'renewal' => 'auto', 'status' => 'active', 'currency' => 'EUR', 'sale_unit_price' => '47.40',
        ]);
        ResaleSubscription::query()->create([
            'organization_id' => $this->organization->id, 'kind' => 'license', 'provider' => 'telekom_marketplace', 'external_id' => 'alt-zahlenwerk', 'provider_account' => 'CNL00022',
            'company_name' => 'Steuerbüro Zahlenwerk', 'label' => 'Exchange Online Plan 1', 'foreign_customer_id' => $zahlenwerkViaNordlicht->id, 'article_ref' => 'lex:' . $this->exchange->id,
            'quantity' => 1, 'starts_on' => '2021-09-17', 'ends_on' => '2022-09-17', 'term_months' => 12, 'interval' => 'yearly', 'renewal' => 'cancel', 'status' => 'ended', 'currency' => 'EUR', 'sale_unit_price' => '47.40',
        ]);

        // Zwei Vorlagen an Nordlicht mit derselben Position — ohne Endkundennamen.
        $nordlichtAddress = ['contactId' => 'c-nordlicht', 'name' => 'Nordlicht Systems GmbH'];
        $this->fakeApi([
            ['title' => 'Rechnung Badhaus-Vorlage', 'address' => $nordlichtAddress] + $this->templateEntry('tpl-k'),
            ['title' => 'Rechnung Meyer-Vorlage', 'address' => $nordlichtAddress] + $this->templateEntry('tpl-m'),
        ], $this->exchangeLines(1));
        (new LexofficeRecurringTemplateSync($this->organization->id))->sync($this->organization);
        $templateLine = LexofficeRecurringTemplate::query()->where('external_id', 'tpl-k')->firstOrFail()->lines()->firstOrFail();

        // Die letzte Rechnung aus tpl-k ist der Badhaus-Periode zugeordnet.
        $voucher = LexofficeVoucher::create([
            'organization_id' => $this->organization->id, 'external_id' => 'v-1140', 'contact_external_id' => 'c-nordlicht', 'voucher_type' => 'invoice', 'recurring_template_id' => 'tpl-k',
            'voucher_status' => 'paid', 'voucher_number' => 'RE/2026/1140', 'voucher_date' => '2026-10-18', 'total_amount' => 56.41, 'currency' => 'EUR', 'archived' => false, 'lines_synced_at' => now(),
        ]);
        $voucherLine = LexofficeVoucherLine::create([
            'organization_id' => $this->organization->id, 'voucher_id' => $voucher->id, 'position' => $templateLine->position, 'type' => 'service',
            'external_article_id' => self::ARTICLE, 'lexoffice_article_id' => $this->exchange->id, 'name' => 'Exchange Online (Plan 1)',
            'quantity' => 12, 'unit_name' => 'Monat', 'unit_net' => '3.95', 'total_net' => '47.40', 'tax_rate' => 19, 'currency' => 'EUR',
        ]);
        $period = $badhausSubscription->periods()->whereDate('starts_on', '2026-10-18')->firstOrFail();
        ResalePeriodLink::query()->create([
            'organization_id' => $this->organization->id, 'period_id' => $period->id, 'subscription_id' => $badhausSubscription->id, 'linkable_type' => $voucherLine->getMorphClass(), 'linkable_id' => $voucherLine->id,
            'voucher_number' => 'RE/2026/1140', 'voucher_date' => '2026-10-18', 'quantity' => 1, 'months' => 12, 'currency' => 'EUR', 'origin' => 'auto', 'confirmed_at' => now(),
        ]);

        $proposal = app(PlanLinkProposer::class)->propose($this->organization);

        $link = ResalePlanLink::query()->where('plan_key', 'lexoffice:tpl-k')->sole();
        $this->assertSame($badhausSubscription->id, (int) $link->subscription_id, 'Rechnungsbezug schlägt die Mehrdeutigkeit zweier Endkunden');
        $this->assertSame('RE/2026/1140', $link->note);
        $this->assertSame(0, ResalePlanLink::query()->where('plan_key', 'lexoffice:tpl-m')->count(), 'ohne Rechnung und ohne Namen kein Vorschlag');
        $this->assertSame(1, $proposal['unmatched']);
        $this->assertSame(0, ResalePlanLink::query()->where('subscription_id', $meyerSubscription->id)->count());

        // Konten: Name ist der Halter, der Partner steht dabei; nur Vorlagen mit Bezug erscheinen.
        $groups = app(LicenseAccounts::class)->groups($this->organization);
        $badhausGroup = $groups['qualityhosting:CNL00020'];
        $this->assertSame('Badhaus Bäder', $badhausGroup->name());
        $this->assertSame($nordlicht->id, $badhausGroup->partner()?->id);
        $this->assertSame($nordlicht->id, $badhausGroup->customer()?->id, 'Rechnungsempfänger bleibt der Partner');
        $this->assertSame('Steuerberater C. Zahlenwerk', $groups['qualityhosting:CNL00022']->name());
        $this->assertNull($groups['qualityhosting:CNL00022']->partner());

        $index = $this->actingAs($admin)->get(route('finance.resale.accounts.index'))->assertOk();
        $index->assertSee('Badhaus Bäder')->assertSee(__('resale.holder.via', ['partner' => 'Nordlicht Systems GmbH']))->assertSee('Berg und Tal');
        $badhausPage = $this->actingAs($admin)->get(route('finance.resale.accounts.show', 'qualityhosting:CNL00020'))->assertOk();
        $badhausPage->assertSee('Rechnung Badhaus-Vorlage')->assertSee('RE/2026/1140')->assertDontSee('Rechnung Meyer-Vorlage');
        $meyerPage = $this->actingAs($admin)->get(route('finance.resale.accounts.show', 'qualityhosting:CNL00021'))->assertOk();
        $meyerPage->assertDontSee('Rechnung Badhaus-Vorlage')->assertDontSee('Rechnung Meyer-Vorlage')->assertSee(__('resale.plan.finding.subscription_without_plan_short'));
        $zahlenwerkPage = $this->actingAs($admin)->get(route('finance.resale.accounts.show', 'qualityhosting:CNL00022'))->assertOk();
        $zahlenwerkPage->assertDontSee('Rechnung Meyer-Vorlage')->assertDontSee('Rechnung Badhaus-Vorlage')->assertDontSee(__('resale.plan.finding.plan_without_subscription_short'));

        // Prüfregeln: je Konto keine Partner-Vorlage „ohne Abo"; organisationsweit bleibt tpl-m als Befund.
        $audit = app(PlanAudit::class);
        $kinds = static fn(array $findings): array => array_count_values(array_column($findings, 'kind'));
        $this->assertArrayNotHasKey(PlanAudit::PLAN_WITHOUT_SUBSCRIPTION, $kinds($audit->findings($this->organization, [$meyerSubscription->id])));
        $this->assertSame(1, $kinds($audit->findings($this->organization, [$meyerSubscription->id]))[PlanAudit::SUBSCRIPTION_WITHOUT_PLAN] ?? 0);
        $zahlenwerkIds = array_values(array_map('intval', $groups['qualityhosting:CNL00022']->subscriptions->pluck('id')->all()));
        $this->assertArrayNotHasKey(PlanAudit::PLAN_WITHOUT_SUBSCRIPTION, $kinds($audit->findings($this->organization, $zahlenwerkIds)));
        $this->assertSame(1, $kinds($audit->findings($this->organization))[PlanAudit::PLAN_WITHOUT_SUBSCRIPTION] ?? 0, 'tpl-m organisationsweit');
    }

    /** Pilot 2026-11-02: eine neue Vorlage berechnet erst ab ihrer ersten Ausführung — die Jahre davor bleiben im Rechnungsvorschlag. */
    public function test_draft_bills_the_years_before_the_first_execution_of_a_new_template(): void {
        $subscription = $this->subscription('CNLCON00111', 'Exchange Online Plan 1', 1, '2023-11-01', 'lex:' . $this->exchange->id);
        $sync = function (string $startDate, string $next): void {
            $entry = array_replace_recursive($this->templateEntry('tpl-neu', 'ACTIVE', $next), ['recurringTemplateSettings' => ['startDate' => $startDate . 'T00:00:00.000+02:00']]);
            $this->fakeApi([$entry], $this->exchangeLines(1));
            (new LexofficeRecurringTemplateSync($this->organization->id))->sync($this->organization);
        };
        $sync('2026-11-01', '2026-11-01');
        ResalePlanLink::query()->create(['organization_id' => $this->organization->id, 'subscription_id' => $subscription->id, 'plan_key' => 'lexoffice:tpl-neu', 'line_position' => 1, 'quantity' => 1, 'origin' => LinkOrigin::Confirmed]);
        $drafts = app(ResaleInvoiceDraftService::class);

        // Drei Jahre liegen vor der ersten Ausführung: eine Position „36 Monate“, ohne Hinweis auf die Vorlage.
        $entries = $drafts->openEntries($this->schub);
        $this->assertCount(1, $entries);
        $this->assertSame(36.0, $entries[0]['line']['quantity']);
        $this->assertStringContainsString('01.11.2023 – 31.10.2026', $entries[0]['line']['description']);
        $this->assertCount(0, $drafts->openPeriodsFor($this->schub, null, automatic: true), 'der automatische Serienlauf lässt das Abo weiter ganz aus');

        // Das Jahr ab der ersten Ausführung gehört der Vorlage, auch mit späterem Stichtag.
        $later = $drafts->openEntries($this->schub, CarbonImmutable::parse('2026-12-01'));
        $this->assertSame(36.0, $later[0]['line']['quantity']);
        $this->assertSame(0.0, $drafts->draftableMonths($subscription->periods()->whereDate('starts_on', '2026-11-01')->firstOrFail()));

        // Der Dialog zählt dasselbe wie der Entwurf: drei Perioden, drei Jahresbeträge.
        $admin = $this->orgAdmin();
        $this->actingAs($admin)->get(route('finance.resale.periods.draft.create'))->assertOk()
            ->assertSee(trans_choice('resale.periods.open_count', 3, ['count' => 3]))
            ->assertSee('142,20');

        // Beginnt die Vorlage mitten im Abo, bleibt nur die Zeit davor im Entwurf.
        $sync('2025-12-01', '2026-12-01');
        $this->assertSame(24.0, app(ResaleInvoiceDraftService::class)->openEntries($this->schub)[0]['line']['quantity'], 'die Periode bis 31.10.2026 enthält die erste Ausführung');

        // Alles gehört der Vorlage: kein Angebot im Dialog und eine Meldung, die das sagt.
        $sync('2023-11-01', '2026-11-01');
        $this->actingAs($admin)->get(route('finance.resale.periods.draft.create'))->assertOk()->assertDontSee($this->schub->sqid);
        try {
            app(ResaleInvoiceDraftService::class)->openEntries($this->schub);
            $this->fail('kein Entwurf erwartet');
        } catch (\RuntimeException $e) {
            $this->assertSame(__('resale.draft.error.all_planned'), $e->getMessage());
        }
    }

    /** „Lieferzeitraum rückwirkend“: Jede Ausführung berechnet das abgelaufene Intervall, die erste also das Jahr vor dem Beginn der Vorlage. */
    public function test_retroactive_template_bills_the_elapsed_interval(): void {
        $subscription = $this->subscription('CNLCON00111', 'Exchange Online Plan 1', 1, '2023-11-01', 'lex:' . $this->exchange->id);
        $entry = array_replace_recursive($this->templateEntry('tpl-neu', 'ACTIVE', '2026-11-01'), ['recurringTemplateSettings' => ['startDate' => '2026-11-01T00:00:00.000+02:00', 'retroactiveInvoice' => true]]);
        $this->fakeApi([$entry], $this->exchangeLines(1));
        (new LexofficeRecurringTemplateSync($this->organization->id))->sync($this->organization);
        ResalePlanLink::query()->create(['organization_id' => $this->organization->id, 'subscription_id' => $subscription->id, 'plan_key' => 'lexoffice:tpl-neu', 'line_position' => 1, 'quantity' => 1, 'origin' => LinkOrigin::Confirmed]);
        $this->assertTrue(app(RecurringPlans::class)->templateByKey($this->organization, 'lexoffice:tpl-neu')?->retroactive);

        // Die Ausführung am 01.11.2026 berechnet das Jahr bis 31.10.2026; im Entwurf bleiben die zwei Jahre davor.
        $drafts = app(ResaleInvoiceDraftService::class);
        $entries = $drafts->openEntries($this->schub);
        $this->assertCount(1, $entries);
        $this->assertSame(24.0, $entries[0]['line']['quantity']);
        $this->assertStringContainsString('01.11.2023 – 31.10.2025', $entries[0]['line']['description']);
        $this->assertSame(0.0, $drafts->draftableMonths($subscription->periods()->whereDate('starts_on', '2025-11-01')->firstOrFail()));

        // Die laufende Periode berechnet die Ausführung an ihrem Ende: geplant, angezeigt mit dem Tag der Ausführung.
        $overview = app(ResaleOverview::class)->build($this->organization);
        $this->assertSame(1, $overview['summary']['planned']);
        $admin = $this->orgAdmin();
        $this->actingAs($admin)->get(route('finance.resale.periods.index'))->assertOk()
            ->assertSee(__('resale.periods.planned', ['date' => '01.11.2026']));
        $this->actingAs($admin)->get(route('finance.resale.reconcile.show', $this->schub))->assertOk()
            ->assertSee(__('resale.plan.retroactive'));
    }

    /** Plan deckt (Phase 163, MVP-1431): steht die Ausführung der zugeordneten Vorlage für die Periode noch bevor, ist sie geplant, nicht offen. */
    public function test_period_with_pending_template_execution_is_planned_not_open(): void {
        $subscription = $this->subscription('CNLCON00111', 'Exchange Online Plan 1', 5, '2026-09-01', 'lex:' . $this->exchange->id); // 55 Tage fällig
        $this->fakeApi([$this->templateEntry('tpl-1', 'ACTIVE', '2026-11-01')], $this->exchangeLines(5));
        (new LexofficeRecurringTemplateSync($this->organization->id))->sync($this->organization);
        app(PlanLinkProposer::class)->propose($this->organization);

        $overview = app(ResaleOverview::class)->build($this->organization);
        $this->assertSame(1, $overview['summary']['planned']);
        $this->assertSame(0, $overview['summary']['open']);
        $this->assertSame([$subscription->id], array_keys(app(RecurringPlans::class)->nextExecutions($this->organization)));
        $this->actingAs($this->orgAdmin())->get(route('finance.resale.periods.index'))->assertOk()
            ->assertSee(__('resale.periods.planned', ['date' => '01.11.2026']));

        // Ausführung schon vorbei (nächste erst nach dem Periodenende): normale Karenz, also offen.
        $this->fakeApi([$this->templateEntry('tpl-1', 'ACTIVE', '2027-09-01')], $this->exchangeLines(5));
        (new LexofficeRecurringTemplateSync($this->organization->id))->sync($this->organization);
        $overview = app(ResaleOverview::class)->build($this->organization);
        $this->assertSame(0, $overview['summary']['planned']);
        $this->assertSame(1, $overview['summary']['open']);
    }

    public function test_scheduled_command_mirrors_templates_and_proposes_links(): void {
        $this->subscription('CNLCON00111', 'Exchange Online Plan 1', 5, '2025-10-18', 'lex:' . $this->exchange->id);
        $this->fakeApi([$this->templateEntry('tpl-1')], $this->exchangeLines(5));

        $this->assertSame(0, Artisan::call('lexoffice:sync-recurring-templates'));

        $this->assertStringContainsString('1 Vorlagen gelesen', Artisan::output());
        $this->assertSame(5, ResalePlanLink::query()->count());
        foreach (['de', 'en', 'es', 'fr', 'it'] as $locale) {
            $this->assertTrue(app('translator')->has('scheduler.job.lexoffice.sync_recurring_templates', $locale, false), "Label fehlt: $locale");
        }
    }
}
