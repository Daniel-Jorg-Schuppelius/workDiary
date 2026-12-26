<?php
/*
 * Created on   : Fri Aug 14 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : InvoicePdfImportService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Invoicing;

use App\Services\Billing\DocumentTotalsCalculator;
use App\Services\Invoicing\EInvoice\IncomingEInvoiceService;
use App\Services\Invoicing\Recognition\ValueWords;
use App\Support\ReferenceTokens;
use CommonToolkit\Enums\{CountryCode, CurrencyCode};
use CommonToolkit\Helper\Data\{AmountTokenizer, CurrencyHelper, DateHelper, NumberHelper};
use CommonToolkit\Helper\Data\{StringHelper, VatNumberHelper, XmlHelper};
use CommonToolkit\Helper\FileSystem\File;
use CommonToolkit\Helper\FileSystem\FileTypes\ZipFile;
use CommonToolkit\Helper\Shell;
use CommonToolkit\Parsers\XLSXDocumentParser;
use CommonToolkit\ValueObjects\Money;
use ERechnungToolkit\Entities\{Document as EInvoiceDocument, InvoiceLine};
use ERechnungToolkit\Enums\{TaxCategory, UnitCode};
use PDFToolkit\Entities\PDFDocument;
use PDFToolkit\Enums\PDFTextVariant;
use PDFToolkit\Helper\PDFTextProvider;
use PDFToolkit\Registries\PDFReaderRegistry;
use Throwable;

/**
 * Liest PDF-, Word-, Excel- und XML-Rechnungen und erzeugt ausschließlich
 * prüfbare Feldvorschläge. Strukturierte E-Rechnungen (XRechnung-XML,
 * ZUGFeRD-PDF) gewinnen immer vor der Text-Heuristik (Feature-088-Leitplanke)
 * und liefern echte Positionen. Makros/Formeln werden nie ausgeführt; das
 * unveränderte Quelldokument bleibt die fachliche Quelle.
 */
class InvoicePdfImportService {
    /** Capability-Key des KI-Fallbacks (Registrierung: config/ai.php). */
    public const string AI_CAPABILITY = 'invoicing.document_extraction';

    /** ZIP-Bomb-Grenzen für OOXML (DOCX/XLSX). */
    private const int OFFICE_MAX_ENTRIES = 5000;

    private const int OFFICE_MAX_BYTES = 64 * 1024 * 1024;

    /**
     * `$structured = false` überspringt den E-Rechnungs-Zweig — für Aufrufer,
     * die das Original schon erfolglos als E-Rechnung geparst haben.
     * `$withText` legt den gelesenen Text unter `text` bei (Pflichtangaben, MVP-2079).
     *
     * @return array<string, mixed>
     */
    public function extract(string $path, string $extension = 'pdf', ?string $mime = null, ?\App\Models\Platform\Organization $organization = null, bool $structured = true, bool $withText = false): array {
        $extension = mb_strtolower($extension);

        $structuredResult = $structured ? $this->structuredExtract($path, $extension, $mime) : null;
        if ($structuredResult !== null) {
            return $structuredResult;
        }

        $unreadPages = [];
        [$text, $reader, $ocrUsed, $rows, $alignedText] = match ($extension) {
            'pdf' => $this->pdfContent($path, $unreadPages),
            'docx' => $this->docxContent($path),
            'xlsx' => $this->xlsxContent($path),
            'doc' => [$this->legacyWordText($path), 'catdoc', false, [], null],
            'xls' => $this->legacyExcelContent($path),
            // Handy-Fotos/Bild-Scans (Feature 088 P3): Bild-Direkt-OCR über das
            // pdf-toolkit — gleiche Kaskade wie gescannte PDFs, ohne PDF-Umweg.
            'jpg', 'jpeg', 'png', 'tif', 'tiff' => $this->imageContent($path),
            default => ['', null, false, [], null],
        };

        $result = $this->analyzeText($text, $alignedText);
        $result['reader'] = $reader;
        $result['ocr_used'] = $ocrUsed;
        $result['text_length'] = mb_strlen($text);
        $result['source_format'] = $extension;
        if ($unreadPages !== []) {
            $result['warnings'][] = 'pages_unread';
        }
        $this->augmentWithLines($result, $rows, $alignedText);
        $this->augmentWithPaymentData($result, $text);
        $this->augmentWithReferences($result, $text);
        // Belegvorlage (Phase 151): Zonen schlagen die Heuristik, gelernte füllen Lücken.
        if ($organization !== null && $extension === 'pdf') {
            app(\App\Services\Invoicing\Recognition\TemplateRecognizer::class)->apply($result, $path, $organization);
        }
        if ($organization !== null) {
            $this->augmentWithAiFallback($result, $text, $organization);
        }
        // Hat die Vorlage Netto oder Steuer ersetzt, gilt die Aufschlüsselung nur, solange sie noch aufgeht.
        $rows = (array) ($result['tax_breakdown'] ?? []);
        if ($rows !== [] && (
            abs(array_sum(array_map(static fn (array $row): float => (float) $row['tax'], $rows)) - (float) ($result['tax'] ?? 0)) > 0.02
            || abs(array_sum(array_map(static fn (array $row): float => (float) $row['net'], $rows)) - (float) ($result['net'] ?? 0)) > 0.02
        )) {
            $result['tax_breakdown'] = [];
        }
        if ($withText) {
            $result['text'] = $text;
        }

        return $result;
    }

    /**
     * KI-Fallback (Feature 088): nur wenn die Regel-Heuristik Kernfelder
     * schuldig bleibt, nie für strukturierte E-Rechnungen (die kommen hier
     * nie an — XML gewinnt vorher). Füllt ausschließlich LEERE Felder mit
     * konfidenzgeprüften, formatvalidierten Werten; ohne Provider/Modul
     * verhält sich der Import exakt wie ohne KI.
     *
     * @param  array<string, mixed>  $result
     */
    private function augmentWithAiFallback(array &$result, string $text, \App\Models\Platform\Organization $organization): void {
        $missing = array_values(array_filter(
            ['number', 'issued_on', 'due_on', 'net', 'tax', 'gross', 'tax_rate', 'buyer_reference'],
            static fn(string $field): bool => ($result[$field] ?? null) === null,
        ));
        if ($missing === [] || trim($text) === '') {
            return;
        }

        $schemaCatalog = [
            'number' => 'Rechnungsnummer (exakt wie im Text)',
            'issued_on' => 'Rechnungsdatum im Format JJJJ-MM-TT',
            'due_on' => 'Fälligkeitsdatum im Format JJJJ-MM-TT',
            'net' => 'Nettobetrag als Dezimalzahl mit Punkt (z. B. 1000.00)',
            'tax' => 'Umsatzsteuerbetrag als Dezimalzahl mit Punkt',
            'gross' => 'Bruttobetrag als Dezimalzahl mit Punkt',
            'tax_rate' => 'Umsatzsteuersatz in Prozent als Dezimalzahl (z. B. 19.00)',
            'buyer_reference' => 'Leitweg-ID oder Käuferreferenz',
        ];
        $schema = array_intersect_key($schemaCatalog, array_fill_keys($missing, true));

        try {
            $invocation = app(\App\Services\Ai\Contracts\AiInvoker::class)->invoke(
                $organization,
                self::AI_CAPABILITY,
                new \App\Services\Ai\Dto\ExtractRequest(mb_substr($text, 0, 6000), $schema),
            );
        } catch (Throwable) {
            return; // Kein Provider/Budget/Modul: Verhalten exakt wie ohne KI.
        }

        $extraction = $invocation->result;
        if (! $extraction instanceof \App\Services\Ai\Dto\AiExtractionResult) {
            return;
        }

        $filled = [];
        foreach ($missing as $field) {
            $value = $extraction->confidentValue($field);
            if ($value === null) {
                continue;
            }
            $normalized = $this->normalizeAiValue($field, $value);
            if ($normalized === null) {
                continue;
            }
            $result[$field] = $normalized;
            $filled[$field] = $extraction->confidence[$field] ?? 0;
            $result['warnings'] = array_values(array_diff((array) $result['warnings'], ['missing_' . $field]));
        }

        if ($filled !== []) {
            $result['ai'] = [
                'used' => true,
                'capability' => self::AI_CAPABILITY,
                'provider' => $invocation->provider->value,
                'fallback_used' => $invocation->fallbackUsed,
                'from_cache' => $invocation->fromCache,
                'fields' => $filled,
            ];
            $result['warnings'][] = 'ai_fields_filled';
        }
    }

    /** Formatvalidierung je KI-Feld — was nicht parsebar ist, wird verworfen. */
    private function normalizeAiValue(string $field, string $value): ?string {
        return match ($field) {
            'issued_on', 'due_on' => DateHelper::parseWithCountryPreference($value, CountryCode::Germany)?->format('Y-m-d'),
            'net', 'tax', 'gross' => ($n = NumberHelper::normalizeDecimalStringOrNull($value, CountryCode::Germany)) !== null
                ? $this->decimal((float) $n)
                : null,
            'tax_rate' => ($n = NumberHelper::normalizeDecimalStringOrNull($value, CountryCode::Germany)) !== null && (float) $n <= 100.0
                ? $this->decimal((float) $n)
                : null,
            default => mb_substr($value, 0, 100),
        };
    }

