<?php
/*
 * Created on   : Sat Aug 22 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : AccountingOpeningAndDatevTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace Tests\Feature\Finance;

use App\Enums\Finance\{AccountType, ProfitDetermination};
use App\Models\Accounting\{AccountingAccount, AccountingEvent};
use App\Models\Platform\{Organization, User};
use App\Services\Accounting\{AccountingProfileService, ChartOfAccountsService, FiscalYearService, JournalService, LedgerDatevExportService, OpeningBalanceImportService};
use App\Services\Finance\DatevBookingException;
use App\Support\MorphMap;
use Carbon\CarbonImmutable;
use CommonToolkit\Enums\CurrencyCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Startsalden-Übernahme und DATEV-Übergabe (Feature 125, MVP-677).
 */
class AccountingOpeningAndDatevTest extends TestCase {
    use RefreshDatabase;

    private Organization $org;

    private User $admin;

    private CarbonImmutable $startsOn;

    /** @var array<string, AccountingAccount> */
    private array $accounts = [];

    protected function setUp(): void {
        parent::setUp();
        $this->org = Organization::factory()->create();
        app()->instance('currentOrganization', $this->org);
        $this->admin = User::factory()->admin()->create(['organization_id' => $this->org->id]);

        $this->startsOn = CarbonImmutable::create(2026, 1, 1) ?? CarbonImmutable::parse('2026-01-01');
        app(AccountingProfileService::class)->configure($this->org, [
            'profit_determination' => ProfitDetermination::DoubleEntry,
            'base_currency' => CurrencyCode::Euro,
            'fiscal_year_start_month' => 1,
            'starts_on' => $this->startsOn,
            'note' => null,
        ]);
        app(FiscalYearService::class)->create($this->org, $this->startsOn);
        app(AccountingProfileService::class)->activateLocal($this->org, $this->admin);

        $chart = app(ChartOfAccountsService::class);
        $this->accounts['bank'] = $chart->create($this->org, ['number' => '1200', 'name' => 'Bank', 'type' => AccountType::Asset, 'is_bank' => true, 'datev_account' => '1200']);
        $this->accounts['equity'] = $chart->create($this->org, ['number' => '9000', 'name' => 'Saldenvorträge', 'type' => AccountType::Equity]);
    }

    private function csv(string $content): string {
        $path = tempnam(sys_get_temp_dir(), 'opening') . '.csv';
        file_put_contents($path, $content);

        return $path;
    }

    private function service(): OpeningBalanceImportService {
        return app(OpeningBalanceImportService::class);
    }

    public function test_dry_run_reports_totals_without_posting(): void {
        $path = $this->csv("account;debit;credit\r\n1200;5000,00;0\r\n9000;0;5000,00\r\n");

        $result = $this->service()->dryRun($this->org, $path);
        unlink($path);

        $this->assertTrue($result['balanced']);
        $this->assertSame('5000.00', $result['debit']);
        $this->assertSame([], $result['errors']);
        $this->assertSame(0, \App\Models\Accounting\AccountingEntry::query()->count());
    }

    /**
     * common-toolkit 2.0: Money::of('') wirft. Leere Soll-/Haben-Zellen sind
     * im Eröffnungsimport der Normalfall (0), ein unlesbarer Betrag wird als
     * Zeilenfehler gemeldet statt still als 0 gebucht.
     */
    public function test_empty_cells_count_as_zero_and_unreadable_amounts_are_reported(): void {
        $path = $this->csv("account;debit;credit\r\n1200;5000,00;\r\n9000;;5000,00\r\n1200;fünf;\r\n");

        $result = $this->service()->dryRun($this->org, $path);
        unlink($path);

        $this->assertSame('5000.00', $result['debit']);
        $this->assertCount(1, $result['errors']);
        $this->assertStringContainsString('4', $result['errors'][0], 'Zeilennummer der unlesbaren Zeile');
        $this->assertSame(__('accounting.opening.error.invalid_amount', ['line' => '4']), $result['errors'][0]);
    }

    public function test_dry_run_names_unknown_accounts(): void {
        $path = $this->csv("account;debit;credit\r\n9999;100,00;0\r\n");

        $result = $this->service()->dryRun($this->org, $path);
        unlink($path);

        $this->assertCount(1, $result['errors']);
        $this->assertStringContainsString('9999', $result['errors'][0]);
    }

    public function test_unbalanced_import_is_refused(): void {
        $path = $this->csv("account;debit;credit\r\n1200;5000,00;0\r\n9000;0;4000,00\r\n");

        try {
            $this->expectException(ValidationException::class);
            $this->service()->import($this->org, $path, $this->admin);
        } finally {
            unlink($path);
        }
    }

