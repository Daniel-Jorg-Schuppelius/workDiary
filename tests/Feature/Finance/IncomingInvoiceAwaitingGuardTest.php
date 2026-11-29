<?php
/*
 * Created on   : Sun Nov 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : IncomingInvoiceAwaitingGuardTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Finance;

use App\Enums\Document\DocumentType;
use App\Enums\Invoicing\{IncomingEInvoiceStatus, IncomingInvoiceMatchKind, IncomingInvoiceRecognition};
use App\Models\Customer\Customer;
use App\Models\Document\{Document, DocumentVersion};
use App\Models\Invoicing\IncomingEInvoice;
use App\Models\Platform\User;
use App\Models\Supplier\Supplier;
use App\Services\Invoicing\EInvoice\{IncomingEInvoiceService, IncomingInvoiceMatcher};
use App\Services\Invoicing\WorkQueue\IncomingInvoiceWorkItemSource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Storage};
use RuntimeException;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Wartende Belege (MVP-1810) nach dem Vollscan 2026-11-29: anhängen nur ohne
 * Widerspruch der Partei, Entscheidung und Handzuordnung beenden das Warten,
 * doppeltes Anhängen entsteht nicht, lange Wartende stehen im Arbeitsvorrat.
 */
final class IncomingInvoiceAwaitingGuardTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $admin;

    private Supplier $supplier;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        $this->admin = User::factory()->admin()->create(['organization_id' => $this->organization->id]);
        $this->supplier = Supplier::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Pinsel GmbH', 'company' => 'Pinsel GmbH']);
        $this->actingAs($this->admin);
    }

    public function test_a_waiting_document_of_another_supplier_keeps_waiting(): void {
        $other = Supplier::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Farben AG', 'company' => 'Farben AG']);
        $reminder = $this->waiting('RE-500', ['supplier_id' => $other->id]);
        $invoice = $this->incoming(['invoice_number' => 'RE-500', 'supplier_id' => $this->supplier->id]);

        $this->assertSame(0, $this->service()->attachAwaiting($invoice));

        $this->assertNotNull($reminder->refresh()->awaited_invoice_number_key);
        $this->assertSame($other->id, $reminder->supplier_id);
        $this->assertSame(0, $invoice->attachments()->count());
    }

    public function test_a_waiting_document_of_another_customer_keeps_waiting(): void {
        $first = Customer::factory()->create(['organization_id' => $this->organization->id]);
        $second = Customer::factory()->create(['organization_id' => $this->organization->id]);
        $reminder = $this->waiting('RE-501', ['customer_id' => $first->id]);
        $invoice = $this->incoming(['invoice_number' => 'RE-501', 'customer_id' => $second->id]);

        $this->assertSame(0, $this->service()->attachAwaiting($invoice));

        $this->assertDatabaseHas('incoming_einvoices', ['id' => $reminder->id, 'customer_id' => $first->id]);
        $this->assertSame(0, $invoice->attachments()->count());
    }

    public function test_a_waiting_document_with_another_vat_id_keeps_waiting(): void {
        $reminder = $this->waiting('RE-502', ['seller_vat_id' => 'DE111111111']);
        $invoice = $this->incoming(['invoice_number' => 'RE-502', 'seller_vat_id' => 'DE222222222']);

        $this->assertSame(0, $this->service()->attachAwaiting($invoice));

        $this->assertDatabaseHas('incoming_einvoices', ['id' => $reminder->id]);
        $this->assertSame(0, $invoice->attachments()->count());
    }

    public function test_the_same_supplier_and_the_same_vat_id_in_another_spelling_attach(): void {
        $reminder = $this->waiting('RE-503', ['supplier_id' => $this->supplier->id, 'seller_vat_id' => 'de 111 111 111']);
        $invoice = $this->incoming(['invoice_number' => 'RE-503', 'supplier_id' => $this->supplier->id, 'seller_vat_id' => 'DE111111111']);

        $this->assertSame(1, $this->service()->attachAwaiting($invoice));

        $this->assertDatabaseMissing('incoming_einvoices', ['id' => $reminder->id]);
        $this->assertSame(1, $invoice->attachments()->count());
    }

    public function test_a_party_named_on_one_side_only_does_not_contradict(): void {
        $reminder = $this->waiting('RE-504');
        $invoice = $this->incoming(['invoice_number' => 'RE-504', 'supplier_id' => $this->supplier->id, 'seller_vat_id' => 'DE111111111']);

        $this->assertSame(1, $this->service()->attachAwaiting($invoice));

        $this->assertDatabaseMissing('incoming_einvoices', ['id' => $reminder->id]);
        $this->assertSame(1, $invoice->attachments()->count());
    }

    public function test_a_decision_ends_the_waiting_but_a_question_keeps_it(): void {
        $reminder = $this->waiting('RE-510');

        $this->service()->decide($reminder, IncomingEInvoiceStatus::Question, $this->admin, 'Welche Rechnung?');
        $this->assertSame('RE-510', $reminder->refresh()->awaited_invoice_number);
        $this->assertNotNull($reminder->awaited_invoice_number_key);

        $this->service()->decide($reminder, IncomingEInvoiceStatus::Rejected, $this->admin);
        $reminder->refresh();
        $this->assertSame(IncomingEInvoiceStatus::Rejected, $reminder->status);
        $this->assertNull($reminder->awaited_invoice_number);
        $this->assertNull($reminder->awaited_invoice_number_key);
    }

    public function test_only_a_manual_assignment_ends_the_waiting(): void {
        $matcher = app(IncomingInvoiceMatcher::class);
        $automatic = $this->waiting('RE-520');
        $manual = $this->waiting('RE-521');

        $matcher->assign($automatic, $this->supplier, IncomingInvoiceMatchKind::VatId, null);
        $matcher->assign($manual, $this->supplier, IncomingInvoiceMatchKind::Manual, $this->admin);

        $automatic->refresh();
        $this->assertSame($this->supplier->id, $automatic->supplier_id);
        $this->assertSame('RE-520', $automatic->awaited_invoice_number);
        $this->assertNotNull($automatic->awaited_invoice_number_key);
        $manual->refresh();
        $this->assertSame($this->supplier->id, $manual->supplier_id);
        $this->assertNull($manual->awaited_invoice_number);
        $this->assertNull($manual->awaited_invoice_number_key);
    }

    public function test_attaching_twice_stores_the_original_only_once(): void {
        $invoice = $this->incoming(['invoice_number' => 'RE-530', 'supplier_id' => $this->supplier->id]);
        $reminder = $this->withOriginal($this->incoming(['invoice_number' => null]), 'Mahnung');
        // Zweiter Klick: dasselbe Modell, im Speicher noch offen.
        $stale = IncomingEInvoice::query()->with('document.currentVersion')->findOrFail($reminder->id);

        $this->service()->attachToInvoice($reminder, $invoice, $this->admin);

        $attachment = $invoice->attachments()->sole();
        $this->assertSame('mahnung.pdf', $attachment->original_name);
        $this->assertDatabaseMissing('incoming_einvoices', ['id' => $reminder->id]);

        foreach ([$reminder, $stale] as $again) {
            try {
                $this->service()->attachToInvoice($again, $invoice, $this->admin);
                $this->fail('Ein verworfener Beleg darf sich nicht noch einmal anhängen lassen.');
            } catch (RuntimeException) {
                // erwartet: nicht mehr offen, Original fort oder Satz nicht mehr vorhanden
            }
        }

        $this->assertSame(1, $invoice->attachments()->count());
        $this->assertSame(1, DB::table('audit_logs')->where('event', 'incoming_einvoice.document_attached')->where('auditable_id', $invoice->id)->count());
    }

    public function test_a_document_waiting_for_long_appears_in_the_work_queue(): void {
        $source = app(IncomingInvoiceWorkItemSource::class);
        $old = $this->waiting('RE-540');
        $this->waiting('RE-541');

        $this->assertNotContains('incoming_invoice:waiting', $this->itemKeys($source));

        DB::table('incoming_einvoices')->where('id', $old->id)->update(['updated_at' => now()->subDays(IncomingInvoiceWorkItemSource::WAITING_DAYS + 1)]);

        $items = collect($source->items($this->admin, $this->organization))->keyBy('key');
        $this->assertTrue($items->has('incoming_invoice:waiting'));
        $this->assertSame(1, $items['incoming_invoice:waiting']->count);
        $this->assertSame(route('finance.incoming-invoices.index', ['tab' => 'waiting']), $items['incoming_invoice:waiting']->url);
        $this->assertSame(__('work-queue.item.incoming_invoice.waiting'), $items['incoming_invoice:waiting']->title);
        $this->assertNotSame('work-queue.item.incoming_invoice.waiting', $items['incoming_invoice:waiting']->title);
    }

    /** @return list<string> */
    private function itemKeys(IncomingInvoiceWorkItemSource $source): array {
        return collect($source->items($this->admin, $this->organization))->pluck('key')->values()->all();
    }

    private function service(): IncomingEInvoiceService {
        return app(IncomingEInvoiceService::class);
    }

    /**
     * Beleg mit Original, der auf die Rechnung dieser Nummer wartet.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function waiting(string $number, array $attributes = []): IncomingEInvoice {
        $incoming = $this->withOriginal($this->incoming(['invoice_number' => null, ...$attributes]), 'Mahnung');
        $this->service()->awaitInvoice($incoming, $number, $this->admin);

        return $incoming->refresh();
    }

    private function withOriginal(IncomingEInvoice $incoming, string $contents): IncomingEInvoice {
        $path = 'documents/test/' . uniqid('doc', true) . '.pdf';
        Storage::disk('local')->put($path, $contents);
        $version = DocumentVersion::factory()->create(['document_id' => $incoming->document_id, 'path' => $path, 'original_name' => 'mahnung.pdf', 'mime' => 'application/pdf', 'uploaded_by_user_id' => $this->admin->id]);
        $incoming->document->forceFill(['current_version_id' => $version->id])->save();

        return $incoming->refresh();
    }

    /** @param  array<string, mixed>  $attributes */
    private function incoming(array $attributes = []): IncomingEInvoice {
        $document = Document::factory()->create(['organization_id' => $this->organization->id, 'document_type' => DocumentType::Invoice, 'created_by_user_id' => $this->admin->id]);

        return IncomingEInvoice::query()->create([
            'organization_id' => $this->organization->id, 'document_id' => $document->id, 'sha256' => hash('sha256', uniqid('inv', true)),
            'source' => 'mail', 'received_at' => now(), 'status' => IncomingEInvoiceStatus::Received,
            'recognition' => IncomingInvoiceRecognition::Extracted,
            'invoice_number' => 'RE-' . uniqid(), 'seller_name' => 'Irgendwer', 'currency' => 'EUR', 'amount_gross' => '119.00',
            'summary' => [],
            ...$attributes,
        ]);
    }
}
