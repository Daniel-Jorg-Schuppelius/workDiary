<?php
/*
 * Created on   : Thu Aug 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PaymentRunTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace Tests\Feature\Finance;

use App\Enums\Finance\PaymentRunStatus;
use App\Enums\Invoicing\IncomingEInvoiceStatus;
use App\Models\Document\Document;
use App\Models\Finance\{BankAccount, PaymentRun};
use App\Models\Invoicing\IncomingEInvoice;
use App\Models\Platform\{Organization, User};
use App\Models\Supplier\Supplier;
use App\Services\Billing\FinancialFormatsSupport;
use App\Services\Billing\Sepa\{PaymentProposalService, PaymentRunService};
use App\Settings\SettingScope;
use App\Support\Setting;
use Carbon\CarbonImmutable;
use DOMDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

/**
 * SEPA-Zahlungsausgang (Feature 120, MVP-609).
 *
 * Der Kern ist die Reihenfolge: zusammenstellen, freigeben, exportieren. Ein
 * exportierter Lauf ist unveränderlich — sonst wäre die Datei kein Nachweis.
 */
class PaymentRunTest extends TestCase {
    use RefreshDatabase;

    private Organization $org;

    private User $admin;

    private BankAccount $account;

    protected function setUp(): void {
        parent::setUp();
        $this->org = Organization::factory()->create();
        app()->instance('currentOrganization', $this->org);
        $this->admin = User::factory()->admin()->create(['organization_id' => $this->org->id]);
        $this->account = BankAccount::factory()->create([
            'organization_id' => $this->org->id,
            'label' => 'Geschäftskonto',
            'iban' => 'DE02120300000000202051',
            'bic' => 'BYLADEM1001',
            'account_holder' => 'Muster GmbH',
        ]);
    }

    /** @param array<string, mixed> $attributes */
    private function invoice(array $attributes = []): IncomingEInvoice {
        $document = Document::factory()->create(['organization_id' => $this->org->id]);

        return IncomingEInvoice::query()->create(array_merge([
            'organization_id' => $this->org->id,
            'document_id' => $document->id,
            'sha256' => hash('sha256', uniqid('inv', true)),
            'source' => 'upload',
            'received_at' => now(),
            'status' => IncomingEInvoiceStatus::PaymentReleased,
            'invoice_number' => 'RE-' . fake()->unique()->numberBetween(1000, 9999),
            'seller_name' => 'Lieferant GmbH',
            'issue_date' => CarbonImmutable::today()->subDays(3)->toDateString(),
            'due_date' => CarbonImmutable::today()->addDays(27)->toDateString(),
            'currency' => 'EUR',
            'amount_gross' => '1190.00',
            'creditor_iban' => 'DE89370400440532013000',
            'creditor_bic' => 'COBADEFFXXX',
        ], $attributes));
    }

    private function service(): PaymentRunService {
        return app(PaymentRunService::class);
    }

    /**
     * Lastschrifteinzug über die Oberfläche (Vollscan 2026-09-15, `P9-34`).
     * Dienst, Dateibauer und Vorlauffristen waren gebaut, aber ohne Route und
     * ohne Formular — der Weg war nur über Tests erreichbar.
     */
    public function test_direct_debit_can_be_created_over_http(): void {
        $mandate = $this->mandate();

        $this->actingAs($this->admin)
            ->from(route('finance.payment-runs.index'))
            ->post(route('finance.payment-runs.direct-debit.store'), [
                'bank_account' => $this->account->sqid,
                'mandate' => $mandate->sqid,
                'amount' => '250.00',
                'reference' => 'Wartungspauschale 2026',
            ])
            ->assertRedirectContains('/finanzen/zahllaeufe/');

        $run = PaymentRun::query()->firstOrFail();
        $this->assertSame('direct_debit', $run->kind->value);
        $this->assertSame(1, $run->items()->count());
    }

