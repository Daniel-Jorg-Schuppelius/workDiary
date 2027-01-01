<?php
/*
 * Created on   : Thu Aug 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SepaMandateTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace Tests\Feature\Finance;

use App\Enums\Finance\{MandateKind, MandateStatus, PaymentRunKind};
use App\Models\Customer\Customer;
use App\Models\Finance\{BankAccount, PaymentRun, SepaMandate};
use App\Models\Invoicing\Invoice;
use App\Models\Platform\{Organization, User};
use App\Rules\SepaCreditorId;
use App\Services\Billing\FinancialFormatsSupport;
use App\Services\Billing\Sepa\PaymentRunService;
use App\Settings\{SettingScope, SettingsRegistry};
use App\Support\{Setting, Tz};
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use RuntimeException;
use Tests\TestCase;

/**
 * Mandatsregister und Lastschrifteinzug (Feature 120, MVP-609).
 *
 * Ein Mandat ist die Erlaubnis des Kunden — abgelaufen oder widerrufen ist es
 * keine mehr, und das muss vor der Datei auffallen, nicht danach.
 */
class SepaMandateTest extends TestCase {
    use RefreshDatabase;

    private Organization $org;

    private User $admin;

    private BankAccount $account;

    private Customer $customer;

    protected function setUp(): void {
        parent::setUp();
        $this->org = Organization::factory()->create();
        app()->instance('currentOrganization', $this->org);
        $this->admin = User::factory()->admin()->create(['organization_id' => $this->org->id]);
        $this->account = BankAccount::factory()->create([
            'organization_id' => $this->org->id,
            'iban' => 'DE02120300000000202051',
            'bic' => 'BYLADEM1001',
            'account_holder' => 'Muster GmbH',
        ]);
        $this->customer = Customer::factory()->create(['organization_id' => $this->org->id, 'name' => 'Kunde AG']);
    }

    /** @param array<string, mixed> $attributes */
    private function mandate(array $attributes = []): SepaMandate {
        return SepaMandate::query()->create(array_merge([
            'organization_id' => $this->org->id,
            'customer_id' => $this->customer->id,
            'reference' => 'MND-' . fake()->unique()->numberBetween(1000, 9999),
            'kind' => MandateKind::Recurring->value,
            'status' => MandateStatus::Active->value,
            'signed_on' => CarbonImmutable::today()->subYear()->toDateString(),
            'iban' => 'DE89370400440532013000',
            'bic' => 'COBADEFFXXX',
            'account_holder' => 'Kunde AG',
        ], $attributes));
    }

    private function service(): PaymentRunService {
        return app(PaymentRunService::class);
    }

    public function test_active_mandate_is_usable(): void {
        $this->assertTrue($this->mandate()->isUsable());
    }

    public function test_revoked_mandate_is_not_usable(): void {
        $mandate = $this->mandate(['status' => MandateStatus::Revoked->value]);

        $this->assertFalse($mandate->isUsable());
    }

    public function test_mandate_unused_for_36_months_is_not_usable(): void {
        $mandate = $this->mandate(['last_collected_on' => CarbonImmutable::today()->subMonths(37)->toDateString()]);

        $this->assertFalse($mandate->isUsable());
    }

