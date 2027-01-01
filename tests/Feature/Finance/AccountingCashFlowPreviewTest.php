<?php
/*
 * Created on   : Mon Dec 14 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : AccountingCashFlowPreviewTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Finance;

use App\Enums\Finance\{AllocationKind, DepreciationMethod, PostingSourceKind, ProfitDetermination, SettlementKind, TaxationMethod, VatFilingInterval};
use App\Enums\Invoicing\InvoiceStatus;
use App\Models\Accounting\{AccountingAccount, AccountingEntry, AccountingOpenItem, AccountingTaxCode, FixedAssetClass};
use App\Models\Customer\Customer;
use App\Models\Finance\{BankStatement, BankTransaction, PaymentAllocation};
use App\Models\Invoicing\Invoice;
use App\Models\Platform\{Organization, User};
use App\Services\Accounting\{AccountingProfileService, ChartOfAccountsTemplateService, FiscalYearService, JournalService, OpenItemService, TaxationMethodResolver};
use App\Services\Accounting\Filing\{VatFieldBreakdownService, VatReturnPeriod, VatReturnService};
use App\Services\Accounting\Posting\{PostingInboxService, PostingSourceRegistry};
use App\Services\Accounting\Reports\{DataQualityBuilder, EuerPreviewBuilder, VatPreviewBuilder};
use App\Support\MorphMap;
use Carbon\CarbonImmutable;
use CommonToolkit\Enums\CurrencyCode;
use CommonToolkit\Helper\Data\NumberHelper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * EÜR- und Ist-USt-Vorschau zählen, was geflossen ist (Phase 205), die
 * Kennziffern der Umsätze mit Steuer ebenso (MVP-2029). Durchweg dieselbe
 * Rechnung über 1.000,00 + 190,00 EUR mit dem Kontenplan SKR03.
 */
final class AccountingCashFlowPreviewTest extends TestCase {
    use RefreshDatabase;

    private const string RECEIVABLE = '1400';

