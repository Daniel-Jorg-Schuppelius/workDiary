<?php
/*
 * Created on   : Sun Nov 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MirroredInvoicesTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Finance;

use App\Models\Customer\Customer;
use App\Models\Finance\AccountingVoucher;
use App\Models\Integration\ExternalReference;
use App\Plugins\Easybill\EasybillPlugin;
use App\Plugins\Easybill\Services\EasybillExternalInvoiceProvider;
use App\Plugins\OrgaMax\OrgaMaxPlugin;
use App\Plugins\OrgaMax\Services\OrgaMaxExternalInvoiceProvider;
use App\Plugins\SevDesk\Services\SevDeskExternalInvoiceProvider;
use App\Plugins\SevDesk\SevDeskPlugin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Auswahlliste und Empfängerprüfung der Fakturaprogramme, die über den
 * Belegspiegel `accounting_vouchers` lesen (easybill, sevDesk, orgaMAX).
 */
final class MirroredInvoicesTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private Customer $customer;

    private Customer $other;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        $this->customer = Customer::factory()->create(['organization_id' => $this->organization->id]);
        $this->other = Customer::factory()->create(['organization_id' => $this->organization->id]);
    }

    /** @param array<string, mixed> $attributes */
    private function voucher(string $pluginId, string $externalId, array $attributes = []): AccountingVoucher {
        return AccountingVoucher::query()->create($attributes + [
            'organization_id' => $this->organization->id,
            'plugin_id' => $pluginId,
            'external_id' => $externalId,
            'customer_id' => $this->customer->id,
            'direction' => 'outgoing',
            'document_kind' => 'invoice',
            'voucher_type' => 'invoice',
            'voucher_state' => 'open',
            'voucher_number' => 'RE-' . $externalId,
            'voucher_date' => '2026-10-01',
            'currency' => 'EUR',
            'synced_at' => now(),
        ]);
    }

    public function test_orgamax_names_the_customer_the_mirror_knows(): void {
        $this->voucher(OrgaMaxPlugin::ID, '74', ['contact_external_id' => '5']);
        $provider = app(OrgaMaxExternalInvoiceProvider::class);

        $this->assertSame((int) $this->customer->id, $provider->mirroredCustomerId($this->organization->id, '74'));
        $this->assertNull($provider->mirroredCustomerId($this->organization->id, '75'));
    }

    public function test_orgamax_resolves_a_customer_mapped_after_the_pull(): void {
        $this->voucher(OrgaMaxPlugin::ID, '74', ['customer_id' => null, 'contact_external_id' => '8']);
        $this->voucher(OrgaMaxPlugin::ID, '76', ['customer_id' => null, 'contact_external_id' => '9']);
        $provider = app(OrgaMaxExternalInvoiceProvider::class);

        $this->assertNull($provider->mirroredCustomerId($this->organization->id, '74'));

        ExternalReference::link($this->organization->id, OrgaMaxPlugin::ID, 'customer', $this->other, '8');

        $this->assertSame((int) $this->other->id, $provider->mirroredCustomerId($this->organization->id, '74'));
        $this->assertNull($provider->mirroredCustomerId($this->organization->id, '76'));
    }

    public function test_orgamax_ignores_expenses_and_other_programs(): void {
        // Ausgaben teilen den Nummernkreis nicht mit Kunden: eine Lieferanten-ID darf keinen Kunden ergeben.
        $this->voucher(OrgaMaxPlugin::ID, 'expense:5', ['customer_id' => null, 'contact_external_id' => '8', 'direction' => 'incoming', 'document_kind' => 'expense']);
        $this->voucher(EasybillPlugin::ID, '74', ['customer_id' => $this->other->id]);
        ExternalReference::link($this->organization->id, OrgaMaxPlugin::ID, 'customer', $this->other, '8');
        $provider = app(OrgaMaxExternalInvoiceProvider::class);

        $this->assertNull($provider->mirroredCustomerId($this->organization->id, 'expense:5'));
        $this->assertNull($provider->mirroredCustomerId($this->organization->id, '74'));
    }

    public function test_orgamax_offers_the_issued_invoices_of_the_customer(): void {
        $this->voucher(OrgaMaxPlugin::ID, '74', ['voucher_date' => '2026-10-01']);
        $this->voucher(OrgaMaxPlugin::ID, '80', ['voucher_date' => '2026-11-01']);
        $this->voucher(OrgaMaxPlugin::ID, '81', ['voucher_state' => 'draft']);
        $this->voucher(OrgaMaxPlugin::ID, '82', ['voucher_state' => 'cancelled']);
        $this->voucher(OrgaMaxPlugin::ID, '83', ['customer_id' => $this->other->id]);
        $this->voucher(OrgaMaxPlugin::ID, '84', ['direction' => 'neutral', 'document_kind' => 'recurring_template', 'voucher_state' => 'draft']);
        $this->voucher(SevDeskPlugin::ID, 'invoice:90');

        $candidates = app(OrgaMaxExternalInvoiceProvider::class)->candidates($this->organization->id, (int) $this->customer->id);

        $this->assertSame([
            ['external_id' => '80', 'number' => 'RE-80', 'date' => '2026-11-01'],
            ['external_id' => '74', 'number' => 'RE-74', 'date' => '2026-10-01'],
        ], $candidates);
    }

    public function test_sevdesk_lists_and_checks_invoices_without_the_mirror_prefix(): void {
        $this->voucher(SevDeskPlugin::ID, 'invoice:77');
        $this->voucher(SevDeskPlugin::ID, 'creditnote:78');
        $this->voucher(SevDeskPlugin::ID, 'invoice:79', ['voucher_state' => 'draft']);
        $provider = app(SevDeskExternalInvoiceProvider::class);

        $this->assertSame(
            [['external_id' => '77', 'number' => 'RE-invoice:77', 'date' => '2026-10-01']],
            $provider->candidates($this->organization->id, (int) $this->customer->id),
        );
        $this->assertSame((int) $this->customer->id, $provider->mirroredCustomerId($this->organization->id, '77'));
        $this->assertNull($provider->mirroredCustomerId($this->organization->id, '78'));
    }

    public function test_easybill_lists_invoices_only_and_checks_by_document_id(): void {
        $this->voucher(EasybillPlugin::ID, '901');
        $this->voucher(EasybillPlugin::ID, '902', ['document_kind' => 'credit_note']);
        $this->voucher(EasybillPlugin::ID, '903', ['customer_id' => $this->other->id]);
        $provider = app(EasybillExternalInvoiceProvider::class);

        $this->assertSame(
            [['external_id' => '901', 'number' => 'RE-901', 'date' => '2026-10-01']],
            $provider->candidates($this->organization->id, (int) $this->customer->id),
        );
        $this->assertSame((int) $this->other->id, $provider->mirroredCustomerId($this->organization->id, '903'));
        $this->assertNull($provider->mirroredCustomerId($this->organization->id, '999'));
    }
}
