<?php
/*
 * Created on   : Tue Dec 15 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : AccountingBadDebtTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Finance;

use App\Enums\Finance\{AccountType, AllocationKind, OpenItemStatus, PostingSourceKind, ProfitDetermination, SettlementKind, TaxationMethod};
use App\Enums\Invoicing\{DunningBlockKind, IncomingEInvoiceStatus, InvoiceStatus};
use App\Models\Accounting\{AccountingAccount, AccountingEntry, AccountingOpenItem, AccountingTaxCode};
use App\Models\Customer\Customer;
use App\Models\Document\Document;
use App\Models\Finance\{BankStatement, BankTransaction, PaymentAllocation};
use App\Models\Invoicing\{IncomingEInvoice, Invoice};
use App\Models\Platform\{Organization, User};
use App\Services\Accounting\{AccountingProfileService, ChartOfAccountsService, ChartOfAccountsTemplateService, FiscalYearService, JournalService, OpenItemService, TaxationMethodResolver};
use App\Services\Accounting\Filing\VatFieldBreakdownService;
use App\Services\Accounting\Posting\{PostingInboxService, PostingSourceRegistry};
use App\Services\Accounting\Reports\DataQualityBuilder;
use App\Services\Invoicing\{DunningException, DunningService};
use App\Settings\SettingScope;
use App\Support\{MorphMap, Setting};
use Carbon\CarbonImmutable;
use CommonToolkit\Enums\CurrencyCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Ausbuchung wegen Uneinbringlichkeit (§ 17 Abs. 2 Nr. 1 UStG, MVP-2030):
 * Steuerberichtigung, Konto je Satz, Kennziffern 50 und 37, Storno und
 * Wiedereingang, Ist-Versteuerung und der Bestand ohne Berichtigung.
 */
class AccountingBadDebtTest extends TestCase {
    use RefreshDatabase;

    private Organization $org;

    private User $admin;

    protected function setUp(): void {
        parent::setUp();
        $this->boot('skr03');
        // Der Ausgleich bucht „heute“ — im Testjahr, damit eine Periode besteht.
        $this->travelTo(CarbonImmutable::create(2026, 3, 2, 10));
    }

    private function boot(string $chart): void {
        $this->org = Organization::factory()->create(['settings' => ['datev' => ['skr' => $chart]]]);
        app()->instance('currentOrganization', $this->org);
        $this->admin = User::factory()->admin()->create(['organization_id' => $this->org->id]);

        $startsOn = CarbonImmutable::create(2026, 1, 1);
        app(AccountingProfileService::class)->configure($this->org, [
            'profit_determination' => ProfitDetermination::DoubleEntry,
            'base_currency' => CurrencyCode::Euro,
            'fiscal_year_start_month' => 1,
            'starts_on' => $startsOn,
            'note' => null,
        ]);
        app(FiscalYearService::class)->create($this->org, $startsOn);
        app(AccountingProfileService::class)->activateLocal($this->org, $this->admin);
        app(ChartOfAccountsTemplateService::class)->apply($this->org, $chart, $startsOn);
        $this->actingAs($this->admin);
    }

    private function account(string $number): AccountingAccount {
        return AccountingAccount::query()->where('organization_id', $this->org->id)->where('number', $number)->sole();
    }

    /** @return array{0: Invoice, 1: AccountingOpenItem} */
    private function receivable(string $rate = '19.00', string $net = '1000.00', string $tax = '190.00'): array {
        $invoice = Invoice::query()->create([
            'organization_id' => $this->org->id,
            'customer_id' => Customer::factory()->create(['organization_id' => $this->org->id])->id,
            'number' => 'RE-' . fake()->unique()->numberBetween(1000, 9999),
            'status' => InvoiceStatus::Issued,
            'type' => Invoice::TYPE_INVOICE,
            'category' => Invoice::CATEGORY_SERVICE,
            'issued_on' => '2026-02-10',
            'due_on' => '2026-02-24',
            'currency' => 'EUR',
            'subtotal' => $net,
            'tax_amount' => $tax,
            'total' => number_format((float) $net + (float) $tax, 2, '.', ''),
            'tax_breakdown' => [['rate' => $rate, 'net' => $net, 'tax' => $tax]],
        ])->refresh();

        return [$invoice, $this->openItemOf(PostingSourceKind::SalesInvoice, $invoice)];
    }

