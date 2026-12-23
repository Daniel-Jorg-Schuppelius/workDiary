<?php
/*
 * Created on   : Fri May 22 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : TenantTraitCoverageTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace Tests\Unit\Architecture;

use App\Models\Audit\OrganizationAuditLog;
use App\Models\Classification\Classification;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Diary\OpenIssueEvent;
use App\Models\Integration\ImportRunError;
use App\Models\Platform\{BackupHeartbeat, GeocodeCache, HelpTopic, HelpView, LicenseFlagOverride, Organization, PluginError, PluginState, User, UserBookmark, UserDashboardWidget, UserFilterPreset, UserGroup};
use App\Models\Procedure\{ProcedureBackupProof, ProcedureRunEvent, ProcedureStepDef, ProcedureStepRun, ProcedureTemplateVersion};
use App\Models\Protocol\{ProtocolEvent, ProtocolItem, ProtocolItemPhoto, ProtocolSignature, ProtocolSignatureToken};
use App\Models\Time\{MonthClosureEvent, TimeCorrectionItem, TimeExportEvent, TimeExportLine};
use App\Models\Travel\PerDiemRate;
use Illuminate\Database\Eloquent\Model;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Architektur-Gate für Mandantenfähigkeit (MVP-001 / Issue #1):
 * Jede Eloquent-Model-Klasse unter app/Models/ muss
 *   - entweder den Trait App\Models\Concerns\BelongsToOrganization nutzen,
 *   - oder explizit in der Allow-List unten geführt sein.
 *
 * Hintergrund: ../WorkDiary-Architecture/security/tenant-audit-2026.md
 *
 * Schlägt dieser Test bei einem neuen Modell fehl, ist das ein Hinweis,
 * dass die Mandantengrenze für dieses Modell entschieden werden muss
 * (Trait einbauen oder bewusst in die Allow-List eintragen — letzteres
 * mit Audit-Eintrag begründen).
 */