    public function test_import_creates_the_opening_entry_with_proof(): void {
        $path = $this->csv("account;debit;credit\r\n1200;5000,00;0\r\n9000;0;5000,00\r\n");

        $entry = $this->service()->import($this->org, $path, $this->admin);
        unlink($path);

        $this->assertSame('opening_balance', $entry->source_key);
        $this->assertSame($this->startsOn->toDateString(), $entry->booked_on->toDateString());
        $this->assertContains('accounting.opening_balance_imported', AccountingEvent::query()->pluck('event')->all());
    }

    /** Die Übergabe kommt aus dem Journal, nicht aus den Belegen. */
    public function test_datev_export_mirrors_the_journal(): void {
        app(JournalService::class)->postDirect($this->org, [
            'booked_on' => $this->startsOn->addDays(3),
            'memo' => 'Barverkauf',
            'document_reference' => 'BV-1',
            'source_key' => 'datev-test:1',
            'lines' => [
                ['accounting_account_id' => $this->accounts['bank']->id, 'debit' => '250.00', 'credit' => '0.00'],
                ['accounting_account_id' => $this->accounts['equity']->id, 'debit' => '0.00', 'credit' => '250.00'],
            ],
        ], $this->admin);

        $result = app(LedgerDatevExportService::class)->build($this->org, $this->startsOn, $this->startsOn->addMonth());

        $this->assertSame(2, $result['rows']);
        $this->assertSame('250.00', $result['debit']);
        $this->assertSame($result['debit'], $result['credit']);
        $this->assertStringContainsString('Barverkauf', $result['csv']);
        // Gegenkonto wird bei zwei Zeilen gesetzt, nicht erfunden.
        $this->assertStringContainsString('9000', $result['csv']);
    }

    /**
     * Vollscan 2026-08-23, C2: Die Übergabe aus dem Journal ist jetzt ein
     * EXTF-V700-Buchungsstapel (financial-formats), den DATEV importieren
     * kann — die Haus-CSV bleibt nur Fallback ohne das Paket. Der Stapel muss
     * das Roundtrip-Parsing des Adapters bestehen.
     */
    public function test_datev_export_produces_an_importable_extf_batch(): void {
        if (! \App\Services\Billing\FinancialFormatsSupport::isAvailable()) {
            $this->markTestSkipped('php-financial-formats nicht installiert.');
        }

        $this->org->update(['settings' => array_merge((array) $this->org->settings, [
            'datev' => ['advisor_number' => 12345, 'client_number' => 67890],
        ])]);

        app(JournalService::class)->postDirect($this->org, [
            'booked_on' => $this->startsOn->addDays(3),
            'memo' => 'Barverkauf EXTF',
            'document_reference' => 'BV-2',
            'source_key' => 'datev-test:extf',
            'lines' => [
                ['accounting_account_id' => $this->accounts['bank']->id, 'debit' => '123.45', 'credit' => '0.00'],
                ['accounting_account_id' => $this->accounts['equity']->id, 'debit' => '0.00', 'credit' => '123.45'],
            ],
        ], $this->admin);

        $result = app(LedgerDatevExportService::class)->buildExtf($this->org, $this->startsOn, $this->startsOn->addMonth());

        // Ein Buchungssatz je Buchung: Konto und Gegenkonto in einer Zeile (MVP-1622) — zwei Zeilen buchten DATEV doppelt.
        $this->assertSame(1, $result['rows']);
        $this->assertSame('123.45', $result['debit']);
        $this->assertStringStartsWith('EXTF_Buchungsstapel_', $result['filename']);
        $this->assertStringStartsWith('EXTF;700;', $result['content']);
        $this->assertStringContainsString('123,45', $result['content']);
        $this->assertStringContainsString('Barverkauf EXTF', $result['content']);

        // Roundtrip: der Stapel muss sich mit dem financial-formats-Parser
        // wieder einlesen lassen (Zeilenzahl wie erzeugt).
        $roundtrip = app(\App\Services\Finance\Datev\DatevBookingAdapter::class)->validateRoundtrip(
            $result['content'],
            \App\Services\Finance\Datev\DatevBookingConfig::forOrganization($this->org),
            1,
        );
        $this->assertTrue($roundtrip['ok'], json_encode($roundtrip) ?: '');
    }

