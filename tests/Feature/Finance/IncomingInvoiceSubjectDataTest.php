<?php
/*
 * Created on   : Sun Nov 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : IncomingInvoiceSubjectDataTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Finance;

use App\Enums\Document\DocumentType;
use App\Enums\Invoicing\IncomingEInvoiceStatus;
use App\Models\Customer\Customer;
use App\Models\Document\Document;
use App\Models\Invoicing\IncomingEInvoice;
use App\Models\Supplier\Supplier;
use App\Services\Privacy\SubjectData\{CustomerDocumentsSection, SupplierDocumentsSection};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/** Auskunft nach Art. 15: Belege des Rechnungseingangs stehen bei der Partei, der sie zugeordnet sind. */
final class IncomingInvoiceSubjectDataTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
    }

    public function test_the_supplier_overview_lists_assigned_incoming_documents_without_the_mail_text(): void {
        $supplier = Supplier::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Erika Beispiel']);
        $other = Supplier::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Anderer Betrieb']);
        $this->incoming(['supplier_id' => $supplier->id, 'invoice_number' => 'EB-1', 'received_at' => '2026-03-02 08:00:00', 'sender_email' => 'erika@example.org', 'mail_body' => 'Vertraulicher Begleittext']);
        $this->incoming(['supplier_id' => $supplier->id, 'invoice_number' => 'EB-2', 'received_at' => '2026-05-04 08:00:00']);
        $this->incoming(['supplier_id' => $other->id, 'invoice_number' => 'AB-9', 'sender_email' => 'fremd@example.org']);
        $this->incoming(['invoice_number' => 'OHNE-1']);

        $built = (new SupplierDocumentsSection)->build($supplier);
        $family = collect($built['families'])->firstWhere('table', 'incoming_einvoices');

        $this->assertNotNull($family);
        $this->assertSame(__('Rechnungseingang'), $family['label']);
        $this->assertSame(2, $family['count']);
        $this->assertSame('2026-03-02', $family['from']);
        $this->assertSame('2026-05-04', $family['to']);
        $this->assertSame([__('dsar.export.incoming_mail_texts') => 1], $family['details']);
        $rows = array_map(static fn (array $row): array => array_combine(array_keys($family['columns']), $row), $family['rows']);
        $this->assertSame(['EB-1', 'EB-2'], array_column($rows, 'invoice_number'));
        $this->assertSame('erika@example.org', $rows[0]['sender_email']);
        $this->assertSame(IncomingEInvoiceStatus::Received->label(), $rows[0]['status']);
        $this->assertStringContainsString('119', (string) $rows[0]['amount_gross']);
        $encoded = (string) json_encode($built);
        $this->assertStringNotContainsString('Vertraulicher Begleittext', $encoded);
        $this->assertStringNotContainsString('fremd@example.org', $encoded);
    }

    public function test_without_a_stored_mail_text_the_family_names_no_detail(): void {
        $supplier = Supplier::factory()->create(['organization_id' => $this->organization->id]);
        $this->incoming(['supplier_id' => $supplier->id]);

        $family = collect((new SupplierDocumentsSection)->build($supplier)['families'])->firstWhere('table', 'incoming_einvoices');

        $this->assertSame(1, $family['count']);
        $this->assertArrayNotHasKey('details', $family);
    }

    public function test_the_customer_overview_lists_documents_assigned_to_the_customer(): void {
        $customer = Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Erika Beispiel']);
        $supplier = Supplier::factory()->create(['organization_id' => $this->organization->id]);
        $this->incoming(['customer_id' => $customer->id, 'invoice_number' => 'GS-7']);
        $this->incoming(['supplier_id' => $supplier->id, 'invoice_number' => 'LF-3']);

        $family = collect((new CustomerDocumentsSection)->build($customer)['families'])->firstWhere('table', 'incoming_einvoices');

        $this->assertSame(1, $family['count']);
        $this->assertSame(['GS-7'], array_column($family['rows'], array_search('invoice_number', array_keys($family['columns']), true)));
    }

    /** @param  array<string, mixed>  $attributes */
    private function incoming(array $attributes): IncomingEInvoice {
        $document = Document::factory()->create(['organization_id' => $this->organization->id, 'document_type' => DocumentType::Invoice]);
        $incoming = IncomingEInvoice::query()->create([
            'organization_id' => $this->organization->id, 'document_id' => $document->id, 'sha256' => hash('sha256', uniqid('inv', true)),
            'source' => 'mail', 'received_at' => now(), 'status' => IncomingEInvoiceStatus::Received,
            'invoice_number' => 'RE-' . uniqid(), 'seller_name' => 'Irgendwer', 'currency' => 'EUR', 'amount_gross' => '119.00',
            'summary' => [],
        ]);
        $incoming->forceFill($attributes)->save();

        return $incoming;
    }
}