    public function test_direct_debit_is_refused_for_an_unusable_mandate(): void {
        $mandate = $this->mandate(['status' => 'revoked', 'revoked_on' => CarbonImmutable::today()->toDateString()]);

        $this->actingAs($this->admin)
            ->from(route('finance.payment-runs.index'))
            ->post(route('finance.payment-runs.direct-debit.store'), [
                'bank_account' => $this->account->sqid,
                'mandate' => $mandate->sqid,
                'amount' => '250.00',
                'reference' => 'Wartungspauschale 2026',
            ])
            ->assertRedirect(route('finance.payment-runs.index'))
            ->assertSessionHas('error');

        $this->assertSame(0, PaymentRun::query()->count());
    }

    /** @param array<string, mixed> $attributes */
    private function mandate(array $attributes = []): \App\Models\Finance\SepaMandate {
        $customer = \App\Models\Customer\Customer::create([
            'organization_id' => $this->org->id,
            'name' => 'ACME GmbH',
            'currency' => 'EUR',
            'created_by' => $this->admin->id,
        ]);

        return \App\Models\Finance\SepaMandate::query()->create(array_merge([
            'organization_id' => $this->org->id,
            'customer_id' => $customer->id,
            'reference' => 'MND-' . fake()->unique()->numberBetween(1000, 9999),
            'kind' => 'recurring',
            'status' => 'active',
            'signed_on' => CarbonImmutable::today()->subMonths(2)->toDateString(),
            'iban' => 'DE89370400440532013000',
            'bic' => 'COBADEFFXXX',
            'account_holder' => 'ACME GmbH',
        ], $attributes));
    }

    public function test_proposal_lists_released_invoices_only(): void {
        $this->invoice();
        $this->invoice(['status' => IncomingEInvoiceStatus::Approved]);

        $this->assertCount(1, app(PaymentProposalService::class)->proposals());
    }

    public function test_proposal_prefers_the_discount_date_and_reduces_the_amount(): void {
        $invoice = $this->invoice(['discount_percent' => '2.00', 'discount_days' => 10]);

        $proposal = app(PaymentProposalService::class)->proposalFor($invoice);

        $this->assertTrue($proposal['uses_discount']);
        $this->assertSame(1166.20, $proposal['amount']);
        $this->assertSame(
            CarbonImmutable::today()->subDays(3)->addDays(10)->toDateString(),
            $proposal['execute_on']->toDateString(),
        );
    }

    /**
     * Toolkit-Audit 2026-09: Der Zahlbetrag wurde in float gerundet statt der
     * Skontobetrag — im Halbcent-Fall passten Überweisung und Skonto nicht
     * zu {@see \App\Models\Invoicing\Invoice::skontoAmount()}.
     */
    public function test_discount_amount_is_rounded_before_it_is_deducted(): void {
        $invoice = $this->invoice(['amount_gross' => '1.00', 'discount_percent' => '0.50', 'discount_days' => 10]);

        // Skonto 0,005 € → 0,01 €; gezahlt werden 0,99 €.
        $this->assertSame(0.99, app(PaymentProposalService::class)->proposalFor($invoice)['amount']);
    }

    public function test_expired_discount_falls_back_to_the_due_date(): void {
        $invoice = $this->invoice([
            'issue_date' => CarbonImmutable::today()->subDays(30)->toDateString(),
            'discount_percent' => '3.00',
            'discount_days' => 10,
        ]);

        $proposal = app(PaymentProposalService::class)->proposalFor($invoice);

        $this->assertFalse($proposal['uses_discount']);
        $this->assertSame(1190.00, $proposal['amount']);
    }

    public function test_invoice_without_iban_is_blocked(): void {
        $invoice = $this->invoice(['creditor_iban' => null, 'seller_name' => 'Unbekannt GmbH']);

        $this->assertSame('missing_iban', app(PaymentProposalService::class)->proposalFor($invoice)['blocked']);
    }

