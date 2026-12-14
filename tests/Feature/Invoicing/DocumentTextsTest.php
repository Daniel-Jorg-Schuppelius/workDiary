<?php
/*
 * Created on   : Mon Dec 14 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : DocumentTextsTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Invoicing;

use App\Enums\Invoicing\{InvoiceStatus, TextBlockDocument, TextBlockSlot};
use App\Models\Billing\DeliveryNote;
use App\Models\Customer\Customer;
use App\Models\Invoicing\{Invoice, TextBlock};
use App\Models\Platform\{Organization, User};
use App\Models\Sales\{OrderConfirmation, Quote};
use App\Services\Billing\DeliveryNoteService;
use App\Services\Invoicing\EInvoice\XRechnungGenerator;
use App\Services\Invoicing\{InvoiceIssueService, OrderConfirmationPdfRenderer, QuotePdfRenderer, QuoteService};
use App\Services\Sales\OrderConfirmationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Feature 186 (MVP-2009): Belegtexte vorbelegen, ändern und einfrieren. */
final class DocumentTextsTest extends TestCase {
    use RefreshDatabase;

    private Organization $org;

    private Customer $customer;

    private User $user;

    protected function setUp(): void {
        parent::setUp();
        Carbon::setTestNow('2030-03-04 10:00:00');
        $this->org = Organization::factory()->create(['locale' => 'de', 'settings' => ['einvoice' => [
            'seller_name' => 'Muster Dienste GmbH', 'street' => 'Werkstattweg 3', 'zip' => '50667', 'city' => 'Köln', 'country' => 'DE', 'vat_id' => 'DE123456789',
            'contact_name' => 'Anna Beispiel', 'contact_email' => 'anna@muster.example', 'contact_phone' => '+49 221 55555', 'iban' => 'DE89370400440532013000', 'account_holder' => 'Muster Dienste GmbH',
        ]]]);
        app()->instance('currentOrganization', $this->org);
        $this->user = User::factory()->buchhaltung()->create(['organization_id' => $this->org->id]);
        $this->customer = Customer::factory()->create([
            'organization_id' => $this->org->id, 'name' => 'Beispiel Bau GmbH', 'payment_terms_days' => 21, 'document_locale' => 'de',
            'contact_salutation' => 'ms', 'contact_first_name' => 'Erika', 'contact_last_name' => 'Muster', 'email' => 'kunde@example.test',
            'address_street' => 'Rathausplatz 1', 'address_zip' => '54321', 'address_city' => 'Musterstadt', 'country' => 'DE', 'buyer_reference' => '04011000-12345-03',
        ]);
        $this->actingAs($this->user);
    }

    /** @param array<string, string> $texts */
    private function block(TextBlockSlot $slot, TextBlockDocument $document, array $texts, bool $default = true, array $extra = []): TextBlock {
        return TextBlock::factory()->forSlot($slot, $document, $texts)->create(['organization_id' => $this->org->id, 'is_default' => $default] + $extra);
    }

    /** @param array<string, mixed> $attributes */
    private function quote(array $attributes = []): Quote {
        return app(QuoteService::class)->create(['customer_id' => $this->customer->id, 'valid_until' => '2030-04-01'] + $attributes, [
            ['description' => 'Grundpaket', 'quantity' => 1, 'unit_price' => 1000, 'tax_rate' => '19.00'],
        ], $this->user);
    }

    private function send(Quote $quote): Quote {
        $service = app(QuoteService::class);

        return $service->send($service->approve($quote, $this->user), $this->user)['quote'];
    }

    private function invoice(): Invoice {
        $invoice = Invoice::create([
            'organization_id' => $this->org->id, 'customer_id' => $this->customer->id, 'number' => 'RE-T-1', 'status' => InvoiceStatus::Draft,
            'currency' => 'EUR', 'tax_rate' => '19.00', 'created_by' => $this->user->id,
        ]);
        $invoice->items()->create(['organization_id' => $this->org->id, 'description' => 'Beratung', 'quantity' => '1.000', 'unit_price' => '100.0000', 'tax_rate' => '19.00', 'position' => 1, 'service_date' => '2030-02-10']);
        $invoice->items()->create(['organization_id' => $this->org->id, 'description' => 'Montage', 'quantity' => '1.000', 'unit_price' => '100.0000', 'tax_rate' => '19.00', 'position' => 2, 'service_date' => '2030-02-20']);
        $invoice->load('items');
        $invoice->recalculate();
        $invoice->save();

        return $invoice->refresh();
    }