    /** MVP-1620: der Fristenlauf schreibt den Verfall fest — nur bei 36 Monaten ohne Einzug. */
    public function test_deadline_scan_marks_dormant_mandates_as_expired(): void {
        $dormant = $this->mandate(['last_collected_on' => CarbonImmutable::today()->subMonths(37)->toDateString()]);
        $recent = $this->mandate(['last_collected_on' => CarbonImmutable::today()->subMonths(35)->toDateString()]);
        $unused = $this->mandate();
        $revoked = $this->mandate(['status' => MandateStatus::Revoked->value, 'last_collected_on' => CarbonImmutable::today()->subMonths(40)->toDateString()]);

        $scan = app(\App\Services\Finance\DeadlineScans\SepaMandateExpiryScan::class);
        $options = new \App\Services\Notification\DeadlineScans\DeadlineScanOptions(7, 30);
        $this->assertSame(0, $scan->run(app(\App\Services\Notification\NotificationDispatcher::class), $options));

        $this->assertSame(MandateStatus::Expired, $dormant->fresh()?->status);
        $this->assertSame(MandateStatus::Active, $recent->fresh()?->status);
        $this->assertSame(MandateStatus::Active, $unused->fresh()?->status);
        $this->assertSame(MandateStatus::Revoked, $revoked->fresh()?->status);
        $this->assertDatabaseHas('audit_logs', ['event' => 'sepaMandate.expired', 'auditable_id' => $dormant->id]);
    }

    /** MVP-1682: ein nie genutztes Mandat verfällt 36 Monate nach der Unterschrift. */
    public function test_never_used_mandate_expires_36_months_after_signature(): void {
        $stale = $this->mandate(['signed_on' => CarbonImmutable::today()->subMonths(37)->toDateString()]);
        $fresh = $this->mandate(['signed_on' => CarbonImmutable::today()->subMonths(35)->toDateString()]);
        $usedRecently = $this->mandate([
            'signed_on' => CarbonImmutable::today()->subMonths(40)->toDateString(),
            'last_collected_on' => CarbonImmutable::today()->subMonths(2)->toDateString(),
        ]);

        $this->assertFalse($stale->isUsable());
        $this->assertTrue($fresh->isUsable());
        $this->assertTrue($usedRecently->isUsable(), 'Nach einem Einzug zählt der Einzug, nicht die Unterschrift.');
        $this->assertTrue($stale->isUsable(CarbonImmutable::parse((string) $stale->signed_on)->addMonths(36)), 'Am letzten Tag der Frist noch einziehbar.');

        $scan = app(\App\Services\Finance\DeadlineScans\SepaMandateExpiryScan::class);
        $scan->run(app(\App\Services\Notification\NotificationDispatcher::class), new \App\Services\Notification\DeadlineScans\DeadlineScanOptions(7, 30));

        $this->assertSame(MandateStatus::Expired, $stale->fresh()?->status);
        $this->assertSame(MandateStatus::Active, $fresh->fresh()?->status);
        $this->assertSame(MandateStatus::Active, $usedRecently->fresh()?->status);
        $audit = \App\Models\Audit\AuditLog::query()->where('event', 'sepaMandate.expired')->where('auditable_id', $stale->id)->sole();
        $this->assertNull($audit->changes['last_collected_on']);
        $this->assertSame(CarbonImmutable::parse((string) $stale->signed_on)->toDateString(), $audit->changes['signed_on']);
    }

    public function test_first_collection_has_the_longer_lead_time(): void {
        $first = $this->mandate();
        $recurring = $this->mandate(['last_collected_on' => CarbonImmutable::today()->subMonth()->toDateString()]);

        $today = CarbonImmutable::today();
        $this->assertSame($today->addWeekdays(5)->toDateString(), $this->service()->earliestCollection($first, $today)->toDateString());
        $this->assertSame($today->addWeekdays(2)->toDateString(), $this->service()->earliestCollection($recurring, $today)->toDateString());
    }

    public function test_direct_debit_run_uses_the_mandate(): void {
        $mandate = $this->mandate();

        $run = $this->service()->createDirectDebit($this->account, $this->admin, $mandate, 250.00, 'Retainer August');

        $this->assertSame(PaymentRunKind::DirectDebit, $run->kind);
        $this->assertSame('250.00', (string) $run->total);
        $this->assertSame($mandate->id, $run->items()->firstOrFail()->sepa_mandate_id);
    }

    public function test_unusable_mandate_is_rejected(): void {
        $mandate = $this->mandate(['status' => MandateStatus::Revoked->value]);

        $this->expectException(RuntimeException::class);
        $this->service()->createDirectDebit($this->account, $this->admin, $mandate, 100.00, 'Test');
    }

