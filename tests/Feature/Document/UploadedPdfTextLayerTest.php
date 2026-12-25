<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : UploadedPdfTextLayerTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Document;

use App\Enums\Document\DocumentTextFailure;
use App\Exceptions\DocumentTextUnavailableException;
use App\Services\Document\DocumentTextExtractor;
use App\Services\Invoicing\InvoicePdfImportService;
use CommonToolkit\Helper\FileSystem\File;
use Dompdf\Dompdf;
use PDFToolkit\Registries\PDFReaderRegistry;
use ReflectionProperty;
use Tests\TestCase;

/**
 * Ein Upload liegt ohne Endung (`/tmp/phpXXXXXX`); bis pdf-toolkit 0.38 galt
 * eine Text-PDF dort als Scan und ging in die OCR. Weißer Text steht nur in
 * der Textebene, die OCR sieht ihn nicht. Namen und Nummern sind erfunden.
 */
final class UploadedPdfTextLayerTest extends TestCase {
    private const string HIDDEN = 'Textebene-Kennung-7Q4';

    private static function pdf(): string {
        $dompdf = new Dompdf;
        $dompdf->loadHtml('<!doctype html><html lang="de"><body>'
            . '<p>Beispiel Bürotechnik GmbH · Lindenweg 4 · 34117 Kassel</p>'
            . '<p>Rechnung</p><p>Rechnungsnummer: RE-2026-0815</p><p>Rechnungsdatum: 15.12.2026</p>'
            . '<p>Nettobetrag 400,00 EUR</p><p>zzgl. 19 % USt 76,00 EUR</p><p>Gesamtbetrag 476,00 EUR</p>'
            . '<p style="color:#ffffff">' . self::HIDDEN . '</p>'
            . '</body></html>');
        $dompdf->render();

        return (string) $dompdf->output();
    }

    public function test_invoice_import_reads_the_text_layer_of_an_upload_without_extension(): void {
        $result = File::withTemp(self::pdf(), static fn (string $path): array => app(InvoicePdfImportService::class)->extract($path, 'pdf', 'application/pdf', withText: true), 'php');

        $this->assertSame('pdftotext', $result['reader']);
        $this->assertFalse($result['ocr_used']);
        $this->assertStringContainsString(self::HIDDEN, (string) $result['text']);
        $this->assertSame('RE-2026-0815', $result['number']);
    }

    public function test_document_text_reads_the_text_layer_of_an_upload_without_extension(): void {
        $text = File::withTemp(self::pdf(), static fn (string $path): string => app(DocumentTextExtractor::class)->extractFile($path, 'rechnung.pdf', 'application/pdf'), 'php');

        $this->assertStringContainsString(self::HIDDEN, $text);
    }

    /** Kein OCR-Reader lief durch: der Nachlauf soll es erneut versuchen, „leer“ wäre endgültig. */
    public function test_failed_text_recognition_is_not_reported_as_an_empty_document(): void {
        $blank = new Dompdf;
        $blank->loadHtml('<!doctype html><html lang="de"><body>&nbsp;</body></html>');
        $blank->render();
        $registry = PDFReaderRegistry::getInstance();
        // Ohne einen einzigen Reader — wie auf einem Server ohne OCR-Werkzeug.
        (new ReflectionProperty($registry, 'readerClasses'))->setValue($registry, []);

        try {
            $reason = File::withTemp((string) $blank->output(), static function (string $path): ?DocumentTextFailure {
                try {
                    app(DocumentTextExtractor::class)->extractFile($path, 'scan.pdf', 'application/pdf');
                } catch (DocumentTextUnavailableException $e) {
                    return $e->reason;
                }

                return null;
            }, 'leer-', 'pdf');
        } finally {
            PDFReaderRegistry::resetInstance();
        }

        $this->assertSame(DocumentTextFailure::Failed, $reason);
        $this->assertTrue($reason->retryable());
    }
}
