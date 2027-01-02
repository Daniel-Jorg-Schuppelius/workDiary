<?php
/*
 * Created on   : Fri Jan 01 2027
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : AccountingWalkthroughTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Finance;

use App\Enums\Billing\DocumentKind;
use App\Enums\Finance\{AllocationKind, PostingSourceKind, ProfitDetermination, SettlementKind};
use App\Enums\Invoicing\{IncomingInvoiceRecognition, InvoiceStatus, OnlinePaymentStatus, RetentionKind};
use App\Models\Accounting\{AccountingAccount, AccountingEntry, AccountingEntryLine, AccountingOpenItem, AccountingOpenItemSettlement};
use App\Models\Customer\Customer;
use App\Models\Finance\{BankAccount, BankStatement, BankTransaction, CashEntry, CashRegister, PaymentAllocation};
use App\Models\Invoicing\{IncomingEInvoice, Invoice, OnlinePayment};
use App\Models\Platform\{Organization, User};
use App\Models\Supplier\Supplier;
use App\Services\Accounting\{AccountingProfileService, ChartOfAccountsTemplateService, FiscalYearService, InternalTransferService, JournalService};
use App\Services\Accounting\Filing\VatFieldBreakdownService;
use App\Services\Accounting\Posting\{PostingInboxService, PostingSourceRegistry};
use App\Services\Accounting\Reports\{TrialBalanceBuilder, VatPreviewBuilder};
use App\Services\Finance\BankImportException;
use App\Services\Finance\{CashBookService, ReconciliationService};
use App\Services\Invoicing\{InvoiceSettlement, RetentionService};
use Carbon\CarbonImmutable;
use CommonToolkit\Enums\CurrencyCode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\Concerns\WithGlobalDateRange;
use Tests\TestCase;

/**
 * Durchgang durch die lokale Buchhaltung mit SKR03: Jeder Fall rechnet die
 * Buchung von Hand nach (Befunde des Durchtests 2027-01-01).
 */
final class AccountingWalkthroughTest extends TestCase {
    use RefreshDatabase;
    use WithGlobalDateRange;

    private const string IBAN = 'DE89370400440532013000';

    private Organization $org;

    private User $admin;

    private Customer $customer;

    private CarbonImmutable $startsOn;

    protected function setUp(): void {
        parent::setUp();
        $this->travelTo(CarbonImmutable::create(2026, 3, 2, 10));
        $this->org = Organization::factory()->create();
        app()->instance('currentOrganization', $this->org);
        $this->admin = User::factory()->admin()->create(['organization_id' => $this->org->id]);
        $this->customer = Customer::factory()->create(['organization_id' => $this->org->id]);

        $this->startsOn = CarbonImmutable::create(2026, 1, 1);
        app(AccountingProfileService::class)->configure($this->org, [
            'profit_determination' => ProfitDetermination::DoubleEntry, 'base_currency' => CurrencyCode::Euro,
            'fiscal_year_start_month' => 1, 'starts_on' => $this->startsOn, 'note' => null,
        ]);
        app(FiscalYearService::class)->create($this->org, $this->startsOn);
        app(FiscalYearService::class)->create($this->org, $this->startsOn->addYear());
        app(AccountingProfileService::class)->activateLocal($this->org, $this->admin);
        app(ChartOfAccountsTemplateService::class)->apply($this->org, 'skr03', $this->startsOn);
        $this->actingAs($this->admin);
    }

    private function book(PostingSourceKind $kind, Model $source): AccountingEntry {
        $proposal = app(PostingSourceRegistry::class)->for($kind)->proposalFor($this->org, $source);
        $this->assertTrue($proposal->isPostable(), implode(' | ', $proposal->blockers));

        return app(JournalService::class)->post(app(PostingInboxService::class)->prepare($this->org, $proposal, $this->admin), $this->admin);
    }

    /** Gebuchte Ausgangsrechnung über 1.000,00 + 190,00 EUR. */
    private function invoice(): Invoice {
        $invoice = Invoice::query()->create([
            'organization_id' => $this->org->id, 'customer_id' => $this->customer->id, 'type' => Invoice::TYPE_INVOICE, 'number' => uniqid('RE-', true),
            'status' => InvoiceStatus::Issued, 'issued_on' => '2026-01-15', 'due_on' => '2026-02-14', 'currency' => 'EUR',
            'subtotal' => '1000.00', 'tax_amount' => '190.00', 'total' => '1190.00', 'tax_breakdown' => [['rate' => '19.00', 'net' => '1000.00', 'tax' => '190.00']],
        ])->refresh();
        $this->book(PostingSourceKind::SalesInvoice, $invoice);

        return $invoice;
    }

    private function register(): CashRegister {
        return CashRegister::query()->create([
            'organization_id' => $this->org->id, 'name' => 'Hauptkasse', 'currency' => 'EUR', 'opening_balance' => '0.00', 'opened_on' => '2026-01-01', 'active' => true,
        ]);
    }

    /** Saldo eines Kontos über alle Festbuchungen, Soll minus Haben. */
    private function balance(string $number): string {
        $account = AccountingAccount::query()->where('organization_id', $this->org->id)->where('number', $number)->sole();
        $lines = AccountingEntryLine::query()->where('accounting_account_id', $account->id)->get();

        return number_format((float) $lines->sum(static fn (AccountingEntryLine $line): float => (float) $line->debit->getAmount() - (float) $line->credit->getAmount()), 2, '.', '');
    }

    /** @return list<string> Zeilen als „Konto S|H Betrag“ */
    private function lines(AccountingEntry $entry): array {
        return $entry->lines()->with('account')->get()
            ->map(static fn (AccountingEntryLine $line): string => $line->account->number . ($line->debit->isPositive() ? ' S ' . $line->debit->getAmount() : ' H ' . $line->credit->getAmount()))
            ->sort()->values()->all();
    }

    public function test_a_cash_sale_with_tax_rate_books_net_revenue_and_output_vat(): void {
        $entry = app(CashBookService::class)->record($this->register(), [
            'booked_on' => '2026-02-10', 'direction' => CashEntry::DIRECTION_IN, 'amount' => '119.00', 'tax_rate' => '19', 'purpose' => 'Barverkauf',
        ]);

        $booked = $this->book(PostingSourceKind::CashEntry, $entry);

        $this->assertSame(['1000 S 119.00', '1776 H 19.00', '8400 H 100.00'], $this->lines($booked));
        $this->assertSame('19.00', app(VatPreviewBuilder::class)->build($this->org, $this->startsOn, $this->startsOn->endOfYear())['output']);
    }

    public function test_a_cash_expense_with_tax_rate_books_input_vat(): void {
        $register = $this->register();
        app(CashBookService::class)->record($register, ['booked_on' => '2026-02-01', 'direction' => CashEntry::DIRECTION_IN, 'amount' => '500.00', 'purpose' => 'Einlage']);
        $entry = app(CashBookService::class)->record($register, [
            'booked_on' => '2026-02-10', 'direction' => CashEntry::DIRECTION_OUT, 'amount' => '23.80', 'tax_rate' => '19', 'purpose' => 'Büromaterial',
        ]);

        $booked = $this->book(PostingSourceKind::CashEntry, $entry);

        $this->assertSame(['1000 H 23.80', '1576 S 3.80', '4900 S 20.00'], $this->lines($booked));
    }

    public function test_a_cash_payment_of_an_invoice_settles_the_receivable_instead_of_booking_revenue_again(): void {
        $invoice = $this->invoice();
        $entry = app(CashBookService::class)->record($this->register(), [
            'booked_on' => '2026-02-10', 'direction' => CashEntry::DIRECTION_IN, 'amount' => '1190.00', 'purpose' => 'Barzahlung Rechnung', 'invoice_id' => $invoice->id,
        ]);

        $this->book(PostingSourceKind::CashEntry, $entry);

        $this->assertSame('-1000.00', $this->balance('8400'), 'Der Erlös steht nur einmal im Hauptbuch.');
        $this->assertSame('0.00', $this->balance('1400'), 'Die Forderung ist ausgeglichen.');
        $this->assertSame('0.00', (string) AccountingOpenItem::query()->where('source_id', $invoice->id)->sole()->open_amount?->getAmount());
    }

    public function test_the_trial_balance_of_the_next_year_opens_result_accounts_at_zero(): void {
        $this->invoice();

        $rows = collect(app(TrialBalanceBuilder::class)->build($this->org, CarbonImmutable::parse('2027-01-01'), CarbonImmutable::parse('2027-12-31'))['rows'])
            ->mapWithKeys(static fn (array $row): array => [$row['account']->number => $row['opening']]);

        $this->assertSame('1190.00', $rows['1400'], 'Bestandskonten tragen vor.');
        $this->assertSame('0.00', $rows['8400'] ?? '0.00', 'Erfolgskonten beginnen jedes Geschäftsjahr bei null.');
    }

    public function test_a_bank_transaction_cannot_be_allocated_beyond_its_amount_or_twice(): void {
        $invoice = $this->invoice();
        $transaction = BankTransaction::factory()->create([
            'organization_id' => $this->org->id, 'bank_statement_id' => BankStatement::factory()->create(['organization_id' => $this->org->id])->id,
            'booking_date' => '2026-02-10', 'amount' => '1190.00',
        ]);
        $allocation = [['type' => Invoice::class, 'id' => (int) $invoice->id, 'amount' => 1190.00]];
        app(ReconciliationService::class)->confirm($transaction, $allocation, $this->admin);

        try {
            app(ReconciliationService::class)->confirm($transaction->refresh(), $allocation, $this->admin);
            $this->fail('Derselbe Umsatz wurde ein zweites Mal zugeordnet.');
        } catch (BankImportException) {
            $this->assertSame(1, PaymentAllocation::query()->where('bank_transaction_id', $transaction->id)->count());
        }
    }

