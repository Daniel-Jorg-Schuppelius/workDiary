<?php
/*
 * Created on   : Wed Dec 02 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : AccountingTaxCodeVersionTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Finance;

use App\Enums\Expense\ExpenseStatus;
use App\Enums\Finance\{DatevTaxCheckKind, PostingAccountRole, PostingSourceKind, ProfitDetermination};
use App\Enums\Invoicing\{IncomingEInvoiceStatus, InvoiceStatus};
use App\Models\Accounting\{AccountingAccount, AccountingPostingRule, AccountingTaxCode};
use App\Models\Customer\Customer;
use App\Models\Document\Document;
use App\Models\Finance\{CashEntry, CashRegister};
use App\Models\Invoicing\{IncomingEInvoice, Invoice};
use App\Models\Platform\{Organization, User};
use App\Models\Travel\Expense;
use App\Services\Accounting\{AccountingProfileService, ChartOfAccountsTemplateService, FiscalYearService, JournalService, TaxCodeService};
use App\Services\Accounting\Posting\{PostingInboxService, PostingProposal, PostingSourceRegistry};
use App\Services\Finance\CashBookService;
use App\Services\Finance\Datev\TaxCheck\{DatevTaxCheckFinding, DatevTaxCheckService};
use Carbon\CarbonImmutable;
use CommonToolkit\Enums\CurrencyCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Neue Fassung eines Steuerkennzeichens (MVP-1913): Die Buchungs-Inbox nimmt die
 * Fassung des Belegtags, egal auf welche Fassung die Regel zeigt. Ohne gültige
 * Fassung bleibt der Vorgang mit Grund liegen.
 */
class AccountingTaxCodeVersionTest extends TestCase {
    use RefreshDatabase;

    private Organization $org;

    private User $admin;

    private AccountingTaxCode $output;

    private AccountingTaxCode $input;

    protected function setUp(): void {
        parent::setUp();
        $this->org = Organization::factory()->create();
        app()->instance('currentOrganization', $this->org);
        $this->admin = User::factory()->admin()->create(['organization_id' => $this->org->id]);

        $startsOn = CarbonImmutable::parse('2026-01-01');
        app(AccountingProfileService::class)->configure($this->org, [
            'profit_determination' => ProfitDetermination::DoubleEntry,
            'base_currency' => CurrencyCode::Euro,
            'fiscal_year_start_month' => 1,
            'starts_on' => $startsOn,
            'note' => null,
        ]);
        app(FiscalYearService::class)->create($this->org, $startsOn);
        app(AccountingProfileService::class)->activateLocal($this->org, $this->admin);
        app(ChartOfAccountsTemplateService::class)->apply($this->org, 'skr03', $startsOn);
        $this->output = $this->code('USt19');
        $this->input = $this->code('VSt19');
    }

    private function code(string $code): AccountingTaxCode {
        return AccountingTaxCode::query()->where('organization_id', $this->org->id)->where('code', $code)->sole();
    }

    private function account(string $number): AccountingAccount {
        return AccountingAccount::query()->where('organization_id', $this->org->id)->where('number', $number)->sole();
    }

    /** Neue Fassung ab 01.07.2026 mit 20 % — das Kennzeichen ist dafür schon bebucht. */
    private function version(AccountingTaxCode $code): AccountingTaxCode {
        app(JournalService::class)->postDirect($this->org, [
            'booked_on' => CarbonImmutable::parse('2026-01-05'),
            'memo' => 'Bebucht ' . $code->code,
            'source_key' => 'tax-code-version-test:' . $code->code,
            'lines' => [
                ['accounting_account_id' => $this->account('1200')->id, 'debit' => '10.00', 'credit' => '0.00'],
                ['accounting_account_id' => $this->account('8400')->id, 'debit' => '0.00', 'credit' => '10.00', 'accounting_tax_code_id' => $code->id],
            ],
        ], $this->admin);

        return app(TaxCodeService::class)->update($code, [
            'name' => $code->name,
            'direction' => $code->direction,
            'rate' => '20.00',
            'tax_account_id' => $code->tax_account_id,
            'ustva_base_field' => $code->ustva_base_field,
            'ustva_tax_field' => $code->ustva_tax_field,
            'valid_from' => CarbonImmutable::parse('2026-07-01'),
        ]);
    }

