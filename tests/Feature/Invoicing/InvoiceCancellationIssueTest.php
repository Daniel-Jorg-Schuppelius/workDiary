<?php
/*
 * Created on   : Fri Jan 01 2027
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : InvoiceCancellationIssueTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Invoicing;

use App\Enums\Invoicing\InvoiceStatus;
use App\Mail\InvoiceMail;
use App\Models\Customer\Customer;
use App\Models\Invoicing\{Invoice, InvoiceMailTemplate};
use App\Models\Platform\{Organization, User};
use App\Services\Invoicing\{InvoiceGenerator, InvoiceIssueService};
use App\Services\Numbering\NumberSequenceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Storno und Korrekturrechnung verlassen den Entwurf auf einem festen Weg:
 * Der Stornobeleg ist ausgestellt, sobald die Rechnung storniert ist — ein
 * Entwurf daneben wäre löschbar, und die stornierte Rechnung stünde ohne
 * Gegenbeleg da. Die Korrekturrechnung bleibt Entwurf, bis sie ausgestellt
 * oder versendet wird; der Versand stellt sie aus wie eine Rechnung.
 */
final class InvoiceCancellationIssueTest extends TestCase {
    use RefreshDatabase;

    private static int $invoiceNo = 0;

    private Organization $org;

    private User $admin;

    private Customer $customer;

    protected function setUp(): void {
        parent::setUp();
        $this->org = Organization::factory()->create();
        app()->instance('currentOrganization', $this->org);
        $this->admin = User::factory()->admin()->create(['organization_id' => $this->org->id]);
        $this->customer = Customer::factory()->create(['organization_id' => $this->org->id, 'name' => 'Tischlerei Beispiel', 'country' => 'DE', 'currency' => 'EUR']);
    }

    /** @param array<string, mixed> $overrides */
    private function document(array $overrides = [], string $quantity = '2'): Invoice {
        $invoice = Invoice::query()->create($overrides + [
            'organization_id' => $this->org->id,
            'customer_id' => $this->customer->id,
            'number' => 'R2031-' . str_pad((string) ++self::$invoiceNo, 4, '0', STR_PAD_LEFT),
            'status' => InvoiceStatus::Draft,
            'type' => Invoice::TYPE_INVOICE,
            'currency' => 'EUR',
            'tax_rate' => '19.00',
            'created_by' => $this->admin->id,
        ]);
        $invoice->items()->create(['organization_id' => $this->org->id, 'description' => 'Montage', 'quantity' => $quantity, 'unit' => 'h', 'unit_price' => '100.00', 'position' => 1]);
        $invoice->load('items');
        $invoice->recalculate();
        $invoice->save();

        return $invoice->refresh();
    }

    private function issued(): Invoice {
        return app(InvoiceIssueService::class)->issue($this->document())->refresh();
    }

    private function creditNoteDraft(): Invoice {
        $paid = $this->issued();
        $paid->update(['status' => InvoiceStatus::Paid, 'paid_on' => now()->toDateString()]);

        return app(InvoiceGenerator::class)->creditNoteFor($paid->refresh(), $this->admin->id);
    }

    private function template(): InvoiceMailTemplate {
        return InvoiceMailTemplate::create([
            'organization_id' => null,
            'name' => 'Test',
            'is_default' => true,
            'subject' => '{{document_label}} {{invoice_number}}',
            'body_html' => '<p>{{custom_text}}</p>',
            'body_text' => '{{custom_text}}',
        ]);
    }

    private function requireApproval(): void {
        $this->org->update(['settings' => ['invoicing' => ['require_approval' => '1']]]);
    }

    public function test_cancelling_an_issued_invoice_issues_the_cancellation_document_in_the_same_step(): void {
        $invoice = $this->issued();

        $response = $this->actingAs($this->admin)->post(route('invoices.cancel', $invoice), ['reason' => 'Falscher Empfänger']);

        $cancellation = Invoice::query()->where('parent_invoice_id', $invoice->id)->sole();
        $response->assertRedirect(route('invoices.show', $cancellation))
            ->assertSessionHas('status', __('invoicing.cancellation.issued', ['number' => $cancellation->number]));
        $this->assertSame([Invoice::TYPE_CANCELLATION, InvoiceStatus::Issued], [$cancellation->type, $cancellation->status]);
        $this->assertFalse(NumberSequenceService::isDraft($cancellation->number));
        $this->assertNotNull($cancellation->issued_on);
        $this->assertNotNull($cancellation->party_snapshot, 'Ausgestellt über den regulären Weg: Empfänger eingefroren.');
        $this->assertSame('-238.00', $cancellation->total?->getAmount());
        $this->assertSame(InvoiceStatus::Cancelled, $invoice->refresh()->status);

        $this->actingAs($this->admin)->delete(route('invoices.destroy', $cancellation))->assertForbidden();
        $this->assertNotNull(Invoice::query()->find($cancellation->id));
    }