    /** Der Probelauf bei der Freigabe findet den Fehler, solange der Lauf noch änderbar ist. */
    public function test_direct_debit_release_needs_the_creditor_identifier(): void {
        if (! FinancialFormatsSupport::isAvailable()) {
            $this->markTestSkipped('php-financial-formats nicht installiert.');
        }
        $run = $this->service()->createDirectDebit($this->account, $this->admin, $this->mandate(), 100.00, 'Test');

        try {
            $this->service()->release($run, $this->admin);
            $this->fail('Ein Einzug ohne Gläubiger-ID wurde freigegeben.');
        } catch (RuntimeException $e) {
            $this->assertSame(__('sepa.error.missing_creditor_id'), $e->getMessage());
        }
        $this->assertTrue($run->refresh()->isDraft());
    }

    public function test_creditor_identifier_is_checked_when_it_is_entered(): void {
        $rule = new SepaCreditorId;
        foreach (['DE98ZZZ09999999999' => true, 'de98 zzz 0999 9999 999' => true, 'DE99ZZZ09999999999' => false, 'DE98ZZZ' => false] as $value => $valid) {
            $this->assertSame($valid, Validator::make(['id' => $value], ['id' => $rule])->passes(), (string) $value);
        }
        $definition = app(SettingsRegistry::class)->definition('finance.sepa_creditor_id');
        $this->assertSame(SepaCreditorId::class, $definition->ruleClass);
    }

    /** SEPA weist eine Mandatsreferenz mit „/“ am Rand oder „//“ zurück. */
    public function test_mandate_reference_follows_the_slash_rules(): void {
        foreach (['/MND-1', 'MND-1/', 'MND//1'] as $reference) {
            $this->actingAs($this->admin)->post(route('finance.mandates.store'), $this->mandateInput($reference))->assertSessionHasErrors('reference');
        }
        $this->actingAs($this->admin)->post(route('finance.mandates.store'), $this->mandateInput('MND/2026/1'))->assertSessionHasNoErrors();
    }

    /** Gezählt wird nach der Umschrift: 75 „ä“ sind 150 Zeichen in der Datei. */
    public function test_purpose_is_measured_in_the_sepa_character_set(): void {
        $input = ['bank_account' => $this->account->sqid, 'mandate' => $this->mandate()->sqid, 'amount' => '10.00'];

        $this->actingAs($this->admin)->post(route('finance.payment-runs.direct-debit.store'), [...$input, 'reference' => str_repeat('ä', 75)])
            ->assertSessionHasErrors(['reference' => __('sepa.error.purpose_too_long', ['length' => 150])]);
        $this->actingAs($this->admin)->post(route('finance.payment-runs.direct-debit.store'), [...$input, 'reference' => str_repeat('ä', 70)])
            ->assertSessionHasNoErrors();
    }

    /** @return array<string, string> */
    private function mandateInput(string $reference): array {
        return [
            'customer_id' => $this->customer->sqid,
            'reference' => $reference,
            'kind' => MandateKind::Recurring->value,
            'signed_on' => CarbonImmutable::today()->subDay()->toDateString(),
            'iban' => 'DE89370400440532013000',
        ];
    }

    public function test_direct_debit_export_creates_pain008(): void {
        if (! FinancialFormatsSupport::isAvailable()) {
            $this->markTestSkipped('php-financial-formats nicht installiert.');
        }
        Setting::set('finance.sepa_creditor_id', 'DE98ZZZ09999999999', SettingScope::Organization, $this->org);

        $mandate = $this->mandate();
        $run = $this->service()->createDirectDebit($this->account, $this->admin, $mandate, 250.00, 'Retainer August');
        $this->service()->release($run, $this->admin);

        $xml = $this->service()->export($run->refresh(), $this->admin);

        $this->assertStringContainsString('CstmrDrctDbtInitn', $xml);
        $this->assertStringContainsString('DE98ZZZ09999999999', $xml);
        $this->assertStringContainsString($mandate->reference, $xml);
    }

