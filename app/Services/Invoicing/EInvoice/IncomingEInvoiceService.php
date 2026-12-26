<?php
/*
 * Created on   : Wed Jul 08 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : IncomingEInvoiceService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Invoicing\EInvoice;

use CommonToolkit\Helper\Data\{CryptoHelper, EmailHelper, StringHelper, XmlHelper};
use CommonToolkit\Helper\Data\NumberHelper;
use CommonToolkit\Helper\FileSystem\{File, Folder};
use CommonToolkit\Helper\FileSystem\FileTypes\TifFile;
use ERechnungToolkit\Entities\{Document as EInvoiceDocument, Party};
use ERechnungToolkit\Enums\ERechnungProfile;
use ERechnungToolkit\Exceptions\{MalformedXmlException, UnsupportedFormatException};
use ERechnungToolkit\Parsers\{ERechnungParser, ZugferdPdfParser};
use ERechnungToolkit\Validators\{CiiSchemaValidator, UblSchemaValidator};
use ERRORToolkit\Exceptions\FileSystem\FileNotWrittenException;
use RuntimeException;
use SimpleXMLElement;
use Throwable;

/**
 * Eingangs-E-Rechnung (Nachtrag 045b): parst XRechnung/ZUGFeRD über das
 * php-erechnung-toolkit — XML direkt (ERechnungParser, mit eingebauter
 * UBL/CII-Formaterkennung), PDF über den eingebetteten ZUGFeRD-Anhang
 * (ZugferdPdfParser, braucht das pdf-toolkit). Die Rechnung wird NICHT als
 * lokale Invoice übernommen (Rechnungshoheit beim externen Programm) —
 * nur angezeigt und als Document (Typ Rechnung) im DMS abgelegt.
 */
class IncomingEInvoiceService {
    /** Kleinere Bilder sind Logos oder Signaturbilder, keine fotografierten Belege. */
    private const int MIN_IMAGE_BYTES = 20_000;

    /**
     * Versucht, Dateiinhalt als E-Rechnung zu parsen. `null`, wenn es keine
     * (lesbare) E-Rechnung ist — Aufrufer behandeln das als „normale Datei".
     */
    public function parse(string $contents, ?string $mime = null, ?string $path = null): ?EInvoiceDocument {
        return $this->read($contents, $mime, $path)['document'];
    }

    /**
     * Wie {@see parse()}, dazu die Hinweise des Lesers: Codes und Mengen, die
     * er nicht zuordnen konnte, oder der Grund, warum eine E-Rechnung gar nicht
     * lesbar ist (Belegwährung, Rechnungsdatum). Hinweise zu Anhängen gehören zu
     * {@see IncomingSupportingDocuments} und fehlen hier.
     *
     * @return array{document: ?EInvoiceDocument, notices: list<string>}
     */
    private function read(string $contents, ?string $mime, ?string $path): array {
        $kind = self::contentKind($contents, $mime);
        if ($kind === null) {
            return ['document' => null, 'notices' => []];
        }

        $parser = $kind === 'pdf' ? new ZugferdPdfParser : new ERechnungParser;
        try {
            $document = $parser instanceof ZugferdPdfParser ? $this->parsePdf($parser, $contents, $path) : $parser->parse($contents);
            $notices = $parser->getNotices();
        } catch (UnsupportedFormatException|MalformedXmlException) {
            return ['document' => null, 'notices' => []];
        } catch (RuntimeException $e) {
            // Unbekannter Code oder fehlende Pflichtangabe (Rechnungsdatum): Der Leser nennt die Stelle.
            return ['document' => null, 'notices' => [$e->getMessage()]];
        } catch (Throwable) {
            return ['document' => null, 'notices' => []];
        }

        return ['document' => $document, 'notices' => array_values(array_filter($notices, static fn (string $notice): bool => ! str_starts_with($notice, 'Anhang ')))];
    }

