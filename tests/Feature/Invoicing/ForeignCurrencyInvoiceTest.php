<?php
/*
 * Created on   : Mon Dec 14 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ForeignCurrencyInvoiceTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Invoicing;

use App\Enums\Finance\BillingMode;
use App\Enums\Invoicing\InvoiceStatus;
use App\Models\Customer\Customer;
use App\Models\Invoicing\Invoice;
use App\Services\Invoicing\{InvoiceGenerator, InvoiceIssueService};
use CommonToolkit\Enums\CurrencyCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/** Eine Rechnung in Fremdwährung rechnet in ihrer Währung — vom Entwurf bis zum Storno. */
final class ForeignCurrencyInvoiceTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    public function test_a_foreign_currency_invoice_runs_through_draft_issue_and_cancellation(): void {
        $this->setUpOrganization();
        $admin = $this->orgAdmin();
        $customer = Customer::factory()->create(['organization_id' => $this->organization->id, 'currency' => 'USD', 'billing_mode' => BillingMode::Workdiary]);
        $draft = app(InvoiceGenerator::class)->emptyDraft($customer);
        $this->assertSame(CurrencyCode::USDollar, $draft->currency);

        foreach (['400.00', '600.00'] as $price) {
            $this->actingAs($admin)->post(route('invoices.items.store', $draft), [
                'description' => 'Beratung', 'quantity' => '1', 'unit' => 'Psch.', 'unit_price' => $price, 'tax_rate' => '19',
            ])->assertSessionHasNoErrors()->assertRedirect();
        }
        $draft = Invoice::query()->findOrFail($draft->id);
        $this->assertSame(['1000.00', '1190.00', 'USD'], [$draft->subtotal->getAmount(), $draft->total->getAmount(), $draft->total->getCurrency()->value]);

        $invoice = app(InvoiceIssueService::class)->issue($draft)->refresh();
        $this->get(route('invoices.show', $invoice))->assertOk()->assertSee('1.190,00');

        $cancellation = app(InvoiceGenerator::class)->cancellationFor(Invoice::query()->findOrFail($invoice->id), 'Doppelt abgerechnet', $admin->id);
        $this->assertSame(['-1190.00', 'USD'], [$cancellation->total->getAmount(), $cancellation->total->getCurrency()->value]);
        $this->assertSame(InvoiceStatus::Cancelled, $invoice->refresh()->status);
    }
}
