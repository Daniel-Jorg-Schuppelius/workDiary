<?php
/*
 * Created on   : Fri Jun 12 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : XRechnungGenerator.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Services\Invoicing\EInvoice;

use App\Enums\Invoicing\{EInvoiceRecipientProfile, InvoiceStatus, XRechnungSyntax};
use App\Models\Invoicing\{Invoice, InvoiceItem};
use App\Models\Platform\Organization;
use App\Services\Billing\DocumentTotalsCalculator;
use App\Services\Peppol\PeppolParticipantService;
use App\Support\{DocumentLocale, Tz};
use CommonToolkit\Enums\{CountryCode, CurrencyCode};
use CommonToolkit\Helper\Data\NumberHelper;
use CommonToolkit\ValueObjects\Money;
use ERechnungToolkit\Builders\ERechnungDocumentBuilder;
use ERechnungToolkit\Entities\{Document, LeitwegId, PaymentTerms, Period};
use ERechnungToolkit\Enums\{ERechnungProfile, InvoiceType, PaymentMeansCode, TaxCategory, UnitCode};
use ERechnungToolkit\Generators\ZugferdPdfGenerator;
use ERechnungToolkit\Helper\LineAmountCalculator;
use ERechnungToolkit\Validators\DocumentRulesValidator;
use Illuminate\Support\{Carbon, Str};
use Illuminate\Validation\ValidationException;

/**
 * E-Rechnung (Feature 045, Abschnitt 8): Adapter zwischen den lokalen
 * Invoice-/Customer-/Org-Daten und dem `php-erechnung-toolkit`.
 *
 *  - XRechnung: UBL-2.1-XML über {@see ERechnungDocumentBuilder} +
 *    `Document::toUblXml()` (Profil {@see ERechnungProfile::XRECHNUNG}).
 *  - ZUGFeRD: PDF/A-3 mit eingebettetem CII-XML über
 *    {@see ZugferdPdfGenerator} (Profil EN 16931 / COMFORT), visuelle
 *    Darstellung aus der bestehenden Rechnungs-PDF-View.
 *
 * Das Toolkit validiert KEINE Geschäftsregeln — {@see preflight()} bleibt
 * die fachliche Validierungsschicht (Fehler blockieren, Warnungen nicht).
 *
 * Ehrliche MVP-Grenzen:
 *  - KEINE Schematron-Validierung (KoSIT-Validator braucht Java) — der
 *    Preflight prüft die fachlichen Pflichtangaben, ersetzt aber keine
 *    vollständige EN-16931-Regelprüfung.
 *  - Gilt nur für den Pfad „WorkDiary führt": bei externer Fakturierungs-
 *    hoheit (Lexoffice/DATEV) liegt die E-Rechnungs-Pflicht beim führenden
 *    Programm (Sperre im Controller via BillingModeResolver).
 *
 * Steuerlogik (Rechnung trägt genau einen Steuersatz, siehe Invoice-Modell):
 *  - Kategorie des Steuerfalls: ausgestellt der eingefrorene, als Entwurf
 *    der, den das Ausstellen einfrieren wird (MVP-1720)
 *  - ohne Fall (Altbeleg): Satz > 0 ⇒ S (Standard), Satz = 0 ⇒ Z (Zero rated)
 *  - Org-Flag settings['einvoice']['small_business'] ⇒ Kategorie E
 *    (Exempt, § 19 UStG) mit Exemption-Text.
 * Kategorien ohne Steuer (AE, K, G, O, E) tragen je Steueraufriss ihren
 * Befreiungsgrund ({@see exemptionReason()}, MVP-1623).
 */
class XRechnungGenerator {
    /**
     * CustomizationID, wie sie das Toolkit für das XRechnung-Profil emittiert.
     * Seit php-erechnung-toolkit v0.1.12 die korrekte 3.0-Kennung
     * `urn:cen.eu:en16931:2017#compliant#urn:xeinkauf.de:kosit:xrechnung_3.0`.
     */
    public const string CUSTOMIZATION_ID = ERechnungProfile::XRECHNUNG->value;

    public const string PROFILE_ID = 'urn:fdc:peppol.eu:2017:poacc:billing:01:1.0';

    private const int DEFAULT_PAYMENT_TERMS_DAYS = 14;

