<?php
/*
 * Created on   : Sat Sep 20 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : DocumentTextExtractor.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Document;

use App\Enums\Attachments\MailFileFormat;
use App\Enums\Document\DocumentTextFailure;
use App\Exceptions\{DocumentTextUnavailableException, MailFileUnreadableException};
use App\Models\Document\DocumentVersion;
use App\Services\Attachments\Mail\MailFileReader;
use CommonToolkit\Helper\FileSystem\{File as ToolkitFile, Folder};
use CommonToolkit\Helper\Office\OfficeHelper;
use Illuminate\Support\Facades\Storage;
use PDFToolkit\Helper\PDFHelper;
use PDFToolkit\Readers\TesseractReader;
use PDFToolkit\Registries\PDFReaderRegistry;
use Throwable;

/**
 * Text einer Dokumentversion über das php-pdf-toolkit: PDF inklusive OCR,
 * Bilder über Tesseract, Klartext direkt, Textverarbeitung (DOCX/DOC/ODT/RTF)
 * über LibreOffice (MVP-913), Mail-Dateien (`.eml`/`.msg`) über den
 * Mail-Leser (Feature 204). Andere Formate liefern keinen Text.
 *
 * Grenzen gelten für jeden Aufrufer gleich (MVP-2081, `media.text_extraction`):
 * zu große Dateien werden nicht gelesen, lange PDFs nur über ihre Textebene.
 *
 * Lag bis MVP-819 privat im KI-Vorschlagsdienst; seit der Tätigkeitsindex
 * denselben Text braucht, steht die Extraktion an einer Stelle. Der Aufrufer
 * entscheidet über den Umgang mit dem Fehlschlag — der KI-Pfad meldet ihn der
 * Person, der Index hält ihn still fest und versucht es nicht erneut.
 */
class DocumentTextExtractor {
    /**
     * @param  list<int>  $unreadPages  Referenz: PDF-Seiten, die im Text fehlen, weil die Texterkennung an ihnen scheiterte
     *
     * @throws DocumentTextUnavailableException
     */
    public function extract(DocumentVersion $version, array &$unreadPages = []): string {
        $disk = Storage::disk((string) $version->disk);
        if (! $disk->exists((string) $version->path)) {
            throw new DocumentTextUnavailableException(DocumentTextFailure::VersionMissing);
        }

        return $this->extractFile($disk->path((string) $version->path), (string) $version->original_name, (string) $version->mime, $unreadPages);
    }

    /**
     * Text einer lokalen Datei (z. B. Upload), Format nach Dateiname/MIME.
     *
     * @param  list<int>  $unreadPages  Referenz: wie bei {@see extract()}
     *
     * @throws DocumentTextUnavailableException
     */
    public function extractFile(string $path, string $originalName, string $mime = '', array &$unreadPages = []): string {
        $unreadPages = [];
        if (ToolkitFile::exists($path) && ToolkitFile::size($path) > (int) config('media.text_extraction.max_bytes', 50 * 1024 * 1024)) {
            throw new DocumentTextUnavailableException(DocumentTextFailure::TooLarge);
        }
        $extension = mb_strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        $mime = mb_strtolower($mime);

        // Mail-Datei (Feature 204): Betreff, Absender, Empfänger und Text über den
        // Mail-Leser — vor dem Klartext-Zweig, denn eine .eml ist oft text/plain.
        $mail = MailFileFormat::detect($originalName, $mime);
        if ($mail !== null) {
            try {
                $text = trim($this->mailText($path, $mail));
            } catch (MailFileUnreadableException $e) {
                throw new DocumentTextUnavailableException(DocumentTextFailure::Failed, $e);
            }

            return $text !== '' ? $text : throw new DocumentTextUnavailableException(DocumentTextFailure::Empty);
        }

        try {
            $text = match (true) {
                $extension === 'pdf' || $mime === 'application/pdf' => $this->pdfText($path, $unreadPages),
                in_array($extension, ['jpg', 'jpeg', 'png', 'tif', 'tiff'], true) || str_starts_with($mime, 'image/') => (string) (new TesseractReader)
                    ->extractTextFromImage($path, ['language' => 'deu+eng', 'qualityCheck' => true]),
                in_array($extension, ['txt', 'md', 'csv'], true) || str_starts_with($mime, 'text/') => ToolkitFile::read($path),
                // MVP-913: Textverarbeitung über LibreOffice → Klartext.
                in_array($extension, ['docx', 'doc', 'odt', 'rtf'], true) => $this->officeText($path),
                default => throw new DocumentTextUnavailableException(DocumentTextFailure::Unsupported),
            };
        } catch (DocumentTextUnavailableException $e) {
            throw $e;
        } catch (Throwable $e) {
            throw new DocumentTextUnavailableException(DocumentTextFailure::Failed, $e);
        }

        $text = trim($text);
        if ($text === '') {
            throw new DocumentTextUnavailableException(DocumentTextFailure::Empty);
        }

        return $text;
    }

    /**
     * Über der Seitengrenze nur die Textebene: ein Scan bleibt dann ungelesen, statt die OCR zu blockieren.
     *
     * @param  list<int>  $unreadPages  Referenz: wie bei {@see extract()}
     */
    private function pdfText(string $path, array &$unreadPages): string {
        $options = ['language' => 'deu+eng', 'qualityCheck' => true];
        $maxPages = (int) config('media.text_extraction.max_ocr_pages', 100);
        if ($maxPages > 0 && PDFHelper::getPageCount($path) > $maxPages) {
            $text = trim(PDFReaderRegistry::getInstance()->extractTextOnly($path, $options)->getTextOrDefault());

            return $text !== '' ? $text : throw new DocumentTextUnavailableException(DocumentTextFailure::TooManyPages);
        }

        $document = PDFReaderRegistry::getInstance()->extractText($path, $options);

        // Gescheiterte Texterkennung (Zeitgrenze, Werkzeug fehlt) ist kein leeres Dokument: der Nachlauf versucht sie erneut.
        if ($document->ocrFailed()) {
            throw new DocumentTextUnavailableException(DocumentTextFailure::Failed);
        }
        $unreadPages = $document->unreadPages();

        return $document->getTextOrDefault();
    }

    /** @throws MailFileUnreadableException */
    private function mailText(string $path, MailFileFormat $format): string {
        $reader = app(MailFileReader::class);

        return $reader->searchText($reader->readFile($path, $format));
    }

    private function officeText(string $path): string {
        if (! OfficeHelper::isAvailable()) {
            throw new DocumentTextUnavailableException(DocumentTextFailure::Unsupported);
        }
        return Folder::withTemp(function (string $dir) use ($path): string {
            $text = OfficeHelper::convertToFile($path, 'txt', $dir, 60.0);

            return $text !== null ? ToolkitFile::readAsUtf8($text) : throw new DocumentTextUnavailableException(DocumentTextFailure::Failed);
        }, 'office-text-', storage_path('app/tmp'));
    }
}