    private function payable(): AccountingOpenItem {
        $invoice = IncomingEInvoice::query()->create([
            'organization_id' => $this->org->id,
            'document_id' => Document::factory()->create(['organization_id' => $this->org->id])->id,
            'sha256' => hash('sha256', uniqid('bad-debt', true)),
            'source' => 'upload',
            'received_at' => now(),
            'status' => IncomingEInvoiceStatus::Approved,
            'invoice_number' => 'ER-500',
            'seller_name' => 'Lieferant Beispiel',
            'issue_date' => '2026-02-12',
            'currency' => 'EUR',
            'amount_net' => '1000.00',
            'amount_tax' => '190.00',
            'amount_gross' => '1190.00',
        ]);

        return $this->openItemOf(PostingSourceKind::IncomingInvoice, $invoice);
    }

    private function openItemOf(PostingSourceKind $kind, Invoice|IncomingEInvoice $source): AccountingOpenItem {
        $proposal = app(PostingSourceRegistry::class)->for($kind)->proposalFor($this->org, $source);
        $this->assertSame([], $proposal->blockers);
        $entry = app(JournalService::class)->post(app(PostingInboxService::class)->prepare($this->org, $proposal, $this->admin), $this->admin);

        return AccountingOpenItem::query()->where('accounting_entry_id', $entry->id)->sole();
    }

    /** @return list<array{0: string, 1: string, 2: string, 3: ?string, 4: ?string}> Konto, Soll, Haben, Kennzeichen, Steuerbetrag */
    private function writeOffLines(AccountingOpenItem $item): array {
        $entry = $item->refresh()->settlements->firstWhere('kind', SettlementKind::WriteOff)?->entry;
        $this->assertInstanceOf(AccountingEntry::class, $entry);

        return $entry->lines->load(['account', 'taxCode'])->map(fn ($line): array => [
            $line->account->number,
            $line->debit->getAmount(),
            $line->credit->getAmount(),
            $line->taxCode?->code,
            $line->tax_amount?->getAmount(),
        ])->all();
    }

    /** @return array<string, array{0: string, 1: string}> Kennziffer ⇒ [Grundlage, Steuer] */
    private function fields(string $from, string $to): array {
        return collect(app(VatFieldBreakdownService::class)->forRange($this->org, CarbonImmutable::parse($from), CarbonImmutable::parse($to))['fields'])
            ->mapWithKeys(fn (array $field): array => [(string) $field['field'] => [$field['base'], $field['tax']]])
            ->all();
    }

    public function test_writing_off_a_receivable_corrects_the_output_tax_and_reports_field_50(): void {
        [, $item] = $this->receivable();

        app(OpenItemService::class)->settle($item, SettlementKind::WriteOff, '1190.00', null, 'Insolvenz');

        $this->assertSame([
            ['2406', '1000.00', '0.00', 'USt19', '-190.00'],
            ['1776', '190.00', '0.00', null, null],
            ['1400', '0.00', '1190.00', null, null],
        ], $this->writeOffLines($item));
        $this->assertSame(OpenItemStatus::Settled, $item->refresh()->status);
        $this->assertSame(['81' => ['1000.00', '0.00']], $this->fields('2026-02-01', '2026-02-28'));
        // Die Minderung steht in 81 und zusätzlich, positiv, in 50.
        $this->assertSame(['50' => ['1000.00', '0.00'], '81' => ['-1000.00', '0.00']], $this->fields('2026-03-01', '2026-03-31'));
    }

