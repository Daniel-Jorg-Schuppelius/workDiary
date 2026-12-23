<?php
/*
 * Created on   : Mon Aug 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PdfGeneratorInventory.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\DocumentDesign;

use App\Enums\DocumentDesign\RenderDocumentKind;

/**
 * Zentrales Inventar aller serverseitigen PDF-Generatoren (Issue #83):
 * Jede Aufrufstelle der Render-Pipeline ist hier mit ihren registrierten
 * Dokumentarten erfasst; direkte PDF-Writer-Aufrufe außerhalb der Pipeline
 * sind ausdrücklich begründete Ausnahmen. Der Architekturtest
 * {@see \Tests\Unit\Architecture\PdfGeneratorRegistryRuleTest} gleicht dieses
 * Inventar gegen den Code ab — ein neuer PDF-Generator kann die Registrierung
 * damit nicht unbemerkt umgehen.
 *
 * Die Dokumentart-Metadaten (Familie, Seitenformat, Pflichtblöcke,
 * Design-Fähigkeit) trägt {@see RenderDocumentKind} selbst.
 */
final class PdfGeneratorInventory {
    /**
     * Generatoren auf der Design-Pipeline (`DocumentDesignRenderer::renderPdf`):
     * Datei (repo-relativ) → dort registrierte Dokumentarten.
     *
     * @var array<string, array<int, string>>
     */
    public const array GENERATORS = [
        // Vertrieb/Fakturierung
        'app/Services/Invoicing/InvoicePdfRenderer.php' => ['invoice', 'credit_note', 'proforma_invoice'],
        'app/Services/Invoicing/QuotePdfRenderer.php' => ['quote'],
        'app/Services/Invoicing/OrderConfirmationPdfRenderer.php' => ['order_confirmation'],
        'app/Services/Invoicing/DunningPdfRenderer.php' => ['dunning'],
        // Leistungsnachweis zur Rechnung (Feature 196, MVP-1485): eingebettet als Unterlage der E-Rechnung.
        'app/Services/Invoicing/ActivityReportPdfRenderer.php' => ['activity_report'],
        // Kundenvereinbarungen (Feature 157, MVP-822): Abschlussnachweis der unterzeichneten Fassung.
        'app/Services/Contract/SigningCertificatePdfRenderer.php' => ['signing_certificate'],
        // Einkauf/Logistik
        'app/Services/Procurement/PurchaseOrderPdfRenderer.php' => ['purchase_order'],
        'app/Services/Billing/DeliveryNotePdfRenderer.php' => ['delivery_note'],
        // Handels-/Proformarechnung für Sendungen außerhalb der EU (MVP-1007).
        'app/Services/Shipping/CustomsInvoicePdfRenderer.php' => ['delivery_note'],
        // Kommissionierliste (Feature 048, MVP-706): interner Arbeitsbeleg.
        'app/Services/Inventory/PickListPdfRenderer.php' => ['report'],
        // Meldebogen eines Rückrufs (MVP-945).
        'app/Services/Inventory/RecallAuthorityReportPdfRenderer.php' => ['report'],
        // EFB-Preisblätter 221/223 eines LV (MVP-1056).
        'app/Services/Gaeb/EfbPriceSheetPdfRenderer.php' => ['report'],
        // BCM-Auswertung (MVP-944).
        'app/Http/Controllers/Crisis/CrisisBcmReportController.php' => ['report'],
        // Leistung/Nachweis
        'app/Services/Protocol/ProtocolPdfRenderer.php' => ['protocol'],
        'app/Services/Takeoff/TakeoffPdfRenderer.php' => ['protocol'],
        'app/Services/Finance/Ebics/EbicsLetterPdfRenderer.php' => ['report'],
        // Begleitbericht zum DATEV-Stapel (MVP-1278).
        'app/Services/Finance/DatevBatchReportPdfRenderer.php' => ['report'],
        'app/Services/Disposal/DisposalRecordPdfRenderer.php' => ['protocol'],
        'app/Services/Safety/SafetyEvidencePdfRenderer.php' => ['protocol'],
        'app/Services/Manufacturing/ManufacturingRecordPdfRenderer.php' => ['manufacturing_record'],
        // VOB/B-Schreiben (Feature 062, MVP-728): der Renderer bedient beide
        // Arten, die Belegart kommt aus dem Schreiben selbst.
        'app/Services/Construction/ConstructionNoticePdfRenderer.php' => ['construction_obstruction_notice', 'construction_concern_notice'],
        // Lernplattform (Feature 149): Teilnahmenachweis und Nachweismappe.
        'app/Services/Learning/LearningCertificatePdfRenderer.php' => ['certificate'],
        // Zeugnis aus dem Notenbuch (MVP-790) — dieselbe Dokumentart wie das Zertifikat.
        'app/Services/Learning/LearningReportCardPdfRenderer.php' => ['certificate'],
        'app/Services/Learning/LearningDossierPdfRenderer.php' => ['report'],
        'app/Services/Learning/LearningAttendanceListPdfRenderer.php' => ['report'],
        'app/Services/Learning/LearningConfigurationPdfRenderer.php' => ['report'],
        'app/Services/Invoicing/SelfBillingPdfRenderer.php' => ['credit_note'],
        // Vereinsverwaltung (Feature 159, MVP-847): Graduierungsbescheinigung — dieselbe Dokumentart wie das Zertifikat.
        'app/Services/Club/ClubGradeCertificatePdfRenderer.php' => ['certificate'],
        // Zuwendungsbestätigung nach amtlichem Muster (MVP-1003): Aussteller muss erkennbar sein.
        'app/Services/Club/ClubDonationReceiptPdfRenderer.php' => ['certificate'],
        // Beitragsmitteilung (MVP-850): eigene Dokumentart, Fallback auf das Rechnungsdesign.
        'app/Services/Club/ClubFeeNoticePdfRenderer.php' => ['fee_notice'],
        'app/Services/Timesheet/PdfRenderer.php' => ['timesheet'],
        'app/Services/Form/FormSubmissionPdfRenderer.php' => ['form'],
        // Aufnahmeakte am Lead im Papierlayout der Formulare (Feature 200, MVP-1644).
        'app/Services/Sales/Intake/LeadIntakePdfRenderer.php' => ['form'],
        'app/Http/Controllers/Reporting/Concerns/RendersReportPdf.php' => ['report'],
        // Wissensseite und Notfallhandbuch mit Fassung und Freigabe (Feature 191, MVP-1668).
        'app/Services/Knowledge/Pages/KnowledgePagePdfRenderer.php' => ['report'],
        // Leitungsbericht für den geplanten Versand (Feature 184); der Download nutzt RendersReportPdf.
        'app/Services/Reporting/ManagementReportPdf.php' => ['report'],
        // Phase 206: Fragen und Übergabe — Übergabezettel einer Vertretung (Feature 202, MVP-2056).
        'app/Services/DocumentDesign/Handover/HandoverSheetPdf.php' => ['report'],
        'app/Http/Controllers/Diary/DiaryCaseFileController.php' => ['case_file'],
        'app/Http/Controllers/Travel/PerDiemTripController.php' => ['report'],
        'app/Http/Controllers/CustomerPortal/DiaryDetailController.php' => ['report'],
        'app/Http/Controllers/CustomerPortal/BillingController.php' => ['report'],
        'app/Http/Controllers/Privacy/IncidentController.php' => ['report'],
        'app/Http/Controllers/Privacy/DpiaController.php' => ['report'],
        // Betroffenen-Auskunft Art. 15 (Feature 129, MVP-693).
        'app/Services/Privacy/SubjectDataExporter.php' => ['report'],
        // GoBD-Verfahrensdokumentation (Feature 134, MVP-699).
        'app/Services/Finance/ProcedureDocumentation/ProcedureDocumentationService.php' => ['report'],
        'app/Http/Controllers/Admin/PrivacyController.php' => ['report'],
        // HOAI-Stufenbericht (Feature 109, MVP-644).
        'app/Http/Controllers/Gaeb/HoaiCostReportController.php' => ['report'],
        // Rundgangsbericht (Feature 089, MVP-665-Folgepunkt).
        'app/Http/Controllers/Patrol/PatrolController.php' => ['report'],
        'app/Http/Controllers/Whistleblowing/WhistleblowingPortalController.php' => ['report'],
        // Spezialformat (deklariert eingeschränkt, siehe RenderDocumentKind::capabilityNote())
        'app/Services/Print/LabelPdfRenderer.php' => ['label'],
    ];

