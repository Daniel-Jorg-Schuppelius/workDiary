<?php
/*
 * Created on   : Sat Jun 13 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PaymentReconciliationTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace Tests\Feature\Finance;

use App\Enums\Finance\{AllocationKind, BalanceCheck, MatchStatus, TransactionDirection};
use App\Enums\Invoicing\InvoiceStatus;
use App\Models\Customer\Customer;
use App\Models\Finance\{BankStatement, BankTransaction, PaymentAllocation};
use App\Models\Invoicing\Invoice;
use App\Models\Platform\{Organization, User};
use App\Models\Travel\Expense;
use App\Services\Finance\{BankImportException, BankImportService, MatchingService, ReconciliationService};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Zahlungsabgleich (Feature 045, Priorität 3 / Phase 4): Import, Matching,
 * Bestätigung, Reversibilität, Dubletten, Verschlüsselung, Mandantentrennung.
 */
class PaymentReconciliationTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $admin;

    private Customer $customer;

    protected function setUp(): void {
        parent::setUp();
        // Optionalpaket-Guard (AGENTS.md §9.1) — Muster PaymentReconciliationSplitTest.
        if (! \App\Services\Billing\FinancialFormatsSupport::isAvailable()) {
            $this->markTestSkipped('php-financial-formats nicht verfügbar.');
        }
        $this->setUpOrganization();
        $this->admin = User::factory()->admin()->create(['organization_id' => $this->organization->id]);
        $this->actingAs($this->admin);
        $this->customer = Customer::create([
            'organization_id' => $this->organization->id,
            'name' => 'Muster GmbH',
            'currency' => 'EUR',
            'created_by' => $this->admin->id,
        ]);
    }

    private function camtFile(): UploadedFile {
        return new UploadedFile(base_path('tests/Fixtures/finance/camt053_sample.xml'), 'camt.xml', 'text/xml', null, true);
    }

    private function mt940File(): UploadedFile {
        return new UploadedFile(base_path('tests/Fixtures/finance/mt940_sample.sta'), 'mt940.sta', 'text/plain', null, true);
    }

    private function importService(): BankImportService {
        return app(BankImportService::class);
    }

    /** @param array<string, mixed> $extra */
    private function makeInvoice(string $number = 'RE-2026-0007', string $total = '119.00', InvoiceStatus $status = InvoiceStatus::Issued, string $type = Invoice::TYPE_INVOICE, array $extra = []): Invoice {
        return Invoice::create($extra + [
            'organization_id' => $this->organization->id,
            'customer_id' => $this->customer->id,
            'number' => $number,
            'status' => $status,
            'type' => $type,
            'category' => Invoice::CATEGORY_SERVICE,
            'issued_on' => '2026-05-01',
            'currency' => 'EUR',
            'tax_rate' => '19.00',
            'subtotal' => '100.00',
            'tax_amount' => '19.00',
            'total' => $total,
            'created_by' => $this->admin->id,
        ]);
    }

    public function test_camt_import_creates_statement_and_transactions(): void {
        $statements = $this->importService()->import($this->camtFile(), $this->organization->id);

        $this->assertCount(1, $statements);
        $statement = $statements[0];
        $this->assertSame(1, $statement->tx_count);
        $this->assertSame(BalanceCheck::Ok, $statement->balance_check);

        $tx = $statement->transactions()->first();
        $this->assertNotNull($tx);
        $this->assertSame(TransactionDirection::Credit, $tx->direction);
        $this->assertSame('119.00', $tx->amount);
        $this->assertContains('RE-2026-0007', $tx->extracted_refs);
        $this->assertSame(MatchStatus::Unmatched, $tx->match_status);
    }

    public function test_mt940_import_creates_statement(): void {
        $statements = $this->importService()->import($this->mt940File(), $this->organization->id);

        $this->assertCount(1, $statements);
        $this->assertSame(1, $statements[0]->tx_count);
        $this->assertSame(BalanceCheck::Ok, $statements[0]->balance_check);
    }

    public function test_reimport_same_file_is_rejected_as_duplicate(): void {
        $this->importService()->import($this->camtFile(), $this->organization->id);

        $this->expectException(BankImportException::class);
        $this->importService()->import($this->camtFile(), $this->organization->id);
    }

    public function test_suggestion_matches_invoice_by_number_and_amount(): void {
        $invoice = $this->makeInvoice();
        $statements = $this->importService()->import($this->camtFile(), $this->organization->id);
        $tx = $statements[0]->transactions()->first();

        $suggestions = app(MatchingService::class)->suggestFor($tx);

        $this->assertNotEmpty($suggestions);
        $this->assertTrue($suggestions[0]['target']->is($invoice));
        $this->assertContains('reference', $suggestions[0]['reasons']);
        $this->assertContains('amount', $suggestions[0]['reasons']);
    }

    public function test_confirm_sets_invoice_paid_and_writes_hash_event(): void {
        $invoice = $this->makeInvoice();
        $statements = $this->importService()->import($this->camtFile(), $this->organization->id);
        $tx = $statements[0]->transactions()->first();

        app(ReconciliationService::class)->confirm($tx, [[
            'type' => Invoice::class,
            'id' => $invoice->id,
            'amount' => 119.00,
        ]]);

        $invoice->refresh();
        $tx->refresh();
        $this->assertSame(InvoiceStatus::Paid, $invoice->status);
        $this->assertSame('2026-05-15', $invoice->paid_on?->toDateString());
        $this->assertSame(MatchStatus::Matched, $tx->match_status);
        $this->assertDatabaseHas('payment_reconciliation_events', [
            'bank_transaction_id' => $tx->id,
            'event' => 'confirmed',
        ]);
    }

    public function test_partial_payment_keeps_invoice_open(): void {
        $invoice = $this->makeInvoice(total: '500.00');
        $statements = $this->importService()->import($this->camtFile(), $this->organization->id);
        $tx = $statements[0]->transactions()->first();

        app(ReconciliationService::class)->confirm($tx, [[
            'type' => Invoice::class,
            'id' => $invoice->id,
            'amount' => 119.00,
            'kind' => AllocationKind::Partial,
        ]]);

        $invoice->refresh();
        // MVP-162 (Feature 066): Teilzahlung ist jetzt ein sichtbarer
        // Zwischenstatus — vorher blieb die Rechnung stumm auf issued.
        $this->assertSame(InvoiceStatus::PartiallyPaid, $invoice->status);
        $this->assertNull($invoice->paid_on);
    }

    /**
     * Whitebox 2026-07-10 (G12): Wird die (einzige) Teilzahlungs-Zuordnung
     * zurückgenommen, darf die Rechnung nicht auf `partially_paid` hängen
     * bleiben (Mahnwesen-relevant) — zurück auf `issued`.
     */
    public function test_unmatch_reverts_partially_paid_to_issued(): void {
        $invoice = $this->makeInvoice(total: '500.00');
        $statements = $this->importService()->import($this->camtFile(), $this->organization->id);
        $tx = $statements[0]->transactions()->first();

        app(ReconciliationService::class)->confirm($tx, [[
            'type' => Invoice::class,
            'id' => $invoice->id,
            'amount' => 119.00,
            'kind' => AllocationKind::Partial,
        ]]);
        $this->assertSame(InvoiceStatus::PartiallyPaid, $invoice->refresh()->status);

        $allocation = PaymentAllocation::query()->where('bank_transaction_id', $tx->id)->firstOrFail();
        app(ReconciliationService::class)->unmatch($allocation);

        $this->assertSame(InvoiceStatus::Issued, $invoice->refresh()->status);
        $this->assertNull($invoice->paid_on);
    }

    public function test_unmatch_reverts_invoice_paid_reversibly(): void {
        $invoice = $this->makeInvoice();
        $statements = $this->importService()->import($this->camtFile(), $this->organization->id);
        $tx = $statements[0]->transactions()->first();

        app(ReconciliationService::class)->confirm($tx, [[
            'type' => Invoice::class,
            'id' => $invoice->id,
            'amount' => 119.00,
        ]]);
        $allocation = PaymentAllocation::query()->where('bank_transaction_id', $tx->id)->firstOrFail();

        app(ReconciliationService::class)->unmatch($allocation);

        $invoice->refresh();
        $tx->refresh();
        $this->assertSame(InvoiceStatus::Issued, $invoice->status);
        $this->assertNull($invoice->paid_on);
        // Bankumsatz unverändert, nur Status zurück auf offen.
        $this->assertSame(MatchStatus::Unmatched, $tx->match_status);
        $this->assertSame('119.00', $tx->amount);
        $this->assertSoftDeleted('payment_allocations', ['id' => $allocation->id]);
    }

    public function test_expense_reimbursement_via_debit(): void {
        $expense = Expense::factory()->approved()->create([
            'organization_id' => $this->organization->id,
            'user_id' => $this->admin->id,
            'amount_net' => '100.00',
            'tax_rate' => '19.00',
            'amount_gross' => '119.00',
            'currency' => 'EUR',
            'reimbursed_at' => null,
        ]);

        $tx = BankTransaction::factory()->create([
            'organization_id' => $this->organization->id,
            'bank_statement_id' => BankStatement::factory()->create(['organization_id' => $this->organization->id])->id,
            'amount' => '119.00',
            'direction' => TransactionDirection::Debit,
            'match_status' => MatchStatus::Unmatched,
        ]);

        app(ReconciliationService::class)->confirm($tx, [[
            'type' => Expense::class,
            'id' => $expense->id,
            'amount' => 119.00,
            'kind' => AllocationKind::Reimbursement,
        ]]);

        $expense->refresh();
        $this->assertNotNull($expense->reimbursed_at);
        $this->assertNotNull($expense->reimbursement_reference);
    }

    public function test_cross_org_invoice_is_never_suggested(): void {
        // Fremde Organisation mit gleicher Rechnungsnummer.
        $otherOrg = Organization::factory()->create();
        $otherCustomer = Customer::create([
            'organization_id' => $otherOrg->id,
            'name' => 'Fremd AG',
            'currency' => 'EUR',
        ]);
        Invoice::create([
            'organization_id' => $otherOrg->id,
            'customer_id' => $otherCustomer->id,
            'number' => 'RE-2026-0007',
            'status' => InvoiceStatus::Issued,
            'type' => Invoice::TYPE_INVOICE,
            'category' => Invoice::CATEGORY_SERVICE,
            'currency' => 'EUR',
            'tax_rate' => '19.00',
            'subtotal' => '100.00',
            'tax_amount' => '19.00',
            'total' => '119.00',
        ]);

        $statements = $this->importService()->import($this->camtFile(), $this->organization->id);
        $tx = $statements[0]->transactions()->first();

        $suggestions = app(MatchingService::class)->suggestFor($tx);

        // Keine Vorschläge: die einzige passende Rechnung gehört einer fremden Org
        // (OrganizationScope blendet sie aus).
        $this->assertEmpty($suggestions);
    }

    public function test_counterparty_name_is_encrypted_at_rest(): void {
        $statements = $this->importService()->import($this->camtFile(), $this->organization->id);
        $tx = $statements[0]->transactions()->first();

        $this->assertSame('Muster GmbH', $tx->counterparty_name);

        // Roher DB-Wert darf NICHT der Klartext sein.
        $raw = DB::table('bank_transactions')->where('id', $tx->id)->value('counterparty_name');
        $this->assertNotNull($raw);
        $this->assertStringNotContainsString('Muster GmbH', (string) $raw);
    }

    public function test_balance_mismatch_is_flagged(): void {
        // Manipulierte Datei: Schlusssaldo passt nicht zur Umsatzsumme.
        $xml = (string) file_get_contents(base_path('tests/Fixtures/finance/camt053_sample.xml'));
        $tampered = str_replace('<Amt Ccy="EUR">1119.00</Amt>', '<Amt Ccy="EUR">9999.00</Amt>', $xml);
        $path = sys_get_temp_dir() . '/camt_tampered_' . uniqid() . '.xml';
        file_put_contents($path, $tampered);

        $statements = $this->importService()->import(
            new UploadedFile($path, 'camt.xml', 'text/xml', null, true),
            $this->organization->id,
        );

        $this->assertSame(BalanceCheck::Mismatch, $statements[0]->balance_check);
    }

    public function test_user_without_permission_cannot_access_reconciliation(): void {
        $user = User::factory()->create(['organization_id' => $this->organization->id]);
        $this->actingAs($user);

        $this->get(route('finance.reconciliation.index'))->assertForbidden();
    }

    private function bankTransaction(string $amount, array $attributes = []): BankTransaction {
        return BankTransaction::factory()->create($attributes + [
            'organization_id' => $this->organization->id,
            'bank_statement_id' => BankStatement::factory()->create(['organization_id' => $this->organization->id])->id,
            'amount' => $amount,
        ]);
    }

    public function test_reexported_statement_does_not_duplicate_transactions(): void {
        $camt = (string) file_get_contents(base_path('tests/Fixtures/finance/camt053_sample.xml'));
        $this->assertStringContainsString('TEST-CAMT-053-0001', $camt);

        $this->importService()->importContent($camt, 'mai.xml', $this->organization->id);
        $before = BankTransaction::query()->count();
        try {
            // Derselbe Auszug, im Bankportal erneut erzeugt: nur die Nachrichtenkennung ist neu.
            $this->importService()->importContent(str_replace('TEST-CAMT-053-0001', 'TEST-CAMT-053-0002', $camt), 'mai-neu.xml', $this->organization->id);
        } catch (BankImportException) {
            // Abweisen ist ebenfalls richtig.
        }

        $this->assertSame($before, BankTransaction::query()->count(), 'Derselbe Auszug legt keinen Umsatz ein zweites Mal an.');
    }

    public function test_an_overlapping_statement_adds_only_the_new_transactions(): void {
        $camt = (string) file_get_contents(base_path('tests/Fixtures/finance/camt053_sample.xml'));
        $this->importService()->importContent($camt, 'mai.xml', $this->organization->id);

        // Zweiter Abruf ab dem 10.05. bis in den Juni: der Umsatz vom 15.05. steht wieder drin.
        $second = str_replace(
            ['TEST-CAMT-053-0001', '<Dt><Dt>2026-05-01</Dt></Dt>', '<Amt Ccy="EUR">1119.00</Amt>', '<Dt><Dt>2026-05-31</Dt></Dt>', '</Stmt>'],
            ['TEST-CAMT-053-0002', '<Dt><Dt>2026-05-10</Dt></Dt>', '<Amt Ccy="EUR">1169.00</Amt>', '<Dt><Dt>2026-06-10</Dt></Dt>', <<<'XML'
                <Ntry>
                    <NtryRef>0002</NtryRef>
                    <Amt Ccy="EUR">50.00</Amt>
                    <CdtDbtInd>CRDT</CdtDbtInd>
                    <Sts><Cd>BOOK</Cd></Sts>
                    <BookgDt><Dt>2026-06-05</Dt></BookgDt>
                    <ValDt><Dt>2026-06-05</Dt></ValDt>
                    <NtryDtls><TxDtls>
                        <Refs><EndToEndId>RE-2026-0009</EndToEndId></Refs>
                        <Amt Ccy="EUR">50.00</Amt>
                        <RmtInf><Ustrd>Zahlung Rechnung RE-2026-0009</Ustrd></RmtInf>
                    </TxDtls></NtryDtls>
                </Ntry>
            </Stmt>
            XML],
            $camt,
        );
        $statements = $this->importService()->importContent($second, 'mai-juni.xml', $this->organization->id);

        $this->assertCount(1, $statements);
        $this->assertSame(1, $statements[0]->tx_count);
        $this->assertSame(1, $statements[0]->known_tx_count);
        $this->assertSame(BalanceCheck::Ok, $statements[0]->balance_check, 'Die Salden gelten für die ganze Datei.');
        $this->assertSame(['119.00', '50.00'], BankTransaction::query()->orderBy('booking_date')->pluck('amount')->all());
    }

    public function test_equal_transactions_of_one_statement_or_of_a_following_statement_stay_separate(): void {
        $camt = (string) file_get_contents(base_path('tests/Fixtures/finance/camt053_sample.xml'));
        $day = str_replace(['<Dt><Dt>2026-05-01</Dt></Dt>', '<Dt><Dt>2026-05-31</Dt></Dt>'], '<Dt><Dt>2026-05-15</Dt></Dt>', $camt);

        // Zwei Auszüge desselben Tages, der zweite schließt an den ersten an und trägt einen gleichen Umsatz.
        $this->importService()->importContent($day, 'tag-1.xml', $this->organization->id);
        $following = str_replace(
            ['TEST-CAMT-053-0001', '<Amt Ccy="EUR">1119.00</Amt>', '<Amt Ccy="EUR">1000.00</Amt>'],
            ['TEST-CAMT-053-0002', '<Amt Ccy="EUR">1238.00</Amt>', '<Amt Ccy="EUR">1119.00</Amt>'],
            $day,
        );
        $statements = $this->importService()->importContent($following, 'tag-2.xml', $this->organization->id);

        $this->assertSame(0, $statements[0]->known_tx_count);
        $this->assertSame(2, BankTransaction::query()->count(), 'Der Anschlussauszug trägt einen eigenen Umsatz.');
    }

    public function test_transaction_with_unallocated_rest_stays_open(): void {
        $invoice = $this->makeInvoice('RE-2026-0100', '1000.00');
        $tx = $this->bankTransaction('1500.00');

        app(ReconciliationService::class)->confirm($tx, [['type' => Invoice::class, 'id' => $invoice->id, 'amount' => 1000.00]]);

        $this->assertNotSame(MatchStatus::Matched, $tx->refresh()->match_status, '500,00 des Umsatzes sind keinem Beleg zugeordnet.');
    }

    public function test_unmatch_after_late_payment_reopens_the_rest(): void {
        $invoice = $this->makeInvoice('RE-2026-0110', '1000.00');
        $invoice->update(['issued_on' => '2026-05-01', 'skonto_percent' => '2.00', 'skonto_days' => 10]);
        $svc = app(ReconciliationService::class);

        $svc->confirm($this->bankTransaction('980.00', ['booking_date' => '2026-06-15']), [['type' => Invoice::class, 'id' => $invoice->id, 'amount' => 980.00]]);
        $this->assertSame(InvoiceStatus::PartiallyPaid, $invoice->fresh()->status);
        $rest = $this->bankTransaction('20.00', ['booking_date' => '2026-06-20']);
        $svc->confirm($rest, [['type' => Invoice::class, 'id' => $invoice->id, 'amount' => 20.00]]);
        $this->assertSame(InvoiceStatus::Paid, $invoice->fresh()->status);

        $svc->unmatch(PaymentAllocation::query()->where('bank_transaction_id', $rest->id)->firstOrFail());

        $this->assertSame(InvoiceStatus::PartiallyPaid, $invoice->fresh()->status);
    }

    public function test_unmatching_a_compensated_allocation_does_not_double_the_open_amount(): void {
        $invoice = $this->makeInvoice('RE-2026-0120', '1000.00');
        $collect = $this->bankTransaction('1000.00');
        $return = $this->bankTransaction('1000.00', ['direction' => TransactionDirection::Debit, 'is_reversal' => true]);
        $svc = app(ReconciliationService::class);

        $svc->confirm($collect, [['type' => Invoice::class, 'id' => $invoice->id, 'amount' => 1000.00]]);
        $original = PaymentAllocation::query()->where('bank_transaction_id', $collect->id)->firstOrFail();
        $svc->processReturn($return, $original, 'AC04');
        try {
            $svc->unmatch($original);
        } catch (BankImportException) {
            // Abweisen ist richtig.
        }

        $this->assertSame(1000.0, app(\App\Services\Invoicing\DunningService::class)->openAmount($invoice->fresh())->toFloat());
    }

    public function test_a_payment_cannot_be_allocated_as_pure_discount(): void {
        $invoice = $this->makeInvoice('RE-2026-0130', '1000.00');
        $tx = $this->bankTransaction('980.00');

        try {
            app(ReconciliationService::class)->confirm($tx, [['type' => Invoice::class, 'id' => $invoice->id, 'amount' => 980.00, 'kind' => AllocationKind::Skonto]]);
        } catch (BankImportException) {
            // Abweisen ist richtig.
        }

        $paid = (float) PaymentAllocation::query()->where('allocatable_id', $invoice->id)->where('kind', '!=', AllocationKind::Skonto->value)->sum('amount');
        $this->assertTrue($tx->refresh()->match_status !== MatchStatus::Matched || $paid === 980.0, 'Geld vom Konto verschwindet nicht als Skonto.');
    }

    /** Abschlags- und Schlussrechnung sind Forderungen wie jede Rechnung. */
    public function test_down_payment_and_final_invoices_are_suggested_and_offered_for_assignment(): void {
        $down = $this->makeInvoice('AR-2026-0001', '595.00', type: Invoice::TYPE_DOWN_PAYMENT);
        $final = $this->makeInvoice('SR-2026-0001', '1190.00', type: Invoice::TYPE_FINAL);
        $proforma = $this->makeInvoice('PF-2026-0001', '595.00', type: Invoice::TYPE_PROFORMA);
        $tx = $this->bankTransaction('595.00', ['extracted_refs' => ['AR-2026-0001'], 'booking_date' => '2026-05-10']);

        $suggested = array_map(static fn (array $suggestion): int => (int) $suggestion['target']->getKey(), app(MatchingService::class)->suggestFor($tx));
        $this->assertContains($down->id, $suggested, 'Die Abschlagsrechnung wird zur Zahlung vorgeschlagen.');
        $this->assertNotContains($proforma->id, $suggested, 'Eine Pro-forma-Rechnung ist keine Forderung.');

        $dialog = (string) $this->get(route('finance.reconciliation.assign-form', $tx))->assertOk()->getContent();
        $this->assertStringContainsString('invoice:' . $down->sqid, $dialog);
        $this->assertStringContainsString('invoice:' . $final->sqid, $dialog);
        $this->assertStringNotContainsString('invoice:' . $proforma->sqid, $dialog);
    }

    private function creditNote(string $number = 'G-2026-0001', InvoiceStatus $status = InvoiceStatus::Issued): Invoice {
        $paid = $this->makeInvoice('RE-2026-0140', '1190.00', InvoiceStatus::Paid);

        return $this->makeInvoice($number, '-1190.00', $status, Invoice::TYPE_CREDIT_NOTE, ['parent_invoice_id' => $paid->id, 'subtotal' => '-1000.00', 'tax_amount' => '-190.00']);
    }

    /** Die Gutschrift einer bezahlten Rechnung wird ausgezahlt: Die Belastung gehört zu ihr. */
    public function test_a_debit_pays_out_a_credit_note_as_negative_allocation(): void {
        $credit = $this->creditNote();
        $tx = $this->bankTransaction('1190.00', ['direction' => TransactionDirection::Debit]);

        $dialog = (string) $this->get(route('finance.reconciliation.assign-form', $tx))->assertOk()->getContent();
        $this->assertStringContainsString('invoice:' . $credit->sqid, $dialog, 'Die Belegsuche bietet die Gutschrift zur Auszahlung an.');
        $suggestion = app(MatchingService::class)->suggestFor($tx)[0] ?? null;
        $this->assertTrue($suggestion !== null && $suggestion['target']->is($credit) && $suggestion['open_amount'] === 1190.0, 'Der Betrag des Guthabens schlägt die Gutschrift vor.');
        $this->assertSame([], app(MatchingService::class)->suggestFor($this->bankTransaction('1190.00')), 'Ein Geldeingang schlägt keine Gutschrift vor.');

        $this->post(route('finance.reconciliation.confirm', $tx), ['allocations' => [['target' => 'invoice:' . $credit->sqid, 'amount' => '1190.00']]])
            ->assertSessionHasNoErrors()->assertSessionMissing('error');

        $allocation = PaymentAllocation::query()->where('bank_transaction_id', $tx->id)->sole();
        $this->assertSame('-1190.00', (string) $allocation->amount, 'Die Auszahlung steht wie ein Rückfluss mit negativem Betrag.');
        $this->assertSame(AllocationKind::Payment, $allocation->kind);
        $this->assertSame(MatchStatus::Matched, $tx->refresh()->match_status);
        $this->assertSame(InvoiceStatus::Issued, $credit->refresh()->status);

        $next = $this->bankTransaction('10.00', ['direction' => TransactionDirection::Debit]);
        $this->assertStringNotContainsString('invoice:' . $credit->sqid, (string) $this->get(route('finance.reconciliation.assign-form', $next))->getContent(), 'Ausgezahlt: nicht noch einmal angeboten.');
        $this->expectException(BankImportException::class);
        app(ReconciliationService::class)->confirm($next, [['type' => Invoice::class, 'id' => $credit->id, 'amount' => 10.00]]);
    }

    public function test_a_credit_note_takes_no_incoming_money_and_no_payout_beyond_its_amount(): void {
        $credit = $this->creditNote();
        $service = app(ReconciliationService::class);
        $rejected = function (BankTransaction $tx, Invoice $target, float $amount) use ($service): bool {
            try {
                $service->confirm($tx, [['type' => Invoice::class, 'id' => $target->id, 'amount' => $amount]]);
            } catch (BankImportException) {
                return true;
            }

            return false;
        };

        $this->assertTrue($rejected($this->bankTransaction('1190.00'), $credit, 1190.00), 'Ein Geldeingang zahlt keine Gutschrift aus.');
        $this->assertTrue($rejected($this->bankTransaction('1200.00', ['direction' => TransactionDirection::Debit]), $credit, 1200.00), 'Mehr als die Gutschrift wird nicht ausgezahlt.');
        $draft = $this->makeInvoice('G-2026-0002', '-119.00', InvoiceStatus::Draft, Invoice::TYPE_CREDIT_NOTE);
        $this->assertTrue($rejected($this->bankTransaction('119.00', ['direction' => TransactionDirection::Debit]), $draft, 119.00), 'Ein Entwurf wird nicht ausgezahlt.');
        $this->assertSame(0, PaymentAllocation::query()->count());
    }

    public function test_a_payout_in_parts_and_its_unmatch_keep_the_rest_of_the_credit_note(): void {
        $credit = $this->creditNote();
        $service = app(ReconciliationService::class);
        $first = $this->bankTransaction('500.00', ['direction' => TransactionDirection::Debit]);
        $service->confirm($first, [['type' => Invoice::class, 'id' => $credit->id, 'amount' => 500.00]]);

        $second = $this->bankTransaction('700.00', ['direction' => TransactionDirection::Debit]);
        try {
            $service->confirm($second, [['type' => Invoice::class, 'id' => $credit->id, 'amount' => 700.00]]);
            $this->fail('700,00 übersteigen den Rest von 690,00.');
        } catch (BankImportException) {
            // Abweisen ist richtig.
        }
        $service->unmatch(PaymentAllocation::query()->where('bank_transaction_id', $first->id)->sole());
        $this->assertSame(MatchStatus::Unmatched, $first->refresh()->match_status);

        $service->confirm($second, [['type' => Invoice::class, 'id' => $credit->id, 'amount' => 700.00]]);
        $this->assertSame('-700.00', (string) PaymentAllocation::query()->where('bank_transaction_id', $second->id)->sole()->amount);
    }
}
