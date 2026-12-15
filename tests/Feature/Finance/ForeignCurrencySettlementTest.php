<?php
/*
 * Created on   : Mon Dec 14 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ForeignCurrencySettlementTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Finance;

use App\Enums\Finance\{AccountingEntryStatus, AllocationKind, BwaGroup, EuerCategory, OpenItemStatus, PostingSourceKind, ProfitDetermination, SettlementKind};
use App\Enums\Invoicing\{IncomingEInvoiceStatus, InvoiceStatus};
use App\Models\Accounting\{AccountingAccount, AccountingEntry, AccountingExchangeRate, AccountingOpenItem, AccountingOpenItemSettlement, AccountingPostingRule};
use App\Models\Customer\Customer;
use App\Models\Document\Document;
use App\Models\Finance\{BankStatement, BankTransaction, PaymentAllocation};
use App\Models\Invoicing\{IncomingEInvoice, Invoice};
use App\Models\Platform\{Organization, User};
use App\Services\Accounting\{AccountingProfileService, ChartOfAccountsTemplateService, FiscalYearService, JournalService, LedgerDatevExportService, OpenItemService};
use App\Services\Accounting\Posting\{PostingInboxService, PostingProposal, PostingSourceRegistry};
use App\Services\Accounting\Reports\{BwaAccountMapper, ExchangeDifferenceBuilder};
use App\Services\Billing\FinancialFormatsSupport;
use App\Services\Finance\Gdpdu\{LedgerOpenItemsSection, PaymentAllocationsSection};
use App\Services\Finance\{MatchingService, ReconciliationService};
use App\Services\Invoicing\{InvoiceGenerator, InvoiceIssueService};
use Carbon\CarbonImmutable;
use CommonToolkit\Enums\CurrencyCode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Kursdifferenz zwischen Fremdwährungsbeleg und Zahlung (Feature 187):
 * Rechnung 1.190,00 USD zum Kurs 1,10 = 1.081,82 EUR.
 */
final class ForeignCurrencySettlementTest extends TestCase {
    use RefreshDatabase;

    private Organization $org;

    private User $admin;

    protected function setUp(): void {
        parent::setUp();
        $this->travelTo(CarbonImmutable::create(2026, 3, 2, 10));
        $this->org = Organization::factory()->create();
        app()->instance('currentOrganization', $this->org);
        $this->admin = User::factory()->admin()->create(['organization_id' => $this->org->id]);

        $startsOn = CarbonImmutable::create(2026, 1, 1);
        app(AccountingProfileService::class)->configure($this->org, [
            'profit_determination' => ProfitDetermination::DoubleEntry, 'base_currency' => CurrencyCode::Euro,
            'fiscal_year_start_month' => 1, 'starts_on' => $startsOn, 'note' => null,
        ]);
        app(FiscalYearService::class)->create($this->org, $startsOn);
        app(AccountingProfileService::class)->activateLocal($this->org, $this->admin);
        app(ChartOfAccountsTemplateService::class)->apply($this->org, 'skr03', $startsOn);
        foreach (['2026-01-01' => '1.10', '2026-02-01' => '1.05'] as $period => $rate) {
            AccountingExchangeRate::query()->create(['organization_id' => $this->org->id, 'currency' => CurrencyCode::USDollar, 'period' => $period, 'rate' => $rate, 'source' => 'BMF']);
        }
        $this->actingAs($this->admin);
    }

    private function invoice(string $number = 'RE-USD-1', array $attributes = []): Invoice {
        return Invoice::query()->create($attributes + [
            'organization_id' => $this->org->id, 'customer_id' => Customer::factory()->create(['organization_id' => $this->org->id])->id,
            'number' => $number, 'status' => InvoiceStatus::Issued, 'issued_on' => '2026-01-15', 'due_on' => '2026-02-14', 'currency' => 'USD',
            'subtotal' => '1000.00', 'tax_amount' => '190.00', 'total' => '1190.00', 'tax_breakdown' => [['rate' => '19.00', 'net' => '1000.00', 'tax' => '190.00']],
        ])->refresh();
    }

