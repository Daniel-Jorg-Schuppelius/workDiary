<?php
/*
 * Created on   : Wed Nov 11 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : XRechnungReverseChargeTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Invoicing;

use App\Enums\Invoicing\{InvoiceStatus, XRechnungSyntax};
use App\Models\Customer\Customer;
use App\Models\Invoicing\Invoice;
use App\Models\Platform\User;
use App\Services\Invoicing\EInvoice\{EInvoiceValidationService, XRechnungGenerator};
use App\Services\Invoicing\{InvoiceGenerator, InvoiceIssueService};
use ERechnungToolkit\Validators\KositValidator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * MVP-1623: XRechnung bei Steuerschuld des Leistungsempfängers im Inland
 * (§ 13b Abs. 5 UStG). Geprüft wird über den KoSIT-Validator des
 * php-erechnung-toolkit (BR-AE-01 bis BR-AE-10), nicht über eine eigene
 * Nachbildung der Regeln.
 */
final class XRechnungReverseChargeTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $admin;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        $this->organization->update(['settings' => ['einvoice' => [
            'seller_name' => 'Beispielbau GmbH',
            'street' => 'Musterstraße 1',
            'zip' => '12345',
            'city' => 'Berlin',
            'country' => 'DE',
            'vat_id' => 'DE136695976',
            'contact_name' => 'Max Muster',
            'contact_email' => 'rechnung@beispielbau.example',
            'contact_phone' => '+49 30 123456',
            'iban' => 'DE89370400440532013000',
            'bic' => 'COBADEFFXXX',
            'account_holder' => 'Beispielbau GmbH',
        ]]]);
        $this->admin = User::factory()->admin()->create(['organization_id' => $this->organization->id]);
        $this->actingAs($this->admin);
    }

    private function customer(?string $vatId, ?string $registerNumber = null): Customer {
        return Customer::query()->create([
            'organization_id' => $this->organization->id,
            'name' => 'Generalunternehmer Beispiel GmbH',
            'currency' => 'EUR',
            'email' => 'buchhaltung@gu.example',
            'address_street' => 'Kundenweg 7',
            'address_zip' => '54321',
            'address_city' => 'Hamburg',
            'country' => 'DE',
            'vat_id' => $vatId,
            'register_number' => $registerNumber,
            'is_reverse_charge_recipient' => true,
            'buyer_reference' => '991-12345-73',
            'created_by' => $this->admin->id,
        ]);
    }

    /** Freier Entwurf über den TaxResolver; eine Position trägt den Regelsatz des Artikels. */
    private function issuedInvoice(Customer $customer): Invoice {
        $invoice = app(InvoiceGenerator::class)->emptyDraft($customer);
        $invoice->items()->create(['organization_id' => $this->organization->id, 'description' => 'Trockenbau Wohnung 3', 'quantity' => '10', 'unit' => 'm²', 'unit_price' => '45.00', 'tax_rate' => '19.00', 'service_date' => '2026-10-15', 'position' => 1]);
        $invoice->items()->create(['organization_id' => $this->organization->id, 'description' => 'Montage', 'quantity' => '2', 'unit' => 'Std.', 'unit_price' => '60.00', 'service_date' => '2026-10-15', 'position' => 2]);
        $invoice->load('items');
        $invoice->recalculate();
        $invoice->save();

        return app(InvoiceIssueService::class)->issue($invoice->refresh())->refresh();
    }

    public function test_domestic_reverse_charge_xrechnung_passes_the_kosit_rules(): void {
        $invoice = $this->issuedInvoice($this->customer('DE811569869'));
        $this->assertSame(InvoiceStatus::Issued, $invoice->status);
        $this->assertTrue($invoice->is_reverse_charge);
        $this->assertSame('0.00', $invoice->tax_amount?->getAmount());

        $xml = app(XRechnungGenerator::class)->generate($invoice);
        // Kategorie AE mit 0 % in jeder Zeile und im Steueraufriss, Befreiungsgrund und Käufer-USt-IdNr.
        $this->assertStringNotContainsString('>19.00</cbc:Percent>', $xml);
        $this->assertStringContainsString('VATEX-EU-AE', $xml);
        $this->assertStringContainsString('DE811569869', $xml);

        $kosit = new KositValidator;
        if (! $kosit->isAvailable()) {
            $this->markTestSkipped('KoSIT-Validator (Java + JAR) ist nicht verfügbar.');
        }
        $result = $kosit->validate($xml);
        $this->assertTrue($result->isAccepted(), implode("\n", array_map('strval', $result->getErrors())));
    }

    /** BR-AE-02: ohne USt-IdNr. und ohne Registerkennung des Käufers keine gültige AE-Rechnung — der Preflight sagt es vor dem Versand. */
    public function test_reverse_charge_without_buyer_vat_id_fails_the_preflight(): void {
        $invoice = $this->issuedInvoice($this->customer(null));

        $report = app(EInvoiceValidationService::class)->validate($invoice);

        $this->assertContains((string) __('invoicing.einvoice.error.reverse_charge_buyer_vat_id'), $report['preflight_errors']);
    }

    /** Grenzüberschreitend verlangt § 14a Abs. 1 UStG die USt-IdNr. des Empfängers; die Registernummer ersetzt sie dort nicht. */
    public function test_a_register_number_does_not_replace_the_vat_id_of_a_customer_abroad(): void {
        $customer = $this->customer(null, 'Firmenbuch FN 123456a');
        $customer->update(['country' => 'AT', 'is_reverse_charge_recipient' => false]);
        $invoice = app(InvoiceGenerator::class)->emptyDraft($customer->refresh());
        $invoice->items()->create(['organization_id' => $this->organization->id, 'description' => 'Beratung', 'quantity' => '2', 'unit' => 'Std.', 'unit_price' => '60.00', 'tax_category' => 'AE', 'tax_rate' => '0.00', 'service_date' => '2026-10-15', 'position' => 1]);
        $invoice->load('items');
        $invoice->recalculate();
        $invoice->save();
        $invoice = app(InvoiceIssueService::class)->issue($invoice->refresh())->refresh();

        $this->assertContains((string) __('invoicing.einvoice.error.reverse_charge_buyer_vat_id'), app(XRechnungGenerator::class)->preflight($invoice)['errors']);
    }

    /**
     * MVP-1686: Ohne USt-IdNr. genügt die Registerkennung des Käufers (BT-47,
     * BR-AE-02). Sie geht aus dem eingefrorenen Empfänger in UBL und CII.
     */
    public function test_reverse_charge_with_register_number_instead_of_vat_id_passes_the_kosit_rules(): void {
        $customer = $this->customer(null, 'Amtsgericht Musterstadt HRB 12345');
        $invoice = $this->issuedInvoice($customer);
        $customer->update(['register_number' => 'HRB 99999']);
        $generator = app(XRechnungGenerator::class);

        $this->assertSame([], $generator->preflight($invoice->refresh())['errors']);
        $this->assertSame('Amtsgericht Musterstadt HRB 12345', $invoice->recipient()['register_number']);

        $kosit = new KositValidator;
        foreach ([\App\Enums\Invoicing\XRechnungSyntax::Ubl, \App\Enums\Invoicing\XRechnungSyntax::Cii] as $syntax) {
            $xml = $generator->generate($invoice, $syntax);
            $buyer = (new \ERechnungToolkit\Parsers\ERechnungParser)->parse($xml)->getBuyer();
            $this->assertNull($buyer->getVatId(), $syntax->value);
            $this->assertSame('Amtsgericht Musterstadt HRB 12345', $buyer->getLegalRegistrationId(), $syntax->value);
            $this->assertStringContainsString('VATEX-EU-AE', $xml);
            if (! $kosit->isAvailable()) {
                $this->markTestSkipped('KoSIT-Validator (Java + JAR) ist nicht verfügbar.');
            }
            $result = $kosit->validate($xml);
            $this->assertTrue($result->isAccepted(), $syntax->value . ': ' . implode("\n", array_map('strval', $result->getErrors())));
        }
    }

    public function test_the_xrechnung_of_a_cancellation_carries_the_document_discount(): void {
        $customer = $this->customer(null);
        $customer->forceFill(['is_reverse_charge_recipient' => false])->save();
        $invoice = app(InvoiceGenerator::class)->emptyDraft($customer);
        $invoice->items()->create(['organization_id' => $this->organization->id, 'description' => 'Trockenbau', 'quantity' => '1', 'unit' => 'pausch.',
            'unit_price' => '1000.00', 'tax_rate' => '19.00', 'service_date' => '2026-10-15', 'position' => 1]);
        $invoice->discount_percent = '10';
        $invoice->load('items');
        $invoice->recalculate();
        $invoice->save();
        $invoice = app(InvoiceIssueService::class)->issue($invoice->refresh())->refresh();
        $storno = app(InvoiceIssueService::class)->issue(app(InvoiceGenerator::class)->cancellationFor($invoice))->refresh();
        $this->assertSame('-1071.00', $storno->total?->getAmount());

        $xml = app(XRechnungGenerator::class)->generate($storno);

        $this->assertStringContainsString('>-1071.00</cbc:PayableAmount>', $xml);
    }

    public function test_a_credit_note_381_states_positive_amounts(): void {
        $invoice = $this->issuedInvoice($this->customer('DE811569869'));
        $invoice->update(['status' => InvoiceStatus::Paid, 'paid_on' => now()]);
        $credit = app(InvoiceGenerator::class)->creditNoteFor($invoice->refresh());
        $credit = app(InvoiceIssueService::class)->issue($credit)->refresh();

        $xml = app(XRechnungGenerator::class)->generate($credit);

        $this->assertStringContainsString('381', $xml);
        $this->assertDoesNotMatchRegularExpression('/<cbc:(PayableAmount|TaxInclusiveAmount|CreditedQuantity|InvoicedQuantity)[^>]*>-/', $xml);
    }

    /** BG-21/BG-28: Der gespiegelte Rabatt ist negativ und geht als Zuschlag hinaus; BT-25 nennt die stornierte Rechnung. */
    public function test_the_xrechnung_of_a_cancellation_states_mirrored_discounts_as_charges_and_names_the_original(): void {
        $invoice = $this->discountedInvoice($this->domesticCustomer());
        $storno = app(InvoiceIssueService::class)->issue(app(InvoiceGenerator::class)->cancellationFor($invoice))->refresh();
        $this->assertSame(['-810.00', '-153.90', '-963.90'], [$storno->subtotal?->getAmount(), $storno->tax_amount?->getAmount(), $storno->total?->getAmount()]);

        $xpath = $this->xpath(app(XRechnungGenerator::class)->generate($storno));

        $this->assertSame('380', $xpath->evaluate('string(/*/cbc:InvoiceTypeCode)'));
        $this->assertSame($invoice->number, $xpath->evaluate('string(/*/cac:BillingReference/cac:InvoiceDocumentReference/cbc:ID)'));
        $this->assertSame('-900.00', $xpath->evaluate('string(/*/cac:InvoiceLine/cbc:LineExtensionAmount)'));
        $this->assertSame(['true', '100.00'], [
            $xpath->evaluate('string(/*/cac:InvoiceLine/cac:AllowanceCharge/cbc:ChargeIndicator)'),
            $xpath->evaluate('string(/*/cac:InvoiceLine/cac:AllowanceCharge/cbc:Amount)'),
        ]);
        $this->assertSame(['true', '90.00'], [
            $xpath->evaluate('string(/*/cac:AllowanceCharge/cbc:ChargeIndicator)'),
            $xpath->evaluate('string(/*/cac:AllowanceCharge/cbc:Amount)'),
        ]);
        $this->assertSame(['-810.00', '-153.90', '-963.90'], $this->statedTotals($xpath));
    }

    /** Die 381 kehrt das Vorzeichen selbst um: Mengen, Beträge und Rabatte stehen positiv, die Summen entsprechen dem Beleg. */
    public function test_a_credit_note_381_with_discounts_states_them_as_allowances(): void {
        $invoice = $this->discountedInvoice($this->domesticCustomer());
        $invoice->update(['status' => InvoiceStatus::Paid, 'paid_on' => now()]);
        $credit = app(InvoiceIssueService::class)->issue(app(InvoiceGenerator::class)->creditNoteFor($invoice->refresh()))->refresh();
        $this->assertSame(['-810.00', '-153.90', '-963.90'], [$credit->subtotal?->getAmount(), $credit->tax_amount?->getAmount(), $credit->total?->getAmount()]);
        $generator = app(XRechnungGenerator::class);

        $xpath = $this->xpath($generator->generate($credit));

        $this->assertSame('381', $xpath->evaluate('string(/*/cbc:CreditNoteTypeCode)'));
        $this->assertSame($invoice->number, $xpath->evaluate('string(/*/cac:BillingReference/cac:InvoiceDocumentReference/cbc:ID)'));
        $this->assertSame(['4.00', '900.00'], [
            $xpath->evaluate('string(/*/cac:CreditNoteLine/cbc:CreditedQuantity)'),
            $xpath->evaluate('string(/*/cac:CreditNoteLine/cbc:LineExtensionAmount)'),
        ]);
        $this->assertSame(['false', '100.00'], [
            $xpath->evaluate('string(/*/cac:CreditNoteLine/cac:AllowanceCharge/cbc:ChargeIndicator)'),
            $xpath->evaluate('string(/*/cac:CreditNoteLine/cac:AllowanceCharge/cbc:Amount)'),
        ]);
        $this->assertSame(['false', '90.00'], [
            $xpath->evaluate('string(/*/cac:AllowanceCharge/cbc:ChargeIndicator)'),
            $xpath->evaluate('string(/*/cac:AllowanceCharge/cbc:Amount)'),
        ]);
        $this->assertSame(['810.00', '153.90', '963.90'], $this->statedTotals($xpath));
        // Auch in CII (ZUGFeRD nutzt denselben Aufbau) steht kein Betrag und keine Menge negativ.
        $this->assertDoesNotMatchRegularExpression('/>-\d/', $generator->generate($credit, XRechnungSyntax::Cii));
    }

    /** Zuschläge am Stornobeleg und die positive 381 gegen die Regeln der EN 16931 und der XRechnung (BR-CO-10 bis -17, BR-S-08/09). */
    public function test_mirrored_documents_with_discounts_pass_the_kosit_rules(): void {
        $kosit = new KositValidator;
        if (! $kosit->isAvailable()) {
            $this->markTestSkipped('KoSIT-Validator (Java + JAR) ist nicht verfügbar.');
        }
        $customer = $this->domesticCustomer();
        $storno = app(InvoiceIssueService::class)->issue(app(InvoiceGenerator::class)->cancellationFor($this->discountedInvoice($customer)))->refresh();
        $paid = $this->discountedInvoice($customer);
        $paid->update(['status' => InvoiceStatus::Paid, 'paid_on' => now()]);
        $credit = app(InvoiceIssueService::class)->issue(app(InvoiceGenerator::class)->creditNoteFor($paid->refresh()))->refresh();
        $generator = app(XRechnungGenerator::class);

        foreach (['Storno' => $storno, 'Korrektur' => $credit] as $label => $document) {
            foreach ([XRechnungSyntax::Ubl, XRechnungSyntax::Cii] as $syntax) {
                $result = $kosit->validate($generator->generate($document, $syntax));
                $this->assertTrue($result->isAccepted(), $label . ' ' . $syntax->value . ': ' . implode("\n", array_map('strval', $result->getErrors())));
            }
        }
    }

    /** Der Preflight vergleicht die Summen der gebauten E-Rechnung mit dem Beleg, nicht nur den Beleg mit sich selbst. */
    public function test_the_preflight_rejects_an_e_invoice_whose_totals_differ_from_the_document(): void {
        $invoice = $this->issuedInvoice($this->customer('DE811569869'));
        $generator = app(XRechnungGenerator::class);
        $this->assertSame([], $generator->preflight($invoice)['errors']);

        // Regelsteuer an einer Position eines Belegs ohne Steuer: Die E-Rechnung wiese 85,50 Steuer aus, der Beleg keine.
        // Das Ausstellen hat den Satz der Position auf 0 % gestellt; ohne eigenen Satz griffe vorher BR-S-05.
        $invoice->items()->where('position', 1)->toBase()->update(['tax_category' => 'S', 'tax_rate' => '19.00']);

        $this->assertContains((string) __('invoicing.einvoice.error.totals_mismatch'), $generator->preflight(Invoice::query()->findOrFail($invoice->id))['errors']);
    }

    private function domesticCustomer(): Customer {
        $customer = $this->customer(null);
        $customer->forceFill(['is_reverse_charge_recipient' => false])->save();

        return $customer;
    }

    /** 4 × 250,00 mit 10 % Positionsrabatt und 10 % Belegrabatt: 810,00 + 153,90 = 963,90. */
    private function discountedInvoice(Customer $customer): Invoice {
        $invoice = app(InvoiceGenerator::class)->emptyDraft($customer);
        $invoice->items()->create(['organization_id' => $this->organization->id, 'description' => 'Trockenbau', 'quantity' => '4', 'unit' => 'Std.',
            'unit_price' => '250.00', 'discount_percent' => '10.00', 'tax_rate' => '19.00', 'service_date' => '2026-10-15', 'position' => 1]);
        $invoice->discount_percent = '10';
        $invoice->load('items');
        $invoice->recalculate();
        $invoice->save();
        $invoice = app(InvoiceIssueService::class)->issue($invoice->refresh())->refresh();
        $this->assertSame(['810.00', '153.90', '963.90'], [$invoice->subtotal?->getAmount(), $invoice->tax_amount?->getAmount(), $invoice->total?->getAmount()]);

        return $invoice;
    }

    private function xpath(string $xml): \DOMXPath {
        $dom = new \DOMDocument;
        $this->assertTrue($dom->loadXML($xml));
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('cac', 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2');
        $xpath->registerNamespace('cbc', 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2');

        return $xpath;
    }

    /** @return list<string> Netto (BT-109), Steuer (BT-110) und Zahlbetrag (BT-115) der UBL-Datei */
    private function statedTotals(\DOMXPath $xpath): array {
        return [
            $xpath->evaluate('string(/*/cac:LegalMonetaryTotal/cbc:TaxExclusiveAmount)'),
            $xpath->evaluate('string(/*/cac:TaxTotal/cbc:TaxAmount)'),
            $xpath->evaluate('string(/*/cac:LegalMonetaryTotal/cbc:PayableAmount)'),
        ];
    }
}