    public function test_new_quote_carries_the_default_blocks_and_freezes_them_on_sending(): void {
        $intro = $this->block(TextBlockSlot::Intro, TextBlockDocument::Quote, ['de' => "{{salutation}},\nAngebot {{document_number}} gilt bis {{valid_until}}."]);
        $this->block(TextBlockSlot::Terms, TextBlockDocument::Quote, ['de' => 'Zahlbar in {{payment_terms_days}} Tagen.'], extra: ['sort_order' => 1]);
        $this->block(TextBlockSlot::Terms, TextBlockDocument::Quote, ['de' => 'Preise zzgl. USt.'], extra: ['sort_order' => 2]);
        $this->block(TextBlockSlot::Closing, TextBlockDocument::Quote, ['de' => 'Nur zur Auswahl'], default: false);

        $quote = $this->quote();
        $this->assertStringContainsString('{{salutation}}', (string) $quote->intro_text, 'Der Entwurf hält die Platzhalter.');
        $this->assertSame("Zahlbar in {{payment_terms_days}} Tagen.\n\nPreise zzgl. USt.", $quote->terms);
        $this->assertNull($quote->closing_text);
        $this->assertSame("Zahlbar in 21 Tagen.\n\nPreise zzgl. USt.", $quote->documentText(TextBlockSlot::Terms));

        $this->customer->update(['payment_terms_days' => 30]);
        $quote = $this->send($quote->refresh());
        $frozen = "Sehr geehrte Frau Muster,\nAngebot {$quote->number} gilt bis 01.04.2030.";
        $this->assertSame($frozen, $quote->documentText(TextBlockSlot::Intro));
        $this->assertStringContainsString('Zahlbar in 30 Tagen.', (string) $quote->documentText(TextBlockSlot::Terms));

        // Nie rückwirkend: weder der Baustein noch der Kunde ändern das versandte Angebot.
        $intro->update(['texts' => ['de' => 'Anders']]);
        $this->customer->update(['payment_terms_days' => 7, 'contact_last_name' => 'Neu']);
        $quote = Quote::query()->findOrFail($quote->id);
        $this->assertSame($frozen, $quote->documentText(TextBlockSlot::Intro));

        $html = view('quotes.pdf', app(QuotePdfRenderer::class)->viewData($quote))->render();
        $this->assertStringContainsString('Sehr geehrte Frau Muster,<br />', $html);
        $this->assertStringContainsString('Zahlbar in 30 Tagen.', $html);
        $this->get(route('quotes.show', $quote))->assertOk()->assertSee('Sehr geehrte Frau Muster')->assertSee('Zahlbar in 30 Tagen.')->assertDontSee(route('quotes.texts.form', $quote));
    }

    public function test_document_language_falls_back_to_the_organization(): void {
        $this->block(TextBlockSlot::Intro, TextBlockDocument::Quote, ['de' => 'Guten Tag', 'en' => 'Hello']);
        $this->block(TextBlockSlot::Closing, TextBlockDocument::Quote, ['de' => 'Nur deutsch']);
        $this->customer->update(['document_locale' => 'en']);

        $quote = $this->quote();
        $this->assertSame(['Hello', 'Nur deutsch'], [$quote->intro_text, $quote->closing_text]);
    }

    public function test_own_terms_win_and_a_new_version_keeps_the_text(): void {
        $this->block(TextBlockSlot::Terms, TextBlockDocument::Quote, ['de' => 'Standard']);
        $this->block(TextBlockSlot::Closing, TextBlockDocument::Quote, ['de' => 'Schluss']);

        $quote = $this->quote(['terms' => 'Eigene Bedingung']);
        $this->assertSame('Eigene Bedingung', $quote->terms);
        $quote->update(['closing_text' => null]);
        $next = app(QuoteService::class)->newVersion($this->send($quote), $this->user);
        $this->assertSame(['Eigene Bedingung', null, null], [$next->terms, $next->closing_text, $next->text_snapshot], 'Ein bewusst geleerter Text bleibt leer.');
    }