    private function incoming(string $number = 'ER-USD-1'): IncomingEInvoice {
        return IncomingEInvoice::query()->create([
            'organization_id' => $this->org->id, 'document_id' => Document::factory()->create(['organization_id' => $this->org->id])->id,
            'sha256' => hash('sha256', uniqid($number, true)), 'source' => 'upload', 'received_at' => now(), 'status' => IncomingEInvoiceStatus::Approved,
            'invoice_number' => $number, 'seller_name' => 'Lieferant Beispiel', 'issue_date' => '2026-01-12', 'due_date' => '2026-02-20',
            'currency' => 'USD', 'amount_net' => '1000.00', 'amount_tax' => '190.00', 'amount_gross' => '1190.00',
        ]);
    }

    private function transaction(string $amount, string $direction = 'credit', string $on = '2026-02-10', array $attributes = []): BankTransaction {
        return BankTransaction::factory()->create($attributes + [
            'organization_id' => $this->org->id, 'bank_statement_id' => BankStatement::factory()->create(['organization_id' => $this->org->id])->id,
            'booking_date' => $on, 'amount' => $amount, 'direction' => $direction, 'currency' => 'EUR',
        ]);
    }

    /** Ordnet eine EUR-Zahlung einem Belegbetrag zu und liefert die Zahlungszuordnung. */
    private function pay(Invoice|IncomingEInvoice $target, string $euro, string $document, string $on = '2026-02-10', ?AllocationKind $kind = null): PaymentAllocation {
        $transaction = $this->transaction($euro, $target instanceof Invoice ? 'credit' : 'debit', $on);
        app(ReconciliationService::class)->confirm($transaction, [array_filter([
            'type' => $target::class, 'id' => $target->id, 'amount' => (float) $euro, 'document_amount' => (float) $document, 'kind' => $kind,
        ])], $this->admin);

        return PaymentAllocation::query()->where('bank_transaction_id', $transaction->id)->where('kind', '!=', AllocationKind::Skonto->value)->sole();
    }

    private function proposal(PostingSourceKind $kind, Model $source): PostingProposal {
        return app(PostingSourceRegistry::class)->for($kind)->proposalFor($this->org, $source->refresh());
    }

    private function book(PostingSourceKind $kind, Model $source): AccountingEntry {
        $proposal = $this->proposal($kind, $source);
        $this->assertTrue($proposal->isPostable(), implode(' | ', $proposal->blockers));

        return app(JournalService::class)->post(app(PostingInboxService::class)->prepare($this->org, $proposal, $this->admin), $this->admin);
    }

    private function item(Model $source): AccountingOpenItem {
        return AccountingOpenItem::query()->where('source_type', $source->getMorphClass())->where('source_id', $source->getKey())->sole();
    }

    /** @return array<string, array{0: string, 1: string}> Kontonummer ⇒ [Soll, Haben] */
    private function lines(AccountingEntry $entry): array {
        return $entry->refresh()->lines->load('account')
            ->mapWithKeys(static fn ($line): array => [(string) $line->account->number => [$line->debit->getAmount(), $line->credit->getAmount()]])
            ->all();
    }

    public function test_the_open_item_carries_the_document_amount_and_rate(): void {
        $invoice = $this->invoice();
        $this->book(PostingSourceKind::SalesInvoice, $invoice);

        $item = $this->item($invoice);
        $this->assertSame('1081.82', $item->original_amount?->getAmount());
        $this->assertSame(CurrencyCode::USDollar, $item->document_currency);
        $this->assertSame('1190.00', $item->document_open_amount?->getAmount());
        $this->assertSame('1.100000', $item->exchange_rate?->getValue());
    }

