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
use App\Models\Finance\{BankAccount, SepaMandate};
use App\Models\Platform\{Organization, User};
use App\Rules\SepaCreditorId;
use App\Services\Billing\FinancialFormatsSupport;
use App\Services\Billing\Sepa\PaymentRunService;
use App\Settings\{SettingScope, SettingsRegistry};
use App\Support\Setting;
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
}