    /**
     * Direkte `createPdfString`-Aufrufe außerhalb von `renderPdf()`:
     * Subsystem-interne Stellen und begründete Ausnahmen.
     *
     * @var array<string, string>
     */
    public const array RAW_WRITER_CALLS = [
        'app/Services/DocumentDesign/DocumentDesignRenderer.php' => 'Die Pipeline selbst.',
        'app/Services/DocumentDesign/SampleDocumentService.php' => 'Editor-Test-/Vorschaudokumente des Subsystems.',
        'app/Services/Invoicing/InvoicePdfRenderer.php' => 'Manuelle compose()-Pipeline: dasselbe HTML speist auch den ZUGFeRD-Pfad.',
        'app/Services/Ideas/IdeaMapExportService.php' => 'Begründete Ausnahme: Mindmap-Gliederungsexport ohne Geschäftsdokument-Charakter (nur Branding-Layout).',
        'app/Services/Demo/DemoSeederService.php' => 'Begründete Ausnahme: synthetischer Demo-Anhang beim Seeding.',
    ];

    /**
     * Registrierte Arten, für die noch kein Generator existiert — sie sind
     * für Design-Varianten und Vorschau bereits wählbar und erben bis dahin
     * über ihre Fallback-Art. Seit MVP-650 leer: Angebot,
     * Auftragsbestätigung und Mahnung haben eigene Generatoren.
     *
     * @var array<int, string>
     */
    public const array PLANNED_KINDS = [];

    /**
     * Alle Arten, die mindestens ein Generator (oder PLANNED_KINDS) trägt —
     * Vollständigkeitsabgleich gegen {@see RenderDocumentKind::cases()}.
     *
     * @return array<int, string>
     */
    public static function coveredKindValues(): array {
        $covered = self::PLANNED_KINDS;
        foreach (self::GENERATORS as $kinds) {
            $covered = array_merge($covered, $kinds);
        }
        sort($covered);

        return array_values(array_unique($covered));
    }
}