    /**
     * CAMT.053 eines Monats; Einträge als [Tag, Betrag, Zweck], negativer Betrag = Belastung.
     *
     * @param  list<array{0: string, 1: string, 2: string}>  $entries
     */
    private function camt(string $id, string $from, string $to, string $opening, array $entries): string {
        $cents = static fn (string $amount): int => (int) round((float) $amount * 100);
        $money = static fn (int $value): string => number_format(abs($value) / 100, 2, '.', '');
        $closing = $cents($opening) + array_sum(array_map(static fn (array $entry): int => $cents($entry[1]), $entries));
        $balance = static fn (string $code, int $value, string $day): string => '<Bal><Tp><CdOrPrtry><Cd>' . $code . '</Cd></CdOrPrtry></Tp><Amt Ccy="EUR">' . $money($value) . '</Amt><CdtDbtInd>' . ($value < 0 ? 'DBIT' : 'CRDT') . '</CdtDbtInd><Dt><Dt>' . $day . '</Dt></Dt></Bal>';
        $xml = '';
        foreach ($entries as $index => [$day, $amount, $purpose]) {
            $credit = $cents($amount) >= 0;
            $party = $credit ? 'Dbtr' : 'Cdtr';
            $xml .= '<Ntry><NtryRef>' . ($index + 1) . '</NtryRef><Amt Ccy="EUR">' . $money($cents($amount)) . '</Amt><CdtDbtInd>' . ($credit ? 'CRDT' : 'DBIT') . '</CdtDbtInd><Sts><Cd>BOOK</Cd></Sts>'
                . '<BookgDt><Dt>' . $day . '</Dt></BookgDt><ValDt><Dt>' . $day . '</Dt></ValDt><NtryDtls><TxDtls><Refs><EndToEndId>NOTPROVIDED</EndToEndId></Refs><Amt Ccy="EUR">' . $money($cents($amount)) . '</Amt>'
                . '<RltdPties><' . $party . '><Nm>Gegenseite ' . ($index + 1) . '</Nm></' . $party . '><' . $party . 'Acct><Id><IBAN>DE02120300000000202051</IBAN></Id></' . $party . 'Acct></RltdPties>'
                . '<RmtInf><Ustrd>' . $purpose . '</Ustrd></RmtInf></TxDtls></NtryDtls></Ntry>';
        }

        return '<?xml version="1.0" encoding="UTF-8"?><Document xmlns="urn:iso:std:iso:20022:tech:xsd:camt.053.001.08"><BkToCstmrStmt><GrpHdr><MsgId>' . $id . '</MsgId><CreDtTm>' . $to . 'T23:59:00+01:00</CreDtTm></GrpHdr>'
            . '<Stmt><Id>' . $id . '</Id><Acct><Id><IBAN>' . self::IBAN . '</IBAN></Id><Ccy>EUR</Ccy></Acct>' . $balance('OPBD', $cents($opening), $from) . $balance('CLBD', $closing, $to) . $xml . '</Stmt></BkToCstmrStmt></Document>';
    }

    /** @param list<array{0: string, 1: string, 2: string}> $entries */
    private function importStatement(string $id, string $from, string $to, string $opening, array $entries): void {
        // Optionalpaket-Guard (AGENTS.md §9.1): ohne das Paket liest der Import keinen Auszug.
        if (! \App\Services\Billing\FinancialFormatsSupport::isAvailable()) {
            $this->markTestSkipped('php-financial-formats nicht installiert.');
        }
        if (! BankAccount::query()->where('organization_id', $this->org->id)->exists()) {
            $this->post(route('finance.bank-accounts.store'), ['label' => 'Geschäftskonto', 'iban' => self::IBAN, 'account_holder' => 'Musterbetrieb', 'is_active' => '1'])
                ->assertSessionHasNoErrors()->assertSessionMissing('error');
        }
        $this->post(route('finance.reconciliation.upload'), [
            'file' => UploadedFile::fake()->createWithContent($id . '.xml', $this->camt($id, $from, $to, $opening, $entries)),
            'bank_account' => BankAccount::query()->where('organization_id', $this->org->id)->sole()->sqid,
        ])->assertSessionHasNoErrors()->assertSessionMissing('error');
    }

    /** Alles Buchbare einer Art im Jahr 2026 festschreiben, wie der Stapellauf im Buchungseingang. */
    private function postBatch(PostingSourceKind $kind): void {
        $this->withSession($this->dateRangeYear(2026))->post(route('finance.accounting.inbox.batch'), ['kind' => $kind->value, 'post' => '1'])
            ->assertSessionHasNoErrors()->assertSessionMissing('error');
    }

    public function test_an_invoice_with_two_tax_rates_runs_over_http_from_draft_to_paid_with_skonto(): void {
        $this->travelTo(CarbonImmutable::create(2026, 1, 15, 10));
        $customer = Customer::factory()->create(['organization_id' => $this->org->id, 'name' => 'Möbel Muster', 'currency' => 'EUR']);

        $this->post(route('invoices.store'), ['customer_id' => $customer->sqid, 'content' => 'manual', 'payment_terms_days' => 30])->assertSessionHasNoErrors()->assertSessionMissing('error');
        $invoice = Invoice::query()->where('customer_id', $customer->id)->sole();
        $this->post(route('invoices.items.store', $invoice), ['description' => 'Beratung', 'quantity' => '5', 'unit' => 'Std', 'unit_price' => '100.00'])->assertSessionHasNoErrors();
        $this->post(route('invoices.items.store', $invoice), ['description' => 'Fachbuch', 'quantity' => '2', 'unit' => 'Stk', 'unit_price' => '100.00', 'tax_rate' => '7'])->assertSessionHasNoErrors();
        $this->patch(route('invoices.conditions.update', $invoice), ['skonto_percent' => '2', 'skonto_days' => '10'])->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->post(route('invoices.issue', $invoice))->assertSessionHasNoErrors()->assertSessionMissing('error');

        $invoice->refresh();
        $this->assertSame(InvoiceStatus::Issued, $invoice->status);
        $this->assertSame(['700.00', '109.00', '809.00'], [$invoice->subtotal?->getAmount(), $invoice->tax_amount?->getAmount(), $invoice->total?->getAmount()]);

        $this->postBatch(PostingSourceKind::SalesInvoice);
        $this->assertSame(['809.00', '-500.00', '-200.00', '-95.00', '-14.00'], array_map($this->balance(...), ['1400', '8400', '8300', '1776', '1771']));

        // Zahlung am siebten Tag mit 2 % Skonto: 809,00 − 16,18.
        $this->importStatement('AUSZUG-2026-01', '2026-01-01', '2026-01-31', '1000.00', [['2026-01-22', '792.82', 'Rechnung ' . $invoice->number . ' abzgl. 2 % Skonto']]);
        $transaction = BankTransaction::query()->where('organization_id', $this->org->id)->sole();
        $this->post(route('finance.reconciliation.confirm', $transaction), ['allocations' => [['target' => 'invoice:' . $invoice->sqid, 'amount' => '792.82']]])
            ->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->assertSame(InvoiceStatus::Paid, $invoice->refresh()->status);

        $this->postBatch(PostingSourceKind::Payment);

        $this->assertSame('792.82', $this->balance('1200'));
        $this->assertSame('0.00', $this->balance('1400'));
        // Skonto anteilig: 19 %-Teil 11,90 (10,00 + 1,90), 7 %-Teil 4,28 (4,00 + 0,28).
        $this->assertSame(['10.00', '4.00', '-93.10', '-13.72'], array_map($this->balance(...), ['8736', '8731', '1776', '1771']));
        $this->assertSame('106.82', app(VatPreviewBuilder::class)->build($this->org, $this->startsOn, $this->startsOn->endOfYear())['output']);
        $this->assertSame('0.00', (string) AccountingOpenItem::query()->where('source_id', $invoice->id)->sole()->open_amount?->getAmount());
    }

    /** XRechnung (UBL) eines Lieferanten: ein Steuersatz, Kategorie S oder AE. */
    private function ubl(string $number, string $issuedOn, string $seller, string $net, string $rate, string $category = 'S'): string {
        $tax = number_format((float) $net * (float) $rate / 100, 2, '.', '');
        $gross = number_format((float) $net + (float) $tax, 2, '.', '');
        $reason = $category === 'AE' ? '<cbc:TaxExemptionReason>Reverse charge</cbc:TaxExemptionReason>' : '';

        return '<?xml version="1.0" encoding="UTF-8"?><Invoice xmlns="urn:oasis:names:specification:ubl:schema:xsd:Invoice-2" xmlns:cac="urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2" xmlns:cbc="urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2">'
            . '<cbc:CustomizationID>urn:cen.eu:en16931:2017#compliant#urn:xeinkauf.de:kosit:xrechnung_3.0</cbc:CustomizationID><cbc:ProfileID>urn:fdc:peppol.eu:2017:poacc:billing:01:1.0</cbc:ProfileID>'
            . '<cbc:ID>' . $number . '</cbc:ID><cbc:IssueDate>' . $issuedOn . '</cbc:IssueDate><cbc:DueDate>' . CarbonImmutable::parse($issuedOn)->addDays(14)->toDateString() . '</cbc:DueDate>'
            . '<cbc:InvoiceTypeCode>380</cbc:InvoiceTypeCode><cbc:DocumentCurrencyCode>EUR</cbc:DocumentCurrencyCode><cbc:BuyerReference>Einkauf</cbc:BuyerReference>'
            . '<cac:AccountingSupplierParty><cac:Party><cac:PartyName><cbc:Name>' . $seller . '</cbc:Name></cac:PartyName>'
            . '<cac:PostalAddress><cbc:StreetName>Weg 1</cbc:StreetName><cbc:CityName>Berlin</cbc:CityName><cbc:PostalZone>10115</cbc:PostalZone><cac:Country><cbc:IdentificationCode>DE</cbc:IdentificationCode></cac:Country></cac:PostalAddress>'
            . '<cac:PartyTaxScheme><cbc:CompanyID>DE987654321</cbc:CompanyID><cac:TaxScheme><cbc:ID>VAT</cbc:ID></cac:TaxScheme></cac:PartyTaxScheme>'
            . '<cac:PartyLegalEntity><cbc:RegistrationName>' . $seller . '</cbc:RegistrationName></cac:PartyLegalEntity></cac:Party></cac:AccountingSupplierParty>'
            . '<cac:AccountingCustomerParty><cac:Party><cac:PartyName><cbc:Name>Musterbetrieb</cbc:Name></cac:PartyName>'
            . '<cac:PostalAddress><cbc:StreetName>Straße 2</cbc:StreetName><cbc:CityName>Potsdam</cbc:CityName><cbc:PostalZone>14469</cbc:PostalZone><cac:Country><cbc:IdentificationCode>DE</cbc:IdentificationCode></cac:Country></cac:PostalAddress>'
            . '<cac:PartyTaxScheme><cbc:CompanyID>DE123456789</cbc:CompanyID><cac:TaxScheme><cbc:ID>VAT</cbc:ID></cac:TaxScheme></cac:PartyTaxScheme>'
            . '<cac:PartyLegalEntity><cbc:RegistrationName>Musterbetrieb</cbc:RegistrationName></cac:PartyLegalEntity></cac:Party></cac:AccountingCustomerParty>'
            . '<cac:TaxTotal><cbc:TaxAmount currencyID="EUR">' . $tax . '</cbc:TaxAmount><cac:TaxSubtotal><cbc:TaxableAmount currencyID="EUR">' . $net . '</cbc:TaxableAmount><cbc:TaxAmount currencyID="EUR">' . $tax . '</cbc:TaxAmount>'
            . '<cac:TaxCategory><cbc:ID>' . $category . '</cbc:ID><cbc:Percent>' . $rate . '</cbc:Percent>' . $reason . '<cac:TaxScheme><cbc:ID>VAT</cbc:ID></cac:TaxScheme></cac:TaxCategory></cac:TaxSubtotal></cac:TaxTotal>'
            . '<cac:LegalMonetaryTotal><cbc:LineExtensionAmount currencyID="EUR">' . $net . '</cbc:LineExtensionAmount><cbc:TaxExclusiveAmount currencyID="EUR">' . $net . '</cbc:TaxExclusiveAmount>'
            . '<cbc:TaxInclusiveAmount currencyID="EUR">' . $gross . '</cbc:TaxInclusiveAmount><cbc:PayableAmount currencyID="EUR">' . $gross . '</cbc:PayableAmount></cac:LegalMonetaryTotal>'
            . '<cac:InvoiceLine><cbc:ID>1</cbc:ID><cbc:InvoicedQuantity unitCode="C62">1</cbc:InvoicedQuantity><cbc:LineExtensionAmount currencyID="EUR">' . $net . '</cbc:LineExtensionAmount>'
            . '<cac:Item><cbc:Name>Leistung</cbc:Name><cac:ClassifiedTaxCategory><cbc:ID>' . $category . '</cbc:ID><cbc:Percent>' . $rate . '</cbc:Percent><cac:TaxScheme><cbc:ID>VAT</cbc:ID></cac:TaxScheme></cac:ClassifiedTaxCategory></cac:Item>'
            . '<cac:Price><cbc:PriceAmount currencyID="EUR">' . $net . '</cbc:PriceAmount></cac:Price></cac:InvoiceLine></Invoice>';
    }

