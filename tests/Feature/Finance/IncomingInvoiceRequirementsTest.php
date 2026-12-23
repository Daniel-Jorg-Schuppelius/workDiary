<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : IncomingInvoiceRequirementsTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace Tests\Feature\Finance;

use App\Enums\Document\{DocumentTextFailure, DocumentType};
use App\Enums\Invoicing\{IncomingEInvoiceStatus, IncomingInvoiceRecognition};
use App\Models\Document\{Document, DocumentVersionText};
use App\Models\Invoicing\IncomingEInvoice;
use App\Models\Platform\{Organization, User};
use App\Services\Billing\Sepa\PaymentProposalService;
use App\Services\Document\DocumentService;
use App\Services\Invoicing\Requirements\IncomingInvoiceRequirements;
use CommonToolkit\Helper\Data\CryptoHelper;
use Dompdf\Dompdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Pflichtangaben am Rechnungseingang (Feature 208, MVP-2079): beim Eingang
 * aus dem Text der Erkennung, auf Klick und bei neuer Dokumentfassung in der
 * Warteschlange, ohne Sperre. Namen und Nummern sind erfunden.
 */
class IncomingInvoiceRequirementsTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $admin;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization(['name' => 'Musterfirma GmbH']);
        $this->organization->update(['settings' => ['einvoice' => [
            'seller_name' => 'Musterfirma GmbH', 'street' => 'Hauptstraße 1', 'zip' => '10115', 'city' => 'Berlin', 'vat_id' => 'DE271828180',
        ]]]);
        $this->admin = $this->orgAdmin();
    }

    private static function invoiceText(string $number, string $supplied): string {
        return implode("\n", [
            'Beispiel Bürotechnik GmbH · Lindenweg 4 · 34117 Kassel',
            '',
            'Musterfirma GmbH',
            'Hauptstraße 1',
            '10115 Berlin',
            '',
            'Rechnung',
            'Rechnungsnummer: ' . $number,
            'Rechnungsdatum: 15.12.2026',
            'Leistungsdatum: ' . $supplied,
            '2 Stk. Toner schwarz 100,00',
            'Nettobetrag 400,00 EUR',
            'zzgl. 19 % USt 76,00 EUR',
            'Gesamtbetrag 476,00 EUR',
            'USt-IdNr.: DE123456788',
        ]);
    }

    private static function pdf(string $text): string {
        $dompdf = new Dompdf;
        $paragraphs = array_map(static fn (string $line): string => '<p>' . htmlspecialchars($line === '' ? ' ' : $line) . '</p>', explode("\n", $text));
        $dompdf->loadHtml('<!doctype html><html lang="de"><body>' . implode('', $paragraphs) . '</body></html>');
        $dompdf->render();

        return (string) $dompdf->output();
    }

    private function receive(string $pdf): IncomingEInvoice {
        $this->actingAs($this->admin)->post(route('finance.incoming-invoices.store'), [
            'file' => UploadedFile::fake()->createWithContent('rechnung.pdf', $pdf),
        ])->assertRedirect();

        return IncomingEInvoice::query()->latest('id')->firstOrFail();
    }

    /** Eingang mit abgelegtem Original, ohne Erkennung. */
    private function stored(string $contents, IncomingInvoiceRecognition $recognition = IncomingInvoiceRecognition::None): IncomingEInvoice {
        $document = app(DocumentService::class)->createFromContents(null, $this->admin, [
            'title' => 'Probe', 'document_type' => DocumentType::Invoice->value,
        ], $contents, 'probe.pdf', 'application/pdf');

        return IncomingEInvoice::query()->create([
            'organization_id' => $this->organization->id,
            'document_id' => $document->id,
            'sha256' => (string) CryptoHelper::hash($contents),
            'source' => 'upload',
            'received_at' => now(),
            'status' => IncomingEInvoiceStatus::Received,
            'recognition' => $recognition,
        ]);
    }

    /** @return array<string, mixed> */
    private static function check(IncomingEInvoice $incoming): array {
        return (array) $incoming->requirements_check;
    }

    private static function versionOf(IncomingEInvoice $incoming): int {
        $document = $incoming->document;
        self::assertNotNull($document);

        return (int) $document->current_version_id;
    }

    /** @return array<string, array<string, mixed>> */
    private static function items(IncomingEInvoice $incoming): array {
        return array_column((array) ($incoming->requirements_check['items'] ?? []), null, 'key');
    }

    public function test_intake_checks_requirements_from_the_recognition_text(): void {
        $incoming = $this->receive(self::pdf(self::invoiceText('RE-2026-0815', '10.12.2026')));

        $check = self::check($incoming);
        $this->assertSame(IncomingInvoiceRequirements::CHECKED, $check['state'] ?? null);
        $this->assertSame(IncomingInvoiceRequirements::SOURCE_INTAKE, $check['source'] ?? null);
        $this->assertSame(self::versionOf($incoming), $check['document_version_id'] ?? null);
        $items = self::items($incoming);
        $this->assertSame('found', $items['invoice_number']['status']);
        $this->assertSame('found', $items['tax_id']['status']);
        $this->assertSame('found', $items['recipient']['status']);
        $this->assertSame('2026-12-10', $items['supply_date']['value']);
        $this->assertArrayNotHasKey(IncomingInvoiceRequirements::SUMMARY_KEY, (array) $incoming->summary);

        $this->actingAs($this->admin)->get(route('finance.incoming-invoices.show', $incoming->document))
            ->assertOk()
            ->assertSee('data-incoming-requirements="checked"', false)
            ->assertSee('data-requirement="tax_id" data-requirement-status="found"', false)
            ->assertSee(__('invoice_requirements.item.supply_date'));
    }

    public function test_missing_details_never_hold_the_payment(): void {
        $incoming = $this->receive(self::pdf("Rechnung\nRechnungsnummer: RE-2026-0901\nRechnungsdatum: 15.12.2026\nGesamtbetrag 476,00 EUR"));

        $this->assertSame('missing', self::items($incoming)['tax_id']['status']);
        $this->assertNull(app(PaymentProposalService::class)->paymentHold($incoming));
    }

    public function test_check_on_click_reads_the_stored_document_text(): void {
        $incoming = $this->stored(self::pdf('Scan ohne Text'));
        DocumentVersionText::query()->create([
            'document_version_id' => self::versionOf($incoming),
            'text' => self::invoiceText('RE-2026-0816', '10.12.2026'),
            'extracted_at' => now(),
        ]);

        $this->actingAs($this->admin)->get(route('finance.incoming-invoices.show', $incoming->document))
            ->assertOk()->assertSee('data-incoming-requirements="none"', false)->assertSee(__('invoice_requirements.action'));
        $this->actingAs($this->admin)->post(route('finance.incoming-invoices.requirements.check', $incoming))
            ->assertRedirect()->assertSessionHas('success');

        $incoming->refresh();
        $this->assertSame(IncomingInvoiceRequirements::CHECKED, self::check($incoming)['state'] ?? null);
        $this->assertSame(IncomingInvoiceRequirements::SOURCE_DOCUMENT, self::check($incoming)['source'] ?? null);
        $this->assertSame('RE-2026-0816', self::items($incoming)['invoice_number']['value']);
    }

    public function test_dms_limits_apply_without_new_ocr(): void {
        $incoming = $this->stored(self::pdf('Langer Scan'));
        DocumentVersionText::query()->create([
            'document_version_id' => self::versionOf($incoming),
            'text' => null,
            'extracted_at' => now(),
            'failure_reason' => DocumentTextFailure::TooManyPages,
        ]);

        $this->actingAs($this->admin)->post(route('finance.incoming-invoices.requirements.check', $incoming))->assertRedirect();

        $this->assertSame('too_many_pages', self::check($incoming->refresh())['state'] ?? null);
        $this->actingAs($this->admin)->get(route('finance.incoming-invoices.show', $incoming->document))
            ->assertOk()->assertSee(__('invoice_requirements.state.too_many_pages'));
    }

    public function test_new_document_version_runs_the_check_again(): void {
        $incoming = $this->receive(self::pdf(self::invoiceText('RE-2026-0817', '10.12.2026')));
        $first = (int) (self::check($incoming)['document_version_id'] ?? 0);
        $document = $incoming->document;
        $this->assertNotNull($document);

        $version = app(DocumentService::class)->addVersionFromContents($document, $this->admin, self::pdf(self::invoiceText('RE-2026-0817', '11.12.2026')), 'rechnung-korrigiert.pdf', 'application/pdf');
        $this->assertTrue(IncomingInvoiceRequirements::isStale($incoming->refresh()));

        $this->actingAs($this->admin)->get(route('finance.incoming-invoices.show', $incoming->document))->assertOk();

        $incoming->refresh();
        $this->assertNotSame($first, (int) $version->id);
        $this->assertSame((int) $version->id, self::check($incoming)['document_version_id'] ?? null);
        $this->assertSame(IncomingInvoiceRequirements::CHECKED, self::check($incoming)['state'] ?? null);
        $this->assertSame('2026-12-11', self::items($incoming)['supply_date']['value']);
    }

    public function test_structured_einvoice_gets_no_checklist(): void {
        $incoming = $this->stored(self::pdf('E-Rechnung'), IncomingInvoiceRecognition::Structured);

        $this->assertFalse(IncomingInvoiceRequirements::applies($incoming));
        $this->actingAs($this->admin)->post(route('finance.incoming-invoices.requirements.check', $incoming))
            ->assertRedirect()->assertSessionHas('error', __('invoice_requirements.flash.not_applicable'));
        $this->assertNull($incoming->refresh()->requirements_check);
        $this->actingAs($this->admin)->get(route('finance.incoming-invoices.show', $incoming->document))
            ->assertOk()->assertDontSee('data-incoming-requirements', false);
    }

    public function test_check_needs_billing_right_and_own_organization(): void {
        $incoming = $this->stored(self::pdf('Scan'));
        $this->actingAs($this->orgUser())->post(route('finance.incoming-invoices.requirements.check', $incoming))->assertForbidden();

        $other = Organization::factory()->create();
        $document = Document::query()->create([
            'organization_id' => $other->id, 'title' => 'Fremd', 'document_type' => DocumentType::Invoice->value,
            'status' => \App\Enums\Document\DocumentStatus::Active->value, 'created_by_user_id' => $this->admin->id,
        ]);
        $foreign = IncomingEInvoice::query()->withoutGlobalScopes()->create([
            'organization_id' => $other->id, 'document_id' => $document->id, 'sha256' => str_repeat('a', 64), 'source' => 'upload',
            'received_at' => now(), 'status' => IncomingEInvoiceStatus::Received, 'recognition' => IncomingInvoiceRecognition::None,
        ]);
        $this->actingAs($this->admin)->post(route('finance.incoming-invoices.requirements.check', $foreign))->assertNotFound();
        $this->assertNull($foreign->refresh()->requirements_check);
    }
}