    public function test_a_receipt_above_the_booked_value_is_an_exchange_gain(): void {
        $invoice = $this->invoice();
        $this->book(PostingSourceKind::SalesInvoice, $invoice);
        $payment = $this->pay($invoice, '1120.00', '1190.00');
        $this->assertSame(InvoiceStatus::Paid, $invoice->refresh()->status);

        $entry = $this->book(PostingSourceKind::Payment, $payment);

        $this->assertEquals(['1200' => ['1120.00', '0.00'], '1400' => ['0.00', '1081.82'], '2660' => ['0.00', '38.18']], $this->lines($entry));
        $item = $this->item($invoice);
        $this->assertSame(OpenItemStatus::Settled, $item->status);
        $this->assertSame('0.00', $item->document_open_amount?->getAmount());
        $settlement = $item->settlements->sole();
        $this->assertSame('1081.82', $settlement->amount?->getAmount());
        $this->assertSame('1190.00', $settlement->document_amount);
        $this->assertSame('38.18', $settlement->exchange_difference?->getAmount());
        $this->assertSame('1.062500', $settlement->exchange_rate);
    }

    public function test_a_receipt_below_the_booked_value_is_an_exchange_loss(): void {
        $invoice = $this->invoice();
        $this->book(PostingSourceKind::SalesInvoice, $invoice);

        $entry = $this->book(PostingSourceKind::Payment, $this->pay($invoice, '1050.00', '1190.00'));

        $this->assertEquals(['1200' => ['1050.00', '0.00'], '1400' => ['0.00', '1081.82'], '2150' => ['31.82', '0.00']], $this->lines($entry));
        $this->assertSame('-31.82', $this->item($invoice)->settlements->sole()->exchange_difference?->getAmount());
        $this->assertSame(OpenItemStatus::Settled, $this->item($invoice)->status);
    }

    /** Bei der Verbindlichkeit dreht sich die Richtung: Mehr zu zahlen ist Verlust. */
    public function test_a_payable_books_the_opposite_direction(): void {
        $dear = $this->incoming('ER-TEUER');
        $cheap = $this->incoming('ER-GUENSTIG');
        $this->book(PostingSourceKind::IncomingInvoice, $dear);
        $this->book(PostingSourceKind::IncomingInvoice, $cheap);

        $loss = $this->lines($this->book(PostingSourceKind::Payment, $this->pay($dear, '1120.00', '1190.00')));
        $gain = $this->lines($this->book(PostingSourceKind::Payment, $this->pay($cheap, '1050.00', '1190.00')));

        $this->assertEquals(['1600' => ['1081.82', '0.00'], '1200' => ['0.00', '1120.00'], '2150' => ['38.18', '0.00']], $loss);
        $this->assertEquals(['1600' => ['1081.82', '0.00'], '1200' => ['0.00', '1050.00'], '2660' => ['0.00', '31.82']], $gain);
        $this->assertSame(OpenItemStatus::Settled, $this->item($dear)->status);
        $this->assertSame(OpenItemStatus::Settled, $this->item($cheap)->status);
    }

    /** Drei krumme Teilzahlungen schließen den Posten ohne Cent-Rest. */
    public function test_partial_payments_leave_no_rounding_remainder(): void {
        $invoice = $this->invoice();
        $this->book(PostingSourceKind::SalesInvoice, $invoice);

        foreach ([['370.00', '396.67'], ['372.10', '396.67'], ['375.00', '396.66']] as $index => [$euro, $document]) {
            $this->book(PostingSourceKind::Payment, $this->pay($invoice, $euro, $document));
            $this->assertSame($index < 2 ? OpenItemStatus::PartiallySettled : OpenItemStatus::Settled, $this->item($invoice)->status);
        }

        $item = $this->item($invoice);
        $this->assertSame(['0.00', '0.00'], [$item->open_amount?->getAmount(), $item->document_open_amount?->getAmount()]);
        $this->assertSame('1081.82', number_format($item->settlements->sum(static fn ($s): float => (float) $s->amount->getAmount()), 2, '.', ''));
        // 1.117,10 EUR geflossen gegen 1.081,82 EUR gebucht.
        $this->assertSame('35.28', number_format($item->settlements->sum(static fn ($s): float => (float) $s->exchange_difference->getAmount()), 2, '.', ''));
        $this->assertSame(InvoiceStatus::Paid, $invoice->refresh()->status);
    }