    /** Die Freigabe galt der Rechnung; ihr Storno hängt nicht an einer zweiten. */
    public function test_the_approval_requirement_does_not_hold_back_a_cancellation(): void {
        $invoice = $this->issued();
        $this->requireApproval();

        $this->actingAs($this->admin)->post(route('invoices.cancel', $invoice))->assertSessionMissing('error');

        $this->assertSame(InvoiceStatus::Issued, Invoice::query()->where('parent_invoice_id', $invoice->id)->sole()->status);
        $this->assertSame(InvoiceStatus::Cancelled, $invoice->refresh()->status);
    }

    /** Altbestand: Ein Storno-Entwurf gehört zu einer schon stornierten Rechnung — nur ausstellen bleibt. */
    public function test_a_legacy_cancellation_draft_can_only_be_issued(): void {
        $this->requireApproval();
        $original = $this->issued();
        $original->update(['status' => InvoiceStatus::Cancelled, 'cancelled_at' => now()]);
        $legacy = $this->document(['number' => 'S2031-0001', 'type' => Invoice::TYPE_CANCELLATION, 'parent_invoice_id' => $original->id], '-2');
        $item = $legacy->items()->sole();

        $this->actingAs($this->admin);
        $this->delete(route('invoices.destroy', $legacy))->assertForbidden();
        $this->post(route('invoices.cancel', $legacy))->assertForbidden();
        $this->put(route('invoices.items.update', [$legacy, $item]), ['description' => 'Montage', 'quantity' => '1', 'unit' => 'h', 'unit_price' => '100.00'])->assertForbidden();
        $this->assertSame(InvoiceStatus::Draft, $legacy->refresh()->status);
        $this->assertSame('-238.00', $legacy->total?->getAmount());

        $this->post(route('invoices.issue', $legacy))->assertSessionMissing('error');

        $this->assertSame(InvoiceStatus::Issued, $legacy->refresh()->status);
    }

    public function test_a_credit_note_stays_a_draft_until_it_is_sent_and_the_dispatch_issues_it(): void {
        Mail::fake();
        $template = $this->template();
        $credit = $this->creditNoteDraft();
        $this->assertSame([Invoice::TYPE_CREDIT_NOTE, InvoiceStatus::Draft], [$credit->type, $credit->status]);

        $this->actingAs($this->admin)
            ->post(route('invoices.send', $credit), ['template_id' => $template->id, 'to' => ['kunde@example.test']])
            ->assertSessionMissing('error')
            ->assertRedirect(route('invoices.show', $credit));

        Mail::assertQueued(InvoiceMail::class);
        $credit->refresh();
        $this->assertSame(InvoiceStatus::Issued, $credit->status);
        $this->assertNotNull($credit->issued_on);
        $this->assertNotNull($credit->party_snapshot);
        $this->assertSame(1, (int) $credit->sent_count);
    }

    public function test_an_unapproved_credit_note_draft_is_not_sent_while_approval_is_required(): void {
        Mail::fake();
        $template = $this->template();
        $credit = $this->creditNoteDraft();
        $this->requireApproval();

        $this->actingAs($this->admin)->from(route('invoices.show', $credit))
            ->post(route('invoices.send', $credit), ['template_id' => $template->id, 'to' => ['kunde@example.test']])
            ->assertRedirect(route('invoices.show', $credit))
            ->assertSessionHas('error', __('Die Rechnung braucht vor der Ausstellung eine Freigabe.'));

        Mail::assertNothingQueued();
        $credit->refresh();
        $this->assertSame(InvoiceStatus::Draft, $credit->status);
        $this->assertNull($credit->sent_at);
    }
}