    /**
     * Kanzlei-Felder aus dem Journal (Feature 135, MVP-700): Fälligkeit aus dem
     * offenen Posten, Skonto aus dem Quellbeleg, KOST1 aus der Org-Default-Regel.
     */
    public function test_extf_carries_due_date_discount_and_cost_center_from_the_journal(): void {
        if (! \App\Services\Billing\FinancialFormatsSupport::isAvailable()) {
            $this->markTestSkipped('php-financial-formats nicht installiert.');
        }

        $this->org->update(['settings' => array_merge((array) $this->org->settings, [
            'datev' => ['advisor_number' => 12345, 'client_number' => 67890],
        ])]);
        \App\Models\Finance\CostCenterRule::query()->create(['organization_id' => $this->org->id, 'cost_center' => 'KST7', 'priority' => 0]);
        $receivable = app(ChartOfAccountsService::class)->create($this->org, [
            'number' => '1400', 'name' => 'Forderungen', 'type' => AccountType::Asset, 'is_open_item' => true, 'datev_account' => '1400',
        ]);
        $customer = \App\Models\Customer\Customer::factory()->create(['organization_id' => $this->org->id]);
        $invoice = \App\Models\Invoicing\Invoice::query()->create([
            'organization_id' => $this->org->id,
            'customer_id' => $customer->id,
            'number' => 'RE-J1',
            'status' => \App\Enums\Invoicing\InvoiceStatus::Issued,
            'issued_on' => $this->startsOn->addDays(3)->toDateString(),
            'due_on' => $this->startsOn->addDays(17)->toDateString(),
            'currency' => 'EUR',
            'tax_rate' => '19.00',
            'subtotal' => '100.00',
            'tax_amount' => '19.00',
            'total' => '119.00',
            'skonto_percent' => '2.00',
            'skonto_days' => 10,
        ]);

        app(JournalService::class)->postDirect($this->org, [
            'booked_on' => $this->startsOn->addDays(3),
            'memo' => 'Rechnung RE-J1',
            'document_reference' => 'RE-J1',
            'source_type' => MorphMap::alias(\App\Models\Invoicing\Invoice::class),
            'source_id' => (int) $invoice->id,
            'source_key' => 'datev-test:kost',
            'snapshot' => ['due_date' => $this->startsOn->addDays(17)->toDateString()],
            'lines' => [
                ['accounting_account_id' => $receivable->id, 'debit' => '119.00', 'credit' => '0.00'],
                ['accounting_account_id' => $this->accounts['equity']->id, 'debit' => '0.00', 'credit' => '119.00'],
            ],
        ], $this->admin);

        $result = app(LedgerDatevExportService::class)->buildExtf($this->org, $this->startsOn, $this->startsOn->addMonth());
        $lines = explode("\n", $result['content']);
        $this->assertSame(1, $result['rows']);

        foreach ([2] as $index) {
            $fields = str_getcsv($lines[$index], ';', '"', '');
            $this->assertSame('2,38', $fields[12], 'Skonto');
            $this->assertSame('KST7', $fields[36], 'KOST1');
            $this->assertSame('18012026', $fields[92], 'Fälligkeit aus dem offenen Posten');
            $this->assertSame('2', $fields[93], 'Skontotyp Verkauf');
            $this->assertSame('', $fields[19], 'Beleglink bleibt leer');
        }

        $roundtrip = app(\App\Services\Finance\Datev\DatevBookingAdapter::class)->validateRoundtrip(
            $result['content'],
            \App\Services\Finance\Datev\DatevBookingConfig::forOrganization($this->org),
            1,
        );
        $this->assertTrue($roundtrip['ok'], json_encode($roundtrip) ?: '');
    }

    public function test_export_is_reproducible(): void {
        app(JournalService::class)->postDirect($this->org, [
            'booked_on' => $this->startsOn->addDays(3),
            'memo' => 'Wiederholbar',
            'source_key' => 'datev-test:2',
            'lines' => [
                ['accounting_account_id' => $this->accounts['bank']->id, 'debit' => '10.00', 'credit' => '0.00'],
                ['accounting_account_id' => $this->accounts['equity']->id, 'debit' => '0.00', 'credit' => '10.00'],
            ],
        ], $this->admin);

        $first = app(LedgerDatevExportService::class)->build($this->org, $this->startsOn, $this->startsOn->addMonth());
        $second = app(LedgerDatevExportService::class)->build($this->org, $this->startsOn, $this->startsOn->addMonth());

        $this->assertSame($first['csv'], $second['csv']);
    }

    public function test_opening_import_over_http_requires_the_close_permission(): void {
        $member = User::factory()->create(['organization_id' => $this->org->id]);
        $file = \Illuminate\Http\UploadedFile::fake()->createWithContent('salden.csv', "account;debit;credit\r\n1200;1,00;0\r\n9000;0;1,00\r\n");

        $this->actingAs($member)
            ->post(route('finance.accounting.closing.opening-balances'), ['file' => $file, 'dry_run' => '1'])
            ->assertForbidden();

        $this->actingAs($this->admin)
            ->post(route('finance.accounting.closing.opening-balances'), ['file' => $file, 'dry_run' => '1'])
            ->assertRedirect();
    }