    /** Zwei wartende Entwürfe dürfen nicht beide den ganzen Rest nehmen. */
    public function test_drafts_waiting_for_approval_share_the_remainder(): void {
        $invoice = $this->invoice();
        $this->book(PostingSourceKind::SalesInvoice, $invoice);
        $first = $this->pay($invoice, '560.00', '595.00');
        $second = $this->pay($invoice, '561.00', '595.00');
        $inbox = app(PostingInboxService::class);

        $drafts = [$inbox->prepare($this->org, $this->proposal(PostingSourceKind::Payment, $first), $this->admin), $inbox->prepare($this->org, $this->proposal(PostingSourceKind::Payment, $second), $this->admin)];
        $this->assertSame(['540.91', '540.91'], array_map(static fn (AccountingEntry $entry): string => (string) $entry->snapshot['settlement_exchange']['book_amount'], $drafts));

        foreach ($drafts as $draft) {
            app(JournalService::class)->post($draft->refresh(), $this->admin);
        }
        $this->assertSame(OpenItemStatus::Settled, $this->item($invoice)->status);
    }

    /** Skonto mindert zum Buchkurs; die Kursdifferenz entsteht nur am Geld. */
    public function test_cash_discount_is_taken_at_the_booked_rate(): void {
        $invoice = $this->invoice(attributes: ['skonto_percent' => '2.00', 'skonto_days' => 30]);
        $this->book(PostingSourceKind::SalesInvoice, $invoice);

        $payment = $this->pay($invoice, '1100.00', '1166.20');
        $this->assertSame(AllocationKind::Payment, $payment->kind);
        $this->assertSame(InvoiceStatus::Paid, $invoice->refresh()->status);
        $discount = PaymentAllocation::query()->where('kind', AllocationKind::Skonto->value)->sole();
        $this->assertSame('23.80', $discount->coverage());

        $this->assertEquals(['1200' => ['1100.00', '0.00'], '1400' => ['0.00', '1060.18'], '2660' => ['0.00', '39.82']], $this->lines($this->book(PostingSourceKind::Payment, $payment)));
        $entry = $this->book(PostingSourceKind::Payment, $discount);
        // 23,80 USD zum Buchkurs = Rest des Postens, geteilt in Netto und Steuer (§ 17 UStG).
        $this->assertSame(['0.00', '21.64'], $this->lines($entry)['1400'] ?? null);
        $this->assertArrayNotHasKey('2660', $this->lines($entry));
        $this->assertArrayNotHasKey('2150', $this->lines($entry));
        $this->assertSame(OpenItemStatus::Settled, $this->item($invoice)->status);
    }

    public function test_a_returned_payment_takes_its_exchange_difference_back(): void {
        $invoice = $this->invoice();
        $this->book(PostingSourceKind::SalesInvoice, $invoice);
        $payment = $this->pay($invoice, '1120.00', '1190.00');
        $this->book(PostingSourceKind::Payment, $payment);

        $return = $this->transaction('1120.00', 'debit', '2026-02-20', ['is_reversal' => true, 'return_reason' => 'AC04']);
        app(ReconciliationService::class)->processReturn($return, $payment, 'AC04', $this->admin);
        $entry = $this->book(PostingSourceKind::Payment, PaymentAllocation::query()->where('bank_transaction_id', $return->id)->sole());

        $this->assertEquals(['1200' => ['0.00', '1120.00'], '1400' => ['1081.82', '0.00'], '2660' => ['38.18', '0.00']], $this->lines($entry));
        $item = $this->item($invoice);
        $this->assertSame(['1081.82', '1190.00'], [$item->open_amount?->getAmount(), $item->document_open_amount?->getAmount()]);
        $this->assertSame(0.0, round((float) AccountingOpenItemSettlement::query()->sum('exchange_difference'), 2));
        $this->assertSame(InvoiceStatus::Issued, $invoice->refresh()->status);

        // Der zurückgenommene Gewinn mindert die Gewinne und erscheint nicht als Verlust.
        $totals = app(ExchangeDifferenceBuilder::class)->build($this->org, CarbonImmutable::create(2026, 2, 1), CarbonImmutable::create(2026, 2, 28))['totals'];
        $this->assertSame([2, '0.00', '0.00', '0.00'], [$totals['count'], $totals['gain']->getAmount(), $totals['loss']->getAmount(), $totals['net']->getAmount()]);
    }