    /**
     * Prüft alle Pflichtangaben für eine E-Rechnung. Fehler verhindern die
     * Erzeugung ({@see generate()} wirft dann eine ValidationException),
     * Warnungen erlauben sie.
     *
     * Profilabhängig: BT-10 (BuyerReference) ist nur für die XRechnung
     * Pflicht — ZUGFeRD EN 16931 verlangt sie nicht (dort nur Warnung).
     *
     * @return array{errors: list<string>, warnings: list<string>}
     */
    public function preflight(Invoice $invoice, ERechnungProfile $profile = ERechnungProfile::XRECHNUNG): array {
        $errors = [];
        $warnings = [];

        $invoice->loadMissing(['items', 'customer']);
        $seller = $this->sellerData($invoice);
        $customer = $invoice->customer;
        $buyer = $invoice->recipient();

        // Status: nur gestellte/bezahlte Rechnungen sind final genug.
        if (! in_array($invoice->status, [InvoiceStatus::Issued, InvoiceStatus::Paid], true)) {
            $errors[] = (string) __('invoicing.einvoice.error.status');
        }

        if ($invoice->pricedItems()->isEmpty()) {
            $errors[] = (string) __('invoicing.einvoice.error.no_items');
        }

        // BT-10: BuyerReference ist in der XRechnung und für Behördenempfänger Pflicht (Feature 196).
        $recipient = app(RecipientProfiles::class)->for($customer, $invoice->organization);
        if ($this->buyerReference($invoice) === '') {
            if ($profile->isXRechnung() || $recipient->buyerReferenceRequired()) {
                $errors[] = (string) __('invoicing.einvoice.error.missing_buyer_reference');
            } else {
                $warnings[] = (string) __('invoicing.einvoice.error.missing_buyer_reference');
            }
        }
        array_push($warnings, ...$this->leitwegIdWarnings($invoice, $recipient));

        // Verkäuferanschrift (BG-5): Name fällt auf den Org-Namen zurück.
        if ($seller['name'] === '') {
            $errors[] = (string) __('invoicing.einvoice.error.missing_seller_field', ['field' => __('settings.einvoice.seller_name')]);
        }
        foreach (['street', 'zip', 'city'] as $key) {
            if ($seller[$key] === '') {
                $errors[] = (string) __('invoicing.einvoice.error.missing_seller_field', ['field' => __('settings.einvoice.' . $key)]);
            }
        }

        // BT-31/BT-32: mindestens USt-IdNr. ODER Steuernummer.
        if ($seller['vat_id'] === '' && $seller['tax_number'] === '') {
            $errors[] = (string) __('invoicing.einvoice.error.missing_tax_id');
        }

        // Pflichtangaben je Steuerkategorie des Aufrisses (BG-23, MVP-1623).
        $headerCategory = $this->taxCategory($invoice, $seller);
        $categories = $this->lineCategories($invoice, $headerCategory);
        $has = static fn (TaxCategory $category): bool => in_array($category, $categories, true);
        $pending = $this->casesToFreeze($invoice);
        // Entwurf mit 0 % im Kopf, dessen Fall Steuer trägt: Das Ausstellen gibt Positionen ohne eigene Kategorie den Satz des Falls.
        $caseRate = $pending !== null && count($pending) === 1 && $invoice->derivesTaxCase() && ($invoice->tax_rate?->isZero() ?? false)
            && is_numeric($pending[0]['rate']) && (float) $pending[0]['rate'] > 0.0 ? (float) $pending[0]['rate'] : null;
        $alignedOnIssue = false;
        foreach ($invoice->pricedItems() as $item) {
            $itemCategory = $this->itemTaxCategory($item, $headerCategory);
            $rate = $item->tax_rate ?? $invoice->tax_rate;
            $line = Str::limit(trim((string) $item->description), 40, '…');
            // Eine Kategorie ohne Steuer steht in der E-Rechnung mit 0 %; rechnet der Beleg Steuer darauf, wichen beide ab.
            if (! (bool) $invoice->is_reverse_charge && ! $itemCategory->isTaxable() && $rate !== null && $rate->isPositive()) {
                $errors[] = (string) __('invoicing.einvoice.error.line_category_rate', [
                    'line' => $line,
                    'category' => $itemCategory->value,
                    'rate' => NumberHelper::toGermanFormat((float) $rate->getNumericValue(), 2),
                ]);
            }
            // BR-S-05: Steuerpflichtig (S) verlangt einen Satz über 0 % (MVP-1732); was das Ausstellen angleicht, ist nur eine Warnung.
            if ($itemCategory === TaxCategory::STANDARD && $rate !== null && $rate->isZero()) {
                if ($caseRate !== null && trim((string) $item->tax_category) === '' && $item->settled_invoice_id === null) {
                    $alignedOnIssue = true;
                } else {
                    $errors[] = (string) __('invoicing.einvoice.error.standard_zero_rate', ['line' => $line]);
                }
            }
        }
        if ($alignedOnIssue) {
            $warnings[] = (string) __('invoicing.einvoice.warning.standard_zero_rate_draft', ['rate' => NumberHelper::toGermanFormat($caseRate, 2)]);
        }
        $buyerVatId = trim($buyer['vat_id']);
        // BR-AE-02 bis -04: USt-IdNr. (BT-48) oder Registerkennung (BT-47) des Käufers. Die Registerkennung genügt nur im
        // Inland (§ 13b Abs. 5 UStG); grenzüberschreitend verlangt § 14a Abs. 1 UStG die USt-IdNr. des Empfängers.
        $domesticBuyer = $this->deliveryCountry($buyer)?->value === strtoupper(trim($seller['country']));
        if ($has(TaxCategory::REVERSE_CHARGE) && $buyerVatId === '' && (! $domesticBuyer || trim($buyer['register_number']) === '')) {
            $errors[] = (string) __('invoicing.einvoice.error.reverse_charge_buyer_vat_id');
        }
        if ($has(TaxCategory::INTRA_COMMUNITY)) {
            if ($buyerVatId === '') {
                $errors[] = (string) __('invoicing.einvoice.error.intra_community_buyer_vat_id');
            }
            // BR-IC-12: Lieferanschrift mit Lieferland — die eingefrorene Lieferanschrift, sonst die Kundenanschrift (MVP-1689);
            // XRechnung verlangt dort PLZ und Ort (BR-DE-10/11).
            $delivery = $this->deliveryAddress($buyer);
            $deliveryCountry = $this->deliveryCountry($delivery);
            if ($deliveryCountry === null
                || ($profile->isXRechnung() && ($delivery['zip'] === '' || $delivery['city'] === ''))) {
                $errors[] = (string) __('invoicing.einvoice.error.intra_community_delivery_address');
            }
            // § 6a UStG verlangt die Lieferung in einen anderen Mitgliedstaat (MVP-1853): eine Steuerfrage, deshalb Warnung.
            if ($deliveryCountry !== null) {
                if ($deliveryCountry->value === (strtoupper(trim($seller['country'])) ?: 'DE')) {
                    $warnings[] = (string) __('invoicing.einvoice.warning.intra_community_delivery_domestic', ['country' => $deliveryCountry->value]);
                } elseif (! in_array($deliveryCountry->value, array_map('strtoupper', (array) config('taxation.eu_countries', [])), true)) {
                    $warnings[] = (string) __('invoicing.einvoice.warning.intra_community_delivery_outside_eu', ['country' => $deliveryCountry->value]);
                }
            }
        }
        // BR-IC-02, BR-G-02: innergemeinschaftliche Lieferung und Ausfuhr nennen die USt-IdNr. des Verkäufers.
        if (($has(TaxCategory::INTRA_COMMUNITY) || $has(TaxCategory::EXPORT)) && $seller['vat_id'] === '') {
            $errors[] = (string) __('invoicing.einvoice.error.seller_vat_id_required');
        }
        // Leistungsort je Position (MVP-1688): Vor dem Ausstellen muss der Beleg genau einen Steuerfall ergeben; mit O ist das BR-O-11.
        $cases = array_column($pending ?? [], 'category');
        if (count($cases) > 1) {
            $errors[] = (string) __(in_array(TaxCategory::OUT_OF_SCOPE->value, $cases, true) ? 'invoicing.einvoice.error.not_subject_mixed' : 'invoicing.tax_case.place_of_supply_mixed');
        }
        // BR-O-11 bis -14: „nicht steuerbar“ steht allein; BR-O-02 verbietet die USt-IdNr., es bleibt die Steuernummer.
        if ($has(TaxCategory::OUT_OF_SCOPE)) {
            if (count($categories) > 1) {
                $errors[] = (string) __('invoicing.einvoice.error.not_subject_mixed');
            }
            if ($seller['tax_number'] === '') {
                $errors[] = (string) __('invoicing.einvoice.error.not_subject_tax_number');
            }
        }
        // § 14 Abs. 4 Nr. 8 UStG: Steuerbefreiung nach § 4 UStG mit Grund; ohne Regel steht nur „steuerfrei“ im Aufriss.
        if ($has(TaxCategory::EXEMPT) && ! $seller['small_business'] && $this->exemptionRuleNote($invoice) === null) {
            $warnings[] = (string) __('invoicing.einvoice.warning.exemption_unspecified');
        }

        // Zahlweg 58 (SEPA-Überweisung) braucht eine IBAN.
        if ($seller['iban'] === '') {
            $errors[] = (string) __('invoicing.einvoice.error.missing_iban');
        }
        if ($seller['bic'] === '') {
            $warnings[] = (string) __('invoicing.einvoice.warning.missing_bic');
        }

        // Steuersatz: die Rechnung trägt genau einen Satz; 0 % ist gültig (Z/E),
        // nur ein fehlender Satz ist ein Fehler.
        if ($invoice->tax_rate === null) {
            $errors[] = (string) __('invoicing.einvoice.error.missing_tax_rate');
        }

        // Summen-Konsistenz aus den echten Feldern. Betragstreue über den
        // zentralen Kalkulator (MVP-416): Zeilennetto inkl. Positionsrabatt,
        // Belegrabatt-Zuordnung je Satz, Steuer PRO SATZ gerundet — dieselbe
        // Rechenstelle wie Invoice::recalculate() und der XML-Aufbau
        // (Toleranz 0,5 ct).
        if ($invoice->pricedItems()->isNotEmpty()) {
            $totals = $invoice->documentTotals();
            $documentCurrency = $invoice->documentCurrency();
            $builderLineSum = Money::sum($invoice->pricedItems()->map(
                fn (InvoiceItem $i): Money => DocumentTotalsCalculator::lineNet(
                    $i->lineQuantity(),
                    $i->unitPrice(),
                    $i->discountPercent(),
                    $i->discountAmount(),
                    $documentCurrency,
                ),
            )->all(), $documentCurrency);
            $subtotal = $invoice->subtotal ?? Money::zero($documentCurrency);
            $total = $invoice->total ?? Money::zero($documentCurrency);
            $taxAmount = $invoice->tax_amount ?? Money::zero($documentCurrency);
            // Money rechnet exakt — Abweichung heißt Abweichung, keine Toleranz.
            if (
                !$totals['subtotal']->equals($subtotal)
                || !$builderLineSum->equals($totals['line_net_sum'])
                || !$totals['tax_amount']->equals($taxAmount)
                || !$subtotal->plus($taxAmount)->equals($total)
            ) {
                $errors[] = (string) __('invoicing.einvoice.error.totals_mismatch');
            }
        }

        // XRechnung verlangt Verkäufer-Kontakt (BR-DE-2: Name, Telefon,
        // E-Mail) — KoSIT wertet das als FEHLER, der Preflight seit MVP-164
        // konsistent auch (vorher nur Warnung).
        if ($seller['contact_name'] === '' || $seller['contact_email'] === '' || $seller['contact_phone'] === '') {
            if ($profile === ERechnungProfile::XRECHNUNG) {
                $errors[] = (string) __('invoicing.einvoice.warning.missing_seller_contact');
            } else {
                $warnings[] = (string) __('invoicing.einvoice.warning.missing_seller_contact');
            }
        }

        // Käuferanschrift (BG-8) — für ein valides Dokument nötig, aber der
        // Kunde ist ggf. nachpflegbar; deshalb Warnung statt harter Fehler.
        if (trim($buyer['street']) === '' || trim($buyer['zip']) === '' || trim($buyer['city']) === '') {
            $warnings[] = (string) __('invoicing.einvoice.warning.buyer_address_incomplete');
        }

        // BT-49: elektronische Empfängeradresse — Peppol-Teilnehmerkennung
        // (MVP-734) oder ersatzweise die E-Mail. Fehlt beides, ist der Beleg
        // nur für den Papier-/PDF-Weg brauchbar. Zustelladresse, deshalb aus dem heutigen Kunden.
        if (trim((string) $customer->email) === '' && trim((string) $customer->peppol_participant_id) === '') {
            $warnings[] = (string) __('invoicing.einvoice.warning.missing_buyer_email');
        }

        if ($invoice->due_on === null) {
            $warnings[] = (string) __('invoicing.einvoice.warning.missing_due_date');
        }

        // § 14 Abs. 4 Nr. 6 UStG: ohne Leistungsdatum gilt das Rechnungsdatum (UStAE 14.5 Abs. 16).
        if ($this->servicePeriod($invoice) === [null, null]) {
            $warnings[] = (string) __('invoicing.einvoice.warning.service_date_fallback');
        }

        // Das Toolkit rechnet die Summen der E-Rechnung selbst aus Positionen, Nach- und Zuschlägen. Weichen sie vom Beleg ab,
        // geht die Datei nicht hinaus.
        $built = $errors === [] ? $this->tryBuild($invoice, $profile) : null;
        if ($built !== null) {
            $zero = Money::zero($invoice->documentCurrency());
            $net = $invoice->subtotal ?? $zero;
            $tax = $invoice->tax_amount ?? $zero;
            // Die 381 nennt ihre Beträge mit umgekehrtem Vorzeichen.
            if ($invoice->isCreditNote()) {
                $net = $net->negated();
                $tax = $tax->negated();
            }
            if (! $built->getNetAmount()->equals($net) || ! $built->getTaxAmount()->equals($tax)) {
                $errors[] = (string) __('invoicing.einvoice.error.totals_mismatch');
            }
        }

        [$documentErrors, $documentWarnings] = $this->supportingDocumentFindings($invoice, $profile, $built);

        return ['errors' => [...$errors, ...$documentErrors], 'warnings' => [...$warnings, ...$documentWarnings]];
    }