    /** E3 (Vollscan 2026-08-23): Rechnungs-IBAN ≠ Stammsatz ⇒ Blocker statt stiller Übernahme. */
    /** Eine falsch gelesene IBAN oder ein fehlender Name ließe die Bank die ganze Datei zurückweisen. */
    public function test_invalid_iban_and_missing_payee_name_are_blocked(): void {
        $proposals = app(PaymentProposalService::class);

        $this->assertSame('invalid_iban', $proposals->proposalFor($this->invoice(['creditor_iban' => 'DE88370400440532013000']))['blocked']);
        foreach ([null, '', '—'] as $name) {
            $this->assertSame('missing_name', $proposals->proposalFor($this->invoice(['seller_name' => $name]))['blocked']);
        }
    }

    /** Ohne Verkäufername zählt der zugeordnete Lieferant. */
    public function test_supplier_name_stands_in_for_a_missing_seller_name(): void {
        $supplier = Supplier::factory()->create(['organization_id' => $this->org->id, 'name' => 'Holz Muster KG']);
        $invoice = $this->invoice(['seller_name' => null, 'supplier_id' => $supplier->id]);

        $run = $this->service()->createFromProposals($this->account, $this->admin, [$invoice->id]);

        $this->assertSame('Holz Muster KG', $run->items()->firstOrFail()->party_name);
    }

    /** Belegnummern stehen im SEPA-Zeichensatz am Lauf, wie die Datei sie trägt. */
    public function test_references_are_written_in_the_sepa_character_set(): void {
        $invoice = $this->invoice(['invoice_number' => '/RE–2026//Nr. 7 ä/', 'creditor_bic' => 'KEINBIC']);

        $run = $this->service()->createFromProposals($this->account, $this->admin, [$invoice->id]);

        $item = $run->items()->firstOrFail();
        $this->assertSame('RE-2026/Nr. 7 ae', $item->end_to_end_id);
        $this->assertStringContainsString('/RE-2026//Nr. 7 ae/', (string) $item->reference);

        if (FinancialFormatsSupport::isAvailable()) {
            $this->service()->release($run, $this->admin);
            $xml = $this->service()->export($run->refresh(), $this->admin);
            $this->assertStringContainsString('<EndToEndId>RE-2026/Nr. 7 ae</EndToEndId>', $xml);
            $this->assertStringNotContainsString('KEINBIC', $xml);
        }
    }

    /** Was die Bank zurückwiese, fällt bei der Freigabe auf; der Lauf bleibt ein Entwurf. */
    public function test_release_rejects_a_run_the_bank_would_refuse(): void {
        if (! FinancialFormatsSupport::isAvailable()) {
            $this->markTestSkipped('php-financial-formats nicht installiert.');
        }
        $run = $this->service()->createFromProposals($this->account, $this->admin, [$this->invoice()->id]);
        $this->account->forceFill(['iban' => 'DE03120300000000202051'])->save();

        $this->actingAs($this->admin)->post(route('finance.payment-runs.release', $run))
            ->assertSessionHas('error', static fn (string $message): bool => str_contains($message, 'IBAN') && ! str_contains($message, '00202051'));

        $this->assertTrue($run->refresh()->isDraft());
    }

    public function test_deviating_invoice_iban_blocks_until_confirmed(): void {
        $supplier = \App\Models\Supplier\Supplier::factory()->create([
            'organization_id' => $this->org->id,
            'name' => 'Lieferant GmbH',
        ]);
        $supplier->bankAccounts()->create([
            'organization_id' => $this->org->id,
            'account_holder' => 'Lieferant GmbH',
            'iban' => 'DE02120300000000202051',
            'is_primary' => true,
        ]);
        $invoice = $this->invoice(); // creditor_iban DE8937… ≠ Stammsatz

        $proposal = app(PaymentProposalService::class)->proposalFor($invoice);
        $this->assertSame('iban_differs', $proposal['blocked']);

        // Auditierte Bestätigung durch einen Freigabe-Berechtigten hebt den Blocker.
        $this->actingAs($this->admin)
            ->post(route('finance.payment-runs.proposals.confirm-iban', ['invoice' => $invoice]), ['token' => app(PaymentProposalService::class)->confirmationToken($invoice)])
            ->assertRedirect();

        $invoice->refresh();
        $this->assertNotNull($invoice->creditor_iban_confirmed_at);
        $this->assertNull(app(PaymentProposalService::class)->proposalFor($invoice)['blocked']);
        $this->assertSame(1, $invoice->auditLogs()->where('event', 'incomingEInvoice.ibanConfirmed')->count());
    }