    /** Ein ausgezahlter Einbehalt findet den geschlossenen Posten wieder, in Teilen und ohne Cent-Rest. */
    public function test_a_retention_paid_later_settles_at_the_booked_rate(): void {
        $invoice = $this->invoice();
        $this->book(PostingSourceKind::SalesInvoice, $invoice);
        app(OpenItemService::class)->settle($this->item($invoice), SettlementKind::Retention, '108.18');
        $this->book(PostingSourceKind::Payment, $this->pay($invoice, '1000.00', '1071.00'));
        $this->assertSame(OpenItemStatus::Settled, $this->item($invoice)->status);

        $first = $this->lines($this->book(PostingSourceKind::Payment, $this->pay($invoice, '50.00', '50.00')));
        $second = $this->lines($this->book(PostingSourceKind::Payment, $this->pay($invoice, '65.00', '69.00')));

        $this->assertEquals(['1200' => ['50.00', '0.00'], '1400' => ['0.00', '45.45'], '2660' => ['0.00', '4.55']], $first);
        $this->assertEquals(['1200' => ['65.00', '0.00'], '1400' => ['0.00', '62.73'], '2660' => ['0.00', '2.27']], $second);
        $item = $this->item($invoice);
        $this->assertSame([OpenItemStatus::Settled, '0.00', '0.00'], [$item->status, $item->open_amount?->getAmount(), $item->document_open_amount?->getAmount()]);
        $this->assertSame([], app(OpenItemService::class)->retained($item));
    }

    /** Wird die Zahlungsbuchung storniert, steht der Posten wieder mit seinem Belegbetrag offen. */
    public function test_reversing_the_payment_entry_reopens_both_amounts(): void {
        $invoice = $this->invoice();
        $this->book(PostingSourceKind::SalesInvoice, $invoice);
        $entry = $this->book(PostingSourceKind::Payment, $this->pay($invoice, '560.00', '595.00'));

        app(JournalService::class)->reverse($entry->refresh(), 'Falsch zugeordnet', $this->admin);

        $item = $this->item($invoice);
        $this->assertSame(['1081.82', '1190.00'], [$item->open_amount?->getAmount(), $item->document_open_amount?->getAmount()]);
        $this->assertSame(0.0, round((float) AccountingOpenItemSettlement::query()->sum('exchange_difference'), 2));
    }

    public function test_the_payment_waits_for_the_foreign_document(): void {
        $invoice = $this->invoice();
        $payment = $this->pay($invoice, '1120.00', '1190.00');

        $this->assertContains(__('accounting.inbox.blocker.foreign_document_not_posted', ['currency' => 'USD', 'base' => 'EUR']), $this->proposal(PostingSourceKind::Payment, $payment)->blockers);
    }

    /** Ohne Regel gilt das Konto aus den DATEV-Einstellungen, ohne Konto bleibt die Zahlung liegen. */
    public function test_the_exchange_account_falls_back_to_the_settings(): void {
        AccountingPostingRule::query()->whereIn('role', ['exchange_gain', 'exchange_loss'])->delete();
        $invoice = $this->invoice();
        $this->book(PostingSourceKind::SalesInvoice, $invoice);
        $payment = $this->pay($invoice, '1120.00', '1190.00');

        $this->assertTrue($this->proposal(PostingSourceKind::Payment, $payment)->isPostable());
        $settings = (array) $this->org->settings;
        $settings['datev']['exchange_gain_account'] = '9999';
        $this->org->forceFill(['settings' => $settings])->save();
        $blocked = $this->proposal(PostingSourceKind::Payment, $payment);
        $this->assertFalse($blocked->isPostable());
        $this->assertStringContainsString('9999', implode(' ', $blocked->blockers));
    }