    public function test_the_reduced_rate_has_its_own_account_and_a_configured_account_wins(): void {
        [, $reduced] = $this->receivable('7.00', '100.00', '7.00');
        app(OpenItemService::class)->settle($reduced, SettlementKind::WriteOff, '107.00');
        $this->assertSame(['2401', '100.00', '0.00', 'USt7', '-7.00'], $this->writeOffLines($reduced)[0]);

        $settings = (array) $this->org->settings;
        $settings['datev']['write_off_account'] = '4900';
        $this->org->forceFill(['settings' => $settings])->save();
        [, $item] = $this->receivable();
        app(OpenItemService::class)->settle($item->refresh(), SettlementKind::WriteOff, '119.00');
        $this->assertSame(['4900', '100.00', '0.00', 'USt19', '-19.00'], $this->writeOffLines($item)[0]);
    }

    public function test_skr04_uses_its_bad_debt_account(): void {
        $this->boot('skr04');
        [, $item] = $this->receivable();

        app(OpenItemService::class)->settle($item, SettlementKind::WriteOff, '595.00');

        $this->assertSame([
            ['6936', '500.00', '0.00', 'USt19', '-95.00'],
            ['3806', '95.00', '0.00', null, null],
            ['1200', '0.00', '595.00', null, null],
        ], $this->writeOffLines($item));
        $this->assertSame('595.00', $item->refresh()->open_amount?->getAmount());
        $this->assertSame('500.00', $this->fields('2026-03-01', '2026-03-31')['50'][0]);
    }

    public function test_reversing_a_write_off_later_raises_the_base_without_field_50(): void {
        [, $item] = $this->receivable();
        app(OpenItemService::class)->settle($item, SettlementKind::WriteOff, '1190.00');
        $entry = $item->refresh()->settlements->firstWhere('kind', SettlementKind::WriteOff)->entry;

        // Wiedereingang: Storno zum Tag der Zahlung, nicht zum offenen Originaltag.
        $this->travelTo(CarbonImmutable::create(2026, 4, 10, 10));
        app(JournalService::class)->reverse($entry, 'Kunde zahlt doch', $this->admin, CarbonImmutable::create(2026, 4, 10));

        // § 17 Abs. 2 Nr. 1 Satz 2 UStG: Die Steuer lebt wieder auf; 50 meldet nur Minderungen.
        $this->assertSame(['81' => ['1000.00', '0.00']], $this->fields('2026-04-01', '2026-04-30'));
        $this->assertSame('1000.00', $this->fields('2026-03-01', '2026-03-31')['50'][0]);
        $this->assertSame(['1190.00', OpenItemStatus::Open], [$item->refresh()->open_amount?->getAmount(), $item->status]);
    }

    /** Teilweiser Wiedereingang: Storno und neue Ausbuchung des Rests heben sich je Posten auf. */
    public function test_rewriting_off_the_rest_after_a_reversal_reports_no_new_reduction(): void {
        [, $item] = $this->receivable();
        app(OpenItemService::class)->settle($item, SettlementKind::WriteOff, '1190.00');
        $entry = $item->refresh()->settlements->firstWhere('kind', SettlementKind::WriteOff)->entry;

        $this->travelTo(CarbonImmutable::create(2026, 4, 10, 10));
        app(JournalService::class)->reverse($entry, 'Insolvenzquote', $this->admin, CarbonImmutable::create(2026, 4, 10));
        app(OpenItemService::class)->settle($item->refresh(), SettlementKind::WriteOff, '595.00');

        $this->assertSame(['81' => ['500.00', '0.00']], $this->fields('2026-04-01', '2026-04-30'));
        $this->assertSame('595.00', app(OpenItemService::class)->writtenOff($item->refresh())->getAmount());
    }

