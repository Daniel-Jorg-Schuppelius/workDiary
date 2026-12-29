<?php
/*
 * Created on   : Wed Apr 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : AppServiceProvider.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Providers;

use App\Auth\CustomerUserProvider;
use App\Legacy\LegacyBridge;
use App\Listeners\AuthEventSubscriber;
use App\Models\Access\KeyHandover;
use App\Models\Asset\{Asset, MaintenancePlan, MeterReading, Software};
use App\Models\Attachments\Attachment;
use App\Models\Calendar\{Event, EventCategory};
use App\Models\Classification\{ActivityCategory, Classification, ClassificationRequirement, Tag};
use App\Models\Communication\{Comment, CommunicationNote};
use App\Models\Customer\Customer;
use App\Models\Diary\{DiaryEntry, EmergencyAssignment, OpenIssue};
use App\Models\Facility\{Building, Floor, Room, Site};
use App\Models\Hr\Qualification;
use App\Models\Material\{Material, MaterialUsage};
use App\Models\Numbering\NumberFormat;
use App\Models\Platform\{Organization, User, UserGroup};
use App\Models\Procedure\{ProcedureBackupProof, ProcedureDeviation, ProcedureRun, ProcedureTemplate};
use App\Models\Project\{Milestone, Project, Task};
use App\Models\Protocol\Protocol;
use App\Models\Schedule\{CoverageRequirement, DutyPlan, ScheduledShift, ShiftType};
use App\Models\ServiceTicket\ServiceTicket;
use App\Models\Supplier\Supplier;
use App\Models\Time\{FlexEligibility, MonthClosure, TimeCorrectionRequest, TimeEntry, TimeExport, Timesheet, WorkSchedule};
use App\Models\Travel\{Expense, ExpenseCategory, PerDiemRate, PerDiemTrip, TravelLog};
use App\Observers\{AttachmentObserver, CommentObserver, CustomerObserver, DiaryEntryObserver, EmergencyAssignmentObserver, MaterialUsageObserver, OrganizationObserver, ProjectObserver, ProtocolObserver, TagObserver, TimeEntryObserver, TimesheetObserver, UserObserver};
use App\Policies\Access\KeyHandoverPolicy;
use App\Policies\Asset\{AssetPolicy, MaintenancePlanPolicy, MeterReadingPolicy, SoftwarePolicy};
use App\Policies\Calendar\{EventCategoryPolicy, EventPolicy};
use App\Policies\Classification\{ActivityCategoryPolicy, ClassificationPolicy, ClassificationRequirementPolicy};
use App\Policies\Communication\CommunicationNotePolicy;
use App\Policies\Diary\OpenIssuePolicy;
use App\Policies\Facility\{BuildingPolicy, FloorPolicy, RoomPolicy, SitePolicy};
use App\Policies\Hr\QualificationPolicy;
use App\Policies\Material\{MaterialPolicy, MaterialUsagePolicy};
use App\Policies\Numbering\NumberFormatPolicy;
use App\Policies\Platform\{OrganizationPolicy, UserGroupPolicy};
use App\Policies\Procedure\{ProcedureBackupProofPolicy, ProcedureDeviationPolicy, ProcedureRunPolicy, ProcedureTemplatePolicy};
use App\Policies\Project\{MilestonePolicy, TaskPolicy};
use App\Policies\Protocol\ProtocolPolicy;
use App\Policies\Schedule\{CoverageRequirementPolicy, DutyPlanPolicy, ScheduledShiftPolicy, ShiftTypePolicy};
use App\Policies\ServiceTicket\ServiceTicketPolicy;
use App\Policies\Time\{FlexEligibilityPolicy, MonthClosurePolicy, TimeCorrectionRequestPolicy, TimeEntryPolicy, TimeExportPolicy, TimesheetPolicy, WorkSchedulePolicy};
use App\Policies\Travel\{ExpenseCategoryPolicy, ExpensePolicy, PerDiemRatePolicy, PerDiemTripPolicy, TravelLogPolicy};
use App\Services\Attendance\AttendanceClockService;
use App\Services\Classification\{ClassificationManager, ClassificationResolver};
use App\Services\I18n\JsTranslationProvider;
use App\Services\Install\{EnvWriter, InstallationManager};
use App\Services\Reminders\ReminderService;
use App\Services\Routing\OsrmRouter;
use App\Services\Support\Geo\NominatimGeocoder;
use App\Services\Timesheet\Stopwatch;
use App\Services\UI\{BrandingService, DateRangeContext};
use App\Session\AnonymousStackSessionHandler;
use App\Support\{CarbonFmt, MorphMap, Setting};
use App\Support\Reminders\ReminderItem;
use Carbon\{Carbon as CarbonMutable, CarbonImmutable};
use CommonToolkit\Enums\HashAlgorithm;
use CommonToolkit\Helper\Data\CryptoHelper;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth, Event as EventFacade, Gate, RateLimiter, View};
use Illuminate\Support\Facades\Session;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider {
    public function register(): void {
        // Sprachgruppen nur aus Dateien, die genau so heißen — sonst wird aus __('Chat') auf Windows und macOS die Gruppe chat.php.
        $this->app->extend('translation.loader', static fn (\Illuminate\Translation\FileLoader $loader, $app): \App\Support\Translation\ExactCaseFileLoader => new \App\Support\Translation\ExactCaseFileLoader(
            $app['files'],
            [dirname((string) (new \ReflectionClass(\Illuminate\Translation\FileLoader::class))->getFileName()) . '/lang', $app['path.lang']],
        ));

        // Jede neue Datenbankverbindung läuft über die eigenen Connectors: MariaDB
        // ab 11.6.2 schaltet innodb_snapshot_isolation ein, die App braucht das
        // Warten auf die Sperre (Befund 2026-10-19, siehe MariaDbSnapshotIsolation).
        $this->app->bind('db.connector.mysql', \App\Support\Database\MySqlConnector::class);
        $this->app->bind('db.connector.mariadb', \App\Support\Database\MariaDbConnector::class);
        // Verklemmte Transaktionen warten kurz, bevor Laravel sie wiederholt (MVP-1944).
        \Illuminate\Database\Connection::resolverFor('mysql', static fn ($pdo, string $database, string $prefix, array $config): \App\Support\Database\MySqlConnection => new \App\Support\Database\MySqlConnection($pdo, $database, $prefix, $config));
        \Illuminate\Database\Connection::resolverFor('mariadb', static fn ($pdo, string $database, string $prefix, array $config): \App\Support\Database\MariaDbConnection => new \App\Support\Database\MariaDbConnection($pdo, $database, $prefix, $config));
        $this->app->singleton(\App\Support\Database\DeferredObservers::class);

        // Wortboxen und Seitenbilder (Phase 151): Toolkit im Betrieb, Fälschung in Tests.
        $this->app->bind(\App\Services\Invoicing\Recognition\Contracts\WordBoxSource::class, \App\Services\Invoicing\Recognition\ToolkitWordBoxSource::class);
        $this->app->bind(\App\Services\Invoicing\Recognition\Contracts\PageImageSource::class, \App\Services\Invoicing\Recognition\ToolkitPageImageSource::class);
        // Modulregister (MVP-861): Manifeste unter app/Modules/Manifests, optional
        // gecacht (modules:cache) — Quelle für Routen-Gate, Navigation, Katalog.
        $this->app->singleton(\App\Modules\ModuleRegistry::class, static fn ($app): \App\Modules\ModuleRegistry => new \App\Modules\ModuleRegistry(
            $app->path('Modules/Manifests'),
            $app->bootstrapPath('cache/modules.php'),
        ));

        // Wetterprovider (Feature 062): je Org über Setting `weather.provider`
        // aufgelöst. Org-Kontext muss VOR der Container-Auflösung gebunden sein
        // (vgl. FetchProtocolWeatherJob).
        $this->app->bind(\App\Services\Weather\Contracts\WeatherProvider::class, static function ($app): \App\Services\Weather\Contracts\WeatherProvider {
            return match (Setting::get('weather.provider', 'open-meteo')) {
                'dwd' => new \App\Services\Weather\DwdProvider($app->make(\App\Plugins\Support\PluginHttpFactory::class)->coreClient('weather-dwd', \App\Services\Weather\DwdProvider::BASE)),
                default => new \App\Services\Weather\OpenMeteoProvider($app->make(\App\Plugins\Support\PluginHttpFactory::class)->coreClient('weather-open-meteo', 'https://api.open-meteo.com')),
            };
        });

        // E-Mail-Eingang (Feature 056): IMAP-Transport über webklex/php-imap;
        // Tests binden ein Fake-Gateway. Der Intake-Kern hängt nur am Interface.
        // Transport-Weiche (Feature 102): IMAP bleibt Default, msgraph-Postfächer
        // laufen über die Graph-Mail-Verbindung der Organisation.
        $this->app->singleton(\App\Services\Mail\MailboxGateway::class, \App\Services\Mail\TransportSelectingMailboxGateway::class);
        $this->app->bind(\App\Services\Finance\Ebics\Contracts\EbicsGateway::class, \App\Services\Finance\Ebics\LibraryEbicsGateway::class);

        // Settings-Registry (Feature 067, MVP-173): Definitionen werden je
        // Prozess einmal aus config/settings-registry.php hydriert.
        $this->app->singleton(\App\Settings\SettingsRegistry::class);

        // Ablauf-Scanner (Feature 041, MVP-057): Singleton, damit
        // Konnektor-Probes (extend()) den Scan-Lauf erreichen.
        $this->app->singleton(\App\Services\Operations\Expiry\ExpiryScanner::class);

        // Aufbewahrungs-Registry (Restpunkte 66+67): Fristen je Rechtsraum
        // aus config/retention.php; die Policies liefern die überfälligen
        // Datensätze für den Review-Scan (Vorschläge statt Direktlöschung).
        // Alle Policy-Registrierungen: RetentionRegistrations (B4).
        $this->app->singleton(\App\Services\Retention\RetentionRegistry::class, function (): \App\Services\Retention\RetentionRegistry {
            $registry = new \App\Services\Retention\RetentionRegistry;
            \App\Services\Retention\RetentionRegistrations::register($registry);

            return $registry;
        });

        // Hinweisgeber-Anhang-Scanner: Treiber per Konfiguration (Default: kein
        // Scanner → fail-safe Quarantaene). Tests koennen einen Fake binden.
        // Click-to-Dial (W4.5): HTTP-Adapter als Standard; Tests binden einen
        // Fake, ohne den Service anfassen zu muessen.
        $this->app->bind(\App\Services\Cti\Dial\CtiDialer::class, \App\Services\Cti\Dial\HttpCtiDialer::class);

        $this->app->bind(\App\Services\Security\Scanning\ScanDriver::class, function (): \App\Services\Security\Scanning\ScanDriver {
            return match ((string) config('whistleblowing.scanner', 'none')) {
                'clamav' => new \App\Services\Security\Scanning\ClamAvScanDriver,
                default => new \App\Services\Security\Scanning\NullScanDriver,
            };
        });

        // Web-Installer: EnvWriter/InstallationManager mit Default-Pfaden binden;
        // Tests biegen die Bindings auf temporäre Pfade um.
        $this->app->singleton(EnvWriter::class, static fn(): EnvWriter => EnvWriter::forApp());
        $this->app->singleton(InstallationManager::class, function (Application $app): InstallationManager {
            return new InstallationManager($app->make(EnvWriter::class));
        });

        // Org-bewusst: scoped statt singleton, damit Settings-UI-Overrides pro
        // Mandant greifen. Setting::get() fällt automatisch auf config() zurück.
        $this->app->scoped(NominatimGeocoder::class, function (): NominatimGeocoder {
            return new NominatimGeocoder([
                'base_url' => Setting::get('routing.nominatim.base_url'),
                'user_agent' => Setting::get('routing.nominatim.user_agent'),
                'email' => Setting::get('routing.nominatim.email'),
                'rate_limit_per_sec' => (int) Setting::get('routing.nominatim.rate_limit_per_sec', 1),
                'timeout' => (int) Setting::get('routing.nominatim.timeout', 8),
            ], app(\App\Plugins\Support\PluginHttpFactory::class));
        });

        // Kunden-Sonderkonditionen (Feature 098): scoped, damit der interne
        // Agreement-Cache pro Request bzw. pro Queue-Job lebt und zwischen Jobs
        // verworfen wird — ein langlebiger Worker rechnet sonst mit veralteten
        // Konditionen. Invalidierung im selben Request/Job über die
        // saved/deleted-Hooks von CustomerBillingAgreement/CustomerBillingRate.
        $this->app->scoped(\App\Services\Billing\AgreementRateResolver::class);

        // Org-Standardsatz (MVP-482): gleicher Lebenszyklus — der Satz je
        // Organisation wird pro Request/Job einmal gelesen.
        $this->app->scoped(\App\Services\Billing\OrganizationDefaultRateResolver::class);

        // Schreibfehler-Wörterbuch: Map je Organisation wird pro Request/Job
        // einmal geladen (scoped, nie static — Octane/Worker).
        $this->app->scoped(\App\Services\Invoicing\TextCorrectionService::class);

        // Selbstfreigabe und Team-Sicht (Entscheidung 2026-10-23): Policies
        // fragen je Zeile — Ergebnis je Request/Job einmal.
        // Modul-Gate der Erweiterungspunkte (MVP-1587): Modulstatus je Organisation je Request/Job einmal.
        $this->app->scoped(\App\Services\Licensing\ModuleExtensions::class);
        // Verbindungswahl der KI-Vorschlagskomponente (MVP-1590): gilt nur für den laufenden Request.
        $this->app->scoped(\App\Services\Ai\AiConnectionChoice::class);
        $this->app->scoped(\App\Services\Approval\SelfApproval::class);
        $this->app->scoped(\App\Services\Users\TeamScope::class);
        // Eigene Arbeitsbereiche je Request einmal (Leistungsanalyse 2026-11-02, perfc-10).
        $this->app->scoped(\App\Services\Navigation\NavFocusService::class);
        $this->app->scoped(\App\Services\Navigation\NavigationDirectory::class);

        // Tätigkeitsrecherche (Feature 153): Kontext-, Wort- und Synonym-Memos
        // leben pro Request/Job; der Indexer bündelt Änderungen bis zum Commit.
        $this->app->singleton(\App\Services\Search\Indexing\SearchSourceRegistry::class);
        $this->app->scoped(\App\Services\Search\Indexing\SearchContext::class);
        $this->app->scoped(\App\Services\Search\Indexing\SearchIndexer::class);
        $this->app->scoped(\App\Services\Search\SearchVocabulary::class);
        $this->app->scoped(\App\Services\Search\SearchSynonyms::class);

        // Tourvorschlag (MVP-1175/1178): ein Vertrag; VROOM, wenn konfiguriert und erreichbar, sonst die Heuristik.
        $this->app->scoped(\App\Services\Routing\Solver\VroomTourSolver::class, function (): \App\Services\Routing\Solver\VroomTourSolver {
            return new \App\Services\Routing\Solver\VroomTourSolver([
                'base_url' => Setting::get('routing.vroom.base_url'),
                'timeout' => (int) Setting::get('routing.vroom.timeout', 60),
            ], app(\App\Plugins\Support\PluginHttpFactory::class), app(\App\Services\Routing\Solver\HeuristicTourSolver::class));
        });
        $this->app->bind(\App\Services\Routing\Solver\Contracts\TourSolver::class, \App\Services\Routing\Solver\FallbackTourSolver::class);

        $this->app->scoped(OsrmRouter::class, function (): OsrmRouter {
            return new OsrmRouter([
                'base_url' => Setting::get('routing.osrm.base_url'),
                'profile' => Setting::get('routing.osrm.profile'),
                'timeout' => (int) Setting::get('routing.osrm.timeout', 10),
            ], app(\App\Plugins\Support\PluginHttpFactory::class));
        });

        // BrandingService merkt Organisation und Logos je Anfrage bzw. Queue-Auftrag (scoped): als
        // Singleton bliebe im Worker die Organisation des ersten Auftrags für alle weiteren stehen.
        $this->app->scoped(BrandingService::class);

        // ThemeService nutzt denselben Merker (über BrandingService)
        // und hält die validierten Org-Custom-Themes vor.
        $this->app->scoped(\App\Services\UI\ThemeService::class);

        // Sqid-Encoder als Singleton: hält pro Modell-Klasse einen Sqids-
        // Instanz-Cache mit deterministisch permutiertem Alphabet vor.
        $this->app->singleton(\App\Support\SqidEncoder::class, function ($app): \App\Support\SqidEncoder {
            /** @var array<string, mixed> $cfg */
            $cfg = (array) $app['config']->get('sqids', []);
            $salt = (string) ($cfg['salt'] ?? '');

            if ($salt === '' && $app->environment('production')) {
                throw new \RuntimeException('SQIDS_SALT must be set in production.');
            }

            return new \App\Support\SqidEncoder(
                salt: $salt,
                minLength: (int) ($cfg['min_length'] ?? 10),
                alphabet: (string) ($cfg['alphabet'] ?? 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789'),
                blocklist: array_values((array) ($cfg['blocklist'] ?? [])),
            );
        });
        $this->app->singleton(ClassificationManager::class, function ($app): ClassificationManager {
            return new ClassificationManager($app->make(ClassificationResolver::class));
        });

        // Externe Bestands-Dispatcher (MVP-072): Registry muss Singleton sein,
        // damit Plugins beim Booten registrieren und der Outbox-Job auflösen kann.
        $this->app->singleton(\App\Services\Inventory\ExternalInventoryDispatcherResolver::class);

        // Externe Bestandsprovider (Feature 078, MVP-319): gleiche Registry-Mechanik —
        // Plugins registrieren ihre Provider-Factory beim Booten.
        $this->app->singleton(\App\Services\Inventory\InventoryProviderResolver::class);

        // Generische Integrations-Outbox (MVP-114): gleiche Registry-Mechanik.
        $this->app->singleton(\App\Services\Integration\IntegrationOutboxDispatcherResolver::class);

        // Datenführerschaft (MVP-1592): die laufende Übernahme gilt nur innerhalb von Request bzw. Job.
        $this->app->scoped(\App\Services\Integration\DataOwnershipGuard::class);

        // Belegfluss-Quellen (Feature 105; Vollscan 2026-08, B9): Kern-Quellen
        // hier, Plugin-Quellen (Lexoffice/orgaMAX) registriert der jeweilige
        // Plugin-Provider beim Booten — der Kern kennt keine Plugin-Tabellen.
        $this->app->singleton(\App\Services\Billing\Feed\DocumentFeedSourceRegistry::class, function (): \App\Services\Billing\Feed\DocumentFeedSourceRegistry {
            $registry = new \App\Services\Billing\Feed\DocumentFeedSourceRegistry;
            $registry->register(new \App\Services\Billing\Feed\Sources\InvoiceSource($registry));
            $registry->register(new \App\Services\Billing\Feed\Sources\QuoteSource);
            $registry->register(new \App\Services\Billing\Feed\Sources\OrderConfirmationSource);
            $registry->register(new \App\Services\Billing\Feed\Sources\DeliveryNoteSource);
            $registry->register(new \App\Services\Billing\Feed\Sources\AccountingVoucherSource);
            $registry->register(new \App\Services\Billing\Feed\Sources\IncomingEInvoiceSource);
            $registry->register(new \App\Services\Billing\Feed\Sources\ExpenseSource($registry));

            return $registry;
        });

        // Artikelkatalog mit Quellen (Phase 125, MVP-1025): Module melden ihre
        // Quelle im Manifest an, Buchhaltungs-Plugins registrieren sie beim Booten.
        $this->app->singleton(\App\Services\Platform\Catalog\ArticleCatalog::class);
        // Einstufungs-Cache je Request/Job (MVP-1025); Spiegelquellen holen ihn zur Laufzeit.
        $this->app->scoped(\App\Services\Reselling\Register\LicenseArticleClassifier::class);
        // Request-Memo des Registers (Leistungsanalyse 2026-11-02, perfc-01/04/05/11): Spiegelzeilen,
        // Serienvorlagen, Kontaktkarte und Lizenzkonten je Request bzw. Job einmal — nie im Singleton.
        $this->app->scoped(\App\Services\Reselling\Register\ResaleRequestMemo::class);
        // Plugin-Einstellungen je Organisation in einer Abfrage statt einer je Plugin.
        $this->app->scoped(\App\Plugins\Support\PluginSettingsMemo::class);
        // Sperrstand von Monat und Tag je Person; Zeitlisten prüfen ihn je Zeile.
        $this->app->scoped(\App\Services\TimeApproval\ClosureLockMemo::class);
        // Aufgelöste Datums- und Zeitformate; jede Datumszelle fragt danach.
        $this->app->scoped(\App\Support\FormatsMemo::class);
        // Nachbarschichten und Urlaube für die Prüfung eines ganzen Schichtplans.
        $this->app->scoped(\App\Services\Compliance\ShiftCheckWindow::class);
        // Formate und Zählerstände für die Übersicht „Nummernkreise“.
        $this->app->scoped(\App\Services\Numbering\NumberFormatWindow::class);
        // Regeln, Übergabestand und Vorauszahlungen für die Liste des Buchungs-Eingangs.
        $this->app->scoped(\App\Services\Accounting\Posting\PostingInboxWindow::class);

        // Belegspiegel des Reselling-Registers (Feature 152, Review 2026-09-10):
        // Singleton mit der lokalen Rechnungsquelle; die Lexoffice-Quelle
        // registriert das Plugin beim Booten — der Kern kennt keinen Anbieter.
        // Plan-Quellen (Feature 185, MVP-1409): Serienvorlagen der Buchhaltungsprogramme; Plugins registrieren beim Boot.
        $this->app->singleton(\App\Services\Reselling\Plan\RecurringPlans::class, static function (): \App\Services\Reselling\Plan\RecurringPlans {
            $plans = new \App\Services\Reselling\Plan\RecurringPlans;
            // Serienvorlagen aus dem allgemeinen Belegspiegel (Feature 185, MVP-1426): easybill, Invoice Ninja, sevDesk.
            $plans->register(new \App\Services\Reselling\Plan\AccountingRecurringPlanSource);

            return $plans;
        });
        $this->app->singleton(\App\Services\Reselling\Mirror\InvoiceMirror::class, static function (): \App\Services\Reselling\Mirror\InvoiceMirror {
            $mirror = new \App\Services\Reselling\Mirror\InvoiceMirror;
            $mirror->register(new \App\Services\Reselling\Mirror\LocalInvoiceMirrorSource);
            // Positionen des allgemeinen Belegspiegels (Feature 185, MVP-1424): eine Quelle für alle Puller mit Positionen.
            $mirror->register(app(\App\Services\Reselling\Mirror\AccountingVoucherMirrorSource::class));
            // Buchungsjournal des Domainanbieters: Monatsrechnungen des Portals an Subreseller (Feature 152, Befund 2026-10-29).
            $mirror->register(new \App\Services\Reselling\Mirror\DomainAccountingMirrorSource);

            return $mirror;
        });

        // Eingangsbelege des Reselling-Registers (Feature 152, Review 2026-09-11,
        // Einkauf): Singleton mit den lokalen Quellen (Ausgaben, Eingangs-
        // E-Rechnungen); die Lexoffice-Quelle registriert das Plugin beim Booten.
        $this->app->singleton(\App\Services\Billing\Purchase\PurchaseDocuments::class, static function (): \App\Services\Billing\Purchase\PurchaseDocuments {
            $documents = new \App\Services\Billing\Purchase\PurchaseDocuments;
            $documents->register(new \App\Services\Billing\Purchase\ExpensePurchaseDocumentSource);
            $documents->register(new \App\Services\Billing\Purchase\IncomingEInvoicePurchaseDocumentSource);
            // Eingehende Belege des allgemeinen Belegspiegels (MVP-1497): sevDesk, Akaunting, Invoice Ninja …
            $documents->register(new \App\Services\Finance\Accounting\Vouchers\AccountingVoucherPurchaseDocumentSource);

            return $documents;
        });

        // Entwurfsziele des Reselling-Registers (Review 2026-09-11): Singleton
        // mit dem lokalen Rechnungsentwurf; externe Ziele registrieren die Plugins.
        $this->app->singleton(\App\Services\Reselling\Draft\InvoiceDraftTargets::class, static function (Application $app): \App\Services\Reselling\Draft\InvoiceDraftTargets {
            $targets = new \App\Services\Reselling\Draft\InvoiceDraftTargets;
            $targets->register($app->make(\App\Services\Reselling\Draft\LocalInvoiceDraftTarget::class));

            return $targets;
        });

        // Auslagen-Beleg-Provider (Feature 105/106; Vollscan 2026-08, B9):
        // Singleton, damit das Buchhaltungs-Plugin beim Booten registrieren
        // kann. Ohne Registrierung greift der NullExpenseLinkProvider.
        $this->app->singleton(\App\Services\Billing\ExpenseLinkProviderResolver::class);
        $this->app->singleton(\App\Services\Billing\RetainerChannelResolver::class);
        $this->app->singleton(\App\Services\Integration\InboxGroupBookerRegistry::class);
        $this->app->singleton(\App\Services\Finance\Targets\FacturationTargetRegistry::class);
        // Materialsuche (MVP-1033): lokal, dazu der Artikelspiegel der Buchhaltungsprogramme (MVP-1500).
        $this->app->singleton(\App\Services\Material\MaterialProviderRegistry::class, static function (): \App\Services\Material\MaterialProviderRegistry {
            $registry = new \App\Services\Material\MaterialProviderRegistry;
            $registry->register('accounting', static fn (): ?\App\Services\Material\MaterialProviderInterface => \App\Services\Finance\Accounting\Articles\AccountingArticleMaterialProvider::forOrganization(\App\Plugins\Support\PluginOrgContext::currentId()));

            return $registry;
        });
        // Umsatz aus Buchhaltungsprogrammen (MVP-1034): Plugins tragen ihre Quelle ein; der
        // allgemeine Belegspiegel (sevDesk, easybill, JTL, InvoicePlane …) ist von Haus aus dabei (MVP-1127/1129).
        $this->app->singleton(\App\Services\Billing\ExternalRevenueSources::class, static function (): \App\Services\Billing\ExternalRevenueSources {
            $sources = new \App\Services\Billing\ExternalRevenueSources;
            $sources->register(new \App\Services\Finance\Accounting\Vouchers\AccountingVoucherRevenueSource);

            return $sources;
        });
        $this->app->alias(\App\Services\Billing\ExternalRevenueSources::class, \App\Services\Billing\Contracts\ExternalRevenue::class);
        $this->app->singleton(\App\Services\Billing\ExternalPurchaseSources::class, static function (): \App\Services\Billing\ExternalPurchaseSources {
            $sources = new \App\Services\Billing\ExternalPurchaseSources;
            $sources->register(new \App\Services\Finance\Accounting\Vouchers\AccountingVoucherPurchaseSource);

            return $sources;
        });
        $this->app->alias(\App\Services\Billing\ExternalPurchaseSources::class, \App\Services\Billing\Contracts\ExternalPurchases::class);
        // Belegliste der Akte (MVP-1038): je Programm des allgemeinen Belegspiegels eine Quelle (MVP-1496,
        // orgaMAX seit MVP-1501); Lexoffice führt eine eigene Spiegeltabelle und registriert seine Quelle im Plugin.
        $this->app->singleton(\App\Services\Billing\PartyDocumentSources::class, static function (): \App\Services\Billing\PartyDocumentSources {
            $sources = new \App\Services\Billing\PartyDocumentSources;
            foreach (\App\Enums\Billing\DocumentOrigin::cases() as $origin) {
                if (! in_array($origin, [\App\Enums\Billing\DocumentOrigin::Local, \App\Enums\Billing\DocumentOrigin::Lexoffice], true)) {
                    $sources->register(new \App\Services\Finance\Accounting\Vouchers\AccountingVoucherPartyDocumentSource($origin));
                }
            }

            return $sources;
        });
        $this->app->singleton(\App\Services\Collections\Import\NotebookSources::class);
        $this->app->singleton(\App\Services\Mail\MailboxTransports::class);
        $this->app->singleton(\App\Services\Diagnostics\ConnectionHealthModels::class);
        $this->app->singleton(\App\Services\Stammdaten\IdentifierAuditModels::class);
        $this->app->singleton(\App\Services\Org\OrganizationFileTables::class);
        $this->app->singleton(\App\Services\AccountingMigration\MigrationSources::class);

        // Versand-Provider (Feature 059, MVP-128): Carrier-Plugins registrieren
        // ihren ShippingProvider beim Booten, der ShipmentService löst darüber auf.
        $this->app->singleton(\App\Services\Shipping\ShippingProviderRegistry::class);

        // Beleg-Rückabruf je Buchhaltungssystem (Feature 122, MVP-731): eine
        // Registry statt Plugin-Capabilities; die Anbindungen tragen sich ein (MVP-1031).
        $this->app->singleton(\App\Services\Finance\Accounting\Vouchers\VoucherPullerRegistry::class);

        // Normprofil-Registry (Feature 046): Profile aus config/isms-norms/
        // einmal pro Prozess laden + Schema validieren.
        $this->app->singleton(\App\Services\Isms\NormProfileRegistry::class);

        // Crosswalk-Registry (Nachtrag NIST): Norm-Zuordnungen aus
        // config/isms-crosswalks/ einmal pro Prozess laden + validieren.
        $this->app->singleton(\App\Services\Isms\CrosswalkRegistry::class);

        // In-App-Hilfe (MVP-051): Loader liest aus resources/help/.
        $this->app->singleton(\App\Services\Help\HelpTopicLoader::class, function (): \App\Services\Help\HelpTopicLoader {
            return new \App\Services\Help\HelpTopicLoader(\App\Services\Help\HelpTopicLoader::defaultPath());
        });

        // Feature-Flags (Folge zu MVP-047): scoped statt singleton — einmal pro
        // Request/Queue-Job, damit @feature und requires-feature dieselbe
        // Auflösung sehen. Der interne $resolved-Cache hängt am
        // currentOrganization-Kontext OHNE Org-Key; als singleton würde ein
        // langlebiger Worker die Flags der ersten Org auf Jobs anderer Orgs
        // anwenden (Cross-Tenant-Leck). scoped wird pro Job verworfen.
        $this->app->scoped(\App\Services\Licensing\FeatureFlagResolver::class);

        // Dashboard-Datenquelle: scoped, damit die Kacheln eines Requests sich
        // Abfragen teilen (interner $memo) — als Singleton würde ein Worker die
        // Daten des ersten Nutzers an den nächsten Job weiterreichen.
        $this->app->scoped(\App\Services\Dashboard\DashboardService::class);

        // Widget-Dashboard (Phase G): Registry als Singleton; Default-Widgets
        // werden in boot() registriert.
        $this->app->singleton(\App\Dashboard\WidgetRegistry::class);
    }

    public function boot(): void {
        // Rechte-Cache je Team statt für alle Mandanten (Leistungsanalyse 2026-11-02, perf-14).
        // Spatie bindet sein Singleton erst in boot(); App-Provider booten danach, also hier.
        $this->app->forgetInstance(\Spatie\Permission\PermissionRegistrar::class);
        $this->app->singleton(\Spatie\Permission\PermissionRegistrar::class, \App\Support\Permissions\TeamScopedPermissionRegistrar::class);

        // Auslagen ↔ Beleg für die Programme des allgemeinen Belegspiegels (MVP-1498). Erst nach den
        // Plugins: ein Programm mit eigenem Anbieter (Lexoffice, mit Push) behält Vorrang und Eintrag.
        $this->app->booted(static function (): void {
            $resolver = app(\App\Services\Billing\ExpenseLinkProviderResolver::class);
            foreach (\App\Enums\Billing\DocumentOrigin::cases() as $origin) {
                if (! in_array($origin, [\App\Enums\Billing\DocumentOrigin::Local, \App\Enums\Billing\DocumentOrigin::Lexoffice], true) && ! $resolver->has($origin->value)) {
                    $resolver->register($origin->value, static fn (): \App\Services\Billing\Contracts\ExpenseLinkProvider => new \App\Services\Finance\Accounting\Vouchers\AccountingVoucherExpenseLinkProvider($origin->value, $origin->label()));
                }
            }
        });

        // Objekte liest kein Cache-Store zurück (`cache.serializable_classes`); ein
        // Treffer würde sonst still zur __PHP_Incomplete_Class (Befund 2026-10-20).
        \Illuminate\Support\Facades\Cache::handleUnserializableClassUsing(static function (string $key, ?string $class): void {
            \Illuminate\Support\Facades\Log::warning('Cache-Wert hält ein Objekt, das nicht zurückgelesen wird', ['key' => $key, 'class' => $class]);
        });

        // Modulgrenzen (MVP-863): Null-Bindungen der definierenden Module zuerst,
        // dann die Bindungen der implementierenden Module. Erst hier, nicht in
        // register()/booting(): die Manifest-Discovery protokolliert über das
        // Toolkit, dessen Laravel-Brücke erst mit den Providern bootet — in der
        // Testsuite hielte ein früherer Aufruf den Logger der vorigen App fest.
        $registry = $this->app->make(\App\Modules\ModuleRegistry::class);
        foreach ($registry->contracts() as $contract => $null) {
            $this->app->bind($contract, $null);
        }
        foreach ($registry->bindings() as $contract => $implementation) {
            $this->app->bind($contract, $implementation);
        }
        // Listener der Manifeste registriert die Event-Discovery über den Typ
        // von handle(); `Manifest::listeners()` ist der geprüfte Vertrag dazu
        // (ManifestChecker::checkWiring), keine zweite Registrierung.
        // Polymorphe Typwerte nur über die Map (MVP-860): Aliase zuerst, dann
        // die alten Klassennamen, damit Bestandszeilen weiter auflösen. Ohne
        // Datei (frischer Checkout vor `morph-map:generate`) bleibt der
        // Betrieb möglich; das Gate MorphMapCoverageRule verlangt sie.
        $morphMap = MorphMap::map();
        if ($morphMap !== []) {
            Relation::enforceMorphMap($morphMap);
        }

        // Sitzungen der anonymen Portale ohne Adresse und Browserkennung
        // (Sicherheitsaudit 2026-09-13). Ersetzt den Datenbank-Treiber, weil
        // die Ablage global konfiguriert ist und sich nicht je Route-Gruppe
        // umschalten lässt; der Handler entscheidet selbst anhand der Gruppe.
        Session::extend('database', function ($app): AnonymousStackSessionHandler {
            $table = (string) $app['config']->get('session.table', 'sessions');
            $lifetime = (int) $app['config']->get('session.lifetime', 120);
            $connection = $app['db']->connection($app['config']->get('session.connection'));

            return new AnonymousStackSessionHandler($connection, $table, $lifetime, $app);
        });

        // IP-Geolokalisierung (Feature 085): lokale .mmdb aus config/geoip.php.
        // Ohne DB-Datei degradiert IpLocationHelper::lookup() sauber zu null.
        \CommonToolkit\Helper\Geo\IpLocationHelper::configure([
            'database' => config('geoip.database'),
            'locale' => (string) config('geoip.locale', 'de'),
        ]);

        // Pixelgrenze aller Rasterwege des pdf-toolkit (Sicherheitsprüfung Feature 208, H1):
        // Vorschau, Seitenbilder, Barcodes und OCR — auch die synchrone Erkennung beim Upload.
        \PDFToolkit\Helper\RasterLimit::configure((int) config('media.pdf_raster_max_pixels', 70_000_000));

        // LIKE-Suche mit escapten Wildcards (`%`/`_` in Nutzereingaben wirken
        // sonst als Wildcards). Explizites ESCAPE-Zeichen '!' statt Backslash,
        // da Backslash in MySQL- und SQLite-String-Literalen unterschiedlich
        // behandelt wird. `$ignoreCase` für JSON-Pfade (`buyer->name`): MariaDB
        // liefert sie binär sortiert, LIKE wäre dort groß/klein-sensitiv.
        \Illuminate\Database\Query\Builder::macro('whereLikeEscaped', function (string $column, string $term, string $side = 'both', string $boolean = 'and', bool $ignoreCase = false) {
            /** @var \Illuminate\Database\Query\Builder $this */
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $ignoreCase ? mb_strtolower($term) : $term);
            $pattern = match ($side) {
                'prefix' => $escaped . '%',
                'suffix' => '%' . $escaped,
                default => '%' . $escaped . '%',
            };

            // $column über die Grammar gequotet (injection-sicher), Suchbegriff
            // als Bindung. PHPStan kann die literal-string-Eigenschaft nach dem
            // Laufzeit-Quoting nicht beweisen.
            $wrapped = $this->grammar->wrap($column);

            // @phpstan-ignore argument.type
            return $this->whereRaw(($ignoreCase ? 'LOWER(' . $wrapped . ')' : $wrapped) . " like ? escape '!'", [$pattern], $boolean);
        });
        \Illuminate\Database\Query\Builder::macro('orWhereLikeEscaped', function (string $column, string $term, string $side = 'both', bool $ignoreCase = false) {
            /** @var \Illuminate\Database\Query\Builder $this */
            return $this->whereLikeEscaped($column, $term, $side, 'or', $ignoreCase);
        });

        // organization_id-FK für NEUE Migrationen (konsolidierungs-audit-2026-07,
        // D9), Mehrheitssemantik des Bestands: Pflicht-FK kaskadiert beim
        // Org-Löschen, optionaler FK wird genullt. Bestand bleibt unangetastet.
        // Achtung MySQL: Index-/FK-Namen max. 64 Zeichen und DB-weit eindeutig —
        // bei langen Tabellennamen weiterhin kurze Namen explizit vergeben
        // (dann foreignId()->constrained(indexName: ...) statt Macro).
        \Illuminate\Database\Schema\Blueprint::macro('organizationFk', function () {
            /** @var \Illuminate\Database\Schema\Blueprint $this */
            return $this->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
        });
        \Illuminate\Database\Schema\Blueprint::macro('organizationFkNullable', function () {
            /** @var \Illuminate\Database\Schema\Blueprint $this */
            return $this->foreignId('organization_id')->nullable()->constrained('organizations')->nullOnDelete();
        });

        // Rücksprung auf eine Liste mit ihren zuletzt gesetzten Filtern
        // (RememberListUrl). Übernommen wird nur der Query-String und nur für
        // denselben Pfad — andere Routenparameter führen auf die nackte Route.
        \Illuminate\Routing\Redirector::macro('toList', function (string $route, array $parameters = []): \Illuminate\Http\RedirectResponse {
            /** @var \Illuminate\Routing\Redirector $this */
            return $this->to(\App\Http\Middleware\RememberListUrl::urlFor($route, $parameters));
        });

        // Mandanten-Hygiene im langlebigen Queue-Worker (Whitebox 2026-07-10,
        // J1/J2): Jeder Job startet mit sauberem Container, sonst verschleppt
        // ein gebundenes 'currentOrganization' in den nächsten Job (org-gescopte
        // Queries filtern still auf die falsche Org). Der sync-Driver läuft
        // INNERHALB eines Requests — dort bleibt der Request-Kontext erhalten.
        \Illuminate\Support\Facades\Queue::before(static function (\Illuminate\Queue\Events\JobProcessing $event): void {
            if ($event->connectionName === 'sync') {
                return;
            }
            app()->forgetInstance('currentOrganization');
        });

        // Modul-Gate jedes Jobs eines Fachmoduls vor seiner Wirkung (MVP-1518).
        \Illuminate\Support\Facades\Bus::pipeThrough([\App\Jobs\Middleware\EnsureModuleActive::class]);

        // Queue-Worker-Heartbeat (Feature 067, MVP-177-Vorgriff): Cache-Key für
        // die Diagnose-Seite, im Worker-Loop gedrosselt geschrieben.
        \Illuminate\Support\Facades\Queue::looping(static function (): void {
            static $lastWritten = null;
            $now = CarbonImmutable::now();
            if ($lastWritten !== null && $now->diffInSeconds($lastWritten, true) < 30) {
                return;
            }
            $lastWritten = $now;
            \Illuminate\Support\Facades\Cache::put(
                \App\Services\Diagnostics\DiagnosticsService::QUEUE_WORKER_HEARTBEAT_KEY,
                $now->toIso8601String(),
            );
        });

        // Zustellnachweis für Rechnungs-/Mahnmails (Vollaudit 2026-07, M26):
        // queued → sent + Message-ID, sobald der Mailer wirklich versendet.
        EventFacade::listen(
            \Illuminate\Mail\Events\MessageSent::class,
            \App\Listeners\RecordInvoiceMailDelivery::class,
        );

        // Laufzeit-Nachweise der Registry-Jobs (Feature 067, MVP-177):
        // Start/Erfolg/Fehler/Skip je Schedule-Event → runs/states.
        EventFacade::listen(
            \Illuminate\Console\Events\ScheduledTaskStarting::class,
            [\App\Scheduling\ScheduleRunRecorder::class, 'handleStarting'],
        );
        EventFacade::listen(
            \Illuminate\Console\Events\ScheduledTaskFinished::class,
            [\App\Scheduling\ScheduleRunRecorder::class, 'handleFinished'],
        );
        EventFacade::listen(
            \Illuminate\Console\Events\ScheduledTaskFailed::class,
            [\App\Scheduling\ScheduleRunRecorder::class, 'handleFailed'],
        );
        EventFacade::listen(
            \Illuminate\Console\Events\ScheduledBackgroundTaskFinished::class,
            [\App\Scheduling\ScheduleRunRecorder::class, 'handleBackgroundFinished'],
        );
        EventFacade::listen(
            \Illuminate\Console\Events\ScheduledTaskSkipped::class,
            [\App\Scheduling\ScheduleRunRecorder::class, 'handleSkipped'],
        );

        // Stichtags-Rekonstruktion (Nachtrag 046b): jede Bewertungsänderung
        // (SoA-Aussage, Norm-Konformitätsstatus) erzeugt einen append-only
        // Snapshot — Model-Events, damit auch Service-Updates erfasst werden.
        \App\Support\Database\DeferredObservers::observe(\App\Models\Isms\IsmsApplicabilityStatement::class, \App\Observers\IsmsAssessmentSnapshotObserver::class);
        \App\Support\Database\DeferredObservers::observe(\App\Models\Isms\IsmsNormStatus::class, \App\Observers\IsmsAssessmentSnapshotObserver::class);

        // Task→Board-Sync (Feature 064, P3): Statuswechsel außerhalb des Boards
        // → AgileBoardService::syncColumnFromTask (B4 aus dem Provider gezogen).
        \App\Support\Database\DeferredObservers::observe(Task::class, \App\Observers\TaskObserver::class);
        // F14: Fachlogik aus den Model-Hooks in Observer (TimeEntry-saving
        // lebt im bestehenden TimeEntryObserver, s. u.).
        \App\Support\Database\DeferredObservers::observe(\App\Models\Time\Attendance::class, \App\Observers\AttendanceObserver::class);
        // Vereinstermine (MVP-843): Serienvorkommen erben Details des Masters.
        \App\Support\Database\DeferredObservers::observe(\App\Models\Calendar\Event::class, \App\Observers\EventOccurrenceObserver::class);
        \App\Support\Database\DeferredObservers::observe(\App\Models\Invoicing\InvoiceItem::class, \App\Observers\InvoiceItemObserver::class);
        // Reselling-Caches (Leistungsanalyse 2026-11-02): jede Änderung am Register stempelt die Organisation.
        foreach ([
            \App\Models\Reselling\ResaleSubscription::class, \App\Models\Reselling\ResalePeriod::class, \App\Models\Reselling\ResalePeriodLink::class,
            \App\Models\Reselling\ResalePlanLink::class, \App\Models\Reselling\ResaleIgnoredLine::class, \App\Models\Reselling\ResaleAccountAllocation::class,
            \App\Models\Reselling\ResaleLicenseAssignment::class,
            // Selten geschriebene Stammdaten des Registers, von denen Überblickszähler abhängen — mit ihnen
            // entwertet der Stempel sofort, und die Zähler dürfen länger im Cache liegen (Phase 188).
            \App\Models\Reselling\ResaleArticleClassification::class, \App\Models\Reselling\ResaleImport::class, \App\Models\Reselling\ResaleProviderSupplier::class,
            \App\Models\Reselling\CompanyMapping::class, \App\Models\Reselling\ResaleLicenseBatch::class, \App\Models\Reselling\ResaleLicenseProduct::class,
            // Belege aus dem allgemeinen Belegspiegel und lokale Rechnungen speisen Zähler und Abgleich wie der
            // Lexoffice-Spiegel, der selbst stempelt (Vollscan 2026-11-29, nachGap-04).
            \App\Models\Finance\AccountingVoucher::class, \App\Models\Invoicing\Invoice::class,
        ] as $resaleModel) {
            \App\Support\Database\DeferredObservers::observe($resaleModel, \App\Observers\ResaleCacheStampObserver::class);
        }

        // Carbon-Anzeige-Macros (Logik in App\Support\CarbonFmt): orgTz/fdate/
        // fdatetime/ftime. Auf allen Carbon-Varianten registriert (Eloquent-Casts
        // liefern Illuminate\Support\Carbon, manuelle Aufrufe auch Carbon\Carbon).
        // Inline an macro() übergeben, damit larastan $this an die Instanz bindet.
        CarbonMutable::macro('orgTz', fn() => CarbonFmt::orgTz($this));
        CarbonImmutable::macro('orgTz', fn() => CarbonFmt::orgTz($this));
        \Illuminate\Support\Carbon::macro('orgTz', fn() => CarbonFmt::orgTz($this));
        CarbonMutable::macro('fdate', fn() => CarbonFmt::fdate($this));
        CarbonImmutable::macro('fdate', fn() => CarbonFmt::fdate($this));
        \Illuminate\Support\Carbon::macro('fdate', fn() => CarbonFmt::fdate($this));
        CarbonMutable::macro('fdatetime', fn() => CarbonFmt::fdatetime($this));
        CarbonImmutable::macro('fdatetime', fn() => CarbonFmt::fdatetime($this));
        \Illuminate\Support\Carbon::macro('fdatetime', fn() => CarbonFmt::fdatetime($this));
        CarbonMutable::macro('ftime', fn() => CarbonFmt::ftime($this));
        CarbonImmutable::macro('ftime', fn() => CarbonFmt::ftime($this));
        \Illuminate\Support\Carbon::macro('ftime', fn() => CarbonFmt::ftime($this));

        Auth::provider('legacy', function ($app) {
            return LegacyBridge::makeAuthProvider($app['hash']);
        });
        Auth::provider('customer-eloquent', function ($app) {
            return new CustomerUserProvider($app['hash']);
        });

        EventFacade::subscribe(AuthEventSubscriber::class);
        EventFacade::subscribe(\App\Listeners\PluginEventSubscriber::class);

        \App\Support\Database\DeferredObservers::observe(Comment::class, CommentObserver::class);
        // Feature 107 W10: VK-Preisverlauf für den DATPREIS-Export „seit Datum".
        // F8/E6: contact_* führend — Projektion in die Inline-Spalten.
        \App\Support\Database\DeferredObservers::observe(\App\Models\Contacts\ContactAddress::class, \App\Observers\ContactDetailsProjectionObserver::class);
        \App\Support\Database\DeferredObservers::observe(\App\Models\Contacts\ContactBankAccount::class, \App\Observers\ContactDetailsProjectionObserver::class);
        \App\Support\Database\DeferredObservers::observe(\App\Models\Article\Article::class, \App\Observers\ArticleSalePriceObserver::class);
        \App\Support\Database\DeferredObservers::observe(\App\Models\Article\ArticleVariant::class, \App\Observers\ArticleVariantSalePriceObserver::class);
        \App\Support\Database\DeferredObservers::observe(Attachment::class, AttachmentObserver::class);
        \App\Support\Database\DeferredObservers::observe(Customer::class, CustomerObserver::class);
        // Aufgehobene Zahlungszuordnung → Gegenbuchung im lokalen Hauptbuch
        // (Feature 125, MVP-674). Ohne aktivierte Buchhaltung passiert nichts.
        \App\Support\Database\DeferredObservers::observe(\App\Models\Finance\PaymentAllocation::class, \App\Observers\PaymentAllocationAccountingObserver::class);
        // Phase 206: KI im Mailweg (Feature 216, MVP-2065) — rote Ton-Ampel sofort melden, sobald der Fall steht.
        \App\Support\Database\DeferredObservers::observe(\App\Models\Integration\IntegrationInboxItem::class, \App\Observers\MailToneObserver::class);
        // Supplier/ForeignCustomer: Audit-Logging via Auditable-Trait, kein Observer mehr (A1).
        \App\Support\Database\DeferredObservers::observe(EmergencyAssignment::class, EmergencyAssignmentObserver::class);
        \App\Support\Database\DeferredObservers::observe(DiaryEntry::class, DiaryEntryObserver::class);
        \App\Support\Database\DeferredObservers::observe(Tag::class, TagObserver::class);
        \App\Support\Database\DeferredObservers::observe(User::class, UserObserver::class);
        \App\Support\Database\DeferredObservers::observe(TimeEntry::class, TimeEntryObserver::class);
        // Rückrichtung der Zeit-Plugins: ein Observer für alle Quellen, statt je
        // Plugin einer — jeder würde sonst dieselbe Referenz-Abfrage fahren.
        \App\Support\Database\DeferredObservers::observe(TimeEntry::class, \App\Plugins\Support\TimeWritebackObserver::class);
        // Git-Issue-Status-Rückrichtung (Audit 2026-08, Welle 1.4): Statuswechsel
        // an Issue-verknüpften Aufgaben → Outbox (GitHub/GitLab, opt-in).
        \App\Support\Database\DeferredObservers::observe(\App\Models\Project\Task::class, \App\Plugins\Support\GitIssueImport\GitIssueWritebackObserver::class);
        \App\Support\Database\DeferredObservers::observe(Timesheet::class, TimesheetObserver::class);
        \App\Support\Database\DeferredObservers::observe(MaterialUsage::class, MaterialUsageObserver::class);
        \App\Support\Database\DeferredObservers::observe(Organization::class, OrganizationObserver::class);
        \App\Support\Database\DeferredObservers::observe(Project::class, ProjectObserver::class);
        \App\Support\Database\DeferredObservers::observe(Protocol::class, ProtocolObserver::class);
        // Tätigkeitsrecherche (Feature 153): Quellen und Kind-Modelle indizieren
        // nach Commit; Stammdaten-Umbenennungen ziehen per Job nach.
        foreach ([TimeEntry::class, DiaryEntry::class, Timesheet::class, ServiceTicket::class, \App\Models\ServiceTicket\ServiceTicketMessage::class, Protocol::class, OpenIssue::class, CommunicationNote::class, \App\Models\Knowledge\KnowledgeArticle::class, Comment::class, \App\Models\Learning\LearningCourse::class, \App\Models\Document\Document::class] as $searchable) {
            \App\Support\Database\DeferredObservers::observe($searchable, \App\Observers\SearchIndexObserver::class);
        }
        foreach ([Project::class, \App\Models\Customer\ForeignCustomer::class, Customer::class] as $searchContext) {
            \App\Support\Database\DeferredObservers::observe($searchContext, \App\Observers\SearchContextObserver::class);
        }

        Gate::policy(\App\Models\Ideas\IdeaMap::class, \App\Policies\Knowledge\IdeaMapPolicy::class);
        Gate::policy(\App\Models\Platform\TextCorrection::class, \App\Policies\Platform\TextCorrectionPolicy::class);
        Gate::policy(\App\Models\Search\SearchSynonymGroup::class, \App\Policies\Search\SearchSynonymGroupPolicy::class);
        // Agiles Projektmanagement (Feature 064).
        Gate::policy(\App\Models\Agile\AgileBoard::class, \App\Policies\Agile\AgileBoardPolicy::class);
        Gate::policy(\App\Models\Agile\AgileWorkItem::class, \App\Policies\Agile\AgileWorkItemPolicy::class);
        Gate::policy(\App\Models\Takeoff\Takeoff::class, \App\Policies\Takeoff\TakeoffPolicy::class);
        Gate::policy(\App\Models\Audit\GobdExport::class, \App\Policies\Audit\GobdExportPolicy::class);
        Gate::policy(\App\Models\Finance\ProcedureDocumentation::class, \App\Policies\Finance\ProcedureDocumentationPolicy::class);
        // Feature 068: Bewerbungs-/Ausschreibungsmodul (getrennte Rechtebereiche).
        Gate::policy(\App\Models\Ai\AiProviderConnection::class, \App\Policies\Ai\AiProviderConnectionPolicy::class);
        Gate::policy(\App\Models\Ai\AiMemoryEntry::class, \App\Policies\Ai\AiMemoryEntryPolicy::class);
        // Phase 206: Anweisungsbibliothek (MVP-2076).
        Gate::policy(\App\Models\Ai\AiInstruction::class, \App\Policies\Ai\AiInstructionPolicy::class);
        Gate::policy(\App\Models\Applications\ApplicationOpportunity::class, \App\Policies\Applications\ApplicationOpportunityPolicy::class);
        Gate::policy(\App\Models\Applications\JobRequisition::class, \App\Policies\Applications\JobRequisitionPolicy::class);
        Gate::policy(\App\Models\Applications\JobApplication::class, \App\Policies\Applications\JobApplicationPolicy::class);
        Gate::policy(\App\Models\Applications\ApplicationContractNegotiation::class, \App\Policies\Applications\ApplicationContractNegotiationPolicy::class);
        Gate::policy(\App\Models\Applications\EmployeeDraft::class, \App\Policies\Applications\EmployeeDraftPolicy::class);
        // Feature 069: Investitionsplanung (eigene Finanz-Rechte).
        Gate::policy(\App\Models\Investments\InvestmentCase::class, \App\Policies\Investments\InvestmentCasePolicy::class);
        // Feature 070: Krisenmanagement (eigene Rechte + Stab-Notfallzugriff).
        Gate::policy(\App\Models\Crisis\CrisisCase::class, \App\Policies\Crisis\CrisisCasePolicy::class);
        Gate::policy(\App\Models\Damage\DamageCase::class, \App\Policies\Damage\DamageCasePolicy::class);
        Gate::policy(\App\Models\Inventory\Recall::class, \App\Policies\Inventory\RecallPolicy::class);
        // Feature 071: Nachhaltigkeit/ESG.
        Gate::policy(\App\Models\Sustainability\SustainabilityAssessment::class, \App\Policies\Sustainability\SustainabilityAssessmentPolicy::class);
        // Feature 072: Reklamation/Gewährleistung (getrennte Rollen-Rechte).
        Gate::policy(\App\Models\Claims\ClaimCase::class, \App\Policies\Claims\ClaimCasePolicy::class);
        // Feature 083: Domainverwaltung / DomainReselling (Verbindung, Portfolio, Reseller).
        Gate::policy(\App\Models\Domain\DomainProviderConnection::class, \App\Policies\Domain\DomainProviderConnectionPolicy::class);
        Gate::policy(\App\Models\Domain\DomainProjection::class, \App\Policies\Domain\DomainProjectionPolicy::class);
        Gate::policy(\App\Models\Domain\DomainResellerAccount::class, \App\Policies\Domain\DomainResellerAccountPolicy::class);
        // MVP-456: Personenbeförderung — eine Rechtefamilie für Fahrtakte,
        // Tarife, Konzessionen, Fahrzeugprofile und Schichtabrechnung.
        Gate::policy(\App\Models\Passenger\PassengerRide::class, \App\Policies\Passenger\PassengerRidePolicy::class);
        Gate::policy(\App\Models\Passenger\PassengerFareTariff::class, \App\Policies\Passenger\PassengerRidePolicy::class);
        Gate::policy(\App\Models\Passenger\PassengerConcession::class, \App\Policies\Passenger\PassengerRidePolicy::class);
        Gate::policy(\App\Models\Passenger\PassengerVehicleProfile::class, \App\Policies\Passenger\PassengerRidePolicy::class);
        Gate::policy(\App\Models\Passenger\PassengerShiftSettlement::class, \App\Policies\Passenger\PassengerRidePolicy::class);
        // MVP-459: Druckauftrag — gleiche Rechtefamilie wie die Fertigung
        // (1:1-Spezialisierung), eigener Modelltyp in der Policy.
        Gate::policy(\App\Models\Print\PrintOrder::class, \App\Policies\Print\PrintOrderPolicy::class);
        // Feature 073: Geräte-/Maschinenverleih (Akte + versionierte Preislisten).
        Gate::policy(\App\Models\Rental\RentalCase::class, \App\Policies\Rental\RentalCasePolicy::class);
        Gate::policy(\App\Models\Disposal\DisposalJob::class, \App\Policies\Disposal\DisposalJobPolicy::class);
        Gate::policy(\App\Models\Rental\RentalRateCard::class, \App\Policies\Rental\RentalRateCardPolicy::class);
        // Feature 074: Leasing/Finanzierung (vertrauliche Konditionen).
        Gate::policy(\App\Models\AssetFinance\AssetFinanceContract::class, \App\Policies\AssetFinance\AssetFinanceContractPolicy::class);
        // Feature 075: Prüfmittel/Eichung/Kalibrierung.
        Gate::policy(\App\Models\AssetCompliance\AssetComplianceProfile::class, \App\Policies\AssetCompliance\AssetComplianceProfilePolicy::class);
        // Prüftermine: update-Ability für die Einladung externer Prüfer (MVP-290).
        Gate::policy(\App\Models\AssetCompliance\AssetInspectionSchedule::class, \App\Policies\AssetCompliance\AssetInspectionSchedulePolicy::class);
        Gate::policy(\App\Models\ServiceTicket\ServiceQueue::class, \App\Policies\ServiceTicket\ServiceQueuePolicy::class);
        // Servicekatalog (Feature 065, MVP-154): view = Ticket-Sicht, manage = service_catalog.manage.
        Gate::policy(\App\Models\Procurement\RequestItem::class, \App\Policies\Procurement\RequestItemPolicy::class);
        // Problem-Management (Feature 065, MVP-156): view = Ticket-Sicht, manage = service_desk.problem.manage.
        Gate::policy(\App\Models\ServiceTicket\Problem::class, \App\Policies\ServiceTicket\ProblemPolicy::class);
        // Change-/CAB-Management (Feature 065, MVP-157): view = Ticket-Sicht, manage = service_desk.change.manage.
        Gate::policy(\App\Models\ServiceTicket\Change::class, \App\Policies\ServiceTicket\ChangePolicy::class);
        Gate::policy(\App\Models\Chat\Channel::class, \App\Policies\Chat\ChannelPolicy::class);
        Gate::policy(\App\Models\Chat\Message::class, \App\Policies\Chat\MessagePolicy::class);
        Gate::policy(\App\Models\Whistleblowing\WhistleblowingCase::class, \App\Policies\Whistleblowing\WhistleblowingCasePolicy::class);
        Gate::policy(\App\Models\Integration\WebhookEndpoint::class, \App\Policies\Integration\WebhookEndpointPolicy::class);
        Gate::policy(\App\Models\Location\CustomerGeofence::class, \App\Policies\Location\CustomerGeofencePolicy::class);
        Gate::policy(\App\Models\Isms\IsmsRisk::class, \App\Policies\Isms\IsmsRiskPolicy::class);
        Gate::policy(\App\Models\Isms\IsmsControl::class, \App\Policies\Isms\IsmsControlPolicy::class);
        Gate::policy(\App\Models\Isms\IsmsRequirement::class, \App\Policies\Isms\IsmsRequirementPolicy::class);
        Gate::policy(\App\Models\Isms\IsmsScope::class, \App\Policies\Isms\IsmsScopePolicy::class);
        Gate::policy(\App\Models\Isms\IsmsSoftwareProduct::class, \App\Policies\Isms\IsmsSoftwareProductPolicy::class);
        Gate::policy(\App\Models\Isms\IsmsSoftwareInstallation::class, \App\Policies\Isms\IsmsSoftwareInstallationPolicy::class);
        Gate::policy(\App\Models\Isms\IsmsNormStatus::class, \App\Policies\Isms\IsmsNormStatusPolicy::class);
        Gate::policy(\App\Models\Isms\IsmsAudit::class, \App\Policies\Isms\IsmsAuditPolicy::class);
        Gate::policy(\App\Models\Isms\IsmsManagementReview::class, \App\Policies\Isms\IsmsManagementReviewPolicy::class);
        Gate::policy(\App\Models\Isms\IsmsAuditPackage::class, \App\Policies\Isms\IsmsAuditPackagePolicy::class);
        Gate::policy(\App\Models\Isms\IsmsSecurityIncident::class, \App\Policies\Isms\IsmsSecurityIncidentPolicy::class);
        Gate::policy(\App\Models\Isms\IsmsVulnerability::class, \App\Policies\Isms\IsmsVulnerabilityPolicy::class);
        Gate::policy(\App\Models\Isms\IsmsAdvisory::class, \App\Policies\Isms\IsmsAdvisoryPolicy::class);
        Gate::policy(\App\Models\Isms\IsmsSupplierAssessment::class, \App\Policies\Isms\IsmsSupplierAssessmentPolicy::class);
        // Arbeitsschutz-Register (Feature 132): GBU/Unterweisung/Vorsorge auf den safety.*-Rechten.
        Gate::policy(\App\Models\Safety\HazardAssessment::class, \App\Policies\Safety\HazardAssessmentPolicy::class);
        Gate::policy(\App\Models\Safety\SafetyInstruction::class, \App\Policies\Safety\SafetyInstructionPolicy::class);
        Gate::policy(\App\Models\Safety\SafetyInstructionParticipant::class, \App\Policies\Safety\SafetyInstructionParticipantPolicy::class);
        Gate::policy(\App\Models\Safety\MedicalCheckup::class, \App\Policies\Safety\MedicalCheckupPolicy::class);
        // Vereinsverwaltung (Feature 159, MVP-842).
        Gate::policy(\App\Models\Club\ClubMember::class, \App\Policies\Club\ClubMemberPolicy::class);
        Gate::policy(\App\Models\Club\ClubGroup::class, \App\Policies\Club\ClubGroupPolicy::class);
        Gate::policy(\App\Models\Club\ClubDepartment::class, \App\Policies\Club\ClubDepartmentPolicy::class);
        Gate::policy(\App\Models\Club\ClubGroupChangeProposal::class, \App\Policies\Club\ClubGroupChangeProposalPolicy::class);
        Gate::policy(\App\Models\Club\ClubEventDetails::class, \App\Policies\Club\ClubEventDetailsPolicy::class);
        Gate::policy(\App\Models\Club\ClubAttendanceSheet::class, \App\Policies\Club\ClubAttendanceSheetPolicy::class);
        Gate::policy(\App\Models\Club\ClubGradingSystem::class, \App\Policies\Club\ClubGradingSystemPolicy::class);
        Gate::policy(\App\Models\Club\ClubExamOffer::class, \App\Policies\Club\ClubExamOfferPolicy::class);
        Gate::policy(\App\Models\Club\ClubFeeAccount::class, \App\Policies\Club\ClubFeeAccountPolicy::class);
        Gate::policy(\App\Models\Club\ClubSportProfile::class, \App\Policies\Club\ClubSportProfilePolicy::class);
        Gate::policy(\App\Models\Club\ClubResource::class, \App\Policies\Club\ClubResourcePolicy::class);
        Gate::policy(\App\Models\Club\ClubHorse::class, \App\Policies\Club\ClubHorsePolicy::class);
        Gate::policy(\App\Models\Club\ClubPerformance::class, \App\Policies\Club\ClubPerformancePolicy::class);
        Gate::policy(\App\Models\Club\ClubAttendanceRequirement::class, \App\Policies\Club\ClubAttendanceRequirementPolicy::class);
        // „Mein Verein“ (MVP-845): verknüpftes Mitglied oder aktive Vertretung — unabhängig von club.*-Rechten.
        Gate::define('club-my', static fn(\App\Models\Platform\User $user): bool => app(\App\Services\Club\ClubPortalContext::class)->hasSubjects($user)
            || \App\Models\Club\ClubFeeAccount::query()->where('user_id', $user->id)->exists());

        // Provisionen (Feature 146).
        Gate::policy(\App\Models\Sales\CommissionRule::class, \App\Policies\Sales\CommissionRulePolicy::class);
        Gate::policy(\App\Models\Sales\CommissionSettlementRun::class, \App\Policies\Sales\CommissionSettlementRunPolicy::class);

        // Trainingsmanagement (Feature 145).
        Gate::policy(\App\Models\Training\TrainingCourse::class, \App\Policies\Training\TrainingCoursePolicy::class);
        Gate::policy(\App\Models\Learning\LearningCourse::class, \App\Policies\Learning\LearningCoursePolicy::class);
        Gate::policy(\App\Models\Training\TrainingRequirement::class, \App\Policies\Training\TrainingRequirementPolicy::class);
        Gate::policy(\App\Models\Training\TrainingAssignment::class, \App\Policies\Training\TrainingAssignmentPolicy::class);
        Gate::policy(\App\Models\Communication\ExternalParticipant::class, \App\Policies\Communication\ExternalParticipantPolicy::class);
        Gate::policy(DutyPlan::class, DutyPlanPolicy::class);
        Gate::policy(CoverageRequirement::class, CoverageRequirementPolicy::class);
        Gate::policy(Milestone::class, MilestonePolicy::class);
        Gate::policy(Qualification::class, QualificationPolicy::class);
        Gate::policy(ScheduledShift::class, ScheduledShiftPolicy::class);
        Gate::policy(ShiftType::class, ShiftTypePolicy::class);
        Gate::policy(Task::class, TaskPolicy::class);
        Gate::policy(TimeEntry::class, TimeEntryPolicy::class);
        Gate::policy(Timesheet::class, TimesheetPolicy::class);
        Gate::policy(Material::class, MaterialPolicy::class);
        Gate::policy(Asset::class, AssetPolicy::class);
        Gate::policy(Software::class, SoftwarePolicy::class);
        Gate::policy(\App\Models\Asset\Permit::class, \App\Policies\Asset\PermitPolicy::class);
        Gate::policy(Site::class, SitePolicy::class);
        Gate::policy(Building::class, BuildingPolicy::class);
        Gate::policy(Floor::class, FloorPolicy::class);
        Gate::policy(MaintenancePlan::class, MaintenancePlanPolicy::class);
        Gate::policy(ServiceTicket::class, ServiceTicketPolicy::class);
        Gate::policy(\App\Models\ServiceTicket\SlaViolation::class, \App\Policies\ServiceTicket\SlaViolationPolicy::class);
        Gate::policy(KeyHandover::class, KeyHandoverPolicy::class);
        Gate::policy(MeterReading::class, MeterReadingPolicy::class);
        Gate::policy(NumberFormat::class, NumberFormatPolicy::class);
        Gate::policy(MaterialUsage::class, MaterialUsagePolicy::class);
        Gate::policy(WorkSchedule::class, WorkSchedulePolicy::class);
        Gate::policy(ActivityCategory::class, ActivityCategoryPolicy::class);
        Gate::policy(TravelLog::class, TravelLogPolicy::class);
        Gate::policy(UserGroup::class, UserGroupPolicy::class);
        Gate::policy(FlexEligibility::class, FlexEligibilityPolicy::class);
        Gate::policy(Event::class, EventPolicy::class);
        Gate::policy(EventCategory::class, EventCategoryPolicy::class);
        Gate::policy(Expense::class, ExpensePolicy::class);
        Gate::policy(ExpenseCategory::class, ExpenseCategoryPolicy::class);
        Gate::policy(PerDiemTrip::class, PerDiemTripPolicy::class);
        Gate::policy(PerDiemRate::class, PerDiemRatePolicy::class);
        Gate::policy(Room::class, RoomPolicy::class);
        Gate::policy(OpenIssue::class, OpenIssuePolicy::class);
        Gate::policy(\App\Models\Customer\CustomerQuery::class, \App\Policies\Customer\CustomerQueryPolicy::class);
        Gate::policy(\App\Models\Customer\CustomerIntake::class, \App\Policies\Customer\CustomerIntakePolicy::class);
        Gate::policy(\App\Models\Safety\SafetyEvent::class, \App\Policies\Safety\SafetyEventPolicy::class);
        Gate::policy(\App\Models\Notification\NotificationRule::class, \App\Policies\Notification\NotificationRulePolicy::class);
        Gate::policy(\App\Models\Surcharge\SurchargeRule::class, \App\Policies\Surcharge\SurchargeRulePolicy::class);
        Gate::policy(CommunicationNote::class, CommunicationNotePolicy::class);
        Gate::policy(\App\Models\Document\Document::class, \App\Policies\Document\DocumentPolicy::class);
        Gate::policy(\App\Models\Knowledge\KnowledgeArticle::class, \App\Policies\Knowledge\KnowledgeArticlePolicy::class);
        Gate::policy(\App\Models\Knowledge\ContentCollection::class, \App\Policies\Knowledge\ContentCollectionPolicy::class);
        Gate::policy(\App\Models\Form\FormTemplate::class, \App\Policies\Form\FormTemplatePolicy::class);
        Gate::policy(\App\Models\Form\FormSubmission::class, \App\Policies\Form\FormSubmissionPolicy::class);
        Gate::policy(Protocol::class, ProtocolPolicy::class);
        Gate::policy(ProcedureTemplate::class, ProcedureTemplatePolicy::class);
        Gate::policy(ProcedureRun::class, ProcedureRunPolicy::class);
        Gate::policy(ProcedureBackupProof::class, ProcedureBackupProofPolicy::class);
        Gate::policy(ProcedureDeviation::class, ProcedureDeviationPolicy::class);
        Gate::policy(Classification::class, ClassificationPolicy::class);
        Gate::policy(ClassificationRequirement::class, ClassificationRequirementPolicy::class);
        Gate::policy(MonthClosure::class, MonthClosurePolicy::class);
        Gate::policy(TimeCorrectionRequest::class, TimeCorrectionRequestPolicy::class);
        Gate::policy(TimeExport::class, TimeExportPolicy::class);
        Gate::policy(\App\Models\Platform\UserBookmark::class, \App\Policies\Platform\UserBookmarkPolicy::class);
        Gate::policy(\App\Models\Platform\UserFilterPreset::class, \App\Policies\Platform\UserFilterPresetPolicy::class);
        Gate::policy(Supplier::class, \App\Policies\Supplier\SupplierPolicy::class);
        Gate::policy(\App\Models\Privacy\ProcessingActivity::class, \App\Policies\Privacy\ProcessingActivityPolicy::class);
        Gate::policy(\App\Models\Privacy\DataSubjectRequest::class, \App\Policies\Privacy\DataSubjectRequestPolicy::class);
        Gate::policy(\App\Models\Privacy\Processor::class, \App\Policies\Privacy\ProcessorPolicy::class);
        Gate::policy(\App\Models\Privacy\ProcessingAgreement::class, \App\Policies\Privacy\ProcessingAgreementPolicy::class);
        Gate::policy(\App\Models\Privacy\Incident::class, \App\Policies\Privacy\IncidentPolicy::class);
        Gate::policy(\App\Models\Privacy\Dpia::class, \App\Policies\Privacy\DpiaPolicy::class);
        Gate::policy(\App\Models\Privacy\TechnicalMeasure::class, \App\Policies\Privacy\TechnicalMeasurePolicy::class);
        Gate::policy(\App\Models\Privacy\JointControllerAgreement::class, \App\Policies\Privacy\JointControllerAgreementPolicy::class);
        Gate::policy(\App\Models\Privacy\ComplianceFinding::class, \App\Policies\Privacy\ComplianceFindingPolicy::class);
        Gate::policy(\App\Models\Finance\BillingTransfer::class, \App\Policies\Finance\BillingTransferPolicy::class);
        Gate::policy(\App\Models\Finance\ExternalInvoice::class, \App\Policies\Finance\ExternalInvoicePolicy::class);
        Gate::policy(\App\Models\Finance\BankAccount::class, \App\Policies\Finance\BankAccountPolicy::class);
        Gate::policy(\App\Models\Finance\BankStatement::class, \App\Policies\Finance\BankStatementPolicy::class);
        Gate::policy(\App\Models\Finance\BankTransaction::class, \App\Policies\Finance\BankTransactionPolicy::class);
        Gate::policy(\App\Models\Finance\DatevBookingBatch::class, \App\Policies\Finance\DatevBookingBatchPolicy::class);

        // manage-members: Org-Admin darf Mitglieder der eigenen Org verwalten
        Gate::define('manage-members', [OrganizationPolicy::class, 'manageMembers']);

        // manage-access: Verwaltung des Rechte-Bereichs über die feingranulare
        // Permission access.manage, damit auch dedizierte Rechte-Verwalter ohne
        // Org-Admin-Rolle adressierbar sind.
        Gate::define('manage-access', static function (User $user): bool {
            return $user->isAdmin() || $user->hasEffectivePermission('access.manage');
        });

        // manage-plugins: Plugin-Verwaltung + Fehler-Inbox (Review 2026-08, W1c).
        // Route-Middleware `can:manage-plugins` schützt auch künftig ergänzte
        // Controller-Methoden — der frühere Inline-Guard war pro Methode zu vergessen.
        Gate::define('manage-plugins', static function (User $user): bool {
            return $user->isAdmin() && $user->organization_id !== null;
        });

        // Sekundärer Gate::before-Hook: berücksichtigt zusätzlich via Gruppen
        // geerbte Permissions (Spaties eigener Hook prüft nur direkte + über die
        // eigene Rolle erlangte). Nur bei ability mit '.', damit keine
        // Ressource-Policies kurzgeschlossen werden.
        Gate::before(static function (User $user, string $ability): ?bool {
            if (! str_contains($ability, '.')) {
                return null;
            }

            // `platform.*` gehört dem Betreiber — und nur ihm (Sicherheitsscan
            // 2026-08-23, S-02). Seit die org-lokale admin-Rolle diese Rechte
            // nicht mehr trägt, ist das Kennzeichen `is_platform_admin` die
            // Quelle: sonst verlöre ein Betreiber, der nur die admin-Rolle
            // seiner eigenen Organisation hat, den Zugang zu seinen eigenen
            // Betriebsseiten.
            if (str_starts_with($ability, 'platform.') && $user->isGlobalAdmin()) {
                return true;
            }

            return $user->hasEffectivePermission($ability) ? true : null;
        });

        $this->configureRateLimiters();

        $this->registerStopwatchViewComposer();
        $this->registerAttendanceViewComposer();
        $this->registerDateRangeViewComposer();
        $this->registerBrandingViewComposer();
        $this->registerReminderViewComposer();
        $this->registerJsTranslationsViewComposer();
        $this->registerBookmarksViewComposer();
        $this->registerInventoryTabsViewComposer();
        $this->registerDashboardWidgets();

        Password::defaults(function () {
            $rule = Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols();

            return $this->app->environment('production')
                ? $rule->uncompromised()
                : $rule;
        });
    }

    private function configureRateLimiters(): void {
        RateLimiter::for('login', function (Request $request) {
            $email = (string) $request->input('email', $request->input('username', ''));

            return [
                Limit::perMinute(5)->by(strtolower($email) . '|' . $request->ip()),
                Limit::perMinute(20)->by($request->ip()),
            ];
        });

        RateLimiter::for('register', fn(Request $request) => Limit::perMinute(3)->by($request->ip()));

        // Sanctum-API (Sicherheitsscan 2026-08-23, S-58): gedrosselt wird je
        // Token-Inhaber, nicht je IP — mehrere Nutzer hinter einer NAT-Adresse
        // sollen sich nicht gegenseitig aussperren, und ein einzelner Token
        // soll den Server nicht allein auslasten. Ohne Nutzer (abgelaufener
        // Token) bleibt die IP als Schlüssel.
        RateLimiter::for('api', fn(Request $request) => Limit::perMinute(120)->by(
            $request->user()?->getAuthIdentifier() !== null
                ? 'api:u' . $request->user()->getAuthIdentifier()
                : 'api:i' . $request->ip()
        ));

        // Passwort-vergessen (S-45): das IP-Limit allein verhindert kein
        // Mail-Bombing einer einzelnen Adresse über wechselnde Adressen. Der
        // Schlüssel ist gehasht, damit keine Klartext-Adresse im Cache landet.
        RateLimiter::for('password-forgot', fn(Request $request) => [
            Limit::perHour(3)->by('pwf:' . CryptoHelper::hash(mb_strtolower((string) $request->input('email')), HashAlgorithm::SHA1)),
            Limit::perMinute(6)->by($request->ip()),
        ]);

        // Hinweisgeber-Portal (Abschnitt 19): Anzeige moderat, Absenden streng.
        // IP nur als kurzlebiger, gehashter Cache-Key (datensparsam) – nie im
        // Fachmodell gespeichert.
        RateLimiter::for('wb-view', fn(Request $request) => Limit::perMinute(30)->by('wbv:' . CryptoHelper::hash((string) $request->ip(), HashAlgorithm::SHA1)));
        RateLimiter::for('wb-submit', fn(Request $request) => Limit::perMinute(5)->by('wbs:' . CryptoHelper::hash((string) $request->ip(), HashAlgorithm::SHA1)));
        // Postfach-Login: streng gegen Brute-Force des Geheimnisses.
        RateLimiter::for('wb-login', fn(Request $request) => [
            Limit::perMinute(5)->by('wbl:' . CryptoHelper::hash((string) $request->ip(), HashAlgorithm::SHA1)),
            Limit::perHour(30)->by('wblh:' . CryptoHelper::hash((string) $request->ip(), HashAlgorithm::SHA1)),
        ]);
        // Betroffenen-Selbstmeldeportal (Feature 043, MVP-728): Ansicht
        // moderat, Absenden streng — jede Anfrage loest eine Mail an eine frei
        // eingegebene Adresse aus, deshalb zusaetzlich ein Stundenlimit.
        RateLimiter::for('dsar-view', fn(Request $request) => Limit::perMinute(30)->by('dsv:' . CryptoHelper::hash((string) $request->ip(), HashAlgorithm::SHA1)));
        RateLimiter::for('dsar-submit', fn(Request $request) => [
            Limit::perMinute(3)->by('dss:' . CryptoHelper::hash((string) $request->ip(), HashAlgorithm::SHA1)),
            Limit::perHour(10)->by('dssh:' . CryptoHelper::hash((string) $request->ip(), HashAlgorithm::SHA1)),
        ]);
        // Öffentlicher Karrierebereich (MVP-437): Ansicht großzügig, Bewerbungs-
        // eingang streng gegen Massensendungen — gehashte IP als Cache-Key.
        // Legacy-Callcenter (Sicherheitsaudit 2026-09-13): Der Controller
        // begrenzt je Benutzername; hier kommt die fehlende Schranke gegen
        // Passwort-Spraying ueber viele Namen von einer Adresse dazu.
        RateLimiter::for('legacy-login', fn (Request $request) => Limit::perMinute(20)->by('lcc:' . $request->ip()));

        // SCIM (Sicherheitsaudit 2026-09-13): Der Verzeichnis-Stack lief ohne
        // jede Drossel. Jeder fehlgeschlagene Versuch schreibt eine Zeile ins
        // Sicherheitsprotokoll — unbegrenzte Versuche sind damit zugleich
        // Token-Raten und ein Weg, die Datenbank vollzuschreiben.
        RateLimiter::for('scim', fn (Request $request) => [
            Limit::perMinute(120)->by('scim:' . $request->ip()),
            Limit::perMinute(600)->by('scim-global'),
        ]);

        RateLimiter::for('careers-view', fn(Request $request) => Limit::perMinute(30)->by('crv:' . CryptoHelper::hash((string) $request->ip(), HashAlgorithm::SHA1)));
        // Oeffentlicher OCI-Punchout-Katalog (Feature 099, MVP-457): Browse
        // grosszuegig (Katalog-Blaettern), der Credential-Einstieg streng gegen
        // Brute-Force — gehashte IP als Cache-Key (datensparsam).
        RateLimiter::for('b2b-view', fn(Request $request) => Limit::perMinute(60)->by('b2bv:' . CryptoHelper::hash((string) $request->ip(), HashAlgorithm::SHA1)));
        RateLimiter::for('b2b-login', fn(Request $request) => [
            Limit::perMinute(5)->by('b2bl:' . CryptoHelper::hash((string) $request->ip(), HashAlgorithm::SHA1)),
            Limit::perHour(30)->by('b2blh:' . CryptoHelper::hash((string) $request->ip(), HashAlgorithm::SHA1)),
        ]);
        RateLimiter::for('careers-submit', fn(Request $request) => [
            Limit::perMinute(5)->by('crs:' . CryptoHelper::hash((string) $request->ip(), HashAlgorithm::SHA1)),
            Limit::perHour(20)->by('crsh:' . CryptoHelper::hash((string) $request->ip(), HashAlgorithm::SHA1)),
        ]);

        // Portal-Rückfragen (MVP-512): angemeldete Portalbenutzer, gegen
        // Kommentar-Flut gedeckelt — Schlüssel ist der Portal-Account.
        RateLimiter::for('portal-query', function (Request $request) {
            $userId = (string) ($request->user('customer')?->getAuthIdentifier() ?? 'guest');

            return [
                Limit::perMinute(5)->by('pq:' . $userId),
                Limit::perHour(30)->by('pqh:' . $userId),
            ];
        });

        RateLimiter::for('password', function (Request $request) {
            $userId = (string) ($request->user()?->getAuthIdentifier() ?? 'guest');

            return [
                Limit::perMinute(5)->by('pwd:' . $userId . '|' . $request->ip()),
                Limit::perHour(20)->by('pwd:' . $userId),
            ];
        });

        // Zeiterfassungs-Webhooks (Feature 124, MVP-613): unauthentifizierter
        // Endpunkt, deshalb gedrosselt. Verlorene Aufrufe heilt das Polling.
        // Zusätzlich ein GLOBALES Limit (Sicherheitsscan 2026-08-23, S-57):
        // der Endpunkt ist unauthentifiziert, und ein IP-Limit allein hält
        // niemanden auf, der aus vielen Quellen kommt. Die Zuordnung läuft
        // seit S-57 zwar über einen Index statt über das Entschlüsseln aller
        // Mandanten-Einstellungen — eine Obergrenze gehört trotzdem dazu.
        RateLimiter::for('time-tracking-webhook', fn (Request $request) => [
            Limit::perMinute(120)->by('ttwh:' . $request->ip()),
            Limit::perMinute(600)->by('ttwh:global'),
        ]);

        // Sessionlose Token-Ingest-Endpunkte (CTI-Webhook, Stempelterminal,
        // Standort-Push; Bauturbo Welle D): pro-IP großzügig (240/min ≈ 4/s) für
        // reale Geräte-/Batch-Bursts, aber gegen Token-Brute-Force auf den
        // Pfad-Token gedeckelt.
        RateLimiter::for('webhook-ingest', fn(Request $request) => Limit::perMinute(240)->by('whi:' . $request->ip()));

        // cmi5-LRS (Feature 149): Eine AU schickt in Spitzen viele Statements, eine
        // Schulung hinter einem NAT viele AUs zugleich — großzügig je IP; die
        // eigentliche Schranke ist der Sitzungstoken.
        RateLimiter::for('cmi5-lrs', fn(Request $request) => Limit::perMinute(1200)->by('c5l:' . CryptoHelper::hash((string) $request->ip(), HashAlgorithm::SHA1)));

        // Probelauf des Zonen-Editors (Sicherheitsaudit 2026-10-21, pub-3): bis zu
        // 30 Belege mit Textlayer bzw. OCR je Aufruf — je Person begrenzt.
        RateLimiter::for('recognition-trial', fn(Request $request) => Limit::perMinute(6)->by('rtr:' . ($request->user()?->getAuthIdentifier() ?? $request->ip())));

        // Stempelterminal-Ingest (MVP-516): zusätzlich zum IP-Limit ein
        // Limit je Gerätetoken — ein amoklaufendes/kopiertes Terminal drosselt
        // nur sich selbst, nicht den ganzen Standort hinter einem NAT.
        RateLimiter::for('terminal-ingest', fn(Request $request) => [
            Limit::perMinute(240)->by('whi:' . $request->ip()),
            Limit::perMinute(120)->by('term:' . \CommonToolkit\Helper\Data\CryptoHelper::hash((string) $request->route('token'))),
        ]);

        // @feature('code') Blade-Direktive (Folge zu MVP-047): Kurzform für
        // @if (app(FeatureFlagResolver::class)->isEnabled('code')); @endfeature.
        \Illuminate\Support\Facades\Blade::if('feature', function (string $code): bool {
            return app(\App\Services\Licensing\FeatureFlagResolver::class)->isEnabled($code);
        });

        // Endet TLS vor dem Webserver und fehlt TRUSTED_PROXIES, sieht PHP nur
        // http — erzeugte http-URLs blockt der Browser als Mixed Content.
        if (str_starts_with((string) config('app.url'), 'https://')) {
            \Illuminate\Support\Facades\URL::forceScheme('https');
        }

        // Pro-Request-Nonce für @vite-Script-Tags; derselbe Nonce dient
        // Inline-Scripts (@cspNonce) und dem CSP-Header.
        \Illuminate\Support\Facades\Vite::useCspNonce();

        // @cspNonce → nonce="..."-Attribut für Inline-<script>-Tags (CSP).
        \Illuminate\Support\Facades\Blade::directive('cspNonce', static function (): string {
            return "<?php \$__n = \\Illuminate\\Support\\Facades\\Vite::cspNonce(); echo \$__n ? 'nonce=\"'.e(\$__n).'\"' : ''; ?>";
        });
    }

    /**
     * Stellt dem App-Layout den laufenden Stoppuhr-Eintrag als $stopwatchEntry
     * bereit. Fängt DB-/Infrastruktur-Fehler ab, damit Fehler- und Login-Seite
     * auch bei nicht erreichbarer Datenbank rendern.
     */
    private function registerStopwatchViewComposer(): void {
        View::composer('layouts.app', function ($view): void {
            $entry = null;
            try {
                $user = Auth::user();
                if ($user instanceof User) {
                    $entry = app(Stopwatch::class)->current($user);
                }
            } catch (\Throwable $e) {
                report($e);
                $entry = null;
            }
            $view->with('stopwatchEntry', $entry);
        });
    }

    /**
     * Stellt dem App-Layout die offene Stempelung als $attendanceCurrent
     * bereit (Live-Timer + Clock-in/out im Header-Widget).
     */
    private function registerAttendanceViewComposer(): void {
        View::composer('layouts.app', function ($view): void {
            $current = null;
            try {
                $user = Auth::user();
                if ($user instanceof User) {
                    $current = app(AttendanceClockService::class)->current($user);
                }
            } catch (\Throwable $e) {
                report($e);
                $current = null;
            }
            $view->with('attendanceCurrent', $current);
        });
    }

    /**
     * Stellt dem App-Layout die Smart-Reminder ({@see ReminderService::for()})
     * als `$reminderItems` bereit; bei Fehlern leere Liste (Fehlerseite rendert).
     */
    private function registerReminderViewComposer(): void {
        View::composer('layouts.app', function ($view): void {
            $items = [];
            try {
                $user = Auth::user();
                if ($user instanceof User) {
                    // 3–5 Count-Queries je Seitenaufruf (Vollscan 2026-08-23, A7):
                    // je Nutzer + Locale eine Minute cachen — Erinnerungen sind
                    // keine Echtzeitdaten.
                    // Als Arrays, der Cache liest keine Objekte zurück (Schlüssel „2“: Altbestand mit Objekten läuft aus).
                    $items = \Illuminate\Support\Facades\Cache::remember(
                        'reminders:2:' . (int) $user->id . ':' . app()->getLocale(),
                        \App\Services\Navigation\NavigationRegistry::BADGE_TTL,
                        static fn (): array => array_map(static fn (ReminderItem $item): array => $item->toArray(), app(ReminderService::class)->for($user)),
                    );
                }
            } catch (\Throwable $e) {
                report($e);
                $items = [];
            }
            $view->with('reminderItems', $items);
        });
    }

    /**
     * Stellt dem App-Layout die flachen JS-Übersetzungen
     * ({@see JsTranslationProvider}) als `$jsTranslations` für den
     * Client-Side-`__()`-Helper bereit.
     */
    private function registerJsTranslationsViewComposer(): void {
        View::composer('layouts.app', function ($view): void {
            try {
                $translations = app(JsTranslationProvider::class)->all();
            } catch (\Throwable $e) {
                report($e);
                $translations = [];
            }
            $view->with('jsTranslations', $translations);
        });
    }

    private function registerDateRangeViewComposer(): void {
        View::composer(['layouts.app', 'components.header-date-range'], function ($view): void {
            try {
                $range = app(DateRangeContext::class)->current();
            } catch (\Throwable $e) {
                report($e);
                $now = \App\Support\Tz::today();
                $range = [
                    'from' => $now->startOfMonth(),
                    'to' => $now->endOfMonth(),
                    'preset' => DateRangeContext::PRESET_THIS_MONTH,
                    'label' => __('Dieser Monat'),
                    'unit' => 'month',
                    'isoWeekLabel' => null,
                ];
            }
            $view->with('globalDateRange', $range);
        });
    }

    /**
     * Stellt allen Layout- und PDF-Views den BrandingService als `$branding`
     * bereit (kein eigenes resolve nötig).
     */
    private function registerBrandingViewComposer(): void {
        View::composer(['layouts.*', 'auth.*', 'customer.layout', 'pdf.*', 'reports.pdf.*', 'reports.drilldown.pdf.*', 'components.pdf-layout', 'components.guest-header'], function ($view): void {
            try {
                $branding = app(BrandingService::class);
            } catch (\Throwable $e) {
                report($e);
                $branding = null;
            }
            $view->with('branding', $branding);
        });

        // ThemeService als `$theme` für das App-Layout (Theme-Injektion +
        // Anti-Flash-Seed), die Auth-Seiten und das Kundenportal (MVP-1241).
        // PDFs nutzen kein Runtime-Theme.
        View::composer(['layouts.*', 'auth.*', 'customer.layout'], function ($view): void {
            try {
                $theme = app(\App\Services\UI\ThemeService::class);
            } catch (\Throwable $e) {
                report($e);
                $theme = null;
            }
            $view->with('theme', $theme);
        });
    }

    /** Stellt dem App-Layout die Lesezeichen des Users als `$userBookmarks` bereit (Phase H). */
    /**
     * Lager-Reiterleiste (Entscheidung 2026-10-06): Sichtbarkeit je Recht und
     * Zahl der offenen Konflikte mit Fremdsystemen — eine Abfrage für alle
     * Lager-Seiten statt je Controller. Gezählt werden die Arten, die der
     * Nutzer in der Liste auch sieht.
     */
    private function registerInventoryTabsViewComposer(): void {
        View::composer('inventory._tabs', static function ($view): void {
            $user = Auth::user();
            $types = $user instanceof User ? \App\Models\Integration\PendingExternalConflict::typesVisibleTo($user) : [];
            $open = $types !== [] && $user->organization_id !== null
                ? \App\Models\Integration\PendingExternalConflict::query()
                    ->where('organization_id', $user->organization_id)
                    ->whereIn('conflict_type', $types)
                    ->where('status', \App\Enums\Integration\ExternalConflictStatus::Open)
                    ->count()
                : 0;
            $view->with('inventoryTabs', [
                'canViewInventory' => $user instanceof User && ($user->can(\App\Enums\User\Permission::InventoryViewAny->value) || $user->can(\App\Enums\User\Permission::InventoryConfigure->value)),
                'canViewConflicts' => $types !== [],
                'openConflicts' => $open,
            ]);
        });
    }

    private function registerBookmarksViewComposer(): void {
        View::composer('layouts.app', function ($view): void {
            $user = Auth::user();
            $bookmarks = $user instanceof User ? $user->bookmarks()->get() : collect();
            $view->with('userBookmarks', $bookmarks);
        });
    }

    /**
     * Registriert die Dashboard-Kacheln.
     *
     * Seit dem Umbau des Dashboards (2026-08) sind auch die vormals fest
     * verdrahteten Blöcke (KPI-Zeile, Tabs Überblick/Aufgaben/Aktivität/
     * Finanzen) Kacheln — dadurch kann jeder Nutzer sie unter „Dashboard
     * anpassen" ausblenden und umsortieren, und Organisationen können eine
     * Vorgabe setzen. Reihenfolge hier ist unerheblich; die Vorgabe-Position
     * liefert Widget::defaultOrder().
     */
    private function registerDashboardWidgets(): void {
        /** @var \App\Dashboard\WidgetRegistry $registry */
        $registry = $this->app->make(\App\Dashboard\WidgetRegistry::class);

        foreach ([
            // Überblick
            \App\Dashboard\Widgets\WorkQueueWidget::class,
            \App\Dashboard\Widgets\OnboardingWidget::class,
            \App\Dashboard\Widgets\PersonalOnboardingWidget::class,
            \App\Dashboard\Widgets\PersonalKpisWidget::class,
            \App\Dashboard\Widgets\TeamKpisWidget::class,
            \App\Dashboard\Widgets\TodayShiftsWidget::class,
            \App\Dashboard\Widgets\UpcomingShiftsWidget::class,
            \App\Dashboard\Widgets\ScheduledShiftsWidget::class,
            \App\Dashboard\Widgets\RecentEmergenciesWidget::class,
            \App\Dashboard\Widgets\BookmarksWidget::class,

            // Zeit
            \App\Dashboard\Widgets\AttendanceClockWidget::class,
            \App\Dashboard\Widgets\StopwatchWidget::class,
            \App\Dashboard\Widgets\FlexBalanceWidget::class,
            \App\Dashboard\Widgets\TimeAccountsWidget::class,
            \App\Dashboard\Widgets\TimeCorrectionsWidget::class,

            // Aufgaben & Aktivität
            \App\Dashboard\Widgets\RemindersWidget::class,
            \App\Dashboard\Widgets\OpenIssuesWidget::class,
            \App\Dashboard\Widgets\RecentEntriesWidget::class,
            \App\Dashboard\Widgets\RecentCommentsWidget::class,
            \App\Dashboard\Widgets\RecentAttachmentsWidget::class,
            \App\Dashboard\Widgets\TeamActivityWidget::class,
            \App\Dashboard\Widgets\KanbanStatusWidget::class,
            // Interne Prüfung der Aufträge (Feature 198, MVP-1636).
            \App\Dashboard\Widgets\OrderReviewWidget::class,
            // Phase 206: Routinen/Stapel (Feature 212, MVP-2053) — Stapel „Zu vergeben“, nur mit Schalter.
            \App\Dashboard\Widgets\OrderStackWidget::class,
            // Phase 206: Ansprechpartner je Bereich (Feature 217, MVP-2067) — Geburtstage diese Woche, nur mit Schalter.
            \App\Dashboard\Widgets\BirthdaysWidget::class,
            // Aufnahmen je Stufe (Feature 200, MVP-1641).
            \App\Dashboard\Widgets\LeadIntakesWidget::class,
            // Leistungsplan: offene Perioden der zuständigen Person (Feature 199, MVP-1639).
            \App\Dashboard\Widgets\MyPeriodsWidget::class,
            \App\Dashboard\Widgets\ServiceTicketsWidget::class,
            \App\Dashboard\Widgets\ChatUnreadWidget::class,
            \App\Dashboard\Widgets\ApprovalsWidget::class,

            // Finanzen
            \App\Dashboard\Widgets\FinanceWidget::class,
            \App\Dashboard\Widgets\VacationFlexWidget::class,
            \App\Dashboard\Widgets\DocumentChainWidget::class,
            \App\Dashboard\Widgets\OpenTimesWidget::class,
            \App\Dashboard\Widgets\OpenItemsWidget::class,
            \App\Dashboard\Widgets\FinanceMovementsWidget::class,
            \App\Dashboard\Widgets\ResalePeriodsWidget::class,
            \App\Dashboard\Widgets\TaxFilingsWidget::class,

            // Fristen & Betrieb
            \App\Dashboard\Widgets\AssetComplianceWidget::class,
            \App\Dashboard\Widgets\AssetBlocksWidget::class,
            \App\Dashboard\Widgets\EarlyWarningsWidget::class,
            \App\Dashboard\Widgets\ContractDeadlinesWidget::class,
            \App\Dashboard\Widgets\LeasingDeadlinesWidget::class,
            \App\Dashboard\Widgets\SafetyDueWidget::class,
            \App\Dashboard\Widgets\TrainingDueWidget::class,
            // Lernplattform (Feature 149, MVP-789): eigene Schulungen, Bewertungs-Rückstand.
            \App\Dashboard\Widgets\LearningDueWidget::class,
            \App\Dashboard\Widgets\LearningGradingQueueWidget::class,
            \App\Dashboard\Widgets\DataProtectionWidget::class,
            \App\Dashboard\Widgets\OperationsTasksWidget::class,
            \App\Dashboard\Widgets\IntegrationInboxWidget::class,
            \App\Dashboard\Widgets\BackupStatusWidget::class,
            \App\Dashboard\Widgets\PluginHealthWidget::class,
        ] as $widget) {
            $registry->register($this->app->make($widget));
        }
    }
}