    private function invoice(string $number, string $issuedOn, string $rate = '19.00'): Invoice {
        return Invoice::query()->create([
            'organization_id' => $this->org->id,
            'customer_id' => Customer::factory()->create(['organization_id' => $this->org->id])->id,
            'number' => $number,
            'status' => InvoiceStatus::Issued,
            'issued_on' => $issuedOn,
            'currency' => 'EUR',
            'subtotal' => '100.00',
            'tax_amount' => $rate,
            'total' => '1' . $rate,
            'tax_breakdown' => [['rate' => $rate, 'net' => '100.00', 'tax' => $rate]],
        ])->refresh();
    }

    private function incoming(string $number, string $issuedOn, string $rate, string $tax, string $gross): IncomingEInvoice {
        return IncomingEInvoice::query()->create([
            'organization_id' => $this->org->id,
            'document_id' => Document::factory()->create(['organization_id' => $this->org->id])->id,
            'sha256' => hash('sha256', $number),
            'source' => 'upload',
            'received_at' => now(),
            'status' => IncomingEInvoiceStatus::Approved,
            'invoice_number' => $number,
            'seller_name' => 'Lieferant Beispiel',
            'issue_date' => $issuedOn,
            'currency' => 'EUR',
            'amount_net' => '100.00',
            'amount_tax' => $tax,
            'amount_gross' => $gross,
        ]);
    }

    private function expense(string $date): Expense {
        return Expense::factory()->create([
            'organization_id' => $this->org->id,
            'user_id' => $this->admin->id,
            'date' => $date,
            'status' => ExpenseStatus::Approved,
            'currency' => 'EUR',
            'amount_net' => '100.00',
            'tax_rate' => '19.00',
            'tax_amount' => '19.00',
            'amount_gross' => '119.00',
        ])->refresh();
    }

    private function proposal(PostingSourceKind $kind, Invoice|IncomingEInvoice|Expense|CashEntry $source): PostingProposal {
        return app(PostingSourceRegistry::class)->for($kind)->proposalFor($this->org, $source);
    }

    /** @return list<int> Kennzeichen der Zeilen eines Vorschlags ohne Blocker */
    private function codes(PostingProposal $proposal): array {
        $this->assertSame([], $proposal->blockers);

        return array_values(array_filter(array_map(static fn ($line): ?int => $line->taxCodeId, $proposal->lines)));
    }

    private function blocker(AccountingTaxCode $code, PostingAccountRole $role, string $date): string {
        return (string) __('accounting.inbox.blocker.tax_code_not_valid', ['code' => $code->code, 'role' => $role->label(), 'date' => $date]);
    }