    /** Eingangsrechnung hochladen, dem Lieferanten zuordnen und freigeben. */
    private function incoming(string $number, string $issuedOn, string $net, string $rate, string $category = 'S'): IncomingEInvoice {
        putenv('KOSIT_VALIDATOR_JAR=/nonexistent/validator.jar');
        $this->org->update(['settings' => ['einvoice' => ['vat_id' => 'DE123456789', 'seller_name' => 'Musterbetrieb']] + (array) $this->org->settings]);
        $supplier = Supplier::query()->where('organization_id', $this->org->id)->first() ?? Supplier::factory()->create(['organization_id' => $this->org->id, 'name' => 'Bürobedarf Beispiel GmbH']);

        $this->post(route('finance.incoming-invoices.store'), ['file' => UploadedFile::fake()->createWithContent($number . '.xml', $this->ubl($number, $issuedOn, 'Bürobedarf Beispiel GmbH', $net, $rate, $category))])
            ->assertSessionHasNoErrors()->assertSessionMissing('error');
        $incoming = IncomingEInvoice::query()->where('organization_id', $this->org->id)->where('invoice_number', $number)->sole();
        if ($incoming->supplier_id === null) {
            $this->post(route('finance.incoming-invoices.assign', $incoming), ['direction' => 'incoming', 'mode' => 'existing', 'party' => 'supplier:' . $supplier->sqid])
                ->assertSessionHasNoErrors()->assertSessionMissing('error');
        }
        $this->post(route('finance.incoming-invoices.decide', $incoming), ['decision' => 'approved'])->assertSessionHasNoErrors()->assertSessionMissing('error');

        return $incoming->refresh();
    }

    public function test_an_incoming_einvoice_runs_over_http_from_upload_to_payment(): void {
        $this->travelTo(CarbonImmutable::create(2026, 2, 5, 10));
        $incoming = $this->incoming('ER-1001', '2026-02-03', '500.00', '19');
        $this->assertSame(['500.00', '95.00', '595.00'], [$incoming->amount_net?->getAmount(), $incoming->amount_tax?->getAmount(), $incoming->amount_gross?->getAmount()]);

        $this->postBatch(PostingSourceKind::IncomingInvoice);
        $this->assertSame(['500.00', '95.00', '-595.00'], array_map($this->balance(...), ['4900', '1576', '1600']));

        $this->importStatement('AUSZUG-2026-02', '2026-02-01', '2026-02-28', '5000.00', [['2026-02-12', '-595.00', 'ER-1001 Bürobedarf Beispiel GmbH']]);
        $transaction = BankTransaction::query()->where('organization_id', $this->org->id)->sole();
        $this->post(route('finance.reconciliation.confirm', $transaction), ['allocations' => [['target' => 'incoming:' . $incoming->sqid, 'amount' => '595.00']]])
            ->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->postBatch(PostingSourceKind::Payment);

        $this->assertSame(['-595.00', '0.00'], array_map($this->balance(...), ['1200', '1600']));
        $this->assertSame('95.00', app(VatPreviewBuilder::class)->build($this->org, $this->startsOn, $this->startsOn->endOfYear())['input']);
    }

    /**
     * Rechnung über die Oberfläche: anlegen, Positionen, ausstellen.
     *
     * @param  list<array<string, string>>  $items
     * @param  array<string, string>  $conditions  Skonto und Zahlungsziel
     */
    private function issuedInvoice(array $items, ?Customer $customer = null, array $conditions = []): Invoice {
        $customer ??= Customer::factory()->create(['organization_id' => $this->org->id, 'currency' => 'EUR']);
        $known = Invoice::query()->pluck('id');
        $this->post(route('invoices.store'), ['customer_id' => $customer->sqid, 'content' => 'manual', 'payment_terms_days' => 30])->assertSessionHasNoErrors()->assertSessionMissing('error');
        $invoice = Invoice::query()->whereNotIn('id', $known)->sole();
        foreach ($items as $item) {
            $this->post(route('invoices.items.store', $invoice), $item + ['unit' => 'Std'])->assertSessionHasNoErrors();
        }
        if ($conditions !== []) {
            $this->patch(route('invoices.conditions.update', $invoice), $conditions)->assertSessionHasNoErrors()->assertSessionMissing('error');
        }
        $this->post(route('invoices.issue', $invoice))->assertSessionHasNoErrors()->assertSessionMissing('error');

        return $invoice->refresh();
    }

    public function test_the_chart_template_applied_in_a_later_year_still_books_the_first_year_of_the_ledger(): void {
        // Einrichtung im Januar 2027, gebucht wird ab 2026 — der Normalfall beim Nachholen.
        $this->travelTo(CarbonImmutable::create(2027, 1, 5, 10));
        $org = Organization::factory()->create();
        app()->instance('currentOrganization', $org);
        $admin = User::factory()->admin()->create(['organization_id' => $org->id]);
        $this->actingAs($admin);
        $this->put(route('finance.accounting.update'), ['profit_determination' => 'euer', 'base_currency' => 'EUR', 'fiscal_year_start_month' => 1, 'starts_on' => '2026-01-01'])->assertSessionHasNoErrors();
        $this->post(route('finance.accounting.fiscal-years.store'), ['starts_on' => '2026-01-01'])->assertSessionHasNoErrors();
        $this->post(route('finance.accounting.accounts.template'), ['template' => 'skr03'])->assertSessionHasNoErrors();
        $this->post(route('finance.accounting.activate'))->assertSessionHasNoErrors();

        $invoice = Invoice::query()->create([
            'organization_id' => $org->id, 'customer_id' => Customer::factory()->create(['organization_id' => $org->id])->id, 'type' => Invoice::TYPE_INVOICE, 'number' => 'RE-2026-0001',
            'status' => InvoiceStatus::Issued, 'issued_on' => '2026-11-15', 'due_on' => '2026-12-15', 'currency' => 'EUR',
            'subtotal' => '1000.00', 'tax_amount' => '190.00', 'total' => '1190.00', 'tax_breakdown' => [['rate' => '19.00', 'net' => '1000.00', 'tax' => '190.00']],
        ])->refresh();
        $proposal = app(PostingSourceRegistry::class)->for(PostingSourceKind::SalesInvoice)->proposalFor($org, $invoice);

        $this->assertSame([], $proposal->blockers);
    }

    public function test_a_cancellation_over_http_brings_receivable_revenue_and_vat_back_to_zero(): void {
        $this->travelTo(CarbonImmutable::create(2026, 3, 10, 10));
        $invoice = $this->issuedInvoice([['description' => 'Beratung', 'quantity' => '3', 'unit_price' => '100.00']]);
        $this->postBatch(PostingSourceKind::SalesInvoice);
        $this->assertSame('357.00', $this->balance('1400'));

        $this->travelTo(CarbonImmutable::create(2026, 3, 12, 10));
        $this->post(route('invoices.cancel', $invoice), ['reason' => 'Falscher Empfänger'])->assertSessionHasNoErrors()->assertSessionMissing('error');
        $cancellation = Invoice::query()->where('id', '!=', $invoice->id)->sole();
        if ($cancellation->status === InvoiceStatus::Draft) {
            $this->post(route('invoices.issue', $cancellation))->assertSessionHasNoErrors()->assertSessionMissing('error');
        }
        $this->postBatch(PostingSourceKind::SalesInvoice);

        $this->assertSame(['0.00', '0.00', '0.00'], array_map($this->balance(...), ['1400', '8400', '1776']));
        $this->assertSame(0, AccountingOpenItem::query()->where('organization_id', $this->org->id)->get()->filter(static fn (AccountingOpenItem $item): bool => $item->open_amount?->isZero() === false)->count());
        $this->assertSame('0.00', app(VatPreviewBuilder::class)->build($this->org, $this->startsOn, $this->startsOn->endOfYear())['output']);
    }

    public function test_a_partial_payment_and_a_chargeback_over_http_leave_the_right_open_amount(): void {
        $this->travelTo(CarbonImmutable::create(2026, 4, 1, 10));
        $invoice = $this->issuedInvoice([['description' => 'Wartung', 'quantity' => '10', 'unit_price' => '100.00']]);
        $this->postBatch(PostingSourceKind::SalesInvoice);

        $this->importStatement('AUSZUG-2026-04', '2026-04-01', '2026-04-30', '0.00', [
            ['2026-04-10', '500.00', 'Abschlag ' . $invoice->number],
            ['2026-04-20', '690.00', 'Rest ' . $invoice->number],
            ['2026-04-25', '-690.00', 'Rückgabe ' . $invoice->number],
        ]);
        [$first, $second, $returned] = BankTransaction::query()->where('organization_id', $this->org->id)->orderBy('booking_date')->get()->all();
        $this->post(route('finance.reconciliation.confirm', $first), ['allocations' => [['target' => 'invoice:' . $invoice->sqid, 'amount' => '500.00']]])->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->assertSame(InvoiceStatus::PartiallyPaid, $invoice->refresh()->status);
        $this->post(route('finance.reconciliation.confirm', $second), ['allocations' => [['target' => 'invoice:' . $invoice->sqid, 'amount' => '690.00']]])->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->assertSame(InvoiceStatus::Paid, $invoice->refresh()->status);
        $this->postBatch(PostingSourceKind::Payment);
        $this->assertSame(['1190.00', '0.00'], array_map($this->balance(...), ['1200', '1400']));

        // Die zweite Zahlung geht zurück.
        $allocation = PaymentAllocation::query()->where('bank_transaction_id', $second->id)->sole();
        $this->post(route('finance.reconciliation.return', $returned), ['allocation' => $allocation->sqid, 'reason' => 'Rücklastschrift'])->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->postBatch(PostingSourceKind::Payment);

        $this->assertSame(InvoiceStatus::PartiallyPaid, $invoice->refresh()->status);
        $this->assertSame(['500.00', '690.00'], array_map($this->balance(...), ['1200', '1400']));
        $this->assertSame('690.00', AccountingOpenItem::query()->where('source_id', $invoice->id)->sole()->open_amount?->getAmount());
    }