    private const string PAYABLE = '1600';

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
            'profit_determination' => ProfitDetermination::Euer, 'base_currency' => CurrencyCode::Euro,
            'fiscal_year_start_month' => 1, 'starts_on' => $this->startsOn, 'note' => null,
        ]);
        app(FiscalYearService::class)->create($this->org, $this->startsOn);
        app(AccountingProfileService::class)->activateLocal($this->org, $this->admin);
        app(ChartOfAccountsTemplateService::class)->apply($this->org, 'skr03', $this->startsOn);
        app(TaxationMethodResolver::class)->switchTo($this->org, TaxationMethod::Credit, $this->startsOn, $this->admin, null);
        $this->actingAs($this->admin);
    }

    private function account(string $number): int {
        return (int) AccountingAccount::query()->where('organization_id', $this->org->id)->where('number', $number)->sole()->id;
    }

    /**
     * Zeilen als „Konto Seite Betrag [Kennzeichen [Steuer]]“.
     *
     * @return list<array<string, mixed>>
     */
    private function lines(string ...$lines): array {
        return array_values(array_map(function (string $line): array {
            [$number, $side, $amount, $code, $tax] = explode(' ', $line) + [3 => null, 4 => null];

            return ['accounting_account_id' => $this->account($number), 'debit' => $side === 'S' ? $amount : '0.00', 'credit' => $side === 'H' ? $amount : '0.00']
                + ($code === null ? [] : ['accounting_tax_code_id' => AccountingTaxCode::query()->where('organization_id', $this->org->id)->where('code', $code)->sole()->id, 'tax_amount' => $tax])
                + (in_array($number, [self::RECEIVABLE, self::PAYABLE], true) ? ['counterparty_type' => MorphMap::alias(Customer::class), 'counterparty_id' => $this->customer->id] : []);
        }, $lines));
    }

    private function manual(string $on, string ...$lines): AccountingEntry {
        return app(JournalService::class)->postDirect($this->org, [
            'booked_on' => CarbonImmutable::parse($on), 'memo' => 'Handbuchung', 'source_key' => uniqid('cash-flow:', true), 'lines' => $this->lines(...$lines),
        ], $this->admin);
    }

    private function cancel(AccountingEntry $entry): AccountingEntry {
        return app(JournalService::class)->reverse($entry, 'Fehlbuchung', $this->admin);
    }

    private function book(PostingSourceKind $kind, Invoice|PaymentAllocation $source): AccountingEntry {
        $proposal = app(PostingSourceRegistry::class)->for($kind)->proposalFor($this->org, $source);
        $this->assertTrue($proposal->isPostable(), implode(' | ', $proposal->blockers));

        return app(JournalService::class)->post(app(PostingInboxService::class)->prepare($this->org, $proposal, $this->admin), $this->admin);
    }

    private function unposted(string $type = Invoice::TYPE_INVOICE, string $net = '1000.00', string $tax = '190.00', string $total = '1190.00', ?Invoice $corrects = null): Invoice {
        return Invoice::query()->create([
            'organization_id' => $this->org->id, 'customer_id' => $this->customer->id, 'type' => $type, 'number' => uniqid('RE-', true),
            'parent_invoice_id' => $corrects?->id,
            'status' => InvoiceStatus::Issued, 'issued_on' => '2026-01-15', 'due_on' => '2026-02-14', 'currency' => 'EUR',
            'subtotal' => $net, 'tax_amount' => $tax, 'total' => $total, 'tax_breakdown' => [['rate' => '19.00', 'net' => $net, 'tax' => $tax]],
        ])->refresh();
    }

    private function invoice(): Invoice {
        $invoice = $this->unposted();
        $this->book(PostingSourceKind::SalesInvoice, $invoice);

        return $invoice;
    }

    private function pay(Invoice $invoice, string $amount, AllocationKind $kind = AllocationKind::Payment, string $on = '2026-03-01'): AccountingEntry {
        return $this->book(PostingSourceKind::Payment, $this->allocation($invoice, $amount, $kind, $on));
    }

    /** Altbestand: Die Zahlung ist festgeschrieben, ihr Beleg nicht. Der Buchungseingang weist diese Reihenfolge heute ab. */
    private function payBeforeDocument(Invoice $invoice, string $amount): AccountingEntry {
        $proposal = app(PostingSourceRegistry::class)->for(PostingSourceKind::Payment)->proposalFor($this->org, $this->allocation($invoice, $amount));
        $this->assertSame([(string) __('accounting.inbox.blocker.receivable_not_posted', ['number' => (string) $invoice->number])], $proposal->blockers);
        $journal = app(JournalService::class);

        return $journal->post($journal->markReady($journal->draft($this->org, [
            'booked_on' => $proposal->bookedOn, 'document_on' => $proposal->documentOn, 'memo' => $proposal->memo,
            'source_type' => $proposal->source->getMorphClass(), 'source_id' => (int) $proposal->source->getKey(), 'source_key' => $proposal->sourceKey,
            'snapshot' => $proposal->toSnapshot(), 'lines' => $proposal->lineData(),
        ], $this->admin)), $this->admin);
    }

    private function allocation(Invoice $invoice, string $amount, AllocationKind $kind = AllocationKind::Payment, string $on = '2026-03-01'): PaymentAllocation {
        $transaction = BankTransaction::factory()->create([
            'organization_id' => $this->org->id, 'bank_statement_id' => BankStatement::factory()->create(['organization_id' => $this->org->id])->id,
            'booking_date' => $on, 'amount' => $amount,
        ]);

        return PaymentAllocation::query()->create([
            'organization_id' => $this->org->id, 'bank_transaction_id' => $transaction->id, 'allocatable_type' => $invoice->getMorphClass(), 'allocatable_id' => $invoice->id,
            'amount' => $amount, 'kind' => $kind, 'confirmed_by_user_id' => $this->admin->id, 'confirmed_at' => now(),
        ]);
    }

    private function item(?Invoice $invoice = null): AccountingOpenItem {
        return AccountingOpenItem::query()->where('organization_id', $this->org->id)->when($invoice !== null, static fn ($query) => $query->where('source_id', $invoice->id))->sole();
    }

    /** Ausgleich von Hand am Posten; die Buchung dazu, wenn es eine gibt. */
    private function settle(AccountingOpenItem $item, SettlementKind $kind, string $amount): ?AccountingEntry {
        return app(OpenItemService::class)->settle($item, $kind, $amount, null, null)?->entry;
    }

    /** @return array<string, mixed> */
    private function euer(): array {
        return app(EuerPreviewBuilder::class)->build($this->org, $this->startsOn, $this->startsOn->endOfYear());
    }

    /** @return array<string, mixed> */
    private function vat(): array {
        return app(VatPreviewBuilder::class)->build($this->org, $this->startsOn, $this->startsOn->endOfYear());
    }

    /** @return array<string, array{0: string, 1: string}> Kennziffer → Grundlage, Steuer */
    private function fields(string $from = '2026-01-01', string $to = '2026-12-31'): array {
        return collect(app(VatFieldBreakdownService::class)->forRange($this->org, CarbonImmutable::parse($from), CarbonImmutable::parse($to))['fields'])
            ->mapWithKeys(static fn (array $field): array => [$field['field'] => [$field['base'], $field['tax']]])
            ->all();
    }

    /**
     * Ergebnis der EÜR, vereinnahmte Umsatzsteuer und offener Rest (null = kein Posten).
     *
     * @return array<string, array{0: callable(self): mixed, 1: string, 2: string, 3: string|null}>
     */
    public static function cashFlows(): array {
        return [
            'Skonto von Hand' => [static function (self $t): void {
                $invoice = $t->invoice();
                $t->settle($t->item(), SettlementKind::Discount, '23.80');
                $t->pay($invoice, '1166.20');
            }, '1166.20', '186.20', '0.00'],
            'Skonto aus dem Abgleich' => [static function (self $t): void {
                $invoice = $t->invoice();
                $t->pay($invoice, '1166.20');
                $t->pay($invoice, '23.80', AllocationKind::Skonto);
            }, '1166.20', '186.20', '0.00'],
            'Skonto storniert, danach voll bezahlt' => [static function (self $t): void {
                $invoice = $t->invoice();
                $t->cancel($t->settle($t->item(), SettlementKind::Discount, '23.80'));
                $t->pay($invoice, '1190.00');
            }, '1190.00', '190.00', '0.00'],
            'Skontostorno zurückgenommen' => [static function (self $t): void {
                $invoice = $t->invoice();
                $t->cancel($t->cancel($t->settle($t->item(), SettlementKind::Discount, '23.80')));
                $t->pay($invoice, '1166.20');
            }, '1166.20', '186.20', '0.00'],
            'Skonto in der Zahlungsbuchung' => [static function (self $t): void {
                $t->invoice();
                $t->manual('2026-03-01', '1200 S 1166.20', '8736 S 20.00 USt19 -3.80', '1776 S 3.80', '1400 H 1190.00');
            }, '1166.20', '186.20', '0.00'],
            'Ausbuchung' => [static fn (self $t) => $t->settle($t->invoiceItem(), SettlementKind::WriteOff, '1190.00'), '0.00', '0.00', '0.00'],
            'Einbehalt' => [static function (self $t): void {
                $invoice = $t->invoice();
                $t->settle($t->item(), SettlementKind::Retention, '119.00');
                $t->pay($invoice, '1071.00');
            }, '1071.00', '171.00', '0.00'],
            'Einbehalt später ausgezahlt' => [static function (self $t): void {
                $t->paidRetention();
            }, '1190.00', '190.00', '0.00'],
            'Auszahlung des Einbehalts storniert' => [static function (self $t): void {
                $t->cancel($t->paidRetention());
            }, '1071.00', '171.00', '0.00'],
            'Gutschrift auf offene Rechnung' => [static function (self $t): void {
                $invoice = $t->invoice();
                $t->book(PostingSourceKind::SalesInvoice, $t->unposted(Invoice::TYPE_CREDIT_NOTE, '-100.00', '-19.00', '-119.00', $invoice));
                $t->pay($invoice, '1071.00');
            }, '1071.00', '171.00', '0.00'],
            'Gutschrift ausgezahlt' => [static fn (self $t) => $t->refund('-119.00'), '1071.00', '171.00', '0.00'],
            'Gutschrift zur Hälfte ausgezahlt' => [static fn (self $t) => $t->refund('-59.50'), '1130.50', '180.50', '0.00'],
            'Auszahlung der Gutschrift storniert' => [static fn (self $t) => $t->cancel($t->refund('-119.00')), '1190.00', '190.00', '0.00'],
            'Zahlung vor der Rechnung gebucht' => [static function (self $t): void {
                $invoice = $t->unposted();
                $t->payBeforeDocument($invoice, '1190.00');
                $t->book(PostingSourceKind::SalesInvoice, $invoice);
            }, '1190.00', '190.00', '1190.00'],
            'Belegbuchung storniert' => [static fn (self $t) => $t->cancel($t->book(PostingSourceKind::SalesInvoice, $t->unposted())), '0.00', '0.00', '0.00'],
            'Belegstorno zurückgenommen' => [static fn (self $t) => $t->cancel($t->cancel($t->book(PostingSourceKind::SalesInvoice, $t->unposted()))), '0.00', '0.00', '1190.00'],
            'Zahlung storniert' => [static fn (self $t) => $t->cancel($t->pay($t->invoice(), '1190.00')), '0.00', '0.00', '1190.00'],
            'Zahlungsstorno zurückgenommen' => [static fn (self $t) => $t->cancel($t->cancel($t->pay($t->invoice(), '1190.00'))), '1190.00', '190.00', '0.00'],
            'Rückläufer' => [static fn (self $t) => $t->chargeback(), '0.00', '0.00', '1190.00'],
            'Rückläufer storniert' => [static fn (self $t) => $t->cancel($t->chargeback()), '1190.00', '190.00', '0.00'],
            'Barverkauf' => [static fn (self $t) => $t->manual('2026-03-01', '1000 S 119.00', '8400 H 100.00 USt19 19.00', '1776 H 19.00'), '119.00', '19.00', null],
            'Gebühr vor dem Geldtransit' => [static function (self $t): void {
                $t->invoice();
                $t->manual('2026-03-01', '1360 S 1155.00', '4970 S 35.00', '1400 H 1190.00');
                $t->manual('2026-03-02', '1200 S 1155.00', '1360 H 1155.00');
            }, '1155.00', '190.00', '0.00'],
            'Teils bar, teils offen in einer Buchung' => [static function (self $t): void {
                $t->manual('2026-02-01', '1200 S 40.00', '1400 S 79.00', '8400 H 100.00 USt19 19.00', '1776 H 19.00');
                $t->manual('2026-03-01', '1200 S 79.00', '1400 H 79.00');
            }, '119.00', '19.00', '0.00'],
            'Anzahlung' => [static function (self $t): void {
                $t->advance();
            }, '119.00', '19.00', null],
            'Anzahlung mit Schlussrechnung' => [static function (self $t): void {
                $t->advance();
                $t->manual('2026-02-20', '1400 S 1071.00', '1718 S 100.00 USt19 -19.00', '1776 S 19.00', '8400 H 1000.00 USt19 190.00', '1776 H 190.00');
                $t->manual('2026-03-01', '1200 S 1071.00', '1400 H 1071.00');
            }, '1190.00', '190.00', '0.00'],
            'Anzahlung deckt die ganze Rechnung' => [static function (self $t): void {
                $t->advance();
                $t->manual('2026-02-20', '1718 S 100.00 USt19 -19.00', '1776 S 19.00', '8400 H 100.00 USt19 19.00', '1776 H 19.00');
            }, '119.00', '19.00', null],
            'Klärungskonto aufgelöst' => [static function (self $t): void {
                $t->manual('2026-02-01', '1200 S 119.00', '1360 H 119.00');
                $t->manual('2026-03-01', '1360 S 119.00', '8400 H 100.00 USt19 19.00', '1776 H 19.00');
            }, '119.00', '19.00', null],
            'Erhaltenes Skonto mindert die Ausgabe' => [static function (self $t): void {
                $t->manual('2026-02-01', '4900 S 1000.00', '1576 S 190.00', '1600 H 1190.00');
                $t->settle($t->item(), SettlementKind::Discount, '23.80');
                $t->manual('2026-03-01', '1600 S 1166.20', '1200 H 1166.20');
            }, '-1166.20', '0.00', '0.00'],
        ];
    }

    private function invoiceItem(): AccountingOpenItem {
        return $this->item($this->invoice());
    }

    private function paidRetention(): AccountingEntry {
        $invoice = $this->invoice();
        $this->settle($this->item(), SettlementKind::Retention, '119.00');
        $this->pay($invoice, '1071.00');

        return $this->pay($invoice, '119.00', on: '2026-03-02');
    }

    /** Bezahlte Rechnung, danach eine Gutschrift über 119,00 EUR mit Auszahlung. */
    private function refund(string $amount): AccountingEntry {
        $invoice = $this->invoice();
        $this->pay($invoice, '1190.00');
        $credit = $this->unposted(Invoice::TYPE_CREDIT_NOTE, '-100.00', '-19.00', '-119.00', $invoice);
        $this->book(PostingSourceKind::SalesInvoice, $credit);

        return $this->pay($credit, $amount);
    }

    private function chargeback(): AccountingEntry {
        $invoice = $this->invoice();
        $this->pay($invoice, '1190.00');

        return $this->pay($invoice, '-1190.00', AllocationKind::Chargeback, '2026-03-02');
    }

    /** Anzahlung ohne Rechnung über den Zahlungsanbieter, danach auf dem Bankkonto. */
    private function advance(): void {
        $this->manual('2026-02-01', '1360 S 119.00', '1718 H 100.00 USt19 19.00', '1776 H 19.00');
        $this->manual('2026-02-03', '1200 S 119.00', '1360 H 119.00');
    }

    #[DataProvider('cashFlows')]
    public function test_the_previews_follow_the_money(callable $case, string $result, string $tax, ?string $open): void {
        $case($this);

        $euer = $this->euer();
        $vat = $this->vat();

        $this->assertSame($result, $euer['result']);
        $this->assertSame($tax, $vat['output']);
        $this->assertSame([], $vat['unclear']);
        // Die Kennziffer folgt derselben Zahlung wie die Steuer.
        $this->assertSame($tax, NumberHelper::multiplyPrecise($this->fields()['81'][0] ?? '0.00', '0.19', 2));
        // Ein offener Posten ist der einzige Hinweis, der hier stehen darf.
        $this->assertCount($open !== null && ! NumberHelper::isZeroPrecise($open) ? 1 : 0, $euer['unclear'], implode(' | ', $euer['unclear']));
        if ($open !== null) {
            $items = AccountingOpenItem::query()->where('organization_id', $this->org->id)->get();
            $this->assertSame($open, NumberHelper::sumPrecise($items->map(static fn (AccountingOpenItem $item): string => (string) $item->open_amount?->getAmount())->all(), 2));
        }
    }

    public function test_a_released_retention_is_retained_again_after_the_reversal(): void {
        $payout = $this->paidRetention();
        $this->assertSame([], app(OpenItemService::class)->retained($this->item()));

        $this->cancel($payout);

        $this->assertSame(['119.00'], array_values(array_map(static fn (array $rest): string => $rest['book']->getAmount(), app(OpenItemService::class)->retained($this->item()))));
    }

    /** Aufrechnung ist Leistung auf beiden Seiten (§ 11 EStG): Einnahme und Ausgabe in voller Höhe. */
    public function test_offsetting_counts_on_both_sides(): void {
        $this->invoice();
        $this->manual('2026-02-01', '4900 S 1000.00', '1576 S 190.00', '1600 H 1190.00');
        $this->manual('2026-03-01', '1600 S 1190.00', '1400 H 1190.00');

        $this->assertSame(['1190.00', '1190.00'], [$this->euer()['income'], $this->euer()['expense']]);
        $this->assertSame('190.00', $this->vat()['output']);
    }

    /** Ohne gebuchten Beleg ist der Erlösanteil unbekannt: Die Vorschau rät nicht, sie meldet. */
    public function test_payments_without_a_posted_document_are_reported(): void {
        $this->payBeforeDocument($this->unposted(), '1190.00');

        $this->assertSame(['0.00', '0.00'], [$this->euer()['income'], $this->vat()['output']]);
        foreach ([$this->euer()['unclear'], $this->vat()['unclear']] as $unclear) {
            $this->assertCount(1, $unclear);
            $this->assertStringContainsString('1.190,00 €', $unclear[0]);
        }
    }

    /** Der Startsaldo trägt alle Konten; seine Zeilen gehören nicht zur bezahlten Forderung. */
    public function test_a_payment_against_the_opening_balance_is_reported(): void {
        app(JournalService::class)->openingBalance($this->org, $this->lines('1200 S 5000.00', '1400 S 1190.00', '1776 H 800.00', '1718 H 5390.00'), $this->admin);
        $this->manual('2026-03-01', '1200 S 1190.00', '1400 H 1190.00');

        $this->assertSame(['0.00', '0.00'], [$this->euer()['result'], $this->vat()['output']]);
        $this->assertCount(1, $this->euer()['unclear']);
        $this->assertCount(1, $this->vat()['unclear']);
    }

    /** Geld auf dem Klärungskonto hat noch keinen Zweck — die Vorschau sagt, dass es fehlt. */
    public function test_money_parked_on_a_clearing_account_is_reported(): void {
        $this->manual('2026-03-01', '1200 S 119.00', '1360 H 119.00');

        $this->assertSame('0.00', $this->euer()['income']);
        $this->assertStringContainsString('1360', implode(' ', $this->euer()['unclear']));
        $this->assertStringContainsString('1360', implode(' ', $this->vat()['unclear']));
    }

    /** Skonto um den Jahreswechsel ist keine Zahlung im Sinn der 10-Tage-Regel. */
    public function test_the_ten_day_rule_ignores_settlements_without_money(): void {
        $this->invoice();
        app(FiscalYearService::class)->create($this->org, $this->startsOn->addYear());
        $this->travelTo(CarbonImmutable::create(2027, 1, 5, 10));
        $range = [CarbonImmutable::create(2027, 1, 1), CarbonImmutable::create(2027, 1, 31)];

        $this->settle($this->item(), SettlementKind::Discount, '23.80');
        $this->assertSame(0, app(DataQualityBuilder::class)->build($this->org, ...$range)['ten_day_cases']);

        $this->manual('2027-01-05', '1200 S 1166.20', '1400 H 1166.20');
        $this->assertSame(1, app(DataQualityBuilder::class)->build($this->org, ...$range)['ten_day_cases']);
    }

    /** Beide Seiten und ihr Export nennen, was fehlt. */
    public function test_pages_and_exports_name_the_unclear_payments(): void {
        $this->payBeforeDocument($this->unposted(), '1190.00');
        $expected = (string) __('accounting.reports.unclear.title');

        foreach (['reports.accounting.euer' => ['from' => '2026-01-01', 'to' => '2026-12-31'], 'reports.accounting.vat' => ['from' => '2026-01-01', 'to' => '2026-03-31']] as $route => $query) {
            $this->get(route($route, $query))->assertOk()->assertSee($expected)->assertSee('1.190,00 €');
            $export = $this->get(route($route, $query + ['export' => 'csv']))->assertOk();
            $this->assertStringContainsString($expected, (string) $export->getContent());
        }
    }

    /** Steuerfreie Umsätze und Vorsteuer stehen im Monat der Buchung, die Kennziffer 81 im Monat der Zahlung. */
    public function test_only_taxed_sales_follow_the_payment(): void {
        $this->manual('2026-01-15', '1400 S 2190.00', '8120 H 1000.00 AUSF', '8400 H 1000.00 USt19 190.00', '1776 H 190.00');
        $this->manual('2026-01-20', '4900 S 100.00 VSt19 19.00', '1576 S 19.00', '1600 H 119.00');
        $this->manual('2026-04-10', '1200 S 1095.00', '1400 H 1095.00');

        $this->assertSame(['43' => ['1000.00', '0.00'], '66' => ['0.00', '19.00']], $this->fields('2026-01-01', '2026-03-31'));
        $this->assertSame(['81' => ['500.00', '0.00']], $this->fields('2026-04-01', '2026-06-30'));

        $second = app(VatReturnService::class)->preview($this->org, VatReturnPeriod::make(VatFilingInterval::Quarterly, 2026, 2));
        $this->assertSame('95.00', $second['output']);
        $this->assertSame([['field' => '81', 'base' => '500.00', 'tax' => '0.00', 'direction' => 'output']], $second['fields']);
    }

    /** Ein Rückläufer nimmt die Kennziffer im Monat der Rückbuchung wieder heraus. */
    public function test_a_chargeback_reduces_the_field_in_its_month(): void {
        $this->chargeback();

        $this->assertSame(['81' => ['1000.00', '0.00']], $this->fields('2026-03-01', '2026-03-01'));
        $this->assertSame(['81' => ['-1000.00', '0.00']], $this->fields('2026-03-02', '2026-03-02'));
    }

    /** Bestehende Kontenpläne: Anzahlungskonten werden Einnahme, eine gewählte Zeile bleibt. */
    public function test_the_migration_assigns_the_advance_accounts(): void {
        $accounts = DB::table('accounting_accounts')->where('organization_id', $this->org->id);
        (clone $accounts)->whereIn('number', ['1710', '1718'])->update(['euer_category' => null]);
        (clone $accounts)->where('number', '1711')->update(['euer_category' => 'private_use']);

        $migration = require database_path('migrations/2027_05_14_100000_add_euer_category_to_advance_accounts.php');
        $migration->up();

        $this->assertEquals(['1710' => 'income', '1711' => 'private_use', '1718' => 'income'], (clone $accounts)->whereIn('number', ['1710', '1711', '1718'])->pluck('euer_category', 'number')->all());
        $this->assertNull((clone $accounts)->where('number', self::PAYABLE)->value('euer_category'));
    }

    public function test_non_cash_asset_write_offs_reach_the_euer(): void {
        $this->manual('2026-02-01', '2310 S 2000.00', '0410 H 2000.00');
        $this->assertSame('2000.00', $this->euer()['expense'], 'Restbuchwert beim Anlagenabgang ist Betriebsausgabe.');

        FixedAssetClass::query()->create([
            'organization_id' => $this->org->id, 'name' => 'GWG', 'useful_life_months' => 12, 'depreciation_method' => DepreciationMethod::Immediate,
            'asset_account_id' => $this->account('0480'), 'depreciation_account_id' => $this->account('4855'), 'is_active' => true,
        ]);
        $this->manual('2026-06-30', '4855 S 500.00', '0480 H 500.00');
        $this->assertSame('2500.00', $this->euer()['expense'], 'Sofortabschreibung eines GWG ist Betriebsausgabe.');

        $this->manual('2026-07-01', '4900 S 100.00', '1576 H 100.00');
        $this->assertSame('2500.00', $this->euer()['expense'], 'Eine Umbuchung ohne Anlagenkonto bleibt außen vor.');
    }

    public function test_partial_payments_add_up_to_the_booked_tax(): void {
        $invoice = $this->invoice();
        foreach (['396.67', '396.67', '396.66'] as $amount) {
            $this->pay($invoice, $amount);
        }

        $this->assertSame('190.00', $this->vat()['output']);
        $this->assertSame('1000.00', $this->fields()['81'][0]);
    }

    public function test_future_deadlines_are_not_overdue(): void {
        app(\App\Services\Accounting\Filing\FilingObligationService::class)->syncYear($this->org, 2026);

        $quality = app(DataQualityBuilder::class)->build($this->org, $this->startsOn, $this->startsOn->endOfYear());

        $this->assertSame(0, $quality['overdue_filings']);
    }
}