    public function test_the_inbox_uses_the_version_of_the_document_date(): void {
        $next = $this->version($this->output);
        $june = $this->invoice('RE-JUNI', '2026-06-30');
        $july = $this->invoice('RE-JULI', '2026-07-01', '20.00');
        foreach ([[PostingAccountRole::Revenue, '8400', null], [PostingAccountRole::TaxOutput, '1776', $next->id]] as [$role, $number, $codeId]) {
            AccountingPostingRule::query()->create([
                'organization_id' => $this->org->id, 'source_kind' => PostingSourceKind::SalesInvoice, 'role' => $role,
                'accounting_account_id' => $this->account($number)->id, 'accounting_tax_code_id' => $codeId,
                'match_criteria' => ['tax_rate' => '20.00'], 'priority' => 100, 'version' => 1, 'valid_from' => '2026-01-01', 'is_active' => true,
            ]);
        }

        $this->assertSame([$this->output->id], $this->codes($this->proposal(PostingSourceKind::SalesInvoice, $june)));
        $this->assertSame([$next->id], $this->codes($this->proposal(PostingSourceKind::SalesInvoice, $july)));

        // Auch wenn die Regel noch auf die alte Fassung zeigt, gilt ab dem Stichtag die neue.
        AccountingPostingRule::query()->where('accounting_tax_code_id', $next->id)->update(['accounting_tax_code_id' => $this->output->id]);
        $this->assertSame([$this->output->id], $this->codes($this->proposal(PostingSourceKind::SalesInvoice, $june)));
        $this->assertSame([$next->id], $this->codes($this->proposal(PostingSourceKind::SalesInvoice, $july)));

        // 19 % nach dem Stichtag (Leistung davor) passen nicht zur neuen Fassung: klärungsbedürftig statt falsch gebucht (MVP-1936).
        $this->assertSame(
            [(string) __('accounting.inbox.blocker.tax_code_rate', ['code' => 'USt19', 'role' => PostingAccountRole::TaxOutput->label(), 'code_rate' => '20,00', 'rate' => '19,00'])],
            $this->proposal(PostingSourceKind::SalesInvoice, $this->invoice('RE-JULI-ALT', '2026-08-01'))->blockers,
        );

        // Gebucht wird, was der Vorschlag nennt — auch über die Liste mit vorgeladenen Regeln.
        $items = app(PostingInboxService::class)->items($this->org, CarbonImmutable::parse('2026-06-01'), CarbonImmutable::parse('2026-07-31'), PostingSourceKind::SalesInvoice);
        $this->assertSame(
            ['sales_invoice:' . $june->id => [$this->output->id], 'sales_invoice:' . $july->id => [$next->id]],
            $items->mapWithKeys(fn (array $item): array => [$item['kind']->value . ':' . $item['source']->getKey() => $this->codes($item['proposal'])])->sortKeys()->all(),
        );
    }

    public function test_incoming_invoice_and_expense_use_the_version_of_the_document_date(): void {
        $next = $this->version($this->input);

        $this->assertSame([$this->input->id], $this->codes($this->proposal(PostingSourceKind::IncomingInvoice, $this->incoming('ER-JUNI', '2026-06-30', '19.00', '19.00', '119.00'))));
        $this->assertSame([$next->id], $this->codes($this->proposal(PostingSourceKind::IncomingInvoice, $this->incoming('ER-JULI', '2026-07-01', '20.00', '20.00', '120.00'))));
        $this->assertSame([$this->input->id], $this->codes($this->proposal(PostingSourceKind::Expense, $this->expense('2026-06-30'))));

        // Ab dem Stichtag gibt es zu 19 % kein Vorsteuerkennzeichen mehr: klärungsbedürftig statt falsch gebucht.
        $this->assertContains(
            (string) __('accounting.inbox.blocker.expense_rate_without_input_tax', ['rate' => '19,00']),
            $this->proposal(PostingSourceKind::Expense, $this->expense('2026-07-01'))->blockers,
        );
    }

    public function test_a_retired_tax_code_blocks_instead_of_posting(): void {
        $posted = app(JournalService::class)->post(
            app(PostingInboxService::class)->prepare($this->org, $this->proposal(PostingSourceKind::SalesInvoice, $this->invoice('RE-ALT', '2026-02-10')), $this->admin),
            $this->admin,
        );
        app(TaxCodeService::class)->deactivate($this->output);
        app(TaxCodeService::class)->deactivate($this->input);

        $sales = $this->proposal(PostingSourceKind::SalesInvoice, $this->invoice('RE-NEU', '2026-02-11'));
        $this->assertSame([$this->blocker($this->output, PostingAccountRole::TaxOutput, '11.02.2026')], $sales->blockers);
        $this->assertFalse($sales->isPostable());
        $this->assertContains(
            $this->blocker($this->input, PostingAccountRole::TaxInput, '11.02.2026'),
            $this->proposal(PostingSourceKind::IncomingInvoice, $this->incoming('ER-NEU', '2026-02-11', '19.00', '19.00', '119.00'))->blockers,
        );
        $this->assertContains(
            $this->blocker($this->input, PostingAccountRole::TaxInput, '11.02.2026'),
            $this->proposal(PostingSourceKind::Expense, $this->expense('2026-02-11'))->blockers,
        );

        // Die Altbuchung behält ihr Kennzeichen.
        $this->assertContains($this->output->id, $posted->refresh()->lines->pluck('accounting_tax_code_id')->all());
    }

