<?php
/*
 * Created on   : Wed Nov 11 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : TaxCaseNoteAlignmentTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Invoicing;

use App\Enums\Invoicing\{InvoiceStatus, TaxCaseAlignment};
use App\Models\Customer\Customer;
use App\Models\Invoicing\Invoice;
use App\Models\Platform\User;
use App\Services\Invoicing\{InvoiceIssueException, InvoiceIssueService};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * MVP-1623: Wechselt der Steuerfall eines Entwurfs, zieht der Abgleich den
 * Hinweistext des TaxResolvers mit — solange er unverändert dasteht. Einen
 * von Hand geänderten Text überschreibt er nicht, sondern meldet ihn.
 */
final class TaxCaseNoteAlignmentTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $admin;

    private Customer $customer;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        $this->admin = $this->orgAdmin();
        $this->customer = Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Bauträger Beispiel', 'currency' => 'EUR', 'country' => 'DE', 'vat_id' => null]);
    }

    public function test_untouched_reverse_charge_note_leaves_with_the_reverse_charge(): void {
        $this->customer->update(['is_reverse_charge_recipient' => true]);
        $invoice = $this->draft();
        $domestic = (string) config('taxation.notes.reverse_charge_domestic');
        $this->assertSame($domestic, $invoice->notes);
        $invoice->update(['notes' => "Bauvorhaben Musterweg 5\n" . $domestic . "\nVielen Dank für den Auftrag."]);

        $this->customer->update(['is_reverse_charge_recipient' => false]);
        $this->addItem($invoice)->assertSessionMissing('warning');

        $invoice->refresh();
        $this->assertFalse($invoice->is_reverse_charge);
        $this->assertSame("Bauvorhaben Musterweg 5\nVielen Dank für den Auftrag.", $invoice->notes);
    }

    public function test_untouched_note_is_replaced_by_the_note_of_the_new_case(): void {
        $this->customer->update(['country' => 'AT', 'vat_id' => 'ATU12345675']);
        $invoice = $this->draft();
        $this->assertSame((string) config('taxation.notes.reverse_charge'), $invoice->notes);
        $invoice->update(['notes' => "Projekt Lager Linz\n" . config('taxation.notes.reverse_charge')]);

        // Der Kunde zieht ins Drittland: aus Reverse Charge wird die Ausfuhr.
        $this->customer->update(['country' => 'CH', 'vat_id' => null]);
        $this->addItem($invoice);
        $invoice->refresh();
        $this->assertFalse($invoice->is_reverse_charge);
        $this->assertSame("Projekt Lager Linz\n" . config('taxation.notes.export'), $invoice->notes);
    }

    public function test_standard_draft_gets_the_note_when_reverse_charge_starts(): void {
        $invoice = $this->draft();
        $this->assertNull($invoice->notes);

        $this->customer->update(['is_reverse_charge_recipient' => true]);
        $this->addItem($invoice);

        $invoice->refresh();
        $this->assertTrue($invoice->is_reverse_charge);
        $this->assertSame((string) config('taxation.notes.reverse_charge_domestic'), $invoice->notes);
    }

    public function test_hand_edited_note_is_kept_and_the_user_is_told(): void {
        $this->customer->update(['is_reverse_charge_recipient' => true]);
        $invoice = $this->draft();
        $invoice->update(['notes' => 'Steuerschuldnerschaft des Leistungsempfängers nach § 13b Abs. 2 Nr. 4 UStG (Bauleistung).']);

        $this->customer->update(['is_reverse_charge_recipient' => false]);
        $this->addItem($invoice)->assertSessionHas('warning', (string) __('invoicing.tax_case.note_kept'));

        $invoice->refresh();
        $this->assertFalse($invoice->is_reverse_charge);
        $this->assertSame('Steuerschuldnerschaft des Leistungsempfängers nach § 13b Abs. 2 Nr. 4 UStG (Bauleistung).', $invoice->notes);
    }

    public function test_issuing_with_a_hand_edited_note_names_the_note_in_the_stop(): void {
        $this->customer->update(['is_reverse_charge_recipient' => true]);
        $invoice = $this->draft();
        $this->addItem($invoice);
        $invoice->refresh()->update(['notes' => 'Reverse Charge laut Bauvertrag.']);
        $this->customer->update(['is_reverse_charge_recipient' => false]);

        try {
            app(InvoiceIssueService::class)->issue($invoice->refresh());
            $this->fail('Ein veralteter Steuerfall darf nicht unbemerkt ausgestellt werden.');
        } catch (InvoiceIssueException $e) {
            $this->assertSame(InvoiceIssueException::REASON_TAX_CASE_CHANGED, $e->reason);
            $this->assertStringContainsString((string) __('invoicing.tax_case.note_kept'), $e->getMessage());
        }
        $invoice->refresh();
        $this->assertSame(InvoiceStatus::Draft, $invoice->status);
        $this->assertSame('Reverse Charge laut Bauvertrag.', $invoice->notes);
    }

    public function test_unchanged_case_reports_unchanged(): void {
        $invoice = $this->draft();
        $invoice->load(['items', 'customer', 'organization']);

        $this->assertSame(TaxCaseAlignment::Unchanged, app(InvoiceIssueService::class)->alignTaxCase($invoice));
    }

    /** MVP-1852: § 13b im Inland und Reverse Charge in der EU tragen dasselbe Merkmal und 0 % — nur der Hinweis unterscheidet sie. */
    public function test_note_follows_a_change_between_two_cases_with_the_same_reverse_charge_flag(): void {
        $this->customer->update(['is_reverse_charge_recipient' => true]);
        $invoice = $this->draft();
        $domestic = (string) config('taxation.notes.reverse_charge_domestic');
        $invoice->update(['notes' => "Projekt Lager Linz\n" . $domestic]);

        $this->customer->update(['is_reverse_charge_recipient' => false, 'country' => 'AT', 'vat_id' => 'ATU12345675']);
        $this->addItem($invoice)->assertSessionMissing('warning');

        $invoice->refresh();
        $this->assertTrue($invoice->is_reverse_charge);
        $this->assertSame("Projekt Lager Linz\n" . config('taxation.notes.reverse_charge'), $invoice->notes);
    }

    /** MVP-1852: Zwei Fälle mit 0 % ohne Reverse Charge (Kategorie O) — der Hinweis eines anderen Leistungsorts weicht dem des Falls. */
    public function test_foreign_automatic_note_of_another_zero_rated_case_is_replaced(): void {
        $this->customer->update(['country' => 'CH']);
        $invoice = $this->draft();
        $export = (string) config('taxation.notes.export');
        $this->assertSame($export, $invoice->notes);
        $invoice->update(['notes' => (string) config('taxation.notes.property_abroad')]);
        $invoice->load(['items', 'customer', 'organization']);

        $this->assertSame(TaxCaseAlignment::Aligned, app(InvoiceIssueService::class)->alignTaxCase($invoice));
        $this->assertSame($export, $invoice->notes);
        // Danach steht der Hinweis des Falls: kein weiterer Wechsel.
        $this->assertSame(TaxCaseAlignment::Unchanged, app(InvoiceIssueService::class)->alignTaxCase($invoice));
    }

    public function test_hand_written_note_stays_when_only_the_note_of_the_case_differs(): void {
        $this->customer->update(['is_reverse_charge_recipient' => true]);
        $invoice = $this->draft();
        $own = 'Steuerschuldnerschaft des Leistungsempfängers nach § 13b Abs. 2 Nr. 4 UStG (Bauleistung).';
        $invoice->update(['notes' => $own]);

        $this->customer->update(['is_reverse_charge_recipient' => false, 'country' => 'AT', 'vat_id' => 'ATU12345675']);
        $this->addItem($invoice);

        $this->assertSame($own, $invoice->refresh()->notes);
    }

    public function test_issuing_stops_once_when_the_note_of_the_case_was_replaced(): void {
        $this->customer->update(['is_reverse_charge_recipient' => true]);
        $invoice = $this->draft();
        $this->addItem($invoice);
        $this->customer->update(['is_reverse_charge_recipient' => false, 'country' => 'AT', 'vat_id' => 'ATU12345675']);

        try {
            app(InvoiceIssueService::class)->issue($invoice->refresh());
            $this->fail('Ein ausgetauschter Pflichthinweis geht erst nach Prüfung hinaus.');
        } catch (InvoiceIssueException $e) {
            $this->assertSame(InvoiceIssueException::REASON_TAX_CASE_CHANGED, $e->reason);
        }
        $invoice->refresh();
        $this->assertSame(InvoiceStatus::Draft, $invoice->status);
        $this->assertSame((string) config('taxation.notes.reverse_charge'), $invoice->notes);
    }

    /** Der § 19-Hinweis einer anderen Belegsprache ist derselbe Fall und bleibt stehen. */
    public function test_small_business_note_in_another_language_is_not_a_foreign_note(): void {
        $this->organization->update(['settings' => ['einvoice' => ['small_business' => '1']]]);
        $invoice = $this->draft();
        $english = (string) trans('Keine Umsatzsteuer gemäß § 19 UStG (Kleinunternehmerregelung).', [], 'en');
        $invoice->update(['notes' => $english]);
        $invoice->load(['items', 'customer', 'organization']);

        $this->assertSame(TaxCaseAlignment::Unchanged, app(InvoiceIssueService::class)->alignTaxCase($invoice));
        $this->assertSame($english, $invoice->notes);
    }

    private function draft(): Invoice {
        $this->actingAs($this->admin)->post(route('invoices.store'), ['customer_id' => $this->customer->sqid, 'content' => 'manual', 'payment_terms_days' => 14]);

        return Invoice::query()->latest('id')->firstOrFail();
    }

    private function addItem(Invoice $invoice): \Illuminate\Testing\TestResponse {
        return $this->actingAs($this->admin)
            ->post(route('invoices.items.store', $invoice), ['description' => 'Montage', 'quantity' => '1', 'unit' => 'pausch.', 'unit_price' => '100.00'])
            ->assertRedirect();
    }
}