    /** E3: Übereinstimmende oder fehlende Stammsatz-IBAN blockt nicht. */
    public function test_matching_master_iban_does_not_block(): void {
        $supplier = \App\Models\Supplier\Supplier::factory()->create([
            'organization_id' => $this->org->id,
            'name' => 'Lieferant GmbH',
        ]);
        $supplier->bankAccounts()->create([
            'organization_id' => $this->org->id,
            'account_holder' => 'Lieferant GmbH',
            'iban' => 'DE89 3704 0044 0532 0130 00', // gleich, nur formatiert
            'is_primary' => true,
        ]);

        $this->assertNull(app(PaymentProposalService::class)->proposalFor($this->invoice())['blocked']);
    }

    public function test_run_collects_positions_and_locks_the_invoices(): void {
        $first = $this->invoice();
        $second = $this->invoice();

        $run = $this->service()->createFromProposals($this->account, $this->admin, [$first->id, $second->id]);

        $this->assertSame(2, $run->items()->count());
        $this->assertSame('2380.00', (string) $run->total);
        // Eine Rechnung im Lauf darf nicht in einen zweiten geraten.
        $this->assertSame($run->id, $first->fresh()?->paid_in_run_id);
        $this->assertCount(0, app(PaymentProposalService::class)->proposals());
    }

    /** Sicherheitsaudit 2026-10-04, li-2: nur zur Zahlung freigegebene Rechnungen kommen in den Lauf — auch bei frei gewählten IDs. */
    public function test_run_takes_only_invoices_released_for_payment(): void {
        $released = $this->invoice();
        $rejected = $this->invoice(['status' => IncomingEInvoiceStatus::Rejected]);
        $received = $this->invoice(['status' => IncomingEInvoiceStatus::Received]);

        $run = $this->service()->createFromProposals($this->account, $this->admin, [$released->id, $rejected->id, $received->id]);

        $this->assertSame([$released->id], $run->items()->pluck('incoming_einvoice_id')->all());
        $this->assertNull($rejected->fresh()?->paid_in_run_id);
        $this->assertNull($received->fresh()?->paid_in_run_id);
    }

    public function test_blocked_position_is_not_taken_into_the_run(): void {
        $ok = $this->invoice();
        $blocked = $this->invoice(['creditor_iban' => null]);

        $run = $this->service()->createFromProposals($this->account, $this->admin, [$ok->id, $blocked->id]);

        $this->assertSame(1, $run->items()->count());
        $this->assertNull($blocked->fresh()?->paid_in_run_id);
        $this->assertSame(
            [['number' => $blocked->invoice_number, 'reason' => 'missing_iban']],
            $this->service()->omitted($run, [$ok->id, $blocked->id]),
            'Die ausgelassene Rechnung wird mit ihrem Grund genannt.',
        );
    }

    /** Wer Rechnungen wählt, erfährt, welche nicht im Lauf stehen; ohne eine zahlbare Position entsteht keiner. */
    public function test_omitted_positions_are_reported_and_an_empty_run_is_refused(): void {
        $ok = $this->invoice();
        $blocked = $this->invoice(['creditor_iban' => null, 'invoice_number' => 'RE-OHNE-IBAN']);
        $names = static fn (string $message): bool => str_contains($message, 'RE-OHNE-IBAN') && str_contains($message, (string) __('sepa.blocked.missing_iban'));

        $this->actingAs($this->admin)->post(route('finance.payment-runs.store'), [
            'bank_account' => $this->account->sqid,
            'invoices' => [$ok->sqid, $blocked->sqid],
        ])->assertRedirect()->assertSessionHas('warning', $names);
        $this->assertSame(1, PaymentRun::query()->count());

        $this->actingAs($this->admin)->from(route('finance.payment-runs.proposals'))->post(route('finance.payment-runs.store'), [
            'bank_account' => $this->account->sqid,
            'invoices' => [$blocked->sqid],
        ])->assertRedirect(route('finance.payment-runs.proposals'))->assertSessionHas('error', $names);
        $this->assertSame(1, PaymentRun::query()->count(), 'Ohne zahlbare Position entsteht kein Lauf.');
    }