    /** Ein kleines Geschäftsjahr über die Oberfläche: Verkauf, Einkauf, Bank, Handbuchung. */
    private function fillYear(): void {
        $this->travelTo(CarbonImmutable::create(2026, 1, 15, 10));
        $first = $this->issuedInvoice([['description' => 'Beratung', 'quantity' => '10', 'unit_price' => '100.00']]);
        $this->travelTo(CarbonImmutable::create(2026, 5, 4, 10));
        $second = $this->issuedInvoice([['description' => 'Schulung', 'quantity' => '4', 'unit_price' => '150.00'], ['description' => 'Unterlagen', 'quantity' => '4', 'unit_price' => '25.00', 'tax_rate' => '7']]);
        $incoming = $this->incoming('ER-2001', '2026-03-03', '400.00', '19');
        $this->postBatch(PostingSourceKind::SalesInvoice);
        $this->postBatch(PostingSourceKind::IncomingInvoice);

        $this->importStatement('AUSZUG-2026', '2026-01-01', '2026-06-30', '0.00', [
            ['2026-02-10', '1190.00', 'Rechnung ' . $first->number],
            ['2026-03-20', '-476.00', 'ER-2001'],
            ['2026-06-02', '821.00', 'Rechnung ' . $second->number],
        ]);
        $transactions = BankTransaction::query()->where('organization_id', $this->org->id)->orderBy('booking_date')->get();
        foreach ([[$transactions[0], 'invoice:' . $first->sqid, '1190.00'], [$transactions[1], 'incoming:' . $incoming->sqid, '476.00'], [$transactions[2], 'invoice:' . $second->sqid, '821.00']] as [$transaction, $target, $amount]) {
            $this->post(route('finance.reconciliation.confirm', $transaction), ['allocations' => [['target' => $target, 'amount' => $amount]]])->assertSessionHasNoErrors()->assertSessionMissing('error');
        }
        $this->postBatch(PostingSourceKind::Payment);

        // Miete ohne Vorsteuer als Handbuchung.
        $this->post(route('finance.accounting.journal.store'), ['booked_on' => '2026-04-01', 'memo' => 'Miete April', 'post' => '1', 'rows' => [
            ['account' => '4210', 'debit' => '300.00'], ['account' => '1200', 'credit' => '300.00'],
        ]])->assertSessionHasNoErrors()->assertSessionMissing('error');
    }

    public function test_the_reports_of_a_filled_year_agree_with_each_other_over_http(): void {
        $this->fillYear();
        $this->travelTo(CarbonImmutable::create(2026, 12, 31, 12));
        $year = $this->dateRangeYear(2026);

        // Von Hand: Erlöse 1.000 + 600 (19 %) + 100 (7 %), Aufwand 400 + 300; USt 190 + 114 + 7, Vorsteuer 76.
        $this->assertSame(['-1600.00', '-100.00', '400.00', '300.00', '-304.00', '-7.00', '76.00', '1235.00', '0.00', '0.00'],
            array_map($this->balance(...), ['8400', '8300', '4900', '4210', '1776', '1771', '1576', '1200', '1400', '1600']));

        $trial = $this->withSession($year)->get(route('reports.accounting.trial-balance'))->assertOk();
        $this->assertSame($trial->viewData('totals')['debit'], $trial->viewData('totals')['credit']);
        $this->assertSame('0.00', $trial->viewData('totals')['balance']);

        $profit = $this->withSession($year)->get(route('reports.accounting.profit-and-loss'))->assertOk();
        $this->assertSame(['1700.00', '700.00', '1000.00'], [$profit->viewData('income_total'), $profit->viewData('expense_total'), $profit->viewData('result')]);

        $bwa = $this->withSession($year)->get(route('reports.accounting.bwa'))->assertOk();
        $this->assertSame('1000.00', $bwa->viewData('subtotals')['result_total']['actual']);

        $vat = $this->withSession($year)->get(route('reports.accounting.vat', ['period' => '2026-J']))->assertOk();
        $this->assertSame(['311.00', '76.00', '235.00'], [$vat->viewData('output'), $vat->viewData('input'), $vat->viewData('payable')]);

        foreach (['index', 'euer', 'liquidity', 'quality', 'recapitulative', 'fixed-asset-schedule'] as $report) {
            $this->withSession($year)->get(route('reports.accounting.' . $report))->assertOk();
        }
        foreach (['trial-balance', 'profit-and-loss', 'bwa', 'vat', 'euer'] as $report) {
            foreach (['csv', 'xlsx', 'pdf'] as $format) {
                $this->withSession($year)->get(route('reports.accounting.' . $report, ['export' => $format]))->assertOk();
            }
        }
        foreach (['finance.accounting.journal.index', 'finance.accounting.open-items.index', 'finance.accounting.inbox.index', 'finance.accounting.closing.index', 'finance.accounting.filings.index', 'finance.accounting.accounts.index', 'finance.accounting.rules.index', 'finance.accounting.setup'] as $page) {
            $this->withSession($year)->get(route($page))->assertOk();
        }
    }

    public function test_closing_the_year_over_http_locks_it_against_further_postings(): void {
        $this->fillYear();
        $this->travelTo(CarbonImmutable::create(2027, 1, 20, 12));
        $year = $this->dateRangeYear(2026);

        $periods = \App\Models\Accounting\AccountingPeriod::query()->where('organization_id', $this->org->id)->whereBetween('starts_on', ['2026-01-01 00:00:00', '2026-12-31 23:59:59'])->orderBy('starts_on')->get();
        $this->assertCount(12, $periods);
        foreach ($periods as $period) {
            $this->withSession($year)->post(route('finance.accounting.closing.close', $period))->assertSessionHasNoErrors()->assertSessionMissing('error');
        }
        $fiscalYear = $periods[0]->fiscalYear;
        $this->withSession($year)->post(route('finance.accounting.closing.close-year', $fiscalYear))->assertSessionHasNoErrors()->assertSessionMissing('error');

        $this->withSession($year)->post(route('finance.accounting.journal.store'), ['booked_on' => '2026-12-30', 'memo' => 'Nachbuchung', 'post' => '1', 'rows' => [
            ['account' => '4210', 'debit' => '50.00'], ['account' => '1200', 'credit' => '50.00'],
        ]]);
        $this->assertSame('300.00', $this->balance('4210'), 'In ein geschlossenes Jahr wird nicht mehr gebucht.');
    }

    /** @return array<string, array{0: string, 1: string}> Kennziffer → Bemessungsgrundlage, Steuer */
    private function vatFields(): array {
        return collect(app(VatFieldBreakdownService::class)->forRange($this->org, $this->startsOn, $this->startsOn->endOfYear())['fields'])
            ->mapWithKeys(static fn (array $field): array => [$field['field'] => [$field['base'], $field['tax']]])->all();
    }

    public function test_a_service_for_an_eu_business_customer_lands_in_field_21_and_the_recapitulative_statement(): void {
        $this->travelTo(CarbonImmutable::create(2026, 6, 10, 10));
        $customer = Customer::factory()->create(['organization_id' => $this->org->id, 'name' => 'Beispielkunde Österreich GmbH', 'currency' => 'EUR', 'country' => 'AT', 'vat_id' => 'ATU13585627']);

        $invoice = $this->issuedInvoice([['description' => 'Softwareentwicklung', 'quantity' => '20', 'unit_price' => '100.00']], $customer);
        $this->assertSame(['2000.00', '0.00', '2000.00'], [$invoice->subtotal?->getAmount(), $invoice->tax_amount?->getAmount(), $invoice->total?->getAmount()]);
        $this->postBatch(PostingSourceKind::SalesInvoice);

        $this->assertSame(['2000.00', '-2000.00', '0.00'], array_map($this->balance(...), ['1400', '8336', '1776']));
        $this->assertSame(['2000.00', '0.00'], $this->vatFields()['21'] ?? null);
        $statement = $this->withSession($this->dateRangeYear(2026))->get(route('reports.accounting.recapitulative', ['period' => '2026-Q2']))->assertOk();
        $this->assertSame([['ATU13585627', '2000.00']], collect($statement->viewData('rows'))->map(static fn (array $row): array => [$row['vat_id'], (string) $row['amount']])->all());
    }

    public function test_an_incoming_invoice_under_reverse_charge_books_tax_and_input_tax_and_fills_the_fields(): void {
        $this->travelTo(CarbonImmutable::create(2026, 7, 6, 10));
        $incoming = $this->incoming('ER-3001', '2026-07-02', '1000.00', '0', 'AE');
        $this->put(route('finance.incoming-invoices.tax-case', $incoming), ['tax_case' => 'reverse_charge'])->assertSessionHasNoErrors()->assertSessionMissing('error');

        $this->postBatch(PostingSourceKind::IncomingInvoice);

        $this->assertSame(['1000.00', '-1000.00', '-190.00', '190.00'], array_map($this->balance(...), ['4900', '1600', '1787', '1577']));
        $fields = $this->vatFields();
        $this->assertSame(['1000.00', '190.00', '190.00'], [$fields['84'][0] ?? null, $fields['85'][1] ?? null, $fields['67'][1] ?? null], json_encode($fields));
        $preview = app(VatPreviewBuilder::class)->build($this->org, $this->startsOn, $this->startsOn->endOfYear());
        $this->assertSame(['190.00', '190.00', '0.00'], [$preview['output'], $preview['input'], $preview['payable']]);
    }

    public function test_payments_of_two_bank_accounts_land_on_two_ledger_accounts(): void {
        $first = $this->invoice();
        $second = $this->invoice();
        $chart = app(\App\Services\Accounting\ChartOfAccountsService::class);
        $chart->create($this->org, ['number' => '1210', 'name' => 'Zweitbank', 'type' => \App\Enums\Finance\AccountType::Asset, 'is_bank' => true]);
        $main = BankAccount::factory()->create(['organization_id' => $this->org->id, 'label' => 'Hausbank']);
        $other = BankAccount::factory()->create(['organization_id' => $this->org->id, 'label' => 'Zweitbank', 'datev_account_no' => '1210']);

        foreach ([[$main, $first], [$other, $second]] as [$account, $invoice]) {
            $transaction = BankTransaction::factory()->create([
                'organization_id' => $this->org->id, 'bank_statement_id' => BankStatement::factory()->create(['organization_id' => $this->org->id, 'bank_account_id' => $account->id])->id,
                'booking_date' => '2026-02-10', 'amount' => '1190.00',
            ]);
            app(ReconciliationService::class)->confirm($transaction, [['type' => Invoice::class, 'id' => (int) $invoice->id, 'amount' => 1190.00]], $this->admin);
        }
        $this->postBatch(PostingSourceKind::Payment);

        $this->assertSame(['1190.00', '1190.00'], array_map($this->balance(...), ['1200', '1210']), 'Jedes Bankkonto bucht auf sein Sachkonto.');
    }