    public function test_a_write_off_reversed_in_the_same_month_reports_nothing(): void {
        [, $item] = $this->receivable();
        app(OpenItemService::class)->settle($item, SettlementKind::WriteOff, '1190.00');
        app(JournalService::class)->reverse($item->refresh()->settlements->firstWhere('kind', SettlementKind::WriteOff)->entry, 'Versehen', $this->admin);

        $this->assertSame(['81' => ['0.00', '0.00']], $this->fields('2026-03-01', '2026-03-31'));
        $this->assertSame('0.00', app(OpenItemService::class)->writtenOff($item->refresh())->getAmount());
    }

    public function test_writing_off_a_payable_corrects_the_input_tax_and_reports_field_37(): void {
        $item = $this->payable();

        app(OpenItemService::class)->settle($item, SettlementKind::WriteOff, '1190.00');

        $this->assertSame([
            ['1600', '1190.00', '0.00', null, null],
            ['2709', '0.00', '1000.00', 'VSt19', '-190.00'],
            ['1576', '0.00', '190.00', null, null],
        ], $this->writeOffLines($item));
        $this->assertSame(['37' => ['0.00', '190.00'], '66' => ['0.00', '-190.00']], $this->fields('2026-03-01', '2026-03-31'));
    }

    /** Ist-Versteuerung: Die Steuer der unbezahlten Forderung ist nie entstanden, die Vorsteuer schon. */
    public function test_under_cash_basis_only_the_input_tax_side_is_reported(): void {
        app(TaxationMethodResolver::class)->switchTo($this->org, TaxationMethod::Credit, CarbonImmutable::create(2026, 1, 1), $this->admin, null);
        [, $receivable] = $this->receivable();
        $payable = $this->payable();

        app(OpenItemService::class)->settle($receivable, SettlementKind::WriteOff, '1190.00');
        app(OpenItemService::class)->settle($payable, SettlementKind::WriteOff, '1190.00');

        $fields = $this->fields('2026-03-01', '2026-03-31');
        $this->assertArrayNotHasKey('50', $fields);
        $this->assertArrayNotHasKey('81', $fields);
        $this->assertSame(['0.00', '190.00'], $fields['37']);
    }

    public function test_a_payment_on_a_written_off_invoice_waits_for_the_reversal(): void {
        [$invoice, $item] = $this->receivable();
        app(OpenItemService::class)->settle($item, SettlementKind::WriteOff, '1190.00');
        $allocation = PaymentAllocation::query()->create([
            'organization_id' => $this->org->id,
            'bank_transaction_id' => BankTransaction::factory()->create([
                'organization_id' => $this->org->id,
                'bank_statement_id' => BankStatement::factory()->create(['organization_id' => $this->org->id])->id,
                'booking_date' => '2026-03-20',
                'amount' => '1190.00',
                'currency' => 'EUR',
            ])->id,
            'allocatable_type' => MorphMap::alias(Invoice::class),
            'allocatable_id' => $invoice->id,
            'amount' => '1190.00',
            'kind' => AllocationKind::Payment,
            'confirmed_by_user_id' => $this->admin->id,
            'confirmed_at' => now(),
        ]);
        $adapter = app(PostingSourceRegistry::class)->for(PostingSourceKind::Payment);

        $this->assertContains(
            __('accounting.inbox.blocker.written_off', ['number' => $invoice->number, 'date' => '20.03.2026']),
            $adapter->proposalFor($this->org, $allocation)->blockers,
        );

        app(JournalService::class)->reverse($item->refresh()->settlements->firstWhere('kind', SettlementKind::WriteOff)->entry, 'Kunde zahlt doch', $this->admin, CarbonImmutable::create(2026, 3, 20));
        $this->assertSame([], $adapter->proposalFor($this->org, $allocation->refresh())->blockers);
    }

    public function test_the_dialog_names_the_additional_field(): void {
        [, $item] = $this->receivable();
        $this->get(route('finance.accounting.open-items.settle-form', $item))->assertOk()
            ->assertSee(__('accounting.open_items.write_off_receivable_hint'))
            ->assertSee(__('accounting.open_items.write_off_dunning_hint'));

        $this->get(route('finance.accounting.open-items.settle-form', $this->payable()))->assertOk()
            ->assertSee(__('accounting.open_items.write_off_payable_hint'))
            ->assertDontSee(__('accounting.open_items.write_off_dunning_hint'));
    }