    public function test_texts_dialog_changes_the_draft_only(): void {
        $this->block(TextBlockSlot::Closing, TextBlockDocument::Quote, ['de' => 'Wählbar {{payment_terms_days}}'], default: false);
        $quote = $this->quote();

        $this->get(route('quotes.show', $quote))->assertOk()->assertSee(route('quotes.texts.form', $quote));
        $this->get(route('quotes.texts.form', $quote))->assertOk()->assertSee('Wählbar {{payment_terms_days}}');
        $this->put(route('quotes.texts.update', $quote), ['intro_text' => 'Hallo {{customer_name}}', 'closing_text' => 'bis {{due_date}}'])->assertSessionHasErrors('closing_text');
        $this->put(route('quotes.texts.update', $quote), ['intro_text' => 'Hallo {{customer_name}}', 'closing_text' => ' '])->assertSessionHasNoErrors()->assertRedirect(route('quotes.show', $quote));
        $quote->refresh();
        $this->assertSame(['Hallo {{customer_name}}', null], [$quote->intro_text, $quote->closing_text]);
        $this->assertSame('Hallo Beispiel Bau GmbH', $quote->documentText(TextBlockSlot::Intro));

        app(QuoteService::class)->approve($quote, $this->user);
        $this->put(route('quotes.texts.update', $quote), ['intro_text' => 'Zu spät'])->assertForbidden();
        $this->get(route('quotes.texts.form', $quote))->assertForbidden();

        $this->actingAs(User::factory()->create(['organization_id' => $this->org->id]));
        $this->get(route('quotes.texts.form', $this->quote()))->assertForbidden();
    }