    /**
     * Liest einen EXTF-Buchungsstapel, wie DATEV ihn bucht: Automatikkonten und
     * BU-Schlüssel rechnen die Steuer aus dem Brutto, Schlüssel 40 hebt die
     * Automatik auf, Schlüssel 94 rechnet Steuer und Vorsteuer auf das Netto.
     *
     * @return array<string, int> Kontonummer → Saldo in Cent, Soll minus Haben
     */
    private function datevBalances(string $csv): array {
        $automatic = ['8400' => [19, '1776'], '8300' => [7, '1771'], '8736' => [19, '1776'], '8731' => [7, '1771'], '3736' => [19, '1576'], '3731' => [7, '1571']];
        $keys = ['3' => [19, '1776'], '2' => [7, '1771'], '9' => [19, '1576'], '8' => [7, '1571']];
        $balances = [];
        $add = static function (string $account, int $cents) use (&$balances): void {
            $balances[$account] = ($balances[$account] ?? 0) + $cents;
        };

        foreach (array_slice(preg_split('/\r\n|\n/', trim($csv)) ?: [], 2) as $line) {
            $cells = str_getcsv($line, ';', '"', '');
            $amount = (int) round((float) str_replace(',', '.', $cells[0]) * 100);
            $sign = $cells[1] === 'S' ? 1 : -1;
            [$account, $contra, $key] = [$cells[6], $cells[7], $cells[8]];
            $add($contra, -$sign * $amount);

            if ($key === '94') {
                $tax = (int) round($amount * 0.19);
                $add($account, $sign * $amount);
                $add('1577', $sign * $tax);
                $add('1787', -$sign * $tax);

                continue;
            }
            $spec = $key === '' ? ($automatic[$account] ?? null) : ($keys[$key] ?? null);
            $tax = $spec === null ? 0 : $amount - (int) round($amount * 100 / (100 + $spec[0]));
            $add($account, $sign * ($amount - $tax));
            if ($spec !== null) {
                $add($spec[1], $sign * $tax);
            }
        }

        return array_filter($balances);
    }

    public function test_the_datev_export_of_a_filled_year_can_be_read_back_into_the_same_balances(): void {
        $this->fillYear();

        // Dazu die Sonderfälle: Skonto über zwei Steuersätze, § 13b, EU-Leistung, Storno.
        $this->travelTo(CarbonImmutable::create(2026, 7, 6, 10));
        $discounted = $this->issuedInvoice([
            ['description' => 'Beratung', 'quantity' => '5', 'unit_price' => '100.00'], ['description' => 'Fachbuch', 'quantity' => '2', 'unit_price' => '100.00', 'tax_rate' => '7'],
        ], null, ['skonto_percent' => '2', 'skonto_days' => '10']);
        $this->issuedInvoice([['description' => 'Softwareentwicklung', 'quantity' => '20', 'unit_price' => '100.00']],
            Customer::factory()->create(['organization_id' => $this->org->id, 'name' => 'Beispielkunde Österreich GmbH', 'currency' => 'EUR', 'country' => 'AT', 'vat_id' => 'ATU13585627']));
        $cancelled = $this->issuedInvoice([['description' => 'Irrläufer', 'quantity' => '3', 'unit_price' => '100.00']]);
        $reverse = $this->incoming('ER-3001', '2026-07-02', '1000.00', '0', 'AE');
        $this->put(route('finance.incoming-invoices.tax-case', $reverse), ['tax_case' => 'reverse_charge'])->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->postBatch(PostingSourceKind::SalesInvoice);
        $this->postBatch(PostingSourceKind::IncomingInvoice);

        $this->travelTo(CarbonImmutable::create(2026, 7, 8, 10));
        $this->post(route('invoices.cancel', $cancelled), ['reason' => 'Falscher Empfänger'])->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->postBatch(PostingSourceKind::SalesInvoice);

        $this->importStatement('AUSZUG-2026-H2', '2026-07-01', '2026-12-31', '1535.00', [['2026-07-13', '792.82', 'Rechnung ' . $discounted->number . ' abzgl. 2 % Skonto']]);
        $transaction = BankTransaction::query()->where('organization_id', $this->org->id)->where('booking_date', '>=', '2026-07-01')->sole();
        $this->post(route('finance.reconciliation.confirm', $transaction), ['allocations' => [['target' => 'invoice:' . $discounted->sqid, 'amount' => '792.82']]])
            ->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->postBatch(PostingSourceKind::Payment);

        $this->travelTo(CarbonImmutable::create(2027, 1, 20, 12));
        $this->put(route('finance.datev.config.update'), ['datev' => ['advisor_number' => '12345', 'client_number' => '10001', 'skr' => 'skr03']])->assertSessionHasNoErrors()->assertSessionMissing('error');
        $response = $this->post(route('finance.accounting.closing.datev'), ['from' => '2026-01-01', 'to' => '2026-12-31']);
        $response->assertSessionHasNoErrors()->assertSessionMissing('error');
        $response->assertOk();

        $ledger = AccountingEntryLine::query()->with('account')
            ->whereIn('accounting_entry_id', AccountingEntry::query()->where('organization_id', $this->org->id)->select('id'))->get()
            ->groupBy(static fn (AccountingEntryLine $line): string => (string) $line->account?->number)
            ->map(static fn ($lines): int => (int) round($lines->sum(static fn (AccountingEntryLine $line): float => (float) $line->debit->getAmount() - (float) $line->credit->getAmount()) * 100))
            ->filter()->all();
        $datev = $this->datevBalances((string) $response->getContent());
        ksort($ledger);
        ksort($datev);

        $this->assertArrayHasKey('8736', $ledger);
        $this->assertArrayHasKey('1787', $ledger);
        $this->assertArrayHasKey('8336', $ledger);
        $this->assertSame($ledger, $datev, 'DATEV bucht aus dem Stapel dieselben Salden wie das Hauptbuch.');
    }

    public function test_a_payment_assigned_after_a_clearing_entry_takes_the_money_from_the_clearing_account(): void {
        $invoice = $this->invoice();
        $transaction = BankTransaction::factory()->create([
            'organization_id' => $this->org->id, 'bank_statement_id' => BankStatement::factory()->create(['organization_id' => $this->org->id])->id,
            'booking_date' => '2026-02-10', 'amount' => '1190.00',
        ]);
        $clearing = AccountingAccount::query()->where('organization_id', $this->org->id)->where('number', '1360')->sole();
        app(PostingInboxService::class)->postBankTransactionToClearing($this->org, $transaction, $clearing, 'Absender unklar', CarbonImmutable::create(2026, 3, 1), $this->admin);

        app(ReconciliationService::class)->confirm($transaction->refresh(), [['type' => Invoice::class, 'id' => (int) $invoice->id, 'amount' => 1190.00]], $this->admin);
        $this->postBatch(PostingSourceKind::Payment);

        $this->assertSame(['1190.00', '0.00', '0.00'], array_map($this->balance(...), ['1200', '1360', '1400']), 'Das Geld steht einmal auf der Bank; Klärungskonto und Forderung sind ausgeglichen.');
    }

    public function test_the_rest_of_a_partly_assigned_transaction_stays_open_and_is_posted_to_an_account(): void {
        $invoice = $this->invoice();
        $transaction = BankTransaction::factory()->create([
            'organization_id' => $this->org->id, 'bank_statement_id' => BankStatement::factory()->create(['organization_id' => $this->org->id])->id,
            'booking_date' => '2026-02-10', 'amount' => '1200.00',
        ]);
        $reconciliation = app(ReconciliationService::class);

        $reconciliation->confirm($transaction, [['type' => Invoice::class, 'id' => (int) $invoice->id, 'amount' => 1190.00]], $this->admin);
        $this->assertTrue($transaction->refresh()->match_status->isOpen(), '10,00 des Umsatzes trägt noch kein Beleg.');
        $this->postBatch(PostingSourceKind::Payment);

        $other = AccountingAccount::query()->where('organization_id', $this->org->id)->where('number', '2700')->first()
            ?? app(\App\Services\Accounting\ChartOfAccountsService::class)->create($this->org, ['number' => '2700', 'name' => 'Sonstige Erträge', 'type' => \App\Enums\Finance\AccountType::Income]);
        app(PostingInboxService::class)->postBankTransactionToAccount($this->org, $transaction, $other, null, null, 'Rundung zugunsten', $this->admin);

        $this->assertSame(\App\Enums\Finance\MatchStatus::Matched, $transaction->refresh()->match_status);
        $this->assertSame(['1200.00', '0.00', '-10.00'], array_map($this->balance(...), ['1200', '1400', '2700']), 'Die Bank trägt den ganzen Umsatz, der Rest steht auf dem Sachkonto.');
    }

    public function test_marking_an_invoice_paid_by_hand_does_not_leave_its_receivable_open_in_the_ledger(): void {
        $invoice = $this->invoice();

        $this->post(route('invoices.pay', $invoice));

        $open = AccountingOpenItem::query()->where('source_id', $invoice->id)->sole()->open_amount?->isZero() === false;
        $this->assertFalse($invoice->refresh()->status === InvoiceStatus::Paid && $open, 'Die Rechnung gilt als bezahlt, ihr Posten im Hauptbuch steht weiter offen.');
    }

    public function test_an_expense_paid_with_company_money_is_not_booked_as_a_debt_to_the_employee(): void {
        $this->markTestIncomplete('Gegenkonto firmenbezahlter Auslagen ist nicht entschieden (Durchtest 2027-01-01, B14).');

        $expense = \App\Models\Travel\Expense::factory()->approved()->create([
            'organization_id' => $this->org->id, 'user_id' => $this->admin->id, 'date' => '2026-02-10', 'payment_method' => \App\Enums\Expense\PaymentMethod::CompanyCard->value,
            'amount_net' => '100.00', 'tax_rate' => '19', 'tax_amount' => '19.00', 'amount_gross' => '119.00',
        ]);

        $this->book(PostingSourceKind::Expense, $expense);

        $this->assertSame('0.00', $this->balance('1740'), 'Mit der Firmenkarte bezahlt: Dem Mitarbeiter wird nichts geschuldet.');
    }

    public function test_the_open_item_of_an_incoming_invoice_names_its_supplier(): void {
        $this->travelTo(CarbonImmutable::create(2026, 2, 5, 10));
        $incoming = $this->incoming('ER-4001', '2026-02-03', '500.00', '19');
        $this->postBatch(PostingSourceKind::IncomingInvoice);

        $item = AccountingOpenItem::query()->where('organization_id', $this->org->id)->sole();
        $this->assertSame([\App\Support\MorphMap::alias(Supplier::class), (int) $incoming->supplier_id], [$item->counterparty_type, (int) $item->counterparty_id]);
    }

    /** Die fachliche Einzelfreigabe bleibt frei; das Tor steht vor dem Hauptbuch wie vor jedem Buchhaltungsziel. */
    public function test_an_incoming_invoice_at_the_transfer_gate_is_not_posted_to_the_ledger(): void {
        $this->travelTo(CarbonImmutable::create(2026, 2, 5, 10));
        putenv('KOSIT_VALIDATOR_JAR=/nonexistent/validator.jar');
        $this->org->update(['settings' => ['einvoice' => ['vat_id' => 'DE123456789', 'seller_name' => 'Musterbetrieb']] + (array) $this->org->settings]);
        $this->post(route('finance.incoming-invoices.store'), ['file' => UploadedFile::fake()->createWithContent('ER-5001.xml', $this->ubl('ER-5001', '2026-02-03', 'Unbekannt Beispiel KG', '500.00', '19'))])
            ->assertSessionHasNoErrors()->assertSessionMissing('error');
        $incoming = IncomingEInvoice::query()->where('invoice_number', 'ER-5001')->sole();
        $incoming->update(['summary' => ['flags' => ['totals_mismatch']] + (array) $incoming->summary]);

        $this->post(route('finance.incoming-invoices.decide', $incoming), ['decision' => 'approved']);

        $proposal = app(PostingSourceRegistry::class)->for(PostingSourceKind::IncomingInvoice)->proposalFor($this->org, $incoming->refresh());
        $this->assertSame(\App\Enums\Invoicing\IncomingEInvoiceStatus::Approved, $incoming->status);
        $this->assertFalse($proposal->isPostable());
        $this->assertContains((string) __('Summen widersprüchlich.'), $proposal->blockers);
    }