    /**
     * Positions-Vorschläge aus Tabellenzeilen bzw. spaltentreuem Text —
     * nur mit Summen-Gegenprobe gegen das erkannte Netto (2 ct Toleranz);
     * sonst bleibt die Sammelzeile der sichere Fallback.
     *
     * @param  array<string, mixed>  $result
     * @param  list<list<mixed>>  $rows
     */
    private function augmentWithLines(array &$result, array $rows, ?string $alignedText): void {
        $detector = new InvoiceLineDetector;
        $lines = $rows !== [] ? $detector->detectFromRows($rows) : null;
        if ($lines === null && $alignedText !== null && trim($alignedText) !== '') {
            $lines = $detector->detectFromAlignedText($alignedText);
        }
        if ($lines === null) {
            return;
        }

        $sum = 0.0;
        foreach ($lines as $line) {
            $sum += (float) $line['amount'];
        }
        if ($result['net'] !== null && abs($sum - (float) $result['net']) > 0.02) {
            $result['warnings'][] = 'line_items_rejected_totals';

            return;
        }

        foreach ($lines as &$line) {
            $line['tax_rate'] ??= $result['tax_rate'];
            unset($line['amount']);
        }
        unset($line);

        $result['lines'] = $lines;
        if ($result['net'] === null) {
            $result['net'] = NumberHelper::toUSFormat($sum, 2);
            $result['warnings'] = array_values(array_diff($result['warnings'], ['missing_net']));
        }
    }

    /**
     * Zuordnungskandidaten für Eingangsbelege (MVP-1066): alle gültigen
     * USt-IdNr. und Zeichenfolgen mit Ziffern, die eine Projekt- oder
     * Bestellnummer sein können — abgeglichen wird im Eingang, übernommen nie.
     *
     * @param  array<string, mixed>  $result
     */
    private function augmentWithReferences(array &$result, string $text): void {
        $result['vat_ids'] = VatNumberHelper::extractVatIds($text);

        $result['reference_tokens'] = ReferenceTokens::fromText($text, 200);
    }

    /**
     * Zahlungs-/Stammdaten aus dem Text: IBAN/BIC (Toolkit-Extraktion),
     * USt-IdNr., Skonto-Klausel und Zahlungsziel — als Vorschlag bzw. zur
     * Gegenprobe mit den Org-Stammdaten im Controller.
     *
     * @param  array<string, mixed>  $result
     */
    private function augmentWithPaymentData(array &$result, string $text): void {
        $iban = \CommonToolkit\Helper\Data\BankHelper::extractIBAN($text, spaceTolerant: true);
        $bic = null;
        if ($iban !== null) {
            try {
                $bic = \CommonToolkit\Helper\Data\BankHelper::bicFromIBAN($iban);
            } catch (Throwable) {
                $bic = null;
            }
        }
        $result['payment'] = ['iban' => $iban, 'bic' => $bic];

        $result['seller_vat'] = null;
        $labeled = (int) preg_match_all('/(?:USt[-\s]?IdNr\.?|USt[-\s]?ID|Umsatzsteuer-?Identifikationsnummer|VAT\s*(?:ID|number|no\.?))\s*[:#]?\s*([^\n]+)/iu', $text, $matches);
        foreach ($labeled > 0 ? $matches[1] : [] as $rest) {
            $vat = VatNumberHelper::extractVatId($rest);
            // Die Nummer steht direkt hinter der Beschriftung; „USt-IdNr. des Leistungsempfängers: …“ ist nicht die des Ausstellers.
            if ($vat !== null && str_starts_with(VatNumberHelper::normalize($rest), $vat)) {
                $result['seller_vat'] = $vat;

                break;
            }
        }

        $percentRaw = null;
        $daysRaw = null;
        if (preg_match('/(\d{1,2}(?:[.,]\d{1,2})?)\s*%\s*Skonto[^.\n]{0,60}?(\d{1,3})\s*Tag/iu', $text, $m) === 1) {
            [$percentRaw, $daysRaw] = [$m[1], $m[2]];
        } elseif (preg_match('/Skonto[^.\n]{0,60}?(\d{1,3})\s*Tag[^.\n]{0,40}?(\d{1,2}(?:[.,]\d{1,2})?)\s*%/iu', $text, $m) === 1) {
            [$percentRaw, $daysRaw] = [$m[2], $m[1]];
        }
        if ($percentRaw !== null) {
            $percent = (float) str_replace(',', '.', $percentRaw);
            $days = (int) (string) $daysRaw;
            if ($percent > 0.0 && $percent < 100.0 && $days > 0 && $days <= 365) {
                $result['skonto'] = ['percent' => NumberHelper::toUSFormat($percent, 2), 'days' => $days];
            }
        }

        if (preg_match('/(?:zahlbar|Zahlung)\s+(?:innerhalb|binnen)\s+(?:von\s+)?(\d{1,3})\s*Tagen|Zahlungsziel\s*:?\s*(\d{1,3})\s*Tage/iu', $text, $terms) === 1) {
            $days = (int) ($terms[1] !== '' ? $terms[1] : $terms[2]);
            if ($days > 0 && $days <= 365) {
                $result['payment_terms_days'] = $days;
            }
        }
    }

    /**
     * Strukturierter Zweig: XML direkt bzw. ZUGFeRD-XML aus der PDF — bei
     * Erfolg entfällt die Heuristik komplett (null = keine E-Rechnung).
     *
     * @return array<string, mixed>|null
     */
    private function structuredExtract(string $path, string $extension, ?string $mime): ?array {
        if (! in_array($extension, ['pdf', 'xml'], true)) {
            return null;
        }

        $incoming = new IncomingEInvoiceService;
        $contents = File::read($path);
        $document = $incoming->parse($contents, $mime, $path);
        if ($document === null) {
            return null;
        }

        $xml = $incoming->extractXml($contents, $mime, $path);

        return $this->mapStructured(
            $document,
            $extension,
            $xml !== null ? $incoming->validateXml($xml, $document->getProfile()) : null,
        );
    }

    /**
     * Toolkit-Dokument → einheitliches Extraktionsergebnis inkl. echter
     * Positionen. Öffentlich, damit das Mapping ohne Datei testbar bleibt.
     *
     * @param  array<string, mixed>|null  $validation
     * @return array<string, mixed>
     */
    public function mapStructured(EInvoiceDocument $document, string $extension = 'xml', ?array $validation = null): array {
        $lines = [];
        $position = 0;
        foreach ($document->getLines() as $line) {
            $position++;
            ['quantity' => $quantity, 'unit' => $unit, 'unit_price' => $unitPrice] = $this->pricedQuantity($line);
            $netAmount = $line->getNetAmount()->withScale(2);
            // BR-24-Logik rückwärts: Differenz Menge × Preis − Zeilennetto ist
            // der Positionsrabatt — unabhängig davon, ob der Parser die
            // Line-Allowance schon liefert.
            $discount = DocumentTotalsCalculator::lineNet($quantity, $unitPrice)->withScale(2)->minus($netAmount);
            $description = trim($line->getItemName());
            $detail = trim((string) $line->getItemDescription());
            if ($detail !== '' && $detail !== $description) {
                $description = $description !== '' ? $description . "\n" . $detail : $detail;
            }

            $lines[] = [
                'position' => $position,
                'description' => $description !== '' ? $description : (string) __('invoicing.service'),
                'quantity' => $quantity,
                'unit' => $unit,
                'unit_price' => $unitPrice->getAmount(),
                'tax_rate' => NumberHelper::toUSFormat($line->getTaxPercent(), 2),
                'tax_category' => $line->getTaxCategory()->value,
                'discount_amount' => $discount->isPositive() ? $discount->getAmount() : null,
            ];
        }

        // Kopf-Steuersatz: Subtotal mit größter Bemessungsgrundlage (die
        // Positionen behalten ihre eigenen Sätze — Mischsteuersätze bleiben).
        $taxRate = $lines[0]['tax_rate'] ?? null;
        $reverseCharge = false;
        $dominant = null;
        foreach ($document->getTaxTotal()?->getSubtotals() ?? [] as $subtotal) {
            if ($dominant === null || (float) $subtotal->getTaxableAmount()->getAmount() > (float) $dominant->getTaxableAmount()->getAmount()) {
                $dominant = $subtotal;
            }
        }
        if ($dominant !== null) {
            $taxRate = NumberHelper::toUSFormat($dominant->getPercent(), 2);
            $reverseCharge = $dominant->getCategory() === TaxCategory::REVERSE_CHARGE;
        }

        $terms = $document->getPaymentTerms();
        $skonto = null;
        if ($terms !== null && ($terms->getDiscountPercent() ?? 0.0) > 0.0 && (int) ($terms->getDiscountDays() ?? 0) > 0) {
            $skonto = [
                'percent' => NumberHelper::toUSFormat((float) $terms->getDiscountPercent(), 2),
                'days' => (int) $terms->getDiscountDays(),
            ];
        } elseif (preg_match('/#SKONTO#TAGE=(\d+)#PROZENT=(\d+(?:[.,]\d+)?)#/u', (string) $terms?->getNote(), $skontoMatch) === 1) {
            // BR-DE-18-Note (XRechnung-CIUS): der Parser liefert Skonto bisher
            // nur als Freitext — typisierte Felder gewinnen, sobald vorhanden.
            $skonto = [
                'percent' => NumberHelper::toUSFormat((float) str_replace(',', '.', $skontoMatch[2]), 2),
                'days' => (int) $skontoMatch[1],
            ];
        }

        $creditor = IncomingEInvoiceService::creditor($document);

        $monetary = $document->getMonetaryTotal();
        $documentDiscount = $monetary !== null && $monetary->getAllowanceTotalAmount()->isPositive()
            ? $monetary->getAllowanceTotalAmount()->withScale(2)->getAmount()
            : null;

        $warnings = [];
        if ($document->getInvoiceType()->isCredit()) {
            $warnings[] = 'credit_note_source';
        }
        if ($monetary !== null && $monetary->getPrepaidAmount()->isPositive()) {
            $warnings[] = 'prepaid_ignored';
        }
        if ($monetary !== null && $monetary->getChargeTotalAmount()->isPositive()) {
            $warnings[] = 'charges_present';
        }
        if (is_array($validation) && ($validation['kosit_valid'] ?? null) === false) {
            $warnings[] = 'kosit_invalid';
        }

        return [
            'structured' => true,
            'profile' => $document->getProfile()->label(),
            'number' => $document->getId(),
            'issued_on' => $document->getIssueDate()->format('Y-m-d'),
            'due_on' => $document->getDueDate()?->format('Y-m-d'),
            'service_date' => $document->getDeliveryDate()?->format('Y-m-d'),
            'currency' => $document->getCurrency()->value,
            'net' => $document->getNetAmount()->withScale(2)->getAmount(),
            'tax' => $document->getTaxAmount()->withScale(2)->getAmount(),
            'gross' => $document->getGrossAmount()->withScale(2)->getAmount(),
            'tax_rate' => $taxRate,
            'is_reverse_charge' => $reverseCharge,
            'buyer_reference' => $document->getBuyerReference(),
            'order_reference' => $document->getOrderReference(),
            'seller' => [
                'name' => $document->getSeller()->getName(),
                'vat_id' => $document->getSeller()->getVatId(),
            ],
            'payment' => ['iban' => $creditor->getIban(), 'bic' => $creditor->getBic()],
            'skonto' => $skonto,
            'payment_terms_days' => $terms?->getNetPaymentDays(),
            'document_discount' => $documentDiscount,
            'lines' => $lines,
            'validation' => $validation,
            'confidence' => 100,
            'warnings' => $warnings,
            'reader' => 'erechnung-toolkit',
            'ocr_used' => false,
            'text_length' => 0,
            'source_format' => $extension === 'pdf' ? 'zugferd_pdf' : 'xrechnung_xml',
        ];
    }

