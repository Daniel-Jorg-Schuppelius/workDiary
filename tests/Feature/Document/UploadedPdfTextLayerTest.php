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
use CommonToolkit\Helper\FileSystem\{File, Folder};
use Dompdf\Dompdf;
use PDFToolkit\Helper\{PDFPageHelper, RasterLimit};
use PDFToolkit\Readers\TesseractReader;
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

    /** Eine Textseite, dahinter die Rechnung aus {@see pdf()} $scans-mal als Seitenbild. */
    private static function letterWithScans(int $scans): string {
        $image = Folder::withTemp(static function (string $dir): string {
            File::write($dir . '/rechnung.pdf', self::pdf());

            return base64_encode(File::read(PDFPageHelper::renderPages($dir . '/rechnung.pdf', $dir, dpi: 200)[0]));
        }, 'scan-');

        $dompdf = new Dompdf;
        $dompdf->loadHtml('<!doctype html><html lang="de"><head><style>@page { margin: 0 } img { width: 210mm; page-break-before: always }</style></head><body>'
            . '<p style="margin: 25mm">Guten Tag, anbei die Rechnung für den Monat Dezember.</p>'
            . str_repeat('<img src="data:image/png;base64,' . $image . '" alt="">', $scans)
            . '</body></html>');
        $dompdf->render();

        return (string) $dompdf->output();
    }

    private static function pdf(): string {
        $dompdf = new Dompdf;
        $dompdf->loadHtml('<!doctype html><html lang="de"><body>'
            . '<p>Beispiel Bürotechnik GmbH · Lindenweg 4 · 34117 Kassel</p>'
            . '<p>Rechnung</p><p>Rechnungsnummer: RE-2026-0483</p><p>Rechnungsdatum: 15.12.2026</p>'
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
        $this->assertSame('RE-2026-0483', $result['number']);
    }

    public function test_document_text_reads_the_text_layer_of_an_upload_without_extension(): void {
        $text = File::withTemp(self::pdf(), static fn (string $path): string => app(DocumentTextExtractor::class)->extractFile($path, 'rechnung.pdf', 'application/pdf'), 'php');

        $this->assertStringContainsString(self::HIDDEN, $text);
    }

    /** Anschreiben mit Textebene, Rechnung als Scan: bis pdf-toolkit 0.43 fehlte die gescannte Seite im Text. */
    public function test_a_scanned_invoice_behind_a_cover_letter_is_read(): void {
        if (! (new TesseractReader)->isAvailable()) {
            $this->markTestSkipped('tesseract fehlt');
        }

        $result = File::withTemp(self::letterWithScans(1), static fn (string $path): array => app(InvoicePdfImportService::class)->extract($path, 'pdf', 'application/pdf', withText: true), 'brief-', 'pdf');

        $this->assertStringContainsString('anbei die Rechnung', (string) $result['text']);
        $this->assertSame('RE-2026-0483', $result['number']);
        $this->assertSame('476.00', $result['gross']);
        $this->assertTrue($result['ocr_used']);
        $this->assertNotContains('pages_unread', $result['warnings']);
    }

    public function test_unread_pages_are_named_and_keep_the_remaining_text(): void {
        RasterLimit::configureMaxPages(1);
        $unread = [];

        try {
            [$result, $text] = File::withTemp(self::letterWithScans(2), static function (string $path) use (&$unread): array {
                return [
                    app(InvoicePdfImportService::class)->extract($path, 'pdf', 'application/pdf'),
                    app(DocumentTextExtractor::class)->extractFile($path, 'brief.pdf', 'application/pdf', $unread),
                ];
            }, 'brief-', 'pdf');
        } finally {
            RasterLimit::reset();
        }

        $this->assertContains('pages_unread', $result['warnings']);
        $this->assertStringContainsString('anbei die Rechnung', $text);
        $this->assertSame([2, 3], $unread);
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