    /**
     * Unterlagen, Zeiträume und Größe (Feature 196): Regeln des Toolkits am
     * fertigen Datenmodell, dann die Größe der erzeugten XML gegen die Grenze
     * des Empfängers.
     *
     * @return array{0: list<string>, 1: list<string>}
     */
    private function supportingDocumentFindings(Invoice $invoice, ERechnungProfile $profile, ?Document $built = null): array {
        $errors = [];
        $warnings = [];
        $profiles = app(RecipientProfiles::class);
        $recipient = $profiles->for($invoice->customer, $invoice->organization);
        $documents = $invoice->supportingDocuments()->with('attachment')->get();

        if ($documents->isEmpty()) {
            if ($invoice->status !== InvoiceStatus::Draft
                && $profiles->attachesActivityReport($invoice->customer, $invoice->organization)
                && app(\App\Services\Invoicing\ActivityReportPdfRenderer::class)->hasEntries($invoice)) {
                $warnings[] = (string) __('invoicing.einvoice.warning.activity_report_missing');
            }

            return [$errors, $warnings];
        }

        $service = app(SupportingDocumentService::class);
        $issuer = $service->externalIssuer($invoice);
        if ($issuer !== null) {
            $warnings[] = (string) __('invoicing.supporting_documents.transfer.unsupported', ['program' => app(\App\Services\Numbering\NumberAuthority::class)->sourceLabel($issuer)]);
        }
        foreach ($documents as $document) {
            if ($document->is_embedded && $service->content($document) === null) {
                $errors[] = (string) __('invoicing.supporting_documents.error.integrity', ['reference' => $document->reference]);
            }
        }
        if ($errors !== []) {
            return [$errors, $warnings];
        }

        $built ??= $this->tryBuild($invoice, $profile);
        if ($built === null) {
            return [$errors, $warnings]; // die übrigen Preflight-Befunde erklären den Fehlschlag
        }

        foreach ((new DocumentRulesValidator)->validate($built)->getMessages() as $message) {
            // Die Leitweg-ID prüft der Preflight selbst, auch ohne Unterlagen ({@see leitwegIdWarnings()}).
            if ($message->getCode() === 'TK-LEITWEG-ID') {
                continue;
            }
            $text = (string) __('invoicing.einvoice.rule_violation', ['code' => $message->getCode(), 'text' => $message->getText()]);
            if ($message->isError()) {
                $errors[] = $text;
            } elseif ($message->getSeverity() === \ERechnungToolkit\Enums\ValidationSeverity::WARNING || $recipient === EInvoiceRecipientProfile::PublicSector) {
                $warnings[] = $text;
            }
        }

        $size = strlen($profile->isXRechnung() && $this->syntaxFor($invoice) !== XRechnungSyntax::Cii ? $built->toUblXml() : $built->toCiiXml());
        $limit = $profiles->limitBytes($invoice->customer, $invoice->organization);
        $sizes = [
            'size' => NumberHelper::formatBytes($size, 1),
            'limit' => NumberHelper::formatBytes($limit, 0),
        ];
        if ($size > $limit) {
            $errors[] = (string) __('invoicing.einvoice.error.too_large', $sizes);
        } elseif ($size >= (int) ($limit * 0.8)) {
            $warnings[] = (string) __('invoicing.einvoice.warning.near_limit', $sizes);
        }

        return [$errors, $warnings];
    }