    public function test_invoice_texts_follow_period_and_due_date_until_issued(): void {
        $this->block(TextBlockSlot::Intro, TextBlockDocument::Invoice, ['de' => 'Leistungen im Zeitraum {{service_period}}:']);
        $this->block(TextBlockSlot::Closing, TextBlockDocument::Invoice, ['de' => 'Zahlbar bis {{due_date}}, Rechnung {{document_number}}.']);

        $invoice = $this->invoice();
        $this->get(route('invoices.show', $invoice))->assertOk()->assertSee('Zahlbar bis 25.03.2030')->assertSee(route('invoices.texts.form', $invoice));
        $this->put(route('invoices.texts.update', $invoice), ['intro_text' => $invoice->intro_text, 'closing_text' => $invoice->closing_text, 'terms' => 'Es gilt der Vertrag.'])->assertSessionHasNoErrors();

        $issued = app(InvoiceIssueService::class)->issue($invoice->refresh());
        $this->assertSame([
            'intro' => 'Leistungen im Zeitraum 10.02.2030 – 20.02.2030:',
            'terms' => 'Es gilt der Vertrag.',
            'closing' => "Zahlbar bis 25.03.2030, Rechnung {$issued->number}.",
        ], $issued->text_snapshot);
        $this->put(route('invoices.texts.update', $issued), ['intro_text' => 'Zu spät'])->assertForbidden();

        $html = view('invoices.pdf', ['invoice' => $issued->refresh(), 'design' => new \App\Services\DocumentDesign\DesignContext(null), 'orgLegal' => []])->render();
        foreach ($issued->text_snapshot as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $xml = app(XRechnungGenerator::class)->generate($issued);
        $this->assertStringContainsString('Es gilt der Vertrag.', $xml);
        $this->assertStringContainsString('Leistungen im Zeitraum 10.02.2030', $xml);
    }

    public function test_cancellation_carries_no_texts(): void {
        $this->block(TextBlockSlot::Intro, TextBlockDocument::Invoice, ['de' => 'Wir berechnen:']);
        $this->block(TextBlockSlot::Intro, TextBlockDocument::CreditNote, ['de' => 'Wir schreiben gut:']);
        $invoice = app(InvoiceIssueService::class)->issue($this->invoice());

        $this->post(route('invoices.cancel', $invoice), ['reason' => 'Falscher Empfänger'])->assertSessionHasNoErrors();
        $credit = Invoice::query()->where('parent_invoice_id', $invoice->id)->sole();
        $this->assertNull($credit->intro_text);
        $this->assertNull($credit->text_snapshot);
        $this->assertSame('Wir berechnen:', $invoice->refresh()->documentText(TextBlockSlot::Intro));
    }

    public function test_order_confirmation_and_delivery_note_freeze_their_own_texts(): void {
        $this->block(TextBlockSlot::Intro, TextBlockDocument::OrderConfirmation, ['de' => 'Danke für den Auftrag aus {{reference_number}}.']);
        $this->block(TextBlockSlot::Closing, TextBlockDocument::DeliveryNote, ['de' => 'Bitte prüfen: {{document_number}} zu {{reference_number}}.']);
        $service = app(QuoteService::class);
        $quote = $service->approve($this->quote(), $this->user);
        ['quote' => $quote, 'acceptance_token' => $token] = $service->send($quote, $this->user);
        $quote = $service->accept($quote, null, $token);

        $confirmation = app(OrderConfirmationService::class)->fromQuote($quote, $this->user);
        $this->get(route('order-confirmations.texts.form', $confirmation))->assertOk();
        $this->put(route('order-confirmations.texts.update', $confirmation), ['intro_text' => $confirmation->intro_text, 'closing_text' => 'Bis bald'])->assertSessionHasNoErrors();
        $confirmation = app(OrderConfirmationService::class)->confirm($confirmation->refresh(), $this->user);
        $this->assertSame(['intro' => "Danke für den Auftrag aus {$quote->number}.", 'closing' => 'Bis bald'], $confirmation->text_snapshot);
        $html = view('quotes.order-confirmation-pdf', app(OrderConfirmationPdfRenderer::class)->viewData($confirmation))->render();
        $this->assertStringContainsString("Danke für den Auftrag aus {$quote->number}.", $html);
        $this->assertStringNotContainsString('vielen Dank für Ihren Auftrag. Hiermit', $html);
        $this->assertForbiddenFor($confirmation);

        $note = app(DeliveryNoteService::class)->fromOrderConfirmation($confirmation, $this->user);
        $this->get(route('delivery-notes.texts.form', $note))->assertOk();
        $note = app(DeliveryNoteService::class)->deliver($note, $this->user);
        $this->assertSame("Bitte prüfen: {$note->number} zu {$confirmation->number}.", $note->documentText(TextBlockSlot::Closing));
        $this->assertStringStartsWith('%PDF', (string) $this->get(route('delivery-notes.pdf', $note))->assertOk()->getContent());
        $this->get(route('delivery-notes.show', $note))->assertOk()->assertSee("Bitte prüfen: {$note->number}");
        $this->get(route('delivery-notes.texts.form', $note))->assertForbidden();
    }

    private function assertForbiddenFor(OrderConfirmation $confirmation): void {
        $this->put(route('order-confirmations.texts.update', $confirmation), ['intro_text' => 'Zu spät'])->assertForbidden();
    }

    public function test_line_texts_are_offered_with_values_but_never_filled_in(): void {
        $this->block(TextBlockSlot::Line, TextBlockDocument::Quote, ['de' => 'Aufwand für {{customer_name}}'], default: false);
        $quote = $this->quote();

        $this->assertSame(['Grundpaket'], $quote->items->pluck('description')->all());
        foreach (['item', 'text'] as $kind) {
            $this->get(route('quotes.items.create', [$quote, 'kind' => $kind]))->assertOk()->assertSee('data-prefill-text="Aufwand für Beispiel Bau GmbH"', false);
        }
        $this->get(route('quotes.items.create', [$quote, 'kind' => 'title']))->assertOk()->assertDontSee('Aufwand für');
        $this->get(route('invoices.items.create', $this->invoice()))->assertOk()->assertDontSee('name="text_block_for_description"', false);
    }

    public function test_documents_without_blocks_stay_as_they_were(): void {
        $quote = $this->send($this->quote(['terms' => 'Lieferzeit 4 Wochen']));
        $this->assertSame(['terms' => 'Lieferzeit 4 Wochen'], $quote->text_snapshot);

        $invoice = app(InvoiceIssueService::class)->issue($this->invoice());
        $this->assertNull($invoice->text_snapshot);
        $this->assertSame(0, DeliveryNote::query()->count());
    }
}
