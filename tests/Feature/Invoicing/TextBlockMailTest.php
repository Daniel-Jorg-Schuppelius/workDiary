<?php
/*
 * Created on   : Mon Dec 14 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : TextBlockMailTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Invoicing;

use App\Enums\Communication\CommunicationNoteType;
use App\Enums\Invoicing\{InvoiceStatus, TextBlockDocument, TextBlockSlot};
use App\Mail\{DocumentMail, DunningMail, InvoiceMail};
use App\Models\Communication\CommunicationNote;
use App\Models\Customer\Customer;
use App\Models\Invoicing\{Invoice, InvoiceMailTemplate, TextBlock};
use App\Models\Platform\{Organization, User};
use App\Models\Sales\Quote;
use App\Services\Invoicing\{DunningPdfRenderer, DunningService, QuoteService};
use App\Services\Invoicing\TextBlocks\DocumentTexts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Feature 186 (MVP-2010/2011): Textbausteine in Versand, Nachfassen und Mahnung. */
final class TextBlockMailTest extends TestCase {
    use RefreshDatabase;

    private Organization $org;

    private User $user;

    private Customer $customer;

    protected function setUp(): void {
        parent::setUp();
        Carbon::setTestNow('2030-03-04 10:00:00');
        $this->org = Organization::factory()->withIssuerIdentity()->create(['locale' => 'de']);
        app()->instance('currentOrganization', $this->org);
        $this->user = User::factory()->buchhaltung()->create(['organization_id' => $this->org->id]);
        $this->customer = Customer::factory()->create([
            'organization_id' => $this->org->id, 'name' => 'Beispiel & Söhne', 'email' => 'kunde@example.test', 'document_locale' => 'de',
            'contact_salutation' => 'mr', 'contact_first_name' => 'Max', 'contact_last_name' => 'Muster',
        ]);
        $this->actingAs($this->user);
        Mail::fake();
    }

    /** @param array<string, string> $texts */
    private function block(TextBlockSlot $slot, TextBlockDocument $document, array $texts, array $extra = []): TextBlock {
        return TextBlock::factory()->forSlot($slot, $document, $texts)->create(['organization_id' => $this->org->id, 'is_default' => true] + $extra);
    }

    private function invoice(): Invoice {
        $invoice = Invoice::create([
            'organization_id' => $this->org->id, 'customer_id' => $this->customer->id, 'number' => 'RE-T-7', 'status' => InvoiceStatus::Issued,
            'currency' => 'EUR', 'tax_rate' => '19.00', 'issued_on' => '2030-01-10', 'due_on' => '2030-01-24', 'created_by' => $this->user->id,
        ]);
        $invoice->items()->create(['organization_id' => $this->org->id, 'description' => 'Beratung', 'quantity' => '1.000', 'unit_price' => '100.0000', 'tax_rate' => '19.00', 'position' => 1]);
        $invoice->load('items');
        $invoice->recalculate();
        $invoice->save();

        return $invoice->refresh();
    }

    private function approvedQuote(): Quote {
        $service = app(QuoteService::class);

        return $service->approve($service->create(['customer_id' => $this->customer->id, 'valid_until' => '2030-04-01'], [
            ['description' => 'Grundpaket', 'quantity' => 1, 'unit_price' => 1000, 'tax_rate' => '19.00'],
        ], $this->user), $this->user);
    }

    public function test_send_dialogs_are_prefilled_from_the_default_blocks(): void {
        $this->block(TextBlockSlot::Mail, TextBlockDocument::Invoice, ['de' => "{{salutation}},\nRechnung {{document_number}} ist fällig am {{due_date}}."]);
        $this->block(TextBlockSlot::Mail, TextBlockDocument::Quote, ['de' => 'Unser Angebot über {{total}} {{currency}}.']);

        $this->get(route('invoices.send.form', $this->invoice()))->assertOk()
            ->assertSee("Sehr geehrter Herr Muster,\nRechnung RE-T-7 ist fällig am 24.01.2030.");
        $this->get(route('quotes.mail.form', $this->approvedQuote()))->assertOk()->assertSee('Unser Angebot über 1.190,00 EUR.');
    }