    /**
     * Rohes Rechnungs-XML des Eingangs (MVP-166): XML-Uploads direkt,
     * ZUGFeRD-PDFs über die Toolkit-Extraktion (null = nicht extrahierbar).
     */
    public function extractXml(string $contents, ?string $mime = null, ?string $path = null): ?string {
        $kind = self::contentKind($contents, $mime);
        if ($kind !== 'pdf') {
            return $kind === 'xml' ? $contents : null;
        }
        $parser = new ZugferdPdfParser;
        if (! $parser->isAvailable()) {
            return null;
        }

        try {
            // Kanäle ohne Datei (Mail, Peppol, API) liefern nur Bytes — bisher
            // blieb deren ZUGFeRD-XML deshalb ungeprüft.
            return $path !== null && File::isFile($path)
                ? $parser->extractXml($path)
                : $parser->extractXmlFromString($contents);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Inhaltstyp der Vorschau des Originals: PDF und Bilder, die Browser
     * selbst anzeigen, wie abgelegt; ein TIFF-Scan kommt als PDF
     * ({@see previewBody()}). null = XML oder unbekannt.
     */
    public static function previewMime(string $contents): ?string {
        $mime = $contents === '' ? false : File::mimeTypeFromContent($contents);

        return match (true) {
            $mime === 'image/tiff' => 'application/pdf',
            in_array($mime, ['application/pdf', 'image/jpeg', 'image/png', 'image/gif', 'image/webp'], true) => $mime,
            default => null,
        };
    }

    /**
     * Inhalt der Vorschau zu {@see previewMime()}: unverändert, ein TIFF-Scan
     * als PDF; null, wenn die Umwandlung scheitert (etwa ohne libtiff-tools).
     * Umgewandelt wird eine Kopie — convertToPdf() repariert eine ungültige
     * Quelle an Ort und Stelle, das abgelegte Original bliebe nicht unberührt.
     */
    public static function previewBody(string $contents): ?string {
        if (File::mimeTypeFromContent($contents) !== 'image/tiff') {
            return $contents;
        }

        return Folder::withTemp(static function (string $directory) use ($contents): ?string {
            $tiff = $directory . DIRECTORY_SEPARATOR . 'original.tif';
            $pdf = $directory . DIRECTORY_SEPARATOR . 'original.pdf';
            File::write($tiff, $contents);
            try {
                TifFile::convertToPdf($tiff, $pdf, deleteSourceFile: false);
            } catch (Throwable) {
                return null;
            }

            return File::read($pdf);
        }, 'tiff-preview-');
    }

    /**
     * PDF oder XML am Inhalt entschieden, nicht am gemeldeten Typ: Absender
     * melden PDFs als `application/x-download`, vor `%PDF-` darf Vorspann
     * stehen, und `<<` steht in jedem PDF-Kopf — ein Präfix-Sniff gab solche
     * PDFs als „XML“ an den E-Rechnungs-Parser. XML ohne Prolog meldet finfo
     * als Text, deshalb entscheidet dort die erste Klammer.
     *
     * @return 'pdf'|'xml'|null
     */
    private static function contentKind(string $contents, ?string $mime): ?string {
        if ($contents === '') {
            return null;
        }
        if (File::mimeTypeFromContent($contents) === 'application/pdf') {
            return 'pdf';
        }
        // UTF-16 und UTF-32 setzen Nullbytes vor oder hinter jedes Zeichen;
        // Big Endian begann deshalb nie mit der Klammer und galt nicht als XML.
        $head = str_replace("\0", '', substr(StringHelper::stripBom($contents), 0, 256));
        if (str_starts_with(ltrim($head, " \t\r\n"), '<')) {
            return 'xml';
        }

        return $mime !== null && str_contains($mime, 'pdf') ? 'pdf' : null;
    }

    /**
     * Eingangs-Validierung (MVP-166): XSD der tatsächlichen Syntax (UBL oder
     * CII, gewählt am Wurzelelement) + KoSIT (XSD/EN-16931/CIUS).
     * Verfügbarkeit wird transparent ausgewiesen. Für Altprofile (ZUGFeRD 1.0)
     * entfällt KoSIT: die XRechnung-Konfiguration kennt kein Szenario dafür,
     * jeder Lauf kostete einen JVM-Start und endete „abgelehnt“ ohne Meldung.
     *
     * @return array{schema_checked: bool, schema_errors: array<int, string>, kosit_applicable: bool, kosit_available: bool, kosit_valid: bool|null, kosit_scenario: string|null, kosit_errors: array<int, string>}
     */
    public function validateXml(string $xml, ?ERechnungProfile $profile = null): array {
        $result = [
            'schema_checked' => false,
            'schema_errors' => [],
            'kosit_applicable' => ! ($profile?->isLegacy() ?? false),
            'kosit_available' => false,
            'kosit_valid' => null,
            'kosit_scenario' => null,
            'kosit_errors' => [],
        ];

        // XXE-gehärteter Root-Sniff für die XSD-Auswahl. Bisher kannte nur das
        // UBL-Schema den Eingang — jede ZUGFeRD-/CII-Rechnung blieb ungeprüft.
        $parsed = XmlHelper::safeLoadString($xml);
        if ($parsed instanceof SimpleXMLElement) {
            $root = $parsed->getName();
            $cii = new CiiSchemaValidator;
            $ubl = new UblSchemaValidator;
            $schema = match (true) {
                $cii->supports($root, dom_import_simplexml($parsed)->namespaceURI) => $cii,
                $ubl->supports($root) => $ubl,
                default => null,
            };
            if ($schema !== null && $schema->isAvailable()) {
                $result['schema_checked'] = true;
                $result['schema_errors'] = $schema->validate($xml);
            }
        }

        if (! $result['kosit_applicable']) {
            return $result;
        }

        $kosit = new \ERechnungToolkit\Validators\KositValidator;
        $result['kosit_available'] = $kosit->isAvailable();
        if ($result['kosit_available']) {
            $report = $kosit->validate($xml);
            $result['kosit_valid'] = $report->isAccepted();
            // null = kein Prüfszenario für dieses Format: abgelehnt ohne Einzelmeldung.
            $result['kosit_scenario'] = $report->getScenarioName();
            $result['kosit_errors'] = array_map('strval', $report->getErrors());
        }

        return $result;
    }

    /**
     * Kernfelder für Anzeige/Flash — die Detailseite parst das Original
     * bei jedem Aufruf erneut (kein eigenes Schema, Quelle bleibt die Datei).
     *
     * @return array{number: string, issue_date: ?string, due_date: ?string, seller: ?string, seller_vat: ?string, seller_tax_number: ?string, seller_register_number: ?string, seller_country: ?string, seller_email: ?string, buyer: ?string, buyer_vat: ?string, buyer_country: ?string, seller_address: array{street: ?string, zip: ?string, city: ?string, country: ?string}, buyer_address: array{street: ?string, zip: ?string, city: ?string, country: ?string}, type_code: string, tax_breakdown: list<array{category: string, percent: float, net: string, tax: string}>, currency: string, net: string, tax: string, gross: string, profile: string, profile_legacy: bool, lines: int, order_reference: ?string, buyer_reference: ?string, project_reference: ?string, creditor_iban: ?string, creditor_bic: ?string, discount_percent: ?float, discount_days: ?int}
     */
    public function summary(EInvoiceDocument $document): array {
        $seller = $document->getSeller();
        $buyer = $document->getBuyer();
        $creditor = self::creditor($document);

        return [
            'number' => $document->getId(),
            'issue_date' => $document->getIssueDate()->format('Y-m-d'),
            'due_date' => $document->getDueDate()?->format('Y-m-d'),
            'seller' => $seller->getName(),
            'seller_vat' => $seller->getVatId(),
            // MVP-1107: Richtung, Sonderfälle und Positionen je Steuersatz.
            'seller_tax_number' => $seller->getTaxRegistrationId(),
            // Registerkennung (BT-30); bis php-erechnung-toolkit 0.22 las der Parser sie als Steuernummer (MVP-1686).
            'seller_register_number' => $seller->getLegalRegistrationId(),
            'seller_country' => $seller->getPostalAddress()?->getCountryCode(),
            'seller_email' => $seller->getContactEmail(),
            'buyer' => $buyer->getName(),
            'buyer_vat' => $buyer->getVatId(),
            'buyer_country' => $buyer->getPostalAddress()?->getCountryCode(),
            // Vorbefüllung „neu aus Belegdaten“ (MVP-1110).
            'seller_address' => self::addressOf($seller),
            'buyer_address' => self::addressOf($buyer),
            'type_code' => $document->getInvoiceType()->value,
            'tax_breakdown' => array_map(static fn (\ERechnungToolkit\Entities\TaxSubtotal $subtotal): array => [
                'category' => $subtotal->getCategoryCode(),
                'percent' => $subtotal->getPercent(),
                'net' => $subtotal->getTaxableAmount()->getAmount(),
                'tax' => $subtotal->getTaxAmount()->getAmount(),
            ], array_values($document->getTaxTotal()?->getSubtotals() ?? [])),
            'currency' => $document->getCurrency()->value,
            'net' => $document->getNetAmount()->getAmount(),
            'tax' => $document->getTaxAmount()->getAmount(),
            'gross' => $document->getGrossAmount()->getAmount(),
            'profile' => $document->getProfile()->label(),
            'profile_legacy' => $document->getProfile()->isLegacy(),
            'lines' => $document->countLines(),
            'order_reference' => $document->getOrderReference(),
            'buyer_reference' => $document->getBuyerReference(),
            'project_reference' => $document->getProjectReference(),
            'creditor_iban' => $creditor->getIban(),
            'creditor_bic' => $creditor->getBic(),
            'discount_percent' => $document->getPaymentTerms()?->getDiscountPercent(),
            'discount_days' => $document->getPaymentTerms()?->getDiscountDays(),
            // Feature 196: Leistungszeitraum (BG-14), Lieferdatum (BT-72) und Objektkennung (BT-18).
            'invoicing_period' => $document->getInvoicingPeriod() === null || $document->getInvoicingPeriod()->isEmpty() ? null : [
                'from' => $document->getInvoicingPeriod()->getStart()?->format('Y-m-d'),
                'to' => $document->getInvoicingPeriod()->getEnd()?->format('Y-m-d'),
            ],
            'delivery_date' => $document->getDeliveryDate()?->format('Y-m-d'),
            'invoiced_object' => $document->getInvoicedObjectIdentifier(),
        ];
    }

    /**
     * Partei, auf deren Konto die Zahlung geht: ein abweichender Zahlungsempfänger (BG-10, etwa eine
     * Factoring-Bank) vor dem Verkäufer. IBAN und BIC kommen immer von derselben Partei.
     */
    public static function creditor(EInvoiceDocument $document): Party {
        $payee = $document->getPayee();

        return $payee?->getIban() !== null ? $payee : $document->getSeller();
    }

    /**
     * Malware-Prüfung der eingehenden Datei über den im Betrieb konfigurierten
     * Treiber (derselbe wie für Hinweisgeber-Anhänge und Bewerbungsunterlagen —
     * ein Scanner, ein Schalter).
     *
     * Nur ein ausdrückliches `Rejected` weist ab. Liefert der Treiber kein
     * Urteil (kein Scanner konfiguriert, Zeitüberschreitung), läuft der Eingang
     * weiter: die Rechnung landet ohnehin in der Prüfliste und wird nie
     * automatisch gebucht. Eine Blockade ohne Urteil würde den Rechnungseingang
     * jeder Installation ohne Scanner stilllegen.
     */
    private function isInfected(string $contents, ?string $mime, ?string $path, ?\Illuminate\Http\UploadedFile $file): bool {
        $driver = app(\App\Services\Security\Scanning\ScanDriver::class);

        $absolute = $file?->getRealPath() ?: $path;
        try {
            // Kanäle ohne Datei (Mail, Peppol, API) liefern nur Bytes.
            $verdict = $absolute !== null && File::isFile($absolute)
                ? $driver->scan($absolute, $mime)
                : File::withTemp($contents, fn(string $temporary) => $driver->scan($temporary, $mime), 'einvoice-scan-');
        } catch (FileNotWrittenException) {
            return false;
        }

        return $verdict === \App\Enums\Whistleblowing\AttachmentScanStatus::Rejected;
    }

    /**
     * Zentrale Eingangsverarbeitung ALLER Kanäle (MVP-165/167): Hash-Dedup
     * je Organisation, Sicherheitsprüfung, Parse bzw. Erkennung, Validierung,
     * Vorschläge/Abweichungen, Ablage als Document (DMS) + Prüfbereich-Datensatz.
     *
     * Nicht erkannte Dateien weist dieser Weg ab: Beim Upload sieht der Mensch
     * die Meldung, in der Cloud-Ablage bleibt die Datei liegen, Peppol
     * quittiert nicht. Nur das Rechnungspostfach legt Klärfälle an
     * ({@see storeMessage()}), weil die Mail sonst in der allgemeinen Inbox landet.
     *
     * `inherited_trust` meldet eine Datei, die schon mit einer geprüften Mail kam (MVP-2100).
     *
     * @return array{status: 'created'|'discarded'|'duplicate'|'infected'|'unreadable', incoming: ?\App\Models\Invoicing\IncomingEInvoice, document: ?\App\Models\Document\Document, inherited_trust: ?\App\Models\Mail\MailFileVerdict}
     */
    public function storeIncoming(
        \App\Models\Platform\User $actor,
        string $contents,
        ?string $mime = null,
        ?string $path = null,
        string $source = 'upload',
        ?\Illuminate\Http\UploadedFile $file = null,
        ?string $originalName = null,
        ?IncomingOrigin $origin = null,
    ): array {
        $sha256 = CryptoHelper::hash($contents);
        $duplicate = $this->duplicateOf((int) $actor->organization_id, $sha256);
        if ($duplicate !== null) {
            return ['status' => 'duplicate', 'incoming' => $duplicate, 'document' => null, 'inherited_trust' => null];
        }
        // Von Hand hochgeladen: eine früher als „keine Rechnung“ gelöschte Datei ist damit wieder zugelassen (MVP-1808).
        if ($source === 'upload') {
            \App\Models\Invoicing\IncomingDismissedFile::query()->withoutGlobalScopes()
                ->where('organization_id', $actor->organization_id)->where('sha256', $sha256)->delete();
        }

        // Dateisicherheitsprüfung (Feature 066, Eingangsverarbeitung Schritt 3):
        // nach Hash/Dublette, vor dem Parsen. Alle Kanäle laufen hier durch,
        // deshalb sitzt die Prüfung im Dienst und nicht in einem Controller.
        if ($this->isInfected($contents, $mime, $path, $file)) {
            return ['status' => 'infected', 'incoming' => null, 'document' => null, 'inherited_trust' => null];
        }

        $name = $originalName ?? $file?->getClientOriginalName();
        $summary = $this->analyze($actor, $contents, $mime, $path, $name);
        if (self::isUnrecognized($summary)) {
            return ['status' => 'unreadable', 'incoming' => null, 'document' => null, 'inherited_trust' => null];
        }

        $stored = $this->persist($actor, $sha256, $contents, $mime, $source, $file, $name, $summary, $origin);

        return ['status' => $stored['incoming']->exists ? 'created' : 'discarded', ...$stored];
    }

    /**
     * Rechnungspostfach (MVP-1107): alle Anhänge einer Nachricht gemeinsam
     * auswerten, damit eine Rechnung genau ein Eingang wird.
     *
     * - Die XML führt; ein PDF mit derselben Rechnungsnummer (Sichtbeleg,
     *   ZUGFeRD-Doppel) wird Begleitdatei.
     * - Nicht erkannte Anhänge (AGB, Lieferschein) werden Begleitdatei, sobald
     *   die Nachricht eine erkannte Rechnung enthält; sonst Klärfall.
     * - Inline-Teile, Signaturen und kleine Bilder sind nie Belege.
     *
     * @param  list<\App\Services\Mail\MailAttachment>  $attachments
     * @return array{stored: int, unrecognized: int, duplicates: int, infected: int, candidates: int, discarded: int, incomings: list<\App\Models\Invoicing\IncomingEInvoice>}
     */
    public function storeMessage(\App\Models\Platform\User $actor, array $attachments, IncomingOrigin $origin, string $source = 'mail'): array {
        $result = ['stored' => 0, 'unrecognized' => 0, 'duplicates' => 0, 'infected' => 0, 'candidates' => 0, 'discarded' => 0, 'incomings' => []];
        $organizationId = (int) $actor->organization_id;

        $candidates = [];
        $companions = [];
        foreach ($attachments as $attachment) {
            if (self::isInvoiceCandidate($attachment)) {
                $candidates[] = $attachment;
            } else {
                $companions[] = $attachment;
            }
        }
        $result['candidates'] = count($candidates);
        if ($candidates === []) {
            return $result;
        }

        /** @var list<array{attachment: \App\Services\Mail\MailAttachment, sha256: string, summary: array<string, mixed>}> $analysed */
        $analysed = [];
        $seen = [];
        foreach ($candidates as $attachment) {
            $sha256 = CryptoHelper::hash($attachment->content);
            if ($this->isDismissedFile($organizationId, $sha256)) {
                $result['discarded']++;

                continue;
            }
            if (isset($seen[$sha256]) || $this->duplicateOf($organizationId, $sha256) !== null) {
                $result['duplicates']++;

                continue;
            }
            $seen[$sha256] = true;
            if ($this->isInfected($attachment->content, $attachment->mime, null, null)) {
                $result['infected']++;

                continue;
            }
            $analysed[] = [
                'attachment' => $attachment,
                'sha256' => $sha256,
                'summary' => $this->analyze($actor, $attachment->content, $attachment->mime, null, $attachment->filename),
            ];
        }

        // Strukturierte Belege zuerst, XML vor PDF: die XML ist das Original.
        usort($analysed, static fn (array $a, array $b): int => self::leadRank($a) <=> self::leadRank($b));

        /** @var array<int, array{item: array{attachment: \App\Services\Mail\MailAttachment, sha256: string, summary: array<string, mixed>}, companions: list<\App\Services\Mail\MailAttachment>}> $leading */
        $leading = [];
        $unrecognized = [];
        foreach ($analysed as $item) {
            if (self::isUnrecognized($item['summary'])) {
                $unrecognized[] = $item;

                continue;
            }
            $number = \App\Support\ReferenceTokens::key($item['summary']['number'] ?? null);
            foreach ($leading as $index => $lead) {
                if (! self::sameInvoice($number, \App\Support\ReferenceTokens::key($lead['item']['summary']['number'] ?? null))) {
                    continue;
                }
                // Die Begleitdatei ergänzt, was die Leitdatei schuldig bleibt (MVP-1247).
                $leading[$index]['item']['summary'] = self::fillFromCompanion($lead['item']['summary'], $item['summary'], $item['attachment']->filename);
                $leading[$index]['companions'][] = $item['attachment'];

                continue 2;
            }
            $leading[] = ['item' => $item, 'companions' => []];
        }

        if ($leading === []) {
            foreach ($unrecognized as $item) {
                $leading[] = ['item' => $item, 'companions' => []];
            }
        } else {
            foreach ($unrecognized as $item) {
                $companions[] = $item['attachment'];
            }
        }

        $incomingByHash = [];
        foreach ($leading as $lead) {
            $item = $lead['item'];
            $incoming = $this->persist($actor, $item['sha256'], $item['attachment']->content, $item['attachment']->mime, $source, null, $item['attachment']->filename, $item['summary'], $origin)['incoming'];
            if (! $incoming->exists) {
                $result['discarded']++; // Posteingangsregel hat verworfen: kein Eingang, keine Begleitdateien

                continue;
            }
            $result[self::isUnrecognized($item['summary']) ? 'unrecognized' : 'stored']++;
            $result['incomings'][] = $incoming;
            $incomingByHash[$item['sha256']] ??= (int) $incoming->id;
            foreach ([...$lead['companions'], ...$companions] as $companion) {
                $incomingByHash[CryptoHelper::hash($companion->content)] ??= (int) $incoming->id;
                try {
                    app(\App\Services\Attachments\FileAttacher::class)->storeContent($incoming, $companion->content, $companion->filename, $companion->mime, (int) $actor->id);
                } catch (\Illuminate\Validation\ValidationException) {
                    // Speicherkontingent erschöpft: der Eingang selbst bleibt, nur die Begleitdatei fehlt.
                    \Illuminate\Support\Facades\Log::warning('Begleitdatei über dem Speicherkontingent nicht abgelegt', ['incoming_id' => $incoming->id, 'file' => $companion->filename]);
                }
            }
        }

        // Phase 209: A — Urteil je Datei (MVP-2100), Leit- und Begleitdateien mit ihrem Eingang: ein späterer Upload ohne Mail erbt es.
        if ($origin->trust !== null) {
            $verdicts = app(\App\Services\Mail\Trust\MailFileVerdicts::class);
            foreach ($attachments as $attachment) {
                $hash = CryptoHelper::hash($attachment->content);
                $verdicts->record($organizationId, $hash, $origin->trust, $origin->trustCheckedAt ?? now(), $incomingByHash[$hash] ?? null);
            }
        }

        return $result;
    }

    /** Anhang, der eine Rechnung sein kann: XML, PDF oder ein Bild, das kein Logo ist. */
    public static function isInvoiceCandidate(\App\Services\Mail\MailAttachment $attachment): bool {
        if ($attachment->isInline) {
            return false;
        }
        $name = mb_strtolower($attachment->filename);
        $mime = mb_strtolower($attachment->mime);
        if (str_contains($mime, 'xml') || str_ends_with($name, '.xml') || str_contains($mime, 'pdf') || str_ends_with($name, '.pdf')) {
            return true;
        }
        $isImage = str_starts_with($mime, 'image/') || preg_match('/\.(jpe?g|png|tiff?)$/', $name) === 1;

        return $isImage && $attachment->size() >= self::MIN_IMAGE_BYTES;
    }

    /**
     * @param  array{attachment: \App\Services\Mail\MailAttachment, summary: array<string, mixed>}  $item
     */
    private static function leadRank(array $item): int {
        $recognition = $item['summary']['recognition'] ?? null;
        $isXml = str_contains(mb_strtolower($item['attachment']->mime), 'xml') || str_ends_with(mb_strtolower($item['attachment']->filename), '.xml');

        return match (true) {
            $recognition === \App\Enums\Invoicing\IncomingInvoiceRecognition::Structured->value && $isXml => 0,
            $recognition === \App\Enums\Invoicing\IncomingInvoiceRecognition::Structured->value => 1,
            $recognition === \App\Enums\Invoicing\IncomingInvoiceRecognition::Extracted->value => 2,
            default => 3,
        };
    }

    /**
     * Zwei Belege einer Mail meinen dieselbe Rechnung, wenn ihre Nummernschlüssel
     * gleich sind oder der kürzere (mindestens vier Zeichen, mit Ziffer) im
     * längeren steckt — Shops schreiben auch „Name, 7000001, USt-IdNr." in die
     * cbc:ID der UBL, während die PDF nur 7000001 nennt (MVP-1247).
     */
    private static function sameInvoice(?string $a, ?string $b): bool {
        if ($a === null || $b === null) {
            return false;
        }
        if ($a === $b) {
            return true;
        }
        [$short, $long] = mb_strlen($a) <= mb_strlen($b) ? [$a, $b] : [$b, $a];

        return mb_strlen($short) >= 4 && preg_match('/\d/', $short) === 1 && str_contains($long, $short);
    }

    /** Felder, die eine erkannte Begleitdatei an einer strukturierten Leitdatei ergänzen darf (MVP-1247). */
    private const array COMPANION_FIELDS = ['number', 'seller', 'seller_vat', 'issue_date', 'due_date', 'creditor_iban', 'creditor_bic'];

    /**
     * Leere Felder der strukturierten Leitdatei aus der erkannten Begleitdatei
     * füllen; jeder vorhandene Wert der XML bleibt. `companion_fill` nennt Datei
     * und Felder, {@see notices()} macht daraus den Hinweis auf der Detailseite.
     *
     * @param  array<string, mixed>  $lead
     * @param  array<string, mixed>  $companion
     * @return array<string, mixed>
     */
    private static function fillFromCompanion(array $lead, array $companion, string $file): array {
        if (($lead['recognition'] ?? null) !== \App\Enums\Invoicing\IncomingInvoiceRecognition::Structured->value
            || ($companion['recognition'] ?? null) !== \App\Enums\Invoicing\IncomingInvoiceRecognition::Extracted->value) {
            return $lead;
        }
        $blank = static fn (mixed $value): bool => $value === null || (is_scalar($value) && trim((string) $value) === '');
        $filled = [];
        foreach (self::COMPANION_FIELDS as $field) {
            if ($blank($lead[$field] ?? null) && ! $blank($companion[$field] ?? null)) {
                $lead[$field] = $companion[$field];
                $filled[] = $field;
            }
        }
        if ($filled !== []) {
            $lead['companion_fill'] = ['file' => $file, 'fields' => $filled];
        }

        return $lead;
    }

    private function duplicateOf(int $organizationId, string $sha256): ?\App\Models\Invoicing\IncomingEInvoice {
        // Inhaltsbasierter Dedup (MVP-165): identische Datei je Org genau einmal —
        // auch kanalübergreifend (Upload nach Mail bleibt Dublette). Eine schon
        // aufgeteilte Sammel-PDF (MVP-1662) erkennt ihr Hash an den Teilen.
        return \App\Models\Invoicing\IncomingEInvoice::query()
            ->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->where(static fn ($hash) => $hash->where('sha256', $sha256)->orWhere('source_sha256', $sha256))
            ->orderBy('id')
            ->first();
    }

    /**
     * Erkennung eines Teils einer Sammel-PDF (MVP-1662) — Text, OCR und
     * KI-Rückfall, ohne Datenbankschreibzugriff. Der Aufteiler ruft sie vor
     * der Transaktion auf, damit keine Sperre über die Erkennung gehalten wird.
     *
     * @return array<string, mixed>
     */
    public function analyzePart(\App\Models\Platform\User $actor, string $contents, string $fileName): array {
        return $this->analyze($actor, $contents, 'application/pdf', null, $fileName);
    }

    /** Liegt diese Datei (Hash) in der Organisation schon als Eingang vor? */
    public function isKnownFile(int $organizationId, string $sha256): bool {
        return $this->duplicateOf($organizationId, $sha256) !== null;
    }

    /**
     * Teil einer bestätigten Sammel-PDF als eigenen Eingang ablegen (MVP-1662):
     * Dublettenprüfung über den Hash des Teils, die Erkennung kommt fertig
     * mit ({@see analyzePart()}), die Teil-PDF wird abgeleitetes Dokument mit
     * Verweis auf Original und Seiten; Eingangszeit wie das Original.
     * Rechnungsnummer und Absender prüft der Eingang beim Speichern selbst
     * ({@see \App\Models\Invoicing\IncomingEInvoice::refreshDuplicate()}).
     *
     * @param  array<string, mixed>  $summary
     * @return array{status: 'created'|'duplicate'|'discarded', incoming: ?\App\Models\Invoicing\IncomingEInvoice}
     */
    public function storePart(\App\Models\Platform\User $actor, \App\Models\Invoicing\IncomingEInvoice $container, string $contents, array $summary, string $fileName, int $from, int $to): array {
        $document = $container->document;
        if ($document === null || (int) $actor->organization_id !== (int) $container->organization_id) {
            throw new \RuntimeException((string) __('incoming_pdf.split.error.original_missing'));
        }
        $sha256 = CryptoHelper::hash($contents);
        $duplicate = $this->duplicateOf((int) $container->organization_id, $sha256);
        if ($duplicate !== null) {
            return ['status' => 'duplicate', 'incoming' => $duplicate];
        }

        $containerSummary = (array) $container->summary;
        $origin = new IncomingOrigin(
            $container->sender_email,
            $container->source_reference,
            is_string($containerSummary['mail_subject'] ?? null) ? $containerSummary['mail_subject'] : null,
            array_values(array_filter((array) ($containerSummary['mail_attachments'] ?? []), 'is_string')),
            is_string($containerSummary['mail_from_name'] ?? null) ? $containerSummary['mail_from_name'] : null,
            is_string($containerSummary['mail_received_at'] ?? null) ? $containerSummary['mail_received_at'] : null,
            is_string($containerSummary['mail_mailbox'] ?? null) ? $containerSummary['mail_mailbox'] : null,
            $container->mail_body,
        );
        $stored = $this->persist($actor, $sha256, $contents, 'application/pdf', $container->source, null, $fileName, $summary, $origin, [
            'document' => $document,
            'from' => $from,
            'to' => $to,
            'sha256' => $container->sha256,
            'received_at' => $container->received_at,
            // Die Teile stammen aus derselben Mail: Urteil und Freigabe gelten weiter (MVP-2096).
            'trust' => $container->only(\App\Services\Invoicing\Mail\IncomingInvoiceMailTrust::COLUMNS),
        ]);

        return ['status' => $stored['incoming']->exists ? 'created' : 'discarded', 'incoming' => $stored['incoming']->exists ? $stored['incoming'] : null];
    }

    /**
     * E-Rechnung parsen, sonst aus PDF bzw. Bild erkennen (MVP-1066). Ohne
     * erkannte Werte kommt das Klärfall-Summary ({@see isUnrecognized()}) mit
     * der Diagnose der Erkennung unter `extraction`.
     *
     * @return array<string, mixed>
     */
    private function analyze(\App\Models\Platform\User $actor, string $contents, ?string $mime, ?string $path, ?string $name): array {
        return $this->analyzeFor($actor->organization, $contents, $mime, $path, $name);
    }

    /** @param  array<string, mixed>  $summary */
    private static function isUnrecognized(array $summary): bool {
        return ($summary['recognition'] ?? null) === \App\Enums\Invoicing\IncomingInvoiceRecognition::None->value;
    }

    /**
     * Erkennung ohne handelnden Nutzer — die Nacherkennung läuft aus der Konsole.
     *
     * @return array<string, mixed>
     */
    private function analyzeFor(?\App\Models\Platform\Organization $organization, string $contents, ?string $mime, ?string $path, ?string $name): array {
        ['document' => $parsed, 'notices' => $readerNotices] = $this->read($contents, $mime, $path);
        if ($parsed !== null) {
            $summary = $this->summary($parsed);
            $summary['reader_notices'] = $readerNotices;
            // Eingangs-Validierung (MVP-166): getrennt vom Original abgelegt.
            $xml = $this->extractXml($contents, $mime, $path);
            $summary['validation'] = $xml !== null ? $this->validateXml($xml, $parsed->getProfile()) : null;
            $summary['recognition'] = \App\Enums\Invoicing\IncomingInvoiceRecognition::Structured->value;

            return $summary;
        }

        ['summary' => $summary, 'extraction' => $extraction, 'requirements' => $requirements] = $this->unstructuredSummary($organization, $contents, $mime, $path, $name);
        if ($summary !== null) {
            $summary['validation'] = null;
            $summary['reader_notices'] = $readerNotices;
            $summary['recognition'] = \App\Enums\Invoicing\IncomingInvoiceRecognition::Extracted->value;
            $summary[\App\Services\Invoicing\Requirements\IncomingInvoiceRequirements::SUMMARY_KEY] = $requirements;

            return $summary;
        }

        return [
            ...$this->unrecognizedSummary(),
            'reader_notices' => $readerNotices,
            'extraction' => $extraction,
            'kind_hint' => $extraction['kind_hint'] ?? null,
            'reminder_for' => array_values((array) ($extraction['reminder_for'] ?? [])),
            \App\Services\Invoicing\Requirements\IncomingInvoiceRequirements::SUMMARY_KEY => $requirements,
        ];
    }

    /**
     * Ablage als Document und Prüfbereich-Datensatz. Ohne Summary entsteht ein
     * Klärfall mit dem Original und leeren Werten.
     *
     * @param  array<string, mixed>|null  $summary
     * @param  array{document: \App\Models\Document\Document, from: int, to: int, sha256: string, received_at: \Illuminate\Support\Carbon, trust: array<string, mixed>}|null  $partOf  Teil einer Sammel-PDF (MVP-1662)
     * @return array{incoming: \App\Models\Invoicing\IncomingEInvoice, document: \App\Models\Document\Document, inherited_trust: ?\App\Models\Mail\MailFileVerdict}
     */
    private function persist(
        \App\Models\Platform\User $actor,
        string $sha256,
        string $contents,
        ?string $mime,
        string $source,
        ?\Illuminate\Http\UploadedFile $file,
        ?string $originalName,
        ?array $summary,
        ?IncomingOrigin $origin,
        ?array $partOf = null,
    ): array {
        $organizationId = (int) $actor->organization_id;
        $summary ??= $this->unrecognizedSummary();
        // Pflichtangaben (MVP-2079) kommen mit der Erkennung und stehen in eigener Spalte, nicht im Summary.
        $requirements = is_array($summary[\App\Services\Invoicing\Requirements\IncomingInvoiceRequirements::SUMMARY_KEY] ?? null) ? $summary[\App\Services\Invoicing\Requirements\IncomingInvoiceRequirements::SUMMARY_KEY] : null;
        unset($summary[\App\Services\Invoicing\Requirements\IncomingInvoiceRequirements::SUMMARY_KEY]);
        $recognition = \App\Enums\Invoicing\IncomingInvoiceRecognition::from((string) $summary['recognition']);

        ['summary' => $summary, 'classification' => $classification] = $this->enrich($actor->organization, $organizationId, $summary);
        // Herkunft für die Posteingangsregeln (MVP-1209): Dateiname, Betreff, Anhangsnamen.
        $summary['file_name'] = $originalName;
        // Betreff für die Regeln, übrige Felder der Herkunfts-Mail zum Nachsehen (MVP-1811).
        $summary = [...$summary, ...($origin?->summaryFields() ?? [])];
        if ($origin !== null && $origin->attachmentNames !== []) {
            $summary['mail_attachments'] = array_map(static fn (string $name): string => mb_substr($name, 0, 191), $origin->attachmentNames);
        }

        $attributes = [
            ...$this->documentAttributes($recognition, $summary, $originalName ?? $sha256),
            'document_type' => \App\Enums\Document\DocumentType::Invoice->value,
        ];
        if ($partOf !== null) {
            // Abgeleitetes Dokument (MVP-1662): Verweis auf Original und Seiten, Vertraulichkeit wie das Original.
            $attributes['description'] = mb_substr($attributes['description'] . ' · ' . __('incoming_pdf.split.part_description', [
                'title' => $partOf['document']->title,
                'from' => $partOf['from'],
                'to' => $partOf['to'],
            ]), 0, 1000);
        }
        // Sammel-PDF (MVP-1662): mehrseitige PDF ohne E-Rechnungsdaten wartet auf die Grenzerkennung im Job.
        $split = $partOf === null ? \App\Services\Invoicing\Split\IncomingInvoiceSplitter::initialState($contents, $recognition) : null;

        $documents = app(\App\Services\Document\DocumentService::class);
        if ($file !== null) {
            $document = $documents->create(null, $actor, $attributes, $file);
        } else {
            // Kanäle ohne UploadedFile (Mail/API): Document-Kopf + Version aus
            // dem Byte-Inhalt — identische Ablage wie beim Upload.
            $document = \App\Models\Document\Document::query()->create([
                'organization_id' => $organizationId,
                'title' => $attributes['title'],
                'document_type' => $attributes['document_type'],
                'status' => \App\Enums\Document\DocumentStatus::Active->value,
                'description' => $attributes['description'],
                'created_by_user_id' => $actor->id,
                'confidential' => $partOf !== null && $partOf['document']->confidential,
            ]);
            $documents->addVersionFromContents($document, $actor, $contents, $originalName ?? ('e-rechnung-' . $sha256 . ($mime !== null && str_contains($mime, 'pdf') ? '.pdf' : '.xml')), $mime);
        }

        $incoming = \App\Models\Invoicing\IncomingEInvoice::query()->make([
            'organization_id' => $organizationId,
            'document_id' => $document->id,
            'sha256' => $sha256,
            'source' => $source,
            'sender_email' => $origin?->senderEmail !== null ? mb_substr(mb_strtolower(trim($origin->senderEmail)), 0, 191) : null,
            'source_reference' => $origin?->reference !== null ? mb_substr($origin->reference, 0, 191) : null,
            'mail_body' => $origin?->storedBody(),
            'received_at' => $partOf['received_at'] ?? now(),
            'status' => \App\Enums\Invoicing\IncomingEInvoiceStatus::Received,
            'direction' => $classification['direction'],
            'kind' => $classification['kind'],
            'recognition' => $recognition,
            'template_id' => is_array($summary['extraction']['template'] ?? null) ? (int) ($summary['extraction']['template']['id'] ?? 0) ?: null : null,
            'summary' => $summary,
            ...\App\Models\Invoicing\IncomingEInvoice::columnsFromSummary($summary),
            ...($partOf === null ? [] : [
                'source_document_id' => $partOf['document']->id,
                'source_page_from' => $partOf['from'],
                'source_page_to' => $partOf['to'],
                'source_sha256' => $partOf['sha256'],
            ]),
        ]);
        // Echtheitsurteil der Herkunfts-Mail (MVP-2096) schon beim Anlegen: kein Zahlungsvorschlag sieht den Eingang ohne.
        // Ohne geprüfte Mail erbt der Eingang das Urteil der Datei (MVP-2100), nie deren Freigabe.
        $inherited = $partOf === null && $origin?->trust === null ? app(\App\Services\Mail\Trust\MailFileVerdicts::class)->for($organizationId, $sha256) : null;
        $trust = $origin->trust ?? ($inherited !== null ? new \App\Services\Mail\Dto\MailTrustVerdict($inherited->level, array_values(array_filter((array) $inherited->reasons, 'is_string'))) : null);
        $incoming->forceFill([
            ...($partOf['trust'] ?? \App\Services\Invoicing\Mail\IncomingInvoiceMailTrust::attributes($trust, $origin?->trust !== null ? $origin->trustCheckedAt : $inherited?->checked_at)),
            'requirements_check' => $requirements !== null ? [...$requirements, 'document_version_id' => $document->current_version_id] : null,
        ])->save();
        // Sammel-PDF und GiroCode (MVP-1662/1663): Stand für die Seitenarbeit im Job vormerken.
        $pages = self::previewMime($contents) !== null;
        if ($split !== null || $pages) {
            $incoming->forceFill([
                ...($split !== null ? ['split_proposal' => $split] : []),
                ...($pages ? ['girocode' => ['status' => \App\Services\Invoicing\GiroCode\GiroCodeReader::PENDING]] : []),
            ])->saveQuietly();
        }

        // Eingebettete Unterlagen (BG-24, Feature 196) als Begleitdateien des Eingangs.
        if ($recognition === \App\Enums\Invoicing\IncomingInvoiceRecognition::Structured) {
            $this->storeSupportingDocuments($incoming, $contents, $mime, (int) $actor->id);
        }

        $document->audit('document.einvoice_received', [
            'number' => $summary['number'],
            'seller' => $summary['seller'],
            'gross' => $summary['gross'],
            'sha256' => $sha256,
            'source' => $source,
        ]);

        // Posteingangsregeln (MVP-1209): erste passende Regel gewinnt — danach kein Abgleich mehr.
        if (! $this->applyRules($incoming)) {
            // Gegenpartei nur bei eindeutigem, exaktem Treffer (MVP-1108).
            app(IncomingInvoiceMatcher::class)->autoAssign($incoming);
        }
        // Belege, die auf diese Rechnung warten (MVP-1810).
        $this->attachAwaiting($incoming);
        // Sammel-PDF und GiroCode (MVP-1662/1663): Rastern und Lesen in der Medien-Warteschlange, nie im Request.
        if ($incoming->exists && $pages) {
            \App\Jobs\Invoicing\AnalyzeIncomingInvoicePagesJob::dispatch((int) $incoming->id, (int) $incoming->organization_id)->afterCommit();
        }
        if ($inherited !== null && $incoming->exists) {
            app(\App\Services\Invoicing\Mail\IncomingInvoiceMailTrust::class)->recordInherited($incoming, $inherited, $actor);
        }

        return ['incoming' => $incoming, 'document' => $document, 'inherited_trust' => $incoming->exists ? $inherited : null];
    }

    /**
     * Eingebettete Unterlagen einer strukturierten E-Rechnung ablegen und in der
     * Zusammenfassung vermerken. true, wenn etwas zu vermerken war.
     */
    public function storeSupportingDocuments(\App\Models\Invoicing\IncomingEInvoice $incoming, string $contents, ?string $mime, ?int $actorId): bool {
        $xml = $this->extractXml($contents, $mime);
        if ($xml === null) {
            return false;
        }
        $block = app(IncomingSupportingDocuments::class)->extract($incoming, $xml, self::contentKind($contents, $mime) === 'pdf' ? $contents : null, $actorId);
        $incoming->forceFill(['summary' => [
            ...(array) $incoming->summary,
            'supporting_documents' => $block['documents'],
            'supporting_notices' => $block['notices'],
            'pdf_attachments' => $block['pdf_attachments'],
        ]])->save();

        return $block['documents'] !== [] || $block['pdf_attachments'] !== [] || $block['notices'] !== [];
    }

    /**
     * Posteingangsregeln (MVP-1209): Automationsregeln zum Auslöser
     * „Rechnungseingang eingegangen“ — verwerfen, ablehnen oder zuordnen.
     * true, sobald eine Regel entschieden hat; dann entfällt der Abgleich.
     */
    public function applyRules(\App\Models\Invoicing\IncomingEInvoice $incoming): bool {
        app(\App\Automation\RuleEngine::class)->dispatch(\App\Services\Invoicing\Automation\IncomingInvoiceReceivedTrigger::KEY, $incoming);
        if (! $incoming->exists) {
            return true;
        }
        $incoming->refresh();

        return $incoming->status === \App\Enums\Invoicing\IncomingEInvoiceStatus::Rejected
            || $incoming->supplier_id !== null
            || $incoming->customer_id !== null;
    }

    /**
     * Beleg endgültig entfernen (MVP-1210): nur Treffer einer Verwerfen-Regel
     * oder abgelehnte Eingänge — nie übergebene, zugeordnete oder gehaltene.
     * Es bleibt die Audit-Zeile mit Prüfsumme, Nummer, Verkäufer, Absender und
     * Grund; Anhänge räumt HasAttachments ab, Übergaben und Einbehalte der FK.
     *
     * @param  'manual'|'rule'|'retention'  $trigger
     */
    public function discard(\App\Models\Invoicing\IncomingEInvoice $incoming, string $reason, ?\App\Models\Platform\User $actor, string $trigger = 'manual'): void {
        if ($incoming->transferred_at !== null || $incoming->supplier_id !== null || $incoming->customer_id !== null) {
            throw new \RuntimeException((string) __('Nur abgelehnte oder nicht zugeordnete Eingänge lassen sich endgültig löschen.'));
        }
        if ($trigger !== 'rule' && $incoming->status !== \App\Enums\Invoicing\IncomingEInvoiceStatus::Rejected) {
            throw new \RuntimeException((string) __('Nur abgelehnte oder nicht zugeordnete Eingänge lassen sich endgültig löschen.'));
        }
        $holds = app(\App\Services\Retention\LegalHoldService::class);
        $holds->assertNotHeld($incoming);
        $document = $incoming->document;
        if ($document !== null) {
            $holds->assertNotHeld($document);
        }

        \Illuminate\Support\Facades\DB::transaction(function () use ($incoming, $document, $reason, $actor, $trigger): void {
            $incoming->audit('incoming_einvoice.discarded', [
                'sha256' => $incoming->sha256,
                'number' => $incoming->invoice_number,
                'seller' => $incoming->seller_name,
                'sender' => $incoming->sender_email,
                'reason' => $reason,
                'trigger' => $trigger,
                'actor_user_id' => $actor?->id,
            ]);
            $incoming->delete();
            // Abgeleitete Seitenbilder (Feature 208, M5): Vorschau der Sammel-PDF und Zonen-Editor.
            app(\App\Services\Invoicing\Split\IncomingInvoiceSplitter::class)->forgetImages($incoming);
            \Illuminate\Support\Facades\Storage::disk('local')->deleteDirectory(\App\Services\Invoicing\Recognition\PageImages::directoryFor($incoming));
            if ($document !== null) {
                app(\App\Services\Document\DocumentService::class)->purge($document, $actor, $reason);
            }
        });
    }

    /**
     * „Keine Rechnung – löschen“ von Hand (MVP-1805): Zuordnung aufheben,
     * ablehnen und verwerfen in einem Schritt. Nur offene Eingänge ohne
     * Übergabe; scheitert das Verwerfen (Legal Hold), bleibt alles, wie es war.
     */
    public function dismissAsNoInvoice(\App\Models\Invoicing\IncomingEInvoice $incoming, \App\Models\Platform\User $actor): void {
        $this->assertRemovable($incoming);
        $reason = (string) __('Keine Rechnung — von Hand gelöscht.');

        \Illuminate\Support\Facades\DB::transaction(function () use ($incoming, $actor, $reason): void {
            $this->removeOpen($incoming, $actor, $reason);
            // Dieselbe Datei nimmt das Rechnungspostfach nicht wieder auf (MVP-1808).
            \App\Models\Invoicing\IncomingDismissedFile::query()->withoutGlobalScopes()->firstOrCreate(
                ['organization_id' => $incoming->organization_id, 'sha256' => $incoming->sha256],
                ['file_name' => StringHelper::trimToNull(mb_substr((string) $incoming->document?->title, 0, 255)), 'created_by' => $actor->id],
            );
        });
    }

    /**
     * Beleg an eine Rechnung des Eingangs hängen (MVP-1809): Mahnung,
     * Lieferschein oder Schreiben wird samt eigenen Anhängen Anhang der
     * Rechnung, der eigene Eingang entfällt. Die Rechnung darf freigegeben
     * oder übergeben sein — eine Mahnung kommt meist danach.
     */
    public function attachToInvoice(\App\Models\Invoicing\IncomingEInvoice $source, \App\Models\Invoicing\IncomingEInvoice $target, ?\App\Models\Platform\User $actor): void {
        if ($target->is($source) || $target->organization_id !== $source->organization_id || $target->isClosed()) {
            throw new \RuntimeException((string) __('Der Beleg lässt sich nur an eine andere, nicht abgelehnte Rechnung des Eingangs hängen.'));
        }
        $this->assertRemovable($source);
        $original = $source->storedOriginal();
        if ($original === null) {
            throw new \RuntimeException((string) __('Das Original des Belegs liegt nicht mehr vor.'));
        }
        // Vor dem Kopieren: ein gehaltener Beleg scheitert sonst erst beim Verwerfen, die Kopien lägen schon auf der Platte.
        $holds = app(\App\Services\Retention\LegalHoldService::class);
        $holds->assertNotHeld($source);
        if ($source->document !== null) {
            $holds->assertNotHeld($source->document);
        }
        $reason = (string) __('An Rechnung :number angehängt.', ['number' => $target->invoice_number ?? '#' . $target->id]);

        \Illuminate\Support\Facades\DB::transaction(function () use ($source, $target, $actor, $original, $reason): void {
            // Unter der Sperre neu prüfen: ein zweiter Klick wartet und findet den Beleg dann nicht mehr offen.
            $source->newQueryWithoutScopes()->whereKey($source->getKey())->lockForUpdate()->firstOrFail();
            $source->refresh();
            $this->assertRemovable($source);

            $attacher = app(\App\Services\Attachments\FileAttacher::class);
            // Erst speichern, dann verwerfen: scheitert das Speichern (Kontingent), liegt das Original noch auf der Platte.
            $attacher->storeContent($target, $original['contents'], $original['name'], $original['mime'], $actor?->id);
            foreach ($source->attachments as $attachment) {
                $attacher->copy($attachment, $target, $actor?->id);
            }
            $target->audit('incoming_einvoice.document_attached', [
                'sha256' => $source->sha256,
                'number' => $source->invoice_number,
                'kind_hint' => $source->kindHint(),
                'sender' => $source->sender_email,
                'file' => $original['name'],
            ]);
            $this->removeOpen($source, $actor, $reason);
        });
    }

    /**
     * Auf eine Rechnung warten, die noch nicht eingegangen ist (MVP-1810): der
     * Beleg verlässt die Arbeitsliste und hängt sich an, sobald ein Eingang
     * diese Nummer trägt ({@see attachAwaiting()}).
     */
    public function awaitInvoice(\App\Models\Invoicing\IncomingEInvoice $incoming, string $number, \App\Models\Platform\User $actor): void {
        $this->assertRemovable($incoming);
        $key = \App\Support\ReferenceTokens::key($number);
        if ($key === null) {
            throw new \RuntimeException((string) __('Die Rechnungsnummer ist nicht verwertbar.'));
        }
        $incoming->forceFill(['awaited_invoice_number' => mb_substr(trim($number), 0, 64), 'awaited_invoice_number_key' => mb_substr($key, 0, 64)])->save();
        $incoming->audit('incoming_einvoice.awaiting_invoice', ['number' => $incoming->awaited_invoice_number, 'actor_user_id' => $actor->id]);
    }

    /**
     * Wartende Belege an die Rechnung hängen, deren Nummer sie nennen
     * (MVP-1810). Der Mensch hat das Anhängen beim Zurückstellen entschieden;
     * ein Fehlschlag (Legal Hold, fehlendes Original) lässt den Beleg warten.
     */
    public function attachAwaiting(\App\Models\Invoicing\IncomingEInvoice $invoice): int {
        if (! $invoice->exists || $invoice->invoice_number_key === null || $invoice->isClosed() || $invoice->awaited_invoice_number_key !== null || $invoice->kindHint() !== null) {
            return 0;
        }
        $attached = 0;
        $waiting = \App\Models\Invoicing\IncomingEInvoice::query()->withoutGlobalScopes()
            ->where('organization_id', $invoice->organization_id)
            ->where('awaited_invoice_number_key', $invoice->invoice_number_key)
            ->whereKeyNot($invoice->getKey())
            ->orderBy('id')->get();
        foreach ($waiting as $source) {
            // Nummern wie 2026-0012 vergeben viele Lieferanten: nennt der wartende
            // Beleg eine andere Partei, bleibt er in der Liste „wartet“.
            if (self::namesOtherParty($source, $invoice)) {
                continue;
            }
            try {
                $this->attachToInvoice($source, $invoice, null);
                $attached++;
            } catch (\RuntimeException|\Illuminate\Validation\ValidationException|\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
                \Illuminate\Support\Facades\Log::warning('Wartender Beleg nicht angehängt', ['incoming_id' => $source->id, 'invoice_id' => $invoice->id, 'error' => $e->getMessage()]);
            }
        }

        return $attached;
    }

    /** Beide Belege nennen Lieferant, Kunde oder USt-IdNr. – und zwar verschiedene. */
    private static function namesOtherParty(\App\Models\Invoicing\IncomingEInvoice $source, \App\Models\Invoicing\IncomingEInvoice $invoice): bool {
        $vat = static fn (?string $value): string => mb_strtoupper(StringHelper::removeWhitespace((string) $value, true));
        foreach ([[$source->supplier_id, $invoice->supplier_id], [$source->customer_id, $invoice->customer_id], [$vat($source->seller_vat_id), $vat($invoice->seller_vat_id)]] as [$a, $b]) {
            if ($a !== null && $a !== '' && $b !== null && $b !== '' && $a !== $b) {
                return true;
            }
        }

        return false;
    }

    /** Nur offene Eingänge ohne Übergabe lassen sich von Hand entfernen. */
    private function assertRemovable(\App\Models\Invoicing\IncomingEInvoice $incoming): void {
        if (! $incoming->status->isUndecided() || $incoming->isHandedOver()) {
            throw new \RuntimeException((string) __('Nur offene, nicht übergebene Eingänge lassen sich als „keine Rechnung“ löschen.'));
        }
    }

    /** Zuordnung aufheben, ablehnen, verwerfen — in der Transaktion des Aufrufers. */
    private function removeOpen(\App\Models\Invoicing\IncomingEInvoice $incoming, ?\App\Models\Platform\User $actor, string $reason): void {
        if ($incoming->supplier_id !== null || $incoming->customer_id !== null) {
            app(IncomingInvoiceMatcher::class)->unassign($incoming, $actor);
        }
        app(IncomingInvoiceRules::class)->reject($incoming, $reason, $actor);
        $this->discard($incoming, $reason, $actor);
    }

    /** Von Hand als „keine Rechnung“ gelöschte Datei (MVP-1808); zählt den Treffer. */
    private function isDismissedFile(int $organizationId, string $sha256): bool {
        $file = \App\Models\Invoicing\IncomingDismissedFile::query()->withoutGlobalScopes()
            ->where('organization_id', $organizationId)->where('sha256', $sha256)->first();
        $file?->forceFill(['hits' => $file->hits + 1, 'last_matched_at' => now()])->save();

        return $file !== null;
    }

    /**
     * Nacherkennung (MVP-1207): ein Klärfall bleibt einer, bis jemand Werte
     * erfasst — oder bis die Erkennung wiederholt wird, etwa nachdem die
     * Textwerkzeuge des Servers (pdftotext, tesseract, ocrmypdf) nachinstalliert
     * wurden. Auch ein aus PDF bzw. Bild gelesener Eingang darf neu gelesen
     * werden, wenn die Heuristik danebenlag (Befund 2026-10-20: Datum im
     * Betrag). Erfasste Werte, Übergaben und Ablehnungen bleiben unangetastet.
     */
    public static function isReanalyzable(\App\Models\Invoicing\IncomingEInvoice $incoming): bool {
        return in_array($incoming->recognition, [\App\Enums\Invoicing\IncomingInvoiceRecognition::None, \App\Enums\Invoicing\IncomingInvoiceRecognition::Extracted], true)
            && $incoming->transferred_at === null
            && ! $incoming->isClosed()
            && ! isset(((array) $incoming->summary)['manual']);
    }

    /**
     * Liest das abgelegte Original erneut; true, sobald der Eingang Werte trägt.
     * Prüfsumme, Absender und Eingangszeit bleiben; Titel und Beschreibung des
     * Dokuments ziehen nach, die Gegenpartei wird wie beim Eingang nur bei
     * eindeutigem Treffer gesetzt.
     */
    public function reanalyze(\App\Models\Invoicing\IncomingEInvoice $incoming): bool {
        if (! self::isReanalyzable($incoming)) {
            return false;
        }
        $document = $incoming->document;
        $original = $incoming->storedOriginal();
        if ($document === null || $original === null) {
            return false;
        }

        $organization = $incoming->organization;
        $summary = $this->analyzeFor($organization, $original['contents'], $original['mime'], $original['path'], $original['name']);
        // Die Pflichtangaben (MVP-2079) lesen denselben Text mit.
        $requirements = is_array($summary[\App\Services\Invoicing\Requirements\IncomingInvoiceRequirements::SUMMARY_KEY] ?? null)
            ? ['requirements_check' => [...$summary[\App\Services\Invoicing\Requirements\IncomingInvoiceRequirements::SUMMARY_KEY], 'document_version_id' => $document->current_version_id]]
            : [];
        unset($summary[\App\Services\Invoicing\Requirements\IncomingInvoiceRequirements::SUMMARY_KEY]);
        if (self::isUnrecognized($summary)) {
            // Weiterhin Klärfall: nur Diagnose und Hinweise nachführen — sie zeigen den aktuellen Werkzeugstand.
            ['summary' => $enriched] = $this->enrich($organization, (int) $incoming->organization_id, $summary);
            $incoming->forceFill(['summary' => [...(array) $incoming->summary, ...$enriched], ...$requirements])->save();

            return false;
        }
        $recognition = \App\Enums\Invoicing\IncomingInvoiceRecognition::from((string) $summary['recognition']);
        ['summary' => $summary, 'classification' => $classification] = $this->enrich($organization, (int) $incoming->organization_id, $summary);

        $document->forceFill($this->documentAttributes($recognition, $summary, $original['name']))->save();
        $incoming->forceFill([
            'direction' => $classification['direction'],
            'kind' => $classification['kind'],
            'recognition' => $recognition,
            'summary' => $summary,
            ...\App\Models\Invoicing\IncomingEInvoice::columnsFromSummary($summary),
            ...$requirements,
        ])->save();
        $incoming->audit('incoming_einvoice.reanalyzed', [
            'number' => $summary['number'],
            'seller' => $summary['seller'],
            'gross' => $summary['gross'],
            'recognition' => $recognition->value,
        ]);
        if (! $this->applyRules($incoming)) {
            app(IncomingInvoiceMatcher::class)->autoAssign($incoming);
        }
        $this->attachAwaiting($incoming);

        return true;
    }

    /**
     * Verkäuferkennungen aus dem abgelegten Original neu lesen (MVP-1696). Bis
     * php-erechnung-toolkit 0.22 las der Parser bei UBL ohne Steuernummer die
     * Registerkennung (BT-30) als Steuernummer. Es ändern sich nur Steuer- und
     * Registernummer der Zusammenfassung; Zuordnung, Entscheidung und Übergabe
     * bleiben. Jeder strukturierte Eingang wird einmal bearbeitet — danach trägt
     * die Zusammenfassung `seller_register_number`, auch leer. War die
     * Steuernummer falsch, bekommt ein offener, nicht zugeordneter Eingang den
     * Abgleich erneut.
     *
     * @return array{before: ?string, tax_number: ?string, register_number: ?string, changed: bool, rematched: bool}|null null = schon bearbeitet, nicht strukturiert oder Original nicht lesbar
     */
    public function correctSellerIds(\App\Models\Invoicing\IncomingEInvoice $incoming, bool $dryRun = false): ?array {
        $summary = (array) $incoming->summary;
        if ($incoming->recognition !== \App\Enums\Invoicing\IncomingInvoiceRecognition::Structured || array_key_exists('seller_register_number', $summary)) {
            return null;
        }
        $original = $incoming->storedOriginal();
        $parsed = $original !== null ? $this->parse($original['contents'], $original['mime'], $original['path']) : null;
        if ($parsed === null) {
            return null;
        }

        $before = is_scalar($summary['seller_tax_number'] ?? null) ? (string) $summary['seller_tax_number'] : null;
        $taxNumber = $parsed->getSeller()->getTaxRegistrationId();
        $registerNumber = $parsed->getSeller()->getLegalRegistrationId();
        $changed = $before !== $taxNumber;
        if ($dryRun) {
            return ['before' => $before, 'tax_number' => $taxNumber, 'register_number' => $registerNumber, 'changed' => $changed, 'rematched' => false];
        }

        $incoming->forceFill(['summary' => [...$summary, 'seller_tax_number' => $taxNumber, 'seller_register_number' => $registerNumber]])->save();
        if ($changed) {
            $incoming->audit('incoming_einvoice.seller_ids_corrected', [
                'seller_tax_number' => ['old' => $before, 'new' => $taxNumber],
                'seller_register_number' => $registerNumber,
            ]);
        }
        $rematched = $changed
            && $incoming->status !== \App\Enums\Invoicing\IncomingEInvoiceStatus::Rejected
            && app(IncomingInvoiceMatcher::class)->autoAssign($incoming);

        return ['before' => $before, 'tax_number' => $taxNumber, 'register_number' => $registerNumber, 'changed' => $changed, 'rematched' => $rematched];
    }

    /**
     * Fachliche Entscheidung (MVP-1110): Übergang nach dem Enum-Vertrag,
     * Entscheider, Zeitpunkt, Anmerkung und Audit — Einzelentscheidung und
     * Sammelfreigabe (MVP-1249) gehen denselben Weg. Eine Rückfrage darf mit
     * neuer Anmerkung wiederholt werden; Ausgangsbelege aus dem Postfach
     * bezahlt nicht die Organisation.
     *
     * @throws \App\Exceptions\IncomingInvoiceDecisionException
     */
    public function decide(\App\Models\Invoicing\IncomingEInvoice $incoming, \App\Enums\Invoicing\IncomingEInvoiceStatus $target, \App\Models\Platform\User $actor, ?string $note = null): void {
        // Sperre nehmen, unter der Sperre neu prüfen (Sicherheitsaudit 2026-10-21, li-1/li-7): ein gleichzeitiger
        // zweiter Aufruf wartet und sieht dann den schon geschriebenen Stand.
        \Illuminate\Support\Facades\DB::transaction(function () use ($incoming, $target, $actor, $note): void {
            $incoming->newQueryWithoutScopes()->whereKey($incoming->getKey())->lockForUpdate()->firstOrFail();
            $incoming->refresh();

            $this->decideLocked($incoming, $target, $actor, $note);
        });
    }

    private function decideLocked(\App\Models\Invoicing\IncomingEInvoice $incoming, \App\Enums\Invoicing\IncomingEInvoiceStatus $target, \App\Models\Platform\User $actor, ?string $note = null): void {
        if ($target === \App\Enums\Invoicing\IncomingEInvoiceStatus::PaymentReleased && $incoming->direction === \App\Enums\Billing\DocumentDirection::Outgoing) {
            throw \App\Exceptions\IncomingInvoiceDecisionException::outgoingNotPayable();
        }
        $repeatedQuestion = $target === \App\Enums\Invoicing\IncomingEInvoiceStatus::Question && $incoming->status === $target;
        if (! $repeatedQuestion && ! $incoming->status->canTransitionTo($target)) {
            throw \App\Exceptions\IncomingInvoiceDecisionException::transitionNotAllowed($incoming->status, $target);
        }

        $incoming->update([
            'status' => $target,
            'decided_by' => (int) $actor->id,
            'decided_at' => now(),
            'decision_note' => $note,
        ]);
        // Eine Entscheidung beendet das Warten auf eine Rechnung; nur die Rückfrage lässt es stehen.
        if ($target !== \App\Enums\Invoicing\IncomingEInvoiceStatus::Question && $incoming->awaited_invoice_number_key !== null) {
            $incoming->forceFill(['awaited_invoice_number' => null, 'awaited_invoice_number_key' => null])->save();
        }
        $incoming->audit('incoming_einvoice.decided', ['to' => $target->value]);
    }

    /** Strukturierte Eingänge, deren Eingangs-Validierung sich wiederholen lässt: alle außer abgelehnten (MVP-1248). */
    public static function isRevalidatable(\App\Models\Invoicing\IncomingEInvoice $incoming): bool {
        return $incoming->recognition === \App\Enums\Invoicing\IncomingInvoiceRecognition::Structured
            && $incoming->status !== \App\Enums\Invoicing\IncomingEInvoiceStatus::Rejected;
    }

    /**
     * Ohne KoSIT-Urteil: beim Empfang fehlte der Validator oder die Prüfung lief
     * nie — der Befehl nimmt sich standardmäßig nur diese Eingänge vor (MVP-1248).
     */
    public static function lacksKositVerdict(\App\Models\Invoicing\IncomingEInvoice $incoming): bool {
        $validation = ((array) $incoming->summary)['validation'] ?? null;

        return ! is_array($validation)
            || (($validation['kosit_applicable'] ?? true) && ! ($validation['kosit_available'] ?? false));
    }

    /**
     * Wiederholt nur die Eingangs-Validierung (XSD + KoSIT) am abgelegten
     * Original (MVP-1248): Werte, Zuordnung, Regeln und Übergabe bleiben
     * unberührt. true, sobald ein neues Ergebnis geschrieben wurde.
     */
    public function revalidate(\App\Models\Invoicing\IncomingEInvoice $incoming): bool {
        if (! self::isRevalidatable($incoming)) {
            return false;
        }
        $original = $incoming->storedOriginal();
        if ($original === null) {
            return false;
        }
        $parsed = $this->parse($original['contents'], $original['mime'], $original['path']);
        $xml = $this->extractXml($original['contents'], $original['mime'], $original['path']);
        if ($parsed === null || $xml === null) {
            return false;
        }

        $validation = $this->validateXml($xml, $parsed->getProfile());
        $incoming->forceFill(['summary' => [...(array) $incoming->summary, 'validation' => $validation]])->save();
        $incoming->audit('incoming_einvoice.revalidated', [
            'schema_errors' => count($validation['schema_errors']),
            'kosit_available' => $validation['kosit_available'],
            'kosit_valid' => $validation['kosit_valid'],
            'kosit_scenario' => $validation['kosit_scenario'],
        ]);

        return true;
    }

    /**
     * Richtung, Belegart, Vorschläge, Abweichungen und Tor-Flags — beim Eingang
     * wie bei der Nacherkennung dieselbe Anreicherung.
     *
     * @param  array<string, mixed>  $summary
     * @return array{summary: array<string, mixed>, classification: array{direction: \App\Enums\Billing\DocumentDirection, kind: \App\Enums\Billing\DocumentKind}}
     */
    private function enrich(?\App\Models\Platform\Organization $organization, int $organizationId, array $summary): array {
        $classification = $this->classify($organization, $summary);
        $summary['direction'] = $classification['direction']->value;
        $summary['kind'] = $classification['kind']->value;
        // Zuordnungs-VORSCHLÄGE + Abweichungen (MVP-167): nur Hinweise für
        // den Prüfer — es entsteht NIE automatisch ein Stammdatensatz.
        $summary['suggestions'] = $this->suggestions($organizationId, $summary);
        $addressDeviations = $this->addressDeviations($organization, $summary);
        $summary['deviations'] = [...$this->deviations($summary), ...$addressDeviations];
        $summary['notices'] = $this->notices($summary);
        // Maschinenlesbar für das Übergabe-Tor (MVP-1111); die Meldungstexte sind nur für Menschen.
        $summary['flags'] = array_values(array_filter([
            $addressDeviations === [] ? null : ($classification['direction'] === \App\Enums\Billing\DocumentDirection::Outgoing ? 'own_invoice_copy' : 'not_addressed'),
            self::totalsMismatch($summary) ? 'totals_mismatch' : null,
        ]));

        return ['summary' => $summary, 'classification' => $classification];
    }

    /**
     * Titel und Beschreibung des Dokuments aus der Zusammenfassung.
     *
     * @param  array<string, mixed>  $summary
     * @return array{title: string, description: string}
     */
    private function documentAttributes(\App\Enums\Invoicing\IncomingInvoiceRecognition $recognition, array $summary, string $fileLabel): array {
        return [
            'title' => match ($recognition) {
                \App\Enums\Invoicing\IncomingInvoiceRecognition::Structured => (string) __('E-Rechnung :number — :seller', ['number' => $summary['number'], 'seller' => $summary['seller'] ?? '—']),
                \App\Enums\Invoicing\IncomingInvoiceRecognition::Extracted => (string) __('Eingangsrechnung :number — :seller', ['number' => $summary['number'], 'seller' => $summary['seller'] ?? '—']),
                \App\Enums\Invoicing\IncomingInvoiceRecognition::None => (string) __('Rechnungseingang ohne erkannte Daten — :file', ['file' => $fileLabel]),
            },
            'description' => $recognition === \App\Enums\Invoicing\IncomingInvoiceRecognition::None
                ? (string) __('Nicht erkannt — Werte am Original prüfen und erfassen.')
                : (string) __(':profile · :gross :currency, fällig :due', [
                    'profile' => $summary['profile'],
                    'gross' => NumberHelper::toGermanFormat((float) $summary['gross'], 2, withThousandsSeparator: true),
                    'currency' => $summary['currency'],
                    'due' => $summary['due_date'] ?? '—',
                ]),
        ];
    }

    /**
     * Richtung und Belegart (MVP-1107). Ausgang nur bei einem positiven Treffer
     * auf eine eigene Kennung des Verkäufers (USt-IdNr., Steuernummer, IBAN);
     * ohne bekannte eigene Kennung bleibt es beim Eingang.
     *
     * @param  array<string, mixed>  $summary
     * @return array{direction: \App\Enums\Billing\DocumentDirection, kind: \App\Enums\Billing\DocumentKind}
     */
    public function classify(?\App\Models\Platform\Organization $organization, array $summary): array {
        $own = $this->ownIdentity($organization);
        $sellerVat = self::normalizedVat($summary['seller_vat'] ?? null);
        $sellerTax = StringHelper::extractDigits(is_string($summary['seller_tax_number'] ?? null) ? $summary['seller_tax_number'] : null);
        $sellerIban = \CommonToolkit\Helper\Data\BankHelper::normalizeIBAN(is_string($summary['creditor_iban'] ?? null) ? $summary['creditor_iban'] : null);

        $isOwnSeller = ($sellerVat !== '' && $sellerVat === $own['vat'])
            || ($sellerTax !== '' && $sellerTax === $own['tax_number'])
            || ($sellerIban !== null && in_array($sellerIban, $own['ibans'], true));

        // Belegart aus dem Text (MVP-1216): Mahnung, Lieferschein, Bestätigung, Angebot — nur für unstrukturierte Belege.
        $hinted = match ((string) ($summary['kind_hint'] ?? '')) {
            'reminder' => \App\Enums\Billing\DocumentKind::Reminder,
            'delivery_note' => \App\Enums\Billing\DocumentKind::DeliveryNote,
            'order_confirmation' => \App\Enums\Billing\DocumentKind::OrderConfirmation,
            'quote' => \App\Enums\Billing\DocumentKind::Quote,
            default => null,
        };
        $kind = match ((string) ($summary['type_code'] ?? '')) {
            '381' => \App\Enums\Billing\DocumentKind::CreditNote,
            '386' => \App\Enums\Billing\DocumentKind::DownPayment,
            default => $hinted ?? (is_numeric($summary['gross'] ?? null) && (float) $summary['gross'] < 0
                ? \App\Enums\Billing\DocumentKind::CreditNote
                : \App\Enums\Billing\DocumentKind::Invoice),
        };

        return [
            'direction' => $isOwnSeller ? \App\Enums\Billing\DocumentDirection::Outgoing : \App\Enums\Billing\DocumentDirection::Incoming,
            'kind' => $kind,
        ];
    }

    /**
     * Eigene Kennungen der Organisation. Sie zählen nie als Treffer für eine
     * fremde Partei (verschmutzte Lexoffice-Kontakte trugen die eigene USt-IdNr.).
     *
     * @return array{vat: string, tax_number: string, ibans: list<string>, emails: list<string>, domains: list<string>}
     */
    public function ownIdentity(?\App\Models\Platform\Organization $organization): array {
        if ($organization === null) {
            return ['vat' => '', 'tax_number' => '', 'ibans' => [], 'emails' => [], 'domains' => []];
        }
        $seller = app(XRechnungGenerator::class)->sellerDataFor($organization);
        $ibans = array_values(array_filter([
            \CommonToolkit\Helper\Data\BankHelper::normalizeIBAN($seller['iban'] !== '' ? $seller['iban'] : null),
            ...\App\Models\Finance\BankAccount::query()->withoutGlobalScopes()
                ->where('organization_id', $organization->id)->get(['iban'])
                ->map(static fn (\App\Models\Finance\BankAccount $account): ?string => \CommonToolkit\Helper\Data\BankHelper::normalizeIBAN($account->iban))
                ->all(),
        ]));
        // Eigene Adressen (MVP-1250): E-Rechnungs-Absender, Postfächer, Nutzerkonten — nie die Gegenpartei.
        $emails = array_values(array_unique(array_filter(array_map(
            static fn (mixed $email): string => mb_strtolower(trim((string) $email)),
            [
                $seller['contact_email'],
                ...\App\Models\Platform\User::query()->withoutGlobalScopes()->where('organization_id', $organization->id)->pluck('email')->all(),
                ...\App\Models\Mail\EmailConnection::query()->withoutGlobalScopes()->where('organization_id', $organization->id)->get(['username', 'mailbox_address'])
                    ->flatMap(static fn (\App\Models\Mail\EmailConnection $connection): array => [$connection->username, $connection->mailbox_address])->all(),
            ],
        ), static fn (string $email): bool => str_contains($email, '@'))));
        $domains = array_values(array_unique(array_filter(
            array_map(static fn (string $email): string => EmailHelper::isFreeEmailProvider($email) ? '' : substr($email, strrpos($email, '@') + 1), $emails),
            static fn (string $domain): bool => $domain !== '',
        )));

        return [
            'vat' => self::normalizedVat($seller['vat_id']),
            'tax_number' => StringHelper::extractDigits($seller['tax_number']),
            'ibans' => array_values(array_unique($ibans)),
            'emails' => $emails,
            'domains' => $domains,
        ];
    }

    /** @return array{street: ?string, zip: ?string, city: ?string, country: ?string} */
    private static function addressOf(Party $party): array {
        $address = $party->getPostalAddress();
        $street = trim(implode(' ', array_filter([$address?->getStreetName(), $address?->getBuildingNumber()])));

        return [
            'street' => $street !== '' ? $street : null,
            'zip' => $address?->getPostalCode(),
            'city' => $address?->getCity(),
            'country' => $address?->getCountryCode(),
        ];
    }

    /**
     * Netto + Steuer ≠ Brutto (auf einen halben Cent).
     *
     * @param  array<string, mixed>  $summary
     */
    private static function totalsMismatch(array $summary): bool {
        $net = $summary['net'] ?? null;
        $tax = $summary['tax'] ?? null;
        $gross = $summary['gross'] ?? null;

        return is_numeric($net) && is_numeric($tax) && is_numeric($gross) && abs(((float) $net + (float) $tax) - (float) $gross) > 0.005;
    }

    /** USt-IdNr. in Vergleichsform; leer, wenn keine angegeben ist. */
    public static function normalizedVat(mixed $value): string {
        return is_string($value) && trim($value) !== '' ? \CommonToolkit\Helper\Data\VatNumberHelper::normalize($value) : '';
    }

    /**
     * Eingangsbeleg, dessen Käufer eine fremde USt-IdNr. trägt: nicht an uns
     * adressiert (Irrläufer, Privat- oder Fremdrechnung). Nur bei bekannten
     * Kennungen auf beiden Seiten — ein Namensvergleich wäre zu ungenau.
     * Ausgangsbeleg mit der Nummer einer eigenen Rechnung: nur eine Kopie.
     *
     * @param  array<string, mixed>  $summary
     * @return list<string>
     */
    private function addressDeviations(?\App\Models\Platform\Organization $organization, array $summary): array {
        if (($summary['direction'] ?? null) === \App\Enums\Billing\DocumentDirection::Outgoing->value) {
            $number = trim((string) ($summary['number'] ?? ''));
            $isOwnInvoice = $organization !== null && $number !== '' && \App\Models\Invoicing\Invoice::query()->withoutGlobalScopes()
                ->where('organization_id', $organization->id)->where('number', $number)->exists();

            return $isOwnInvoice ? [(string) __('Kopie der eigenen Rechnung :number — die Rechnung ist bereits erfasst.', ['number' => $number])] : [];
        }
        $own = $this->ownIdentity($organization)['vat'];
        $buyer = self::normalizedVat($summary['buyer_vat'] ?? null);

        return $own !== '' && $buyer !== '' && $own !== $buyer
            ? [(string) __('Nicht an uns adressiert: Der Käufer trägt die USt-IdNr. :vat.', ['vat' => $summary['buyer_vat']])]
            : [];
    }

    /**
     * Informative Hinweise ohne Sperrwirkung (MVP-1107).
     *
     * @param  array<string, mixed>  $summary
     * @return list<string>
     */
    private function notices(array $summary): array {
        $notices = [];
        $fill = is_array($summary['companion_fill'] ?? null) ? $summary['companion_fill'] : [];
        if (($fill['fields'] ?? []) !== []) {
            $notices[] = (string) __('Aus der Begleitdatei :file ergänzt: :fields', [
                'file' => (string) ($fill['file'] ?? ''),
                'fields' => implode(', ', array_map(self::companionFieldLabel(...), (array) $fill['fields'])),
            ]);
        }

        // Marktplatzrechnung ohne Rechnungsnummer: die Auftrags- bzw. Bestellnummer vertritt sie (MVP-1251, E9).
        if ((($summary['extraction']['hints']['number'] ?? null) === 'order_reference') && ($summary['number'] ?? null) !== null) {
            $notices[] = (string) __('Keine Rechnungsnummer im Beleg — die Auftrags- bzw. Bestellnummer :number vertritt sie, bitte am Original prüfen.', ['number' => (string) $summary['number']]);
        }

        if (in_array('pages_unread', (array) ($summary['extraction']['warnings'] ?? []), true)) {
            $notices[] = (string) __('invoice-import.warning.pages_unread');
        }

        foreach ((array) ($summary['reader_notices'] ?? []) as $hint) {
            $notices[] = (string) __('invoicing.incoming_reader.notice', ['hint' => (string) $hint]);
        }

        // Teil einer Sammel-PDF: was das Herauslösen der Seiten nicht übernehmen konnte.
        foreach ((array) ($summary[\App\Services\Invoicing\Split\IncomingInvoiceSplitter::PART_NOTES] ?? []) as $note) {
            $notices[] = (string) __('incoming_pdf.split.note.' . $note);
        }

        $sellerVat = self::normalizedVat($summary['seller_vat'] ?? null);
        $isDomestic = $sellerVat === '' || str_starts_with($sellerVat, 'DE');
        $gross = is_numeric($summary['gross'] ?? null) ? (float) $summary['gross'] : 0.0;

        // Kleinbetragsrechnungen bis 250 € brauchen keine E-Rechnung.
        if (($summary['recognition'] ?? null) === \App\Enums\Invoicing\IncomingInvoiceRecognition::Extracted->value
            && ($summary['direction'] ?? null) === \App\Enums\Billing\DocumentDirection::Incoming->value
            && $isDomestic && $gross > 250.0) {
            $notices[] = (string) __('Keine E-Rechnung (PDF bzw. Bild). Im inländischen B2B-Verkehr ist das nur übergangsweise zulässig: bis Ende 2026, für Aussteller mit höchstens 800.000 € Vorjahresumsatz bis Ende 2027.');
        }

        return $notices;
    }

    private static function companionFieldLabel(string $field): string {
        return (string) match ($field) {
            'number' => __('Rechnungsnummer'),
            'seller' => __('Verkäufer'),
            'seller_vat' => __('USt-IdNr.'),
            'issue_date' => __('Rechnungsdatum'),
            'due_date' => __('Fälligkeitsdatum'),
            'creditor_iban' => __('IBAN'),
            'creditor_bic' => __('BIC'),
            default => $field,
        };
    }

    /** @return array<string, mixed> Klärfall ohne erkannte Werte */
    private function unrecognizedSummary(): array {
        return [
            'number' => null, 'issue_date' => null, 'due_date' => null,
            'seller' => null, 'seller_vat' => null, 'buyer' => null, 'buyer_vat' => null,
            'currency' => null, 'net' => null, 'tax' => null, 'gross' => null,
            'profile' => (string) __('Nicht erkannt'), 'profile_legacy' => false, 'lines' => 0, 'type_code' => null,
            'order_reference' => null, 'buyer_reference' => null, 'project_reference' => null,
            'creditor_iban' => null, 'creditor_bic' => null, 'discount_percent' => null, 'discount_days' => null,
            'validation' => null,
            'recognition' => \App\Enums\Invoicing\IncomingInvoiceRecognition::None->value,
        ];
    }

    /**
     * Lieferanten-/Bestell-/Projektvorschläge (MVP-167) — reine Kandidaten
     * mit Begründung, sortiert nach Stärke; Übernahme bleibt beim Prüfer.
     *
     * @param  array<string, mixed>  $summary
     * @return array{suppliers: list<array{id: int, label: string, reasons: list<string>}>, customers: list<array{id: int, label: string, reasons: list<string>}>, purchase_orders: list<array{id: int, label: string, reasons: list<string>}>, projects: list<array{id: int, label: string, reasons: list<string>}>}
     */
    public function suggestions(int $organizationId, array $summary): array {
        // Ausgangsbelege (MVP-1107) suchen den Kunden über die Käuferangaben.
        if (($summary['direction'] ?? null) === \App\Enums\Billing\DocumentDirection::Outgoing->value) {
            return ['suppliers' => [], 'customers' => $this->customerSuggestions($organizationId, $summary), 'purchase_orders' => [], 'projects' => []];
        }

        $suppliers = [];
        $sellerVat = trim((string) ($summary['seller_vat'] ?? ''));
        $sellerName = trim((string) ($summary['seller'] ?? ''));

        if ($sellerVat !== '') {
            foreach (\App\Models\Supplier\Supplier::query()->withoutGlobalScopes()->withoutCollective()->where('organization_id', $organizationId)->whereIdentifier('vat_id', $sellerVat)->limit(3)->get() as $supplier) {
                $suppliers[$supplier->id] = ['id' => (int) $supplier->id, 'label' => (string) ($supplier->displayLabel()), 'reasons' => [(string) __('USt-IdNr. stimmt überein')]];
            }
        }
        if ($sellerName !== '') {
            $query = \App\Models\Supplier\Supplier::query()->withoutGlobalScopes()->withoutCollective()->where('organization_id', $organizationId)
                ->where(function ($q) use ($sellerName): void {
                    $q->whereLikeEscaped('name', $sellerName)->orWhereLikeEscaped('company', $sellerName);
                })->limit(3);
            foreach ($query->get() as $supplier) {
                if (isset($suppliers[$supplier->id])) {
                    $suppliers[$supplier->id]['reasons'][] = (string) __('Name ähnlich');
                } else {
                    $suppliers[$supplier->id] = ['id' => (int) $supplier->id, 'label' => (string) ($supplier->displayLabel()), 'reasons' => [(string) __('Name ähnlich')]];
                }
            }
        }

        $purchaseOrders = [];
        $orderRef = trim((string) ($summary['order_reference'] ?? ''));
        if ($orderRef !== '') {
            foreach (\App\Models\Procurement\PurchaseOrder::query()->withoutGlobalScopes()->where('organization_id', $organizationId)->where('number', $orderRef)->limit(3)->get() as $po) {
                $purchaseOrders[] = ['id' => (int) $po->id, 'label' => (string) $po->number, 'reasons' => [(string) __('Bestellreferenz stimmt überein')]];
            }
        }

        // MVP-1066: Bestell- und Projektnummern, die im Belegtext vorkommen.
        $tokens = array_values(array_filter((array) ($summary['reference_tokens'] ?? []), 'is_string'));
        if ($tokens !== []) {
            foreach (\App\Models\Procurement\PurchaseOrder::query()->withoutGlobalScopes()->where('organization_id', $organizationId)->whereIn('number', $tokens)->limit(3)->get() as $po) {
                if (! in_array((int) $po->id, array_column($purchaseOrders, 'id'), true)) {
                    $purchaseOrders[] = ['id' => (int) $po->id, 'label' => (string) $po->number, 'reasons' => [(string) __('Bestellnummer im Belegtext')]];
                }
            }
        }

        $projects = [];
        if ($tokens !== []) {
            foreach (\App\Models\Project\Project::query()->withoutGlobalScopes()->where('organization_id', $organizationId)->whereIn('number', $tokens)->limit(3)->get() as $project) {
                $projects[] = ['id' => (int) $project->id, 'label' => (string) $project->name, 'reasons' => [(string) __('Projektnummer im Belegtext')]];
            }
        }
        $projectRef = trim((string) ($summary['project_reference'] ?? ($summary['buyer_reference'] ?? '')));
        if ($projectRef !== '') {
            foreach (\App\Models\Project\Project::query()->withoutGlobalScopes()->where('organization_id', $organizationId)->whereLikeEscaped('name', $projectRef)->limit(3)->get() as $project) {
                $projects[] = ['id' => (int) $project->id, 'label' => (string) $project->name, 'reasons' => [(string) __('Projektreferenz ähnlich')]];
            }
        }

        return [
            'suppliers' => array_values($suppliers),
            'customers' => [],
            'purchase_orders' => $purchaseOrders,
            'projects' => $projects,
        ];
    }

    /**
     * @param  array<string, mixed>  $summary
     * @return list<array{id: int, label: string, reasons: list<string>}>
     */
    private function customerSuggestions(int $organizationId, array $summary): array {
        $customers = [];
        $buyerVat = self::normalizedVat($summary['buyer_vat'] ?? null);
        if ($buyerVat !== '') {
            foreach (\App\Models\Customer\Customer::query()->withoutGlobalScopes()->withoutCollective()->where('organization_id', $organizationId)->whereNotNull('vat_id')->get(['id', 'name', 'vat_id']) as $customer) {
                if (self::normalizedVat($customer->vat_id) === $buyerVat) {
                    $customers[$customer->id] = ['id' => (int) $customer->id, 'label' => (string) $customer->name, 'reasons' => [(string) __('USt-IdNr. stimmt überein')]];
                }
            }
        }
        $buyerName = trim((string) ($summary['buyer'] ?? ''));
        if ($buyerName !== '') {
            foreach (\App\Models\Customer\Customer::query()->withoutGlobalScopes()->withoutCollective()->where('organization_id', $organizationId)->whereLikeEscaped('name', $buyerName)->limit(3)->get(['id', 'name']) as $customer) {
                $customers[$customer->id] ??= ['id' => (int) $customer->id, 'label' => (string) $customer->name, 'reasons' => []];
                $customers[$customer->id]['reasons'][] = (string) __('Name ähnlich');
            }
        }

        return array_values($customers);
    }

    /**
     * Abweichungsprüfung (MVP-167): Summen-Inkonsistenz und fehlende
     * Steuerkennung werden sichtbar eskaliert — nie stillschweigend
     * verarbeitet. Doppelte Rechnungsnummern prüft der Eingang selbst und
     * sperrt die Übergabe (MVP-1145, {@see \App\Models\Invoicing\IncomingEInvoice::refreshDuplicate()}).
     *
     * @param  array<string, mixed>  $summary
     * @return list<string>
     */
    public function deviations(array $summary): array {
        $deviations = [];
        if (self::isUnrecognized($summary)) {
            $deviations[] = (string) __('Keine Rechnungsdaten erkannt — Original prüfen und die Werte erfassen.');
            $hint = self::recognitionHint((array) ($summary['extraction'] ?? []));
            if ($hint !== null) {
                $deviations[] = $hint;
            }
        }
        if ($summary['unstructured'] ?? false) {
            $deviations[] = (string) __('Ohne E-Rechnungsdaten aus PDF bzw. Bild erkannt — alle Werte am Original prüfen.');
        }
        if ($summary['profile_legacy'] ?? false) {
            $deviations[] = (string) __('Altformat ZUGFeRD 1.0: keine E-Rechnung nach § 14 UStG. Die Werte stammen aus der eingebetteten XML; eine Regelprüfung nach EN 16931 ist für dieses Format nicht möglich.');
        }

        $net = $summary['net'] ?? null;
        $tax = $summary['tax'] ?? null;
        $gross = $summary['gross'] ?? null;
        if (self::totalsMismatch($summary)) {
            $deviations[] = (string) __('Summen widersprüchlich: Netto + Steuer ≠ Brutto (:net + :tax ≠ :gross).', [
                'net' => NumberHelper::toGermanFormat((float) $net, 2, withThousandsSeparator: true),
                'tax' => NumberHelper::toGermanFormat((float) $tax, 2, withThousandsSeparator: true),
                'gross' => NumberHelper::toGermanFormat((float) $gross, 2, withThousandsSeparator: true),
            ]);
        }

        if ((float) ($tax ?? 0) > 0.0 && trim((string) ($summary['seller_vat'] ?? '')) === '') {
            $deviations[] = (string) __('Steuerausweis ohne USt-IdNr./Steuernummer des Ausstellers.');
        }

        return $deviations;
    }

    /**
     * Rechnung ohne eingebettete XML (MVP-1066): die vorhandene Erkennung aus
     * Text, Tabellen, OCR und KI-Rückfall ({@see \App\Services\Invoicing\InvoicePdfImportService}).
     * Ohne erkannte Rechnungsnummer und Bruttobetrag ist es keine Rechnung —
     * dann bleibt `summary` null und `extraction` sagt, was gelesen wurde und
     * woran es scheiterte. Der Aussteller wird über die USt-IdNr. im Text
     * gesucht; die eigene zählt nicht.
     *
     * Die Pflichtangaben (MVP-2079) prüft sie aus demselben Text gleich mit.
     *
     * @return array{summary: array<string, mixed>|null, extraction: array<string, mixed>, requirements: array<string, mixed>|null}
     */
    private function unstructuredSummary(?\App\Models\Platform\Organization $organization, string $contents, ?string $mime, ?string $path, ?string $originalName): array {
        $extension = match (true) {
            str_contains((string) $mime, 'pdf') || str_ends_with(mb_strtolower((string) $originalName), '.pdf') => 'pdf',
            str_contains((string) $mime, 'png') => 'png',
            str_contains((string) $mime, 'jpeg') || str_contains((string) $mime, 'jpg') => 'jpg',
            str_contains((string) $mime, 'tif') => 'tif',
            default => null,
        };
        if ($extension === null) {
            return ['summary' => null, 'extraction' => self::recognitionDiagnostics('format_not_supported', [], $mime ?? $originalName), 'requirements' => null];
        }
        if ($organization === null) {
            return ['summary' => null, 'extraction' => self::recognitionDiagnostics('not_attempted', [], $extension), 'requirements' => null];
        }
        // Der E-Rechnungs-Zweig lief schon in analyzeFor(): hier nur noch Text, Tabellen, OCR, KI.
        $extract = static fn (string $file): array => app(\App\Services\Invoicing\InvoicePdfImportService::class)->extract($file, $extension, $mime, $organization, structured: false, withText: true);
        try {
            $result = $path !== null && File::isFile($path) ? $extract($path) : File::withTemp($contents, $extract, 'incoming-invoice-', $extension);
        } catch (FileNotWrittenException) {
            return ['summary' => null, 'extraction' => self::recognitionDiagnostics('not_attempted', [], $extension), 'requirements' => null];
        }
        $text = is_string($result['text'] ?? null) ? $result['text'] : '';
        unset($result['text']);
        $requirements = app(\App\Services\Invoicing\Requirements\IncomingInvoiceRequirements::class)->fromText($organization, $text, \App\Services\Invoicing\Requirements\IncomingInvoiceRequirements::fieldsOf($result), \App\Services\Invoicing\Requirements\IncomingInvoiceRequirements::SOURCE_INTAKE);
        if (($result['number'] ?? null) === null || ($result['gross'] ?? null) === null) {
            $reason = match (true) {
                (int) ($result['text_length'] ?? 0) === 0 => 'no_text',
                ($result['number'] ?? null) === null && ($result['gross'] ?? null) === null => 'no_number_and_gross',
                ($result['number'] ?? null) === null => 'no_number',
                default => 'no_gross',
            };

            return ['summary' => null, 'extraction' => self::recognitionDiagnostics($reason, $result, $extension), 'requirements' => $requirements];
        }

        $ownVat = \CommonToolkit\Helper\Data\VatNumberHelper::normalize(app(XRechnungGenerator::class)->sellerDataFor($organization)['vat_id']);
        $vatIds = array_values(array_filter(
            [...(array) ($result['vat_ids'] ?? []), ...(isset($result['seller_vat']) ? [(string) $result['seller_vat']] : [])],
            static fn (string $vat): bool => $vat !== '' && $vat !== $ownVat,
        ));
        $supplier = $vatIds === [] ? null : \App\Models\Supplier\Supplier::query()->withoutGlobalScopes()
            ->where('organization_id', $organization->id)->whereIdentifier('vat_id', $vatIds)->first();
        // Der Lieferant der getroffenen Belegvorlage gilt, wenn keine USt-IdNr. ihn nennt (Phase 155, E5).
        $templateSupplierId = (int) ($result['template']['supplier_id'] ?? 0);
        if ($supplier === null && $templateSupplierId > 0) {
            $supplier = \App\Models\Supplier\Supplier::query()->withoutGlobalScopes()
                ->where('organization_id', $organization->id)->whereKey($templateSupplierId)->first();
        }

        return ['extraction' => [], 'requirements' => $requirements, 'summary' => [
            'number' => $result['number'],
            'issue_date' => $result['issued_on'] ?? null,
            'due_date' => $result['due_on'] ?? null,
            'seller' => $supplier?->displayLabel(),
            'seller_vat' => $supplier->vat_id ?? ($vatIds[0] ?? null),
            'currency' => $result['currency'] ?? 'EUR',
            'net' => $result['net'] ?? null,
            'tax' => $result['tax'] ?? null,
            'gross' => $result['gross'],
            // Mehrere Steuersätze aus der Erkennung, gleiche Form wie bei der E-Rechnung (ohne Kategorie).
            'tax_breakdown' => array_values((array) ($result['tax_breakdown'] ?? [])),
            'profile' => (string) __('PDF/Bild (erkannt)'),
            'profile_legacy' => false,
            'lines' => count((array) ($result['lines'] ?? [])),
            'order_reference' => null,
            'buyer_reference' => $result['buyer_reference'] ?? null,
            'project_reference' => null,
            'creditor_iban' => $result['payment']['iban'] ?? null,
            'creditor_bic' => $result['payment']['bic'] ?? null,
            'discount_percent' => $result['skonto']['percent'] ?? null,
            'discount_days' => $result['skonto']['days'] ?? null,
            'unstructured' => true,
            'kind_hint' => $result['kind_hint'] ?? null,
            'reminder_for' => array_values((array) ($result['reminder_numbers'] ?? [])),
            'extraction' => [
                'reader' => $result['reader'] ?? null,
                'ocr_used' => (bool) ($result['ocr_used'] ?? false),
                'confidence' => $result['confidence'] ?? null,
                'warnings' => (array) ($result['warnings'] ?? []),
                'sources' => (array) ($result['sources'] ?? []),
                'hints' => array_filter(['issue_date' => $result['issued_on_hint'] ?? null, 'number' => $result['number_hint'] ?? null]),
                'template' => $result['template'] ?? null,
            ],
            'reference_tokens' => array_values((array) ($result['reference_tokens'] ?? [])),
        ]];
    }

    /**
     * Diagnose einer gescheiterten Erkennung: Leseweg, Textmenge, Warnungen
     * und die Felder, die trotzdem gefunden wurden (sie belegen den Dialog
     * „Werte erfassen“ vor).
     *
     * @param  array<string, mixed>  $result
     * @return array<string, mixed>
     */
    private static function recognitionDiagnostics(string $reason, array $result, ?string $format): array {
        $found = array_filter(
            [
                'number' => $result['number'] ?? null,
                'issued_on' => $result['issued_on'] ?? null,
                'due_on' => $result['due_on'] ?? null,
                'net' => $result['net'] ?? null,
                'tax' => $result['tax'] ?? null,
                'gross' => $result['gross'] ?? null,
            ],
            static fn (mixed $value): bool => is_string($value) && $value !== '',
        );

        return [
            'reason' => $reason,
            'reader' => $result['reader'] ?? null,
            'ocr_used' => (bool) ($result['ocr_used'] ?? false),
            'text_length' => (int) ($result['text_length'] ?? 0),
            'confidence' => $result['confidence'] ?? null,
            'warnings' => array_values(array_filter((array) ($result['warnings'] ?? []), 'is_string')),
            'source_format' => $format,
            'found' => $found,
            'tax_breakdown' => array_values((array) ($result['tax_breakdown'] ?? [])),
            'sources' => (array) ($result['sources'] ?? []),
            'hints' => array_filter(['issue_date' => $result['issued_on_hint'] ?? null, 'number' => $result['number_hint'] ?? null]),
            'kind_hint' => $result['kind_hint'] ?? null,
            'reminder_for' => array_values((array) ($result['reminder_numbers'] ?? [])),
        ];
    }

    /**
     * Lesbarer Grund für den Prüfer, abgeleitet aus {@see recognitionDiagnostics()}.
     *
     * @param  array<string, mixed>  $extraction
     */
    private static function recognitionHint(array $extraction): ?string {
        $source = (($extraction['ocr_used'] ?? false) ? 'OCR/' : '') . (string) ($extraction['reader'] ?? '?');
        $read = ['length' => (int) ($extraction['text_length'] ?? 0), 'source' => $source];

        return match ($extraction['reason'] ?? null) {
            'format_not_supported' => (string) __('Dateityp :type wird nicht als Beleg gelesen — erkannt werden PDF, Bilder und E-Rechnungs-XML.', ['type' => (string) ($extraction['source_format'] ?? '?')]),
            'no_text' => ($extraction['ocr_used'] ?? false)
                ? (string) __('Kein lesbarer Text, auch nicht per OCR — vermutlich kein Beleg oder eine unbrauchbare Vorlage.')
                : (string) __('Kein Text in der Datei gefunden — Textschicht fehlt und OCR war nicht verfügbar.'),
            'no_number' => (string) __('Text gelesen (:length Zeichen, :source), aber keine Rechnungsnummer bei einer bekannten Beschriftung gefunden.', $read),
            'no_gross' => (string) __('Text gelesen (:length Zeichen, :source), aber kein Bruttobetrag bei einer bekannten Beschriftung gefunden.', $read),
            'no_number_and_gross' => (string) __('Text gelesen (:length Zeichen, :source), aber weder Rechnungsnummer noch Bruttobetrag bei einer bekannten Beschriftung gefunden.', $read),
            default => null,
        };
    }

    private function parsePdf(ZugferdPdfParser $parser, string $contents, ?string $path): ?EInvoiceDocument {
        // Mit bekanntem Pfad direkt, sonst puffert das Toolkit die Bytes selbst.
        if ($path !== null && File::isFile($path)) {
            return $parser->isAvailable() && $parser->isZugferdPdf($path) ? $parser->parseFile($path) : null;
        }

        return $parser->parseString($contents);
    }
}