    /** Bestand: Ausbuchung voll aufs Verlustkonto, ohne Steuerberichtigung. Gemeldet, nicht umgebucht. */
    public function test_legacy_write_offs_without_correction_are_reported_not_rebooked(): void {
        [, $item] = $this->receivable('19.00', '100.00', '19.00');
        app(JournalService::class)->postDirect($this->org, [
            'booked_on' => CarbonImmutable::create(2026, 2, 20),
            'memo' => 'Ausbuchung alte Form',
            'snapshot' => ['settlement_kind' => SettlementKind::WriteOff->value, 'settles_open_item_id' => $item->id],
            'lines' => [
                ['accounting_account_id' => $this->account('2400')->id, 'debit' => '119.00', 'credit' => '0.00'],
                ['accounting_account_id' => $this->account('1400')->id, 'debit' => '0.00', 'credit' => '119.00'],
            ],
        ], $this->admin);
        $entries = AccountingEntry::query()->count();

        $quality = app(DataQualityBuilder::class)->build($this->org, CarbonImmutable::create(2026, 1, 1), CarbonImmutable::create(2026, 12, 31));

        $this->assertSame([1, 0], [$quality['write_offs_without_tax_correction'], $quality['discounts_without_tax_correction']]);
        $this->assertStringContainsString('19,00', implode(' ', $quality['findings']));
        $this->assertSame($entries, AccountingEntry::query()->count());
        $this->assertArrayNotHasKey('50', $this->fields('2026-02-01', '2026-02-28'));
    }

    /** @return list<AccountingEntry> Gegenbuchungen der Ausbuchungen am Posten */
    private function writeOffEntries(AccountingOpenItem $item): array {
        return $item->refresh()->settlements->where('kind', SettlementKind::WriteOff)->map(fn ($settlement) => $settlement->entry)->values()->all();
    }

    /** MVP-2031: Ausgebucht heißt uneinbringlich — die Rechnung wird nicht mehr gemahnt, bis die Ausbuchung storniert ist. */
    public function test_a_write_off_blocks_dunning_until_it_is_reversed(): void {
        [$invoice, $item] = $this->receivable();
        $dunning = app(DunningService::class);
        // Fällig am 24.02., Karenz sieben Tage.
        $due = CarbonImmutable::create(2026, 3, 10);
        $this->assertTrue($dunning->isReadyForNextStep($invoice, $due));

        app(OpenItemService::class)->settle($item, SettlementKind::WriteOff, '1190.00');

        $invoice->refresh();
        $this->assertSame([DunningBlockKind::WriteOff, __('accounting.open_items.write_off_dunning_reason')], [$invoice->dunning_block_kind, $invoice->dunning_block_reason]);
        $this->assertFalse($dunning->isReadyForNextStep($invoice, $due));
        try {
            $dunning->dunInvoice($invoice);
            $this->fail('Eine ausgebuchte Rechnung darf nicht gemahnt werden.');
        } catch (DunningException $exception) {
            $this->assertSame(DunningException::REASON_BLOCKED, $exception->reason);
        }
        $this->assertDatabaseHas('audit_logs', ['event' => 'invoice.dunningBlocked', 'auditable_id' => $invoice->id, 'user_id' => $this->admin->id]);

        app(JournalService::class)->reverse($this->writeOffEntries($item)[0], 'Versehen', $this->admin);

        $invoice->refresh();
        $this->assertSame([null, null, null], [$invoice->dunning_blocked_at, $invoice->dunning_block_reason, $invoice->dunning_block_kind]);
        $this->assertTrue($dunning->isReadyForNextStep($invoice, $due));
    }