    public function test_a_recurring_template_that_is_paused_does_not_run_by_hand(): void {
        $template = \App\Models\Accounting\AccountingRecurringTemplate::query()->create([
            'organization_id' => $this->org->id, 'kind' => \App\Enums\Finance\RecurringTemplateKind::DocumentExpectation, 'name' => 'Miete', 'interval' => \App\Enums\Finance\RecurringInterval::Monthly,
            'due_day' => 1, 'starts_on' => '2026-01-01', 'next_due_on' => '2026-03-01', 'status' => \App\Enums\Finance\RecurringTemplateStatus::Paused, 'version' => 1, 'currency' => 'EUR',
        ]);

        $this->post(route('finance.accounting.recurring.run', $template));

        $this->assertSame(0, \App\Models\Accounting\AccountingRecurringRun::query()->where('accounting_recurring_template_id', $template->id)->count());
    }

    public function test_a_payment_booked_before_its_invoice_still_settles_the_open_item(): void {
        $this->travelTo(CarbonImmutable::create(2026, 4, 1, 10));
        $invoice = $this->issuedInvoice([['description' => 'Wartung', 'quantity' => '10', 'unit_price' => '100.00']]);
        $this->importStatement('AUSZUG-2026-04', '2026-04-01', '2026-04-30', '0.00', [['2026-04-10', '1190.00', 'Rechnung ' . $invoice->number]]);
        $transaction = BankTransaction::query()->where('organization_id', $this->org->id)->sole();
        $this->post(route('finance.reconciliation.confirm', $transaction), ['allocations' => [['target' => 'invoice:' . $invoice->sqid, 'amount' => '1190.00']]])->assertSessionHasNoErrors()->assertSessionMissing('error');

        // Reihenfolge im Buchungseingang vertauscht: erst die Zahlung, dann die Rechnung.
        $this->withSession($this->dateRangeYear(2026))->post(route('finance.accounting.inbox.batch'), ['kind' => PostingSourceKind::Payment->value, 'post' => '1']);
        $this->postBatch(PostingSourceKind::SalesInvoice);
        $this->postBatch(PostingSourceKind::Payment);

        $this->assertSame(['1190.00', '0.00'], array_map($this->balance(...), ['1200', '1400']));
        $open = AccountingOpenItem::query()->where('organization_id', $this->org->id)->get()->filter(static fn (AccountingOpenItem $item): bool => $item->open_amount?->isZero() === false);
        $this->assertCount(0, $open, 'Bezahlt und gebucht: Es bleibt kein offener Posten.');
    }

    public function test_a_credit_note_for_a_paid_invoice_and_its_refund_bring_all_accounts_back_to_zero(): void {
        $this->travelTo(CarbonImmutable::create(2026, 4, 1, 10));
        $invoice = $this->issuedInvoice([['description' => 'Wartung', 'quantity' => '10', 'unit_price' => '100.00']]);
        $this->postBatch(PostingSourceKind::SalesInvoice);
        $this->importStatement('AUSZUG-2026-04', '2026-04-01', '2026-04-30', '0.00', [
            ['2026-04-10', '1190.00', 'Rechnung ' . $invoice->number],
            ['2026-04-24', '-1190.00', 'Erstattung ' . $invoice->number],
        ]);
        [$payment, $refund] = BankTransaction::query()->where('organization_id', $this->org->id)->orderBy('booking_date')->get()->all();
        $this->post(route('finance.reconciliation.confirm', $payment), ['allocations' => [['target' => 'invoice:' . $invoice->sqid, 'amount' => '1190.00']]])->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->postBatch(PostingSourceKind::Payment);
        $this->assertSame(InvoiceStatus::Paid, $invoice->refresh()->status);

        $this->travelTo(CarbonImmutable::create(2026, 4, 20, 10));
        $this->post(route('invoices.credit-note', $invoice))->assertSessionHasNoErrors()->assertSessionMissing('error');
        $credit = Invoice::query()->where('id', '!=', $invoice->id)->sole();
        if ($credit->status === InvoiceStatus::Draft) {
            $this->post(route('invoices.issue', $credit))->assertSessionHasNoErrors()->assertSessionMissing('error');
        }
        $this->postBatch(PostingSourceKind::SalesInvoice);
        $this->assertSame(['-1190.00', '0.00', '0.00'], array_map($this->balance(...), ['1400', '8400', '1776']), 'Nach der Gutschrift schuldet der Betrieb dem Kunden das Geld.');

        $response = $this->post(route('finance.reconciliation.confirm', $refund), ['allocations' => [['target' => 'invoice:' . $credit->refresh()->sqid, 'amount' => '1190.00']]]);
        $response->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->postBatch(PostingSourceKind::Payment);

        $this->assertSame(['0.00', '0.00', '0.00', '0.00'], array_map($this->balance(...), ['1200', '1400', '8400', '1776']));
        $open = AccountingOpenItem::query()->where('organization_id', $this->org->id)->get()->filter(static fn (AccountingOpenItem $item): bool => $item->open_amount?->isZero() === false);
        $this->assertCount(0, $open, 'Gutschrift erstattet: kein offener Posten mehr.');
    }

    public function test_a_bank_debit_does_not_count_as_payment_received_for_a_customer_invoice(): void {
        $this->travelTo(CarbonImmutable::create(2026, 4, 1, 10));
        $invoice = $this->issuedInvoice([['description' => 'Wartung', 'quantity' => '10', 'unit_price' => '100.00']]);
        $this->postBatch(PostingSourceKind::SalesInvoice);
        $this->importStatement('AUSZUG-2026-04', '2026-04-01', '2026-04-30', '5000.00', [['2026-04-10', '-1190.00', 'Abbuchung Versicherung']]);
        $debit = BankTransaction::query()->where('organization_id', $this->org->id)->sole();

        // Die freie Belegsuche bietet die offene Kundenrechnung auch für eine Belastung an.
        $this->post(route('finance.reconciliation.confirm', $debit), ['allocations' => [['target' => 'invoice:' . $invoice->sqid, 'amount' => '1190.00']]]);
        $this->withSession($this->dateRangeYear(2026))->post(route('finance.accounting.inbox.batch'), ['kind' => PostingSourceKind::Payment->value, 'post' => '1']);

        $this->assertNotSame(InvoiceStatus::Paid, $invoice->refresh()->status, 'Eine Belastung bezahlt keine Kundenrechnung.');
        $this->assertSame('0.00', $this->balance('1200'), 'Das Hauptbuch zeigt keinen Geldeingang, wo die Bank belastet hat.');
    }

    public function test_a_bank_credit_does_not_count_as_payment_made_for_a_supplier_invoice(): void {
        $this->travelTo(CarbonImmutable::create(2026, 2, 5, 10));
        $incoming = $this->incoming('ER-6001', '2026-02-03', '500.00', '19');
        $this->postBatch(PostingSourceKind::IncomingInvoice);
        $this->importStatement('AUSZUG-2026-02', '2026-02-01', '2026-02-28', '0.00', [['2026-02-12', '595.00', 'Zahlung eines Kunden']]);
        $credit = BankTransaction::query()->where('organization_id', $this->org->id)->sole();

        $this->post(route('finance.reconciliation.confirm', $credit), ['allocations' => [['target' => 'incoming:' . $incoming->sqid, 'amount' => '595.00']]]);
        $this->withSession($this->dateRangeYear(2026))->post(route('finance.accounting.inbox.batch'), ['kind' => PostingSourceKind::Payment->value, 'post' => '1']);

        $this->assertSame(['0.00', '-595.00'], array_map($this->balance(...), ['1200', '1600']), 'Ein Geldeingang tilgt keine Lieferantenrechnung.');
    }

    public function test_reversing_a_cash_sale_takes_the_revenue_back_instead_of_booking_an_expense(): void {
        $register = $this->register();
        $sale = app(CashBookService::class)->record($register, ['booked_on' => '2026-02-10', 'direction' => CashEntry::DIRECTION_IN, 'amount' => '119.00', 'purpose' => 'Barverkauf']);
        $this->book(PostingSourceKind::CashEntry, $sale);
        $reversal = app(CashBookService::class)->reverse($sale, 'Falsch getippt', (int) $this->admin->id, CarbonImmutable::parse('2026-02-10'));

        $this->book(PostingSourceKind::CashEntry, $reversal);

        $this->assertSame(['0.00', '0.00', '0.00'], array_map($this->balance(...), ['1000', '8400', '4900']), 'Das Storno nimmt den Erlös zurück.');
    }

    public function test_the_opening_balance_of_a_cash_register_reaches_the_ledger(): void {
        $this->markTestIncomplete('Anfangsbestand der Kasse im Hauptbuch ist nicht entschieden (Durchtest 2027-01-01, B23).');

        $register = CashRegister::query()->create([
            'organization_id' => $this->org->id, 'name' => 'Ladenkasse', 'currency' => 'EUR', 'opening_balance' => '200.00', 'opened_on' => '2026-01-01', 'active' => true,
        ]);
        app(CashBookService::class)->record($register, ['booked_on' => '2026-02-10', 'direction' => CashEntry::DIRECTION_IN, 'amount' => '50.00', 'purpose' => 'Barverkauf']);
        $this->postBatch(PostingSourceKind::CashEntry);

        $this->assertSame(250.0, app(CashBookService::class)->balance($register));
        $this->assertSame('250.00', $this->balance('1000'), 'Kassenbuch und Kassenkonto zeigen denselben Bestand.');
    }

    public function test_opening_balances_cannot_be_imported_twice(): void {
        $csv = static fn (string $amount): UploadedFile => UploadedFile::fake()->createWithContent('startsalden.csv', "account;debit;credit\n1200;{$amount};\n9000;;{$amount}\n");
        $this->post(route('finance.accounting.closing.opening-balances'), ['file' => $csv('5000,00'), 'dry_run' => '0'])->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->assertSame('5000.00', $this->balance('1200'));

        $second = $this->post(route('finance.accounting.closing.opening-balances'), ['file' => $csv('7000,00'), 'dry_run' => '0']);

        $this->assertSame('5000.00', $this->balance('1200'), 'Ein zweiter Import verdoppelt die Salden nicht.');
        $this->assertTrue(session()->has('errors') || session()->has('error'), 'Der zweite Import meldet, dass es die Eröffnungsbuchung schon gibt: ' . json_encode(session()->all()['status'] ?? null));
    }