    /** Der Stornobeleg nimmt den Kurs der stornierten Rechnung, nicht den seines eigenen Monats. */
    public function test_a_cancellation_uses_the_rate_of_the_cancelled_invoice(): void {
        $invoice = $this->invoice();
        $this->book(PostingSourceKind::SalesInvoice, $invoice);
        $this->travelTo('2026-02-05 10:00:00');
        $invoice->items()->create(['organization_id' => $this->org->id, 'description' => 'Beratung', 'quantity' => '1', 'unit' => 'Psch.', 'unit_price' => '1000.00', 'amount' => '1000.00', 'tax_rate' => '19.00', 'position' => 1]);
        $cancellation = app(InvoiceIssueService::class)->issue(app(InvoiceGenerator::class)->cancellationFor($invoice, 'Doppelt abgerechnet', $this->admin->id))->refresh();

        $entry = $this->book(PostingSourceKind::SalesInvoice, $cancellation);

        $this->assertSame(['0.00', '1081.82'], $this->lines($entry)['1400'] ?? null);
        $item = $this->item($invoice);
        $this->assertSame(OpenItemStatus::Settled, $item->status);
        $this->assertSame('0.00', $item->document_open_amount?->getAmount());
    }

    /** Kursrest von Hand: nur am Fremdwährungsposten, Konto nach Richtung. */
    public function test_an_exchange_remainder_is_settled_by_hand(): void {
        $invoice = $this->invoice();
        $this->book(PostingSourceKind::SalesInvoice, $invoice);
        $item = $this->item($invoice);
        $this->get(route('finance.accounting.open-items.settle-form', $item))->assertOk()
            ->assertSee('value="exchange_difference"', false)->assertSee('1.190,00');

        $this->post(route('finance.accounting.open-items.settle', $item), ['kind' => 'exchange_difference', 'amount' => '81.82'])
            ->assertSessionHasNoErrors();

        $settlement = $item->refresh()->settlements->sole();
        $this->assertSame(SettlementKind::ExchangeDifference, $settlement->kind);
        $this->assertSame('-81.82', $settlement->exchange_difference?->getAmount());
        $this->assertEquals(['2150' => ['81.82', '0.00'], '1400' => ['0.00', '81.82']], $this->lines($settlement->entry));

        $euro = $this->invoice('RE-EUR-1', ['currency' => 'EUR']);
        $this->book(PostingSourceKind::SalesInvoice, $euro);
        $this->expectException(ValidationException::class);
        app(OpenItemService::class)->settle($this->item($euro), SettlementKind::ExchangeDifference, '1.00');
    }

    /** Der Abgleich erkennt die EUR-Zahlung zum jüngsten Kurs als vollständig — mit vorbelegtem Belegbetrag. */
    public function test_the_reconciliation_recognizes_the_payment_by_rate(): void {
        $invoice = $this->invoice();
        $transaction = $this->transaction('1133.33', attributes: ['purpose' => 'Rechnung RE-USD-1', 'extracted_refs' => ['RE-USD-1']]);

        $suggestion = app(MatchingService::class)->suggestFor($transaction)[0] ?? null;
        $this->assertTrue($suggestion['target']->is($invoice));
        $this->assertSame(AllocationKind::Payment, $suggestion['kind']);
        $this->assertSame(1190.0, $suggestion['document_amount']);
        $this->assertTrue($suggestion['foreign_currency']);

        $this->get(route('finance.reconciliation.show', $transaction->statement))->assertOk()
            ->assertSee('name="allocations[0][document_amount]"', false)->assertSee('value="1190.00"', false);
        $this->post(route('finance.reconciliation.confirm', $transaction), ['allocations' => [[
            'type' => 'invoice', 'id' => $invoice->sqid, 'amount' => '1133.33', 'document_amount' => '1190.00',
        ]]])->assertSessionHasNoErrors();

        $allocation = PaymentAllocation::query()->sole();
        $this->assertSame(['1133.33', '1190.00', CurrencyCode::USDollar], [(string) $allocation->amount, (string) $allocation->document_amount, $allocation->document_currency]);
        $this->assertSame(InvoiceStatus::Paid, $invoice->refresh()->status);
        $this->get(route('finance.reconciliation.show', $transaction->statement))->assertOk()->assertSee('1.190,00 USD');
    }