    /**
     * Menge und Einzelpreis ohne Preisbasismenge (BT-149), denn die eigene
     * Position kennt keine: 1.000 Stück zu 12,50 je 100 werden 1.000 zu 0,125.
     * Reichen vier Nachkommastellen dafür nicht, zählt die Position in
     * Preiseinheiten (10 × „100 Stk“), statt einen Rundungsrest als Rabatt zu führen.
     *
     * @return array{quantity: string, unit: string, unit_price: Money}
     */
    private function pricedQuantity(InvoiceLine $line): array {
        $quantity = NumberHelper::toUSFormat($line->getQuantity(), 3);
        $unit = $this->unitLabel($line);
        $price = $line->getUnitPrice();
        $base = $line->getBaseQuantity() ?? 1.0;
        $single = $price->withScale(12)->dividedBy($base);
        if ($base !== 1.0 && ! $single->withScale(4)->withScale(12)->equals($single)) {
            $packs = NumberHelper::toUSFormat($line->getQuantity() / $base, 6);
            if (str_ends_with($packs, '000')) {
                return [
                    'quantity' => substr($packs, 0, -3),
                    'unit' => NumberHelper::toGermanFormat($base, 3, trimTrailingZeros: true) . ' ' . $unit,
                    'unit_price' => $price->withScale(4),
                ];
            }
        }

        return ['quantity' => $quantity, 'unit' => $unit, 'unit_price' => $single->withScale(4)];
    }

    /**
     * Anzeigeeinheit der importierten Position: Toolkit-Abkürzung
     * ({@see UnitCode::abbreviation()}), nur die deutschen Faktura-Schreibweisen
     * bleiben bewusst abweichend (Vollscan 2026-08-23, C8). Ein Code ohne
     * eigenen Fall steht als Code da, nicht als Stück.
     */
    private function unitLabel(InvoiceLine $line): string {
        return match ($line->getUnitCode()) {
            UnitCode::HOUR => 'Std.',
            UnitCode::JOB => 'pauschal',
            UnitCode::MINUTE => 'Min.',
            UnitCode::MONTH => 'Monat(e)',
            default => $line->getUnitAbbreviation(),
        };
    }

    /**
     * Bild-Direkt-OCR (JPG/PNG/TIFF): kein spaltentreuer Zweittext — die
     * bbox-Aufbereitung ist PDF-gebunden, das Foto liefert nur Fließtext.
     *
     * @return array{0: string, 1: string|null, 2: bool, 3: list<list<mixed>>, 4: string|null}
     */
    private function imageContent(string $path): array {
        $text = (new \PDFToolkit\Readers\TesseractReader)->extractTextFromImage($path, [
            'language' => 'deu+eng',
            'qualityCheck' => true,
        ]);

        return [$text ?? '', $text !== null ? 'tesseract' : null, $text !== null, [], null];
    }

    /**
     * @param  list<int>  $unreadPages  Referenz: gescannte Seiten, an denen die Texterkennung scheiterte
     * @return array{0: string, 1: ?string, 2: bool, 3: list<list<mixed>>, 4: ?string}
     */
    private function pdfContent(string $path, array &$unreadPages): array {
        $document = PDFReaderRegistry::getInstance()->extractText($path, [
            'language' => 'deu+eng',
            'qualityCheck' => true,
        ]);
        $text = $document->getTextOrDefault();
        $ocrUsed = $document->isScanned;
        $unreadPages = $document->unreadPages();
        // Trägt nur ein Teil der Seiten Text (Anschreiben vor einem Scan), nennt das Dokument die nachgelesenen Seiten.
        $scanOnly = $ocrUsed && $document->getMeta(PDFDocument::META_OCR_PAGES) === null;

        // Spaltentreuer Zweittext (bbox-basiert) als Input der Positions-
        // erkennung — Fehlschläge sind kein Importfehler, nur weniger Komfort.
        $aligned = null;
        $provider = null;
        try {
            $provider = new PDFTextProvider($path);
            $aligned = $scanOnly ? null : $provider->rowAlignedText();
            // Die Textebene trägt die genaueren Werte; alle Seiten per OCR zu lesen lohnt nur, wenn dort keine Positionen stehen.
            if ($ocrUsed && ($aligned === null || (new InvoiceLineDetector)->detectFromAlignedText($aligned) === null)) {
                $aligned = $provider->ocrRowAlignedText() ?? $aligned;
            }
        } catch (Throwable) {
            $aligned = null;
        }

        // Zeichensalat im Textlayer (MVP-808): Nachgedruckte PDFs (PDF24,
        // Ghostscript) verlieren die ToUnicode-Tabellen — der Textlayer ist
        // dann eine stabile Buchstabenvertauschung, OCR verliest Beträge.
        // Das pdf-toolkit lernt die Zuordnung aus dem OCR-Text und entziffert
        // den Originallayer mit den exakten Werten. Nur wenn die Erkennung
        // kaum etwas findet (weniger als drei Felder) oder die Summen nicht
        // aufgehen — der Weg kostet einen zweiten OCR-Lauf.
        $analysis = $this->analyzeText($text);
        if ($provider !== null && ($analysis['confidence'] < 36 || in_array('totals_mismatch', $analysis['warnings'], true))) {
            try {
                $decoded = $provider->decodedLayerText();
            } catch (Throwable) {
                $decoded = null;
            }
            if ($decoded !== null && $this->prefersDecodedLayer($text, $decoded)) {
                // ocr_used bleibt wahr: der Schlüssel stammt aus der OCR.
                return [$decoded, PDFTextVariant::DecodedLayer->value, true, [], $decoded];
            }
        }

        return [$text, $document->reader?->value, $ocrUsed, [], $aligned];
    }

    /**
     * Abnahme des entzifferten Textlayers: Das Toolkit sortiert nur
     * offenkundig unbrauchbare Zuordnungen aus, die fachliche Prüfung liegt
     * hier. Übernommen wird das Dekodat nur, wenn es **mehr** Kernfelder
     * erkennt als der bisherige Text und die Summen aufgehen
     * (Netto + Steuer = Brutto) — sonst bliebe ein Dekodat mit falsch
     * gelernten Ziffern unbemerkt.
     */
    public function prefersDecodedLayer(string $primaryText, string $decodedText): bool {
        $primary = $this->analyzeText($primaryText);
        $decoded = $this->analyzeText($decodedText);

        if (in_array('totals_mismatch', $decoded['warnings'], true)) {
            return false;
        }

        return $decoded['confidence'] > $primary['confidence'];
    }

    /**
     * DOCX wird als OOXML-ZIP gelesen; eingebettete Objekte und Makros bleiben
     * unberührt. Tabellen (`w:tbl`) werden zusätzlich zellenweise gesammelt.
     *
     * @return array{0: string, 1: ?string, 2: bool, 3: list<list<mixed>>, 4: ?string}
     */
    private function docxContent(string $path): array {
        $this->assertOfficeArchive($path, 'word/document.xml');
        try {
            $documentParts = ZipFile::readEntriesFromFile(
                $path,
                self::OFFICE_MAX_ENTRIES,
                self::OFFICE_MAX_BYTES,
                static fn(string $name): bool => preg_match('#^word/(?:document|header\d+|footer\d+)\.xml$#', $name) !== 1,
            );
        } catch (Throwable $e) {
            throw new \RuntimeException('Invalid Office Open XML document.', 0, $e);
        }

        $parts = [];
        $rows = [];
        foreach ($documentParts as $xml) {
            // Ohne DOCTYPE/Entitäten, ohne Netz, Fehler intern (common-toolkit 2.13).
            $dom = XmlHelper::safeLoadDom($xml);
            if ($dom === null) {
                continue;
            }
            $xpath = new \DOMXPath($dom);
            $paragraphs = $xpath->query('//*[local-name()="p"]');
            if ($paragraphs !== false) {
                foreach ($paragraphs as $paragraph) {
                    if (! $paragraph instanceof \DOMNode) {
                        continue;
                    }
                    $value = trim((string) $paragraph->textContent);
                    if ($value !== '') {
                        $parts[] = $value;
                    }
                }
            }
            $tableRows = $xpath->query('//*[local-name()="tbl"][not(ancestor::*[local-name()="tbl"])]/*[local-name()="tr"]');
            if ($tableRows !== false) {
                foreach ($tableRows as $tableRow) {
                    if (! $tableRow instanceof \DOMElement) {
                        continue;
                    }
                    $cells = [];
                    foreach ($tableRow->childNodes as $cell) {
                        if ($cell instanceof \DOMElement && $cell->localName === 'tc') {
                            $cells[] = trim((string) $cell->textContent);
                        }
                    }
                    if ($cells !== []) {
                        $rows[] = $cells;
                    }
                }
            }
        }

        return [implode("\n", $parts), 'docx', false, $rows, null];
    }