    public function test_revoke_keeps_the_mandate_as_evidence(): void {
        $mandate = $this->mandate();

        $this->actingAs($this->admin)->post(route('finance.mandates.revoke', $mandate))->assertRedirect();

        $fresh = $mandate->fresh();
        $this->assertSame(MandateStatus::Revoked, $fresh?->status);
        $this->assertNotNull($fresh?->revoked_on);
    }

    public function test_index_and_creation_via_http(): void {
        $this->actingAs($this->admin)->get(route('finance.mandates.index'))->assertOk();
        $this->actingAs($this->admin)->get(route('finance.mandates.create'))->assertOk();

        $this->actingAs($this->admin)->post(route('finance.mandates.store'), [
            'customer_id' => $this->customer->sqid,
            'reference' => 'MND-2027-001',
            'kind' => MandateKind::Recurring->value,
            'signed_on' => CarbonImmutable::today()->subDay()->toDateString(),
            'iban' => 'DE89370400440532013000',
            'bic' => 'COBADEFFXXX',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertDatabaseHas('sepa_mandates', ['reference' => 'MND-2027-001']);
    }

    public function test_mandate_reference_is_unique_per_organization(): void {
        $this->mandate(['reference' => 'MND-DOPPELT']);

        $this->actingAs($this->admin)->post(route('finance.mandates.store'), [
            'customer_id' => $this->customer->sqid,
            'reference' => 'MND-DOPPELT',
            'kind' => MandateKind::Recurring->value,
            'signed_on' => CarbonImmutable::today()->subDay()->toDateString(),
            'iban' => 'DE89370400440532013000',
        ])->assertSessionHasErrors('reference');
    }

    /**
     * Vollscan 2026-08-23, E2: Die Mandats-IBAN ging ohne Prüfziffer-Check und
     * unnormalisiert in iban_hash und pain.008 — anders als beim eigenen Bankkonto.
     */
    public function test_mandate_iban_is_validated_and_normalized(): void {
        $this->actingAs($this->admin)->post(route('finance.mandates.store'), [
            'customer_id' => $this->customer->sqid,
            'reference' => 'MND-IBAN-FALSCH',
            'kind' => MandateKind::Recurring->value,
            'signed_on' => CarbonImmutable::today()->subDay()->toDateString(),
            'iban' => 'DE89370400440532013001',
            'bic' => '12345678',
        ])->assertSessionHasErrors(['iban', 'bic']);

        $this->actingAs($this->admin)->post(route('finance.mandates.store'), [
            'customer_id' => $this->customer->sqid,
            'reference' => 'MND-IBAN-OK',
            'kind' => MandateKind::Recurring->value,
            'signed_on' => CarbonImmutable::today()->subDay()->toDateString(),
            'iban' => 'de89 3704 0044 0532 0130 00',
            'bic' => 'cobadeffxxx',
        ])->assertSessionHasNoErrors();

        $mandate = \App\Models\Finance\SepaMandate::query()->where('reference', 'MND-IBAN-OK')->firstOrFail();
        $this->assertSame('DE89370400440532013000', $mandate->iban);
        $this->assertSame('COBADEFFXXX', $mandate->bic);
        $this->assertSame((string) \App\Support\Crypto\BlindIndex::ofIban('DE89370400440532013000'), $mandate->iban_hash);
    }

    public function test_invoice_cannot_be_collected_twice(): void {
        $mandate = $this->mandate();
        $invoice = \App\Models\Invoicing\Invoice::create([
            'organization_id' => $this->org->id, 'customer_id' => $this->customer->id, 'number' => 'RE-2026-0300',
            'status' => \App\Enums\Invoicing\InvoiceStatus::Issued, 'type' => \App\Models\Invoicing\Invoice::TYPE_INVOICE,
            'category' => \App\Models\Invoicing\Invoice::CATEGORY_SERVICE, 'issued_on' => '2026-05-01', 'currency' => 'EUR',
            'tax_rate' => '19.00', 'subtotal' => '210.08', 'tax_amount' => '39.92', 'total' => '250.00', 'created_by' => $this->admin->id,
        ]);
        $this->service()->createDirectDebit($this->account, $this->admin, $mandate, 250.00, 'RE-2026-0300', null, $invoice);

        $this->expectException(RuntimeException::class);
        $this->service()->createDirectDebit($this->account, $this->admin, $mandate, 250.00, 'RE-2026-0300', null, $invoice);
    }

    public function test_export_records_the_collection_and_uses_up_a_one_off_mandate(): void {
        if (! FinancialFormatsSupport::isAvailable()) {
            $this->markTestSkipped('php-financial-formats nicht installiert.');
        }
        Setting::set('finance.sepa_creditor_id', 'DE98ZZZ09999999999', SettingScope::Organization, $this->org);
        $mandate = $this->mandate(['kind' => MandateKind::OneOff->value]);

        $run = $this->service()->createDirectDebit($this->account, $this->admin, $mandate, 250.00, 'Einmaleinzug');
        $this->service()->release($run, $this->admin);
        $this->service()->export($run->refresh(), $this->admin);

        $this->assertNotNull($mandate->fresh()->last_collected_on);
        $this->expectException(RuntimeException::class);
        $this->service()->createDirectDebit($this->account, $this->admin, $mandate->fresh(), 250.00, 'Zweiter Einzug');
    }

    private function issuedInvoice(string $number): Invoice {
        return Invoice::create([
            'organization_id' => $this->org->id, 'customer_id' => $this->customer->id, 'number' => $number,
            'status' => \App\Enums\Invoicing\InvoiceStatus::Issued, 'type' => Invoice::TYPE_INVOICE,
            'category' => Invoice::CATEGORY_SERVICE, 'issued_on' => '2026-05-01', 'currency' => 'EUR',
            'tax_rate' => '19.00', 'subtotal' => '210.08', 'tax_amount' => '39.92', 'total' => '250.00', 'created_by' => $this->admin->id,
        ]);
    }

    private function exportedDebit(SepaMandate $mandate, string $reference): string {
        $run = $this->service()->createDirectDebit($this->account, $this->admin, $mandate, 100.00, $reference);
        $this->service()->release($run, $this->admin);

        return $this->service()->export($run->refresh(), $this->admin);
    }

    /** Die Meldung nennt den Lauf, der die Rechnung trägt; nach dessen Storno ist sie wieder einziehbar. */
    public function test_invoice_is_collectable_again_once_the_run_is_cancelled(): void {
        $mandate = $this->mandate();
        $invoice = $this->issuedInvoice('RE-2026-0301');
        $run = $this->service()->createDirectDebit($this->account, $this->admin, $mandate, 250.00, 'RE-2026-0301', null, $invoice);

        try {
            $this->service()->createDirectDebit($this->account, $this->admin, $mandate, 250.00, 'RE-2026-0301', null, $invoice);
            $this->fail('Die Rechnung steht schon in einem Lauf.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('RE-2026-0301', $e->getMessage());
            $this->assertStringContainsString($run->status->label(), $e->getMessage());
        }

        $this->service()->cancel($run);
        $this->assertSame(1, $this->service()->createDirectDebit($this->account, $this->admin, $mandate, 250.00, 'RE-2026-0301', null, $invoice)->items()->count());
    }

    /** Eingezogen wird höchstens der offene Betrag, und ein Fremdwährungsbeleg nie 1:1 in Euro. */
    public function test_direct_debit_is_bound_to_the_open_amount_and_to_euro(): void {
        $mandate = $this->mandate();

        try {
            $this->service()->createDirectDebit($this->account, $this->admin, $mandate, 250.01, 'RE-2026-0302', null, $this->issuedInvoice('RE-2026-0302'));
            $this->fail('Mehr als der offene Betrag wurde eingezogen.');
        } catch (RuntimeException $e) {
            $this->assertSame(__('sepa.error.amount_exceeds_open', ['open' => '250,00']), $e->getMessage());
        }

        $foreign = $this->issuedInvoice('RE-2026-0303');
        $foreign->forceFill(['currency' => 'USD'])->saveQuietly();
        try {
            $this->service()->createDirectDebit($this->account, $this->admin, $mandate, 100.00, 'RE-2026-0303', null, $foreign);
            $this->fail('Ein Dollarbeleg wurde in Euro eingezogen.');
        } catch (RuntimeException $e) {
            $this->assertSame(__('sepa.error.invoice_foreign_currency'), $e->getMessage());
        }

        $this->assertSame(0, PaymentRun::query()->count());
    }

    /** Die Sequenz gehört zum Mandat: nach dem ersten Einzug Folgelastschrift mit kurzer Frist, das Einmalmandat einmalig. */
    public function test_sequence_type_follows_the_mandate(): void {
        if (! FinancialFormatsSupport::isAvailable()) {
            $this->markTestSkipped('php-financial-formats nicht installiert.');
        }
        Setting::set('finance.sepa_creditor_id', 'DE98ZZZ09999999999', SettingScope::Organization, $this->org);
        $recurring = $this->mandate();

        $this->assertStringContainsString('<SeqTp>FRST</SeqTp>', $this->exportedDebit($recurring, 'Erster Einzug'));
        $this->assertSame(Tz::today()->addWeekdays(2)->toDateString(), $this->service()->earliestCollection($recurring->refresh())->toDateString());
        $this->assertStringContainsString('<SeqTp>RCUR</SeqTp>', $this->exportedDebit($recurring, 'Zweiter Einzug'));
        $this->assertStringContainsString('<SeqTp>OOFF</SeqTp>', $this->exportedDebit($this->mandate(['kind' => MandateKind::OneOff->value]), 'Einmaleinzug'));
    }

    /** Ein Entwurf ist noch kein Einzug: Sein Storno lässt das Mandat, wie es war. */
    public function test_cancelling_a_run_leaves_the_mandate_untouched(): void {
        $mandate = $this->mandate(['kind' => MandateKind::OneOff->value]);

        $this->service()->cancel($this->service()->createDirectDebit($this->account, $this->admin, $mandate, 100.00, 'Einmaleinzug'));

        $this->assertNull($mandate->fresh()?->last_collected_on);
        $this->assertTrue((bool) $mandate->fresh()?->isUsable());
    }

    /** Wird ein Einmalmandat ausgeführt, während ein zweiter Lauf es noch trägt, hält dessen Freigabe an. */
    public function test_a_used_up_mandate_stops_a_run_that_still_carries_it(): void {
        if (! FinancialFormatsSupport::isAvailable()) {
            $this->markTestSkipped('php-financial-formats nicht installiert.');
        }
        Setting::set('finance.sepa_creditor_id', 'DE98ZZZ09999999999', SettingScope::Organization, $this->org);
        $mandate = $this->mandate(['kind' => MandateKind::OneOff->value]);
        $waiting = $this->service()->createDirectDebit($this->account, $this->admin, $mandate, 100.00, 'Wartender Einzug');
        $this->exportedDebit($mandate, 'Einmaleinzug');

        try {
            $this->service()->release($waiting, $this->admin);
            $this->fail('Das verbrauchte Einmalmandat wurde ein zweites Mal freigegeben.');
        } catch (RuntimeException $e) {
            $this->assertSame(__('sepa.error.mandate_not_collectable', ['reference' => $mandate->reference]), $e->getMessage());
        }
        $this->assertTrue($waiting->refresh()->isDraft());
    }
}