    public function test_removing_a_position_makes_the_invoice_payable_again(): void {
        $invoice = $this->invoice();
        $run = $this->service()->createFromProposals($this->account, $this->admin, [$invoice->id]);

        $this->service()->removeItem($run->items()->firstOrFail());

        $this->assertNull($invoice->fresh()?->paid_in_run_id);
        $this->assertSame('0.00', (string) $run->fresh()?->total);
    }

    public function test_reduced_amount_requires_a_reason(): void {
        $invoice = $this->invoice();
        $run = $this->service()->createFromProposals($this->account, $this->admin, [$invoice->id]);
        $item = $run->items()->firstOrFail();

        $this->expectException(RuntimeException::class);
        $this->service()->adjustItem($item, 1000.00, null);
    }

    public function test_reduced_amount_with_reason_updates_the_total(): void {
        $invoice = $this->invoice();
        $run = $this->service()->createFromProposals($this->account, $this->admin, [$invoice->id]);

        $this->service()->adjustItem($run->items()->firstOrFail(), 1000.00, 'Mängeleinbehalt');

        $this->assertSame('1000.00', (string) $run->fresh()?->total);
        $this->assertSame('Mängeleinbehalt', $run->items()->firstOrFail()->deduction_reason);
    }

    public function test_amount_above_the_invoice_is_rejected(): void {
        $invoice = $this->invoice();
        $run = $this->service()->createFromProposals($this->account, $this->admin, [$invoice->id]);

        $this->expectException(RuntimeException::class);
        $this->service()->adjustItem($run->items()->firstOrFail(), 2000.00, 'zu viel');
    }

    public function test_empty_run_cannot_be_released(): void {
        $run = PaymentRun::query()->create([
            'organization_id' => $this->org->id,
            'bank_account_id' => $this->account->id,
            'execution_date' => CarbonImmutable::today(),
            'created_by' => $this->admin->id,
        ]);

        $this->expectException(RuntimeException::class);
        $this->service()->release($run, $this->admin);
    }

    public function test_release_sets_status_and_actor(): void {
        $invoice = $this->invoice();
        $run = $this->service()->createFromProposals($this->account, $this->admin, [$invoice->id]);

        $released = $this->service()->release($run, $this->admin);

        $this->assertSame(PaymentRunStatus::Released, $released->status);
        $this->assertSame($this->admin->id, $released->released_by);
    }

    /**
     * Vollscan 2026-08-23, E4: Der Zahllauf ignorierte das Vier-Augen-Setting
     * des Buchungskerns — Zusammenstellen, Freigeben und Exportieren konnte
     * dieselbe Person. Geldausgang ist der sensiblere Pfad.
     */
    public function test_four_eyes_setting_blocks_release_by_the_creator(): void {
        \App\Support\Setting::set(\App\Services\Accounting\Posting\PostingInboxService::FOUR_EYES_KEY, true, \App\Settings\SettingScope::Organization, $this->org);

        $invoice = $this->invoice();
        $run = $this->service()->createFromProposals($this->account, $this->admin, [$invoice->id]);

        try {
            $this->service()->release($run, $this->admin);
            $this->fail('Ersteller durfte den eigenen Zahllauf trotz Vier-Augen-Prinzip freigeben.');
        } catch (RuntimeException $e) {
            $this->assertSame((string) __('sepa.error.four_eyes'), $e->getMessage());
        }

        $other = User::factory()->admin()->create(['organization_id' => $this->org->id]);
        $released = $this->service()->release($run->fresh(), $other);

        $this->assertSame(PaymentRunStatus::Released, $released->status);
        $this->assertSame($other->id, $released->released_by);
    }