class TenantTraitCoverageTest extends TestCase {
    /**
     * Modelle, die bewusst KEIN BelongsToOrganization-Trait nutzen.
     * Erweiterungen brauchen einen Audit-Eintrag in
     * ../WorkDiary-Architecture/security/tenant-modell-inventar.md (Abschnitt „Allow-List").
     *
     * @var array<int, class-string>
     */
    private const array ALLOW_LIST = [
        Organization::class,
        User::class,
        UserGroup::class,
        OrganizationAuditLog::class,
        PerDiemRate::class,
        // Feature 070 (D9): globale Fristen-Defaults (org NULL) + Org-Overrides,
        // Auflösung filtert explizit (analog PerDiemRate).
        \App\Models\Crisis\CrisisDeadlineTemplate::class,
        // Feature 071 (D8/P3): globale Faktor-Sets/Matrix (org NULL) + Overrides,
        // Auflösung filtert explizit; Faktoren hängen am Set.
        \App\Models\Sustainability\SustainabilityFactorSet::class,
        \App\Models\Sustainability\SustainabilityEmissionFactor::class,
        \App\Models\Sustainability\SustainabilityFrameMapping::class,
        // Phase 23 (P1): globaler Steuerkatalog (org NULL) + Org-Overrides.
        \App\Models\Finance\TaxRule::class,
        // Feature 075 (P1): Prüfprofil-Katalog (org NULL = globale Vorlage,
        // Org-Zeilen überschreiben per Code) + Normen-Referenzmatrix —
        // Auflösung filtert explizit (scopeForOrganization/effectiveProfiles);
        // Anforderungen hängen als Katalog-Kind transitiv am Profil.
        \App\Models\AssetCompliance\AssetComplianceProfile::class,
        // Feature 117 (MVP-606): Nachweistyp-Katalog nach demselben Muster —
        // `organization_id NULL` ist die installationsweite Vorlage, Org-Zeilen
        // ergänzen sie. Ein globaler Scope würde den Katalog ausblenden; die
        // Abfragen im SupplierCredentialService filtern ausdrücklich
        // (whereNull OR organization_id).
        \App\Models\Supplier\SupplierCredentialType::class,
        \App\Models\AssetCompliance\AssetComplianceRequirement::class,
        \App\Models\AssetCompliance\AssetComplianceNormReference::class,
        GeocodeCache::class,
        OpenIssueEvent::class,
        ProtocolItem::class,
        ProtocolSignature::class,
        ProtocolEvent::class,
        ProtocolSignatureToken::class,
        ProtocolItemPhoto::class,
        ProcedureTemplateVersion::class,
        ProcedureStepDef::class,
        ProcedureStepRun::class,
        ProcedureRunEvent::class,
        ProcedureBackupProof::class,
        Classification::class,
        // Entsorgungsakte (Feature 100): Kind-Entitäten der mandantengebundenen
        // DisposalJob — Mandantengrenze transitiv über disposal_job_id
        // (Muster ProtocolItem/ProtocolEvent). Siehe Allow-List im Audit-Doc.
        \App\Models\Disposal\DisposalItem::class,
        \App\Models\Disposal\DataMediaTreatment::class,
        \App\Models\Disposal\DisposalHandover::class,
        \App\Models\Disposal\DisposalJobEvent::class,
        // Child-Entitäten von mandantengebundenen Aggregaten — Mandantengrenze
        // wird transitiv über das Parent-Modell (TimeExport, TimeCorrection,
        // MonthClosure, ImportRun) durchgesetzt; eigene organization_id wäre redundant.
        TimeExportLine::class,
        TimeExportEvent::class,
        TimeCorrectionItem::class,
        MonthClosureEvent::class,
        // Journal des Schadensfalls (MVP-919): Mandantengrenze über damage_case_id.
        \App\Models\Damage\DamageCaseEvent::class,
        ImportRunError::class,
        // Rollplan-Slot (MVP-522): Kind der mandantengebundenen ShiftRotation —
        // Mandantengrenze transitiv über shift_rotation_id (cascade).
        \App\Models\Schedule\ShiftRotationEntry::class,
        // Zeitkonto-Regel (MVP-526): Kind des mandantengebundenen TimeAccount —
        // Mandantengrenze transitiv über time_account_id (cascade).
        \App\Models\Time\TimeAccountRule::class,
        // SSO-Kontoverknüpfung (Feature 057, MVP-120/121): Kind der mandanten-
        // gebundenen SsoConnection — Mandantengrenze transitiv über
        // sso_connection_id (alle Zugriffe filtern darüber); zusätzlich prüft
        // SsoLoginService die Org des Users gegen die Org der Verbindung.
        \App\Models\Auth\SsoIdentity::class,
        // SSO-Login-Discovery (Feature 057-Ausbau): Domain→Organisation wird im
        // Gast-Kontext (unauthentifiziert, vor Org-Kontext) aufgelöst — ein
        // Org-Global-Scope würde den Login brechen. Domain ist global unique;
        // die Admin-CRUD in SsoAdminController filtert explizit auf
        // organization_id.
        \App\Models\Platform\OrganizationSsoDomain::class,
        // Globale Hilfe-Inhalte (HelpTopic) und anonyme Hilfe-Telemetrie (HelpView,
        // nullable organization_id) gehören bewusst nicht zur Mandantengrenze.
        HelpTopic::class,
        HelpView::class,
        // Persönliche User-Daten (Lesezeichen, Dashboard-Widget-Konfiguration) sind
        // bereits über user_id an den User gebunden und damit transitiv
        // mandantenfähig — kein eigenes organization_id-Feld nötig.
        UserBookmark::class,
        UserDashboardWidget::class,
        UserFilterPreset::class,
        // Qualifikations-Zuordnung je User (Pivot user_qualifications, Feature
        // 013): transitiv mandantenfähig über user_id → users.organization_id,
        // analog UserBookmark — kein eigenes organization_id-Feld nötig.
        \App\Models\Hr\UserQualification::class,
        // Katalogstamm (Feature 109, MVP-637): DIN-276-Kostengruppen und
        // StLB-Leistungsbereiche werden AUSGELIEFERT (organization_id NULL) und
        // können je Org ergänzt werden. Ein Org-Global-Scope würde genau die
        // ausgelieferten Kataloge wegfiltern; die Sichtbarkeit läuft deshalb
        // explizit über CatalogRegistry::scopeVisibleFor(). Einträge und
        // Ausgaben-Zuordnungen hängen transitiv am Stamm.
        \App\Models\Catalog\CatalogRegistry::class,
        \App\Models\Catalog\CatalogEntry::class,
        \App\Models\Catalog\CatalogCodeMapping::class,
        // Baukostenkatalog-Element (Feature 109, MVP-645): Kind des mandanten-
        // gebundenen CostElementCatalog - Mandantengrenze transitiv über
        // cost_element_catalog_id (cascade).
        \App\Models\Costing\CostElement::class,
        // Kostenermittlungs-Position (Feature 109, MVP-646): Kind der mandanten-
        // gebundenen CostEstimate - transitiv über cost_estimate_id (cascade).
        \App\Models\Costing\CostEstimateItem::class,
        // Bekanntmachung des Bundes (Feature 108, MVP-629): eine öffentliche
        // Ausschreibung interessiert MEHRERE Mandanten und wird deshalb einmal
        // gehalten; wen sie betrifft, steht in TenderNoticeMatch (org-gebunden).
        \App\Models\Tenders\TenderNotice::class,
        // System-weiter Backup-Heartbeat (MVP-046 §5): externer Backup-Job postet
        // ohne Tenant-Kontext, gehört bewusst nicht zur Mandantengrenze.
        BackupHeartbeat::class,
        // Verschlüsselte Cloud-Backupziele (Feature 017 Phase 32, MVP-361):
        // Backups sichern die GESAMTE Installation — Verbindungen, Generationen
        // und Teile sind bewusst systemweit (Verwaltung nur Plattform-Admin,
        // Policies hart auf isGlobalAdmin, keine Org-Sicht).
        \App\Models\Backup\BackupTargetConnection::class,
        \App\Models\Backup\BackupGeneration::class,
        \App\Models\Backup\BackupGenerationPart::class,
        // Todoist-Webhook-Dedup (Feature 055, MVP-115): die Zeile entsteht VOR
        // der Org-Zuordnung (Signaturprüfung → erst danach Mapping über
        // todoist_user_id); nullable organization_id, ein Global-Scope würde
        // signierte, aber unzuordenbare Zustellungen ausblenden. Siehe
        // Allow-List im Audit-Doc.
        \App\Plugins\Todoist\Models\TodoistWebhookDelivery::class,
        // Lexoffice-Webhook-Dedup (Audit 2026-08, W1.3): Betriebsprotokoll im
        // sessionlosen Webhook-Kontext, angelegt VOR der Verarbeitung
        // (persist-before-process). Die Organisation steckt im URL-Token und
        // wird beim Anlegen mitgeschrieben; ein Global-Scope brächte hier
        // nichts, würde aber die Dedup-Abfrage vom Request-Kontext abhängig
        // machen. Mandantentrennung ist über den Token-Vergleich abgesichert
        // (WebhookTenantTest).
        \App\Plugins\Lexoffice\Models\LexofficeWebhookDelivery::class,
        // Calendly-Webhook-Dedup (Feature 095): analog TodoistWebhookDelivery ein
        // Betriebsprotokoll, das VOR der Org-Zuordnung entsteht (Token→Org+
        // signing_key, dann Signaturprüfung); nullable organization_id, kein
        // Global-Scope. Siehe Allow-List im Audit-Doc.
        \App\Plugins\Calendly\Models\CalendlyWebhookDelivery::class,
        // Etsy-Webhook-Dedup (Feature 101, MVP-496): analog Todoist/Calendly ein
        // Betriebsprotokoll, das VOR der Org-Zuordnung entsteht (webhook_token→
        // Connection, dann Svix-Signaturprüfung); nullable organization_id,
        // kein Global-Scope. Siehe Allow-List im Audit-Doc.
        \App\Plugins\Etsy\Models\EtsyWebhookDelivery::class,
        // Zeiterfassungs-Webhook-Dedup (Feature 124, MVP-613): analog
        // Todoist/Calendly ein Betriebsprotokoll, das VOR der Org-Zuordnung
        // entsteht (Workspace→Org, dann Signaturprüfung); nullable
        // organization_id, kein Global-Scope. Eine Tabelle für Toggl UND
        // Clockify, unterschieden über `plugin_id`. Siehe Allow-List im Audit-Doc.
        \App\Models\Integration\TimeTrackingWebhookDelivery::class,
        // Restore-Test-Register (Feature 017): plattformweites Protokoll der
        // Wiederherstellungs-Tests — analog BackupHeartbeat findet der
        // Restore-Vorgang ohne Tenant-Kontext statt. Siehe Allow-List im Audit-Doc.
        \App\Models\Platform\RestoreTest::class,
        // Plugin-Lifecycle (Installation/Schema/Health) und Plugin-Fehlerinbox sind
        // systemweit (instance-wide) — Plugins werden global installiert, per-Mandanten-
        // Aktivierung erfolgt über PluginSetting. PluginState/PluginError dienen Admin-
        // Inbox & Auto-Disable und gehören bewusst nicht zur Mandantengrenze.
        PluginState::class,
        PluginError::class,
        // Lizenz-Flag-Overrides (MVP-047 Option A): nullable organization_id —
        // ein Eintrag ohne organization_id deaktiviert den Flag plattformweit.
        // Eine globale Scope-Bindung via BelongsToOrganization würde genau
        // diese Plattform-Einträge ausblenden.
        LicenseFlagOverride::class,
        // Eurostat-Mindestlohn-Referenz: länderweite, mandantenübergreifende
        // Vergleichsdaten (kein Org-Bezug). Der org-spezifische Mindestlohn
        // liegt separat in MinimumWage (tenant-scoped).
        \App\Models\Time\MinimumWageReference::class,
        // Basiszinssatz nach § 247 BGB (MVP-879): installationsweite
        // Referenzdaten der Bundesbank, für alle Organisationen gleich.
        \App\Models\Invoicing\BaseInterestRate::class,
        // Verbraucherpreisindex (MVP-952): installationsweite Referenzdaten,
        // Freigabe durch den Plattformbetreiber.
        \App\Models\Contract\PriceIndexValue::class,
        // Nutzungsstände je Mandant (MVP-956): Betreiberdaten über alle
        // Organisationen, gelesen nur auf Plattformseiten.
        \App\Models\Platform\TenantUsageSnapshot::class,
        // Chat: Child-Entitäten von Message/Poll — Mandantengrenze wird transitiv
        // über das tenant-gebundene Parent (Channel/Message, beide mit
        // BelongsToOrganization) durchgesetzt; eigene organization_id wäre redundant.
        \App\Models\Chat\MessageReaction::class,
        \App\Models\Chat\Poll::class,
        \App\Models\Chat\PollOption::class,
        \App\Models\Chat\PollVote::class,
        \App\Models\Chat\Reminder::class,
        \App\Models\Chat\ScheduledMessage::class,
        // Beteiligte einer Kommunikationsnotiz (MVP-012) — Mandantengrenze
        // transitiv über die tenant-gebundene CommunicationNote (eigene
        // organization_id wäre redundant). Siehe Allow-List im Audit-Doc.
        \App\Models\Communication\CommunicationNoteParticipant::class,
        // Datei-Version eines Dokuments (MVP-031) — append-only Kind-Tabelle,
        // Mandantengrenze transitiv über das tenant-gebundene Document
        // (documents.organization_id). Siehe Allow-List im Audit-Doc.
        \App\Models\Document\DocumentVersion::class,
        // Ausgelesener Dateitext einer Version (MVP-819) — abgeleitetes
        // Material für den Tätigkeitsindex, Kind der Version und damit
        // transitiv an documents.organization_id gebunden. Siehe Allow-List im
        // Audit-Doc.
        \App\Models\Document\DocumentVersionText::class,
        // Wissensbasis (Feature 011): Feedback ist Kind-Tabelle des
        // tenant-gebundenen KnowledgeArticle — Mandantengrenze transitiv
        // (knowledge_articles.organization_id). Siehe Allow-List im Audit-Doc.
        \App\Models\Knowledge\KnowledgeArticleFeedback::class,
        // Append-only Event-Hash-Ketten (Hinweisgeber-/Datenschutzmodul) —
        // analog OrganizationAuditLog: nullable organization_id BEWUSST ohne
        // FK und ohne Global-Scope, da die Ketten (config('audit.chains'))
        // via `audit:verify` scope-frei über alle Zeilen verifizierbar sein
        // müssen und Einträge die Löschung von Fall/Org überdauern
        // (organization_id geht in den Hash ein, ein Cascade würde die
        // Kette zerreißen). Siehe Allow-List im Audit-Doc.
        \App\Models\Whistleblowing\CaseEvent::class,
        \App\Models\Privacy\RequestEvent::class,
        \App\Models\Privacy\IncidentEvent::class,
        // Tombstone-Ledger des Hinweisgebermoduls: Minimalnachweis OHNE
        // Meldeinhalte, überlebt die Fall-Löschung (nullable organization_id
        // ohne FK) und wird beim Backup-Restore wieder angewandt, um nach
        // dem Backup gelöschte Fälle erneut zu sperren — ein Global-Scope
        // würde genau diese Restore-/Nachweis-Funktion aushebeln.
        \App\Models\Whistleblowing\CaseTombstone::class,
        // Downgrade-/Karenz-Ledger des Lizenz-Layers (plan_module_grace):
        // hat organization_id (FK + Unique je Org+Modul), wird aber in
        // Command-/Gate-Kontexten (plans:purge, PlanModuleService) ohne
        // Tenant-Kontext orgübergreifend gelesen und immer explizit nach
        // organization_id gefiltert — bewusst ohne Global-Scope.
        \App\Models\Platform\PlanModuleGrace::class,
        // Zweiter Faktor eines Users (TOTP/E-Mail/WebAuthn): über user_id
        // (FK cascade) an den User gebunden und damit transitiv
        // mandantenfähig — analog UserBookmark; Zugriff ausschließlich über
        // $user->twoFactorCredentials() bzw. mit explizitem Ownership-Check.
        \App\Models\Auth\TwoFactorCredential::class,
        // Quellnachweis-Positionen eines Übergabenachweises (Feature 045):
        // Kind-Tabelle des tenant-gebundenen BillingTransfer — Mandantengrenze
        // transitiv über billing_transfers.organization_id (analog
        // TimeExportLine); Zugriff ausschließlich über den BillingTransfer.
        \App\Models\Finance\BillingTransferItem::class,
        // Append-only Event-Hash-Kette der Finanzschnittstelle (Feature 045) —
        // analog Whistleblowing\CaseEvent: nullable organization_id BEWUSST
        // ohne FK und ohne Global-Scope, da die Kette (config('audit.chains'))
        // via `audit:verify` scope-frei über alle Zeilen verifizierbar sein
        // muss und Einträge die Löschung von Transfer/Org überdauern.
        \App\Models\Finance\BillingTransferEvent::class,
        // Append-only Event-Hash-Kette des Zahlungsabgleichs (Feature 045,
        // Priorität 3) — analog BillingTransferEvent/Whistleblowing\CaseEvent:
        // nullable organization_id BEWUSST ohne FK und ohne Global-Scope, da die
        // Kette (config('audit.chains')) via `audit:verify` scope-frei über alle
        // Zeilen verifizierbar sein muss und Einträge die Löschung von
        // Umsatz/Org überdauern; payload bewusst ohne PII.
        \App\Models\Finance\PaymentReconciliationEvent::class,
        // Append-only Event-Hash-Kette des Buchhaltungswechsels (MVP-653) —
        // analog BillingTransferEvent: nullable organization_id BEWUSST ohne
        // FK und ohne Global-Scope, da die Kette (config('audit.chains')) via
        // `audit:verify` scope-frei verifizierbar sein muss und der Nachweis
        // des Wechsels die Löschung von Lauf/Organisation überdauert.
        \App\Models\Migration\AccountingMigrationEvent::class,
        // Nachweiskette des lokalen Buchungskerns (Feature 125, MVP-672):
        // nullable organization_id BEWUSST ohne FK und ohne Global-Scope —
        // dieselbe Begründung wie bei den übrigen `config('audit.chains')`-
        // Ketten: `audit:verify` muss sie scope-frei über alle Zeilen prüfen
        // können, und der Nachweis überdauert Buchung wie Organisation.
        \App\Models\Accounting\AccountingEvent::class,
        // Quellnachweis je Buchungssatz eines DATEV-Buchungsstapels (Feature 045,
        // Priorität 2): Kind-Tabelle des tenant-gebundenen DatevBookingBatch —
        // Mandantengrenze transitiv über datev_booking_batches.organization_id
        // (analog BillingTransferItem); Zugriff ausschließlich über den Batch.
        \App\Models\Finance\DatevBookingSource::class,
        // Append-only Event-Hash-Kette des DATEV-Buchungsexports (Feature 045,
        // Priorität 2) — analog BillingTransferEvent/PaymentReconciliationEvent:
        // nullable organization_id BEWUSST ohne FK und ohne Global-Scope, da die
        // Kette (config('audit.chains')) via `audit:verify` scope-frei über alle
        // Zeilen verifizierbar sein muss und Einträge die Löschung von
        // Batch/Org überdauern; payload bewusst ohne PII.
        \App\Models\Finance\DatevBookingEvent::class,
        // Prüfer-Download-Tokens der ISMS-Auditpakete (Feature 046, Inkrement E):
        // Kind-Tabelle des tenant-gebundenen IsmsAuditPackage — Mandantengrenze
        // transitiv über isms_audit_packages.organization_id (analog
        // ProtocolSignatureToken); der öffentliche Prüfer-Download (ohne Login,
        // ohne Org-Session) löst den Token über den SHA-256-Hash auf, ein
        // Global-Scope würde genau diesen Zugriff aushebeln. Interne Aktionen
        // (Widerruf) autorisieren immer über die org-gescopte Paket-Query.
        // Siehe Allow-List im Audit-Doc.
        \App\Models\Isms\IsmsAuditPackageToken::class,
        // Append-only Nachweis externer Aktionen (Feature 033): Kind-Tabelle
        // des tenant-gebundenen ExternalParticipant — Mandantengrenze transitiv
        // über external_participants.organization_id (analog TimeExportLine).
        // Akteur ist der externe Beteiligte (kein interner User), Zugriff
        // ausschließlich über die ExternalParticipant-Relation. Siehe
        // Allow-List im Audit-Doc.
        \App\Models\Communication\ExternalParticipantEvent::class,
        // Artikelstamm (MVP-060): Optionsdefinitionen/-werte und alternative
        // Einheiten sind Kind-Tabellen des tenant-gebundenen Article —
        // Mandantengrenze transitiv über articles.organization_id
        // (ArticleOptionValue über Definition → Article; der VariantResolver
        // validiert Optionswerte zusätzlich gegen article_id). Siehe
        // Allow-List im Audit-Doc.
        \App\Models\Article\ArticleOptionDefinition::class,
        \App\Models\Article\ArticleOptionValue::class,
        \App\Models\Article\ArticleUnit::class,
        // Varianten-Stücklisten-Abweichung (MVP-061): Kind-Tabelle des
        // tenant-gebundenen ArticleVariant — Mandantengrenze transitiv über
        // article_variants.organization_id; Auflösung ausschließlich im
        // BomResolver gegen die übergebene Variante.
        \App\Models\Article\ArticleVariantBomOverride::class,
        // Zähl-Zeile einer Inventur (MVP-068/E6): Kind-Tabelle des
        // tenant-gebundenen StockCount — Mandantengrenze transitiv über
        // stock_counts.organization_id (analog TimeExportLine); Zugriff
        // ausschließlich über $count->lines() bzw. den StocktakeService.
        \App\Models\Inventory\StockCountLine::class,
        // Lieferanten-Katalogpreise und Staffelpreise (E4/Beschaffung):
        // Kind-Tabellen des tenant-gebundenen SupplierCatalogItem —
        // Mandantengrenze transitiv über supplier_catalog_items.organization_id;
        // gelesen/geschrieben nur in Kombination mit dem Katalog-Item.
        \App\Models\Supplier\SupplierCatalogItemPrice::class,
        \App\Models\Supplier\SupplierCatalogItemPriceTier::class,
        // Fertigung (MVP-061/062): Material-Snapshot und Rückmeldungen sind
        // Kind-Tabellen des tenant-gebundenen ManufacturingOrder —
        // Mandantengrenze transitiv über manufacturing_orders.organization_id;
        // Zugriff ausschließlich über den Auftrag bzw. dessen Services.
        \App\Models\Manufacturing\ManufacturingOrderMaterial::class,
        \App\Models\Manufacturing\ManufacturingOrderReport::class,
        // Stücklisten-Positionen und Parameter-Definitionen je Vorlagen-Version
        // (MVP-061): Kind-Tabellen der ProcedureTemplateVersion —
        // Mandantengrenze transitiv über Version → Vorlage →
        // procedure_templates.organization_id (analog ProcedureStepDef);
        // Queries filtern immer auf die Eltern-Version.
        \App\Models\Procedure\ProcedureMaterialRequirement::class,
        \App\Models\Procedure\ProcedureParameterDefinition::class,
        // Preis-Snapshot einer LV-Position (Feature 049/GAEB): append-only
        // Kind-Tabelle des tenant-gebundenen BoqItem — Mandantengrenze
        // transitiv über boq_items.organization_id; wird nur beim
        // Import/Reimport über das Item geschrieben.
        \App\Models\Gaeb\BoqItemPriceSnapshot::class,
        // Installationsweite Betriebs-/Systemdaten (Feature 067 + 041,
        // MVP-053–058/173–181): KEIN Mandantenbezug — Settings-Registry-
        // Overrides, Scheduler-Registry (Overrides/Läufe/Zustand),
        // Update-Erkennung und OSV-Sicherheitshinweise gelten je
        // Installation; Zugriff nur über Betreiber-Permissions
        // (platform.*), nie über fachliche Mandanten-Views.
        \App\Models\Platform\SystemSetting::class,
        \App\Models\Platform\ScheduledJobOverride::class,
        \App\Models\Platform\ScheduledJobRun::class,
        \App\Models\Platform\ScheduledJobState::class,
        \App\Models\Platform\ComponentUpdate::class,
        \App\Models\Auth\SecurityAdvisory::class,
        // Betriebsaufgaben + Wartungsfenster (MVP-055/058): haben
        // organization_id (installationsweite Zeilen hängen an der
        // Betreiber-Org, is_system-Flag), aber BEWUSST ohne Global-Scope —
        // Scanner/Watchdog laufen ohne Tenant-Kontext und die Controller
        // filtern explizit auf die aktuelle Organisation (Cross-Org → 404,
        // getestet in OperationsTaskCenterTest/MaintenanceWindowTest).
        \App\Models\Project\OperationsTask::class,
        \App\Models\Asset\MaintenanceWindow::class,
        // Quelltext-Integritätsprüfungen (Feature 095) und Sicherheitsereignisse
        // (Feature 096): installationsweite Nachweise ohne Mandantenbezug — die
        // Baseline und die Angriffserkennung gelten je Installation, Zugriff nur
        // über Plattform-Admin (isGlobalAdmin), nie über fachliche Mandanten-Views.
        \App\Models\Platform\IntegrityCheck::class,
        \App\Models\Auth\SecurityEvent::class,
        // Überwachungszugänge zum Diagnose-JSON (MVP-1618): installationsweit wie
        // die Diagnose selbst; verwaltet nur vom Plattformbetrieb, der Token gibt
        // keine Mandantendaten frei (nur Zähler ohne Namen und Adressen).
        \App\Models\Diagnostics\MonitoringToken::class,
        // Temporäre IP-Sperren (MVP-450): gelten für die ganze Installation.
        \App\Models\Auth\SecurityIpBan::class,
        // Bekannte Anmelde-Geräte (Feature 096): über user_id (FK cascade) an den
        // User gebunden und damit transitiv mandantenfähig — analog UserBookmark;
        // Zugriff ausschließlich über den eigenen User beim Login.
        \App\Models\Auth\UserKnownDevice::class,
        // Feature 149 (LTI 1.3): Signaturschlüssel und verbrauchte Nonces gehören
        // der Instanz — Aussteller ist die Anwendung, nicht die Organisation.
        \App\Models\Learning\LearningLtiKey::class,
        \App\Models\Learning\LearningLtiNonce::class,
        // MVP-1065: OAuth des MCP-Servers — Clients sind installationsweit
        // (dynamische Registrierung), Codes und Refresh-Token hängen am Nutzer;
        // das ausgegebene Sanctum-Token trägt die Organisation über den Nutzer.
        \App\Models\Mcp\McpOAuthClient::class,
        \App\Models\Mcp\McpOAuthCode::class,
        \App\Models\Mcp\McpOAuthRefreshToken::class,
        // MVP-124: Journal des EBICS-Zugangs — Mandant über `ebics_connections`.
        \App\Models\Finance\EbicsConnectionEvent::class,
        // MVP-1074: Journal des Kundeneingangs — Mandant über `customer_intakes`.
        \App\Models\Customer\CustomerIntakeEvent::class,
        // Feature 197: Journal der Kundenfrist — Mandant über `customer_deadlines`.
        \App\Models\Customer\CustomerDeadlineEvent::class,
        // Phase 206: Fragen und Übergabe — Journal der Frage, Mandant über `work_questions` (MVP-2057).
        \App\Models\WorkQueue\WorkQuestionEvent::class,
        // Phase 206: Mail-Ablage — Journal der Ablage, Mandant über `mail_filings` (MVP-2061).
        \App\Models\Communication\MailFilingEvent::class,
    ];