    public function test_the_block_stays_while_any_write_off_is_in_force(): void {
        [$invoice, $item] = $this->receivable();
        app(OpenItemService::class)->settle($item, SettlementKind::WriteOff, '100.00');
        app(OpenItemService::class)->settle($item->refresh(), SettlementKind::WriteOff, '200.00');
        [$first, $second] = $this->writeOffEntries($item);

        app(JournalService::class)->reverse($first, 'Teil zurück', $this->admin);
        $this->assertSame(DunningBlockKind::WriteOff, $invoice->refresh()->dunning_block_kind);

        app(JournalService::class)->reverse($second, 'Rest zurück', $this->admin);
        $this->assertFalse($invoice->refresh()->isDunningBlocked());
    }

    public function test_a_manual_block_is_left_alone(): void {
        [$invoice, $item] = $this->receivable();
        app(DunningService::class)->block($invoice, 'Ratenzahlung vereinbart', $this->admin);

        app(OpenItemService::class)->settle($item, SettlementKind::WriteOff, '1190.00');
        $this->assertSame([DunningBlockKind::Manual, 'Ratenzahlung vereinbart'], [$invoice->refresh()->dunning_block_kind, $invoice->dunning_block_reason]);

        app(JournalService::class)->reverse($this->writeOffEntries($item)[0], 'Versehen', $this->admin);
        $this->assertSame([DunningBlockKind::Manual, 'Ratenzahlung vereinbart'], [$invoice->refresh()->dunning_block_kind, $invoice->dunning_block_reason]);
    }

    /** Strittig geht vor; endet es, übernimmt die Ausbuchung die Sperre. */
    public function test_a_dispute_hands_its_block_over_to_a_write_off(): void {
        $service = app(OpenItemService::class);
        [$invoice, $item] = $this->receivable();
        $service->markDisputed($item, 'Leistung bestritten', $this->admin);
        $since = $invoice->refresh()->dunning_blocked_at;

        $service->settle($item->refresh(), SettlementKind::WriteOff, '595.00');
        $this->assertSame(DunningBlockKind::Dispute, $invoice->refresh()->dunning_block_kind);

        $service->withdrawDispute($item->refresh(), $this->admin);
        $invoice->refresh();
        $this->assertSame([DunningBlockKind::WriteOff, __('accounting.open_items.write_off_dunning_reason')], [$invoice->dunning_block_kind, $invoice->dunning_block_reason]);
        $this->assertEquals($since, $invoice->dunning_blocked_at);

        // Ein strittiger Posten, ganz ausgebucht, verliert das Kennzeichen — die Sperre bleibt als Ausbuchung.
        [$other, $otherItem] = $this->receivable();
        $service->markDisputed($otherItem, 'Betrag bestritten', $this->admin);
        $service->settle($otherItem->refresh(), SettlementKind::WriteOff, '1190.00');
        $this->assertSame([OpenItemStatus::Settled, DunningBlockKind::WriteOff], [$otherItem->refresh()->status, $other->refresh()->dunning_block_kind]);
    }

    /** Vier Augen: Die Sperre entsteht mit der Festbuchung, nicht mit dem Entwurf. */
    public function test_a_write_off_draft_blocks_dunning_once_it_is_posted(): void {
        [$invoice, $item] = $this->receivable();
        Setting::set(PostingInboxService::FOUR_EYES_KEY, true, SettingScope::Organization, $this->org);
        $second = User::factory()->admin()->create(['organization_id' => $this->org->id]);

        $this->assertNull(app(OpenItemService::class)->settle($item, SettlementKind::WriteOff, '1190.00'));
        $this->assertFalse($invoice->refresh()->isDunningBlocked());

        $this->actingAs($second);
        app(JournalService::class)->post(app(OpenItemService::class)->pendingDrafts([$item])[$item->id], $second);
        $this->assertSame(DunningBlockKind::WriteOff, $invoice->refresh()->dunning_block_kind);
        $this->assertDatabaseHas('audit_logs', ['event' => 'invoice.dunningBlocked', 'auditable_id' => $invoice->id, 'user_id' => $second->id]);
    }