    /** Ohne Kurs und ohne Angabe wird nichts geraten. */
    public function test_without_rate_the_document_amount_is_required(): void {
        $invoice = $this->invoice('RE-GBP-1', ['currency' => 'GBP']);
        $transaction = $this->transaction('1400.00');

        $this->post(route('finance.reconciliation.confirm', $transaction), ['allocations' => [['type' => 'invoice', 'id' => $invoice->sqid, 'amount' => '1400.00']]])
            ->assertSessionHas('error');

        $this->assertSame(0, PaymentAllocation::query()->count());
    }

    public function test_the_report_sums_gains_and_losses_per_currency(): void {
        $gain = $this->invoice('RE-GEWINN');
        $loss = $this->invoice('RE-VERLUST');
        foreach ([[$gain, '1120.00', '2026-02-10'], [$loss, '1050.00', '2026-02-28']] as [$invoice, $euro, $on]) {
            $this->book(PostingSourceKind::SalesInvoice, $invoice);
            $this->book(PostingSourceKind::Payment, $this->pay($invoice, $euro, '1190.00', $on));
        }
        $this->assertSame(0, AccountingEntry::query()->where('status', AccountingEntryStatus::Draft->value)->count());

        $this->get(route('reports.accounting.exchange-differences', ['from' => '2026-02-01', 'to' => '2026-02-28']))->assertOk()
            ->assertSee('RE-GEWINN')->assertSee('RE-VERLUST')->assertSee('38,18')->assertSee('31,82')->assertSee('6,36');
        $this->get(route('reports.accounting.exchange-differences', ['from' => '2026-01-01', 'to' => '2026-01-31']))->assertOk()->assertDontSee('RE-GEWINN');
        $this->get(route('reports.accounting.exchange-differences', ['from' => '2026-02-01', 'to' => '2026-02-28', 'currency' => 'GBP']))->assertOk()->assertDontSee('RE-GEWINN');

        $csv = (string) $this->get(route('reports.accounting.exchange-differences', ['from' => '2026-02-01', 'to' => '2026-02-28', 'export' => 'csv']))->assertOk()->getContent();
        $this->assertStringContainsString('RE-VERLUST', $csv);
        $this->assertStringContainsString('-31.82', $csv);
        $this->get(route('reports.accounting.index'))->assertOk()->assertSee(route('reports.accounting.exchange-differences'), false);
    }

    /** Hinweis erst ab der eingestellten Abweichung; gebucht wird damit nichts. */
    public function test_the_open_item_shows_a_rate_deviation(): void {
        $invoice = $this->invoice();
        $this->book(PostingSourceKind::SalesInvoice, $invoice);

        // 1.190,00 USD zu 1,05 = 1.133,33 EUR, 4,8 % über dem Buchwert.
        $this->get(route('finance.accounting.open-items.index'))->assertOk()->assertSee('1.190,00')->assertDontSee('1.133,33');
        $settings = (array) $this->org->settings;
        $settings['finance']['reconciliation']['exchange_percent'] = 2;
        $this->org->forceFill(['settings' => $settings])->save();
        $this->admin->refresh();
        $this->get(route('finance.accounting.open-items.index'))->assertOk()->assertSee('1.133,33')->assertSee('4,8 %');
        $this->assertSame('1081.82', $this->item($invoice)->open_amount?->getAmount());
    }

    public function test_exports_name_document_amount_and_rate(): void {
        $invoice = $this->invoice();
        $entry = $this->book(PostingSourceKind::SalesInvoice, $invoice);
        $payment = $this->pay($invoice, '560.00', '595.00');
        $this->book(PostingSourceKind::Payment, $payment);
        [$from, $to] = [CarbonImmutable::create(2026, 1, 1), CarbonImmutable::create(2026, 12, 31)];

        $openItem = iterator_to_array((new LedgerOpenItemsSection())->rows($this->org, $from, $to), false)[0];
        $this->assertSame(['USD', '1190,00', '595,00', '1,100000'], array_slice($openItem, -4));
        $allocation = iterator_to_array((new PaymentAllocationsSection())->rows($this->org, $from, $to), false)[0];
        $this->assertSame(['595,00', 'USD'], array_slice($allocation, -3, 2));

        if (FinancialFormatsSupport::isAvailable()) {
            $this->org->update(['settings' => ['datev' => ['advisor_number' => 12345, 'client_number' => 1, 'skr' => 'skr03']]]);
            $export = app(LedgerDatevExportService::class);
            $this->assertNotSame([], $export->batchRows($entry));
            $this->assertStringContainsString('1081,82', $export->buildExtf($this->org, $from, CarbonImmutable::create(2026, 1, 31))['content']);
        }
    }