    public function test_every_model_uses_tenant_trait_or_is_allow_listed(): void {
        $appDir = realpath(__DIR__ . '/../../../app');
        $this->assertNotFalse($appDir, 'app darf nicht fehlen');
        $files = [];
        foreach ([$appDir . '/Models', ...(glob($appDir . '/Plugins/*/Models', GLOB_ONLYDIR) ?: [])] as $modelsDir) {
            $files = [...$files, ...iterator_to_array($this->iterateModelFiles($modelsDir), false)];
        }

        $offenders = [];

        foreach ($files as $file) {
            $class = $this->classFromFile($file, $appDir);
            if ($class === null) {
                continue;
            }

            if (! class_exists($class)) {
                continue;
            }

            $reflection = new ReflectionClass($class);

            // Abstrakte Klassen, Interfaces, Traits überspringen.
            if ($reflection->isAbstract() || $reflection->isInterface() || $reflection->isTrait()) {
                continue;
            }

            // Legacy-Modelle sind über separate DB-Connection isoliert
            // und Teil des Legacy-Schutzkonzepts (siehe Audit-Doku).
            if (str_starts_with($reflection->getNamespaceName(), 'App\\Models\\Legacy')) {
                continue;
            }

            // Nur Klassen prüfen, die tatsächlich auf Eloquent\Model basieren.
            if (! $reflection->isSubclassOf(Model::class) && $reflection->getName() !== Model::class) {
                // User extends Authenticatable extends Model — daher trotzdem prüfen.
                if (! $this->isAuthenticatableModel($reflection)) {
                    continue;
                }
            }

            if (in_array($class, self::ALLOW_LIST, true)) {
                continue;
            }

            if (! $this->usesTraitRecursive($reflection, BelongsToOrganization::class)) {
                $offenders[] = $class;
            }
        }

        $this->assertSame(
            [],
            $offenders,
            'Folgende Modelle nutzen weder BelongsToOrganization noch sind sie in der Allow-List '
                . "(siehe ../WorkDiary-Architecture/security/tenant-modell-inventar.md):\n - " . implode("\n - ", $offenders),
        );
    }

