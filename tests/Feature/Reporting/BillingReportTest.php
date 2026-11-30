<?php
/*
 * Created on   : Wed Jul 02 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : BillingReportTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace Tests\Feature\Reporting;

use App\Enums\Invoicing\{IncomingEInvoiceStatus, InvoiceStatus};
use App\Models\Customer\Customer;
use App\Models\Document\Document;
use App\Models\Invoicing\{IncomingEInvoice, Invoice};
use App\Models\Platform\User;
use App\Models\Project\Project;
use App\Models\Time\TimeEntry;
use App\Plugins\Lexoffice\Models\LexofficeVoucher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\{WithGlobalDateRange, WithOrganization};
use Tests\TestCase;

class BillingReportTest extends TestCase {
    use RefreshDatabase;
    use WithGlobalDateRange;
    use WithOrganization;

    private User $admin;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();

        $this->admin = User::factory()->admin()->create([
            'organization_id' => $this->organization->id,
        ]);
    }

    /**
     * @param  array<string, string>  $params
     * @return TestResponse<\Illuminate\Http\Response>
     */
    private function getWithRange(array $params = []): TestResponse {
        return $this->actingAs($this->admin)
            ->withSession($this->dateRangeSession(now()->subDays(30)->toDateString(), now()->toDateString()))
            ->get(route('reports.billing', $params));
    }

    public function test_route_renders_for_admin(): void {
        $this->getWithRange()->assertOk();
    }

    public function test_forbidden_for_non_admin(): void {
        $plain = User::factory()->user()->create(['organization_id' => $this->organization->id]);

        $this->actingAs($plain)
            ->withSession($this->dateRangeSession(now()->subDays(30)->toDateString(), now()->toDateString()))
            ->get(route('reports.billing'))
            ->assertForbidden();
    }

    public function test_accountant_can_view_report(): void {
        // MVP-460: timeEntry.viewAny öffnet den Report für die Buchhaltung.
        $accountant = User::factory()->buchhaltung()->create(['organization_id' => $this->organization->id]);

        $this->actingAs($accountant)
            ->withSession($this->dateRangeSession(now()->subDays(30)->toDateString(), now()->toDateString()))
            ->get(route('reports.billing'))
            ->assertOk();
    }

    public function test_customer_revenue_includes_lexoffice_voucher_mirror(): void {
        // Phase-54-Nachtrag: Bei externer Rechnungshoheit liegen die
        // Rechnungen nur im Buchhaltungsprogramm — der Beleg-Spiegel
        // (lexoffice_vouchers) liefert sie in den Umsatz je Kunde nach.
        $alpha = Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Alpha Lokal GmbH']);
        $beta = Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Beta Extern AG']);

        Invoice::create([
            'organization_id' => $this->organization->id,
            'customer_id' => $alpha->id,
            'number' => 'RE-1001',
            'status' => InvoiceStatus::Issued,
            'type' => Invoice::TYPE_INVOICE,
            'currency' => 'EUR',
            'tax_rate' => '19.00',
            'issued_on' => now()->subDays(10)->toDateString(),
            'total' => 1000,
            'created_by' => $this->admin->id,
        ]);

        $mkVoucher = function (Customer $customer, string $externalId, string $type, string $status, string $number, float $total): void {
            LexofficeVoucher::create([
                'organization_id' => $this->organization->id,
                'external_id' => $externalId,
                'customer_id' => $customer->id,
                'voucher_type' => $type,
                'voucher_status' => $status,
                'voucher_number' => $number,
                'voucher_date' => now()->subDays(5)->toDateString(),
                'total_amount' => $total,
                'currency' => 'EUR',
            ]);
        };

        $mkVoucher($beta, 'lx-1', 'invoice', 'open', 'LX-500', 500.0);
        $mkVoucher($beta, 'lx-2', 'creditnote', 'paid', 'LX-501', 100.0);
        $mkVoucher($beta, 'lx-3', 'invoice', 'draft', 'LX-502', 999.0);   // Entwurf zählt nicht
        $mkVoucher($alpha, 'lx-4', 'invoice', 'paid', 'RE-1001', 1000.0); // Duplikat der lokalen Rechnung

        $response = $this->getWithRange();
        $response->assertOk();

        $perCustomer = collect($response->viewData('perCustomer'))->keyBy(fn(array $r): string => (string) $r['customer']->name);
        // Alpha: nur die lokale Rechnung — der gespiegelte Beleg mit gleicher
        // Nummer wird übersprungen (keine Doppelzählung).
        $this->assertSame(1000.0, $perCustomer['Alpha Lokal GmbH']['total']);
        $this->assertSame(0.0, $perCustomer['Alpha Lokal GmbH']['external']);
        // Beta: 500 − 100 Gutschrift, Entwurf zählt nicht.
        $this->assertSame(400.0, $perCustomer['Beta Extern AG']['total']);
        $this->assertSame(400.0, $perCustomer['Beta Extern AG']['external']);

        // Chart-Serie enthält beide Kunden; Tabelle weist die externe Quelle aus.
        $labels = array_column($response->viewData('customerRevenueSeries'), 'x');
        $this->assertContains('Beta Extern AG', $labels);
        $response->assertSee(__('reporting.external_share'));
    }

    /** MVP-1115: Status, KPI und offene Posten zählen die gespiegelten Belege mit. */
    public function test_status_and_open_items_include_mirrored_invoices(): void {
        $customer = Customer::factory()->create(['organization_id' => $this->organization->id]);
        $voucher = fn (string $number, string $status, float $total, ?float $open, int $dueAgo, ?float $net = null) => LexofficeVoucher::create([
            'organization_id' => $this->organization->id,
            'external_id' => 'ext-' . $number,
            'customer_id' => $customer->id,
            'voucher_type' => 'invoice',
            'voucher_status' => $status,
            'voucher_number' => $number,
            'voucher_date' => now()->subDays(50)->toDateString(),
            'due_date' => now()->subDays($dueAgo)->toDateString(),
            'total_amount' => $total,
            'open_amount' => $open,
            'net_amount' => $net,
            'currency' => 'EUR',
        ]);
        $voucher('LX-1', 'open', 119.0, 119.0, 40, 100.0);
        $voucher('LX-2', 'open', 238.0, 38.0, 3);
        $voucher('LX-3', 'paid', 59.5, 0.0, 40, 50.0);

        $response = $this->actingAs($this->admin)
            ->withSession($this->dateRangeSession(now()->subDays(60)->toDateString(), now()->toDateString()))
            ->get(route('reports.billing'))
            ->assertOk()
            ->assertSee(__('reporting.external_share'));

        $status = $response->viewData('status');
        $this->assertSame(1, $status['issued']['count']);
        $this->assertSame(100.0, $status['issued']['subtotal']);
        $this->assertSame(119.0, $status['issued']['external']);
        $this->assertSame(1, $status['partially_paid']['count']);
        $this->assertSame(0.0, $status['partially_paid']['subtotal'], 'Ohne bekanntes Netto zählt der Beleg nur brutto.');
        $this->assertSame(59.5, $status['paid']['total']);

        $aging = $response->viewData('aging');
        $this->assertEqualsWithDelta(157.0, $aging['open_total'], 0.001);
        $this->assertEqualsWithDelta(157.0, $aging['external_total'], 0.001);
        $this->assertSame(1, $aging['buckets']['30_plus']['count']);
        $this->assertSame(1, $aging['buckets']['1_7']['count']);

        $this->actingAs($this->admin)
            ->withSession($this->dateRangeSession(now()->subDays(60)->toDateString(), now()->toDateString()))
            ->get(route('reports.billing', ['project' => \App\Support\Sqid::encode(Project::class, (int) Project::factory()->create(['organization_id' => $this->organization->id, 'customer_id' => $customer->id])->id)]))
            ->assertOk()
            ->assertViewHas('aging', fn (array $aging): bool => $aging['external_total'] === 0.0);
    }

    /** MVP-1117: Belege nicht verknüpfter Kontakte stehen als eigene Zeile unter den Top-Kunden. */
    public function test_unassigned_mirrored_invoices_get_their_own_row(): void {
        LexofficeVoucher::create([
            'organization_id' => $this->organization->id, 'external_id' => 'ext-fremd', 'contact_external_id' => 'contact-new',
            'voucher_type' => 'invoice', 'voucher_status' => 'open', 'voucher_number' => 'RE-77',
            'voucher_date' => now()->subDays(5)->toDateString(), 'total_amount' => 238.0, 'currency' => 'EUR',
        ]);

        $response = $this->getWithRange()->assertOk()->assertSee(__('reporting.unassigned_customer'));

        $this->assertSame(['count' => 1, 'total' => 238.0], $response->viewData('unassigned'));
        $this->assertSame([], $response->viewData('perCustomer'));
        $this->assertStringContainsString(__('reporting.unassigned_customer'), (string) $this->getWithRange(['export' => 'csv'])->getContent());
    }

    public function test_open_items_include_partially_paid_and_skip_non_receivables(): void {
        $customer = Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Teilzahler GmbH']);
        $other = Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Proforma AG']);
        $invoice = function (string $number, InvoiceStatus $status, string $type, float $total, string $dueOn, ?Customer $for = null) use ($customer): void {
            Invoice::create([
                'organization_id' => $this->organization->id,
                'customer_id' => ($for ?? $customer)->id,
                'number' => $number,
                'status' => $status,
                'type' => $type,
                'currency' => 'EUR',
                'tax_rate' => '19.00',
                'issued_on' => now()->subDays(45)->toDateString(),
                'due_on' => $dueOn,
                'total' => $total,
                'created_by' => $this->admin->id,
            ]);
        };
        $invoice('RE-2001', InvoiceStatus::Issued, Invoice::TYPE_INVOICE, 1000, now()->subDays(40)->toDateString());
        $invoice('RE-2002', InvoiceStatus::PartiallyPaid, Invoice::TYPE_INVOICE, 500, now()->addDays(5)->toDateString());
        $invoice('PF-2003', InvoiceStatus::Issued, Invoice::TYPE_PROFORMA, 300, now()->addDays(5)->toDateString(), $other);

        $response = $this->actingAs($this->admin)
            ->withSession($this->dateRangeSession(now()->subDays(60)->toDateString(), now()->toDateString()))
            ->get(route('reports.billing'))
            ->assertOk();

        $aging = $response->viewData('aging');
        $this->assertEqualsWithDelta(1500.0, $aging['open_total'], 0.001);
        $this->assertSame(1, $aging['buckets']['30_plus']['count']);
        $this->assertSame(1, $aging['buckets']['current']['count']);

        $perCustomer = collect($response->viewData('perCustomer'))->keyBy(fn(array $r): string => (string) $r['customer']->name);
        $this->assertSame(2, $perCustomer['Teilzahler GmbH']['count']);
    }

    public function test_unbilled_kpi_ignores_exported_entries(): void {
        // Regression MVP-460: exported=true (z. B. per Pivot gebündelte
        // Nicht-Primär-Einträge einer Rechnung) zählt nicht mehr als unbilled.
        $customer = Customer::factory()->create(['organization_id' => $this->organization->id]);
        $project = Project::factory()->create([
            'organization_id' => $this->organization->id,
            'customer_id' => $customer->id,
        ]);

        TimeEntry::factory()->create([
            'organization_id' => $this->organization->id,
            'project_id' => $project->id,
            'user_id' => $this->admin->id,
            'billable' => true,
            'exported' => false,
            'minutes' => 60,
            'date' => now()->subDays(5)->toDateString(),
        ]);
        TimeEntry::factory()->create([
            'organization_id' => $this->organization->id,
            'project_id' => $project->id,
            'user_id' => $this->admin->id,
            'billable' => true,
            'exported' => true,
            'minutes' => 45,
            'date' => now()->subDays(5)->toDateString(),
        ]);

        $response = $this->getWithRange();
        $response->assertOk();

        /** @var array{count:int, minutes:int, projected_revenue:float} $unbilled */
        $unbilled = $response->viewData('unbilled');
        $this->assertSame(1, $unbilled['count']);
        $this->assertSame(60, $unbilled['minutes']);
    }

    /** Eingangsrechnungen je Prüfstand: der Status ist ein Enum und wird über seinen Wert gruppiert. */
    public function test_incoming_einvoices_are_grouped_by_status(): void {
        $this->travelTo('2030-03-15 10:00:00');
        foreach ([IncomingEInvoiceStatus::Approved, IncomingEInvoiceStatus::Approved, IncomingEInvoiceStatus::Rejected] as $index => $status) {
            IncomingEInvoice::query()->create([
                'organization_id' => $this->organization->id,
                'document_id' => Document::factory()->create(['organization_id' => $this->organization->id])->id,
                'sha256' => hash('sha256', 'eingang-' . $index),
                'source' => 'upload',
                'received_at' => now()->subDay(),
                'status' => $status,
                'summary' => ['gross' => 119.0],
            ]);
        }

        $response = $this->getWithRange()->assertOk();

        $this->assertSame(
            ['approved' => ['count' => 2, 'gross' => 238.0], 'rejected' => ['count' => 1, 'gross' => 119.0]],
            $response->viewData('einvoicing')['incoming'],
        );
        $response->assertSee(__('values.approved'))->assertSee(__('values.rejected'));

        $csv = (string) $this->getWithRange(['export' => 'csv'])->assertOk()->getContent();
        $this->assertStringContainsString(__('reporting.csv.incoming_invoices') . ';approved;2', $csv);
    }

    public function test_csv_export_returns_csv_with_metadata(): void {
        $response = $this->getWithRange(['export' => 'csv']);
        $response->assertOk();
        $response->assertHeader('Content-Type', 'text/csv; charset=UTF-8');

        $content = (string) $response->getContent();
        $this->assertStringContainsString('#report:billing', $content);
        $this->assertStringContainsString('Bereich;Schlüssel;Anzahl', $content);
    }

    /** Der letzte Tag des Zeitraums zählt mit: offene Zeit und Rechnung vom 30.06. */
    public function test_last_day_of_the_range_counts(): void {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-07-15 10:00:00'));
        $customer = Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Grenztag GmbH']);
        $project = Project::factory()->create([
            'organization_id' => $this->organization->id,
            'customer_id' => $customer->id,
        ]);
        TimeEntry::factory()->create([
            'organization_id' => $this->organization->id,
            'project_id' => $project->id,
            'user_id' => $this->admin->id,
            'billable' => true,
            'exported' => false,
            'minutes' => 60,
            'date' => '2026-06-30',
        ]);
        Invoice::create([
            'organization_id' => $this->organization->id,
            'customer_id' => $customer->id,
            'number' => 'RE-3001',
            'status' => InvoiceStatus::Issued,
            'type' => Invoice::TYPE_INVOICE,
            'currency' => 'EUR',
            'tax_rate' => '19.00',
            'issued_on' => '2026-06-30',
            'due_on' => '2026-07-14',
            'total' => 119,
            'created_by' => $this->admin->id,
        ]);

        $response = $this->actingAs($this->admin)
            ->withSession($this->dateRangeSession('2026-06-01', '2026-06-30'))
            ->get(route('reports.billing'))
            ->assertOk();

        $this->assertSame(1, $response->viewData('unbilled')['count']);
        $perCustomer = collect($response->viewData('perCustomer'))->keyBy(fn (array $r): string => (string) $r['customer']->name);
        $this->assertSame(1, $perCustomer['Grenztag GmbH']['count']);
        $this->assertSame(1, $response->viewData('status')[InvoiceStatus::Issued->value]['count']);
    }

    /** MVP-1865: Entwürfe ohne Ausstellungsdatum zählen nach dem Anlagetag — auch am letzten Tag des Zeitraums. */
    public function test_draft_created_on_the_last_day_of_the_range_counts(): void {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-06-30 15:30:00'));
        $customer = Customer::factory()->create(['organization_id' => $this->organization->id]);
        Invoice::create([
            'organization_id' => $this->organization->id,
            'customer_id' => $customer->id,
            'number' => null,
            'status' => InvoiceStatus::Draft,
            'type' => Invoice::TYPE_INVOICE,
            'currency' => 'EUR',
            'tax_rate' => '19.00',
            'total' => 59.5,
            'created_by' => $this->admin->id,
        ]);
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-07-15 10:00:00'));

        $response = $this->actingAs($this->admin)
            ->withSession($this->dateRangeSession('2026-06-01', '2026-06-30'))
            ->get(route('reports.billing'))
            ->assertOk();

        $this->assertSame(1, $response->viewData('status')[InvoiceStatus::Draft->value]['count']);
    }
}