    public function test_a_second_import_leaves_no_proof_of_unbooked_totals(): void {
        $this->service()->import($this->org, $this->csv("account;debit;credit\r\n1200;5000,00;0\r\n9000;0;5000,00\r\n"), $this->admin);
        try {
            $this->service()->import($this->org, $this->csv("account;debit;credit\r\n1200;6500,00;0\r\n9000;0;6500,00\r\n"), $this->admin);
        } catch (ValidationException) {
            // Abweisen ist richtig.
        }

        $this->assertCount(1, AccountingEvent::query()->where('event', 'accounting.opening_balance_imported')->get());
    }

    public function test_extf_header_carries_fiscal_year_start_and_account_length(): void {
        if (! \App\Services\Billing\FinancialFormatsSupport::isAvailable()) {
            $this->markTestSkipped('php-financial-formats nicht installiert.');
        }

        $org = Organization::factory()->create(['settings' => ['datev' => ['advisor_number' => 12345, 'client_number' => 67890, 'account_length' => 5]]]);
        app()->instance('currentOrganization', $org);
        $admin = User::factory()->admin()->create(['organization_id' => $org->id]);
        $startsOn = CarbonImmutable::parse('2026-07-01');
        app(AccountingProfileService::class)->configure($org, [
            'profit_determination' => ProfitDetermination::DoubleEntry,
            'base_currency' => CurrencyCode::Euro,
            'fiscal_year_start_month' => 7,
            'starts_on' => $startsOn,
            'note' => null,
        ]);
        app(FiscalYearService::class)->create($org, $startsOn);
        app(AccountingProfileService::class)->activateLocal($org, $admin);
        $chart = app(ChartOfAccountsService::class);
        $bank = $chart->create($org, ['number' => '1200', 'name' => 'Bank', 'type' => AccountType::Asset, 'is_bank' => true, 'datev_account' => '1200']);
        $equity = $chart->create($org, ['number' => '9000', 'name' => 'Saldenvorträge', 'type' => AccountType::Equity]);
        app(JournalService::class)->postDirect($org, [
            'booked_on' => $startsOn->addDays(14),
            'memo' => 'Barverkauf im abweichenden Wirtschaftsjahr',
            'document_reference' => 'BV-7',
            'source_key' => 'datev-test:fiscal-year',
            'lines' => [
                ['accounting_account_id' => $bank->id, 'debit' => '50.00', 'credit' => '0.00'],
                ['accounting_account_id' => $equity->id, 'debit' => '0.00', 'credit' => '50.00'],
            ],
        ], $admin);

        $extf = app(LedgerDatevExportService::class)->buildExtf($org, $startsOn, CarbonImmutable::parse('2027-06-30'));
        $header = str_getcsv((string) strtok($extf['content'], "\r\n"), ';', '"', '');

        // WJ-Beginn, Sachkontenlänge, Datum von, Datum bis: Das Belegdatum 1507 gehört zu 2026, nicht zum 01.01.
        $this->assertSame(['20260701', '5', '20260701', '20270630'], [$header[12], $header[13], $header[14], $header[15]]);
    }

    public function test_extf_export_across_the_fiscal_year_is_rejected(): void {
        if (! \App\Services\Billing\FinancialFormatsSupport::isAvailable()) {
            $this->markTestSkipped('php-financial-formats nicht installiert.');
        }

        $this->org->update(['settings' => array_replace((array) $this->org->settings, [
            'datev' => ['advisor_number' => 12345, 'client_number' => 67890],
        ])]);
        app(JournalService::class)->postDirect($this->org, [
            'booked_on' => $this->startsOn->addDays(3),
            'memo' => 'Barverkauf',
            'document_reference' => 'BV-3',
            'source_key' => 'datev-test:across',
            'lines' => [
                ['accounting_account_id' => $this->accounts['bank']->id, 'debit' => '10.00', 'credit' => '0.00'],
                ['accounting_account_id' => $this->accounts['equity']->id, 'debit' => '0.00', 'credit' => '10.00'],
            ],
        ], $this->admin);

        $this->expectException(DatevBookingException::class);
        $this->expectExceptionMessage(__('finance.datev.error.fiscal_year_crossed', ['from' => '01.01.2026', 'to' => '31.01.2027', 'start' => '01.01.2026', 'end' => '31.12.2026']));
        app(LedgerDatevExportService::class)->buildExtf($this->org, $this->startsOn, CarbonImmutable::parse('2027-01-31'));
    }
}