    /** Adapter, die das Kennzeichen ohne eigene Steuerrechnung an die Zeile geben (Kasse). */
    public function test_a_cash_entry_takes_the_version_and_blocks_without_one(): void {
        AccountingPostingRule::query()
            ->where('organization_id', $this->org->id)
            ->where('source_kind', PostingSourceKind::CashEntry->value)
            ->where('role', PostingAccountRole::Revenue->value)
            ->delete();
        AccountingPostingRule::query()->create([
            'organization_id' => $this->org->id,
            'source_kind' => PostingSourceKind::CashEntry,
            'role' => PostingAccountRole::Revenue,
            'accounting_account_id' => $this->account('8400')->id,
            'accounting_tax_code_id' => $this->output->id,
            'priority' => 100,
            'version' => 1,
            'valid_from' => '2026-01-01',
            'is_active' => true,
        ]);
        $next = $this->version($this->output);
        $register = CashRegister::query()->create([
            'organization_id' => $this->org->id,
            'name' => 'Ladenkasse',
            'currency' => 'EUR',
            'opened_on' => '2026-01-01',
            'is_active' => true,
        ]);
        $entry = fn (string $on): CashEntry => app(CashBookService::class)->record($register, [
            'booked_on' => $on,
            'direction' => CashEntry::DIRECTION_IN,
            'amount' => '11.90',
            'purpose' => 'Barverkauf',
            'created_by' => $this->admin->id,
        ]);

        $this->assertSame([$this->output->id], $this->codes($this->proposal(PostingSourceKind::CashEntry, $entry('2026-06-30'))));
        $this->assertSame([$next->id], $this->codes($this->proposal(PostingSourceKind::CashEntry, $entry('2026-07-01'))));

        app(TaxCodeService::class)->deactivate($next);
        $this->assertSame(
            [$this->blocker($this->output, PostingAccountRole::Revenue, '02.07.2026')],
            $this->proposal(PostingSourceKind::CashEntry, $entry('2026-07-02'))->blockers,
        );
    }

    /** Konten-Vorgabe: Das DATEV-Automatikkonto vergleicht die Altbuchung mit dem Satz ihres Buchungstags. */
    public function test_the_datev_check_compares_with_the_version_of_the_booking_day(): void {
        $next = $this->version($this->output);
        $this->assertSame($next->id, $this->account('8400')->default_tax_code_id);
        app(JournalService::class)->postDirect($this->org, [
            'booked_on' => CarbonImmutable::parse('2026-06-15'),
            'memo' => 'Erlös Juni',
            'source_key' => 'tax-code-version-test:datev',
            'lines' => [
                ['accounting_account_id' => $this->account('1400')->id, 'debit' => '119.00', 'credit' => '0.00'],
                ['accounting_account_id' => $this->account('8400')->id, 'debit' => '0.00', 'credit' => '100.00', 'accounting_tax_code_id' => $this->output->id, 'tax_amount' => '19.00'],
                ['accounting_account_id' => $this->account('1776')->id, 'debit' => '0.00', 'credit' => '19.00'],
            ],
        ], $this->admin);

        $check = app(DatevTaxCheckService::class)->forLedger($this->org, CarbonImmutable::parse('2026-06-01'), CarbonImmutable::parse('2026-06-30'));

        $this->assertNotContains(DatevTaxCheckKind::RateMismatch, array_map(static fn (DatevTaxCheckFinding $f): DatevTaxCheckKind => $f->kind, $check->hints()));
    }
}