    /** Das Datenmodell der E-Rechnung; null, wenn es sich nicht bauen lässt — den Grund nennen die Preflight-Befunde. */
    private function tryBuild(Invoice $invoice, ERechnungProfile $profile): ?Document {
        try {
            return $this->buildDocument($invoice, $profile);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Erzeugt das XRechnung-XML — UBL 2.1 (Standard) oder UN/CEFACT CII
     * (`XRechnungSyntax::Cii`, MVP-805). Ohne Angabe gilt die Syntax aus dem
     * Zustellformat der Rechnung. Wirft bei Preflight-Fehlern eine
     * ValidationException (Key `einvoice`); Warnungen blockieren nicht.
     *
     * @throws ValidationException
     */
    public function generate(Invoice $invoice, ?XRechnungSyntax $syntax = null): string {
        $invoice->loadMissing(['items', 'customer']);

        $result = $this->preflight($invoice);
        if ($result['errors'] !== []) {
            throw ValidationException::withMessages(['einvoice' => $result['errors']]);
        }

        // Texte der XML (Befreiungsgründe, Hinweise) in der Belegsprache, wie im PDF (MVP-1680).
        $document = DocumentLocale::run($invoice->documentLocale(), fn (): Document => $this->buildDocument($invoice, ERechnungProfile::XRECHNUNG));

        return ($syntax ?? $this->syntaxFor($invoice)) === XRechnungSyntax::Cii
            ? $document->toCiiXml()
            : $document->toUblXml();
    }

    /** Syntax aus dem Zustellformat der Rechnung; ohne Angabe UBL. */
    public function syntaxFor(Invoice $invoice): XRechnungSyntax {
        // Ungespeicherte Rechnungen tragen das Format mitunter noch nicht.
        $format = $invoice->getAttribute('delivery_format');

        return $format instanceof \App\Enums\Invoicing\InvoiceDeliveryFormat ? $format->xrechnungSyntax() : XRechnungSyntax::Ubl;
    }

    /**
     * Ob die ZUGFeRD-PDF-Erzeugung verfügbar ist (php-pdf-toolkit installiert).
     */
    public function zugferdAvailable(): bool {
        return (new ZugferdPdfGenerator())->isAvailable();
    }

    /**
     * Erzeugt ein ZUGFeRD-PDF (PDF/A-3, Profil EN 16931 mit eingebettetem
     * CII-XML). `$visualHtml` ist die gerenderte Rechnungs-Druckansicht
     * (Blade-View `invoices.pdf`); ohne sie rendert das Toolkit ein
     * generisches Template. Wirft bei Preflight-Fehlern eine
     * ValidationException; gibt null zurück, wenn die PDF-Erzeugung
     * fehlschlägt (z. B. fehlendes php-pdf-toolkit).
     *
     * @throws ValidationException
     */
    public function generateZugferdPdf(Invoice $invoice, ?string $visualHtml = null): ?string {
        $invoice->loadMissing(['items', 'customer']);

        $result = $this->preflight($invoice, ERechnungProfile::EN16931);
        if ($result['errors'] !== []) {
            throw ValidationException::withMessages(['einvoice' => $result['errors']]);
        }

        $document = DocumentLocale::run($invoice->documentLocale(), fn (): Document => $this->buildDocument($invoice, ERechnungProfile::EN16931));

        return (new ZugferdPdfGenerator())->generate($document, $visualHtml);
    }

    /**
     * Gemeinsamer Dokument-Aufbau für XRechnung (UBL) und ZUGFeRD (CII):
     * {@see sellerData()} ⇒ Seller, {@see Invoice::recipient()} ⇒ Buyer, Items ⇒ Lines. Das Toolkit
     * berechnet TaxTotal/LegalMonetaryTotal selbst aus den Lines — die
     * Betragstreue gegenüber den Invoice-Feldern sichert der Preflight.
     */
    private function buildDocument(Invoice $invoice, ERechnungProfile $profile): Document {
        $invoice->loadMissing(['items.timeEntries']);
        $seller = $this->sellerData($invoice);
        $customer = $invoice->customer;
        $currency = $invoice->currency ?? CurrencyCode::Euro;
        $category = $this->taxCategory($invoice, $seller);
        $taxRate = $invoice->tax_rate !== null ? (float) $invoice->tax_rate->getNumericValue() : 0.0;
        // Die 381 kehrt das Vorzeichen selbst um: Die Korrekturrechnung ist negativ gespeichert und nennt Mengen und Beträge
        // positiv. Der Stornobeleg bleibt eine 380 mit negativen Beträgen.
        $credited = $invoice->isCreditNote();
        $stated = static fn (Money $amount): Money => $credited ? $amount->negated() : $amount;
        // BR-O-02: Eine nicht steuerbare Rechnung trägt keine USt-IdNr.; die Steuernummer kennzeichnet den Verkäufer.
        $notSubject = $this->lineCategories($invoice, $category) === [TaxCategory::OUT_OF_SCOPE] && $seller['tax_number'] !== '';
        if ($notSubject) {
            $seller['vat_id'] = '';
        }
        // Käufer wie auf dem Beleg: ausgestellt der eingefrorene Stand (MVP-1624); Name wie displayLabel(): Firma, sonst Name.
        $buyer = $invoice->recipient();
        $buyerVatId = trim($buyer['vat_id']);
        $buyerName = $buyer['company'] ?: $buyer['name'];

        $issuedOn = $invoice->issued_on ?? Tz::today($invoice->organization);
        $dueOn = $invoice->due_on ?? $issuedOn->copy()->addDays($invoice->effectivePaymentTermsDays());

        $builder = ERechnungDocumentBuilder::create((string) $invoice->number)
            ->withProfile($profile)
            ->withCurrency($currency)
            ->withIssueDate(new \DateTimeImmutable($issuedOn->toDateString()))
            ->withDueDate(new \DateTimeImmutable($dueOn->toDateString()))
            ->withSeller($seller['name'], $seller['vat_id'], $seller['tax_number'] !== '' ? $seller['tax_number'] : null)
            ->withSellerAddress($seller['street'], $seller['zip'], $seller['city'], $seller['country'])
            ->withBuyer($buyerName, $buyerVatId !== '' && ! $notSubject ? $buyerVatId : null)
            ->withBuyerAddress(
                trim($buyer['street']),
                trim($buyer['zip']),
                trim($buyer['city']),
                strtoupper(trim($buyer['country']) ?: 'DE'),
            )
            ->withPaymentMeans(PaymentMeansCode::SEPA_CREDIT_TRANSFER)
            ->withPaymentTerms($this->paymentTerms($invoice, $invoice->effectivePaymentTermsDays()));

        // BT-47: Registerkennung des Käufers; bei § 13b ohne USt-IdNr. ersetzt sie BT-48 (BR-AE-02).
        $buyerRegister = trim($buyer['register_number']);
        if ($buyerRegister !== '') {
            $builder->withBuyerLegalRegistration($buyerRegister);
        }

        // BR-IC-12: Bei innergemeinschaftlicher Lieferung nennt die Lieferanschrift das Lieferland (BT-80) — die abweichende
        // des Empfängers, sonst seine Rechnungsanschrift (MVP-1689).
        $delivery = $this->deliveryAddress($buyer);
        $deliveryCountry = $this->deliveryCountry($delivery);
        if ($deliveryCountry !== null && in_array(TaxCategory::INTRA_COMMUNITY, $this->lineCategories($invoice, $category), true)) {
            $builder->withDeliveryAddress(
                $delivery['street'] ?: null,
                $delivery['zip'] ?: null,
                $delivery['city'] ?: null,
                $deliveryCountry,
                $delivery['supplement'] ?: null,
                name: $buyerName,
            );
        }

        // 381 = Gutschrift (Korrekturrechnung). BT-25 verweist aufs Original, auch am Stornobeleg.
        if ($credited) {
            $builder->withInvoiceType(InvoiceType::CREDIT_NOTE);
        }
        if ($credited || $invoice->type === Invoice::TYPE_CANCELLATION) {
            $precedingNumber = trim((string) $invoice->parent?->number);
            if ($precedingNumber !== '') {
                $builder->withPrecedingInvoiceReference($precedingNumber);
            }
        }

        // BT-30: Registerangabe der Organisation wie auf dem Beleg (MVP-1695). Der Freitext bleibt ganz: Die Registernummer
        // ist nur mit dem Registergericht eindeutig; BT-33 (weitere rechtliche Angaben) wäre der falsche Ort.
        $sellerRegister = trim((string) ($invoice->issuerLegal()['register'] ?? ''));
        if ($sellerRegister !== '') {
            $builder->withSellerLegalRegistration($sellerRegister);
        }

        // BR-CO-26 verlangt BT-29, BT-30 oder die USt-IdNr. (BT-31). Ohne
        // USt-IdNr. — typisch Kleinunternehmer nach § 19 UStG — trägt die
        // Steuernummer zusätzlich die Verkäuferkennung BT-29; sonst lehnt die
        // Prüfung beim Empfänger die Rechnung ab (MVP-805).
        if ($seller['vat_id'] === '' && $seller['tax_number'] !== '') {
            $builder->withSellerIdentifier($seller['tax_number']);
        }

        // BT-34: elektronische Adresse des Verkäufers (Schema EM = E-Mail).
        if ($seller['contact_email'] !== '') {
            $builder->withSellerEndpoint($seller['contact_email'], 'EM');
        }

        // BG-6: Verkäufer-Kontakt (BR-DE-2). Fehlt der Kontaktname, fällt er
        // auf den Firmennamen zurück (leere Elemente vermeiden).
        if ($seller['contact_name'] !== '' || $seller['contact_phone'] !== '' || $seller['contact_email'] !== '') {
            $builder->withSellerContact(
                $seller['contact_name'] !== '' ? $seller['contact_name'] : $seller['name'],
                $seller['contact_phone'] !== '' ? $seller['contact_phone'] : null,
                $seller['contact_email'] !== '' ? $seller['contact_email'] : null,
            );
        }

        if ($seller['iban'] !== '') {
            $builder->withSellerBankAccount($seller['iban'], $seller['bic'] !== '' ? $seller['bic'] : null);
        }

        // BT-49: elektronische Empfängeradresse. Die Peppol-Teilnehmerkennung
        // gewinnt vor der E-Mail (Feature 066, MVP-734) — sie IST die
        // elektronische Adresse im Peppol-Sinn, und der Empfänger-Access-Point
        // prüft BT-49 gegen den Umschlag. Schema ist der ICD (z. B. 9930),
        // nicht „EM". Ohne Kennung bleibt es bei der E-Mail. Als Zustelladresse
        // aus dem heutigen Kunden: der Umschlag adressiert den heutigen Teilnehmer.
        $buyerParticipant = PeppolParticipantService::forCustomer($customer);
        $buyerEmail = trim((string) $customer->email);
        if ($buyerParticipant !== null) {
            $builder->withBuyerEndpoint($buyerParticipant->getIdentifier(), $buyerParticipant->getIcd());
        } elseif ($buyerEmail !== '') {
            $builder->withBuyerEndpoint($buyerEmail, 'EM');
        }

        // BT-10: Käuferreferenz/Leitweg-ID — wird unverändert übernommen
        // (kein Format-Raten; eine Leitweg-ID ist hier schlicht der Wert).
        $buyerReference = $this->buyerReference($invoice);
        if ($buyerReference !== '') {
            $builder->withBuyerReference($buyerReference);
        }

        // Leistungszeitpunkt (§ 14 Abs. 4 Nr. 6 UStG): ein Tag als BT-72, mehrere als BG-14;
        // ohne Angabe gilt das Rechnungsdatum (UStAE 14.5 Abs. 16).
        [$serviceFrom, $serviceTo] = $this->servicePeriod($invoice);
        if ($serviceFrom === null || $serviceTo === null) {
            $builder->withDeliveryDate(new \DateTimeImmutable($issuedOn->toDateString()));
        } elseif ($serviceFrom->isSameDay($serviceTo)) {
            $builder->withDeliveryDate(new \DateTimeImmutable($serviceFrom->toDateString()));
        } else {
            $builder->withInvoicingPeriod(new \DateTimeImmutable($serviceFrom->toDateString()), new \DateTimeImmutable($serviceTo->toDateString()));
        }

        // Rechnungsbegründende Unterlagen (BG-24, Feature 196) und der Hinweis darauf im Rechnungstext.
        $supportingDocuments = app(SupportingDocumentService::class)->forEInvoice($invoice);
        foreach ($supportingDocuments as $supportingDocument) {
            $builder->addSupportingDocument($supportingDocument);
        }
        if ($supportingDocuments !== []) {
            $builder->addNote((string) __('invoicing.einvoice.note_supporting_documents', [
                'list' => implode(', ', array_map(
                    static fn (\ERechnungToolkit\Entities\SupportingDocument $d): string => trim($d->getReference() . ' ' . ($d->getDescription() ?? '')),
                    $supportingDocuments,
                )),
            ]));
        }

        // BT-22: Arbeitskosten nach § 35a EStG (MVP-1053), wie auf dem PDF.
        $labourCosts = $invoice->disclosedLabourCosts();
        if ($labourCosts !== null && ! $labourCosts['gross']->isZero()) {
            $builder->addNote((string) __('invoicing.labour_costs.einvoice_note', [
                'gross' => NumberHelper::toGermanFormat($stated($labourCosts['gross'])->toFloat(), 2),
                'tax' => NumberHelper::toGermanFormat($stated($labourCosts['tax'])->toFloat(), 2),
                'currency' => $invoice->documentCurrency()->value,
            ]));
        }

        // BT-22: Einleitung, Bedingungen und Schluss (Feature 186), wie auf dem PDF.
        foreach (\App\Enums\Invoicing\TextBlockSlot::onDocument() as $slot) {
            $text = $invoice->documentText($slot);
            if ($text !== null) {
                $builder->addNote($text);
            }
        }

        // Textzeilen der Gliederung (MVP-1054) gehen als Hinweis mit; Titel nicht.
        foreach ($invoice->items as $item) {
            if ($item->lineKind() === \App\Enums\Billing\DocumentLineKind::Text && trim((string) $item->description) !== '') {
                $builder->addNote(trim((string) $item->description));
            }
        }

        $objectIdentifiers = $this->lineObjectIdentifiers($invoice);
        $lineNo = 0;
        foreach ($invoice->pricedItems() as $item) {
            // BT-153 (Name) ist Pflicht; lange Beschreibungen wandern
            // zusätzlich in BT-154 (Description).
            $description = trim((string) $item->description);
            $name = Str::limit($description !== '' ? $description : (string) __('invoicing.service'), 100, '…');
            $itemCategory = $this->itemTaxCategory($item, $category);
            // Ohne Steuer (AE, K, G, E, Z, O) ist der Zeilensatz 0 % — auch wenn die Position den Regelsatz trägt (BR-AE-05 u. a.).
            $itemRate = ! $itemCategory->isTaxable() ? 0.0 : ($item->tax_rate !== null ? (float) $item->tax_rate->getNumericValue() : $taxRate);

            // MVP-416: Zeilen mit Rabatt als InvoiceLine mit Line-Allowance (BG-27):
            // BT-131 = rabattiertes Zeilennetto, die Allowance erklärt die Differenz
            // zu Menge × Preis (BR-24-konform). Zeilen ohne Rabatt identisch zum
            // bisherigen addLine-Pfad. Der Einzelpreis bleibt positiv (BR-27).
            $lineNo++;
            $line = new \ERechnungToolkit\Entities\InvoiceLine(
                id: (string) $lineNo,
                // 0.0 − x statt −x: Eine Menge null bliebe sonst als „-0“ stehen.
                quantity: $credited ? 0.0 - (float) $item->quantity : (float) $item->quantity,
                unitCode: $this->unitCode((string) $item->unit),
                netAmount: $stated($item->amount ?? Money::zero($currency)),
                itemName: $name,
                // BT-146 mit allen Stellen: gerundet passte Menge × Preis nicht zum Zeilennetto.
                unitPrice: LineAmountCalculator::unitPrice($item->unit_price?->getAmount() ?? 0, $currency),
                taxCategory: $itemCategory,
                taxPercent: $itemRate,
                itemDescription: mb_strlen($description) > 100 ? $description : null,
                note: $this->lineNote($item),
                period: $this->linePeriod($item),
                objectIdentifier: $objectIdentifiers[$item->id] ?? null,
            );
            $lineDiscount = DocumentTotalsCalculator::lineNet((string) $item->quantity, $item->unit_price, currency: $currency)
                ->withScale($currency->getDefaultFractionDigits())
                ->minus($item->amount ?? Money::zero($currency));
            $lineAdjustment = $this->discountAdjustment($stated($lineDiscount), $itemCategory, $itemRate);
            if ($lineAdjustment !== null) {
                $line->addAllowanceCharge($lineAdjustment);
            }
            $builder->addInvoiceLine($line);
        }

        // Befreiungsgrund je Steueraufriss (BT-120/BT-121, MVP-1623): auch für die Kopfkategorie, die ein Belegrabatt tragen kann.
        foreach ([...$this->lineCategories($invoice, $category), $category] as $exemptCategory) {
            $reason = $this->exemptionReason($exemptCategory, $invoice, $seller);
            if ($reason !== null) {
                $builder->withTaxExemptionReasonFor($exemptCategory, $reason[0], $reason[1]);
            }
        }

        $document = $builder->build();

        // MVP-416: Belegrabatt als Document-Allowance (BG-20) — je Steuersatz
        // anteilig (derselbe Kalkulator wie Invoice::recalculate/Preflight);
        // addAllowanceCharge() rechnet TaxTotal/MonetaryTotal selbst neu.
        $totals = $invoice->documentTotals();
        if (! $totals['document_discount']->isZero()) {
            $categoriesByRate = [];
            foreach ($invoice->pricedItems() as $item) {
                $rateKey = NumberHelper::toUSFormat($item->tax_rate !== null ? (float) $item->tax_rate->getNumericValue() : $taxRate, 2);
                $categoriesByRate[$rateKey] ??= $this->itemTaxCategory($item, $category);
            }
            foreach ($totals['by_rate'] as $rateKey => $group) {
                $allowanceCategory = $categoriesByRate[$rateKey] ?? $category;
                $adjustment = $this->discountAdjustment($stated($group['allowance']), $allowanceCategory, $allowanceCategory->isTaxable() ? $group['rate'] : 0.0);
                if ($adjustment !== null) {
                    $document->addAllowanceCharge($adjustment);
                }
            }
        }

        return $document;
    }

    /**
     * Rabatt als Nachlass (BG-20, BG-27). EN 16931 nennt Nach- und Zuschläge ohne Vorzeichen: Der gespiegelte Rabatt eines
     * Stornobelegs ist negativ und geht deshalb als Zuschlag (BG-21, BG-28) hinaus. Null ohne Rabatt.
     */
    private function discountAdjustment(Money $discount, TaxCategory $category, float $taxPercent): ?\ERechnungToolkit\Entities\AllowanceCharge {
        if ($discount->isZero()) {
            return null;
        }

        return $discount->isPositive()
            ? \ERechnungToolkit\Entities\AllowanceCharge::discount($discount, (string) __('Rabatt'), taxCategory: $category, taxPercent: $taxPercent)
            : \ERechnungToolkit\Entities\AllowanceCharge::surcharge($discount->negated(), (string) __('Rabatt'), taxCategory: $category, taxPercent: $taxPercent);
    }

    /**
     * Befreiungsgrund (BT-120) und VATEX-Code (BT-121) einer Steuerkategorie
     * ohne Steuer; null für Kategorien mit Steuer und für Z (BR-Z-10).
     *
     * @param array<string, mixed> $seller
     * @return array{0: string, 1: ?string}|null
     */
    private function exemptionReason(TaxCategory $category, Invoice $invoice, array $seller): ?array {
        return match ($category) {
            TaxCategory::REVERSE_CHARGE => [(string) __('invoicing.einvoice.exemption_reverse_charge'), 'VATEX-EU-AE'],
            TaxCategory::INTRA_COMMUNITY => [(string) __('invoicing.einvoice.exemption_intra_community'), 'VATEX-EU-IC'],
            // Der TaxResolver führt jeden Drittlandkunden unter G; bei Dienstleistungen ist der Grund der Leistungsort.
            TaxCategory::EXPORT => [(string) __($invoice->isMaterial() ? 'invoicing.einvoice.exemption_export_goods' : 'invoicing.einvoice.exemption_export_services'), 'VATEX-EU-G'],
            TaxCategory::OUT_OF_SCOPE => [(string) __('invoicing.einvoice.exemption_not_subject'), 'VATEX-EU-O'],
            TaxCategory::EXEMPT => [($seller['small_business'] ?? false) === true
                ? (string) __('invoicing.einvoice.exemption_small_business')
                : ($this->exemptionRuleNote($invoice) ?? (string) __('invoicing.einvoice.exemption_tax_free')), null],
            default => null,
        };
    }

    /**
     * Befreiungsgründe (BT-120) je Steuerkategorie der berechneten Positionen;
     * dieselben Texte druckt das Rechnungs-PDF (§ 14 Abs. 4 Nr. 8, § 14a UStG).
     *
     * @return array<string, string> Kategoriecode => Text
     */
    public function exemptionReasons(Invoice $invoice): array {
        $invoice->loadMissing(['items', 'organization']);
        $seller = $this->sellerData($invoice);
        $reasons = [];
        foreach ($this->lineCategories($invoice, $this->taxCategory($invoice, $seller)) as $category) {
            $reason = $this->exemptionReason($category, $invoice, $seller);
            if ($reason !== null) {
                $reasons[$category->value] = $reason[0];
            }
        }

        return $reasons;
    }

    /**
     * Befreiungstatbestand steuerfreier Umsätze nach § 4 UStG: Hinweis der Regel
     * mit Satzart `exempt` aus der Steuerregelmatrix zum Stichtag des Steuerfalls.
     */
    private function exemptionRuleNote(Invoice $invoice): ?string {
        $organization = $invoice->organization;
        if ($organization === null) {
            return null;
        }
        $resolvedOn = (string) data_get($invoice->tax_context, 'resolved_on', '');
        $on = $resolvedOn !== '' ? Carbon::parse($resolvedOn) : ($invoice->serviceDateTo() ?? $invoice->issued_on ?? Tz::today($organization));
        $resolver = app(\App\Services\Invoicing\TaxResolver::class);
        $note = trim((string) $resolver->ruleFor((int) $organization->id, $resolver->sellerCountry($organization), $invoice->isMaterial() ? 'goods' : 'services', 'exempt', $on)?->note);

        return $note !== '' ? $note : null;
    }

    /**
     * Steuerkategorien der berechneten Positionen (BG-23); ohne Positionen die des Kopfes.
     *
     * @return list<TaxCategory>
     */
    private function lineCategories(Invoice $invoice, TaxCategory $fallback): array {
        $categories = [];
        foreach ($invoice->pricedItems() as $item) {
            $itemCategory = $this->itemTaxCategory($item, $fallback);
            $categories[$itemCategory->value] = $itemCategory;
        }

        return $categories === [] ? [$fallback] : array_values($categories);
    }

    /**
     * Verkäuferdaten des Belegs: ausgestellt der beim Ausstellen eingefrorene
     * Stand (MVP-1680) — spätere Änderungen an Anschrift, Steuerangaben, Bank
     * oder § 19 ändern den Nachdruck nicht —, als Entwurf die heutigen
     * Stammdaten. Felder, die ein älterer Snapshot nicht führt, kommen aus heute.
     *
     * @return array{name: string, street: string, zip: string, city: string, country: string,
     *               vat_id: string, tax_number: string, contact_name: string, contact_email: string,
     *               contact_phone: string, iban: string, bic: string, account_holder: string,
     *               payment_terms_days: int, small_business: bool}
     */
    public function sellerData(Invoice $invoice): array {
        $seller = $this->sellerDataFor($invoice->organization);
        $frozen = is_array($invoice->party_snapshot) ? ($invoice->party_snapshot['seller'] ?? null) : null;
        if (! is_array($frozen)) {
            return $seller;
        }
        $text = static fn (string $field, string $current): string => array_key_exists($field, $frozen) && is_scalar($frozen[$field]) ? (string) $frozen[$field] : $current;

        return [
            'name' => $text('name', $seller['name']),
            'street' => $text('street', $seller['street']),
            'zip' => $text('zip', $seller['zip']),
            'city' => $text('city', $seller['city']),
            'country' => $text('country', $seller['country']),
            'vat_id' => $text('vat_id', $seller['vat_id']),
            'tax_number' => $text('tax_number', $seller['tax_number']),
            'contact_name' => $text('contact_name', $seller['contact_name']),
            'contact_email' => $text('contact_email', $seller['contact_email']),
            'contact_phone' => $text('contact_phone', $seller['contact_phone']),
            'iban' => $text('iban', $seller['iban']),
            'bic' => $text('bic', $seller['bic']),
            'account_holder' => $text('account_holder', $seller['account_holder']),
            'payment_terms_days' => array_key_exists('payment_terms_days', $frozen) && is_numeric($frozen['payment_terms_days']) ? (int) $frozen['payment_terms_days'] : $seller['payment_terms_days'],
            'small_business' => array_key_exists('small_business', $frozen) && is_bool($frozen['small_business']) ? $frozen['small_business'] : $seller['small_business'],
        ];
    }

    /**
     * Verkäuferstammdaten einer Organisation — dieselbe Quelle wie
     * {@see sellerData()}, damit es keine zweite Leselogik gibt (auch der
     * GAEB-Export braucht die eigene Anschrift).
     *
     * @return array{name: string, street: string, zip: string, city: string, country: string,
     *               vat_id: string, tax_number: string, contact_name: string, contact_email: string,
     *               contact_phone: string, iban: string, bic: string, account_holder: string,
     *               payment_terms_days: int, small_business: bool}
     */
    public function sellerDataFor(?Organization $organization): array {
        $settings = $organization !== null && is_array($organization->settings) ? $organization->settings : [];
        $einvoice = is_array($settings['einvoice'] ?? null) ? $settings['einvoice'] : [];

        $get = static fn(string $key): string => trim((string) ($einvoice[$key] ?? ''));

        $name = $get('seller_name');
        if ($name === '' && $organization !== null) {
            $name = trim((string) $organization->name);
        }

        $days = (int) ($einvoice['payment_terms_days'] ?? 0);

        return [
            'name' => $name,
            'street' => $get('street'),
            'zip' => $get('zip'),
            'city' => $get('city'),
            'country' => strtoupper($get('country') ?: 'DE'),
            'vat_id' => $get('vat_id'),
            'tax_number' => $get('tax_number'),
            'contact_name' => $get('contact_name'),
            'contact_email' => $get('contact_email'),
            'contact_phone' => $get('contact_phone'),
            // Toolkit-Normalisierung (Vollaudit 2026-07, N40); '' statt null
            // erhält die bisherige Ausgabe-Semantik der Pflichtfeld-Prüfung.
            'iban' => \CommonToolkit\Helper\Data\BankHelper::normalizeIBAN($get('iban')) ?? '',
            'bic' => \CommonToolkit\Helper\Data\BankHelper::normalizeBIC($get('bic')) ?? '',
            'account_holder' => $get('account_holder'),
            'payment_terms_days' => $days > 0 ? $days : self::DEFAULT_PAYMENT_TERMS_DAYS,
            'small_business' => (string) ($einvoice['small_business'] ?? '0') === '1',
        ];
    }

    /**
     * Steuerkategorie nach EN 16931: E (Kleinunternehmer § 19), sonst der
     * eingefrorene Fall bzw. beim Entwurf der, den das Ausstellen einfrieren
     * wird (MVP-1720). Ohne Fall (Altbeleg, zu teilender Entwurf) Z bei 0 %,
     * sonst S.
     *
     * @param array<string, mixed> $seller
     */
    private function taxCategory(Invoice $invoice, array $seller): TaxCategory {
        if (($seller['small_business'] ?? false) === true) {
            return TaxCategory::EXEMPT;
        }
        // Phase 23 (MVP-243, Folge-Lücke 1): Reverse-Charge-Belege sind
        // Kategorie AE — NICHT Z (Zero-rated); eingefrorener Kontext gewinnt.
        if ((bool) $invoice->is_reverse_charge) {
            return TaxCategory::REVERSE_CHARGE;
        }
        $frozen = (string) data_get($invoice->tax_context, 'category', '');
        $fromContext = $frozen !== '' ? TaxCategory::tryFrom($frozen) : null;
        if ($fromContext !== null) {
            return $fromContext;
        }
        // Mehrere Fälle meldet der Preflight; keiner wird still gewählt.
        $pending = $this->casesToFreeze($invoice);
        if ($pending !== null && count($pending) === 1 && ($category = TaxCategory::tryFrom($pending[0]['category'])) !== null) {
            return $category;
        }

        return $invoice->tax_rate !== null && $invoice->tax_rate->isPositive() ? TaxCategory::STANDARD : TaxCategory::ZERO_RATED;
    }

    /**
     * Steuerfälle, die das Ausstellen einfrieren wird ({@see \App\Services\Invoicing\TaxResolver::casesToFreeze()});
     * null, wenn der Beleg ausgestellt ist oder seinen Fall schon trägt. Der Versandweg prüft den Entwurf als
     * „ausgestellt“ im Speicher — gespeichert ist er noch Entwurf.
     *
     * @return non-empty-list<array{rate: string, reverse_charge: bool, note: ?string, category: string, rule: mixed}>|null
     */
    private function casesToFreeze(Invoice $invoice): ?array {
        $draft = $invoice->status === InvoiceStatus::Draft || $invoice->getRawOriginal('status') === InvoiceStatus::Draft->value;
        if (! $draft || $invoice->organization === null || trim((string) data_get($invoice->tax_context, 'category', '')) !== '') {
            return null;
        }

        return app(\App\Services\Invoicing\TaxResolver::class)->casesToFreeze($invoice);
    }

    /** Positions-Kategorie (D6): expliziter Positions-Code vor Kopf-Kategorie. */
    private function itemTaxCategory(\App\Models\Invoicing\InvoiceItem $item, TaxCategory $fallback): TaxCategory {
        $code = trim((string) ($item->tax_category ?? ''));

        return $code !== '' ? (TaxCategory::tryFrom($code) ?? $fallback) : $fallback;
    }

    /**
     * UN/ECE-Rec-20-Code aus dem Freitext der Position: Stück ⇒ H87
     * (Geschäftsentscheid, wie Bestellungen), unbekannt ⇒ C62 („one",
     * EN-16931-konform). Die Wortliste liegt im erechnung-toolkit (≥ v0.11.1,
     * Vollscan 2026-08-23 C8) — vorher fielen m/kg/Tag fälschlich auf C62.
     */
    /**
     * Leistungszeitraum über alle Positionen: Zeitraum (Feature 152) oder Leistungsdatum.
     *
     * @return array{0: ?Carbon, 1: ?Carbon}
     */
    private function servicePeriod(Invoice $invoice): array {
        $dates = [];
        foreach ($invoice->pricedItems() as $item) {
            $period = $this->linePeriod($item);
            foreach ([$period?->getStart(), $period?->getEnd()] as $date) {
                if ($date !== null) {
                    $dates[] = Carbon::instance($date)->startOfDay();
                }
            }
        }
        if ($dates === []) {
            return [null, null];
        }
        usort($dates, static fn (Carbon $a, Carbon $b): int => $a <=> $b);

        return [$dates[0], $dates[count($dates) - 1]];
    }

    /** Positionszeitraum (BG-26): Zeitraum der Position, sonst ihr Leistungsdatum als ein Tag. */
    private function linePeriod(InvoiceItem $item): ?Period {
        if ($item->service_from !== null) {
            $to = $item->service_to ?? $item->service_from;

            return Period::between(new \DateTimeImmutable($item->service_from->toDateString()), new \DateTimeImmutable($to->toDateString()));
        }

        return $item->service_date !== null ? Period::day(new \DateTimeImmutable($item->service_date->toDateString())) : null;
    }

    /** Positionsnotiz (BT-127) für gebündelte Zeiten: Anzahl der Einsätze und ihr Zeitraum. */
    private function lineNote(InvoiceItem $item): ?string {
        $entries = $item->relationLoaded('timeEntries') ? $item->timeEntries : $item->timeEntries()->get();
        if ($entries->count() < 2) {
            return null;
        }
        $days = $entries->map(static fn ($e): ?Carbon => $e->started_at ?? $e->date)->filter()->sort()->values();
        if ($days->isEmpty()) {
            return (string) __('invoicing.einvoice.line_note_entries_count', ['count' => $entries->count()]);
        }

        return (string) __('invoicing.einvoice.line_note_entries', [
            'count' => $entries->count(),
            'from' => \App\Support\CarbonFmt::fdate($days->first()),
            'to' => \App\Support\CarbonFmt::fdate($days->last()),
        ]);
    }

    /**
     * Objektkennung je Position (BT-128): die Nummer der Aufgabe im Fremdsystem
     * (etwa ein Ticket), wenn alle Zeiten der Position an derselben Aufgabe hängen.
     *
     * @return array<int, string> Positions-ID => Kennung
     */
    private function lineObjectIdentifiers(Invoice $invoice): array {
        $taskByItem = [];
        foreach ($invoice->pricedItems() as $item) {
            $entries = $item->relationLoaded('timeEntries') ? $item->timeEntries : $item->timeEntries()->get();
            $taskIds = $entries->pluck('task_id')->filter()->unique()->values();
            if ($entries->isNotEmpty() && $taskIds->count() === 1 && $entries->every(static fn ($e): bool => $e->task_id !== null)) {
                $taskByItem[$item->id] = (int) $taskIds->first();
            }
        }
        if ($taskByItem === []) {
            return [];
        }

        $references = \App\Models\Integration\ExternalReference::query()
            ->forReferenceableType(\App\Models\Project\Task::class)
            ->whereIn('referenceable_id', array_values(array_unique($taskByItem)))
            ->orderBy('id')
            ->get()
            ->unique('referenceable_id')
            ->keyBy('referenceable_id');

        $identifiers = [];
        foreach ($taskByItem as $itemId => $taskId) {
            $reference = $references->get($taskId);
            $value = $reference !== null ? trim((string) ($reference->external_number ?? $reference->external_id)) : '';
            if ($value !== '') {
                $identifiers[$itemId] = Str::limit($value, 100, '');
            }
        }

        return $identifiers;
    }

    private function unitCode(string $unit): UnitCode {
        return UnitCode::fromText($unit, UnitCode::UNIT_H87) ?? UnitCode::PIECE;
    }

    /** BT-10 darf pro Rechnung überschrieben werden; sonst die Referenz des Empfängers (ausgestellt: eingefroren). */
    private function buyerReference(Invoice $invoice): string {
        $invoiceReference = trim((string) $invoice->buyer_reference);

        return $invoiceReference !== ''
            ? $invoiceReference
            : trim($invoice->recipient()['buyer_reference']);
    }

    /**
     * Leitweg-ID (MVP-1687): Behördenempfänger und Peppol-Empfänger mit Schema
     * 0204 brauchen in BT-10 (und bei 0204 in BT-49) eine gültige Leitweg-ID.
     * Nur eine Warnung — der KoSIT-Validator prüft die Prüfziffer nicht, die
     * Eingangsplattform weist die Rechnung aber ab. Fehlt BT-10, meldet das die
     * Pflichtprüfung.
     *
     * @return list<string>
     */
    private function leitwegIdWarnings(Invoice $invoice, EInvoiceRecipientProfile $recipient): array {
        $participant = PeppolParticipantService::forCustomer($invoice->customer);
        $viaLeitwegId = $participant !== null && $participant->getIcd() === LeitwegId::ICD;
        if ($recipient !== EInvoiceRecipientProfile::PublicSector && ! $viaLeitwegId) {
            return [];
        }

        $values = [];
        foreach (['BT-10' => $this->buyerReference($invoice), 'BT-49' => $viaLeitwegId ? $participant->getIdentifier() : ''] as $term => $value) {
            if ($value !== '') {
                $values[LeitwegId::normalize($value)][] = $term;
            }
        }
        $warnings = [];
        foreach ($values as $value => $terms) {
            $problem = LeitwegIdCheck::problem((string) $value);
            if ($problem !== null) {
                $warnings[] = (string) __('invoicing.einvoice.warning.invalid_leitweg_id', ['terms' => implode(', ', $terms), 'reason' => $problem]);
            }
        }

        return $warnings;
    }

    /**
     * Land einer Anschrift (Lieferland BT-80, Inlandsprüfung bei § 13b); ohne Land wie die Käuferanschrift
     * Deutschland, null bei einem Wert, der kein ISO-3166-Code ist.
     *
     * @param array<string, string> $address
     */
    private function deliveryCountry(array $address): ?CountryCode {
        return CountryCode::tryFrom(strtoupper(trim($address['country']) ?: 'DE'));
    }

    /**
     * Lieferanschrift (BG-15) aus dem Empfänger: die beim Ausstellen eingefrorene Lieferanschrift, ohne sie die
     * Rechnungsanschrift (MVP-1689). Eine Lieferanschrift ohne Land liegt im Land des Kunden.
     *
     * @param array<string, string> $buyer
     * @return array{street: string, supplement: string, zip: string, city: string, country: string}
     */
    private function deliveryAddress(array $buyer): array {
        $shipping = [
            'street' => trim($buyer['shipping_street'] ?? ''),
            'supplement' => trim($buyer['shipping_supplement'] ?? ''),
            'zip' => trim($buyer['shipping_zip'] ?? ''),
            'city' => trim($buyer['shipping_city'] ?? ''),
            'country' => trim($buyer['shipping_country'] ?? ''),
        ];
        if (array_filter($shipping, static fn (string $value): bool => $value !== '') === []) {
            return ['street' => trim($buyer['street']), 'supplement' => '', 'zip' => trim($buyer['zip']), 'city' => trim($buyer['city']), 'country' => trim($buyer['country'])];
        }
        if ($shipping['country'] === '') {
            $shipping['country'] = trim($buyer['country']);
        }

        return $shipping;
    }

    /**
     * Zahlungsbedingungen (BT-20): mit Skonto-Kondition (MVP-416) im
     * strukturierten XRechnung-CIUS-Format (BR-DE-18) — jede Angabe als
     * eigene, mit `#` terminierte Zeile; sonst der bisherige Freitext.
     */
    private function paymentTerms(Invoice $invoice, int $netDays): PaymentTerms {
        if ($invoice->hasSkonto()) {
            $skontoPercent = $invoice->skonto_percent !== null ? (float) $invoice->skonto_percent->getNumericValue() : 0.0;

            return new PaymentTerms(
                note: sprintf(
                    '#SKONTO#TAGE=%d#PROZENT=%s#',
                    (int) $invoice->skonto_days,
                    NumberHelper::toUSFormat($skontoPercent, 2),
                ),
                netPaymentDays: $netDays,
                discountPercent: $skontoPercent,
                discountDays: (int) $invoice->skonto_days,
            );
        }

        return new PaymentTerms(
            note: (string) __('invoicing.einvoice.payment_terms', ['days' => $netDays]),
            netPaymentDays: $netDays,
        );
    }
}