    public function test_export_without_release_is_rejected(): void {
        if (! FinancialFormatsSupport::isAvailable()) {
            $this->markTestSkipped('php-financial-formats nicht installiert.');
        }
        $invoice = $this->invoice();
        $run = $this->service()->createFromProposals($this->account, $this->admin, [$invoice->id]);

        $this->expectException(RuntimeException::class);
        $this->service()->export($run, $this->admin);
    }

    public function test_export_creates_pain001_and_is_idempotent(): void {
        if (! FinancialFormatsSupport::isAvailable()) {
            $this->markTestSkipped('php-financial-formats nicht installiert.');
        }
        $invoice = $this->invoice();
        $run = $this->service()->createFromProposals($this->account, $this->admin, [$invoice->id]);
        $this->service()->release($run, $this->admin);

        $xml = $this->service()->export($run->refresh(), $this->admin);

        $this->assertStringContainsString('CstmrCdtTrfInitn', $xml);
        $this->assertStringContainsString('DE89370400440532013000', $xml);
        // Entgeltkennzeichen am Sammler, nicht zusätzlich an der Überweisung (DK Anlage 3).
        $this->assertSame(1, substr_count($xml, '<ChrgBr>SLEV</ChrgBr>'));
        $this->assertLessThan(strpos($xml, '<CdtTrfTxInf>'), strpos($xml, '<ChrgBr>'));
        $exported = $run->fresh();
        $this->assertSame(PaymentRunStatus::Exported, $exported?->status);
        $this->assertNotNull($exported?->document_id);

        // Zweiter Abruf: dieselbe Datei, keine neue Message-ID.
        $again = $this->service()->export($exported, $this->admin);
        $this->assertSame($xml, $again);
        $this->assertSame($exported->message_id, $run->fresh()?->message_id);
    }

    /** Fassungen der Deutschen Kreditwirtschaft (Anlage 3 DFÜ-Abkommen), mit und ohne BIC schemagültig. */
    public function test_export_writes_the_versions_banks_accept(): void {
        if (! FinancialFormatsSupport::isAvailable()) {
            $this->markTestSkipped('php-financial-formats nicht installiert.');
        }
        Setting::set('finance.sepa_creditor_id', 'DE98ZZZ09999999999', SettingScope::Organization, $this->org);
        foreach (['COBADEFFXXX', null] as $bic) {
            $invoice = $this->invoice(['creditor_bic' => $bic]);
            $transfer = $this->service()->createFromProposals($this->account, $this->admin, [$invoice->id]);
            $this->service()->release($transfer, $this->admin);
            $this->assertSepaSchema('pain.001.001.09', $this->service()->export($transfer->refresh(), $this->admin));

            $debit = $this->service()->createDirectDebit($this->account, $this->admin, $this->mandate(['bic' => $bic]), 250.00, 'Wartungspauschale 2026');
            $this->service()->release($debit, $this->admin);
            $this->assertSepaSchema('pain.008.001.08', $this->service()->export($debit->refresh(), $this->admin));
        }
    }

    private function assertSepaSchema(string $version, string $xml): void {
        $this->assertStringContainsString('xmlns="urn:iso:std:iso:20022:tech:xsd:' . $version . '"', $xml);
        $schema = base_path('vendor/daniel-jorg-schuppelius/php-financial-formats/data/xsd/pain/' . $version . '.xsd');
        $this->assertFileExists($schema);
        $document = new DOMDocument;
        $this->assertTrue($document->loadXML($xml));
        $previous = libxml_use_internal_errors(true);
        $valid = $document->schemaValidate($schema);
        $errors = array_map(static fn (\LibXMLError $error): string => trim($error->message), libxml_get_errors());
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $this->assertTrue($valid, $version . ': ' . implode(' | ', $errors));
    }