    /**
     * XLSX wird über den eigenen CommonToolkit-Parser ohne Formelberechnung
     * gelesen — Fließtext für die Feld-Heuristik, Rohzellen für die
     * Positionserkennung.
     *
     * @return array{0: string, 1: ?string, 2: bool, 3: list<list<mixed>>, 4: ?string}
     */
    private function xlsxContent(string $path): array {
        $this->assertOfficeArchive($path, 'xl/workbook.xml');
        $document = XLSXDocumentParser::fromFile($path, hasHeader: false);
        $lines = [];
        $rows = [];
        foreach ($document->getSheets() as $sheet) {
            foreach ($sheet->getRows() as $row) {
                $values = [];
                $cells = [];
                foreach ($row->getCells() as $cell) {
                    $value = $cell->getValue();
                    $cells[] = $value instanceof \DateTimeInterface || is_float($value) || is_int($value)
                        ? $value
                        : trim($cell->getStringValue());
                    $values[] = match (true) {
                        $value instanceof \DateTimeInterface => $value->format('d.m.Y'),
                        is_float($value), is_int($value) => NumberHelper::toGermanFormat($value, 2, withThousandsSeparator: true),
                        default => trim($cell->getStringValue()),
                    };
                }
                if ($cells !== []) {
                    $rows[] = $cells;
                }
                $line = trim(implode(' ', array_filter($values, static fn(string $value): bool => $value !== '')));
                if ($line !== '') {
                    $lines[] = $line;
                }
            }
        }

        return [implode("\n", $lines), 'xlsx-toolkit', false, $rows, null];
    }

    /** Legacy-DOC: rein lesender Konverter, falls catdoc auf dem Host verfügbar ist. */
    private function legacyWordText(string $path): string {
        try {
            $result = Shell::run(['catdoc', $path], 30.0);
        } catch (Throwable) {
            return '';
        }

        return $result->isSuccessful() ? $result->output : '';
    }

    /**
     * Legacy-XLS: PhpSpreadsheet liest Zellwerte, Formeln werden nicht berechnet.
     *
     * @return array{0: string, 1: ?string, 2: bool, 3: list<list<mixed>>, 4: ?string}
     */
    private function legacyExcelContent(string $path): array {
        try {
            $reader = \PhpOffice\PhpSpreadsheet\IOFactory::createReaderForFile($path);
            $reader->setReadDataOnly(false);
            $spreadsheet = $reader->load($path);
        } catch (Throwable) {
            return ['', 'phpspreadsheet', false, [], null];
        }

        $lines = [];
        $rows = [];
        foreach ($spreadsheet->getAllSheets() as $sheet) {
            foreach ($sheet->toArray(null, false, false, false) as $row) {
                $cells = array_map(static fn(mixed $value): mixed => is_scalar($value) || $value instanceof \DateTimeInterface ? $value : '', $row);
                if (array_filter($cells, static fn(mixed $cell): bool => $cell !== '') !== []) {
                    $rows[] = array_values($cells);
                }
                $line = trim(implode(' ', array_map(static fn(mixed $value): string => is_scalar($value) ? trim((string) $value) : '', $row)));
                if ($line !== '') {
                    $lines[] = $line;
                }
            }
        }
        $spreadsheet->disconnectWorksheets();

        return [implode("\n", $lines), 'phpspreadsheet', false, $rows, null];
    }

    /** ZIP-Bomb-/Format-Guard vor jedem OOXML-Parser — über die Einträge, ohne zu entpacken. */
    private function assertOfficeArchive(string $path, string $requiredEntry): void {
        try {
            $entries = ZipFile::listContents($path);
        } catch (Throwable $e) {
            throw new \RuntimeException('Invalid Office Open XML document.', 0, $e);
        }
        if (count($entries) > self::OFFICE_MAX_ENTRIES || ! in_array($requiredEntry, array_column($entries, 'name'), true)) {
            throw new \RuntimeException('Invalid Office Open XML document.');
        }
        if (array_sum(array_column($entries, 'size')) > self::OFFICE_MAX_BYTES) {
            throw new \RuntimeException('Office Open XML document exceeds extraction limit.');
        }
    }

    /** Felder, die Lesetext, zeilentreuer Text und Paarungen füllen (MVP-1215). */
    private const array MERGE_FIELDS = ['number', 'issued_on', 'due_on', 'net', 'tax', 'gross', 'tax_rate', 'buyer_reference'];

    /**
     * Beschriftungen für Kopf-/Wertezeilen und Blockpaarung (MVP-1215):
     * Feld oder `skip` (nimmt einen Wert, ohne ihn zu verwenden). Reihenfolge
     * zählt — Zusammensetzungen vor Teilwörtern.
     *
     * @var list<array{0: string, 1: string}>
     */
    private const array PAIR_LABELS = [
        ['Liefer(?:ungs)?datum\s*\/\s*Rechnungsdatum', 'issued_on'],
        ['Rechnungs?\s*[-.\/]?\s*(?:Nummer|Nr\.?)', 'number'],
        ['Beleg\s*[-.]?\s*(?:nummer|Nr\.?)', 'number'],
        ['Invoice\s*(?:No\.?|Number|#)', 'number'],
        ['Re\s*\.?\s*-?\s*Nr\.?', 'number'],
        ['Rechnungsdatum', 'issued_on'],
        ['Belegdatum', 'issued_on'],
        ['Erstellt\s*am', 'issued_on'],
        ['Invoice\s*date', 'issued_on'],
        ['F.llig(?:keits?(?:datum)?)?(?:\s*am)?', 'due_on'],
        ['Zahlbar\s*bis', 'due_on'],
        ['Due\s*date', 'due_on'],
        ['Gesamtbetrag', 'gross'],
        ['Rechnungsbetrag', 'gross'],
        ['Gesamtsumme', 'gross'],
        ['Gesamtwert', 'gross'],
        ['Endbetrag', 'gross'],
        ['Zu\s*zahlen', 'gross'],
        ['Netto(?:warenwert|betrag|summe|wert)?', 'net'],
        ['(?:MwSt|USt|Umsatzsteuer|Mehrwertsteuer)\.?(?:\s*-?\s*Betrag|(?:\s*entspricht)?\s*\(?\d{1,2}(?:[,.]\d{1,2})?\s*%\)?)', 'tax'],
        ['Kunden\s*[-.]?\s*(?:Nummer|Nr\.?)', 'skip'],
        ['Auftrags?\s*[-.]?\s*(?:Nummer|Nr\.?)', 'skip'],
        ['Bestell\s*[-.]?\s*(?:Nummer|Nr\.?)', 'skip'],
        ['Liefer(?:ungs)?datum', 'skip'],
        ['Bestelldatum', 'skip'],
        ['Auftragsdatum', 'skip'],
        ['Leistungsdatum', 'skip'],
        ['Ust\.?\s*-?\s*Id\.?(?:Nr\.?)?', 'skip'],
        ['Belegart', 'skip'],
        ['Mahnbetrag', 'skip'],
        ['Mahnstufe', 'skip'],
        ['W.hrung', 'skip'],
        ['Seite', 'skip'],
        ['Datum', 'issued_on'],
        ['Betrag', 'gross'],
        ['Total', 'gross'],
    ];

    /**
     * Deterministische Heuristik für deutsch-/englischsprachige Rechnungen.
     * Öffentliche Methode, damit die Felder unabhängig von System-OCR testbar
     * bleiben. Seit MVP-1215 laufen Lesetext und zeilentreuer Text getrennt
     * durch die Beschriftungssuche; danach füllen Kopf-/Wertezeilen und
     * Blockpaarungen die Lücken, und die Belegart wird abgeschätzt.
     *
     * @return array{
     *   number: ?string, issued_on: ?string, due_on: ?string,
     *   currency: string, net: ?string, tax: ?string, gross: ?string,
     *   tax_rate: ?string, buyer_reference: ?string,
     *   confidence: int, warnings: list<string>,
     *   sources: array<string, string>, issued_on_hint: ?string, number_hint: ?string,
     *   kind_hint: ?string, reminder_numbers: list<string>,
     *   tax_breakdown: list<array<array-key, mixed>>
     * }
     */
    public function analyzeText(string $text, ?string $alignedText = null): array {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $result = $this->analyzeFields($text);
        $sources = [];
        foreach (self::MERGE_FIELDS as $field) {
            if (($result[$field] ?? null) !== null) {
                $sources[$field] = 'text';
            }
        }
        if ($alignedText !== null && trim($alignedText) !== '' && $alignedText !== $text) {
            $this->mergeFields($result, $sources, $this->analyzeFields(str_replace(["\r\n", "\r"], "\n", $alignedText)), 'aligned');
        }
        foreach (array_values(array_unique(array_filter([$alignedText, $text]))) as $variant) {
            $this->mergeFields($result, $sources, $this->pairedRows($variant), 'rows');
            $this->mergeFields($result, $sources, $this->pairedBlocks($variant), 'blocks');
        }

        ['kind' => $kindHint, 'numbers' => $reminderNumbers] = $this->kindHint($text, $result);
        if ($kindHint === 'reminder' && $result['number'] !== null) {
            // Die Nummer einer Mahnung ist die der angemahnten Rechnung, nicht die des Belegs.
            $reminderNumbers = array_values(array_unique([$result['number'], ...$reminderNumbers]));
            $result['number'] = null;
            unset($sources['number']);
        }
        // Marktplatzrechnungen (Conrad, Amazon) tragen keine Rechnungsnummer, nur die Auftrags- bzw. Bestellnummer;
        // sie wird mit Hinweis zur Belegnummer — nur ohne jede Rechnungsnummer-Beschriftung im Text (MVP-1251, E9).
        $result['number_hint'] = null;
        if ($result['number'] === null && $kindHint !== 'reminder' && ! $this->mentionsInvoiceNumberLabel($text)) {
            $order = $this->labeledValue($text, ['Auftrags?\s*[-.]?\s*(?:Nummer|Nr\.?)', 'Bestell\s*[-.]?\s*(?:Nummer|Nr\.?)', 'Order\s*(?:No\.?|Number|#)'], self::ID_PATTERN);
            if ($order !== null) {
                $result['number'] = $order;
                $sources['number'] = 'order';
                $result['number_hint'] = 'order_reference';
            }
        }
        $result['sources'] = $sources;
        $result['issued_on_hint'] = $result['issued_on'] === null ? $this->labeledDate($text, ['Liefer(?:ungs)?datum', 'Leistungsdatum', 'Delivery\s*date']) : null;
        $result['kind_hint'] = $kindHint;
        $result['reminder_numbers'] = $reminderNumbers;
        $this->applyTaxLines($result, array_values(array_unique(array_filter([$alignedText, $text], static fn (?string $variant): bool => $variant !== null && trim($variant) !== ''))));

        return $this->finalize($result);
    }