    /** Bestand: Herkunft vorhandener Sperren, Sperre für schon ausgebuchte Forderungen. */
    public function test_the_migration_sorts_blocks_and_blocks_written_off_invoices(): void {
        $service = app(OpenItemService::class);
        [$manual] = $this->receivable();
        app(DunningService::class)->block($manual, 'Ratenzahlung vereinbart', $this->admin);
        [$disputed, $disputedItem] = $this->receivable();
        $service->markDisputed($disputedItem, 'Mangel gerügt', $this->admin);
        [$writtenOff, $writtenOffItem] = $this->receivable();
        $service->settle($writtenOffItem, SettlementKind::WriteOff, '1190.00');
        [$reversed, $reversedItem] = $this->receivable();
        $service->settle($reversedItem, SettlementKind::WriteOff, '1190.00');
        app(JournalService::class)->reverse($this->writeOffEntries($reversedItem)[0], 'Versehen', $this->admin);

        // Stand vor dem Update: keine Herkunft, „strittig“ in anderer Sprache gesperrt, Ausbuchung ohne Sperre.
        DB::table('invoices')->where('id', $manual->id)->update(['dunning_block_kind' => null]);
        DB::table('invoices')->where('id', $disputed->id)->update(['dunning_block_kind' => null, 'dunning_block_reason' => __('accounting.dispute.dunning_reason', ['reason' => 'Mangel gerügt'], 'en')]);
        DB::table('invoices')->where('id', $writtenOff->id)->update(['dunning_blocked_at' => null, 'dunning_block_reason' => null, 'dunning_block_kind' => null]);

        $migration = require database_path('migrations/2027_05_14_100200_add_dunning_block_kind_to_invoices.php');
        $migration->up();

        $this->assertSame(DunningBlockKind::Manual, $manual->refresh()->dunning_block_kind);
        $this->assertSame(DunningBlockKind::Dispute, $disputed->refresh()->dunning_block_kind);
        $writtenOff->refresh();
        $this->assertSame([DunningBlockKind::WriteOff, __('accounting.open_items.write_off_dunning_reason', [], 'de')], [$writtenOff->dunning_block_kind, $writtenOff->dunning_block_reason]);
        $this->assertNotNull($writtenOff->dunning_blocked_at);
        $this->assertFalse($reversed->refresh()->isDunningBlocked());
    }

    /** Nachzug für bestehende Kontenpläne: Konten je Satz mit Automatik, vorhandene Nummern bleiben. */
    public function test_the_migration_adds_the_rate_accounts(): void {
        AccountingAccount::query()->where('organization_id', $this->org->id)->whereIn('number', ['2401', '2406'])->delete();
        $own = Organization::factory()->create();
        app(ChartOfAccountsService::class)->create($own, ['number' => '2400', 'name' => 'Eigene Bezeichnung', 'type' => AccountType::Expense]);
        app(ChartOfAccountsService::class)->create($own, ['number' => '2406', 'name' => 'Schon da', 'type' => AccountType::Expense]);

        $migration = require database_path('migrations/2027_05_14_100100_add_write_off_rate_template_accounts.php');
        $migration->up();
        $migration->up();

        $codes = AccountingTaxCode::query()->where('organization_id', $this->org->id)->pluck('id', 'code');
        $this->assertSame($codes['USt7'], $this->account('2401')->default_tax_code_id);
        $this->assertSame($codes['USt19'], $this->account('2406')->default_tax_code_id);
        $mine = AccountingAccount::query()->withoutGlobalScopes()->where('organization_id', $own->id)->orderBy('number')->get();
        $this->assertSame(['2400', '2401', '2406'], $mine->pluck('number')->all());
        $this->assertSame('Schon da', $mine->last()->name);
        $this->assertNull($mine->get(1)->default_tax_code_id);
    }
}
