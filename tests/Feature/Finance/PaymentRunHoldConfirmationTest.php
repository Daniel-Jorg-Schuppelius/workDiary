<?php
/*
 * Created on   : Sun Nov 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PaymentRunHoldConfirmationTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Finance;

use App\Enums\Finance\PaymentRunStatus;
use App\Enums\Invoicing\IncomingEInvoiceStatus;
use App\Models\Document\Document;
use App\Models\Finance\{BankAccount, BankStatement, BankTransaction, PaymentRun};
use App\Models\Invoicing\IncomingEInvoice;
use App\Models\Platform\User;
use App\Models\Supplier\Supplier;
use App\Services\Billing\Sepa\{PaymentProposalService, PaymentRunService};
use App\Services\Finance\ReconciliationService;
use App\Services\Invoicing\GiroCode\GiroCodeReader;
use Carbon\CarbonImmutable;
use CommonToolkit\Builders\Payment\EpcQrBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Eine Sperre, die erst nach dem Zusammenstellen entsteht (GiroCode später
 * gelesen, Rechnungs-IBAN geändert), wird an der Position des Laufs bestätigt.
 * Freigabe und Ausführung prüfen alle Gründe des Vorschlags erneut (MVP-2118).
 *
 * IBANs sind die Beispiel-IBANs aus Dokumentationen, keine echten Konten.
 */
final class PaymentRunHoldConfirmationTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private const string MASTER_IBAN = 'DE89370400440532013000';

    private const string OTHER_IBAN = 'DE02120300000000202051';

    private User $admin;

    private PaymentRun $run;

    private IncomingEInvoice $incoming;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        $this->admin = $this->orgAdmin();
        $supplier = Supplier::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Malerbetrieb Pinsel']);
        $supplier->bankAccounts()->create(['organization_id' => $this->organization->id, 'account_holder' => 'Malerbetrieb Pinsel', 'iban' => self::MASTER_IBAN, 'is_primary' => true]);
        $document = Document::factory()->create(['organization_id' => $this->organization->id]);
        $this->incoming = IncomingEInvoice::query()->create([
            'organization_id' => $this->organization->id, 'document_id' => $document->id, 'sha256' => hash('sha256', 'hold-confirmation'),
            'source' => 'upload', 'received_at' => now(), 'status' => IncomingEInvoiceStatus::PaymentReleased,
            'invoice_number' => 'MP-4711', 'seller_name' => 'Malerbetrieb Pinsel', 'supplier_id' => $supplier->id,
            'issue_date' => CarbonImmutable::today()->subDays(3)->toDateString(), 'due_date' => CarbonImmutable::today()->addDays(27)->toDateString(),
            'currency' => 'EUR', 'amount_gross' => '119.00', 'creditor_iban' => self::MASTER_IBAN,
        ]);
        $account = BankAccount::factory()->create(['organization_id' => $this->organization->id, 'iban' => 'DE75512108001245126199', 'is_active' => true]);
        $this->run = app(PaymentRunService::class)->createFromProposals($account, $this->admin, [$this->incoming->id]);
        $this->assertSame(1, $this->run->items()->count());
        $this->assertSame([], app(PaymentRunService::class)->holds($this->run));
    }

    public function test_a_girocode_read_after_building_is_confirmed_at_the_run(): void {
        $this->codeArrives();
        $item = $this->run->items()->sole();

        $holds = app(PaymentRunService::class)->holds($this->run);
        $this->assertSame([$item->id], array_keys($holds));
        $this->assertSame('girocode_differs', $holds[$item->id]['hold']);
        $this->assertTrue($holds[$item->id]['invoice']->is($this->incoming));

        $confirm = route('finance.payment-runs.proposals.confirm-iban', ['invoice' => $this->incoming]);
        $token = app(PaymentProposalService::class)->confirmationToken($this->incoming->refresh());
        $this->actingAs($this->admin)->get(route('finance.payment-runs.show', $this->run))->assertOk()
            ->assertSee(__('sepa.blocked.girocode_differs'))
            ->assertSee(__('sepa.action.confirm_iban'))
            ->assertSee($confirm, false)
            ->assertSee('value="' . $token . '"', false);

        $this->actingAs($this->admin)->from(route('finance.payment-runs.show', $this->run))
            ->post($confirm, ['token' => $token])
            ->assertRedirect(route('finance.payment-runs.show', $this->run))
            ->assertSessionHas('status', __('sepa.iban_confirmed'));

        $this->assertNotNull($this->incoming->refresh()->girocode_confirmed_at);
        $this->assertSame($this->run->id, $this->incoming->paid_in_run_id, 'Die Position bleibt im Lauf.');
        $this->assertSame([], app(PaymentRunService::class)->holds($this->run));
        $this->actingAs($this->admin)->get(route('finance.payment-runs.show', $this->run))->assertOk()
            ->assertDontSee(__('sepa.blocked.girocode_differs'))
            ->assertDontSee(__('sepa.action.confirm_iban'));

        $released = app(PaymentRunService::class)->release($this->run->refresh(), $this->admin);
        $this->assertSame(PaymentRunStatus::Released, $released->status);
    }

    public function test_a_changed_invoice_iban_is_confirmed_at_the_run(): void {
        $this->incoming->forceFill(['creditor_iban' => self::OTHER_IBAN])->save();

        $holds = app(PaymentRunService::class)->holds($this->run);
        $this->assertSame(['iban_differs'], array_column($holds, 'hold'));
        try {
            app(PaymentRunService::class)->release($this->run->refresh(), $this->admin);
            $this->fail('Die Freigabe hätte an der abweichenden IBAN scheitern müssen.');
        } catch (RuntimeException $e) {
            $this->assertSame(__('sepa.error.position_held', ['number' => 'MP-4711', 'reason' => __('sepa.blocked.iban_differs')]), $e->getMessage());
        }

        $this->actingAs($this->admin)->get(route('finance.payment-runs.show', $this->run))->assertOk()
            ->assertSee(__('sepa.blocked.iban_differs'))->assertSee(__('sepa.action.confirm_iban'));
        $this->actingAs($this->admin)
            ->post(route('finance.payment-runs.proposals.confirm-iban', ['invoice' => $this->incoming]), ['token' => app(PaymentProposalService::class)->confirmationToken($this->incoming->refresh())])
            ->assertSessionHas('status', __('sepa.iban_confirmed'));

        $this->assertNotNull($this->incoming->refresh()->creditor_iban_confirmed_at);
        $this->assertSame(self::OTHER_IBAN, $this->run->items()->sole()->iban, 'Die Position zahlt auf die bestätigte IBAN.');
        $this->assertSame([], app(PaymentRunService::class)->holds($this->run));
    }

    public function test_a_stale_token_confirms_nothing_and_confirming_needs_the_release_right(): void {
        $token = app(PaymentProposalService::class)->confirmationToken($this->incoming);
        $this->codeArrives();

        $this->actingAs($this->admin)
            ->post(route('finance.payment-runs.proposals.confirm-iban', ['invoice' => $this->incoming]), ['token' => $token])
            ->assertSessionHas('error', __('sepa.error.confirmation_stale'));
        $this->assertNull($this->incoming->refresh()->girocode_confirmed_at);
        $this->assertCount(1, app(PaymentRunService::class)->holds($this->run));

        $this->actingAs($this->orgUser())
            ->post(route('finance.payment-runs.proposals.confirm-iban', ['invoice' => $this->incoming]), ['token' => app(PaymentProposalService::class)->confirmationToken($this->incoming)])
            ->assertForbidden();
    }

    public function test_a_girocode_after_release_stops_the_execution_until_confirmed(): void {
        $runs = app(PaymentRunService::class);
        $released = $runs->release($this->run, $this->admin);
        $this->codeArrives();

        $this->assertExecutionHeld($released, 'girocode_differs');
        $this->actingAs($this->admin)->get(route('finance.payment-runs.show', $released))->assertOk()
            ->assertSee(__('sepa.blocked.girocode_differs'))->assertSee(__('sepa.action.confirm_iban'));

        $this->actingAs($this->admin)
            ->post(route('finance.payment-runs.proposals.confirm-iban', ['invoice' => $this->incoming]), ['token' => app(PaymentProposalService::class)->confirmationToken($this->incoming->refresh())])
            ->assertSessionHas('status', __('sepa.iban_confirmed'));
        $this->assertSame([], $runs->currentHolds($released->refresh()));
        $this->assertSame(self::MASTER_IBAN, $released->items()->sole()->iban);
    }

    public function test_a_released_run_keeps_its_iban_and_a_change_stops_it(): void {
        $runs = app(PaymentRunService::class);
        $released = $runs->release($this->run, $this->admin);
        $this->incoming->forceFill(['creditor_iban' => self::OTHER_IBAN])->save();

        $this->assertExecutionHeld($released, 'iban_differs');
        // Bestätigt wird hier nicht: die Freigabe galt der alten IBAN.
        $this->actingAs($this->admin)->get(route('finance.payment-runs.show', $released))->assertOk()
            ->assertSee(__('sepa.blocked.iban_differs'))->assertDontSee(__('sepa.action.confirm_iban'));

        $this->actingAs($this->admin)
            ->post(route('finance.payment-runs.proposals.confirm-iban', ['invoice' => $this->incoming]), ['token' => app(PaymentProposalService::class)->confirmationToken($this->incoming->refresh())])
            ->assertSessionHas('status', __('sepa.iban_confirmed'));
        $this->assertSame(self::MASTER_IBAN, $released->items()->sole()->iban, 'Der freigegebene Lauf behält seine IBAN.');
        $this->assertExecutionHeld($released, 'iban_changed');
    }

    public function test_a_payment_booked_after_building_stops_release_and_execution(): void {
        $runs = app(PaymentRunService::class);
        $this->pay('50.00');
        $this->assertSame(['amount_changed'], array_column($runs->holds($this->run), 'hold'));
        try {
            $runs->release($this->run->refresh(), $this->admin);
            $this->fail('Die Freigabe hätte an der Teilzahlung scheitern müssen.');
        } catch (RuntimeException $e) {
            $this->assertSame(__('sepa.error.position_held', ['number' => 'MP-4711', 'reason' => __('sepa.blocked.amount_changed')]), $e->getMessage());
        }

        $this->pay('69.00');
        $this->assertSame(['already_paid'], array_column($runs->holds($this->run), 'hold'));
        $this->actingAs($this->admin)->get(route('finance.payment-runs.show', $this->run))->assertOk()
            ->assertSee(__('sepa.blocked.already_paid'))->assertDontSee(__('sepa.action.confirm_iban'));
    }

    public function test_a_payment_after_release_stops_the_execution(): void {
        $released = app(PaymentRunService::class)->release($this->run, $this->admin);
        $this->pay('119.00');

        $this->assertExecutionHeld($released, 'already_paid');
        $this->assertNull($released->refresh()->exported_at);
    }

    private function assertExecutionHeld(PaymentRun $run, string $hold): void {
        $runs = app(PaymentRunService::class);
        $this->assertSame([$hold], array_column($runs->currentHolds($run->refresh()), 'hold'));
        try {
            $runs->export($run, $this->admin);
            $this->fail('Die Ausführung hätte an „' . $hold . '“ scheitern müssen.');
        } catch (RuntimeException $e) {
            $this->assertSame(__('sepa.error.position_held_released', ['number' => 'MP-4711', 'reason' => __('sepa.blocked.' . $hold)]), $e->getMessage());
        }
    }

    /** Der Bankabgleich ordnet eine Abbuchung der Rechnung zu. */
    private function pay(string $amount): void {
        $transaction = BankTransaction::factory()->create([
            'organization_id' => $this->organization->id, 'bank_statement_id' => BankStatement::factory()->create(['organization_id' => $this->organization->id])->id,
            'booking_date' => CarbonImmutable::today()->toDateString(), 'amount' => $amount, 'direction' => 'debit', 'currency' => 'EUR',
        ]);
        app(ReconciliationService::class)->confirm($transaction, [['type' => IncomingEInvoice::class, 'id' => $this->incoming->id, 'amount' => (float) $amount]], $this->admin);
    }

    /** Der GiroCode meldet sich nach dem Zusammenstellen mit einer anderen IBAN. */
    private function codeArrives(): void {
        $payload = EpcQrBuilder::to('Malerbetrieb Pinsel', self::OTHER_IBAN)->amount('119.00')->remittance('MP-4711')->build();
        $this->incoming->forceFill(['girocode' => GiroCodeReader::evaluate([1 => [['type' => 'QR-Code', 'data' => $payload]]])])->save();
    }
}