    /** § 277 Abs. 5 HGB: sonstiger betrieblicher Ertrag und Aufwand, kein Zins. */
    public function test_exchange_accounts_belong_to_other_operating_results(): void {
        $mapper = app(BwaAccountMapper::class);
        foreach (['skr03' => ['2660', '2150'], 'skr04' => ['4840', '6880']] as $chart => [$gain, $loss]) {
            $org = Organization::factory()->create();
            app(ChartOfAccountsTemplateService::class)->apply($org, $chart, CarbonImmutable::create(2026, 1, 1));
            $account = static fn (string $number): AccountingAccount => AccountingAccount::query()->withoutGlobalScopes()->where('organization_id', $org->id)->where('number', $number)->sole();

            $this->assertSame(BwaGroup::OtherOperatingIncome, $mapper->groupFor($account($gain), $chart), $chart);
            $this->assertSame(BwaGroup::OtherCosts, $mapper->groupFor($account($loss), $chart), $chart);
            $this->assertSame([EuerCategory::Income, EuerCategory::Expense], [$account($gain)->euer_category, $account($loss)->euer_category]);
        }
    }

    public function test_the_backfill_reads_document_amounts_from_the_booking(): void {
        $invoice = $this->invoice();
        $this->book(PostingSourceKind::SalesInvoice, $invoice);
        $item = $this->item($invoice);
        $cleared = ['document_currency' => null, 'document_amount' => null, 'document_open_amount' => null, 'exchange_rate' => null];
        DB::table('accounting_open_items')->where('id', $item->id)->update(['open_amount' => '540.91'] + $cleared);

        $migration = require database_path('migrations/2027_05_13_100100_add_document_currency_to_accounting_open_items.php');
        (new \ReflectionMethod($migration, 'backfill'))->invoke($migration);

        $item->refresh();
        $this->assertSame([CurrencyCode::USDollar, '1190.00', '595.00'], [$item->document_currency, $item->document_amount?->getAmount(), $item->document_open_amount?->getAmount()]);
        $this->assertSame('1.100000', (string) $item->exchange_rate?->getValue());
    }

    /** Vorhandene Vorlagen-Kontenpläne bekommen Konten und Regeln einmal; eigene Entscheidungen bleiben. */
    public function test_the_account_backfill_is_additive_and_idempotent(): void {
        $rules = AccountingPostingRule::query()->where('organization_id', $this->org->id)->where('source_kind', PostingSourceKind::Payment->value);
        (clone $rules)->whereIn('role', ['exchange_gain', 'exchange_loss', 'payable'])->delete();
        $accounts = AccountingAccount::query()->where('organization_id', $this->org->id);
        (clone $accounts)->where('number', '2660')->delete();
        (clone $accounts)->where('number', '2150')->update(['name' => 'Eigene Bezeichnung']);

        $migration = require database_path('migrations/2027_05_13_100300_add_exchange_difference_template_accounts.php');
        $migration->up();
        $migration->up();

        $this->assertSame(1, (clone $accounts)->where('number', '2660')->count());
        $this->assertSame('Eigene Bezeichnung', (clone $accounts)->where('number', '2150')->sole()->name);
        $numbers = (clone $rules)->whereIn('role', ['exchange_gain', 'exchange_loss', 'payable'])->with('account')->get()
            ->mapWithKeys(static fn (AccountingPostingRule $rule): array => [$rule->role->value => $rule->account?->number])->sortKeys()->all();
        $this->assertSame(['exchange_gain' => '2660', 'exchange_loss' => '2150', 'payable' => '1600'], $numbers);
        $this->assertSame(3, (clone $rules)->whereIn('role', ['exchange_gain', 'exchange_loss', 'payable'])->count());
    }
}