    public function test_a_fixed_asset_is_depreciated_pro_rata_and_its_sale_books_the_loss(): void {
        $this->post(route('finance.accounting.journal.store'), ['booked_on' => '2026-04-10', 'memo' => 'Kauf Server', 'post' => '1', 'rows' => [
            ['account' => '0410', 'debit' => '3600.00'], ['account' => '1200', 'credit' => '3600.00'],
        ]])->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->post(route('finance.accounting.fixed-assets.store'), [
            'name' => 'Server', 'acquired_on' => '2026-04-10', 'acquisition_cost' => '3600.00', 'residual_value' => '0', 'useful_life_months' => '36', 'depreciation_method' => 'linear',
        ])->assertSessionHasNoErrors()->assertSessionMissing('error');
        $asset = \App\Models\Accounting\FixedAsset::query()->where('organization_id', $this->org->id)->sole();

        $this->travelTo(CarbonImmutable::create(2027, 1, 10, 10));
        $year = \App\Models\Accounting\AccountingFiscalYear::query()->where('organization_id', $this->org->id)->orderBy('starts_on')->firstOrFail();
        $this->post(route('finance.accounting.closing.depreciation', $year))->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->postBatch(PostingSourceKind::Depreciation);

        // April bis Dezember: neun Monate zu je 100,00.
        $this->assertSame(['900.00', '2700.00'], array_map($this->balance(...), ['4830', '0410']));

        // Verkauf Ende März 2027 für 2.000,00 netto: drei Monate AfA, Restbuchwert 2.400,00, Buchverlust 400,00.
        $this->travelTo(CarbonImmutable::create(2027, 4, 2, 10));
        $this->post(route('finance.accounting.fixed-assets.dispose', $asset), ['disposed_on' => '2027-03-31', 'disposal_kind' => 'sale', 'disposal_proceeds_amount' => '2000.00'])
            ->assertSessionHasNoErrors()->assertSessionMissing('error');
        foreach ([PostingSourceKind::Depreciation, PostingSourceKind::AssetDisposal] as $kind) {
            $this->withSession($this->dateRangeYear(2027))->post(route('finance.accounting.inbox.batch'), ['kind' => $kind->value, 'post' => '1'])->assertSessionHasNoErrors()->assertSessionMissing('error');
        }

        $this->assertSame('0.00', $this->balance('0410'), 'Nach dem Abgang steht die Anlage nicht mehr im Bestand.');
        $this->assertSame('1200.00', $this->balance('4830'), 'AfA bis zum Abgangsmonat.');
    }

    public function test_a_payment_with_a_long_purpose_can_be_booked(): void {
        $this->travelTo(CarbonImmutable::create(2026, 4, 1, 10));
        $invoice = $this->issuedInvoice([['description' => 'Wartung', 'quantity' => '10', 'unit_price' => '100.00']]);
        $this->postBatch(PostingSourceKind::SalesInvoice);
        $purpose = 'Rechnung ' . $invoice->number . ' ' . str_repeat('Wartungsvertrag Standort Nord Quartal zwei ', 6);
        $this->importStatement('AUSZUG-2026-04', '2026-04-01', '2026-04-30', '0.00', [['2026-04-10', '1190.00', $purpose]]);
        $transaction = BankTransaction::query()->where('organization_id', $this->org->id)->sole();
        $this->assertGreaterThan(191, mb_strlen((string) $transaction->purpose));
        $this->post(route('finance.reconciliation.confirm', $transaction), ['allocations' => [['target' => 'invoice:' . $invoice->sqid, 'amount' => '1190.00']]])->assertSessionHasNoErrors()->assertSessionMissing('error');

        $this->withSession($this->dateRangeYear(2026))->post(route('finance.accounting.inbox.batch'), ['kind' => PostingSourceKind::Payment->value, 'post' => '1'])->assertRedirect();

        $this->assertSame(['1190.00', '0.00'], array_map($this->balance(...), ['1200', '1400']));
    }

    public function test_an_expense_with_a_long_vendor_name_can_be_booked(): void {
        $expense = \App\Models\Travel\Expense::factory()->approved()->create([
            'organization_id' => $this->org->id, 'user_id' => $this->admin->id, 'date' => '2026-02-10', 'vendor' => str_repeat('Gesellschaft für Bürobedarf und Kopiertechnik ', 2) . 'mbH',
            'amount_net' => '100.00', 'tax_rate' => '19', 'tax_amount' => '19.00', 'amount_gross' => '119.00',
        ]);
        $this->assertGreaterThan(64, mb_strlen((string) $expense->vendor));

        $this->withSession($this->dateRangeYear(2026))->post(route('finance.accounting.inbox.batch'), ['kind' => PostingSourceKind::Expense->value, 'post' => '1'])->assertRedirect();

        $this->assertSame('100.00', $this->balance('4900'));
    }
    /** Geldeingang über den Betrag, einer Rechnung zugeordnet (ohne Buchung). */
    private function pay(Invoice $invoice, string $amount, string $bookedOn = '2026-02-10'): BankTransaction {
        $transaction = BankTransaction::factory()->create([
            'organization_id' => $this->org->id, 'bank_statement_id' => BankStatement::factory()->create(['organization_id' => $this->org->id])->id,
            'booking_date' => $bookedOn, 'amount' => $amount,
        ]);
        app(ReconciliationService::class)->confirm($transaction, [['type' => Invoice::class, 'id' => (int) $invoice->id, 'amount' => (float) $amount]], $this->admin);

        return $transaction;
    }

    public function test_a_source_reposted_after_a_reversal_is_booked_only_once(): void {
        $invoice = $this->invoice();
        $first = AccountingEntry::query()->where('organization_id', $this->org->id)->where('source_key', 'invoice:' . $invoice->id)->sole();
        app(JournalService::class)->reverse($first, 'Falsches Belegdatum', $this->admin);
        $this->postBatch(PostingSourceKind::SalesInvoice);
        $this->assertSame('-1000.00', $this->balance('8400'));

        $this->postBatch(PostingSourceKind::SalesInvoice);

        $this->assertSame(['1190.00', '-1000.00', '-190.00'], array_map($this->balance(...), ['1400', '8400', '1776']));
    }

    public function test_undoing_a_reversal_does_not_offer_the_source_again(): void {
        $invoice = $this->invoice();
        $journal = app(JournalService::class);
        $reversal = $journal->reverse(AccountingEntry::query()->where('source_key', 'invoice:' . $invoice->id)->sole(), 'Versehen', $this->admin);
        $journal->reverse($reversal, 'Storno war ein Versehen', $this->admin);
        $this->assertSame('-1000.00', $this->balance('8400'));

        $this->postBatch(PostingSourceKind::SalesInvoice);

        $this->assertSame('-1000.00', $this->balance('8400'), 'Die Rechnung steht nur einmal im Hauptbuch.');
    }

    public function test_a_supplier_credit_note_reduces_expense_input_vat_and_payable(): void {
        $this->travelTo(CarbonImmutable::create(2026, 2, 5, 10));
        $this->incoming('ER-1001', '2026-02-03', '500.00', '19');
        $credit = $this->incoming('GS-1001', '2026-02-04', '100.00', '19');
        // So stuft der Eingang einen Beleg mit Typcode 381 ein; die Beträge bleiben positiv.
        $credit->forceFill(['kind' => DocumentKind::CreditNote])->save();

        $this->postBatch(PostingSourceKind::IncomingInvoice);

        $this->assertSame(['400.00', '76.00', '-476.00'], array_map($this->balance(...), ['4900', '1576', '1600']));
    }

    public function test_one_batch_over_all_kinds_still_corrects_the_vat_of_a_discount(): void {
        $this->travelTo(CarbonImmutable::create(2026, 1, 15, 10));
        $invoice = $this->issuedInvoice([['description' => 'Beratung', 'quantity' => '10', 'unit_price' => '100.00']], null, ['skonto_percent' => '2', 'skonto_days' => '10']);
        $this->importStatement('AUSZUG-2026-01', '2026-01-01', '2026-01-31', '0.00', [['2026-01-20', '1166.20', 'Rechnung ' . $invoice->number . ' abzgl. 2 % Skonto']]);
        $transaction = BankTransaction::query()->where('organization_id', $this->org->id)->sole();
        $this->post(route('finance.reconciliation.confirm', $transaction), ['allocations' => [['target' => 'invoice:' . $invoice->sqid, 'amount' => '1166.20']]])->assertSessionHasNoErrors()->assertSessionMissing('error');

        // Läufe ohne Art, bis nichts mehr buchbar ist: Rechnung, Zahlung und Skonto gemeinsam.
        foreach ([1, 2, 3] as $run) {
            $this->withSession($this->dateRangeYear(2026))->post(route('finance.accounting.inbox.batch'), ['post' => '1'])->assertSessionHasNoErrors();
        }

        // Skonto 23,80 = 20,00 netto + 3,80 USt; 190,00 − 3,80 = 186,20.
        $this->assertSame(['1166.20', '0.00', '20.00', '-186.20'], array_map($this->balance(...), ['1200', '1400', '8736', '1776']));
    }

    public function test_a_credit_note_does_not_settle_another_invoice_of_the_customer_as_payment(): void {
        $paid = $this->invoice();
        $other = $this->invoice();
        $this->pay($paid, '1190.00');
        $this->postBatch(PostingSourceKind::Payment);

        $credit = Invoice::query()->create([
            'organization_id' => $this->org->id, 'customer_id' => $this->customer->id, 'type' => Invoice::TYPE_CREDIT_NOTE, 'parent_invoice_id' => $paid->id, 'number' => uniqid('G-', true),
            'status' => InvoiceStatus::Issued, 'issued_on' => '2026-02-20', 'due_on' => '2026-02-20', 'currency' => 'EUR',
            'subtotal' => '-500.00', 'tax_amount' => '-95.00', 'total' => '-595.00', 'tax_breakdown' => [['rate' => '19.00', 'net' => '-500.00', 'tax' => '-95.00']],
        ])->refresh();
        $this->book(PostingSourceKind::SalesInvoice, $credit);

        $this->assertSame('595.00', $this->balance('1400'));
        $item = AccountingOpenItem::query()->where('source_id', $other->id)->sole();
        $this->assertSame('1190.00', $item->open_amount?->getAmount(), 'Die zweite Rechnung bleibt voll offen.');
        $this->assertSame(0, AccountingOpenItemSettlement::query()->where('accounting_open_item_id', $item->id)->where('kind', SettlementKind::Payment->value)->count());
    }

    public function test_a_partly_refunded_online_payment_reopens_the_receivable_by_the_refund(): void {
        $invoice = $this->invoice();
        $payment = OnlinePayment::query()->create([
            'organization_id' => $this->org->id, 'invoice_id' => $invoice->id, 'provider' => 'stripe', 'provider_reference' => 'cs_test_' . uniqid(),
            'status' => OnlinePaymentStatus::Paid, 'currency' => 'EUR', 'gross_amount' => '500.00', 'fee_amount' => null, 'refunded_amount' => '200.00', 'paid_at' => '2026-02-10 10:00:00',
        ]);

        $this->book(PostingSourceKind::OnlinePayment, $payment);

        // 1.190 − 500 + 200 = 890 auf dem Konto und am Posten.
        $this->assertSame('890.00', $this->balance('1400'));
        $this->assertSame('890.00', AccountingOpenItem::query()->where('source_id', $invoice->id)->sole()->open_amount?->getAmount());
    }