    public function test_mail_template_inserts_blocks_in_the_mail_language(): void {
        $this->block(TextBlockSlot::Mail, TextBlockDocument::Invoice, ['de' => "Danke, {{customer_name}}.\nBis bald", 'en' => 'Thank you, {{customer_name}}.'], ['key' => 'dank', 'is_default' => false]);
        $template = InvoiceMailTemplate::create([
            'organization_id' => $this->org->id, 'name' => 'Versand', 'document_kind' => 'invoice', 'is_default' => true,
            'subject' => 'Rechnung {{invoice_number}}', 'body_html' => '<p>{{block:dank}}</p><p>{{block:fehlt}}</p><p>{{custom_text}}</p>', 'body_text' => '{{ block:dank }} {{custom_text}}',
        ]);
        $invoice = $this->invoice();

        $rendered = $template->renderForInvoice($invoice, 'Fällig am {{due_date}}');
        $this->assertStringContainsString("Danke, Beispiel &amp; Söhne.<br />\nBis bald", $rendered['html']);
        $this->assertStringContainsString('<p></p>', $rendered['html'], 'Ein unbekannter Baustein bleibt leer.');
        $this->assertStringContainsString('Fällig am 24.01.2030', $rendered['html']);
        $this->assertStringContainsString('Danke, Beispiel & Söhne.', $rendered['text']);

        app()->setLocale('en');
        $this->assertStringContainsString('Thank you, Beispiel & Söhne.', $template->renderForInvoice($invoice)['text']);
        app()->setLocale('de');

        $this->post(route('invoices.send', $invoice), ['to' => ['kunde@example.test'], 'template_id' => $template->sqid, 'custom_text' => 'Frist {{due_date}}'])->assertSessionHasNoErrors();
        Mail::assertQueued(InvoiceMail::class);
    }

    public function test_follow_up_mail_logs_the_contact_and_plans_the_next_date(): void {
        $this->block(TextBlockSlot::FollowUp, TextBlockDocument::Quote, ['de' => '{{salutation}}, haben Sie Fragen zu {{document_number}}?']);
        ['quote' => $quote] = app(QuoteService::class)->send($this->approvedQuote(), $this->user);

        $this->get(route('quotes.follow-ups.index'))->assertOk()->assertSee(__('textblocks.follow_up.action'));
        $this->get(route('quotes.mail.form', [$quote, 'purpose' => 'follow_up']))->assertOk()
            ->assertSee("Sehr geehrter Herr Muster, haben Sie Fragen zu {$quote->number}?")->assertSee('name="next_at"', false);

        $this->post(route('quotes.mail', [$quote, 'purpose' => 'follow_up']), [
            'to' => ['kunde@example.test'], 'custom_text' => 'Fragen zu {{document_number}}?', 'next_at' => '2030-03-18',
        ])->assertSessionHasNoErrors();

        Mail::assertQueued(DocumentMail::class);
        $note = CommunicationNote::query()->whereMorphedTo('notable', $this->customer)->sole();
        $this->assertSame(CommunicationNoteType::Email, $note->type);
        $this->assertStringContainsString("Fragen zu {$quote->number}?", (string) $note->body);
        $this->assertSame('2030-03-18', $quote->refresh()->follow_up_at?->toDateString());
    }

    public function test_follow_up_mail_needs_a_pending_quote(): void {
        $service = app(QuoteService::class);
        ['quote' => $quote, 'acceptance_token' => $token] = $service->send($this->approvedQuote(), $this->user);
        $quote = $service->accept($quote, null, $token);

        $this->get(route('quotes.mail.form', [$quote, 'purpose' => 'follow_up']))->assertForbidden();
        $this->post(route('quotes.mail', [$quote, 'purpose' => 'follow_up']), ['to' => ['kunde@example.test']])->assertForbidden();
        Mail::assertNotQueued(DocumentMail::class);
    }