    /**
     * Füllt leere Felder aus einer zweiten Auswertung; ein in sich stimmiges
     * Summentrio (Netto + Steuer = Brutto) ersetzt ein unstimmiges.
     *
     * @param  array<string, mixed>  $result
     * @param  array<string, string>  $sources
     * @param  array<string, mixed>  $other
     */
    private function mergeFields(array &$result, array &$sources, array $other, string $source): void {
        foreach (self::MERGE_FIELDS as $field) {
            if (($result[$field] ?? null) === null && ($other[$field] ?? null) !== null) {
                $result[$field] = $other[$field];
                $sources[$field] = $source;
            }
        }
        if (self::totalsConsistent($other) && ! self::totalsConsistent($result)) {
            foreach (['net', 'tax', 'gross'] as $field) {
                $result[$field] = $other[$field];
                $sources[$field] = $source;
            }
        }
    }

    /** @param  array<string, mixed>  $fields */
    private static function totalsConsistent(array $fields): bool {
        $net = $fields['net'] ?? null;
        $tax = $fields['tax'] ?? null;
        $gross = $fields['gross'] ?? null;

        return is_numeric($net) && is_numeric($tax) && is_numeric($gross) && abs(((float) $net + (float) $tax) - (float) $gross) <= 0.02;
    }

    /**
     * Ableitungen, Warnungen und Konfidenz nach dem Zusammenführen.
     *
     * @param  array<string, mixed>  $result
     * @return array{
     *   number: ?string, issued_on: ?string, due_on: ?string,
     *   currency: string, net: ?string, tax: ?string, gross: ?string,
     *   tax_rate: ?string, buyer_reference: ?string,
     *   confidence: int, warnings: list<string>,
     *   sources: array<string, string>, issued_on_hint: ?string, number_hint: ?string,
     *   kind_hint: ?string, reminder_numbers: list<string>,
     *   tax_breakdown: list<array<array-key, mixed>>
     * }
     */
    private function finalize(array $result): array {
        $text = static fn(string $key) => is_string($result[$key] ?? null) && $result[$key] !== '' ? (string) $result[$key] : null;
        $net = $text('net');
        $tax = $text('tax');
        $gross = $text('gross');
        $taxRate = $text('tax_rate');
        if ($net === null && $gross !== null && $tax !== null) {
            $net = $this->decimal((float) $gross - (float) $tax);
        }
        if ($tax === null && $gross !== null && $net !== null) {
            $tax = $this->decimal((float) $gross - (float) $net);
        }
        if ($taxRate === null && $net !== null && $tax !== null && (float) $net > 0.0) {
            $taxRate = $this->decimal(((float) $tax / (float) $net) * 100);
        }
        $fields = [
            'number' => $text('number'),
            'issued_on' => $text('issued_on'),
            'due_on' => $text('due_on'),
            'net' => $net,
            'tax' => $tax,
            'gross' => $gross,
            'tax_rate' => $taxRate,
            'buyer_reference' => $text('buyer_reference'),
        ];
        $warnings = [];
        foreach (['number', 'issued_on', 'net'] as $field) {
            if ($fields[$field] === null) {
                $warnings[] = 'missing_' . $field;
            }
        }
        if ($net !== null && $tax !== null && $gross !== null && abs(((float) $net + (float) $tax) - (float) $gross) > 0.02) {
            $warnings[] = 'totals_mismatch';
        }
        $sources = [];
        foreach ((array) ($result['sources'] ?? []) as $field => $source) {
            if (is_string($field) && is_string($source)) {
                $sources[$field] = $source;
            }
        }

        return [
            ...$fields,
            'currency' => (string) ($result['currency'] ?? 'EUR'),
            'confidence' => min(100, count(array_filter($fields, static fn(?string $value): bool => $value !== null)) * 12),
            'warnings' => $warnings,
            'sources' => $sources,
            'issued_on_hint' => $text('issued_on_hint'),
            'number_hint' => $text('number_hint'),
            'kind_hint' => $text('kind_hint'),
            'reminder_numbers' => array_values(array_filter((array) ($result['reminder_numbers'] ?? []), 'is_string')),
            'tax_breakdown' => array_values(array_filter((array) ($result['tax_breakdown'] ?? []), is_array(...))),
        ];
    }

    private const string TAX_LABEL = '(?:Umsatzsteuer|Mehrwertsteuer|MwSt|USt(?!\s*-?\s*Id)|VAT)';

    /**
     * Rechnungen mit mehreren Steuersätzen: Steuerzeilen je Satz sammeln und,
     * wenn Netto + Steuer das Brutto ergeben, die Steuer als Summe samt
     * Aufschlüsselung übernehmen. Sonst bleibt der erste Steuerbetrag.
     *
     * @param  array<string, mixed>  $result
     * @param  list<string>  $variants  zeilentreuer Text vor Lesetext
     */
    private function applyTaxLines(array &$result, array $variants): void {
        $result['tax_breakdown'] = [];
        $net = is_numeric($result['net'] ?? null) ? (float) $result['net'] : null;
        $gross = is_numeric($result['gross'] ?? null) ? (float) $result['gross'] : null;
        if ($gross === null) {
            return;
        }
        foreach ($variants as $variant) {
            $rows = $this->consistentTaxRows($this->taxRows($variant), $net, $gross);
            if ($rows === null) {
                continue;
            }
            $result['tax_breakdown'] = $rows;
            $result['tax'] = $this->decimal(array_sum(array_map(static fn (array $row): float => (float) $row['tax'], $rows)));
            $result['net'] ??= $this->decimal(array_sum(array_map(static fn (array $row): float => (float) $row['net'], $rows)));
            $result['sources']['tax'] = 'tax_lines';
            // Ein Mischsatz aus Gesamtsteuer und Netto gibt es nicht; Vorgabe für Positionen ist der Satz mit dem größten Netto.
            if (! in_array($result['tax_rate'] ?? null, array_column($rows, 'percent'), true)) {
                usort($rows, static fn (array $a, array $b): int => (float) $b['net'] <=> (float) $a['net']);
                $result['tax_rate'] = $rows[0]['percent'];
            }

            return;
        }
    }

    /**
     * Zeilen mit genau einem Prozentsatz: mit Steuerbeschriftung („zzgl. 7 % MwSt. 14,00“, „MwSt 19 % auf
     * 1.000,00 190,00“) oder ohne, dann nur mit Netto, Steuer und Brutto, die zum Satz passen (Steuertabelle).
     * Summenzeilen („Gesamt inkl. 19 % MwSt.“) zählen nicht.
     *
     * @return list<array{rate: float, net: ?float, tax: float, labelled: bool}>
     */
    private function taxRows(string $text): array {
        $rows = [];
        foreach (StringHelper::lines($text, skipEmpty: true) as $line) {
            if (preg_match_all('/(\d{1,2}(?:[,.]\d{1,2})?)\s*%/u', $line, $percents, PREG_OFFSET_CAPTURE) !== 1) {
                continue;
            }
            $rate = NumberHelper::normalizeDecimalStringOrNull($percents[1][0][0], CountryCode::Germany);
            if ($rate === null) {
                continue;
            }
            $head = substr($line, 0, $percents[0][0][1]);
            $tail = substr($line, $percents[0][0][1] + strlen($percents[0][0][0]));
            $labelled = preg_match('/' . self::TAX_LABEL . '/iu', $line) === 1;
            if (preg_match('/\b(?:inkl|incl|inklusive|ohne|exkl|excl|netto|brutto|gesamt|total)\b/iu', $head) === 1) {
                continue;
            }
            $plain = [];
            $base = null;
            $cursor = 0;
            foreach (AmountTokenizer::tokens($tail, skipPercent: true) as $token) {
                $between = mb_substr($tail, $cursor, $token->start - $cursor);
                $cursor = $token->end;
                if (preg_match('/(?:^|[\s(])(?:aus|von|auf|on|of|from)\s*$/iu', $between) === 1) {
                    $base ??= $token->value;
                } else {
                    $plain[] = $token->value;
                }
            }
            [$net, $tax, $complete] = self::splitTaxLine((float) $rate, $plain, $base);
            if ($tax !== null && ($labelled || $complete)) {
                $rows[] = ['rate' => (float) $rate, 'net' => $net, 'tax' => $tax, 'labelled' => $labelled];
            }
        }

        return $rows;
    }