    public function test_exported_run_cannot_be_cancelled(): void {
        if (! FinancialFormatsSupport::isAvailable()) {
            $this->markTestSkipped('php-financial-formats nicht installiert.');
        }
        $invoice = $this->invoice();
        $run = $this->service()->createFromProposals($this->account, $this->admin, [$invoice->id]);
        $this->service()->release($run, $this->admin);
        $this->service()->export($run->refresh(), $this->admin);

        $this->expectException(RuntimeException::class);
        $this->service()->cancel($run->refresh());
    }

    public function test_cancel_frees_the_invoices(): void {
        $invoice = $this->invoice();
        $run = $this->service()->createFromProposals($this->account, $this->admin, [$invoice->id]);

        $this->service()->cancel($run);

        $this->assertNull($invoice->fresh()?->paid_in_run_id);
        $this->assertSame(PaymentRunStatus::Cancelled, $run->fresh()?->status);
    }

    public function test_pages_render_and_run_can_be_created_via_http(): void {
        $invoice = $this->invoice();

        $this->actingAs($this->admin)->get(route('finance.payment-runs.proposals'))->assertOk()->assertSee('Lieferant GmbH');

        $this->actingAs($this->admin)->post(route('finance.payment-runs.store'), [
            'bank_account' => $this->account->sqid,
            'invoices' => [$invoice->sqid],
        ])->assertRedirect();

        $run = PaymentRun::query()->firstOrFail();
        $this->actingAs($this->admin)->get(route('finance.payment-runs.index'))->assertOk();
        $this->actingAs($this->admin)->get(route('finance.payment-runs.show', $run))->assertOk()->assertSee('Lieferant GmbH');
    }

    public function test_supplier_credit_note_is_not_paid_out(): void {
        $credit = $this->invoice(['kind' => \App\Enums\Billing\DocumentKind::CreditNote, 'amount_gross' => '500.00']);

        $this->assertCount(0, app(PaymentProposalService::class)->proposals(), 'Eine Gutschrift steht nicht im Zahlungsvorschlag.');

        try {
            $run = $this->service()->createFromProposals($this->account, $this->admin, [$credit->id]);
            $this->assertSame(0, $run->items()->count());
        } catch (RuntimeException) {
            // Abweisen ist richtig.
        }
    }

    public function test_expired_discount_stops_the_position(): void {
        $invoice = $this->invoice(['amount_gross' => '1000.00', 'discount_percent' => '2.00', 'discount_days' => 10]);
        $run = $this->service()->createFromProposals($this->account, $this->admin, [$invoice->id]);
        $this->assertSame('980.00', (string) $run->items()->firstOrFail()->amount);

        $this->travelTo(CarbonImmutable::today()->addDays(10));

        $this->assertTrue(
            $this->service()->holds($run->refresh()) !== [] || (string) $run->items()->firstOrFail()->amount === '1000.00',
            'Nach Fristablauf geht die Position nicht mehr mit Skonto hinaus.',
        );
        $this->assertSame(['discount_expired'], array_column($this->service()->holds($run), 'hold'));

        // Angehalten, nicht umgerechnet: Erst der von Hand gesetzte Betrag gibt die Position wieder frei.
        $item = $this->service()->adjustItem($run->items()->firstOrFail(), 1000.00, null);
        $this->assertNull($item->discount_percent);
        $this->assertSame([], $this->service()->holds($run->refresh()));
    }

    /** Liegt schon das gewählte Ausführungsdatum hinter der Skontofrist, geht die Position ohne Skonto in den Lauf. */
    public function test_discount_needs_an_execution_date_within_the_period(): void {
        $invoice = $this->invoice(['amount_gross' => '1000.00', 'discount_percent' => '2.00', 'discount_days' => 10]);

        $run = $this->service()->createFromProposals($this->account, $this->admin, [$invoice->id], CarbonImmutable::today()->addDays(20));

        $item = $run->items()->firstOrFail();
        $this->assertSame('1000.00', (string) $item->amount);
        $this->assertNull($item->discount_percent);
    }

