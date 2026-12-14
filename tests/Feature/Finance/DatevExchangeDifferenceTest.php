<?php
/*
 * Created on   : Mon Dec 14 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : DatevExchangeDifferenceTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Finance;

use App\Enums\Invoicing\InvoiceStatus;
use App\Models\Accounting\AccountingExchangeRate;
use App\Models\Customer\Customer;
use App\Models\Finance\{BankStatement, BankTransaction, DatevBookingBatch, DatevBookingSource, PaymentAllocation};
use App\Models\Invoicing\Invoice;
use App\Models\Platform\User;
use App\Services\Billing\FinancialFormatsSupport;
use App\Services\Finance\Datev\DatevBookingConfig;
use App\Services\Finance\{DatevBookingService, ReconciliationService};
use CommonToolkit\Enums\CurrencyCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Faktura-Stapel mit Fremdwährungsrechnung (Feature 187, MVP-2019): Die
 * Rechnung geht zum Monatskurs hinaus, je Zahlung kommt eine Zeile für den
 * Kursunterschied dazu. 1.190,00 USD zu 1,10 = 1.081,82 EUR.
 */
final class DatevExchangeDifferenceTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $admin;

    private Customer $customer;

    protected function setUp(): void {
        parent::setUp();
        if (! FinancialFormatsSupport::isAvailable()) {
            $this->markTestSkipped('php-financial-formats nicht verfügbar.');
        }
        $this->travelTo('2026-07-02 09:00:00');
        $this->setUpOrganization([
            'settings' => ['datev' => ['advisor_number' => 12345, 'client_number' => 1, 'skr' => 'skr03', 'debtor_base' => 10000]],
        ]);
        $this->admin = User::factory()->admin()->create(['organization_id' => $this->organization->id]);
        $this->customer = Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Beispiel Übersee GmbH']);
        $this->actingAs($this->admin);
    }

    private function rate(string $period = '2026-05-01', string $rate = '1.10'): void {
        AccountingExchangeRate::query()->create(['organization_id' => $this->organization->id, 'currency' => CurrencyCode::USDollar, 'period' => $period, 'rate' => $rate, 'source' => 'BMF']);
    }

    private function invoice(string $number = 'RE-USD-1'): Invoice {
        return Invoice::query()->create([
            'organization_id' => $this->organization->id, 'customer_id' => $this->customer->id, 'number' => $number,
            'status' => InvoiceStatus::Issued, 'type' => Invoice::TYPE_INVOICE, 'category' => Invoice::CATEGORY_SERVICE,
            'issued_on' => '2026-05-15', 'currency' => 'USD', 'tax_rate' => '19.00',
            'subtotal' => '1000.00', 'tax_amount' => '190.00', 'total' => '1190.00',
        ]);
    }

    private function pay(Invoice $invoice, string $euro, string $document, string $on = '2026-06-10'): PaymentAllocation {
        $transaction = BankTransaction::factory()->create([
            'organization_id' => $this->organization->id, 'bank_statement_id' => BankStatement::factory()->create(['organization_id' => $this->organization->id])->id,
            'booking_date' => $on, 'amount' => $euro, 'currency' => 'EUR',
        ]);
        app(ReconciliationService::class)->confirm($transaction, [['type' => Invoice::class, 'id' => $invoice->id, 'amount' => (float) $euro, 'document_amount' => (float) $document]], $this->admin);

        return PaymentAllocation::query()->where('bank_transaction_id', $transaction->id)->sole();
    }

    /** Legt den Stapel des Monats über die Oberfläche an. */
    private function batch(string $month, bool $reversals = false): DatevBookingBatch {
        $this->post(route('finance.datev.store'), [
            'from' => $month . '-01', 'to' => $month . '-28', 'include_exchange_differences' => '1', 'include_reversals' => $reversals ? '1' : '0',
        ])->assertSessionHasNoErrors();

        return DatevBookingBatch::query()->latest('id')->firstOrFail();
    }

    private function finalize(DatevBookingBatch $batch): string {
        $batch = app(DatevBookingService::class)->finalize($batch, DatevBookingConfig::forOrganization($this->organization->refresh()), $this->admin);

        return (string) Storage::disk(DatevBookingService::DISK)->get((string) $batch->file_path);
    }

    public function test_the_invoice_is_handed_over_at_the_monthly_rate(): void {
        $this->rate();
        $this->invoice();

        $batch = $this->batch('2026-05');

        $source = $batch->sources()->sole();
        $this->assertSame(['1081.82', '1190.00', '1.100000', CurrencyCode::USDollar], [(string) $source->amount, (string) $source->document_amount, (string) $source->exchange_rate, $source->document_currency]);
        $this->get(route('finance.datev.show', $batch))->assertOk()->assertSee('1.190,00 USD');
        $csv = $this->finalize($batch);
        $this->assertStringContainsString('1081,82', $csv);
        $this->assertStringNotContainsString('1190,00', $csv);
    }

    /** Ohne Kurs ginge der Dollarbetrag als Euro hinaus — es entsteht kein Stapel. */
    public function test_a_missing_rate_blocks_the_batch(): void {
        $this->invoice();

        $this->post(route('finance.datev.store'), ['from' => '2026-05-01', 'to' => '2026-05-31'])
            ->assertSessionHasErrors(['from' => __('finance.datev.error.exchange_rate_missing', ['ref' => 'RE-USD-1', 'currency' => 'USD', 'month' => '05/2026'])]);
        $this->assertSame(0, DatevBookingBatch::query()->count());
    }

    public function test_each_payment_adds_its_exchange_difference(): void {
        $this->rate();
        $invoice = $this->invoice();
        $this->finalize($this->batch('2026-05'));
        $this->pay($invoice, '560.00', '595.00');
        $this->pay($invoice, '530.00', '595.00', '2026-06-20');

        $batch = $this->batch('2026-06');

        // 595,00 USD zum Monatskurs = 540,91 EUR; Gewinn 19,09 und Verlust 10,91.
        $rows = $batch->sources()->orderBy('id')->get();
        $this->assertSame(['19.09', '10.91'], $rows->map(static fn (DatevBookingSource $row): string => (string) $row->amount)->all());
        $this->assertSame(['2660', '2150'], $rows->map(static fn (DatevBookingSource $row): string => (string) $row->revenue_account)->all());
        $this->assertSame(['S', 'H'], $rows->map(static fn (DatevBookingSource $row): string => (string) $row->soll_haben)->all());
        $csv = $this->finalize($batch);
        $this->assertStringContainsString('Kursdifferenz Zahlung', $csv);
        $this->assertStringContainsString('1006', $csv);

        // Übergeben ist übergeben: Der nächste Lauf findet nichts mehr.
        $this->post(route('finance.datev.store'), ['from' => '2026-06-01', 'to' => '2026-06-30', 'include_exchange_differences' => '1'])->assertSessionHasErrors('from');
    }

    public function test_a_released_payment_goes_back_as_reversal(): void {
        $this->rate();
        $invoice = $this->invoice();
        $this->finalize($this->batch('2026-05'));
        $payment = $this->pay($invoice, '1120.00', '1190.00');
        $this->finalize($this->batch('2026-06'));

        app(ReconciliationService::class)->unmatch($payment, $this->admin);
        $batch = $this->batch('2026-07', reversals: true);

        $row = $batch->sources()->sole();
        $this->assertTrue($row->is_reversal);
        $this->assertSame(['38.18', '2660'], [(string) $row->amount, (string) $row->revenue_account]);
    }

    public function test_without_the_option_no_line_is_added(): void {
        $this->rate();
        $invoice = $this->invoice();
        $this->pay($invoice, '1120.00', '1190.00', '2026-05-20');

        $sources = app(DatevBookingService::class)->collectBookingReady($this->organization, ['from' => '2026-05-01', 'to' => '2026-05-31']);

        $this->assertCount(1, $sources);
        $this->assertInstanceOf(Invoice::class, $sources->sole());
        $this->get(route('finance.datev.create'))->assertOk()->assertSee('name="include_exchange_differences"', false);
        $this->get(route('finance.datev.config'))->assertOk()->assertSee('name="datev[exchange_gain_account]"', false);
    }
}
