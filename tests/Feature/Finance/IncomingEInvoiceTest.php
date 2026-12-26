<?php
/*
 * Created on   : Wed Jul 08 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : IncomingEInvoiceTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace Tests\Feature\Finance;

use App\Enums\Document\DocumentType;
use App\Enums\Invoicing\{IncomingEInvoiceStatus, InvoiceStatus};
use App\Enums\Whistleblowing\AttachmentScanStatus;
use App\Models\Customer\Customer;
use App\Models\Document\Document;
use App\Models\Invoicing\Invoice;
use App\Models\Platform\User;
use App\Services\Invoicing\EInvoice\IncomingEInvoiceService;
use App\Services\Security\Scanning\ScanDriver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\Concerns\{GeneratesIncomingEInvoices, WithOrganization};
use Tests\TestCase;

/**
 * Nachtrag 045b: Eingangs-E-Rechnung — Parse-Roundtrip (eigener
 * XRechnung-Generator → Parser), Upload → Document-Ablage (Typ Rechnung) +
 * Detailansicht mit Positionen; Nicht-E-Rechnungen werden abgewiesen.
 */
final class IncomingEInvoiceTest extends TestCase {
    use GeneratesIncomingEInvoices;
    use RefreshDatabase;
    use WithOrganization;

    private User $admin;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        $this->organization->update(['settings' => ['einvoice' => [
            'seller_name' => 'Lieferant GmbH',
            'street' => 'Musterstraße 1',
            'zip' => '12345',
            'city' => 'Berlin',
            'country' => 'DE',
            'vat_id' => 'DE123456789',
            'contact_name' => 'Max Muster',
            'contact_email' => 'rechnung@lieferant.example',
            'contact_phone' => '+49 30 123456',
            'iban' => 'DE89370400440532013000',
            'bic' => 'COBADEFFXXX',
            'account_holder' => 'Lieferant GmbH',
            'payment_terms_days' => 14,
        ]]]);
        $this->admin = User::factory()->admin()->create(['organization_id' => $this->organization->id]);
    }

    /** Erzeugt eine echte XRechnung über den Ausgangs-Generator (Roundtrip). */
    private function sampleXml(): string {
        $customer = Customer::create([
            'organization_id' => $this->organization->id,
            'name' => 'ACME GmbH',
            'currency' => 'EUR',
            'email' => 'buchhaltung@acme.example',
            'address_street' => 'Kundenweg 7',
            'address_zip' => '54321',
            'address_city' => 'Hamburg',
            'country' => 'DE',
            'buyer_reference' => '991-12345-73',
            'created_by' => $this->admin->id,
        ]);

        $invoice = Invoice::create([
            'organization_id' => $this->organization->id,
            'customer_id' => $customer->id,
            'number' => 'ER-2026-0042',
            'status' => InvoiceStatus::Issued,
            'issued_on' => '2026-06-01',
            'due_on' => '2026-06-15',
            'currency' => 'EUR',
            'tax_rate' => '19.00',
            'created_by' => $this->admin->id,
        ]);
        $invoice->items()->create([
            'organization_id' => $this->organization->id,
            'description' => 'Wartungspauschale',
            'quantity' => '2.00',
            'unit' => 'Std.',
            'unit_price' => '100.00',
            'position' => 1,
        ]);
        $invoice->load('items');
        $invoice->recalculate();
        $invoice->save();

        return $this->incomingXml($invoice);
    }

    /**
     * Dateisicherheitsprüfung im Eingang (Vollscan 2026-09-15, `P6-37`):
     * Schritt 3 der dokumentierten Eingangsverarbeitung fehlte. Eine
     * abgewiesene Datei darf weder als Eingang noch als Dokument entstehen.
     */
    public function test_infected_upload_is_rejected_without_storing_anything(): void {
        app()->instance(ScanDriver::class, new class implements ScanDriver {
            public function scan(string $absolutePath, ?string $mime): ?AttachmentScanStatus {
                return AttachmentScanStatus::Rejected;
            }
        });

        $result = app(IncomingEInvoiceService::class)
            ->storeIncoming($this->admin, $this->sampleXml(), 'application/xml');

        $this->assertSame('infected', $result['status']);
        $this->assertNull($result['incoming']);
        $this->assertSame(0, \App\Models\Invoicing\IncomingEInvoice::query()->withoutGlobalScopes()->count());
        $this->assertSame(0, Document::query()->withoutGlobalScopes()->count());
    }

    /** Ohne Urteil (kein Scanner konfiguriert) läuft der Eingang weiter. */
    public function test_upload_passes_when_the_scanner_gives_no_verdict(): void {
        app()->instance(ScanDriver::class, new class implements ScanDriver {
            public function scan(string $absolutePath, ?string $mime): ?AttachmentScanStatus {
                return null;
            }
        });

        $result = app(IncomingEInvoiceService::class)
            ->storeIncoming($this->admin, $this->sampleXml(), 'application/xml');

        $this->assertSame('created', $result['status']);
    }

    public function test_duplicate_upload_is_rejected_and_review_workflow_works(): void {
        $xml = $this->sampleXml();

        // Erstupload: Prüfbereich-Datensatz mit Hash + Herkunft (MVP-165).
        $this->actingAs($this->admin)->post(route('finance.incoming-invoices.store'), [
            'file' => \Illuminate\Http\UploadedFile::fake()->createWithContent('rechnung.xml', $xml),
        ])->assertRedirect();

        $incoming = \App\Models\Invoicing\IncomingEInvoice::query()->firstOrFail();
        $this->assertSame(hash('sha256', $xml), $incoming->sha256);
        $this->assertSame('upload', $incoming->source);
        $this->assertSame(IncomingEInvoiceStatus::Received, $incoming->status);
        $this->assertSame('ER-2026-0042', $incoming->summary['number']);

        // Dublette: identischer Inhalt wird abgewiesen (kein zweites Document).
        $documents = \App\Models\Document\Document::query()->count();
        $this->actingAs($this->admin)->post(route('finance.incoming-invoices.store'), [
            'file' => \Illuminate\Http\UploadedFile::fake()->createWithContent('kopie.xml', $xml),
        ])->assertRedirect(route('finance.incoming-invoices.show', $incoming->document));
        $this->assertSame($documents, \App\Models\Document\Document::query()->count());
        $this->assertSame(1, \App\Models\Invoicing\IncomingEInvoice::query()->count());

        // Workflow (MVP-167): Zahlungsfreigabe erst NACH fachlicher Freigabe.
        $this->actingAs($this->admin)
            ->post(route('finance.incoming-invoices.decide', $incoming), ['decision' => 'payment_released'])
            ->assertSessionHas('error');
        $this->assertSame(IncomingEInvoiceStatus::Received, $incoming->fresh()->status);

        $this->actingAs($this->admin)
            ->post(route('finance.incoming-invoices.decide', $incoming), ['decision' => 'approved'])
            ->assertSessionHas('success');
        $this->assertSame(IncomingEInvoiceStatus::Approved, $incoming->fresh()->status);

        $this->actingAs($this->admin)
            ->post(route('finance.incoming-invoices.decide', $incoming), ['decision' => 'payment_released'])
            ->assertSessionHas('success');
        $this->assertSame(IncomingEInvoiceStatus::PaymentReleased, $incoming->fresh()->status);

        // Ablehnung braucht eine Anmerkung.
        $second = \App\Models\Invoicing\IncomingEInvoice::query()->create([
            'organization_id' => $incoming->organization_id,
            'document_id' => $incoming->document_id,
            'sha256' => str_repeat('a', 64),
            'source' => 'upload',
            'received_at' => now(),
        ]);
        $this->actingAs($this->admin)
            ->post(route('finance.incoming-invoices.decide', $second), ['decision' => 'rejected'])
            ->assertSessionHasErrors('note');
    }

    /** Der Prüfstand ist ein Enum: Rückfrage wiederholbar, Meldung und Audit tragen den Rohwert, die Seite das Label. */
    public function test_review_decisions_follow_the_status_enum(): void {
        $this->actingAs($this->admin)->post(route('finance.incoming-invoices.store'), [
            'file' => UploadedFile::fake()->createWithContent('rechnung.xml', $this->sampleXml()),
        ])->assertRedirect();
        $incoming = \App\Models\Invoicing\IncomingEInvoice::query()->firstOrFail();
        $document = Document::query()->findOrFail($incoming->document_id);
        $decide = fn (string $decision, ?string $note = null) => $this->actingAs($this->admin)
            ->post(route('finance.incoming-invoices.decide', $incoming), ['decision' => $decision, 'note' => $note]);

        $decide('question', 'Bestellnummer fehlt')->assertSessionHas('success');
        $decide('question', 'Lieferschein fehlt auch')->assertSessionHas('success');
        $this->assertSame(IncomingEInvoiceStatus::Question, $incoming->fresh()->status);
        $this->assertSame('Lieferschein fehlt auch', $incoming->fresh()->decision_note);

        $decide('payment_released')->assertSessionHas('error', 'Übergang question → payment_released ist nicht zulässig.');

        $decide('approved')->assertSessionHas('success');
        $decide('approved')->assertSessionHas('error');
        $this->assertSame(
            ['to' => 'approved'],
            \App\Models\Audit\AuditLog::query()->where('event', 'incoming_einvoice.decided')->latest('id')->firstOrFail()->changes,
        );

        $this->actingAs($this->admin)->get(route('finance.incoming-invoices.show', $document))
            ->assertOk()
            ->assertSee('Fachlich freigegeben')
            ->assertSee(route('finance.incoming-invoices.transfer', $incoming), false);

        $decide('rejected', 'Doppelt berechnet')->assertSessionHas('success');
        $this->actingAs($this->admin)->get(route('finance.incoming-invoices.show', $document))
            ->assertOk()
            ->assertDontSee(route('finance.incoming-invoices.transfer', $incoming), false);
        $decide('approved')->assertSessionHas('error');
    }

    public function test_incoming_validation_reports_schema_and_kosit(): void {
        $service = app(IncomingEInvoiceService::class);

        $result = $service->validateXml($this->sampleXml());
        // Sample ist bewusst minimal — entscheidend: die Prüfung LÄUFT und
        // liefert einen strukturierten, transparenten Bericht.
        $this->assertIsBool($result['schema_checked']);
        $this->assertIsBool($result['kosit_available']);
        if (! $result['kosit_available']) {
            $this->assertNull($result['kosit_valid']);
        }

        // Kaputtes XML: kein Schema-Treffer, KoSIT (falls da) lehnt ab.
        $broken = $service->validateXml('<?xml version="1.0"?><Invoice xmlns="urn:oasis:names:specification:ubl:schema:xsd:Invoice-2"><Broken/></Invoice>');
        if ($broken['schema_checked']) {
            $this->assertNotSame([], $broken['schema_errors']);
        }
        if ($broken['kosit_available']) {
            $this->assertFalse($broken['kosit_valid']);
        }
    }

    /**
     * Toolkit-Audit 2026-09: Der Eingang prüfte nur gegen das UBL-Schema —
     * jede ZUGFeRD-/CII-Rechnung lief ohne XSD-Prüfung durch.
     */
    public function test_incoming_cii_invoice_is_checked_against_the_cii_schema(): void {
        $broken = app(IncomingEInvoiceService::class)->validateXml(
            '<?xml version="1.0"?><rsm:CrossIndustryInvoice xmlns:rsm="urn:un:unece:uncefact:data:standard:CrossIndustryInvoice:100"><rsm:Broken/></rsm:CrossIndustryInvoice>'
        );

        $this->assertTrue($broken['schema_checked']);
        $this->assertNotSame([], $broken['schema_errors']);
    }

    /**
     * Befund 2026-10-18: ZUGFeRD 1.0 trifft im KoSIT-Validator kein Szenario —
     * jeder Lauf kostete einen JVM-Start und endete „abgelehnt“ ohne Meldung.
     */
    public function test_legacy_zugferd_profile_skips_the_kosit_check(): void {
        $xml = '<?xml version="1.0"?><rsm:CrossIndustryDocument xmlns:rsm="urn:ferd:CrossIndustryDocument:invoice:1p0"><rsm:HeaderExchangedDocument/></rsm:CrossIndustryDocument>';

        $started = microtime(true);
        $result = app(IncomingEInvoiceService::class)->validateXml($xml, \ERechnungToolkit\Enums\ERechnungProfile::ZUGFERD1_COMFORT);

        $this->assertFalse($result['kosit_applicable']);
        $this->assertFalse($result['kosit_available']);
        $this->assertNull($result['kosit_valid']);
        $this->assertNull($result['kosit_scenario']);
        $this->assertSame([], $result['kosit_errors']);
        $this->assertFalse($result['schema_checked']);
        $this->assertLessThan(3.0, microtime(true) - $started, 'Kein JVM-Start für ein Altformat');
    }

    public function test_legacy_profile_adds_a_deviation_hint(): void {
        $service = app(IncomingEInvoiceService::class);
        $summary = [
            'recognition' => \App\Enums\Invoicing\IncomingInvoiceRecognition::Structured->value,
            'net' => '100.00', 'tax' => '19.00', 'gross' => '119.00', 'seller_vat' => 'DE123456789',
        ];

        $this->assertSame([], $service->deviations($summary));
        $hints = $service->deviations($summary + ['profile_legacy' => true]);
        $this->assertCount(1, $hints);
        $this->assertStringContainsString('ZUGFeRD 1.0', $hints[0]);
    }

    /** Eine Ablehnung ohne Einzelmeldungen zeigte bisher nur eine leere Liste. */
    public function test_show_explains_kosit_results_without_messages(): void {
        $this->actingAs($this->admin)->post(route('finance.incoming-invoices.store'), [
            'file' => UploadedFile::fake()->createWithContent('rechnung.xml', $this->sampleXml()),
        ]);
        $document = Document::query()->where('document_type', DocumentType::Invoice->value)->firstOrFail();
        $incoming = \App\Models\Invoicing\IncomingEInvoice::query()->firstOrFail();
        $base = ['schema_checked' => false, 'schema_errors' => [], 'kosit_applicable' => true, 'kosit_available' => true, 'kosit_valid' => false, 'kosit_scenario' => null, 'kosit_errors' => []];
        $show = function (array $validation) use ($incoming, $document): \Illuminate\Testing\TestResponse {
            $incoming->forceFill(['summary' => array_merge((array) $incoming->summary, ['validation' => $validation])])->save();

            return $this->actingAs($this->admin)->get(route('finance.incoming-invoices.show', $document))->assertOk();
        };

        $show($base)->assertSee('kein passendes Prüfszenario');
        $show([...$base, 'kosit_applicable' => false, 'kosit_available' => false])->assertSee('KoSIT-Prüfung nicht anwendbar');
        $show([...$base, 'kosit_valid' => true, 'kosit_scenario' => 'EN16931 XRechnung (UBL Invoice)'])
            ->assertSee('KoSIT-Prüfung bestanden.')
            ->assertSee('EN16931 XRechnung (UBL Invoice)');
    }

    public function test_parse_roundtrip_extracts_core_fields(): void {
        $service = app(IncomingEInvoiceService::class);

        $parsed = $service->parse($this->sampleXml(), 'application/xml');
        $this->assertNotNull($parsed);

        $summary = $service->summary($parsed);
        $this->assertSame('ER-2026-0042', $summary['number']);
        $this->assertSame('Lieferant GmbH', $summary['seller']);
        $this->assertSame('EUR', $summary['currency']);
        $this->assertEqualsWithDelta(238.0, (float) $summary['gross'], 0.01);
        $this->assertSame(1, $summary['lines']);
    }

    /** @return array<string, array{string, string, bool}> */
    public static function utf16Variants(): array {
        return [
            'UTF-16LE mit BOM' => ['UTF-16LE', 'UTF-16', true],
            'UTF-16LE ohne BOM' => ['UTF-16LE', 'UTF-16LE', false],
            'UTF-16BE mit BOM' => ['UTF-16BE', 'UTF-16', true],
            'UTF-16BE ohne BOM' => ['UTF-16BE', 'UTF-16BE', false],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('utf16Variants')]
    public function test_utf16_invoice_is_recognised_and_parsed(string $encoding, string $declared, bool $bom): void {
        $service = app(IncomingEInvoiceService::class);
        $xml = preg_replace('/encoding="[^"]+"/', 'encoding="' . $declared . '"', $this->sampleXml(), 1);
        $bytes = mb_convert_encoding((string) $xml, $encoding, 'UTF-8');
        if ($bom) {
            $bytes = \CommonToolkit\Helper\Data\StringHelper::prependBom($bytes, $encoding);
        }

        $parsed = $service->parse($bytes, 'application/xml');
        $this->assertNotNull($parsed, 'UTF-16 is read as XML, whatever the byte order');
        $this->assertSame('ER-2026-0042', $service->summary($parsed)['number']);
        $this->assertSame($bytes, $service->extractXml($bytes, 'application/xml'), 'The original bytes stay untouched');
        $this->assertSame([], $service->validateXml($bytes, $parsed->getProfile())['schema_errors']);
    }

    public function test_parse_rejects_non_invoice_content(): void {
        $service = app(IncomingEInvoiceService::class);

        $this->assertNull($service->parse('Hallo Welt', 'text/plain'));
        $this->assertNull($service->parse('<?xml version="1.0"?><foo/>', 'application/xml'));
    }

    public function test_upload_stores_document_and_show_renders_positions(): void {
        $xml = $this->sampleXml();
        $file = UploadedFile::fake()->createWithContent('rechnung.xml', $xml);

        $response = $this->actingAs($this->admin)->post(route('finance.incoming-invoices.store'), ['file' => $file]);

        $document = Document::query()->where('document_type', DocumentType::Invoice->value)->firstOrFail();
        $response->assertRedirect(route('finance.incoming-invoices.show', $document));
        $this->assertStringContainsString('ER-2026-0042', (string) $document->title);

        $this->actingAs($this->admin)->get(route('finance.incoming-invoices.show', $document))
            ->assertOk()
            ->assertSee('ER-2026-0042')
            ->assertSee('Wartungspauschale');

        // Liste zeigt den Eintrag.
        $this->actingAs($this->admin)->get(route('finance.incoming-invoices.index'))
            ->assertOk()
            ->assertSee('ER-2026-0042');
    }

    /** Was der Leser nicht zuordnen konnte, steht am Eingang statt still ersetzt zu werden. */
    public function test_reader_notices_are_shown_at_the_incoming_invoice(): void {
        $xml = str_replace('unitCode="HUR"', 'unitCode="Std."', $this->sampleXml());

        $result = app(IncomingEInvoiceService::class)->storeIncoming($this->admin, $xml, 'application/xml');

        $this->assertSame('created', $result['status']);
        $notices = (array) data_get($result['incoming']?->summary, 'notices');
        $this->assertCount(1, $notices);
        $this->assertStringContainsString('Mengeneinheit ist kein Code nach UN/ECE Rec 20', $notices[0]);
        $this->actingAs($this->admin)->get(route('finance.incoming-invoices.show', $result['document']))->assertOk()->assertSee($notices[0]);
    }

    /** Ohne abbildbare Belegwährung hinge jeder Betrag an einer geratenen: keine E-Rechnung, kein Fehler. */
    public function test_invoice_in_an_unknown_currency_is_not_read(): void {
        $xml = str_replace(['currencyID="EUR"', '>EUR<'], ['currencyID="QQQ"', '>QQQ<'], $this->sampleXml());

        $this->assertNull(app(IncomingEInvoiceService::class)->parse($xml, 'application/xml'));
        $this->assertSame('unreadable', app(IncomingEInvoiceService::class)->storeIncoming($this->admin, $xml, 'application/xml')['status']);
    }

    public function test_upload_rejects_non_einvoice(): void {
        $file = UploadedFile::fake()->createWithContent('brief.xml', '<?xml version="1.0"?><brief>Hallo</brief>');

        $this->actingAs($this->admin)->post(route('finance.incoming-invoices.store'), ['file' => $file])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame(0, Document::query()->where('document_type', DocumentType::Invoice->value)->count());
    }

    /** Eine XRechnung erscheint als lesbare Rechnung, nie als Markup des Absenders. */
    public function test_xml_invoice_preview_is_a_sandboxed_rendering(): void {
        $this->actingAs($this->admin)->post(route('finance.incoming-invoices.store'), [
            'file' => UploadedFile::fake()->createWithContent('rechnung.xml', $this->sampleXml()),
        ])->assertRedirect();
        $document = Document::query()->where('document_type', DocumentType::Invoice->value)->sole();
        $previewUrl = route('finance.incoming-invoices.preview', $document);

        $this->get(route('finance.incoming-invoices.show', $document))->assertOk()->assertSee('<iframe src="' . $previewUrl . '"', false);
        $response = $this->get($previewUrl)->assertOk()
            ->assertHeader('Content-Type', 'text/html; charset=UTF-8')
            ->assertSee('ER-2026-0042')
            ->assertSee('Wartungspauschale')
            ->assertDontSee('<?xml', false);
        $this->assertStringStartsWith('sandbox;', (string) $response->headers->get('Content-Security-Policy'));
    }
}