    /**
     * Netto und Steuer einer Steuerzeile: Netto, Steuer, Brutto hintereinander; sonst ein Paar, dessen Steuer
     * zum Satz passt; sonst ein einzelner Betrag als Steuer, die Bemessungsgrundlage („auf/aus …“) per Rechnung
     * als Netto oder Brutto erkannt.
     *
     * @param  list<float>  $plain
     * @return array{0: ?float, 1: ?float, 2: bool} Netto, Steuer, vollständige Zeile
     */
    private static function splitTaxLine(float $rate, array $plain, ?float $base): array {
        $fits = static fn (float $net, float $tax): bool => abs($net * $rate / 100 - $tax) <= 0.05;
        for ($i = 0; $i + 2 < count($plain); $i++) {
            if (abs($plain[$i] + $plain[$i + 1] - $plain[$i + 2]) <= 0.01 && $fits($plain[$i], $plain[$i + 1])) {
                return [$plain[$i], $plain[$i + 1], true];
            }
        }
        if (count($plain) === 2) {
            [$a, $b] = $plain;

            return match (true) {
                $fits($a, $b) => [$a, $b, false],
                $fits($b - $a, $a) => [$b - $a, $a, false],
                $fits($a - $b, $b) => [$a - $b, $b, false],
                default => [null, null, false],
            };
        }
        if (count($plain) !== 1) {
            return [null, null, false];
        }
        $tax = $plain[0];

        return match (true) {
            $base !== null && $fits($base, $tax) => [$base, $tax, false],
            $base !== null && $fits($base - $tax, $tax) => [$base - $tax, $tax, false],
            default => [null, $tax, false],
        };
    }

