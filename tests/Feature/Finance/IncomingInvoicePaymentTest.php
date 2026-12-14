<?php
/*
 * Created on   : Mon Dec 14 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : IncomingInvoicePaymentTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Finance;

use App\Enums\Finance\{AllocationKind, MatchStatus};
use App\Enums\Invoicing\IncomingEInvoiceStatus;
use App\Models\Document\Document;
use App\Models\Finance\{BankStatement, BankTransaction, PaymentAllocation};
use App\Models\Invoicing\IncomingEInvoice;
use App\Models\Platform\User;
use App\Services\Billing\Sepa\PaymentProposalService;
use App\Services\Finance\{MatchingService, ReconciliationService};
use App\Services\Invoicing\IncomingInvoiceCoverage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/** Eingangsrechnung als Ziel im Zahlungsabgleich (Feature 187, MVP-2016). */
final class IncomingInvoicePaymentTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $admin;

    protected function setUp(): void {
        parent::setUp();
        $this->travelTo('2026-03-02 09:00:00');
        $this->setUpOrganization();
        $this->admin = User::factory()->admin()->create(['organization_id' => $this->organization->id]);
        $this->actingAs($this->admin);
    }

    /** @param  array<string, mixed>  $attributes */
    private function invoice(array $attributes = []): IncomingEInvoice {
        return IncomingEInvoice::query()->create($attributes + [
            'organization_id' => $this->organization->id,
            'document_id' => Document::factory()->create(['organization_id' => $this->organization->id, 'document_type' => 'invoice'])->id,
            'sha256' => hash('sha256', uniqid('er', true)), 'source' => 'upload', 'received_at' => now(), 'status' => IncomingEInvoiceStatus::PaymentReleased,
            'invoice_number' => 'ER-500', 'seller_name' => 'Lieferant Beispiel', 'issue_date' => '2026-02-12', 'due_date' => '2026-03-14',
            'currency' => 'EUR', 'amount_net' => '1000.00', 'amount_tax' => '190.00', 'amount_gross' => '1190.00', 'creditor_iban' => 'DE89370400440532013000',
        ]);
    }

    /** @param  array<string, mixed>  $attributes */
    private function debit(string $amount, array $attributes = []): BankTransaction {
        return BankTransaction::factory()->create($attributes + [
            'organization_id' => $this->organization->id, 'bank_statement_id' => BankStatement::factory()->create(['organization_id' => $this->organization->id])->id,
            'booking_date' => '2026-02-25', 'amount' => $amount, 'direction' => 'debit', 'currency' => 'EUR',
        ]);
    }

    private function pay(IncomingEInvoice $invoice, string $amount): PaymentAllocation {
        $transaction = $this->debit($amount);
        app(ReconciliationService::class)->confirm($transaction, [['type' => IncomingEInvoice::class, 'id' => $invoice->id, 'amount' => (float) $amount]], $this->admin);

        return PaymentAllocation::query()->where('bank_transaction_id', $transaction->id)->where('kind', '!=', AllocationKind::Skonto->value)->sole();
    }

    private function open(IncomingEInvoice $invoice): string {
        return app(IncomingInvoiceCoverage::class)->open($invoice->refresh())->getAmount();
    }

    public function test_the_debit_is_suggested_and_assigned_to_the_incoming_invoice(): void {
        $invoice = $this->invoice();
        $transaction = $this->debit('1190.00', ['purpose' => 'Rechnung ER-500', 'extracted_refs' => ['ER-500']]);

        $suggestion = app(MatchingService::class)->suggestFor($transaction)[0] ?? null;
        $this->assertTrue($suggestion['target']->is($invoice));
        $this->get(route('finance.reconciliation.show', $transaction->statement))->assertOk()->assertSee('ER-500');
        $this->get(route('finance.reconciliation.assign-form', $transaction))->assertOk()->assertSee('incoming:' . $invoice->sqid, false);

        $this->post(route('finance.reconciliation.confirm', $transaction), ['allocations' => [['target' => 'incoming:' . $invoice->sqid, 'amount' => '1190.00']]])
            ->assertSessionHasNoErrors();

        $this->assertSame(MatchStatus::Matched, $transaction->refresh()->match_status);
        $this->assertSame(AllocationKind::Payment, PaymentAllocation::query()->sole()->kind);
        $this->assertSame('0.00', $this->open($invoice));
        $this->get(route('finance.incoming-invoices.show', $invoice->document))->assertOk()
            ->assertSee(__('bank.incoming.paid'))->assertSee(route('finance.reconciliation.show', $transaction->statement), false);
    }

    /** Teilzahlung mindert den Zahlungsvorschlag, die volle nimmt die Rechnung heraus. */
    public function test_the_payment_proposal_respects_bank_payments(): void {
        $invoice = $this->invoice();
        $this->pay($invoice, '400.00');

        $proposal = app(PaymentProposalService::class)->proposals()->sole();
        $this->assertSame([790.0, 400.0, null], [$proposal['amount'], $proposal['paid'], $proposal['blocked']]);
        $this->get(route('finance.payment-runs.proposals'))->assertOk()->assertSee('400,00');

        $this->pay($invoice, '790.00');
        $this->assertSame('0.00', $this->open($invoice));
        $this->assertCount(0, app(PaymentProposalService::class)->proposals());
    }

    /** Die SEPA-Überweisung lautet auf Euro: Ein Dollarbetrag ginge 1:1 hinaus. */
    public function test_a_foreign_currency_invoice_is_blocked_in_the_payment_run(): void {
        $this->invoice(['currency' => 'USD']);

        $this->assertSame('foreign_currency', app(PaymentProposalService::class)->proposals()->sole()['blocked']);
        $this->get(route('finance.payment-runs.proposals'))->assertOk()->assertSee(__('sepa.blocked.foreign_currency'));
    }

    /** Gewährtes Skonto gilt als anerkannt, wenn die Zahlung in der Frist liegt. */
    public function test_supplier_discount_closes_the_invoice(): void {
        $invoice = $this->invoice(['discount_percent' => '2.00', 'discount_days' => 14]);

        $this->pay($invoice, '1166.20');

        $this->assertSame('0.00', $this->open($invoice));
        $this->assertSame('23.80', PaymentAllocation::query()->where('kind', AllocationKind::Skonto->value)->sole()->coverage());
    }

    public function test_releasing_the_payment_reopens_the_invoice(): void {
        $invoice = $this->invoice(['discount_percent' => '2.00', 'discount_days' => 14]);

        app(ReconciliationService::class)->unmatch($this->pay($invoice, '1166.20'), $this->admin);

        $this->assertSame('1190.00', $this->open($invoice));
        $this->assertSame(0, PaymentAllocation::query()->count());
    }

    /** Nicht freigegebene Rechnungen sind noch keine Verbindlichkeit. */
    public function test_only_approved_invoices_are_offered(): void {
        $this->invoice(['status' => IncomingEInvoiceStatus::Received, 'invoice_number' => 'ER-501']);

        $this->assertCount(0, app(IncomingInvoiceCoverage::class)->assignable());
    }

    /** Der Bestand freigegebener Rechnungen wächst ständig: Die Zahl der Abfragen darf nicht mitwachsen. */
    public function test_the_statement_page_asks_for_payables_once(): void {
        $statement = BankStatement::factory()->create(['organization_id' => $this->organization->id]);
        $count = function () use ($statement): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get(route('finance.reconciliation.show', $statement))->assertOk();
            DB::disableQueryLog();

            return collect(DB::getQueryLog())->filter(static fn (array $query): bool => str_contains($query['query'], 'incoming_einvoices') || str_contains($query['query'], 'incoming_invoice_retentions'))->count();
        };
        foreach (['119.00', '238.00'] as $amount) {
            $this->debit($amount, ['bank_statement_id' => $statement->id]);
        }
        $this->invoice();
        $count(); // Der erste Aufruf füllt die Zähler der Navigation.
        $single = $count();
        foreach (range(1, 8) as $i) {
            $this->invoice(['invoice_number' => 'ER-60' . $i]);
        }

        $this->assertGreaterThan(0, $single);
        $this->assertSame($single, $count());
    }
}