    public function test_reposting_an_invoice_after_a_reversal_keeps_the_payment_on_its_open_item(): void {
        $invoice = $this->invoice();
        $transaction = $this->pay($invoice, '500.00');
        $this->postBatch(PostingSourceKind::Payment);
        $journal = app(JournalService::class);
        $invoiceEntry = AccountingEntry::query()->where('source_key', 'invoice:' . $invoice->id)->sole();
        $paymentEntry = app(PostingInboxService::class)->bankTransactionStates($this->org, [$transaction->load('allocations')])[$transaction->id]['entry'];

        // Solange eine Zahlung am Posten hängt, bleibt die Belegbuchung stehen.
        try {
            $journal->reverse($invoiceEntry, 'Falsches Belegdatum', $this->admin);
            $this->fail('Das Storno einer Belegbuchung mit Zahlung am Posten wird abgewiesen.');
        } catch (\Illuminate\Validation\ValidationException) {
            $this->assertSame('690.00', $this->balance('1400'));
        }

        // Erst die Zahlung, dann der Beleg; danach beides neu.
        $journal->reverse($paymentEntry, 'Neubuchung der Rechnung', $this->admin);
        $journal->reverse($invoiceEntry->refresh(), 'Falsches Belegdatum', $this->admin);
        $this->postBatch(PostingSourceKind::SalesInvoice);
        $this->postBatch(PostingSourceKind::Payment);

        $this->assertSame('690.00', $this->balance('1400'));
        $open = AccountingOpenItem::query()->where('source_id', $invoice->id)->get()->sum(static fn (AccountingOpenItem $item): float => (float) $item->open_amount?->getAmount());
        $this->assertSame(690.0, $open, 'Offene Posten und Forderungskonto stimmen überein.');
    }

    public function test_an_overpayment_can_be_posted_and_closes_the_invoice_item(): void {
        $invoice = $this->invoice();
        $transaction = $this->pay($invoice, '1200.00');
        $allocation = PaymentAllocation::query()->where('bank_transaction_id', $transaction->id)->sole();
        $this->assertSame(AllocationKind::Overpayment, $allocation->kind);

        $this->book(PostingSourceKind::Payment, $allocation);

        $this->assertSame('1200.00', $this->balance('1200'));
        $this->assertSame('0.00', AccountingOpenItem::query()->where('source_id', $invoice->id)->sole()->open_amount?->getAmount());
    }

    public function test_a_cash_deposit_coupled_to_an_internal_transfer_is_not_posted_again(): void {
        $deposit = app(CashBookService::class)->record($this->register(), ['booked_on' => '2026-02-10', 'direction' => CashEntry::DIRECTION_IN, 'amount' => '500.00', 'purpose' => 'Bargeld von der Bank']);
        $accounts = AccountingAccount::query()->where('organization_id', $this->org->id)->whereIn('number', ['1000', '1200'])->get()->keyBy('number');
        app(InternalTransferService::class)->record($this->org, [
            'booked_on' => CarbonImmutable::parse('2026-02-10'), 'amount' => '500.00', 'note' => 'Bargeldabhebung',
            'from_account' => $accounts['1200'], 'to_account' => $accounts['1000'], 'to_source' => $deposit,
        ], $this->admin);

        $this->postBatch(PostingSourceKind::CashEntry);

        $this->assertSame(['500.00', '-500.00', '0.00'], array_map($this->balance(...), ['1000', '1200', '8400']));
    }

    public function test_a_transfer_over_http_couples_the_cash_deposit_it_names(): void {
        $deposit = app(CashBookService::class)->record($this->register(), ['booked_on' => '2026-02-10', 'direction' => CashEntry::DIRECTION_IN, 'amount' => '500.00', 'purpose' => 'Bargeld von der Bank']);
        $accounts = AccountingAccount::query()->where('organization_id', $this->org->id)->whereIn('number', ['1000', '1200'])->get()->keyBy('number');
        $payload = ['from_account' => $accounts['1200']->sqid, 'to_account' => $accounts['1000']->sqid, 'booked_on' => '2026-02-10', 'note' => 'Bargeldabhebung', 'source' => 'cash:' . $deposit->sqid];

        $this->post(route('finance.accounting.inbox.transfer.store'), $payload + ['amount' => '400.00'])->assertSessionHasErrors();
        $this->post(route('finance.accounting.inbox.transfer.store'), $payload + ['amount' => '500.00'])->assertSessionHasNoErrors();
        $this->postBatch(PostingSourceKind::CashEntry);

        $this->assertSame(['500.00', '-500.00', '0.00'], array_map($this->balance(...), ['1000', '1200', '8400']), 'Die Einlage steht einmal, als Umbuchung.');
    }

    /** Welche Befreiung gilt (Kz 48 oder 43), nennt der Beleg nicht: Die Voranmeldung rät nicht, sie meldet den Fall. */
    public function test_a_tax_exempt_domestic_invoice_is_booked_and_listed_for_clarification(): void {
        $invoice = Invoice::query()->create([
            'organization_id' => $this->org->id, 'customer_id' => $this->customer->id, 'type' => Invoice::TYPE_INVOICE, 'number' => uniqid('RE-', true),
            'status' => InvoiceStatus::Issued, 'issued_on' => '2026-01-15', 'due_on' => '2026-02-14', 'currency' => 'EUR',
            'subtotal' => '1000.00', 'tax_amount' => '0.00', 'total' => '1000.00', 'tax_breakdown' => [['rate' => '0.00', 'net' => '1000.00', 'tax' => '0.00']],
        ])->refresh();

        $this->book(PostingSourceKind::SalesInvoice, $invoice);

        $this->assertSame('-1000.00', $this->balance('8100'));
        $breakdown = app(\App\Services\Accounting\Filing\VatFieldBreakdownService::class)->forRange($this->org, $this->startsOn, $this->startsOn->endOfYear());
        $this->assertSame([], $breakdown['fields']);
        $this->assertCount(1, $breakdown['unclear']);
    }

    public function test_seven_percent_input_vat_without_a_breakdown_is_not_booked_as_nineteen_percent(): void {
        $this->travelTo(CarbonImmutable::create(2026, 2, 5, 10));
        $incoming = $this->incoming('ER-7001', '2026-02-03', '100.00', '7');
        $summary = (array) $incoming->summary;
        unset($summary['tax_breakdown']);
        $incoming->forceFill(['summary' => $summary])->save();

        $booked = $this->book(PostingSourceKind::IncomingInvoice, $incoming->refresh());

        $this->assertSame(['1571 S 7.00', '1600 H 107.00', '4900 S 100.00'], $this->lines($booked));
    }

    public function test_the_opening_balance_is_not_vat_of_the_first_period(): void {
        $id = fn (string $number): int => (int) AccountingAccount::query()->where('organization_id', $this->org->id)->where('number', $number)->sole()->id;
        $line = static fn (int $account, string $debit, string $credit): array => ['accounting_account_id' => $account, 'debit' => $debit, 'credit' => $credit];
        app(JournalService::class)->openingBalance($this->org, [
            $line($id('1200'), '5000.00', '0.00'), $line($id('1576'), '300.00', '0.00'),
            $line($id('1776'), '0.00', '800.00'), $line($id('9000'), '0.00', '4500.00'),
        ], $this->admin);

        $preview = app(VatPreviewBuilder::class)->build($this->org, CarbonImmutable::parse('2026-01-01'), CarbonImmutable::parse('2026-03-31'));

        $this->assertSame(['0.00', '0.00', '0.00'], [$preview['output'], $preview['input'], $preview['payable']]);
    }

    public function test_cancelling_an_issued_invoice_leaves_no_deletable_draft_and_reverses_the_ledger(): void {
        $this->travelTo(CarbonImmutable::create(2026, 3, 10, 10));
        $invoice = $this->issuedInvoice([['description' => 'Beratung', 'quantity' => '3', 'unit_price' => '100.00']]);
        $this->postBatch(PostingSourceKind::SalesInvoice);

        $this->post(route('invoices.cancel', $invoice), ['reason' => 'Falscher Empfänger'])->assertSessionHasNoErrors();
        $cancellation = Invoice::query()->where('id', '!=', $invoice->id)->sole();

        $this->assertSame(InvoiceStatus::Issued, $cancellation->status, 'Der Stornobeleg einer stornierten Rechnung ist ausgestellt.');
        $this->delete(route('invoices.destroy', $cancellation));
        $this->assertNotNull(Invoice::query()->find($cancellation->id), 'Der Stornobeleg einer stornierten Rechnung ist nicht löschbar.');

        $this->postBatch(PostingSourceKind::SalesInvoice);
        $this->assertSame(['0.00', '0.00', '0.00'], array_map($this->balance(...), ['1400', '8400', '1776']));
    }

    public function test_the_values_of_a_posted_incoming_invoice_are_frozen(): void {
        $this->travelTo(CarbonImmutable::create(2026, 2, 12, 10));
        $incoming = $this->incoming('ER-77', '2026-02-10', '100.00', '19');
        $incoming->forceFill(['recognition' => IncomingInvoiceRecognition::Extracted])->save();
        $this->postBatch(PostingSourceKind::IncomingInvoice);
        $this->assertSame('-119.00', $this->balance('1600'));

        $this->post(route('finance.incoming-invoices.values', $incoming), ['invoice_number' => 'ER-77', 'issue_date' => '2026-02-10',
            'currency' => 'EUR', 'amount_gross' => '238.00', 'tax_breakdown' => [['percent' => '19', 'net' => '200.00', 'tax' => '38.00']]]);

        $this->assertSame('119.00', $incoming->refresh()->amount_gross?->getAmount(), 'Nach der Buchung bleiben die Werte stehen.');
    }

    public function test_a_released_retention_reopens_a_paid_invoice(): void {
        $customer = Customer::factory()->create(['organization_id' => $this->org->id, 'currency' => 'EUR']);
        $this->post(route('invoices.store'), ['customer_id' => $customer->sqid, 'content' => 'manual', 'payment_terms_days' => 30])->assertSessionHasNoErrors();
        $invoice = Invoice::query()->where('customer_id', $customer->id)->sole();
        $this->post(route('invoices.items.store', $invoice), ['description' => 'Dachsanierung', 'quantity' => '1', 'unit' => 'pausch.', 'unit_price' => '10000.00'])->assertSessionHasNoErrors();
        $retention = app(RetentionService::class)->add($invoice->refresh(), RetentionKind::Warranty, null, 500.0, '2028-03-01');
        $this->post(route('invoices.issue', $invoice))->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->pay($invoice->refresh(), '11400.00', '2026-03-20');
        $this->assertSame(InvoiceStatus::Paid, $invoice->refresh()->status);

        app(RetentionService::class)->release($retention, $this->admin);

        $this->assertSame(500.0, app(InvoiceSettlement::class)->shortfall($invoice->refresh()));
        $this->assertNotSame(InvoiceStatus::Paid, $invoice->status, 'Mit freigegebenem Einbehalt sind 500,00 offen.');
    }
}