    /**
     * Aufschlüsselung ab zwei Sätzen, nur wenn sie aufgeht: Netto je Satz fehlt → aus der Steuer zurückgerechnet,
     * ein Satz 0 % bzw. die Rundung trägt den Rest zum Netto; Netto + Steuer muss das Brutto treffen.
     * Wiederholte Steuerzeilen (Fußzeile je Seite) zählen einmal.
     *
     * @param  list<array{rate: float, net: ?float, tax: float, labelled: bool}>  $rows
     * @return list<array{percent: string, net: string, tax: string}>|null
     */
    private function consistentTaxRows(array $rows, ?float $net, float $gross): ?array {
        $seen = [];
        // Je Satz ein Index in die parallelen Listen.
        $index = [];
        $rates = [];
        $taxes = [];
        $nets = [];
        $complete = [];
        foreach ($rows as $row) {
            $key = sprintf('%.2f|%s|%.2f', $row['rate'], $row['net'] === null ? '-' : sprintf('%.2f', $row['net']), $row['tax']);
            if ($row['labelled'] && isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $rate = 'r' . sprintf('%.2f', $row['rate']);
            if (! isset($index[$rate])) {
                $index[$rate] = count($rates);
                $rates[] = $row['rate'];
                $taxes[] = 0.0;
                $nets[] = 0.0;
                $complete[] = true;
            }
            $i = $index[$rate];
            $taxes[$i] += $row['tax'];
            $nets[$i] += $row['net'] ?? 0.0;
            $complete[$i] = $complete[$i] && $row['net'] !== null;
        }
        if (count($rates) < 2) {
            return null;
        }
        $missing = array_keys(array_filter($complete, static fn (bool $done): bool => ! $done));
        $zero = array_values(array_filter($missing, static fn (int $i): bool => $rates[$i] <= 0.0));
        if (count($zero) > 1 || ($zero !== [] && $net === null)) {
            return null;
        }
        foreach ($missing as $i) {
            if ($rates[$i] > 0.0) {
                $nets[$i] = round($taxes[$i] * 100 / $rates[$i], 2);
            }
        }
        $tax = array_sum($taxes);
        $net ??= array_sum($nets);
        $rest = round($net - array_sum($nets), 2);
        if ($zero !== []) {
            $nets[$zero[0]] = $rest;
        } elseif ($missing !== [] && abs($rest) <= 0.05 * count($missing)) {
            // Rundungsrest aus dem Zurückrechnen trägt der größte zurückgerechnete Satz.
            usort($missing, static fn (int $a, int $b): int => $nets[$b] <=> $nets[$a]);
            $nets[$missing[0]] += $rest;
        }
        if (abs(array_sum($nets) - $net) > 0.02 || abs($net + $tax - $gross) > 0.02) {
            return null;
        }
        arsort($rates);

        return array_map(fn (int $i): array => [
            'percent' => $this->decimal($rates[$i]),
            'net' => $this->decimal($nets[$i]),
            'tax' => $this->decimal($taxes[$i]),
        ], array_keys($rates));
    }

    /** Kennung einer Rechnung: mindestens eine Ziffer, Buchstaben, Ziffern und ._/- (MVP-1251). */
    private const string ID_PATTERN = '(?=[A-Z0-9._\/-]*\d)[A-Z0-9][A-Z0-9._\/-]{1,63}';

    private function mentionsInvoiceNumberLabel(string $text): bool {
        return preg_match('/Rechnungs?\s*[-.\/]?\s*(?:Nummer|Nr\.?)|Beleg\s*[-.]?\s*(?:nummer|Nr\.?)|\b(?:Re|Rg|RE)\.?\s*-?\s*Nr\.?|Invoice\s*(?:Number|No\.?|ID|#)/iu', $text) === 1;
    }

    /**
     * „Rechnung 2025-0815“, „RECHNUNG Nr. 4711“, „Invoice 10023“: Kennung direkt hinter dem Titel am Zeilenanfang
     * (MVP-1251). Ein Datum hinter dem Titel ist keine Nummer, eine Kennung braucht vier Zeichen mit Ziffer.
     */
    private function titledNumber(string $text): ?string {
        if (preg_match('/^[ \t]*(?:Rechnung|Invoice)(?:\s*\/\s*(?:Rechnung|Invoice))?[ \t]*(?:Nr\.?|No\.?|#)?[ \t]*[:#]?[ \t]*(?!\d{1,2}\.\d{1,2}\.\d{2,4}(?![\d.]))((?=[A-Z0-9._\/-]*\d)[A-Z0-9][A-Z0-9._\/-]{3,63})(?![\p{L}\d])/imu', $text, $matches) !== 1) {
            return null;
        }

        return $matches[1];
    }

    /**
     * Kopf-/Wertezeilen (MVP-1215): eine Zeile aus Beschriftungen, die nächste
     * mit den Werten in derselben Reihenfolge — typisch für Rechnungsköpfe in
     * Tabellenform. Werte werden nach Art (Datum, Betrag, Kennung) verbraucht.
     *
     * @return array<string, string>
     */
    private function pairedRows(string $text): array {
        $lines = preg_split('/\n/', $text) ?: [];
        $found = [];
        foreach ($lines as $index => $line) {
            $labels = $this->labelsOf($line);
            if (count($labels) < 2 || $this->isValueLine($line)) {
                continue;
            }
            for ($next = $index + 1; $next <= min($index + 3, count($lines) - 1); $next++) {
                $candidate = $lines[$next];
                if (trim($candidate) === '') {
                    continue;
                }
                if (preg_match('/\d/', $candidate) !== 1 || count($this->labelsOf($candidate)) >= 2) {
                    break;
                }
                $found += $this->assign($labels, $this->tokensOf($candidate));
                break;
            }
        }

        return $found;
    }

    /**
     * Blockpaarung (MVP-1215): mehrere Zeilen, die je nur eine Beschriftung
     * tragen, und später ein Block aus je einem Wert pro Zeile in derselben
     * Reihenfolge — so gibt pdftotext Spaltenblöcke aus (erst alle
     * Beschriftungen, dann alle Werte).
     *
     * @return array<string, string>
     */
    private function pairedBlocks(string $text): array {
        $lines = array_values(array_filter(array_map(trim(...), preg_split('/\n/', $text) ?: []), static fn(string $line): bool => $line !== ''));
        $found = [];
        $count = count($lines);
        for ($index = 0; $index < $count; $index++) {
            $labels = [];
            $end = $index;
            while ($end < $count) {
                $only = $this->labelsOf($lines[$end]);
                if (count($only) !== 1 || ! $this->isLabelOnly($lines[$end], $only[0][0])) {
                    break;
                }
                $labels[] = $only[0];
                $end++;
            }
            if (count($labels) < 2) {
                continue;
            }
            for ($start = $end; $start <= min($end + 40, $count - 1); $start++) {
                $values = [];
                for ($cursor = $start; $cursor < $count && count($values) < count($labels); $cursor++) {
                    // Reine Währungs- oder Prozentzeilen („EUR“, „19,0%“) unterbrechen den Wertblock nicht, eine
                    // Währung hinter dem Wert („139,95 EUR“) gehört zu ihm (MVP-1251).
                    $tokens = $this->valueTokens($lines[$cursor]);
                    if ($tokens === []) {
                        continue;
                    }
                    if (count($tokens) !== 1 || $tokens[0]['type'] === 'other' || $this->labelsOf($lines[$cursor]) !== []) {
                        break;
                    }
                    $values[] = $tokens[0];
                }
                if (count($values) >= 2) {
                    $found += $this->assign(array_slice($labels, 0, count($values)), $values);
                    break;
                }
            }
            $index = $end - 1;
        }

        return $found;
    }

    /**
     * @param  list<array{0: string, 1: string}>  $labels
     * @param  list<array{type: string, value: string}>  $tokens
     * @return array<string, string>
     */
    private function assign(array $labels, array $tokens): array {
        $found = [];
        $position = 0;
        foreach ($labels as [, $field]) {
            // Währungszeichen und Füllwörter zwischen den Werten überspringen.
            while ($position < count($tokens) && $tokens[$position]['type'] === 'other') {
                $position++;
            }
            if ($position >= count($tokens)) {
                break;
            }
            $token = $tokens[$position];
            $expected = match ($field) {
                'issued_on', 'due_on' => 'date',
                'gross', 'net', 'tax' => 'amount',
                'number' => 'id',
                default => null,
            };
            if ($expected !== null && $token['type'] !== $expected) {
                break;
            }
            $position++;
            if ($field === 'skip' || isset($found[$field])) {
                continue;
            }
            $value = match ($expected) {
                'date' => DateHelper::parseWithCountryPreference($token['value'], CountryCode::Germany)?->format('Y-m-d'),
                'amount' => ($normalized = NumberHelper::normalizeDecimalStringOrNull($token['value'], CountryCode::Germany)) !== null ? $this->decimal((float) $normalized) : null,
                default => mb_substr($token['value'], 0, 100),
            };
            if ($value !== null) {
                $found[$field] = $value;
            }
        }

        return $found;
    }

    /** @return list<array{0: string, 1: string}> Beschriftungen einer Zeile in Lesereihenfolge (Muster, Feld) */
    private function labelsOf(string $line): array {
        $alternatives = implode('|', array_map(static fn(array $label): string => '(?:' . $label[0] . ')', self::PAIR_LABELS));
        if (preg_match_all('/(?<![\p{L}])(' . $alternatives . ')(?![\p{L}])/iu', $line, $matches) < 1) {
            return [];
        }
        $labels = [];
        foreach ($matches[1] as $match) {
            foreach (self::PAIR_LABELS as $label) {
                if (preg_match('/^(?:' . $label[0] . ')$/iu', $match) === 1) {
                    $labels[] = $label;
                    break;
                }
            }
        }

        return $labels;
    }

    private function isLabelOnly(string $line, string $pattern): bool {
        return preg_match('/^\s*(?:' . $pattern . ')\s*[:.]?\s*$/iu', $line) === 1;
    }

    /**
     * Werte einer Zeile ohne Währungs- und Prozent-Token (MVP-1251); leer, wenn die Zeile nur daraus besteht.
     *
     * @return list<array{type: string, value: string}>
     */
    private function valueTokens(string $line): array {
        return array_values(array_filter($this->tokensOf($line), static function (array $token): bool {
            if ($token['type'] !== 'other') {
                return true;
            }

            return trim(CurrencyHelper::stripSymbols($token['value'])) !== '' && preg_match('/^\d{1,2}(?:[,.]\d{1,2})?\s*%$/', $token['value']) !== 1;
        }));
    }

    /** Eine Zeile, die schon Werte trägt (Datum oder Betrag), ist keine reine Kopfzeile. */
    private function isValueLine(string $line): bool {
        return ValueWords::lineHasValue($line);
    }

    /** @return list<array{type: string, value: string}> Werte einer Zeile: Datum, Betrag, Kennung oder Sonstiges */
    private function tokensOf(string $line): array {
        $tokens = [];
        foreach (StringHelper::words($line) as $raw) {
            $value = trim($raw, " \t:;");
            if ($value === '') {
                continue;
            }
            $tokens[] = ['type' => match (true) {
                ValueWords::isDate($value) => 'date',
                ValueWords::isAmount($value) => 'amount',
                preg_match('/^(?=[A-Z0-9._\/-]*\d)[A-Z0-9][A-Z0-9._\/-]{1,63}$/i', $value) === 1 => 'id',
                default => 'other',
            }, 'value' => $value];
        }

        return $tokens;
    }

    /**
     * Belegart aus dem Text (MVP-1216): Mahnung, Lieferschein, Auftrags-/
     * Bestellbestätigung, Angebot, Versandmarke. Nur ein Hinweis — die
     * Entscheidung bleibt beim Menschen. Mahnungen nennen die angemahnten
     * Rechnungsnummern.
     *
     * @param  array<string, mixed>  $result
     * @return array{kind: ?string, numbers: list<string>}
     */
    private function kindHint(string $text, array $result): array {
        $head = mb_substr($text, 0, 4000);
        $titled = static fn(string $pattern): bool => preg_match('/^[ \t]*(?:' . $pattern . ')(?![\p{L}])/imu', $head) === 1;
        $mentions = static fn(string $pattern): bool => preg_match('/(?<![\p{L}])(?:' . $pattern . ')(?![\p{L}])/iu', $head) === 1;
        $hasAmount = $result['gross'] !== null || $result['net'] !== null
            || array_filter(AmountTokenizer::tokens($head), static fn(\CommonToolkit\ValueObjects\AmountToken $token): bool => $token->currency !== null) !== [];

        if ($titled('(?:\d\.\s*)?Mahnung|Zahlungserinnerung|Letzte\s+Mahnung|Payment\s+reminder') || $mentions('Mahnstufe|Mahngeb.hr(?:en)?|Mahnbetrag')) {
            preg_match_all('/(?<![\p{L}\d])([A-Z]{2,8}-?\d{5,}|\d{6,12})(?![\p{L}\d])/u', $head, $matches);
            $numbers = [];
            foreach ($matches[1] as $candidate) {
                // Reine Ziffernfolgen nur aus Zeilen, die von Rechnungen sprechen — sonst Telefon, IBAN, Kundennummer.
                if (preg_match('/^\d+$/', $candidate) === 1 && preg_match('/^[^\n]*(?:Rechnung|ReNr|Re\.-?Nr|Beleg)[^\n]*' . preg_quote($candidate, '/') . '/imu', $head) !== 1) {
                    continue;
                }
                $numbers[] = $candidate;
            }

            return ['kind' => 'reminder', 'numbers' => array_values(array_unique($numbers))];
        }
        $invoiceTitled = $titled('Rechnung|Invoice|Gutschrift|Rechnungskorrektur');
        if (! $invoiceTitled && $titled('Lieferschein|Delivery\s+note')) {
            return ['kind' => 'delivery_note', 'numbers' => []];
        }
        if (! $invoiceTitled && $titled('Auftragsbest.tigung|Bestellbest.tigung|Order\s+confirmation')) {
            return ['kind' => 'order_confirmation', 'numbers' => []];
        }
        if (! $invoiceTitled && ($titled('Angebot|Kostenvoranschlag|Quotation') || $mentions('Angebot\s+g.ltig\s+bis'))) {
            return ['kind' => 'quote', 'numbers' => []];
        }
        if (! $invoiceTitled && ! $hasAmount && $mentions('Versandmarke|Paketmarke|Sendungsnummer|Sendungsnr\.?|Entgelt\s+bezahlt|Online\s+Frankierung|Frankierung')) {
            return ['kind' => 'shipping_label', 'numbers' => []];
        }

        return ['kind' => null, 'numbers' => []];
    }

    /**
     * Beschriftungssuche in einem Text: Nummer, Daten, Beträge, Referenz.
     *
     * @return array{
     *   number: ?string, issued_on: ?string, due_on: ?string,
     *   currency: string, net: ?string, tax: ?string, gross: ?string,
     *   tax_rate: ?string, buyer_reference: ?string,
     *   confidence: int, warnings: list<string>
     * }
     */
    private function analyzeFields(string $text): array {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = preg_replace('/[\x{00A0}\t]+/u', ' ', $text) ?? $text;

        // Schreibweisen aus echten Eingängen: „Rechnung Nr.“, „Rechnungs-Nr.:“, „Re.-Nr.“, „Beleg-Nr.“, „Invoice #“;
        // der Wert muss eine Ziffer enthalten, sonst fängt „Rechnungsnummer siehe oben“ das Wort „siehe“.
        $number = $this->labeledValue($text, [
            'Rechnungs?\s*[-.\/]?\s*(?:Nummer|Nr\.?)',
            'Beleg\s*[-.]?\s*(?:nummer|Nr\.?)',
            '\b(?:Re|Rg|RE)\.?\s*-?\s*Nr\.?',
            'Invoice\s*(?:Number|No\.?|ID|#)',
        ], self::ID_PATTERN) ?? $this->titledNumber($text);
        // Datum: beschriftet, sonst „Ort, Datum“ im Briefkopf, sonst nacktes „Datum:“ (MVP-1215, F4).
        $issuedOn = $this->labeledDate($text, ['Rechnungsdatum', 'Belegdatum', 'Ausstellungsdatum', 'Invoice\s*date'])
            ?? $this->placeDate($text)
            ?? $this->labeledDate($text, ['(?<![\p{L}])Datum']);
        $dueOn = $this->labeledDate($text, ['F.llig(?:keit(?:sdatum)?|\s*am)', 'Zahlbar\s*bis', 'Due\s*date']);
        $buyerReference = $this->labeledValue($text, [
            'Leitweg-?ID',
            'Käuferreferenz',
            'Bestellreferenz',
            'Buyer\s*reference',
        ], '[A-Z0-9][A-Z0-9._\/-]{2,99}');

        $net = $this->labeledAmount($text, [
            'Nettobetrag',
            'Netto(?:summe|warenwert|auftragswert|wert)?',
            'Gesamt(?:preis|wert|betrag)?\s*(?:[A-Z]{3}|€|\$|£)?\s*\(?\s*(?:netto|ohne\s*(?:MwSt|USt)\.?|exkl\.?\s*(?:MwSt|USt)\.?)\s*\)?',
            'Summe\s*netto(?:wert|betrag)?',
            'Rechnungsbetrag\s*\(?\s*netto\s*\)?',
            'Zwischensumme',
            'Net\s*amount',
            'Subtotal',
        ]);
        // Steuer: „MwSt.-Betrag (19%) 89,00“ zählt, „ohne/inkl./zzgl. MwSt. 468,41“ nennt den Netto- bzw. Bruttobetrag (MVP-1215).
        $notQualified = '(?<!ohne )(?<!exkl\\. )(?<!inkl\\. )(?<!zzgl\\. )(?<!exkl )(?<!inkl )(?<!zzgl )';
        $tax = $this->labeledAmount($text, [
            $notQualified . '(?:Umsatzsteuer|Mehrwertsteuer|MwSt|USt(?!-Id))\\.?\\s*-?\\s*Betrag',
            $notQualified . '(?:Umsatzsteuer|Mehrwertsteuer|MwSt\\.?|USt\\.?(?!-Id)|VAT)',
        ]);
        // Brutto (MVP-1215, F3): „Gesamt EUR inkl. MwSt.“, „Gesamtpreis (inkl. MwSt.)“, „Total EUR inkl. MwSt.“,
        // „Gesamtwert“ (MVP-1251); „… Netto“ zählt nie.
        $gross = $this->labeledAmount($text, [
            'Rechnungsbetrag\s*\(?\s*(?:brutto|inkl\.?\s*(?:MwSt|USt)\.?)\s*\)?',
            'Rechnungsbetrag(?!\s*\(?\s*(?:netto|brutto))',
            'Rechnungssumme',
            'Gesamtbetrag',
            'Gesamtsumme',
            'Gesamtwert(?!\s*\(?\s*netto)',
            'Endbetrag',
            'Endsumme',
            'Gesamt(?:preis|wert|summe)?\s*(?:[A-Z]{3}|€|\$|£)?\s*\(?\s*(?:brutto|inkl\.?\s*(?:MwSt|USt|Mehrwertsteuer|Umsatzsteuer)\.?)\s*\)?',
            'Summe\s*(?:[A-Z]{3}|€|\$|£)?\s*(?:brutto|inkl\.?\s*(?:MwSt|USt)\.?)',
            'Brutto(?:betrag|summe|preis)',
            'Zahlbetrag',
            'Zahlungsbetrag',
            'zu\s*zahlen(?:der\s*Betrag)?',
            'Total\s*(?:[A-Z]{3}|€|\$|£)?\s*\(?\s*(?:brutto|incl\.?|inkl\.?\s*(?:MwSt|USt|VAT|Mehrwertsteuer|Umsatzsteuer)\.?)\s*\)?',
            'Grand\s*total',
            'Total\s*amount',
            'Amount\s*(?:due|payable)',
            'Balance\s*due',
            'Total(?!\s*(?:net|excl))',
        ], last: true);

        // Keine Ableitung hier: nur gefundene Werte zählen für die Summenprobe beim
        // Zusammenführen (MVP-1215); abgeleitet wird einmal am Ende in finalize().
        $taxRate = $this->taxRate($text);

        $currency = $this->documentCurrency($text);

        $warnings = [];
        foreach (
            [
                'number' => $number,
                'issued_on' => $issuedOn,
                'net' => $net,
            ] as $field => $value
        ) {
            if ($value === null) {
                $warnings[] = 'missing_' . $field;
            }
        }
        if (
            $net !== null && $tax !== null && $gross !== null
            && abs(((float) $net + (float) $tax) - (float) $gross) > 0.02
        ) {
            $warnings[] = 'totals_mismatch';
        }

        $found = count(array_filter([$number, $issuedOn, $dueOn, $net, $tax, $gross, $taxRate, $buyerReference], static fn(mixed $value): bool => $value !== null));

        return [
            'number' => $number,
            'issued_on' => $issuedOn,
            'due_on' => $dueOn,
            'currency' => $currency,
            'net' => $net,
            'tax' => $tax,
            'gross' => $gross,
            'tax_rate' => $taxRate,
            'buyer_reference' => $buyerReference,
            'confidence' => min(100, $found * 12),
            'warnings' => $warnings,
        ];
    }

    /** @param list<string> $labels */
    private function labeledValue(string $text, array $labels, string $valuePattern): ?string {
        $pattern = '/(?:' . implode('|', $labels) . ')\s*[:#]?\s*(' . $valuePattern . ')/iu';
        if (preg_match($pattern, $text, $matches) !== 1) {
            return null;
        }

        return mb_substr(trim($matches[1]), 0, 100);
    }

    /** @param list<string> $labels */
    private function labeledDate(string $text, array $labels): ?string {
        $raw = $this->labeledValue($text, $labels, '(?:\d{1,2}[.\/-]\d{1,2}[.\/-]\d{2,4}|\d{4}-\d{2}-\d{2})');
        if ($raw === null) {
            return null;
        }

        return DateHelper::parseWithCountryPreference($raw, CountryCode::Germany)?->format('Y-m-d');
    }

    /** @param list<string> $labels */
    private function labeledAmount(string $text, array $labels, bool $last = false): ?string {
        // Klammerzusatz („Gesamtbetrag (Versandkostenanteil 8,20 EUR)“), Steuerzusatz („Rechnungsbetrag inkl.
        // Versicherungssteuer“) und Steuersatz („MwSt. 19 %“) hinter der Beschriftung werden übersprungen; den
        // Betrag liest der AmountTokenizer (Schreibweisen und Währungen aus dem common-toolkit). Er muss an der
        // Beschriftung hängen — ein loses „[\d .]+“ nahm früher ein Datum mit („16.03.2025 201,93“ →
        // 16.032.025.201,93, Befund 2026-10-20).
        $pattern = '/(?:' . implode('|', $labels) . ')(?:\s*\([^()\n]{0,80}\))?(?:[ \t]*(?:inkl|incl|zzgl|inklusive|zuz.glich)\.?[ \t]*\p{L}*(?:steuer|tax)(?![\p{L}]))?[ \t]*:?[ \t]*(?:\d{1,2}(?:[,.]\d{1,2})?[ \t]*%)?((?:[ \t]*\n)*[^\n]*)/iu';
        if (preg_match_all($pattern, $text, $matches) < 1) {
            return null;
        }

        $values = [];
        foreach ($matches[1] as $rest) {
            $value = $this->attachedAmount($rest);
            if ($value !== null) {
                $values[] = $value;
            }
        }
        if ($values === []) {
            return null;
        }

        return $last ? end($values) : reset($values);
    }

    /**
     * Erster Betrag, der an der Beschriftung hängt (MVP-1251): zwischen Beschriftung bzw. vorigem Betrag und dem
     * Betrag nur Leerraum, Vorzeichen, Währung und höchstens vier weitere Zeichen ohne Ziffer. Ein Betrag vor einem
     * Prozentzeichen ist ein Satz („Endbetrag sind 19,00% Umsatzsteuer“), einer hinter „aus/von“ die
     * Bemessungsgrundlage („MwSt 19% aus 49,21 EUR  9,35“) — beide werden übersprungen.
     */
    private function attachedAmount(string $rest): ?string {
        $cursor = 0;
        foreach (AmountTokenizer::tokens($rest) as $token) {
            $between = mb_substr($rest, $cursor, $token->start - $cursor);
            $cursor = $token->end;
            $isBase = preg_match('/(?:^|[\s(])(?:aus|von|auf|on|of|from)\s*$/iu', $between) === 1;
            $filler = preg_replace('/[\s+\-−–]/u', '', CurrencyHelper::stripSymbols($between)) ?? '';
            if (preg_match('/\d/', $filler) === 1 || mb_strlen($filler) > 4) {
                return null;
            }
            if ($isBase || preg_match('/^\s*%/u', mb_substr($rest, $token->end)) === 1) {
                continue;
            }

            return $this->decimal($token->value);
        }

        return null;
    }

    /**
     * Belegwährung: die häufigste Währung an den Beträgen; steht keine am Betrag,
     * der erste genannte Code bzw. das Symbol einer Auszugswährung; sonst EUR.
     */
    private function documentCurrency(string $text): string {
        $counts = [];
        foreach (AmountTokenizer::tokens($text) as $token) {
            if ($token->currency !== null) {
                $counts[$token->currency] = ($counts[$token->currency] ?? 0) + 1;
            }
        }
        if ($counts !== []) {
            arsort($counts);

            return (string) array_key_first($counts);
        }
        foreach (CurrencyCode::cases() as $code) {
            if (! $code->isStatementCurrency() || $code === CurrencyCode::Euro) {
                continue;
            }
            // Nur Code und Zeichen ohne Buchstaben zählen frei im Text — „Fr.“ ist auch die Anrede, als Währung erkennt es nur der Tokenizer am Betrag.
            $symbols = array_filter($code->getSymbols(), static fn(string $symbol): bool => preg_match('/\p{L}/u', $symbol) !== 1);
            $spellings = ['(?<![\p{L}])' . $code->value . '(?![\p{L}])', ...array_map(static fn(string $symbol): string => preg_quote($symbol, '/'), $symbols)];
            if (preg_match('/' . implode('|', $spellings) . '/u', $text) === 1) {
                return $code->value;
            }
        }

        return CurrencyCode::Euro->value;
    }

    /** „Starnberg, 31.08.2025“ bzw. „Potsdam, den 12.03.2025“ im Briefkopf (MVP-1215). */
    private function placeDate(string $text): ?string {
        if (preg_match('/(?<![\p{L}])[A-ZÄÖÜ][\p{L}.\-]{2,30}(?:\s[A-ZÄÖÜ][\p{L}.\-]{2,30})?,\s*(?:den\s+)?(\d{1,2}\.\d{1,2}\.\d{2,4})(?!\d)/u', $text, $matches) !== 1) {
            return null;
        }

        return DateHelper::parseWithCountryPreference($matches[1], CountryCode::Germany)?->format('Y-m-d');
    }

    private function taxRate(string $text): ?string {
        if (preg_match('/(?:Umsatzsteuer|Mehrwertsteuer|MwSt\.?|USt\.?|VAT)\s*(?:\([A-Z]\))?\s*[:]?\s*(\d{1,2}(?:[,.]\d{1,2})?)\s*%/iu', $text, $matches) !== 1) {
            return null;
        }

        $normalized = NumberHelper::normalizeDecimalStringOrNull($matches[1], CountryCode::Germany);

        return $normalized !== null ? $this->decimal((float) $normalized) : null;
    }

    private function decimal(float $value): string {
        return NumberHelper::toUSFormat(max(0.0, $value), 2);
    }
}