    public function test_rest_after_partial_payment_in_a_run_is_proposed_again(): void {
        if (! FinancialFormatsSupport::isAvailable()) {
            $this->markTestSkipped('php-financial-formats nicht installiert.');
        }
        $invoice = $this->invoice(['amount_gross' => '1000.00']);
        $run = $this->service()->createFromProposals($this->account, $this->admin, [$invoice->id]);
        $this->service()->adjustItem($run->items()->firstOrFail(), 600.00, 'Teilzahlung');
        $this->service()->release($run->refresh(), $this->admin);
        $this->service()->export($run->refresh(), $this->admin);
        $this->assertCount(0, app(PaymentProposalService::class)->proposals(), 'Bis die Zahlung des Laufs zugeordnet ist, bleibt die Rechnung gebunden.');

        // Buchungstag ausdrücklich der Ortstag: Die Factory nimmt den UTC-Tag, der nachts vor dem Tag der Datei liegt.
        $debit = \App\Models\Finance\BankTransaction::factory()->create([
            'organization_id' => $this->org->id, 'amount' => '600.00', 'direction' => \App\Enums\Finance\TransactionDirection::Debit,
            'booking_date' => \App\Support\Tz::today()->toDateString(),
            'bank_statement_id' => \App\Models\Finance\BankStatement::factory()->create(['organization_id' => $this->org->id])->id,
        ]);
        app(\App\Services\Finance\ReconciliationService::class)->confirm($debit, [['type' => IncomingEInvoice::class, 'id' => $invoice->id, 'amount' => 600.00]]);

        $proposals = app(PaymentProposalService::class)->proposals();
        $this->assertCount(1, $proposals, 'Der Rest von 400,00 steht wieder im Zahlungsvorschlag.');
        $this->assertSame(400.0, $proposals->sole()['amount']);

        // Der Rest geht in einen zweiten Lauf; verlässt er ihn, zeigt die Rechnung wieder auf den ausgeführten.
        $second = $this->service()->createFromProposals($this->account, $this->admin, [$invoice->id]);
        $this->assertSame('400.00', (string) $second->items()->sole()->amount);
        $this->assertSame($second->id, $invoice->refresh()->paid_in_run_id);
        $this->service()->cancel($second);
        $this->assertSame($run->id, $invoice->refresh()->paid_in_run_id);
    }

    /** Eine Teilzahlung vor dem Lauf ist nicht dessen Ausführung: Der Rest bleibt gebunden, bis die Datei gebucht ist. */
    public function test_a_payment_before_the_run_does_not_release_the_invoice(): void {
        if (! FinancialFormatsSupport::isAvailable()) {
            $this->markTestSkipped('php-financial-formats nicht installiert.');
        }
        $invoice = $this->invoice(['amount_gross' => '1000.00']);
        $earlier = \App\Models\Finance\BankTransaction::factory()->create([
            'organization_id' => $this->org->id, 'amount' => '700.00', 'direction' => \App\Enums\Finance\TransactionDirection::Debit,
            'booking_date' => \App\Support\Tz::today()->toDateString(),
            'bank_statement_id' => \App\Models\Finance\BankStatement::factory()->create(['organization_id' => $this->org->id])->id,
        ]);
        app(\App\Services\Finance\ReconciliationService::class)->confirm($earlier, [['type' => IncomingEInvoice::class, 'id' => $invoice->id, 'amount' => 700.00]]);

        $this->travel(1)->minutes();
        $run = $this->service()->createFromProposals($this->account, $this->admin, [$invoice->id]);
        $this->service()->adjustItem($run->items()->firstOrFail(), 200.00, 'Teilzahlung');
        $this->service()->release($run->refresh(), $this->admin);
        $this->service()->export($run->refresh(), $this->admin);

        $this->assertCount(0, app(PaymentProposalService::class)->proposals(), 'Die 700,00 von vorher decken die Position von 200,00 nicht.');
    }
}
