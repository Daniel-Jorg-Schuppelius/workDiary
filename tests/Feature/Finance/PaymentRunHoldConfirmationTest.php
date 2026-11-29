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
use App\Models\Finance\{BankAccount, PaymentRun};
use App\Models\Invoicing\IncomingEInvoice;
use App\Models\Platform\User;
use App\Models\Supplier\Supplier;
use App\Services\Billing\Sepa\{PaymentProposalService, PaymentRunService};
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

    public function test_a_released_run_lists_no_holds(): void {
        $released = app(PaymentRunService::class)->release($this->run, $this->admin);
        $this->codeArrives();

        $this->actingAs($this->admin)->get(route('finance.payment-runs.show', $released))->assertOk()
            ->assertDontSee(__('sepa.action.confirm_iban'));
    }

    /** Der GiroCode meldet sich nach dem Zusammenstellen mit einer anderen IBAN. */
    private function codeArrives(): void {
        $payload = EpcQrBuilder::to('Malerbetrieb Pinsel', self::OTHER_IBAN)->amount('119.00')->remittance('MP-4711')->build();
        $this->incoming->forceFill(['girocode' => GiroCodeReader::evaluate([1 => [['type' => 'QR-Code', 'data' => $payload]]])])->save();
    }
}