    /**
     * @return iterable<string>
     */
    private function iterateModelFiles(string $modelsDir): iterable {
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($modelsDir, \FilesystemIterator::SKIP_DOTS),
        );

        foreach ($iterator as $fileInfo) {
            /** @var \SplFileInfo $fileInfo */
            if (! $fileInfo->isFile()) {
                continue;
            }
            if ($fileInfo->getExtension() !== 'php') {
                continue;
            }

            $path = (string) $fileInfo->getRealPath();
            // Concerns/, Scopes/, Contracts/ enthalten keine Models.
            if (preg_match('#/Models/(Concerns|Scopes|Contracts)/#', $path) === 1) {
                continue;
            }
            yield $path;
        }
    }

    private function classFromFile(string $file, string $appDir): ?string {
        $relative = ltrim(str_replace($appDir, '', $file), DIRECTORY_SEPARATOR);
        $withoutExt = preg_replace('/\.php$/', '', $relative);
        if ($withoutExt === null) {
            return null;
        }
        $class = 'App\\' . str_replace(DIRECTORY_SEPARATOR, '\\', $withoutExt);

        return $class;
    }

    private function isAuthenticatableModel(ReflectionClass $reflection): bool {
        $parent = $reflection->getParentClass();
        while ($parent !== false) {
            if ($parent->getName() === Model::class) {
                return true;
            }
            $parent = $parent->getParentClass();
        }

        return false;
    }

    /**
     * @param  class-string  $traitFqcn
     */
    private function usesTraitRecursive(ReflectionClass $reflection, string $traitFqcn): bool {
        $current = $reflection;
        while ($current !== false) {
            if (in_array($traitFqcn, $this->collectTraitsRecursive($current), true)) {
                return true;
            }
            $current = $current->getParentClass();
        }

        return false;
    }

    /**
     * @return array<int, class-string>
     */
    private function collectTraitsRecursive(ReflectionClass $reflection): array {
        $traits = $reflection->getTraitNames();
        foreach ($reflection->getTraits() as $trait) {
            $traits = array_merge($traits, $this->collectTraitsRecursive($trait));
        }

        return array_values(array_unique($traits));
    }
}