    public function test_dunning_prefers_the_blocks_of_its_level(): void {
        $this->block(TextBlockSlot::Intro, TextBlockDocument::Dunning, ['de' => 'Allgemein']);
        $this->block(TextBlockSlot::Intro, TextBlockDocument::Dunning, ['de' => 'Letzte Mahnung zu {{invoice_number}}'], ['dunning_level' => 3]);
        $this->block(TextBlockSlot::Closing, TextBlockDocument::Dunning, ['de' => 'Bitte {{claim_total}} {{currency}} bis {{pay_until}}.']);
        $invoice = $this->invoice();
        $texts = app(DocumentTexts::class);

        $this->assertSame('Allgemein', $texts->dunningForm($invoice, 1)['intro']['default']);
        $this->assertSame('Letzte Mahnung zu RE-T-7', $texts->dunningForm($invoice, 3)['intro']['default']);
        $this->assertSame('Bitte {{claim_total}} EUR bis {{pay_until}}.', $texts->dunningForm($invoice, 1)['closing']['default'], 'Forderung und Frist folgen aus den Eingaben.');
    }

    public function test_dunning_letter_and_mail_carry_the_entered_texts(): void {
        $this->block(TextBlockSlot::Intro, TextBlockDocument::Dunning, ['de' => 'Unsere Rechnung {{invoice_number}} vom {{invoice_date}} ist offen.']);
        $this->block(TextBlockSlot::Closing, TextBlockDocument::Dunning, ['de' => 'Bitte zahlen Sie {{claim_total}} {{currency}} bis {{pay_until}}.']);
        $this->block(TextBlockSlot::Mail, TextBlockDocument::Dunning, ['de' => 'Das Schreiben zur Rechnung {{invoice_number}} liegt bei.']);
        $invoice = $this->invoice();

        $this->get(route('invoices.dun.form', $invoice))->assertOk()->assertSee('Unsere Rechnung RE-T-7 vom 10.01.2030 ist offen.');
        $this->post(route('invoices.dun', $invoice), ['texts' => ['intro' => '{{payment_link}}']])->assertSessionHasErrors('texts.intro');
        $this->post(route('invoices.dun', $invoice), [
            'send_mail' => '1', 'email' => 'kunde@example.test', 'fee' => '5', 'pay_until' => '2030-03-18',
            'texts' => ['intro' => 'Eigene Einleitung', 'closing' => 'Bitte zahlen Sie {{claim_total}} {{currency}} bis {{pay_until}}.', 'mail' => 'Liegt bei.'],
        ])->assertSessionHasNoErrors();

        Mail::assertQueued(DunningMail::class, function (DunningMail $mail): bool {
            $this->assertSame(['intro' => 'Eigene Einleitung', 'closing' => 'Bitte zahlen Sie 124,00 EUR bis 18.03.2030.', 'mail' => 'Liegt bei.'], $mail->texts);
            $this->assertStringContainsString('Liegt bei.', (string) $mail->content()->with['text']);

            return true;
        });
        $letter = view('invoices.dunning-pdf', app(DunningPdfRenderer::class)->viewData($invoice->refresh(), 1, null, 5.0, Carbon::parse('2030-03-18'), null, ['intro' => "Zeile 1\nZeile <2>", 'closing' => 'Grüße']))->render();
        $this->assertStringContainsString("Zeile 1<br />\nZeile &lt;2&gt;", $letter);
        $this->assertStringContainsString('Grüße', $letter);
    }

    public function test_dunning_run_uses_the_default_blocks_and_works_without_any(): void {
        $service = app(DunningService::class);
        $plain = $this->invoice();
        $service->dunInvoice($plain, ['send_mail' => true, 'email' => 'kunde@example.test', 'apply_defaults' => true]);
        Mail::assertQueued(DunningMail::class, static fn (DunningMail $mail): bool => $mail->texts === []);

        $this->block(TextBlockSlot::Intro, TextBlockDocument::Dunning, ['de' => 'Rechnung {{invoice_number}}']);
        Carbon::setTestNow('2030-04-04 10:00:00');
        $service->dunInvoice($plain->refresh(), ['send_mail' => true, 'email' => 'kunde@example.test', 'apply_defaults' => true]);
        Mail::assertQueued(DunningMail::class, static fn (DunningMail $mail): bool => $mail->level === 2 && $mail->texts === ['intro' => 'Rechnung RE-T-7']);
    }
}
