<?php
/*
 * Created on   : Wed Apr 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : web.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

use App\Http\Controllers\Absence\{SickLeaveController, VacationController, VacationEntitlementController};
use App\Http\Controllers\Admin\Access\{AccessHubController, MemberController as AccessMemberController, PermissionController as AccessPermissionController, RoleController as AccessRoleController, UserGroupController as AccessUserGroupController};
use App\Http\Controllers\Admin\{AutomationRuleController, BackupHeartbeatController, BackupStatusController, BranchProfileController, ClassificationController, ClassificationRequirementController, ComponentsController, DemoTenantController, DiagnosticsController, EntryTypeController, ExpenseCategoryController, ImportController, InvoiceMailTemplateController, LicenseAdminController, MaintenanceWindowController, MetricsController, OperationsTaskController, PerDiemRateController, PluginController as AdminPluginController, PluginErrorController as AdminPluginErrorController, PrivacyController, ProblemReportInboxController, SchedulerController, SecurityController, SessionController, SettingsController, SupportAccessAuditController, SupportAccessGrantController, SupportImpersonationController, SupportReportController};
use App\Http\Controllers\Archive\ArchiveController;
use App\Http\Controllers\Article\ProductController;
use App\Http\Controllers\Asset\{AssetCheckoutController, AssetDefectController, MaintenancePlanController};
use App\Http\Controllers\Asset\{AssetController, SoftwareController, SoftwareInstallationController};
use App\Http\Controllers\Attachments\AttachmentController;
use App\Http\Controllers\Audit\AuditLogController;
use App\Http\Controllers\Auth\{AccountPasswordController, ApiTokenController, TwoFactorController};
use App\Http\Controllers\Auth\{LoginController, PasswordResetController, TenantRegistrationController, TwoFactorChallengeController};
use App\Http\Controllers\Calendar\{AvailabilityController, CalendarFeedController, EventCategoryController, EventController, EventParticipantController, IcsFeedController};
use App\Http\Controllers\Calendar\HolidayController;
use App\Http\Controllers\Classification\{ActivityCategoryController, TagController};
use App\Http\Controllers\Communication\{CommentController, CommunicationNoteController, ExternalParticipantController, PublicExternalParticipantController};
use App\Http\Controllers\Customer\{CustomerController, CustomerMergeController, CustomerQueryController, ForeignCustomerController};
use App\Http\Controllers\Dashboard\DashboardController;
use App\Http\Controllers\Diary\{DiaryCaseFileController, DiaryController, DiaryExportController, DiaryLifecycleController, EmergencyAssignmentController, OnCallShiftController, OpenIssueController, QuickBookController};
use App\Http\Controllers\Facility\RoomController;
use App\Http\Controllers\Finance\CashRegisterController;
use App\Http\Controllers\Fleet\{EnergyLogController, VehicleController};
use App\Http\Controllers\Help\HelpController;
use App\Http\Controllers\Hr\QualificationController;
use App\Http\Controllers\Integration\SyncCommandController;
use App\Http\Controllers\Invoicing\{InvoiceController, InvoiceScheduleController, InvoiceSupportingDocumentController};
use App\Http\Controllers\Isms\PublicAuditPackageController;
use App\Http\Controllers\KeyHandover\KeyHandoverController;
use App\Http\Controllers\Licensing\LicenseController;
use App\Http\Controllers\Material\MaterialController;
use App\Http\Controllers\MeterReading\MeterReadingController;
use App\Http\Controllers\Payroll\PayrollController;
use App\Http\Controllers\Platform\{GeocodeController, HomeController, LocaleController, OnboardingController, OrgMemberController, OrganizationController, OrganizationSwitchController, ProfileController, PushSubscriptionController, TeamController, UserBookmarkController};
use App\Http\Controllers\Print\PrintController;
use App\Http\Controllers\Project\{KanbanController, MilestoneController, ProjectBillingRuleController, ProjectController, ProjectMergeController, ProjectRecurrenceRuleController, TaskController};
use App\Http\Controllers\Protocol\{ProtocolController, PublicProtocolSignatureController, PublicSignatureController};
use App\Http\Controllers\Reporting\{AbsencesReportController, AssetAnalysisReportController, AttendanceReportController, AuditActivityReportController, BillingReportController, CoverageReportController, CustomerAnalysisReportController, CustomerProjectReportController, EconomicsReportController, EntryTypeAnalysisReportController, EntryTypeDrilldownReportController, ExpenseReportController, ExternalPayoutReportController, FleetReportController, MaterialReportController, MonthByUserTeamReportController, MyMonthReportController, MyYearReportController, OnCallReportController, OperationsReportController, ProjectDetailsReportController, ProjectInactiveReportController, QualificationReportController, SicknessReportController, WeekByUserReportController, WorkBalanceReportController};
use App\Http\Controllers\Safety\SafetyEventController;
use App\Http\Controllers\Schedule\{CoverageRequirementController, DispatchBoardController, DispatchController, DutyController, DutyPlanController, ScheduleController, ScheduleImportController, ScheduledShiftController, ShiftExchangeController, ShiftTypeController};
use App\Http\Controllers\Schedule\{TourController, VehicleReservationController};
use App\Http\Controllers\Search\GlobalSearchController;
use App\Http\Controllers\ServiceTicket\{ProblemReportController, ServiceTicketController};
use App\Http\Controllers\Supplier\{SupplierController, SupplierMergeController};
use App\Http\Controllers\Time\{AdminTimeEntryController, AttendanceController, FlexController, FlexEligibilityController, StopwatchController, TimeEntryBarController, TimeEntryCommentController, TimeEntryController, TimesheetController, TimesheetEntryController, TimesheetMaterialController, TimesheetSignatureController, TodayController, WeekController, WorkScheduleController};
use App\Http\Controllers\Travel\{ExpenseApprovalController, ExpenseController, PerDiemTripController, TravelLogController};
use App\Http\Controllers\UI\{BrandingController, BrandingLogoController, DateRangeController};
use Illuminate\Support\Facades\Route;

// Projekt-Bindung: erlaubt numerische ID (Backward-Compat) bzw. opake Sqid
// ODER die zusammengesetzte URL "<kunde-slug>/<projekt-slug>" (Sentinel
// "intern" für Projekte ohne Kunden). Siehe Project::getRouteKey().
//
// ACHTUNG: Das erste Alternativ-Segment [A-Za-z0-9]+ deckt sowohl numerische
// IDs als auch Sqids ab und ist damit an ein rein alphanumerisches Sqid-
// Alphabet gekoppelt (config/sqids.php). Wird SQIDS_ALPHABET auf Zeichen
// außerhalb [A-Za-z0-9] gesetzt, matchen Projekt-Sqids dieses Pattern nicht
// mehr → 404. Der Test SqidRoutePatternTest sichert diese Annahme ab.
Route::pattern('project', '[A-Za-z0-9]+|[a-z0-9-]+/[a-z0-9-]+');

// Lizenz-Aktivierung (Key einspielen). EnsureValidLicense sperrt nur noch bei
// Seal-/Integritätsverletzung; ohne Key läuft die App ohnehin als free.
Route::get('/license', [LicenseController::class, 'show'])->name('license.show');
Route::post('/license', [LicenseController::class, 'store'])->middleware('throttle:6,1')->name('license.store');

// Startseite (öffentlich)
Route::get('/', HomeController::class)->name('home');

// Rechtstexte (öffentlich, MVP-326): Inhalte pflegt der Betreiber über
// die Settings-Registry (legal.imprint / legal.privacy).
Route::get('/impressum', [\App\Http\Controllers\Platform\LegalPageController::class, 'imprint'])->name('legal.imprint');
Route::get('/datenschutz', [\App\Http\Controllers\Platform\LegalPageController::class, 'privacy'])->name('legal.privacy');
Route::get('/barrierefreiheit', [\App\Http\Controllers\Platform\LegalPageController::class, 'accessibility'])->name('legal.accessibility');

// Kiosk-Modus (MVP-800): Tablet als Stempelterminal, autorisiert über das
// Gerätetoken im Pfad — ohne Anmeldung, gestempelt wird über api.terminal.ingest.
Route::get('/kiosk/{token}', [\App\Http\Controllers\Attendance\KioskController::class, 'show'])
    ->middleware('throttle:terminal-ingest')
    ->name('kiosk.show');

// CVD-Meldekanal nach RFC 9116: liegt in routes/well-known.php, bewusst OHNE
// den web-Stack — er muss auch dann antworten, wenn Datenbank, Installation
// oder Lizenz nicht in Ordnung sind.

// Auth
Route::get('/login', [LoginController::class, 'showLoginForm'])->name('login')->middleware('guest');
Route::post('/login', [LoginController::class, 'login'])->middleware(['guest', 'throttle:login']);
Route::post('/logout', [LoginController::class, 'logout'])->name('logout');

// Passwortloser Passkey-Primär-Login (MS365-Plan G3): Discoverable
// Credentials + User-Verification-Pflicht ersetzen Passwort UND 2FA.
Route::post('/login/passkey/options', [\App\Http\Controllers\Auth\PasskeyLoginController::class, 'options'])->middleware('guest')->name('login.passkey.options');
Route::post('/login/passkey', [\App\Http\Controllers\Auth\PasskeyLoginController::class, 'verify'])->middleware(['guest', 'throttle:login'])->name('login.passkey');

// Zweiter Login-Schritt (Zwei-Faktor): session-basiert (auth.2fa.id), daher
// weder guest- noch auth-Middleware. Der Controller prüft die Session selbst.
Route::get('/two-factor-challenge', [TwoFactorChallengeController::class, 'create'])->name('two-factor.login');
Route::post('/two-factor-challenge', [TwoFactorChallengeController::class, 'store'])->middleware('throttle:login')->name('two-factor.login.attempt');
Route::post('/two-factor-challenge/email', [TwoFactorChallengeController::class, 'email'])->middleware('throttle:login')->name('two-factor.login.email');
Route::post('/two-factor-challenge/webauthn/options', [TwoFactorChallengeController::class, 'webauthnOptions'])->name('two-factor.login.webauthn.options');
Route::post('/two-factor-challenge/webauthn', [TwoFactorChallengeController::class, 'webauthnVerify'])->middleware('throttle:login')->name('two-factor.login.webauthn');

// ── Single-Sign-on (Feature 057, MVP-120/121) ───────────────────────────────
// SP-initiierter Start je Organisation (Slug), OIDC-Callback (global, an der
// IdP-App registriert), SAML-ACS (POST vom IdP, CSRF-Ausnahme in
// bootstrap/app.php) und SP-Metadata. Modul-Gating im Controller.
Route::get('/sso', [\App\Http\Controllers\Auth\SsoController::class, 'discover'])->name('sso.discover')->middleware('guest');
Route::get('/sso/oidc/callback', [\App\Http\Controllers\Auth\SsoController::class, 'oidcCallback'])->name('sso.oidc.callback')->middleware('guest');
Route::get('/sso/{slug}/choose', [\App\Http\Controllers\Auth\SsoController::class, 'choose'])->name('sso.choose')->middleware('guest')->where('slug', '[a-z0-9-]+');
Route::get('/sso/{slug}/start', [\App\Http\Controllers\Auth\SsoController::class, 'start'])->name('sso.start')->middleware('guest')->where('slug', '[a-z0-9-]+');
Route::post('/sso/{slug}/saml/acs', [\App\Http\Controllers\Auth\SsoController::class, 'samlAcs'])->name('sso.saml.acs')->middleware('guest')->where('slug', '[a-z0-9-]+');
Route::get('/sso/{slug}/saml/metadata', [\App\Http\Controllers\Auth\SsoController::class, 'metadata'])->name('sso.saml.metadata')->where('slug', '[a-z0-9-]+');

Route::get('/register', [TenantRegistrationController::class, 'showForm'])->name('register')->middleware('guest');
Route::post('/register', [TenantRegistrationController::class, 'register'])->middleware(['guest', 'throttle:register']);

// Passwort vergessen (self-contained Reset-Flow, Gast).
Route::middleware('guest')->group(function (): void {
    Route::get('/password/forgot', [PasswordResetController::class, 'request'])->name('password.request');
    // Limiter je Ziel-Adresse UND je IP (Sicherheitsscan 2026-08-23, S-45):
    // ein reines IP-Limit hält niemanden davon ab, eine einzelne Adresse über
    // wechselnde Adressen mit Reset-Mails zu überschütten.
    Route::post('/password/forgot', [PasswordResetController::class, 'email'])->middleware('throttle:password-forgot')->name('password.email');
    Route::get('/password/reset/{token}', [PasswordResetController::class, 'reset'])->name('password.reset');
    Route::post('/password/reset', [PasswordResetController::class, 'update'])->middleware('throttle:6,1')->name('password.update');
});

Route::post('/locale/{locale}', [LocaleController::class, 'switch'])->name('locale.switch');

// Tokenisierter Feed der Organisation (Termine mit Visibility=Public).
// Bis 2026-09-13 lag derselbe Inhalt unter der festen Adresse `calendar/public.ics`
// — ohne Anmeldung UND über alle Mandanten hinweg (Mandanten-Review).
Route::get('calendar/org/{token}.ics', [IcsFeedController::class, 'organizationFeed'])
    ->middleware('throttle:120,1')
    ->name('calendar.feed.organization');

// Tokenisierter persönlicher Schedule-Feed (Urlaube + Schichten).
// Throttle als Brute-Force-/Abuse-Schutz (Feed wird von Kalender-Clients gepollt).
Route::get('calendar/feed/{token}.ics', [IcsFeedController::class, 'personalSchedule'])
    ->middleware('throttle:120,1')
    ->name('calendar.feed.personal');

// Öffentlicher Stundenzettel-Sign-Link (Magic-Token)
// Öffentlicher Geräte-Pass (Feature 047/048, E2): opt-in pro Org, rate-limitiert,
// ohne personenbezogene Daten.
Route::get('serial-passport/{token}', [\App\Http\Controllers\Inventory\PublicSerialController::class, 'show'])
    ->middleware('throttle:30,1')
    ->name('serials.public-passport');

// Terminwahl durch Bewerber (MVP-925): Link aus der Einladungsmail, nur Abdruck gespeichert.
Route::get('bewerbung/termin/{token}', [\App\Http\Controllers\Applications\PublicInterviewOfferController::class, 'show'])
    ->middleware('throttle:30,1')
    ->name('interview-offers.show');
Route::post('bewerbung/termin/{token}', [\App\Http\Controllers\Applications\PublicInterviewOfferController::class, 'choose'])
    ->middleware('throttle:10,1')
    ->name('interview-offers.choose');

// Prüfauftrag an Dienstleister (MVP-938): Link je Auftrag.
Route::get('pruefauftrag/{token}', [\App\Http\Controllers\AssetCompliance\PublicInspectionOrderController::class, 'show'])->middleware('throttle:30,1')->name('inspection-order.public');
Route::post('pruefauftrag/{token}/angebot', [\App\Http\Controllers\AssetCompliance\PublicInspectionOrderController::class, 'offer'])->middleware('throttle:10,1')->name('inspection-order.public.offer');
Route::post('pruefauftrag/{token}/ergebnisse', [\App\Http\Controllers\AssetCompliance\PublicInspectionOrderController::class, 'report'])->middleware('throttle:10,1')->name('inspection-order.public.report');

// Lieferanten-Selbstauskunft (MVP-937): Einmal-Link je Anfrage.
Route::get('lieferantenauskunft/{token}', [\App\Http\Controllers\Supplier\PublicSupplierQuestionnaireController::class, 'show'])
    ->middleware('throttle:30,1')
    ->name('supplier-questionnaire.public');
Route::post('lieferantenauskunft/{token}', [\App\Http\Controllers\Supplier\PublicSupplierQuestionnaireController::class, 'store'])
    ->middleware('throttle:10,1')
    ->name('supplier-questionnaire.public.store');

// Öffentliche Investitionsvorschläge (MVP-936): Token-Link, pro Org freizuschalten.
Route::get('investitionsvorschlag/{token}', [\App\Http\Controllers\Investments\PublicInvestmentProposalController::class, 'show'])
    ->middleware('throttle:30,1')
    ->name('investment-proposal.public');
Route::post('investitionsvorschlag/{token}', [\App\Http\Controllers\Investments\PublicInvestmentProposalController::class, 'store'])
    ->middleware('throttle:5,1')
    ->name('investment-proposal.public.store');

// Öffentlicher Nachhaltigkeitsauszug (MVP-930): Token-Link, freigegebener Snapshot.
Route::get('nachhaltigkeitsbericht/{token}', [\App\Http\Controllers\Sustainability\PublicSustainabilityExcerptController::class, 'show'])
    ->middleware('throttle:60,1')
    ->name('sustainability-excerpt.public');

// Öffentliche Krisen-Statusseite (MVP-915): Token-Link, pro Org freizuschalten.
Route::get('status/{token}', [\App\Http\Controllers\Crisis\PublicCrisisStatusController::class, 'show'])
    ->middleware('throttle:120,1')
    ->name('crisis-status.public');

// Org-Logo für Header und Portale: dauerhaft signiert und je Anhang stabil,
// damit der Browser es über Seitenwechsel cacht; Portale laden es ohne Login.
Route::get('branding/logo/{logo}', BrandingLogoController::class)
    ->middleware(['signed', 'throttle:240,1'])
    ->name('branding.logo');

// Fester Pfad VOR der Token-Route: sonst gilt „thanks“ als Token und die Danke-Seite endet im 404.
Route::get('sign/timesheet/thanks', [PublicSignatureController::class, 'thanks'])->name('timesheets.public-thanks');
Route::get('sign/timesheet/{token}', [PublicSignatureController::class, 'show'])
    ->middleware('throttle:30,1')
    ->name('timesheets.public-sign');
Route::post('sign/timesheet/{token}', [PublicSignatureController::class, 'store'])
    ->middleware('throttle:6,1')
    ->name('timesheets.public-sign.submit');

// Öffentlicher Protokoll-Signaturlink (MVP-022 §3.3)
Route::get('sign/protocol/{token}', [PublicProtocolSignatureController::class, 'show'])
    ->middleware('throttle:30,1')
    ->name('protocols.public-sign');
Route::post('sign/protocol/{token}', [PublicProtocolSignatureController::class, 'store'])
    ->middleware('throttle:6,1')
    ->name('protocols.public-sign.submit');
// Ablehnung mit offenen Punkten + Kunden-Rückfrage (Feature 012)
Route::post('sign/protocol/{token}/reject', [PublicProtocolSignatureController::class, 'reject'])
    ->middleware('throttle:6,1')
    ->name('protocols.public-sign.reject');
Route::post('sign/protocol/{token}/query', [PublicProtocolSignatureController::class, 'query'])
    ->middleware('throttle:6,1')
    ->name('protocols.public-sign.query');

// Kundenvereinbarungen (Feature 157, MVP-822): Signaturlink (Einmal-Token) und
// getrennter, befristeter Abruflink. Die Danke-Seite steht vor `{token}`,
// damit sie nicht als Token gelesen wird.
Route::controller(\App\Http\Controllers\Contract\PublicAgreementSignatureController::class)->group(function (): void {
    Route::get('sign/agreement/danke', 'thanks')->name('agreements.public-thanks');
    Route::get('sign/agreement/{token}', 'show')->middleware('throttle:30,1')->name('agreements.public-sign');
    Route::post('sign/agreement/{token}/unterschreiben', 'sign')->middleware('throttle:6,1')->name('agreements.public-sign.submit');
    Route::post('sign/agreement/{token}/hochladen', 'upload')->middleware('throttle:6,1')->name('agreements.public-sign.upload');
    Route::get('sign/agreement/{token}/datei/{item}', 'file')->whereNumber('item')->middleware('throttle:30,1')->name('agreements.public-sign.file');
    Route::get('abruf/vereinbarung/{token}', 'download')->middleware('throttle:30,1')->name('agreements.public-download');
    Route::get('abruf/vereinbarung/{token}/nachweis', 'certificate')->middleware('throttle:30,1')->name('agreements.public-download.certificate');
    Route::get('abruf/vereinbarung/{token}/paket', 'package')->middleware('throttle:30,1')->name('agreements.public-download.package');
    Route::get('abruf/vereinbarung/{token}/datei/{item}', 'file')->whereNumber('item')->middleware('throttle:30,1')->name('agreements.public-download.file');
});

// Öffentlicher Prüfer-Download finalisierter ISMS-Auditpakete (Feature 046,
// Inkrement E): token-basiert ohne Login/Org-Session (nur Token-Hash wird
// gespeichert); widerrufen/abgelaufen/unbekannt ⇒ 404. Bewusst NICHT im
// isms.*-Namensraum, damit das Plan-Gating (module.isms) den anonymen
// Prüferzugriff nicht blockiert.
Route::get('audit-paket/{token}', [PublicAuditPackageController::class, 'download'])
    ->middleware('throttle:30,1')
    ->name('audit-packages.public-download');
// Feature 046 „Live-Prüferzugang": derselbe Token als navigierbare
// Read-Only-Webansicht des finalisierten (eingefrorenen) Pakets.
Route::get('audit-paket/{token}/ansicht', [PublicAuditPackageController::class, 'view'])
    ->middleware('throttle:30,1')
    ->name('audit-packages.public-view');

// Öffentliche Umfrage-Teilnahme (Feature 090): token-basiert ohne Login.
Route::get('umfrage/{token}', [\App\Http\Controllers\Survey\PublicSurveyController::class, 'show'])
    ->middleware('throttle:30,1')
    ->name('surveys.public-show');
Route::post('umfrage/{token}', [\App\Http\Controllers\Survey\PublicSurveyController::class, 'store'])
    ->middleware('throttle:15,1')
    ->name('surveys.public-store');
// Umfrage-Opt-out über denselben Einladungs-Token (MVP-1603): GET fragt nach, POST trägt den Widerspruch ein.
Route::get('umfrage/{token}/abmelden', [\App\Http\Controllers\Survey\PublicSurveyController::class, 'optOutForm'])
    ->middleware('throttle:30,1')
    ->name('surveys.public-opt-out');
Route::post('umfrage/{token}/abmelden', [\App\Http\Controllers\Survey\PublicSurveyController::class, 'optOut'])
    ->middleware('throttle:15,1')
    ->name('surveys.public-opt-out.store');

// Öffentlicher, login-freier Zugriff externer Beteiligter (Feature 033):
// kontextbezogene Read-Only-Seite eines Auftrags/Protokolls/Dokuments mit nur
// den per abilities erlaubten Aktionen. Token-basiert ohne Login/Org-Session
// (nur der SHA-256-Hash wird gespeichert); widerrufen/abgelaufen/unbekannt ⇒
// 404. Bewusst außerhalb von auth/EnforcePlanModules; abilities werden
// serverseitig je Aktion erzwungen (403). Throttle als Brute-Force-Schutz.
Route::get('extern/{token}', [PublicExternalParticipantController::class, 'show'])
    ->middleware('throttle:30,1')
    ->name('external.show');
Route::post('extern/{token}/kommentar', [PublicExternalParticipantController::class, 'comment'])
    ->middleware('throttle:12,1')
    ->name('external.comment');
Route::post('extern/{token}/upload', [PublicExternalParticipantController::class, 'upload'])
    ->middleware('throttle:12,1')
    ->name('external.upload');
Route::post('extern/{token}/bestaetigen', [PublicExternalParticipantController::class, 'confirm'])
    ->middleware('throttle:12,1')
    ->name('external.confirm');

// Lernzugang ohne Benutzerkonto (Feature 149, MVP-742): der Einstiegslink
// löst den Token ein, danach trägt die Session den Zustand — so landet der
// Token nicht im Verlauf jeder Folgeseite. Ratenbegrenzt, neutrale Fehler.
Route::get('lernen/zugang/{token}', [\App\Http\Controllers\Learning\ExternalLearningController::class, 'enter'])
    ->middleware('throttle:20,1')
    ->where('token', '[A-Za-z0-9]{48}')
    ->name('learning.external.enter');
Route::get('lernen/extern', [\App\Http\Controllers\Learning\ExternalLearningController::class, 'show'])
    ->middleware('throttle:120,1')
    ->name('learning.external.show');
Route::post('lernen/extern/einheiten/{unit}/erledigt', [\App\Http\Controllers\Learning\ExternalLearningController::class, 'completeUnit'])
    ->middleware('throttle:60,1')
    ->name('learning.external.units.complete');
// Medien der Inhaltsblöcke für den Gastzugang (MVP-1628): nur Anhänge der Einheit, nur im Kurs der Sitzung.
Route::get('lernen/extern/einheiten/{unit}/medien/{attachment}', [\App\Http\Controllers\Learning\ExternalLearningController::class, 'unitMedia'])
    ->middleware('throttle:240,1')
    ->name('learning.external.units.media');
Route::get('lernen/zugang-ungueltig', [\App\Http\Controllers\Learning\ExternalLearningController::class, 'denied'])
    ->middleware('throttle:60,1')
    ->name('learning.external.denied');

// LTI 1.3 als Plattform (Feature 149): Authentifizierungsanfrage des Tools. Ohne
// auth-Middleware — ein fremder POST trägt kein Sitzungscookie und wird einmal über
// eine eigene Seite weitergereicht. CSRF-frei, weil das Tool kein Token kennen kann;
// herausgegeben wird nur an die registrierte redirect_uri und gegen signierte Hinweise.
Route::match(['get', 'post'], 'lti/plattform/auth', [\App\Http\Controllers\Learning\LearningLtiPlatformController::class, 'auth'])
    ->middleware('throttle:60,1')
    ->name('learning.lti.platform.auth');

// LTI 1.3 als Tool (Feature 149): Der Start ist ein fremder POST ohne Sitzung und legt
// sie erst an; Auswahlseite und Absenden laufen danach same-site in dieser Sitzung.
Route::post('lti/tool/launch', [\App\Http\Controllers\Learning\LearningLtiToolController::class, 'launch'])
    ->middleware('throttle:60,1')
    ->name('learning.lti.tool.launch');
Route::get('lti/tool/auswahl', [\App\Http\Controllers\Learning\LearningLtiToolController::class, 'deepLinking'])
    ->middleware('throttle:60,1')
    ->name('learning.lti.tool.deep-linking');
Route::post('lti/tool/auswahl', [\App\Http\Controllers\Learning\LearningLtiToolController::class, 'deepLinkingSubmit'])
    ->middleware('throttle:60,1')
    ->name('learning.lti.tool.deep-linking.submit');

// Öffentliche Zertifikatsprüfung (Feature 149, MVP-740): wer den Code hat,
// soll prüfen können, ob ein vorgelegtes Zertifikat echt ist. Datensparsam
// und ratenbegrenzt — der Code ist zufällig, also nicht aufzählbar.
Route::get('zertifikat/{code}', [\App\Http\Controllers\Learning\CertificateVerificationController::class, 'show'])
    ->middleware('throttle:30,1')
    ->where('code', '[a-z0-9]{32}')
    ->name('learning.certificates.verify');
// Maschinenlesbarer Nachweis (Open Badges 3.0) und der öffentliche
// Signaturschlüssel — damit ein Auftraggeber selbst prüfen kann.
Route::get('zertifikat/{code}/credential.json', [\App\Http\Controllers\Learning\CertificateVerificationController::class, 'credential'])
    ->middleware('throttle:30,1')
    ->where('code', '[a-z0-9]{32}')
    ->name('learning.certificates.credential');
Route::get('lernen/aussteller/{keyId}.json', [\App\Http\Controllers\Learning\CertificateVerificationController::class, 'issuerKey'])
    ->middleware('throttle:60,1')
    ->where('keyId', '[a-z0-9]{24}')
    ->name('learning.certificates.issuer-key');

// Dasselbe Zertifikat als VC-JWT (Open Badges 3.0, JWT-Weg). Die
// eingebettete Data-Integrity-Form braucht RDF-Kanonisierung, für die es in
// PHP keine Implementierung gibt — deshalb der zweite Standardweg.
Route::get('zertifikat/{code}/jwt', [\App\Http\Controllers\Learning\CertificateVerificationController::class, 'credentialJwt'])
    ->middleware('throttle:30,1')
    ->where('code', '[A-Za-z0-9]{16,64}')
    ->name('learning.certificates.credential-jwt');

// Kundenportal-Annahme eines Angebots (Feature 066, MVP-170): token-basiert
// ohne Login (nur der SHA-256-Hash ist gespeichert); ungültig/fehlend ⇒ 404.
// Bewusst außerhalb von auth/EnforcePlanModules; Throttle gegen Brute-Force.
Route::get('angebote/{quote}/annahme', [\App\Http\Controllers\Sales\QuoteController::class, 'portalShow'])
    ->middleware('throttle:30,1')
    ->name('quotes.portal.show');
Route::post('angebote/{quote}/annahme', [\App\Http\Controllers\Sales\QuoteController::class, 'portalDecide'])
    ->middleware('throttle:12,1')
    ->name('quotes.portal.decide');

// Backup-Heartbeat (MVP-046 §5): externer Endpoint mit Bearer-Token,
// daher außerhalb von Auth-Gruppen, mit CSRF-Ausnahme (siehe bootstrap/app.php).
Route::post('admin/backup/heartbeat', [BackupHeartbeatController::class, 'store'])
    ->middleware('throttle:60,1')
    ->name('admin.backup.heartbeat');

// Tagebuch (nur für eingeloggte Benutzer)
Route::middleware('auth')->group(function () {
    // Diese Routen sind für jeden eingeloggten User erreichbar – auch für
    // Legacy-only-Accounts, die sonst keinen Zugriff auf das neue System
    // haben. Ohne sie könnten sie weder den Modus zurückwechseln noch ihr
    // Passwort/Profil verwalten.
    Route::post('/mode/{mode}', [HomeController::class, 'switchMode'])->name('mode.switch');

    // Passwortbestätigung vor Anmeldemittel-Änderungen (Audit 2026-09-17,
    // authflow-1) — Ziel der `reauth`-Middleware.
    Route::get('passwort-bestaetigen', [\App\Http\Controllers\Auth\ConfirmPasswordController::class, 'show'])->name('password.confirm');
    Route::post('passwort-bestaetigen', [\App\Http\Controllers\Auth\ConfirmPasswordController::class, 'store'])
        ->middleware('throttle:6,1')->name('password.confirm.store');

    Route::get('account/password', [AccountPasswordController::class, 'edit'])->name('account.password.edit');
    Route::post('account/password', [AccountPasswordController::class, 'update'])->middleware('throttle:password')->name('account.password.update');

    // Zwei-Faktor-Authentifizierung (Selbstverwaltung).
    Route::get('account/two-factor', [TwoFactorController::class, 'show'])->name('account.2fa.show');
    // „Das war ich nicht“ (MVP-1008): eigenes Konto nach fremder Anmeldung sichern.
    Route::post('account/secure', [TwoFactorController::class, 'secureAccount'])->middleware('throttle:3,1')->name('account.secure');
    Route::post('account/two-factor', [TwoFactorController::class, 'enable'])->name('account.2fa.enable');
    // throttle: die Code-prüfenden Routen liefen ohne Limit — ~330k Versuche
    // treffen im Mittel einen gültigen TOTP-Code, und die
    // Wiederherstellungscodes kommen im Klartext zurück (Sicherheitsscan
    // 2026-08-23, S-17).
    Route::post('account/two-factor/confirm', [TwoFactorController::class, 'confirm'])->middleware('throttle:6,1')->name('account.2fa.confirm');
    Route::post('account/two-factor/recovery-codes', [TwoFactorController::class, 'regenerateRecoveryCodes'])->middleware('throttle:6,1')->name('account.2fa.recovery');
    Route::post('account/two-factor/email', [TwoFactorController::class, 'enableEmail'])->name('account.2fa.email.enable');
    Route::post('account/two-factor/email/resend', [TwoFactorController::class, 'resendEmailCode'])->name('account.2fa.email.resend');
    Route::post('account/two-factor/email/confirm', [TwoFactorController::class, 'confirmEmail'])->name('account.2fa.email.confirm');
    // Ein Passkey überlebt Passwort-Reset und Sitzungswiderruf: Registrierung
    // nur mit frischer Anmeldung (Sicherheitsaudit 2026-09-17, authflow-1).
    Route::post('account/two-factor/webauthn/options', [TwoFactorController::class, 'webauthnOptions'])->middleware('reauth')->name('account.2fa.webauthn.options');
    Route::post('account/two-factor/webauthn', [TwoFactorController::class, 'webauthnRegister'])->middleware('reauth')->name('account.2fa.webauthn.register');
    Route::delete('account/two-factor/credential/{credential}', [TwoFactorController::class, 'removeCredential'])->middleware('throttle:6,1')->name('account.2fa.credential.destroy');
    // Passkeys benennen (Feature 205, MVP-1656).
    Route::patch('account/two-factor/credential/{credential}', [TwoFactorController::class, 'renameCredential'])->middleware('throttle:30,1')->name('account.2fa.credential.update');
    Route::delete('account/two-factor', [TwoFactorController::class, 'disable'])->middleware('throttle:6,1')->name('account.2fa.disable');

    Route::get('account/profile', [ProfileController::class, 'edit'])->name('account.profile.edit');
    Route::put('account/profile', [ProfileController::class, 'update'])->name('account.profile.update');
    // Schnelle Theme-Persistenz für den Header-Umschalter (ohne ganzes Profil).
    Route::put('account/theme', [ProfileController::class, 'updateTheme'])->name('account.theme.update');

    // SMS-Alarmierung (Feature 147, MVP-730): Einwilligung ist Sache der
    // Person selbst — keine Permission, ausschließlich auth()->user().
    // Throttle gegen Code-Automaten (SMS kostet je Anforderung Geld).
    Route::get('account/sms-opt-in', [\App\Http\Controllers\Account\SmsOptInController::class, 'index'])->name('account.sms.index');
    Route::post('account/sms-opt-in', [\App\Http\Controllers\Account\SmsOptInController::class, 'start'])
        ->middleware('throttle:5,10')->name('account.sms.start');
    Route::post('account/sms-opt-in/bestaetigen', [\App\Http\Controllers\Account\SmsOptInController::class, 'confirm'])
        ->middleware('throttle:10,10')->name('account.sms.confirm');
    Route::delete('account/sms-opt-in', [\App\Http\Controllers\Account\SmsOptInController::class, 'destroy'])->name('account.sms.destroy');

    // Notification-Center (MVP-018): eigene Benachrichtigungen, keine
    // Permission nötig — Controller arbeitet ausschließlich auf auth()->user().
    Route::get('notifications', [\App\Http\Controllers\Notification\NotificationCenterController::class, 'index'])->name('notifications.index');
    Route::post('notifications/read-all', [\App\Http\Controllers\Notification\NotificationCenterController::class, 'readAll'])->name('notifications.readAll');
    Route::post('notifications/{id}/read', [\App\Http\Controllers\Notification\NotificationCenterController::class, 'read'])->name('notifications.read');
    // destroyRead VOR destroy registrieren — sonst fängt {id} den Pfad "read" ab.
    Route::delete('notifications/read', [\App\Http\Controllers\Notification\NotificationCenterController::class, 'destroyRead'])->name('notifications.destroyRead');
    Route::delete('notifications/{id}', [\App\Http\Controllers\Notification\NotificationCenterController::class, 'destroy'])->name('notifications.destroy');

    // Persönliche Lesezeichen (Phase H)
    Route::get('account/bookmarks', [UserBookmarkController::class, 'index'])->name('bookmarks.index');
    Route::get('account/bookmarks/create', [UserBookmarkController::class, 'create'])->name('bookmarks.create');
    Route::post('account/bookmarks', [UserBookmarkController::class, 'store'])->name('bookmarks.store');
    Route::get('account/bookmarks/{bookmark}/edit', [UserBookmarkController::class, 'edit'])->name('bookmarks.edit');
    Route::put('account/bookmarks/{bookmark}', [UserBookmarkController::class, 'update'])->name('bookmarks.update');
    Route::delete('account/bookmarks/{bookmark}', [UserBookmarkController::class, 'destroy'])->name('bookmarks.destroy');

    // Filter-Presets (Folge-Iteration zu Phase H).
    Route::get('account/filter-presets', [\App\Http\Controllers\Platform\UserFilterPresetController::class, 'index'])->name('filter-presets.index');
    Route::get('account/filter-presets/create', [\App\Http\Controllers\Platform\UserFilterPresetController::class, 'create'])->name('filter-presets.create');
    Route::post('account/filter-presets', [\App\Http\Controllers\Platform\UserFilterPresetController::class, 'store'])->name('filter-presets.store');
    Route::get('account/filter-presets/{preset}/edit', [\App\Http\Controllers\Platform\UserFilterPresetController::class, 'edit'])->name('filter-presets.edit');
    Route::put('account/filter-presets/{preset}', [\App\Http\Controllers\Platform\UserFilterPresetController::class, 'update'])->name('filter-presets.update');
    Route::delete('account/filter-presets/{preset}', [\App\Http\Controllers\Platform\UserFilterPresetController::class, 'destroy'])->name('filter-presets.destroy');

    // Dashboard-Widget-Konfiguration (Phase G).
    Route::get('me/dashboard/customize', [\App\Http\Controllers\Me\DashboardCustomizationController::class, 'index'])
        ->name('dashboard.customize');
    Route::post('me/dashboard/customize', [\App\Http\Controllers\Me\DashboardCustomizationController::class, 'save'])
        ->name('dashboard.customize.save');
    Route::post('me/dashboard/customize/reset', [\App\Http\Controllers\Me\DashboardCustomizationController::class, 'reset'])
        ->name('dashboard.customize.reset');
    Route::post('me/dashboard/customize/role-default/forget', [\App\Http\Controllers\Me\DashboardCustomizationController::class, 'forgetRoleDefault'])
        ->name('dashboard.customize.role-default.forget'); // MVP-910
    Route::post('me/dashboard/customize/preset', [\App\Http\Controllers\Me\DashboardCustomizationController::class, 'preset'])
        ->name('dashboard.customize.preset');

    // Per-User-Menüanpassung + Funktionskatalog (Feature 081, MVP-374/375).
    Route::get('me/navigation/customize', [\App\Http\Controllers\Me\NavigationCustomizationController::class, 'index'])
        ->name('me.navigation.customize');
    Route::post('me/navigation/customize', [\App\Http\Controllers\Me\NavigationCustomizationController::class, 'save'])
        ->name('me.navigation.customize.save');
    Route::post('me/navigation/unhide', [\App\Http\Controllers\Me\NavigationCustomizationController::class, 'unhide'])
        ->name('me.navigation.unhide');
    // Persönlicher Einstieg je Rolle (MVP-911).
    Route::get('me/einstieg', [\App\Http\Controllers\Me\PersonalOnboardingController::class, 'index'])->name('me.onboarding');
    Route::post('me/einstieg/{step}/erledigt', [\App\Http\Controllers\Me\PersonalOnboardingController::class, 'done'])->where('step', '[a-z_.]+')->name('me.onboarding.done');
    Route::post('me/einstieg/ausblenden', [\App\Http\Controllers\Me\PersonalOnboardingController::class, 'dismiss'])->name('me.onboarding.dismiss');
    Route::get('me/functions', [\App\Http\Controllers\Me\FunctionCatalogController::class, 'index'])
        ->name('me.functions');
    // Einstellungsseite statt der Kopfmenüs „Verwaltung“ und „System“ (Phase 200).
    Route::get('einstellungen', [\App\Http\Controllers\Me\SettingsHubController::class, 'index'])
        ->name('settings.hub');
    // Bereichsseite einer Sidebar-Gruppe (Phase 200).
    Route::get('bereich/{group}', [\App\Http\Controllers\Me\NavigationAreaController::class, 'show'])
        ->where('group', '[a-z0-9-]+')
        ->name('nav.area');
    Route::post('me/navigation/favorite', [\App\Http\Controllers\Me\NavigationAreaController::class, 'favorite'])
        ->name('me.navigation.favorite');

    // Arbeitsbereiche — schaltbare Fokus-Ansichten (Feature 082, MVP-378).
    Route::post('me/focus/{focus}', [\App\Http\Controllers\Me\FocusController::class, 'switch'])
        ->name('me.focus.switch');

    // Eigene Arbeitsbereiche (Feature 082 Phase 2, MVP-731).
    Route::get('me/workspaces', [\App\Http\Controllers\Me\UserWorkspaceController::class, 'index'])
        ->name('me.workspaces.index');
    Route::get('me/workspaces/create', [\App\Http\Controllers\Me\UserWorkspaceController::class, 'create'])
        ->name('me.workspaces.create');
    Route::post('me/workspaces', [\App\Http\Controllers\Me\UserWorkspaceController::class, 'store'])
        ->name('me.workspaces.store');
    Route::get('me/workspaces/{workspace}/edit', [\App\Http\Controllers\Me\UserWorkspaceController::class, 'edit'])
        ->name('me.workspaces.edit');
    Route::put('me/workspaces/{workspace}', [\App\Http\Controllers\Me\UserWorkspaceController::class, 'update'])
        ->name('me.workspaces.update');
    Route::delete('me/workspaces/{workspace}', [\App\Http\Controllers\Me\UserWorkspaceController::class, 'destroy'])
        ->name('me.workspaces.destroy');

    // Persönlicher Kalender-Feed (Token-Generierung + Subscribe-URL).
    Route::get('account/calendar', [CalendarFeedController::class, 'show'])
        ->name('account.calendar.show');
    Route::post('account/calendar/rotate', [CalendarFeedController::class, 'rotate'])
        ->name('account.calendar.rotate');
    Route::delete('account/calendar', [CalendarFeedController::class, 'revoke'])
        ->name('account.calendar.revoke');

    // Alle folgenden Routen gehören zum neuen System und sind nur für
    // dort freigeschaltete User (is_new_system=true) bzw. Admins erreichbar.
    // AllowMicrophone (MVP-1060): Diktat-Dialoge öffnen auf beliebigen Seiten der App.
    Route::middleware(['access.new', \App\Http\Middleware\EnforcePlanModules::class, \App\Http\Middleware\AllowMicrophone::class])->group(function () {
        Route::get('dashboard', [DashboardController::class, '__invoke'])->name('dashboard');
        // Ziel nach dem Login (MVP-799): persönliche Wahl → Vorgabe je Rolle → Arbeitsliste.
        Route::get('start', \App\Http\Controllers\Platform\StartPageController::class)->name('start');

        // ── Hinweisgeber: interne Fallbearbeitung (Phase 3) ─────────────────
        // Autorisierung pro Aktion ueber WhistleblowingCasePolicy (Permission
        // UND Fall-Zuweisung). {case} wird org-scoped ueber public_id gebunden.
        Route::prefix('compliance/meldungen')
            ->name('whistleblowing.internal.')
            ->middleware(\App\Http\Middleware\Whistleblowing\RequireMeldestelleTwoFactor::class)
            ->group(function (): void {
                Route::get('/', [\App\Http\Controllers\Whistleblowing\InternalCaseController::class, 'index'])->name('index');
                Route::get('{case}', [\App\Http\Controllers\Whistleblowing\InternalCaseController::class, 'show'])->name('show');
                Route::post('{case}/eingang', [\App\Http\Controllers\Whistleblowing\InternalCaseController::class, 'acknowledge'])->name('acknowledge');
                Route::post('{case}/status', [\App\Http\Controllers\Whistleblowing\InternalCaseController::class, 'status'])->name('status');
                Route::post('{case}/zuweisungen', [\App\Http\Controllers\Whistleblowing\InternalCaseController::class, 'assign'])->name('assign');
                Route::post('{case}/zuweisungen/widerrufen', [\App\Http\Controllers\Whistleblowing\InternalCaseController::class, 'revoke'])->name('revoke');
                Route::post('{case}/anhaenge', [\App\Http\Controllers\Whistleblowing\InternalCaseController::class, 'attach'])->name('attach');
                Route::get('{case}/ereignisse', [\App\Http\Controllers\Whistleblowing\InternalCaseController::class, 'events'])->name('events');
                Route::post('{case}/notizen', [\App\Http\Controllers\Whistleblowing\InternalCaseController::class, 'note'])->name('note');
                Route::post('{case}/nachrichten', [\App\Http\Controllers\Whistleblowing\InternalCaseController::class, 'message'])->name('message');
                Route::post('{case}/konflikt', [\App\Http\Controllers\Whistleblowing\InternalCaseController::class, 'conflict'])->name('conflict');
                Route::post('{case}/notfallzugriff', [\App\Http\Controllers\Whistleblowing\InternalCaseController::class, 'emergency'])->name('emergency');
                Route::post('{case}/betroffene', [\App\Http\Controllers\Whistleblowing\InternalCaseController::class, 'subject'])->name('subject');
                Route::get('{case}/anhaenge/{attachment}', [\App\Http\Controllers\Whistleblowing\InternalAttachmentController::class, 'download'])->name('attachment');
                Route::post('{case}/export', [\App\Http\Controllers\Whistleblowing\InternalCaseController::class, 'export'])->name('export');
                Route::post('{case}/loeschen', [\App\Http\Controllers\Whistleblowing\InternalCaseController::class, 'destroy'])->name('destroy');
            });

        // ── Hinweisgeber: Portal-Verwaltung (Permission settings.manage) ─────
        Route::prefix('compliance/portal')
            ->name('whistleblowing.portal.')
            ->middleware(\App\Http\Middleware\Whistleblowing\RequireMeldestelleTwoFactor::class)
            ->group(function (): void {
                Route::get('/', [\App\Http\Controllers\Whistleblowing\WhistleblowingPortalController::class, 'edit'])->name('edit');
                Route::put('/', [\App\Http\Controllers\Whistleblowing\WhistleblowingPortalController::class, 'update'])->name('update');
                Route::post('/slug', [\App\Http\Controllers\Whistleblowing\WhistleblowingPortalController::class, 'rotateSlug'])->name('rotate');
                Route::get('/aushang', [\App\Http\Controllers\Whistleblowing\WhistleblowingPortalController::class, 'poster'])->name('poster');
            });

        // ── Datenschutzmanagement (Feature 043, MVP 1) ──────────────────────
        // Modul-Gate via module.datenschutz (Modul-Manifest); Autorisierung
        // pro Aktion ueber die Privacy-Policies (Rolle `datenschutz`).
        Route::prefix('compliance/datenschutz')->name('dataprotection.')->group(function (): void {
            // VVT (Verzeichnis von Verarbeitungstaetigkeiten)
            Route::get('vvt', [\App\Http\Controllers\Privacy\ProcessingActivityController::class, 'index'])->name('activities.index');
            Route::get('vvt/neu', [\App\Http\Controllers\Privacy\ProcessingActivityController::class, 'create'])->name('activities.create');
            Route::get('vvt/export', [\App\Http\Controllers\Privacy\ProcessingActivityController::class, 'export'])->name('activities.export');
            Route::post('vvt', [\App\Http\Controllers\Privacy\ProcessingActivityController::class, 'store'])->name('activities.store');
            // Anlage aus Vorlagenkatalog (Feature 043 MVP 1; Vollaudit 2026-07, M17).
            Route::post('vvt/vorlage', [\App\Http\Controllers\Privacy\ProcessingActivityController::class, 'storeFromTemplate'])->name('activities.template');
            Route::get('vvt/{activity}', [\App\Http\Controllers\Privacy\ProcessingActivityController::class, 'show'])->name('activities.show');
            Route::post('vvt/{activity}/version', [\App\Http\Controllers\Privacy\ProcessingActivityController::class, 'addVersion'])->name('activities.version');
            Route::post('vvt/{activity}/pruefung', [\App\Http\Controllers\Privacy\ProcessingActivityController::class, 'submitReview'])->name('activities.submit');
            Route::post('vvt/{activity}/freigabe', [\App\Http\Controllers\Privacy\ProcessingActivityController::class, 'approve'])->name('activities.approve');

            // Betroffenen-Selbstmeldeportal (G11, MVP-728): Konfiguration des
            // oeffentlichen Formulars; die Public-Routen liegen in routes/dsar.php.
            Route::get('portal', [\App\Http\Controllers\Privacy\DsarPortalController::class, 'edit'])->name('portal.edit');
            Route::put('portal', [\App\Http\Controllers\Privacy\DsarPortalController::class, 'update'])->name('portal.update');
            Route::post('portal/link', [\App\Http\Controllers\Privacy\DsarPortalController::class, 'rotateSlug'])->name('portal.rotate');

            // Betroffenenanfragen (DSR)
            Route::get('anfragen', [\App\Http\Controllers\Privacy\DataSubjectRequestController::class, 'index'])->name('requests.index');
            Route::get('anfragen/neu', [\App\Http\Controllers\Privacy\DataSubjectRequestController::class, 'create'])->name('requests.create');
            Route::post('anfragen', [\App\Http\Controllers\Privacy\DataSubjectRequestController::class, 'store'])->name('requests.store');
            Route::get('anfragen/{dsr}', [\App\Http\Controllers\Privacy\DataSubjectRequestController::class, 'show'])->name('requests.show');
            Route::get('anfragen/{dsr}/export', [\App\Http\Controllers\Privacy\DataSubjectRequestController::class, 'export'])->name('requests.export');
            // Auskunft mit echten Betroffenendaten (Art. 15/20, Feature 129)
            Route::post('anfragen/{dsr}/auskunft', [\App\Http\Controllers\Privacy\DataSubjectRequestController::class, 'generateSubjectExport'])->name('requests.subject-export');
            Route::get('anfragen/{dsr}/auskunft/suche', [\App\Http\Controllers\Privacy\DataSubjectRequestController::class, 'subjectSearch'])->name('requests.subject-search');
            Route::post('anfragen/{dsr}/identitaet', [\App\Http\Controllers\Privacy\DataSubjectRequestController::class, 'verifyIdentity'])->name('requests.verify');
            Route::post('anfragen/{dsr}/stand', [\App\Http\Controllers\Privacy\DataSubjectRequestController::class, 'transition'])->name('requests.transition'); // MVP-1620
            Route::post('anfragen/{dsr}/zuweisung', [\App\Http\Controllers\Privacy\DataSubjectRequestController::class, 'assign'])->name('requests.assign');
            Route::post('anfragen/{dsr}/entscheidung', [\App\Http\Controllers\Privacy\DataSubjectRequestController::class, 'decide'])->name('requests.decide');
            Route::post('anfragen/{dsr}/frist', [\App\Http\Controllers\Privacy\DataSubjectRequestController::class, 'extendDeadline'])->name('requests.extend');

            // ── MVP 2: Dienstleister-/AVV-Register (Art. 28) ─────────────────
            Route::get('dienstleister', [\App\Http\Controllers\Privacy\ProcessorController::class, 'index'])->name('processors.index');
            Route::get('dienstleister/neu', [\App\Http\Controllers\Privacy\ProcessorController::class, 'create'])->name('processors.create');
            // Bearbeiten (MVP-798, Befund C1-08): update gab es, nur keinen Dialog.
            Route::get('dienstleister/{processor}/bearbeiten', [\App\Http\Controllers\Privacy\ProcessorController::class, 'edit'])->name('processors.edit');
            Route::post('dienstleister', [\App\Http\Controllers\Privacy\ProcessorController::class, 'store'])->name('processors.store');
            Route::get('dienstleister/{processor}', [\App\Http\Controllers\Privacy\ProcessorController::class, 'show'])->name('processors.show');
            Route::put('dienstleister/{processor}', [\App\Http\Controllers\Privacy\ProcessorController::class, 'update'])->name('processors.update');

            Route::get('avv', [\App\Http\Controllers\Privacy\ProcessingAgreementController::class, 'index'])->name('agreements.index');
            Route::post('avv', [\App\Http\Controllers\Privacy\ProcessingAgreementController::class, 'store'])->name('agreements.store');
            Route::get('avv/{agreement}', [\App\Http\Controllers\Privacy\ProcessingAgreementController::class, 'show'])->name('agreements.show');
            Route::get('avv/{agreement}/dokument', [\App\Http\Controllers\Privacy\ProcessingAgreementController::class, 'downloadDocument'])->name('agreements.document');
            Route::post('avv/{agreement}/aktivieren', [\App\Http\Controllers\Privacy\ProcessingAgreementController::class, 'activate'])->name('agreements.activate');
            Route::post('avv/{agreement}/kuendigen', [\App\Http\Controllers\Privacy\ProcessingAgreementController::class, 'terminate'])->name('agreements.terminate');
            Route::post('avv/{agreement}/rueckgabe', [\App\Http\Controllers\Privacy\ProcessingAgreementController::class, 'confirmReturn'])->name('agreements.return');
            Route::post('avv/{agreement}/taetigkeiten', [\App\Http\Controllers\Privacy\ProcessingAgreementController::class, 'syncActivities'])->name('agreements.activities');
            Route::post('avv/{agreement}/subprozessoren', [\App\Http\Controllers\Privacy\ProcessingAgreementController::class, 'storeSubprocessor'])->name('agreements.subprocessor.store');
            Route::post('avv/{agreement}/subprozessoren/{subprocessor}/freigabe', [\App\Http\Controllers\Privacy\ProcessingAgreementController::class, 'approveSubprocessor'])->name('agreements.subprocessor.approve');
            Route::delete('avv/{agreement}/subprozessoren/{subprocessor}', [\App\Http\Controllers\Privacy\ProcessingAgreementController::class, 'destroySubprocessor'])->name('agreements.subprocessor.destroy');

            // ── MVP 3: Datenschutzvorfaelle (Art. 33/34) + Massnahmen ────────
            Route::get('vorfaelle', [\App\Http\Controllers\Privacy\IncidentController::class, 'index'])->name('incidents.index');
            Route::get('vorfaelle/neu', [\App\Http\Controllers\Privacy\IncidentController::class, 'create'])->name('incidents.create');
            Route::post('vorfaelle', [\App\Http\Controllers\Privacy\IncidentController::class, 'store'])->name('incidents.store');
            Route::get('vorfaelle/{incident}', [\App\Http\Controllers\Privacy\IncidentController::class, 'show'])->name('incidents.show');
            Route::post('vorfaelle/{incident}/bewertung', [\App\Http\Controllers\Privacy\IncidentController::class, 'assess'])->name('incidents.assess');
            Route::post('vorfaelle/{incident}/meldeentscheidung', [\App\Http\Controllers\Privacy\IncidentController::class, 'decideNotification'])->name('incidents.decide');
            Route::post('vorfaelle/{incident}/gemeldet', [\App\Http\Controllers\Privacy\IncidentController::class, 'markReported'])->name('incidents.reported');
            Route::post('vorfaelle/{incident}/behoerdenmeldung', [\App\Http\Controllers\Privacy\IncidentController::class, 'recordAuthorityReport'])->name('incidents.authority-report');
            Route::post('vorfaelle/{incident}/kunde-informiert', [\App\Http\Controllers\Privacy\IncidentController::class, 'notifyController'])->name('incidents.notify-controller');
            Route::post('vorfaelle/{incident}/abschluss', [\App\Http\Controllers\Privacy\IncidentController::class, 'close'])->name('incidents.close');
            Route::post('vorfaelle/{incident}/massnahmen', [\App\Http\Controllers\Privacy\IncidentController::class, 'storeMeasure'])->name('incidents.measure.store');
            Route::post('vorfaelle/{incident}/massnahmen/{measure}/erledigt', [\App\Http\Controllers\Privacy\IncidentController::class, 'completeMeasure'])->name('incidents.measure.complete');

            // DSFA (Art. 35) je Verarbeitungstaetigkeit
            Route::post('vvt/{activity}/dsfa', [\App\Http\Controllers\Privacy\DpiaController::class, 'store'])->name('activities.dpia');
            // Geführter DSFA-Schritt-Workflow + PDF-Bericht (Nachtrag 043a)
            Route::post('vvt/{activity}/dsfa/schritt/{stepCode}', [\App\Http\Controllers\Privacy\DpiaController::class, 'completeStep'])->name('activities.dpia.step');
            Route::get('vvt/{activity}/dsfa/bericht', [\App\Http\Controllers\Privacy\DpiaController::class, 'report'])->name('activities.dpia.report');

            // TOM-Katalog (Art. 32)
            Route::get('tom', [\App\Http\Controllers\Privacy\TechnicalMeasureController::class, 'index'])->name('tom.index');
            Route::get('tom/neu', [\App\Http\Controllers\Privacy\TechnicalMeasureController::class, 'create'])->name('tom.create');
            Route::post('tom', [\App\Http\Controllers\Privacy\TechnicalMeasureController::class, 'store'])->name('tom.store');
            Route::get('tom/{measure}', [\App\Http\Controllers\Privacy\TechnicalMeasureController::class, 'show'])->name('tom.show');
            Route::post('tom/{measure}/version', [\App\Http\Controllers\Privacy\TechnicalMeasureController::class, 'addVersion'])->name('tom.version');
            Route::post('tom/{measure}/freigabe', [\App\Http\Controllers\Privacy\TechnicalMeasureController::class, 'approve'])->name('tom.approve');
            Route::post('tom/{measure}/zuordnung', [\App\Http\Controllers\Privacy\TechnicalMeasureController::class, 'assignActivity'])->name('tom.assign');
            Route::post('tom/{measure}/pruefung', [\App\Http\Controllers\Privacy\TechnicalMeasureController::class, 'review'])->name('tom.review');
            Route::post('tom/{measure}/stand', [\App\Http\Controllers\Privacy\TechnicalMeasureController::class, 'updateState'])->name('tom.state'); // MVP-1620
            // Nachweisanhänge mit Gültig-bis (Nachtrag 043b)
            Route::post('tom/{measure}/anhang', [\App\Http\Controllers\Privacy\PrivacyAttachmentController::class, 'storeForMeasure'])->name('tom.attachment.store');

            // GVV – Gemeinsam Verantwortliche (Art. 26)
            Route::get('gvv', [\App\Http\Controllers\Privacy\JointControllerAgreementController::class, 'index'])->name('gvv.index');
            Route::post('gvv', [\App\Http\Controllers\Privacy\JointControllerAgreementController::class, 'store'])->name('gvv.store');
            Route::get('gvv/{gvv}', [\App\Http\Controllers\Privacy\JointControllerAgreementController::class, 'show'])->name('gvv.show');
            Route::put('gvv/{gvv}', [\App\Http\Controllers\Privacy\JointControllerAgreementController::class, 'update'])->name('gvv.update');
            Route::get('gvv/{gvv}/dokument', [\App\Http\Controllers\Privacy\JointControllerAgreementController::class, 'downloadDocument'])->name('gvv.document');
            Route::post('gvv/{gvv}/taetigkeiten', [\App\Http\Controllers\Privacy\JointControllerAgreementController::class, 'syncActivities'])->name('gvv.activities');

            // Compliance-/Lueckenanalyse
            // Aufbewahrungs-Review (Restpunkt 66): Vorschläge sichten + bestätigen.
            // Legal Hold (MVP-801): Sperrvermerke gegen Löschung und Anonymisierung.
            Route::get('legal-hold', [\App\Http\Controllers\Privacy\LegalHoldController::class, 'index'])->name('legal-holds.index');
            Route::get('legal-hold/neu', [\App\Http\Controllers\Privacy\LegalHoldController::class, 'create'])->name('legal-holds.create');
            Route::post('legal-hold', [\App\Http\Controllers\Privacy\LegalHoldController::class, 'store'])->name('legal-holds.store');
            Route::get('legal-hold/{hold}/aufheben', [\App\Http\Controllers\Privacy\LegalHoldController::class, 'releaseDialog'])->name('legal-holds.release-dialog');
            Route::post('legal-hold/{hold}/aufheben', [\App\Http\Controllers\Privacy\LegalHoldController::class, 'release'])->name('legal-holds.release');
            Route::get('aufbewahrung', [\App\Http\Controllers\Privacy\RetentionController::class, 'index'])->name('retention.index');
            Route::post('aufbewahrung/scan', [\App\Http\Controllers\Privacy\RetentionController::class, 'scan'])->name('retention.scan');
            Route::put('aufbewahrung-frist', [\App\Http\Controllers\Privacy\RetentionController::class, 'updateYears'])->name('retention.years'); // MVP-1683
            Route::post('aufbewahrung/{proposal}', [\App\Http\Controllers\Privacy\RetentionController::class, 'decide'])->name('retention.decide');
            Route::post('aufbewahrung-bereich/loeschen', [\App\Http\Controllers\Privacy\RetentionController::class, 'purgeArea'])->name('retention.purge-area');

            Route::get('luecken', [\App\Http\Controllers\Privacy\ComplianceController::class, 'index'])->name('compliance.index');
            Route::post('luecken/analyse', [\App\Http\Controllers\Privacy\ComplianceController::class, 'run'])->name('compliance.run');
            Route::put('luecken/{finding}', [\App\Http\Controllers\Privacy\ComplianceController::class, 'update'])->name('compliance.update');
            // Konfigurierbarer Anforderungskatalog (Nachtrag 043c)
            Route::put('luecken/katalog/{requirement}', [\App\Http\Controllers\Privacy\ComplianceController::class, 'updateRequirement'])->name('compliance.requirement.update');

            // Anhaenge an Fallakten (Anfragen/Vorfaelle)
            Route::post('anfragen/{dsr}/anhaenge', [\App\Http\Controllers\Privacy\PrivacyAttachmentController::class, 'storeForRequest'])->name('requests.attach');
            Route::post('vorfaelle/{incident}/anhaenge', [\App\Http\Controllers\Privacy\PrivacyAttachmentController::class, 'storeForIncident'])->name('incidents.attach');
            Route::get('anhaenge/{attachment}', [\App\Http\Controllers\Privacy\PrivacyAttachmentController::class, 'download'])->name('attachment.download');
            Route::delete('anhaenge/{attachment}', [\App\Http\Controllers\Privacy\PrivacyAttachmentController::class, 'destroy'])->name('attachment.destroy');

            // Meldungsentwuerfe (Vorfall) + TOM-Zuordnung zu AVV
            Route::get('vorfaelle/{incident}/meldung/{kind}', [\App\Http\Controllers\Privacy\IncidentController::class, 'reportDraft'])->name('incidents.draft');
            Route::post('avv/{agreement}/tom', [\App\Http\Controllers\Privacy\ProcessingAgreementController::class, 'assignMeasure'])->name('agreements.tom');
        });

        // ── ISMS / ISO-27001-Auditbereitschaft (Feature 044 auf dem ───────
        // gemeinsamen Managementsystem-Kern aus Feature 046).
        // Modul-Gate via module.isms (Modul-Manifeste, NUR Enterprise);
        // Autorisierung pro Aktion ueber die Isms-Policies (isms.viewAny/
        // view fuer Lesen+SoA, isms.manage fuer Pflege/Katalog-Import).
        Route::prefix('compliance/isms')->name('isms.')->group(function (): void {
            // Auditbereitschafts-Dashboard (Feature 044, MVP 1): KPI-Kacheln
            // + Drill-down je Geltungsbereich (ReadinessService, Lesesicht).
            Route::get('auditbereitschaft', [\App\Http\Controllers\Isms\DashboardController::class, 'index'])->name('dashboard');

            // NIST-CSF-2.0-Sichten (Nachtrag NIST): Funktionsabdeckung je
            // Geltungsbereich (direkt aus NIST-SoA oder abgeleitet aus der
            // ISO-SoA via Crosswalk) + CSF→ISO/IEC-27001-Zuordnung. Lesesicht
            // (CsfReadinessService), Autorisierung wie übriger ISMS-Lesezugriff.
            Route::get('nist-csf', [\App\Http\Controllers\Isms\CsfController::class, 'dashboard'])->name('csf');
            Route::get('nist-csf/crosswalk', [\App\Http\Controllers\Isms\CsfController::class, 'crosswalk'])->name('csf.crosswalk');

            // Risikoregister (Export: Direkt-Export JSON/CSV, ?format=...)
            Route::get('risiken', [\App\Http\Controllers\Isms\RiskController::class, 'index'])->name('risks.index');
            Route::get('risiken/export', [\App\Http\Controllers\Isms\RiskController::class, 'export'])->name('risks.export');
            Route::get('risiken/neu', [\App\Http\Controllers\Isms\RiskController::class, 'create'])->name('risks.create');
            Route::post('risiken', [\App\Http\Controllers\Isms\RiskController::class, 'store'])->name('risks.store');
            Route::get('risiken/{risk}/bearbeiten', [\App\Http\Controllers\Isms\RiskController::class, 'edit'])->name('risks.edit');
            Route::put('risiken/{risk}', [\App\Http\Controllers\Isms\RiskController::class, 'update'])->name('risks.update');
            Route::post('risiken/{risk}/status', [\App\Http\Controllers\Isms\RiskController::class, 'transition'])->name('risks.transition');
            Route::delete('risiken/{risk}', [\App\Http\Controllers\Isms\RiskController::class, 'destroy'])->name('risks.destroy');

            // Bewertungshistorie (Feature 046, Inkrement D): neue Staende
            // statt Ueberschreiben; Freigabe friert ein (RiskService).
            Route::get('risiken/{risk}/bewertungen/neu', [\App\Http\Controllers\Isms\RiskController::class, 'createAssessment'])->name('risks.assessments.create');
            Route::post('risiken/{risk}/bewertungen', [\App\Http\Controllers\Isms\RiskController::class, 'storeAssessment'])->name('risks.assessments.store');
            Route::post('bewertungen/{assessment}/freigeben', [\App\Http\Controllers\Isms\RiskController::class, 'approveAssessment'])->name('risks.assessments.approve');
            Route::delete('bewertungen/{assessment}', [\App\Http\Controllers\Isms\RiskController::class, 'destroyAssessment'])->name('risks.assessments.destroy');

            // Sicherheitsvorfälle (Feature 044, MVP 2): Vorfallregister mit
            // Statusmaschine (closed erfordert Ursache + Lessons Learned) und
            // Rückführung in Risiken/Maßnahmen (SecurityIncidentService).
            Route::get('vorfaelle', [\App\Http\Controllers\Isms\SecurityIncidentController::class, 'index'])->name('incidents.index');
            Route::get('vorfaelle/neu', [\App\Http\Controllers\Isms\SecurityIncidentController::class, 'create'])->name('incidents.create');
            Route::post('vorfaelle', [\App\Http\Controllers\Isms\SecurityIncidentController::class, 'store'])->name('incidents.store');
            Route::get('vorfaelle/{incident}/bearbeiten', [\App\Http\Controllers\Isms\SecurityIncidentController::class, 'edit'])->name('incidents.edit');
            Route::put('vorfaelle/{incident}', [\App\Http\Controllers\Isms\SecurityIncidentController::class, 'update'])->name('incidents.update');
            Route::post('vorfaelle/{incident}/status', [\App\Http\Controllers\Isms\SecurityIncidentController::class, 'transition'])->name('incidents.transition');
            Route::delete('vorfaelle/{incident}', [\App\Http\Controllers\Isms\SecurityIncidentController::class, 'destroy'])->name('incidents.destroy');

            // Schwachstellenregister (Feature 044, MVP 2): CVSS-Severity,
            // Inventar-Bezug, Fristen und die bewusste, begründete
            // Ausnutzbarkeits-Entscheidung (VulnerabilityService).
            Route::get('schwachstellen', [\App\Http\Controllers\Isms\VulnerabilityController::class, 'index'])->name('vulnerabilities.index');
            Route::get('schwachstellen/neu', [\App\Http\Controllers\Isms\VulnerabilityController::class, 'create'])->name('vulnerabilities.create');
            Route::post('schwachstellen', [\App\Http\Controllers\Isms\VulnerabilityController::class, 'store'])->name('vulnerabilities.store');
            Route::get('schwachstellen/{vulnerability}/bearbeiten', [\App\Http\Controllers\Isms\VulnerabilityController::class, 'edit'])->name('vulnerabilities.edit');
            Route::put('schwachstellen/{vulnerability}', [\App\Http\Controllers\Isms\VulnerabilityController::class, 'update'])->name('vulnerabilities.update');
            Route::post('schwachstellen/{vulnerability}/status', [\App\Http\Controllers\Isms\VulnerabilityController::class, 'transition'])->name('vulnerabilities.transition');
            Route::get('schwachstellen/{vulnerability}/betroffenheit', [\App\Http\Controllers\Isms\VulnerabilityController::class, 'editDecision'])->name('vulnerabilities.decision');
            Route::post('schwachstellen/{vulnerability}/betroffenheit', [\App\Http\Controllers\Isms\VulnerabilityController::class, 'decide'])->name('vulnerabilities.decide');
            Route::delete('schwachstellen/{vulnerability}', [\App\Http\Controllers\Isms\VulnerabilityController::class, 'destroy'])->name('vulnerabilities.destroy');

            // Advisories (Feature 044, MVP 2): CSAF/VEX-Import + Nachweis-Ablage
            // (SHA-256), Inventar-/SBOM-Abgleich (AdvisoryImportService).
            // Mehrjähriges Auditprogramm (Nachtrag 044d)
            Route::get('auditprogramme', [\App\Http\Controllers\Isms\AuditProgramController::class, 'index'])->name('audit-programs.index');
            Route::post('auditprogramme', [\App\Http\Controllers\Isms\AuditProgramController::class, 'store'])->name('audit-programs.store');
            Route::get('auditprogramme/anlegen', [\App\Http\Controllers\Isms\AuditProgramController::class, 'create'])->name('audit-programs.create');
            Route::put('auditprogramme/{program}', [\App\Http\Controllers\Isms\AuditProgramController::class, 'update'])->name('audit-programs.update');
            Route::delete('auditprogramme/{program}', [\App\Http\Controllers\Isms\AuditProgramController::class, 'destroy'])->name('audit-programs.destroy');

            Route::get('advisories', [\App\Http\Controllers\Isms\AdvisoryController::class, 'index'])->name('advisories.index');
            Route::get('advisories/import', [\App\Http\Controllers\Isms\AdvisoryController::class, 'create'])->name('advisories.create');
            Route::post('advisories/import', [\App\Http\Controllers\Isms\AdvisoryController::class, 'store'])->name('advisories.store');
            Route::post('advisories/feed-pull', [\App\Http\Controllers\Isms\AdvisoryController::class, 'pullFeed'])->middleware('throttle:6,1')->name('advisories.feed-pull');

            // Lieferantenbewertung (Feature 044, MVP 2/3 „Lieferanten und
            // Verträge"): Kritikalitäts-/Risikobewertung, Sicherheits-
            // anforderungen, Vertragsmerkmale (NDA/AVV/Prüfungsrecht) und
            // wiederkehrende Reviews (SupplierAssessmentService). Überfällige
            // Reviews fließen in die Auditbereitschaft (ungeprüfte Lieferanten).
            Route::get('lieferanten', [\App\Http\Controllers\Isms\SupplierAssessmentController::class, 'index'])->name('suppliers.index');
            Route::get('lieferanten/neu', [\App\Http\Controllers\Isms\SupplierAssessmentController::class, 'create'])->name('suppliers.create');
            Route::post('lieferanten', [\App\Http\Controllers\Isms\SupplierAssessmentController::class, 'store'])->name('suppliers.store');
            Route::get('lieferanten/{supplier}/bearbeiten', [\App\Http\Controllers\Isms\SupplierAssessmentController::class, 'edit'])->name('suppliers.edit');
            Route::put('lieferanten/{supplier}', [\App\Http\Controllers\Isms\SupplierAssessmentController::class, 'update'])->name('suppliers.update');
            Route::post('lieferanten/{supplier}/status', [\App\Http\Controllers\Isms\SupplierAssessmentController::class, 'transition'])->name('suppliers.transition');
            Route::delete('lieferanten/{supplier}', [\App\Http\Controllers\Isms\SupplierAssessmentController::class, 'destroy'])->name('suppliers.destroy');

            // Reifegrad-/Readiness-Assessment (Feature 044, MVP 3): begründete
            // SELBSTEINSCHÄTZUNG der Auditbereitschaft je Geltungsbereich aus
            // den ISMS-Registern (ReadinessAssessmentService). Nie automatische
            // Konformitätsbehauptung — explizit als Selbsteinschätzung markiert.
            Route::get('readiness', [\App\Http\Controllers\Isms\ReadinessController::class, 'index'])->name('readiness');

            // Anforderungen + SoA-Aussagen je Geltungsbereich inkl.
            // Normkatalog-Import (Normprofil-Registry, profile-Pflichtparameter)
            Route::get('anforderungen', [\App\Http\Controllers\Isms\RequirementController::class, 'index'])->name('requirements.index');
            Route::get('anforderungen/export', [\App\Http\Controllers\Isms\RequirementController::class, 'export'])->name('requirements.export');
            Route::get('anforderungen/neu', [\App\Http\Controllers\Isms\RequirementController::class, 'create'])->name('requirements.create');
            Route::post('anforderungen', [\App\Http\Controllers\Isms\RequirementController::class, 'store'])->name('requirements.store');
            Route::post('anforderungen/katalog', [\App\Http\Controllers\Isms\RequirementController::class, 'import'])->name('requirements.import');
            Route::post('anforderungen/oscal', [\App\Http\Controllers\Isms\RequirementController::class, 'importOscal'])->name('requirements.import-oscal');
            Route::get('anforderungen/{requirement}/bearbeiten', [\App\Http\Controllers\Isms\RequirementController::class, 'edit'])->name('requirements.edit');
            Route::put('anforderungen/{requirement}', [\App\Http\Controllers\Isms\RequirementController::class, 'update'])->name('requirements.update');
            Route::delete('anforderungen/{requirement}', [\App\Http\Controllers\Isms\RequirementController::class, 'destroy'])->name('requirements.destroy');
            Route::post('geltungsbereiche/{scope}/aussagen', [\App\Http\Controllers\Isms\RequirementController::class, 'ensureStatements'])->name('statements.ensure');
            Route::get('aussagen/{statement}/bearbeiten', [\App\Http\Controllers\Isms\RequirementController::class, 'editStatement'])->name('statements.edit');
            Route::put('aussagen/{statement}', [\App\Http\Controllers\Isms\RequirementController::class, 'updateStatement'])->name('statements.update');

            // Normneutrale Massnahmen (Mapping auf Anforderungen + Risiken)
            Route::get('massnahmen', [\App\Http\Controllers\Isms\ControlController::class, 'index'])->name('controls.index');
            Route::get('massnahmen/export', [\App\Http\Controllers\Isms\ControlController::class, 'export'])->name('controls.export');
            Route::get('massnahmen/neu', [\App\Http\Controllers\Isms\ControlController::class, 'create'])->name('controls.create');
            Route::post('massnahmen', [\App\Http\Controllers\Isms\ControlController::class, 'store'])->name('controls.store');
            Route::get('massnahmen/{control}/bearbeiten', [\App\Http\Controllers\Isms\ControlController::class, 'edit'])->name('controls.edit');
            Route::put('massnahmen/{control}', [\App\Http\Controllers\Isms\ControlController::class, 'update'])->name('controls.update');
            Route::delete('massnahmen/{control}', [\App\Http\Controllers\Isms\ControlController::class, 'destroy'])->name('controls.destroy');

            // Geltungsbereiche (nur isms.manage; Default-Scope nicht loeschbar)
            Route::get('geltungsbereiche', [\App\Http\Controllers\Isms\ScopeController::class, 'index'])->name('scopes.index');
            Route::get('geltungsbereiche/neu', [\App\Http\Controllers\Isms\ScopeController::class, 'create'])->name('scopes.create');
            Route::post('geltungsbereiche', [\App\Http\Controllers\Isms\ScopeController::class, 'store'])->name('scopes.store');
            Route::get('geltungsbereiche/{scope}/bearbeiten', [\App\Http\Controllers\Isms\ScopeController::class, 'edit'])->name('scopes.edit');
            Route::put('geltungsbereiche/{scope}', [\App\Http\Controllers\Isms\ScopeController::class, 'update'])->name('scopes.update');
            Route::delete('geltungsbereiche/{scope}', [\App\Http\Controllers\Isms\ScopeController::class, 'destroy'])->name('scopes.destroy');

            // Statement of Applicability (druckbare Read-Only-Sicht)
            Route::get('soa', \App\Http\Controllers\Isms\SoaController::class)->name('soa');

            // Zertifizierungen (Feature 046, Inkrement B): Konformitaetsstatus
            // je Scope + Norm/Ausgabe (Statuskette; certified NUR mit heute
            // gueltigem Zertifikat — ConformityService) + Zertifikatsregister.
            Route::get('zertifizierungen', [\App\Http\Controllers\Isms\ConformityController::class, 'index'])->name('conformity.index');
            Route::get('zertifizierungen/neu', [\App\Http\Controllers\Isms\ConformityController::class, 'create'])->name('conformity.create');
            Route::post('zertifizierungen', [\App\Http\Controllers\Isms\ConformityController::class, 'store'])->name('conformity.store');
            Route::post('zertifizierungen/{scope}/anlegen', [\App\Http\Controllers\Isms\ConformityController::class, 'ensure'])->name('conformity.ensure');
            Route::post('zertifizierungen/{normStatus}/status', [\App\Http\Controllers\Isms\ConformityController::class, 'transition'])->name('conformity.transition');
            Route::get('zertifizierungen/{normStatus}/zertifikat/neu', [\App\Http\Controllers\Isms\ConformityController::class, 'createCertificate'])->name('conformity.certificates.create');
            Route::post('zertifizierungen/{normStatus}/zertifikat', [\App\Http\Controllers\Isms\ConformityController::class, 'storeCertificate'])->name('conformity.certificates.store');

            // Audits inkl. Feststellungen + Korrekturmassnahmen (Feature 046,
            // Inkrement C): Statusketten + Abschluss-/Wirksamkeitsregeln
            // zentral im AuditService.
            Route::get('audits', [\App\Http\Controllers\Isms\AuditController::class, 'index'])->name('audits.index');
            Route::get('audits/neu', [\App\Http\Controllers\Isms\AuditController::class, 'create'])->name('audits.create');
            Route::post('audits', [\App\Http\Controllers\Isms\AuditController::class, 'store'])->name('audits.store');
            Route::get('audits/{audit}/bearbeiten', [\App\Http\Controllers\Isms\AuditController::class, 'edit'])->name('audits.edit');
            Route::put('audits/{audit}', [\App\Http\Controllers\Isms\AuditController::class, 'update'])->name('audits.update');
            Route::post('audits/{audit}/status', [\App\Http\Controllers\Isms\AuditController::class, 'transition'])->name('audits.transition');
            Route::delete('audits/{audit}', [\App\Http\Controllers\Isms\AuditController::class, 'destroy'])->name('audits.destroy');
            Route::get('audits/{audit}/feststellungen/neu', [\App\Http\Controllers\Isms\AuditController::class, 'createFinding'])->name('audits.findings.create');
            Route::post('audits/{audit}/feststellungen', [\App\Http\Controllers\Isms\AuditController::class, 'storeFinding'])->name('audits.findings.store');
            Route::get('feststellungen/{finding}/bearbeiten', [\App\Http\Controllers\Isms\AuditController::class, 'editFinding'])->name('audits.findings.edit');
            Route::put('feststellungen/{finding}', [\App\Http\Controllers\Isms\AuditController::class, 'updateFinding'])->name('audits.findings.update');
            Route::post('feststellungen/{finding}/status', [\App\Http\Controllers\Isms\AuditController::class, 'transitionFinding'])->name('audits.findings.transition');
            Route::delete('feststellungen/{finding}', [\App\Http\Controllers\Isms\AuditController::class, 'destroyFinding'])->name('audits.findings.destroy');
            Route::get('feststellungen/{finding}/massnahmen/neu', [\App\Http\Controllers\Isms\AuditController::class, 'createAction'])->name('audits.actions.create');
            Route::post('feststellungen/{finding}/massnahmen', [\App\Http\Controllers\Isms\AuditController::class, 'storeAction'])->name('audits.actions.store');
            Route::get('korrekturmassnahmen/{action}/bearbeiten', [\App\Http\Controllers\Isms\AuditController::class, 'editAction'])->name('audits.actions.edit');
            Route::put('korrekturmassnahmen/{action}', [\App\Http\Controllers\Isms\AuditController::class, 'updateAction'])->name('audits.actions.update');
            Route::post('korrekturmassnahmen/{action}/status', [\App\Http\Controllers\Isms\AuditController::class, 'transitionAction'])->name('audits.actions.transition');
            Route::delete('korrekturmassnahmen/{action}', [\App\Http\Controllers\Isms\AuditController::class, 'destroyAction'])->name('audits.actions.destroy');

            // Managementbewertung (Feature 046, Inkrement C): Freigabe setzt
            // Person + Zeitpunkt; freigegebene Protokolle unveraenderlich.
            Route::get('managementbewertungen', [\App\Http\Controllers\Isms\ManagementReviewController::class, 'index'])->name('reviews.index');
            Route::get('managementbewertungen/neu', [\App\Http\Controllers\Isms\ManagementReviewController::class, 'create'])->name('reviews.create');
            Route::post('managementbewertungen', [\App\Http\Controllers\Isms\ManagementReviewController::class, 'store'])->name('reviews.store');
            Route::get('managementbewertungen/{review}', [\App\Http\Controllers\Isms\ManagementReviewController::class, 'show'])->name('reviews.show');
            Route::get('managementbewertungen/{review}/bearbeiten', [\App\Http\Controllers\Isms\ManagementReviewController::class, 'edit'])->name('reviews.edit');
            Route::put('managementbewertungen/{review}', [\App\Http\Controllers\Isms\ManagementReviewController::class, 'update'])->name('reviews.update');
            Route::post('managementbewertungen/{review}/freigeben', [\App\Http\Controllers\Isms\ManagementReviewController::class, 'approve'])->name('reviews.approve');
            Route::delete('managementbewertungen/{review}', [\App\Http\Controllers\Isms\ManagementReviewController::class, 'destroy'])->name('reviews.destroy');

            // Auditpakete (Feature 046, Inkrement E): stichtagsbezogene,
            // integritätsgeschützte JSON-Exporte (finalize friert ein,
            // verify prüft den SHA-256) + zeitlich begrenzte Prüfer-Links
            // (Token-Erstellung/-Widerruf; der öffentliche Download liegt
            // als audit-packages.public-download außerhalb dieser Gruppe).
            Route::get('auditpakete', [\App\Http\Controllers\Isms\AuditPackageController::class, 'index'])->name('packages.index');
            Route::get('auditpakete/neu', [\App\Http\Controllers\Isms\AuditPackageController::class, 'create'])->name('packages.create');
            Route::post('auditpakete', [\App\Http\Controllers\Isms\AuditPackageController::class, 'store'])->name('packages.store');
            Route::get('auditpakete/{package}/bearbeiten', [\App\Http\Controllers\Isms\AuditPackageController::class, 'edit'])->name('packages.edit');
            Route::put('auditpakete/{package}', [\App\Http\Controllers\Isms\AuditPackageController::class, 'update'])->name('packages.update');
            Route::delete('auditpakete/{package}', [\App\Http\Controllers\Isms\AuditPackageController::class, 'destroy'])->name('packages.destroy');
            Route::post('auditpakete/{package}/finalisieren', [\App\Http\Controllers\Isms\AuditPackageController::class, 'finalize'])->name('packages.finalize');
            Route::post('auditpakete/{package}/pruefen', [\App\Http\Controllers\Isms\AuditPackageController::class, 'verify'])->name('packages.verify');
            Route::get('auditpakete/{package}/download', [\App\Http\Controllers\Isms\AuditPackageController::class, 'download'])->name('packages.download');
            Route::get('auditpakete/{package}/pruefer-links/neu', [\App\Http\Controllers\Isms\AuditPackageController::class, 'createToken'])->name('packages.tokens.create');
            Route::post('auditpakete/{package}/pruefer-links', [\App\Http\Controllers\Isms\AuditPackageController::class, 'storeToken'])->name('packages.tokens.store');
            Route::post('pruefer-links/{token}/widerrufen', [\App\Http\Controllers\Isms\AuditPackageController::class, 'revokeToken'])->name('packages.tokens.revoke');

            // Softwareinventar (Ebene 1): Produkte + Installationen
            Route::get('software', [\App\Http\Controllers\Isms\SoftwareController::class, 'index'])->name('software.index');
            Route::get('software/neu', [\App\Http\Controllers\Isms\SoftwareController::class, 'create'])->name('software.create');
            Route::post('software', [\App\Http\Controllers\Isms\SoftwareController::class, 'store'])->name('software.store');
            Route::get('software/{product}/bearbeiten', [\App\Http\Controllers\Isms\SoftwareController::class, 'edit'])->name('software.edit');
            Route::put('software/{product}', [\App\Http\Controllers\Isms\SoftwareController::class, 'update'])->name('software.update');
            Route::delete('software/{product}', [\App\Http\Controllers\Isms\SoftwareController::class, 'destroy'])->name('software.destroy');
            Route::get('software/{product}/installationen/neu', [\App\Http\Controllers\Isms\SoftwareController::class, 'createInstallation'])->name('software.installations.create');
            Route::post('software/{product}/installationen', [\App\Http\Controllers\Isms\SoftwareController::class, 'storeInstallation'])->name('software.installations.store');
            Route::get('installationen/{installation}/bearbeiten', [\App\Http\Controllers\Isms\SoftwareController::class, 'editInstallation'])->name('software.installations.edit');
            Route::put('installationen/{installation}', [\App\Http\Controllers\Isms\SoftwareController::class, 'updateInstallation'])->name('software.installations.update');
            Route::delete('installationen/{installation}', [\App\Http\Controllers\Isms\SoftwareController::class, 'destroyInstallation'])->name('software.installations.destroy');
        });

        Route::get('onboarding', [OnboardingController::class, '__invoke'])->name('onboarding.index');
        Route::post('onboarding/steps/{step}/skip', [OnboardingController::class, 'skipStep'])->name('onboarding.steps.skip');
        Route::post('onboarding/widget/dismiss', [OnboardingController::class, 'dismissWidget'])->name('onboarding.widget.dismiss');

        // Hilfecenter-Vollseite (Feature 039, MVP-752): Übersicht mit Suche/
        // Bereichen + ausführliche Artikelseiten. Blade-Routen — der
        // JSON-Endpunkt help.topics.show bleibt exklusiv für den Drawer.
        Route::get('hilfe', [\App\Http\Controllers\Help\HelpCenterController::class, 'index'])->name('help.center.index');
        // Artikel-Bilder (MVP-754): Repo-Assets, auth-pflichtig, kein SVG.
        Route::get('hilfe/media/{path}', [\App\Http\Controllers\Help\HelpMediaController::class, 'show'])
            ->where('path', '[A-Za-z0-9_\-\/\.]+')
            ->name('help.center.media');
        Route::get('hilfe/{topic}', [\App\Http\Controllers\Help\HelpCenterController::class, 'show'])
            ->where('topic', '[a-z0-9.\-]+')
            ->name('help.center.show');

        // In-App-Hilfe (MVP-051): topic-Code muss Punkte zulassen (z. B. "diary-entries.create").
        Route::get('help/search', [HelpController::class, 'search'])->name('help.search');
        Route::get('help/topics/{topic}', [HelpController::class, 'show'])
            ->where('topic', '[a-z0-9.\-]+')
            ->name('help.topics.show');
        Route::post('help/topics/{topic}/feedback', [HelpController::class, 'feedback'])
            ->where('topic', '[a-z0-9.\-]+')
            ->middleware('throttle:30,1')
            ->name('help.topics.feedback');

        // Diagnose-Seite (MVP-044)
        Route::get('admin/diagnostics', [DiagnosticsController::class, 'index'])->name('admin.diagnostics.index');
        Route::get('admin/diagnostics.json', [DiagnosticsController::class, 'json'])->name('admin.diagnostics.json');
        Route::post('admin/diagnostics/test-mail', [DiagnosticsController::class, 'testMail'])
            ->middleware('throttle:6,1')
            ->name('admin.diagnostics.test-mail');
        // Überwachungszugang zum Diagnose-JSON (MVP-1618).
        Route::get('admin/diagnostics/tokens/create', [DiagnosticsController::class, 'createToken'])->name('admin.diagnostics.tokens.create');
        Route::post('admin/diagnostics/tokens', [DiagnosticsController::class, 'storeToken'])->middleware('throttle:10,1')->name('admin.diagnostics.tokens.store');
        Route::delete('admin/diagnostics/tokens/{monitoringToken}', [DiagnosticsController::class, 'revokeToken'])->name('admin.diagnostics.tokens.revoke');

        // Einstellungs-Registry (Feature 067, MVP-174)
        Route::get('admin/settings', [SettingsController::class, 'index'])->name('admin.settings.index');
        // Konfigurationsstand-Export (Feature 067 P5; Vollaudit 2026-07, N20).
        Route::get('admin/settings/export.json', [SettingsController::class, 'export'])->name('admin.settings.export');
        Route::get('admin/settings/{key}/history', [SettingsController::class, 'history'])
            ->where('key', '[A-Za-z0-9_.\-]+')
            ->name('admin.settings.history');
        Route::put('admin/settings/{key}', [SettingsController::class, 'update'])
            ->where('key', '[A-Za-z0-9_.\-]+')
            ->name('admin.settings.update');
        Route::delete('admin/settings/{key}', [SettingsController::class, 'reset'])
            ->where('key', '[A-Za-z0-9_.\-]+')
            ->name('admin.settings.reset');

        // Wartungsfenster (Feature 022/041, MVP-055)
        Route::get('admin/maintenance-windows', [MaintenanceWindowController::class, 'index'])->name('admin.maintenance-windows.index');
        Route::get('admin/maintenance-windows/create', [MaintenanceWindowController::class, 'create'])->name('admin.maintenance-windows.create');
        Route::post('admin/maintenance-windows', [MaintenanceWindowController::class, 'store'])->name('admin.maintenance-windows.store');
        Route::post('admin/maintenance-windows/{maintenanceWindow}/{action}', [MaintenanceWindowController::class, 'transition'])
            ->whereIn('action', ['announce', 'start', 'complete', 'extend', 'rollback', 'cancel'])
            ->name('admin.maintenance-windows.transition');

        // Admin-Aufgabencenter (Feature 041, MVP-058)
        Route::get('admin/operations', [OperationsTaskController::class, 'index'])->name('admin.operations.index');
        Route::post('admin/operations/{operationsTask}/done', [OperationsTaskController::class, 'done'])->name('admin.operations.done');
        Route::post('admin/operations/{operationsTask}/reopen', [OperationsTaskController::class, 'reopen'])->name('admin.operations.reopen');
        Route::post('admin/operations/{operationsTask}/snooze', [OperationsTaskController::class, 'snooze'])->name('admin.operations.snooze');
        Route::post('admin/operations/{operationsTask}/delegate', [OperationsTaskController::class, 'delegate'])->name('admin.operations.delegate');
        Route::post('admin/operations/{operationsTask}/ignore', [OperationsTaskController::class, 'ignore'])->name('admin.operations.ignore');

        // Fehlermeldesystem (Feature 041, MVP-053)
        Route::get('problem-reports', [ProblemReportController::class, 'index'])->name('problem-reports.index');
        Route::get('problem-reports/create', [ProblemReportController::class, 'create'])->name('problem-reports.create');
        Route::post('problem-reports', [ProblemReportController::class, 'store'])
            ->middleware('throttle:10,10')
            ->name('problem-reports.store');
        Route::get('admin/problem-reports', [ProblemReportInboxController::class, 'index'])->name('admin.problem-reports.index');
        Route::get('admin/problem-reports/{problemReport}', [ProblemReportInboxController::class, 'show'])->name('admin.problem-reports.show');
        Route::put('admin/problem-reports/{problemReport}/status', [ProblemReportInboxController::class, 'updateStatus'])->name('admin.problem-reports.status');
        Route::post('admin/problem-reports/{problemReport}/convert', [ProblemReportInboxController::class, 'convertToTicket'])->name('admin.problem-reports.convert');
        Route::get('admin/problem-reports/{problemReport}/download', [ProblemReportInboxController::class, 'download'])->name('admin.problem-reports.download');

        // Update-Verfügbarkeit (Feature 022, MVP-054)
        Route::post('admin/components/updates/check', [ComponentsController::class, 'checkUpdates'])
            ->middleware('throttle:4,10')
            ->name('admin.components.updates.check');
        Route::post('admin/components/updates/import', [ComponentsController::class, 'importUpdates'])->name('admin.components.updates.import');
        Route::post('admin/components/updates/{componentUpdate}/snooze', [ComponentsController::class, 'snoozeUpdate'])->name('admin.components.updates.snooze');
        Route::post('admin/components/updates/{componentUpdate}/acknowledge', [ComponentsController::class, 'acknowledgeUpdate'])->name('admin.components.updates.acknowledge');

        // Scheduler-Steuerung (Feature 067, MVP-176/177)
        Route::get('admin/scheduler', [SchedulerController::class, 'index'])->name('admin.scheduler.index');
        Route::get('admin/scheduler/{job}/edit', [SchedulerController::class, 'edit'])->name('admin.scheduler.edit');
        Route::put('admin/scheduler/{job}', [SchedulerController::class, 'update'])->name('admin.scheduler.update');
        Route::post('admin/scheduler/{job}/pause', [SchedulerController::class, 'pause'])->name('admin.scheduler.pause');
        Route::post('admin/scheduler/{job}/resume', [SchedulerController::class, 'resume'])->name('admin.scheduler.resume');
        Route::post('admin/scheduler/{job}/reset', [SchedulerController::class, 'reset'])->name('admin.scheduler.reset');
        Route::post('admin/scheduler/{job}/test-run', [SchedulerController::class, 'testRun'])
            ->middleware('throttle:6,1')
            ->name('admin.scheduler.test-run');

        // Betriebsmetriken (Feature 036)
        Route::get('admin/metrics', [MetricsController::class, 'index'])->name('admin.metrics.index');

        // Offline-Synchronisierung (Feature 004-Restpunkt): Welche Daten sind
        // mobil/offline entstanden, und sind sie angekommen?
        Route::get('admin/offline-sync', [\App\Http\Controllers\Admin\OfflineSyncController::class, 'index'])->name('admin.offline-sync.index');

        // Admin-Sicherheitsübersicht (Feature 016) — read-only Aggregation
        // sicherheitsrelevanter Zustände (Sessions, API-Tokens, Integrationen,
        // letzte Exporte/Supportzugriffe, 2FA-/Verschlüsselungs-Status).
        // Datenführerschaft-Matrix (Restpunkt 69).
        Route::get('admin/datenfuehrerschaft', [\App\Http\Controllers\Admin\DataOwnershipController::class, 'index'])->name('admin.data-ownership.index');
        Route::post('admin/datenfuehrerschaft', [\App\Http\Controllers\Admin\DataOwnershipController::class, 'update'])->name('admin.data-ownership.update');
        Route::get('admin/security', [SecurityController::class, 'index'])->name('admin.security.index');
        // Sicherheitslage der Abhängigkeiten (Rang 70): OSV-Abruf + VEX-Bewertung.
        Route::post('admin/security/advisories/pull', [SecurityController::class, 'pullAdvisories'])
            ->middleware('throttle:6,1')
            ->name('admin.security.advisories.pull');
        Route::put('admin/security/advisories/{advisory}/statement', [SecurityController::class, 'updateAdvisoryStatement'])
            ->name('admin.security.advisories.statement');

        // Quelltext-Integrität (Feature 095, MVP-442): Ampel + Befundliste,
        // Prüf-/Freeze-Läufe als Queue-Jobs — nur Plattform-Admin (Controller).
        Route::get('admin/integrity', [\App\Http\Controllers\Admin\IntegrityController::class, 'index'])->name('admin.integrity.index');
        Route::post('admin/integrity/verify', [\App\Http\Controllers\Admin\IntegrityController::class, 'verify'])
            ->middleware('throttle:6,1')
            ->name('admin.integrity.verify');
        Route::post('admin/integrity/freeze', [\App\Http\Controllers\Admin\IntegrityController::class, 'freeze'])
            ->middleware('throttle:6,1')
            ->name('admin.integrity.freeze');
        // Lockdown aufheben (MVP-1612): Plattformbetrieb, auditiert.
        Route::post('admin/integrity/release', [\App\Http\Controllers\Admin\IntegrityController::class, 'release'])
            ->middleware('throttle:6,1')
            ->name('admin.integrity.release');

        // Angriffserkennung (Feature 096, MVP-445): Security-Events-Dashboard —
        // nur Plattform-Admin (Controller), plattformweite Daten.
        Route::get('admin/security-events', [\App\Http\Controllers\Admin\SecurityEventsController::class, 'index'])->name('admin.security-events.index');
        Route::post('admin/security-events/ip-bans/{ban}/release', [\App\Http\Controllers\Admin\SecurityEventsController::class, 'releaseIpBan'])->name('admin.security-events.ip-bans.release');
        // Kontoübernahme bestätigen (MVP-1008): Konto sichern statt nur abmelden.
        Route::post('admin/security-events/{event}/secure-account', [\App\Http\Controllers\Admin\SecurityEventsController::class, 'secureAccount'])->name('admin.security-events.secure-account');

        // Angemeldete Nutzer / Sitzungen (Feature 085): auflisten + fernabmelden.
        Route::get('admin/sessions', [SessionController::class, 'index'])->name('admin.sessions.index');
        Route::get('admin/sessions/data', [SessionController::class, 'data'])->name('admin.sessions.data');
        Route::delete('admin/sessions/user/{userSqid}', [SessionController::class, 'destroyAllForUser'])
            ->name('admin.sessions.user.destroy');
        Route::post('admin/sessions/user/{userSqid}/secure', [SessionController::class, 'secureUser'])
            ->name('admin.sessions.user.secure');
        Route::delete('admin/sessions/tokens/{tokenSqid}', [SessionController::class, 'destroyToken'])
            ->name('admin.sessions.tokens.destroy');
        Route::delete('admin/sessions/devices/{deviceSqid}', [SessionController::class, 'destroyLocationDevice'])
            ->name('admin.sessions.devices.destroy');
        Route::delete('admin/sessions/terminals/{terminalSqid}', [SessionController::class, 'deactivateTerminal'])
            ->name('admin.sessions.terminals.deactivate');
        Route::delete('admin/sessions/{id}', [SessionController::class, 'destroySession'])->name('admin.sessions.destroy');

        // Anmelderichtlinie der Organisation (Feature 205, MVP-1654–1657):
        // Zeiten, Netze, Passkey-Pflicht, Gerätefreigaben und Notaus. Rechte im Controller.
        Route::get('admin/anmelderichtlinie', [\App\Http\Controllers\Auth\LoginPolicyController::class, 'index'])->name('admin.login-policy.index');
        Route::get('admin/anmelderichtlinie/bearbeiten', [\App\Http\Controllers\Auth\LoginPolicyController::class, 'edit'])->name('admin.login-policy.edit');
        Route::put('admin/anmelderichtlinie', [\App\Http\Controllers\Auth\LoginPolicyController::class, 'update'])->middleware('throttle:30,1')->name('admin.login-policy.update');
        Route::post('admin/anmelderichtlinie/geraete/{deviceSqid}/freigeben', [\App\Http\Controllers\Auth\LoginPolicyController::class, 'approveDevice'])->name('admin.login-policy.devices.approve');
        Route::post('admin/anmelderichtlinie/geraete/{deviceSqid}/ablehnen', [\App\Http\Controllers\Auth\LoginPolicyController::class, 'rejectDevice'])->name('admin.login-policy.devices.reject');
        Route::delete('admin/anmelderichtlinie/geraete/{deviceSqid}', [\App\Http\Controllers\Auth\LoginPolicyController::class, 'forgetDevice'])->name('admin.login-policy.devices.destroy');
        Route::get('admin/anmelderichtlinie/notaus', [\App\Http\Controllers\Auth\LoginPolicyController::class, 'lockdownDialog'])->name('admin.login-policy.lockdown.create');
        Route::post('admin/anmelderichtlinie/notaus', [\App\Http\Controllers\Auth\LoginPolicyController::class, 'engageLockdown'])->middleware('throttle:6,1')->name('admin.login-policy.lockdown.store');
        Route::delete('admin/anmelderichtlinie/notaus', [\App\Http\Controllers\Auth\LoginPolicyController::class, 'liftLockdown'])->middleware('throttle:6,1')->name('admin.login-policy.lockdown.destroy');

        // Backup- & Restore-Status (Feature 017) — plattformweite Admin-Sicht
        Route::get('admin/backup', [BackupStatusController::class, 'status'])->name('admin.backup.status');
        Route::get('admin/backup/restore-tests/create', [BackupStatusController::class, 'createRestoreTest'])
            ->name('admin.backup.restore-tests.create');
        Route::post('admin/backup/restore-tests', [BackupStatusController::class, 'storeRestoreTest'])
            ->name('admin.backup.restore-tests.store');

        // Komponenten- und Versionsübersicht inkl. Release-SBOM (Feature 044)
        Route::get('admin/components', [ComponentsController::class, 'index'])->name('admin.components.index');
        Route::post('admin/components/sbom', [ComponentsController::class, 'generate'])
            ->middleware('throttle:6,1')
            ->name('admin.components.sbom.generate');
        Route::get('admin/components/sbom/download', [ComponentsController::class, 'download'])->name('admin.components.sbom.download');
        Route::post('admin/components/vex', [ComponentsController::class, 'vex'])
            ->middleware('throttle:6,1')
            ->name('admin.components.vex');
        // Signiertes/integritätsgesichertes Release-Manifest (Feature 022)
        Route::post('admin/components/manifest', [ComponentsController::class, 'manifest'])
            ->middleware('throttle:6,1')
            ->name('admin.components.manifest.generate');
        Route::get('admin/components/manifest/download', [ComponentsController::class, 'manifestDownload'])->name('admin.components.manifest.download');

        // Supportbericht (MVP-045)
        Route::get('admin/support/report', [SupportReportController::class, 'index'])->name('admin.support.report.index');
        Route::post('admin/support/report', [SupportReportController::class, 'generate'])
            ->middleware('throttle:3,1')
            ->name('admin.support.report.generate');
        // JSON-Variante (Feature 041): reine JSON-Datei + Browser-Vorschau ohne ZIP.
        Route::get('admin/support/report/download', [SupportReportController::class, 'download'])
            ->middleware('throttle:6,1')
            ->name('admin.support.report.download');
        Route::get('admin/support/report/preview', [SupportReportController::class, 'preview'])
            ->middleware('throttle:6,1')
            ->name('admin.support.report.preview');

        // Supportzugriffe-Audit (MVP-004)
        Route::get('admin/support/access-audit', [SupportAccessAuditController::class, 'index'])
            ->name('admin.support.access-audit.index');

        // Temporäre Supportfreigabe + Impersonation (Rang 64). Der Stop-
        // Endpunkt liegt bewusst NICHT unter einem gesperrten Namensraum,
        // damit er in der Support-Sitzung erreichbar bleibt.
        Route::get('admin/support/grants', [SupportAccessGrantController::class, 'index'])
            ->name('admin.support.grants.index');
        Route::get('admin/support/grants/create', [SupportAccessGrantController::class, 'create'])
            ->name('admin.support.grants.create');
        Route::post('admin/support/grants', [SupportAccessGrantController::class, 'store'])
            ->name('admin.support.grants.store');
        Route::post('admin/support/grants/{grant}/revoke', [SupportAccessGrantController::class, 'revoke'])
            ->name('admin.support.grants.revoke');
        Route::post('admin/support/impersonate/{user}', [SupportImpersonationController::class, 'store'])
            ->name('admin.support.impersonate.start');
        Route::post('admin/support/impersonate-stop', [SupportImpersonationController::class, 'destroy'])
            ->name('admin.support.impersonate.stop');

        // Funktionsumfang der Organisation (Feature 081, MVP-373):
        // Presets + Modul-Checkliste, Recht organization.scope.manage.
        Route::get('admin/scope', [\App\Http\Controllers\Admin\ScopeAdminController::class, 'index'])->name('admin.scope.index');
        Route::post('admin/scope', [\App\Http\Controllers\Admin\ScopeAdminController::class, 'save'])->name('admin.scope.save');
        Route::post('admin/scope/startseiten', [\App\Http\Controllers\Admin\ScopeAdminController::class, 'saveStartPages'])->name('admin.scope.startpages');
        // Geltungsmodus (Feature 165, MVP-1188).
        Route::post('admin/scope/modus', [\App\Http\Controllers\Admin\ScopeAdminController::class, 'saveMode'])->name('admin.scope.mode');
        // Einrichtung „Was möchten Sie erledigen?" (Feature 165, MVP-1189).
        Route::get('admin/scope/einrichtung', [\App\Http\Controllers\Admin\ScopeAdminController::class, 'setup'])->name('admin.scope.setup');
        Route::post('admin/scope/einrichtung', [\App\Http\Controllers\Admin\ScopeAdminController::class, 'applySetup'])->name('admin.scope.setup.apply');
        // Erweiterung mit Vorschau (MVP-1195) und Rücknahme (MVP-1196).
        Route::get('admin/scope/erweitern', [\App\Http\Controllers\Admin\ScopeAdminController::class, 'growth'])->name('admin.scope.growth');
        Route::post('admin/scope/erweitern', [\App\Http\Controllers\Admin\ScopeAdminController::class, 'activate'])->name('admin.scope.growth.activate');
        Route::get('admin/scope/ruecknahme', [\App\Http\Controllers\Admin\ScopeAdminController::class, 'revertPreview'])->name('admin.scope.revert');
        Route::post('admin/scope/ruecknahme', [\App\Http\Controllers\Admin\ScopeAdminController::class, 'revert'])->name('admin.scope.revert.apply');

        // Arbeitsbereiche kuratieren (Feature 082, MVP-379): welche Fokus-
        // Ansichten die Org anbietet, Default + Umbenennung. Recht wie Scope.
        Route::get('admin/workspaces', [\App\Http\Controllers\Admin\WorkspaceAdminController::class, 'index'])->name('admin.workspaces.index');
        Route::post('admin/workspaces', [\App\Http\Controllers\Admin\WorkspaceAdminController::class, 'save'])->name('admin.workspaces.save');

        // Lizenz-Admin (MVP-047)
        Route::get('admin/license', [LicenseAdminController::class, 'index'])->name('admin.license.index');
        // Rechnungsdaten und Tarifanfrage des Mandanten (MVP-957).
        Route::get('admin/abrechnungsdaten', [\App\Http\Controllers\Admin\BillingProfileController::class, 'show'])->name('admin.billing-profile.show');
        Route::put('admin/abrechnungsdaten', [\App\Http\Controllers\Admin\BillingProfileController::class, 'update'])->name('admin.billing-profile.update');
        Route::post('admin/abrechnungsdaten/tarifanfrage', [\App\Http\Controllers\Admin\BillingProfileController::class, 'requestPlan'])->name('admin.billing-profile.plan-request');
        Route::post('admin/abrechnungsdaten/tarifanfrage/{planRequest}/zurueckziehen', [\App\Http\Controllers\Admin\BillingProfileController::class, 'withdraw'])->name('admin.billing-profile.withdraw');
        Route::post('admin/license/flags/{flag}/toggle', [LicenseAdminController::class, 'toggleFlag'])
            ->where('flag', '[A-Za-z0-9._-]+')
            ->name('admin.license.flags.toggle');
        // MVP-052: org-bezogene Modulkonfiguration (lizenzierte Module
        // aktivieren/deaktivieren). Org-Admin (platform.featureFlag.override).
        Route::post('admin/license/modules/disable', [LicenseAdminController::class, 'disableModule'])->name('admin.license.modules.disable');
        Route::post('admin/license/modules/enable', [LicenseAdminController::class, 'enableModule'])->name('admin.license.modules.enable');
        Route::post('admin/license/org', [LicenseAdminController::class, 'installOrg'])->name('admin.license.org.install');
        Route::delete('admin/license/org', [LicenseAdminController::class, 'removeOrg'])->name('admin.license.org.remove');
        Route::post('admin/license/org/issue', [LicenseAdminController::class, 'issueOrg'])->name('admin.license.org.issue');
        Route::post('admin/license/tenant-status', [LicenseAdminController::class, 'setTenantStatus'])->name('admin.license.tenantStatus');
        Route::get('admin/license/issuer', [LicenseAdminController::class, 'issuer'])->name('admin.license.issuer');
        Route::post('admin/license/issuer', [LicenseAdminController::class, 'issueKey'])->name('admin.license.issuer.create');

        // Demo-Mandant (MVP-050)
        Route::get('admin/demo', [DemoTenantController::class, 'index'])->name('admin.demo.index');
        Route::post('admin/demo/seed', [DemoTenantController::class, 'seed'])
            ->middleware('throttle:3,1')
            ->name('admin.demo.seed');
        Route::post('admin/demo/reset', [DemoTenantController::class, 'reset'])
            ->middleware('throttle:3,1')
            ->name('admin.demo.reset');
        // freshDemoOrg (MVP-349): neue, isolierte Demo-Org aus Musterbranche —
        // NUR Plattform-Admin (OrganizationPolicy::create im Controller).
        Route::get('admin/demo/fresh-org', [DemoTenantController::class, 'createFreshOrg'])
            ->name('admin.demo.fresh-org.create');
        Route::post('admin/demo/fresh-org', [DemoTenantController::class, 'storeFreshOrg'])
            ->middleware('throttle:3,1')
            ->name('admin.demo.fresh-org.store');

        // Datenschutzseite (MVP-005; §3.5/§3.9 via MVP-327)
        Route::get('admin/privacy', [PrivacyController::class, 'index'])->name('admin.privacy.index');
        Route::get('admin/privacy/export', [PrivacyController::class, 'export'])->name('admin.privacy.export');
        // §3.9: Datenschutzbericht als PDF (Name/Pfad gemäß Konzept §2.1,
        // Permission privacy.report.export wird im Controller geprüft).
        Route::get('admin/privacy/report.pdf', [PrivacyController::class, 'report'])->name('admin.privacy.report');
        Route::delete('admin/privacy/sessions/{id}', [PrivacyController::class, 'destroySession'])
            ->where('id', '[A-Za-z0-9\-_]+')
            ->name('admin.privacy.sessions.destroy');
        Route::delete('admin/privacy/tokens/{id}', [PrivacyController::class, 'destroyToken'])
            ->where('id', '[A-Za-z0-9]+')
            ->name('admin.privacy.tokens.destroy');

        Route::get('diary/export.csv', [DiaryExportController::class, 'csv'])->name('diary.export.csv');
        Route::get('diary/export.pdf', [DiaryExportController::class, 'pdf'])->name('diary.export.pdf');

        Route::resource('holidays', HolidayController::class)->except('show');

        // Periodenaufträge mit interner Prüfung (Feature 198): Prüf-Warteschlange und
        // Folgeperiode gesammelt — vor der Ressource, sonst greift diary/{diary}.
        Route::get('diary/review-queue', [\App\Http\Controllers\Diary\DiaryReviewController::class, 'queue'])->name('diary.review-queue');
        Route::get('diary/follow-up', [\App\Http\Controllers\Diary\DiaryFollowUpController::class, 'index'])->name('diary.follow-up.index');
        Route::post('diary/follow-up', [\App\Http\Controllers\Diary\DiaryFollowUpController::class, 'bulkStore'])->name('diary.follow-up.bulk');
        Route::post('diary/{diary}/follow-up', [\App\Http\Controllers\Diary\DiaryFollowUpController::class, 'store'])->name('diary.follow-up.store');
        Route::patch('diary/{diary}/review-requirement', [\App\Http\Controllers\Diary\DiaryReviewController::class, 'requirement'])->name('diary.review-requirement');
        // Mehrfachauswahl „Zuständigkeit ändern“ der Auftragsliste (Feature 202, MVP-1648) — vor der Ressource.
        Route::post('diary/zustaendigkeit', [\App\Http\Controllers\Diary\DiaryAssignmentController::class, 'bulk'])->name('diary.bulk-assign');
        // Phase 206: Routinen/Stapel (Features 210, 212) — Routinen ohne Projekt und Stapel „Zu vergeben“, vor der Ressource.
        Route::get('diary/routinen', [\App\Http\Controllers\Diary\OrderRoutineController::class, 'index'])->name('diary.routines.index');
        Route::get('diary/routinen/neu', [\App\Http\Controllers\Diary\OrderRoutineController::class, 'create'])->name('diary.routines.create');
        Route::post('diary/routinen', [\App\Http\Controllers\Diary\OrderRoutineController::class, 'store'])->name('diary.routines.store');
        Route::get('diary/routinen/{routine}/bearbeiten', [\App\Http\Controllers\Diary\OrderRoutineController::class, 'edit'])->name('diary.routines.edit');
        Route::put('diary/routinen/{routine}', [\App\Http\Controllers\Diary\OrderRoutineController::class, 'update'])->name('diary.routines.update');
        Route::delete('diary/routinen/{routine}', [\App\Http\Controllers\Diary\OrderRoutineController::class, 'destroy'])->name('diary.routines.destroy');
        Route::get('diary/routinen/{routine}/vorschau', [\App\Http\Controllers\Diary\OrderRoutineController::class, 'preview'])->name('diary.routines.preview');
        Route::post('diary/routinen/{routine}/erzeugen', [\App\Http\Controllers\Diary\OrderRoutineController::class, 'run'])->name('diary.routines.run');
        Route::get('diary/stapel', [\App\Http\Controllers\Diary\OrderStackController::class, 'index'])->name('diary.stack.index');
        Route::post('diary/stapel/nehmen', [\App\Http\Controllers\Diary\OrderStackController::class, 'take'])->name('diary.stack.take');
        Route::get('diary/stapel/einstellungen', [\App\Http\Controllers\Diary\OrderStackSettingsController::class, 'edit'])->name('diary.stack.settings.edit');
        Route::put('diary/stapel/einstellungen', [\App\Http\Controllers\Diary\OrderStackSettingsController::class, 'update'])->name('diary.stack.settings.update');
        Route::get('diary/{diary}/zurueck-in-den-stapel', [\App\Http\Controllers\Diary\OrderStackController::class, 'giveBackDialog'])->name('diary.stack.give-back.create');
        Route::post('diary/{diary}/zurueck-in-den-stapel', [\App\Http\Controllers\Diary\OrderStackController::class, 'giveBack'])->name('diary.stack.give-back');
        // Phase 206: Unterlagen/Parken (Features 210, 211) — Liste „Wartet auf Kunde“, Datenblatt, Anforderungsliste und Parken; feste Pfade vor der Ressource.
        Route::get('diary/wartet-auf-kunde', [\App\Http\Controllers\Diary\OrderWaitingController::class, 'index'])->name('diary.waiting');
        Route::get('diary/wartet-auf-kunde/erinnern', [\App\Http\Controllers\Diary\OrderWaitingController::class, 'remindDialog'])->name('diary.waiting.remind-dialog');
        Route::post('diary/wartet-auf-kunde/erinnern', [\App\Http\Controllers\Diary\OrderWaitingController::class, 'remind'])->name('diary.waiting.remind');
        Route::get('diary/wartet-auf-kunde/einstellungen', [\App\Http\Controllers\Diary\OrderWaitingController::class, 'settingsDialog'])->name('diary.waiting.settings.edit');
        Route::put('diary/wartet-auf-kunde/einstellungen', [\App\Http\Controllers\Diary\OrderWaitingController::class, 'updateSettings'])->name('diary.waiting.settings.update');
        Route::get('diary/unterlagen-datenblatt', [\App\Http\Controllers\Diary\DocumentExpectationController::class, 'index'])->name('diary.document-checklists.index');
        Route::post('diary/unterlagen-datenblatt', [\App\Http\Controllers\Diary\DocumentExpectationController::class, 'store'])->name('diary.document-checklists.store');
        Route::put('diary/unterlagen-datenblatt/{expectation}', [\App\Http\Controllers\Diary\DocumentExpectationController::class, 'update'])->name('diary.document-checklists.update');
        Route::delete('diary/unterlagen-datenblatt/{expectation}', [\App\Http\Controllers\Diary\DocumentExpectationController::class, 'destroy'])->name('diary.document-checklists.destroy');
        Route::post('diary/{diary}/parken', [\App\Http\Controllers\Diary\OrderParkingController::class, 'store'])->name('diary.park');
        Route::delete('diary/{diary}/parken', [\App\Http\Controllers\Diary\OrderParkingController::class, 'destroy'])->name('diary.park.resume');
        Route::post('diary/{diary}/warten-beenden', [\App\Http\Controllers\Diary\OrderDocumentController::class, 'endWaiting'])->name('diary.waiting.end');
        Route::post('diary/{diary}/unterlagen', [\App\Http\Controllers\Diary\OrderDocumentController::class, 'store'])->name('diary.documents.store');
        Route::post('diary/{diary}/unterlagen/datenblatt', [\App\Http\Controllers\Diary\OrderDocumentController::class, 'seed'])->name('diary.documents.seed');
        Route::post('diary/{diary}/unterlagen/vorjahr', [\App\Http\Controllers\Diary\OrderDocumentController::class, 'copy'])->name('diary.documents.copy');
        Route::get('diary/{diary}/unterlagen/anfordern', [\App\Http\Controllers\Diary\OrderDocumentController::class, 'requestDialog'])->name('diary.documents.request-dialog');
        Route::post('diary/{diary}/unterlagen/anfordern', [\App\Http\Controllers\Diary\OrderDocumentController::class, 'request'])->name('diary.documents.request');
        Route::put('diary/{diary}/unterlagen/{position}', [\App\Http\Controllers\Diary\OrderDocumentController::class, 'update'])->name('diary.documents.update');
        Route::delete('diary/{diary}/unterlagen/{position}', [\App\Http\Controllers\Diary\OrderDocumentController::class, 'destroy'])->name('diary.documents.destroy');
        Route::post('diary/{diary}/unterlagen/{position}/eingang', [\App\Http\Controllers\Diary\OrderDocumentController::class, 'receive'])->name('diary.documents.receive');
        Route::post('diary/{diary}/unterlagen/{position}/entfaellt', [\App\Http\Controllers\Diary\OrderDocumentController::class, 'waive'])->name('diary.documents.waive');
        Route::post('diary/{diary}/unterlagen/{position}/offen', [\App\Http\Controllers\Diary\OrderDocumentController::class, 'reopen'])->name('diary.documents.reopen');
        // Phase 206: Feature 218 (MVP-2073) — Dokument zur Kundenfreigabe vorlegen, zurückziehen, Mailantwort als Freigabe erfassen.
        Route::get('diary/{diary}/freigabe', [\App\Http\Controllers\Diary\OrderApprovalController::class, 'create'])->name('diary.approvals.create');
        Route::post('diary/{diary}/freigabe', [\App\Http\Controllers\Diary\OrderApprovalController::class, 'store'])->name('diary.approvals.store');
        Route::post('diary/{diary}/freigabe/{approval}/zurueckziehen', [\App\Http\Controllers\Diary\OrderApprovalController::class, 'withdraw'])->name('diary.approvals.withdraw');
        Route::post('diary/{diary}/freigabe/{approval}/mailantwort', [\App\Http\Controllers\Diary\OrderApprovalController::class, 'recordMailApproval'])->name('diary.approvals.record-mail');
        // Leistungsplan je Kunde und Periode (Feature 199, MVP-1638–1640): Sichten, Zelle, Perioden anlegen, Import, Kundenabgleich.
        Route::get('leistungsplan', [\App\Http\Controllers\ServicePlan\ServicePlanController::class, 'index'])->name('service-plan.index');
        Route::get('leistungsplan/perioden', [\App\Http\Controllers\ServicePlan\ServicePlanController::class, 'periods'])->name('service-plan.periods.index');
        Route::get('leistungsplan/perioden/anlegen', [\App\Http\Controllers\ServicePlan\ServicePlanController::class, 'createPeriodsDialog'])->name('service-plan.periods.create-dialog');
        Route::post('leistungsplan/perioden/anlegen', [\App\Http\Controllers\ServicePlan\ServicePlanController::class, 'createPeriods'])->name('service-plan.periods.create');
        Route::get('leistungsplan/zelle', [\App\Http\Controllers\ServicePlan\ServicePlanCellController::class, 'edit'])->name('service-plan.cell.edit');
        Route::post('leistungsplan/zelle', [\App\Http\Controllers\ServicePlan\ServicePlanCellController::class, 'update'])->name('service-plan.cell.update');
        Route::get('leistungsplan/zelle/auftrag', [\App\Http\Controllers\ServicePlan\ServicePlanCellController::class, 'order'])->name('service-plan.cell.order');
        Route::get('leistungsplan/import', [\App\Http\Controllers\ServicePlan\ServicePlanImportController::class, 'create'])->name('service-plan.import.create');
        Route::get('leistungsplan/import/vorlage/{kind}.csv', [\App\Http\Controllers\ServicePlan\ServicePlanImportController::class, 'template'])->whereIn('kind', ['jahresliste', 'periodenliste'])->name('service-plan.import.template');
        Route::post('leistungsplan/import', [\App\Http\Controllers\ServicePlan\ServicePlanImportController::class, 'preview'])->name('service-plan.import.preview');
        Route::post('leistungsplan/import/uebernehmen', [\App\Http\Controllers\ServicePlan\ServicePlanImportController::class, 'store'])->name('service-plan.import.store');
        Route::get('leistungsplan/kundenabgleich', [\App\Http\Controllers\ServicePlan\CustomerReconciliationController::class, 'create'])->name('service-plan.reconcile.create');
        Route::get('leistungsplan/kundenabgleich/vorlage.csv', [\App\Http\Controllers\ServicePlan\CustomerReconciliationController::class, 'template'])->name('service-plan.reconcile.template');
        Route::post('leistungsplan/kundenabgleich', [\App\Http\Controllers\ServicePlan\CustomerReconciliationController::class, 'preview'])->name('service-plan.reconcile.preview');
        Route::post('leistungsplan/kundenabgleich/uebernehmen', [\App\Http\Controllers\ServicePlan\CustomerReconciliationController::class, 'store'])->name('service-plan.reconcile.store');
        // Leistungsvorlagen der Organisation pflegen (Feature 199).
        Route::get('leistungsplan/vorlagen', [\App\Http\Controllers\ServicePlan\ServiceTemplateController::class, 'index'])->name('service-plan.templates.index');
        Route::get('leistungsplan/vorlagen/neu', [\App\Http\Controllers\ServicePlan\ServiceTemplateController::class, 'create'])->name('service-plan.templates.create');
        Route::post('leistungsplan/vorlagen', [\App\Http\Controllers\ServicePlan\ServiceTemplateController::class, 'store'])->name('service-plan.templates.store');
        Route::get('leistungsplan/vorlagen/{serviceTemplate}/bearbeiten', [\App\Http\Controllers\ServicePlan\ServiceTemplateController::class, 'edit'])->name('service-plan.templates.edit');
        Route::put('leistungsplan/vorlagen/{serviceTemplate}', [\App\Http\Controllers\ServicePlan\ServiceTemplateController::class, 'update'])->name('service-plan.templates.update');
        Route::delete('leistungsplan/vorlagen/{serviceTemplate}', [\App\Http\Controllers\ServicePlan\ServiceTemplateController::class, 'destroy'])->name('service-plan.templates.destroy');
        Route::resource('diary', DiaryController::class)->parameters(['diary' => 'diary']);
        Route::post('diary/{diary}/archive', [DiaryController::class, 'archive'])->name('diary.archive');
        Route::post('diary/{diary}/restore', [DiaryController::class, 'restore'])->name('diary.restore');
        Route::post('diary/{diary}/lifecycle/{action}', DiaryLifecycleController::class)
            ->whereIn('action', ['accept', 'reject', 'start', 'pause', 'resume', 'complete', 'handover', 'markInvoiced', 'cancel', 'submitReview', 'withdrawReview', 'approveReview', 'queryReview', 'resubmitReview', 'approveAndComplete'])
            ->name('diary.lifecycle');
        Route::get('diary/{diary}/case-file', DiaryCaseFileController::class)->name('diary.case-file');
        // Interne Fallakte als serverseitiges PDF (MVP-349): gleicher Daten-
        // umfang und gleiches Recht wie die HTML-Fallakte (inkl. interner
        // Einträge — Unterschied zum kundensichtbaren Portal-PDF).
        Route::get('diary/{diary}/case-file.pdf', [DiaryCaseFileController::class, 'pdf'])->name('diary.case-file.pdf');

        // Sprachdiktat (MVP-1060): Aufnahme annehmen, Ergebnis abholen (nur die eigene Person).
        Route::post('diktat', [\App\Http\Controllers\Media\DictationController::class, 'store'])->middleware('throttle:20,1')->name('dictations.store');
        Route::get('diktat/{dictation}', [\App\Http\Controllers\Media\DictationController::class, 'show'])->name('dictations.show');

        // Aufmaß (MVP-1058/1059): Blätter am Auftrag, Projekt oder LV.
        Route::get('aufmass/neu', [\App\Http\Controllers\Takeoff\TakeoffController::class, 'create'])->name('takeoffs.create');
        Route::post('aufmass', [\App\Http\Controllers\Takeoff\TakeoffController::class, 'store'])->name('takeoffs.store');
        Route::get('aufmass/{takeoff}', [\App\Http\Controllers\Takeoff\TakeoffController::class, 'show'])->name('takeoffs.show');
        Route::get('aufmass/{takeoff}/bearbeiten', [\App\Http\Controllers\Takeoff\TakeoffController::class, 'edit'])->name('takeoffs.edit');
        Route::put('aufmass/{takeoff}', [\App\Http\Controllers\Takeoff\TakeoffController::class, 'update'])->name('takeoffs.update');
        Route::delete('aufmass/{takeoff}', [\App\Http\Controllers\Takeoff\TakeoffController::class, 'destroy'])->name('takeoffs.destroy');
        Route::post('aufmass/{takeoff}/status', [\App\Http\Controllers\Takeoff\TakeoffController::class, 'transition'])->name('takeoffs.transition');
        Route::post('aufmass/{takeoff}/uebernahme', [\App\Http\Controllers\Takeoff\TakeoffController::class, 'transfer'])->name('takeoffs.transfer');
        Route::get('aufmass/{takeoff}/pdf', [\App\Http\Controllers\Takeoff\TakeoffController::class, 'pdf'])->name('takeoffs.pdf');
        Route::get('aufmass/{takeoff}/zeilen/neu', [\App\Http\Controllers\Takeoff\TakeoffController::class, 'lineForm'])->name('takeoffs.lines.create');
        Route::post('aufmass/{takeoff}/zeilen', [\App\Http\Controllers\Takeoff\TakeoffController::class, 'storeLine'])->name('takeoffs.lines.store');
        Route::get('aufmass/{takeoff}/zeilen/{line}/bearbeiten', [\App\Http\Controllers\Takeoff\TakeoffController::class, 'lineForm'])->name('takeoffs.lines.edit');
        Route::put('aufmass/{takeoff}/zeilen/{line}', [\App\Http\Controllers\Takeoff\TakeoffController::class, 'updateLine'])->name('takeoffs.lines.update');
        Route::delete('aufmass/{takeoff}/zeilen/{line}', [\App\Http\Controllers\Takeoff\TakeoffController::class, 'destroyLine'])->name('takeoffs.lines.destroy');

        // Disposition / Einsatzplanung (Feature 028): Konfliktvorschau + Status.
        // Terminanfragen-Inbox + buchbare Leistungsarten (Feature 087,
        // MVP-666–668): zweiphasig — der Kunde fragt an, hier wird entschieden.
        Route::get('terminanfragen', [\App\Http\Controllers\Calendar\AppointmentInboxController::class, 'index'])->name('appointments.index');
        Route::post('terminanfragen/{appointmentRequest}/bestaetigen', [\App\Http\Controllers\Calendar\AppointmentInboxController::class, 'confirm'])->name('appointments.confirm');
        Route::post('terminanfragen/{appointmentRequest}/ablehnen', [\App\Http\Controllers\Calendar\AppointmentInboxController::class, 'decline'])->name('appointments.decline');
        Route::post('terminanfragen/{appointmentRequest}/vorschlagen', [\App\Http\Controllers\Calendar\AppointmentInboxController::class, 'propose'])->name('appointments.propose');
        Route::post('terminanfragen/{appointmentRequest}/umbuchen', [\App\Http\Controllers\Calendar\AppointmentInboxController::class, 'reschedule'])->name('appointments.reschedule');
        Route::get('terminanfragen/leistungsarten/neu', [\App\Http\Controllers\Calendar\AppointmentInboxController::class, 'createService'])->name('appointments.services.create');
        Route::post('terminanfragen/leistungsarten', [\App\Http\Controllers\Calendar\AppointmentInboxController::class, 'storeService'])->name('appointments.services.store');
        Route::post('terminanfragen/leistungsarten/{bookableService}/aktiv', [\App\Http\Controllers\Calendar\AppointmentInboxController::class, 'toggleService'])->name('appointments.services.toggle');
        // Leistungsart bearbeiten, Anfrage einem Kunden oder Lead zuordnen (MVP-1610).
        Route::get('terminanfragen/leistungsarten/{bookableService}/bearbeiten', [\App\Http\Controllers\Calendar\AppointmentInboxController::class, 'editService'])->name('appointments.services.edit');
        Route::put('terminanfragen/leistungsarten/{bookableService}', [\App\Http\Controllers\Calendar\AppointmentInboxController::class, 'updateService'])->name('appointments.services.update');
        Route::get('terminanfragen/{appointmentRequest}/zuordnen', [\App\Http\Controllers\Calendar\AppointmentInboxController::class, 'assignForm'])->name('appointments.assign.form');
        Route::post('terminanfragen/{appointmentRequest}/zuordnen', [\App\Http\Controllers\Calendar\AppointmentInboxController::class, 'assign'])->name('appointments.assign');

        // Wächterrundgänge (Feature 089, MVP-663–665): Kontrollpunkte mit
        // Soll-Fenstern, Scan-Nachweis und Abweichungs-Eskalation.
        Route::get('rundgaenge', [\App\Http\Controllers\Patrol\PatrolController::class, 'index'])->name('patrols.index');
        Route::get('rundgaenge/neu', [\App\Http\Controllers\Patrol\PatrolController::class, 'create'])->name('patrols.create');
        Route::get('rundgaenge/bericht', [\App\Http\Controllers\Patrol\PatrolReportController::class, 'index'])->name('patrols.report');
        Route::post('rundgaenge', [\App\Http\Controllers\Patrol\PatrolController::class, 'store'])->name('patrols.store');
        Route::get('rundgaenge/lauf/{patrolRun}', [\App\Http\Controllers\Patrol\PatrolController::class, 'showRun'])->name('patrols.runs.show');
        Route::post('rundgaenge/lauf/{patrolRun}/scan', [\App\Http\Controllers\Patrol\PatrolController::class, 'scan'])->name('patrols.runs.scan');
        Route::post('rundgaenge/lauf/{patrolRun}/abschluss', [\App\Http\Controllers\Patrol\PatrolController::class, 'complete'])->name('patrols.runs.complete');
        Route::get('rundgaenge/lauf/{patrolRun}/abbruch', [\App\Http\Controllers\Patrol\PatrolController::class, 'abortCreate'])->name('patrols.runs.abort.create');
        Route::post('rundgaenge/lauf/{patrolRun}/abbruch', [\App\Http\Controllers\Patrol\PatrolController::class, 'abortStore'])->name('patrols.runs.abort.store');
        Route::get('rundgaenge/{patrolRoute}', [\App\Http\Controllers\Patrol\PatrolController::class, 'show'])->name('patrols.show');
        Route::post('rundgaenge/{patrolRoute}/start', [\App\Http\Controllers\Patrol\PatrolController::class, 'start'])->name('patrols.start');
        Route::post('rundgaenge/{patrolRoute}/kontrollpunkte', [\App\Http\Controllers\Patrol\PatrolController::class, 'addCheckpoint'])->name('patrols.checkpoints.add');
        Route::post('rundgaenge/{patrolRoute}/kontrollpunkte/{checkpoint}/neu', [\App\Http\Controllers\Patrol\PatrolController::class, 'reissueToken'])->name('patrols.checkpoints.reissue');
        // Pflege von Route und Kontrollpunkten (MVP-1611).
        Route::get('rundgaenge/{patrolRoute}/bearbeiten', [\App\Http\Controllers\Patrol\PatrolController::class, 'edit'])->name('patrols.edit');
        Route::put('rundgaenge/{patrolRoute}', [\App\Http\Controllers\Patrol\PatrolController::class, 'update'])->name('patrols.update');
        Route::post('rundgaenge/{patrolRoute}/aktiv', [\App\Http\Controllers\Patrol\PatrolController::class, 'toggleActive'])->name('patrols.toggle');
        Route::get('rundgaenge/{patrolRoute}/kontrollpunkte/{checkpoint}/bearbeiten', [\App\Http\Controllers\Patrol\PatrolController::class, 'editCheckpoint'])->name('patrols.checkpoints.edit');
        Route::put('rundgaenge/{patrolRoute}/kontrollpunkte/{checkpoint}', [\App\Http\Controllers\Patrol\PatrolController::class, 'updateCheckpoint'])->name('patrols.checkpoints.update');
        Route::post('rundgaenge/{patrolRoute}/kontrollpunkte/{checkpoint}/deaktivieren', [\App\Http\Controllers\Patrol\PatrolController::class, 'deactivateCheckpoint'])->name('patrols.checkpoints.deactivate');

        Route::get('dispatch/{diary}/conflicts', [DispatchController::class, 'conflicts'])->name('dispatch.conflicts');
        Route::post('dispatch/{diary}/transition', [DispatchController::class, 'transition'])->name('dispatch.transition');

        // Leitstelle (Feature 029): Dispatch-Board + Karten-Sicht (SLA-Risiko).
        // Route-Namen dispatch.* → Plan-Gating module.planung (config/plans.php).
        // Leerzeit-/Lückenfüller-Vorschläge (Epic 14.2, MVP-245).
        Route::get('dispatch-board/vorschlaege', [\App\Http\Controllers\Schedule\DispatchSuggestionController::class, 'index'])->name('dispatch.suggestions');
        Route::post('dispatch-board/vorschlaege/{entry}/uebernehmen', [\App\Http\Controllers\Schedule\DispatchSuggestionController::class, 'apply'])->name('dispatch.suggestions.apply');
        Route::post('dispatch-board/vorschlaege/{entry}/ablehnen', [\App\Http\Controllers\Schedule\DispatchSuggestionController::class, 'dismiss'])->name('dispatch.suggestions.dismiss');
        Route::get('dispatch-board/tagesvorschlag', [\App\Http\Controllers\Schedule\DispatchDayPlanController::class, 'index'])->name('dispatch.day-plan'); // MVP-1179
        Route::post('dispatch-board/tagesvorschlag', [\App\Http\Controllers\Schedule\DispatchDayPlanController::class, 'store'])->name('dispatch.day-plan.store');
        Route::get('dispatch-board', [DispatchBoardController::class, 'board'])->name('dispatch.board');
        Route::get('dispatch-board/map', [DispatchBoardController::class, 'map'])->name('dispatch.map');
        // Kalender-/Tagesansicht (Rang 52) + Auftrags-Qualifikationsmatrix (Rang 53).
        Route::get('dispatch-board/calendar', [DispatchBoardController::class, 'calendar'])->name('dispatch.calendar');
        Route::get('dispatch-board/qualifications/{diary}', [DispatchBoardController::class, 'qualifications'])->name('dispatch.qualifications');
        Route::put('diary/{diary}/qualifications', [\App\Http\Controllers\Diary\DiaryQualificationController::class, 'update'])->name('diary.qualifications.update');
        Route::post('diary/{diary}/comments', [CommentController::class, 'store'])->name('diary.comments.store');
        Route::post('time-entries/{timeEntry}/comments', [TimeEntryCommentController::class, 'store'])->name('time-entries.comments.store');

        // Externe Beteiligte (Feature 033): interne Verwaltung — Einladen,
        // Link-Anzeige (einmalig), Widerruf. Subject = type+Sqid
        // (diary|protocol|document). Autorisierung über die
        // ExternalParticipantPolicy (manage-Permission + update am Subject).
        Route::get('extern/{type}/{id}/einladen', [ExternalParticipantController::class, 'create'])->name('external.create');
        Route::post('extern/{type}/{id}/einladen', [ExternalParticipantController::class, 'store'])->name('external.store');
        Route::post('extern/{participant}/widerrufen', [ExternalParticipantController::class, 'revoke'])->name('external.revoke');
        // Wiederverwendbare externe Kontaktprofile (Feature 033, Rang 30).
        Route::get('extern-kontakte', [\App\Http\Controllers\Contacts\ExternalContactController::class, 'index'])->name('external-contacts.index');
        Route::get('extern-kontakte/neu', [\App\Http\Controllers\Contacts\ExternalContactController::class, 'create'])->name('external-contacts.create');
        Route::post('extern-kontakte', [\App\Http\Controllers\Contacts\ExternalContactController::class, 'store'])->name('external-contacts.store');
        Route::get('extern-kontakte/{externalContact}/bearbeiten', [\App\Http\Controllers\Contacts\ExternalContactController::class, 'edit'])->name('external-contacts.edit');
        Route::put('extern-kontakte/{externalContact}', [\App\Http\Controllers\Contacts\ExternalContactController::class, 'update'])->name('external-contacts.update');
        Route::delete('extern-kontakte/{externalContact}', [\App\Http\Controllers\Contacts\ExternalContactController::class, 'destroy'])->name('external-contacts.destroy');
        // Adressbuch: Kernroute (Kontakte), ohne Mailclient-Modul nutzbar; persönlich und gemeinsam (MVP-2086).
        Route::get('adressbuch', [\App\Http\Controllers\Contacts\AddressBookController::class, 'index'])->name('address-book.index');
        Route::get('adressbuch/neu', [\App\Http\Controllers\Contacts\AddressBookController::class, 'create'])->name('address-book.create');
        Route::post('adressbuch', [\App\Http\Controllers\Contacts\AddressBookController::class, 'store'])->name('address-book.store');
        Route::get('adressbuch/export', [\App\Http\Controllers\Contacts\AddressBookTransferController::class, 'export'])->middleware('throttle:20,1')->name('address-book.export');
        Route::get('adressbuch/import', [\App\Http\Controllers\Contacts\AddressBookTransferController::class, 'importCreate'])->name('address-book.import.create');
        Route::post('adressbuch/import/vorschau', [\App\Http\Controllers\Contacts\AddressBookTransferController::class, 'importPreview'])->middleware('throttle:20,1')->name('address-book.import.preview');
        Route::post('adressbuch/import', [\App\Http\Controllers\Contacts\AddressBookTransferController::class, 'importStore'])->middleware('throttle:20,1')->name('address-book.import.store');
        Route::get('adressbuch/{contact}', [\App\Http\Controllers\Contacts\AddressBookController::class, 'show'])->name('address-book.show');
        Route::get('adressbuch/{contact}/bearbeiten', [\App\Http\Controllers\Contacts\AddressBookController::class, 'edit'])->name('address-book.edit');
        Route::put('adressbuch/{contact}', [\App\Http\Controllers\Contacts\AddressBookController::class, 'update'])->name('address-book.update');
        Route::delete('adressbuch/{contact}', [\App\Http\Controllers\Contacts\AddressBookController::class, 'destroy'])->name('address-book.destroy');
        Route::get('adressbuch/{contact}/freigeben', [\App\Http\Controllers\Contacts\AddressBookController::class, 'shareDialog'])->name('address-book.share');
        Route::post('adressbuch/{contact}/freigeben', [\App\Http\Controllers\Contacts\AddressBookController::class, 'share'])->name('address-book.share.store');
        Route::put('comments/{comment}', [CommentController::class, 'update'])->name('comments.update');
        Route::delete('comments/{comment}', [CommentController::class, 'destroy'])->name('comments.destroy');

        Route::post('attachments/{type}/{id}', [AttachmentController::class, 'store'])
            ->whereIn('type', array_keys(AttachmentController::TYPE_MAP))
            // Gedrosselt (Feature 204): Uploads prüfen Mail-Dateien vorab am Inhalt.
            ->middleware('throttle:60,1')
            ->name('attachments.store');
        Route::get('attachments/{attachment}/download', [AttachmentController::class, 'download'])->name('attachments.download');
        // Mail-Dateien (.eml/.msg, Feature 204): Ansicht, Original-HTML abgeschottet, Anhänge, Übernahme.
        // HTML und Anhänge nur signiert (wie der Download); gelesen wird einmal im Hintergrund, die Wege sind gedrosselt.
        Route::get('attachments/{attachment}/mail', [\App\Http\Controllers\Attachments\MailAttachmentController::class, 'show'])
            ->middleware('throttle:120,1')->name('attachments.mail.show');
        Route::get('attachments/{attachment}/mail/html', [\App\Http\Controllers\Attachments\MailAttachmentController::class, 'html'])
            ->middleware('throttle:60,1')->name('attachments.mail.html');
        Route::get('attachments/{attachment}/mail/parts/{part}', [\App\Http\Controllers\Attachments\MailAttachmentController::class, 'part'])
            ->where('part', '[0-9.]+')->middleware('throttle:60,1')->name('attachments.mail.part');
        Route::post('attachments/{attachment}/mail/parts/{part}/adopt', [\App\Http\Controllers\Attachments\MailAttachmentController::class, 'adopt'])
            ->where('part', '[0-9.]+')->middleware('throttle:30,1')->name('attachments.mail.adopt');
        // Kundenfreigabe je Anhang fürs Portal (Rang 54, Toggle).
        Route::patch('attachments/{attachment}/customer-visibility', [AttachmentController::class, 'toggleCustomerVisibility'])->name('attachments.customer-visibility');
        Route::delete('attachments/{attachment}', [AttachmentController::class, 'destroy'])->name('attachments.destroy');
        Route::delete('attachments/{type}/{id}/meta/{meta}', [AttachmentController::class, 'destroyMeta'])
            ->whereIn('type', ['organization', 'user'])
            ->whereIn('meta', ['logo', 'logo_dark', 'avatar'])
            ->name('attachments.destroyMeta');

        Route::get('week', WeekController::class)->name('week.index');
        Route::get('calendar', [\App\Http\Controllers\Calendar\CalendarController::class, 'index'])->name('calendar.index');
        Route::get('calendar/events', [\App\Http\Controllers\Calendar\CalendarController::class, 'events'])->name('calendar.events');
        // Termine im eigenen und freigegebenen Kalender, Freigaben (MVP-2084); Kernrouten ohne Vertriebsmodul.
        Route::get('calendar/appointments/create', [\App\Http\Controllers\Calendar\CalendarAppointmentController::class, 'create'])->name('calendar.appointments.create');
        Route::post('calendar/appointments', [\App\Http\Controllers\Calendar\CalendarAppointmentController::class, 'store'])->name('calendar.appointments.store');
        Route::get('calendar/appointments/{event}', [\App\Http\Controllers\Calendar\CalendarAppointmentController::class, 'show'])->name('calendar.appointments.show');
        Route::get('calendar/appointments/{event}/edit', [\App\Http\Controllers\Calendar\CalendarAppointmentController::class, 'edit'])->name('calendar.appointments.edit');
        Route::put('calendar/appointments/{event}', [\App\Http\Controllers\Calendar\CalendarAppointmentController::class, 'update'])->name('calendar.appointments.update');
        Route::post('calendar/appointments/{event}/cancel', [\App\Http\Controllers\Calendar\CalendarAppointmentController::class, 'cancel'])->name('calendar.appointments.cancel');
        Route::delete('calendar/appointments/{event}', [\App\Http\Controllers\Calendar\CalendarAppointmentController::class, 'destroy'])->name('calendar.appointments.destroy');
        Route::get('calendar/shares', [\App\Http\Controllers\Calendar\CalendarShareController::class, 'index'])->name('calendar.shares.index');
        Route::get('calendar/shares/create', [\App\Http\Controllers\Calendar\CalendarShareController::class, 'create'])->name('calendar.shares.create');
        Route::post('calendar/shares', [\App\Http\Controllers\Calendar\CalendarShareController::class, 'store'])->name('calendar.shares.store');
        Route::get('calendar/shares/{share}/edit', [\App\Http\Controllers\Calendar\CalendarShareController::class, 'edit'])->name('calendar.shares.edit');
        Route::put('calendar/shares/{share}', [\App\Http\Controllers\Calendar\CalendarShareController::class, 'update'])->name('calendar.shares.update');
        Route::delete('calendar/shares/{share}', [\App\Http\Controllers\Calendar\CalendarShareController::class, 'destroy'])->name('calendar.shares.destroy');

        // Agiles Projektmanagement (Feature 064) — eigenes Präfix agile.*
        // (module.agile_projects; projects.* ist auf module.vertrieb gemappt).
        // Org-weite Management-Übersicht (P10) — Projektfilter via Policy.
        Route::get('agile/berichte', [\App\Http\Controllers\Agile\AgileManagementReportController::class, 'index'])->name('agile.reports.overview');
        Route::prefix('agile/projects/{project}')->name('agile.')->group(function (): void {
            Route::get('board', [\App\Http\Controllers\Agile\AgileBoardController::class, 'board'])->name('board');
            Route::post('aktivieren', [\App\Http\Controllers\Agile\AgileBoardController::class, 'activate'])->name('activate');
            Route::patch('einstellungen', [\App\Http\Controllers\Agile\AgileBoardController::class, 'updateSettings'])->name('settings.update');
            // Produkt-Backlog (P2/MVP-140).
            Route::get('backlog', [\App\Http\Controllers\Agile\AgileBacklogController::class, 'index'])->name('backlog');
            Route::post('backlog', [\App\Http\Controllers\Agile\AgileBacklogController::class, 'store'])->name('items.store');
            Route::post('backlog/uebernehmen', [\App\Http\Controllers\Agile\AgileBacklogController::class, 'adopt'])->name('items.adopt');
            Route::get('backlog/{item}/bearbeiten', [\App\Http\Controllers\Agile\AgileBacklogController::class, 'editItem'])->name('items.edit');
            Route::get('backlog/{item}/kriterien', [\App\Http\Controllers\Agile\AgileBacklogController::class, 'criteriaDialog'])->name('criteria.dialog');
            Route::patch('backlog/{item}/rang', [\App\Http\Controllers\Agile\AgileBacklogController::class, 'rerank'])->name('items.rerank');
            Route::patch('backlog/{item}', [\App\Http\Controllers\Agile\AgileBacklogController::class, 'updateItem'])->name('items.update');
            // Epic-Zuordnung über task.parent_task_id (Vollaudit 2026-07, M25).
            Route::patch('backlog/{item}/epic', [\App\Http\Controllers\Agile\AgileBacklogController::class, 'assignEpic'])->name('items.epic');
            Route::post('backlog/{item}/kriterien', [\App\Http\Controllers\Agile\AgileBacklogController::class, 'storeCriterion'])->name('criteria.store');
            Route::patch('backlog/{item}/kriterien/{criterion}', [\App\Http\Controllers\Agile\AgileBacklogController::class, 'toggleCriterion'])->name('criteria.toggle');
            Route::delete('backlog/{item}/kriterien/{criterion}', [\App\Http\Controllers\Agile\AgileBacklogController::class, 'destroyCriterion'])->name('criteria.destroy');
            // Board-Flussregeln (P3/MVP-141).
            Route::patch('items/{item}/spalte', [\App\Http\Controllers\Agile\AgileBoardController::class, 'moveItem'])->name('items.move');
            Route::get('items/{item}/abschluss', [\App\Http\Controllers\Agile\AgileBoardController::class, 'moveDialog'])->name('items.move.dialog');
            Route::post('items/{item}/blockieren', [\App\Http\Controllers\Agile\AgileBoardController::class, 'blockItem'])->name('items.block');
            Route::post('items/{item}/entblocken', [\App\Http\Controllers\Agile\AgileBoardController::class, 'unblockItem'])->name('items.unblock');
            // Berichtszentrum (P8/MVP-146).
            Route::get('berichte/sprint', [\App\Http\Controllers\Agile\AgileSprintReportController::class, 'index'])->name('reports.sprint');
            Route::get('berichte/fluss', [\App\Http\Controllers\Agile\AgileFlowReportController::class, 'index'])->name('reports.flow');
            // Drilldown/Exporte (P11/MVP-149) — Drilldown nur signiert.
            Route::get('berichte/drilldown', [\App\Http\Controllers\Agile\AgileReportExportController::class, 'drilldown'])->name('reports.drilldown');
            Route::get('berichte/export/{metric}.csv', [\App\Http\Controllers\Agile\AgileReportExportController::class, 'csv'])->name('reports.export.csv');
            Route::get('berichte/export/cockpit.pdf', [\App\Http\Controllers\Agile\AgileReportExportController::class, 'pdf'])->name('reports.export.pdf');
            // Sprints (P4/MVP-142).
            Route::get('sprints', [\App\Http\Controllers\Agile\AgileSprintController::class, 'index'])->name('sprints');
            Route::post('sprints', [\App\Http\Controllers\Agile\AgileSprintController::class, 'store'])->name('sprints.store');
            Route::post('sprints/{sprint}/items', [\App\Http\Controllers\Agile\AgileSprintController::class, 'assignItem'])->name('sprints.items.assign');
            Route::delete('sprints/{sprint}/items/{item}', [\App\Http\Controllers\Agile\AgileSprintController::class, 'removeItem'])->name('sprints.items.remove');
            Route::post('sprints/{sprint}/start', [\App\Http\Controllers\Agile\AgileSprintController::class, 'start'])->name('sprints.start');
            Route::post('sprints/{sprint}/abschliessen', [\App\Http\Controllers\Agile\AgileSprintController::class, 'complete'])->name('sprints.complete');
            Route::post('sprints/{sprint}/abbrechen', [\App\Http\Controllers\Agile\AgileSprintController::class, 'cancel'])->name('sprints.cancel');
            // Spalten-Verwaltung (P3).
            Route::post('spalten', [\App\Http\Controllers\Agile\AgileBoardController::class, 'saveColumn'])->name('columns.store');
            Route::patch('spalten/{column}', [\App\Http\Controllers\Agile\AgileBoardController::class, 'saveColumn'])->name('columns.update');
            Route::delete('spalten/{column}', [\App\Http\Controllers\Agile\AgileBoardController::class, 'destroyColumn'])->name('columns.destroy');
        });

        Route::get('kanban', [KanbanController::class, 'index'])->name('kanban.index');

        Route::get('duties', [DutyController::class, 'index'])->name('duties.index');

        Route::resource('duty-plans', DutyPlanController::class)->parameters(['duty-plans' => 'dutyPlan']);
        Route::patch('duty-plans/{dutyPlan}/publish', [DutyPlanController::class, 'publish'])->name('duty-plans.publish');
        Route::patch('duty-plans/{dutyPlan}/retract', [DutyPlanController::class, 'retract'])->name('duty-plans.retract');
        // Genehmigungsworkflow (MVP-525): beantragen + genehmigen.
        Route::patch('duty-plans/{dutyPlan}/submit', [DutyPlanController::class, 'submit'])->name('duty-plans.submit');
        Route::patch('duty-plans/{dutyPlan}/approve', [DutyPlanController::class, 'approve'])->name('duty-plans.approve');

        // ── Soll-Besetzung pro DutyPlan ──────────────────────────────────────────
        Route::resource('duty-plans.coverage', CoverageRequirementController::class)
            ->parameters(['duty-plans' => 'dutyPlan', 'coverage' => 'requirement'])
            ->except(['show']);

        // ── Druck-Layouts (HTML mit @media print, A4/A3) ────────────────────────
        Route::prefix('print')->name('print.')->group(function (): void {
            Route::get('duty-plans/{dutyPlan}/roster', [PrintController::class, 'dutyPlanRoster'])->name('duty-plan.roster');
            Route::get('duty-plans/{dutyPlan}/week', [PrintController::class, 'dutyPlanWeek'])->name('duty-plan.week');
            Route::get('duty-plans/{dutyPlan}/day-briefing', [PrintController::class, 'dutyPlanDayBriefing'])->name('duty-plan.day');
            Route::get('users/{user}/month', [PrintController::class, 'userMonth'])->name('user.month');
            Route::get('schedule', [PrintController::class, 'schedule'])->name('schedule');
            Route::get('on-call', [PrintController::class, 'onCall'])->name('on-call');
            Route::get('vacations', [PrintController::class, 'vacationYear'])->name('vacations');
        });

        Route::get('shifts', fn() => redirect()->route('duties.index'))->name('shifts.index');
        Route::get('assignments', fn() => redirect()->route('duties.index', ['tab' => 'notdienst']))->name('assignments.index');
        Route::resource('shifts', OnCallShiftController::class)->except(['show', 'index'])->parameters(['shifts' => 'shift']);
        Route::resource('assignments', EmergencyAssignmentController::class)->except(['show', 'index'])->parameters(['assignments' => 'assignment']);

        Route::get('vacations', fn() => redirect()->route('duties.index', ['tab' => 'urlaub']))->name('vacations.index');
        Route::resource('vacations', VacationController::class)->except(['show', 'index']);
        Route::patch('vacations/{vacation}/approve', [VacationController::class, 'approve'])->name('vacations.approve');
        Route::patch('vacations/{vacation}/reject', [VacationController::class, 'reject'])->name('vacations.reject');
        Route::get('vacations/{vacation}/reject-form', [VacationController::class, 'rejectForm'])->name('vacations.reject-form');
        Route::get('vacations/{vacation}/revision-form', [VacationController::class, 'revisionForm'])->name('vacations.revision-form');
        Route::patch('vacations/{vacation}/revision', [VacationController::class, 'requestRevision'])->name('vacations.revision');
        Route::patch('vacations/{vacation}/cancel', [VacationController::class, 'cancel'])->name('vacations.cancel');

        // Urlaubskonto (MVP-413): Jahresansprüche, nur mit vacation.entitlements.manage
        Route::resource('vacation-entitlements', VacationEntitlementController::class)->except(['show'])
            ->parameters(['vacation-entitlements' => 'vacation_entitlement']);
        Route::post('vacation-entitlements-bulk', [VacationEntitlementController::class, 'bulk'])->name('vacation-entitlements.bulk');

        Route::get('sick-leaves', fn() => redirect()->route('duties.index', ['tab' => 'krank']))->name('sick-leaves.index');
        Route::resource('sick-leaves', SickLeaveController::class)->except(['show', 'index'])
            ->parameters(['sick-leaves' => 'sick_leave']);
        Route::patch('sick-leaves/{sick_leave}/cancel', [SickLeaveController::class, 'cancel'])->name('sick-leaves.cancel');
        Route::get('sick-leaves/{sick_leave}/attachments/{attachment}/download', [SickLeaveController::class, 'downloadAttachment'])
            ->name('sick-leaves.attachments.download');

        Route::resource('tags', TagController::class)->except('show');

        // ── Veranstaltungen / Schulungen ─────────────────────────────────────────
        Route::get('events/calendar', [EventController::class, 'calendar'])->name('events.calendar');
        Route::patch('events/{event}/cancel', [EventController::class, 'cancel'])->name('events.cancel');
        // VOR der Ressource: sonst frisst `events/{event}` die feste Adresse
        // und das Model-Binding antwortet mit 404 (wie bei `events/calendar`).
        // Verwaltung des Abo-Links, Recht `organization.update` wie beim Geräte-Pass.
        Route::get('events/kalender-abo', [\App\Http\Controllers\Calendar\OrganizationCalendarFeedController::class, 'show'])->name('events.feed.show');
        Route::post('events/kalender-abo/token', [\App\Http\Controllers\Calendar\OrganizationCalendarFeedController::class, 'rotate'])->name('events.feed.rotate');
        Route::delete('events/kalender-abo/token', [\App\Http\Controllers\Calendar\OrganizationCalendarFeedController::class, 'revoke'])->name('events.feed.revoke');

        Route::resource('events', EventController::class);

        Route::post('events/{event}/respond', [EventParticipantController::class, 'respond'])->name('events.respond');
        Route::patch('events/{event}/participants/{user}/attended', [EventParticipantController::class, 'markAttended'])
            ->name('events.participants.attended');
        Route::patch('events/{event}/participants/{user}/no-show', [EventParticipantController::class, 'markNoShow'])
            ->name('events.participants.no-show');
        Route::patch('events/{event}/participants/{user}/status', [EventParticipantController::class, 'updateStatus'])
            ->name('events.participants.status');
        Route::post('events/{event}/participants/{user}/certificate', [EventParticipantController::class, 'issueCertificate'])
            ->name('events.participants.certificate');

        Route::resource('event-categories', EventCategoryController::class)
            ->except('show')
            ->parameters(['event-categories' => 'category']);
        Route::resource('rooms', RoomController::class)->except('show');

        // ── Raumbezogene Anforderungen (Feature 027) ────────────────────────
        Route::post('rooms/{room}/requirements', [\App\Http\Controllers\Facility\RoomRequirementController::class, 'store'])
            ->name('rooms.requirements.store');
        Route::get('rooms/{room}/requirements/{requirement}/edit', [\App\Http\Controllers\Facility\RoomRequirementController::class, 'edit'])
            ->name('rooms.requirements.edit');
        Route::put('rooms/{room}/requirements/{requirement}', [\App\Http\Controllers\Facility\RoomRequirementController::class, 'update'])
            ->name('rooms.requirements.update');
        Route::delete('rooms/{room}/requirements/{requirement}', [\App\Http\Controllers\Facility\RoomRequirementController::class, 'destroy'])
            ->name('rooms.requirements.destroy');

        // ── Liegenschaften (Standort → Gebäude → Geschoss) ──────────────────
        Route::resource('sites', \App\Http\Controllers\Facility\SiteController::class);
        Route::resource('buildings', \App\Http\Controllers\Facility\BuildingController::class);
        Route::resource('floors', \App\Http\Controllers\Facility\FloorController::class);

        // ── Standortbasierte Zeiterfassung (gegated: module.standorterfassung) ──
        Route::resource('geofences', \App\Http\Controllers\Location\GeofenceController::class)
            ->except('show');
        Route::post('geofences/from-customers', [\App\Http\Controllers\Location\GeofenceController::class, 'fromAllCustomers'])->name('geofences.from-customers'); // MVP-1181
        Route::post('geofences/from-customer/{customer}', [\App\Http\Controllers\Location\GeofenceController::class, 'fromCustomer'])->name('geofences.from-customer');
        Route::post('geofences/from-site/{site}', [\App\Http\Controllers\Location\GeofenceController::class, 'fromSite'])->name('geofences.from-site');
        Route::get('location/review', [\App\Http\Controllers\Location\LocationReviewController::class, 'index'])->name('location.review.index');
        // Fahrtvorschläge aus der Spur (MVP-1185) — feste Routen vor den {entry}-Routen.
        Route::get('location/review/trips', [\App\Http\Controllers\Location\LocationTripReviewController::class, 'index'])->name('location.review.trips.index');
        Route::get('location/review/trips/{trip}/confirm', [\App\Http\Controllers\Location\LocationTripReviewController::class, 'confirmForm'])->name('location.review.trips.confirm.form');
        Route::post('location/review/trips/{trip}/confirm', [\App\Http\Controllers\Location\LocationTripReviewController::class, 'confirm'])->name('location.review.trips.confirm');
        Route::post('location/review/trips/{trip}/dismiss', [\App\Http\Controllers\Location\LocationTripReviewController::class, 'dismiss'])->name('location.review.trips.dismiss');
        Route::post('location/review/{entry}/confirm', [\App\Http\Controllers\Location\LocationReviewController::class, 'confirm'])->name('location.review.confirm');
        Route::post('location/review/{entry}/dismiss', [\App\Http\Controllers\Location\LocationReviewController::class, 'dismiss'])->name('location.review.dismiss');
        Route::get('location/devices', [\App\Http\Controllers\Location\LocationDeviceController::class, 'index'])->name('location.devices.index');
        Route::get('location/devices/create', [\App\Http\Controllers\Location\LocationDeviceController::class, 'create'])->name('location.devices.create');
        Route::post('location/devices', [\App\Http\Controllers\Location\LocationDeviceController::class, 'store'])->name('location.devices.store');
        Route::post('location/consent', [\App\Http\Controllers\Location\LocationDeviceController::class, 'consent'])->name('location.devices.consent');
        Route::get('location/import/google', [\App\Http\Controllers\Location\LocationDeviceController::class, 'importGoogleForm'])->name('location.devices.import-google.form');
        Route::post('location/import/google', [\App\Http\Controllers\Location\LocationDeviceController::class, 'importGoogle'])->name('location.devices.import-google');
        Route::delete('location/devices/{device}', [\App\Http\Controllers\Location\LocationDeviceController::class, 'destroy'])->name('location.devices.destroy');

        Route::get('calendar/events.ics', [IcsFeedController::class, 'personal'])->name('events.ics.personal');
        // Gemeinsamer ICS-Feed der eigenen Organisation (nur Visibility=Public).
        // Bis 2026-09-13 ohne Anmeldung und über ALLE Mandanten hinweg erreichbar —
        // Titel, Ort und Räume lagen damit offen im Netz (Mandanten-Review).
        Route::get('calendar/public.ics', [IcsFeedController::class, 'public'])->name('events.ics.public');

        // ── Kunden (Kimai-style customers) ──────────────────────────────────────
        // Lead-Pipeline (Feature 091, MVP-654–656): Interessenten vor dem
        // Kundenstatus; Rechte über customer.*, Modul module.vertrieb.
        Route::get('leads', [\App\Http\Controllers\Sales\LeadController::class, 'index'])->name('leads.index');
        Route::get('leads/neu', [\App\Http\Controllers\Sales\LeadController::class, 'create'])->name('leads.create');
        Route::get('leads/auswertung', [\App\Http\Controllers\Sales\LeadReportController::class, 'index'])->name('leads.report');
        Route::post('leads', [\App\Http\Controllers\Sales\LeadController::class, 'store'])->name('leads.store');
        Route::get('leads/{lead}', [\App\Http\Controllers\Sales\LeadController::class, 'show'])->name('leads.show');
        Route::get('leads/{lead}/bearbeiten', [\App\Http\Controllers\Sales\LeadController::class, 'edit'])->name('leads.edit');
        Route::put('leads/{lead}', [\App\Http\Controllers\Sales\LeadController::class, 'update'])->name('leads.update');
        Route::post('leads/{lead}/status', [\App\Http\Controllers\Sales\LeadController::class, 'transition'])->name('leads.transition');
        Route::post('leads/{lead}/konvertieren', [\App\Http\Controllers\Sales\LeadController::class, 'convert'])->name('leads.convert');
        Route::post('leads/{lead}/angebot', [\App\Http\Controllers\Sales\LeadController::class, 'startQuote'])->name('leads.quote');
        // Aufnahmeakte am Lead (Feature 200, MVP-1641–1644): Bogen, Stufen, Unterlagen, Entscheidung,
        // zweiter Blick, Aktualisierung, PDF; Rechte über customer.* und lead.intake.*, Modul module.vertrieb.
        Route::get('aufnahmen', [\App\Http\Controllers\Sales\LeadIntakeController::class, 'index'])->name('leads.intakes.index');
        Route::get('aufnahmen/einstellungen', [\App\Http\Controllers\Sales\LeadIntakeController::class, 'settings'])->name('leads.intakes.settings.edit');
        Route::post('aufnahmen/einstellungen', [\App\Http\Controllers\Sales\LeadIntakeController::class, 'updateSettings'])->name('leads.intakes.settings.update');
        Route::get('aufnahmen/kunden/{customer}/geschaeftsbeziehung', [\App\Http\Controllers\Sales\LeadIntakeController::class, 'relationship'])->name('leads.intakes.relationship.edit');
        Route::post('aufnahmen/kunden/{customer}/geschaeftsbeziehung', [\App\Http\Controllers\Sales\LeadIntakeController::class, 'updateRelationship'])->name('leads.intakes.relationship.update');
        Route::post('leads/{lead}/aufnahme', [\App\Http\Controllers\Sales\LeadIntakeController::class, 'store'])->name('leads.intakes.store');
        Route::get('leads/{lead}/aufnahme/{intake}', [\App\Http\Controllers\Sales\LeadIntakeController::class, 'show'])->name('leads.intakes.show');
        Route::post('leads/{lead}/aufnahme/{intake}/bogen', [\App\Http\Controllers\Sales\LeadIntakeController::class, 'save'])->name('leads.intakes.save');
        Route::post('leads/{lead}/aufnahme/{intake}/stufe', [\App\Http\Controllers\Sales\LeadIntakeController::class, 'stage'])->name('leads.intakes.stage');
        Route::get('leads/{lead}/aufnahme/{intake}/entscheidung', [\App\Http\Controllers\Sales\LeadIntakeController::class, 'decision'])->name('leads.intakes.decision');
        Route::post('leads/{lead}/aufnahme/{intake}/entscheidung', [\App\Http\Controllers\Sales\LeadIntakeController::class, 'decide'])->name('leads.intakes.decide');
        Route::post('leads/{lead}/aufnahme/{intake}/zweiter-blick', [\App\Http\Controllers\Sales\LeadIntakeController::class, 'secondReview'])->name('leads.intakes.second-review');
        Route::post('leads/{lead}/aufnahme/{intake}/unterlagen', [\App\Http\Controllers\Sales\LeadIntakeController::class, 'document'])->name('leads.intakes.document');
        Route::post('leads/{lead}/aufnahme/{intake}/aktualisieren', [\App\Http\Controllers\Sales\LeadIntakeController::class, 'refresh'])->name('leads.intakes.refresh');
        Route::get('leads/{lead}/aufnahme/{intake}/pdf', [\App\Http\Controllers\Sales\LeadIntakeController::class, 'pdf'])->name('leads.intakes.pdf');
        Route::post('leads/{lead}/aufnahme/{intake}/ablegen', [\App\Http\Controllers\Sales\LeadIntakeController::class, 'archive'])->name('leads.intakes.archive');
        // Phase 206: Website-Anfragen (Feature 219, MVP-2074/2075) — Anfrageformulare (leads.webform.manage),
        // Annehmen/Absagen am Lead und befristeter Link zum Aufnahmebogen (customer.update).
        Route::get('aufnahmen/website-formulare', [\App\Http\Controllers\Sales\WebInquiryFormController::class, 'index'])->name('leads.web-forms.index');
        Route::get('aufnahmen/website-formulare/neu', [\App\Http\Controllers\Sales\WebInquiryFormController::class, 'create'])->name('leads.web-forms.create');
        Route::post('aufnahmen/website-formulare', [\App\Http\Controllers\Sales\WebInquiryFormController::class, 'store'])->name('leads.web-forms.store');
        Route::get('aufnahmen/website-formulare/{webInquiryForm}/bearbeiten', [\App\Http\Controllers\Sales\WebInquiryFormController::class, 'edit'])->name('leads.web-forms.edit');
        Route::put('aufnahmen/website-formulare/{webInquiryForm}', [\App\Http\Controllers\Sales\WebInquiryFormController::class, 'update'])->name('leads.web-forms.update');
        Route::delete('aufnahmen/website-formulare/{webInquiryForm}', [\App\Http\Controllers\Sales\WebInquiryFormController::class, 'destroy'])->name('leads.web-forms.destroy');
        Route::post('leads/{lead}/website-anfrage/annehmen', [\App\Http\Controllers\Sales\LeadWebInquiryController::class, 'accept'])->name('leads.web-inquiry.accept');
        Route::get('leads/{lead}/website-anfrage/absagen', [\App\Http\Controllers\Sales\LeadWebInquiryController::class, 'declineForm'])->name('leads.web-inquiry.decline-form');
        Route::post('leads/{lead}/website-anfrage/absagen', [\App\Http\Controllers\Sales\LeadWebInquiryController::class, 'decline'])->name('leads.web-inquiry.decline');
        Route::post('leads/{lead}/aufnahme/{intake}/link', [\App\Http\Controllers\Sales\LeadIntakeLinkController::class, 'store'])->name('leads.intakes.links.store');
        Route::post('leads/{lead}/aufnahme/{intake}/link/{link}/widerrufen', [\App\Http\Controllers\Sales\LeadIntakeLinkController::class, 'revoke'])->name('leads.intakes.links.revoke');

        // Provisionen (Feature 146, MVP-729): Regeln, Provisionszeilen je Beleg
        // und Abrechnungsläufe. Rechte über commission.* (Policies auf
        // CommissionRule/CommissionSettlementRun), Modul module.vertrieb.
        // Reihenfolge beachtet: die festen Segmente stehen vor den
        // Wildcard-Routen des Zuordnungs-Dialogs.
        Route::prefix('provisionen')->group(function (): void {
            Route::get('regeln', [\App\Http\Controllers\Sales\CommissionRuleController::class, 'index'])->name('commission-rules.index');
            Route::get('regeln/neu', [\App\Http\Controllers\Sales\CommissionRuleController::class, 'create'])->name('commission-rules.create');
            Route::post('regeln', [\App\Http\Controllers\Sales\CommissionRuleController::class, 'store'])->name('commission-rules.store');
            Route::get('regeln/{rule}/bearbeiten', [\App\Http\Controllers\Sales\CommissionRuleController::class, 'edit'])->name('commission-rules.edit');
            Route::put('regeln/{rule}', [\App\Http\Controllers\Sales\CommissionRuleController::class, 'update'])->name('commission-rules.update');
            Route::delete('regeln/{rule}', [\App\Http\Controllers\Sales\CommissionRuleController::class, 'destroy'])->name('commission-rules.destroy');
            Route::get('vermittler', [\App\Http\Controllers\Sales\CommissionAgentController::class, 'index'])->name('commission-agents.index');
            Route::get('vermittler/neu', [\App\Http\Controllers\Sales\CommissionAgentController::class, 'create'])->name('commission-agents.create');
            Route::post('vermittler', [\App\Http\Controllers\Sales\CommissionAgentController::class, 'store'])->name('commission-agents.store');
            Route::get('vermittler/{agent}/bearbeiten', [\App\Http\Controllers\Sales\CommissionAgentController::class, 'edit'])->name('commission-agents.edit');
            Route::put('vermittler/{agent}', [\App\Http\Controllers\Sales\CommissionAgentController::class, 'update'])->name('commission-agents.update');

            Route::get('laeufe', [\App\Http\Controllers\Sales\CommissionRunController::class, 'index'])->name('commission-runs.index');
            Route::get('laeufe/neu', [\App\Http\Controllers\Sales\CommissionRunController::class, 'create'])->name('commission-runs.create');
            Route::post('laeufe', [\App\Http\Controllers\Sales\CommissionRunController::class, 'store'])->name('commission-runs.store');
            Route::get('laeufe/{run}', [\App\Http\Controllers\Sales\CommissionRunController::class, 'show'])->name('commission-runs.show');
            Route::get('laeufe/{run}/export', [\App\Http\Controllers\Sales\CommissionRunController::class, 'export'])->name('commission-runs.export');
            Route::post('laeufe/{run}/schliessen', [\App\Http\Controllers\Sales\CommissionRunController::class, 'close'])->name('commission-runs.close');
            Route::delete('laeufe/{run}', [\App\Http\Controllers\Sales\CommissionRunController::class, 'destroy'])->name('commission-runs.destroy');

            Route::get('/', [\App\Http\Controllers\Sales\CommissionController::class, 'index'])->name('commissions.index');
            Route::get('zuordnung/beleg/{type}/{document}', [\App\Http\Controllers\Sales\CommissionController::class, 'assignDocumentForm'])
                ->where('type', '[a-z0-9_]+')->name('commissions.document.assign.form');
            Route::post('zuordnung/beleg/{type}/{document}', [\App\Http\Controllers\Sales\CommissionController::class, 'assignDocument'])
                ->where('type', '[a-z0-9_]+')->name('commissions.document.assign');
        });

        // Umfragen (Feature 090, MVP-660–662): Fragebögen, Einladungen, NPS.
        Route::get('umfragen', [\App\Http\Controllers\Survey\SurveyController::class, 'index'])->name('surveys.index');
        Route::get('umfragen/neu', [\App\Http\Controllers\Survey\SurveyController::class, 'create'])->name('surveys.create');
        Route::post('umfragen', [\App\Http\Controllers\Survey\SurveyController::class, 'store'])->name('surveys.store');
        Route::get('umfragen/{survey}', [\App\Http\Controllers\Survey\SurveyController::class, 'show'])->name('surveys.show');
        Route::post('umfragen/{survey}/fragen', [\App\Http\Controllers\Survey\SurveyController::class, 'addQuestion'])->name('surveys.questions.add');
        Route::delete('umfragen/{survey}/fragen/{question}', [\App\Http\Controllers\Survey\SurveyController::class, 'removeQuestion'])->name('surveys.questions.remove');
        Route::post('umfragen/{survey}/einladen', [\App\Http\Controllers\Survey\SurveyController::class, 'invite'])->name('surveys.invite');
        Route::post('umfragen/{survey}/aktiv', [\App\Http\Controllers\Survey\SurveyController::class, 'toggleActive'])->name('surveys.toggle-active');
        // Fragebogen-Kopf bearbeiten (MVP-1610).
        Route::get('umfragen/{survey}/bearbeiten', [\App\Http\Controllers\Survey\SurveyController::class, 'edit'])->name('surveys.edit');
        Route::put('umfragen/{survey}', [\App\Http\Controllers\Survey\SurveyController::class, 'update'])->name('surveys.update');
        Route::post('umfragen/{survey}/ausloeser', [\App\Http\Controllers\Survey\SurveyController::class, 'updateTriggers'])->name('surveys.triggers');

        Route::get('customers/export', [CustomerController::class, 'export'])->name('customers.export');
        // Kunden-Abgleich (Dubletten-Bereinigung) — VOR der Resource-Route, damit
        // "customers/duplicates" nicht als customers/{customer} interpretiert wird.
        Route::get('customers/duplicates', [CustomerMergeController::class, 'index'])->name('customers.duplicates.index');
        Route::get('customers/duplicates/compare', [CustomerMergeController::class, 'compare'])->name('customers.duplicates.compare');
        Route::post('customers/duplicates/merge', [CustomerMergeController::class, 'merge'])->name('customers.duplicates.merge');
        Route::post('customers/duplicates/bulk-merge', [CustomerMergeController::class, 'bulkMerge'])->name('customers.duplicates.bulk-merge');
        Route::post('customers/duplicates/dismiss', [CustomerMergeController::class, 'dismiss'])->name('customers.duplicates.dismiss');
        Route::resource('customers', CustomerController::class);
        Route::post('customers/{customer}/archive', [CustomerController::class, 'archive'])->name('customers.archive');
        Route::post('customers/{customer}/restore', [CustomerController::class, 'restore'])->name('customers.restore');
        // Kundenportal-Zugänge (MVP-510): Verwaltung an der Kundenakte.
        Route::get('customers/{customer}/portal-access/create', [\App\Http\Controllers\Customer\CustomerPortalAccessController::class, 'createDialog'])->name('customers.portal-access.create');
        Route::post('customers/{customer}/portal-access', [\App\Http\Controllers\Customer\CustomerPortalAccessController::class, 'store'])->name('customers.portal-access.store');
        Route::post('customers/{customer}/portal-access/{portalUser}/resend', [\App\Http\Controllers\Customer\CustomerPortalAccessController::class, 'resend'])->name('customers.portal-access.resend');
        Route::post('customers/{customer}/portal-access/{portalUser}/deactivate', [\App\Http\Controllers\Customer\CustomerPortalAccessController::class, 'deactivate'])->name('customers.portal-access.deactivate');
        Route::post('customers/{customer}/portal-access/{portalUser}/reactivate', [\App\Http\Controllers\Customer\CustomerPortalAccessController::class, 'reactivate'])->name('customers.portal-access.reactivate');
        Route::post('customers/{customer}/portal-access/{portalUser}/reset', [\App\Http\Controllers\Customer\CustomerPortalAccessController::class, 'reset'])->name('customers.portal-access.reset');
        Route::post('customers/{customer}/portal-access/{portalUser}/reset-second-factor', [\App\Http\Controllers\Customer\CustomerPortalAccessController::class, 'resetSecondFactor'])->middleware('reauth')->name('customers.portal-access.reset-second-factor');
        // Zugang mit Startpasswort (Phase 153, MVP-1232): Erzeugen verlangt Passwortbestätigung wie der 2FA-Reset.
        Route::get('customers/{customer}/portal-access/create-direct', [\App\Http\Controllers\Customer\CustomerPortalAccessController::class, 'createDirectDialog'])->name('customers.portal-access.create-direct');
        Route::post('customers/{customer}/portal-access/direct', [\App\Http\Controllers\Customer\CustomerPortalAccessController::class, 'storeDirect'])->middleware('reauth')->name('customers.portal-access.store-direct');
        Route::post('customers/{customer}/portal-access/{portalUser}/start-password', [\App\Http\Controllers\Customer\CustomerPortalAccessController::class, 'issueStartPassword'])->middleware('reauth')->name('customers.portal-access.start-password');
        // Zugang entfernen (MVP-1246): Löschen nur ohne jede Anmeldung, sonst Anonymisierung — beide mit Passwortbestätigung.
        Route::delete('customers/{customer}/portal-access/{portalUser}', [\App\Http\Controllers\Customer\CustomerPortalAccessController::class, 'destroy'])->middleware('reauth')->name('customers.portal-access.destroy');
        Route::post('customers/{customer}/portal-access/{portalUser}/anonymize', [\App\Http\Controllers\Customer\CustomerPortalAccessController::class, 'anonymize'])->middleware('reauth')->name('customers.portal-access.anonymize');
        // Vorschau als Kunde (Phase 153, MVP-1229): Sicht eines Portalkontos, nur lesend; Ende über customer.preview.stop.
        Route::post('customers/{customer}/portal-preview/{portalUser}', [\App\Http\Controllers\Customer\CustomerPortalPreviewController::class, 'start'])->name('customers.portal-preview.start');
        // Portal-Sichtbarkeiten je Kunde (MVP-511).
        Route::put('customers/{customer}/portal-visibility', [\App\Http\Controllers\Customer\CustomerPortalVisibilityController::class, 'update'])->name('customers.portal-visibility.update');

        // ── Kunden-Sonderkonditionen & Abrechnungskonto (Feature 098) ───────────
        // Kunden-Sonderdesign (MVP-651, vormals invoice_template-Zuordnung).
        Route::post('customers/{customer}/design-profile', \App\Http\Controllers\Customers\CustomerDesignProfileController::class)->name('customers.design-profile');
        // Peppol-Registrierungspruefung (Feature 066, MVP-734).
        Route::post('customers/{customer}/peppol-pruefung', \App\Http\Controllers\Customers\CustomerPeppolController::class)->name('customers.peppol.check');
        Route::get('customers/{customer}/billing/agreement/edit', [\App\Http\Controllers\Customers\BillingAgreementController::class, 'edit'])->name('customers.billing.agreement.edit');
        Route::get('customers/{customer}/billing/payments/create', [\App\Http\Controllers\Customers\AccountPaymentController::class, 'create'])->name('customers.billing.payments.create');
        Route::post('customers/{customer}/billing/agreement', [\App\Http\Controllers\Customers\BillingAgreementController::class, 'save'])->name('customers.billing.agreement.save');
        Route::post('customers/{customer}/billing/recalculate', [\App\Http\Controllers\Customers\BillingStatementController::class, 'recalculate'])->name('customers.billing.recalculate');
        // Kundenfristen aus Regelsätzen (Feature 197, MVP-1630–1633): Fristmerkmale und Leistungsumfang im Cockpit-Dialog.
        Route::get('customers/{customer}/fristmerkmale', [\App\Http\Controllers\Customer\CustomerDeadlineProfileController::class, 'edit'])->name('customers.deadline-profile.edit');
        Route::post('customers/{customer}/fristmerkmale', [\App\Http\Controllers\Customer\CustomerDeadlineProfileController::class, 'store'])->name('customers.deadline-profile.store');
        Route::get('customers/{customer}/leistungsumfang', [\App\Http\Controllers\Customer\CustomerServiceController::class, 'index'])->name('customers.services.index');
        Route::post('customers/{customer}/leistungsumfang', [\App\Http\Controllers\Customer\CustomerServiceController::class, 'store'])->name('customers.services.store');
        Route::post('customers/{customer}/leistungsumfang/{customerService}/beenden', [\App\Http\Controllers\Customer\CustomerServiceController::class, 'end'])->name('customers.services.end');
        Route::get('customers/{customer}/leistungsumfang/{customerService}', [\App\Http\Controllers\Customer\CustomerServiceController::class, 'edit'])->name('customers.services.edit');
        Route::put('customers/{customer}/leistungsumfang/{customerService}', [\App\Http\Controllers\Customer\CustomerServiceController::class, 'update'])->name('customers.services.update');
        Route::delete('customers/{customer}/leistungsumfang/{customerService}', [\App\Http\Controllers\Customer\CustomerServiceController::class, 'destroy'])->name('customers.services.destroy');
        Route::get('kundenfristen', [\App\Http\Controllers\Customer\CustomerDeadlineController::class, 'index'])->name('customer-deadlines.index');
        Route::get('kundenfristen/einstellungen', [\App\Http\Controllers\Customer\CustomerDeadlineSettingsController::class, 'edit'])->name('customer-deadlines.settings.edit');
        Route::post('kundenfristen/einstellungen', [\App\Http\Controllers\Customer\CustomerDeadlineSettingsController::class, 'update'])->name('customer-deadlines.settings.update');
        // Phase 206: Kundenfristen (Feature 197, MVP-2070) — Bescheid erfassen und eigene Frist; vor der Parameter-Route.
        Route::get('kundenfristen/bescheid', [\App\Http\Controllers\Customer\CustomerManualDeadlineController::class, 'createNotice'])->name('customer-deadlines.notices.create');
        Route::post('kundenfristen/bescheid', [\App\Http\Controllers\Customer\CustomerManualDeadlineController::class, 'storeNotice'])->name('customer-deadlines.notices.store');
        Route::get('kundenfristen/eigene-frist', [\App\Http\Controllers\Customer\CustomerManualDeadlineController::class, 'createCustom'])->name('customer-deadlines.custom.create');
        Route::post('kundenfristen/eigene-frist', [\App\Http\Controllers\Customer\CustomerManualDeadlineController::class, 'storeCustom'])->name('customer-deadlines.custom.store');
        // Phase 209: C — Bescheid bearbeiten und löschen (Feature 197, MVP-2111); vor der Parameter-Route.
        Route::get('kundenfristen/bescheid/{customerTaxNotice}', [\App\Http\Controllers\Customer\CustomerManualDeadlineController::class, 'editNotice'])->name('customer-deadlines.notices.edit');
        Route::put('kundenfristen/bescheid/{customerTaxNotice}', [\App\Http\Controllers\Customer\CustomerManualDeadlineController::class, 'updateNotice'])->name('customer-deadlines.notices.update');
        Route::get('kundenfristen/bescheid/{customerTaxNotice}/loeschen', [\App\Http\Controllers\Customer\CustomerManualDeadlineController::class, 'deleteNotice'])->name('customer-deadlines.notices.delete');
        Route::delete('kundenfristen/bescheid/{customerTaxNotice}', [\App\Http\Controllers\Customer\CustomerManualDeadlineController::class, 'destroyNotice'])->name('customer-deadlines.notices.destroy');
        // Phase 209: C — Ende
        Route::get('kundenfristen/{customerDeadline}', [\App\Http\Controllers\Customer\CustomerDeadlineController::class, 'edit'])->name('customer-deadlines.edit');
        Route::post('kundenfristen/{customerDeadline}', [\App\Http\Controllers\Customer\CustomerDeadlineController::class, 'update'])->name('customer-deadlines.update');
        Route::get('customers/{customer}/billing/statements/{statement}', [\App\Http\Controllers\Customers\BillingStatementController::class, 'show'])->name('customers.billing.statements.show');
        Route::post('customers/{customer}/billing/statements/{statement}/close', [\App\Http\Controllers\Customers\BillingStatementController::class, 'close'])->name('customers.billing.statements.close');
        Route::post('customers/{customer}/billing/statements/{statement}/reopen', [\App\Http\Controllers\Customers\BillingStatementController::class, 'reopen'])->name('customers.billing.statements.reopen');
        Route::post('customers/{customer}/billing/payments', [\App\Http\Controllers\Customers\AccountPaymentController::class, 'store'])->name('customers.billing.payments.store');
        Route::delete('customers/{customer}/billing/payments/{payment}', [\App\Http\Controllers\Customers\AccountPaymentController::class, 'destroy'])->name('customers.billing.payments.destroy');
        // Retainer-Modus (Feature 098): Pauschale ans Buchhaltungsprogramm senden + Spitzabrechnung.
        Route::post('customers/{customer}/billing/retainer/push', [\App\Http\Controllers\Customers\RetainerBillingController::class, 'pushMonth'])->name('customers.billing.retainer.push');
        Route::post('customers/{customer}/billing/retainer/trueup', [\App\Http\Controllers\Customers\RetainerBillingController::class, 'trueUp'])->name('customers.billing.retainer.trueup');
        // Bereits im Buchhaltungsprogramm geführte Pauschalrechnung von Hand an einen Monat hängen.
        Route::get('customers/{customer}/billing/statements/{statement}/voucher/edit', [\App\Http\Controllers\Customers\RetainerBillingController::class, 'editVoucher'])->name('customers.billing.retainer.voucher.edit');
        Route::post('customers/{customer}/billing/statements/{statement}/voucher', [\App\Http\Controllers\Customers\RetainerBillingController::class, 'linkVoucher'])->name('customers.billing.retainer.voucher.link');
        Route::delete('customers/{customer}/billing/statements/{statement}/voucher', [\App\Http\Controllers\Customers\RetainerBillingController::class, 'unlinkVoucher'])->name('customers.billing.retainer.voucher.unlink');

        // ── Materialkosten-Zuordnung & Gewinn (Umsatz − Material) ────────────────
        Route::get('customers/{customer}/material-costs/create', [\App\Http\Controllers\Inventory\MaterialCostAllocationController::class, 'create'])->name('customers.material-costs.create');
        Route::post('customers/{customer}/material-costs', [\App\Http\Controllers\Inventory\MaterialCostAllocationController::class, 'store'])->name('customers.material-costs.store');
        Route::get('customers/{customer}/material-costs/stock/create', [\App\Http\Controllers\Inventory\MaterialCostAllocationController::class, 'createStock'])->name('customers.material-costs.stock.create');
        Route::post('customers/{customer}/material-costs/stock', [\App\Http\Controllers\Inventory\MaterialCostAllocationController::class, 'storeStock'])->name('customers.material-costs.stock.store');
        Route::get('customers/{customer}/material-costs/{allocation}/return', [\App\Http\Controllers\Inventory\MaterialCostAllocationController::class, 'returnForm'])->name('customers.material-costs.return.form');
        Route::post('customers/{customer}/material-costs/{allocation}/return', [\App\Http\Controllers\Inventory\MaterialCostAllocationController::class, 'returnStock'])->name('customers.material-costs.return');
        Route::delete('customers/{customer}/material-costs/{allocation}', [\App\Http\Controllers\Inventory\MaterialCostAllocationController::class, 'destroy'])->name('customers.material-costs.destroy');

        // ── Fremdkunden (Endkunden einer Firma) ──────────────────────────────────
        Route::resource('foreign-customers', ForeignCustomerController::class)->parameters(['foreign-customers' => 'foreignCustomer']);
        Route::post('foreign-customers/{foreignCustomer}/archive', [ForeignCustomerController::class, 'archive'])->name('foreign-customers.archive');
        Route::post('foreign-customers/{foreignCustomer}/restore', [ForeignCustomerController::class, 'restore'])->name('foreign-customers.restore');
        Route::post('foreign-customers/{foreignCustomer}/promote', [ForeignCustomerController::class, 'promote'])->name('foreign-customers.promote');

        // ── Lieferanten (Suppliers) ─────────────────────────────────────────────
        Route::get('suppliers/export', [SupplierController::class, 'export'])->name('suppliers.export');
        // Dubletten-Abgleich VOR der Resource, damit "suppliers/duplicates"
        // nicht als suppliers/{supplier} interpretiert wird (Audit W2.3).
        Route::get('suppliers/duplicates', [SupplierMergeController::class, 'index'])->name('suppliers.duplicates.index');
        Route::get('suppliers/duplicates/compare', [SupplierMergeController::class, 'compare'])->name('suppliers.duplicates.compare');
        Route::post('suppliers/duplicates/merge', [SupplierMergeController::class, 'merge'])->name('suppliers.duplicates.merge');
        Route::post('suppliers/duplicates/bulk-merge', [SupplierMergeController::class, 'bulkMerge'])->name('suppliers.duplicates.bulk-merge');
        Route::post('suppliers/duplicates/dismiss', [SupplierMergeController::class, 'dismiss'])->name('suppliers.duplicates.dismiss');
        // Lieferanten-Selbstauskunft (MVP-937) — vor der Ressource, damit „selbstauskunft“ kein Lieferant ist.
        Route::get('suppliers/selbstauskunft', [\App\Http\Controllers\Supplier\SupplierQuestionnaireController::class, 'index'])->name('supplier-questionnaires.index');
        Route::get('suppliers/selbstauskunft/neu', [\App\Http\Controllers\Supplier\SupplierQuestionnaireController::class, 'create'])->name('supplier-questionnaires.create');
        Route::post('suppliers/selbstauskunft', [\App\Http\Controllers\Supplier\SupplierQuestionnaireController::class, 'store'])->name('supplier-questionnaires.store');
        Route::get('suppliers/selbstauskunft/{questionnaire}/bearbeiten', [\App\Http\Controllers\Supplier\SupplierQuestionnaireController::class, 'edit'])->name('supplier-questionnaires.edit');
        Route::put('suppliers/selbstauskunft/{questionnaire}', [\App\Http\Controllers\Supplier\SupplierQuestionnaireController::class, 'update'])->name('supplier-questionnaires.update');
        Route::get('suppliers/selbstauskunft/anfragen/{questionnaireRequest}', [\App\Http\Controllers\Supplier\SupplierQuestionnaireController::class, 'show'])->name('supplier-questionnaires.requests.show');
        Route::post('suppliers/selbstauskunft/anfragen/{questionnaireRequest}/pruefung', [\App\Http\Controllers\Supplier\SupplierQuestionnaireController::class, 'review'])->name('supplier-questionnaires.requests.review');
        Route::get('suppliers/{supplier}/selbstauskunft', [\App\Http\Controllers\Supplier\SupplierQuestionnaireController::class, 'sendForm'])->name('supplier-questionnaires.send-form');
        Route::post('suppliers/{supplier}/selbstauskunft', [\App\Http\Controllers\Supplier\SupplierQuestionnaireController::class, 'send'])->name('supplier-questionnaires.send');
        Route::resource('suppliers', SupplierController::class);
        Route::post('suppliers/{supplier}/archive', [SupplierController::class, 'archive'])->name('suppliers.archive');
        Route::post('suppliers/{supplier}/restore', [SupplierController::class, 'restore'])->name('suppliers.restore');

        // ── Produktstamm (Typ-Ebene Hersteller-Modell, MVP-370) — Kern-
        // Stammdaten (Artikel UND Assets verweisen), bewusst OHNE Modul-Gate.
        Route::resource('products', ProductController::class)->except('show');

        // ── Artikelstamm (Feature 048, MVP-060) ─ Modul-Gate articles.* → module.lager
        Route::get('articles/export/datanorm', [\App\Http\Controllers\Article\ArticleExportController::class, 'datanorm'])->name('articles.export.datanorm'); // Feature 107 W5 — vor der Resource (Kollision mit articles/{article})
        // Feature 107 W9: Verkaufs-Rabattgruppen (ebenfalls vor der Resource).
        Route::get('articles/sales-discount-groups', [\App\Http\Controllers\Sales\SalesDiscountGroupController::class, 'index'])->name('articles.sales-discount-groups.index');
        Route::post('articles/sales-discount-groups', [\App\Http\Controllers\Sales\SalesDiscountGroupController::class, 'store'])->name('articles.sales-discount-groups.store');
        Route::delete('articles/sales-discount-groups/{salesDiscountGroup}', [\App\Http\Controllers\Sales\SalesDiscountGroupController::class, 'destroy'])->name('articles.sales-discount-groups.destroy');
        // Feature 107 MVP-567: Kunden-Overrides je Verkaufs-Rabattgruppe.
        Route::post('articles/sales-discount-groups/overrides', [\App\Http\Controllers\Sales\SalesDiscountGroupController::class, 'storeOverride'])->name('articles.sales-discount-groups.overrides.store');
        Route::delete('articles/sales-discount-groups/overrides/{override}', [\App\Http\Controllers\Sales\SalesDiscountGroupController::class, 'destroyOverride'])->name('articles.sales-discount-groups.overrides.destroy');
        // Dubletten-Abgleich VOR der Resource (Kollision mit articles/{article}); Audit W2.9.
        Route::get('articles/duplicates', [\App\Http\Controllers\Article\ArticleMergeController::class, 'index'])->name('articles.duplicates.index');
        Route::get('articles/duplicates/compare', [\App\Http\Controllers\Article\ArticleMergeController::class, 'compare'])->name('articles.duplicates.compare');
        Route::post('articles/duplicates/merge', [\App\Http\Controllers\Article\ArticleMergeController::class, 'merge'])->name('articles.duplicates.merge');
        Route::post('articles/duplicates/bulk-merge', [\App\Http\Controllers\Article\ArticleMergeController::class, 'bulkMerge'])->name('articles.duplicates.bulk-merge');
        Route::post('articles/duplicates/dismiss', [\App\Http\Controllers\Article\ArticleMergeController::class, 'dismiss'])->name('articles.duplicates.dismiss');
        // MVP-1055: Kalkulationsschema und Lohngruppen — vor der Resource (Kollision mit articles/{article}).
        Route::get('articles/kalkulation', [\App\Http\Controllers\Article\CalculationSchemeController::class, 'edit'])->name('articles.calculation-scheme.edit');
        Route::put('articles/kalkulation', [\App\Http\Controllers\Article\CalculationSchemeController::class, 'update'])->name('articles.calculation-scheme.update');
        Route::get('articles/kalkulation/lohngruppen/neu', [\App\Http\Controllers\Article\CalculationSchemeController::class, 'wageGroupForm'])->name('articles.wage-groups.create');
        Route::post('articles/kalkulation/lohngruppen', [\App\Http\Controllers\Article\CalculationSchemeController::class, 'storeWageGroup'])->name('articles.wage-groups.store');
        Route::get('articles/kalkulation/lohngruppen/{wageGroup}/bearbeiten', [\App\Http\Controllers\Article\CalculationSchemeController::class, 'wageGroupForm'])->name('articles.wage-groups.edit');
        Route::put('articles/kalkulation/lohngruppen/{wageGroup}', [\App\Http\Controllers\Article\CalculationSchemeController::class, 'updateWageGroup'])->name('articles.wage-groups.update');
        Route::delete('articles/kalkulation/lohngruppen/{wageGroup}', [\App\Http\Controllers\Article\CalculationSchemeController::class, 'destroyWageGroup'])->name('articles.wage-groups.destroy');
        Route::resource('articles', \App\Http\Controllers\Article\ArticleController::class);
        Route::post('articles/{article}/retire', [\App\Http\Controllers\Article\ArticleController::class, 'retire'])->name('articles.retire');
        // Nachkalkulation je Artikel (Feature 047, MVP-715): Reiter der Detailseite, CSV via ?export=csv.
        Route::get('articles/{article}/nachkalkulation', [\App\Http\Controllers\Manufacturing\ArticleCostingController::class, 'index'])->name('articles.costing');
        // MVP-1055: Vorkalkulation einer Leistung.
        Route::get('articles/{article}/kalkulation', [\App\Http\Controllers\Article\ArticleCalculationController::class, 'show'])->name('articles.calculation');
        Route::post('articles/{article}/kalkulation/preis', [\App\Http\Controllers\Article\ArticleCalculationController::class, 'adoptPrice'])->name('articles.calculation.adopt-price');
        Route::get('articles/{article}/kalkulation/ansaetze/neu', [\App\Http\Controllers\Article\ArticleCalculationController::class, 'approachForm'])->name('articles.cost-approaches.create');
        Route::post('articles/{article}/kalkulation/ansaetze', [\App\Http\Controllers\Article\ArticleCalculationController::class, 'storeApproach'])->name('articles.cost-approaches.store');
        Route::get('articles/{article}/kalkulation/ansaetze/{approach}/bearbeiten', [\App\Http\Controllers\Article\ArticleCalculationController::class, 'approachForm'])->name('articles.cost-approaches.edit');
        Route::put('articles/{article}/kalkulation/ansaetze/{approach}', [\App\Http\Controllers\Article\ArticleCalculationController::class, 'updateApproach'])->name('articles.cost-approaches.update');
        Route::delete('articles/{article}/kalkulation/ansaetze/{approach}', [\App\Http\Controllers\Article\ArticleCalculationController::class, 'destroyApproach'])->name('articles.cost-approaches.destroy');
        // CO₂-Fußabdruck je Stück (MVP-960).
        Route::get('articles/{article}/co2-fussabdruck', [\App\Http\Controllers\Manufacturing\ArticleFootprintController::class, 'show'])->name('articles.footprint');
        Route::put('articles/{article}/co2-fussabdruck', [\App\Http\Controllers\Manufacturing\ArticleFootprintController::class, 'update'])->name('articles.footprint.update');
        Route::post('articles/{article}/supplies/{supply}/prefer', [\App\Http\Controllers\Article\ArticleController::class, 'setPreferredSupply'])->name('articles.supplies.prefer'); // Feature 050 Lieferantenvergleich
        Route::post('articles/{article}/tiers', [\App\Http\Controllers\Article\ArticleController::class, 'storeTier'])->name('articles.tiers.store'); // Feature 107, MVP-605
        Route::delete('articles/{article}/tiers/{tier}', [\App\Http\Controllers\Article\ArticleController::class, 'destroyTier'])->name('articles.tiers.destroy');
        Route::post('articles/{article}/options', [\App\Http\Controllers\Article\ArticleController::class, 'storeOption'])->name('articles.options.store');
        Route::post('articles/{article}/options/{option}/values', [\App\Http\Controllers\Article\ArticleController::class, 'storeOptionValue'])->name('articles.options.values.store');
        Route::post('articles/{article}/units', [\App\Http\Controllers\Article\ArticleController::class, 'storeUnit'])->name('articles.units.store');
        Route::post('articles/{article}/variants', [\App\Http\Controllers\Article\ArticleController::class, 'storeVariant'])->name('articles.variants.store');
        Route::post('articles/{article}/variants/{variant}/retire', [\App\Http\Controllers\Article\ArticleController::class, 'retireVariant'])->name('articles.variants.retire');

        // ── Lagerwirtschaft (Feature 048, MVP-067) ─ Gate warehouses.*/inventory.* → module.lager
        Route::resource('warehouses', \App\Http\Controllers\Inventory\WarehouseController::class)->except(['show']);
        // Lagerplätze je Lagerort (Feature 048, MVP-706) — Modal-Dialoge, Bin-Zugehörigkeit prüft der Controller.
        Route::get('warehouses/{warehouse}/bins', [\App\Http\Controllers\Inventory\WarehouseBinController::class, 'index'])->name('warehouses.bins.index');
        Route::get('warehouses/{warehouse}/bins/create', [\App\Http\Controllers\Inventory\WarehouseBinController::class, 'create'])->name('warehouses.bins.create');
        Route::post('warehouses/{warehouse}/bins', [\App\Http\Controllers\Inventory\WarehouseBinController::class, 'store'])->name('warehouses.bins.store');
        Route::get('warehouses/{warehouse}/bins/{bin}/edit', [\App\Http\Controllers\Inventory\WarehouseBinController::class, 'edit'])->name('warehouses.bins.edit');
        Route::put('warehouses/{warehouse}/bins/{bin}', [\App\Http\Controllers\Inventory\WarehouseBinController::class, 'update'])->name('warehouses.bins.update');
        Route::post('warehouses/{warehouse}/bins/{bin}/block', [\App\Http\Controllers\Inventory\WarehouseBinController::class, 'toggleBlock'])->name('warehouses.bins.block');
        Route::delete('warehouses/{warehouse}/bins/{bin}', [\App\Http\Controllers\Inventory\WarehouseBinController::class, 'destroy'])->name('warehouses.bins.destroy');
        // Kommissionierliste je Quelle (MVP-706): .pdf VOR der HTML-Route ({sqid} würde sonst „x.pdf" schlucken).
        Route::get('inventory/pick-lists/{source}/{sqid}.pdf', [\App\Http\Controllers\Inventory\PickListController::class, 'pdf'])->name('inventory.pick-lists.pdf')->where(['source' => '[a-z-]+', 'sqid' => '[A-Za-z0-9]+']);
        Route::get('inventory/pick-lists/{source}/{sqid}', [\App\Http\Controllers\Inventory\PickListController::class, 'show'])->name('inventory.pick-lists.show')->where(['source' => '[a-z-]+', 'sqid' => '[A-Za-z0-9]+']);
        Route::get('inventory/stock', [\App\Http\Controllers\Inventory\StockController::class, 'index'])->name('inventory.stock');
        Route::post('inventory/movements', [\App\Http\Controllers\Inventory\StockController::class, 'storeMovement'])->name('inventory.movements.store');
        Route::get('inventory/journal', [\App\Http\Controllers\Inventory\StockController::class, 'journal'])->name('inventory.journal'); // MVP-1584
        Route::get('inventory/counts', [\App\Http\Controllers\Inventory\StocktakeController::class, 'index'])->name('inventory.counts.index');
        Route::post('inventory/counts', [\App\Http\Controllers\Inventory\StocktakeController::class, 'open'])->name('inventory.counts.open');
        Route::post('inventory/counts/cycle', [\App\Http\Controllers\Inventory\StocktakeController::class, 'openCycle'])->name('inventory.counts.cycle'); // E6 zyklisch
        Route::get('inventory/counts/{count}', [\App\Http\Controllers\Inventory\StocktakeController::class, 'show'])->name('inventory.counts.show');
        Route::post('inventory/counts/{count}/record', [\App\Http\Controllers\Inventory\StocktakeController::class, 'record'])->name('inventory.counts.record');
        Route::post('inventory/counts/{count}/scan', [\App\Http\Controllers\Inventory\StocktakeController::class, 'recordScan'])->name('inventory.counts.scan'); // E6 Scan-Erfassung
        Route::get('inventory/counts/{count}/mobil', [\App\Http\Controllers\Inventory\StocktakeController::class, 'mobile'])->name('inventory.counts.mobile'); // MVP-898
        Route::post('inventory/counts/{count}/scan-add', [\App\Http\Controllers\Inventory\StocktakeController::class, 'scanAdd'])->name('inventory.counts.scan-add');
        Route::post('inventory/counts/{count}/apply', [\App\Http\Controllers\Inventory\StocktakeController::class, 'apply'])->name('inventory.counts.apply');
        Route::post('inventory/counts/{count}/status', [\App\Http\Controllers\Inventory\StocktakeController::class, 'transition'])->name('inventory.counts.transition'); // MVP-1620 Prüfung/Abbruch

        // ── Scan-/Buchungs-UI (Feature 048, E5)
        Route::get('inventory/scan', [\App\Http\Controllers\Inventory\ScanController::class, 'index'])->name('inventory.scan');
        Route::post('inventory/scan', [\App\Http\Controllers\Inventory\ScanController::class, 'book'])->name('inventory.scan.book');

        // ── Chargenverwaltung / Los-Split-Merge (Feature 048, E2/E7)
        Route::get('inventory/lots', [\App\Http\Controllers\Inventory\LotController::class, 'index'])->name('inventory.lots');
        Route::post('inventory/lots/split', [\App\Http\Controllers\Inventory\LotController::class, 'splitLot'])->name('inventory.lots.split');
        Route::post('inventory/lots/merge', [\App\Http\Controllers\Inventory\LotController::class, 'mergeLot'])->name('inventory.lots.merge');
        Route::get('inventory/lots/{stockLot}/block', [\App\Http\Controllers\Inventory\LotController::class, 'blockCreate'])->name('inventory.lots.block.create');
        Route::post('inventory/lots/{stockLot}/block', [\App\Http\Controllers\Inventory\LotController::class, 'blockStore'])->name('inventory.lots.block.store');
        Route::get('inventory/lots/{stockLot}/unblock', [\App\Http\Controllers\Inventory\LotController::class, 'unblockCreate'])->name('inventory.lots.unblock.create');
        Route::post('inventory/lots/{stockLot}/unblock', [\App\Http\Controllers\Inventory\LotController::class, 'unblockStore'])->name('inventory.lots.unblock.store');

        // ── Etikettendruck (Feature 048, E5)
        Route::get('inventory/labels/variant/{variant}', [\App\Http\Controllers\Inventory\LabelController::class, 'variant'])->name('inventory.labels.variant');
        Route::get('inventory/labels/serial/{stockSerial}', [\App\Http\Controllers\Inventory\LabelController::class, 'serial'])->name('inventory.labels.serial');
        Route::get('inventory/labels/lot/{stockLot}', [\App\Http\Controllers\Inventory\LabelController::class, 'lot'])->name('inventory.labels.lot');

        // Konflikt-Inbox externer Bestandsspiegelung (Feature 048, MVP-072)
        Route::get('inventory/conflicts', [\App\Http\Controllers\Inventory\InventoryConflictController::class, 'index'])->name('inventory.conflicts.index');
        Route::post('inventory/conflicts/{conflict}/keep-local', [\App\Http\Controllers\Inventory\InventoryConflictController::class, 'keepLocal'])->name('inventory.conflicts.keep-local');
        Route::post('inventory/conflicts/{conflict}/compensate', [\App\Http\Controllers\Inventory\InventoryConflictController::class, 'compensate'])->name('inventory.conflicts.compensate');

        // Etiketten-Layout-Designer (Feature 048, E5)
        Route::get('inventory/label-templates', [\App\Http\Controllers\Print\LabelTemplateController::class, 'index'])->name('inventory.label-templates.index');
        Route::get('inventory/label-templates/create', [\App\Http\Controllers\Print\LabelTemplateController::class, 'create'])->name('inventory.label-templates.create');
        Route::post('inventory/label-templates', [\App\Http\Controllers\Print\LabelTemplateController::class, 'store'])->name('inventory.label-templates.store');
        Route::get('inventory/label-templates/{labelTemplate}/edit', [\App\Http\Controllers\Print\LabelTemplateController::class, 'edit'])->name('inventory.label-templates.edit');
        Route::put('inventory/label-templates/{labelTemplate}', [\App\Http\Controllers\Print\LabelTemplateController::class, 'update'])->name('inventory.label-templates.update');
        Route::delete('inventory/label-templates/{labelTemplate}', [\App\Http\Controllers\Print\LabelTemplateController::class, 'destroy'])->name('inventory.label-templates.destroy');
        Route::get('inventory/reservations/{reservation}/edit', [\App\Http\Controllers\Inventory\StockController::class, 'editReservation'])->name('inventory.reservations.edit'); // MVP-1585
        Route::put('inventory/reservations/{reservation}', [\App\Http\Controllers\Inventory\StockController::class, 'updateReservation'])->name('inventory.reservations.update');
        Route::post('inventory/levels', [\App\Http\Controllers\Inventory\StockController::class, 'setLevels'])->name('inventory.levels.set');
        // Lager-Einstellungen je Organisation (MVP-1579/1580): Bewertungsverfahren, Reservierungszeitpunkt.
        Route::get('inventory/settings', [\App\Http\Controllers\Inventory\InventorySettingsController::class, 'edit'])->name('inventory.settings.edit');
        Route::put('inventory/settings', [\App\Http\Controllers\Inventory\InventorySettingsController::class, 'update'])->name('inventory.settings.update');

        // ── Fertigungsaufträge (Feature 047) ─ Gate manufacturing-orders.* → module.lager
        Route::get('manufacturing-orders', [\App\Http\Controllers\Manufacturing\ManufacturingOrderController::class, 'index'])->name('manufacturing-orders.index');
        // Lieferscheinliste (MVP-1013): alle Auslieferungen mit PDF, Mail, Versand und Zollpapieren.
        Route::get('auslieferungen', [\App\Http\Controllers\Manufacturing\DeliveryListController::class, 'index'])->name('deliveries.index');
        Route::get('manufacturing-orders/create', [\App\Http\Controllers\Manufacturing\ManufacturingOrderController::class, 'create'])->name('manufacturing-orders.create');
        Route::post('manufacturing-orders', [\App\Http\Controllers\Manufacturing\ManufacturingOrderController::class, 'store'])->name('manufacturing-orders.store');
        Route::get('manufacturing-orders/{order}', [\App\Http\Controllers\Manufacturing\ManufacturingOrderController::class, 'show'])->name('manufacturing-orders.show');
        Route::post('manufacturing-orders/{order}/release', [\App\Http\Controllers\Manufacturing\ManufacturingOrderController::class, 'release'])->name('manufacturing-orders.release');
        Route::post('manufacturing-orders/{order}/start', [\App\Http\Controllers\Manufacturing\ManufacturingOrderController::class, 'start'])->name('manufacturing-orders.start');
        Route::post('manufacturing-orders/{order}/reserve', [\App\Http\Controllers\Manufacturing\ManufacturingOrderController::class, 'reserve'])->name('manufacturing-orders.reserve');
        Route::post('manufacturing-orders/{order}/report', [\App\Http\Controllers\Manufacturing\ManufacturingOrderController::class, 'report'])->name('manufacturing-orders.report');
        Route::get('manufacturing-orders/{order}/materials/{material}/consume', [\App\Http\Controllers\Manufacturing\ManufacturingOrderController::class, 'consumeForm'])->name('manufacturing-orders.materials.consume.form'); // MVP-1904 Seriennummern
        Route::post('manufacturing-orders/{order}/materials/{material}/consume', [\App\Http\Controllers\Manufacturing\ManufacturingOrderController::class, 'consumeMaterial'])->name('manufacturing-orders.materials.consume'); // MVP-065 Ist-Verbrauch
        // Vollaudit 2026-07 (M20): Fehlmaterial-/Ersatzmaterialprozess (MVP-068).
        Route::post('manufacturing-orders/{order}/substitutes', [\App\Http\Controllers\Manufacturing\ManufacturingOrderController::class, 'requestSubstitute'])->name('manufacturing-orders.substitutes.request');
        Route::post('manufacturing-orders/{order}/substitutes/{substitute}/decide', [\App\Http\Controllers\Manufacturing\ManufacturingOrderController::class, 'decideSubstitute'])->name('manufacturing-orders.substitutes.decide');
        Route::get('manufacturing-orders/{order}/record.pdf', [\App\Http\Controllers\Manufacturing\ManufacturingOrderController::class, 'recordPdf'])->name('manufacturing-orders.record.pdf'); // MVP-065 Fertigungsnachweis
        Route::get('manufacturing-orders/{order}/deliver', [\App\Http\Controllers\Manufacturing\ManufacturingOrderController::class, 'deliverForm'])->name('manufacturing-orders.deliver.form'); // MVP-1901 Seriennummern
        Route::post('manufacturing-orders/{order}/deliver', [\App\Http\Controllers\Manufacturing\ManufacturingOrderController::class, 'deliver'])->name('manufacturing-orders.deliver');
        Route::get('manufacturing-orders/{order}/deliveries/{delivery}/delivery-note.pdf', [\App\Http\Controllers\Billing\DeliveryNoteController::class, 'stockDeliveryPdf'])->name('manufacturing-orders.deliveries.pdf'); // MVP-074, seit MVP-1163 Weiterleitung auf den Beleg
        // Zollpapiere (MVP-1007): Versandgrund im Dialog, PDF im neuen Tab.
        Route::get('manufacturing-orders/{order}/deliveries/{delivery}/customs', [\App\Http\Controllers\Shipping\DeliveryCustomsController::class, 'form'])->name('manufacturing-orders.deliveries.customs.form');
        Route::post('manufacturing-orders/{order}/deliveries/{delivery}/customs.pdf', [\App\Http\Controllers\Shipping\DeliveryCustomsController::class, 'pdf'])->name('manufacturing-orders.deliveries.customs.pdf');
        // Feature 128 (MVP-692): Lieferschein per E-Mail an den Kunden.
        Route::post('manufacturing-orders/{order}/deliveries/{delivery}/shipment', [\App\Http\Controllers\Shipping\DeliveryShipmentController::class, 'store'])->name('manufacturing-orders.deliveries.shipment'); // 059/MVP-128 Rang 20 Versandauftrag
        Route::get('manufacturing-orders/{order}/deliveries/{delivery}/shipment/label', [\App\Http\Controllers\Shipping\DeliveryShipmentController::class, 'label'])->name('manufacturing-orders.deliveries.shipment.label'); // MVP-1095
        Route::post('manufacturing-orders/{order}/deliveries/{delivery}/shipment/track', [\App\Http\Controllers\Shipping\DeliveryShipmentController::class, 'track'])->name('manufacturing-orders.deliveries.shipment.track');
        Route::post('manufacturing-orders/{order}/deliveries/{delivery}/shipment/cancel', [\App\Http\Controllers\Shipping\DeliveryShipmentController::class, 'cancel'])->name('manufacturing-orders.deliveries.shipment.cancel');
        // Packstücke mit Seriennummern (059, MVP-900).
        Route::get('manufacturing-orders/{order}/deliveries/{delivery}/parcels/create', [\App\Http\Controllers\Shipping\ShipmentParcelController::class, 'create'])->name('manufacturing-orders.deliveries.parcels.create');
        Route::post('manufacturing-orders/{order}/deliveries/{delivery}/parcels', [\App\Http\Controllers\Shipping\ShipmentParcelController::class, 'store'])->name('manufacturing-orders.deliveries.parcels.store');
        Route::get('manufacturing-orders/{order}/deliveries/{delivery}/parcels/{parcel}/edit', [\App\Http\Controllers\Shipping\ShipmentParcelController::class, 'edit'])->name('manufacturing-orders.deliveries.parcels.edit');
        Route::put('manufacturing-orders/{order}/deliveries/{delivery}/parcels/{parcel}', [\App\Http\Controllers\Shipping\ShipmentParcelController::class, 'update'])->name('manufacturing-orders.deliveries.parcels.update');
        Route::delete('manufacturing-orders/{order}/deliveries/{delivery}/parcels/{parcel}', [\App\Http\Controllers\Shipping\ShipmentParcelController::class, 'destroy'])->name('manufacturing-orders.deliveries.parcels.destroy');
        // Abschluss, Warten, Sperren, Wiederaufnahme (MVP-1493).
        Route::post('manufacturing-orders/{order}/complete', [\App\Http\Controllers\Manufacturing\ManufacturingOrderController::class, 'complete'])->name('manufacturing-orders.complete');
        Route::post('manufacturing-orders/{order}/wait', [\App\Http\Controllers\Manufacturing\ManufacturingOrderController::class, 'wait'])->name('manufacturing-orders.wait');
        Route::post('manufacturing-orders/{order}/block', [\App\Http\Controllers\Manufacturing\ManufacturingOrderController::class, 'block'])->name('manufacturing-orders.block');
        Route::post('manufacturing-orders/{order}/resume', [\App\Http\Controllers\Manufacturing\ManufacturingOrderController::class, 'resume'])->name('manufacturing-orders.resume');
        Route::post('manufacturing-orders/{order}/cancel', [\App\Http\Controllers\Manufacturing\ManufacturingOrderController::class, 'cancel'])->name('manufacturing-orders.cancel');
        Route::post('manufacturing-orders/{order}/subcontract', [\App\Http\Controllers\Manufacturing\ManufacturingOrderController::class, 'subcontract'])->name('manufacturing-orders.subcontract'); // E7 Fremdfertigung

        Route::post('manufacturing-orders/{order}/work-center', [\App\Http\Controllers\Manufacturing\ManufacturingOrderController::class, 'assignWorkCenter'])->name('manufacturing-orders.work-center'); // E7 Kapazität

        // Fertigungsplanung MRP/SPC (Feature 047/048, E7) → module.lager
        Route::get('manufacturing-planning', [\App\Http\Controllers\Manufacturing\ManufacturingPlanningController::class, 'index'])->name('manufacturing-planning.index');

        // Kapazitätsboard / Arbeitsplätze (Feature 047/048, E7) → module.lager
        Route::get('work-centers', [\App\Http\Controllers\Manufacturing\WorkCenterController::class, 'index'])->name('work-centers.index');
        Route::get('work-centers/create', [\App\Http\Controllers\Manufacturing\WorkCenterController::class, 'create'])->name('work-centers.create');
        Route::post('work-centers', [\App\Http\Controllers\Manufacturing\WorkCenterController::class, 'store'])->name('work-centers.store');

        // ── Seriennummern (Feature 047/048, E2) ─ Gate serials.* → module.lager
        Route::get('serials', [\App\Http\Controllers\Inventory\SerialController::class, 'index'])->name('serials.index');
        Route::get('serials/verify', [\App\Http\Controllers\Inventory\SerialController::class, 'verify'])->name('serials.verify');
        // Vor `serials/{serial}` — sonst schluckt der Platzhalter den Pfad.
        Route::get('serials/geraete-pass', [\App\Http\Controllers\Inventory\SerialPassportSettingsController::class, 'edit'])->name('serials.passport.edit');
        Route::post('serials/geraete-pass/token', [\App\Http\Controllers\Inventory\SerialPassportSettingsController::class, 'rotate'])->name('serials.passport.rotate');
        Route::delete('serials/geraete-pass/token', [\App\Http\Controllers\Inventory\SerialPassportSettingsController::class, 'revoke'])->name('serials.passport.revoke');
        Route::patch('serials/geraete-pass', [\App\Http\Controllers\Inventory\SerialPassportSettingsController::class, 'toggle'])->name('serials.passport.toggle');
        Route::get('serials/nacherfassen', [\App\Http\Controllers\Inventory\SerialController::class, 'captureForm'])->name('serials.capture.form'); // MVP-1901
        Route::post('serials/nacherfassen', [\App\Http\Controllers\Inventory\SerialController::class, 'capture'])->name('serials.capture');
        Route::get('serials/{serial}', [\App\Http\Controllers\Inventory\SerialController::class, 'show'])->name('serials.show');
        Route::post('serials/{serial}/block', [\App\Http\Controllers\Inventory\SerialController::class, 'block'])->name('serials.block');
        Route::post('serials/{serial}/unblock', [\App\Http\Controllers\Inventory\SerialController::class, 'unblock'])->name('serials.unblock');
        Route::post('serials/{serial}/scrap', [\App\Http\Controllers\Inventory\SerialController::class, 'scrap'])->name('serials.scrap');

        // ── Beschaffung / Bestellungen (Feature 048, E4) ─ Gate purchase-orders.* → module.lager
        Route::get('purchase-orders', [\App\Http\Controllers\Procurement\PurchaseOrderController::class, 'index'])->name('purchase-orders.index');
        Route::get('purchase-orders/suggestions', [\App\Http\Controllers\Procurement\PurchaseOrderController::class, 'suggestions'])->name('purchase-orders.suggestions');
        Route::get('purchase-orders/incoming', [\App\Http\Controllers\Procurement\PurchaseOrderController::class, 'incoming'])->name('purchase-orders.incoming'); // E4 erwartete Wareneingänge
        Route::post('purchase-orders/suggestions/apply', [\App\Http\Controllers\Procurement\PurchaseOrderController::class, 'applySuggestions'])->name('purchase-orders.suggestions.apply');
        Route::get('purchase-orders/create', [\App\Http\Controllers\Procurement\PurchaseOrderController::class, 'create'])->name('purchase-orders.create');
        Route::post('purchase-orders', [\App\Http\Controllers\Procurement\PurchaseOrderController::class, 'store'])->name('purchase-orders.store');
        Route::get('purchase-orders/{purchaseOrder}', [\App\Http\Controllers\Procurement\PurchaseOrderController::class, 'show'])->name('purchase-orders.show');
        Route::get('purchase-orders/{purchaseOrder}/order-xml', [\App\Http\Controllers\Procurement\PurchaseOrderController::class, 'downloadOrder'])->name('purchase-orders.order-xml'); // E4 XBestellung/Order-X Export
        Route::get('purchase-orders/{purchaseOrder}/order.pdf', [\App\Http\Controllers\Procurement\PurchaseOrderController::class, 'downloadPdf'])->name('purchase-orders.pdf'); // E4 Bestellung-PDF
        // Feature 128 (MVP-692): Bestellung per E-Mail an den Lieferanten.
        Route::get('purchase-orders/{purchaseOrder}/mail', [\App\Http\Controllers\Document\DocumentMailController::class, 'purchaseOrderForm'])->name('purchase-orders.mail.form');
        Route::post('purchase-orders/{purchaseOrder}/mail', [\App\Http\Controllers\Document\DocumentMailController::class, 'purchaseOrderSend'])->name('purchase-orders.mail');
        Route::post('purchase-orders/{purchaseOrder}/lines', [\App\Http\Controllers\Procurement\PurchaseOrderController::class, 'addLine'])->name('purchase-orders.lines.add');
        Route::post('purchase-orders/{purchaseOrder}/conditions', [\App\Http\Controllers\Procurement\PurchaseOrderController::class, 'updateConditions'])->name('purchase-orders.conditions'); // Frachtkosten (UGL POZ)
        Route::post('purchase-orders/{purchaseOrder}/submit', [\App\Http\Controllers\Procurement\PurchaseOrderController::class, 'submit'])->name('purchase-orders.submit');
        Route::post('purchase-orders/{purchaseOrder}/receive', [\App\Http\Controllers\Procurement\PurchaseOrderController::class, 'receive'])->name('purchase-orders.receive');
        Route::post('purchase-orders/{purchaseOrder}/advices', [\App\Http\Controllers\Procurement\PurchaseOrderController::class, 'announceAdvice'])->name('purchase-orders.advices.announce'); // E4 Lieferavis
        Route::post('purchase-orders/{purchaseOrder}/advices/import', [\App\Http\Controllers\Procurement\PurchaseOrderController::class, 'importAdvice'])->name('purchase-orders.advices.import'); // E4 Lieferschein-Import (Despatch Advice)
        Route::post('purchase-orders/{purchaseOrder}/confirmation/import', [\App\Http\Controllers\Procurement\PurchaseOrderController::class, 'importConfirmation'])->name('purchase-orders.confirmation.import'); // MVP-964 Auftragsbestätigung (openTRANS)
        Route::post('purchase-orders/{purchaseOrder}/reconcile-invoice', [\App\Http\Controllers\Procurement\PurchaseOrderController::class, 'reconcileInvoice'])->name('purchase-orders.reconcile-invoice'); // UGL-Rechnungsabgleich
        Route::post('purchase-orders/advices/{advice}/receive', [\App\Http\Controllers\Procurement\PurchaseOrderController::class, 'receiveAdvice'])->name('purchase-orders.advices.receive');
        Route::post('purchase-orders/advices/{advice}/cancel', [\App\Http\Controllers\Procurement\PurchaseOrderController::class, 'cancelAdvice'])->name('purchase-orders.advices.cancel');
        Route::post('purchase-orders/{purchaseOrder}/cancel', [\App\Http\Controllers\Procurement\PurchaseOrderController::class, 'cancel'])->name('purchase-orders.cancel');

        // ── Lieferantenperformance-Scorecards (Bauturbo Welle D) ─ Gate supplier-scorecards.* → module.lager
        // Termintreue/Reklamationsquote/Preisentwicklung/ISMS-Qualität je Lieferant,
        // aggregiert aus Einkauf/Lager/Claims/ISMS; signierte Beleg-Drilldowns.
        Route::get('supplier-scorecards', [\App\Http\Controllers\Procurement\SupplierScorecardController::class, 'index'])->name('supplier-scorecards.index');
        // Gewichte des Gesamt-Scores (MVP-1581) — vor `supplier-scorecards/{supplier}`.
        Route::get('supplier-scorecards/gewichte', [\App\Http\Controllers\Procurement\SupplierScorecardController::class, 'editWeights'])->name('supplier-scorecards.weights.edit');
        Route::put('supplier-scorecards/gewichte', [\App\Http\Controllers\Procurement\SupplierScorecardController::class, 'updateWeights'])->name('supplier-scorecards.weights.update');
        Route::get('supplier-scorecards/{supplier}/drilldown', [\App\Http\Controllers\Procurement\SupplierScorecardController::class, 'drilldown'])->name('supplier-scorecards.drilldown');
        Route::get('supplier-scorecards/{supplier}', [\App\Http\Controllers\Procurement\SupplierScorecardController::class, 'show'])->name('supplier-scorecards.show');

        // ── Lieferantenkataloge (Feature 050, MVP-091/092) ─ Gate supplier-catalogs.* → module.lager
        // Feature 107 MVP-564: Metallnotierungen (vor den {supplierCatalog}-Routen).
        Route::get('supplier-catalogs/metal-quotations', [\App\Http\Controllers\Article\MetalQuotationController::class, 'index'])->name('supplier-catalogs.metal-quotations.index');
        Route::post('supplier-catalogs/metal-quotations', [\App\Http\Controllers\Article\MetalQuotationController::class, 'store'])->name('supplier-catalogs.metal-quotations.store');
        Route::delete('supplier-catalogs/metal-quotations/{metalQuotation}', [\App\Http\Controllers\Article\MetalQuotationController::class, 'destroy'])->name('supplier-catalogs.metal-quotations.destroy');
        Route::get('supplier-catalogs', [\App\Http\Controllers\Procurement\SupplierCatalogController::class, 'index'])->name('supplier-catalogs.index');
        Route::get('supplier-catalogs/create', [\App\Http\Controllers\Procurement\SupplierCatalogController::class, 'create'])->name('supplier-catalogs.create');
        Route::get('supplier-catalogs/alerts', [\App\Http\Controllers\Procurement\SupplierCatalogController::class, 'alerts'])->name('supplier-catalogs.alerts'); // MVP-094 (vor show!)
        Route::post('supplier-catalogs/alerts/{alert}/acknowledge', [\App\Http\Controllers\Procurement\SupplierCatalogController::class, 'acknowledgeAlert'])->name('supplier-catalogs.alerts.acknowledge');
        Route::post('supplier-catalogs', [\App\Http\Controllers\Procurement\SupplierCatalogController::class, 'store'])->name('supplier-catalogs.store');
        Route::get('supplier-catalogs/{supplierCatalog}/edit', [\App\Http\Controllers\Procurement\SupplierCatalogController::class, 'edit'])->name('supplier-catalogs.edit');
        Route::put('supplier-catalogs/{supplierCatalog}', [\App\Http\Controllers\Procurement\SupplierCatalogController::class, 'update'])->name('supplier-catalogs.update');
        Route::delete('supplier-catalogs/{supplierCatalog}', [\App\Http\Controllers\Procurement\SupplierCatalogController::class, 'destroy'])->name('supplier-catalogs.destroy');
        Route::post('supplier-catalogs/{supplierCatalog}/toggle', [\App\Http\Controllers\Procurement\SupplierCatalogController::class, 'toggleActive'])->name('supplier-catalogs.toggle');
        Route::get('supplier-catalogs/{supplierCatalog}', [\App\Http\Controllers\Procurement\SupplierCatalogController::class, 'show'])->name('supplier-catalogs.show');
        Route::post('supplier-catalogs/{supplierCatalog}/import', [\App\Http\Controllers\Procurement\SupplierCatalogController::class, 'import'])->name('supplier-catalogs.import');
        Route::post('supplier-catalogs/{supplierCatalog}/shopinfo', [\App\Http\Controllers\Procurement\SupplierCatalogController::class, 'discoverShopinfo'])->name('supplier-catalogs.shopinfo'); // MVP-092 Discovery
        Route::post('supplier-catalogs/{supplierCatalog}/fetch', [\App\Http\Controllers\Procurement\SupplierCatalogController::class, 'fetchRemote'])->name('supplier-catalogs.fetch'); // Remote-Abruf (HTTP/FTP)
        // Verknüpfung Katalogartikel ↔ interner Artikelstamm (MVP-093)
        Route::get('supplier-catalogs/items/{catalogItem}/link', [\App\Http\Controllers\Procurement\SupplierCatalogController::class, 'linkForm'])->name('supplier-catalogs.items.link-form');
        Route::post('supplier-catalogs/items/{catalogItem}/link', [\App\Http\Controllers\Procurement\SupplierCatalogController::class, 'link'])->name('supplier-catalogs.items.link');
        Route::post('supplier-catalogs/items/{catalogItem}/unlink', [\App\Http\Controllers\Procurement\SupplierCatalogController::class, 'unlink'])->name('supplier-catalogs.items.unlink');
        Route::post('supplier-catalogs/items/{catalogItem}/propose', [\App\Http\Controllers\Procurement\SupplierCatalogController::class, 'propose'])->name('supplier-catalogs.items.propose');
        Route::post('supplier-catalogs/items/{catalogItem}/ignore', [\App\Http\Controllers\Procurement\SupplierCatalogController::class, 'toggleIgnored'])->name('supplier-catalogs.items.ignore'); // MVP-1620
        Route::post('supplier-catalogs/items/{catalogItem}/apply-price', [\App\Http\Controllers\Procurement\SupplierCatalogController::class, 'applyPrice'])->name('supplier-catalogs.items.apply-price'); // MVP-095 Verkaufspreis-Freigabe
        // Übernahme in den Artikelstamm: Artikel + Varianten aus Tarif-Gruppen (MVP-541)
        Route::get('supplier-catalogs/{supplierCatalog}/adopt', [\App\Http\Controllers\Procurement\SupplierCatalogController::class, 'adoptForm'])->name('supplier-catalogs.adopt-form');
        Route::post('supplier-catalogs/{supplierCatalog}/adopt', [\App\Http\Controllers\Procurement\SupplierCatalogController::class, 'adopt'])->name('supplier-catalogs.adopt');
        Route::post('supplier-catalogs/items/{catalogItem}/adopt', [\App\Http\Controllers\Procurement\SupplierCatalogController::class, 'adoptItem'])->name('supplier-catalogs.items.adopt');
        Route::get('supplier-catalogs/{supplierCatalog}/punchout', [\App\Http\Controllers\Procurement\SupplierCatalogController::class, 'punchout'])->name('supplier-catalogs.punchout'); // MVP-096 aktiver Punchout-Absprung
        Route::get('supplier-catalogs/items/{catalogItem}/shop', [\App\Http\Controllers\Procurement\SupplierCatalogController::class, 'shopDeepLink'])->name('supplier-catalogs.items.shop'); // MVP-1071 IDS-Artikeldeeplink
        // Open Masterdata (MVP-1072): Artikel vom Großhändler übernehmen, Preise nachfragen.
        Route::post('supplier-catalogs/{supplierCatalog}/omd/uebernehmen', [\App\Http\Controllers\Procurement\SupplierCatalogController::class, 'omdAdopt'])->middleware('throttle:30,1')->name('supplier-catalogs.omd.adopt');
        Route::post('supplier-catalogs/{supplierCatalog}/omd/preise', [\App\Http\Controllers\Procurement\SupplierCatalogController::class, 'omdRefresh'])->middleware('throttle:6,1')->name('supplier-catalogs.omd.refresh');

        // ── Margenregeln (Feature 050, MVP-095) ─ Gate pricing-margin-rules.* → module.lager
        Route::get('pricing-margin-rules', [\App\Http\Controllers\Article\PricingMarginRuleController::class, 'index'])->name('pricing-margin-rules.index');
        Route::get('pricing-margin-rules/create', [\App\Http\Controllers\Article\PricingMarginRuleController::class, 'create'])->name('pricing-margin-rules.create');
        Route::get('pricing-margin-rules/approvals', [\App\Http\Controllers\Article\PricingMarginRuleController::class, 'approvals'])->name('pricing-margin-rules.approvals'); // MVP-095 Vier-Augen-Anträge
        Route::post('pricing-margin-rules/approvals/{priceRequest}/approve', [\App\Http\Controllers\Article\PricingMarginRuleController::class, 'approveRequest'])->name('pricing-margin-rules.approvals.approve');
        Route::post('pricing-margin-rules/approvals/{priceRequest}/reject', [\App\Http\Controllers\Article\PricingMarginRuleController::class, 'rejectRequest'])->name('pricing-margin-rules.approvals.reject');
        Route::post('pricing-margin-rules/approval-mode', [\App\Http\Controllers\Article\PricingMarginRuleController::class, 'saveApprovalMode'])->name('pricing-margin-rules.approval-mode'); // MVP-095 Freigabemodus
        Route::post('pricing-margin-rules', [\App\Http\Controllers\Article\PricingMarginRuleController::class, 'store'])->name('pricing-margin-rules.store');
        Route::delete('pricing-margin-rules/{pricingMarginRule}', [\App\Http\Controllers\Article\PricingMarginRuleController::class, 'destroy'])->name('pricing-margin-rules.destroy');

        // ── OCI-/IDS-Warenkorb-Hook (Feature 050, MVP-096) ─ Gate oci-carts.* → module.lager
        // Meldungen des sitzungslosen Shop-Rücksprungs (routes/punchout.php) abholen.
        Route::get('oci-carts/result/{key}', [\App\Http\Controllers\B2bCatalog\OciCartController::class, 'result'])
            ->where('key', '[A-Za-z0-9]{40}')->name('oci-carts.result');

        // ── GAEB-Leistungsverzeichnisse (Feature 049, MVP-081/082) ─ Gate bill-of-quantities.* → module.bau
        Route::get('bill-of-quantities', [\App\Http\Controllers\Gaeb\BillOfQuantityController::class, 'index'])->name('bill-of-quantities.index');
        Route::get('bill-of-quantities/import', [\App\Http\Controllers\Gaeb\BillOfQuantityController::class, 'importForm'])->name('bill-of-quantities.import-form'); // vor show!
        Route::post('bill-of-quantities/import', [\App\Http\Controllers\Gaeb\BillOfQuantityController::class, 'import'])->name('bill-of-quantities.import');
        // Paketeingang (Feature 108, MVP-627): ZIP der Vergabestelle zerlegen,
        // GAEB-Dateien als Vorschlag ablegen, Restdokumente an die Akte.
        // Vor `{billOfQuantity}` — sonst frisst die Show-Route den Pfad.
        Route::get('bill-of-quantities/pakete', [\App\Http\Controllers\Gaeb\GaebPackageController::class, 'index'])->name('bill-of-quantities.packages');
        Route::post('bill-of-quantities/pakete', [\App\Http\Controllers\Gaeb\GaebPackageController::class, 'store'])->name('bill-of-quantities.packages.store');
        Route::post('bill-of-quantities/pakete/{import}/importieren', [\App\Http\Controllers\Gaeb\GaebPackageController::class, 'accept'])->name('bill-of-quantities.packages.accept');
        Route::delete('bill-of-quantities/pakete/{import}', [\App\Http\Controllers\Gaeb\GaebPackageController::class, 'discard'])->name('bill-of-quantities.packages.discard');
        Route::get('bill-of-quantities/{billOfQuantity}', [\App\Http\Controllers\Gaeb\BillOfQuantityController::class, 'show'])->name('bill-of-quantities.show');
        // MVP-084/085: LV-Workflow und GAEB-Export
        Route::get('bill-of-quantities/{billOfQuantity}/preisspiegel', [\App\Http\Controllers\Gaeb\BillOfQuantityController::class, 'priceComparison'])->name('bill-of-quantities.price-comparison');
        Route::get('bill-of-quantities/{billOfQuantity}/kostengruppen', [\App\Http\Controllers\Gaeb\BillOfQuantityController::class, 'costGroups'])->name('bill-of-quantities.cost-groups');
        // Kalkulationsdaten (Feature 109, MVP-647): EKT/GKT je Kostenart.
        Route::get('bill-of-quantities/{billOfQuantity}/kalkulation', [\App\Http\Controllers\Gaeb\BillOfQuantityController::class, 'calculationData'])->name('bill-of-quantities.calculation-data');
        // Zuordnungs-Oberfläche (Feature 109, MVP-639).
        Route::get('bill-of-quantities/{billOfQuantity}/zuordnung', [\App\Http\Controllers\Gaeb\BillOfQuantityController::class, 'catalogAssignment'])->name('bill-of-quantities.catalog-assignment');
        Route::post('bill-of-quantities/{billOfQuantity}/zuordnung', [\App\Http\Controllers\Gaeb\BillOfQuantityController::class, 'assignCatalogBulk'])->name('bill-of-quantities.catalog-assignment.bulk');
        Route::post('bill-of-quantities/items/{boqItem}/zuordnung', [\App\Http\Controllers\Gaeb\BillOfQuantityController::class, 'assignCatalog'])->name('bill-of-quantities.items.catalog-assignment');
        Route::post('bill-of-quantities/teilmengen/{split}/zuordnung', [\App\Http\Controllers\Gaeb\BillOfQuantityController::class, 'assignSplitCatalog'])->name('bill-of-quantities.splits.catalog-assignment');
        Route::post('bill-of-quantities/{billOfQuantity}/zuordnung/regeln', [\App\Http\Controllers\Gaeb\BillOfQuantityController::class, 'applyCatalogRules'])->name('bill-of-quantities.catalog-rules.apply');
        Route::match(['get', 'post'], 'bill-of-quantities/{billOfQuantity}/zuordnung/ausgabe', [\App\Http\Controllers\Gaeb\BillOfQuantityController::class, 'catalogEdition'])->name('bill-of-quantities.catalog-edition');
        // Kostenermittlung (Feature 109, MVP-646): X51 rein als Budget, raus
        // als Kostenanschlag bzw. Kostenfeststellung.
        Route::get('bill-of-quantities/kostenermittlung/import', [\App\Http\Controllers\Gaeb\BillOfQuantityController::class, 'costEstimateImportForm'])->name('bill-of-quantities.cost-estimate.import-form');
        Route::post('bill-of-quantities/kostenermittlung', [\App\Http\Controllers\Gaeb\BillOfQuantityController::class, 'costEstimateImport'])->name('bill-of-quantities.cost-estimate.import');
        Route::get('bill-of-quantities/{billOfQuantity}/kostenermittlung', [\App\Http\Controllers\Gaeb\BillOfQuantityController::class, 'costEstimateExport'])->name('bill-of-quantities.cost-estimate.export');
        // Baukostenkataloge (Feature 109, MVP-645): Kennwerte als
        // Nachschlagewerk, X50 rein und raus.
        // Kostenermittlung nach HOAI-Stufen (Feature 109, MVP-644).
        Route::get('projekte/{project}/kostenermittlung', [\App\Http\Controllers\Gaeb\HoaiCostReportController::class, 'show'])->name('projects.hoai-report');
        Route::get('baukostenkataloge', [\App\Http\Controllers\Gaeb\CostElementCatalogController::class, 'index'])->name('cost-catalogs.index');
        Route::post('baukostenkataloge', [\App\Http\Controllers\Gaeb\CostElementCatalogController::class, 'store'])->name('cost-catalogs.store');
        Route::get('baukostenkataloge/{catalog}', [\App\Http\Controllers\Gaeb\CostElementCatalogController::class, 'show'])->name('cost-catalogs.show');
        Route::get('baukostenkataloge/{catalog}/export', [\App\Http\Controllers\Gaeb\CostElementCatalogController::class, 'export'])->name('cost-catalogs.export');
        Route::post('baukostenkataloge/{catalog}/elemente/{element}/artikel', [\App\Http\Controllers\Gaeb\CostElementCatalogController::class, 'linkArticle'])->name('cost-catalogs.link-article');
        Route::delete('baukostenkataloge/{catalog}', [\App\Http\Controllers\Gaeb\CostElementCatalogController::class, 'destroy'])->name('cost-catalogs.destroy');
        // Regelwerk je Organisation (Feature 109, MVP-640).
        Route::get('zuordnungsregeln', [\App\Http\Controllers\Gaeb\CatalogRuleController::class, 'index'])->name('catalog-rules.index');
        Route::get('zuordnungsregeln/neu', [\App\Http\Controllers\Gaeb\CatalogRuleController::class, 'create'])->name('catalog-rules.create');
        Route::post('zuordnungsregeln', [\App\Http\Controllers\Gaeb\CatalogRuleController::class, 'store'])->name('catalog-rules.store');
        Route::get('zuordnungsregeln/{rule}/bearbeiten', [\App\Http\Controllers\Gaeb\CatalogRuleController::class, 'edit'])->name('catalog-rules.edit');
        Route::put('zuordnungsregeln/{rule}', [\App\Http\Controllers\Gaeb\CatalogRuleController::class, 'update'])->name('catalog-rules.update');
        Route::delete('zuordnungsregeln/{rule}', [\App\Http\Controllers\Gaeb\CatalogRuleController::class, 'destroy'])->name('catalog-rules.destroy');
        // MVP-1056: LV bepreisen (EP und EP-Aufgliederung) und EFB-Preisblätter 221/223.
        Route::get('bill-of-quantities/{billOfQuantity}/bepreisen', [\App\Http\Controllers\Gaeb\BoqPricingController::class, 'edit'])->name('bill-of-quantities.pricing');
        Route::put('bill-of-quantities/{billOfQuantity}/bepreisen', [\App\Http\Controllers\Gaeb\BoqPricingController::class, 'update'])->name('bill-of-quantities.pricing.update');
        Route::get('bill-of-quantities/{billOfQuantity}/efb/{form}', [\App\Http\Controllers\Gaeb\BoqPricingController::class, 'efb'])->whereIn('form', ['221', '223'])->name('bill-of-quantities.efb');
        Route::get('bill-of-quantities/{billOfQuantity}/export', [\App\Http\Controllers\Gaeb\BillOfQuantityController::class, 'export'])->name('bill-of-quantities.export');
        Route::post('bill-of-quantities/{billOfQuantity}/transition', [\App\Http\Controllers\Gaeb\BillOfQuantityController::class, 'transition'])->name('bill-of-quantities.transition');
        Route::post('bill-of-quantities/{billOfQuantity}/addenda', [\App\Http\Controllers\Gaeb\BillOfQuantityController::class, 'addAddendum'])->name('bill-of-quantities.addenda.add');
        // MVP-083/084: Positionen — Aufmaß, Verknüpfung, Status
        Route::get('bill-of-quantities/items/{boqItem}/progress', [\App\Http\Controllers\Gaeb\BillOfQuantityController::class, 'progressForm'])->name('bill-of-quantities.items.progress.create'); // MVP-1582
        Route::post('bill-of-quantities/items/{boqItem}/progress', [\App\Http\Controllers\Gaeb\BillOfQuantityController::class, 'recordProgress'])->name('bill-of-quantities.items.progress');
        Route::get('bill-of-quantities/items/{boqItem}/mappings/neu', [\App\Http\Controllers\Gaeb\BillOfQuantityController::class, 'mappingForm'])->name('bill-of-quantities.items.mappings.create');
        Route::post('bill-of-quantities/items/{boqItem}/mappings', [\App\Http\Controllers\Gaeb\BillOfQuantityController::class, 'addMapping'])->name('bill-of-quantities.items.mappings.add');
        Route::post('bill-of-quantities/items/{boqItem}/transition', [\App\Http\Controllers\Gaeb\BillOfQuantityController::class, 'transitionItem'])->name('bill-of-quantities.items.transition');
        // MVP-931: Zeitvertragsarbeiten (Rahmen-LV, Abrufe).
        Route::patch('bill-of-quantities/{billOfQuantity}/rahmen', [\App\Http\Controllers\Gaeb\BoqCallOffController::class, 'framework'])->name('bill-of-quantities.framework');
        Route::get('bill-of-quantities/{billOfQuantity}/abrufe', [\App\Http\Controllers\Gaeb\BoqCallOffController::class, 'index'])->name('bill-of-quantities.call-offs.index');
        Route::get('bill-of-quantities/{billOfQuantity}/abrufe/neu', [\App\Http\Controllers\Gaeb\BoqCallOffController::class, 'create'])->name('bill-of-quantities.call-offs.create');
        Route::post('bill-of-quantities/{billOfQuantity}/abrufe', [\App\Http\Controllers\Gaeb\BoqCallOffController::class, 'store'])->name('bill-of-quantities.call-offs.store');
        Route::post('bill-of-quantities/abrufe/{callOff}/status', [\App\Http\Controllers\Gaeb\BoqCallOffController::class, 'transition'])->name('bill-of-quantities.call-offs.transition');
        Route::post('bill-of-quantities/abrufe/{callOff}/abrechnen', [\App\Http\Controllers\Gaeb\BoqCallOffController::class, 'invoice'])->name('bill-of-quantities.call-offs.invoice');
        // MVP-932: Rechnungen und Zahlungen je LV, Abschlag aus dem Leistungsstand.
        Route::get('bill-of-quantities/{billOfQuantity}/abrechnung', [\App\Http\Controllers\Gaeb\BoqBillingController::class, 'show'])->name('bill-of-quantities.billing');
        Route::post('bill-of-quantities/{billOfQuantity}/abrechnung', [\App\Http\Controllers\Gaeb\BoqBillingController::class, 'store'])->name('bill-of-quantities.billing.store');

        // Plugin-spezifische Routen (z. B. Lexoffice customers.lexoffice.*) werden
        // vom jeweiligen Plugin-ServiceProvider geladen — siehe app/Plugins/*/routes.php.

        // ── Plugin-Übersicht (Admin) ────────────────────────────────────────────
        // Autorisierung zentral über das Gate `manage-plugins` (Review 2026-08, W1c).
        Route::middleware('can:manage-plugins')->group(function (): void {
            Route::get('admin/plugins', [AdminPluginController::class, 'index'])->name('admin.plugins.index');
            Route::get('admin/plugins/{plugin}', [AdminPluginController::class, 'edit'])->name('admin.plugins.edit');
            Route::put('admin/plugins/{plugin}', [AdminPluginController::class, 'update'])->name('admin.plugins.update');
            Route::post('admin/plugins/{plugin}/toggle', [AdminPluginController::class, 'toggle'])->name('admin.plugins.toggle');
            Route::post('admin/plugins/{plugin}/health-check', [AdminPluginController::class, 'healthCheck'])
                ->middleware('throttle:6,1')
                ->name('admin.plugins.health-check');
            Route::post('admin/plugins/{plugin}/upgrade', [AdminPluginController::class, 'upgrade'])->name('admin.plugins.upgrade');
            Route::post('admin/plugins/{plugin}/reset-errors', [AdminPluginErrorController::class, 'reset'])->name('admin.plugins.reset-errors');
        });

        // ── SSO & Verzeichnisdienste (Admin, Feature 057) ───────────────────────
        // Enterprise-gegatet über config/plans.php (admin.sso.* = module.sso).
        Route::get('admin/sso', [\App\Http\Controllers\Admin\SsoAdminController::class, 'index'])->name('admin.sso.index');
        Route::post('admin/sso/tokens', [\App\Http\Controllers\Admin\SsoAdminController::class, 'issueToken'])->name('admin.sso.tokens.issue');
        Route::post('admin/sso/tokens/{token}/revoke', [\App\Http\Controllers\Admin\SsoAdminController::class, 'revokeToken'])->name('admin.sso.tokens.revoke');
        // SCIM-Gruppe → Team (bewusster Admin-Schritt; SCIM selbst vergibt kein Team/Rollen).
        Route::post('admin/sso/groups/{group}/team', [\App\Http\Controllers\Admin\SsoAdminController::class, 'mapGroupTeam'])->name('admin.sso.groups.map');
        // OIDC-/SAML-Verbindungen (MVP-120/121) + Break-Glass-Konten.
        Route::post('admin/sso/connections', [\App\Http\Controllers\Admin\SsoAdminController::class, 'saveConnection'])->name('admin.sso.connections.save');
        Route::post('admin/sso/connections/{connection}/test', [\App\Http\Controllers\Admin\SsoAdminController::class, 'testConnection'])->name('admin.sso.connections.test');
        Route::delete('admin/sso/connections/{connection}', [\App\Http\Controllers\Admin\SsoAdminController::class, 'destroyConnection'])->name('admin.sso.connections.destroy');
        Route::post('admin/sso/domains', [\App\Http\Controllers\Admin\SsoAdminController::class, 'addDomain'])->name('admin.sso.domains.add');
        Route::delete('admin/sso/domains/{domain}', [\App\Http\Controllers\Admin\SsoAdminController::class, 'removeDomain'])->name('admin.sso.domains.remove');
        // DNS-TXT-Nachweis prüfen (Sicherheitsscan 2026-08-23, S-49).
        Route::post('admin/sso/domains/{domain}/verify', [\App\Http\Controllers\Admin\SsoAdminController::class, 'verifyDomain'])->name('admin.sso.domains.verify');
        Route::post('admin/sso/break-glass', [\App\Http\Controllers\Admin\SsoAdminController::class, 'toggleBreakGlass'])->name('admin.sso.break-glass.toggle');

        // ── B2B-Katalogzugang (Admin, Feature 099, module.b2b_katalog) ──
        // Punchout-Zugänge, Artikel-Freigaben und openTRANS-Bestell-Upload.
        Route::get('admin/b2b-katalog', [\App\Http\Controllers\Admin\B2bCatalogAdminController::class, 'index'])->name('b2b-catalog.index');
        Route::post('admin/b2b-katalog/zugaenge', [\App\Http\Controllers\Admin\B2bCatalogAdminController::class, 'store'])->name('b2b-catalog.store');
        Route::get('admin/b2b-katalog/zugaenge/{access}', [\App\Http\Controllers\Admin\B2bCatalogAdminController::class, 'show'])->name('b2b-catalog.show');
        Route::post('admin/b2b-katalog/zugaenge/{access}/rotate', [\App\Http\Controllers\Admin\B2bCatalogAdminController::class, 'rotate'])->name('b2b-catalog.rotate');
        Route::post('admin/b2b-katalog/zugaenge/{access}/revoke', [\App\Http\Controllers\Admin\B2bCatalogAdminController::class, 'revoke'])->name('b2b-catalog.revoke');
        Route::get('admin/b2b-katalog/zugaenge/{access}/datanorm', [\App\Http\Controllers\Admin\B2bCatalogAdminController::class, 'exportDatanorm'])->name('b2b-catalog.datanorm'); // Feature 107 W6
        Route::post('admin/b2b-katalog/zugaenge/{access}/artikel', [\App\Http\Controllers\Admin\B2bCatalogAdminController::class, 'storeItem'])->name('b2b-catalog.items.store');
        Route::delete('admin/b2b-katalog/zugaenge/{access}/artikel/{item}', [\App\Http\Controllers\Admin\B2bCatalogAdminController::class, 'destroyItem'])->name('b2b-catalog.items.destroy');
        Route::post('admin/b2b-katalog/bestellungen/upload', [\App\Http\Controllers\Admin\B2bCatalogAdminController::class, 'uploadOrder'])->name('b2b-catalog.orders.upload');

        // ── Buchhaltungswechsel (Admin, Feature 008/045/077, MVP-653) ──
        Route::get('admin/buchhaltungswechsel', [\App\Http\Controllers\Admin\AccountingMigrationController::class, 'index'])->name('admin.accounting-migration.index');
        Route::post('admin/buchhaltungswechsel', [\App\Http\Controllers\Admin\AccountingMigrationController::class, 'store'])->name('admin.accounting-migration.store');
        Route::post('admin/buchhaltungswechsel/{run}/analyse', [\App\Http\Controllers\Admin\AccountingMigrationController::class, 'analyze'])->name('admin.accounting-migration.analyze');
        Route::post('admin/buchhaltungswechsel/{run}/positionen/{item}', [\App\Http\Controllers\Admin\AccountingMigrationController::class, 'decide'])->name('admin.accounting-migration.decide');
        Route::post('admin/buchhaltungswechsel/{run}/doppelbetrieb', [\App\Http\Controllers\Admin\AccountingMigrationController::class, 'startParallel'])->name('admin.accounting-migration.parallel');
        Route::post('admin/buchhaltungswechsel/{run}/umschalten', [\App\Http\Controllers\Admin\AccountingMigrationController::class, 'cutover'])->name('admin.accounting-migration.cutover');
        Route::post('admin/buchhaltungswechsel/{run}/abschliessen', [\App\Http\Controllers\Admin\AccountingMigrationController::class, 'complete'])->name('admin.accounting-migration.complete');
        Route::post('admin/buchhaltungswechsel/{run}/abbrechen', [\App\Http\Controllers\Admin\AccountingMigrationController::class, 'cancel'])->name('admin.accounting-migration.cancel');
        Route::get('admin/buchhaltungswechsel/{run}/protokoll', [\App\Http\Controllers\Admin\AccountingMigrationController::class, 'report'])->name('admin.accounting-migration.report');

        // ── PDF-Dokumentdesign / Firmenbogen (Admin, Feature 076, module.dokumentdesign) ──
        Route::get('admin/document-design', [\App\Http\Controllers\Admin\DocumentDesignController::class, 'index'])->name('admin.document-design.index');
        Route::get('admin/document-design/assets/create', [\App\Http\Controllers\Admin\DocumentDesignController::class, 'createAsset'])->name('admin.document-design.assets.create');
        Route::post('admin/document-design/assets', [\App\Http\Controllers\Admin\DocumentDesignController::class, 'storeAsset'])->name('admin.document-design.assets.store');
        Route::get('admin/document-design/assets/{asset}/preview', [\App\Http\Controllers\Admin\DocumentDesignController::class, 'assetPreview'])->name('admin.document-design.assets.preview');
        Route::get('admin/document-design/assets/{asset}', [\App\Http\Controllers\Admin\DocumentDesignController::class, 'showAsset'])->name('admin.document-design.assets.show');
        Route::get('admin/document-design/assets/{asset}/original', [\App\Http\Controllers\Admin\DocumentDesignController::class, 'assetOriginal'])->name('admin.document-design.assets.original');
        Route::post('admin/document-design/assets/{asset}/archive', [\App\Http\Controllers\Admin\DocumentDesignController::class, 'archiveAsset'])->name('admin.document-design.assets.archive');
        Route::get('admin/document-design/profiles/create', [\App\Http\Controllers\Admin\DocumentDesignController::class, 'createProfile'])->name('admin.document-design.profiles.create');
        Route::post('admin/document-design/profiles', [\App\Http\Controllers\Admin\DocumentDesignController::class, 'storeProfile'])->name('admin.document-design.profiles.store');
        Route::get('admin/document-design/{profile}/editor', [\App\Http\Controllers\Admin\DocumentDesignController::class, 'editor'])->name('admin.document-design.editor');
        Route::put('admin/document-design/{profile}/draft', [\App\Http\Controllers\Admin\DocumentDesignController::class, 'updateDraft'])->name('admin.document-design.draft.update');
        Route::post('admin/document-design/{profile}/draft', [\App\Http\Controllers\Admin\DocumentDesignController::class, 'newDraft'])->name('admin.document-design.draft.new');
        Route::post('admin/document-design/{profile}/activate', [\App\Http\Controllers\Admin\DocumentDesignController::class, 'activate'])->name('admin.document-design.activate');
        Route::post('admin/document-design/{profile}/assign', [\App\Http\Controllers\Admin\DocumentDesignController::class, 'assign'])->name('admin.document-design.assign');
        Route::post('admin/document-design/{profile}/archive', [\App\Http\Controllers\Admin\DocumentDesignController::class, 'archiveProfile'])->name('admin.document-design.archive');
        Route::get('admin/document-design/{profile}/test-pdf', [\App\Http\Controllers\Admin\DocumentDesignController::class, 'testPdf'])->name('admin.document-design.test-pdf');
        // Eingebettete Editor-Vorschau (#83): inline-PDF, rate-limited (echtes Rendering je Aufruf).
        Route::get('admin/document-design/{profile}/preview-pdf', [\App\Http\Controllers\Admin\DocumentDesignController::class, 'previewPdf'])->middleware('throttle:30,1')->name('admin.document-design.preview-pdf');

        // ── E-Mail-Eingang (Admin, Feature 056) ─────────────────────────────────
        Route::get('admin/mail', [\App\Http\Controllers\Admin\MailAdminController::class, 'index'])->name('admin.mail.index');
        Route::post('admin/mail/connection', [\App\Http\Controllers\Admin\MailAdminController::class, 'store'])->name('admin.mail.connection.store');
        // Postfach-Dialoge, Nachholen und Aktivieren (MVP-1143); feste Route vor den Parameter-Routen.
        Route::get('admin/mail/folders', [\App\Http\Controllers\Admin\MailAdminController::class, 'folders'])->name('admin.mail.folders');
        Route::get('admin/mail/connections/create', [\App\Http\Controllers\Admin\MailAdminController::class, 'create'])->name('admin.mail.connection.create');
        Route::get('admin/mail/connections/{connection}/edit', [\App\Http\Controllers\Admin\MailAdminController::class, 'edit'])->name('admin.mail.connection.edit');
        Route::put('admin/mail/connections/{connection}', [\App\Http\Controllers\Admin\MailAdminController::class, 'update'])->name('admin.mail.connection.update');
        Route::get('admin/mail/connections/{connection}/backfill', [\App\Http\Controllers\Admin\MailAdminController::class, 'backfillForm'])->name('admin.mail.connection.backfill.form');
        Route::post('admin/mail/connections/{connection}/backfill', [\App\Http\Controllers\Admin\MailAdminController::class, 'backfill'])->name('admin.mail.connection.backfill');
        Route::post('admin/mail/connections/{connection}/activate', [\App\Http\Controllers\Admin\MailAdminController::class, 'activate'])->name('admin.mail.connection.activate');
        Route::post('admin/mail/disconnect', [\App\Http\Controllers\Admin\MailAdminController::class, 'disconnect'])->name('admin.mail.disconnect');
        Route::post('admin/mail/poll', [\App\Http\Controllers\Admin\MailAdminController::class, 'poll'])->name('admin.mail.poll');
        Route::post('admin/mail/inbox/book', [\App\Http\Controllers\Admin\MailAdminController::class, 'book'])->name('admin.mail.inbox.book');
        Route::post('admin/mail/inbox/book-ticket', [\App\Http\Controllers\Admin\MailAdminController::class, 'bookTicket'])->name('admin.mail.inbox.book-ticket');
        Route::post('admin/mail/inbox/import-dms', [\App\Http\Controllers\Admin\MailAdminController::class, 'importDms'])->name('admin.mail.inbox.import-dms');
        Route::post('admin/mail/inbox/import-invoice', [\App\Http\Controllers\Admin\MailAdminController::class, 'importInvoice'])->name('admin.mail.inbox.import-invoice');
        // Rechnungsnachfrage und Notiz am Auftrag aus der Inbox (Feature 166, MVP-1201).
        Route::post('admin/mail/inbox/book-inquiry', [\App\Http\Controllers\Admin\MailAdminController::class, 'bookInquiry'])->name('admin.mail.inbox.book-inquiry');
        Route::post('admin/mail/inbox/book-order', [\App\Http\Controllers\Admin\MailAdminController::class, 'bookOrder'])->name('admin.mail.inbox.book-order');
        // Phase 206: Echtheitsprüfung (Feature 214, MVP-2059/2060) — gesperrten Anhang freigeben, Bankverbindung als geprüft vermerken.
        Route::post('admin/mail/inbox/release-attachment', [\App\Http\Controllers\Mail\MailTrustController::class, 'releaseAttachment'])->middleware('throttle:30,1')->name('admin.mail.inbox.release-attachment');
        Route::post('admin/mail/inbox/verify-bank-details', [\App\Http\Controllers\Mail\MailTrustController::class, 'verifyBankDetails'])->middleware('throttle:30,1')->name('admin.mail.inbox.verify-bank-details');
        // Phase 206: Echtheitsprüfung (Feature 214, MVP-2082) — weitere eigene Domains der Organisation.
        Route::get('admin/mail/eigene-domains', [\App\Http\Controllers\Mail\MailTrustController::class, 'domainsDialog'])->name('admin.mail.own-domains.edit');
        Route::put('admin/mail/eigene-domains', [\App\Http\Controllers\Mail\MailTrustController::class, 'updateDomains'])->name('admin.mail.own-domains.update');
        // Phase 206: Mail-Ablage (Feature 215, MVP-2061/2063) — Stufe und Schwelle der automatischen Ablage,
        // „Anhänge verteilen“ an einer Mail im Eingang.
        Route::get('admin/mail/automatische-ablage', [\App\Http\Controllers\Communication\MailFilingController::class, 'settingsDialog'])->name('admin.mail.auto-filing.edit');
        Route::put('admin/mail/automatische-ablage', [\App\Http\Controllers\Communication\MailFilingController::class, 'updateSettings'])->name('admin.mail.auto-filing.update');
        // Phase 206: KI im Mailweg (Feature 216, MVP-2065) — Schalter der Ton-Ampel.
        Route::get('admin/mail/ton-ampel', [\App\Http\Controllers\Mail\MailToneSettingsController::class, 'edit'])->name('admin.mail.tone.edit');
        Route::put('admin/mail/ton-ampel', [\App\Http\Controllers\Mail\MailToneSettingsController::class, 'update'])->name('admin.mail.tone.update');
        Route::get('admin/mail/inbox/{item}/anhaenge-verteilen', [\App\Http\Controllers\Communication\MailAttachmentDistributionController::class, 'itemDialog'])->name('admin.mail.inbox.distribute.dialog');
        Route::post('admin/mail/inbox/{item}/anhaenge-verteilen', [\App\Http\Controllers\Communication\MailAttachmentDistributionController::class, 'itemDistribute'])->name('admin.mail.inbox.distribute');

        // ── Telefonie / CTI (Admin, Feature 056) ────────────────────────────────
        Route::get('admin/cti', [\App\Http\Controllers\Admin\CtiAdminController::class, 'index'])->name('admin.cti.index');
        Route::post('admin/cti/dial-settings', [\App\Http\Controllers\Admin\CtiAdminController::class, 'dialSettings'])->name('admin.cti.dial-settings');
        Route::post('admin/cti/connection', [\App\Http\Controllers\Admin\CtiAdminController::class, 'store'])->name('admin.cti.connection.store');
        // Click-to-Dial (W4.5): startet den Anruf ueber die Anlage der Organisation.
        Route::post('telefonie/waehlen', \App\Http\Controllers\Cti\CtiDialController::class)->middleware('throttle:30,1')->name('cti.dial');
        Route::post('admin/cti/disconnect', [\App\Http\Controllers\Admin\CtiAdminController::class, 'disconnect'])->name('admin.cti.disconnect');

        // ── Versand-/Carrier-Anbindungen (Admin, Feature 059, module.versand) ────
        Route::get('admin/versand', [\App\Http\Controllers\Admin\ShipmentAdminController::class, 'index'])->name('admin.shipments.connections.index');
        Route::post('admin/versand/connection', [\App\Http\Controllers\Admin\ShipmentAdminController::class, 'store'])->name('admin.shipments.connections.store');
        Route::post('admin/versand/disconnect', [\App\Http\Controllers\Admin\ShipmentAdminController::class, 'disconnect'])->name('admin.shipments.connections.disconnect');

        // ── Team-Messenger-Kanäle (Admin, Feature 056) ──────────────────────────
        Route::get('admin/chat', [\App\Http\Controllers\Admin\ChatAdminController::class, 'index'])->name('admin.chat.index');
        Route::post('admin/chat/connection', [\App\Http\Controllers\Admin\ChatAdminController::class, 'store'])->name('admin.chat.connection.store');
        Route::post('admin/chat/test', [\App\Http\Controllers\Admin\ChatAdminController::class, 'test'])->name('admin.chat.test');
        Route::post('admin/chat/disconnect', [\App\Http\Controllers\Admin\ChatAdminController::class, 'disconnect'])->name('admin.chat.disconnect');

        // ── Hardware-Stempelterminals (Admin, Feature 061) ──────────────────────
        Route::get('admin/terminals', [\App\Http\Controllers\Admin\TerminalAdminController::class, 'index'])->name('admin.terminals.index');
        Route::post('admin/terminals', [\App\Http\Controllers\Admin\TerminalAdminController::class, 'storeTerminal'])->name('admin.terminals.store');
        Route::get('admin/terminals/create', [\App\Http\Controllers\Admin\TerminalAdminController::class, 'createTerminal'])->name('admin.terminals.create');
        Route::get('admin/terminals/badges/create', [\App\Http\Controllers\Admin\TerminalAdminController::class, 'createBadge'])->name('admin.terminals.badges.create');
        Route::post('admin/terminals/disconnect', [\App\Http\Controllers\Admin\TerminalAdminController::class, 'disconnectTerminal'])->name('admin.terminals.disconnect');
        Route::post('admin/terminals/rotate', [\App\Http\Controllers\Admin\TerminalAdminController::class, 'rotateTerminal'])->name('admin.terminals.rotate');
        Route::post('admin/terminals/toggle-status', [\App\Http\Controllers\Admin\TerminalAdminController::class, 'toggleStatus'])->name('admin.terminals.toggle-status');
        Route::post('admin/terminals/badges', [\App\Http\Controllers\Admin\TerminalAdminController::class, 'storeBadge'])->name('admin.terminals.badges.store');
        Route::post('admin/terminals/badges/revoke', [\App\Http\Controllers\Admin\TerminalAdminController::class, 'revokeBadge'])->name('admin.terminals.badges.revoke');
        // Terminal-PIN statt Ausweis (MVP-803).
        Route::get('admin/terminals/pins/create', [\App\Http\Controllers\Admin\TerminalAdminController::class, 'createPin'])->name('admin.terminals.pins.create');
        Route::post('admin/terminals/pins', [\App\Http\Controllers\Admin\TerminalAdminController::class, 'storePin'])->name('admin.terminals.pins.store');
        Route::post('admin/terminals/pins/unlock', [\App\Http\Controllers\Admin\TerminalAdminController::class, 'unlockPin'])->name('admin.terminals.pins.unlock');
        Route::post('admin/terminals/pins/remove', [\App\Http\Controllers\Admin\TerminalAdminController::class, 'removePin'])->name('admin.terminals.pins.remove');
        // Check-in-Punkte für QR-Code/NFC-Aufkleber (MVP-800).
        Route::get('admin/terminals/checkpoints/create', [\App\Http\Controllers\Admin\TerminalAdminController::class, 'createCheckpoint'])->name('admin.terminals.checkpoints.create');
        Route::post('admin/terminals/checkpoints', [\App\Http\Controllers\Admin\TerminalAdminController::class, 'storeCheckpoint'])->name('admin.terminals.checkpoints.store');
        Route::post('admin/terminals/checkpoints/toggle', [\App\Http\Controllers\Admin\TerminalAdminController::class, 'toggleCheckpoint'])->name('admin.terminals.checkpoints.toggle');
        Route::get('admin/terminals/checkpoints/{checkpoint}/qr', [\App\Http\Controllers\Admin\TerminalAdminController::class, 'checkpointQr'])->name('admin.terminals.checkpoints.qr');

        // ── Freie Mandanten-Dimensionen (Feature 103, MVP-514 P2) ───────────────
        // ── Gespeicherte Report-Ansichten (MVP-529) ─────────────────────────────
        Route::get('auswertungen/ansichten', [\App\Http\Controllers\Reporting\SavedReportViewController::class, 'index'])->name('report-views.index');
        Route::post('auswertungen/ansichten', [\App\Http\Controllers\Reporting\SavedReportViewController::class, 'store'])->name('report-views.store');
        Route::post('auswertungen/ansichten/{view}/teilen', [\App\Http\Controllers\Reporting\SavedReportViewController::class, 'toggleShare'])->name('report-views.toggle-share');
        Route::delete('auswertungen/ansichten/{view}', [\App\Http\Controllers\Reporting\SavedReportViewController::class, 'destroy'])->name('report-views.destroy');

        // ── Änderungsverlauf/Versionsvergleich (MVP-528) ────────────────────────
        Route::get('admin/aenderungsverlauf', [\App\Http\Controllers\Admin\AuditDiffController::class, 'index'])->name('admin.audit-diff.index');

        // ── Zeitkonten (MVP-526) ────────────────────────────────────────────────
        Route::get('zeitkonten', [\App\Http\Controllers\Time\TimeAccountController::class, 'index'])->name('time-accounts.index');
        Route::get('admin/zeitkonten', [\App\Http\Controllers\Admin\TimeAccountAdminController::class, 'index'])->name('admin.time-accounts.index');
        Route::get('admin/zeitkonten/neu', [\App\Http\Controllers\Admin\TimeAccountAdminController::class, 'create'])->name('admin.time-accounts.create');
        Route::post('admin/zeitkonten', [\App\Http\Controllers\Admin\TimeAccountAdminController::class, 'store'])->name('admin.time-accounts.store');
        Route::post('admin/zeitkonten/lauf', [\App\Http\Controllers\Admin\TimeAccountAdminController::class, 'post'])->name('admin.time-accounts.post');
        Route::post('admin/zeitkonten/{account}/umschalten', [\App\Http\Controllers\Admin\TimeAccountAdminController::class, 'toggle'])->name('admin.time-accounts.toggle');
        Route::post('admin/zeitkonten/{account}/regeln', [\App\Http\Controllers\Admin\TimeAccountAdminController::class, 'storeRule'])->name('admin.time-accounts.rules.store');
        Route::delete('admin/zeitkonten/{account}/regeln/{rule}', [\App\Http\Controllers\Admin\TimeAccountAdminController::class, 'destroyRule'])->name('admin.time-accounts.rules.destroy');
        Route::post('admin/zeitkonten/{account}/buchung', [\App\Http\Controllers\Admin\TimeAccountAdminController::class, 'manualEntry'])->name('admin.time-accounts.manual');
        Route::get('reports/time-accounts', [\App\Http\Controllers\Reporting\TimeAccountsReportController::class, 'index'])->name('reports.time-accounts');
        Route::get('reports/zeitkonten-periodenvergleich', [\App\Http\Controllers\Reporting\TimeAccountComparisonReportController::class, 'index'])->name('reports.time-account-comparison');

        // ── Rollpläne (MVP-522) ─────────────────────────────────────────────────
        Route::get('admin/rollplaene', [\App\Http\Controllers\Admin\ShiftRotationController::class, 'index'])->name('admin.shift-rotations.index');
        Route::get('admin/rollplaene/neu', [\App\Http\Controllers\Admin\ShiftRotationController::class, 'create'])->name('admin.shift-rotations.create');
        Route::post('admin/rollplaene', [\App\Http\Controllers\Admin\ShiftRotationController::class, 'store'])->name('admin.shift-rotations.store');
        Route::put('admin/rollplaene/{rotation}/raster', [\App\Http\Controllers\Admin\ShiftRotationController::class, 'updateEntries'])->name('admin.shift-rotations.entries');
        Route::post('admin/rollplaene/{rotation}/umschalten', [\App\Http\Controllers\Admin\ShiftRotationController::class, 'toggle'])->name('admin.shift-rotations.toggle');
        Route::post('admin/rollplaene/{rotation}/zuweisungen', [\App\Http\Controllers\Admin\ShiftRotationController::class, 'storeAssignment'])->name('admin.shift-rotations.assignments.store');
        Route::delete('admin/rollplaene/zuweisungen/{assignment}', [\App\Http\Controllers\Admin\ShiftRotationController::class, 'destroyAssignment'])->name('admin.shift-rotations.assignments.destroy');
        Route::post('admin/rollplaene/fortschreiben', [\App\Http\Controllers\Admin\ShiftRotationController::class, 'roll'])->name('admin.shift-rotations.roll');

        Route::get('admin/time-dimensions', [\App\Http\Controllers\Admin\TimeDimensionAdminController::class, 'index'])->name('admin.time-dimensions.index');
        Route::post('admin/time-dimensions/types', [\App\Http\Controllers\Admin\TimeDimensionAdminController::class, 'storeType'])->name('admin.time-dimensions.types.store');
        Route::post('admin/time-dimensions/types/{type}/toggle', [\App\Http\Controllers\Admin\TimeDimensionAdminController::class, 'toggleType'])->name('admin.time-dimensions.types.toggle');
        Route::post('admin/time-dimensions/types/{type}/values', [\App\Http\Controllers\Admin\TimeDimensionAdminController::class, 'storeValue'])->name('admin.time-dimensions.values.store');
        Route::delete('admin/time-dimensions/values/{value}', [\App\Http\Controllers\Admin\TimeDimensionAdminController::class, 'destroyValue'])->name('admin.time-dimensions.values.destroy');

        // ── Plugin-Fehler-Inbox (Admin) ─────────────────────────────────────────
        Route::middleware('can:manage-plugins')->group(function (): void {
            Route::get('admin/plugin-errors', [AdminPluginErrorController::class, 'index'])->name('admin.plugin-errors.index');
            Route::post('admin/plugin-errors/bulk-acknowledge', [AdminPluginErrorController::class, 'bulkAcknowledge'])->name('admin.plugin-errors.bulk-acknowledge');
            Route::get('admin/plugin-errors/{pluginError}', [AdminPluginErrorController::class, 'show'])->name('admin.plugin-errors.show');
            Route::post('admin/plugin-errors/{pluginError}/acknowledge', [AdminPluginErrorController::class, 'acknowledge'])->name('admin.plugin-errors.acknowledge');
            Route::post('admin/plugin-errors/{pluginError}/reopen', [AdminPluginErrorController::class, 'reopen'])->name('admin.plugin-errors.reopen');
        });

        // ── Rechnungs-Mail-Templates (Admin) ─────────────────────────────────────
        Route::resource('admin/invoice-mail-templates', InvoiceMailTemplateController::class)
            ->except(['show'])
            ->names('admin.invoice-mail-templates')
            ->parameters(['admin/invoice-mail-templates' => 'invoiceMailTemplate']);

        // Projekt-Abgleich (Dubletten-Bereinigung) — VOR der Resource-Route, damit
        // "projects/duplicates" nicht als projects/{project} interpretiert wird.
        Route::get('projects/duplicates', [ProjectMergeController::class, 'index'])->name('projects.duplicates.index');
        Route::get('projects/duplicates/compare', [ProjectMergeController::class, 'compare'])->name('projects.duplicates.compare');
        Route::post('projects/duplicates/merge', [ProjectMergeController::class, 'merge'])->name('projects.duplicates.merge');
        Route::post('projects/duplicates/bulk-merge', [ProjectMergeController::class, 'bulkMerge'])->name('projects.duplicates.bulk-merge');
        Route::post('projects/duplicates/dismiss', [ProjectMergeController::class, 'dismiss'])->name('projects.duplicates.dismiss');
        // Zeitenübersicht über alle Projekte (MVP-1073) — ebenfalls vor der Resource-Route.
        Route::get('projects/times', \App\Http\Controllers\Project\ProjectTimeOverviewController::class)->name('projects.times');
        Route::get('projects/times/reassign', [TimeEntryController::class, 'overviewReassignDialog'])->name('projects.times.reassign-dialog');
        Route::post('projects/times/reassign', [TimeEntryController::class, 'overviewReassign'])->name('projects.times.reassign');
        Route::resource('projects', ProjectController::class);
        Route::get('projects/{project}/planning', [ProjectController::class, 'planning'])->name('projects.planning');
        Route::resource('projects.milestones', MilestoneController::class)->except(['index', 'show']);
        Route::resource('projects.tasks', TaskController::class)->except(['index', 'show']);
        Route::get('teams/{team}/workload', [TeamController::class, 'workload'])->name('teams.workload');
        Route::patch('projects/{project}/tasks/{task}/schedule', [TaskController::class, 'schedule'])->name('projects.tasks.schedule');

        // Globale Aufgaben (Activities ohne Projekt)
        Route::get('tasks/global', [\App\Http\Controllers\Project\GlobalTaskController::class, 'index'])->name('tasks.global.index');
        Route::get('tasks/global/create', [\App\Http\Controllers\Project\GlobalTaskController::class, 'create'])->name('tasks.global.create');
        Route::post('tasks/global', [\App\Http\Controllers\Project\GlobalTaskController::class, 'store'])->name('tasks.global.store');
        Route::get('tasks/global/{task}/edit', [\App\Http\Controllers\Project\GlobalTaskController::class, 'edit'])->name('tasks.global.edit');
        Route::put('tasks/global/{task}', [\App\Http\Controllers\Project\GlobalTaskController::class, 'update'])->name('tasks.global.update');
        Route::delete('tasks/global/{task}', [\App\Http\Controllers\Project\GlobalTaskController::class, 'destroy'])->name('tasks.global.destroy');

        // ── Belegfluss (Feature 105, MVP-543/546) ─────────────────────
        // Eine Liste über Angebote, Rechnungen, Belege, Eingangsrechnungen und
        // Auslagen; die früheren drei Seiten sind Filterzustände davon.
        Route::get('finanzen/belege', [\App\Http\Controllers\Billing\DocumentFeedController::class, 'index'])->name('billing.feed');
        // MVP-1057: Belegkette — abzurechnen und nachzufassen.
        Route::get('finanzen/belegkette', [\App\Http\Controllers\Billing\DocumentChainController::class, 'index'])->name('billing.chain');

        // ── Rechnungen / Invoicing ────────────────────────────────────
        // MVP-549: Bestandsroute → Feed mit vorgesetztem Tab.
        Route::get('invoices', [\App\Http\Controllers\Billing\DocumentFeedController::class, 'fromInvoices'])->name('invoices.index');
        Route::get('invoices/create', [InvoiceController::class, 'create'])->name('invoices.create');
        // Gutschriftsverfahren (MVP-1280) — feste Pfade vor invoices/{invoice}.
        Route::prefix('invoices/gutschriftsverfahren')->name('invoices.self-billing.')->controller(\App\Http\Controllers\Invoicing\SelfBillingCreditController::class)->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::get('neu', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('{selfBillingCredit}', 'show')->name('show');
            Route::get('{selfBillingCredit}/positionen/neu', 'createLine')->name('lines.create');
            Route::post('{selfBillingCredit}/positionen', 'storeLine')->name('lines.store');
            Route::delete('{selfBillingCredit}/positionen/{line}', 'destroyLine')->name('lines.destroy');
            Route::post('{selfBillingCredit}/ausstellen', 'issue')->name('issue');
            Route::get('{selfBillingCredit}/stornieren', 'cancelDialog')->name('cancel-dialog');
            Route::post('{selfBillingCredit}/stornieren', 'cancel')->name('cancel');
            Route::get('{selfBillingCredit}/pdf', 'pdf')->name('pdf');
            Route::get('{selfBillingCredit}/xml', 'xml')->name('xml');
        });
        // Rechnungsnachfragen aus E-Mails (Feature 166, MVP-1202) — feste Pfade vor invoices/{invoice}.
        Route::get('invoices/nachfragen', [\App\Http\Controllers\Invoicing\InvoiceInquiryController::class, 'index'])->name('invoices.inquiries.index');
        Route::post('invoices/nachfragen/{inquiry}/beantwortet', [\App\Http\Controllers\Invoicing\InvoiceInquiryController::class, 'answer'])->name('invoices.inquiries.answer');
        Route::post('invoices/nachfragen/{inquiry}/wieder-oeffnen', [\App\Http\Controllers\Invoicing\InvoiceInquiryController::class, 'reopen'])->name('invoices.inquiries.reopen');
        Route::get('invoices/datei-import', [\App\Http\Controllers\Invoicing\InvoicePdfImportController::class, 'create'])->name('invoices.pdf-import.create');
        Route::post('invoices/datei-import', [\App\Http\Controllers\Invoicing\InvoicePdfImportController::class, 'store'])->name('invoices.pdf-import.store');
        // Vorschau (MVP-462): POST + Literal-Segment VOR invoices/{invoice},
        // damit das Sqid-Binding nicht greift (Muster admin/ai/vorschau).
        Route::post('invoices/vorschau', [InvoiceController::class, 'preview'])->name('invoices.preview');
        Route::post('invoices', [InvoiceController::class, 'store'])->name('invoices.store');
        Route::get('invoices/{invoice}', [InvoiceController::class, 'show'])->name('invoices.show');
        Route::delete('invoices/{invoice}', [InvoiceController::class, 'destroy'])->name('invoices.destroy');
        Route::post('invoices/{invoice}/issue', [InvoiceController::class, 'issue'])->name('invoices.issue');
        Route::post('invoices/{invoice}/approve', [InvoiceController::class, 'approve'])->name('invoices.approve');
        // Kontakt-Push in die Buchhaltung (Feature 122, MVP-611).
        Route::post('kunden/{customer}/buchhaltung/push', [\App\Http\Controllers\Finance\AccountingContactController::class, 'push'])
            ->name('accounting.contacts.push');
        Route::post('lieferanten/{supplier}/buchhaltung/push', [\App\Http\Controllers\Finance\AccountingContactController::class, 'pushSupplier'])
            ->name('accounting.suppliers.push');

        // Kundenrundschreiben (Feature 119, MVP-608).
        Route::prefix('rundschreiben')->name('circulars.')->group(function (): void {
            Route::get('/', [\App\Http\Controllers\Communication\CustomerCircularController::class, 'index'])->name('index');
            Route::get('neu', [\App\Http\Controllers\Communication\CustomerCircularController::class, 'form'])->name('create');
            Route::post('/', [\App\Http\Controllers\Communication\CustomerCircularController::class, 'store'])->name('store');
            // Phase 206: benannte Verteiler (Feature 119, MVP-2068) — feste Segmente vor {circular}.
            Route::get('verteiler/neu', [\App\Http\Controllers\Communication\CircularListController::class, 'create'])->name('lists.create');
            Route::post('verteiler', [\App\Http\Controllers\Communication\CircularListController::class, 'store'])->name('lists.store');
            Route::get('verteiler/{circularList}/bearbeiten', [\App\Http\Controllers\Communication\CircularListController::class, 'edit'])->name('lists.edit');
            Route::patch('verteiler/{circularList}', [\App\Http\Controllers\Communication\CircularListController::class, 'update'])->name('lists.update');
            Route::delete('verteiler/{circularList}', [\App\Http\Controllers\Communication\CircularListController::class, 'destroy'])->name('lists.destroy');
            Route::get('{circular}', [\App\Http\Controllers\Communication\CustomerCircularController::class, 'show'])->name('show');
            Route::post('{circular}/freigeben', [\App\Http\Controllers\Communication\CustomerCircularController::class, 'approve'])->name('approve');
            Route::post('{circular}/versenden', [\App\Http\Controllers\Communication\CustomerCircularController::class, 'send'])->name('send');
            Route::post('{circular}/als-vorlage', [\App\Http\Controllers\Communication\CustomerCircularController::class, 'saveTemplate'])->name('save-template');
        });

        // Anlagen-Stückliste (Feature 118, MVP-607).
        Route::get('assets/{asset}/stueckliste', [\App\Http\Controllers\Asset\AssetComponentController::class, 'index'])->name('assets.components.index');
        Route::get('assets/{asset}/stueckliste/neu', [\App\Http\Controllers\Asset\AssetComponentController::class, 'form'])->name('assets.components.create');
        Route::post('assets/{asset}/stueckliste', [\App\Http\Controllers\Asset\AssetComponentController::class, 'store'])->name('assets.components.store');
        Route::post('assets/{asset}/stueckliste/material/{materialUsage}', [\App\Http\Controllers\Asset\AssetComponentController::class, 'adopt'])->name('assets.components.adopt');
        Route::get('assets/{asset}/stueckliste/{component}/ersetzen', [\App\Http\Controllers\Asset\AssetComponentController::class, 'form'])->name('assets.components.replace-form');
        Route::post('assets/{asset}/stueckliste/{component}/ersetzen', [\App\Http\Controllers\Asset\AssetComponentController::class, 'replace'])->name('assets.components.replace');
        Route::post('assets/{asset}/stueckliste/{component}/ausbauen', [\App\Http\Controllers\Asset\AssetComponentController::class, 'remove'])->name('assets.components.remove');

        // Pflichtnachweise von Subunternehmern (Feature 117, MVP-606).
        Route::get('lieferanten/nachweise', [\App\Http\Controllers\Supplier\SupplierCredentialController::class, 'index'])->name('suppliers.credentials.index');
        // Eigene Nachweistypen der Organisation (MVP-1586).
        Route::get('lieferanten/nachweisarten', [\App\Http\Controllers\Supplier\SupplierCredentialTypeController::class, 'index'])->name('suppliers.credential-types.index');
        Route::get('lieferanten/nachweisarten/neu', [\App\Http\Controllers\Supplier\SupplierCredentialTypeController::class, 'create'])->name('suppliers.credential-types.create');
        Route::post('lieferanten/nachweisarten', [\App\Http\Controllers\Supplier\SupplierCredentialTypeController::class, 'store'])->name('suppliers.credential-types.store');
        Route::get('lieferanten/nachweisarten/{credentialType}/bearbeiten', [\App\Http\Controllers\Supplier\SupplierCredentialTypeController::class, 'edit'])->name('suppliers.credential-types.edit');
        Route::put('lieferanten/nachweisarten/{credentialType}', [\App\Http\Controllers\Supplier\SupplierCredentialTypeController::class, 'update'])->name('suppliers.credential-types.update');
        Route::get('lieferanten/{supplier}/nachweise/neu', [\App\Http\Controllers\Supplier\SupplierCredentialController::class, 'form'])->name('suppliers.credentials.create');
        Route::post('lieferanten/{supplier}/nachweise', [\App\Http\Controllers\Supplier\SupplierCredentialController::class, 'store'])->name('suppliers.credentials.store');
        Route::delete('lieferanten/{supplier}/nachweise/{credential}', [\App\Http\Controllers\Supplier\SupplierCredentialController::class, 'destroy'])->name('suppliers.credentials.destroy');

        // Zählerstands-Faktura (Feature 116, MVP-605).
        Route::prefix('zaehlerabrechnung')->name('metering.')->group(function (): void {
            Route::get('/', [\App\Http\Controllers\Metering\MeterBillingController::class, 'index'])->name('index');
            Route::get('neu', [\App\Http\Controllers\Metering\MeterBillingController::class, 'form'])->name('create');
            Route::post('/', [\App\Http\Controllers\Metering\MeterBillingController::class, 'store'])->name('store');
            Route::get('{agreement}/bearbeiten', [\App\Http\Controllers\Metering\MeterBillingController::class, 'form'])->name('edit');
            Route::put('{agreement}', [\App\Http\Controllers\Metering\MeterBillingController::class, 'update'])->name('update');
            Route::post('{agreement}/abrechnen', [\App\Http\Controllers\Metering\MeterBillingController::class, 'run'])->name('run');
        });

        // VOB/B-Schreiben (Feature 062, MVP-728): Behinderungsanzeige (§ 6)
        // und Bedenkenanmeldung (§ 4 Abs. 3). Modul-Gate: module.bau
        // (construction-notices.* in Modul-Manifeste); Autorisierung über
        // die Projektrechte wie bei den Gewährleistungsfristen.
        Route::prefix('vobb-schreiben')->name('construction-notices.')->group(function (): void {
            Route::get('/', [\App\Http\Controllers\Construction\ConstructionNoticeController::class, 'index'])->name('index');
            Route::get('neu', [\App\Http\Controllers\Construction\ConstructionNoticeController::class, 'form'])->name('create');
            Route::post('/', [\App\Http\Controllers\Construction\ConstructionNoticeController::class, 'store'])->name('store');
            Route::get('{notice}', [\App\Http\Controllers\Construction\ConstructionNoticeController::class, 'show'])->name('show');
            Route::get('{notice}/bearbeiten', [\App\Http\Controllers\Construction\ConstructionNoticeController::class, 'form'])->name('edit');
            Route::put('{notice}', [\App\Http\Controllers\Construction\ConstructionNoticeController::class, 'update'])->name('update');
            Route::get('{notice}/pdf', [\App\Http\Controllers\Construction\ConstructionNoticeController::class, 'pdf'])->name('pdf');
            Route::get('{notice}/mail', [\App\Http\Controllers\Document\DocumentMailController::class, 'constructionNoticeForm'])->name('mail.form');
            Route::post('{notice}/mail', [\App\Http\Controllers\Document\DocumentMailController::class, 'constructionNoticeSend'])->name('mail');
            Route::post('{notice}/zustellung', [\App\Http\Controllers\Construction\ConstructionNoticeController::class, 'recordDelivery'])->name('delivery');
            Route::post('{notice}/eingang', [\App\Http\Controllers\Construction\ConstructionNoticeController::class, 'acknowledge'])->name('acknowledge');
            Route::delete('{notice}', [\App\Http\Controllers\Construction\ConstructionNoticeController::class, 'destroy'])->name('destroy');
        });

        // Gewährleistungsfristen (Feature 115, MVP-604).
        Route::prefix('gewaehrleistung')->name('warranties.')->group(function (): void {
            Route::get('/', [\App\Http\Controllers\Warranty\WarrantyPeriodController::class, 'index'])->name('index');
            Route::get('neu', [\App\Http\Controllers\Warranty\WarrantyPeriodController::class, 'form'])->name('create');
            Route::post('/', [\App\Http\Controllers\Warranty\WarrantyPeriodController::class, 'store'])->name('store');
            Route::get('{warranty}/bearbeiten', [\App\Http\Controllers\Warranty\WarrantyPeriodController::class, 'form'])->name('edit');
            Route::put('{warranty}', [\App\Http\Controllers\Warranty\WarrantyPeriodController::class, 'update'])->name('update');
            Route::get('{warranty}/ruege', [\App\Http\Controllers\Warranty\WarrantyPeriodController::class, 'claimForm'])->name('claim.form');
            Route::post('{warranty}/ruege', [\App\Http\Controllers\Warranty\WarrantyPeriodController::class, 'claim'])->name('claim');
            Route::post('{warranty}/abschliessen', [\App\Http\Controllers\Warranty\WarrantyPeriodController::class, 'close'])->name('close');
        });

        // Bürgschaftsregister (Feature 114, MVP-603).
        Route::prefix('buergschaften')->name('guarantees.')->group(function (): void {
            Route::get('/', [\App\Http\Controllers\Guarantee\GuaranteeController::class, 'index'])->name('index');
            Route::get('neu', [\App\Http\Controllers\Guarantee\GuaranteeController::class, 'form'])->name('create');
            Route::post('/', [\App\Http\Controllers\Guarantee\GuaranteeController::class, 'store'])->name('store');
            Route::get('{guarantee}/bearbeiten', [\App\Http\Controllers\Guarantee\GuaranteeController::class, 'form'])->name('edit');
            Route::put('{guarantee}', [\App\Http\Controllers\Guarantee\GuaranteeController::class, 'update'])->name('update');
            Route::post('{guarantee}/zurueckerhalten', [\App\Http\Controllers\Guarantee\GuaranteeController::class, 'returned'])->name('returned');
            Route::post('{guarantee}/gezogen', [\App\Http\Controllers\Guarantee\GuaranteeController::class, 'drawn'])->name('drawn');
            Route::post('{guarantee}/verfallen', [\App\Http\Controllers\Guarantee\GuaranteeController::class, 'expired'])->name('expired');
            Route::get('{guarantee}/einbehalt-abloesen', [\App\Http\Controllers\Guarantee\GuaranteeController::class, 'secureDialog'])->name('secure-dialog');
            Route::post('{guarantee}/einbehalt-abloesen', [\App\Http\Controllers\Guarantee\GuaranteeController::class, 'secure'])->name('secure');
        });

        // Sicherheitseinbehalte (Feature 113, MVP-602).
        Route::get('invoices/{invoice}/einbehalte/dialog', [\App\Http\Controllers\Invoicing\InvoiceRetentionController::class, 'dialog'])->name('invoices.retentions.dialog');
        Route::post('invoices/{invoice}/einbehalte', [\App\Http\Controllers\Invoicing\InvoiceRetentionController::class, 'store'])->name('invoices.retentions.store');
        Route::get('invoices/{invoice}/einbehalte/{retention}/freigeben', [\App\Http\Controllers\Invoicing\InvoiceRetentionController::class, 'releaseDialog'])->name('invoices.retentions.release.form');
        Route::post('invoices/{invoice}/einbehalte/{retention}/freigeben', [\App\Http\Controllers\Invoicing\InvoiceRetentionController::class, 'release'])->name('invoices.retentions.release');
        Route::get('invoices/{invoice}/dun', [InvoiceController::class, 'dunForm'])->name('invoices.dun.form');
        Route::post('invoices/{invoice}/dun', [InvoiceController::class, 'dun'])->name('invoices.dun');
        // Mahnsperre umschalten (Feature 127, MVP-691).
        Route::get('invoices/{invoice}/mahnsperre', [InvoiceController::class, 'dunningBlockForm'])->name('invoices.dunning-block.form');
        Route::post('invoices/{invoice}/mahnsperre', [InvoiceController::class, 'blockDunning'])->name('invoices.dunning-block');
        Route::post('invoices/{invoice}/mahnsperre/aufheben', [InvoiceController::class, 'unblockDunning'])->name('invoices.dunning-unblock');
        // Vollaudit 2026-07 (M27): § 14 Abs. 2 UStG — Widerspruch dokumentieren.
        Route::post('invoices/{invoice}/widerspruch', [InvoiceController::class, 'documentObjection'])->name('invoices.objection');
        Route::post('invoices/{invoice}/proforma-umwandeln', [InvoiceController::class, 'proformaConvert'])->name('invoices.proforma-convert');
        Route::post('invoices/{invoice}/final', [InvoiceController::class, 'makeFinal'])->name('invoices.final');
        Route::post('invoices/{invoice}/pay', [InvoiceController::class, 'pay'])->name('invoices.pay');
        Route::post('invoices/{invoice}/cancel', [InvoiceController::class, 'cancel'])->name('invoices.cancel');
        Route::post('invoices/{invoice}/credit-note', [InvoiceController::class, 'creditNote'])->name('invoices.credit-note');
        Route::get('invoices/{invoice}/send', [InvoiceController::class, 'sendForm'])->name('invoices.send.form');
        Route::post('invoices/{invoice}/send', [InvoiceController::class, 'send'])->name('invoices.send');
        // Peppol-Versand (Feature 066, MVP-734): eigener Zustellweg neben der
        // Mail — Empfaenger ist eine Teilnehmerkennung, Nachweis die Quittung.
        Route::post('invoices/{invoice}/peppol', [\App\Http\Controllers\Invoicing\InvoicePeppolController::class, 'send'])->name('invoices.peppol.send');
        Route::get('invoices/{invoice}/pdf', [InvoiceController::class, 'pdf'])->name('invoices.pdf');
        Route::get('invoices/{invoice}/einvoice', [InvoiceController::class, 'einvoiceDownload'])->name('invoices.einvoice');
        Route::get('invoices/{invoice}/gaeb', [InvoiceController::class, 'gaebDownload'])->name('invoices.gaeb');
        Route::get('invoices/{invoice}/einvoice-validierung', [\App\Http\Controllers\Invoicing\InvoiceController::class, 'einvoiceValidation'])->name('invoices.einvoice-validation');
        Route::get('invoices/{invoice}/zugferd', [InvoiceController::class, 'zugferdDownload'])->name('invoices.zugferd');
        Route::get('invoices/{invoice}/e-rechnungsoptionen', [\App\Http\Controllers\Invoicing\InvoicePdfImportController::class, 'edit'])->name('invoices.einvoice-options.edit');
        Route::patch('invoices/{invoice}/e-rechnungsoptionen', [\App\Http\Controllers\Invoicing\InvoicePdfImportController::class, 'update'])->name('invoices.einvoice-options.update');
        Route::get('invoices/{invoice}/originaldatei', [\App\Http\Controllers\Invoicing\InvoicePdfImportController::class, 'source'])->name('invoices.pdf-import.source');
        Route::get('invoices/{invoice}/originaldatei-vorschau', [\App\Http\Controllers\Invoicing\InvoicePdfImportController::class, 'sourcePreview'])->name('invoices.pdf-import.preview');
        Route::get('invoices/{invoice}/import-pruefung', [\App\Http\Controllers\Invoicing\InvoicePdfImportController::class, 'review'])->name('invoices.import-review');
        Route::post('invoices/{invoice}/import-pruefung', [\App\Http\Controllers\Invoicing\InvoicePdfImportController::class, 'confirmReview'])->name('invoices.import-review.confirm');
        Route::get('invoices/{invoice}/expenses', [\App\Http\Controllers\Travel\InvoiceExpenseController::class, 'form'])->name('invoices.expenses.form');
        Route::post('invoices/{invoice}/expenses', [\App\Http\Controllers\Travel\InvoiceExpenseController::class, 'attach'])->name('invoices.expenses.attach');
        // MVP-416: Rabatt-/Skonto-Konditionen am Entwurf
        Route::get('invoices/{invoice}/texte', [\App\Http\Controllers\Invoicing\DocumentTextController::class, 'invoiceForm'])->name('invoices.texts.form');
        Route::put('invoices/{invoice}/texte', [\App\Http\Controllers\Invoicing\DocumentTextController::class, 'invoiceUpdate'])->name('invoices.texts.update');
        Route::get('invoices/{invoice}/conditions', [InvoiceController::class, 'conditionsForm'])->name('invoices.conditions.form');
        Route::patch('invoices/{invoice}/conditions', [InvoiceController::class, 'updateConditions'])->name('invoices.conditions.update');

        // MVP-415: Abrechnungspläne für wiederkehrende Rechnungen (Scheduler erzeugt nur Entwürfe)
        Route::resource('invoice-schedules', InvoiceScheduleController::class)
            ->parameters(['invoice-schedules' => 'invoice_schedule']);
        Route::patch('invoice-schedules/{invoice_schedule}/status', [InvoiceScheduleController::class, 'setStatus'])->name('invoice-schedules.status');
        Route::get('invoice-schedules/{invoice_schedule}/items/create', [InvoiceScheduleController::class, 'itemForm'])->name('invoice-schedules.items.create');
        Route::post('invoice-schedules/{invoice_schedule}/items', [InvoiceScheduleController::class, 'addItem'])->name('invoice-schedules.items.store');
        Route::get('invoice-schedules/{invoice_schedule}/items/{item}/edit', [InvoiceScheduleController::class, 'itemForm'])->name('invoice-schedules.items.edit');
        Route::put('invoice-schedules/{invoice_schedule}/items/{item}', [InvoiceScheduleController::class, 'updateItem'])->name('invoice-schedules.items.update');
        Route::delete('invoice-schedules/{invoice_schedule}/items/{item}', [InvoiceScheduleController::class, 'removeItem'])->name('invoice-schedules.items.destroy');

        // MVP-414: Kassenbuch — append-only, Storno statt Löschen, Tagesabschluss
        Route::get('cash-registers', [CashRegisterController::class, 'index'])->name('cash-registers.index');
        Route::get('cash-registers/create', [CashRegisterController::class, 'create'])->name('cash-registers.create');
        Route::post('cash-registers', [CashRegisterController::class, 'store'])->name('cash-registers.store');
        Route::get('cash-registers/{cash_register}', [CashRegisterController::class, 'show'])->name('cash-registers.show');
        Route::get('cash-registers/{cash_register}/entries/create', [CashRegisterController::class, 'entryForm'])->name('cash-registers.entries.create');
        Route::post('cash-registers/{cash_register}/entries', [CashRegisterController::class, 'storeEntry'])->name('cash-registers.entries.store');
        Route::get('cash-registers/{cash_register}/entries/{entry}/reverse', [CashRegisterController::class, 'reverseForm'])->name('cash-registers.entries.reverse-form');
        Route::post('cash-registers/{cash_register}/entries/{entry}/reverse', [CashRegisterController::class, 'reverseEntry'])->name('cash-registers.entries.reverse');
        Route::get('cash-registers/{cash_register}/close', [CashRegisterController::class, 'closeForm'])->name('cash-registers.close-form');
        Route::post('cash-registers/{cash_register}/close', [CashRegisterController::class, 'closeDay'])->name('cash-registers.close');
        Route::get('invoices/{invoice}/items/create', [InvoiceController::class, 'itemForm'])->name('invoices.items.create');
        Route::post('invoices/{invoice}/items', [InvoiceController::class, 'addItem'])->name('invoices.items.store');
        Route::get('invoices/{invoice}/items/{item}/edit', [InvoiceController::class, 'itemForm'])->name('invoices.items.edit');
        Route::put('invoices/{invoice}/items/{item}', [InvoiceController::class, 'updateItem'])->name('invoices.items.update');
        Route::delete('invoices/{invoice}/items/{item}', [InvoiceController::class, 'removeItem'])->name('invoices.items.destroy');
        // Feature 160 (MVP-858): Fertigungsauslieferungen in den Entwurf übernehmen.
        Route::get('invoices/{invoice}/auslieferungen', [InvoiceController::class, 'deliveriesForm'])->name('invoices.deliveries.form');
        Route::post('invoices/{invoice}/auslieferungen', [InvoiceController::class, 'attachDeliveries'])->name('invoices.deliveries.attach');
        // Rechnungsbegründende Unterlagen der E-Rechnung (Feature 196, MVP-1485).
        Route::get('invoices/{invoice}/unterlagen/hochladen', [InvoiceSupportingDocumentController::class, 'uploadForm'])->name('invoices.supporting-documents.upload.form');
        Route::post('invoices/{invoice}/unterlagen/hochladen', [InvoiceSupportingDocumentController::class, 'upload'])->name('invoices.supporting-documents.upload');
        Route::get('invoices/{invoice}/unterlagen/link', [InvoiceSupportingDocumentController::class, 'linkForm'])->name('invoices.supporting-documents.link.form');
        Route::post('invoices/{invoice}/unterlagen/link', [InvoiceSupportingDocumentController::class, 'link'])->name('invoices.supporting-documents.link');
        Route::post('invoices/{invoice}/unterlagen/leistungsnachweis', [InvoiceSupportingDocumentController::class, 'generate'])->name('invoices.supporting-documents.generate');
        Route::post('invoices/{invoice}/unterlagen/{document}/verschieben', [InvoiceSupportingDocumentController::class, 'move'])->name('invoices.supporting-documents.move');
        Route::get('invoices/{invoice}/unterlagen/{document}/download', [InvoiceSupportingDocumentController::class, 'download'])->name('invoices.supporting-documents.download');
        Route::delete('invoices/{invoice}/unterlagen/{document}', [InvoiceSupportingDocumentController::class, 'destroy'])->name('invoices.supporting-documents.destroy');

        // ── Bekanntmachungs-Radar (Feature 108, MVP-629/630) ──
        // Eigener Pfad, nicht in der tenders-Gruppe: dort fängt `{opportunity}`
        // jedes erste Segment ab.
        Route::prefix('ausschreibungs-radar')->name('tender-radar.')->group(function (): void {
            Route::get('/', [\App\Http\Controllers\Tenders\TenderNoticeController::class, 'index'])->name('index');
            Route::get('profile', [\App\Http\Controllers\Tenders\TenderNoticeController::class, 'profiles'])->name('profiles');
            Route::get('profile/neu', [\App\Http\Controllers\Tenders\TenderNoticeController::class, 'createProfile'])->name('profiles.create');
            Route::post('profile', [\App\Http\Controllers\Tenders\TenderNoticeController::class, 'storeProfile'])->name('profiles.store');
            Route::get('profile/{profile}/bearbeiten', [\App\Http\Controllers\Tenders\TenderNoticeController::class, 'editProfile'])->name('profiles.edit');
            Route::put('profile/{profile}', [\App\Http\Controllers\Tenders\TenderNoticeController::class, 'updateProfile'])->name('profiles.update');
            Route::delete('profile/{profile}', [\App\Http\Controllers\Tenders\TenderNoticeController::class, 'destroyProfile'])->name('profiles.destroy');
            Route::post('{match}/ausblenden', [\App\Http\Controllers\Tenders\TenderNoticeController::class, 'mute'])->name('mute');
            Route::post('{match}/einblenden', [\App\Http\Controllers\Tenders\TenderNoticeController::class, 'restore'])->name('restore');
            Route::post('{match}/uebernehmen', [\App\Http\Controllers\Tenders\TenderNoticeController::class, 'convert'])->name('convert');
        });

        // ── Bewerbungen & Ausschreibungen (Feature 068, module.applications) ──
        Route::prefix('ausschreibungen')->name('tenders.')->group(function (): void {
            Route::get('/', [\App\Http\Controllers\Applications\TenderController::class, 'index'])->name('index');
            Route::get('neu', [\App\Http\Controllers\Applications\TenderController::class, 'create'])->name('create');
            Route::post('/', [\App\Http\Controllers\Applications\TenderController::class, 'store'])->name('store');
            Route::get('{opportunity}', [\App\Http\Controllers\Applications\TenderController::class, 'show'])->name('show');
            Route::get('{opportunity}/bearbeiten', [\App\Http\Controllers\Applications\TenderController::class, 'edit'])->name('edit');
            Route::put('{opportunity}', [\App\Http\Controllers\Applications\TenderController::class, 'update'])->name('update');
            Route::delete('{opportunity}', [\App\Http\Controllers\Applications\TenderController::class, 'destroy'])->name('destroy');
            Route::post('{opportunity}/status', [\App\Http\Controllers\Applications\TenderController::class, 'updateStatus'])->name('status');
            Route::post('{opportunity}/go', [\App\Http\Controllers\Applications\TenderController::class, 'decideGo'])->name('go');
            Route::get('{opportunity}/abgabe', [\App\Http\Controllers\Applications\TenderController::class, 'submitWizard'])->name('submit-wizard');
            Route::post('{opportunity}/einreichen', [\App\Http\Controllers\Applications\TenderController::class, 'submit'])->name('submit');
            // Submissionsergebnis (MVP-628): verlesene Angebote am Eröffnungstermin.
            Route::post('{opportunity}/submissionsergebnis', [\App\Http\Controllers\Applications\TenderController::class, 'addCompetitorBid'])->name('bids.store');
            Route::delete('{opportunity}/submissionsergebnis/{bid}', [\App\Http\Controllers\Applications\TenderController::class, 'removeCompetitorBid'])->name('bids.destroy');
            Route::post('{opportunity}/entscheiden', [\App\Http\Controllers\Applications\TenderController::class, 'decide'])->name('decide');
            Route::post('{opportunity}/ablegen', [\App\Http\Controllers\Applications\TenderController::class, 'archive'])->name('archive'); // MVP-1517
            Route::post('{opportunity}/ueberfuehren', [\App\Http\Controllers\Applications\TenderController::class, 'transfer'])->name('transfer');
            Route::post('{opportunity}/anforderungen', [\App\Http\Controllers\Applications\TenderController::class, 'addRequirement'])->name('requirements.store');
            Route::put('{opportunity}/anforderungen/{requirement}', [\App\Http\Controllers\Applications\TenderController::class, 'updateRequirement'])->name('requirements.update');
            Route::delete('{opportunity}/anforderungen/{requirement}', [\App\Http\Controllers\Applications\TenderController::class, 'removeRequirement'])->name('requirements.destroy');
            Route::post('{opportunity}/vertrag', [\App\Http\Controllers\Applications\ContractNegotiationController::class, 'storeForTender'])->name('negotiations.store');
        });
        Route::prefix('personal/stellen')->name('recruiting.requisitions.')->group(function (): void {
            Route::get('/', [\App\Http\Controllers\Applications\JobRequisitionController::class, 'index'])->name('index');
            Route::get('neu', [\App\Http\Controllers\Applications\JobRequisitionController::class, 'create'])->name('create');
            Route::post('/', [\App\Http\Controllers\Applications\JobRequisitionController::class, 'store'])->name('store');
            Route::get('{requisition}', [\App\Http\Controllers\Applications\JobRequisitionController::class, 'show'])->name('show');
            Route::get('{requisition}/bearbeiten', [\App\Http\Controllers\Applications\JobRequisitionController::class, 'edit'])->name('edit');
            Route::put('{requisition}', [\App\Http\Controllers\Applications\JobRequisitionController::class, 'update'])->name('update');
            Route::post('{requisition}/status', [\App\Http\Controllers\Applications\JobRequisitionController::class, 'updateStatus'])->name('status');
            Route::post('{requisition}/veroeffentlichungen', [\App\Http\Controllers\Applications\JobRequisitionController::class, 'addPosting'])->name('postings.store');
            Route::post('{requisition}/veroeffentlichungen/{posting}/schliessen', [\App\Http\Controllers\Applications\JobRequisitionController::class, 'closePosting'])->name('postings.close');
            // MVP-437: öffentlicher Karrierebereich — explizite Veröffentlichung/Pause.
            Route::get('{requisition}/karriere', [\App\Http\Controllers\Applications\JobRequisitionController::class, 'editCareer'])->name('career.edit');
            Route::post('{requisition}/karriere', [\App\Http\Controllers\Applications\JobRequisitionController::class, 'publishCareer'])->name('career.publish');
            Route::post('{requisition}/karriere/pausieren', [\App\Http\Controllers\Applications\JobRequisitionController::class, 'pauseCareer'])->name('career.pause');
            // Eignungsmatrix (MVP-924)
            Route::get('{requisition}/eignung', [\App\Http\Controllers\Applications\JobSuitabilityController::class, 'show'])->name('suitability');
            Route::post('{requisition}/eignung/soll', [\App\Http\Controllers\Applications\JobSuitabilityController::class, 'storeRequirement'])->name('suitability.requirements.store');
            Route::delete('{requisition}/eignung/soll/{requirement}', [\App\Http\Controllers\Applications\JobSuitabilityController::class, 'destroyRequirement'])->name('suitability.requirements.destroy');
        });
        Route::prefix('personal/bewerbungen')->name('recruiting.applications.')->group(function (): void {
            Route::get('/', [\App\Http\Controllers\Applications\JobApplicationController::class, 'index'])->name('index');
            Route::get('neu', [\App\Http\Controllers\Applications\JobApplicationController::class, 'create'])->name('create');
            Route::post('/', [\App\Http\Controllers\Applications\JobApplicationController::class, 'store'])->name('store');
            Route::get('{application}', [\App\Http\Controllers\Applications\JobApplicationController::class, 'show'])->name('show');
            Route::post('{application}/status', [\App\Http\Controllers\Applications\JobApplicationController::class, 'updateStatus'])->name('status');
            Route::post('{application}/gespraeche', [\App\Http\Controllers\Applications\JobApplicationController::class, 'addInterview'])->name('interviews.store');
            Route::post('{application}/gespraeche/{interview}/abschliessen', [\App\Http\Controllers\Applications\JobApplicationController::class, 'completeInterview'])->name('interviews.complete');
            Route::post('{application}/bewertungen', [\App\Http\Controllers\Applications\JobApplicationController::class, 'addReview'])->name('reviews.store');
            Route::post('{application}/kompetenzen', [\App\Http\Controllers\Applications\JobSuitabilityController::class, 'rate'])->name('ratings.store'); // MVP-924
            Route::post('{application}/terminangebot', [\App\Http\Controllers\Applications\InterviewOfferController::class, 'store'])->name('interview-offers.store'); // MVP-925
            Route::post('{application}/unterlagen', [\App\Http\Controllers\Applications\JobApplicationController::class, 'addDocument'])->name('documents.store');
            Route::post('{application}/entscheiden', [\App\Http\Controllers\Applications\JobApplicationController::class, 'decide'])->name('decide');
            Route::post('{application}/aufnehmen', [\App\Http\Controllers\Applications\JobApplicationController::class, 'readmit'])->name('readmit'); // Talentpool → Pipeline
            Route::get('{application}/unterlagen/{upload}', [\App\Http\Controllers\Applications\JobApplicationController::class, 'downloadUpload'])->name('uploads.download');
            Route::get('{application}/auskunft', [\App\Http\Controllers\Applications\JobApplicationController::class, 'export'])->name('export');
            Route::post('{application}/anonymisieren', [\App\Http\Controllers\Applications\JobApplicationController::class, 'anonymize'])->name('anonymize');
            Route::post('{application}/onboarding', [\App\Http\Controllers\Applications\JobApplicationController::class, 'createDraft'])->name('draft.store');
            Route::post('{application}/onboarding/{draft}/einladen', [\App\Http\Controllers\Applications\JobApplicationController::class, 'inviteDraft'])->name('draft.invite');
            Route::post('{application}/onboarding/{draft}/verwerfen', [\App\Http\Controllers\Applications\JobApplicationController::class, 'discardDraft'])->name('draft.discard'); // MVP-1517
            Route::post('{application}/vertrag', [\App\Http\Controllers\Applications\ContractNegotiationController::class, 'storeForApplication'])->name('negotiations.store');
        });
        Route::prefix('vertragsverhandlungen')->name('applications.negotiations.')->group(function (): void {
            Route::post('{negotiation}/versionen', [\App\Http\Controllers\Applications\ContractNegotiationController::class, 'addVersion'])->name('versions.store');
            Route::post('{negotiation}/review-punkte', [\App\Http\Controllers\Applications\ContractNegotiationController::class, 'addReviewItem'])->name('reviews.store');
            Route::post('{negotiation}/review-punkte/{item}/entscheiden', [\App\Http\Controllers\Applications\ContractNegotiationController::class, 'resolveReviewItem'])->name('reviews.resolve');
            Route::post('{negotiation}/freigeben', [\App\Http\Controllers\Applications\ContractNegotiationController::class, 'approve'])->name('approve');
            Route::post('{negotiation}/abschliessen', [\App\Http\Controllers\Applications\ContractNegotiationController::class, 'conclude'])->name('conclude');
        });
        Route::get('berichte/bewerbungen', [\App\Http\Controllers\Reporting\ApplicationsReportController::class, 'index'])->name('applications.report');
        // Vergabe-Cockpit (Feature 108, MVP-631): Fristensicht neben Pipeline
        // und Trefferquote — im Vergabegeschäft entscheiden Fristen.
        Route::get('berichte/vergabe', [\App\Http\Controllers\Reporting\TenderCockpitController::class, 'index'])->name('tenders.cockpit');

        // ── Reklamation/Gewährleistung/Rückläufer (Feature 072, module.claims) ──
        Route::prefix('reklamationen')->name('claims.')->group(function (): void {
            Route::get('/', [\App\Http\Controllers\Claims\ClaimCaseController::class, 'index'])->name('index');
            Route::get('neu', [\App\Http\Controllers\Claims\ClaimCaseController::class, 'create'])->name('create');
            Route::post('/', [\App\Http\Controllers\Claims\ClaimCaseController::class, 'store'])->name('store');
            Route::get('bericht', [\App\Http\Controllers\Claims\ClaimsReportController::class, 'index'])->name('reports.index');
            Route::post('bericht/snapshot', [\App\Http\Controllers\Claims\ClaimsReportController::class, 'snapshot'])->name('reports.snapshot');
            Route::get('{claim}', [\App\Http\Controllers\Claims\ClaimCaseController::class, 'show'])->name('show');
            Route::get('{claim}/bearbeiten', [\App\Http\Controllers\Claims\ClaimCaseController::class, 'edit'])->name('edit'); // MVP-1577
            Route::put('{claim}', [\App\Http\Controllers\Claims\ClaimCaseController::class, 'update'])->name('update');
            Route::post('{claim}/bewerten', [\App\Http\Controllers\Claims\ClaimCaseController::class, 'assess'])->name('assess');
            Route::post('{claim}/entscheiden', [\App\Http\Controllers\Claims\ClaimCaseController::class, 'decide'])->name('decide');
            Route::post('{claim}/status', [\App\Http\Controllers\Claims\ClaimCaseController::class, 'transition'])->name('transition');
            Route::post('{claim}/nachweise', [\App\Http\Controllers\Claims\ClaimCaseController::class, 'storeEvidence'])->name('evidence.store');
            Route::post('{claim}/ruecksendungen', [\App\Http\Controllers\Claims\ClaimRmaController::class, 'store'])->name('rma.store');
            Route::post('ruecksendungen/{rma}/wareneingang', [\App\Http\Controllers\Claims\ClaimRmaController::class, 'receive'])->name('rma.receive');
            Route::post('ruecksendungen/{rma}/pruefen', [\App\Http\Controllers\Claims\ClaimRmaController::class, 'inspect'])->name('rma.inspect');
            Route::post('ruecksendungen/{rma}/verwendung', [\App\Http\Controllers\Claims\ClaimRmaController::class, 'disposition'])->name('rma.disposition');
            Route::post('ruecksendungen/{rma}/retourenlabel', [\App\Http\Controllers\Claims\ClaimRmaController::class, 'returnLabel'])->name('rma.return-label'); // MVP-917
            Route::get('ruecksendungen/{rma}/retourenlabel/{shipment}', [\App\Http\Controllers\Claims\ClaimRmaController::class, 'downloadReturnLabel'])->name('rma.return-label.download');
            Route::post('{claim}/massnahmen', [\App\Http\Controllers\Claims\ClaimActionController::class, 'store'])->name('actions.store');
            Route::put('massnahmen/{action}', [\App\Http\Controllers\Claims\ClaimActionController::class, 'update'])->name('actions.update');
            Route::post('{claim}/folgen', [\App\Http\Controllers\Claims\ClaimFinancialController::class, 'store'])->name('financial.store');
            Route::post('folgen/{outcome}/freigeben', [\App\Http\Controllers\Claims\ClaimFinancialController::class, 'approve'])->name('financial.approve');
            Route::post('folgen/{outcome}/ablehnen', [\App\Http\Controllers\Claims\ClaimFinancialController::class, 'reject'])->name('financial.reject'); // MVP-1620
            Route::post('folgen/{outcome}/ausfuehren', [\App\Http\Controllers\Claims\ClaimFinancialController::class, 'execute'])->name('financial.execute');
            Route::post('folgen/{outcome}/belegnummer', [\App\Http\Controllers\Claims\ClaimFinancialController::class, 'reference'])->name('financial.reference');
            Route::post('{claim}/regress', [\App\Http\Controllers\Claims\ClaimRecourseController::class, 'store'])->name('recourses.store');
            Route::put('regress/{recourse}', [\App\Http\Controllers\Claims\ClaimRecourseController::class, 'update'])->name('recourses.update');
        });

        // ── Domainverwaltung / DomainReselling (Feature 083, module.domain) ──
        // Gating via Modul-Manifeste: admin.domain-provider.*/domains.*/domain-reseller.* → module.domain.
        Route::prefix('admin/domainreselling')->name('admin.domain-provider.')->group(function (): void {
            Route::get('/', [\App\Http\Controllers\Admin\Domain\DomainProviderConnectionController::class, 'index'])->name('index');
            Route::get('verbinden', [\App\Http\Controllers\Admin\Domain\DomainProviderConnectionController::class, 'create'])->name('create');
            Route::post('/', [\App\Http\Controllers\Admin\Domain\DomainProviderConnectionController::class, 'store'])->name('store');
            Route::post('{connection}/pruefen', [\App\Http\Controllers\Admin\Domain\DomainProviderConnectionController::class, 'test'])->name('test');
            Route::get('{connection}/zugangsdaten', [\App\Http\Controllers\Admin\Domain\DomainProviderConnectionController::class, 'credentials'])->name('credentials');
            Route::post('{connection}/zugangsdaten', [\App\Http\Controllers\Admin\Domain\DomainProviderConnectionController::class, 'rotate'])->name('rotate');
            Route::post('{connection}/abgleich', [\App\Http\Controllers\Admin\Domain\DomainProviderConnectionController::class, 'sync'])->name('sync');
            Route::post('{connection}/pilot', [\App\Http\Controllers\Admin\Domain\DomainProviderConnectionController::class, 'confirmPilot'])->name('pilot');
            Route::delete('{connection}', [\App\Http\Controllers\Admin\Domain\DomainProviderConnectionController::class, 'destroy'])->name('destroy');
        });

        // ── KI-Assistenz (Feature 025, MVP-400/401, module.ai) ──
        // Gating via Modul-Manifeste: admin.ai.* → module.ai.
        Route::prefix('admin/ki')->name('admin.ai.')->group(function (): void {
            Route::get('/', [\App\Http\Controllers\Admin\Ai\AiConnectionController::class, 'index'])->name('index');
            Route::get('verbinden', [\App\Http\Controllers\Admin\Ai\AiConnectionController::class, 'create'])->name('create');
            Route::post('/', [\App\Http\Controllers\Admin\Ai\AiConnectionController::class, 'store'])->name('store');
            // Statische Segmente VOR dem {connection}-Wildcard.
            // Verbrauchsbericht (Feature 025, Phase-36-Rest) — statisch VOR {connection}.
            Route::get('verbrauch', [\App\Http\Controllers\Admin\Ai\AiUsageReportController::class, 'index'])->name('usage');
            // Monatsbudget je Familie (Feature 025, MVP-399/1620) — statisch VOR {connection}.
            Route::get('budget', [\App\Http\Controllers\Admin\Ai\AiBudgetController::class, 'edit'])->name('budget.edit');
            Route::put('budget', [\App\Http\Controllers\Admin\Ai\AiBudgetController::class, 'update'])->name('budget.update');
            // Datenschutz: Freigabepflicht, Frist, Maskierung lokaler Verbindungen (MVP-1671/1672) — statisch VOR {connection}.
            Route::get('datenschutz', [\App\Http\Controllers\Admin\Ai\AiPrivacyController::class, 'edit'])->name('privacy.edit');
            Route::put('datenschutz', [\App\Http\Controllers\Admin\Ai\AiPrivacyController::class, 'update'])->name('privacy.update');
            Route::get('gedaechtnis', [\App\Http\Controllers\Admin\Ai\AiMemoryController::class, 'index'])->name('memory');
            // DSGVO-Export des Gedächtnisses (Vollaudit 2026-07, M9), optional ?kunde=<id>.
            Route::get('gedaechtnis/export', [\App\Http\Controllers\Admin\Ai\AiMemoryController::class, 'export'])->name('memory.export');
            Route::get('gedaechtnis/neu', [\App\Http\Controllers\Admin\Ai\AiMemoryController::class, 'create'])->name('memory.create');
            Route::post('gedaechtnis', [\App\Http\Controllers\Admin\Ai\AiMemoryController::class, 'store'])->name('memory.store');
            Route::post('gedaechtnis/{entry}/umschalten', [\App\Http\Controllers\Admin\Ai\AiMemoryController::class, 'toggle'])->name('memory.toggle');
            Route::delete('gedaechtnis/{entry}', [\App\Http\Controllers\Admin\Ai\AiMemoryController::class, 'destroy'])->name('memory.destroy');
            // Phase 206: Anweisungsbibliothek (Feature 025, MVP-2076) — statisch VOR {connection}.
            Route::get('anweisungen', [\App\Http\Controllers\Admin\Ai\AiInstructionController::class, 'index'])->name('instructions');
            Route::get('anweisungen/neu', [\App\Http\Controllers\Admin\Ai\AiInstructionController::class, 'create'])->name('instructions.create');
            Route::post('anweisungen', [\App\Http\Controllers\Admin\Ai\AiInstructionController::class, 'store'])->name('instructions.store');
            Route::post('anweisungen/fassungen/{aiInstructionVersion}/freigeben', [\App\Http\Controllers\Admin\Ai\AiInstructionController::class, 'approve'])->name('instructions.approve');
            Route::post('anweisungen/fassungen/{aiInstructionVersion}/verwerfen', [\App\Http\Controllers\Admin\Ai\AiInstructionController::class, 'discard'])->name('instructions.discard');
            Route::get('anweisungen/{aiInstruction}/bearbeiten', [\App\Http\Controllers\Admin\Ai\AiInstructionController::class, 'edit'])->name('instructions.edit');
            Route::get('anweisungen/{aiInstruction}/fassungen', [\App\Http\Controllers\Admin\Ai\AiInstructionController::class, 'versions'])->name('instructions.versions');
            Route::put('anweisungen/{aiInstruction}', [\App\Http\Controllers\Admin\Ai\AiInstructionController::class, 'update'])->name('instructions.update');
            Route::post('anweisungen/{aiInstruction}/zurueckziehen', [\App\Http\Controllers\Admin\Ai\AiInstructionController::class, 'withdraw'])->name('instructions.withdraw');
            Route::post('anweisungen/{aiInstruction}/standard', [\App\Http\Controllers\Admin\Ai\AiInstructionController::class, 'makeDefault'])->name('instructions.default');
            Route::get('capability/{capability}', [\App\Http\Controllers\Admin\Ai\AiCapabilityController::class, 'edit'])->name('capability.edit');
            Route::post('capability/{capability}', [\App\Http\Controllers\Admin\Ai\AiCapabilityController::class, 'update'])->name('capability.update');
            Route::get('vorschau/{capability}', [\App\Http\Controllers\Admin\Ai\AiCapabilityController::class, 'preview'])->name('capability.preview');
            // Stammdaten nachbessern (MVP-493): ohne diesen Weg ließ sich ein
            // fehlendes Modell nur durch Löschen+Neuanlegen beheben.
            Route::get('{connection}/bearbeiten', [\App\Http\Controllers\Admin\Ai\AiConnectionController::class, 'edit'])->name('edit');
            Route::patch('{connection}', [\App\Http\Controllers\Admin\Ai\AiConnectionController::class, 'update'])->name('update');
            Route::post('{connection}/pruefen', [\App\Http\Controllers\Admin\Ai\AiConnectionController::class, 'test'])->name('test');
            Route::post('{connection}/sperren', [\App\Http\Controllers\Admin\Ai\AiConnectionController::class, 'block'])->name('block');
            Route::post('{connection}/entsperren', [\App\Http\Controllers\Admin\Ai\AiConnectionController::class, 'unblock'])->name('unblock');
            // Datenschutzfreigabe je Verbindung (MVP-1672, ai.approve).
            Route::get('{connection}/freigabe', [\App\Http\Controllers\Admin\Ai\AiPrivacyController::class, 'approval'])->name('approval.edit');
            Route::post('{connection}/freigabe', [\App\Http\Controllers\Admin\Ai\AiPrivacyController::class, 'approve'])->name('approval.store');
            Route::delete('{connection}/freigabe', [\App\Http\Controllers\Admin\Ai\AiPrivacyController::class, 'revoke'])->name('approval.destroy');
            Route::delete('{connection}', [\App\Http\Controllers\Admin\Ai\AiConnectionController::class, 'destroy'])->name('destroy');
        });

        // ── Such-Synonyme (Feature 153, MVP-772; organization.update) ──
        Route::prefix('admin/suche/synonyme')->name('admin.search-synonyms.')->group(function (): void {
            Route::get('/', [\App\Http\Controllers\Admin\Search\SearchSynonymController::class, 'index'])->name('index');
            // Statische Segmente VOR dem {group}-Wildcard.
            Route::get('neu', [\App\Http\Controllers\Admin\Search\SearchSynonymController::class, 'create'])->name('create');
            Route::post('/', [\App\Http\Controllers\Admin\Search\SearchSynonymController::class, 'store'])->name('store');
            Route::post('vorlage', [\App\Http\Controllers\Admin\Search\SearchSynonymController::class, 'importPreset'])->name('preset');
            Route::get('{group}/bearbeiten', [\App\Http\Controllers\Admin\Search\SearchSynonymController::class, 'edit'])->name('edit');
            Route::patch('{group}', [\App\Http\Controllers\Admin\Search\SearchSynonymController::class, 'update'])->name('update');
            Route::post('{group}/umschalten', [\App\Http\Controllers\Admin\Search\SearchSynonymController::class, 'toggle'])->name('toggle');
            Route::delete('{group}', [\App\Http\Controllers\Admin\Search\SearchSynonymController::class, 'destroy'])->name('destroy');
        });

        // ── Phase 206: Ansprechpartner je Bereich und Geburtstage (Feature 217, customer.contactAreas.manage) ──
        Route::prefix('admin/ansprechpartner-bereiche')->name('admin.contact-areas.')->group(function (): void {
            Route::get('/', [\App\Http\Controllers\Contacts\ContactAreaController::class, 'index'])->name('index');
            // Statische Segmente VOR dem {contactArea}-Wildcard.
            Route::get('neu', [\App\Http\Controllers\Contacts\ContactAreaController::class, 'create'])->name('create');
            Route::post('/', [\App\Http\Controllers\Contacts\ContactAreaController::class, 'store'])->name('store');
            Route::post('geburtstage', [\App\Http\Controllers\Contacts\ContactAreaController::class, 'birthdays'])->name('birthdays');
            Route::get('{contactArea}/bearbeiten', [\App\Http\Controllers\Contacts\ContactAreaController::class, 'edit'])->name('edit');
            Route::patch('{contactArea}', [\App\Http\Controllers\Contacts\ContactAreaController::class, 'update'])->name('update');
            Route::post('{contactArea}/umschalten', [\App\Http\Controllers\Contacts\ContactAreaController::class, 'toggle'])->name('toggle');
        });

        // ── Textbausteine für Belege und Mails (Feature 186, Abrechnungsrecht wie die Mail-Vorlagen) ──
        Route::prefix('admin/textbausteine')->name('admin.text-blocks.')->group(function (): void {
            Route::get('/', [\App\Http\Controllers\Admin\Invoicing\TextBlockController::class, 'index'])->name('index');
            // Statische Segmente VOR dem {textBlock}-Wildcard.
            Route::get('neu', [\App\Http\Controllers\Admin\Invoicing\TextBlockController::class, 'create'])->name('create');
            Route::post('/', [\App\Http\Controllers\Admin\Invoicing\TextBlockController::class, 'store'])->name('store');
            Route::get('{textBlock}/bearbeiten', [\App\Http\Controllers\Admin\Invoicing\TextBlockController::class, 'edit'])->name('edit');
            Route::get('{textBlock}/vorschau', [\App\Http\Controllers\Admin\Invoicing\TextBlockController::class, 'preview'])->name('preview');
            Route::get('{textBlock}/vorschau.pdf', [\App\Http\Controllers\Admin\Invoicing\TextBlockController::class, 'previewPdf'])->middleware('throttle:30,1')->name('preview-pdf');
            Route::patch('{textBlock}', [\App\Http\Controllers\Admin\Invoicing\TextBlockController::class, 'update'])->name('update');
            Route::post('{textBlock}/umschalten', [\App\Http\Controllers\Admin\Invoicing\TextBlockController::class, 'toggle'])->name('toggle');
            Route::delete('{textBlock}', [\App\Http\Controllers\Admin\Invoicing\TextBlockController::class, 'destroy'])->name('destroy');
        });

        // ── Schreibfehler-Wörterbuch (Pflege, finance.config) ──
        Route::prefix('admin/woerterbuch')->name('admin.text-corrections.')->group(function (): void {
            Route::get('/', [\App\Http\Controllers\Admin\Invoicing\TextCorrectionController::class, 'index'])->name('index');
            // Statische Segmente VOR dem {correction}-Wildcard.
            Route::get('neu', [\App\Http\Controllers\Admin\Invoicing\TextCorrectionController::class, 'create'])->name('create');
            Route::post('/', [\App\Http\Controllers\Admin\Invoicing\TextCorrectionController::class, 'store'])->name('store');
            Route::get('{correction}/bearbeiten', [\App\Http\Controllers\Admin\Invoicing\TextCorrectionController::class, 'edit'])->name('edit');
            Route::patch('{correction}', [\App\Http\Controllers\Admin\Invoicing\TextCorrectionController::class, 'update'])->name('update');
            Route::post('{correction}/umschalten', [\App\Http\Controllers\Admin\Invoicing\TextCorrectionController::class, 'toggle'])->name('toggle');
            Route::delete('{correction}', [\App\Http\Controllers\Admin\Invoicing\TextCorrectionController::class, 'destroy'])->name('destroy');
        });

        // ── KI-Leistungstexte an Belegen (Feature 084, module.ai) ──
        // Gating via Modul-Manifeste: ai.suggestions.* → module.ai.
        Route::prefix('ki/vorschlaege')->name('ai.suggestions.')->group(function (): void {
            // Statische Segmente VOR dem {suggestion}-Wildcard.
            Route::post('rechnungen/{invoice}', [\App\Http\Controllers\Ai\AiSuggestionController::class, 'invoiceAll'])->name('invoice-all');
            // Sammelaktionen (MVP-1006): alle Positionen übersetzen, alle Protokollpunkte veredeln.
            Route::get('rechnungen/{invoice}/uebersetzen', [\App\Http\Controllers\Ai\AiSuggestionController::class, 'invoiceAllTranslateForm'])->name('invoice-all-translate-form');
            Route::post('rechnungen/{invoice}/uebersetzen', [\App\Http\Controllers\Ai\AiSuggestionController::class, 'invoiceAllTranslate'])->name('invoice-all-translate');
            Route::post('protokolle/{protocol}', [\App\Http\Controllers\Ai\AiSuggestionController::class, 'protocolAll'])->name('protocol-all');
            Route::post('rechnungen/{invoice}/positionen/{item}', [\App\Http\Controllers\Ai\AiSuggestionController::class, 'invoiceItem'])->name('invoice-item');
            Route::get('rechnungen/{invoice}/positionen/{item}/uebersetzen', [\App\Http\Controllers\Ai\AiSuggestionController::class, 'invoiceItemTranslateForm'])->name('invoice-item-translate-form');
            Route::post('rechnungen/{invoice}/positionen/{item}/uebersetzen', [\App\Http\Controllers\Ai\AiSuggestionController::class, 'invoiceItemTranslate'])->name('invoice-item-translate');
            Route::post('angebote/{quote}/positionen/{item}', [\App\Http\Controllers\Ai\AiSuggestionController::class, 'quoteItem'])->name('quote-item');
            // Feature 143, MVP-711: Protokollpunkte (Freitext veredeln, Chips klassifizieren).
            Route::post('protokolle/punkte/{item}', [\App\Http\Controllers\Ai\AiSuggestionController::class, 'protocolItem'])->name('protocol-item');
            Route::post('protokolle/punkte/{item}/klassifizieren', [\App\Http\Controllers\Ai\AiSuggestionController::class, 'protocolItemClassify'])->name('protocol-item-classify');
            Route::post('merken', [\App\Http\Controllers\Ai\AiSuggestionController::class, 'learn'])->name('learn');
            Route::post('{suggestion}/uebernehmen', [\App\Http\Controllers\Ai\AiSuggestionController::class, 'accept'])->name('accept');
            Route::post('{suggestion}/anwenden', [\App\Http\Controllers\Ai\AiSuggestionController::class, 'apply'])->name('apply');
            Route::post('{suggestion}/verwerfen', [\App\Http\Controllers\Ai\AiSuggestionController::class, 'reject'])->name('reject');
        });

        // ── KI-Tag-/Katalogvorschläge aus Freitext (Feature 143, MVP-711; JSON) ──
        // Gating via Modul-Manifeste: ai.suggest.* → module.ai. Rate-Guard
        // je Nutzer; das Budget prüft der AiInvocationService selbst.
        Route::prefix('ai/suggest')->name('ai.suggest.')->middleware('throttle:30,1')->group(function (): void {
            Route::post('tags', [\App\Http\Controllers\Ai\AiClassificationSuggestionController::class, 'tags'])->name('tags');
        });

        // ── KI-Assistenz Welle 2/3 (Feature 148, MVP-732, module.ai) ──
        // Gating via Modul-Manifeste: ai.assist.* → module.ai. Rechte je
        // Einsatzstelle im Controller (Fach-Policy + ai.use).
        Route::prefix('ki/assistenz')->name('ai.assist.')->group(function (): void {
            // Statische Segmente VOR dem {suggestion}-Wildcard.
            Route::post('angebote/{quote}/positionen/{item}/belegsprache', [\App\Http\Controllers\Ai\AiAssistanceController::class, 'quoteItemTranslate'])->name('quote-item-translate');
            Route::post('angebote/{quote}/begleittext/belegsprache', [\App\Http\Controllers\Ai\AiAssistanceController::class, 'quoteTermsTranslate'])->name('quote-terms-translate');
            Route::post('rueckfragen/{customerQuery}/verstehen', [\App\Http\Controllers\Ai\AiAssistanceController::class, 'portalQuery'])->name('portal-query');
            Route::post('kommunikation/{note}/strukturieren', [\App\Http\Controllers\Ai\AiAssistanceController::class, 'communicationNote'])->name('communication-note');
            Route::post('auftraege/{diary}/verlauf', [\App\Http\Controllers\Ai\AiAssistanceController::class, 'caseNarrative'])->name('case-narrative');
            Route::post('projekte/{project}/plan-ist', [\App\Http\Controllers\Ai\AiAssistanceController::class, 'planActual'])->name('plan-actual');
            Route::post('support/diagnose', [\App\Http\Controllers\Ai\AiAssistanceController::class, 'supportDiagnose'])->name('support-diagnose');
            // Tätigkeitsrecherche (Feature 153): Treffer zu einer Antwort verdichten.
            Route::post('suche/antwort', [\App\Http\Controllers\Ai\AiAssistanceController::class, 'searchAnswer'])->name('search-answer');
            Route::post('dokumente/{document}/analysieren', [\App\Http\Controllers\Ai\AiAssistanceController::class, 'document'])->name('document');
            Route::post('importe/{import}/spaltenzuordnung', [\App\Http\Controllers\Ai\AiAssistanceController::class, 'importMapping'])->name('import-mapping');
            // Phase 206: Antwortentwurf mit Vorgangsstand (Feature 216, MVP-2064) — JSON, ein Budget für alle vier Wege.
            Route::middleware('throttle:20,1,reply-draft')->name('reply-draft.')->group(function (): void {
                Route::post('kommunikation/{note}/antwortentwurf', [\App\Http\Controllers\Ai\AiReplyDraftController::class, 'note'])->name('note');
                Route::post('tickets/{ticket}/antwortentwurf', [\App\Http\Controllers\Ai\AiReplyDraftController::class, 'ticket'])->name('ticket');
                Route::post('rueckfragen/{customerQuery}/antwortentwurf', [\App\Http\Controllers\Ai\AiReplyDraftController::class, 'query'])->name('query');
                Route::post('mails/{message}/antwortentwurf', [\App\Http\Controllers\Ai\AiReplyDraftController::class, 'mail'])->name('mail');
            });
            // Phase 206: Kurzfassungen (Feature 025, MVP-2076) — Dokument gespeichert, „Neu seit“ als JSON; ein Budget.
            Route::middleware('throttle:20,1,ai-summary')->name('summary.')->group(function (): void {
                Route::post('dokumente/{document}/kurzfassung', [\App\Http\Controllers\Ai\AiSummaryController::class, 'document'])->name('document');
                Route::post('kunden/{customer}/neu-seit/kurzfassung', [\App\Http\Controllers\Ai\AiSummaryController::class, 'customer'])->name('since-visit.customer');
                Route::post('auftraege/{diary}/neu-seit/kurzfassung', [\App\Http\Controllers\Ai\AiSummaryController::class, 'order'])->name('since-visit.order');
            });
            Route::post('{suggestion}/uebernehmen', [\App\Http\Controllers\Ai\AiAssistanceController::class, 'accept'])->name('accept');
            Route::post('{suggestion}/anwenden', [\App\Http\Controllers\Ai\AiAssistanceController::class, 'apply'])->name('apply');
            Route::post('{suggestion}/verwerfen', [\App\Http\Controllers\Ai\AiAssistanceController::class, 'reject'])->name('reject');
        });

        // Wörterbuch-Lernen aus manuellen Belegtext-Korrekturen (bestätigter Dialog).
        Route::post('woerterbuch/merken', \App\Http\Controllers\Invoicing\TextCorrectionLearnController::class)->name('text-corrections.learn');

        Route::prefix('domains')->name('domains.')->group(function (): void {
            Route::get('/', [\App\Http\Controllers\Domain\DomainController::class, 'index'])->name('index');
            // Statische Segmente VOR dem {domain}-Wildcard.
            Route::post('verfuegbarkeit', [\App\Http\Controllers\Domain\DomainRegistrationController::class, 'check'])->name('availability');
            Route::post('registrieren', [\App\Http\Controllers\Domain\DomainRegistrationController::class, 'store'])->name('register');
            Route::get('accounting', [\App\Http\Controllers\Domain\DomainAccountingController::class, 'index'])
                ->middleware('can:domain.accounting.view')->name('accounting');
            Route::get('berichte', [\App\Http\Controllers\Domain\DomainReportController::class, 'index'])
                ->middleware('can:domain.viewAny')->name('reports');
            Route::post('befehle/{command}/freigeben', [\App\Http\Controllers\Domain\DomainDangerousActionController::class, 'approve'])->name('commands.approve');
            Route::post('befehle/{command}/ablehnen', [\App\Http\Controllers\Domain\DomainDangerousActionController::class, 'reject'])->name('commands.reject');
            // Unklare Befehle von Hand abschließen (MVP-1614).
            Route::get('befehle/{command}/abschliessen', [\App\Http\Controllers\Domain\DomainDangerousActionController::class, 'resolveDialog'])->name('commands.resolve.edit');
            Route::post('befehle/{command}/abschliessen', [\App\Http\Controllers\Domain\DomainDangerousActionController::class, 'resolve'])->name('commands.resolve');
            Route::get('{domain}', [\App\Http\Controllers\Domain\DomainController::class, 'show'])->name('show');
            Route::post('{domain}/abgleich', [\App\Http\Controllers\Domain\DomainController::class, 'refresh'])->name('refresh');
            Route::post('{domain}/kunde', [\App\Http\Controllers\Domain\DomainController::class, 'assignCustomer'])->name('customer');
            Route::post('{domain}/dns/lesen', [\App\Http\Controllers\Domain\DomainDnsController::class, 'read'])->name('dns.read');
            Route::post('{domain}/dns/ersetzen', [\App\Http\Controllers\Domain\DomainDnsController::class, 'replace'])->name('dns.replace');
            Route::post('{domain}/dns/aendern', [\App\Http\Controllers\Domain\DomainDnsController::class, 'modify'])->name('dns.modify');
            Route::post('{domain}/renewal-modus', [\App\Http\Controllers\Domain\DomainLifecycleController::class, 'renewalMode'])->name('renewal-mode');
            Route::post('{domain}/verlaengern', [\App\Http\Controllers\Domain\DomainLifecycleController::class, 'renew'])->name('renew');
            Route::post('{domain}/transfer-sperre', [\App\Http\Controllers\Domain\DomainLifecycleController::class, 'transferLock'])->name('transfer-lock');
            Route::post('{domain}/transfer-in', [\App\Http\Controllers\Domain\DomainLifecycleController::class, 'transferIn'])->name('transfer-in');
            Route::post('{domain}/hochrisiko', [\App\Http\Controllers\Domain\DomainDangerousActionController::class, 'requestAction'])->name('dangerous');
        });

        Route::prefix('domain-reseller')->name('domain-reseller.')->group(function (): void {
            Route::get('/', [\App\Http\Controllers\Domain\DomainResellerController::class, 'index'])->name('index');
            Route::get('{reseller}', [\App\Http\Controllers\Domain\DomainResellerController::class, 'show'])->name('show');
            Route::post('{reseller}/kunde', [\App\Http\Controllers\Domain\DomainResellerController::class, 'assignCustomer'])->name('customer');
            Route::post('{reseller}/kundennummer', [\App\Http\Controllers\Domain\DomainResellerController::class, 'saveProviderNumber'])->name('provider-number');
            Route::post('{reseller}/domains-zuordnen', [\App\Http\Controllers\Domain\DomainResellerController::class, 'assignDomains'])->name('assign-domains');
        });

        // ── Geräte-/Maschinenverleih (Feature 073, module.rental) ───────
        Route::prefix('verleih')->name('rental.')->group(function (): void {
            Route::controller(\App\Http\Controllers\Rental\HousingController::class)->prefix('wohnungen')->name('housing.')->group(function (): void {
                Route::get('/', 'index')->name('index');
                Route::get('neu', 'create')->name('create');
                Route::post('/', 'store')->name('store');
                Route::get('mietverhaeltnisse/neu', 'tenancyCreate')->name('tenancies.create');
                Route::post('mietverhaeltnisse', 'tenancyStore')->name('tenancies.store');
                Route::get('mietverhaeltnisse/{tenancy}/bearbeiten', 'tenancyEdit')->name('tenancies.edit');
                Route::put('mietverhaeltnisse/{tenancy}', 'tenancyUpdate')->name('tenancies.update');
                Route::get('{profile}/bearbeiten', 'edit')->name('edit');
                Route::put('{profile}', 'update')->name('update');
            });
            Route::get('/', [\App\Http\Controllers\Rental\RentalCaseController::class, 'index'])->name('index');
            Route::get('neu', [\App\Http\Controllers\Rental\RentalCaseController::class, 'create'])->name('create');
            Route::post('/', [\App\Http\Controllers\Rental\RentalCaseController::class, 'store'])->name('store');
            Route::get('kalender', [\App\Http\Controllers\Rental\RentalCalendarController::class, 'index'])->name('calendar');
            Route::get('kalender/fenster/neu', [\App\Http\Controllers\Rental\RentalCalendarController::class, 'create'])->name('reservations.create');
            Route::post('kalender/fenster', [\App\Http\Controllers\Rental\RentalCalendarController::class, 'store'])->name('reservations.store');
            Route::post('kalender/fenster/{reservation}/stornieren', [\App\Http\Controllers\Rental\RentalCalendarController::class, 'cancel'])->name('reservations.cancel');
            Route::post('kalender/fenster/{reservation}/reinigung-erledigt', [\App\Http\Controllers\Rental\RentalHandoverController::class, 'cleaningDone'])->name('cleaning.done');
            Route::get('geraetepool', [\App\Http\Controllers\Rental\RentalProfileController::class, 'index'])->name('profiles.index');
            Route::post('geraetepool', [\App\Http\Controllers\Rental\RentalProfileController::class, 'store'])->name('profiles.store');
            Route::get('geraetepool/{profile}/bearbeiten', [\App\Http\Controllers\Rental\RentalProfileController::class, 'edit'])->name('profiles.edit');
            Route::put('geraetepool/{profile}', [\App\Http\Controllers\Rental\RentalProfileController::class, 'update'])->name('profiles.update');
            Route::get('preislisten', [\App\Http\Controllers\Rental\RentalRateCardController::class, 'index'])->name('rates.index');
            Route::post('preislisten', [\App\Http\Controllers\Rental\RentalRateCardController::class, 'store'])->name('rates.store');
            Route::post('preislisten/{rateCard}/aktivieren', [\App\Http\Controllers\Rental\RentalRateCardController::class, 'activate'])->name('rates.activate');
            Route::post('preislisten/{rateCard}/konditionen', [\App\Http\Controllers\Rental\RentalRateCardController::class, 'storeItem'])->name('rates.items.store');
            Route::delete('preislisten/{rateCard}/konditionen/{item}', [\App\Http\Controllers\Rental\RentalRateCardController::class, 'destroyItem'])->name('rates.items.destroy');
            // Mietpreisregeln (MVP-950).
            Route::post('preislisten/{rateCard}/regeln', [\App\Http\Controllers\Rental\RentalRateCardController::class, 'storeRule'])->name('rates.rules.store');
            Route::delete('preislisten/{rateCard}/regeln/{rule}', [\App\Http\Controllers\Rental\RentalRateCardController::class, 'destroyRule'])->name('rates.rules.destroy');
            Route::get('bericht', [\App\Http\Controllers\Reporting\RentalReportController::class, 'index'])->name('reports.index');
            Route::post('bericht/snapshot', [\App\Http\Controllers\Reporting\RentalReportController::class, 'snapshot'])->name('reports.snapshot');
            // Portal-Verleihanfragen (MVP-714): Annahme erzeugt Akte + Vormerkung.
            Route::get('anfragen', [\App\Http\Controllers\Rental\RentalRequestController::class, 'index'])->name('requests.index');
            Route::post('anfragen/{rentalRequest}/annehmen', [\App\Http\Controllers\Rental\RentalRequestController::class, 'accept'])->name('requests.accept');
            Route::post('anfragen/{rentalRequest}/ablehnen', [\App\Http\Controllers\Rental\RentalRequestController::class, 'decline'])->name('requests.decline');
            Route::get('{rental}/bearbeiten', [\App\Http\Controllers\Rental\RentalCaseController::class, 'edit'])->name('edit');
            Route::get('{rental}', [\App\Http\Controllers\Rental\RentalCaseController::class, 'show'])->name('show');
            Route::put('{rental}', [\App\Http\Controllers\Rental\RentalCaseController::class, 'update'])->name('update');
            Route::post('{rental}/reservieren', [\App\Http\Controllers\Rental\RentalCaseController::class, 'reserve'])->name('reserve');
            Route::post('{rental}/verlaengern', [\App\Http\Controllers\Rental\RentalCaseController::class, 'extend'])->name('extend');
            Route::post('{rental}/tausch', [\App\Http\Controllers\Rental\RentalCaseController::class, 'swap'])->name('swap');
            Route::post('{rental}/stornieren', [\App\Http\Controllers\Rental\RentalCaseController::class, 'cancel'])->name('cancel');
            Route::post('{rental}/abschliessen', [\App\Http\Controllers\Rental\RentalCaseController::class, 'close'])->name('close');
            Route::post('{rental}/uebergabe', [\App\Http\Controllers\Rental\RentalHandoverController::class, 'handover'])->name('handover');
            Route::post('{rental}/ruecknahme', [\App\Http\Controllers\Rental\RentalHandoverController::class, 'return'])->name('return');
            Route::post('{rental}/positionen', [\App\Http\Controllers\Rental\RentalBillingController::class, 'storeCharge'])->name('charges.store');
            Route::post('{rental}/positionen/vorschlaege', [\App\Http\Controllers\Rental\RentalBillingController::class, 'applySuggestions'])->name('charges.suggest');
            Route::post('positionen/{charge}/freigeben', [\App\Http\Controllers\Rental\RentalBillingController::class, 'releaseCharge'])->name('charges.release');
            Route::post('positionen/{charge}/stornieren', [\App\Http\Controllers\Rental\RentalBillingController::class, 'cancelCharge'])->name('charges.cancel');
            Route::post('positionen/{charge}/belegnummer', [\App\Http\Controllers\Rental\RentalBillingController::class, 'externalReference'])->name('charges.reference');
            Route::post('{rental}/abrechnen', [\App\Http\Controllers\Rental\RentalBillingController::class, 'invoice'])->name('invoice');
            Route::post('{rental}/kaution', [\App\Http\Controllers\Rental\RentalBillingController::class, 'requestDeposit'])->name('deposits.store');
            Route::post('kaution/{deposit}/erhalten', [\App\Http\Controllers\Rental\RentalBillingController::class, 'receiveDeposit'])->name('deposits.receive');
            Route::post('kaution/{deposit}/abrechnen', [\App\Http\Controllers\Rental\RentalBillingController::class, 'settleDeposit'])->name('deposits.settle');
            Route::post('kaution/{deposit}/erlassen', [\App\Http\Controllers\Rental\RentalBillingController::class, 'waiveDeposit'])->name('deposits.waive'); // MVP-1620
        });

        // ── Entsorgungsakten (Feature 100, module.entsorgung) ──────────────
        // Routen MÜSSEN disposal.* heißen (Modul-Gate in config/plans.php).
        Route::prefix('entsorgung')->name('disposal.')->group(function (): void {
            Route::get('/', [\App\Http\Controllers\Disposal\DisposalJobController::class, 'index'])->name('index');
            Route::get('neu', [\App\Http\Controllers\Disposal\DisposalJobController::class, 'create'])->name('create');
            Route::post('/', [\App\Http\Controllers\Disposal\DisposalJobController::class, 'store'])->name('store');
            Route::get('bericht', [\App\Http\Controllers\Reporting\DisposalReportController::class, 'index'])->name('reports.index');
            Route::get('{disposalJob}', [\App\Http\Controllers\Disposal\DisposalJobController::class, 'show'])->name('show');
            Route::get('{disposalJob}/bearbeiten', [\App\Http\Controllers\Disposal\DisposalJobController::class, 'edit'])->name('edit');
            Route::put('{disposalJob}', [\App\Http\Controllers\Disposal\DisposalJobController::class, 'update'])->name('update');
            Route::get('{disposalJob}/nachweis.pdf', [\App\Http\Controllers\Disposal\DisposalJobController::class, 'pdf'])->name('pdf');
            Route::post('{disposalJob}/abholen', [\App\Http\Controllers\Disposal\DisposalJobController::class, 'collect'])->name('collect');
            Route::post('{disposalJob}/behandlung', [\App\Http\Controllers\Disposal\DisposalJobController::class, 'startTreatment'])->name('treatment');
            Route::post('{disposalJob}/uebergeben', [\App\Http\Controllers\Disposal\DisposalJobController::class, 'markHandedOver'])->name('handed-over');
            Route::post('{disposalJob}/unterschreiben', [\App\Http\Controllers\Disposal\DisposalJobController::class, 'sign'])->name('sign');
            Route::post('{disposalJob}/abschliessen', [\App\Http\Controllers\Disposal\DisposalJobController::class, 'complete'])->name('complete');
            Route::post('{disposalJob}/stornieren', [\App\Http\Controllers\Disposal\DisposalJobController::class, 'cancel'])->name('cancel');
            Route::post('{disposalJob}/positionen', [\App\Http\Controllers\Disposal\DisposalItemController::class, 'store'])->name('items.store');
            Route::put('positionen/{disposalItem}', [\App\Http\Controllers\Disposal\DisposalItemController::class, 'update'])->name('items.update');
            Route::delete('positionen/{disposalItem}', [\App\Http\Controllers\Disposal\DisposalItemController::class, 'destroy'])->name('items.destroy');
            Route::post('positionen/{disposalItem}/fotos', [\App\Http\Controllers\Disposal\DisposalItemController::class, 'storePhoto'])->name('items.photos.store'); // MVP-1578
            Route::post('positionen/{disposalItem}/behandlungen', [\App\Http\Controllers\Disposal\DisposalItemController::class, 'storeTreatment'])->name('treatments.store');
            Route::delete('behandlungen/{dataMediaTreatment}', [\App\Http\Controllers\Disposal\DisposalItemController::class, 'destroyTreatment'])->name('treatments.destroy');
            Route::post('{disposalJob}/uebergaben', [\App\Http\Controllers\Disposal\DisposalHandoverController::class, 'store'])->name('handovers.store');
            Route::delete('uebergaben/{disposalHandover}', [\App\Http\Controllers\Disposal\DisposalHandoverController::class, 'destroy'])->name('handovers.destroy');
        });

        // ── Leasing/Finanzierung/Asset-Verträge (Feature 074, module.asset_finance) ──
        Route::prefix('leasing')->name('asset-finance.')->group(function (): void {
            Route::get('/', [\App\Http\Controllers\AssetFinance\AssetFinanceContractController::class, 'index'])->name('index');
            Route::get('neu', [\App\Http\Controllers\AssetFinance\AssetFinanceContractController::class, 'create'])->name('create');
            Route::put('{contract}/einschaetzung', [\App\Http\Controllers\AssetFinance\AssetFinanceClassificationController::class, 'update'])->name('classification.update'); // MVP-947
            Route::post('/', [\App\Http\Controllers\AssetFinance\AssetFinanceContractController::class, 'store'])->name('store');
            Route::get('fristen', [\App\Http\Controllers\AssetFinance\AssetFinanceOperationsController::class, 'deadlines'])->name('deadlines.index');
            Route::get('bericht', [\App\Http\Controllers\AssetFinance\AssetFinanceReportController::class, 'index'])->name('reports.index');
            Route::post('bericht/snapshot', [\App\Http\Controllers\AssetFinance\AssetFinanceReportController::class, 'snapshot'])->name('reports.snapshot');
            Route::get('{contract}/bearbeiten', [\App\Http\Controllers\AssetFinance\AssetFinanceContractController::class, 'edit'])->name('edit');
            Route::get('{contract}', [\App\Http\Controllers\AssetFinance\AssetFinanceContractController::class, 'show'])->name('show');
            Route::put('{contract}', [\App\Http\Controllers\AssetFinance\AssetFinanceContractController::class, 'update'])->name('update');
            Route::post('{contract}/aktivieren', [\App\Http\Controllers\AssetFinance\AssetFinanceContractController::class, 'activate'])->name('activate');
            Route::post('{contract}/kuendigen', [\App\Http\Controllers\AssetFinance\AssetFinanceContractController::class, 'terminate'])->name('terminate');
            Route::post('{contract}/stornieren', [\App\Http\Controllers\AssetFinance\AssetFinanceContractController::class, 'cancel'])->name('cancel'); // MVP-1517
            Route::post('{contract}/abschliessen', [\App\Http\Controllers\AssetFinance\AssetFinanceContractController::class, 'close'])->name('close');
            Route::post('{contract}/konditionen', [\App\Http\Controllers\AssetFinance\AssetFinanceContractController::class, 'storeTerm'])->name('terms.store');
            Route::post('{contract}/fristen', [\App\Http\Controllers\AssetFinance\AssetFinanceOperationsController::class, 'storeDeadline'])->name('deadlines.store');
            Route::post('fristen/{deadline}/erledigen', [\App\Http\Controllers\AssetFinance\AssetFinanceOperationsController::class, 'completeDeadline'])->name('deadlines.complete');
            Route::get('raten/{schedule}/referenz', [\App\Http\Controllers\AssetFinance\AssetFinanceOperationsController::class, 'linkScheduleDialog'])->name('schedules.link-dialog');
            Route::post('raten/{schedule}/referenz', [\App\Http\Controllers\AssetFinance\AssetFinanceOperationsController::class, 'linkSchedule'])->name('schedules.link');
            Route::post('{contract}/limits', [\App\Http\Controllers\AssetFinance\AssetFinanceOperationsController::class, 'storeUsageLimit'])->name('limits.store');
            Route::post('limits/{limit}/istwert', [\App\Http\Controllers\AssetFinance\AssetFinanceOperationsController::class, 'recordUsage'])->name('limits.record');
            Route::post('{contract}/optionen', [\App\Http\Controllers\AssetFinance\AssetFinanceOperationsController::class, 'storeOption'])->name('options.store');
            Route::post('optionen/{option}/ausueben', [\App\Http\Controllers\AssetFinance\AssetFinanceOperationsController::class, 'exerciseOption'])->name('options.exercise');
            Route::post('{contract}/ende', [\App\Http\Controllers\AssetFinance\AssetFinanceOperationsController::class, 'storeEndProcess'])->name('ends.store');
            Route::post('ende/{endProcess}/abschliessen', [\App\Http\Controllers\AssetFinance\AssetFinanceOperationsController::class, 'completeEndProcess'])->name('ends.complete');
            Route::post('{contract}/kosten-snapshot', [\App\Http\Controllers\AssetFinance\AssetFinanceReportController::class, 'costSnapshot'])->name('costs.snapshot');
        });

        // ── Allgemeine Vertragsverwaltung (Welle D CLM, module.contracts) ──
        Route::prefix('vertraege')->name('contracts.')->group(function (): void {
            Route::get('/', [\App\Http\Controllers\Contract\ContractController::class, 'index'])->name('index');
            Route::get('neu', [\App\Http\Controllers\Contract\ContractController::class, 'create'])->name('create');
            Route::get('kostenstellen', [\App\Http\Controllers\Contract\ContractController::class, 'costCenters'])->name('cost-centers');
            // Vertragsvorlagen (MVP-893)
            Route::get('vorlagen', [\App\Http\Controllers\Contract\ContractTemplateController::class, 'index'])->name('templates.index');
            Route::get('vorlagen/{template}/bearbeiten', [\App\Http\Controllers\Contract\ContractTemplateController::class, 'edit'])->name('templates.edit');
            Route::put('vorlagen/{template}', [\App\Http\Controllers\Contract\ContractTemplateController::class, 'update'])->name('templates.update');
            Route::delete('vorlagen/{template}', [\App\Http\Controllers\Contract\ContractTemplateController::class, 'destroy'])->name('templates.destroy');
            Route::get('{contract}/als-vorlage', [\App\Http\Controllers\Contract\ContractTemplateController::class, 'fromContractForm'])->name('templates.from-contract.form');
            Route::post('{contract}/als-vorlage', [\App\Http\Controllers\Contract\ContractTemplateController::class, 'fromContract'])->name('templates.from-contract');
            // Verbraucherpreisindex und Indexanpassung (MVP-952) — vor {contract}.
            Route::get('preisindex', [\App\Http\Controllers\Contract\PriceIndexController::class, 'index'])->name('price-index.index');
            Route::post('preisindex', [\App\Http\Controllers\Contract\PriceIndexController::class, 'store'])->name('price-index.store');
            Route::post('preisindex/{value}/freigeben', [\App\Http\Controllers\Contract\PriceIndexController::class, 'approve'])->name('price-index.approve');
            Route::post('preisindex/{value}/verwerfen', [\App\Http\Controllers\Contract\PriceIndexController::class, 'reject'])->name('price-index.reject');
            Route::post('indexanpassung/{indexation}/uebernehmen', [\App\Http\Controllers\Contract\ContractIndexationController::class, 'apply'])->name('indexation.apply');
            Route::post('indexanpassung/{indexation}/verwerfen', [\App\Http\Controllers\Contract\ContractIndexationController::class, 'dismiss'])->name('indexation.dismiss');
            Route::get('{contract}/indexierung', [\App\Http\Controllers\Contract\ContractIndexationController::class, 'edit'])->name('indexation.edit');
            Route::put('{contract}/indexierung', [\App\Http\Controllers\Contract\ContractIndexationController::class, 'update'])->name('indexation.update');
            Route::post('{contract}/indexierung/pruefen', [\App\Http\Controllers\Contract\ContractIndexationController::class, 'propose'])->name('indexation.propose');
            // Sammelaktion zum Hinweis im Arbeitsvorrat (Feature 197) — vor {contract}.
            Route::post('altpflichten/beratungsbesuch/schliessen', [\App\Http\Controllers\Contract\ContractController::class, 'closeLegacyObligations'])->name('obligations.close-legacy');
            Route::post('/', [\App\Http\Controllers\Contract\ContractController::class, 'store'])->name('store');
            Route::get('{contract}/bearbeiten', [\App\Http\Controllers\Contract\ContractController::class, 'edit'])->name('edit');
            Route::get('{contract}', [\App\Http\Controllers\Contract\ContractController::class, 'show'])->name('show');
            Route::put('{contract}', [\App\Http\Controllers\Contract\ContractController::class, 'update'])->name('update');
            Route::post('{contract}/aktivieren', [\App\Http\Controllers\Contract\ContractController::class, 'activate'])->name('activate');
            Route::post('{contract}/kuendigen', [\App\Http\Controllers\Contract\ContractController::class, 'terminate'])->name('terminate');
            Route::post('{contract}/beenden', [\App\Http\Controllers\Contract\ContractController::class, 'end'])->name('end');
            Route::post('{contract}/obligationen', [\App\Http\Controllers\Contract\ContractController::class, 'storeObligation'])->name('obligations.store');
            Route::post('obligationen/{obligation}/erledigen', [\App\Http\Controllers\Contract\ContractController::class, 'completeObligation'])->name('obligations.complete');
            Route::post('obligationen/{obligation}/schliessen', [\App\Http\Controllers\Contract\ContractController::class, 'closeObligation'])->name('obligations.close');
            Route::get('obligationen/{obligation}/bearbeiten', [\App\Http\Controllers\Contract\ContractController::class, 'editObligation'])->name('obligations.edit');
            Route::put('obligationen/{obligation}', [\App\Http\Controllers\Contract\ContractController::class, 'updateObligation'])->name('obligations.update');
            Route::delete('obligationen/{obligation}', [\App\Http\Controllers\Contract\ContractController::class, 'destroyObligation'])->name('obligations.destroy');
            Route::post('{contract}/leasing-verknuepfen', [\App\Http\Controllers\Contract\ContractController::class, 'linkAssetFinance'])->name('asset-finance.link');

            // Kundenvereinbarungen (Feature 157, MVP-822): Fassungen, Links,
            // Gegenzeichnung, Nachweise, Prüfung, Abschlussnachweis und Paket.
            Route::get('{contract}/unterzeichnung/neu', [\App\Http\Controllers\Contract\ContractSigningController::class, 'create'])->name('signing.create');
            Route::post('{contract}/unterzeichnung', [\App\Http\Controllers\Contract\ContractSigningController::class, 'store'])->name('signing.store');
            Route::prefix('unterzeichnung')->name('signing.')->controller(\App\Http\Controllers\Contract\ContractSigningController::class)->group(function (): void {
                Route::get('fassung/{revision}/bearbeiten', 'edit')->name('edit');
                Route::put('fassung/{revision}', 'update')->name('update');
                Route::post('fassung/{revision}/bereitstellen', 'prepare')->name('prepare');
                Route::post('fassung/{revision}/zurueckziehen', 'withdraw')->name('withdraw');
                Route::post('fassung/{revision}/abloesen', 'supersede')->name('supersede');
                Route::post('fassung/{revision}/portal-freigeben', 'releaseToPortal')->name('portal-release');
                Route::post('fassung/{revision}/portal-zurueckziehen', 'revokeFromPortal')->name('portal-revoke');
                Route::post('fassung/{revision}/abruflink', 'issueDownloadLink')->name('download-link');
                Route::get('fassung/{revision}/nachweis', 'certificate')->name('certificate');
                Route::get('fassung/{revision}/paket', 'package')->name('package');
                Route::get('fassung/{revision}/datei/{item}', 'file')->whereNumber('item')->name('file');
                Route::post('anforderung/{signatureRequest}/link', 'issueLink')->name('requests.link');
                Route::post('anforderung/{signatureRequest}/senden', 'sendLink')->name('requests.send');
                Route::get('anforderung/{signatureRequest}/gegenzeichnen', 'countersignDialog')->name('requests.countersign');
                Route::post('anforderung/{signatureRequest}/gegenzeichnen', 'countersign')->name('requests.countersign.store');
                Route::get('anforderung/{signatureRequest}/nachweis', 'uploadDialog')->name('requests.upload');
                Route::post('anforderung/{signatureRequest}/nachweis', 'upload')->name('requests.upload.store');
                Route::post('link/{link}/widerrufen', 'revokeLink')->name('links.revoke');
                Route::post('nachweis/{evidence}/pruefen', 'review')->name('evidences.review');
                Route::get('nachweis/{evidence}/datei', 'evidenceFile')->name('evidences.file');
            });
        });

        // ── Prüfmittel/Eichung/Kalibrierung (Feature 075, module.asset_compliance) ──
        Route::prefix('pruefmittel')->name('asset-compliance.')->group(function (): void {
            Route::get('/', [\App\Http\Controllers\AssetCompliance\AssetComplianceDashboardController::class, 'index'])->name('index');
            Route::post('sperren', [\App\Http\Controllers\AssetCompliance\AssetComplianceDashboardController::class, 'block'])->name('blocks.store');
            Route::post('sperren/{block}/aufheben', [\App\Http\Controllers\AssetCompliance\AssetComplianceDashboardController::class, 'release'])->name('blocks.release');
            Route::post('sperren/{block}/ausnahme', [\App\Http\Controllers\AssetCompliance\AssetComplianceDashboardController::class, 'grantException'])->name('blocks.exception');
            Route::post('ausnahmen/{exception}/widerrufen', [\App\Http\Controllers\AssetCompliance\AssetComplianceDashboardController::class, 'revokeException'])->name('blocks.exception.revoke');
            Route::get('profile', [\App\Http\Controllers\AssetCompliance\AssetComplianceProfileController::class, 'index'])->name('profiles.index');
            Route::post('profile', [\App\Http\Controllers\AssetCompliance\AssetComplianceProfileController::class, 'store'])->name('profiles.store');
            Route::post('profile/{profile}/anforderungen', [\App\Http\Controllers\AssetCompliance\AssetComplianceProfileController::class, 'storeRequirement'])->name('profiles.requirements.store');
            Route::post('profile/{profile}/zuweisen', [\App\Http\Controllers\AssetCompliance\AssetComplianceProfileController::class, 'assign'])->name('profiles.assign');
            // Bearbeiten und Deaktivieren (MVP-1575).
            Route::get('profile/{profile}/bearbeiten', [\App\Http\Controllers\AssetCompliance\AssetComplianceProfileController::class, 'edit'])->name('profiles.edit');
            Route::put('profile/{profile}', [\App\Http\Controllers\AssetCompliance\AssetComplianceProfileController::class, 'update'])->name('profiles.update');
            Route::post('profile/{profile}/aktiv', [\App\Http\Controllers\AssetCompliance\AssetComplianceProfileController::class, 'toggle'])->name('profiles.toggle');
            Route::get('profile/{profile}/anforderungen/{requirement}/bearbeiten', [\App\Http\Controllers\AssetCompliance\AssetComplianceProfileController::class, 'editRequirement'])->name('profiles.requirements.edit');
            Route::put('profile/{profile}/anforderungen/{requirement}', [\App\Http\Controllers\AssetCompliance\AssetComplianceProfileController::class, 'updateRequirement'])->name('profiles.requirements.update');
            Route::post('profile/{profile}/anforderungen/{requirement}/aktiv', [\App\Http\Controllers\AssetCompliance\AssetComplianceProfileController::class, 'toggleRequirement'])->name('profiles.requirements.toggle');
            Route::get('pflichten/{assignment}/bearbeiten', [\App\Http\Controllers\AssetCompliance\AssetComplianceProfileController::class, 'editAssignment'])->name('assignments.edit');
            Route::put('pflichten/{assignment}', [\App\Http\Controllers\AssetCompliance\AssetComplianceProfileController::class, 'updateAssignment'])->name('assignments.update');
            Route::post('pflichten/{assignment}/aktiv', [\App\Http\Controllers\AssetCompliance\AssetComplianceProfileController::class, 'toggleAssignment'])->name('assignments.toggle');
            Route::get('kalender/{schedule}/stornieren', [\App\Http\Controllers\AssetCompliance\AssetInspectionController::class, 'cancelForm'])->name('schedules.cancel-form');
            Route::post('kalender/{schedule}/stornieren', [\App\Http\Controllers\AssetCompliance\AssetInspectionController::class, 'cancel'])->name('schedules.cancel');
            Route::get('kalender', [\App\Http\Controllers\AssetCompliance\AssetInspectionController::class, 'index'])->name('schedules.index');
            // Prüfaufträge an Dienstleister (MVP-938).
            Route::get('auftraege', [\App\Http\Controllers\AssetCompliance\InspectionOrderController::class, 'index'])->name('orders.index');
            Route::get('auftraege/neu', [\App\Http\Controllers\AssetCompliance\InspectionOrderController::class, 'create'])->name('orders.create');
            Route::post('auftraege', [\App\Http\Controllers\AssetCompliance\InspectionOrderController::class, 'store'])->name('orders.store');
            Route::get('auftraege/{order}', [\App\Http\Controllers\AssetCompliance\InspectionOrderController::class, 'show'])->name('orders.show');
            Route::post('auftraege/{order}/angebot', [\App\Http\Controllers\AssetCompliance\InspectionOrderController::class, 'decide'])->name('orders.decide');
            Route::post('auftraege/{order}/uebernehmen', [\App\Http\Controllers\AssetCompliance\InspectionOrderController::class, 'takeOver'])->name('orders.take-over');
            Route::post('auftraege/{order}/stornieren', [\App\Http\Controllers\AssetCompliance\InspectionOrderController::class, 'cancel'])->name('orders.cancel');
            Route::post('kalender', [\App\Http\Controllers\AssetCompliance\AssetInspectionController::class, 'storeSchedule'])->name('schedules.store');
            Route::get('pruefertour', [\App\Http\Controllers\AssetCompliance\InspectorTourController::class, 'index'])->name('tours.index'); // MVP-918
            Route::post('pruefertour', [\App\Http\Controllers\AssetCompliance\InspectorTourController::class, 'store'])->name('tours.store');
            Route::post('pflichten/{assignment}/pruefen', [\App\Http\Controllers\AssetCompliance\AssetInspectionController::class, 'record'])->name('inspections.record');
            // Prüfmittelrunden (MVP-899): Soll-Liste, Scan, Schnellerfassung.
            Route::get('runden', [\App\Http\Controllers\AssetCompliance\AssetInspectionRoundController::class, 'index'])->name('rounds.index');
            Route::get('runden/neu', [\App\Http\Controllers\AssetCompliance\AssetInspectionRoundController::class, 'create'])->name('rounds.create');
            Route::post('runden', [\App\Http\Controllers\AssetCompliance\AssetInspectionRoundController::class, 'store'])->name('rounds.store');
            Route::get('runden/{round}', [\App\Http\Controllers\AssetCompliance\AssetInspectionRoundController::class, 'show'])->name('rounds.show');
            Route::post('runden/{round}/scan', [\App\Http\Controllers\AssetCompliance\AssetInspectionRoundController::class, 'scan'])->name('rounds.scan');
            Route::get('runden/{round}/positionen/{item}', [\App\Http\Controllers\AssetCompliance\AssetInspectionRoundController::class, 'captureForm'])->name('rounds.capture');
            Route::post('runden/{round}/positionen/{item}', [\App\Http\Controllers\AssetCompliance\AssetInspectionRoundController::class, 'capture'])->name('rounds.capture.store');
            Route::post('runden/{round}/abschliessen', [\App\Http\Controllers\AssetCompliance\AssetInspectionRoundController::class, 'close'])->name('rounds.close');
            Route::get('bericht', [\App\Http\Controllers\Reporting\AssetComplianceReportController::class, 'index'])->name('reports.index');
            Route::post('bericht/snapshot', [\App\Http\Controllers\Reporting\AssetComplianceReportController::class, 'snapshot'])->name('reports.snapshot');
        });

        // ── Nachhaltigkeit/ESG (Feature 071, module.sustainability) ─────
        Route::prefix('nachhaltigkeit')->name('sustainability.')->group(function (): void {
            Route::get('/', [\App\Http\Controllers\Sustainability\SustainabilityController::class, 'index'])->name('index');
            Route::post('kriterien', [\App\Http\Controllers\Sustainability\SustainabilityController::class, 'storeCriterion'])->name('criteria.store');
            Route::post('aktivitaeten', [\App\Http\Controllers\Sustainability\SustainabilityController::class, 'storeActivity'])->name('activities.store');
            Route::post('faktoren', [\App\Http\Controllers\Sustainability\SustainabilityController::class, 'storeFactor'])->name('factors.store');
            Route::get('bewertungen', [\App\Http\Controllers\Sustainability\SustainabilityController::class, 'assessmentIndex'])->name('assessments.index');
            Route::get('bewertungen/neu', [\App\Http\Controllers\Sustainability\SustainabilityController::class, 'createAssessment'])->name('assessments.create'); // MVP-1607, vor {assessment}
            Route::post('bewertungen', [\App\Http\Controllers\Sustainability\SustainabilityController::class, 'storeAssessment'])->name('assessments.store');
            Route::get('bewertungen/{assessment}', [\App\Http\Controllers\Sustainability\SustainabilityController::class, 'showAssessment'])->name('assessments.show');
            Route::put('bewertungen/{assessment}/kriterium/{item}', [\App\Http\Controllers\Sustainability\SustainabilityController::class, 'scoreItem'])->name('assessments.items.update');
            Route::post('bewertungen/{assessment}/finalisieren', [\App\Http\Controllers\Sustainability\SustainabilityController::class, 'finalizeAssessment'])->name('assessments.finalize');
            Route::post('bewertungen/{assessment}/neue-version', [\App\Http\Controllers\Sustainability\SustainabilityController::class, 'newAssessmentVersion'])->name('assessments.new-version');
            Route::get('massnahmen', [\App\Http\Controllers\Sustainability\SustainabilityController::class, 'measureIndex'])->name('measures.index');
            Route::post('massnahmen', [\App\Http\Controllers\Sustainability\SustainabilityController::class, 'storeMeasure'])->name('measures.store');
            Route::put('massnahmen/{measure}', [\App\Http\Controllers\Sustainability\SustainabilityController::class, 'updateMeasure'])->name('measures.update');
            Route::post('ziele', [\App\Http\Controllers\Sustainability\SustainabilityController::class, 'storeTarget'])->name('targets.store');
            Route::post('bericht/snapshot', [\App\Http\Controllers\Sustainability\SustainabilityController::class, 'storeSnapshot'])->name('snapshot.store');
            // Standorte und Benchmarking (MVP-929)
            Route::get('standorte', [\App\Http\Controllers\Sustainability\SustainabilitySiteController::class, 'benchmark'])->name('sites.benchmark');
            Route::post('standorte', [\App\Http\Controllers\Sustainability\SustainabilitySiteController::class, 'store'])->name('sites.store');
            Route::put('standorte/{site}', [\App\Http\Controllers\Sustainability\SustainabilitySiteController::class, 'update'])->name('sites.update');
            // Nachhaltigkeitsauszug (MVP-930)
            Route::get('auszug', [\App\Http\Controllers\Sustainability\SustainabilityExcerptController::class, 'edit'])->name('excerpt.edit');
            // Klimanachweise und Prüfung von Umweltaussagen (MVP-961).
            Route::get('nachweise', [\App\Http\Controllers\Sustainability\SustainabilityOffsetController::class, 'index'])->name('offsets.index');
            Route::post('nachweise', [\App\Http\Controllers\Sustainability\SustainabilityOffsetController::class, 'store'])->name('offsets.store');
            Route::delete('nachweise/{offset}', [\App\Http\Controllers\Sustainability\SustainabilityOffsetController::class, 'destroy'])->name('offsets.destroy');
            Route::post('aussagen-pruefen', [\App\Http\Controllers\Sustainability\SustainabilityOffsetController::class, 'checkClaims'])->name('claims.check');
            Route::put('auszug', [\App\Http\Controllers\Sustainability\SustainabilityExcerptController::class, 'publish'])->name('excerpt.publish');
            Route::post('auszug/token', [\App\Http\Controllers\Sustainability\SustainabilityExcerptController::class, 'rotate'])->name('excerpt.rotate');
            Route::delete('auszug/token', [\App\Http\Controllers\Sustainability\SustainabilityExcerptController::class, 'revoke'])->name('excerpt.revoke');
            Route::patch('auszug', [\App\Http\Controllers\Sustainability\SustainabilityExcerptController::class, 'toggle'])->name('excerpt.toggle');
        });

        // ── Schadensfälle (MVP-919, Kernmodul damage) ──
        Route::prefix('schadensfaelle')->name('damage-cases.')->group(function (): void {
            Route::get('/', [\App\Http\Controllers\Damage\DamageCaseController::class, 'index'])->name('index');
            Route::get('neu', [\App\Http\Controllers\Damage\DamageCaseController::class, 'create'])->name('create');
            Route::post('/', [\App\Http\Controllers\Damage\DamageCaseController::class, 'store'])->name('store');
            Route::get('{damageCase}', [\App\Http\Controllers\Damage\DamageCaseController::class, 'show'])->name('show');
            Route::get('{damageCase}/bearbeiten', [\App\Http\Controllers\Damage\DamageCaseController::class, 'edit'])->name('edit');
            Route::put('{damageCase}', [\App\Http\Controllers\Damage\DamageCaseController::class, 'update'])->name('update');
            Route::post('{damageCase}/status', [\App\Http\Controllers\Damage\DamageCaseController::class, 'transition'])->name('transition');
        });

        // ── Rückrufaktionen (MVP-921, module.lager) ──
        Route::prefix('rueckrufe')->name('recalls.')->group(function (): void {
            Route::get('/', [\App\Http\Controllers\Inventory\RecallController::class, 'index'])->name('index');
            Route::get('neu', [\App\Http\Controllers\Inventory\RecallController::class, 'create'])->name('create');
            Route::post('/', [\App\Http\Controllers\Inventory\RecallController::class, 'store'])->name('store');
            Route::get('{recall}', [\App\Http\Controllers\Inventory\RecallController::class, 'show'])->name('show');
            Route::get('{recall}/bearbeiten', [\App\Http\Controllers\Inventory\RecallController::class, 'edit'])->name('edit');
            Route::put('{recall}', [\App\Http\Controllers\Inventory\RecallController::class, 'update'])->name('update');
            Route::post('{recall}/status', [\App\Http\Controllers\Inventory\RecallController::class, 'transition'])->name('transition');
            Route::post('{recall}/betroffene/{item}/status', [\App\Http\Controllers\Inventory\RecallController::class, 'itemStatus'])->name('items.status');
            Route::post('{recall}/anschreiben', [\App\Http\Controllers\Inventory\RecallController::class, 'notify'])->name('notify');
            // Behördenmeldung (MVP-945).
            Route::get('{recall}/behoerde', [\App\Http\Controllers\Inventory\RecallController::class, 'authorityForm'])->name('authority.edit');
            Route::put('{recall}/behoerde', [\App\Http\Controllers\Inventory\RecallController::class, 'updateAuthority'])->name('authority.update');
            Route::get('{recall}/behoerde/meldebogen', [\App\Http\Controllers\Inventory\RecallController::class, 'authorityPdf'])->name('authority.pdf');
            Route::post('{recall}/betroffene/{item}/reklamation', [\App\Http\Controllers\Inventory\RecallController::class, 'claim'])->name('items.claim');
        });

        // ── Notfall-/Krisenmanagement (Feature 070, module.crisis_management) ──
        Route::prefix('krisen')->name('crisis.')->group(function (): void {
            Route::get('/', [\App\Http\Controllers\Crisis\CrisisCaseController::class, 'index'])->name('index');
            Route::get('neu', [\App\Http\Controllers\Crisis\CrisisCaseController::class, 'create'])->name('create');
            Route::get('offline-mappe', [\App\Http\Controllers\Crisis\CrisisOfflineController::class, 'bundle'])->name('offline-bundle'); // MVP-914
            Route::get('statusseite', [\App\Http\Controllers\Crisis\CrisisStatusPageController::class, 'edit'])->name('status-page.edit'); // MVP-915
            Route::post('statusseite/token', [\App\Http\Controllers\Crisis\CrisisStatusPageController::class, 'rotate'])->name('status-page.rotate');
            Route::delete('statusseite/token', [\App\Http\Controllers\Crisis\CrisisStatusPageController::class, 'revoke'])->name('status-page.revoke');
            Route::patch('statusseite', [\App\Http\Controllers\Crisis\CrisisStatusPageController::class, 'toggle'])->name('status-page.toggle');
            Route::post('/', [\App\Http\Controllers\Crisis\CrisisCaseController::class, 'store'])->name('store');
            Route::post('stabsrollen', [\App\Http\Controllers\Crisis\CrisisCaseController::class, 'storeRole'])->name('roles.store');
            // BIA-Register (MVP-943) und BCM-Auswertung (MVP-944) — vor {case}.
            Route::get('bia', [\App\Http\Controllers\Crisis\CrisisBiaController::class, 'index'])->name('bia.index');
            Route::get('bia/neu', [\App\Http\Controllers\Crisis\CrisisBiaController::class, 'create'])->name('bia.create');
            Route::post('bia', [\App\Http\Controllers\Crisis\CrisisBiaController::class, 'store'])->name('bia.store');
            Route::post('bia/import', [\App\Http\Controllers\Crisis\CrisisBiaController::class, 'import'])->name('bia.import');
            Route::get('bia/{process}/bearbeiten', [\App\Http\Controllers\Crisis\CrisisBiaController::class, 'edit'])->name('bia.edit');
            Route::put('bia/{process}', [\App\Http\Controllers\Crisis\CrisisBiaController::class, 'update'])->name('bia.update');
            Route::get('bcm-bericht', [\App\Http\Controllers\Crisis\CrisisBcmReportController::class, 'index'])->name('bcm-report');
            Route::get('bcm-bericht/pdf', [\App\Http\Controllers\Crisis\CrisisBcmReportController::class, 'pdf'])->name('bcm-report.pdf');
            // Meldefristen der Organisation (MVP-1589) — vor {case}.
            Route::get('meldefristen', [\App\Http\Controllers\Crisis\CrisisDeadlineTemplateController::class, 'index'])->name('deadlines.index');
            Route::get('meldefristen/neu', [\App\Http\Controllers\Crisis\CrisisDeadlineTemplateController::class, 'create'])->name('deadlines.create');
            Route::post('meldefristen', [\App\Http\Controllers\Crisis\CrisisDeadlineTemplateController::class, 'store'])->name('deadlines.store');
            Route::post('meldefristen/uebernehmen', [\App\Http\Controllers\Crisis\CrisisDeadlineTemplateController::class, 'adopt'])->name('deadlines.adopt');
            Route::get('meldefristen/{template}/bearbeiten', [\App\Http\Controllers\Crisis\CrisisDeadlineTemplateController::class, 'edit'])->name('deadlines.edit');
            Route::put('meldefristen/{template}', [\App\Http\Controllers\Crisis\CrisisDeadlineTemplateController::class, 'update'])->name('deadlines.update');
            Route::post('meldefristen/{template}/aktiv', [\App\Http\Controllers\Crisis\CrisisDeadlineTemplateController::class, 'toggle'])->name('deadlines.toggle');
            Route::get('uebungen', [\App\Http\Controllers\Crisis\CrisisExerciseController::class, 'index'])->name('exercises.index');
            Route::get('uebungen/neu', [\App\Http\Controllers\Crisis\CrisisExerciseController::class, 'create'])->name('exercises.create');
            Route::post('uebungen', [\App\Http\Controllers\Crisis\CrisisExerciseController::class, 'store'])->name('exercises.store');
            Route::get('uebungen/{exercise}/dokumentieren', [\App\Http\Controllers\Crisis\CrisisExerciseController::class, 'documentForm'])->name('exercises.document.form');
            Route::post('uebungen/{exercise}/dokumentieren', [\App\Http\Controllers\Crisis\CrisisExerciseController::class, 'document'])->name('exercises.document');
            Route::get('{case}', [\App\Http\Controllers\Crisis\CrisisCaseController::class, 'show'])->name('show');
            Route::post('{case}/status', [\App\Http\Controllers\Crisis\CrisisCaseController::class, 'updateStatus'])->name('status');
            Route::post('{case}/aktivieren', [\App\Http\Controllers\Crisis\CrisisCaseController::class, 'activate'])->name('activate');
            Route::post('{case}/entwarnen', [\App\Http\Controllers\Crisis\CrisisCaseController::class, 'allClear'])->name('all-clear');
            Route::get('{case}/verwerfen', [\App\Http\Controllers\Crisis\CrisisCaseController::class, 'discardForm'])->name('discard.form'); // MVP-1517
            Route::post('{case}/verwerfen', [\App\Http\Controllers\Crisis\CrisisCaseController::class, 'discard'])->name('discard'); // MVP-1517
            Route::post('{case}/schliessen', [\App\Http\Controllers\Crisis\CrisisCaseController::class, 'close'])->name('close');
            Route::post('{case}/stab', [\App\Http\Controllers\Crisis\CrisisCaseController::class, 'assignTeam'])->name('team.store');
            Route::delete('{case}/stab/{assignment}', [\App\Http\Controllers\Crisis\CrisisCaseController::class, 'removeTeam'])->name('team.destroy');
            Route::post('{case}/alarm', [\App\Http\Controllers\Crisis\CrisisCaseController::class, 'alert'])->name('alert');
            Route::post('{case}/alarm/eskalieren', [\App\Http\Controllers\Crisis\CrisisCaseController::class, 'escalateAlert'])->name('alert.escalate');
            Route::post('{case}/stab/{assignment}/quittieren', [\App\Http\Controllers\Crisis\CrisisCaseController::class, 'acknowledge'])->name('team.acknowledge');
            Route::post('{case}/lagebericht', [\App\Http\Controllers\Crisis\CrisisCaseController::class, 'storeSituationReport'])->name('sitrep.store');
            Route::post('{case}/entscheidungen', [\App\Http\Controllers\Crisis\CrisisCaseController::class, 'storeDecision'])->name('decisions.store');
            Route::post('{case}/massnahmen', [\App\Http\Controllers\Crisis\CrisisCaseController::class, 'storeAction'])->name('actions.store');
            Route::put('{case}/massnahmen/{action}', [\App\Http\Controllers\Crisis\CrisisCaseController::class, 'updateAction'])->name('actions.update');
            Route::put('{case}/massnahmen/{action}/vorgaenger', [\App\Http\Controllers\Crisis\CrisisCaseController::class, 'updateActionPredecessor'])->name('actions.predecessor');
            Route::post('{case}/kommunikation', [\App\Http\Controllers\Crisis\CrisisCaseController::class, 'storeCommunication'])->name('communications.store');
            Route::post('{case}/kommunikation/{communication}/freigeben', [\App\Http\Controllers\Crisis\CrisisCaseController::class, 'approveCommunication'])->name('communications.approve');
            Route::post('{case}/kommunikation/{communication}/gesendet', [\App\Http\Controllers\Crisis\CrisisCaseController::class, 'markCommunicationSent'])->name('communications.sent');
            Route::post('{case}/bcm', [\App\Http\Controllers\Crisis\CrisisCaseController::class, 'storeContinuityImpact'])->name('bcm.store');
            Route::post('{case}/bcm/aus-bia', [\App\Http\Controllers\Crisis\CrisisBiaController::class, 'adopt'])->name('bcm.adopt'); // MVP-943
            Route::put('{case}/bcm/{impact}', [\App\Http\Controllers\Crisis\CrisisCaseController::class, 'updateContinuityImpact'])->name('bcm.update');
            Route::get('{case}/verknuepfungen/neu', [\App\Http\Controllers\Crisis\CrisisCaseController::class, 'linkForm'])->name('links.create'); // MVP-1605
            Route::post('{case}/verknuepfungen', [\App\Http\Controllers\Crisis\CrisisCaseController::class, 'addLink'])->name('links.store');
            // Krisenraum (MVP-963).
            Route::post('{case}/raum/anwesenheit', [\App\Http\Controllers\Crisis\CrisisRoomController::class, 'heartbeat'])->name('room.heartbeat');
            Route::post('{case}/raum/lagepunkte', [\App\Http\Controllers\Crisis\CrisisRoomController::class, 'storePoint'])->name('room.points.store');
            Route::delete('raum/lagepunkte/{point}', [\App\Http\Controllers\Crisis\CrisisRoomController::class, 'destroyPoint'])->name('room.points.destroy');
            Route::post('{case}/nachbereitung', [\App\Http\Controllers\Crisis\CrisisCaseController::class, 'storeReview'])->name('review.store');
        });

        // ── Investitionsplanung (Feature 069, module.investments) ─────
        Route::prefix('investitionen')->name('investments.')->group(function (): void {
            Route::get('/', [\App\Http\Controllers\Investments\InvestmentController::class, 'index'])->name('index');
            Route::get('neu', [\App\Http\Controllers\Investments\InvestmentController::class, 'create'])->name('create');
            Route::post('/', [\App\Http\Controllers\Investments\InvestmentController::class, 'store'])->name('store');
            Route::post('kostenstellen', [\App\Http\Controllers\Investments\InvestmentController::class, 'storeCostCenter'])->name('cost-centers.store');
            Route::get('bericht', [\App\Http\Controllers\Investments\InvestmentsReportController::class, 'index'])->name('report');
            // Investitionsprogramme (MVP-927) — vor {case}, damit „programme“ nicht als Akte gebunden wird.
            Route::get('lieferantenbewertung', [\App\Http\Controllers\Investments\InvestmentSupplierRatingController::class, 'index'])->name('supplier-ratings.index'); // MVP-928
            // Strategische Ziele (MVP-942).
            Route::get('ziele', [\App\Http\Controllers\Investments\StrategicObjectiveController::class, 'index'])->name('objectives.index');
            Route::get('ziele/neu', [\App\Http\Controllers\Investments\StrategicObjectiveController::class, 'create'])->name('objectives.create');
            Route::post('ziele', [\App\Http\Controllers\Investments\StrategicObjectiveController::class, 'store'])->name('objectives.store');
            Route::get('ziele/{objective}', [\App\Http\Controllers\Investments\StrategicObjectiveController::class, 'show'])->name('objectives.show');
            Route::get('ziele/{objective}/bearbeiten', [\App\Http\Controllers\Investments\StrategicObjectiveController::class, 'edit'])->name('objectives.edit');
            Route::put('ziele/{objective}', [\App\Http\Controllers\Investments\StrategicObjectiveController::class, 'update'])->name('objectives.update');
            // Investitionsvorschläge (MVP-936).
            Route::get('vorschlag', [\App\Http\Controllers\Investments\InvestmentProposalController::class, 'create'])->name('proposals.create');
            Route::post('vorschlag', [\App\Http\Controllers\Investments\InvestmentProposalController::class, 'store'])->name('proposals.store');
            Route::get('vorschlag/link', [\App\Http\Controllers\Investments\InvestmentProposalController::class, 'link'])->name('proposals.link');
            Route::post('vorschlag/link', [\App\Http\Controllers\Investments\InvestmentProposalController::class, 'rotate'])->name('proposals.rotate');
            Route::patch('vorschlag/link', [\App\Http\Controllers\Investments\InvestmentProposalController::class, 'toggle'])->name('proposals.toggle');
            Route::delete('vorschlag/link', [\App\Http\Controllers\Investments\InvestmentProposalController::class, 'revoke'])->name('proposals.revoke');
            Route::get('programme', [\App\Http\Controllers\Investments\InvestmentProgramController::class, 'index'])->name('programs.index');
            Route::get('programme/neu', [\App\Http\Controllers\Investments\InvestmentProgramController::class, 'create'])->name('programs.create');
            Route::post('programme', [\App\Http\Controllers\Investments\InvestmentProgramController::class, 'store'])->name('programs.store');
            Route::get('programme/{program}', [\App\Http\Controllers\Investments\InvestmentProgramController::class, 'show'])->name('programs.show');
            Route::get('programme/{program}/bearbeiten', [\App\Http\Controllers\Investments\InvestmentProgramController::class, 'edit'])->name('programs.edit');
            Route::put('programme/{program}', [\App\Http\Controllers\Investments\InvestmentProgramController::class, 'update'])->name('programs.update');
            Route::put('programme/{program}/budgets', [\App\Http\Controllers\Investments\InvestmentProgramController::class, 'budgets'])->name('programs.budgets');
            Route::post('programme/{program}/status', [\App\Http\Controllers\Investments\InvestmentProgramController::class, 'status'])->name('programs.status');
            Route::get('{case}', [\App\Http\Controllers\Investments\InvestmentController::class, 'show'])->name('show');
            Route::post('{case}/lieferantenbewertung', [\App\Http\Controllers\Investments\InvestmentSupplierRatingController::class, 'store'])->name('supplier-ratings.store');
            Route::get('{case}/bearbeiten', [\App\Http\Controllers\Investments\InvestmentController::class, 'edit'])->name('edit');
            Route::put('{case}', [\App\Http\Controllers\Investments\InvestmentController::class, 'update'])->name('update');
            Route::delete('{case}', [\App\Http\Controllers\Investments\InvestmentController::class, 'destroy'])->name('destroy');
            Route::post('{case}/status', [\App\Http\Controllers\Investments\InvestmentController::class, 'updateStatus'])->name('status');
            Route::post('{case}/varianten', [\App\Http\Controllers\Investments\InvestmentController::class, 'addOption'])->name('options.store');
            Route::post('{case}/varianten/{option}/empfehlen', [\App\Http\Controllers\Investments\InvestmentController::class, 'recommendOption'])->name('options.recommend');
            Route::delete('{case}/varianten/{option}', [\App\Http\Controllers\Investments\InvestmentController::class, 'removeOption'])->name('options.destroy');
            // Finanzierungsvergleich (MVP-907).
            Route::get('{case}/varianten/{option}/finanzierung', [\App\Http\Controllers\Investments\InvestmentFinancingController::class, 'show'])->name('options.financing');
            Route::post('{case}/varianten/{option}/finanzierung', [\App\Http\Controllers\Investments\InvestmentFinancingController::class, 'store'])->name('options.financing.store');
            Route::delete('{case}/varianten/{option}/finanzierung/{variant}', [\App\Http\Controllers\Investments\InvestmentFinancingController::class, 'destroy'])->name('options.financing.destroy');
            Route::post('{case}/budget', [\App\Http\Controllers\Investments\InvestmentController::class, 'submitBudget'])->name('budget.submit');
            Route::post('{case}/budget/{budgetRequest}/freigeben', [\App\Http\Controllers\Investments\InvestmentController::class, 'approveBudget'])->name('budget.approve');
            Route::post('{case}/budget/{budgetRequest}/ablehnen', [\App\Http\Controllers\Investments\InvestmentController::class, 'rejectBudget'])->name('budget.reject');
            Route::post('{case}/verknuepfungen', [\App\Http\Controllers\Investments\InvestmentController::class, 'addLink'])->name('links.store');
            Route::post('{case}/ist-werte', [\App\Http\Controllers\Investments\InvestmentController::class, 'addActual'])->name('actuals.store');
            Route::post('{case}/abweichungen', [\App\Http\Controllers\Investments\InvestmentController::class, 'addDeviation'])->name('deviations.store');
            Route::post('{case}/abweichungen/{deviation}/entscheiden', [\App\Http\Controllers\Investments\InvestmentController::class, 'decideDeviation'])->name('deviations.decide');
            Route::post('{case}/abweichungen/{deviation}/nachtrag', [\App\Http\Controllers\Investments\InvestmentController::class, 'supplementBudget'])->name('budget.supplement');
            Route::post('{case}/nachbewertung', [\App\Http\Controllers\Investments\InvestmentController::class, 'storeReview'])->name('review.store');
            // Als Anlage übernehmen (MVP-909).
            Route::get('{case}/anlage', [\App\Http\Controllers\Investments\InvestmentCapitalizeController::class, 'create'])->name('capitalize.create');
            Route::post('{case}/anlage', [\App\Http\Controllers\Investments\InvestmentCapitalizeController::class, 'store'])->name('capitalize.store');
        });

        // ── Angebote (Feature 066, MVP-170) ───────────────────────────
        Route::prefix('angebote')->name('quotes.')->group(function (): void {
            // MVP-549: Bestandsroute → Feed mit vorgesetztem Tab.
            Route::get('/', [\App\Http\Controllers\Billing\DocumentFeedController::class, 'fromQuotes'])->name('index');
            // Nachfass-Arbeitsliste (Feature 112, MVP-601) — VOR {quote},
            // sonst schluckt die Show-Route den Pfad als Angebots-Sqid.
            Route::get('nachfassen', [\App\Http\Controllers\Sales\QuoteFollowUpController::class, 'index'])->name('follow-ups.index');
            // Trefferquote (Feature 112, MVP-998) — ebenfalls VOR {quote}.
            Route::get('trefferquote', [\App\Http\Controllers\Sales\QuoteWinRateController::class, 'index'])->name('win-rate');
            Route::get('{quote}/nachfassen/dialog', [\App\Http\Controllers\Sales\QuoteFollowUpController::class, 'dialog'])->name('follow-ups.dialog');
            Route::post('{quote}/nachfassen', [\App\Http\Controllers\Sales\QuoteFollowUpController::class, 'store'])->name('follow-ups.store');
            Route::get('{quote}/nachfass-termin', [\App\Http\Controllers\Sales\QuoteFollowUpController::class, 'scheduleDialog'])->name('follow-ups.schedule-dialog');
            Route::post('{quote}/nachfass-termin', [\App\Http\Controllers\Sales\QuoteFollowUpController::class, 'schedule'])->name('follow-ups.schedule');
            Route::get('neu', [\App\Http\Controllers\Sales\QuoteController::class, 'create'])->name('create');
            Route::post('/', [\App\Http\Controllers\Sales\QuoteController::class, 'store'])->name('store');
            Route::get('{quote}', [\App\Http\Controllers\Sales\QuoteController::class, 'show'])->name('show');
            Route::delete('{quote}', [\App\Http\Controllers\Sales\QuoteController::class, 'destroy'])->name('destroy');
            // MVP-650: Angebots-PDF (Design-Pipeline).
            Route::get('{quote}/pdf', [\App\Http\Controllers\Sales\QuoteController::class, 'pdf'])->name('pdf');
            // Feature 128 (MVP-692): PDF-Mailversand — getrennt vom Annahme-Token-Flow (quotes.send).
            Route::get('{quote}/mail', [\App\Http\Controllers\Document\DocumentMailController::class, 'quoteForm'])->name('mail.form');
            Route::post('{quote}/mail', [\App\Http\Controllers\Document\DocumentMailController::class, 'quoteSend'])->name('mail');
            // Belegtexte (Feature 186, MVP-2009).
            Route::get('{quote}/texte', [\App\Http\Controllers\Invoicing\DocumentTextController::class, 'quoteForm'])->name('texts.form');
            Route::put('{quote}/texte', [\App\Http\Controllers\Invoicing\DocumentTextController::class, 'quoteUpdate'])->name('texts.update');
            // Phase 145 (MVP-1162): Auftragsbestätigung als eigener Beleg.
            Route::post('{quote}/auftragsbestaetigung', [\App\Http\Controllers\Sales\OrderConfirmationController::class, 'store'])->name('order-confirmation.store');
            Route::post('{quote}/freigeben', [\App\Http\Controllers\Sales\QuoteController::class, 'approve'])->name('approve');
            Route::post('{quote}/versenden', [\App\Http\Controllers\Sales\QuoteController::class, 'send'])->name('send');
            Route::post('{quote}/entscheiden', [\App\Http\Controllers\Sales\QuoteController::class, 'decide'])->name('decide');
            Route::post('{quote}/neue-version', [\App\Http\Controllers\Sales\QuoteController::class, 'newVersion'])->name('new-version');
            Route::post('{quote}/ueberfuehren', [\App\Http\Controllers\Sales\QuoteController::class, 'convert'])->name('convert');
            // MVP-1124: im Buchhaltungsprogramm abgerechnet (Belegkette).
            Route::get('{quote}/extern-abgerechnet', [\App\Http\Controllers\Sales\QuoteExternalInvoiceController::class, 'form'])->name('external-invoice.form');
            Route::post('{quote}/extern-abgerechnet', [\App\Http\Controllers\Sales\QuoteExternalInvoiceController::class, 'store'])->name('external-invoice.store');
            Route::delete('{quote}/extern-abgerechnet', [\App\Http\Controllers\Sales\QuoteExternalInvoiceController::class, 'destroy'])->name('external-invoice.destroy');
            Route::get('{quote}/positionen/neu', [\App\Http\Controllers\Sales\QuoteController::class, 'itemForm'])->name('items.create');
            Route::post('{quote}/positionen', [\App\Http\Controllers\Sales\QuoteController::class, 'addItem'])->name('items.store');
            Route::get('{quote}/positionen/{item}/bearbeiten', [\App\Http\Controllers\Sales\QuoteController::class, 'itemForm'])->name('items.edit');
            Route::put('{quote}/positionen/{item}', [\App\Http\Controllers\Sales\QuoteController::class, 'updateItem'])->name('items.update');
            Route::delete('{quote}/positionen/{item}', [\App\Http\Controllers\Sales\QuoteController::class, 'removeItem'])->name('items.destroy');
            // MVP-1055: Zuschlag auf Einzelpreise verteilen (nur Entwurf).
            Route::get('{quote}/zuschlag', [\App\Http\Controllers\Sales\QuoteController::class, 'markupForm'])->name('markup.form');
            Route::post('{quote}/zuschlag', [\App\Http\Controllers\Sales\QuoteController::class, 'applyMarkup'])->name('markup');
        });

        // ── Auftragsbestätigung (Phase 145, MVP-1162) ───────────────────────────
        Route::prefix('auftragsbestaetigungen')->name('order-confirmations.')->group(function (): void {
            Route::get('{orderConfirmation}', [\App\Http\Controllers\Sales\OrderConfirmationController::class, 'show'])->name('show');
            Route::get('{orderConfirmation}/texte', [\App\Http\Controllers\Invoicing\DocumentTextController::class, 'orderConfirmationForm'])->name('texts.form');
            Route::put('{orderConfirmation}/texte', [\App\Http\Controllers\Invoicing\DocumentTextController::class, 'orderConfirmationUpdate'])->name('texts.update');
            Route::post('{orderConfirmation}/bestaetigen', [\App\Http\Controllers\Sales\OrderConfirmationController::class, 'confirm'])->name('confirm');
            Route::post('{orderConfirmation}/stornieren', [\App\Http\Controllers\Sales\OrderConfirmationController::class, 'cancel'])->name('cancel');
            Route::get('{orderConfirmation}/pdf', [\App\Http\Controllers\Sales\OrderConfirmationController::class, 'pdf'])->name('pdf');
            Route::get('{orderConfirmation}/mail', [\App\Http\Controllers\Document\DocumentMailController::class, 'orderConfirmationForm'])->name('mail.form');
            Route::post('{orderConfirmation}/mail', [\App\Http\Controllers\Document\DocumentMailController::class, 'orderConfirmationSend'])->name('mail');
            Route::post('{orderConfirmation}/lieferschein', [\App\Http\Controllers\Billing\DeliveryNoteController::class, 'store'])->name('delivery-note.store');
        });

        // ── Lieferschein (Phase 145, MVP-1163) ──────────────────────────────────
        Route::prefix('lieferscheine')->name('delivery-notes.')->group(function (): void {
            Route::get('{deliveryNote}', [\App\Http\Controllers\Billing\DeliveryNoteController::class, 'show'])->name('show');
            Route::get('{deliveryNote}/bearbeiten', [\App\Http\Controllers\Billing\DeliveryNoteController::class, 'edit'])->name('edit');
            Route::put('{deliveryNote}', [\App\Http\Controllers\Billing\DeliveryNoteController::class, 'update'])->name('update');
            Route::get('{deliveryNote}/texte', [\App\Http\Controllers\Invoicing\DocumentTextController::class, 'deliveryNoteForm'])->name('texts.form');
            Route::put('{deliveryNote}/texte', [\App\Http\Controllers\Invoicing\DocumentTextController::class, 'deliveryNoteUpdate'])->name('texts.update');
            Route::post('{deliveryNote}/ausliefern', [\App\Http\Controllers\Billing\DeliveryNoteController::class, 'deliver'])->name('deliver');
            Route::post('{deliveryNote}/stornieren', [\App\Http\Controllers\Billing\DeliveryNoteController::class, 'cancel'])->name('cancel');
            Route::get('{deliveryNote}/pdf', [\App\Http\Controllers\Billing\DeliveryNoteController::class, 'pdf'])->name('pdf');
            Route::get('{deliveryNote}/mail', [\App\Http\Controllers\Document\DocumentMailController::class, 'deliveryNoteForm'])->name('mail.form');
            Route::post('{deliveryNote}/mail', [\App\Http\Controllers\Document\DocumentMailController::class, 'deliveryNoteSend'])->name('mail');
        });

        // ── Faktura-Übergabe (Feature 045, Teil B) ──────────────────────────────
        // Routen MÜSSEN finance.* heißen (Plan-Gating 'finance.*' → module.finance
        // in config/plans.php). Autorisierung über BillingTransferPolicy.
        Route::prefix('finanzen/uebergaben')->name('finance.transfers.')->group(function (): void {
            Route::get('/', [\App\Http\Controllers\Finance\FinanceTransferController::class, 'index'])->name('index');
            Route::get('neu', [\App\Http\Controllers\Finance\FinanceTransferController::class, 'create'])->name('create');
            Route::post('/', [\App\Http\Controllers\Finance\FinanceTransferController::class, 'store'])->name('store');
            Route::post('sammelanlage', [\App\Http\Controllers\Finance\FinanceTransferController::class, 'bulkStore'])->name('bulk-store');
            Route::post('aus-zeiten', [\App\Http\Controllers\Finance\FinanceTransferController::class, 'storeFromEntries'])->name('from-entries');
            Route::post('sammelbestaetigung', [\App\Http\Controllers\Finance\FinanceTransferController::class, 'bulkConfirm'])->name('bulk-confirm');
            Route::get('{transfer}', [\App\Http\Controllers\Finance\FinanceTransferController::class, 'show'])->name('show');
            Route::post('{transfer}/bestaetigen', [\App\Http\Controllers\Finance\FinanceTransferController::class, 'confirm'])->name('confirm');
            Route::post('{transfer}/uebertragen', [\App\Http\Controllers\Finance\FinanceTransferController::class, 'execute'])->name('execute');
            Route::post('{transfer}/verwerfen', [\App\Http\Controllers\Finance\FinanceTransferController::class, 'void'])->name('void');
            // Storno eines übergebenen Nachweises: gibt die Quellen wieder frei.
            Route::post('{transfer}/stornieren', [\App\Http\Controllers\Finance\FinanceTransferController::class, 'cancel'])->name('cancel');
            // Rechnungstexte des Belegs (MVP-491).
            Route::patch('{transfer}/texte', [\App\Http\Controllers\Finance\FinanceTransferController::class, 'updateTexts'])->name('texts.update');
            // Positions-Aktionen: entfernen, verschieben, zusammenfassen (MVP-492).
            Route::delete('{transfer}/positionen/{position}', [\App\Http\Controllers\Finance\TransferPositionController::class, 'destroy'])->name('positions.destroy');
            Route::post('{transfer}/positionen/{position}/verschieben', [\App\Http\Controllers\Finance\TransferPositionController::class, 'move'])->name('positions.move');
            Route::post('{transfer}/positionen/zusammenfassen', [\App\Http\Controllers\Finance\TransferPositionController::class, 'merge'])->name('positions.merge');
            // Korrektur-Übergabe zu einem übergebenen Nachweis (MVP-490).
            Route::post('{transfer}/korrigieren', [\App\Http\Controllers\Finance\FinanceTransferController::class, 'correct'])->name('correct');
            Route::get('{transfer}/download', [\App\Http\Controllers\Finance\FinanceTransferController::class, 'download'])->name('download');
            // Leistungsnachweis der übergebenen Zeiten zum Hochladen im Buchhaltungsprogramm (Feature 196).
            Route::get('{transfer}/leistungsnachweis', [\App\Http\Controllers\Finance\FinanceTransferController::class, 'activityReport'])->name('activity-report');
            // Extern ausgestellte Rechnung zum Nachweis: abrufen, weitere zuordnen (Feature 196).
            Route::post('{transfer}/externe-rechnung', [\App\Http\Controllers\Finance\ExternalInvoiceController::class, 'storeForTransfer'])->name('external-invoice');
            Route::get('{transfer}/externe-rechnung/zuordnen', [\App\Http\Controllers\Finance\ExternalInvoiceController::class, 'linkForm'])->name('external-invoice.link.form');
            Route::post('{transfer}/externe-rechnung/zuordnen', [\App\Http\Controllers\Finance\ExternalInvoiceController::class, 'link'])->name('external-invoice.link');
            // Eingefrorene Positionen prüfen/bearbeiten (MVP-487/488).
            Route::patch('{transfer}/positionen/{position}', [\App\Http\Controllers\Finance\TransferPositionController::class, 'update'])->name('positions.update');
            Route::post('{transfer}/positionen/{position}/ki-text', [\App\Http\Controllers\Finance\TransferPositionController::class, 'suggest'])->name('positions.suggest');
            Route::post('{transfer}/positionen/ki-text', [\App\Http\Controllers\Finance\TransferPositionController::class, 'suggestAll'])->name('positions.suggest-all');
        });

        // ── Extern ausgestellte Rechnungen mit Nachweisen und WorkDiary-Versand (Feature 196) ──
        Route::prefix('finanzen/externe-rechnungen')->name('finance.external-invoices.')->group(function (): void {
            $c = \App\Http\Controllers\Finance\ExternalInvoiceController::class;
            $d = \App\Http\Controllers\Finance\ExternalInvoiceDocumentController::class;
            Route::post('versand/{package}/wiederholen', [$c, 'retry'])->name('packages.retry');
            Route::post('versand/{package}/erneut', [$c, 'redeliver'])->name('packages.redeliver');
            Route::post('versand/{package}/klaeren', [$c, 'resolve'])->name('packages.resolve');
            Route::get('versand/{package}/datei/{index}', [$c, 'packageFile'])->whereNumber('index')->name('packages.file');
            Route::get('{externalInvoice}', [$c, 'show'])->name('show');
            Route::post('{externalInvoice}/abrufen', [$c, 'refresh'])->name('refresh');
            Route::post('{externalInvoice}/original', [$c, 'refetchOriginal'])->name('original.refetch');
            Route::get('{externalInvoice}/original', [$c, 'original'])->name('original');
            Route::delete('{externalInvoice}/zuordnung/{position}', [$c, 'unassign'])->name('unassign');
            Route::post('{externalInvoice}/abgleich', [$c, 'reconcile'])->name('reconcile');
            Route::get('{externalInvoice}/versenden', [$c, 'sendForm'])->name('send.form');
            Route::post('{externalInvoice}/versenden', [$c, 'send'])->name('send');
            Route::get('{externalInvoice}/nachweise/hochladen', [$d, 'uploadForm'])->name('documents.upload.form');
            Route::post('{externalInvoice}/nachweise/hochladen', [$d, 'upload'])->name('documents.upload');
            Route::get('{externalInvoice}/nachweise/link', [$d, 'linkForm'])->name('documents.link.form');
            Route::post('{externalInvoice}/nachweise/link', [$d, 'link'])->name('documents.link');
            Route::post('{externalInvoice}/nachweise/leistungsnachweis', [$d, 'generate'])->name('documents.generate');
            Route::post('{externalInvoice}/nachweise/{document}/verschieben', [$d, 'move'])->name('documents.move');
            Route::get('{externalInvoice}/nachweise/{document}/download', [$d, 'download'])->name('documents.download');
            Route::delete('{externalInvoice}/nachweise/{document}', [$d, 'destroy'])->name('documents.destroy');
        });

        // ── Offene Zeiten (MVP-460): Buchhaltungs-Arbeitsliste unabgerechneter
        // Zeiten. Routen MÜSSEN finance.* heißen (Plan-Gating 'finance.*' →
        // module.finance). Sicht-Gate: timeEntry.viewAny (im Controller).
        Route::prefix('finanzen/offene-zeiten')->name('finance.open-times.')->group(function (): void {
            Route::get('/', [\App\Http\Controllers\Finance\OpenTimesController::class, 'index'])->name('index');
            Route::get('export', [\App\Http\Controllers\Finance\OpenTimesController::class, 'export'])->name('export');
            // Altbestand-Abschluss: offene Zeiten bis Stichtag als abgerechnet markieren.
            Route::get('abgerechnet-markieren', [\App\Http\Controllers\Finance\OpenTimesController::class, 'markBilledDialog'])->name('mark-billed-dialog');
            Route::post('abgerechnet-markieren', [\App\Http\Controllers\Finance\OpenTimesController::class, 'markBilled'])->name('mark-billed');
        });

        // ── Mahnlauf (Feature 127, MVP-691 — Vollscan H8): Cockpit über
        // fällige Mahnstufen lokal geführter Rechnungen + Sammelmahnung.
        // Routen MÜSSEN finance.* heißen (Plan-Gating 'finance.*' →
        // module.finance); Recht: canManageBilling (im Controller, wie dun).
        Route::prefix('finanzen/mahnlauf')->name('finance.dunning.')->group(function (): void {
            Route::get('/', [\App\Http\Controllers\Finance\DunningRunController::class, 'index'])->name('index');
            Route::post('/', [\App\Http\Controllers\Finance\DunningRunController::class, 'run'])->name('run');
        });

        // ── Zahlungsabgleich (Feature 045, Priorität 3 / Phase 4) ───────────────
        // Routen MÜSSEN finance.* heißen (Plan-Gating 'finance.*' → module.finance).
        // Autorisierung über die Bank*-Policies (finance.payment.import/reconcile).
        Route::prefix('finanzen/zahlungsabgleich')->name('finance.reconciliation.')->group(function (): void {
            Route::get('/', [\App\Http\Controllers\Finance\PaymentReconciliationController::class, 'index'])->name('index');
            Route::get('import', [\App\Http\Controllers\Finance\PaymentReconciliationController::class, 'create'])->name('create');
            Route::post('import', [\App\Http\Controllers\Finance\PaymentReconciliationController::class, 'upload'])->name('upload');
            Route::get('{statement}', [\App\Http\Controllers\Finance\PaymentReconciliationController::class, 'show'])->name('show');
            Route::get('{statement}/download', [\App\Http\Controllers\Finance\PaymentReconciliationController::class, 'download'])->name('download');
            // Freie Belegsuche beim Einzelumsatz (MVP-1557).
            Route::get('umsatz/{transaction}/zuordnen', [\App\Http\Controllers\Finance\PaymentReconciliationController::class, 'assignForm'])->name('assign-form');
            Route::post('umsatz/{transaction}/bestaetigen', [\App\Http\Controllers\Finance\PaymentReconciliationController::class, 'confirm'])->name('confirm');
            Route::post('umsatz/{transaction}/ignorieren', [\App\Http\Controllers\Finance\PaymentReconciliationController::class, 'ignore'])->name('ignore');
            Route::post('umsatz/{transaction}/nicht-zuordenbar', [\App\Http\Controllers\Finance\PaymentReconciliationController::class, 'unassignable'])->name('unassignable');
            // Lastschrift-Rückläufer (MVP-334): Original-Zuordnung GoBD-konform kompensieren.
            Route::post('umsatz/{transaction}/ruecklaeufer', [\App\Http\Controllers\Finance\PaymentReconciliationController::class, 'processReturn'])->name('return');
            Route::delete('zuordnung/{allocation}', [\App\Http\Controllers\Finance\PaymentReconciliationController::class, 'unmatch'])->name('unmatch');
        });

        // ── Reselling-Register (Feature 152, MVP-758): Abos mit Halter, Laufzeit,
        // Preisen und geplanten Abrechnungsperioden. ──
        Route::prefix('finanzen/abos')->name('finance.resale.')->group(function (): void {
            // „neu" vor dem Sqid-Parameter, sonst fängt {subscription} den Dialog ab.
            Route::get('neu', [\App\Http\Controllers\Reselling\ResaleSubscriptionController::class, 'create'])->name('create')->middleware('can:reselling.manage');
            Route::middleware('can:reselling.manage')->group(function (): void {
                Route::get('import', [\App\Http\Controllers\Reselling\ResaleSubscriptionController::class, 'importCreate'])->name('import.create');
                Route::get('import/vorlage.csv', [\App\Http\Controllers\Reselling\ResaleSubscriptionController::class, 'importTemplate'])->name('import.template');
                // Import mit Vorschau (Feature 185, MVP-1418): Hochladen zeigt neu/geändert/entfallen, Übernahme erst nach Bestätigung.
                Route::post('import', [\App\Http\Controllers\Reselling\ResaleSubscriptionController::class, 'importStore'])->name('import.store');
                Route::post('import/uebernehmen', [\App\Http\Controllers\Reselling\ResaleSubscriptionController::class, 'importCommit'])->name('import.commit');
                Route::post('import/verwerfen', [\App\Http\Controllers\Reselling\ResaleSubscriptionController::class, 'importDiscard'])->name('import.discard');
                Route::get('inbox', [\App\Http\Controllers\Reselling\ResaleSubscriptionController::class, 'inbox'])->name('inbox');
                Route::get('inbox/zuordnen', [\App\Http\Controllers\Reselling\ResaleSubscriptionController::class, 'assignCreate'])->name('inbox.assign');
                Route::post('inbox/zuordnen', [\App\Http\Controllers\Reselling\ResaleSubscriptionController::class, 'assignStore'])->name('inbox.store');
                // Arbeitsliste der Abo-Ketten (MVP-1755) — fester Pfad vor {subscription}.
                Route::get('ketten/liste', [\App\Http\Controllers\Reselling\ResaleSubscriptionController::class, 'chainIndex'])->name('chain.index');
                Route::post('ketten/liste', [\App\Http\Controllers\Reselling\ResaleSubscriptionController::class, 'chainBulk'])->name('chain.bulk');
                // Sammelzuordnung des Halters aus der Liste (Nachbesserung 2026-10-27) — fester Pfad, {subscription} ist einsegmentig.
                Route::get('liste/sammel/zuordnen', [\App\Http\Controllers\Reselling\ResaleSubscriptionController::class, 'bulkAssignCreate'])->name('subscriptions.bulk.assign.create');
                Route::post('liste/sammel/zuordnen', [\App\Http\Controllers\Reselling\ResaleSubscriptionController::class, 'bulkAssignStore'])->name('subscriptions.bulk.assign');
                // Perioden und Rechnungsbezüge (MVP-761)
                Route::post('perioden/vorschlaege', [\App\Http\Controllers\Reselling\ResalePeriodController::class, 'propose'])->name('periods.propose');
                // Sammelaktionen (Feature 185, MVP-1415) — feste Pfade vor {period}.
                Route::post('perioden/sammel/bestaetigen', [\App\Http\Controllers\Reselling\ResalePeriodController::class, 'bulkConfirm'])->name('periods.bulk.confirm');
                Route::get('perioden/sammel/verzichten', [\App\Http\Controllers\Reselling\ResalePeriodController::class, 'bulkWaiveCreate'])->name('periods.bulk.waive.create');
                Route::post('perioden/sammel/verzichten', [\App\Http\Controllers\Reselling\ResalePeriodController::class, 'bulkWaive'])->name('periods.bulk.waive');
                // Einkaufspreise dem Anbieterpreis nachziehen (Phase 175).
                Route::get('preise/anbieterpreis', [\App\Http\Controllers\Reselling\ResaleReportController::class, 'providerPricesCreate'])->name('prices.provider.create');
                Route::post('preise/anbieterpreis', [\App\Http\Controllers\Reselling\ResaleReportController::class, 'providerPricesStore'])->name('prices.provider.store');
                // Positionen ohne Abo bewusst ausblenden (Phase 163, MVP-1432) — feste Pfade vor {period}.
                Route::post('perioden/positionen/ignorieren', [\App\Http\Controllers\Reselling\ResalePeriodController::class, 'ignoreLine'])->name('periods.unlinked.ignore');
                Route::delete('perioden/positionen/{ignored}', [\App\Http\Controllers\Reselling\ResalePeriodController::class, 'restoreLine'])->name('periods.unlinked.restore');
                Route::post('perioden/{period}/bestaetigen', [\App\Http\Controllers\Reselling\ResalePeriodController::class, 'confirm'])->name('periods.confirm');
                Route::get('perioden/{period}/verzichten', [\App\Http\Controllers\Reselling\ResalePeriodController::class, 'waiveCreate'])->name('periods.waive.create');
                Route::post('perioden/{period}/verzichten', [\App\Http\Controllers\Reselling\ResalePeriodController::class, 'waive'])->name('periods.waive');
                Route::post('perioden/{period}/oeffnen', [\App\Http\Controllers\Reselling\ResalePeriodController::class, 'reopen'])->name('periods.reopen');
                Route::post('perioden/{period}/abweichung', [\App\Http\Controllers\Reselling\ResalePeriodController::class, 'deviationStore'])->name('periods.deviation.store');
                Route::get('perioden/{period}/bezug', [\App\Http\Controllers\Reselling\ResalePeriodController::class, 'linkCreate'])->name('periods.link.create');
                Route::post('perioden/{period}/bezug', [\App\Http\Controllers\Reselling\ResalePeriodController::class, 'linkStore'])->name('periods.link.store');
                // Mehrere Bezüge auf einmal lösen (MVP-1784) — fester Pfad vor {link}.
                Route::post('bezuege/loesen', [\App\Http\Controllers\Reselling\ResalePeriodController::class, 'linkBulkDestroy'])->name('links.bulk-destroy');
                Route::delete('bezuege/{link}', [\App\Http\Controllers\Reselling\ResalePeriodController::class, 'linkDestroy'])->name('links.destroy');
                // Prüffall „zeitlich unpassend" (Feature 185): Bezug auf eine andere Periode desselben Abos verschieben.
                Route::post('bezuege/{link}/verschieben', [\App\Http\Controllers\Reselling\ResalePeriodController::class, 'linkMove'])->name('links.move');
                Route::post('{subscription}/bezug', [\App\Http\Controllers\Reselling\ResalePeriodController::class, 'quickLink'])->name('links.quick');
            });
            Route::get('perioden', [\App\Http\Controllers\Reselling\ResalePeriodController::class, 'index'])->name('periods.index')->middleware('can:reselling.view');
            // Abgleich je Rechnungsempfänger: Perioden aller Abos gegen die Lizenzpositionen seiner Rechnungen.
            Route::get('abgleich', [\App\Http\Controllers\Reselling\ResaleReconcileController::class, 'index'])->name('reconcile.index')->middleware('can:reselling.view');
            // Arbeitsliste (Phase 165, MVP-1445): nächster offener Empfänger — fester Pfad vor {customer}.
            Route::get('abgleich/weiter', [\App\Http\Controllers\Reselling\ResaleReconcileController::class, 'next'])->name('reconcile.next')->middleware('can:reselling.view');
            Route::get('abgleich/{customer}', [\App\Http\Controllers\Reselling\ResaleReconcileController::class, 'show'])->name('reconcile.show')->middleware('can:reselling.view');
            Route::get('abgleich/{customer}/korrekturblatt.xlsx', [\App\Http\Controllers\Reselling\ResaleReportController::class, 'correction'])->name('reconcile.correction')->middleware('can:reselling.view');
            Route::post('abgleich/{customer}/bezug', [\App\Http\Controllers\Reselling\ResaleReconcileController::class, 'assign'])->name('reconcile.assign')->middleware('can:reselling.manage');
            // Rechnung ohne passende Periode einer gewählten Periode zuordnen (Phase 168, MVP-1462).
            Route::get('abgleich/{customer}/position', [\App\Http\Controllers\Reselling\ResaleReconcileController::class, 'lineCreate'])->name('reconcile.line.create')->middleware('can:reselling.manage');
            Route::post('abgleich/{customer}/halter', [\App\Http\Controllers\Reselling\ResaleReconcileController::class, 'rehome'])->name('reconcile.rehome')->middleware('can:reselling.manage');
            Route::post('abgleich/{customer}/neu-ordnen', [\App\Http\Controllers\Reselling\ResaleReconcileController::class, 'reorder'])->name('reconcile.reorder')->middleware('can:reselling.manage');
            // Abrechnungsbeginn des Portalkontos: offene Lizenzjahre davor gesammelt abschließen (MVP-1746).
            Route::get('abgleich/{customer}/abrechnungsbeginn', [\App\Http\Controllers\Reselling\ResaleReconcileController::class, 'billingStartCreate'])->name('reconcile.billing-start.create')->middleware('can:reselling.manage');
            Route::post('abgleich/{customer}/abrechnungsbeginn', [\App\Http\Controllers\Reselling\ResaleReconcileController::class, 'billingStartStore'])->name('reconcile.billing-start.store')->middleware('can:reselling.manage');
            // Vorlagenposition einem Abo des Empfängers zuordnen — Arbeitsmappe (Phase 165, MVP-1444).
            Route::post('abgleich/{customer}/vorlage', [\App\Http\Controllers\Reselling\ResaleReconcileController::class, 'planLinkStore'])->name('reconcile.plan.store')->middleware('can:reselling.manage');
            Route::get('bericht', [\App\Http\Controllers\Reselling\ResaleReportController::class, 'index'])->name('report.index')->middleware('can:reselling.view');
            Route::get('bericht/rechnungsvorschlag.csv', [\App\Http\Controllers\Reselling\ResaleReportController::class, 'export'])->name('report.export')->middleware('can:reselling.view');
            // Review 2026-09-10 (MVP-765-Rest): XLSX-Rechnungsvorschlag, Margen-Export (CSV/XLSX/PDF), Verlängerungen, Abos ohne Rechnung.
            Route::middleware('can:reselling.view')->group(function (): void {
                Route::get('bericht/rechnungsvorschlag.xlsx', [\App\Http\Controllers\Reselling\ResaleReportController::class, 'exportXlsx'])->name('report.export.xlsx');
                Route::get('bericht/marge.{format}', [\App\Http\Controllers\Reselling\ResaleReportController::class, 'marginExport'])->where('format', 'csv|xlsx|pdf')->name('report.margin.export');
                Route::get('bericht/verlaengerungen', [\App\Http\Controllers\Reselling\ResaleReportController::class, 'renewals'])->name('report.renewals');
                Route::get('bericht/verlaengerungen.{format}', [\App\Http\Controllers\Reselling\ResaleReportController::class, 'renewalsExport'])->where('format', 'csv|xlsx')->name('report.renewals.export');
                Route::get('bericht/ohne-rechnung', [\App\Http\Controllers\Reselling\ResaleReportController::class, 'unbilled'])->name('report.unbilled');
                Route::get('bericht/ohne-rechnung.{format}', [\App\Http\Controllers\Reselling\ResaleReportController::class, 'unbilledExport'])->where('format', 'csv|xlsx')->name('report.unbilled.export');
            });
            Route::get('preise', [\App\Http\Controllers\Reselling\ResaleReportController::class, 'prices'])->name('prices')->middleware('can:reselling.view');
            Route::get('produkte', [\App\Http\Controllers\Reselling\ResaleReportController::class, 'products'])->name('products')->middleware('can:reselling.view');
            Route::post('produkte', [\App\Http\Controllers\Reselling\ResaleReportController::class, 'productsStore'])->name('products.store')->middleware('can:reselling.manage');
            // Serienrechnung bei lokaler Rechnungshoheit: Org-Schalter + Vorlauf (Lauf = resale:draft-local).
            Route::post('produkte/serienrechnung', [\App\Http\Controllers\Reselling\ResaleReportController::class, 'autoDraftSettingsStore'])->name('auto-draft.store')->middleware('can:reselling.manage');
            Route::get('einstellungen/abrechnung', [\App\Http\Controllers\Reselling\ResaleReportController::class, 'billingSettings'])->name('settings.billing')->middleware('can:reselling.manage');
            Route::get('einkauf', [\App\Http\Controllers\Reselling\ResalePurchaseController::class, 'index'])->name('purchases.index')->middleware('can:reselling.view');
            Route::middleware('can:reselling.manage')->group(function (): void {
                Route::get('einkauf/neu', [\App\Http\Controllers\Reselling\ResalePurchaseController::class, 'create'])->name('purchases.create');
                Route::post('einkauf', [\App\Http\Controllers\Reselling\ResalePurchaseController::class, 'store'])->name('purchases.store');
                Route::get('einkauf/import', [\App\Http\Controllers\Reselling\ResalePurchaseController::class, 'importCreate'])->name('purchases.import.create');
                Route::post('einkauf/import', [\App\Http\Controllers\Reselling\ResalePurchaseController::class, 'importStore'])->name('purchases.import.store');
                // Feature 185 (MVP-1419/1420): Lieferant → Anbieter, Einkauf ohne Abo zuordnen — feste Pfade vor {entry}.
                Route::get('einkauf/lieferanten', [\App\Http\Controllers\Reselling\ResalePurchaseController::class, 'suppliersCreate'])->name('purchases.suppliers.create');
                Route::post('einkauf/lieferanten', [\App\Http\Controllers\Reselling\ResalePurchaseController::class, 'suppliersStore'])->name('purchases.suppliers.store');
                Route::delete('einkauf/lieferanten/{mapping}', [\App\Http\Controllers\Reselling\ResalePurchaseController::class, 'suppliersDestroy'])->name('purchases.suppliers.destroy');
                Route::get('einkauf/{entry}/zuordnen', [\App\Http\Controllers\Reselling\ResalePurchaseController::class, 'assignCreate'])->name('purchases.assign.create');
                Route::put('einkauf/{entry}/zuordnen', [\App\Http\Controllers\Reselling\ResalePurchaseController::class, 'assignStore'])->name('purchases.assign.store');
                Route::delete('einkauf/{entry}', [\App\Http\Controllers\Reselling\ResalePurchaseController::class, 'destroy'])->name('purchases.destroy');
            });
            // Lizenzkonten (Feature 185, MVP-1400/1401) — vor {subscription}, sonst fängt show den Pfad.
            Route::prefix('konten')->name('accounts.')->group(function (): void {
                Route::middleware('can:reselling.view')->group(function (): void {
                    Route::get('/', [\App\Http\Controllers\Reselling\LicenseAccountController::class, 'index'])->name('index');
                });
                Route::middleware('can:reselling.manage')->group(function (): void {
                    Route::get('aufteilung/{allocation}/bearbeiten', [\App\Http\Controllers\Reselling\LicenseAccountController::class, 'allocationEdit'])->name('allocations.edit');
                    Route::put('aufteilung/{allocation}', [\App\Http\Controllers\Reselling\LicenseAccountController::class, 'allocationUpdate'])->name('allocations.update');
                    Route::delete('aufteilung/{allocation}', [\App\Http\Controllers\Reselling\LicenseAccountController::class, 'allocationDestroy'])->name('allocations.destroy');
                    // Serienvorlagen (Feature 185, MVP-1411): Zuordnung Vorlagenposition ↔ Abo.
                    Route::delete('vorlage/{link}', [\App\Http\Controllers\Reselling\LicenseAccountController::class, 'planLinkDestroy'])->name('plan.destroy');
                    Route::post('{account}/vorlage', [\App\Http\Controllers\Reselling\LicenseAccountController::class, 'planLinkStore'])->name('plan.store');
                    Route::get('{account}/aufteilung/neu', [\App\Http\Controllers\Reselling\LicenseAccountController::class, 'allocationCreate'])->name('allocations.create');
                    Route::post('{account}/aufteilung', [\App\Http\Controllers\Reselling\LicenseAccountController::class, 'allocationStore'])->name('allocations.store');
                });
                Route::get('{account}', [\App\Http\Controllers\Reselling\LicenseAccountController::class, 'show'])->name('show')->middleware('can:reselling.view');
            });
            // Lizenzbestand aus Einkaufspaketen (MVP-1024) — vor {subscription}, sonst fängt show den Pfad.
            Route::prefix('lizenzbestand')->name('licenses.')->group(function (): void {
                Route::middleware('can:reselling.view')->group(function (): void {
                    Route::get('/', [\App\Http\Controllers\Reselling\LicenseStockController::class, 'index'])->name('index');
                    Route::get('pakete/{batch}', [\App\Http\Controllers\Reselling\LicenseStockController::class, 'batchShow'])->name('batches.show');
                });
                // Klartext nur mit eigenem Recht, Antwort no-store.
                Route::get('lizenzen/{unit}/schluessel/anzeigen', [\App\Http\Controllers\Reselling\LicenseSaleController::class, 'keysShow'])->name('units.keys.show')->middleware('can:reselling.keys.view');
                Route::middleware('can:reselling.manage')->group(function (): void {
                    Route::get('produkte/neu', [\App\Http\Controllers\Reselling\LicenseStockController::class, 'productCreate'])->name('products.create');
                    Route::post('produkte', [\App\Http\Controllers\Reselling\LicenseStockController::class, 'productStore'])->name('products.store');
                    Route::get('produkte/{product}/bearbeiten', [\App\Http\Controllers\Reselling\LicenseStockController::class, 'productEdit'])->name('products.edit');
                    Route::put('produkte/{product}', [\App\Http\Controllers\Reselling\LicenseStockController::class, 'productUpdate'])->name('products.update');
                    Route::get('pakete-neu', [\App\Http\Controllers\Reselling\LicenseStockController::class, 'batchCreate'])->name('batches.create');
                    Route::post('pakete', [\App\Http\Controllers\Reselling\LicenseStockController::class, 'batchStore'])->name('batches.store');
                    Route::delete('pakete/{batch}', [\App\Http\Controllers\Reselling\LicenseStockController::class, 'batchDestroy'])->name('batches.destroy');
                    Route::get('pakete/{batch}/vorlage.csv', [\App\Http\Controllers\Reselling\LicenseStockController::class, 'template'])->name('batches.template');
                    Route::get('pakete/{batch}/import', [\App\Http\Controllers\Reselling\LicenseStockController::class, 'importCreate'])->name('batches.import.create');
                    Route::post('pakete/{batch}/import/vorschau', [\App\Http\Controllers\Reselling\LicenseStockController::class, 'importPreview'])->name('batches.import.preview');
                    Route::post('pakete/{batch}/import', [\App\Http\Controllers\Reselling\LicenseStockController::class, 'importStore'])->name('batches.import.store');
                    Route::get('lizenzen/{unit}/schluessel', [\App\Http\Controllers\Reselling\LicenseSaleController::class, 'keysEdit'])->name('units.keys.edit');
                    Route::put('lizenzen/{unit}/schluessel', [\App\Http\Controllers\Reselling\LicenseSaleController::class, 'keysUpdate'])->name('units.keys.update');
                    Route::get('lizenzen/{unit}/sperren', [\App\Http\Controllers\Reselling\LicenseSaleController::class, 'blockCreate'])->name('units.block.create');
                    Route::post('lizenzen/{unit}/sperren', [\App\Http\Controllers\Reselling\LicenseSaleController::class, 'blockStore'])->name('units.block.store');
                    Route::get('lizenzen/{unit}/freigeben', [\App\Http\Controllers\Reselling\LicenseSaleController::class, 'unblockCreate'])->name('units.unblock.create');
                    Route::post('lizenzen/{unit}/freigeben', [\App\Http\Controllers\Reselling\LicenseSaleController::class, 'unblockStore'])->name('units.unblock.store');
                    Route::get('verkauf', [\App\Http\Controllers\Reselling\LicenseSaleController::class, 'sellCreate'])->name('sell.create');
                    Route::post('verkauf', [\App\Http\Controllers\Reselling\LicenseSaleController::class, 'sellStore'])->name('sell.store');
                    Route::get('verkaeufe/{assignment}/berichtigen', [\App\Http\Controllers\Reselling\LicenseSaleController::class, 'reassignCreate'])->name('assignments.reassign.create');
                    Route::post('verkaeufe/{assignment}/berichtigen', [\App\Http\Controllers\Reselling\LicenseSaleController::class, 'reassignStore'])->name('assignments.reassign.store');
                    Route::get('verkaeufe/{assignment}/ruecknahme', [\App\Http\Controllers\Reselling\LicenseSaleController::class, 'returnCreate'])->name('assignments.return.create');
                    Route::post('verkaeufe/{assignment}/ruecknahme', [\App\Http\Controllers\Reselling\LicenseSaleController::class, 'returnStore'])->name('assignments.return.store');
                });
            });
            // Rechnungsentwurf aus Perioden (Buchhaltungsprogramm/lokal): eigenes Recht der Buchhaltung (Review 2026-09-10, A9).
            Route::get('perioden/entwurf', [\App\Http\Controllers\Reselling\ResaleReportController::class, 'draftCreate'])->name('periods.draft.create')->middleware('can:reselling.invoice');
            Route::post('perioden/entwurf', [\App\Http\Controllers\Reselling\ResaleReportController::class, 'draftStore'])->name('periods.draft.store')->middleware('can:reselling.invoice');
            // Vorlagen-Vorschlag: was je Empfänger in eine Serienvorlage des Buchhaltungsprogramms gehört (Feature 185, MVP-1440).
            Route::get('perioden/vorlagen-vorschlag', [\App\Http\Controllers\Reselling\ResaleReportController::class, 'planProposal'])->name('plan.proposal')->middleware('can:reselling.view');
            Route::post('perioden/sammel/entwurf', [\App\Http\Controllers\Reselling\ResalePeriodController::class, 'bulkDraft'])->name('periods.bulk.draft')->middleware('can:reselling.invoice');
            Route::middleware('can:reselling.view')->group(function (): void {
                // Überblick als Aufgabenliste (Feature 185, MVP-1414); die Abo-Liste hat ihre eigene Route.
                Route::get('/', [\App\Http\Controllers\Reselling\ResaleSubscriptionController::class, 'overview'])->name('index');
                Route::get('liste', [\App\Http\Controllers\Reselling\ResaleSubscriptionController::class, 'index'])->name('subscriptions');
                // Beleg hinter einem Rechnungsbezug (Nachbesserung 2026-10-27) — drei Segmente, {subscription} ist einsegmentig.
                Route::get('beleg/{source}/{voucher}', [\App\Http\Controllers\Reselling\ResalePeriodController::class, 'voucherShow'])->name('vouchers.show');
                Route::get('{subscription}', [\App\Http\Controllers\Reselling\ResaleSubscriptionController::class, 'show'])->name('show');
            });
            Route::middleware('can:reselling.manage')->group(function (): void {
                Route::post('/', [\App\Http\Controllers\Reselling\ResaleSubscriptionController::class, 'store'])->name('store');
                Route::get('{subscription}/bearbeiten', [\App\Http\Controllers\Reselling\ResaleSubscriptionController::class, 'edit'])->name('edit');
                // Lizenzabtretung: Teil der Lizenzen an einen anderen Halter (zwei Firmen, ein Vertrag).
                Route::get('{subscription}/abtretung', [\App\Http\Controllers\Reselling\ResaleSubscriptionController::class, 'transferCreate'])->name('transfer.create');
                Route::post('{subscription}/abtretung', [\App\Http\Controllers\Reselling\ResaleSubscriptionController::class, 'transferStore'])->name('transfer.store');
                // Übernahme durch eine andere Firma ab Stichtag, etwa nach Insolvenz (Phase 166, MVP-1451).
                Route::get('{subscription}/uebernahme', [\App\Http\Controllers\Reselling\ResaleSubscriptionController::class, 'takeoverCreate'])->name('takeover.create');
                Route::post('{subscription}/uebernahme', [\App\Http\Controllers\Reselling\ResaleSubscriptionController::class, 'takeoverStore'])->name('takeover.store');
                Route::post('{subscription}/nachfolger', [\App\Http\Controllers\Reselling\ResaleSubscriptionController::class, 'chainStore'])->name('chain.store');
                Route::delete('{subscription}/nachfolger', [\App\Http\Controllers\Reselling\ResaleSubscriptionController::class, 'chainDestroy'])->name('chain.destroy');
                Route::put('{subscription}', [\App\Http\Controllers\Reselling\ResaleSubscriptionController::class, 'update'])->name('update');
                Route::delete('{subscription}', [\App\Http\Controllers\Reselling\ResaleSubscriptionController::class, 'destroy'])->name('destroy');
            });
        });

        // ── Eigene Bankkonten (Feature 045, finance.config) ─────────────────────
        Route::prefix('finanzen/bankkonten')->name('finance.bank-accounts.')->group(function (): void {
            Route::get('/', [\App\Http\Controllers\Finance\BankAccountController::class, 'index'])->name('index');
            Route::get('neu', [\App\Http\Controllers\Finance\BankAccountController::class, 'create'])->name('create');
            Route::post('/', [\App\Http\Controllers\Finance\BankAccountController::class, 'store'])->name('store');
            Route::get('{bankAccount}/bearbeiten', [\App\Http\Controllers\Finance\BankAccountController::class, 'edit'])->name('edit');
            Route::put('{bankAccount}', [\App\Http\Controllers\Finance\BankAccountController::class, 'update'])->name('update');
            Route::delete('{bankAccount}', [\App\Http\Controllers\Finance\BankAccountController::class, 'destroy'])->name('destroy');
            // EBICS-Bankzugang (MVP-124): Einrichtung, Brief, Auszugsabruf.
            Route::get('{bankAccount}/ebics', [\App\Http\Controllers\Finance\EbicsConnectionController::class, 'show'])->name('ebics.show');
            Route::put('{bankAccount}/ebics', [\App\Http\Controllers\Finance\EbicsConnectionController::class, 'update'])->name('ebics.update');
            Route::post('{bankAccount}/ebics/schluessel', [\App\Http\Controllers\Finance\EbicsConnectionController::class, 'keys'])->middleware('throttle:6,1')->name('ebics.keys');
            Route::post('{bankAccount}/ebics/initialisieren', [\App\Http\Controllers\Finance\EbicsConnectionController::class, 'initialize'])->middleware('throttle:6,1')->name('ebics.initialize');
            Route::get('{bankAccount}/ebics/brief', [\App\Http\Controllers\Finance\EbicsConnectionController::class, 'letter'])->name('ebics.letter');
            Route::post('{bankAccount}/ebics/freischalten', [\App\Http\Controllers\Finance\EbicsConnectionController::class, 'activate'])->middleware('throttle:6,1')->name('ebics.activate');
            Route::post('{bankAccount}/ebics/sperren', [\App\Http\Controllers\Finance\EbicsConnectionController::class, 'suspend'])->middleware('throttle:6,1')->name('ebics.suspend');
            Route::post('{bankAccount}/ebics/abrufen', [\App\Http\Controllers\Finance\EbicsConnectionController::class, 'fetch'])->middleware('throttle:6,1')->name('ebics.fetch');
        });

        // ── DATEV-Buchungsstapel (Feature 045, Priorität 2 / Phase 3) ───────────
        // Routen MÜSSEN finance.* heißen (Plan-Gating 'finance.*' → module.finance).
        // Autorisierung über DatevBookingBatchPolicy (finance.booking.export;
        // Konfiguration über finance.config).
        Route::prefix('finanzen/datev-buchungen')->name('finance.datev.')->group(function (): void {
            Route::get('/', [\App\Http\Controllers\Finance\DatevBookingController::class, 'index'])->name('index');
            Route::get('konfiguration', [\App\Http\Controllers\Finance\DatevBookingController::class, 'editConfig'])->name('config');
            Route::put('konfiguration', [\App\Http\Controllers\Finance\DatevBookingController::class, 'updateConfig'])->name('config.update');
            Route::get('neu', [\App\Http\Controllers\Finance\DatevBookingController::class, 'create'])->name('create');
            Route::post('/', [\App\Http\Controllers\Finance\DatevBookingController::class, 'store'])->name('store');
            // EXTF-Stammdatenexport Kategorie 16 (Nachtrag 045a): Debitoren aus dem Kundenstamm.
            Route::post('stammdaten/debitoren', [\App\Http\Controllers\Finance\DatevBookingController::class, 'exportDebtors'])
                ->middleware('throttle:6,1')
                ->name('debtors.export');
            // EXTF-Sachkonten-Beistellung Kategorie 20 (MVP-334): verwendete Sachkonten mit Beschriftung.
            Route::post('stammdaten/sachkonten', [\App\Http\Controllers\Finance\DatevBookingController::class, 'exportGlAccounts'])
                ->middleware('throttle:6,1')
                ->name('gl-accounts.export');
            Route::get('{batch}', [\App\Http\Controllers\Finance\DatevBookingController::class, 'show'])->name('show');
            Route::post('{batch}/finalisieren', [\App\Http\Controllers\Finance\DatevBookingController::class, 'finalize'])->name('finalize');
            // Steuerprüfung: sperrende Befunde begründet freigeben (Feature 207, MVP-1661).
            Route::post('{batch}/steuerpruefung/freigabe', [\App\Http\Controllers\Finance\DatevBookingController::class, 'releaseTaxCheck'])->name('tax-check.release');
            Route::get('{batch}/download', [\App\Http\Controllers\Finance\DatevBookingController::class, 'download'])->name('download');
            // Übermittlung an die Kanzlei und Begleitbericht (MVP-1277/1278).
            Route::get('{batch}/uebermittlung', [\App\Http\Controllers\Finance\DatevBookingController::class, 'transmissionDialog'])->name('transmission.dialog');
            Route::post('{batch}/uebermittlung', [\App\Http\Controllers\Finance\DatevBookingController::class, 'transmission'])->name('transmission');
            Route::get('{batch}/begleitbericht', [\App\Http\Controllers\Finance\DatevBookingController::class, 'report'])->name('report');
            // Teilauswahl/mehrere Stapel (MVP-334): Zuschnitt am Draft ändern bzw. Draft verwerfen.
            Route::post('{batch}/quellen-entfernen', [\App\Http\Controllers\Finance\DatevBookingController::class, 'removeSources'])->name('sources.remove');
            Route::delete('{batch}', [\App\Http\Controllers\Finance\DatevBookingController::class, 'destroy'])->name('destroy');
        });
        // Eingangs-E-Rechnung (Nachtrag 045b): XRechnung/ZUGFeRD empfangen,
        // visualisieren und als Document ablegen — keine lokale Invoice.
        Route::prefix('finanzen/eingangsrechnungen')->name('finance.incoming-invoices.')->group(function (): void {
            Route::get('/', [\App\Http\Controllers\Finance\IncomingInvoiceController::class, 'index'])->name('index');
            Route::post('/', [\App\Http\Controllers\Finance\IncomingInvoiceController::class, 'store'])->name('store');
            // Rechnungspostfach (Feature 163, MVP-1110): Zuordnen, Werte erfassen, Sammelaktion.
            Route::post('sammel-zuordnen', [\App\Http\Controllers\Finance\IncomingInvoiceAssignmentController::class, 'bulkAssign'])->name('bulk-assign');
            // Rückfrage vor Sammelkontakt und „Neu aus Belegdaten“ (Phase 152, MVP-1222).
            Route::get('sammel-zuordnen/bestaetigen', [\App\Http\Controllers\Finance\IncomingInvoiceAssignmentController::class, 'bulkAssignConfirm'])->name('bulk-assign.confirm');
            // Nacherkennung offener Klärfälle (MVP-1207), z. B. nach nachinstallierten Textwerkzeugen.
            Route::post('sammel-erkennen', [\App\Http\Controllers\Finance\IncomingInvoiceAssignmentController::class, 'bulkReanalyze'])->name('bulk-reanalyze');
            // Eingangs-Validierung strukturierter E-Rechnungen wiederholen (MVP-1248), z. B. nach nachinstalliertem KoSIT-Validator.
            Route::post('sammel-pruefen', [\App\Http\Controllers\Finance\IncomingInvoiceAssignmentController::class, 'bulkRevalidate'])->name('bulk-revalidate');
            // Fachliche Freigabe für die Auswahl im Reiter „Zu prüfen“ (MVP-1249); Hindernisse am Übergabe-Tor lassen den Eingang stehen.
            Route::post('sammel-freigeben', [\App\Http\Controllers\Finance\IncomingInvoiceController::class, 'bulkApprove'])->name('bulk-approve');
            // Abgelehnte Eingänge endgültig löschen (MVP-1212).
            Route::post('sammel-loeschen', [\App\Http\Controllers\Finance\IncomingInvoiceController::class, 'bulkDiscard'])->name('bulk-discard');
            // „Keine Rechnung – löschen“ (MVP-1805): Auswahl oder ein Eingang, ablehnen und verwerfen in einem Schritt.
            Route::post('keine-rechnung', [\App\Http\Controllers\Finance\IncomingInvoiceController::class, 'notInvoice'])->name('not-invoice');
            // Regeln des Rechnungseingangs (MVP-1208/1211): Absenderregeln und Posteingangsregeln einsehen, schalten, löschen.
            Route::get('regeln', [\App\Http\Controllers\Finance\IncomingInvoiceRuleController::class, 'index'])->name('rules');
            // Als „keine Rechnung“ gelöschte Datei wieder zulassen (MVP-1808).
            Route::delete('regeln/dateien/{file}', [\App\Http\Controllers\Finance\IncomingInvoiceRuleController::class, 'destroyDismissedFile'])->name('rules.files.destroy');
            Route::delete('regeln/absender/{rule}', [\App\Http\Controllers\Finance\IncomingInvoiceRuleController::class, 'destroySenderRule'])->name('rules.sender.destroy');
            Route::post('regeln/automation/{rule}/umschalten', [\App\Http\Controllers\Finance\IncomingInvoiceRuleController::class, 'toggleRule'])->name('rules.automation.toggle');
            Route::delete('regeln/automation/{rule}', [\App\Http\Controllers\Finance\IncomingInvoiceRuleController::class, 'destroyRule'])->name('rules.automation.destroy');
            // Vom Sammelkontakt auf eine echte Partei umhängen (Phase 152, MVP-1225).
            Route::post('regeln/sammelkontakt/umhaengen', [\App\Http\Controllers\Finance\IncomingInvoiceRuleController::class, 'promoteCollective'])->name('rules.collective.promote');
            // Belegvorlagen verwalten (Phase 155, MVP-1253): Liste, Bearbeiten, Zusammenführen, Probelauf, Löschen.
            Route::get('vorlagen', [\App\Http\Controllers\Finance\IncomingInvoiceTemplateController::class, 'index'])->name('templates.index');
            Route::get('vorlagen/{template}/bearbeiten', [\App\Http\Controllers\Finance\IncomingInvoiceTemplateController::class, 'editForm'])->name('templates.edit');
            Route::put('vorlagen/{template}', [\App\Http\Controllers\Finance\IncomingInvoiceTemplateController::class, 'update'])->name('templates.update');
            Route::get('vorlagen/{template}/zusammenfuehren', [\App\Http\Controllers\Finance\IncomingInvoiceTemplateController::class, 'mergeForm'])->name('templates.merge.form');
            Route::post('vorlagen/{template}/zusammenfuehren', [\App\Http\Controllers\Finance\IncomingInvoiceTemplateController::class, 'merge'])->name('templates.merge');
            Route::post('vorlagen/{template}/probelauf', [\App\Http\Controllers\Finance\IncomingInvoiceTemplateController::class, 'trialFromList'])->name('templates.trial')->middleware('throttle:recognition-trial');
            Route::delete('vorlagen/{template}', [\App\Http\Controllers\Finance\IncomingInvoiceTemplateController::class, 'destroy'])->name('templates.destroy');
            Route::get('{incoming}/zuordnen', [\App\Http\Controllers\Finance\IncomingInvoiceAssignmentController::class, 'assignForm'])->name('assign.form');
            Route::post('{incoming}/zuordnen', [\App\Http\Controllers\Finance\IncomingInvoiceAssignmentController::class, 'assign'])->name('assign');
            Route::get('{incoming}/werte', [\App\Http\Controllers\Finance\IncomingInvoiceAssignmentController::class, 'valuesForm'])->name('values.form');
            Route::post('{incoming}/werte', [\App\Http\Controllers\Finance\IncomingInvoiceAssignmentController::class, 'values'])->name('values');
            // Steuerfall der Eingangsrechnung (MVP-1621): § 13b, innergemeinschaftlicher Erwerb oder Vorsteuer aus der Rechnung.
            Route::get('{incoming}/steuerfall', [\App\Http\Controllers\Finance\IncomingInvoiceAssignmentController::class, 'taxCaseForm'])->name('tax-case.form');
            Route::put('{incoming}/steuerfall', [\App\Http\Controllers\Finance\IncomingInvoiceAssignmentController::class, 'taxCase'])->name('tax-case');
            // Sammel-PDF (Feature 208, MVP-1662): Grenzen prüfen, verschieben und bestätigen oder als eine Rechnung behalten.
            Route::get('{incoming}/aufteilen', [\App\Http\Controllers\Finance\IncomingInvoiceSplitController::class, 'form'])->name('split.form');
            Route::get('{incoming}/aufteilen/seite/{page}', [\App\Http\Controllers\Finance\IncomingInvoiceSplitController::class, 'page'])->where('page', '[0-9]{1,4}')->name('split.page');
            Route::post('{incoming}/aufteilen/zuruecksetzen', [\App\Http\Controllers\Finance\IncomingInvoiceSplitController::class, 'reset'])->name('split.reset');
            Route::post('{incoming}/aufteilen', [\App\Http\Controllers\Finance\IncomingInvoiceSplitController::class, 'split'])->middleware('throttle:6,1')->name('split');
            Route::post('{incoming}/eine-rechnung', [\App\Http\Controllers\Finance\IncomingInvoiceSplitController::class, 'dismiss'])->name('split.dismiss');
            // Herkunfts-Mail aus dem Postfach nachladen (MVP-1813).
            Route::post('{incoming}/mail-nachladen', [\App\Http\Controllers\Finance\IncomingInvoiceController::class, 'refreshMail'])->name('mail.refresh');
            // GiroCode nachlesen, wenn beim Eingang das Lesewerkzeug fehlte (MVP-1807).
            Route::post('{incoming}/girocode-lesen', [\App\Http\Controllers\Finance\IncomingInvoiceController::class, 'rereadGiroCode'])->name('girocode.reread');
            // Phase 206: Pflichtangaben prüfen (Feature 208, MVP-2079) und Echtheitsurteil freigeben (Feature 214, MVP-2096).
            Route::post('{incoming}/pflichtangaben-pruefen', [\App\Http\Controllers\Finance\IncomingInvoiceRequirementsController::class, 'check'])->middleware('throttle:10,1')->name('requirements.check');
            Route::post('{incoming}/echtheit-freigeben', [\App\Http\Controllers\Finance\IncomingInvoiceMailTrustController::class, 'release'])->middleware('throttle:30,1')->name('mail-trust.release');
            // Phase 209: A — Bankverbindung der Rechnung telefonisch geprüft (Feature 214, MVP-2099), ohne Mail-Fall.
            Route::post('{incoming}/bankverbindung-geprueft', [\App\Http\Controllers\Finance\IncomingInvoiceMailTrustController::class, 'verifyIban'])->middleware('throttle:30,1')->name('mail-trust.verify-iban');
            // Phase 209: A — Ende
            Route::post('{incoming}/entscheiden', [\App\Http\Controllers\Finance\IncomingInvoiceController::class, 'decide'])->name('decide');
            Route::post('{incoming}/uebergeben', [\App\Http\Controllers\Finance\IncomingInvoiceController::class, 'transfer'])->name('transfer');
            Route::post('{incoming}/kein-doppel', [\App\Http\Controllers\Finance\IncomingInvoiceController::class, 'clearDuplicate'])->name('duplicate.clear');
            Route::post('{incoming}/uebergabe/{target}/verknuepfen', [\App\Http\Controllers\Finance\IncomingInvoiceController::class, 'linkTransferCandidate'])->name('transfer.link');
            Route::post('{incoming}/uebergabe/{target}/neu-anlegen', [\App\Http\Controllers\Finance\IncomingInvoiceController::class, 'dismissTransferCandidate'])->name('transfer.create-new');
            // Einbehalte (MVP-953).
            Route::get('{incoming}/einbehalte/neu', [\App\Http\Controllers\Finance\IncomingRetentionController::class, 'form'])->name('retentions.form');
            Route::post('{incoming}/einbehalte', [\App\Http\Controllers\Finance\IncomingRetentionController::class, 'store'])->name('retentions.store');
            Route::post('einbehalte/{retention}/freigeben', [\App\Http\Controllers\Finance\IncomingRetentionController::class, 'release'])->name('retentions.release');
            Route::delete('einbehalte/{retention}', [\App\Http\Controllers\Finance\IncomingRetentionController::class, 'destroy'])->name('retentions.destroy');
            // Zonen-Editor (Phase 151, MVP-1220; Anker, letzte Seite und Probelauf seit Phase 155).
            Route::get('{document}/vorlage', [\App\Http\Controllers\Finance\IncomingInvoiceTemplateController::class, 'edit'])->name('template.edit');
            Route::get('{document}/vorlage/seite/{page}', [\App\Http\Controllers\Finance\IncomingInvoiceTemplateController::class, 'page'])->whereNumber('page')->name('template.page');
            Route::post('{document}/vorlage/vorschau', [\App\Http\Controllers\Finance\IncomingInvoiceTemplateController::class, 'preview'])->name('template.preview');
            Route::post('{document}/vorlage/probelauf', [\App\Http\Controllers\Finance\IncomingInvoiceTemplateController::class, 'trial'])->name('template.trial')->middleware('throttle:recognition-trial');
            Route::post('{document}/vorlage', [\App\Http\Controllers\Finance\IncomingInvoiceTemplateController::class, 'store'])->name('template.store');
            Route::get('{document}/xml', [\App\Http\Controllers\Finance\IncomingInvoiceController::class, 'xml'])->name('xml');
            // Original neben den Werten (Detailseite, Werte-Dialog): PDF/Bild inline, XML als Sichtdarstellung.
            Route::get('{document}/vorschau', [\App\Http\Controllers\Finance\IncomingInvoiceController::class, 'preview'])->name('preview');
            Route::get('{document}', [\App\Http\Controllers\Finance\IncomingInvoiceController::class, 'show'])->name('show');
        });
        // SEPA-Zahlungsausgang (Feature 120, MVP-609): Zahllauf zusammenstellen,
        // freigeben, als pain.001/008-Datei ausleiten. Rechte im Controller.
        Route::prefix('finanzen/zahllaeufe')->name('finance.payment-runs.')->group(function (): void {
            Route::get('/', [\App\Http\Controllers\Finance\PaymentRunController::class, 'index'])->name('index');
            Route::get('vorschlag', [\App\Http\Controllers\Finance\PaymentRunController::class, 'proposals'])->name('proposals');
            Route::post('/', [\App\Http\Controllers\Finance\PaymentRunController::class, 'store'])->name('store');
            Route::post('vorschlag/{invoice}/iban-bestaetigen', [\App\Http\Controllers\Finance\PaymentRunController::class, 'confirmIban'])->name('proposals.confirm-iban');
            Route::post('lastschrift', [\App\Http\Controllers\Finance\PaymentRunController::class, 'storeDirectDebit'])->name('direct-debit.store');
            Route::get('{run}', [\App\Http\Controllers\Finance\PaymentRunController::class, 'show'])->name('show');
            Route::post('{run}/freigeben', [\App\Http\Controllers\Finance\PaymentRunController::class, 'release'])->name('release');
            Route::post('{run}/export', [\App\Http\Controllers\Finance\PaymentRunController::class, 'export'])->name('export');
            // Bewegt Geld mit hinterlegten Schlüsseln: nur mit frischer Anmeldung (Sicherheitsaudit 2026-10-04, pub-5).
            Route::post('{run}/ebics', [\App\Http\Controllers\Finance\EbicsConnectionController::class, 'submit'])->middleware(['throttle:6,1', 'reauth'])->name('ebics');
            Route::post('{run}/ebics/nicht-eingereicht', [\App\Http\Controllers\Finance\EbicsConnectionController::class, 'confirmNotSubmitted'])->middleware(['throttle:6,1', 'reauth'])->name('ebics.not-submitted');
            Route::post('{run}/storno', [\App\Http\Controllers\Finance\PaymentRunController::class, 'cancel'])->name('cancel');
            Route::get('{run}/positionen/{item}/kuerzen', [\App\Http\Controllers\Finance\PaymentRunController::class, 'adjustForm'])->name('items.adjust-form');
            Route::post('{run}/positionen/{item}/kuerzen', [\App\Http\Controllers\Finance\PaymentRunController::class, 'adjust'])->name('items.adjust');
            Route::post('{run}/positionen/{item}/entfernen', [\App\Http\Controllers\Finance\PaymentRunController::class, 'removeItem'])->name('items.remove');
        });
        // Mandatsregister (Feature 120, MVP-609).
        Route::prefix('finanzen/mandate')->name('finance.mandates.')->group(function (): void {
            Route::get('/', [\App\Http\Controllers\Finance\SepaMandateController::class, 'index'])->name('index');
            Route::get('neu', [\App\Http\Controllers\Finance\SepaMandateController::class, 'form'])->name('create');
            Route::post('/', [\App\Http\Controllers\Finance\SepaMandateController::class, 'store'])->name('store');
            Route::post('{mandate}/widerrufen', [\App\Http\Controllers\Finance\SepaMandateController::class, 'revoke'])->name('revoke');
        });
        // Steuerregelmatrix (Phase 23, MVP-242) — module.finance über finance.*;
        // Recht finance.config wird im Controller geprüft.
        Route::prefix('finanzen/steuerregeln')->name('finance.tax-rules.')->group(function (): void {
            Route::get('/', [\App\Http\Controllers\Finance\TaxRuleController::class, 'index'])->name('index');
            Route::post('/', [\App\Http\Controllers\Finance\TaxRuleController::class, 'store'])->name('store');
            Route::post('{rule}/stilllegen', [\App\Http\Controllers\Finance\TaxRuleController::class, 'retire'])->name('retire');
            Route::post('import', [\App\Http\Controllers\Finance\TaxRuleController::class, 'import'])->name('import');
        });
        // GoBD-Z3-Datenträgerüberlassung (Feature 063, MVP-132) — module.finance über finance.*
        Route::prefix('finanzen/gobd')->name('finance.gobd.')->group(function (): void {
            Route::get('/', [\App\Http\Controllers\Finance\GobdExportController::class, 'index'])->name('index');
            Route::get('check', [\App\Http\Controllers\Finance\GobdExportController::class, 'check'])->name('check');
            Route::post('export', [\App\Http\Controllers\Finance\GobdExportController::class, 'export'])->name('export');
            // Abholen eines fertigen Pakets (MVP-722): Recht wie die Erzeugung, mit Audit.
            Route::get('{export}/download', [\App\Http\Controllers\Finance\GobdExportController::class, 'download'])->name('download');
        });
        // GoBD-Verfahrensdokumentation (Feature 134, MVP-699) — module.finance über finance.*,
        // Recht finance.gobd.export über die Policy.
        Route::prefix('finanzen/verfahrensdokumentation')->name('finance.procedure-documentation.')->group(function (): void {
            Route::get('/', [\App\Http\Controllers\Finance\ProcedureDocumentationController::class, 'index'])->name('index');
            Route::post('/', [\App\Http\Controllers\Finance\ProcedureDocumentationController::class, 'store'])->name('store');
            Route::get('{document}', [\App\Http\Controllers\Finance\ProcedureDocumentationController::class, 'show'])->name('show');
            Route::get('{document}/bearbeiten', [\App\Http\Controllers\Finance\ProcedureDocumentationController::class, 'edit'])->name('edit');
            Route::put('{document}', [\App\Http\Controllers\Finance\ProcedureDocumentationController::class, 'update'])->name('update');
            Route::post('{document}/veroeffentlichen', [\App\Http\Controllers\Finance\ProcedureDocumentationController::class, 'publish'])->name('publish');
            Route::post('{document}/vorlegen', [\App\Http\Controllers\Finance\ProcedureDocumentationController::class, 'submit'])->name('submit');
            Route::get('{document}/zurueckweisen', [\App\Http\Controllers\Finance\ProcedureDocumentationController::class, 'rejectForm'])->name('reject-form');
            Route::post('{document}/zurueckweisen', [\App\Http\Controllers\Finance\ProcedureDocumentationController::class, 'reject'])->name('reject');
            Route::get('{document}/vergleich', [\App\Http\Controllers\Finance\ProcedureDocumentationController::class, 'compare'])->name('compare');
            Route::get('{document}/pdf', [\App\Http\Controllers\Finance\ProcedureDocumentationController::class, 'download'])->name('download');
            Route::delete('{document}', [\App\Http\Controllers\Finance\ProcedureDocumentationController::class, 'destroy'])->name('destroy');
        });
        // Lokale Buchhaltung (Feature 125, MVP-671): Einrichtungsprofil,
        // Buchungshoheit und Perioden. Routen MÜSSEN finance.* heißen
        // (Plan-Gating 'finance.*' → module.finance); Rechte im Controller.
        Route::prefix('finanzen/buchhaltung')->name('finance.accounting.')->group(function (): void {
            Route::get('einrichtung', [\App\Http\Controllers\Finance\AccountingSetupController::class, 'index'])->name('setup');
            Route::put('einrichtung', [\App\Http\Controllers\Finance\AccountingSetupController::class, 'update'])->name('update');
            Route::get('geschaeftsjahre/neu', [\App\Http\Controllers\Finance\AccountingSetupController::class, 'fiscalYearForm'])->name('fiscal-years.create');
            Route::post('geschaeftsjahre', [\App\Http\Controllers\Finance\AccountingSetupController::class, 'storeFiscalYear'])->name('fiscal-years.store');
            Route::get('hoheit/wechseln', [\App\Http\Controllers\Finance\AccountingSetupController::class, 'sovereigntyForm'])->name('sovereignty.create');
            Route::post('aktivieren', [\App\Http\Controllers\Finance\AccountingSetupController::class, 'activate'])->name('activate');
            Route::post('hoheit', [\App\Http\Controllers\Finance\AccountingSetupController::class, 'switchSovereignty'])->name('sovereignty');
            // Versteuerungsart Soll/Ist (MVP-679).
            Route::get('versteuerung', [\App\Http\Controllers\Finance\AccountingSetupController::class, 'taxationForm'])->name('taxation.create');
            Route::post('versteuerung', [\App\Http\Controllers\Finance\AccountingSetupController::class, 'switchTaxation'])->name('taxation');
            // Meldeprofil: Voranmeldungszeitraum und Dauerfristverlängerung (MVP-684).
            Route::get('meldezeitraum', [\App\Http\Controllers\Finance\AccountingSetupController::class, 'filingIntervalForm'])->name('filing-interval.create');
            Route::post('meldezeitraum', [\App\Http\Controllers\Finance\AccountingSetupController::class, 'switchFilingInterval'])->name('filing-interval');
            Route::get('dauerfristverlaengerung', [\App\Http\Controllers\Finance\AccountingSetupController::class, 'extensionForm'])->name('vat-extension.create');
            Route::post('dauerfristverlaengerung', [\App\Http\Controllers\Finance\AccountingSetupController::class, 'storeExtension'])->name('vat-extension');
            Route::get('sondervorauszahlung', [\App\Http\Controllers\Finance\AccountingSetupController::class, 'prepaymentForm'])->name('prepayment.create');
            Route::post('sondervorauszahlung', [\App\Http\Controllers\Finance\AccountingSetupController::class, 'storePrepayment'])->name('prepayment');

            // Kontenplan (MVP-672).
            Route::prefix('konten')->name('accounts.')->group(function (): void {
                Route::get('/', [\App\Http\Controllers\Finance\ChartOfAccountsController::class, 'index'])->name('index');
                Route::get('neu', [\App\Http\Controllers\Finance\ChartOfAccountsController::class, 'form'])->name('create');
                Route::post('/', [\App\Http\Controllers\Finance\ChartOfAccountsController::class, 'store'])->name('store');
                Route::post('import', [\App\Http\Controllers\Finance\ChartOfAccountsController::class, 'import'])->name('import');
                // Kontenplan aus Vorlage (MVP-678): additiv, überschreibt nichts.
                Route::post('vorlage', [\App\Http\Controllers\Finance\ChartOfAccountsController::class, 'applyTemplate'])->name('template');
                Route::get('{account}/bearbeiten', [\App\Http\Controllers\Finance\ChartOfAccountsController::class, 'form'])->name('edit');
                Route::put('{account}', [\App\Http\Controllers\Finance\ChartOfAccountsController::class, 'update'])->name('update');
                Route::post('{account}/stilllegen', [\App\Http\Controllers\Finance\ChartOfAccountsController::class, 'deactivate'])->name('deactivate');
            });

            // Kennziffern der Steuerkennzeichen (MVP-688).
            Route::prefix('steuerkennzeichen')->name('tax-codes.')->group(function (): void {
                // Anlegen, ändern, stilllegen (MVP-1558).
                Route::get('neu', [\App\Http\Controllers\Finance\ChartOfAccountsController::class, 'taxCodeForm'])->name('create');
                Route::post('/', [\App\Http\Controllers\Finance\ChartOfAccountsController::class, 'storeTaxCode'])->name('store');
                Route::post('{taxCode}/stilllegen', [\App\Http\Controllers\Finance\ChartOfAccountsController::class, 'deactivateTaxCode'])->name('deactivate');
                Route::get('{taxCode}/bearbeiten', [\App\Http\Controllers\Finance\ChartOfAccountsController::class, 'taxCodeForm'])->name('edit');
                Route::put('{taxCode}', [\App\Http\Controllers\Finance\ChartOfAccountsController::class, 'updateTaxCode'])->name('update');
            });

            // Buchungs-Inbox und Mappingregeln (MVP-673).
            Route::prefix('inbox')->name('inbox.')->group(function (): void {
                Route::get('/', [\App\Http\Controllers\Finance\PostingInboxController::class, 'index'])->name('index');
                Route::post('vorbereiten', [\App\Http\Controllers\Finance\PostingInboxController::class, 'prepare'])->name('prepare');
                Route::post('stapel', [\App\Http\Controllers\Finance\PostingInboxController::class, 'batch'])->name('batch');
                Route::post('{entry}/festschreiben', [\App\Http\Controllers\Finance\PostingInboxController::class, 'post'])->name('post');
                // Klärungsbuchung und interne Umbuchung (MVP-681).
                Route::get('klaerung/{transaction}', [\App\Http\Controllers\Finance\PostingInboxController::class, 'clearingForm'])->name('clearing.create');
                Route::post('klaerung/{transaction}', [\App\Http\Controllers\Finance\PostingInboxController::class, 'storeClearing'])->name('clearing.store');
                // Bankumsatz ohne Beleg direkt aufs Sachkonto (MVP-1557).
                Route::get('sachkonto/{transaction}', [\App\Http\Controllers\Finance\PostingInboxController::class, 'bankDirectForm'])->name('bank-direct.create');
                Route::post('sachkonto/{transaction}', [\App\Http\Controllers\Finance\PostingInboxController::class, 'storeBankDirect'])->name('bank-direct.store');
                // Kontierungsvorschläge für Bankumsätze ohne Beleg, gebündelt bestätigen (Feature 207, MVP-1660).
                Route::get('kontierung', [\App\Http\Controllers\Finance\BankBookingSuggestionController::class, 'index'])->name('suggestions.index');
                Route::post('kontierung/bestaetigen', [\App\Http\Controllers\Finance\BankBookingSuggestionController::class, 'confirm'])->name('suggestions.confirm');
                Route::get('umbuchung/neu', [\App\Http\Controllers\Finance\PostingInboxController::class, 'transferForm'])->name('transfer.create');
                Route::post('umbuchung', [\App\Http\Controllers\Finance\PostingInboxController::class, 'storeTransfer'])->name('transfer.store');
            });

            // Periodenabschluss (MVP-677): schließen und — mit eigenem Recht
            // und Begründung — wieder öffnen.
            Route::prefix('abschluss')->name('closing.')->group(function (): void {
                Route::get('/', [\App\Http\Controllers\Finance\PeriodClosingController::class, 'index'])->name('index');
                Route::get('{period}/pruefen', [\App\Http\Controllers\Finance\PeriodClosingController::class, 'preflight'])->name('preflight');
                Route::post('{period}/vorlaeufig', [\App\Http\Controllers\Finance\PeriodClosingController::class, 'softClose'])->name('soft-close');
                Route::post('{period}/schliessen', [\App\Http\Controllers\Finance\PeriodClosingController::class, 'close'])->name('close');
                Route::get('{period}/oeffnen', [\App\Http\Controllers\Finance\PeriodClosingController::class, 'reopenForm'])->name('reopen-form');
                Route::post('{period}/oeffnen', [\App\Http\Controllers\Finance\PeriodClosingController::class, 'reopen'])->name('reopen');
                Route::post('jahr/{year}/schliessen', [\App\Http\Controllers\Finance\PeriodClosingController::class, 'closeYear'])->name('close-year');
                // Jahres-AfA als Inbox-Vorschlag (Feature 133, MVP-698).
                Route::post('jahr/{year}/afa', [\App\Http\Controllers\Finance\PeriodClosingController::class, 'proposeDepreciation'])->name('depreciation');
                // Startsalden-Übernahme und DATEV-Übergabe aus dem Journal (MVP-677).
                Route::post('startsalden', [\App\Http\Controllers\Finance\PeriodClosingController::class, 'importOpeningBalances'])->name('opening-balances');
                Route::post('datev', [\App\Http\Controllers\Finance\PeriodClosingController::class, 'datevExport'])->name('datev');
                // Steuerprüfung vor der Übergabe mit begründeter Freigabe (Feature 207, MVP-1661).
                Route::get('datev/pruefung', [\App\Http\Controllers\Finance\PeriodClosingController::class, 'datevCheck'])->name('datev-check');
                Route::post('datev/freigabe', [\App\Http\Controllers\Finance\PeriodClosingController::class, 'datevRelease'])->name('datev-release');
            });

            // Wiederkehrende Vorgänge (MVP-675): Belegerwartungen und
            // Buchungsvorlagen. Serienrechnungen bleiben beim InvoiceSchedule.
            Route::prefix('wiederkehrend')->name('recurring.')->group(function (): void {
                Route::get('/', [\App\Http\Controllers\Finance\RecurringAccountingController::class, 'index'])->name('index');
                Route::get('neu', [\App\Http\Controllers\Finance\RecurringAccountingController::class, 'form'])->name('create');
                Route::post('/', [\App\Http\Controllers\Finance\RecurringAccountingController::class, 'store'])->name('store');
                // Belegerwartung mit dem Original erfüllen (MVP-1102).
                Route::get('vorgaenge/{run}/erfuellen', [\App\Http\Controllers\Finance\RecurringAccountingController::class, 'fulfillForm'])->name('runs.fulfill-form');
                Route::post('vorgaenge/{run}/erfuellen', [\App\Http\Controllers\Finance\RecurringAccountingController::class, 'fulfill'])->name('runs.fulfill');
                Route::get('{template}/bearbeiten', [\App\Http\Controllers\Finance\RecurringAccountingController::class, 'form'])->name('edit');
                Route::put('{template}', [\App\Http\Controllers\Finance\RecurringAccountingController::class, 'update'])->name('update');
                Route::post('{template}/pausieren', [\App\Http\Controllers\Finance\RecurringAccountingController::class, 'pause'])->name('pause');
                Route::post('{template}/fortsetzen', [\App\Http\Controllers\Finance\RecurringAccountingController::class, 'resume'])->name('resume');
                Route::post('{template}/beenden', [\App\Http\Controllers\Finance\RecurringAccountingController::class, 'end'])->name('end');
                Route::post('{template}/lauf', [\App\Http\Controllers\Finance\RecurringAccountingController::class, 'run'])->name('run');
            });

            // Steuertermine (MVP-686): berechnete Fristen, gespeicherte Erledigung.
            Route::prefix('steuertermine')->name('filings.')->group(function (): void {
                Route::get('/', [\App\Http\Controllers\Finance\FilingObligationController::class, 'index'])->name('index');
                Route::post('{obligation}', [\App\Http\Controllers\Finance\FilingObligationController::class, 'mark'])->name('mark');
            });

            // Offene Posten (MVP-674): Projektion der Festbuchung.
            Route::prefix('offene-posten')->name('open-items.')->group(function (): void {
                Route::get('/', [\App\Http\Controllers\Finance\OpenItemController::class, 'index'])->name('index');
                Route::get('{item}/ausgleichen', [\App\Http\Controllers\Finance\OpenItemController::class, 'settleForm'])->name('settle-form');
                Route::post('{item}/ausgleichen', [\App\Http\Controllers\Finance\OpenItemController::class, 'settle'])->name('settle');
                // Strittig setzen und zurücknehmen (MVP-1559).
                Route::get('{item}/strittig', [\App\Http\Controllers\Finance\OpenItemController::class, 'disputeForm'])->name('dispute-form');
                Route::post('{item}/strittig', [\App\Http\Controllers\Finance\OpenItemController::class, 'dispute'])->name('dispute');
                Route::post('{item}/strittig/zuruecknehmen', [\App\Http\Controllers\Finance\OpenItemController::class, 'withdrawDispute'])->name('dispute.withdraw');
            });

            // Monatskurse für Fremdwährungsbelege (MVP-1012).
            Route::prefix('umrechnungskurse')->name('exchange-rates.')->group(function (): void {
                Route::get('/', [\App\Http\Controllers\Finance\ExchangeRateController::class, 'index'])->name('index');
                Route::get('neu', [\App\Http\Controllers\Finance\ExchangeRateController::class, 'form'])->name('create');
                Route::post('/', [\App\Http\Controllers\Finance\ExchangeRateController::class, 'store'])->name('store');
                Route::get('{exchangeRate}/bearbeiten', [\App\Http\Controllers\Finance\ExchangeRateController::class, 'form'])->name('edit');
                Route::get('import', [\App\Http\Controllers\Finance\ExchangeRateController::class, 'importForm'])->name('import-form');
                Route::post('import', [\App\Http\Controllers\Finance\ExchangeRateController::class, 'import'])->name('import');
            });

            // Anlagenklassen (MVP-999): Vorgaben für neue Anlagen.
            Route::prefix('anlagenklassen')->name('fixed-asset-classes.')->group(function (): void {
                Route::get('/', [\App\Http\Controllers\Finance\FixedAssetClassController::class, 'index'])->name('index');
                Route::get('neu', [\App\Http\Controllers\Finance\FixedAssetClassController::class, 'form'])->name('create');
                Route::post('/', [\App\Http\Controllers\Finance\FixedAssetClassController::class, 'store'])->name('store');
                Route::get('{fixedAssetClass}/bearbeiten', [\App\Http\Controllers\Finance\FixedAssetClassController::class, 'form'])->name('edit');
                Route::put('{fixedAssetClass}', [\App\Http\Controllers\Finance\FixedAssetClassController::class, 'update'])->name('update');
            });

            // Anlagenregister (Feature 133, MVP-698): buchhalterische Sicht
            // auf Wirtschaftsgüter; AfA läuft als Vorschlag über die Inbox.
            Route::prefix('anlagen')->name('fixed-assets.')->group(function (): void {
                Route::get('/', [\App\Http\Controllers\Finance\FixedAssetController::class, 'index'])->name('index');
                Route::get('neu', [\App\Http\Controllers\Finance\FixedAssetController::class, 'form'])->name('create');
                Route::post('/', [\App\Http\Controllers\Finance\FixedAssetController::class, 'store'])->name('store');
                Route::get('{fixedAsset}', [\App\Http\Controllers\Finance\FixedAssetController::class, 'show'])->name('show');
                Route::get('{fixedAsset}/bearbeiten', [\App\Http\Controllers\Finance\FixedAssetController::class, 'form'])->name('edit');
                Route::put('{fixedAsset}', [\App\Http\Controllers\Finance\FixedAssetController::class, 'update'])->name('update');
                Route::get('{fixedAsset}/abgang', [\App\Http\Controllers\Finance\FixedAssetController::class, 'disposeForm'])->name('dispose-form');
                Route::post('{fixedAsset}/abgang', [\App\Http\Controllers\Finance\FixedAssetController::class, 'dispose'])->name('dispose');
                // Sonder-AfA § 7g (MVP-981).
                Route::get('{fixedAsset}/sonder-afa', [\App\Http\Controllers\Finance\FixedAssetController::class, 'specialForm'])->name('special-form');
                Route::post('{fixedAsset}/sonder-afa', [\App\Http\Controllers\Finance\FixedAssetController::class, 'storeSpecial'])->name('special.store');
                Route::delete('{fixedAsset}/sonder-afa/{special}', [\App\Http\Controllers\Finance\FixedAssetController::class, 'destroySpecial'])->name('special.destroy');
            });

            Route::prefix('regeln')->name('rules.')->group(function (): void {
                Route::get('/', [\App\Http\Controllers\Finance\PostingRuleController::class, 'index'])->name('index');
                Route::get('neu', [\App\Http\Controllers\Finance\PostingRuleController::class, 'form'])->name('create');
                Route::post('/', [\App\Http\Controllers\Finance\PostingRuleController::class, 'store'])->name('store');
                Route::get('{rule}/bearbeiten', [\App\Http\Controllers\Finance\PostingRuleController::class, 'form'])->name('edit');
                Route::put('{rule}', [\App\Http\Controllers\Finance\PostingRuleController::class, 'update'])->name('update');
                Route::delete('{rule}', [\App\Http\Controllers\Finance\PostingRuleController::class, 'destroy'])->name('destroy');
            });

            // Journal (MVP-672): Festschreibung und Storno laufen über den
            // JournalService, nie über einen direkten Modell-Write.
            Route::prefix('journal')->name('journal.')->group(function (): void {
                Route::get('/', [\App\Http\Controllers\Finance\JournalController::class, 'index'])->name('index');
                Route::get('neu', [\App\Http\Controllers\Finance\JournalController::class, 'form'])->name('create');
                Route::post('/', [\App\Http\Controllers\Finance\JournalController::class, 'store'])->name('store');
                Route::get('{entry}', [\App\Http\Controllers\Finance\JournalController::class, 'show'])->name('show');
                // Entwurf bearbeiten und Kostenstelle nachtragen (MVP-1556).
                Route::get('{entry}/bearbeiten', [\App\Http\Controllers\Finance\JournalController::class, 'form'])->name('edit');
                Route::put('{entry}', [\App\Http\Controllers\Finance\JournalController::class, 'update'])->name('update');
                Route::get('{entry}/kostenstellen', [\App\Http\Controllers\Finance\JournalController::class, 'costCenterForm'])->name('cost-centers-form');
                Route::put('{entry}/kostenstellen', [\App\Http\Controllers\Finance\JournalController::class, 'assignCostCenters'])->name('cost-centers');
                Route::post('{entry}/festschreiben', [\App\Http\Controllers\Finance\JournalController::class, 'post'])->name('post');
                Route::get('{entry}/storno', [\App\Http\Controllers\Finance\JournalController::class, 'reverseForm'])->name('reverse-form');
                Route::post('{entry}/storno', [\App\Http\Controllers\Finance\JournalController::class, 'reverse'])->name('reverse');
                Route::post('{entry}/verwerfen', [\App\Http\Controllers\Finance\JournalController::class, 'discard'])->name('discard');
            });
        });
        Route::patch('projects/{project}/tasks/{task}/complete', [TaskController::class, 'complete'])->name('projects.tasks.complete');
        Route::get('time-entries/create', [TimeEntryController::class, 'pick'])->name('time-entries.create');
        // Massen-Neuzuordnung (MVP-508) — vor der Resource, damit „reassign"
        // nie als {time_entry}-Parameter gelesen wird.
        Route::get('projects/{project}/time-entries/reassign', [TimeEntryController::class, 'reassignDialog'])->name('projects.time-entries.reassign-dialog');
        Route::post('projects/{project}/time-entries/reassign', [TimeEntryController::class, 'reassign'])->name('projects.time-entries.reassign');
        // Portal-Veröffentlichung einzelner Zeiten (MVP-511).
        Route::post('projects/{project}/time-entries/portal-visibility', [TimeEntryController::class, 'updatePortalVisibility'])->name('projects.time-entries.portal-visibility');
        Route::resource('projects.time-entries', TimeEntryController::class)->except(['index', 'show']);
        // Zeitaufteilung (Feature 103, MVP-514): Anteile eines Zeiteintrags auf Dimensionen.
        Route::get('time-entries/{timeEntry}/allocations', [\App\Http\Controllers\Time\TimeAllocationController::class, 'edit'])->name('time-entries.allocations.edit');
        Route::put('time-entries/{timeEntry}/allocations', [\App\Http\Controllers\Time\TimeAllocationController::class, 'update'])->name('time-entries.allocations.update');
        Route::resource('projects.billing-rules', ProjectBillingRuleController::class)->except(['index', 'show']);
        Route::patch('projects/{project}/billing-settings', [ProjectBillingRuleController::class, 'updateSettings'])->name('projects.billing-settings.update');
        // Sollzeiten je Person (Feature 194, MVP-1467).
        Route::get('projects/{project}/time-targets', [\App\Http\Controllers\Project\ProjectTimeTargetController::class, 'edit'])->name('projects.time-targets.edit');
        Route::put('projects/{project}/time-targets', [\App\Http\Controllers\Project\ProjectTimeTargetController::class, 'update'])->name('projects.time-targets.update');
        Route::post('projects/{project}/time-shortfalls/{shortfall}/acknowledge', [\App\Http\Controllers\Project\ProjectTimeTargetController::class, 'acknowledge'])->name('projects.time-shortfalls.acknowledge');
        // Projektstufe der Satzhierarchie (MVP-482) — eigene Route, damit das
        // Taktungsformular die Sätze nicht mit leeren Werten überschreibt.
        Route::patch('projects/{project}/rates', [ProjectBillingRuleController::class, 'updateRates'])->name('projects.rates.update');

        Route::resource('projects.recurrence-rules', ProjectRecurrenceRuleController::class)
            ->except(['index', 'show']);
        Route::post('projects/{project}/recurrence-rules/{recurrence_rule}/run', [ProjectRecurrenceRuleController::class, 'run'])
            ->name('projects.recurrence-rules.run');

        // ── Stundenzettel (an Projekt gekoppelt) ────────────────────────────────
        Route::get('timesheets', [TimesheetController::class, 'index'])->name('timesheets.index');
        Route::get('timesheets/create', [TimesheetController::class, 'pick'])->name('timesheets.create');
        Route::post('timesheets/quick', [TimesheetController::class, 'storeQuick'])->name('timesheets.quick');
        Route::resource('projects.timesheets', TimesheetController::class)
            ->parameters(['timesheets' => 'timesheet'])
            ->except(['index']);
        Route::post('projects/{project}/timesheets/{timesheet}/submit', [TimesheetController::class, 'submit'])
            ->name('projects.timesheets.submit');

        Route::get('projects/{project}/timesheets/{timesheet}/entries/create', [TimesheetEntryController::class, 'create'])->name('projects.timesheets.entries.create');
        // Bereits erfasste Zeiten des Tages (Stoppuhr, Heute-Leiste, Importe)
        // an den Zettel hängen, statt sie abzutippen.
        Route::get('projects/{project}/timesheets/{timesheet}/entries/adopt', [TimesheetEntryController::class, 'adoptForm'])->name('projects.timesheets.entries.adopt.form');
        Route::post('projects/{project}/timesheets/{timesheet}/entries/adopt', [TimesheetEntryController::class, 'adopt'])->name('projects.timesheets.entries.adopt');
        Route::post('projects/{project}/timesheets/{timesheet}/entries', [TimesheetEntryController::class, 'store'])->name('projects.timesheets.entries.store');
        Route::get('projects/{project}/timesheets/{timesheet}/entries/{entry}/edit', [TimesheetEntryController::class, 'edit'])->name('projects.timesheets.entries.edit');
        Route::put('projects/{project}/timesheets/{timesheet}/entries/{entry}', [TimesheetEntryController::class, 'update'])->name('projects.timesheets.entries.update');
        Route::delete('projects/{project}/timesheets/{timesheet}/entries/{entry}', [TimesheetEntryController::class, 'destroy'])->name('projects.timesheets.entries.destroy');

        Route::get('projects/{project}/timesheets/{timesheet}/materials/create', [TimesheetMaterialController::class, 'create'])->name('projects.timesheets.materials.create');
        Route::post('projects/{project}/timesheets/{timesheet}/materials', [TimesheetMaterialController::class, 'store'])->name('projects.timesheets.materials.store');
        Route::get('projects/{project}/timesheets/{timesheet}/materials/{usage}/edit', [TimesheetMaterialController::class, 'edit'])->name('projects.timesheets.materials.edit');
        Route::put('projects/{project}/timesheets/{timesheet}/materials/{usage}', [TimesheetMaterialController::class, 'update'])->name('projects.timesheets.materials.update');
        Route::delete('projects/{project}/timesheets/{timesheet}/materials/{usage}', [TimesheetMaterialController::class, 'destroy'])->name('projects.timesheets.materials.destroy');

        Route::post('projects/{project}/timesheets/{timesheet}/sign', [TimesheetSignatureController::class, 'store'])->name('projects.timesheets.sign');
        Route::post('projects/{project}/timesheets/{timesheet}/lock', [TimesheetSignatureController::class, 'lock'])->name('projects.timesheets.lock');
        Route::post('projects/{project}/timesheets/{timesheet}/unlock', [TimesheetSignatureController::class, 'unlock'])->name('projects.timesheets.unlock');
        Route::get('projects/{project}/timesheets/{timesheet}/pdf', [TimesheetSignatureController::class, 'pdf'])->name('projects.timesheets.pdf');
        Route::post('projects/{project}/timesheets/{timesheet}/magic-link', [TimesheetSignatureController::class, 'magicLink'])->name('projects.timesheets.magic-link');
        // Magic-Link widerrufen (Feature 012 MVP; Vollaudit 2026-07, M6).
        Route::delete('projects/{project}/timesheets/{timesheet}/magic-link', [TimesheetSignatureController::class, 'revokeMagicLink'])->name('projects.timesheets.magic-link.revoke');

        // ── Stoppuhr ────────────────────────────────────────────────────────────
        Route::post('stopwatch/start', [StopwatchController::class, 'start'])->name('stopwatch.start');
        Route::post('stopwatch/stop', [StopwatchController::class, 'stop'])->name('stopwatch.stop');
        // ── Stempeluhr / Anwesenheit ──────────────────────────────────────────────────────────
        Route::get('attendance', [AttendanceController::class, 'index'])->name('attendance.index');
        Route::get('attendance/current', [AttendanceController::class, 'current'])->name('attendance.current');
        Route::post('attendance/clock-in', [AttendanceController::class, 'clockIn'])->name('attendance.clock-in');
        Route::post('attendance/clock-out', [AttendanceController::class, 'clockOut'])->name('attendance.clock-out');
        Route::post('attendance/break', [AttendanceController::class, 'break'])->name('attendance.break');
        // Zwischen-Status Homeoffice/Dienstgang (Feature 103, MVP-532).
        Route::post('attendance/intermediate', [AttendanceController::class, 'intermediate'])->name('attendance.intermediate');
        Route::post('attendance/cancel', [AttendanceController::class, 'cancel'])->name('attendance.cancel');
        // Eigene Stempelung korrigieren, online und offline derselbe Dialog (MVP-1595).
        Route::post('attendance/{attendance}/korrektur', [AttendanceController::class, 'correct'])->name('attendance.correct');
        // QR-/NFC-Check-in an Standort oder Fahrzeug (MVP-800).
        Route::get('checkin/{token}', [\App\Http\Controllers\Attendance\CheckinController::class, 'show'])->name('checkin.show');
        Route::post('checkin/{token}', [\App\Http\Controllers\Attendance\CheckinController::class, 'stamp'])->middleware('throttle:30,1')->name('checkin.stamp');

        // ── Tages-Dashboard ───────────────────────────────────────────────────
        Route::get('today', [TodayController::class, 'show'])->name('today.show');
        // Quick-Buchung offener Blöcke → Projekt (MVP-015, Rang 37).
        Route::post('today/quick-book', [QuickBookController::class, 'store'])->name('today.quick-book');
        Route::post('today/quick-book/alle', [QuickBookController::class, 'storeAll'])->name('today.quick-book-all'); // MVP-923
        // Eingabeleiste (Toggl-artig): manuelle Buchung + projektabhängige Optionen.
        Route::post('today/entry-bar', [TimeEntryBarController::class, 'store'])->name('today.entry-bar.store');
        Route::get('today/entry-bar/{project}/options', [TimeEntryBarController::class, 'options'])->name('today.entry-bar.options');
        // Material auf „Heute“: offener Stundenzettel von Projekt und Tag (MVP-1594).
        Route::post('today/material', [TimesheetMaterialController::class, 'storeForDay'])->name('today.material.store');

        // ── Verwaltungszeiten ( nicht-projektgebundene TimeEntries ) ───────────────────────
        Route::get('time-entries/admin/create', [AdminTimeEntryController::class, 'create'])->name('admin-time-entries.create');
        Route::post('time-entries/admin', [AdminTimeEntryController::class, 'store'])->name('admin-time-entries.store');
        Route::get('time-entries/admin/{timeEntry}/edit', [AdminTimeEntryController::class, 'edit'])->name('admin-time-entries.edit');
        Route::put('time-entries/admin/{timeEntry}', [AdminTimeEntryController::class, 'update'])->name('admin-time-entries.update');
        Route::delete('time-entries/admin/{timeEntry}', [AdminTimeEntryController::class, 'destroy'])->name('admin-time-entries.destroy');

        // ── Tätigkeitskategorien (Admin) ────────────────────────────────────────
        Route::get('activity-categories', [ActivityCategoryController::class, 'index'])->name('activity-categories.index');
        Route::get('activity-categories/create', [ActivityCategoryController::class, 'create'])->name('activity-categories.create');
        Route::post('activity-categories', [ActivityCategoryController::class, 'store'])->name('activity-categories.store');
        Route::get('activity-categories/{activityCategory}/edit', [ActivityCategoryController::class, 'edit'])->name('activity-categories.edit');
        Route::put('activity-categories/{activityCategory}', [ActivityCategoryController::class, 'update'])->name('activity-categories.update');
        Route::delete('activity-categories/{activityCategory}', [ActivityCategoryController::class, 'destroy'])->name('activity-categories.destroy');

        // ── Fahrtenbuch ────────────────────────────────────────────────────
        Route::get('travel-logs', [TravelLogController::class, 'index'])->name('travel-logs.index');
        Route::get('travel-logs/export', [TravelLogController::class, 'export'])->name('travel-logs.export');
        Route::get('travel-logs/create', [TravelLogController::class, 'create'])->name('travel-logs.create');
        Route::post('travel-logs', [TravelLogController::class, 'store'])->name('travel-logs.store');
        Route::get('travel-logs/{travelLog}/edit', [TravelLogController::class, 'edit'])->name('travel-logs.edit');
        Route::put('travel-logs/{travelLog}', [TravelLogController::class, 'update'])->name('travel-logs.update');
        Route::delete('travel-logs/{travelLog}', [TravelLogController::class, 'destroy'])->name('travel-logs.destroy');
        // Feature 137: explizite Festschreibung (Fahrtenbuch-Modus).
        Route::post('travel-logs/{travelLog}/lock', [TravelLogController::class, 'lock'])->name('travel-logs.lock');
        Route::get('travel-logs/{travelLog}/sign', [TravelLogController::class, 'signForm'])->name('travel-logs.sign-form');
        Route::post('travel-logs/{travelLog}/sign', [TravelLogController::class, 'sign'])->name('travel-logs.sign');
        Route::post('travel-logs/{travelLog}/per-diem', [PerDiemTripController::class, 'fromTravelLog'])->name('travel-logs.per-diem.generate');

        // ── Spesen / Auslagen ──────────────────────────────────────────────
        Route::get('expenses', [ExpenseController::class, 'index'])->name('expenses.index');
        Route::get('expenses/export', [ExpenseController::class, 'export'])->name('expenses.export');
        Route::get('expenses/create', [ExpenseController::class, 'create'])->name('expenses.create');
        Route::post('expenses', [ExpenseController::class, 'store'])->name('expenses.store');
        Route::get('expenses/{expense}/edit', [ExpenseController::class, 'edit'])->name('expenses.edit');
        // Belegdatei zur Auslage (Feature 105, MVP-550)
        // Scan-Beleg → Entwurfs-Auslage (Feature 088 P3, MVP-669).
        Route::post('expenses/scan', [ExpenseController::class, 'scan'])->name('expenses.scan');
        Route::get('expenses/{expense}/beleg', [ExpenseController::class, 'receipt'])->name('expenses.receipt');
        // Zuordnung Auslage ↔ Buchhaltungsbeleg (Feature 105, MVP-551)
        Route::post('expenses/{expense}/buchungsbeleg', [ExpenseController::class, 'linkVoucher'])->name('expenses.link-voucher');
        Route::delete('expenses/{expense}/buchungsbeleg', [ExpenseController::class, 'unlinkVoucher'])->name('expenses.unlink-voucher');
        // Aktiver Belegpush (Feature 106): Auslage → Einkaufsbeleg im führenden System.
        Route::post('expenses/{expense}/buchungsbeleg/push', [ExpenseController::class, 'pushVoucher'])->name('expenses.push-voucher');
        // Korrektur per Gegenbeleg (MVP-802).
        Route::post('expenses/{expense}/buchungsbeleg/korrektur', [ExpenseController::class, 'correct'])->name('expenses.correct');
        Route::put('expenses/{expense}', [ExpenseController::class, 'update'])->name('expenses.update');
        Route::delete('expenses/{expense}', [ExpenseController::class, 'destroy'])->name('expenses.destroy');
        Route::post('expenses/{expense}/submit', [ExpenseController::class, 'submit'])->name('expenses.submit');
        Route::post('expenses/{expense}/cancel', [ExpenseController::class, 'cancel'])->name('expenses.cancel');

        // ── Offene Punkte (Snagging / Restpunkte) ──────────────────────────
        Route::get('open-issues/create', [OpenIssueController::class, 'create'])->name('open-issues.create');
        Route::post('open-issues', [OpenIssueController::class, 'store'])->name('open-issues.store');
        Route::get('open-issues/{issue}', [OpenIssueController::class, 'show'])->name('open-issues.show');
        Route::post('open-issues/{issue}/comments', [OpenIssueController::class, 'comment'])->name('open-issues.comments.store');
        Route::get('open-issues/{issue}/edit', [OpenIssueController::class, 'edit'])->name('open-issues.edit');
        Route::get('open-issues/{issue}/assignee', [OpenIssueController::class, 'assignForm'])->name('open-issues.assign.form');
        Route::put('open-issues/{issue}', [OpenIssueController::class, 'update'])->name('open-issues.update');
        Route::delete('open-issues/{issue}', [OpenIssueController::class, 'destroy'])->name('open-issues.destroy');
        Route::put('open-issues/{issue}/assignee', [OpenIssueController::class, 'assign'])->name('open-issues.assign');
        Route::post('open-issues/{issue}/ticket', [OpenIssueController::class, 'ticket'])->name('open-issues.ticket');
        Route::get('open-issues/{issue}/transitions/{action}', [OpenIssueController::class, 'transitionForm'])
            ->whereIn('action', ['block', 'complete', 'wontDo', 'reopen'])
            ->name('open-issues.transition.form');
        Route::post('open-issues/{issue}/transitions/{action}', [OpenIssueController::class, 'transition'])
            ->whereIn('action', ['start', 'block', 'unblock', 'complete', 'wontDo', 'reopen'])
            ->name('open-issues.transition');

        // ── Sicherheitsereignis-Register (Arbeitsschutz, Feature 013) ──────
        Route::get('safety-events', [SafetyEventController::class, 'index'])->name('safety-events.index');
        Route::get('safety-events/create', [SafetyEventController::class, 'create'])->name('safety-events.create');
        Route::post('safety-events', [SafetyEventController::class, 'store'])->name('safety-events.store');
        Route::get('safety-events/{safety_event}', [SafetyEventController::class, 'show'])->name('safety-events.show');
        Route::get('safety-events/{safety_event}/edit', [SafetyEventController::class, 'edit'])->name('safety-events.edit');
        Route::put('safety-events/{safety_event}', [SafetyEventController::class, 'update'])->name('safety-events.update');
        Route::post('safety-events/{safety_event}/transition', [SafetyEventController::class, 'transition'])->name('safety-events.transition');
        Route::post('safety-events/{safety_event}/follow-up', [SafetyEventController::class, 'followUp'])->name('safety-events.follow-up');
        Route::delete('safety-events/{safety_event}', [SafetyEventController::class, 'destroy'])->name('safety-events.destroy');

        // ── Vereinsverwaltung (Feature 159, MVP-842): Mitglieder, Gruppen, Abteilungen, Wechselvorschläge ──
        // Plan-Modul module.club (config/plans.php); Rechte club.viewAny/manage, Gruppenleitung club.groups.lead.
        Route::prefix('verein')->name('club.')->group(function (): void {
            Route::get('mitglieder', [\App\Http\Controllers\Club\ClubMemberController::class, 'index'])->name('members.index');
            Route::get('mitglieder/create', [\App\Http\Controllers\Club\ClubMemberController::class, 'create'])->name('members.create');
            Route::post('mitglieder', [\App\Http\Controllers\Club\ClubMemberController::class, 'store'])->name('members.store');
            Route::get('mitglieder/{member}', [\App\Http\Controllers\Club\ClubMemberController::class, 'show'])->name('members.show');
            Route::get('mitglieder/{member}/edit', [\App\Http\Controllers\Club\ClubMemberController::class, 'edit'])->name('members.edit');
            Route::put('mitglieder/{member}', [\App\Http\Controllers\Club\ClubMemberController::class, 'update'])->name('members.update');
            Route::delete('mitglieder/{member}', [\App\Http\Controllers\Club\ClubMemberController::class, 'destroy'])->name('members.destroy');
            Route::get('mitglieder/{member}/art', [\App\Http\Controllers\Club\ClubMemberController::class, 'kindDialog'])->name('members.kind.edit');
            Route::post('mitglieder/{member}/art', [\App\Http\Controllers\Club\ClubMemberController::class, 'changeKind'])->name('members.kind.update');
            Route::get('mitglieder/{member}/austritt', [\App\Http\Controllers\Club\ClubMemberController::class, 'leaveDialog'])->name('members.leave.edit');
            Route::post('mitglieder/{member}/austritt', [\App\Http\Controllers\Club\ClubMemberController::class, 'leave'])->name('members.leave');
            Route::get('mitglieder/{member}/vertretungen/create', [\App\Http\Controllers\Club\ClubGuardianController::class, 'create'])->name('members.guardians.create');
            Route::post('mitglieder/{member}/vertretungen', [\App\Http\Controllers\Club\ClubGuardianController::class, 'store'])->name('members.guardians.store');
            Route::get('mitglieder/{member}/vertretungen/{guardian}/edit', [\App\Http\Controllers\Club\ClubGuardianController::class, 'edit'])->name('members.guardians.edit');
            Route::put('mitglieder/{member}/vertretungen/{guardian}', [\App\Http\Controllers\Club\ClubGuardianController::class, 'update'])->name('members.guardians.update');
            Route::post('mitglieder/{member}/vertretungen/{guardian}/widerruf', [\App\Http\Controllers\Club\ClubGuardianController::class, 'revoke'])->name('members.guardians.revoke');

            Route::post('gruppen/kriterien-pruefen', [\App\Http\Controllers\Club\ClubGroupController::class, 'refreshProposals'])->name('groups.refresh-proposals');
            Route::get('gruppen', [\App\Http\Controllers\Club\ClubGroupController::class, 'index'])->name('groups.index');
            Route::get('gruppen/create', [\App\Http\Controllers\Club\ClubGroupController::class, 'create'])->name('groups.create');
            Route::post('gruppen', [\App\Http\Controllers\Club\ClubGroupController::class, 'store'])->name('groups.store');
            Route::get('gruppen/{group}', [\App\Http\Controllers\Club\ClubGroupController::class, 'show'])->name('groups.show');
            Route::get('gruppen/{group}/edit', [\App\Http\Controllers\Club\ClubGroupController::class, 'edit'])->name('groups.edit');
            Route::put('gruppen/{group}', [\App\Http\Controllers\Club\ClubGroupController::class, 'update'])->name('groups.update');
            Route::delete('gruppen/{group}', [\App\Http\Controllers\Club\ClubGroupController::class, 'destroy'])->name('groups.destroy');
            Route::get('gruppen/{group}/aufnahme', [\App\Http\Controllers\Club\ClubGroupController::class, 'admitDialog'])->name('groups.admit.create');
            Route::post('gruppen/{group}/aufnahme', [\App\Http\Controllers\Club\ClubGroupController::class, 'admit'])->name('groups.admit');
            Route::get('gruppen/{group}/zuordnungen/{membership}/freigeben', [\App\Http\Controllers\Club\ClubGroupController::class, 'approveDialog'])->name('groups.memberships.approve.edit');
            Route::post('gruppen/{group}/zuordnungen/{membership}/freigeben', [\App\Http\Controllers\Club\ClubGroupController::class, 'approve'])->name('groups.memberships.approve');
            Route::post('gruppen/{group}/zuordnungen/{membership}/ablehnen', [\App\Http\Controllers\Club\ClubGroupController::class, 'reject'])->name('groups.memberships.reject');
            Route::get('gruppen/{group}/zuordnungen/{membership}/beenden', [\App\Http\Controllers\Club\ClubGroupController::class, 'endDialog'])->name('groups.memberships.end.edit');
            Route::post('gruppen/{group}/zuordnungen/{membership}/beenden', [\App\Http\Controllers\Club\ClubGroupController::class, 'end'])->name('groups.memberships.end');

            // Vereinstermine (MVP-843): Event-Zeilen des Kalenders mit Vereinsdetails.
            Route::get('termine', [\App\Http\Controllers\Club\ClubEventController::class, 'index'])->name('events.index');
            Route::get('termine/create', [\App\Http\Controllers\Club\ClubEventController::class, 'create'])->name('events.create');
            Route::post('termine', [\App\Http\Controllers\Club\ClubEventController::class, 'store'])->name('events.store');
            Route::get('termine/{event}', [\App\Http\Controllers\Club\ClubEventController::class, 'show'])->name('events.show');
            Route::get('termine/{event}/edit', [\App\Http\Controllers\Club\ClubEventController::class, 'edit'])->name('events.edit');
            Route::put('termine/{event}', [\App\Http\Controllers\Club\ClubEventController::class, 'update'])->name('events.update');
            Route::get('termine/{event}/absage', [\App\Http\Controllers\Club\ClubEventController::class, 'cancelDialog'])->name('events.cancel.edit');
            Route::post('termine/{event}/absage', [\App\Http\Controllers\Club\ClubEventController::class, 'cancel'])->name('events.cancel');
            Route::post('termine/{event}/check-in-code', [\App\Http\Controllers\Club\ClubEventController::class, 'checkinCode'])->name('events.checkin-code');
            Route::get('termine/{event}/anmeldung', [\App\Http\Controllers\Club\ClubEventController::class, 'registerDialog'])->name('events.register.create');
            Route::post('termine/{event}/anmeldung', [\App\Http\Controllers\Club\ClubEventController::class, 'register'])->name('events.register');
            Route::post('termine/{event}/teilnahmen/{participation}/absagen', [\App\Http\Controllers\Club\ClubEventController::class, 'cancelRegistration'])->name('events.participations.cancel');
            // Anwesenheit je Termin (MVP-844): Liste, Bestätigung, Korrekturen.
            Route::get('termine/{event}/anwesenheit', [\App\Http\Controllers\Club\ClubAttendanceController::class, 'show'])->name('events.attendance.show');
            Route::post('termine/{event}/anwesenheit', [\App\Http\Controllers\Club\ClubAttendanceController::class, 'save'])->name('events.attendance.save');
            Route::post('termine/{event}/anwesenheit/bestaetigen', [\App\Http\Controllers\Club\ClubAttendanceController::class, 'confirm'])->name('events.attendance.confirm');
            Route::get('termine/{event}/anwesenheit/oeffnen', [\App\Http\Controllers\Club\ClubAttendanceController::class, 'reopenDialog'])->name('events.attendance.reopen.edit');
            Route::post('termine/{event}/anwesenheit/oeffnen', [\App\Http\Controllers\Club\ClubAttendanceController::class, 'reopen'])->name('events.attendance.reopen');
            Route::get('termine/{event}/anwesenheit/spontan', [\App\Http\Controllers\Club\ClubAttendanceController::class, 'spontaneousDialog'])->name('events.attendance.spontaneous.create');
            Route::post('termine/{event}/anwesenheit/spontan', [\App\Http\Controllers\Club\ClubAttendanceController::class, 'spontaneous'])->name('events.attendance.spontaneous');
            Route::get('termine/{event}/anwesenheit/{record}/edit', [\App\Http\Controllers\Club\ClubAttendanceController::class, 'editRecord'])->name('events.attendance.records.edit');
            Route::put('termine/{event}/anwesenheit/{record}', [\App\Http\Controllers\Club\ClubAttendanceController::class, 'updateRecord'])->name('events.attendance.records.update');
            Route::get('termine/{event}/anwesenheit/{record}/ueberschneidung', [\App\Http\Controllers\Club\ClubAttendanceController::class, 'overlapDialog'])->name('events.attendance.records.overlap.edit');
            Route::post('termine/{event}/anwesenheit/{record}/ueberschneidung', [\App\Http\Controllers\Club\ClubAttendanceController::class, 'clearOverlap'])->name('events.attendance.records.overlap');
            Route::get('nachweise', [\App\Http\Controllers\Club\ClubAttendanceController::class, 'index'])->name('attendance.index');
            // Graduierungen (MVP-846): Ordnungen, Grade, Regelversionen, Voraussetzungen; Anerkennung und Nachweise je Mitglied.
            Route::get('einstellungen', [\App\Http\Controllers\Club\ClubSettingsController::class, 'edit'])->name('settings.edit');
            Route::put('einstellungen', [\App\Http\Controllers\Club\ClubSettingsController::class, 'update'])->name('settings.update');
            Route::get('graduierungen', [\App\Http\Controllers\Club\ClubGradingController::class, 'index'])->name('grading.index');
            Route::get('graduierungen/create', [\App\Http\Controllers\Club\ClubGradingController::class, 'create'])->name('grading.create');
            Route::post('graduierungen', [\App\Http\Controllers\Club\ClubGradingController::class, 'store'])->name('grading.store');
            Route::get('graduierungen/grad/{grade}/edit', [\App\Http\Controllers\Club\ClubGradingController::class, 'editGrade'])->name('grading.grades.edit');
            Route::put('graduierungen/grad/{grade}', [\App\Http\Controllers\Club\ClubGradingController::class, 'updateGrade'])->name('grading.grades.update');
            Route::delete('graduierungen/grad/{grade}', [\App\Http\Controllers\Club\ClubGradingController::class, 'destroyGrade'])->name('grading.grades.destroy');
            Route::get('graduierungen/version/{version}/edit', [\App\Http\Controllers\Club\ClubGradingController::class, 'editVersion'])->name('grading.versions.edit');
            Route::put('graduierungen/version/{version}', [\App\Http\Controllers\Club\ClubGradingController::class, 'updateVersion'])->name('grading.versions.update');
            Route::post('graduierungen/version/{version}/aktivieren', [\App\Http\Controllers\Club\ClubGradingController::class, 'activateVersion'])->name('grading.versions.activate');
            Route::get('graduierungen/version/{version}/grad/{grade}/edit', [\App\Http\Controllers\Club\ClubGradingController::class, 'editRequirement'])->name('grading.requirements.edit');
            Route::put('graduierungen/version/{version}/grad/{grade}', [\App\Http\Controllers\Club\ClubGradingController::class, 'updateRequirement'])->name('grading.requirements.update');
            Route::delete('graduierungen/voraussetzung/{requirement}', [\App\Http\Controllers\Club\ClubGradingController::class, 'destroyRequirement'])->name('grading.requirements.destroy');
            Route::get('graduierungen/{system}', [\App\Http\Controllers\Club\ClubGradingController::class, 'show'])->name('grading.show');
            Route::get('graduierungen/{system}/edit', [\App\Http\Controllers\Club\ClubGradingController::class, 'edit'])->name('grading.edit');
            Route::put('graduierungen/{system}', [\App\Http\Controllers\Club\ClubGradingController::class, 'update'])->name('grading.update');
            Route::delete('graduierungen/{system}', [\App\Http\Controllers\Club\ClubGradingController::class, 'destroy'])->name('grading.destroy');
            Route::get('graduierungen/{system}/grad/create', [\App\Http\Controllers\Club\ClubGradingController::class, 'createGrade'])->name('grading.grades.create');
            Route::post('graduierungen/{system}/grad', [\App\Http\Controllers\Club\ClubGradingController::class, 'storeGrade'])->name('grading.grades.store');
            Route::post('graduierungen/{system}/version', [\App\Http\Controllers\Club\ClubGradingController::class, 'storeVersion'])->name('grading.versions.store');
            Route::get('mitglieder/{member}/graduierung', [\App\Http\Controllers\Club\ClubMemberGradeController::class, 'show'])->name('members.grading');
            Route::get('mitglieder/{member}/graduierung/anerkennen', [\App\Http\Controllers\Club\ClubMemberGradeController::class, 'createGrade'])->name('members.grades.create');
            Route::post('mitglieder/{member}/graduierung/anerkennen', [\App\Http\Controllers\Club\ClubMemberGradeController::class, 'storeGrade'])->name('members.grades.store');
            Route::get('mitglieder/{member}/graduierung/{memberGrade}/widerrufen', [\App\Http\Controllers\Club\ClubMemberGradeController::class, 'revokeDialog'])->name('members.grades.revoke.edit');
            Route::post('mitglieder/{member}/graduierung/{memberGrade}/widerrufen', [\App\Http\Controllers\Club\ClubMemberGradeController::class, 'revoke'])->name('members.grades.revoke');
            Route::get('mitglieder/{member}/nachweise/create', [\App\Http\Controllers\Club\ClubMemberGradeController::class, 'createProof'])->name('members.proofs.create');
            Route::post('mitglieder/{member}/nachweise', [\App\Http\Controllers\Club\ClubMemberGradeController::class, 'storeProof'])->name('members.proofs.store');
            Route::get('mitglieder/{member}/nachweise/{proof}/edit', [\App\Http\Controllers\Club\ClubMemberGradeController::class, 'editProof'])->name('members.proofs.edit');
            Route::put('mitglieder/{member}/nachweise/{proof}', [\App\Http\Controllers\Club\ClubMemberGradeController::class, 'updateProof'])->name('members.proofs.update');
            Route::delete('mitglieder/{member}/nachweise/{proof}', [\App\Http\Controllers\Club\ClubMemberGradeController::class, 'destroyProof'])->name('members.proofs.destroy');
            // Beiträge (MVP-849): Tarife, Sätze, Zuschläge, Beitragskonten, Zuordnungen, Befreiungen, Vorschau.
            // Spenden und Zuwendungsbestätigungen (MVP-1003).
            Route::get('beitraege/spenden', [\App\Http\Controllers\Club\ClubDonationController::class, 'index'])->name('fees.donations.index');
            Route::get('beitraege/spenden/neu', [\App\Http\Controllers\Club\ClubDonationController::class, 'form'])->name('fees.donations.create');
            Route::post('beitraege/spenden', [\App\Http\Controllers\Club\ClubDonationController::class, 'store'])->name('fees.donations.store');
            Route::post('beitraege/spenden/sammelbestaetigung', [\App\Http\Controllers\Club\ClubDonationController::class, 'issueCollective'])->name('fees.donations.collective');
            Route::get('beitraege/spenden/bestaetigungen/{receipt}/pdf', [\App\Http\Controllers\Club\ClubDonationController::class, 'pdf'])->name('fees.donations.receipts.pdf');
            Route::get('beitraege/spenden/{donation}/bearbeiten', [\App\Http\Controllers\Club\ClubDonationController::class, 'form'])->name('fees.donations.edit');
            Route::put('beitraege/spenden/{donation}', [\App\Http\Controllers\Club\ClubDonationController::class, 'update'])->name('fees.donations.update');
            Route::delete('beitraege/spenden/{donation}', [\App\Http\Controllers\Club\ClubDonationController::class, 'destroy'])->name('fees.donations.destroy');
            Route::post('beitraege/spenden/{donation}/bestaetigung', [\App\Http\Controllers\Club\ClubDonationController::class, 'issue'])->name('fees.donations.issue');
            Route::get('beitraege/tarife', [\App\Http\Controllers\Club\ClubFeeTariffController::class, 'index'])->name('fees.tariffs.index');
            Route::get('beitraege/tarife/create', [\App\Http\Controllers\Club\ClubFeeTariffController::class, 'create'])->name('fees.tariffs.create');
            Route::post('beitraege/tarife', [\App\Http\Controllers\Club\ClubFeeTariffController::class, 'store'])->name('fees.tariffs.store');
            Route::get('beitraege/tarife/{tariff}/edit', [\App\Http\Controllers\Club\ClubFeeTariffController::class, 'edit'])->name('fees.tariffs.edit');
            Route::put('beitraege/tarife/{tariff}', [\App\Http\Controllers\Club\ClubFeeTariffController::class, 'update'])->name('fees.tariffs.update');
            Route::delete('beitraege/tarife/{tariff}', [\App\Http\Controllers\Club\ClubFeeTariffController::class, 'destroy'])->name('fees.tariffs.destroy');
            Route::get('beitraege/tarife/{tariff}/satz/create', [\App\Http\Controllers\Club\ClubFeeTariffController::class, 'createRate'])->name('fees.rates.create');
            Route::post('beitraege/tarife/{tariff}/satz', [\App\Http\Controllers\Club\ClubFeeTariffController::class, 'storeRate'])->name('fees.rates.store');
            Route::get('beitraege/saetze/{rate}/edit', [\App\Http\Controllers\Club\ClubFeeTariffController::class, 'editRate'])->name('fees.rates.edit');
            Route::put('beitraege/saetze/{rate}', [\App\Http\Controllers\Club\ClubFeeTariffController::class, 'updateRate'])->name('fees.rates.update');
            Route::delete('beitraege/saetze/{rate}', [\App\Http\Controllers\Club\ClubFeeTariffController::class, 'destroyRate'])->name('fees.rates.destroy');
            Route::get('beitraege/zuschlaege/create', [\App\Http\Controllers\Club\ClubFeeTariffController::class, 'createSurcharge'])->name('fees.surcharges.create');
            Route::post('beitraege/zuschlaege', [\App\Http\Controllers\Club\ClubFeeTariffController::class, 'storeSurcharge'])->name('fees.surcharges.store');
            Route::get('beitraege/zuschlaege/{surcharge}/edit', [\App\Http\Controllers\Club\ClubFeeTariffController::class, 'editSurcharge'])->name('fees.surcharges.edit');
            Route::put('beitraege/zuschlaege/{surcharge}', [\App\Http\Controllers\Club\ClubFeeTariffController::class, 'updateSurcharge'])->name('fees.surcharges.update');
            Route::delete('beitraege/zuschlaege/{surcharge}', [\App\Http\Controllers\Club\ClubFeeTariffController::class, 'destroySurcharge'])->name('fees.surcharges.destroy');
            // Wettkämpfe, Leistungen, Startrechte, Nachweisliste (MVP-855).
            Route::get('wettkaempfe', [\App\Http\Controllers\Club\ClubCompetitionController::class, 'index'])->name('competitions.index');
            Route::get('wettkaempfe/create', [\App\Http\Controllers\Club\ClubCompetitionController::class, 'create'])->name('competitions.create');
            Route::post('wettkaempfe', [\App\Http\Controllers\Club\ClubCompetitionController::class, 'store'])->name('competitions.store');
            Route::get('wettkaempfe/{event}', [\App\Http\Controllers\Club\ClubCompetitionController::class, 'show'])->name('competitions.show');
            Route::get('wettkaempfe/{event}/edit', [\App\Http\Controllers\Club\ClubCompetitionController::class, 'edit'])->name('competitions.edit');
            Route::put('wettkaempfe/{event}', [\App\Http\Controllers\Club\ClubCompetitionController::class, 'update'])->name('competitions.update');
            Route::get('wettkaempfe/{event}/meldungen/create', [\App\Http\Controllers\Club\ClubCompetitionController::class, 'entryDialog'])->name('competitions.entries.create');
            Route::post('wettkaempfe/{event}/meldungen', [\App\Http\Controllers\Club\ClubCompetitionController::class, 'enter'])->name('competitions.entries.store');
            Route::post('wettkaempfe/{event}/meldungen/{entry}/klaeren', [\App\Http\Controllers\Club\ClubCompetitionController::class, 'clearEntry'])->name('competitions.entries.clear');
            Route::post('wettkaempfe/{event}/meldungen/{entry}/zurueckziehen', [\App\Http\Controllers\Club\ClubCompetitionController::class, 'withdraw'])->name('competitions.entries.withdraw');
            Route::get('wettkaempfe/{event}/meldungen/{entry}/ergebnis', [\App\Http\Controllers\Club\ClubCompetitionController::class, 'resultDialog'])->name('competitions.entries.result.edit');
            Route::post('wettkaempfe/{event}/meldungen/{entry}/ergebnis', [\App\Http\Controllers\Club\ClubCompetitionController::class, 'recordResult'])->name('competitions.entries.result');
            Route::get('mitglieder/{member}/leistungen/create', [\App\Http\Controllers\Club\ClubPerformanceController::class, 'create'])->name('members.performances.create');
            Route::post('mitglieder/{member}/leistungen', [\App\Http\Controllers\Club\ClubPerformanceController::class, 'store'])->name('members.performances.store');
            Route::get('mitglieder/{member}/leistungen/{performance}/edit', [\App\Http\Controllers\Club\ClubPerformanceController::class, 'edit'])->name('members.performances.edit');
            Route::put('mitglieder/{member}/leistungen/{performance}', [\App\Http\Controllers\Club\ClubPerformanceController::class, 'update'])->name('members.performances.update');
            Route::post('mitglieder/{member}/leistungen/{performance}/bestaetigen', [\App\Http\Controllers\Club\ClubPerformanceController::class, 'confirm'])->name('members.performances.confirm');
            Route::delete('mitglieder/{member}/leistungen/{performance}', [\App\Http\Controllers\Club\ClubPerformanceController::class, 'destroy'])->name('members.performances.destroy');
            Route::get('mitglieder/{member}/startrechte/create', [\App\Http\Controllers\Club\ClubPerformanceController::class, 'startRightDialog'])->name('members.startrights.create');
            Route::post('mitglieder/{member}/startrechte', [\App\Http\Controllers\Club\ClubPerformanceController::class, 'grantStartRight'])->name('members.startrights.store');
            Route::delete('mitglieder/{member}/startrechte/{startRight}', [\App\Http\Controllers\Club\ClubPerformanceController::class, 'revokeStartRight'])->name('members.startrights.destroy');
            Route::get('nachweisliste', [\App\Http\Controllers\Club\ClubAttendanceRequirementController::class, 'index'])->name('requirements.index');
            Route::get('nachweisliste/create', [\App\Http\Controllers\Club\ClubAttendanceRequirementController::class, 'create'])->name('requirements.create');
            Route::post('nachweisliste', [\App\Http\Controllers\Club\ClubAttendanceRequirementController::class, 'store'])->name('requirements.store');
            Route::get('nachweisliste/{requirement}/edit', [\App\Http\Controllers\Club\ClubAttendanceRequirementController::class, 'edit'])->name('requirements.edit');
            Route::put('nachweisliste/{requirement}', [\App\Http\Controllers\Club\ClubAttendanceRequirementController::class, 'update'])->name('requirements.update');
            Route::delete('nachweisliste/{requirement}', [\App\Http\Controllers\Club\ClubAttendanceRequirementController::class, 'destroy'])->name('requirements.destroy');
            Route::get('nachweisliste/{requirement}/export', [\App\Http\Controllers\Club\ClubAttendanceRequirementController::class, 'export'])->name('requirements.export');
            // Reitbetrieb (MVP-854).
            Route::get('pferde', [\App\Http\Controllers\Club\ClubHorseController::class, 'index'])->name('horses.index');
            Route::get('pferde/create', [\App\Http\Controllers\Club\ClubHorseController::class, 'create'])->name('horses.create');
            Route::post('pferde', [\App\Http\Controllers\Club\ClubHorseController::class, 'store'])->name('horses.store');
            Route::get('pferde/{horse}', [\App\Http\Controllers\Club\ClubHorseController::class, 'show'])->name('horses.show');
            Route::get('pferde/{horse}/edit', [\App\Http\Controllers\Club\ClubHorseController::class, 'edit'])->name('horses.edit');
            Route::put('pferde/{horse}', [\App\Http\Controllers\Club\ClubHorseController::class, 'update'])->name('horses.update');
            Route::delete('pferde/{horse}', [\App\Http\Controllers\Club\ClubHorseController::class, 'destroy'])->name('horses.destroy');
            Route::post('termine/{event}/pferde', [\App\Http\Controllers\Club\ClubEventHorseController::class, 'assign'])->name('events.horses.assign');
            Route::delete('termine/{event}/pferde/{assignment}', [\App\Http\Controllers\Club\ClubEventHorseController::class, 'unassign'])->name('events.horses.unassign');
            Route::post('termine/{event}/pferde/einsatz', [\App\Http\Controllers\Club\ClubEventHorseController::class, 'recordUse'])->name('events.horses.use');
            // Sportstätten und Ressourcen (MVP-853).
            Route::get('sportstaetten', [\App\Http\Controllers\Club\ClubResourceController::class, 'index'])->name('resources.index');
            Route::get('sportstaetten/create', [\App\Http\Controllers\Club\ClubResourceController::class, 'create'])->name('resources.create');
            Route::post('sportstaetten', [\App\Http\Controllers\Club\ClubResourceController::class, 'store'])->name('resources.store');
            Route::get('sportstaetten/{resource}', [\App\Http\Controllers\Club\ClubResourceController::class, 'show'])->name('resources.show');
            Route::get('sportstaetten/{resource}/edit', [\App\Http\Controllers\Club\ClubResourceController::class, 'edit'])->name('resources.edit');
            Route::put('sportstaetten/{resource}', [\App\Http\Controllers\Club\ClubResourceController::class, 'update'])->name('resources.update');
            Route::delete('sportstaetten/{resource}', [\App\Http\Controllers\Club\ClubResourceController::class, 'destroy'])->name('resources.destroy');
            Route::get('sportstaetten/{resource}/sperre/create', [\App\Http\Controllers\Club\ClubResourceController::class, 'closureDialog'])->name('resources.closures.create');
            Route::post('sportstaetten/{resource}/sperre', [\App\Http\Controllers\Club\ClubResourceController::class, 'close'])->name('resources.close');
            Route::delete('sportstaetten/{resource}/sperre/{closure}', [\App\Http\Controllers\Club\ClubResourceController::class, 'reopen'])->name('resources.closures.destroy');
            Route::get('sportstaetten/{resource}/freigaben/create', [\App\Http\Controllers\Club\ClubResourceController::class, 'clearanceDialog'])->name('resources.clearances.create');
            Route::post('sportstaetten/{resource}/freigaben', [\App\Http\Controllers\Club\ClubResourceController::class, 'grantClearance'])->name('resources.clearances.store');
            Route::delete('sportstaetten/{resource}/freigaben/{clearance}', [\App\Http\Controllers\Club\ClubResourceController::class, 'revokeClearance'])->name('resources.clearances.destroy');
            Route::get('termine/{event}/ressourcen/create', [\App\Http\Controllers\Club\ClubEventResourceController::class, 'create'])->name('events.resources.create');
            Route::post('termine/{event}/ressourcen', [\App\Http\Controllers\Club\ClubEventResourceController::class, 'store'])->name('events.resources.store');
            Route::delete('termine/{event}/ressourcen/{booking}', [\App\Http\Controllers\Club\ClubEventResourceController::class, 'destroy'])->name('events.resources.destroy');
            // Sportartenprofile, Saisons, Kader, Spieltage, Spielplan-Vorschläge (MVP-852).
            Route::get('sportarten', [\App\Http\Controllers\Club\ClubSportProfileController::class, 'index'])->name('profiles.index');
            Route::get('sportarten/create', [\App\Http\Controllers\Club\ClubSportProfileController::class, 'create'])->name('profiles.create');
            Route::post('sportarten', [\App\Http\Controllers\Club\ClubSportProfileController::class, 'store'])->name('profiles.store');
            Route::post('sportarten/startpaket', [\App\Http\Controllers\Club\ClubSportProfileController::class, 'installPack'])->name('profiles.packs.store');
            Route::get('sportarten/{profile}/edit', [\App\Http\Controllers\Club\ClubSportProfileController::class, 'edit'])->name('profiles.edit');
            Route::put('sportarten/{profile}', [\App\Http\Controllers\Club\ClubSportProfileController::class, 'update'])->name('profiles.update');
            Route::delete('sportarten/{profile}', [\App\Http\Controllers\Club\ClubSportProfileController::class, 'destroy'])->name('profiles.destroy');
            Route::get('saisons/create', [\App\Http\Controllers\Club\ClubTeamController::class, 'createSeason'])->name('seasons.create');
            Route::post('saisons', [\App\Http\Controllers\Club\ClubTeamController::class, 'storeSeason'])->name('seasons.store');
            Route::get('gruppen/{group}/kader/create', [\App\Http\Controllers\Club\ClubTeamController::class, 'createSquadMember'])->name('groups.squad.create');
            Route::post('gruppen/{group}/kader', [\App\Http\Controllers\Club\ClubTeamController::class, 'storeSquadMember'])->name('groups.squad.store');
            Route::get('gruppen/{group}/kader/{squadMember}/edit', [\App\Http\Controllers\Club\ClubTeamController::class, 'editSquadMember'])->name('groups.squad.edit');
            Route::put('gruppen/{group}/kader/{squadMember}', [\App\Http\Controllers\Club\ClubTeamController::class, 'updateSquadMember'])->name('groups.squad.update');
            Route::post('gruppen/{group}/kader/{squadMember}/beenden', [\App\Http\Controllers\Club\ClubTeamController::class, 'endSquadMember'])->name('groups.squad.end');
            Route::get('spieltage', [\App\Http\Controllers\Club\ClubMatchController::class, 'index'])->name('matches.index');
            Route::get('spieltage/vorschlaege', [\App\Http\Controllers\Club\ClubMatchProposalController::class, 'index'])->name('matches.proposals.index');
            Route::get('spieltage/vorschlaege/import', [\App\Http\Controllers\Club\ClubMatchProposalController::class, 'importDialog'])->name('matches.proposals.import.create');
            Route::post('spieltage/vorschlaege/import', [\App\Http\Controllers\Club\ClubMatchProposalController::class, 'import'])->name('matches.proposals.import');
            Route::get('spieltage/vorschlaege/{proposal}/uebernehmen', [\App\Http\Controllers\Club\ClubMatchProposalController::class, 'acceptDialog'])->name('matches.proposals.accept.edit');
            Route::post('spieltage/vorschlaege/{proposal}/uebernehmen', [\App\Http\Controllers\Club\ClubMatchProposalController::class, 'accept'])->name('matches.proposals.accept');
            Route::post('spieltage/vorschlaege/{proposal}/verwerfen', [\App\Http\Controllers\Club\ClubMatchProposalController::class, 'dismiss'])->name('matches.proposals.dismiss');
            Route::get('spieltage/create', [\App\Http\Controllers\Club\ClubMatchController::class, 'create'])->name('matches.create');
            Route::post('spieltage', [\App\Http\Controllers\Club\ClubMatchController::class, 'store'])->name('matches.store');
            Route::get('spieltage/{event}', [\App\Http\Controllers\Club\ClubMatchController::class, 'show'])->name('matches.show');
            Route::get('spieltage/{event}/edit', [\App\Http\Controllers\Club\ClubMatchController::class, 'edit'])->name('matches.edit');
            Route::put('spieltage/{event}', [\App\Http\Controllers\Club\ClubMatchController::class, 'update'])->name('matches.update');
            Route::post('spieltage/{event}/verfuegbarkeit', [\App\Http\Controllers\Club\ClubMatchController::class, 'availability'])->name('matches.availability');
            Route::post('spieltage/{event}/aufstellung', [\App\Http\Controllers\Club\ClubMatchController::class, 'saveLineup'])->name('matches.lineup');
            Route::post('spieltage/{event}/aufstellung/freigeben', [\App\Http\Controllers\Club\ClubMatchController::class, 'releaseLineup'])->name('matches.lineup.release');
            Route::post('spieltage/{event}/aufstellung/zuruecknehmen', [\App\Http\Controllers\Club\ClubMatchController::class, 'withdrawLineup'])->name('matches.lineup.withdraw');
            Route::get('spieltage/{event}/rollen/create', [\App\Http\Controllers\Club\ClubMatchController::class, 'roleDialog'])->name('matches.roles.create');
            Route::post('spieltage/{event}/rollen', [\App\Http\Controllers\Club\ClubMatchController::class, 'assignRole'])->name('matches.roles.store');
            Route::delete('spieltage/{event}/rollen/{role}', [\App\Http\Controllers\Club\ClubMatchController::class, 'removeRole'])->name('matches.roles.destroy');
            Route::get('spieltage/{event}/ergebnis', [\App\Http\Controllers\Club\ClubMatchController::class, 'resultDialog'])->name('matches.result.edit');
            Route::post('spieltage/{event}/ergebnis', [\App\Http\Controllers\Club\ClubMatchController::class, 'recordResult'])->name('matches.result');
            // Zahlungen, Mahnung, Einzug (MVP-851).
            Route::get('beitraege/konten/{account}/zahlung/create/{claim?}', [\App\Http\Controllers\Club\ClubFeePaymentController::class, 'createPayment'])->name('fees.payments.create');
            Route::post('beitraege/konten/{account}/zahlung', [\App\Http\Controllers\Club\ClubFeePaymentController::class, 'storePayment'])->name('fees.payments.store');
            Route::post('beitraege/konten/{account}/guthaben-verrechnen', [\App\Http\Controllers\Club\ClubFeePaymentController::class, 'applyCredit'])->name('fees.payments.apply-credit');
            Route::get('beitraege/konten/{account}/zahlung/{payment}/ruecklastschrift', [\App\Http\Controllers\Club\ClubFeePaymentController::class, 'chargebackDialog'])->name('fees.payments.chargeback.edit');
            Route::post('beitraege/konten/{account}/zahlung/{payment}/ruecklastschrift', [\App\Http\Controllers\Club\ClubFeePaymentController::class, 'chargeback'])->name('fees.payments.chargeback');
            Route::get('beitraege/konten/{account}/einstellungen', [\App\Http\Controllers\Club\ClubFeePaymentController::class, 'accountSettingsDialog'])->name('fees.accounts.settings.edit');
            Route::post('beitraege/konten/{account}/einstellungen', [\App\Http\Controllers\Club\ClubFeePaymentController::class, 'accountSettings'])->name('fees.accounts.settings');
            Route::get('beitraege/forderungen/{claim}/mahnen', [\App\Http\Controllers\Club\ClubFeePaymentController::class, 'dunningDialog'])->name('fees.claims.dun.edit');
            Route::post('beitraege/forderungen/{claim}/mahnen', [\App\Http\Controllers\Club\ClubFeePaymentController::class, 'dun'])->name('fees.claims.dun');
            Route::get('beitraege/forderungen/{claim}/mahnung/{dunning}/pdf', [\App\Http\Controllers\Club\ClubFeePaymentController::class, 'dunningPdf'])->name('fees.claims.dunning.pdf');
            Route::get('beitraege/forderungen/{claim}/mahnsperre', [\App\Http\Controllers\Club\ClubFeePaymentController::class, 'blockDunningDialog'])->name('fees.claims.dunning.block.edit');
            Route::post('beitraege/forderungen/{claim}/mahnsperre', [\App\Http\Controllers\Club\ClubFeePaymentController::class, 'blockDunning'])->name('fees.claims.dunning.block');
            Route::post('beitraege/forderungen/{claim}/mahnsperre-aufheben', [\App\Http\Controllers\Club\ClubFeePaymentController::class, 'unblockDunning'])->name('fees.claims.dunning.unblock');
            Route::post('beitraege/forderungen/{claim}/einzug-freigeben', [\App\Http\Controllers\Club\ClubFeePaymentController::class, 'unblockCollection'])->name('fees.claims.collection.unblock');
            Route::get('beitraege/einzug', [\App\Http\Controllers\Club\ClubFeePaymentController::class, 'collections'])->name('fees.collections.index');
            Route::post('beitraege/einzug', [\App\Http\Controllers\Club\ClubFeePaymentController::class, 'storeCollection'])->name('fees.collections.store');
            Route::post('beitraege/einzug/{run}/abbrechen', [\App\Http\Controllers\Club\ClubFeePaymentController::class, 'cancelCollection'])->name('fees.collections.cancel');
            Route::post('beitraege/einzug/{run}/eingang', [\App\Http\Controllers\Club\ClubFeePaymentController::class, 'settleCollection'])->name('fees.collections.settle');
            // Beitragslauf und Forderungen (MVP-850).
            Route::get('beitraege/laeufe', [\App\Http\Controllers\Club\ClubFeeRunController::class, 'index'])->name('fees.runs.index');
            Route::get('beitraege/laeufe/create', [\App\Http\Controllers\Club\ClubFeeRunController::class, 'create'])->name('fees.runs.create');
            Route::post('beitraege/laeufe', [\App\Http\Controllers\Club\ClubFeeRunController::class, 'store'])->name('fees.runs.store');
            Route::get('beitraege/laeufe/{run}', [\App\Http\Controllers\Club\ClubFeeRunController::class, 'show'])->name('fees.runs.show');
            Route::post('beitraege/laeufe/{run}/neu', [\App\Http\Controllers\Club\ClubFeeRunController::class, 'recalculate'])->name('fees.runs.recalculate');
            Route::post('beitraege/laeufe/{run}/freigeben', [\App\Http\Controllers\Club\ClubFeeRunController::class, 'release'])->name('fees.runs.release');
            Route::post('beitraege/laeufe/{run}/verwerfen', [\App\Http\Controllers\Club\ClubFeeRunController::class, 'cancel'])->name('fees.runs.cancel');
            Route::get('beitraege/laeufe/{run}/export', [\App\Http\Controllers\Club\ClubFeeRunController::class, 'export'])->name('fees.runs.export');
            Route::get('beitraege/forderungen', [\App\Http\Controllers\Club\ClubFeeClaimController::class, 'index'])->name('fees.claims.index');
            Route::get('beitraege/forderungen/{claim}', [\App\Http\Controllers\Club\ClubFeeClaimController::class, 'show'])->name('fees.claims.show');
            Route::get('beitraege/forderungen/{claim}/pdf', [\App\Http\Controllers\Club\ClubFeeClaimController::class, 'pdf'])->name('fees.claims.pdf');
            Route::get('beitraege/forderungen/{claim}/senden', [\App\Http\Controllers\Club\ClubFeeClaimController::class, 'sendDialog'])->name('fees.claims.send.edit');
            Route::post('beitraege/forderungen/{claim}/senden', [\App\Http\Controllers\Club\ClubFeeClaimController::class, 'send'])->name('fees.claims.send');
            Route::get('beitraege/forderungen/{claim}/storno', [\App\Http\Controllers\Club\ClubFeeClaimController::class, 'cancelDialog'])->name('fees.claims.cancel.edit');
            Route::post('beitraege/forderungen/{claim}/storno', [\App\Http\Controllers\Club\ClubFeeClaimController::class, 'cancel'])->name('fees.claims.cancel');
            Route::get('beitraege/forderungen/{claim}/korrektur', [\App\Http\Controllers\Club\ClubFeeClaimController::class, 'correctionDialog'])->name('fees.claims.correction.create');
            Route::post('beitraege/forderungen/{claim}/korrektur', [\App\Http\Controllers\Club\ClubFeeClaimController::class, 'storeCorrection'])->name('fees.claims.correction.store');
            Route::get('beitraege/vorschau', [\App\Http\Controllers\Club\ClubFeeAccountController::class, 'preview'])->name('fees.preview');
            Route::get('beitraege/konten', [\App\Http\Controllers\Club\ClubFeeAccountController::class, 'index'])->name('fees.accounts.index');
            Route::get('beitraege/konten/create', [\App\Http\Controllers\Club\ClubFeeAccountController::class, 'create'])->name('fees.accounts.create');
            Route::post('beitraege/konten', [\App\Http\Controllers\Club\ClubFeeAccountController::class, 'store'])->name('fees.accounts.store');
            Route::get('beitraege/konten/{account}', [\App\Http\Controllers\Club\ClubFeeAccountController::class, 'show'])->name('fees.accounts.show');
            Route::get('beitraege/konten/{account}/edit', [\App\Http\Controllers\Club\ClubFeeAccountController::class, 'edit'])->name('fees.accounts.edit');
            Route::put('beitraege/konten/{account}', [\App\Http\Controllers\Club\ClubFeeAccountController::class, 'update'])->name('fees.accounts.update');
            Route::get('beitraege/konten/{account}/zuordnung/create', [\App\Http\Controllers\Club\ClubFeeAccountController::class, 'createAssignment'])->name('fees.assignments.create');
            Route::post('beitraege/konten/{account}/zuordnung', [\App\Http\Controllers\Club\ClubFeeAccountController::class, 'storeAssignment'])->name('fees.assignments.store');
            Route::get('beitraege/konten/{account}/zuordnung/{assignment}/edit', [\App\Http\Controllers\Club\ClubFeeAccountController::class, 'editAssignment'])->name('fees.assignments.edit');
            Route::put('beitraege/konten/{account}/zuordnung/{assignment}', [\App\Http\Controllers\Club\ClubFeeAccountController::class, 'updateAssignment'])->name('fees.assignments.update');
            Route::post('beitraege/konten/{account}/zuordnung/{assignment}/beenden', [\App\Http\Controllers\Club\ClubFeeAccountController::class, 'endAssignment'])->name('fees.assignments.end');
            Route::get('beitraege/konten/{account}/zuordnung/{assignment}/pruefen', [\App\Http\Controllers\Club\ClubFeeAccountController::class, 'reviewDialog'])->name('fees.assignments.review.edit');
            Route::post('beitraege/konten/{account}/zuordnung/{assignment}/pruefen', [\App\Http\Controllers\Club\ClubFeeAccountController::class, 'review'])->name('fees.assignments.review');
            Route::get('beitraege/konten/{account}/mitglied/{member}/befreiung/create', [\App\Http\Controllers\Club\ClubFeeAccountController::class, 'createExemption'])->name('fees.exemptions.create');
            Route::post('beitraege/konten/{account}/mitglied/{member}/befreiung', [\App\Http\Controllers\Club\ClubFeeAccountController::class, 'storeExemption'])->name('fees.exemptions.store');
            Route::get('beitraege/konten/{account}/befreiung/{exemption}/edit', [\App\Http\Controllers\Club\ClubFeeAccountController::class, 'editExemption'])->name('fees.exemptions.edit');
            Route::put('beitraege/konten/{account}/befreiung/{exemption}', [\App\Http\Controllers\Club\ClubFeeAccountController::class, 'updateExemption'])->name('fees.exemptions.update');
            Route::delete('beitraege/konten/{account}/befreiung/{exemption}', [\App\Http\Controllers\Club\ClubFeeAccountController::class, 'destroyExemption'])->name('fees.exemptions.destroy');
            // Prüfungen (MVP-847): Angebote, Kandidaten, Ergebnisse; Bescheinigungen.
            Route::get('pruefungen', [\App\Http\Controllers\Club\ClubExamController::class, 'index'])->name('exams.index');
            Route::get('pruefungen/create', [\App\Http\Controllers\Club\ClubExamController::class, 'create'])->name('exams.create');
            Route::post('pruefungen', [\App\Http\Controllers\Club\ClubExamController::class, 'store'])->name('exams.store');
            Route::get('pruefungen/{offer}', [\App\Http\Controllers\Club\ClubExamController::class, 'show'])->name('exams.show');
            Route::get('pruefungen/{offer}/edit', [\App\Http\Controllers\Club\ClubExamController::class, 'edit'])->name('exams.edit');
            Route::put('pruefungen/{offer}', [\App\Http\Controllers\Club\ClubExamController::class, 'update'])->name('exams.update');
            Route::post('pruefungen/{offer}/neu-pruefen', [\App\Http\Controllers\Club\ClubExamController::class, 'recheck'])->name('exams.recheck');
            // Ergebnisfreigabe (MVP-1616): erst danach sehen Prüflinge ihr Ergebnis.
            Route::post('pruefungen/{offer}/ergebnisse-freigeben', [\App\Http\Controllers\Club\ClubExamController::class, 'release'])->name('exams.release');
            Route::get('pruefungen/{offer}/kandidaten/create', [\App\Http\Controllers\Club\ClubExamController::class, 'candidateDialog'])->name('exams.candidates.create');
            Route::post('pruefungen/{offer}/kandidaten', [\App\Http\Controllers\Club\ClubExamController::class, 'storeCandidate'])->name('exams.candidates.store');
            Route::post('pruefungen/{offer}/kandidaten/{candidate}/freigeben', [\App\Http\Controllers\Club\ClubExamController::class, 'approve'])->name('exams.candidates.approve');
            Route::post('pruefungen/{offer}/kandidaten/{candidate}/zulassen', [\App\Http\Controllers\Club\ClubExamController::class, 'admit'])->name('exams.candidates.admit');
            Route::get('pruefungen/{offer}/kandidaten/{candidate}/ausnahme', [\App\Http\Controllers\Club\ClubExamController::class, 'exceptionDialog'])->name('exams.candidates.exception.edit');
            Route::post('pruefungen/{offer}/kandidaten/{candidate}/ablehnen', [\App\Http\Controllers\Club\ClubExamController::class, 'reject'])->name('exams.candidates.reject');
            Route::post('pruefungen/{offer}/kandidaten/{candidate}/ueberprueft', [\App\Http\Controllers\Club\ClubExamController::class, 'clearReview'])->name('exams.candidates.review');
            Route::get('pruefungen/{offer}/kandidaten/{candidate}/ergebnis', [\App\Http\Controllers\Club\ClubExamController::class, 'resultDialog'])->name('exams.candidates.result.edit');
            Route::post('pruefungen/{offer}/kandidaten/{candidate}/ergebnis', [\App\Http\Controllers\Club\ClubExamController::class, 'storeResult'])->name('exams.candidates.result');
            Route::get('mitglieder/{member}/graduierung/{memberGrade}/bescheinigung', [\App\Http\Controllers\Club\ClubMemberGradeController::class, 'certificate'])->name('members.grades.certificate');
            // „Mein Verein“ (MVP-845): verknüpftes Mitglied oder Vertretung, Gate club-my.
            Route::get('mein-verein', [\App\Http\Controllers\Club\ClubMyController::class, 'index'])->name('my.index');
            // QR-Selbst-Check-in (MVP-1004): Termincode statt Termin-ID in der URL.
            Route::get('check-in/{code}', [\App\Http\Controllers\Club\ClubCheckInController::class, 'show'])->where('code', '[A-Za-z0-9]{32}')->name('checkin.show');
            Route::post('check-in/{code}', [\App\Http\Controllers\Club\ClubCheckInController::class, 'store'])->where('code', '[A-Za-z0-9]{32}')->middleware('throttle:30,1')->name('checkin.store');
            Route::post('mein-verein/mitglied', [\App\Http\Controllers\Club\ClubMyController::class, 'select'])->name('my.select');
            Route::get('mein-verein/anwesenheit', [\App\Http\Controllers\Club\ClubMyController::class, 'attendance'])->name('my.attendance');
            Route::post('mein-verein/termine/{event}/anmelden', [\App\Http\Controllers\Club\ClubMyController::class, 'register'])->name('my.register');
            Route::post('mein-verein/termine/{event}/abmelden', [\App\Http\Controllers\Club\ClubMyController::class, 'cancel'])->name('my.cancel');
            Route::post('mein-verein/pruefungen/{event}/anfragen', [\App\Http\Controllers\Club\ClubMyController::class, 'examRequest'])->name('my.exam.request');
            // Aufnahmeantrag für eine Gruppe mit Freigabe (MVP-1616).
            Route::post('mein-verein/gruppen/{group}/antrag', [\App\Http\Controllers\Club\ClubMyController::class, 'groupRequest'])->middleware('throttle:10,1')->name('my.group-request');
            Route::get('mein-verein/bescheinigung/{memberGrade}', [\App\Http\Controllers\Club\ClubMyController::class, 'certificate'])->name('my.certificate');
            Route::get('mein-verein/beitraege', [\App\Http\Controllers\Club\ClubMyController::class, 'fees'])->name('my.fees');
            Route::get('mein-verein/beitraege/{claim}/pdf', [\App\Http\Controllers\Club\ClubMyController::class, 'feePdf'])->name('my.fees.pdf');
            Route::post('mein-verein/spieltage/{event}/verfuegbarkeit', [\App\Http\Controllers\Club\ClubMyController::class, 'availability'])->name('my.availability');
            Route::post('mein-verein/wettkaempfe/{event}/melden', [\App\Http\Controllers\Club\ClubMyController::class, 'compete'])->name('my.compete');
            Route::get('nachweise/export', [\App\Http\Controllers\Club\ClubAttendanceController::class, 'export'])->name('attendance.export');

            Route::get('abteilungen', [\App\Http\Controllers\Club\ClubDepartmentController::class, 'index'])->name('departments.index');
            Route::get('abteilungen/create', [\App\Http\Controllers\Club\ClubDepartmentController::class, 'create'])->name('departments.create');
            Route::post('abteilungen', [\App\Http\Controllers\Club\ClubDepartmentController::class, 'store'])->name('departments.store');
            Route::get('abteilungen/{department}/edit', [\App\Http\Controllers\Club\ClubDepartmentController::class, 'edit'])->name('departments.edit');
            Route::put('abteilungen/{department}', [\App\Http\Controllers\Club\ClubDepartmentController::class, 'update'])->name('departments.update');
            Route::delete('abteilungen/{department}', [\App\Http\Controllers\Club\ClubDepartmentController::class, 'destroy'])->name('departments.destroy');

            Route::get('wechselvorschlaege', [\App\Http\Controllers\Club\ClubGroupChangeProposalController::class, 'index'])->name('proposals.index');
            Route::get('wechselvorschlaege/{proposal}/entscheiden', [\App\Http\Controllers\Club\ClubGroupChangeProposalController::class, 'decideDialog'])->name('proposals.decide.edit');
            Route::post('wechselvorschlaege/{proposal}/bestaetigen', [\App\Http\Controllers\Club\ClubGroupChangeProposalController::class, 'confirm'])->name('proposals.confirm');
            Route::post('wechselvorschlaege/{proposal}/verwerfen', [\App\Http\Controllers\Club\ClubGroupChangeProposalController::class, 'dismiss'])->name('proposals.dismiss');
        });

        // ── Arbeitsschutz-Register (Feature 132, MVP-697): GBU, Unterweisung, Vorsorge ──
        // Kernmodul wie die Sicherheitsereignisse (kein Plan-Gate); Rechte safety.viewAny/manage.
        Route::prefix('arbeitsschutz')->name('safety.')->group(function (): void {
            Route::get('gefaehrdungsbeurteilungen', [\App\Http\Controllers\Safety\HazardAssessmentController::class, 'index'])->name('assessments.index');
            Route::get('gefaehrdungsbeurteilungen/create', [\App\Http\Controllers\Safety\HazardAssessmentController::class, 'create'])->name('assessments.create');
            Route::post('gefaehrdungsbeurteilungen', [\App\Http\Controllers\Safety\HazardAssessmentController::class, 'store'])->name('assessments.store');
            Route::get('gefaehrdungsbeurteilungen/{assessment}', [\App\Http\Controllers\Safety\HazardAssessmentController::class, 'show'])->name('assessments.show');
            Route::get('gefaehrdungsbeurteilungen/{assessment}/edit', [\App\Http\Controllers\Safety\HazardAssessmentController::class, 'edit'])->name('assessments.edit');
            Route::get('gefaehrdungsbeurteilungen/{assessment}/pdf', [\App\Http\Controllers\Safety\HazardAssessmentController::class, 'pdf'])->name('assessments.pdf');
            Route::put('gefaehrdungsbeurteilungen/{assessment}', [\App\Http\Controllers\Safety\HazardAssessmentController::class, 'update'])->name('assessments.update');
            Route::post('gefaehrdungsbeurteilungen/{assessment}/transition', [\App\Http\Controllers\Safety\HazardAssessmentController::class, 'transition'])->name('assessments.transition');
            Route::post('gefaehrdungsbeurteilungen/{assessment}/version', [\App\Http\Controllers\Safety\HazardAssessmentController::class, 'newVersion'])->name('assessments.new-version');
            Route::delete('gefaehrdungsbeurteilungen/{assessment}', [\App\Http\Controllers\Safety\HazardAssessmentController::class, 'destroy'])->name('assessments.destroy');
            Route::get('gefaehrdungsbeurteilungen/{assessment}/positionen/create', [\App\Http\Controllers\Safety\HazardAssessmentController::class, 'createItem'])->name('assessments.items.create');
            Route::post('gefaehrdungsbeurteilungen/{assessment}/positionen', [\App\Http\Controllers\Safety\HazardAssessmentController::class, 'storeItem'])->name('assessments.items.store');
            Route::get('gefaehrdungsbeurteilungen/{assessment}/positionen/{item}/edit', [\App\Http\Controllers\Safety\HazardAssessmentController::class, 'editItem'])->name('assessments.items.edit');
            Route::put('gefaehrdungsbeurteilungen/{assessment}/positionen/{item}', [\App\Http\Controllers\Safety\HazardAssessmentController::class, 'updateItem'])->name('assessments.items.update');
            Route::delete('gefaehrdungsbeurteilungen/{assessment}/positionen/{item}', [\App\Http\Controllers\Safety\HazardAssessmentController::class, 'destroyItem'])->name('assessments.items.destroy');
            // Gefährdungskatalog (MVP-1002): pflegen und in die GBU übernehmen.
            Route::get('gefaehrdungsbeurteilungen/{assessment}/katalog', [\App\Http\Controllers\Safety\HazardAssessmentController::class, 'catalogForm'])->name('assessments.catalog.create');
            Route::post('gefaehrdungsbeurteilungen/{assessment}/katalog', [\App\Http\Controllers\Safety\HazardAssessmentController::class, 'storeFromCatalog'])->name('assessments.catalog.store');
            Route::get('gefaehrdungskatalog', [\App\Http\Controllers\Safety\HazardCatalogController::class, 'index'])->name('hazard-catalog.index');
            Route::get('gefaehrdungskatalog/neu', [\App\Http\Controllers\Safety\HazardCatalogController::class, 'form'])->name('hazard-catalog.create');
            Route::post('gefaehrdungskatalog', [\App\Http\Controllers\Safety\HazardCatalogController::class, 'store'])->name('hazard-catalog.store');
            Route::get('gefaehrdungskatalog/{hazardCatalogItem}/bearbeiten', [\App\Http\Controllers\Safety\HazardCatalogController::class, 'form'])->name('hazard-catalog.edit');
            Route::put('gefaehrdungskatalog/{hazardCatalogItem}', [\App\Http\Controllers\Safety\HazardCatalogController::class, 'update'])->name('hazard-catalog.update');

            Route::get('unterweisungen', [\App\Http\Controllers\Safety\SafetyInstructionController::class, 'index'])->name('instructions.index');
            Route::get('meine-unterweisungen', [\App\Http\Controllers\Safety\SafetyInstructionController::class, 'mine'])->name('instructions.mine');
            Route::get('unterweisungen/create', [\App\Http\Controllers\Safety\SafetyInstructionController::class, 'create'])->name('instructions.create');
            Route::post('unterweisungen', [\App\Http\Controllers\Safety\SafetyInstructionController::class, 'store'])->name('instructions.store');
            Route::get('unterweisungen/{instruction}', [\App\Http\Controllers\Safety\SafetyInstructionController::class, 'show'])->name('instructions.show');
            Route::get('unterweisungen/{instruction}/edit', [\App\Http\Controllers\Safety\SafetyInstructionController::class, 'edit'])->name('instructions.edit');
            Route::get('unterweisungen/{instruction}/pdf', [\App\Http\Controllers\Safety\SafetyInstructionController::class, 'pdf'])->name('instructions.pdf');
            Route::put('unterweisungen/{instruction}', [\App\Http\Controllers\Safety\SafetyInstructionController::class, 'update'])->name('instructions.update');
            Route::delete('unterweisungen/{instruction}', [\App\Http\Controllers\Safety\SafetyInstructionController::class, 'destroy'])->name('instructions.destroy');
            Route::post('unterweisungen/{instruction}/teilnehmer/{participant}/sign', [\App\Http\Controllers\Safety\SafetyInstructionController::class, 'sign'])->name('instructions.participants.sign');

            Route::get('vorsorge', [\App\Http\Controllers\Safety\MedicalCheckupController::class, 'index'])->name('checkups.index');
            Route::get('vorsorge/anlaesse', [\App\Http\Controllers\Safety\MedicalCheckupOccasionController::class, 'index'])->name('checkups.occasions.index');
            Route::get('vorsorge/anlaesse/create', [\App\Http\Controllers\Safety\MedicalCheckupOccasionController::class, 'create'])->name('checkups.occasions.create');
            Route::post('vorsorge/anlaesse', [\App\Http\Controllers\Safety\MedicalCheckupOccasionController::class, 'store'])->name('checkups.occasions.store');
            Route::get('vorsorge/anlaesse/{occasion}/edit', [\App\Http\Controllers\Safety\MedicalCheckupOccasionController::class, 'edit'])->name('checkups.occasions.edit');
            Route::put('vorsorge/anlaesse/{occasion}', [\App\Http\Controllers\Safety\MedicalCheckupOccasionController::class, 'update'])->name('checkups.occasions.update');
            Route::get('vorsorge/create', [\App\Http\Controllers\Safety\MedicalCheckupController::class, 'create'])->name('checkups.create');
            Route::post('vorsorge', [\App\Http\Controllers\Safety\MedicalCheckupController::class, 'store'])->name('checkups.store');
            Route::get('vorsorge/{checkup}/edit', [\App\Http\Controllers\Safety\MedicalCheckupController::class, 'edit'])->name('checkups.edit');
            Route::put('vorsorge/{checkup}', [\App\Http\Controllers\Safety\MedicalCheckupController::class, 'update'])->name('checkups.update');
            Route::delete('vorsorge/{checkup}', [\App\Http\Controllers\Safety\MedicalCheckupController::class, 'destroy'])->name('checkups.destroy');
        });

        // ── Trainingsmanagement (Feature 145, MVP-727): Katalog, Pflichtmatrix, Soll ──
        // Nachweise bleiben im Arbeitsschutz-Register (132) — hier gibt es
        // bewusst keine Signatur-Route. Rechte training.viewAny/manage.
        Route::prefix('schulungen')->name('training.')->group(function (): void {
            Route::get('kurse', [\App\Http\Controllers\Training\TrainingCourseController::class, 'index'])->name('courses.index');
            Route::get('kurse/create', [\App\Http\Controllers\Training\TrainingCourseController::class, 'create'])->name('courses.create');
            Route::post('kurse', [\App\Http\Controllers\Training\TrainingCourseController::class, 'store'])->name('courses.store');
            Route::get('kurse/{course}', [\App\Http\Controllers\Training\TrainingCourseController::class, 'show'])->name('courses.show');
            Route::get('kurse/{course}/edit', [\App\Http\Controllers\Training\TrainingCourseController::class, 'edit'])->name('courses.edit');
            Route::put('kurse/{course}', [\App\Http\Controllers\Training\TrainingCourseController::class, 'update'])->name('courses.update');
            Route::delete('kurse/{course}', [\App\Http\Controllers\Training\TrainingCourseController::class, 'destroy'])->name('courses.destroy');
            Route::get('kurse/{course}/versionen/create', [\App\Http\Controllers\Training\TrainingCourseController::class, 'createVersion'])->name('courses.versions.create');
            Route::post('kurse/{course}/versionen', [\App\Http\Controllers\Training\TrainingCourseController::class, 'storeVersion'])->name('courses.versions.store');
            Route::delete('kurse/{course}/versionen/{version}', [\App\Http\Controllers\Training\TrainingCourseController::class, 'destroyVersion'])->name('courses.versions.destroy');

            Route::get('pflichtmatrix', [\App\Http\Controllers\Training\TrainingRequirementController::class, 'index'])->name('requirements.index');
            Route::get('pflichtmatrix/create', [\App\Http\Controllers\Training\TrainingRequirementController::class, 'create'])->name('requirements.create');
            Route::post('pflichtmatrix', [\App\Http\Controllers\Training\TrainingRequirementController::class, 'store'])->name('requirements.store');
            Route::post('pflichtmatrix/abgleich', [\App\Http\Controllers\Training\TrainingRequirementController::class, 'sync'])->name('requirements.sync');
            Route::get('pflichtmatrix/{requirement}/edit', [\App\Http\Controllers\Training\TrainingRequirementController::class, 'edit'])->name('requirements.edit');
            Route::put('pflichtmatrix/{requirement}', [\App\Http\Controllers\Training\TrainingRequirementController::class, 'update'])->name('requirements.update');
            Route::delete('pflichtmatrix/{requirement}', [\App\Http\Controllers\Training\TrainingRequirementController::class, 'destroy'])->name('requirements.destroy');

            Route::get('soll', [\App\Http\Controllers\Training\TrainingAssignmentController::class, 'index'])->name('assignments.index');
            Route::get('soll/create', [\App\Http\Controllers\Training\TrainingAssignmentController::class, 'create'])->name('assignments.create');
            Route::post('soll', [\App\Http\Controllers\Training\TrainingAssignmentController::class, 'store'])->name('assignments.store');
            Route::delete('soll/{assignment}', [\App\Http\Controllers\Training\TrainingAssignmentController::class, 'destroy'])->name('assignments.destroy');
        });

        // ── Lernplattform (Feature 149, MVP-735): Kurskatalog und Kursakte ──
        // Die Freigabe friert den Inhalt ein und spiegelt die Kursversion in
        // den Schulungskatalog (145) — einzige Schreibrichtung. Rechte
        // learning.viewAny/author/release/manage, Plan-Modul module.lms.
        Route::prefix('lernen')->name('learning.')->group(function (): void {
            Route::get('kurse', [\App\Http\Controllers\Learning\LearningCourseController::class, 'index'])->name('courses.index');
            Route::get('kurse/create', [\App\Http\Controllers\Learning\LearningCourseController::class, 'create'])->name('courses.create');
            // Feste Route vor kurse/{course} (Gate RouteShadowingTest).
            Route::get('kurse/import', [\App\Http\Controllers\Learning\LearningCourseController::class, 'importCourseDialog'])->name('courses.import.create');
            Route::post('kurse', [\App\Http\Controllers\Learning\LearningCourseController::class, 'store'])->name('courses.store');
            Route::get('kurse/{course}', [\App\Http\Controllers\Learning\LearningCourseController::class, 'show'])->name('courses.show');
            Route::get('kurse/{course}/edit', [\App\Http\Controllers\Learning\LearningCourseController::class, 'edit'])->name('courses.edit');
            Route::put('kurse/{course}', [\App\Http\Controllers\Learning\LearningCourseController::class, 'update'])->name('courses.update');
            Route::delete('kurse/{course}', [\App\Http\Controllers\Learning\LearningCourseController::class, 'destroy'])->name('courses.destroy');
            // Datenhoheit (MVP-748): ein Kurs muss das Haus verlassen können.
            Route::get('kurse/{course}/export', [\App\Http\Controllers\Learning\LearningCourseController::class, 'exportCourse'])->name('courses.export');
            Route::post('kurse/{course}/duplizieren', [\App\Http\Controllers\Learning\LearningCourseController::class, 'duplicate'])->name('courses.duplicate');
            Route::post('kurse/import', [\App\Http\Controllers\Learning\LearningCourseController::class, 'importCourse'])->name('courses.import');
            // LearnDash-Import (MVP-792): Export-ZIP als Entwürfe übernehmen.
            Route::get('kurse/import/learndash', [\App\Http\Controllers\Learning\LearningCourseController::class, 'importLearnDashDialog'])->name('courses.import-learndash.create');
            Route::post('kurse/import/learndash', [\App\Http\Controllers\Learning\LearningCourseController::class, 'importLearnDash'])->name('courses.import-learndash');

            Route::get('kurse/{course}/abschnitte/create', [\App\Http\Controllers\Learning\LearningCourseController::class, 'createSection'])->name('courses.sections.create');
            Route::post('kurse/{course}/abschnitte', [\App\Http\Controllers\Learning\LearningCourseController::class, 'storeSection'])->name('courses.sections.store');
            Route::get('kurse/{course}/einheiten/create', [\App\Http\Controllers\Learning\LearningCourseController::class, 'createUnit'])->name('courses.units.create');
            Route::post('kurse/{course}/einheiten', [\App\Http\Controllers\Learning\LearningCourseController::class, 'storeUnit'])->name('courses.units.store');

            // Autorenwerkzeug (MVP-736): Inhaltsblöcke einer Lerneinheit.
            Route::get('kurse/{course}/einheiten/{unit}/bearbeiten', [\App\Http\Controllers\Learning\LearningCourseController::class, 'editUnit'])->name('courses.units.edit');
            Route::put('kurse/{course}/einheiten/{unit}', [\App\Http\Controllers\Learning\LearningCourseController::class, 'updateUnit'])->name('courses.units.update');
            Route::post('kurse/{course}/einheiten/{unit}/bloecke', [\App\Http\Controllers\Learning\LearningCourseController::class, 'storeBlock'])->name('courses.units.blocks.store');
            // Teil-Upload großer Medien (MVP-1265): Start, Stand, Teil; abgeschlossen wird im Blockformular.
            Route::post('kurse/{course}/einheiten/{unit}/uploads', [\App\Http\Controllers\Learning\LearningMediaUploadController::class, 'start'])->name('courses.units.uploads.start');
            Route::get('kurse/{course}/einheiten/{unit}/uploads/{token}', [\App\Http\Controllers\Learning\LearningMediaUploadController::class, 'status'])->where('token', '[A-Za-z0-9]{40}')->name('courses.units.uploads.status');
            Route::post('kurse/{course}/einheiten/{unit}/uploads/{token}/{index}', [\App\Http\Controllers\Learning\LearningMediaUploadController::class, 'chunk'])->where('token', '[A-Za-z0-9]{40}')->whereNumber('index')->name('courses.units.uploads.chunk');
            Route::delete('kurse/{course}/einheiten/{unit}/bloecke/{index}', [\App\Http\Controllers\Learning\LearningCourseController::class, 'destroyBlock'])->whereNumber('index')->name('courses.units.blocks.destroy');
            Route::post('kurse/{course}/einheiten/{unit}/bloecke/{index}/verschieben', [\App\Http\Controllers\Learning\LearningCourseController::class, 'moveBlock'])->whereNumber('index')->name('courses.units.blocks.move');

            // Fragenkatalog (MVP-782): Fragen gehören der Organisation, Prüfungen zeigen darauf.
            Route::get('fragen', [\App\Http\Controllers\Learning\LearningQuestionCatalogController::class, 'index'])->name('questions.index');
            Route::get('fragen/create', [\App\Http\Controllers\Learning\LearningQuestionCatalogController::class, 'create'])->name('questions.create');
            Route::post('fragen', [\App\Http\Controllers\Learning\LearningQuestionCatalogController::class, 'store'])->name('questions.store');
            Route::get('fragen/{question}/edit', [\App\Http\Controllers\Learning\LearningQuestionCatalogController::class, 'edit'])->name('questions.edit');
            Route::put('fragen/{question}', [\App\Http\Controllers\Learning\LearningQuestionCatalogController::class, 'update'])->name('questions.update');
            Route::post('fragen/{question}/duplizieren', [\App\Http\Controllers\Learning\LearningQuestionCatalogController::class, 'duplicate'])->name('questions.duplicate');
            Route::delete('fragen/{question}', [\App\Http\Controllers\Learning\LearningQuestionCatalogController::class, 'destroy'])->name('questions.destroy');
            Route::post('fragen/kategorien', [\App\Http\Controllers\Learning\LearningQuestionCatalogController::class, 'storeCategory'])->name('questions.categories.store');
            Route::patch('fragen/kategorien/{category}', [\App\Http\Controllers\Learning\LearningQuestionCatalogController::class, 'updateCategory'])->name('questions.categories.update');
            Route::delete('fragen/kategorien/{category}', [\App\Http\Controllers\Learning\LearningQuestionCatalogController::class, 'destroyCategory'])->name('questions.categories.destroy');

            // Einstellungen der Lernplattform (MVP-786): Trainer-Scoping, Gamification, Einbettungs-Hosts.
            Route::get('einstellungen', [\App\Http\Controllers\Learning\LearningSettingsController::class, 'edit'])->name('settings.edit');
            Route::put('einstellungen', [\App\Http\Controllers\Learning\LearningSettingsController::class, 'update'])->name('settings.update');
            // Konfigurationsausdruck (MVP-1271), etwa als Anlage zur Betriebsvereinbarung.
            Route::get('einstellungen/ausdruck', [\App\Http\Controllers\Learning\LearningSettingsController::class, 'print'])->name('settings.print');
            // Trainer je Kurs (MVP-786).
            Route::post('kurse/{course}/trainer', [\App\Http\Controllers\Learning\LearningCourseController::class, 'storeTrainer'])->name('courses.trainers.store');
            Route::delete('kurse/{course}/trainer/{user}', [\App\Http\Controllers\Learning\LearningCourseController::class, 'destroyTrainer'])->name('courses.trainers.destroy');

            // Teilnehmerverwaltung je Kurs (MVP-778): Einschreibungen sehen,
            // manuell einschreiben, Frist/Zugang ändern, stornieren, Einstiegslink
            // für Externe. Recht: updateMeta am Kurs; fremde Einschreibung = 404.
            Route::get('kurse/{course}/teilnehmer', [\App\Http\Controllers\Learning\LearningEnrollmentController::class, 'index'])->name('courses.enrollments.index');
            Route::get('kurse/{course}/teilnehmer/create', [\App\Http\Controllers\Learning\LearningEnrollmentController::class, 'create'])->name('courses.enrollments.create');
            Route::post('kurse/{course}/teilnehmer', [\App\Http\Controllers\Learning\LearningEnrollmentController::class, 'store'])->name('courses.enrollments.store');
            // Versionswechsel (MVP-1272): offene Einschreibungen auf die aktuelle Kursversion heben.
            Route::get('kurse/{course}/teilnehmer/version', [\App\Http\Controllers\Learning\LearningEnrollmentController::class, 'versionDialog'])->name('courses.enrollments.version');
            Route::post('kurse/{course}/teilnehmer/version', [\App\Http\Controllers\Learning\LearningEnrollmentController::class, 'moveToVersion'])->name('courses.enrollments.version.update');
            Route::get('kurse/{course}/teilnehmer/{enrollment}/edit', [\App\Http\Controllers\Learning\LearningEnrollmentController::class, 'edit'])->name('courses.enrollments.edit');
            Route::patch('kurse/{course}/teilnehmer/{enrollment}', [\App\Http\Controllers\Learning\LearningEnrollmentController::class, 'update'])->name('courses.enrollments.update');
            Route::post('kurse/{course}/teilnehmer/{enrollment}/stornieren', [\App\Http\Controllers\Learning\LearningEnrollmentController::class, 'cancel'])->name('courses.enrollments.cancel');
            Route::post('kurse/{course}/teilnehmer/{enrollment}/zugangslink', [\App\Http\Controllers\Learning\LearningEnrollmentController::class, 'accessLink'])->name('courses.enrollments.access-link');
            // MVP-1599: Einstiegslink entwerten, Zertifikat mit Grund widerrufen.
            Route::post('kurse/{course}/teilnehmer/{enrollment}/zugangslink/entwerten', [\App\Http\Controllers\Learning\LearningEnrollmentController::class, 'revokeAccessLink'])->name('courses.enrollments.access-link.revoke');
            Route::get('kurse/{course}/teilnehmer/{enrollment}/nachweise/{attachment}', [\App\Http\Controllers\Learning\LearningEnrollmentController::class, 'proof'])->name('courses.enrollments.proofs.show');
            Route::get('kurse/{course}/teilnehmer/{enrollment}/zertifikat/widerruf', [\App\Http\Controllers\Learning\LearningEnrollmentController::class, 'revokeCertificateDialog'])->name('courses.enrollments.certificate.revoke');
            Route::post('kurse/{course}/teilnehmer/{enrollment}/zertifikat/widerruf', [\App\Http\Controllers\Learning\LearningEnrollmentController::class, 'revokeCertificate'])->name('courses.enrollments.certificate.revoke.store');
            // Versuchsfreigabe (MVP-785): ein weiterer Versuch trotz Grenze oder Sperrfrist.
            Route::get('kurse/{course}/teilnehmer/{enrollment}/versuchsfreigabe', [\App\Http\Controllers\Learning\LearningEnrollmentController::class, 'waiverDialog'])->name('courses.enrollments.waiver');
            Route::post('kurse/{course}/teilnehmer/{enrollment}/versuchsfreigabe', [\App\Http\Controllers\Learning\LearningEnrollmentController::class, 'grantWaiver'])->name('courses.enrollments.attempt-waiver');
            // Nachteilsausgleich (MVP-1267): Zeitverlängerung je Person mit Begründung.
            Route::get('kurse/{course}/teilnehmer/{enrollment}/zeitverlaengerung', [\App\Http\Controllers\Learning\LearningEnrollmentController::class, 'timeExtensionDialog'])->name('courses.enrollments.time-extension');
            Route::post('kurse/{course}/teilnehmer/{enrollment}/zeitverlaengerung', [\App\Http\Controllers\Learning\LearningEnrollmentController::class, 'updateTimeExtension'])->name('courses.enrollments.time-extension.update');

            // KI-Eingänge (MVP-781): Gliederungs- und Fragenentwurf — nur Vorschläge,
            // der Autor übernimmt einzeln; nichts wird bewertet oder entschieden.
            Route::get('kurse/{course}/ki-gliederung/create', [\App\Http\Controllers\Learning\LearningCourseController::class, 'createAiOutline'])->name('courses.ai-outline.create');
            Route::post('kurse/{course}/ki-gliederung', [\App\Http\Controllers\Learning\LearningCourseController::class, 'storeAiOutline'])->name('courses.ai-outline');
            Route::post('kurse/{course}/einheiten/{unit}/pruefung/fragen/ki-entwurf', [\App\Http\Controllers\Learning\LearningCourseController::class, 'draftQuestions'])->name('courses.units.quiz.ai-draft');

            // Prüfungs-Editor (MVP-738).
            Route::get('kurse/{course}/einheiten/{unit}/pruefung', [\App\Http\Controllers\Learning\LearningCourseController::class, 'editQuiz'])->name('courses.units.quiz.edit');
            Route::put('kurse/{course}/einheiten/{unit}/pruefung', [\App\Http\Controllers\Learning\LearningCourseController::class, 'updateQuiz'])->name('courses.units.quiz.update');
            Route::post('kurse/{course}/einheiten/{unit}/pruefung/fragen', [\App\Http\Controllers\Learning\LearningCourseController::class, 'storeQuestion'])->name('courses.units.quiz.questions.store');
            Route::delete('kurse/{course}/einheiten/{unit}/pruefung/fragen/{question}', [\App\Http\Controllers\Learning\LearningCourseController::class, 'destroyQuestion'])->name('courses.units.quiz.questions.destroy');
            // Fragen bearbeiten, kopieren, sortieren (MVP-779).
            // Prüfungsstatistik (MVP-785).
            Route::get('kurse/{course}/einheiten/{unit}/pruefung/statistik', [\App\Http\Controllers\Learning\LearningCourseController::class, 'quizStatistics'])->name('courses.units.quiz.statistics');
            // Fragenkatalog in der Prüfung (MVP-782): übernehmen, Ziehregeln.
            Route::get('kurse/{course}/einheiten/{unit}/pruefung/katalog', [\App\Http\Controllers\Learning\LearningCourseController::class, 'catalogPicker'])->name('courses.units.quiz.catalog');
            Route::post('kurse/{course}/einheiten/{unit}/pruefung/katalog', [\App\Http\Controllers\Learning\LearningCourseController::class, 'attachQuestions'])->name('courses.units.quiz.attach');
            Route::post('kurse/{course}/einheiten/{unit}/pruefung/ziehregeln', [\App\Http\Controllers\Learning\LearningCourseController::class, 'storeDrawRule'])->name('courses.units.quiz.draw-rules.store');
            Route::delete('kurse/{course}/einheiten/{unit}/pruefung/ziehregeln/{rule}', [\App\Http\Controllers\Learning\LearningCourseController::class, 'destroyDrawRule'])->name('courses.units.quiz.draw-rules.destroy');
            Route::get('kurse/{course}/einheiten/{unit}/pruefung/fragen/{question}/edit', [\App\Http\Controllers\Learning\LearningCourseController::class, 'editQuestion'])->name('courses.units.quiz.questions.edit');
            Route::put('kurse/{course}/einheiten/{unit}/pruefung/fragen/{question}', [\App\Http\Controllers\Learning\LearningCourseController::class, 'updateQuestion'])->name('courses.units.quiz.questions.update');
            Route::post('kurse/{course}/einheiten/{unit}/pruefung/fragen/{question}/duplizieren', [\App\Http\Controllers\Learning\LearningCourseController::class, 'duplicateQuestion'])->name('courses.units.quiz.questions.duplicate');
            Route::post('kurse/{course}/einheiten/{unit}/pruefung/fragen/{question}/verschieben', [\App\Http\Controllers\Learning\LearningCourseController::class, 'moveQuestion'])->name('courses.units.quiz.questions.move');
            // Kursstruktur sortieren (MVP-779).
            Route::post('kurse/{course}/einheiten/{unit}/verschieben', [\App\Http\Controllers\Learning\LearningCourseController::class, 'moveUnit'])->name('courses.units.move');
            Route::post('kurse/{course}/abschnitte/{section}/verschieben', [\App\Http\Controllers\Learning\LearningCourseController::class, 'moveSection'])->name('courses.sections.move');

            // Teilnehmerliste eines Präsenztermins (MVP-741): QR für den
            // Selbst-Check-in plus Unterschriftenspalte als Papier-Rückfall.
            Route::get('kurse/{course}/einheiten/{unit}/teilnehmerliste', [\App\Http\Controllers\Learning\LearningCourseController::class, 'attendanceList'])->name('courses.units.attendance-list');

            // Medien eines Inhaltsblocks für die Autoren-Vorschau (MVP-736).
            Route::get('kurse/{course}/einheiten/{unit}/medien/{attachment}', [\App\Http\Controllers\Learning\LearningCourseController::class, 'unitMedia'])->name('courses.units.media');

            // Untertitelspur zu einem Video (Feature 150): WebVTT von Hand.
            Route::post('kurse/{course}/einheiten/{unit}/medien/{attachment}/untertitel', [\App\Http\Controllers\Learning\LearningCourseController::class, 'storeSubtitle'])->name('courses.units.subtitles.store');
            // Maschinelle Spur (Feature 150): Whisper lokal, Ergebnis ist ein
            // Entwurf — die Freigabe ist eine eigene, bewusste Handlung.
            Route::post('kurse/{course}/einheiten/{unit}/medien/{attachment}/untertitel/erzeugen', [\App\Http\Controllers\Learning\LearningCourseController::class, 'transcribeSubtitle'])->name('courses.units.subtitles.transcribe');
            Route::post('kurse/{course}/einheiten/{unit}/untertitel/{rendition}/durchgesehen', [\App\Http\Controllers\Learning\LearningCourseController::class, 'reviewSubtitle'])->name('courses.units.subtitles.review');
            Route::delete('kurse/{course}/einheiten/{unit}/untertitel/{rendition}', [\App\Http\Controllers\Learning\LearningCourseController::class, 'destroySubtitle'])->name('courses.units.subtitles.destroy');

            // Kursübersetzung (MVP-748): eine Lesehilfe an derselben
            // Kursversion — maßgeblich bleibt die Ausgangssprache, und
            // angezeigt wird erst nach Freigabe durch einen Menschen.
            Route::post('kurse/{course}/uebersetzen', [\App\Http\Controllers\Learning\LearningCourseController::class, 'translate'])->name('courses.translate');
            Route::post('kurse/{course}/uebersetzungen/{translation}/freigeben', [\App\Http\Controllers\Learning\LearningCourseController::class, 'approveTranslation'])->name('courses.translations.approve');

            // SCORM-Import (MVP-743): Paket an eine Einheit der Art „SCORM" hängen.
            Route::post('kurse/{course}/einheiten/{unit}/scorm', [\App\Http\Controllers\Learning\LearningScormController::class, 'import'])->name('courses.units.scorm.import');
            // cmi5-Kurs (Feature 149): ZIP mit cmi5.xml oder einzelne cmi5.xml mit externen AUs.
            Route::post('kurse/{course}/einheiten/{unit}/cmi5', [\App\Http\Controllers\Learning\LearningCmi5Controller::class, 'import'])->name('courses.units.cmi5.import');
            // LTI-Einheit (Feature 149): Inhalt beim Tool auswählen (Deep Linking) oder von Hand verknüpfen.
            Route::post('kurse/{course}/einheiten/{unit}/lti/auswahl', [\App\Http\Controllers\Learning\LearningLtiLinkController::class, 'deepLinking'])->name('courses.units.lti.deep-linking');
            Route::post('kurse/{course}/einheiten/{unit}/lti', [\App\Http\Controllers\Learning\LearningLtiLinkController::class, 'store'])->name('courses.units.lti.store');
            Route::delete('kurse/{course}/einheiten/{unit}/lti', [\App\Http\Controllers\Learning\LearningLtiLinkController::class, 'destroy'])->name('courses.units.lti.destroy');

            // Aufgaben-Editor (MVP-739).
            Route::get('kurse/{course}/einheiten/{unit}/aufgabe', [\App\Http\Controllers\Learning\LearningCourseController::class, 'editAssignment'])->name('courses.units.assignment.edit');
            Route::put('kurse/{course}/einheiten/{unit}/aufgabe', [\App\Http\Controllers\Learning\LearningCourseController::class, 'updateAssignment'])->name('courses.units.assignment.update');

            // Betreuer-Cockpit (MVP-739): offene Bewertungen an einer Stelle.
            Route::get('bewertungen', [\App\Http\Controllers\Learning\LearningGradingController::class, 'index'])->name('grading.index');
            Route::get('bewertungen/abgaben/{submission}', [\App\Http\Controllers\Learning\LearningGradingController::class, 'showSubmission'])->name('grading.submission');
            Route::get('bewertungen/abgaben/{submission}/dateien/{attachment}', [\App\Http\Controllers\Learning\LearningGradingController::class, 'submissionFile'])->name('grading.submission.file');
            Route::post('bewertungen/abgaben/{submission}/bewerten', [\App\Http\Controllers\Learning\LearningGradingController::class, 'gradeSubmission'])->name('grading.submission.grade');
            Route::post('bewertungen/abgaben/{submission}/zurueckgeben', [\App\Http\Controllers\Learning\LearningGradingController::class, 'returnSubmission'])->name('grading.submission.return');
            Route::post('bewertungen/abgaben/{submission}/bestaetigen', [\App\Http\Controllers\Learning\LearningGradingController::class, 'confirmSubmission'])->name('grading.submission.confirm');
            Route::post('bewertungen/aufsaetze/{answer}', [\App\Http\Controllers\Learning\LearningGradingController::class, 'gradeEssay'])->name('grading.essay');
            Route::get('bewertungen/aufsaetze/{answer}/dateien/{attachment}', [\App\Http\Controllers\Learning\LearningGradingController::class, 'answerFile'])->name('grading.essay.file');
            // Prüfungsakte einsehen (MVP-785) — protokolliert.
            Route::get('bewertungen/versuche/{attempt}', [\App\Http\Controllers\Learning\LearningGradingController::class, 'showAttempt'])->name('grading.attempts.show');

            // Lernpfade (MVP-745): Reihenfolge mit Fristen für die
            // Einarbeitung — kein zweiter Pflichtkatalog, das Soll bleibt
            // bei Feature 145.
            // LTI 1.3 (Feature 149): Registrierungen — Tools, die WorkDiary startet, und Plattformen, die WorkDiary starten.
            Route::get('lti', [\App\Http\Controllers\Learning\LearningLtiRegistrationController::class, 'index'])->name('lti-registrations.index');
            Route::get('lti/tools/create', [\App\Http\Controllers\Learning\LearningLtiRegistrationController::class, 'createTool'])->name('lti-registrations.tools.create');
            Route::post('lti/tools', [\App\Http\Controllers\Learning\LearningLtiRegistrationController::class, 'storeTool'])->name('lti-registrations.tools.store');
            Route::get('lti/tools/{tool}/edit', [\App\Http\Controllers\Learning\LearningLtiRegistrationController::class, 'editTool'])->name('lti-registrations.tools.edit');
            Route::put('lti/tools/{tool}', [\App\Http\Controllers\Learning\LearningLtiRegistrationController::class, 'updateTool'])->name('lti-registrations.tools.update');
            Route::delete('lti/tools/{tool}', [\App\Http\Controllers\Learning\LearningLtiRegistrationController::class, 'destroyTool'])->name('lti-registrations.tools.destroy');
            Route::get('lti/plattformen/create', [\App\Http\Controllers\Learning\LearningLtiRegistrationController::class, 'createPlatform'])->name('lti-registrations.platforms.create');
            Route::post('lti/plattformen', [\App\Http\Controllers\Learning\LearningLtiRegistrationController::class, 'storePlatform'])->name('lti-registrations.platforms.store');
            Route::get('lti/plattformen/{platform}/edit', [\App\Http\Controllers\Learning\LearningLtiRegistrationController::class, 'editPlatform'])->name('lti-registrations.platforms.edit');
            Route::put('lti/plattformen/{platform}', [\App\Http\Controllers\Learning\LearningLtiRegistrationController::class, 'updatePlatform'])->name('lti-registrations.platforms.update');
            Route::delete('lti/plattformen/{platform}', [\App\Http\Controllers\Learning\LearningLtiRegistrationController::class, 'destroyPlatform'])->name('lti-registrations.platforms.destroy');

            // Kompetenzmatrix (MVP-798, Befund C3-03).
            Route::get('kompetenzen', [\App\Http\Controllers\Learning\LearningCompetencyController::class, 'index'])->name('competencies.index');
            Route::post('kompetenzen', [\App\Http\Controllers\Learning\LearningCompetencyController::class, 'store'])->name('competencies.store');
            Route::post('kompetenzen/einschaetzung', [\App\Http\Controllers\Learning\LearningCompetencyController::class, 'assess'])->name('competencies.assess');
            Route::post('kompetenzen/soll', [\App\Http\Controllers\Learning\LearningCompetencyController::class, 'storeRequirement'])->name('competencies.requirements.store');
            Route::get('lernpfade', [\App\Http\Controllers\Learning\LearningPathController::class, 'index'])->name('paths.index');
            Route::post('lernpfade', [\App\Http\Controllers\Learning\LearningPathController::class, 'store'])->name('paths.store');
            Route::post('lernpfade/zuweisen', [\App\Http\Controllers\Learning\LearningPathController::class, 'assignByRole'])->name('paths.assign-by-role');
            Route::get('lernpfade/{path}', [\App\Http\Controllers\Learning\LearningPathController::class, 'show'])->name('paths.show');
            Route::post('lernpfade/{path}/stationen', [\App\Http\Controllers\Learning\LearningPathController::class, 'storeItem'])->name('paths.items.store');
            Route::delete('lernpfade/{path}/stationen/{item}', [\App\Http\Controllers\Learning\LearningPathController::class, 'destroyItem'])->name('paths.items.destroy');
            Route::post('lernpfade/{path}/zuweisen', [\App\Http\Controllers\Learning\LearningPathController::class, 'assign'])->name('paths.assign');

            // Nachweismappe (MVP-750): stichtagsfähige Auskunft. Aggregiert
            // ist die Vorgabe; namentlich braucht einen Anlass und wird
            // protokolliert (learning.dossierDisclosed).
            Route::get('nachweismappe', [\App\Http\Controllers\Learning\LearningDossierController::class, 'index'])->name('dossier.index');
            Route::get('nachweismappe/pdf', [\App\Http\Controllers\Learning\LearningDossierController::class, 'pdf'])->name('dossier.pdf');
            Route::get('nachweismappe/json', [\App\Http\Controllers\Learning\LearningDossierController::class, 'json'])->name('dossier.json');
            Route::get('nachweismappe/zip', [\App\Http\Controllers\Learning\LearningDossierController::class, 'zip'])->name('dossier.zip');

            // Notenbuch je Kurs (MVP-790): Komponenten, manuelle Noten, Zeugnis, CSV.
            Route::get('kurse/{course}/notenbuch', [\App\Http\Controllers\Learning\LearningGradebookController::class, 'show'])->name('courses.gradebook.show');
            Route::get('kurse/{course}/notenbuch.csv', [\App\Http\Controllers\Learning\LearningGradebookController::class, 'csv'])->name('courses.gradebook.csv');
            Route::get('kurse/{course}/notenbuch/komponenten', [\App\Http\Controllers\Learning\LearningGradebookController::class, 'editComponents'])->name('courses.gradebook.components.edit');
            Route::put('kurse/{course}/notenbuch/komponenten', [\App\Http\Controllers\Learning\LearningGradebookController::class, 'updateComponents'])->name('courses.gradebook.components.update');
            Route::get('kurse/{course}/notenbuch/{enrollment}/zeugnis', [\App\Http\Controllers\Learning\LearningGradebookController::class, 'reportCard'])->name('courses.gradebook.report-card');
            Route::get('kurse/{course}/notenbuch/{enrollment}/{component}/note', [\App\Http\Controllers\Learning\LearningGradebookController::class, 'gradeDialog'])->name('courses.gradebook.grade.create');
            Route::post('kurse/{course}/notenbuch/{enrollment}/{component}/note', [\App\Http\Controllers\Learning\LearningGradebookController::class, 'storeManualGrade'])->name('courses.gradebook.grade.store');

            // Lernzeit-Freigaben (MVP-749): erst die Zusage macht daraus
            // Arbeitszeit.
            Route::get('lernzeit-freigaben', [\App\Http\Controllers\Learning\LearningGradingController::class, 'timeApprovals'])->name('time-approvals.index');
            Route::post('lernzeit-freigaben/{session}/zusagen', [\App\Http\Controllers\Learning\LearningGradingController::class, 'approveTime'])->name('time-approvals.approve');
            Route::post('lernzeit-freigaben/{session}/ablehnen', [\App\Http\Controllers\Learning\LearningGradingController::class, 'rejectTime'])->name('time-approvals.reject');

            // Kursbuchungen (MVP-744): Arbeitsliste der Anfragen.
            Route::get('buchungen', [\App\Http\Controllers\Learning\LearningBookingController::class, 'index'])->name('bookings.index');
            Route::post('buchungen/{booking}/zusagen', [\App\Http\Controllers\Learning\LearningBookingController::class, 'confirm'])->name('bookings.confirm');
            Route::post('buchungen/{booking}/absagen', [\App\Http\Controllers\Learning\LearningBookingController::class, 'reject'])->name('bookings.reject');
            Route::post('buchungen/{booking}/abgerechnet', [\App\Http\Controllers\Learning\LearningBookingController::class, 'markBilled'])->name('bookings.billed');

            Route::post('kurse/{course}/pruefung', [\App\Http\Controllers\Learning\LearningCourseController::class, 'submitReview'])->name('courses.submit-review');
            Route::post('kurse/{course}/freigabe', [\App\Http\Controllers\Learning\LearningCourseController::class, 'release'])->name('courses.release');
            Route::post('kurse/{course}/wieder-oeffnen', [\App\Http\Controllers\Learning\LearningCourseController::class, 'reopen'])->name('courses.reopen');
            Route::post('kurse/{course}/archivieren', [\App\Http\Controllers\Learning\LearningCourseController::class, 'archive'])->name('courses.archive');
        });

        // „Meine Schulungen" + Lern-Player (Feature 149, MVP-737). Bewusst
        // OHNE Plan-Gate und ohne eigenes Recht: der Zugriff hängt an der
        // eigenen Einschreibung, damit eine Pflichtunterweisung nie an der
        // Lizenzstufe scheitert.
        Route::prefix('meine-schulungen')->name('learning.my.')->group(function (): void {
            Route::get('/', [\App\Http\Controllers\Learning\MyLearningController::class, 'index'])->name('index');
            // Punkte, Abzeichen, Bestenliste (MVP-781) — Org-Schalter UND persönliches Opt-in.
            Route::get('bestenliste', [\App\Http\Controllers\Learning\MyLearningController::class, 'leaderboard'])->name('leaderboard');
            Route::post('bestenliste/opt-in', [\App\Http\Controllers\Learning\MyLearningController::class, 'toggleLeaderboard'])->name('leaderboard.opt-in');
            // Videoqualität (MVP-1022): Nutzerpräferenz, gilt für jedes Video.
            Route::post('videoqualitaet', [\App\Http\Controllers\Learning\MyLearningController::class, 'videoQuality'])->middleware('throttle:30,1')->name('video-quality');
            // Lerntutor (MVP-781): beantwortet Fragen aus dem freigegebenen Kursinhalt.
            Route::post('{enrollment}/tutor', [\App\Http\Controllers\Learning\MyLearningController::class, 'tutor'])->middleware('throttle:20,1')->name('tutor');
            // Private Lernnotizen und Frage an den Trainer (MVP-789).
            Route::post('{enrollment}/notizen', [\App\Http\Controllers\Learning\MyLearningController::class, 'storeNote'])->name('notes.store');
            Route::delete('{enrollment}/notizen/{note}', [\App\Http\Controllers\Learning\MyLearningController::class, 'destroyNote'])->name('notes.destroy');
            Route::post('{enrollment}/fokus', [\App\Http\Controllers\Learning\MyLearningController::class, 'toggleFocus'])->name('focus');
            Route::get('{enrollment}/frage', [\App\Http\Controllers\Learning\MyLearningController::class, 'askCreate'])->name('ask.create');
            Route::post('{enrollment}/frage', [\App\Http\Controllers\Learning\MyLearningController::class, 'ask'])->middleware('throttle:10,1')->name('ask.store');
            Route::get('{enrollment}', [\App\Http\Controllers\Learning\MyLearningController::class, 'show'])->name('show');
            Route::post('{enrollment}/einheiten/{unit}/erledigt', [\App\Http\Controllers\Learning\MyLearningController::class, 'completeUnit'])->name('units.complete');
            // Lernzeit (MVP-749): Start prüft die Zeitpolitik des Kurses,
            // Stopp ordnet die Sitzung ein und legt außerhalb der Arbeitszeit
            // eine Anwesenheitsspanne an.
            Route::post('{enrollment}/lernzeit/start', [\App\Http\Controllers\Learning\MyLearningController::class, 'startTime'])->name('time.start');
            // Lebenszeichen (MVP-749): begrenzt die gebuchte Zeit auf das,
            // was nachweislich benutzt wurde.
            Route::post('{enrollment}/lernzeit/puls', [\App\Http\Controllers\Learning\MyLearningController::class, 'heartbeat'])->name('time.heartbeat');
            Route::post('{enrollment}/lernzeit/stop', [\App\Http\Controllers\Learning\MyLearningController::class, 'stopTime'])->name('time.stop');
            // Prüfungen (MVP-738): online-pflichtig, ein offener Versuch je Prüfung.
            Route::post('{enrollment}/pruefungen/{quiz}/start', [\App\Http\Controllers\Learning\MyLearningController::class, 'startQuiz'])->name('quiz.start');
            Route::get('{enrollment}/versuche/{attempt}', [\App\Http\Controllers\Learning\MyLearningController::class, 'showQuiz'])->name('quiz.show');
            Route::post('{enrollment}/versuche/{attempt}/abgeben', [\App\Http\Controllers\Learning\MyLearningController::class, 'submitQuiz'])->name('quiz.submit');
            // Zwischenspeichern je Antwort (MVP-783): der Versuch bleibt offen, bewertet wird erst bei der Abgabe.
            Route::patch('{enrollment}/versuche/{attempt}/antwort', [\App\Http\Controllers\Learning\MyLearningController::class, 'saveAnswer'])->middleware('throttle:240,1')->name('quiz.answer');
            Route::post('{enrollment}/aufgaben/{assignment}/abgeben', [\App\Http\Controllers\Learning\MyLearningController::class, 'submitAssignment'])->name('assignments.submit');
            // Zertifikat als PDF (MVP-740): der Ausdruck ist eine Kopie,
            // maßgeblich bleibt der Datensatz mit seinem Prüfcode.
            Route::get('{enrollment}/zertifikat', [\App\Http\Controllers\Learning\MyLearningController::class, 'certificate'])->name('certificate');
            Route::get('{enrollment}/zeugnis', [\App\Http\Controllers\Learning\MyLearningController::class, 'reportCard'])->name('report-card');

            // SCORM-Player + xAPI (MVP-743). Die Inhaltsdateien laufen
            // gleichursprünglich (der Inhalt braucht window.parent.API) und
            // bekommen deshalb eine eigene, enge CSP ohne Netzwerkziele.
            Route::get('{enrollment}/einheiten/{unit}/scorm', [\App\Http\Controllers\Learning\LearningScormController::class, 'play'])->name('scorm.play');
            Route::get('{enrollment}/einheiten/{unit}/scorm/inhalt/{path?}', [\App\Http\Controllers\Learning\LearningScormController::class, 'asset'])->where('path', '.*')->name('scorm.asset');
            Route::post('{enrollment}/einheiten/{unit}/scorm/commit', [\App\Http\Controllers\Learning\LearningScormController::class, 'commit'])->name('scorm.commit');
            // cmi5-AU starten (Feature 149): POST, weil der Start Zustand schreibt und offene Sitzungen abbricht.
            Route::post('{enrollment}/einheiten/{unit}/cmi5/{au}/start', [\App\Http\Controllers\Learning\LearningCmi5Controller::class, 'launch'])->name('cmi5.launch');
            // Dateien paketinterner AUs am Anwendungs-Ursprung — nur ohne eigenen Inhalts-Host.
            Route::get('{enrollment}/einheiten/{unit}/cmi5/inhalt/{path?}', [\App\Http\Controllers\Learning\LearningCmi5Controller::class, 'asset'])->where('path', '.*')->name('cmi5.asset');
            // LTI-Einheit starten (Feature 149): Login-Anstoß beim Tool.
            Route::post('{enrollment}/einheiten/{unit}/lti/start', [\App\Http\Controllers\Learning\LearningLtiPlatformController::class, 'launch'])->name('lti.launch');

            // Bild einer Bildmarkierungsfrage (MVP-738): geprüft gegen den
            // Versuch, damit die Route kein Leseschlüssel wird.
            Route::get('{enrollment}/versuche/{attempt}/fragen/{question}/bild', [\App\Http\Controllers\Learning\MyLearningController::class, 'questionImage'])->name('questions.image');

            // Abgeleitete Videofassung, Vorschaubild oder Untertitel
            // (Feature 150) — gleiche Prüfung wie beim Original.
            Route::get('{enrollment}/einheiten/{unit}/medien/fassung/{rendition}', [\App\Http\Controllers\Learning\MyLearningController::class, 'renditionMedia'])->name('units.rendition');

            // Kursinhalt zum Offline-Lesen (MVP-748). Liefert nur Texte —
            // Prüfungen und Medien bleiben online.
            Route::get('{enrollment}/offline', [\App\Http\Controllers\Learning\MyLearningController::class, 'offlineBundle'])->name('offline');

            // Medien eines Inhaltsblocks (MVP-736): geprüft gegen Einheit
            // und eigene Einschreibung.
            Route::get('{enrollment}/einheiten/{unit}/medien/{attachment}', [\App\Http\Controllers\Learning\MyLearningController::class, 'unitMedia'])->name('units.media');
            // Pflichtanteil eines Videos (MVP-1598): der Player meldet neu gesehene Sekunden.
            Route::post('{enrollment}/einheiten/{unit}/medien/{attachment}/fortschritt', [\App\Http\Controllers\Learning\MyLearningController::class, 'videoProgress'])->middleware('throttle:60,1')->name('units.video-progress');
            // Einheitenarten Umfrage und Extern (MVP-1600): Fragebogen öffnen, erledigt mit Nachweis bestätigen.
            Route::post('{enrollment}/einheiten/{unit}/fragebogen', [\App\Http\Controllers\Learning\MyLearningController::class, 'openSurvey'])->middleware('throttle:10,1')->name('units.survey');
            Route::post('{enrollment}/einheiten/{unit}/extern', [\App\Http\Controllers\Learning\MyLearningController::class, 'completeExternal'])->name('units.external-complete');
            Route::get('{enrollment}/einheiten/{unit}/nachweis/{attachment}', [\App\Http\Controllers\Learning\MyLearningController::class, 'unitProof'])->name('units.proof');

            // Abgabedateien (MVP-739): eigener Download-Weg, der den Anhang
            // gegen die Abgabe prüft — sonst wäre die Route ein Leseschlüssel
            // auf jede Datei der Anwendung.
            Route::get('{enrollment}/abgaben/{submission}/dateien/{attachment}', [\App\Http\Controllers\Learning\MyLearningController::class, 'submissionFile'])->name('submissions.file');

            // Präsenztermine (MVP-741): Anmeldung, Warteliste, Absage.
            Route::post('{enrollment}/termine/{unit}/anmelden', [\App\Http\Controllers\Learning\MyLearningController::class, 'registerEvent'])->name('events.register');
            Route::post('{enrollment}/termine/{unit}/absagen', [\App\Http\Controllers\Learning\MyLearningController::class, 'cancelEvent'])->name('events.cancel');
        });

        // QR-Check-in am Präsenztermin (Feature 149, MVP-741). Der Link ist
        // befristet signiert und öffnet nur ein Zeitfenster um den Termin —
        // bestätigt wird per POST, nie beim bloßen Aufruf.
        Route::get('lernen/checkin/{unit}', [\App\Http\Controllers\Learning\LearningCheckInController::class, 'show'])
            ->middleware('signed')->name('learning.checkin.show');
        Route::post('lernen/checkin/{unit}', [\App\Http\Controllers\Learning\LearningCheckInController::class, 'store'])
            ->name('learning.checkin.store');

        // ── Kommunikationsnotizen (MVP-012) ────────────────────────────────
        // Phase 206: Mail-Ablage (Feature 215, MVP-2061/2063) — Protokoll „Automatisch abgelegt“ mit Zurücknehmen
        // und „Anhänge verteilen“ an der Notiz; feste Pfade vor {note}.
        Route::get('communication-notes/automatisch-abgelegt', [\App\Http\Controllers\Communication\MailFilingController::class, 'index'])->name('mail-filings.index');
        Route::get('communication-notes/automatisch-abgelegt/{filing}/zuruecknehmen', [\App\Http\Controllers\Communication\MailFilingController::class, 'undoDialog'])->name('mail-filings.undo.dialog');
        Route::post('communication-notes/automatisch-abgelegt/{filing}/zuruecknehmen', [\App\Http\Controllers\Communication\MailFilingController::class, 'undo'])->name('mail-filings.undo');
        Route::post('communication-notes/automatisch-abgelegt/{filing}/gesehen', [\App\Http\Controllers\Communication\MailFilingController::class, 'acknowledge'])->name('mail-filings.acknowledge');
        Route::get('communication-notes/{note}/anhaenge-verteilen', [\App\Http\Controllers\Communication\MailAttachmentDistributionController::class, 'noteDialog'])->name('communication-notes.distribute.dialog');
        Route::post('communication-notes/{note}/anhaenge-verteilen', [\App\Http\Controllers\Communication\MailAttachmentDistributionController::class, 'noteDistribute'])->name('communication-notes.distribute');
        // Feature 154: zentrale Liste, Schnellerfassung ohne Bezug, Lesedialog.
        Route::get('communication-notes', [CommunicationNoteController::class, 'index'])->name('communication-notes.index');
        Route::get('communication-notes/create', [CommunicationNoteController::class, 'create'])->name('communication-notes.create');
        Route::post('communication-notes', [CommunicationNoteController::class, 'store'])->name('communication-notes.store');
        Route::get('communication-notes/{note}/edit', [CommunicationNoteController::class, 'edit'])->name('communication-notes.edit');
        Route::get('communication-notes/{note}/reply', [CommunicationNoteController::class, 'reply'])->name('communication-notes.reply');
        Route::post('communication-notes/{note}/reply', [CommunicationNoteController::class, 'sendReply'])->name('communication-notes.reply.send');
        Route::get('communication-notes/{note}', [CommunicationNoteController::class, 'show'])->name('communication-notes.show');
        Route::put('communication-notes/{note}', [CommunicationNoteController::class, 'update'])->name('communication-notes.update');
        Route::post('communication-notes/{note}/publish', [CommunicationNoteController::class, 'publish'])->name('communication-notes.publish');
        Route::post('communication-notes/{note}/confidential', [CommunicationNoteController::class, 'confidential'])->name('communication-notes.confidential');
        Route::post('communication-notes/{note}/followup-complete', [CommunicationNoteController::class, 'completeFollowup'])->name('communication-notes.followup-complete');
        Route::post('communication-notes/{note}/convert-knowledge', \App\Http\Controllers\Ideas\NoteConversionController::class)->name('communication-notes.convert-knowledge');
        Route::delete('communication-notes/{note}', [CommunicationNoteController::class, 'destroy'])->name('communication-notes.destroy');

        // ── Dokumentenmanagement (MVP-031) ─────────────────────────────────
        Route::get('documents', [\App\Http\Controllers\Document\DocumentController::class, 'index'])->name('documents.index');
        Route::get('documents/create', [\App\Http\Controllers\Document\DocumentController::class, 'create'])->name('documents.create');
        Route::post('documents', [\App\Http\Controllers\Document\DocumentController::class, 'store'])->name('documents.store');
        // Detailseite (Rang 28) — nach documents/create registriert, damit das Literal zuerst matcht.
        Route::get('documents/{document}', [\App\Http\Controllers\Document\DocumentController::class, 'show'])->name('documents.show');
        Route::get('documents/{document}/edit', [\App\Http\Controllers\Document\DocumentController::class, 'edit'])->name('documents.edit');
        Route::put('documents/{document}', [\App\Http\Controllers\Document\DocumentController::class, 'update'])->name('documents.update');
        Route::get('documents/{document}/versions', [\App\Http\Controllers\Document\DocumentController::class, 'versions'])->name('documents.versions');
        Route::post('documents/{document}/versions', [\App\Http\Controllers\Document\DocumentController::class, 'addVersion'])->name('documents.versions.store');
        Route::get('documents/{document}/download/{version?}', [\App\Http\Controllers\Document\DocumentController::class, 'download'])->name('documents.download');
        Route::post('documents/{document}/archive', [\App\Http\Controllers\Document\DocumentController::class, 'archive'])->name('documents.archive');
        // Kundenfreigabe fürs Kundenportal (Welle D — Dokument-Spiegelung).
        Route::post('documents/{document}/customer-release', [\App\Http\Controllers\Document\DocumentController::class, 'release'])->name('documents.customer-release');
        Route::post('documents/{document}/customer-revoke', [\App\Http\Controllers\Document\DocumentController::class, 'revoke'])->name('documents.customer-revoke');
        Route::delete('documents/{document}', [\App\Http\Controllers\Document\DocumentController::class, 'destroy'])->name('documents.destroy');

        // ── Wissensbasis & Problemhistorie (Feature 011) ───────────────────
        Route::get('knowledge', [\App\Http\Controllers\Knowledge\KnowledgeArticleController::class, 'index'])->name('knowledge.index');
        Route::get('knowledge/create', [\App\Http\Controllers\Knowledge\KnowledgeArticleController::class, 'create'])->name('knowledge.create');
        Route::post('knowledge', [\App\Http\Controllers\Knowledge\KnowledgeArticleController::class, 'store'])->name('knowledge.store');
        Route::get('knowledge/{article}', [\App\Http\Controllers\Knowledge\KnowledgeArticleController::class, 'show'])->name('knowledge.show');
        Route::get('knowledge/{article}/edit', [\App\Http\Controllers\Knowledge\KnowledgeArticleController::class, 'edit'])->name('knowledge.edit');
        Route::put('knowledge/{article}', [\App\Http\Controllers\Knowledge\KnowledgeArticleController::class, 'update'])->name('knowledge.update');
        Route::post('knowledge/{article}/publish', [\App\Http\Controllers\Knowledge\KnowledgeArticleController::class, 'publish'])->name('knowledge.publish');
        Route::post('knowledge/{article}/archive', [\App\Http\Controllers\Knowledge\KnowledgeArticleController::class, 'archive'])->name('knowledge.archive');
        Route::post('knowledge/{article}/feedback', [\App\Http\Controllers\Knowledge\KnowledgeArticleController::class, 'feedback'])->name('knowledge.feedback');
        Route::post('knowledge/{article}/links', [\App\Http\Controllers\Knowledge\KnowledgeArticleController::class, 'storeLink'])->name('knowledge.links.store');
        Route::delete('knowledge/{article}/links/{link}', [\App\Http\Controllers\Knowledge\KnowledgeArticleController::class, 'destroyLink'])->name('knowledge.links.destroy');
        Route::delete('knowledge/{article}', [\App\Http\Controllers\Knowledge\KnowledgeArticleController::class, 'destroy'])->name('knowledge.destroy');

        // Phase 206: Wissen (Feature 191) — Pflichtlektüre mit Frist (MVP-2077) und Wissens-Radar (MVP-2078).
        Route::get('wissen/lektuere/ueberfaellig', [\App\Http\Controllers\Knowledge\KnowledgeReadingController::class, 'overdue'])->name('knowledge.readings.overdue');
        Route::get('wissen/fachquellen', [\App\Http\Controllers\Knowledge\KnowledgeSourceController::class, 'index'])->name('knowledge.sources.index');
        Route::get('wissen/fachquellen/neu', [\App\Http\Controllers\Knowledge\KnowledgeSourceController::class, 'create'])->name('knowledge.sources.create');
        Route::post('wissen/fachquellen', [\App\Http\Controllers\Knowledge\KnowledgeSourceController::class, 'store'])->name('knowledge.sources.store');
        Route::get('wissen/fachquellen/{source}/bearbeiten', [\App\Http\Controllers\Knowledge\KnowledgeSourceController::class, 'edit'])->name('knowledge.sources.edit');
        Route::put('wissen/fachquellen/{source}', [\App\Http\Controllers\Knowledge\KnowledgeSourceController::class, 'update'])->name('knowledge.sources.update');
        Route::delete('wissen/fachquellen/{source}', [\App\Http\Controllers\Knowledge\KnowledgeSourceController::class, 'destroy'])->name('knowledge.sources.destroy');
        Route::post('wissen/fachquellen/{source}/abrufen', [\App\Http\Controllers\Knowledge\KnowledgeSourceController::class, 'fetch'])->middleware('throttle:6,1')->name('knowledge.sources.fetch');
        Route::post('wissen/radar/treffer/{hit}', [\App\Http\Controllers\Knowledge\KnowledgeRadarController::class, 'decide'])->name('knowledge.radar.hits.decide');
        Route::post('wissen/seiten/{page}/radar/vorschlag', [\App\Http\Controllers\Knowledge\KnowledgeRadarController::class, 'propose'])->middleware('throttle:10,1')->name('knowledge.pages.radar.propose');
        Route::post('wissen/radar/vorschlaege/{proposal}/uebernehmen', [\App\Http\Controllers\Knowledge\KnowledgeRadarController::class, 'accept'])->name('knowledge.radar.proposals.accept');
        Route::post('wissen/radar/vorschlaege/{proposal}/verwerfen', [\App\Http\Controllers\Knowledge\KnowledgeRadarController::class, 'discard'])->name('knowledge.radar.proposals.discard');

        // ── Interne Wissensdatenbank (Feature 191, MVP-1664–1668) ─ Gate knowledge.* → module.knowledge
        Route::get('wissen/seiten', [\App\Http\Controllers\Knowledge\KnowledgePageController::class, 'index'])->name('knowledge.pages.index');
        Route::get('wissen/seiten/neu', [\App\Http\Controllers\Knowledge\KnowledgePageController::class, 'create'])->name('knowledge.pages.create');
        Route::post('wissen/seiten', [\App\Http\Controllers\Knowledge\KnowledgePageController::class, 'store'])->name('knowledge.pages.store');
        Route::get('wissen/seiten/papierkorb', [\App\Http\Controllers\Knowledge\KnowledgePageController::class, 'trash'])->name('knowledge.pages.trash');
        Route::get('wissen/seiten/notfallhandbuch', [\App\Http\Controllers\Knowledge\KnowledgePageController::class, 'emergencyPdf'])->name('knowledge.pages.emergency-pdf');
        Route::get('wissen/seiten/import', [\App\Http\Controllers\Knowledge\KnowledgePageImportController::class, 'create'])->name('knowledge.pages.import');
        Route::post('wissen/seiten/import', [\App\Http\Controllers\Knowledge\KnowledgePageImportController::class, 'store'])->name('knowledge.pages.import.store');
        Route::post('wissen/seiten/{page}/wiederherstellen', [\App\Http\Controllers\Knowledge\KnowledgePageController::class, 'restore'])->name('knowledge.pages.restore');
        Route::delete('wissen/seiten/{page}/endgueltig', [\App\Http\Controllers\Knowledge\KnowledgePageController::class, 'forceDelete'])->name('knowledge.pages.force-delete');
        Route::get('wissen/seiten/{page}', [\App\Http\Controllers\Knowledge\KnowledgePageController::class, 'show'])->name('knowledge.pages.show');
        Route::get('wissen/seiten/{page}/bearbeiten', [\App\Http\Controllers\Knowledge\KnowledgePageController::class, 'edit'])->name('knowledge.pages.edit');
        Route::put('wissen/seiten/{page}', [\App\Http\Controllers\Knowledge\KnowledgePageController::class, 'update'])->name('knowledge.pages.update');
        Route::delete('wissen/seiten/{page}', [\App\Http\Controllers\Knowledge\KnowledgePageController::class, 'destroy'])->name('knowledge.pages.destroy');
        Route::post('wissen/seiten/{page}/freigeben', [\App\Http\Controllers\Knowledge\KnowledgePageController::class, 'approve'])->name('knowledge.pages.approve');
        Route::post('wissen/seiten/{page}/veraltet', [\App\Http\Controllers\Knowledge\KnowledgePageController::class, 'outdate'])->name('knowledge.pages.outdate');
        Route::post('wissen/seiten/{page}/aktuell', [\App\Http\Controllers\Knowledge\KnowledgePageController::class, 'review'])->name('knowledge.pages.review');
        Route::get('wissen/seiten/{page}/verantwortung', [\App\Http\Controllers\Knowledge\KnowledgePageController::class, 'responsibility'])->name('knowledge.pages.responsibility');
        Route::put('wissen/seiten/{page}/verantwortung', [\App\Http\Controllers\Knowledge\KnowledgePageController::class, 'updateResponsibility'])->name('knowledge.pages.responsibility.update');
        Route::get('wissen/seiten/{page}/fassungen', [\App\Http\Controllers\Knowledge\KnowledgePageController::class, 'versions'])->name('knowledge.pages.versions');
        Route::post('wissen/seiten/{page}/fassungen/{version}/zurueckholen', [\App\Http\Controllers\Knowledge\KnowledgePageController::class, 'restoreVersion'])->name('knowledge.pages.versions.restore');
        Route::get('wissen/seiten/{page}/pdf', [\App\Http\Controllers\Knowledge\KnowledgePageController::class, 'pdf'])->name('knowledge.pages.pdf');
        Route::post('wissen/seiten/{page}/gelesen', [\App\Http\Controllers\Knowledge\KnowledgePageController::class, 'confirmRead'])->name('knowledge.pages.confirm-read');
        // Pflichtlektüre (MVP-1666).
        Route::get('wissen/lektuere', [\App\Http\Controllers\Knowledge\KnowledgeReadingController::class, 'index'])->name('knowledge.readings.index');
        Route::get('wissen/seiten/{page}/pflichtlektuere', [\App\Http\Controllers\Knowledge\KnowledgeReadingController::class, 'show'])->name('knowledge.pages.readings');
        Route::post('wissen/seiten/{page}/pflichtlektuere', [\App\Http\Controllers\Knowledge\KnowledgeReadingController::class, 'store'])->name('knowledge.pages.assignments.store');
        Route::delete('wissen/seiten/{page}/pflichtlektuere/{assignment}', [\App\Http\Controllers\Knowledge\KnowledgeReadingController::class, 'destroy'])->name('knowledge.pages.assignments.destroy');
        // Verweise auf Kunde, Projekt, Asset, Auftrag, Ticket, Prozedur (MVP-1667).
        Route::get('wissen/seiten/{page}/verknuepfen', [\App\Http\Controllers\Knowledge\KnowledgePageLinkController::class, 'create'])->name('knowledge.pages.links.create');
        Route::post('wissen/verknuepfungen', [\App\Http\Controllers\Knowledge\KnowledgePageLinkController::class, 'store'])->name('knowledge.pages.links.store');
        Route::delete('wissen/seiten/{page}/verknuepfungen/{reference}', [\App\Http\Controllers\Knowledge\KnowledgePageLinkController::class, 'destroy'])->name('knowledge.pages.links.destroy');
        // Bildanleitung (MVP-1668).
        Route::get('wissen/seiten/{page}/schritte/neu', [\App\Http\Controllers\Knowledge\KnowledgeGuideController::class, 'create'])->name('knowledge.pages.steps.create');
        Route::post('wissen/seiten/{page}/schritte', [\App\Http\Controllers\Knowledge\KnowledgeGuideController::class, 'store'])->name('knowledge.pages.steps.store');
        Route::get('wissen/seiten/{page}/schritte/{step}', [\App\Http\Controllers\Knowledge\KnowledgeGuideController::class, 'edit'])->name('knowledge.pages.steps.edit');
        Route::put('wissen/seiten/{page}/schritte/{step}', [\App\Http\Controllers\Knowledge\KnowledgeGuideController::class, 'update'])->name('knowledge.pages.steps.update');
        Route::delete('wissen/seiten/{page}/schritte/{step}', [\App\Http\Controllers\Knowledge\KnowledgeGuideController::class, 'destroy'])->name('knowledge.pages.steps.destroy');
        Route::post('wissen/seiten/{page}/schritte/{step}/verschieben', [\App\Http\Controllers\Knowledge\KnowledgeGuideController::class, 'move'])->name('knowledge.pages.steps.move');
        Route::get('wissen/seiten/{page}/abspielen', [\App\Http\Controllers\Knowledge\KnowledgeGuideController::class, 'play'])->name('knowledge.pages.play');
        // Bereiche und Rubriken (MVP-1664), Leserecht je Bereich (MVP-1667).
        Route::get('wissen/bereiche/neu', [\App\Http\Controllers\Knowledge\KnowledgeSpaceController::class, 'create'])->name('knowledge.spaces.create');
        Route::post('wissen/bereiche', [\App\Http\Controllers\Knowledge\KnowledgeSpaceController::class, 'store'])->name('knowledge.spaces.store');
        Route::get('wissen/bereiche/{space}/bearbeiten', [\App\Http\Controllers\Knowledge\KnowledgeSpaceController::class, 'edit'])->name('knowledge.spaces.edit');
        Route::put('wissen/bereiche/{space}', [\App\Http\Controllers\Knowledge\KnowledgeSpaceController::class, 'update'])->name('knowledge.spaces.update');
        Route::delete('wissen/bereiche/{space}', [\App\Http\Controllers\Knowledge\KnowledgeSpaceController::class, 'destroy'])->name('knowledge.spaces.destroy');
        Route::get('wissen/bereiche/{space}/rubriken/neu', [\App\Http\Controllers\Knowledge\KnowledgeSpaceController::class, 'createSection'])->name('knowledge.sections.create');
        Route::post('wissen/bereiche/{space}/rubriken', [\App\Http\Controllers\Knowledge\KnowledgeSpaceController::class, 'storeSection'])->name('knowledge.sections.store');
        Route::get('wissen/rubriken/{section}/bearbeiten', [\App\Http\Controllers\Knowledge\KnowledgeSpaceController::class, 'editSection'])->name('knowledge.sections.edit');
        Route::put('wissen/rubriken/{section}', [\App\Http\Controllers\Knowledge\KnowledgeSpaceController::class, 'updateSection'])->name('knowledge.sections.update');
        Route::delete('wissen/rubriken/{section}', [\App\Http\Controllers\Knowledge\KnowledgeSpaceController::class, 'destroySection'])->name('knowledge.sections.destroy');
        // Glossar und Suchlücken (MVP-1667).
        Route::get('wissen/glossar', [\App\Http\Controllers\Knowledge\KnowledgeGlossaryController::class, 'index'])->name('knowledge.glossary.index');
        Route::get('wissen/glossar/neu', [\App\Http\Controllers\Knowledge\KnowledgeGlossaryController::class, 'create'])->name('knowledge.glossary.create');
        Route::post('wissen/glossar', [\App\Http\Controllers\Knowledge\KnowledgeGlossaryController::class, 'store'])->name('knowledge.glossary.store');
        Route::get('wissen/glossar/{term}/bearbeiten', [\App\Http\Controllers\Knowledge\KnowledgeGlossaryController::class, 'edit'])->name('knowledge.glossary.edit');
        Route::put('wissen/glossar/{term}', [\App\Http\Controllers\Knowledge\KnowledgeGlossaryController::class, 'update'])->name('knowledge.glossary.update');
        Route::delete('wissen/glossar/{term}', [\App\Http\Controllers\Knowledge\KnowledgeGlossaryController::class, 'destroy'])->name('knowledge.glossary.destroy');
        Route::get('wissen/suchluecken', [\App\Http\Controllers\Knowledge\KnowledgeGlossaryController::class, 'gaps'])->name('knowledge.gaps.index');
        Route::post('wissen/suchluecken/{gap}/erledigt', [\App\Http\Controllers\Knowledge\KnowledgeGlossaryController::class, 'dismissGap'])->name('knowledge.gaps.dismiss');

        // ── Sammlungen (MVP-809, Feature 155) ─ Kern: die Inhalte bringen ihr Tarifmodul selbst mit
        // Einstieg „Wissen“ (MVP-813): Baum, Liste/Kacheln und Filter über alle Sammlungstypen.
        Route::get('wissen', [\App\Http\Controllers\Knowledge\KnowledgeHubController::class, 'index'])->name('knowledge-hub.index');
        // Einbahn-Übernahme aus Obsidian und OneNote (MVP-815).
        Route::get('wissen/import', [\App\Http\Controllers\Knowledge\KnowledgeImportController::class, 'create'])->name('knowledge-imports.create');
        Route::post('wissen/import/obsidian', [\App\Http\Controllers\Knowledge\KnowledgeImportController::class, 'storeObsidian'])->name('knowledge-imports.obsidian');
        Route::post('wissen/import/notizbuch/{source}', [\App\Http\Controllers\Knowledge\KnowledgeImportController::class, 'storeNotebook'])
            ->where('source', '[a-z0-9_-]+')->name('knowledge-imports.notebook');
        Route::get('collections', [\App\Http\Controllers\Knowledge\ContentCollectionController::class, 'index'])->name('collections.index');
        Route::get('collections/create', [\App\Http\Controllers\Knowledge\ContentCollectionController::class, 'create'])->name('collections.create');
        Route::post('collections', [\App\Http\Controllers\Knowledge\ContentCollectionController::class, 'store'])->name('collections.store');
        Route::get('collections/add', [\App\Http\Controllers\Knowledge\ContentCollectionController::class, 'addDialog'])->name('collections.add');
        Route::post('collections/items', [\App\Http\Controllers\Knowledge\ContentCollectionController::class, 'storeItem'])->name('collections.items.store');
        Route::post('collections/items/bulk', [\App\Http\Controllers\Knowledge\ContentCollectionController::class, 'storeItems'])->name('collections.items.bulk');
        Route::get('collections/{collection}/edit', [\App\Http\Controllers\Knowledge\ContentCollectionController::class, 'edit'])->name('collections.edit');
        Route::put('collections/{collection}', [\App\Http\Controllers\Knowledge\ContentCollectionController::class, 'update'])->name('collections.update');
        Route::post('collections/{collection}/archive', [\App\Http\Controllers\Knowledge\ContentCollectionController::class, 'archive'])->name('collections.archive');
        Route::post('collections/{collection}/restore', [\App\Http\Controllers\Knowledge\ContentCollectionController::class, 'restore'])->name('collections.restore');
        Route::delete('collections/{collection}/items/{item}', [\App\Http\Controllers\Knowledge\ContentCollectionController::class, 'destroyItem'])->name('collections.items.destroy');
        // Verweise (MVP-811): gesetzt von der Detailseite, gelöst in der Verweiskarte.
        Route::get('references/create', [\App\Http\Controllers\Knowledge\ContentReferenceController::class, 'create'])->name('references.create');
        Route::post('references', [\App\Http\Controllers\Knowledge\ContentReferenceController::class, 'store'])->name('references.store');
        Route::delete('references/{reference}', [\App\Http\Controllers\Knowledge\ContentReferenceController::class, 'destroy'])->name('references.destroy');

        // ── Ideenlandkarten (Feature 054, MVP-104/105) ─ Gate ideas.* → module.ideas
        Route::get('ideas', [\App\Http\Controllers\Ideas\IdeaMapController::class, 'index'])->name('ideas.index');
        Route::get('ideas/create', [\App\Http\Controllers\Ideas\IdeaMapController::class, 'create'])->name('ideas.create');
        Route::post('ideas', [\App\Http\Controllers\Ideas\IdeaMapController::class, 'store'])->name('ideas.store');
        Route::post('ideas/import', [\App\Http\Controllers\Ideas\IdeaMapController::class, 'import'])->name('ideas.import'); // MVP-138 FreeMind/OPML
        Route::get('ideas/{map}', [\App\Http\Controllers\Ideas\IdeaMapController::class, 'show'])->name('ideas.show');
        Route::get('ideas/{map}/edit', [\App\Http\Controllers\Ideas\IdeaMapController::class, 'edit'])->name('ideas.edit');
        Route::put('ideas/{map}', [\App\Http\Controllers\Ideas\IdeaMapController::class, 'update'])->name('ideas.update');
        Route::post('ideas/{map}/archive', [\App\Http\Controllers\Ideas\IdeaMapController::class, 'archive'])->name('ideas.archive');
        Route::post('ideas/{map}/unarchive', [\App\Http\Controllers\Ideas\IdeaMapController::class, 'unarchive'])->name('ideas.unarchive');
        Route::post('ideas/{map}/transfer-ownership', [\App\Http\Controllers\Ideas\IdeaMapController::class, 'transferOwnership'])->name('ideas.transfer-ownership'); // manageLifecycle (Austritt)
        Route::post('ideas/{map}/shares', [\App\Http\Controllers\Ideas\IdeaMapController::class, 'storeShare'])->name('ideas.shares.store'); // MVP-107 Freigaben
        Route::delete('ideas/{map}/shares/{share}', [\App\Http\Controllers\Ideas\IdeaMapController::class, 'destroyShare'])->name('ideas.shares.destroy');
        // Knotenbezogene Editor-API (MVP-106/108): kleine JSON-Operationen, nie „ganze Karte speichern".
        Route::get('ideas/{map}/tree', [\App\Http\Controllers\Ideas\IdeaNodeController::class, 'tree'])->name('ideas.maps.tree');
        Route::post('ideas/{map}/sync', [\App\Http\Controllers\Ideas\IdeaNodeController::class, 'sync'])->name('ideas.maps.sync'); // MVP-136 Whole-Map-Sync (Canvas)
        Route::get('ideas/{map}/export.json', [\App\Http\Controllers\Ideas\IdeaMapController::class, 'exportJson'])->name('ideas.export.json'); // MVP-110
        Route::get('ideas/{map}/export.pdf', [\App\Http\Controllers\Ideas\IdeaMapController::class, 'exportPdf'])->name('ideas.export.pdf'); // MVP-110
        Route::get('ideas/{map}/export.opml', [\App\Http\Controllers\Ideas\IdeaMapController::class, 'exportOpml'])->name('ideas.export.opml'); // MVP-138
        Route::get('ideas/{map}/export.md', [\App\Http\Controllers\Ideas\IdeaMapController::class, 'exportMarkdown'])->name('ideas.export.md'); // MVP-138
        Route::post('ideas/{map}/presence', [\App\Http\Controllers\Ideas\IdeaMapController::class, 'presence'])->name('ideas.maps.presence'); // MVP-108 Bearbeitungspräsenz
        Route::get('ideas/{map}/history', [\App\Http\Controllers\Ideas\IdeaMapController::class, 'history'])->name('ideas.maps.history'); // MVP-108 Änderungsverlauf
        Route::post('ideas/{map}/nodes', [\App\Http\Controllers\Ideas\IdeaNodeController::class, 'store'])->name('ideas.nodes.store');
        Route::patch('ideas/{map}/nodes/{node}', [\App\Http\Controllers\Ideas\IdeaNodeController::class, 'update'])->name('ideas.nodes.update');
        Route::post('ideas/{map}/nodes/{node}/move', [\App\Http\Controllers\Ideas\IdeaNodeController::class, 'move'])->name('ideas.nodes.move');
        Route::post('ideas/{map}/nodes/{node}/reorder', [\App\Http\Controllers\Ideas\IdeaNodeController::class, 'reorder'])->name('ideas.nodes.reorder');
        Route::post('ideas/{map}/nodes/{nodeSqid}/restore', [\App\Http\Controllers\Ideas\IdeaNodeController::class, 'restore'])->name('ideas.nodes.restore');
        Route::post('ideas/{map}/nodes/{node}/convert', [\App\Http\Controllers\Ideas\IdeaNodeController::class, 'convert'])->name('ideas.nodes.convert'); // MVP-109 Überführung
        Route::get('ideas/{map}/nodes/{node}/link', [\App\Http\Controllers\Ideas\IdeaNodeController::class, 'linkForm'])->name('ideas.nodes.link.form');
        Route::post('ideas/{map}/nodes/{node}/link', [\App\Http\Controllers\Ideas\IdeaNodeController::class, 'link'])->name('ideas.nodes.link');
        Route::get('ideas/{map}/nodes/{node}/comments', [\App\Http\Controllers\Ideas\IdeaNodeController::class, 'comments'])->name('ideas.nodes.comments'); // MVP-1005
        Route::post('ideas/{map}/nodes/{node}/comments', [\App\Http\Controllers\Ideas\IdeaNodeController::class, 'storeComment'])->name('ideas.nodes.comments.store');
        Route::get('ideas/{map}/nodes/{node}/attachments', [\App\Http\Controllers\Ideas\IdeaNodeController::class, 'attachments'])->name('ideas.nodes.attachments'); // MVP-1018
        Route::post('ideas/{map}/nodes/{node}/attachments', [\App\Http\Controllers\Ideas\IdeaNodeController::class, 'storeAttachment'])->name('ideas.nodes.attachments.store');
        Route::delete('ideas/{map}/nodes/{node}', [\App\Http\Controllers\Ideas\IdeaNodeController::class, 'destroy'])->name('ideas.nodes.destroy');
        Route::post('ideas/{mapSqid}/restore', [\App\Http\Controllers\Ideas\IdeaMapController::class, 'restore'])->name('ideas.restore'); // manuelles Sqid-Decoding (SoftDeleted bindet nicht implizit)
        Route::delete('ideas/{map}', [\App\Http\Controllers\Ideas\IdeaMapController::class, 'destroy'])->name('ideas.destroy');

        // ── Mailclient (Feature 209) ─ Gate mailclient.* → module.mailclient; Inhalt nur über Mitgliedschaften
        // Mailclient: Kern
        Route::get('mail', [\App\Http\Controllers\MailClient\MailboxController::class, 'index'])->name('mailclient.index');
        // Mailclient: Konten
        Route::get('mail/accounts', [\App\Http\Controllers\MailClient\MailAccountController::class, 'index'])->name('mailclient.accounts.index');
        Route::get('mail/accounts/create', [\App\Http\Controllers\MailClient\MailAccountController::class, 'create'])->name('mailclient.accounts.create');
        Route::post('mail/accounts', [\App\Http\Controllers\MailClient\MailAccountController::class, 'store'])->name('mailclient.accounts.store');
        Route::get('mail/accounts/{account}/edit', [\App\Http\Controllers\MailClient\MailAccountController::class, 'edit'])->name('mailclient.accounts.edit');
        Route::put('mail/accounts/{account}', [\App\Http\Controllers\MailClient\MailAccountController::class, 'update'])->name('mailclient.accounts.update');
        Route::post('mail/accounts/{account}/test', [\App\Http\Controllers\MailClient\MailAccountController::class, 'test'])->middleware('throttle:6,1')->name('mailclient.accounts.test');
        Route::post('mail/accounts/{account}/pause', [\App\Http\Controllers\MailClient\MailAccountController::class, 'pause'])->name('mailclient.accounts.pause');
        Route::post('mail/accounts/{account}/resume', [\App\Http\Controllers\MailClient\MailAccountController::class, 'resume'])->name('mailclient.accounts.resume');
        Route::post('mail/accounts/{account}/disconnect', [\App\Http\Controllers\MailClient\MailAccountController::class, 'disconnect'])->name('mailclient.accounts.disconnect');
        // Mailclient: Postfach
        Route::get('mail/messages/{message}', [\App\Http\Controllers\MailClient\MailMessageController::class, 'show'])->name('mailclient.messages.show');
        Route::post('mail/accounts/{account}/sync', [\App\Http\Controllers\MailClient\MailboxController::class, 'sync'])->middleware('throttle:6,1')->name('mailclient.sync');
        // Mailclient: Umstieg
        // Läufe nur der eigenen Person (fremde 404, auch für Admins); Mails gehen zum Anbieter, Export nur aus lesbaren Postfächern (MVP-2091).
        Route::get('mail/migration', [\App\Http\Controllers\MailClient\MailMigrationController::class, 'index'])->name('mailclient.migration.index');
        Route::get('mail/migration/import/{kind}', [\App\Http\Controllers\MailClient\MailMigrationController::class, 'create'])->whereIn('kind', \App\Enums\MailClient\MailMigrationKind::values())->name('mailclient.migration.create');
        Route::post('mail/migration/import/{kind}', [\App\Http\Controllers\MailClient\MailMigrationController::class, 'store'])->whereIn('kind', \App\Enums\MailClient\MailMigrationKind::values())->middleware('throttle:10,1')->name('mailclient.migration.store');
        Route::get('mail/migration/export', [\App\Http\Controllers\MailClient\MailMigrationController::class, 'exportCreate'])->name('mailclient.migration.export.create');
        Route::post('mail/migration/export', [\App\Http\Controllers\MailClient\MailMigrationController::class, 'exportStore'])->middleware('throttle:10,1')->name('mailclient.migration.export.store');
        Route::get('mail/migration/{run}', [\App\Http\Controllers\MailClient\MailMigrationController::class, 'show'])->name('mailclient.migration.show');
        Route::post('mail/migration/{run}/select', [\App\Http\Controllers\MailClient\MailMigrationController::class, 'select'])->name('mailclient.migration.select');
        Route::post('mail/migration/{run}/start', [\App\Http\Controllers\MailClient\MailMigrationController::class, 'start'])->middleware('throttle:20,1')->name('mailclient.migration.start');
        Route::post('mail/migration/{run}/pause', [\App\Http\Controllers\MailClient\MailMigrationController::class, 'pause'])->name('mailclient.migration.pause');
        Route::post('mail/migration/{run}/resume', [\App\Http\Controllers\MailClient\MailMigrationController::class, 'resume'])->middleware('throttle:20,1')->name('mailclient.migration.resume');
        Route::post('mail/migration/{run}/retry', [\App\Http\Controllers\MailClient\MailMigrationController::class, 'retry'])->middleware('throttle:20,1')->name('mailclient.migration.retry');
        Route::delete('mail/migration/{run}', [\App\Http\Controllers\MailClient\MailMigrationController::class, 'destroy'])->name('mailclient.migration.destroy');
        Route::get('mail/migration/{run}/download', [\App\Http\Controllers\MailClient\MailMigrationController::class, 'download'])->middleware('throttle:10,1')->name('mailclient.migration.download');
        // Mailclient: Regeln
        // Regeln und Schnellaktionen je Person laufen nur in workDiary; Abwesenheit und Outlook-Farben beim Anbieter; Vertretung mit Frist (MVP-2089).
        Route::get('mail/accounts/{account}/rules', [\App\Http\Controllers\MailClient\MailRuleController::class, 'index'])->name('mailclient.accounts.rules.index');
        Route::get('mail/accounts/{account}/rules/create', [\App\Http\Controllers\MailClient\MailRuleController::class, 'create'])->name('mailclient.accounts.rules.create');
        Route::post('mail/accounts/{account}/rules', [\App\Http\Controllers\MailClient\MailRuleController::class, 'store'])->name('mailclient.accounts.rules.store');
        Route::get('mail/rules/{mailRule}/edit', [\App\Http\Controllers\MailClient\MailRuleController::class, 'edit'])->name('mailclient.rules.edit');
        Route::put('mail/rules/{mailRule}', [\App\Http\Controllers\MailClient\MailRuleController::class, 'update'])->name('mailclient.rules.update');
        Route::post('mail/rules/{mailRule}/toggle', [\App\Http\Controllers\MailClient\MailRuleController::class, 'toggle'])->name('mailclient.rules.toggle');
        Route::delete('mail/rules/{mailRule}', [\App\Http\Controllers\MailClient\MailRuleController::class, 'destroy'])->name('mailclient.rules.destroy');
        Route::get('mail/rules/{mailRule}/preview', [\App\Http\Controllers\MailClient\MailRuleController::class, 'preview'])->middleware('throttle:30,1')->name('mailclient.rules.preview');
        Route::post('mail/messages/{message}/quick-actions/{mailRule}', [\App\Http\Controllers\MailClient\MailRuleController::class, 'run'])->middleware('throttle:30,1')->name('mailclient.messages.quick-actions.run');
        Route::get('mail/accounts/{account}/autoreply', [\App\Http\Controllers\MailClient\MailAutoReplyController::class, 'show'])->name('mailclient.accounts.autoreply.show');
        Route::get('mail/accounts/{account}/autoreply/edit', [\App\Http\Controllers\MailClient\MailAutoReplyController::class, 'edit'])->name('mailclient.accounts.autoreply.edit');
        Route::put('mail/accounts/{account}/autoreply', [\App\Http\Controllers\MailClient\MailAutoReplyController::class, 'update'])->middleware('throttle:20,1')->name('mailclient.accounts.autoreply.update');
        Route::post('mail/accounts/{account}/categories/outlook-colors', [\App\Http\Controllers\MailClient\MailAutoReplyController::class, 'adoptColors'])->middleware('throttle:10,1')->name('mailclient.accounts.categories.outlook-colors');
        Route::get('mail/delegations', [\App\Http\Controllers\MailClient\MailDelegationController::class, 'index'])->name('mailclient.delegations.index');
        Route::get('mail/delegations/create', [\App\Http\Controllers\MailClient\MailDelegationController::class, 'create'])->name('mailclient.delegations.create');
        Route::post('mail/delegations', [\App\Http\Controllers\MailClient\MailDelegationController::class, 'store'])->name('mailclient.delegations.store');
        Route::delete('mail/delegations/mail/{member}', [\App\Http\Controllers\MailClient\MailDelegationController::class, 'endMail'])->name('mailclient.delegations.mail.destroy');
        Route::delete('mail/delegations/calendar/{share}', [\App\Http\Controllers\MailClient\MailDelegationController::class, 'endCalendar'])->name('mailclient.delegations.calendar.destroy');
        // Mailclient: Einladungen
        // Antwort und Absage einer Einladung (MVP-2085); jeder Aufruf kann den Anbieter rufen, die Antwort sendet einmal je Dialog-Schlüssel.
        Route::get('mail/messages/{message}/invitation/{response}', [\App\Http\Controllers\MailClient\MailInvitationController::class, 'create'])->whereIn('response', ['accepted', 'tentative', 'declined'])->name('mailclient.messages.invitation.create');
        Route::post('mail/messages/{message}/invitation/{response}', [\App\Http\Controllers\MailClient\MailInvitationController::class, 'store'])->whereIn('response', ['accepted', 'tentative', 'declined'])->middleware('throttle:30,1')->name('mailclient.messages.invitation.store');
        Route::post('mail/messages/{message}/invitation-cancel', [\App\Http\Controllers\MailClient\MailInvitationController::class, 'cancel'])->middleware('throttle:30,1')->name('mailclient.messages.invitation.cancel');
        // Mailclient: Empfänger
        // Vorschläge je Person ohne gemeinsamen Cache, Absender als Kontakt speichern (MVP-2086).
        Route::get('mail/recipients', [\App\Http\Controllers\MailClient\MailRecipientController::class, 'search'])->middleware('throttle:120,1')->name('mailclient.recipients.search');
        Route::get('mail/messages/{message}/contact', [\App\Http\Controllers\MailClient\MailRecipientController::class, 'contact'])->name('mailclient.messages.contact');
        // Mailclient: Nachverfolgung
        // Aufgabe oder private Wiedervorlage aus einer Mail; Betreff und Text nur auf ausdrückliche Wahl (MVP-2087).
        Route::get('mail/messages/{message}/followup/{kind}', [\App\Http\Controllers\MailClient\MailFollowUpController::class, 'create'])->whereIn('kind', ['task', 'note'])->name('mailclient.messages.followup.create');
        Route::post('mail/messages/{message}/followup/{kind}', [\App\Http\Controllers\MailClient\MailFollowUpController::class, 'store'])->whereIn('kind', ['task', 'note'])->middleware('throttle:30,1')->name('mailclient.messages.followup.store');
        // Mailclient: Ordnung
        // Kategorien, Favoriten (Lesezeichen) und Suchordner (gespeicherte Filter) je Person, MVP-2088.
        Route::get('mail/accounts/{account}/categories', [\App\Http\Controllers\MailClient\MailCategoryController::class, 'index'])->name('mailclient.accounts.categories.index');
        Route::get('mail/accounts/{account}/categories/create', [\App\Http\Controllers\MailClient\MailCategoryController::class, 'create'])->name('mailclient.accounts.categories.create');
        Route::post('mail/accounts/{account}/categories', [\App\Http\Controllers\MailClient\MailCategoryController::class, 'store'])->name('mailclient.accounts.categories.store');
        Route::get('mail/categories/{category}/edit', [\App\Http\Controllers\MailClient\MailCategoryController::class, 'edit'])->name('mailclient.categories.edit');
        Route::put('mail/categories/{category}', [\App\Http\Controllers\MailClient\MailCategoryController::class, 'update'])->name('mailclient.categories.update');
        Route::delete('mail/categories/{category}', [\App\Http\Controllers\MailClient\MailCategoryController::class, 'destroy'])->name('mailclient.categories.destroy');
        Route::get('mail/messages/{message}/categories', [\App\Http\Controllers\MailClient\MailMessageCategoryController::class, 'edit'])->name('mailclient.messages.categories.edit');
        // Anbieterkategorien ruft der Anbieter beim Speichern.
        Route::post('mail/messages/{message}/categories', [\App\Http\Controllers\MailClient\MailMessageCategoryController::class, 'update'])->middleware('throttle:60,1')->name('mailclient.messages.categories.update');
        Route::post('mail/favorites', [\App\Http\Controllers\MailClient\MailFavoriteController::class, 'toggle'])->name('mailclient.favorites.toggle');
        // Mailclient: Versand
        // Senden beauftragt nur; übergeben wird im Hintergrund, höchstens einmal je Dialog-Schlüssel.
        Route::get('mail/outbox', [\App\Http\Controllers\MailClient\MailDispatchController::class, 'index'])->name('mailclient.outbox.index');
        Route::post('mail/drafts/{draft}/send', [\App\Http\Controllers\MailClient\MailDispatchController::class, 'store'])->middleware('throttle:30,1')->name('mailclient.drafts.send');
        Route::post('mail/outbox/{dispatch}/confirm', [\App\Http\Controllers\MailClient\MailDispatchController::class, 'confirm'])->name('mailclient.outbox.confirm');
        Route::post('mail/outbox/{dispatch}/resend', [\App\Http\Controllers\MailClient\MailDispatchController::class, 'resend'])->middleware('throttle:30,1')->name('mailclient.outbox.resend');
        Route::post('mail/outbox/{dispatch}/dismiss', [\App\Http\Controllers\MailClient\MailDispatchController::class, 'dismiss'])->name('mailclient.outbox.dismiss');
        Route::post('mail/outbox/{dispatch}/copy', [\App\Http\Controllers\MailClient\MailDispatchController::class, 'copy'])->middleware('throttle:30,1')->name('mailclient.outbox.copy');
        // Rückgängig und geplanter Versand: abbrechen nur vor der Übergabe (MVP-2090).
        Route::post('mail/outbox/{dispatch}/cancel', [\App\Http\Controllers\MailClient\MailDispatchController::class, 'cancel'])->middleware('throttle:30,1')->name('mailclient.outbox.cancel');
        // Mailclient: Fachakte
        // Übernahme lädt Text und gewählte Anhänge beim Anbieter.
        Route::get('mail/messages/{message}/filing', [\App\Http\Controllers\MailClient\MailFilingController::class, 'create'])->name('mailclient.messages.filing.create');
        Route::post('mail/messages/{message}/filing', [\App\Http\Controllers\MailClient\MailFilingController::class, 'store'])->middleware('throttle:20,1')->name('mailclient.messages.filing.store');
        // Mailclient: Betrieb
        // Diagnose ohne Inhalt; Löschen nur getrennter Konten (MVP-2045).
        Route::get('mail/diagnostics', [\App\Http\Controllers\MailClient\MailAccountDiagnosticsController::class, 'index'])->name('mailclient.diagnostics.index');
        Route::get('mail/accounts/{account}/diagnostics', [\App\Http\Controllers\MailClient\MailAccountDiagnosticsController::class, 'show'])->name('mailclient.accounts.diagnostics');
        Route::delete('mail/accounts/{account}', [\App\Http\Controllers\MailClient\MailAccountController::class, 'destroy'])->name('mailclient.accounts.destroy');
        // Mailclient: Arbeitsplatz
        Route::get('mail/messages/{message}/workspace', [\App\Http\Controllers\MailClient\MailWorkspaceController::class, 'show'])->name('mailclient.workspace.show');
        // Mailclient: Verfassen
        // Der Dialog speichert alle paar Sekunden selbst; die Grenze lässt das zu und bremst nur Schleifen.
        Route::get('mail/drafts', [\App\Http\Controllers\MailClient\MailDraftController::class, 'index'])->name('mailclient.drafts.index');
        Route::get('mail/drafts/create', [\App\Http\Controllers\MailClient\MailDraftController::class, 'create'])->name('mailclient.drafts.create');
        Route::post('mail/drafts', [\App\Http\Controllers\MailClient\MailDraftController::class, 'store'])->middleware('throttle:60,1')->name('mailclient.drafts.store');
        Route::get('mail/drafts/{draft}/edit', [\App\Http\Controllers\MailClient\MailDraftController::class, 'edit'])->name('mailclient.drafts.edit');
        Route::put('mail/drafts/{draft}', [\App\Http\Controllers\MailClient\MailDraftController::class, 'update'])->middleware('throttle:120,1')->name('mailclient.drafts.update');
        Route::delete('mail/drafts/{draft}', [\App\Http\Controllers\MailClient\MailDraftController::class, 'destroy'])->name('mailclient.drafts.destroy');
        Route::get('mail/drafts/{draft}/attachments/{attachment}', [\App\Http\Controllers\MailClient\MailDraftAttachmentController::class, 'download'])->name('mailclient.drafts.attachments.download');
        Route::delete('mail/drafts/{draft}/attachments/{attachment}', [\App\Http\Controllers\MailClient\MailDraftAttachmentController::class, 'destroy'])->name('mailclient.drafts.attachments.destroy');
        Route::get('mail/messages/{message}/compose/{mode}', [\App\Http\Controllers\MailClient\MailDraftController::class, 'respond'])->whereIn('mode', ['reply', 'reply_all', 'forward'])->name('mailclient.drafts.respond');
        Route::post('mail/messages/{message}/compose/{mode}', [\App\Http\Controllers\MailClient\MailDraftController::class, 'storeResponse'])->whereIn('mode', ['reply', 'reply_all', 'forward'])->middleware('throttle:60,1')->name('mailclient.drafts.respond.store');
        // Vorlagen (MVP-2090): persönliche und gemeinsame im Katalog der Textbausteine; Kennung als Sqid, weil die Bindung persönliche ausblendet.
        Route::post('mail/drafts/{draft}/template', [\App\Http\Controllers\MailClient\MailDraftController::class, 'applyTemplate'])->middleware('throttle:60,1')->name('mailclient.drafts.template');
        Route::get('mail/templates', [\App\Http\Controllers\MailClient\MailTemplateController::class, 'index'])->name('mailclient.templates.index');
        Route::get('mail/templates/create', [\App\Http\Controllers\MailClient\MailTemplateController::class, 'create'])->name('mailclient.templates.create');
        Route::post('mail/templates', [\App\Http\Controllers\MailClient\MailTemplateController::class, 'store'])->middleware('throttle:30,1')->name('mailclient.templates.store');
        Route::get('mail/templates/{template}/edit', [\App\Http\Controllers\MailClient\MailTemplateController::class, 'edit'])->name('mailclient.templates.edit');
        Route::put('mail/templates/{template}', [\App\Http\Controllers\MailClient\MailTemplateController::class, 'update'])->middleware('throttle:30,1')->name('mailclient.templates.update');
        Route::delete('mail/templates/{template}', [\App\Http\Controllers\MailClient\MailTemplateController::class, 'destroy'])->name('mailclient.templates.destroy');
        Route::get('mail/templates/{template}/attachments/{attachment}', [\App\Http\Controllers\MailClient\MailTemplateController::class, 'download'])->name('mailclient.templates.attachments.download');
        Route::delete('mail/templates/{template}/attachments/{attachment}', [\App\Http\Controllers\MailClient\MailTemplateController::class, 'destroyAttachment'])->name('mailclient.templates.attachments.destroy');
        // Mailclient: Aktionen
        // Jede Aktion ruft den Anbieter, eine Auswahl bis zu MailMessageActions::MAX_BULK-mal.
        Route::post('mail/messages/{message}/action', [\App\Http\Controllers\MailClient\MailMessageActionController::class, 'update'])->middleware('throttle:60,1')->name('mailclient.messages.action');
        Route::get('mail/messages/{message}/move', [\App\Http\Controllers\MailClient\MailMessageActionController::class, 'moveDialog'])->name('mailclient.messages.move');
        Route::get('mail/folders/{folder}/move', [\App\Http\Controllers\MailClient\MailMessageActionController::class, 'bulkMoveDialog'])->name('mailclient.actions.move');
        Route::post('mail/folders/{folder}/actions', [\App\Http\Controllers\MailClient\MailMessageActionController::class, 'bulk'])->middleware('throttle:20,1')->name('mailclient.actions.bulk');
        // Mailclient: Lesen
        // Darstellung und Anhänge nur signiert und bei jedem Abruf mit Mitgliedschaft; jeder Abruf kann den Anbieter rufen.
        Route::get('mail/messages/{message}/html', [\App\Http\Controllers\MailClient\MailMessageBodyController::class, 'show'])->middleware('throttle:60,1')->name('mailclient.messages.html');
        Route::get('mail/attachments/{attachment}', [\App\Http\Controllers\MailClient\MailAttachmentDownloadController::class, 'show'])->middleware('throttle:60,1')->name('mailclient.attachments.download');
        // Mailclient: Team
        Route::get('mail/accounts/{account}/members', [\App\Http\Controllers\MailClient\MailAccountMemberController::class, 'index'])->name('mailclient.accounts.members.index');
        Route::get('mail/accounts/{account}/members/create', [\App\Http\Controllers\MailClient\MailAccountMemberController::class, 'create'])->name('mailclient.accounts.members.create');
        Route::post('mail/accounts/{account}/members', [\App\Http\Controllers\MailClient\MailAccountMemberController::class, 'store'])->name('mailclient.accounts.members.store');
        Route::get('mail/accounts/{account}/members/{member}/edit', [\App\Http\Controllers\MailClient\MailAccountMemberController::class, 'edit'])->name('mailclient.accounts.members.edit');
        Route::put('mail/accounts/{account}/members/{member}', [\App\Http\Controllers\MailClient\MailAccountMemberController::class, 'update'])->name('mailclient.accounts.members.update');
        Route::delete('mail/accounts/{account}/members/{member}', [\App\Http\Controllers\MailClient\MailAccountMemberController::class, 'destroy'])->name('mailclient.accounts.members.destroy');
        Route::get('mail/messages/{message}/handling/assign', [\App\Http\Controllers\MailClient\MailMessageHandlingController::class, 'edit'])->name('mailclient.messages.handling.edit');
        Route::post('mail/messages/{message}/handling/assign', [\App\Http\Controllers\MailClient\MailMessageHandlingController::class, 'assign'])->name('mailclient.messages.handling.assign');
        Route::post('mail/messages/{message}/handling/status', [\App\Http\Controllers\MailClient\MailMessageHandlingController::class, 'status'])->name('mailclient.messages.handling.status');
        Route::get('mail/handlings/{handling}', [\App\Http\Controllers\MailClient\MailMessageHandlingController::class, 'show'])->name('mailclient.handlings.show');

        // ── Vorlagen- & Formularsystem (Feature 032) ───────────────────────
        Route::get('form-templates', [\App\Http\Controllers\Form\FormTemplateController::class, 'index'])->name('form-templates.index');
        Route::get('form-templates/create', [\App\Http\Controllers\Form\FormTemplateController::class, 'create'])->name('form-templates.create');
        Route::post('form-templates', [\App\Http\Controllers\Form\FormTemplateController::class, 'store'])->name('form-templates.store');
        Route::get('form-templates/{template}/edit', [\App\Http\Controllers\Form\FormTemplateController::class, 'edit'])->name('form-templates.edit');
        Route::put('form-templates/{template}', [\App\Http\Controllers\Form\FormTemplateController::class, 'update'])->name('form-templates.update');
        Route::post('form-templates/{template}/activate', [\App\Http\Controllers\Form\FormTemplateController::class, 'activate'])->name('form-templates.activate');
        Route::post('form-templates/{template}/archive', [\App\Http\Controllers\Form\FormTemplateController::class, 'archive'])->name('form-templates.archive');
        Route::delete('form-templates/{template}', [\App\Http\Controllers\Form\FormTemplateController::class, 'destroy'])->name('form-templates.destroy');

        // ── Prozeduren / Arbeitsanweisungen (Feature 026) ──────────────────
        Route::get('procedures', [\App\Http\Controllers\Procedure\ProcedureTemplateController::class, 'index'])->name('procedures.index');
        Route::get('procedures/create', [\App\Http\Controllers\Procedure\ProcedureTemplateController::class, 'create'])->name('procedures.create');
        // Schrittbibliothek (MVP-896)
        // Arbeitsanweisung importieren (MVP-913) — vor procedures/{template}.
        Route::get('procedures/import', [\App\Http\Controllers\Procedure\ProcedureImportController::class, 'form'])->name('procedures.import.form');
        Route::post('procedures/import/vorschau', [\App\Http\Controllers\Procedure\ProcedureImportController::class, 'preview'])->name('procedures.import.preview');
        Route::post('procedures/import', [\App\Http\Controllers\Procedure\ProcedureImportController::class, 'store'])->name('procedures.import.store');
        Route::get('procedures/library', [\App\Http\Controllers\Procedure\ProcedureLibraryController::class, 'index'])->name('procedures.library.index');
        Route::get('procedures/library/create', [\App\Http\Controllers\Procedure\ProcedureLibraryController::class, 'create'])->name('procedures.library.create');
        Route::post('procedures/library', [\App\Http\Controllers\Procedure\ProcedureLibraryController::class, 'store'])->name('procedures.library.store');
        Route::get('procedures/library/{step}/edit', [\App\Http\Controllers\Procedure\ProcedureLibraryController::class, 'edit'])->name('procedures.library.edit');
        Route::put('procedures/library/{step}', [\App\Http\Controllers\Procedure\ProcedureLibraryController::class, 'update'])->name('procedures.library.update');
        Route::delete('procedures/library/{step}', [\App\Http\Controllers\Procedure\ProcedureLibraryController::class, 'destroy'])->name('procedures.library.destroy');
        Route::get('procedures/{template}/library-insert', [\App\Http\Controllers\Procedure\ProcedureLibraryController::class, 'insertForm'])->name('procedures.library.insert-form');
        Route::post('procedures/{template}/library-insert', [\App\Http\Controllers\Procedure\ProcedureLibraryController::class, 'insert'])->name('procedures.library.insert');
        Route::post('procedures', [\App\Http\Controllers\Procedure\ProcedureTemplateController::class, 'store'])->name('procedures.store');
        Route::get('procedures/{template}/edit', [\App\Http\Controllers\Procedure\ProcedureTemplateController::class, 'edit'])->name('procedures.edit');
        Route::put('procedures/{template}', [\App\Http\Controllers\Procedure\ProcedureTemplateController::class, 'update'])->name('procedures.update');
        Route::post('procedures/{template}/versions', [\App\Http\Controllers\Procedure\ProcedureTemplateController::class, 'storeVersion'])->name('procedures.versions.store');
        Route::post('procedures/{template}/versions/{version}/publish', [\App\Http\Controllers\Procedure\ProcedureTemplateController::class, 'publish'])->name('procedures.versions.publish');
        Route::post('procedures/{template}/activate', [\App\Http\Controllers\Procedure\ProcedureTemplateController::class, 'activate'])->name('procedures.activate');
        Route::post('procedures/{template}/archive', [\App\Http\Controllers\Procedure\ProcedureTemplateController::class, 'archive'])->name('procedures.archive');

        // ── Rezeptpflege (MVP-455): Materialpositionen nur am Draft; Partyservice-
        // Aufsatz (Profil/Allergene) nur bei installiertem Branchenprofil. ──
        Route::post('procedures/{template}/versions/{version}/materials', [\App\Http\Controllers\Recipes\RecipeController::class, 'storeMaterial'])->name('procedures.materials.store');
        Route::delete('procedures/{template}/versions/{version}/materials/{requirement}', [\App\Http\Controllers\Recipes\RecipeController::class, 'destroyMaterial'])->name('procedures.materials.destroy');
        Route::post('procedures/{template}/versions/{version}/recipe-profile', [\App\Http\Controllers\Recipes\RecipeController::class, 'saveProfile'])->name('procedures.recipe-profile.save');
        Route::post('procedures/{template}/versions/{version}/ingredient-allergens/{article}', [\App\Http\Controllers\Recipes\RecipeController::class, 'saveIngredientAllergens'])->name('procedures.ingredient-allergens.save');

        // ── Menü-/Buffetplanung (MVP-455, Partyservice, module.lager) ──
        Route::get('recipe-menus', [\App\Http\Controllers\Recipes\RecipeMenuController::class, 'index'])->name('recipe-menus.index');
        Route::post('recipe-menus', [\App\Http\Controllers\Recipes\RecipeMenuController::class, 'store'])->name('recipe-menus.store');
        // Vor der Show-Route, damit 'create' nicht als {menu} bindet.
        Route::get('recipe-menus/create', [\App\Http\Controllers\Recipes\RecipeMenuController::class, 'create'])->name('recipe-menus.create');
        Route::get('recipe-menus/{menu}', [\App\Http\Controllers\Recipes\RecipeMenuController::class, 'show'])->name('recipe-menus.show');
        Route::post('recipe-menus/{menu}/items', [\App\Http\Controllers\Recipes\RecipeMenuController::class, 'storeItem'])->name('recipe-menus.items.store');
        Route::delete('recipe-menus/{menu}/items/{item}', [\App\Http\Controllers\Recipes\RecipeMenuController::class, 'destroyItem'])->name('recipe-menus.items.destroy');

        // ── Personenbeförderung (MVP-456, Branchenprofil taxi-mietwagen):
        // Fahrtakten mit Pflichtgates, Stammdaten (Tarife/Konzessionen/
        // Fahrzeugprofile) und Schichtabrechnung. Profil-Gate: 404 im
        // Controller (Muster Recipes). ──
        Route::get('passenger-rides', [\App\Http\Controllers\Passenger\PassengerRideController::class, 'index'])->name('passenger-rides.index');
        Route::get('passenger-rides/create', [\App\Http\Controllers\Passenger\PassengerRideController::class, 'create'])->name('passenger-rides.create');
        Route::post('passenger-rides', [\App\Http\Controllers\Passenger\PassengerRideController::class, 'store'])->name('passenger-rides.store');
        Route::get('passenger-rides/{ride}', [\App\Http\Controllers\Passenger\PassengerRideController::class, 'show'])->name('passenger-rides.show');
        Route::post('passenger-rides/{ride}/assign', [\App\Http\Controllers\Passenger\PassengerRideController::class, 'assign'])->name('passenger-rides.assign');
        Route::post('passenger-rides/{ride}/start', [\App\Http\Controllers\Passenger\PassengerRideController::class, 'start'])->name('passenger-rides.start');
        Route::post('passenger-rides/{ride}/transition', [\App\Http\Controllers\Passenger\PassengerRideController::class, 'transition'])->name('passenger-rides.transition');
        Route::post('passenger-rides/{ride}/complete', [\App\Http\Controllers\Passenger\PassengerRideController::class, 'complete'])->name('passenger-rides.complete');
        Route::post('passenger-rides/{ride}/close', [\App\Http\Controllers\Passenger\PassengerRideController::class, 'close'])->name('passenger-rides.close');
        Route::post('passenger-rides/{ride}/return', [\App\Http\Controllers\Passenger\PassengerRideController::class, 'recordReturn'])->name('passenger-rides.return');

        Route::get('passenger-masterdata', [\App\Http\Controllers\Passenger\PassengerMasterDataController::class, 'index'])->name('passenger-masterdata.index');
        Route::get('passenger-masterdata/tariffs/create', [\App\Http\Controllers\Passenger\PassengerMasterDataController::class, 'createTariff'])->name('passenger-masterdata.tariffs.create');
        Route::post('passenger-masterdata/tariffs', [\App\Http\Controllers\Passenger\PassengerMasterDataController::class, 'storeTariff'])->name('passenger-masterdata.tariffs.store');
        Route::get('passenger-masterdata/tariffs/{tariff}/edit', [\App\Http\Controllers\Passenger\PassengerMasterDataController::class, 'editTariff'])->name('passenger-masterdata.tariffs.edit');
        Route::put('passenger-masterdata/tariffs/{tariff}', [\App\Http\Controllers\Passenger\PassengerMasterDataController::class, 'updateTariff'])->name('passenger-masterdata.tariffs.update');
        Route::post('passenger-masterdata/tariffs/{tariff}/rules', [\App\Http\Controllers\Passenger\PassengerMasterDataController::class, 'storeTariffRule'])->name('passenger-masterdata.tariffs.rules.store');
        Route::delete('passenger-masterdata/tariffs/{tariff}/rules/{rule}', [\App\Http\Controllers\Passenger\PassengerMasterDataController::class, 'destroyTariffRule'])->name('passenger-masterdata.tariffs.rules.destroy');
        Route::get('passenger-masterdata/concessions/create', [\App\Http\Controllers\Passenger\PassengerMasterDataController::class, 'createConcession'])->name('passenger-masterdata.concessions.create');
        Route::post('passenger-masterdata/concessions', [\App\Http\Controllers\Passenger\PassengerMasterDataController::class, 'storeConcession'])->name('passenger-masterdata.concessions.store');
        Route::get('passenger-masterdata/concessions/{concession}/edit', [\App\Http\Controllers\Passenger\PassengerMasterDataController::class, 'editConcession'])->name('passenger-masterdata.concessions.edit');
        Route::put('passenger-masterdata/concessions/{concession}', [\App\Http\Controllers\Passenger\PassengerMasterDataController::class, 'updateConcession'])->name('passenger-masterdata.concessions.update');
        Route::get('passenger-masterdata/vehicle-profiles/create', [\App\Http\Controllers\Passenger\PassengerMasterDataController::class, 'createVehicleProfile'])->name('passenger-masterdata.vehicle-profiles.create');
        Route::post('passenger-masterdata/vehicle-profiles', [\App\Http\Controllers\Passenger\PassengerMasterDataController::class, 'storeVehicleProfile'])->name('passenger-masterdata.vehicle-profiles.store');
        Route::get('passenger-masterdata/vehicle-profiles/{profile}/edit', [\App\Http\Controllers\Passenger\PassengerMasterDataController::class, 'editVehicleProfile'])->name('passenger-masterdata.vehicle-profiles.edit');
        Route::put('passenger-masterdata/vehicle-profiles/{profile}', [\App\Http\Controllers\Passenger\PassengerMasterDataController::class, 'updateVehicleProfile'])->name('passenger-masterdata.vehicle-profiles.update');

        Route::get('passenger-settlements', [\App\Http\Controllers\Passenger\PassengerSettlementController::class, 'index'])->name('passenger-settlements.index');
        Route::get('passenger-settlements/create', [\App\Http\Controllers\Passenger\PassengerSettlementController::class, 'create'])->name('passenger-settlements.create');
        Route::post('passenger-settlements', [\App\Http\Controllers\Passenger\PassengerSettlementController::class, 'store'])->name('passenger-settlements.store');
        Route::get('passenger-settlements/{settlement}/edit', [\App\Http\Controllers\Passenger\PassengerSettlementController::class, 'edit'])->name('passenger-settlements.edit');
        Route::put('passenger-settlements/{settlement}', [\App\Http\Controllers\Passenger\PassengerSettlementController::class, 'update'])->name('passenger-settlements.update');
        Route::post('passenger-settlements/{settlement}/close', [\App\Http\Controllers\Passenger\PassengerSettlementController::class, 'close'])->name('passenger-settlements.close');
        Route::post('passenger-settlements/{settlement}/cash-entry', [\App\Http\Controllers\Passenger\PassengerSettlementController::class, 'postCashEntry'])->name('passenger-settlements.cash-entry');

        // ── Druckaufträge (MVP-459, Branchenprofil druck-kopiershop):
        // Fachakte am Fertigungsauftrag mit Dateicheck/Preflight, Freigabe
        // (Hash-Bindung), Maschinen-Gate, QK und Ausgabe. ──
        Route::get('print-orders', [\App\Http\Controllers\Print\PrintOrderController::class, 'index'])->name('print-orders.index');
        Route::get('print-orders/create', [\App\Http\Controllers\Print\PrintOrderController::class, 'create'])->name('print-orders.create');
        Route::post('print-orders', [\App\Http\Controllers\Print\PrintOrderController::class, 'store'])->name('print-orders.store');
        Route::get('print-orders/{order}', [\App\Http\Controllers\Print\PrintOrderController::class, 'show'])->name('print-orders.show');
        Route::post('print-orders/{order}/file', [\App\Http\Controllers\Print\PrintOrderController::class, 'uploadFile'])->name('print-orders.file');
        Route::post('print-orders/{order}/preflight/run', [\App\Http\Controllers\Print\PrintOrderController::class, 'runPreflight'])->name('print-orders.preflight.run');
        Route::post('print-orders/{order}/preflight/manual', [\App\Http\Controllers\Print\PrintOrderController::class, 'recordManualPreflight'])->name('print-orders.preflight.manual');
        Route::post('print-orders/{order}/preflight/override', [\App\Http\Controllers\Print\PrintOrderController::class, 'overridePreflight'])->name('print-orders.preflight.override');
        Route::post('print-orders/{order}/approve', [\App\Http\Controllers\Print\PrintOrderController::class, 'approve'])->name('print-orders.approve');
        Route::post('print-orders/{order}/production/start', [\App\Http\Controllers\Print\PrintOrderController::class, 'startProduction'])->name('print-orders.production.start');
        Route::post('print-orders/{order}/production/resume', [\App\Http\Controllers\Print\PrintOrderController::class, 'resumeProduction'])->name('print-orders.production.resume');
        Route::post('print-orders/{order}/quality-check', [\App\Http\Controllers\Print\PrintOrderController::class, 'qualityCheck'])->name('print-orders.quality-check');
        Route::post('print-orders/{order}/issue', [\App\Http\Controllers\Print\PrintOrderController::class, 'issue'])->name('print-orders.issue');
        Route::post('print-orders/{order}/cancel', [\App\Http\Controllers\Print\PrintOrderController::class, 'cancel'])->name('print-orders.cancel');
        Route::post('print-orders/{order}/claim', [\App\Http\Controllers\Print\PrintOrderController::class, 'openClaim'])->name('print-orders.claim');
        // Kundeneingang (MVP-1076): Produktionsdatei aus dem Eingang festlegen, Kundenfreigabe anfordern.
        Route::post('print-orders/{order}/intake-file/{attachment}', [\App\Http\Controllers\Print\PrintIntakeController::class, 'bindIntakeFile'])->name('print-orders.intake-file');
        Route::post('print-orders/{order}/customer-approval', [\App\Http\Controllers\Print\PrintIntakeController::class, 'requestCustomerApproval'])->name('print-orders.customer-approval');
        Route::get('procedure-runs/{run}/print', [\App\Http\Controllers\Procedure\ProcedureRunController::class, 'print'])->name('procedure-runs.print');
        Route::post('diary/{diary}/procedures/{template}/start', [\App\Http\Controllers\Procedure\ProcedureRunController::class, 'start'])->name('procedure-runs.start');
        // Start am Asset (MVP-1571), angeboten über das Cockpit-Panel der Asset-Akte.
        Route::post('assets/{asset}/procedures/{template}/start', [\App\Http\Controllers\Procedure\ProcedureRunController::class, 'startOnAsset'])->name('procedure-runs.start-asset');
        // Mobile Ausführung eines Prozedurlaufs (MVP-063): Schritt-für-Schritt,
        // bedingte Schritte, Warteschritte (MVP-064), Vier-Augen und Medien.
        Route::get('procedure-runs/{run}', [\App\Http\Controllers\Procedure\ProcedureRunController::class, 'show'])->name('procedure-runs.show');
        Route::post('procedure-runs/{run}/steps/{stepRun}/execute', [\App\Http\Controllers\Procedure\ProcedureRunController::class, 'executeStep'])->name('procedure-runs.steps.execute');
        Route::post('procedure-runs/{run}/steps/{stepRun}/wait/begin', [\App\Http\Controllers\Procedure\ProcedureRunController::class, 'beginWait'])->name('procedure-runs.steps.wait.begin');
        Route::post('procedure-runs/{run}/steps/{stepRun}/wait/continue', [\App\Http\Controllers\Procedure\ProcedureRunController::class, 'continueWait'])->name('procedure-runs.steps.wait.continue');
        Route::post('procedure-runs/{run}/steps/{stepRun}/abweichung', [\App\Http\Controllers\Procedure\ProcedureRunController::class, 'recordDeviation'])->name('procedure-runs.steps.deviation');
        // Backup-Nachweis am Schritt (MVP-1566) und Risikoakzeptanz einer kritischen Abweichung (MVP-1567).
        Route::get('procedure-runs/{run}/steps/{stepRun}/backup', [\App\Http\Controllers\Procedure\ProcedureBackupController::class, 'form'])->name('procedure-runs.steps.backup.form');
        Route::post('procedure-runs/{run}/steps/{stepRun}/backup', [\App\Http\Controllers\Procedure\ProcedureBackupController::class, 'store'])->name('procedure-runs.steps.backup.store');
        Route::post('procedure-runs/{run}/steps/{stepRun}/backup/verify', [\App\Http\Controllers\Procedure\ProcedureBackupController::class, 'verify'])->name('procedure-runs.steps.backup.verify');
        Route::post('procedure-runs/{run}/steps/{stepRun}/backup/reject', [\App\Http\Controllers\Procedure\ProcedureBackupController::class, 'reject'])->name('procedure-runs.steps.backup.reject');
        Route::post('procedure-runs/{run}/steps/{stepRun}/abweichung/risiko', [\App\Http\Controllers\Procedure\ProcedureRunController::class, 'acceptDeviationRisk'])->name('procedure-runs.steps.deviation.accept-risk');
        Route::post('procedure-runs/{run}/steps/{stepRun}/second-person', [\App\Http\Controllers\Procedure\ProcedureRunController::class, 'signSecondPerson'])->name('procedure-runs.steps.second-person');
        Route::post('procedure-runs/{run}/steps/{stepRun}/second-person/request', [\App\Http\Controllers\Procedure\ProcedureRunController::class, 'requestSecondPerson'])->name('procedure-runs.steps.second-person.request');
        Route::post('procedure-runs/{run}/steps/{stepRun}/second-person/revoke', [\App\Http\Controllers\Procedure\ProcedureRunController::class, 'revokeSecondPerson'])->name('procedure-runs.steps.second-person.revoke');
        Route::post('procedure-runs/{run}/complete', [\App\Http\Controllers\Procedure\ProcedureRunController::class, 'complete'])->name('procedure-runs.complete');
        Route::post('procedure-runs/{run}/abort', [\App\Http\Controllers\Procedure\ProcedureRunController::class, 'abort'])->name('procedure-runs.abort');

        Route::get('form-submissions', [\App\Http\Controllers\Form\FormSubmissionController::class, 'index'])->name('form-submissions.index');
        Route::get('form-submissions/create', [\App\Http\Controllers\Form\FormSubmissionController::class, 'create'])->name('form-submissions.create');
        Route::post('form-submissions', [\App\Http\Controllers\Form\FormSubmissionController::class, 'store'])->name('form-submissions.store');
        // Lange Formulare (Feature 203, MVP-1650): Entwurf anlegen, fortsetzen, verwerfen.
        Route::post('form-submissions/drafts', [\App\Http\Controllers\Form\FormSubmissionController::class, 'storeDraft'])->name('form-submissions.drafts.store');
        Route::get('form-submissions/{submission}/edit', [\App\Http\Controllers\Form\FormSubmissionController::class, 'edit'])->name('form-submissions.edit');
        Route::delete('form-submissions/{submission}', [\App\Http\Controllers\Form\FormSubmissionController::class, 'destroy'])->name('form-submissions.destroy');
        Route::get('form-submissions/{submission}/pdf', [\App\Http\Controllers\Form\FormSubmissionController::class, 'pdf'])->name('form-submissions.pdf'); // Feature 032 Rang 31
        Route::get('form-submissions/{submission}', [\App\Http\Controllers\Form\FormSubmissionController::class, 'show'])->name('form-submissions.show');
        // Speichern je Feld für jeden Träger von AutosavesFieldDocument (Feature 203, MVP-1650).
        // Großzügig gedrosselt (je angemeldeter Person): jede Feldänderung ist ein Aufruf.
        Route::patch('field-documents/{type}/{document}/fields/{field}', \App\Http\Controllers\Fields\FieldAutosaveController::class)
            ->where(['type' => '[a-z][a-z0-9_]*', 'document' => '[A-Za-z0-9]+', 'field' => '[A-Za-z0-9_]+'])
            ->middleware('throttle:120,1')
            ->name('field-documents.autosave');

        // ── Protokolle (MVP-020) ───────────────────────────────────────────
        // Detailseite (Rang 28): Trägerseite für Panels (externe Beteiligte, Wetter, Verlauf).
        Route::get('protocols/create', [ProtocolController::class, 'create'])->name('protocols.create');
        Route::get('protocols/{protocol}', [ProtocolController::class, 'show'])->name('protocols.show');
        Route::get('protocols/{protocol}/items/create', [ProtocolController::class, 'itemForm'])->name('protocols.items.create');
        // Punkte umsortieren (MVP-1573), nur im Entwurf.
        Route::get('protocols/{protocol}/items/order', [ProtocolController::class, 'reorderForm'])->name('protocols.items.order-form');
        Route::get('protocol-items/{item}/fill', [ProtocolController::class, 'fillForm'])->name('protocols.items.fill-form');
        Route::get('protocols/{protocol}/transitions/{action}', [ProtocolController::class, 'transitionForm'])
            ->whereIn('action', ['sign', 'returnToDraft', 'supersede'])
            ->name('protocols.transition-form');
        Route::get('protocols/{protocol}/signature-tokens/create', [ProtocolController::class, 'signatureTokenForm'])->name('protocols.signature-tokens.create');
        // Protokollvorlagen (MVP-901)
        Route::get('protocol-templates', [\App\Http\Controllers\Protocol\ProtocolTemplateController::class, 'index'])->name('protocol-templates.index');
        Route::get('protocol-templates/{template}/edit', [\App\Http\Controllers\Protocol\ProtocolTemplateController::class, 'edit'])->name('protocol-templates.edit');
        Route::put('protocol-templates/{template}', [\App\Http\Controllers\Protocol\ProtocolTemplateController::class, 'update'])->name('protocol-templates.update');
        Route::delete('protocol-templates/{template}', [\App\Http\Controllers\Protocol\ProtocolTemplateController::class, 'destroy'])->name('protocol-templates.destroy');
        // Fortschritt zur LV-Position vom Protokoll aus melden (MVP-1582).
        Route::get('protocols/{protocol}/lv-fortschritt', [\App\Http\Controllers\Protocol\ProtocolBoqProgressController::class, 'create'])->name('protocols.boq-progress.create');
        Route::post('protocols/{protocol}/lv-fortschritt', [\App\Http\Controllers\Protocol\ProtocolBoqProgressController::class, 'store'])->name('protocols.boq-progress.store');
        Route::get('protocols/{protocol}/as-template', [\App\Http\Controllers\Protocol\ProtocolTemplateController::class, 'fromProtocolForm'])->name('protocols.as-template.form');
        Route::post('protocols/{protocol}/as-template', [\App\Http\Controllers\Protocol\ProtocolTemplateController::class, 'fromProtocol'])->name('protocols.as-template');
        Route::post('protocols', [ProtocolController::class, 'store'])->name('protocols.store');
        Route::get('protocols/{protocol}/edit', [ProtocolController::class, 'edit'])->name('protocols.edit');
        Route::put('protocols/{protocol}', [ProtocolController::class, 'update'])->name('protocols.update');
        Route::delete('protocols/{protocol}', [ProtocolController::class, 'destroy'])->name('protocols.destroy');
        Route::post('protocols/{protocol}/transitions/{action}', [ProtocolController::class, 'transition'])
            ->whereIn('action', ['requestReview', 'returnToDraft', 'sign', 'archive', 'supersede'])
            ->name('protocols.transition');
        Route::post('protocols/{protocol}/items', [ProtocolController::class, 'addItem'])->name('protocols.items.store');
        Route::put('protocols/{protocol}/items/order', [ProtocolController::class, 'reorderItems'])->name('protocols.items.order');
        Route::put('protocol-items/{item}', [ProtocolController::class, 'fillItem'])->name('protocols.items.fill');
        Route::delete('protocol-items/{item}', [ProtocolController::class, 'destroyItem'])->name('protocols.items.destroy');
        Route::post('protocol-items/{item}/photos', [ProtocolController::class, 'uploadPhoto'])->name('protocols.items.photos.store');
        Route::delete('protocol-item-photos/{photo}', [ProtocolController::class, 'destroyPhoto'])->name('protocols.items.photos.destroy');
        // Vollaudit 2026-07 (H7): Caption-Pflege + Reihenfolge (Service auditiert).
        Route::patch('protocol-item-photos/{photo}/caption', [ProtocolController::class, 'updatePhotoCaption'])->name('protocols.items.photos.caption');
        Route::post('protocol-item-photos/{photo}/promote', [ProtocolController::class, 'promotePhoto'])->name('protocols.items.photos.promote');
        Route::post('protocols/{protocol}/signature-tokens', [ProtocolController::class, 'issueSignatureToken'])->name('protocols.signature-tokens.store');
        // Widerruf externer Signatur-Links (Feature 012 MVP; Vollaudit 2026-07, M6).
        Route::delete('protocols/{protocol}/signature-tokens/{token}', [ProtocolController::class, 'revokeSignatureToken'])->name('protocols.signature-tokens.destroy');
        Route::get('protocols/{protocol}/pdf', [ProtocolController::class, 'pdf'])->name('protocols.pdf');
        Route::post('protocols/{protocol}/weather', [ProtocolController::class, 'attachWeather'])->name('protocols.weather'); // Feature 062

        // ── Kunden-Rückfragen aus dem Portal (Feature 012) ─────────────────
        Route::get('customer-queries', [CustomerQueryController::class, 'index'])->name('customer-queries.index');
        Route::post('customer-queries/{customerQuery}/answer', [CustomerQueryController::class, 'answer'])->name('customer-queries.answer');
        Route::post('customer-queries/{customerQuery}/close', [CustomerQueryController::class, 'close'])->name('customer-queries.close');

        // ── Kundeneingänge aus dem Portal (Feature 162, MVP-1074–1077) ─────
        // Dialoge (GET …/form) laden per data-entry-modal-trigger.
        Route::controller(\App\Http\Controllers\Customer\CustomerIntakeController::class)->prefix('customer-intakes')->name('customer-intakes.')->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::get('{intake}', 'show')->name('show');
            Route::get('{intake}/files/{attachment}', 'download')->name('files.download');
            Route::get('{intake}/assign', 'assignForm')->name('assign.form');
            Route::post('{intake}/assign', 'assign')->name('assign');
            Route::get('{intake}/message', 'messageForm')->name('message.form');
            Route::post('{intake}/message', 'message')->name('message');
            Route::get('{intake}/reject', 'rejectForm')->name('reject.form');
            Route::post('{intake}/reject', 'reject')->name('reject');
            Route::get('{intake}/quote', 'quoteForm')->name('quote.form');
            Route::post('{intake}/quote', 'linkQuote')->name('quote.link');
            Route::post('{intake}/quote/create', 'createQuote')->name('quote.create');
            Route::post('{intake}/quote/announce', 'announceQuote')->name('quote.announce');
            Route::delete('{intake}/quote', 'unlinkQuote')->name('quote.unlink');
            Route::get('{intake}/handover', 'handoverForm')->name('handover.form');
            Route::post('{intake}/handover', 'handover')->name('handover');
            Route::post('{intake}/upload-channel', 'uploadChannel')->name('upload-channel');
            Route::post('{intake}/upload-link/sync', 'syncUploadLink')->name('upload-link.sync');
            Route::delete('{intake}/upload-link', 'revokeUploadLink')->name('upload-link.revoke');
        });
        // Phase 206: Kundenhinweise (Feature 213, MVP-2054/2055) — Partei über `party_type` (Alias) und `party` (Sqid);
        // Dialoge laden per data-entry-modal-trigger, der Tagesdialog öffnet sich über den Autoopen-Marker der Partei.
        Route::controller(\App\Http\Controllers\Customer\PartyNoticeController::class)->prefix('party-notices')->name('party-notices.')->group(function (): void {
            Route::get('create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('briefing', 'briefing')->name('briefing');
            Route::get('expired', 'expired')->name('expired');
            Route::post('acknowledge', 'acknowledge')->name('acknowledge');
            Route::get('{partyNotice}/edit', 'edit')->name('edit');
            Route::put('{partyNotice}', 'update')->name('update');
            Route::delete('{partyNotice}', 'destroy')->name('destroy');
        });
        // Phase 206: Änderungsmeldungen aus dem Portal (Feature 218, MVP-2071) — Prüfseite mit Dialogen,
        // entscheiden nur mit `portal.changes.decide`; die Bankverbindung braucht eine zweite Person.
        Route::controller(\App\Http\Controllers\Customer\PortalChangeRequestController::class)->prefix('customer-change-requests')->name('customer-change-requests.')->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::get('{changeRequest}', 'show')->name('show');
            Route::post('{changeRequest}/decide', 'decide')->middleware('throttle:30,1')->name('decide');
            Route::post('{changeRequest}/verify-phone', 'verifyPhone')->middleware('throttle:30,1')->name('verify-phone');
        });

        // ── Verpflegungsmehraufwand (Per-Diem) ─────────────────────────────
        Route::get('per-diem-trips', [PerDiemTripController::class, 'index'])->name('per-diem-trips.index');
        Route::get('per-diem-trips/create', [PerDiemTripController::class, 'create'])->name('per-diem-trips.create');
        Route::post('per-diem-trips', [PerDiemTripController::class, 'store'])->name('per-diem-trips.store');
        Route::get('per-diem-trips/{perDiemTrip}', [PerDiemTripController::class, 'show'])->name('per-diem-trips.show');
        Route::get('per-diem-trips/{perDiemTrip}/pdf', [PerDiemTripController::class, 'pdf'])->name('per-diem-trips.pdf');
        Route::get('per-diem-trips/{perDiemTrip}/edit', [PerDiemTripController::class, 'edit'])->name('per-diem-trips.edit');
        Route::put('per-diem-trips/{perDiemTrip}', [PerDiemTripController::class, 'update'])->name('per-diem-trips.update');
        Route::delete('per-diem-trips/{perDiemTrip}', [PerDiemTripController::class, 'destroy'])->name('per-diem-trips.destroy');
        Route::put('per-diem-trips/{perDiemTrip}/days/{day}', [PerDiemTripController::class, 'updateDay'])->name('per-diem-trips.days.update');
        Route::post('per-diem-trips/{perDiemTrip}/convert', [PerDiemTripController::class, 'convert'])->name('per-diem-trips.convert');
        Route::post('per-diem-trips/{perDiemTrip}/cancel', [PerDiemTripController::class, 'cancel'])->name('per-diem-trips.cancel');

        // ── Spesen-Genehmigung (Inbox) ─────────────────────────────────────
        Route::get('expense-approvals', [ExpenseApprovalController::class, 'inbox'])->name('expense-approvals.inbox');
        Route::post('expense-approvals/{expense}/approve', [ExpenseApprovalController::class, 'approve'])->name('expense-approvals.approve');
        Route::get('expense-approvals/{expense}/reject', [ExpenseApprovalController::class, 'rejectForm'])->name('expense-approvals.reject-form');
        Route::post('expense-approvals/{expense}/reject', [ExpenseApprovalController::class, 'reject'])->name('expense-approvals.reject');
        Route::get('expense-approvals/{expense}/reimburse', [ExpenseApprovalController::class, 'reimburseForm'])->name('expense-approvals.reimburse-form');
        Route::post('expense-approvals/{expense}/reimburse', [ExpenseApprovalController::class, 'markReimbursed'])->name('expense-approvals.reimburse');
        Route::post('expense-approvals/bulk-approve', [ExpenseApprovalController::class, 'bulkApprove'])->name('expense-approvals.bulk-approve');
        Route::post('expense-approvals/bulk-reject', [ExpenseApprovalController::class, 'bulkReject'])->name('expense-approvals.bulk-reject');

        // ── Touren ─────────────────────────────────────────────────────────
        Route::get('tours', [TourController::class, 'index'])->name('tours.index');
        Route::get('tours/create', [TourController::class, 'create'])->name('tours.create');
        Route::get('tours/map', [TourController::class, 'map'])->name('tours.map');
        Route::post('tours', [TourController::class, 'store'])->name('tours.store');
        Route::get('tours/{tour}', [TourController::class, 'show'])->name('tours.show');
        Route::get('tours/{tour}/edit', [TourController::class, 'edit'])->name('tours.edit');
        Route::put('tours/{tour}', [TourController::class, 'update'])->name('tours.update');
        Route::delete('tours/{tour}', [TourController::class, 'destroy'])->name('tours.destroy');
        Route::post('tours/{tour}/start', [TourController::class, 'start'])->name('tours.start');
        Route::post('tours/{tour}/complete', [TourController::class, 'complete'])->name('tours.complete');
        Route::post('tours/{tour}/proposals', [\App\Http\Controllers\Schedule\TourProposalController::class, 'store'])->name('tours.proposals.store'); // MVP-1176
        Route::get('tour-proposals/{proposal}', [\App\Http\Controllers\Schedule\TourProposalController::class, 'show'])->name('tour-proposals.show');
        Route::post('tour-proposals/{proposal}/adopt', [\App\Http\Controllers\Schedule\TourProposalController::class, 'adopt'])->name('tour-proposals.adopt');
        Route::get('tour-proposals/{proposal}/reject', [\App\Http\Controllers\Schedule\TourProposalController::class, 'rejectForm'])->name('tour-proposals.reject-form');
        Route::post('tour-proposals/{proposal}/reject', [\App\Http\Controllers\Schedule\TourProposalController::class, 'reject'])->name('tour-proposals.reject');
        Route::get('tours/{tour}/fahrer', [\App\Http\Controllers\Schedule\TourDriverController::class, 'show'])->name('tours.driver'); // MVP-1183
        Route::post('tours/{tour}/stops/{stop}/arrive', [\App\Http\Controllers\Schedule\TourDriverController::class, 'arrive'])->name('tours.stops.arrive');
        Route::post('tours/{tour}/stops/{stop}/depart', [\App\Http\Controllers\Schedule\TourDriverController::class, 'depart'])->name('tours.stops.depart');
        Route::get('tours/{tour}/materialize', [TourController::class, 'materializeForm'])->name('tours.materialize.form');
        Route::post('tours/{tour}/materialize', [TourController::class, 'materialize'])->name('tours.materialize');

        // ── Fuhrpark ───────────────────────────────────────────────────────
        // Zutritts- und Transpondermedien (Feature 092, Stufe 1, MVP-657–659):
        // verwalteter Bestand mit Verbleib - keine Live-Anlagensteuerung.
        Route::get('zutrittsmedien', [\App\Http\Controllers\Access\AccessMediumController::class, 'index'])->name('access-media.index');
        Route::get('zutrittsmedien/neu', [\App\Http\Controllers\Access\AccessMediumController::class, 'create'])->name('access-media.create');
        Route::post('zutrittsmedien', [\App\Http\Controllers\Access\AccessMediumController::class, 'store'])->name('access-media.store');
        Route::get('zutrittsmedien/{accessMedium}', [\App\Http\Controllers\Access\AccessMediumController::class, 'show'])->name('access-media.show');
        Route::post('zutrittsmedien/{accessMedium}/ausgabe', [\App\Http\Controllers\Access\AccessMediumController::class, 'issue'])->name('access-media.issue');
        Route::post('zutrittsmedien/{accessMedium}/rueckgabe', [\App\Http\Controllers\Access\AccessMediumController::class, 'takeBack'])->name('access-media.take-back');
        Route::post('zutrittsmedien/{accessMedium}/verlust', [\App\Http\Controllers\Access\AccessMediumController::class, 'reportLost'])->name('access-media.report-lost');
        Route::post('zutrittsmedien/{accessMedium}/gesperrt', [\App\Http\Controllers\Access\AccessMediumController::class, 'confirmBlocked'])->name('access-media.confirm-blocked');
        Route::post('zutrittsmedien/{accessMedium}/ausmustern', [\App\Http\Controllers\Access\AccessMediumController::class, 'retire'])->name('access-media.retire');

        Route::get('assets', [AssetController::class, 'index'])->name('assets.index');
        Route::get('assets/create', [AssetController::class, 'create'])->name('assets.create');
        Route::get('assets/merge/compare', [\App\Http\Controllers\Asset\AssetMergeController::class, 'compare'])->name('assets.merge.compare');
        Route::post('assets/merge', [\App\Http\Controllers\Asset\AssetMergeController::class, 'merge'])->name('assets.merge');
        Route::post('assets', [AssetController::class, 'store'])->name('assets.store');
        Route::get('assets/{asset}/edit', [AssetController::class, 'edit'])->name('assets.edit');
        Route::put('assets/{asset}', [AssetController::class, 'update'])->name('assets.update');
        Route::post('assets/{asset}/unblock', [AssetController::class, 'unblock'])->name('assets.unblock');
        Route::get('assets/{asset}/decommission', [\App\Http\Controllers\Asset\AssetLifecycleController::class, 'decommissionForm'])->name('assets.decommission.form');
        Route::post('assets/{asset}/decommission', [\App\Http\Controllers\Asset\AssetLifecycleController::class, 'decommission'])->name('assets.decommission');
        Route::get('assets/{asset}/recommission', [\App\Http\Controllers\Asset\AssetLifecycleController::class, 'recommissionForm'])->name('assets.recommission.form');
        Route::post('assets/{asset}/recommission', [\App\Http\Controllers\Asset\AssetLifecycleController::class, 'recommission'])->name('assets.recommission');
        Route::get('assets/{asset}/ownership', [\App\Http\Controllers\Asset\AssetLifecycleController::class, 'ownershipForm'])->name('assets.ownership.form');
        Route::post('assets/{asset}/ownership', [\App\Http\Controllers\Asset\AssetLifecycleController::class, 'transferOwnership'])->name('assets.ownership');
        Route::get('assets/{asset}/dossier', \App\Http\Controllers\Asset\AssetDossierController::class)->name('assets.dossier');
        Route::get('assets/{asset}/label', \App\Http\Controllers\Asset\AssetLabelController::class)->name('assets.label');
        Route::get('assets/{asset}', [AssetController::class, 'show'])->name('assets.show');

        Route::get('assets/{asset}/maintenance-plans/create', [MaintenancePlanController::class, 'create'])->name('assets.maintenance-plans.create');
        Route::post('assets/{asset}/maintenance-plans', [MaintenancePlanController::class, 'store'])->name('assets.maintenance-plans.store');
        Route::get('assets/{asset}/maintenance-plans/{plan}/edit', [MaintenancePlanController::class, 'edit'])->name('assets.maintenance-plans.edit');
        Route::put('assets/{asset}/maintenance-plans/{plan}', [MaintenancePlanController::class, 'update'])->name('assets.maintenance-plans.update');
        Route::post('assets/{asset}/maintenance-plans/{plan}/complete', [MaintenancePlanController::class, 'complete'])->name('assets.maintenance-plans.complete');
        Route::post('assets/{asset}/maintenance-plans/{plan}/toggle', [MaintenancePlanController::class, 'toggle'])->name('assets.maintenance-plans.toggle');
        Route::delete('assets/{asset}/maintenance-plans/{plan}', [MaintenancePlanController::class, 'destroy'])->name('assets.maintenance-plans.destroy');

        Route::get('assets/{asset}/software-installations/create', [SoftwareInstallationController::class, 'create'])->name('assets.software-installations.create');
        Route::post('assets/{asset}/software-installations', [SoftwareInstallationController::class, 'store'])->name('assets.software-installations.store');
        Route::put('assets/{asset}/software-installations/{installation}', [SoftwareInstallationController::class, 'update'])->name('assets.software-installations.update');
        Route::delete('assets/{asset}/software-installations/{installation}', [SoftwareInstallationController::class, 'destroy'])->name('assets.software-installations.destroy');

        // ── Ausgabe/Rückgabe (Checkout) + Defekt/Sperre (Feature 009) ────────
        Route::get('assets/{asset}/checkout/create', [AssetCheckoutController::class, 'create'])->name('assets.checkout.create');
        Route::post('assets/{asset}/checkout', [AssetCheckoutController::class, 'store'])->name('assets.checkout.store');
        Route::get('assets/{asset}/checkout/{assignment}/return', [AssetCheckoutController::class, 'returnForm'])->name('assets.checkout.return-form');
        Route::post('assets/{asset}/checkout/{assignment}/return', [AssetCheckoutController::class, 'update'])->name('assets.checkout.return');

        Route::get('assets/{asset}/defects/create', [AssetDefectController::class, 'create'])->name('assets.defects.create');
        Route::post('assets/{asset}/defects', [AssetDefectController::class, 'store'])->name('assets.defects.store');
        Route::get('assets/{asset}/defects/{defect}/resolve', [AssetDefectController::class, 'resolveForm'])->name('assets.defects.resolve-form');
        Route::post('assets/{asset}/defects/{defect}/transition', [AssetDefectController::class, 'transition'])->name('assets.defects.transition');

        Route::get('software', [SoftwareController::class, 'index'])->name('software.index');
        Route::get('software/create', [SoftwareController::class, 'create'])->name('software.create');
        Route::post('software', [SoftwareController::class, 'store'])->name('software.store');
        Route::get('software/{software}/edit', [SoftwareController::class, 'edit'])->name('software.edit');
        Route::put('software/{software}', [SoftwareController::class, 'update'])->name('software.update');
        Route::delete('software/{software}', [SoftwareController::class, 'destroy'])->name('software.destroy');

        // Genehmigungs-Register (Veranstalter): behördliche Genehmigungen mit
        // Status/Frist/Nachweis. Gated über config/plans.php (permits.* = module.vertrieb).
        Route::get('permits', [\App\Http\Controllers\Asset\PermitController::class, 'index'])->name('permits.index');
        Route::get('permits/create', [\App\Http\Controllers\Asset\PermitController::class, 'create'])->name('permits.create');
        Route::post('permits', [\App\Http\Controllers\Asset\PermitController::class, 'store'])->name('permits.store');
        Route::get('permits/{permit}/edit', [\App\Http\Controllers\Asset\PermitController::class, 'edit'])->name('permits.edit');
        Route::put('permits/{permit}', [\App\Http\Controllers\Asset\PermitController::class, 'update'])->name('permits.update');
        Route::delete('permits/{permit}', [\App\Http\Controllers\Asset\PermitController::class, 'destroy'])->name('permits.destroy');

        Route::get('service-tickets', [ServiceTicketController::class, 'index'])->name('service-tickets.index');
        Route::get('service-tickets/create', [ServiceTicketController::class, 'create'])->name('service-tickets.create');
        Route::post('service-tickets', [ServiceTicketController::class, 'store'])->name('service-tickets.store');
        Route::get('service-tickets/{ticket}', [ServiceTicketController::class, 'show'])->name('service-tickets.show');
        Route::get('service-tickets/{ticket}/status', [ServiceTicketController::class, 'statusForm'])->name('service-tickets.status-form');
        Route::post('service-tickets/{ticket}/transition', [ServiceTicketController::class, 'transition'])->name('service-tickets.transition');
        Route::post('service-tickets/{ticket}/assign', [ServiceTicketController::class, 'assign'])->name('service-tickets.assign');
        // Vollaudit 2026-07 (M29): Incident-Klassifikation (Impact/Urgency → Priorität).
        Route::post('service-tickets/{ticket}/classify', [ServiceTicketController::class, 'classify'])->name('service-tickets.classify');
        Route::delete('service-tickets/{ticket}', [ServiceTicketController::class, 'destroy'])->name('service-tickets.destroy');
        // Konversation (Feature 065, MVP-152): Antwort vs. Notiz — getrennte
        // Aktionen/Rechte (Typfrage, keine Flagfrage).
        Route::post('service-tickets/{ticket}/reply', [\App\Http\Controllers\Helpdesk\TicketConversationController::class, 'reply'])->name('helpdesk.tickets.reply');
        Route::post('service-tickets/{ticket}/note', [\App\Http\Controllers\Helpdesk\TicketConversationController::class, 'note'])->name('helpdesk.tickets.note');
        // Ticket-Detail-Widgets (Feature 065, MVP-160): Beobachter,
        // Verknüpfungen, Major Incident — module.helpdesk.
        Route::post('service-tickets/{ticket}/watchers', [\App\Http\Controllers\Helpdesk\TicketWatcherController::class, 'store'])->name('helpdesk.tickets.watchers.store');
        Route::delete('service-tickets/{ticket}/watchers/{user}', [\App\Http\Controllers\Helpdesk\TicketWatcherController::class, 'destroy'])->name('helpdesk.tickets.watchers.destroy');
        Route::get('service-tickets/{ticket}/links/create', [\App\Http\Controllers\Helpdesk\TicketLinkController::class, 'create'])->name('helpdesk.tickets.links.create');
        Route::post('service-tickets/{ticket}/links', [\App\Http\Controllers\Helpdesk\TicketLinkController::class, 'store'])->name('helpdesk.tickets.links.store');
        Route::post('service-tickets/{ticket}/major', [\App\Http\Controllers\Helpdesk\TicketMajorIncidentController::class, 'store'])->name('helpdesk.tickets.major.store');
        Route::delete('service-tickets/{ticket}/major', [\App\Http\Controllers\Helpdesk\TicketMajorIncidentController::class, 'destroy'])->name('helpdesk.tickets.major.destroy');
        // Queue-Board (Feature 065, MVP-160) — module.helpdesk.
        Route::get('helpdesk/board', [\App\Http\Controllers\Helpdesk\QueueBoardController::class, 'index'])->name('helpdesk.board.index');
        Route::post('helpdesk/board/bulk-assign', [\App\Http\Controllers\Helpdesk\QueueBoardController::class, 'bulkAssign'])->name('helpdesk.board.bulk-assign');
        Route::post('helpdesk/board/bulk-queue', [\App\Http\Controllers\Helpdesk\QueueBoardController::class, 'bulkMove'])->name('helpdesk.board.bulk-queue');
        // Queue-Verwaltung (Feature 065, MVP-150) — module.helpdesk.
        Route::get('helpdesk/queues', [\App\Http\Controllers\Helpdesk\ServiceQueueController::class, 'index'])->name('helpdesk.queues.index');
        Route::get('helpdesk/queues/create', [\App\Http\Controllers\Helpdesk\ServiceQueueController::class, 'create'])->name('helpdesk.queues.create');
        Route::get('helpdesk/queues/{queue}/edit', [\App\Http\Controllers\Helpdesk\ServiceQueueController::class, 'edit'])->name('helpdesk.queues.edit');
        Route::post('helpdesk/queues', [\App\Http\Controllers\Helpdesk\ServiceQueueController::class, 'store'])->name('helpdesk.queues.store');
        Route::patch('helpdesk/queues/{queue}', [\App\Http\Controllers\Helpdesk\ServiceQueueController::class, 'update'])->name('helpdesk.queues.update');
        Route::delete('helpdesk/queues/{queue}', [\App\Http\Controllers\Helpdesk\ServiceQueueController::class, 'destroy'])->name('helpdesk.queues.destroy');
        // SLA-Verträge (read-only Detailseite, Feature 010): trägt Kontingente (44) + Pflichttermine (43).
        Route::get('sla-contracts', [\App\Http\Controllers\ServiceTicket\SlaContractController::class, 'index'])->name('sla-contracts.index');
        // SLA-CRUD (Feature 065, P3) — bestehendes Recht slaContract.manage.
        Route::post('sla-contracts', [\App\Http\Controllers\ServiceTicket\SlaContractController::class, 'store'])->name('sla-contracts.store');
        Route::get('sla-contracts/{slaContract}/edit', [\App\Http\Controllers\ServiceTicket\SlaContractController::class, 'edit'])->name('sla-contracts.edit');
        Route::patch('sla-contracts/{slaContract}', [\App\Http\Controllers\ServiceTicket\SlaContractController::class, 'update'])->name('sla-contracts.update');
        // Inklusivzeit-Kontingente mit Pauschale und Mehrstundensatz (Feature 010, MVP-1620).
        Route::get('sla-contracts/{slaContract}/kontingente/neu', [\App\Http\Controllers\ServiceTicket\SlaContractQuotaController::class, 'create'])->name('sla-contracts.quotas.create');
        Route::post('sla-contracts/{slaContract}/kontingente', [\App\Http\Controllers\ServiceTicket\SlaContractQuotaController::class, 'store'])->name('sla-contracts.quotas.store');
        Route::get('sla-contracts/{slaContract}/kontingente/{quota}/bearbeiten', [\App\Http\Controllers\ServiceTicket\SlaContractQuotaController::class, 'edit'])->name('sla-contracts.quotas.edit');
        Route::patch('sla-contracts/{slaContract}/kontingente/{quota}', [\App\Http\Controllers\ServiceTicket\SlaContractQuotaController::class, 'update'])->name('sla-contracts.quotas.update');
        Route::delete('sla-contracts/{slaContract}/kontingente/{quota}', [\App\Http\Controllers\ServiceTicket\SlaContractQuotaController::class, 'destroy'])->name('sla-contracts.quotas.destroy');
        // Helpdesk-Bericht (Feature 065, P9).
        Route::get('helpdesk/berichte', [\App\Http\Controllers\Helpdesk\HelpdeskReportController::class, 'index'])->name('helpdesk.reports.index');
        // Drilldown/Exporte (Feature 065, MVP-159) — Drilldown nur signiert.
        Route::get('helpdesk/berichte/drilldown', [\App\Http\Controllers\Helpdesk\HelpdeskReportExportController::class, 'drilldown'])->name('helpdesk.reports.drilldown');
        Route::get('helpdesk/berichte/export/{metric}.csv', [\App\Http\Controllers\Helpdesk\HelpdeskReportExportController::class, 'csv'])->name('helpdesk.reports.csv');
        Route::get('helpdesk/berichte/export/bericht.pdf', [\App\Http\Controllers\Helpdesk\HelpdeskReportExportController::class, 'pdf'])->name('helpdesk.reports.pdf');
        // Routing-Regeln (Feature 065, P3).
        Route::get('helpdesk/routing', [\App\Http\Controllers\Helpdesk\TicketRoutingController::class, 'index'])->name('helpdesk.routing.index');
        Route::post('helpdesk/routing', [\App\Http\Controllers\Helpdesk\TicketRoutingController::class, 'store'])->name('helpdesk.routing.store');
        Route::get('helpdesk/routing/{rule}/edit', [\App\Http\Controllers\Helpdesk\TicketRoutingController::class, 'edit'])->name('helpdesk.routing.edit');
        Route::patch('helpdesk/routing/{rule}', [\App\Http\Controllers\Helpdesk\TicketRoutingController::class, 'update'])->name('helpdesk.routing.update');
        Route::delete('helpdesk/routing/{rule}', [\App\Http\Controllers\Helpdesk\TicketRoutingController::class, 'destroy'])->name('helpdesk.routing.destroy');
        Route::post('helpdesk/routing/dry-run', [\App\Http\Controllers\Helpdesk\TicketRoutingController::class, 'dryRun'])->name('helpdesk.routing.dry-run');
        // Servicekatalog-Pflege (Feature 065, MVP-154) — servicedesk.* → module.service_desk!
        Route::get('servicedesk/catalog', [\App\Http\Controllers\Helpdesk\ServiceCatalogController::class, 'index'])->name('servicedesk.catalog.index');
        Route::get('servicedesk/servicelandkarte', [\App\Http\Controllers\Helpdesk\ServiceMapController::class, 'index'])->name('servicedesk.service-map.index');
        // Interne Katalogbestellung (MVP-1549): Recht service_catalog.request.
        Route::get('servicedesk/bestellen', [\App\Http\Controllers\Helpdesk\CatalogOrderController::class, 'index'])->name('servicedesk.order.index');
        Route::get('servicedesk/bestellen/auswahl', [\App\Http\Controllers\Helpdesk\CatalogOrderController::class, 'pick'])->name('servicedesk.order.pick');
        Route::get('servicedesk/bestellen/{item}', [\App\Http\Controllers\Helpdesk\CatalogOrderController::class, 'create'])->name('servicedesk.order.create');
        Route::post('servicedesk/bestellen/{item}', [\App\Http\Controllers\Helpdesk\CatalogOrderController::class, 'store'])->name('servicedesk.order.store');
        Route::get('servicedesk/catalog/services/create', [\App\Http\Controllers\Helpdesk\ServiceCatalogController::class, 'createService'])->name('servicedesk.catalog.services.create');
        Route::post('servicedesk/catalog/services', [\App\Http\Controllers\Helpdesk\ServiceCatalogController::class, 'storeService'])->name('servicedesk.catalog.services.store');
        Route::get('servicedesk/catalog/services/{service}/edit', [\App\Http\Controllers\Helpdesk\ServiceCatalogController::class, 'editService'])->name('servicedesk.catalog.services.edit');
        Route::patch('servicedesk/catalog/services/{service}', [\App\Http\Controllers\Helpdesk\ServiceCatalogController::class, 'updateService'])->name('servicedesk.catalog.services.update');
        Route::delete('servicedesk/catalog/services/{service}', [\App\Http\Controllers\Helpdesk\ServiceCatalogController::class, 'destroyService'])->name('servicedesk.catalog.services.destroy');
        Route::get('servicedesk/catalog/offerings/create', [\App\Http\Controllers\Helpdesk\ServiceCatalogController::class, 'createOffering'])->name('servicedesk.catalog.offerings.create');
        Route::post('servicedesk/catalog/offerings', [\App\Http\Controllers\Helpdesk\ServiceCatalogController::class, 'storeOffering'])->name('servicedesk.catalog.offerings.store');
        Route::get('servicedesk/catalog/offerings/{offering}/edit', [\App\Http\Controllers\Helpdesk\ServiceCatalogController::class, 'editOffering'])->name('servicedesk.catalog.offerings.edit');
        Route::patch('servicedesk/catalog/offerings/{offering}', [\App\Http\Controllers\Helpdesk\ServiceCatalogController::class, 'updateOffering'])->name('servicedesk.catalog.offerings.update');
        Route::delete('servicedesk/catalog/offerings/{offering}', [\App\Http\Controllers\Helpdesk\ServiceCatalogController::class, 'destroyOffering'])->name('servicedesk.catalog.offerings.destroy');
        Route::get('servicedesk/catalog/items/create', [\App\Http\Controllers\Helpdesk\ServiceCatalogController::class, 'createItem'])->name('servicedesk.catalog.items.create');
        Route::post('servicedesk/catalog/items', [\App\Http\Controllers\Helpdesk\ServiceCatalogController::class, 'storeItem'])->name('servicedesk.catalog.items.store');
        Route::get('servicedesk/catalog/items/{item}/edit', [\App\Http\Controllers\Helpdesk\ServiceCatalogController::class, 'editItem'])->name('servicedesk.catalog.items.edit');
        Route::patch('servicedesk/catalog/items/{item}', [\App\Http\Controllers\Helpdesk\ServiceCatalogController::class, 'updateItem'])->name('servicedesk.catalog.items.update');
        Route::delete('servicedesk/catalog/items/{item}', [\App\Http\Controllers\Helpdesk\ServiceCatalogController::class, 'destroyItem'])->name('servicedesk.catalog.items.destroy');
        // Genehmigungs-Eingang (Feature 065, MVP-154): Kernmodul „Freigaben“ seit 2026-10-21,
        // Gegenstände melden die Module über ApprovalInboxSubject (Requests, Changes, Verhandlungen).
        Route::get('genehmigungen', [\App\Http\Controllers\Approval\ApprovalInboxController::class, 'index'])->name('approvals.index');
        Route::get('genehmigungen/{approval}/entscheiden', [\App\Http\Controllers\Approval\ApprovalInboxController::class, 'decideForm'])->name('approvals.decide-form');
        Route::post('genehmigungen/{approval}/entscheiden', [\App\Http\Controllers\Approval\ApprovalInboxController::class, 'decide'])->name('approvals.decide');
        Route::redirect('servicedesk/approvals', '/genehmigungen');
        // Zentraler Arbeitsvorrat (Feature 179): bündelt die Quellen der Module, bearbeitet wird dort.
        Route::get('arbeitsvorrat', \App\Http\Controllers\WorkQueue\WorkQueueController::class)->name('work-queue.index');
        // Schwelle „ruhend“ der Organisation (Feature 179, MVP-1670).
        Route::get('arbeitsvorrat/einstellungen', [\App\Http\Controllers\WorkQueue\WorkQueueSettingsController::class, 'edit'])->name('work-queue.settings.edit');
        Route::post('arbeitsvorrat/einstellungen', [\App\Http\Controllers\WorkQueue\WorkQueueSettingsController::class, 'update'])->name('work-queue.settings.update');
        // Vertretung bei Abwesenheit (Feature 202, MVP-1647): Plattform, ohne eigenes Lizenzmodul.
        Route::get('vertretungen', [\App\Http\Controllers\Delegation\WorkDelegationController::class, 'index'])->name('delegations.index');
        Route::get('vertretungen/anlegen', [\App\Http\Controllers\Delegation\WorkDelegationController::class, 'create'])->name('delegations.create');
        Route::post('vertretungen', [\App\Http\Controllers\Delegation\WorkDelegationController::class, 'store'])->name('delegations.store');
        Route::patch('vertretungen/{workDelegation}/beenden', [\App\Http\Controllers\Delegation\WorkDelegationController::class, 'end'])->name('delegations.end');
        // Endgültige Übergabe ohne Austritt (MVP-1648): Bereiche eines aktiven Mitglieds an Nachfolgen.
        // Personenwahl als Einstieg auf der Seite „Vertretungen“ (auch ohne Zugang zur Mitgliederliste).
        Route::get('vertretungen/uebergabe', [\App\Http\Controllers\Delegation\WorkHandoverController::class, 'choose'])->name('delegations.handover.choose');
        Route::get('vertretungen/uebergabe/{member}', [\App\Http\Controllers\Delegation\WorkHandoverController::class, 'dialog'])->name('delegations.handover.dialog');
        Route::post('vertretungen/uebergabe/{member}', [\App\Http\Controllers\Delegation\WorkHandoverController::class, 'store'])->name('delegations.handover.store');
        // Phase 206: Fragen und Übergabe — Übergabezettel einer Vertretung (Seite, PDF, Notiz je Vorgang)
        // und „Während Sie weg waren“ für die zurückkehrende Person (Feature 202, MVP-2056).
        Route::get('vertretungen/{workDelegation}/uebergabezettel', [\App\Http\Controllers\Delegation\HandoverSheetController::class, 'show'])->name('delegations.sheet.show');
        Route::get('vertretungen/{workDelegation}/uebergabezettel.pdf', [\App\Http\Controllers\Delegation\HandoverSheetController::class, 'pdf'])->name('delegations.sheet.pdf');
        Route::get('vertretungen/{workDelegation}/uebergabezettel/notiz', [\App\Http\Controllers\Delegation\HandoverSheetController::class, 'noteDialog'])->name('delegations.sheet.note.edit');
        Route::put('vertretungen/{workDelegation}/uebergabezettel/notiz', [\App\Http\Controllers\Delegation\HandoverSheetController::class, 'saveNote'])->name('delegations.sheet.note.update');
        Route::get('vertretungen/{workDelegation}/rueckkehr', [\App\Http\Controllers\Delegation\ReturnSummaryController::class, 'show'])->name('delegations.return.show');
        Route::post('vertretungen/{workDelegation}/rueckkehr/ausblenden', [\App\Http\Controllers\Delegation\ReturnSummaryController::class, 'dismiss'])->name('delegations.return.dismiss');
        // Phase 206: Fragen und Übergabe — Frage an eine Person am Vorgang (Feature 179, MVP-2057).
        Route::get('fragen/neu', [\App\Http\Controllers\WorkQueue\WorkQuestionController::class, 'create'])->name('work-questions.create');
        Route::post('fragen', [\App\Http\Controllers\WorkQueue\WorkQuestionController::class, 'store'])->middleware('throttle:30,1')->name('work-questions.store');
        Route::get('fragen/{workQuestion}', [\App\Http\Controllers\WorkQueue\WorkQuestionController::class, 'show'])->name('work-questions.show');
        Route::post('fragen/{workQuestion}/antwort', [\App\Http\Controllers\WorkQueue\WorkQuestionController::class, 'answer'])->name('work-questions.answer');
        Route::get('fragen/{workQuestion}/weitergeben', [\App\Http\Controllers\WorkQueue\WorkQuestionController::class, 'forwardDialog'])->name('work-questions.forward.create');
        Route::post('fragen/{workQuestion}/weitergeben', [\App\Http\Controllers\WorkQueue\WorkQuestionController::class, 'forward'])->name('work-questions.forward.store');
        Route::post('fragen/{workQuestion}/spaeter', [\App\Http\Controllers\WorkQueue\WorkQuestionController::class, 'snooze'])->name('work-questions.snooze');
        Route::post('fragen/{workQuestion}/zurueckziehen', [\App\Http\Controllers\WorkQueue\WorkQuestionController::class, 'withdraw'])->name('work-questions.withdraw');
        // Wünsche an die App (Feature 206, MVP-1658/1659): Plattform, ohne eigenes Lizenzmodul.
        // Die Tagesgrenze (30 je Person) prüft der Dienst; die Drossel fängt nur Serienanfragen ab.
        Route::get('wuensche', [\App\Http\Controllers\Wishes\AppWishController::class, 'index'])->name('wishes.index');
        Route::get('wuensche/neu', [\App\Http\Controllers\Wishes\AppWishController::class, 'create'])->name('wishes.create');
        Route::post('wuensche', [\App\Http\Controllers\Wishes\AppWishController::class, 'store'])->middleware('throttle:20,1')->name('wishes.store');
        Route::get('wuensche/{appWish}/bearbeiten', [\App\Http\Controllers\Wishes\AppWishController::class, 'edit'])->name('wishes.edit');
        Route::put('wuensche/{appWish}', [\App\Http\Controllers\Wishes\AppWishController::class, 'update'])->name('wishes.update');
        Route::post('wuensche/{appWish}/stimme', [\App\Http\Controllers\Wishes\AppWishController::class, 'vote'])->name('wishes.vote');
        Route::delete('wuensche/{appWish}/stimme', [\App\Http\Controllers\Wishes\AppWishController::class, 'unvote'])->name('wishes.unvote');
        Route::get('wuensche/{appWish}/antwort', [\App\Http\Controllers\Wishes\AppWishController::class, 'answerDialog'])->name('wishes.answer.edit');
        Route::put('wuensche/{appWish}/antwort', [\App\Http\Controllers\Wishes\AppWishController::class, 'answer'])->name('wishes.answer.update');
        Route::get('wuensche/{appWish}/weitergeben', [\App\Http\Controllers\Wishes\AppWishController::class, 'forwardDialog'])->name('wishes.forward.create');
        Route::post('wuensche/{appWish}/weitergeben', [\App\Http\Controllers\Wishes\AppWishController::class, 'forward'])->name('wishes.forward.store');
        // Plattformsicht (MVP-1659) und Herstellerkanal (MVP-1677): nur Plattform-Betreiber (Controller).
        Route::get('admin/wuensche', [\App\Http\Controllers\Wishes\PlatformWishController::class, 'index'])->name('admin.wishes.index');
        Route::get('admin/wuensche/{wish}', [\App\Http\Controllers\Wishes\PlatformWishController::class, 'show'])->where('wish', '[A-Za-z0-9]+')->name('admin.wishes.show');
        Route::put('admin/wuensche/{wish}', [\App\Http\Controllers\Wishes\PlatformWishController::class, 'update'])->where('wish', '[A-Za-z0-9]+')->name('admin.wishes.update');
        Route::put('admin/wuensche/{wish}/buendel', [\App\Http\Controllers\Wishes\PlatformWishController::class, 'bundle'])->where('wish', '[A-Za-z0-9]+')->name('admin.wishes.bundle');
        Route::put('admin/wuensche/{wish}/hersteller-text', [\App\Http\Controllers\Wishes\PlatformWishController::class, 'vendorText'])->where('wish', '[A-Za-z0-9]+')->name('admin.wishes.vendor-text');
        Route::post('admin/wuensche/{wish}/hersteller', [\App\Http\Controllers\Wishes\PlatformWishController::class, 'vendorSend'])->where('wish', '[A-Za-z0-9]+')->name('admin.wishes.vendor.send');
        Route::put('admin/wuensche/{wish}/hersteller-antwort', [\App\Http\Controllers\Wishes\PlatformWishController::class, 'vendorAnswer'])->where('wish', '[A-Za-z0-9]+')->name('admin.wishes.vendor-answer');
        // Merker für die nächste Periode (Feature 201, MVP-1645): Schreibwege der Komponente am Vorkommen.
        Route::post('merker', [\App\Http\Controllers\CarryForward\CarryForwardNoteController::class, 'store'])->name('carry-forward-notes.store');
        Route::patch('merker/{carryForwardNote}/abhaken', [\App\Http\Controllers\CarryForward\CarryForwardNoteController::class, 'resolve'])->name('carry-forward-notes.resolve');
        Route::delete('merker/{carryForwardNote}', [\App\Http\Controllers\CarryForward\CarryForwardNoteController::class, 'destroy'])->name('carry-forward-notes.destroy');
        // Aktivitäts-Feed (Feature 183): lesbare Sicht auf die Audit-Kette, Recht des Audit-Protokolls.
        Route::get('aktivitaet', \App\Http\Controllers\Timeline\ActivityFeedController::class)->name('activity.index');
        // Problem-Management (Feature 065, MVP-156) — servicedesk.* → module.service_desk!
        Route::get('servicedesk/problems', [\App\Http\Controllers\Helpdesk\ProblemController::class, 'index'])->name('servicedesk.problems.index');
        Route::get('servicedesk/problems/create', [\App\Http\Controllers\Helpdesk\ProblemController::class, 'create'])->name('servicedesk.problems.create');
        Route::post('servicedesk/problems', [\App\Http\Controllers\Helpdesk\ProblemController::class, 'store'])->name('servicedesk.problems.store');
        Route::get('servicedesk/problems/{problem}', [\App\Http\Controllers\Helpdesk\ProblemController::class, 'show'])->name('servicedesk.problems.show');
        Route::get('servicedesk/problems/{problem}/edit', [\App\Http\Controllers\Helpdesk\ProblemController::class, 'edit'])->name('servicedesk.problems.edit');
        Route::patch('servicedesk/problems/{problem}', [\App\Http\Controllers\Helpdesk\ProblemController::class, 'update'])->name('servicedesk.problems.update');
        Route::post('servicedesk/problems/{problem}/transition', [\App\Http\Controllers\Helpdesk\ProblemController::class, 'transition'])->name('servicedesk.problems.transition');
        Route::post('servicedesk/problems/{problem}/effectiveness', [\App\Http\Controllers\Helpdesk\ProblemController::class, 'effectiveness'])->name('servicedesk.problems.effectiveness');
        Route::post('servicedesk/problems/{problem}/publish', [\App\Http\Controllers\Helpdesk\ProblemController::class, 'publish'])->name('servicedesk.problems.publish');
        // Change-/CAB-Management (Feature 065, MVP-157) — servicedesk.* → module.service_desk!
        // Freigaben laufen über den gemeinsamen Genehmigungs-Eingang (approvals.*).
        Route::get('servicedesk/changes', [\App\Http\Controllers\Helpdesk\ChangeController::class, 'index'])->name('servicedesk.changes.index');
        Route::get('servicedesk/changes/create', [\App\Http\Controllers\Helpdesk\ChangeController::class, 'create'])->name('servicedesk.changes.create');
        Route::post('servicedesk/changes', [\App\Http\Controllers\Helpdesk\ChangeController::class, 'store'])->name('servicedesk.changes.store');
        Route::get('servicedesk/changes/{change}', [\App\Http\Controllers\Helpdesk\ChangeController::class, 'show'])->name('servicedesk.changes.show');
        Route::post('servicedesk/changes/{change}/implement', [\App\Http\Controllers\Helpdesk\ChangeController::class, 'implement'])->name('servicedesk.changes.implement');
        Route::get('servicedesk/changes/{change}/complete', [\App\Http\Controllers\Helpdesk\ChangeController::class, 'completeForm'])->name('servicedesk.changes.complete-form');
        Route::post('servicedesk/changes/{change}/complete', [\App\Http\Controllers\Helpdesk\ChangeController::class, 'complete'])->name('servicedesk.changes.complete');
        Route::post('servicedesk/changes/{change}/assets', [\App\Http\Controllers\Helpdesk\ChangeController::class, 'storeAsset'])->name('servicedesk.changes.assets.store');
        Route::delete('servicedesk/changes/{change}/assets/{asset}', [\App\Http\Controllers\Helpdesk\ChangeController::class, 'destroyAsset'])->name('servicedesk.changes.assets.destroy');
        // Standard-Change-Vorlagen (MVP-157): Modal-CRUD + Freigabe.
        Route::get('servicedesk/change-templates', [\App\Http\Controllers\Helpdesk\ChangeTemplateController::class, 'index'])->name('servicedesk.change-templates.index');
        Route::get('servicedesk/change-templates/create', [\App\Http\Controllers\Helpdesk\ChangeTemplateController::class, 'create'])->name('servicedesk.change-templates.create');
        Route::post('servicedesk/change-templates', [\App\Http\Controllers\Helpdesk\ChangeTemplateController::class, 'store'])->name('servicedesk.change-templates.store');
        Route::get('servicedesk/change-templates/{template}/edit', [\App\Http\Controllers\Helpdesk\ChangeTemplateController::class, 'edit'])->name('servicedesk.change-templates.edit');
        Route::patch('servicedesk/change-templates/{template}', [\App\Http\Controllers\Helpdesk\ChangeTemplateController::class, 'update'])->name('servicedesk.change-templates.update');
        Route::post('servicedesk/change-templates/{template}/approve', [\App\Http\Controllers\Helpdesk\ChangeTemplateController::class, 'approve'])->name('servicedesk.change-templates.approve');
        Route::delete('servicedesk/change-templates/{template}', [\App\Http\Controllers\Helpdesk\ChangeTemplateController::class, 'destroy'])->name('servicedesk.change-templates.destroy');
        Route::get('sla-contracts/{slaContract}', [\App\Http\Controllers\ServiceTicket\SlaContractController::class, 'show'])->name('sla-contracts.show');

        Route::get('key-handovers', [KeyHandoverController::class, 'index'])->name('key-handovers.index');
        Route::get('key-handovers/create', [KeyHandoverController::class, 'create'])->name('key-handovers.create');
        Route::post('key-handovers', [KeyHandoverController::class, 'store'])->name('key-handovers.store');

        Route::get('meter-readings', [MeterReadingController::class, 'index'])->name('meter-readings.index');
        Route::get('meter-readings/create', [MeterReadingController::class, 'create'])->name('meter-readings.create');
        Route::post('meter-readings', [MeterReadingController::class, 'store'])->name('meter-readings.store');

        Route::get('vehicles', [VehicleController::class, 'index'])->name('vehicles.index');
        Route::get('vehicles/create', [VehicleController::class, 'create'])->name('vehicles.create');
        Route::post('vehicles', [VehicleController::class, 'store'])->name('vehicles.store');
        Route::get('vehicles/{vehicle}/edit', [VehicleController::class, 'edit'])->name('vehicles.edit');
        Route::put('vehicles/{vehicle}', [VehicleController::class, 'update'])->name('vehicles.update');
        Route::delete('vehicles/{vehicle}', [VehicleController::class, 'destroy'])->name('vehicles.destroy');
        Route::post('vehicles/{vehicle}/restore', [VehicleController::class, 'restore'])->name('vehicles.restore');

        // Führerscheinkontrolle (MVP-417): Fälligkeiten + dokumentierte Sichtprüfung.
        Route::get('driver-license-checks', [\App\Http\Controllers\Fleet\DriverLicenseCheckController::class, 'index'])->name('driver-license-checks.index');
        Route::get('driver-license-checks/create', [\App\Http\Controllers\Fleet\DriverLicenseCheckController::class, 'create'])->name('driver-license-checks.create');
        Route::post('driver-license-checks', [\App\Http\Controllers\Fleet\DriverLicenseCheckController::class, 'store'])->name('driver-license-checks.store');
        Route::get('driver-license-checks/{user}', [\App\Http\Controllers\Fleet\DriverLicenseCheckController::class, 'show'])->name('driver-license-checks.show');

        // Fahrzeug-Reservierungen (Feature 028 — Disposition).
        Route::get('vehicle-reservations', [VehicleReservationController::class, 'index'])->name('vehicle-reservations.index');
        Route::post('vehicle-reservations', [VehicleReservationController::class, 'store'])->name('vehicle-reservations.store');
        Route::delete('vehicle-reservations/{vehicleReservation}', [VehicleReservationController::class, 'destroy'])->name('vehicle-reservations.destroy');

        Route::get('energy-logs', [EnergyLogController::class, 'index'])->name('energy-logs.index');
        Route::get('energy-logs/create', [EnergyLogController::class, 'create'])->name('energy-logs.create');
        Route::post('energy-logs', [EnergyLogController::class, 'store'])->name('energy-logs.store');
        Route::get('energy-logs/{energyLog}/edit', [EnergyLogController::class, 'edit'])->name('energy-logs.edit');
        Route::put('energy-logs/{energyLog}', [EnergyLogController::class, 'update'])->name('energy-logs.update');
        Route::delete('energy-logs/{energyLog}', [EnergyLogController::class, 'destroy'])->name('energy-logs.destroy');

        // ── Geocoding (intern) ──────────────────────────────────────────────
        Route::post('api/internal/geocode', GeocodeController::class)->name('api.internal.geocode');

        // ── Cloud-Dokumenteingang (Feature 080) ─────────────────────────────
        Route::get('admin/cloud-intake', [\App\Http\Controllers\Admin\CloudIntakeAdminController::class, 'index'])
            ->name('admin.cloud-intake.index');
        Route::post('admin/cloud-intake/{connection}/folder', [\App\Http\Controllers\Admin\CloudIntakeAdminController::class, 'selectFolder'])
            ->name('admin.cloud-intake.folder');
        Route::post('admin/cloud-intake/{connection}/preview', [\App\Http\Controllers\Admin\CloudIntakeAdminController::class, 'preview'])
            ->name('admin.cloud-intake.preview');
        Route::post('admin/cloud-intake/{connection}/start', [\App\Http\Controllers\Admin\CloudIntakeAdminController::class, 'confirmStart'])
            ->name('admin.cloud-intake.confirm-start');
        Route::delete('admin/cloud-intake/{connection}', [\App\Http\Controllers\Admin\CloudIntakeAdminController::class, 'disconnect'])
            ->name('admin.cloud-intake.disconnect');
        Route::get('admin/cloud-intake/{connection}/routes/create', [\App\Http\Controllers\Admin\CloudIntakeAdminController::class, 'createRoute'])
            ->name('admin.cloud-intake.routes.create');
        Route::post('admin/cloud-intake/{connection}/routes', [\App\Http\Controllers\Admin\CloudIntakeAdminController::class, 'storeRoute'])
            ->name('admin.cloud-intake.routes.store');
        Route::get('admin/cloud-intake/routes/{cloudRoute}/edit', [\App\Http\Controllers\Admin\CloudIntakeAdminController::class, 'editRoute'])
            ->name('admin.cloud-intake.routes.edit');
        Route::put('admin/cloud-intake/routes/{cloudRoute}', [\App\Http\Controllers\Admin\CloudIntakeAdminController::class, 'updateRoute'])
            ->name('admin.cloud-intake.routes.update');
        Route::delete('admin/cloud-intake/routes/{cloudRoute}', [\App\Http\Controllers\Admin\CloudIntakeAdminController::class, 'destroyRoute'])
            ->name('admin.cloud-intake.routes.destroy');

        // ── Cloud-Backupziele (Feature 017 Phase 32) — Plattform-Admin ──────
        Route::get('admin/backup-targets', [\App\Http\Controllers\Admin\BackupTargetAdminController::class, 'index'])
            ->name('admin.backup-targets.index');
        Route::delete('admin/backup-targets/{backupConnection}', [\App\Http\Controllers\Admin\BackupTargetAdminController::class, 'disconnect'])
            ->name('admin.backup-targets.disconnect');
        Route::post('admin/backup-targets/generations/{backupGeneration}/hold', [\App\Http\Controllers\Admin\BackupTargetAdminController::class, 'toggleHold'])
            ->name('admin.backup-targets.generations.hold');
        Route::get('admin/backup-targets/{backupConnection}/cleanup', [\App\Http\Controllers\Admin\BackupTargetAdminController::class, 'cleanupPreview'])
            ->name('admin.backup-targets.cleanup.preview');
        Route::delete('admin/backup-targets/generations/{backupGeneration}', [\App\Http\Controllers\Admin\BackupTargetAdminController::class, 'destroyGeneration'])
            ->name('admin.backup-targets.generations.destroy');

        // ── Offline-Sync-Outbox (Feature 035, Phase 1) ──────────────────────
        Route::post('api/internal/sync/commands', SyncCommandController::class)
            ->middleware('throttle:60,1')
            ->name('api.internal.sync.commands');
        // Foto-Queue (Audit 2026-08, W4.1): Bild-/Dateiinhalte kommen einzeln
        // als Multipart nach, zugeordnet über die client_uuid des Befehls.
        Route::post('api/internal/sync/attachments', \App\Http\Controllers\Integration\SyncAttachmentController::class)
            ->middleware('throttle:60,1')
            ->name('api.internal.sync.attachments');
        // Konflikt auflösen (MVP-1595): schreibt `sync.conflict.resolved` in die Audit-Kette.
        Route::post('api/internal/sync/conflicts/resolve', \App\Http\Controllers\Integration\SyncConflictController::class)
            ->middleware('throttle:60,1')
            ->name('api.internal.sync.conflicts.resolve');
        // Phase 3 (MVP-367): Geräte-lokale Liste der Outbox-/abgelehnten
        // Befehle; Inhalte rendert resources/js/offline-sync.js aus IndexedDB,
        // dazu die offenen Konflikte aller Geräte vom Server (MVP-1595).
        Route::get('offline/changes', \App\Http\Controllers\Integration\OfflineChangesController::class)->name('offline.changes');

        // ── Globale Suche / Command-Palette ─────────────────────────────────
        Route::get('api/internal/search', GlobalSearchController::class)->name('api.internal.search');
        // Vollergebnisseite der globalen Suche (globale-suche.md AK 2–3; Vollaudit 2026-07, M8).
        Route::get('suche', [\App\Http\Controllers\Search\SearchController::class, 'index'])->name('search.index');
        // Tätigkeitsrecherche (Feature 153): Zeit-/Stundenzettel-Treffer setzen den
        // Header-Zeitraum auf ihren Tag und springen auf den Projekt-Reiter (AGENTS.md §8).
        Route::get('suche/treffer/{type}/{id}', [\App\Http\Controllers\Search\SearchHitController::class, 'open'])
            ->where(['type' => 'time_entry|timesheet', 'id' => '[A-Za-z0-9]+'])
            ->name('search.open');

        // ── Globale Zeitauswahl (Header-Widget) ─────────────────────────────────
        Route::post('ui/date-range', [DateRangeController::class, 'update'])->name('ui.date-range.update');
        Route::post('ui/date-range/shift', [DateRangeController::class, 'shift'])->name('ui.date-range.shift');

        // ── Gleitzeit ───────────────────────────────────────────────────────────
        // ── Aktuelle Personal-Belegung (MVP-524, Opt-in je Org) ─────────────────
        Route::get('belegung', [\App\Http\Controllers\Time\PresenceBoardController::class, 'index'])->name('presence.board');
        // Selbstauskunft am Board (Feature 103, MVP-1669): nur der eigene Stand.
        Route::get('belegung/mein-stand', [\App\Http\Controllers\Time\PresenceStatusController::class, 'edit'])->name('presence.status.edit');
        Route::post('belegung/mein-stand', [\App\Http\Controllers\Time\PresenceStatusController::class, 'update'])->name('presence.status.update');
        Route::delete('belegung/mein-stand', [\App\Http\Controllers\Time\PresenceStatusController::class, 'destroy'])->name('presence.status.destroy');

        Route::get('flex', [FlexController::class, 'index'])->name('flex.index');
        Route::get('flex/admin', [FlexController::class, 'admin'])->name('flex.admin');

        // ── Monatsfreigaben (MVP-016) ───────────────────────────────────────────
        Route::get('month-approval', [\App\Http\Controllers\Time\MonthApprovalController::class, 'index'])
            ->name('month-approval.index');
        Route::get('month-approval/{year}/{month}', [\App\Http\Controllers\Time\MonthApprovalController::class, 'show'])
            ->whereNumber(['year', 'month'])
            ->name('month-approval.show');
        Route::post('month-approval/{year}/{month}/submit', [\App\Http\Controllers\Time\MonthApprovalController::class, 'submit'])
            ->whereNumber(['year', 'month'])
            ->name('month-approval.submit');
        Route::post('month-approval/{year}/{month}/reopen', [\App\Http\Controllers\Time\MonthApprovalController::class, 'reopen'])
            ->whereNumber(['year', 'month'])
            ->name('month-approval.reopen');

        Route::get('admin/month-approval', [\App\Http\Controllers\Admin\MonthApprovalInboxController::class, 'index'])
            ->name('admin.month-approval.index');
        Route::post('admin/month-approval/{monthClosure}/approve', [\App\Http\Controllers\Admin\MonthApprovalInboxController::class, 'approve'])
            ->name('admin.month-approval.approve');
        Route::post('admin/month-approval/{monthClosure}/reject', [\App\Http\Controllers\Admin\MonthApprovalInboxController::class, 'reject'])
            ->name('admin.month-approval.reject');
        Route::post('admin/month-approval/{monthClosure}/reopen', [\App\Http\Controllers\Admin\MonthApprovalInboxController::class, 'reopen'])
            ->name('admin.month-approval.reopen');
        Route::post('admin/month-approval/{monthClosure}/lock', [\App\Http\Controllers\Admin\MonthApprovalInboxController::class, 'lock'])
            ->name('admin.month-approval.lock');
        // Prüfexport-Bundle für freigegebene/gesperrte Monate (Rang 40).
        Route::post('admin/month-approval/{monthClosure}/bundle', [\App\Http\Controllers\Admin\MonthApprovalInboxController::class, 'bundle'])
            ->name('admin.month-approval.bundle');

        // ── Zeit-Korrekturanträge (MVP-017) ─────────────────────────────────────
        Route::get('corrections', [\App\Http\Controllers\Time\TimeCorrectionController::class, 'index'])
            ->name('corrections.index');
        Route::get('corrections/create', [\App\Http\Controllers\Time\TimeCorrectionController::class, 'create'])
            ->name('corrections.create');
        Route::get('corrections/targets', [\App\Http\Controllers\Time\TimeCorrectionController::class, 'targets'])
            ->name('corrections.targets');
        Route::get('corrections/options', [\App\Http\Controllers\Time\TimeCorrectionController::class, 'options'])
            ->name('corrections.options');
        Route::post('corrections', [\App\Http\Controllers\Time\TimeCorrectionController::class, 'store'])
            ->name('corrections.store');
        Route::get('corrections/{correction}', [\App\Http\Controllers\Time\TimeCorrectionController::class, 'show'])
            ->name('corrections.show');
        Route::post('corrections/{correction}/submit', [\App\Http\Controllers\Time\TimeCorrectionController::class, 'submit'])
            ->name('corrections.submit');
        Route::post('corrections/{correction}/withdraw', [\App\Http\Controllers\Time\TimeCorrectionController::class, 'withdraw'])
            ->name('corrections.withdraw');

        // ── Überstunden-Anträge (MVP-519) ───────────────────────────────────────
        Route::get('overtime', [\App\Http\Controllers\Time\OvertimeRequestController::class, 'index'])
            ->name('overtime.index');
        Route::get('overtime/create', [\App\Http\Controllers\Time\OvertimeRequestController::class, 'create'])
            ->name('overtime.create');
        Route::post('overtime', [\App\Http\Controllers\Time\OvertimeRequestController::class, 'store'])
            ->name('overtime.store');
        Route::post('overtime/{overtime}/withdraw', [\App\Http\Controllers\Time\OvertimeRequestController::class, 'withdraw'])
            ->name('overtime.withdraw');

        Route::get('admin/overtime', [\App\Http\Controllers\Admin\OvertimeInboxController::class, 'index'])
            ->name('admin.overtime.index');
        Route::post('admin/overtime/{overtime}/approve', [\App\Http\Controllers\Admin\OvertimeInboxController::class, 'approve'])
            ->name('admin.overtime.approve');
        Route::post('admin/overtime/{overtime}/reject', [\App\Http\Controllers\Admin\OvertimeInboxController::class, 'reject'])
            ->name('admin.overtime.reject');

        Route::get('admin/corrections', [\App\Http\Controllers\Admin\TimeCorrectionInboxController::class, 'index'])
            ->name('admin.corrections.index');
        Route::get('admin/corrections/{correction}', [\App\Http\Controllers\Admin\TimeCorrectionInboxController::class, 'show'])
            ->name('admin.corrections.show');
        Route::post('admin/corrections/{correction}/approve', [\App\Http\Controllers\Admin\TimeCorrectionInboxController::class, 'approve'])
            ->name('admin.corrections.approve');
        Route::post('admin/corrections/{correction}/reject', [\App\Http\Controllers\Admin\TimeCorrectionInboxController::class, 'reject'])
            ->name('admin.corrections.reject');
        Route::post('admin/corrections/{correction}/apply', [\App\Http\Controllers\Admin\TimeCorrectionInboxController::class, 'apply'])
            ->name('admin.corrections.apply');

        // ── Tagesabschluss (MVP-015) ────────────────────────────────────────────
        Route::get('tagesabschluss', [\App\Http\Controllers\Time\DayCloseController::class, 'show'])
            ->name('day-close.show');
        Route::get('tagesabschluss/team', [\App\Http\Controllers\Time\DayCloseController::class, 'team'])
            ->name('day-close.team');
        Route::post('tagesabschluss/save', [\App\Http\Controllers\Time\DayCloseController::class, 'save'])
            ->name('day-close.save');
        Route::post('tagesabschluss/close', [\App\Http\Controllers\Time\DayCloseController::class, 'close'])
            ->name('day-close.close');
        Route::post('tagesabschluss/request-correction', [\App\Http\Controllers\Time\DayCloseController::class, 'requestCorrection'])
            ->name('day-close.request-correction');
        Route::post('tagesabschluss/corrections/{dayCorrection}/approve', [\App\Http\Controllers\Time\DayCloseController::class, 'approveCorrection'])
            ->name('day-close.correction.approve');
        Route::post('tagesabschluss/corrections/{dayCorrection}/reject', [\App\Http\Controllers\Time\DayCloseController::class, 'rejectCorrection'])
            ->name('day-close.correction.reject');
        Route::post('tagesabschluss/reopen', [\App\Http\Controllers\Time\DayCloseController::class, 'reopen'])
            ->name('day-close.reopen');

        // ── Zeit-Export (MVP-019) ──────────────────────────────────────────────
        Route::get('exports', [\App\Http\Controllers\Time\TimeExportController::class, 'index'])
            ->name('exports.index');
        Route::get('exports/create', [\App\Http\Controllers\Time\TimeExportController::class, 'create'])
            ->name('exports.create');
        Route::post('exports', [\App\Http\Controllers\Time\TimeExportController::class, 'store'])
            ->name('exports.store');
        Route::get('exports/{export}', [\App\Http\Controllers\Time\TimeExportController::class, 'show'])
            ->name('exports.show');
        Route::get('exports/{export}/download', [\App\Http\Controllers\Time\TimeExportController::class, 'download'])
            ->name('exports.download');
        Route::post('exports/{export}/deliver', [\App\Http\Controllers\Time\TimeExportController::class, 'deliver'])
            ->name('exports.deliver');
        Route::post('exports/{export}/reject', [\App\Http\Controllers\Time\TimeExportController::class, 'reject'])
            ->name('exports.reject');
        // Kostenstellen-Override je Zeile im Prüf-UI (Rang 35, nur Status ready).
        Route::patch('exports/{export}/lines/{line}', [\App\Http\Controllers\Time\TimeExportController::class, 'updateLine'])
            ->name('exports.lines.update');
        // Löschung mit Pflicht-Begründung (Vollaudit 2026-07, N6).
        Route::delete('exports/{export}', [\App\Http\Controllers\Time\TimeExportController::class, 'destroy'])
            ->name('exports.destroy');

        // ── Plan/Ist-Report (MVP-018) ──────────────────────────────────────────
        Route::get('reports/plan-ist/presence', [\App\Http\Controllers\Reporting\PlanIstReportController::class, 'presence'])
            ->name('reports.plan-ist.presence');
        // Team-/Org-Aggregation (Rang 38, report.presence.team/.organization).
        Route::get('reports/plan-ist/team', [\App\Http\Controllers\Reporting\PlanIstReportController::class, 'team'])
            ->name('reports.plan-ist.team');
        Route::get('reports/plan-ist/organization', [\App\Http\Controllers\Reporting\PlanIstReportController::class, 'organization'])
            ->name('reports.plan-ist.organization');
        // Erweiterte Dimensionen (A14 · MVP-333): Schicht/Projekt/Standort,
        // org-weit → report.presence.organization (im Controller geprüft).
        Route::get('reports/plan-ist/shifts', [\App\Http\Controllers\Reporting\PlanIstReportController::class, 'shifts'])
            ->name('reports.plan-ist.shifts');
        Route::get('reports/plan-ist/projects', [\App\Http\Controllers\Reporting\PlanIstReportController::class, 'projects'])
            ->name('reports.plan-ist.projects');
        Route::get('reports/plan-ist/project-persons', [\App\Http\Controllers\Reporting\PlanIstReportController::class, 'projectPersons'])
            ->name('reports.plan-ist.project-persons');
        Route::get('reports/plan-ist/sites', [\App\Http\Controllers\Reporting\PlanIstReportController::class, 'sites'])
            ->name('reports.plan-ist.sites');

        // ── Auswertungen ────────────────────────────────────────────────────────
        // Übersichts-Landing (Feature 002): KPIs + Einstieg in alle Reports.
        Route::get('reports', [\App\Http\Controllers\Reporting\ReportsOverviewController::class, 'index'])->name('reports.index');
        Route::get('reports/my-year', [MyYearReportController::class, 'index'])->name('reports.my-year');
        Route::get('reports/my-month', [MyMonthReportController::class, 'index'])->name('reports.my-month');
        Route::get('reports/external-payouts', [ExternalPayoutReportController::class, 'index'])->name('reports.external-payouts');
        Route::get('reports/customers', [CustomerAnalysisReportController::class, 'index'])->name('reports.customers');
        // Entscheidungsanalysen (Phase 53, MVP-465/466/467/468).
        Route::get('reports/management', [\App\Http\Controllers\Reporting\ManagementInsightsController::class, 'index'])->name('reports.management'); // MVP-926
        Route::get('reports/management/pdf', [\App\Http\Controllers\Reporting\ManagementInsightsController::class, 'pdf'])->name('reports.management.pdf'); // Feature 184
        Route::get('reports/customer-value', [\App\Http\Controllers\Reporting\CustomerValueReportController::class, 'index'])
            ->name('reports.customer-value');
        // Zeitaufteilung nach Dimension (Feature 103, MVP-514 P3).
        Route::get('reports/allocations', [\App\Http\Controllers\Reporting\AllocationReportController::class, 'index'])
            ->name('reports.allocations');
        // Zuschlags-Prognose auf geplante Dienste (Feature 103, MVP-533).
        Route::get('reports/surcharge-forecast', [\App\Http\Controllers\Reporting\SurchargeForecastReportController::class, 'index'])
            ->name('reports.surcharge-forecast');
        Route::get('reports/customer-retention', [\App\Http\Controllers\Reporting\CustomerRetentionReportController::class, 'index'])
            ->name('reports.customer-retention');
        // Kohorten-Drilldown (MVP-470): wer steckt hinter einer Heatmap-Zelle?
        Route::get('reports/customer-retention/drilldown', [\App\Http\Controllers\Reporting\CustomerRetentionReportController::class, 'drilldown'])
            ->name('reports.customer-retention.drilldown');
        Route::get('reports/utilization', [\App\Http\Controllers\Reporting\UtilizationReportController::class, 'index'])
            ->name('reports.utilization');
        Route::get('reports/payment-behavior', [\App\Http\Controllers\Reporting\PaymentBehaviorReportController::class, 'index'])
            ->name('reports.payment-behavior');
        // Lieferantenanalyse (MVP-472): Einkaufs-Pendant zur Kundenanalyse,
        // Ausgaben aus dem Beleg-Spiegel (ohne Lager nutzbar), report.view-gated.
        Route::get('reports/suppliers', [\App\Http\Controllers\Reporting\SupplierAnalysisReportController::class, 'index'])
            ->name('reports.suppliers');
        // Lieferantenwert (MVP-473): RFM/Portfolio-Pendant zum Kundenwert.
        Route::get('reports/supplier-value', [\App\Http\Controllers\Reporting\SupplierValueReportController::class, 'index'])
            ->name('reports.supplier-value');
        Route::get('reports/customers/drilldown/open-issues', [\App\Http\Controllers\Reporting\CustomerDrilldownReportController::class, 'openIssues'])
            ->name('reports.customers.drilldown.open-issues');
        Route::get('reports/customers/drilldown/protocols', [\App\Http\Controllers\Reporting\CustomerDrilldownReportController::class, 'protocols'])
            ->name('reports.customers.drilldown.protocols');
        Route::get('reports/entry-types', [EntryTypeAnalysisReportController::class, 'index'])->name('reports.entry-types');
        Route::get('reports/entry-types/drilldown/open-issues', [EntryTypeDrilldownReportController::class, 'openIssues'])
            ->name('reports.entry-types.drilldown.open-issues');
        Route::get('reports/entry-types/drilldown/protocols', [EntryTypeDrilldownReportController::class, 'protocols'])
            ->name('reports.entry-types.drilldown.protocols');
        Route::get('reports/entry-types/drilldown/causes', [EntryTypeDrilldownReportController::class, 'causes'])
            ->name('reports.entry-types.drilldown.causes');
        Route::get('reports/assets', [AssetAnalysisReportController::class, 'index'])->name('reports.assets');
        Route::get('reports/assets/drilldown/open-issues', [\App\Http\Controllers\Reporting\AssetDrilldownReportController::class, 'openIssues'])
            ->name('reports.assets.drilldown.open-issues');
        Route::get('reports/assets/drilldown/protocols', [\App\Http\Controllers\Reporting\AssetDrilldownReportController::class, 'protocols'])
            ->name('reports.assets.drilldown.protocols');
        // Wiederholdefekt-Statistik (Feature 009 → Rang 47).
        Route::get('reports/assets/drilldown/recurring-defects', [\App\Http\Controllers\Reporting\AssetDrilldownReportController::class, 'recurringDefects'])
            ->name('reports.assets.drilldown.recurring-defects');
        Route::get('reports/customer-project', [CustomerProjectReportController::class, 'index'])->name('reports.customer-project');
        // Datenqualitäts-Report: Aufträge mit fehlenden Pflichtklassifikationen (Feature 024 → Rang 57).
        Route::get('reports/data-quality', [\App\Http\Controllers\Reporting\DataQualityReportController::class, 'index'])->name('reports.data-quality');
        // Importbericht Cloud-Dokumenteingang (Feature 080 P9; Audit 2026-08, W4.4).
        Route::get('reports/cloud-intake', [\App\Http\Controllers\Reporting\CloudIntakeReportController::class, 'index'])->name('reports.cloud-intake');
        Route::get('reports/week-by-user', [WeekByUserReportController::class, 'index'])->name('reports.week-by-user');
        Route::get('reports/month-by-user-team', [MonthByUserTeamReportController::class, 'index'])->name('reports.month-by-user-team');
        Route::get('reports/project-inactive', [ProjectInactiveReportController::class, 'index'])->name('reports.project-inactive');
        Route::post('reports/project-inactive/archive', [ProjectInactiveReportController::class, 'archive'])->name('reports.project-inactive.archive');
        Route::get('reports/project-details', [ProjectDetailsReportController::class, 'index'])->name('reports.project-details');
        Route::get('reports/work-balance', [WorkBalanceReportController::class, 'index'])->name('reports.work-balance');
        Route::get('reports/fleet', [FleetReportController::class, 'index'])->name('reports.fleet');
        // Feature 137: steuerliches Fahrtenbuch je Fahrzeug + Zeitraum.
        Route::get('reports/logbook', [\App\Http\Controllers\Reporting\LogbookReportController::class, 'index'])->name('reports.logbook');
        Route::get('reports/tour-plan-ist', [\App\Http\Controllers\Reporting\TourPlanActualReportController::class, 'index'])->name('reports.tour-plan-actual'); // MVP-1184
        Route::get('reports/logbook/vergleich', [\App\Http\Controllers\Fleet\LogbookComparisonController::class, 'index'])->name('reports.logbook-comparison');
        Route::get('reports/logbook/vergleich/{vehicle}/kosten', [\App\Http\Controllers\Fleet\LogbookComparisonController::class, 'costsForm'])->name('reports.logbook-comparison.costs-form');
        Route::post('reports/logbook/vergleich/{vehicle}/kosten', [\App\Http\Controllers\Fleet\LogbookComparisonController::class, 'storeCosts'])->name('reports.logbook-comparison.costs');
        Route::get('reports/on-call', [OnCallReportController::class, 'index'])->name('reports.on-call');
        Route::get('reports/coverage', [CoverageReportController::class, 'index'])->name('reports.coverage');
        Route::get('reports/absences', [AbsencesReportController::class, 'index'])->name('reports.absences');
        // Urlaubsplan-Jahresübersicht + Fehlzeitenkarte (MVP-520).
        Route::get('reports/absence-calendar', [\App\Http\Controllers\Reporting\AbsenceCalendarReportController::class, 'index'])->name('reports.absence-calendar');
        Route::get('reports/sickness', [SicknessReportController::class, 'index'])->name('reports.sickness');
        Route::get('reports/operations', [OperationsReportController::class, 'index'])->name('reports.operations');
        Route::get('reports/materials', [MaterialReportController::class, 'index'])->name('reports.materials');
        Route::get('reports/economics', [EconomicsReportController::class, 'index'])->name('reports.economics');
        // Beleg-Drilldown je Report-Zelle (Rang 59c, signierte Links).
        Route::get('reports/economics/drilldown', [EconomicsReportController::class, 'drilldown'])->name('reports.economics.drilldown');
        Route::get('reports/billing', [BillingReportController::class, 'index'])->name('reports.billing');
        // Umsatz je Produkt (Feature 140, MVP-705): Artikelbezug der Rechnungspositionen.
        Route::get('reports/product-revenue', [\App\Http\Controllers\Reporting\ProductRevenueReportController::class, 'index'])->name('reports.product-revenue');
        // Finanzberichte der lokalen Buchhaltung (Feature 125, MVP-676):
        // gemeinsamer Zeitraum, gemeinsame Datenquelle.
        // Ohne lokale Buchhaltung ein Hinweis statt stillschweigend leerer Berichte (MVP-1126).
        Route::prefix('reports/buchhaltung')->name('reports.accounting.')->middleware(\App\Http\Middleware\AnnounceExternalLedger::class)->group(function (): void {
            // Zusammenfassende Meldung (MVP-687).
            Route::get('zusammenfassende-meldung', [\App\Http\Controllers\Finance\AccountingReportController::class, 'recapitulative'])->name('recapitulative');
            Route::get('/', [\App\Http\Controllers\Finance\AccountingReportController::class, 'index'])->name('index');
            Route::get('susa', [\App\Http\Controllers\Finance\AccountingReportController::class, 'trialBalance'])->name('trial-balance');
            Route::get('anlagenspiegel', [\App\Http\Controllers\Finance\AccountingReportController::class, 'fixedAssetSchedule'])->name('fixed-asset-schedule');
            Route::get('kursdifferenzen', [\App\Http\Controllers\Finance\AccountingReportController::class, 'exchangeDifferences'])->name('exchange-differences'); // MVP-2020
            Route::get('ersatzbedarf', [\App\Http\Controllers\Finance\AccountingReportController::class, 'replacementForecast'])->name('replacement-forecast'); // MVP-908
            Route::get('kontenblatt', [\App\Http\Controllers\Finance\AccountingReportController::class, 'accountLedger'])->name('account-ledger');
            Route::get('umsatzsteuer', [\App\Http\Controllers\Finance\AccountingReportController::class, 'vat'])->name('vat');
            Route::get('euer', [\App\Http\Controllers\Finance\AccountingReportController::class, 'euer'])->name('euer');
            Route::get('ergebnis', [\App\Http\Controllers\Finance\AccountingReportController::class, 'profitAndLoss'])->name('profit-and-loss');
            // BWA und Budgetpflege (Feature 142, MVP-709).
            Route::get('bwa', [\App\Http\Controllers\Finance\AccountingReportController::class, 'bwa'])->name('bwa');
            // Umlageschlüssel zwischen Kostenstellen (MVP-982).
            Route::get('umlagen', [\App\Http\Controllers\Finance\CostAllocationController::class, 'index'])->name('allocations.index');
            Route::get('umlagen/neu', [\App\Http\Controllers\Finance\CostAllocationController::class, 'form'])->name('allocations.create');
            Route::post('umlagen', [\App\Http\Controllers\Finance\CostAllocationController::class, 'store'])->name('allocations.store');
            Route::delete('umlagen/{allocation}', [\App\Http\Controllers\Finance\CostAllocationController::class, 'destroy'])->name('allocations.destroy');
            Route::prefix('budget')->name('budget.')->group(function (): void {
                Route::get('/', [\App\Http\Controllers\Finance\AccountingBudgetController::class, 'index'])->name('index');
                Route::post('vorjahr-uebernehmen', [\App\Http\Controllers\Finance\AccountingBudgetController::class, 'copyPreviousYear'])->name('copy-previous-year');
                // Freigabe und Nachtrag (MVP-983).
                Route::post('freigeben', [\App\Http\Controllers\Finance\AccountingBudgetController::class, 'release'])->name('release');
                Route::get('nachtrag', [\App\Http\Controllers\Finance\AccountingBudgetController::class, 'reopenForm'])->name('reopen-form');
                Route::post('nachtrag', [\App\Http\Controllers\Finance\AccountingBudgetController::class, 'reopen'])->name('reopen');
                Route::get('{account}/bearbeiten', [\App\Http\Controllers\Finance\AccountingBudgetController::class, 'form'])->name('edit');
                Route::put('{account}', [\App\Http\Controllers\Finance\AccountingBudgetController::class, 'update'])->name('update');
            });
            Route::get('liquiditaet', [\App\Http\Controllers\Finance\AccountingReportController::class, 'liquidity'])->name('liquidity');
            // 13-Wochen-Liquiditätsvorschau (Feature 136, MVP-701).
            Route::get('liquiditaet/vorschau', [\App\Http\Controllers\Finance\AccountingReportController::class, 'liquidityForecast'])->name('liquidity-forecast');
            // Planpositionen und Plan/Ist der Liquiditätsvorschau (MVP-984).
            Route::get('liquiditaet/planpositionen', [\App\Http\Controllers\Finance\LiquidityPlanController::class, 'index'])->name('liquidity-plan.index');
            Route::get('liquiditaet/planpositionen/neu', [\App\Http\Controllers\Finance\LiquidityPlanController::class, 'form'])->name('liquidity-plan.create');
            Route::post('liquiditaet/planpositionen', [\App\Http\Controllers\Finance\LiquidityPlanController::class, 'store'])->name('liquidity-plan.store');
            Route::delete('liquiditaet/planpositionen/{item}', [\App\Http\Controllers\Finance\LiquidityPlanController::class, 'destroy'])->name('liquidity-plan.destroy');
            Route::get('liquiditaet/plan-ist', [\App\Http\Controllers\Finance\LiquidityPlanController::class, 'actual'])->name('liquidity-plan.actual');
            Route::post('liquiditaet/plan-ist', [\App\Http\Controllers\Finance\LiquidityPlanController::class, 'snapshot'])->name('liquidity-plan.snapshot');
            // Liquiditätsszenarien (MVP-954).
            Route::get('liquiditaet/szenarien', [\App\Http\Controllers\Finance\LiquidityScenarioController::class, 'index'])->name('liquidity-scenarios.index');
            Route::post('liquiditaet/szenarien', [\App\Http\Controllers\Finance\LiquidityScenarioController::class, 'store'])->name('liquidity-scenarios.store');
            Route::put('liquiditaet/szenarien/{scenario}', [\App\Http\Controllers\Finance\LiquidityScenarioController::class, 'update'])->name('liquidity-scenarios.update');
            Route::delete('liquiditaet/szenarien/{scenario}', [\App\Http\Controllers\Finance\LiquidityScenarioController::class, 'destroy'])->name('liquidity-scenarios.destroy');
            Route::post('liquiditaet/szenarien/{scenario}/posten', [\App\Http\Controllers\Finance\LiquidityScenarioController::class, 'storeItem'])->name('liquidity-scenarios.items.store');
            Route::delete('liquiditaet/szenario-posten/{item}', [\App\Http\Controllers\Finance\LiquidityScenarioController::class, 'destroyItem'])->name('liquidity-scenarios.items.destroy');
            Route::get('qualitaet', [\App\Http\Controllers\Finance\AccountingReportController::class, 'quality'])->name('quality');
        });
        Route::get('reports/expenses', [ExpenseReportController::class, 'index'])->name('reports.expenses');
        Route::get('reports/qualifications', [QualificationReportController::class, 'index'])->name('reports.qualifications');
        // Feature 002: Kohortenvergleich vor/nach Fortbildung.
        Route::get('reports/cohort-comparison', [\App\Http\Controllers\Reporting\CohortComparisonReportController::class, 'index'])
            ->name('reports.cohort-comparison');
        Route::get('reports/attendance', [AttendanceReportController::class, 'index'])->name('reports.attendance');
        // Notfall-Anwesenheitsliste (Feature 103, MVP-518): bewusst NICHT modul-gegated (Arbeitsschutz).
        Route::get('reports/presence-emergency', [\App\Http\Controllers\Reporting\PresenceEmergencyReportController::class, 'index'])
            ->name('reports.presence-emergency');
        Route::get('reports/audit-activity', [AuditActivityReportController::class, 'index'])->name('reports.audit-activity');
        Route::get('reports/sla', [\App\Http\Controllers\Helpdesk\SlaReportController::class, 'index'])->name('reports.sla');
        Route::get('reports/safety', [\App\Http\Controllers\Reporting\SafetyReportController::class, 'index'])->name('reports.safety');
        // Schulungs-Auswertung (Feature 145): Erfüllungsgrad je Team/Rolle/Kurs.
        Route::get('reports/schulungen', [\App\Http\Controllers\Reporting\TrainingReportController::class, 'index'])->name('reports.training');
        // Kursanalyse (Feature 149, MVP-747): Quoten und Auffälligkeiten,
        // keine Personenprofile.
        Route::get('reports/lernen', [\App\Http\Controllers\Learning\LearningReportController::class, 'index'])->name('reports.learning');
        // Prozedur-Abweichungen (Feature 026, MVP-713): Recht procedure.deviation.view im Controller.
        Route::get('reports/prozeduren/abweichungen', [\App\Http\Controllers\Reporting\ProcedureDeviationReportController::class, 'index'])
            ->name('reports.procedure-deviations');
        // Blockierte Prozedurläufe (Feature 026, MVP-897): Recht procedure.run.view im Controller.
        Route::get('reports/prozeduren/blockiert', [\App\Http\Controllers\Procedure\ProcedureBlockedRunsController::class, 'index'])
            ->name('reports.procedure-blocked');
        // ArbZG-Compliance auf Ist-Arbeitszeit (Feature 006).
        // Compliance-Dashboard (Rang 39): org-weite Übersicht mit Drilldown in den Einzelreport.
        Route::get('reports/compliance/dashboard', [\App\Http\Controllers\Reporting\ArbZgComplianceReportController::class, 'dashboard'])
            ->name('reports.compliance.dashboard');
        Route::get('reports/arbzg-compliance', [\App\Http\Controllers\Reporting\ArbZgComplianceReportController::class, 'index'])
            ->name('reports.arbzg-compliance');
        // Persistierte Verstoß-Historie + Acknowledge-Workflow (Feature 006, Welle D).
        Route::get('reports/compliance/history', [\App\Http\Controllers\Reporting\ArbZgComplianceReportController::class, 'history'])
            ->name('reports.compliance.history');
        Route::post('reports/compliance/findings/{finding}/acknowledge', [\App\Http\Controllers\Reporting\ArbZgComplianceReportController::class, 'acknowledge'])
            ->name('reports.compliance.acknowledge');
        // Zoll-Nachweisexport §17 MiLoG (Feature 131, MVP-695).
        Route::get('reports/milog-nachweis', \App\Http\Controllers\Reporting\MilogEvidenceExportController::class)
            ->name('reports.milog-evidence');
        // Lenk-/Ruhezeit-Nachweis je Fahrer und Zeitraum, CSV/PDF (Feature 144, MVP-719).
        Route::get('reports/lenkzeit-nachweis', \App\Http\Controllers\Reporting\DrivingTimeEvidenceExportController::class)
            ->name('reports.driving-time-evidence');
        Route::post('reports/sla/violations/{violation}/acknowledge', [\App\Http\Controllers\Helpdesk\SlaReportController::class, 'acknowledge'])
            ->name('reports.sla.acknowledge');

        // ── Material-Stamm (Admin) ──────────────────────────────────────────────
        Route::post('materials/link-articles', [MaterialController::class, 'linkArticles'])->name('materials.link-articles'); // MVP-904
        Route::resource('materials', MaterialController::class)->except('show');

        // ── Arbeitszeit-Modell ──────────────────────────────────────────────────
        Route::get('account/work-schedule', [WorkScheduleController::class, 'self'])->name('account.work-schedule');
        Route::get('users/{user}/work-schedule', [WorkScheduleController::class, 'edit'])->name('users.work-schedule.edit');
        Route::put('users/{user}/work-schedule', [WorkScheduleController::class, 'update'])->name('users.work-schedule.update');

        // ── Gleitzeit-Berechtigung pro Mitarbeiter (periodisch) ───────────────────
        Route::get('users/{user}/flex-eligibility', [FlexEligibilityController::class, 'index'])
            ->name('users.flex-eligibility.index');
        Route::post('users/{user}/flex-eligibility', [FlexEligibilityController::class, 'store'])
            ->name('users.flex-eligibility.store');
        Route::put('users/{user}/flex-eligibility/{eligibility}', [FlexEligibilityController::class, 'update'])
            ->name('users.flex-eligibility.update');
        Route::delete('users/{user}/flex-eligibility/{eligibility}', [FlexEligibilityController::class, 'destroy'])
            ->name('users.flex-eligibility.destroy');

        Route::get('archive', [ArchiveController::class, 'index'])->name('archive.index');
        Route::post('archive/run', [ArchiveController::class, 'run'])->name('archive.run');

        Route::get('audit', [AuditLogController::class, 'index'])->name('audit.index');

        // Nutzung je Mandant und Branchenvergleich (MVP-951/949), nur Plattformbetrieb — vor der Ressource.
        Route::get('admin/organizations/nutzung', [\App\Http\Controllers\Platform\TenantUsageController::class, 'index'])->name('admin.organizations.usage');
        // Nutzungsabrechnung und Tarifanfragen (MVP-956/957), nur Plattformbetrieb.
        Route::get('admin/organizations/abrechnung', [\App\Http\Controllers\Platform\TenantUsageController::class, 'billing'])->name('admin.organizations.billing');
        Route::post('admin/organizations/tarifanfragen/{planRequest}', [\App\Http\Controllers\Platform\TenantUsageController::class, 'decidePlanRequest'])->name('admin.organizations.plan-requests.decide');
        // UI-Bausteine (MVP-958).
        Route::get('admin/ui-bausteine', [\App\Http\Controllers\Platform\UiPatternController::class, 'index'])->name('admin.ui-patterns.index');
        Route::get('admin/organizations/branchenvergleich', [\App\Http\Controllers\Sustainability\BranchBenchmarkController::class, 'index'])->name('admin.organizations.branch-benchmark');
        Route::resource('admin/organizations', OrganizationController::class)
            ->except(['show'])
            ->names('admin.organizations')
            ->parameters(['organizations' => 'organization']);

        // Lifecycle-Aktionen einer Organisation: Deaktivieren / Reaktivieren
        // (reversibel), Daten-Export (DSGVO Art. 20) und endgültiges Löschen
        // (Purge, DSGVO Art. 17). destroy() bleibt als sicherer Fallback
        // bestehen, leitet aber bewusst auf die Deaktivierung um.
        Route::post('admin/organizations/{organization}/deactivate', [OrganizationController::class, 'deactivate'])
            ->name('admin.organizations.deactivate');
        Route::post('admin/organizations/{organization}/reactivate', [OrganizationController::class, 'reactivate'])
            ->name('admin.organizations.reactivate');
        Route::post('admin/organizations/{organization}/export', [OrganizationController::class, 'export'])
            ->name('admin.organizations.export');
        Route::delete('admin/organizations/{organization}/purge', [OrganizationController::class, 'purge'])
            ->name('admin.organizations.purge');
        // Notaus einer Organisation aufheben (Feature 205, MVP-1657): Plattformbetrieb, frische Anmeldung.
        Route::delete('admin/organizations/{organization}/notaus', [\App\Http\Controllers\Auth\LoginPolicyController::class, 'liftForOrganization'])
            ->middleware(['reauth', 'throttle:6,1'])
            ->name('admin.organizations.lockdown.destroy');

        // Org-Switcher: globalen Admins erlauben, den aktiven
        // Organisations-Kontext per Session umzuschalten.
        Route::post('admin/organizations/switch', [OrganizationSwitchController::class, 'update'])
            ->name('admin.organizations.switch');

        // Branding-Self-Service der eigenen Organisation (Logos, Farben,
        // Kontakt, PDF-Konfig). Logo-Uploads laufen über AttachmentController.
        Route::get('admin/branding', [BrandingController::class, 'edit'])->name('admin.branding.edit');
        Route::put('admin/branding', [BrandingController::class, 'update'])->name('admin.branding.update');

        // Eigene Felder je Träger (MVP-868): Schema der Organisation, kein Löschen (Werte hängen daran).
        Route::get('admin/custom-fields', [\App\Http\Controllers\Fields\CustomFieldController::class, 'index'])->name('admin.custom-fields.index');
        Route::get('admin/custom-fields/{alias}', [\App\Http\Controllers\Fields\CustomFieldController::class, 'edit'])->name('admin.custom-fields.edit');
        Route::put('admin/custom-fields/{alias}', [\App\Http\Controllers\Fields\CustomFieldController::class, 'update'])->name('admin.custom-fields.update');
        Route::patch('admin/custom-fields/{alias}/toggle', [\App\Http\Controllers\Fields\CustomFieldController::class, 'toggle'])->name('admin.custom-fields.toggle');

        // Theme-Editor (eigene Themes erstellen). Erstellen/Bearbeiten ist über
        // EnforcePlanModules (config/plans.php: admin.themes.* = module.theming)
        // auf Pro+ gegated; die Anwendung gesetzter Themes läuft im Layout und
        // bleibt davon unberührt.
        Route::get('admin/themes', [\App\Http\Controllers\Admin\ThemeController::class, 'index'])->name('admin.themes.index');
        Route::get('admin/themes/create', [\App\Http\Controllers\Admin\ThemeController::class, 'create'])->name('admin.themes.create');
        Route::post('admin/themes', [\App\Http\Controllers\Admin\ThemeController::class, 'store'])->name('admin.themes.store');
        Route::get('admin/themes/{key}/edit', [\App\Http\Controllers\Admin\ThemeController::class, 'edit'])->name('admin.themes.edit');
        Route::put('admin/themes/{key}', [\App\Http\Controllers\Admin\ThemeController::class, 'update'])->name('admin.themes.update');
        Route::delete('admin/themes/{key}', [\App\Http\Controllers\Admin\ThemeController::class, 'destroy'])->name('admin.themes.destroy');
        Route::put('admin/themes-default', [\App\Http\Controllers\Admin\ThemeController::class, 'setDefault'])->name('admin.themes.default');

        // Konfigurierbare Nummernkreise (Tickets, Assets, Kunden, Rechnungen, Gutschriften).
        Route::get('admin/number-formats', [\App\Http\Controllers\Admin\NumberFormatController::class, 'index'])
            ->name('admin.number-formats.index');
        Route::put('admin/number-formats', [\App\Http\Controllers\Admin\NumberFormatController::class, 'update'])
            ->name('admin.number-formats.update');

        Route::resource('admin/entry-types', EntryTypeController::class)
            ->names('admin.entry-types')
            ->parameters(['entry-types' => 'entryType'])
            ->except('show');
        // Phase 206: Feature 218 (MVP-2072/2073) — Eintragsart im Kundenportal: Sichtbarkeit, Stufen, Status nach Freigabe.
        Route::get('admin/entry-types/{entryType}/portal', [\App\Http\Controllers\Admin\EntryTypePortalController::class, 'edit'])->name('admin.entry-types.portal.edit');
        Route::put('admin/entry-types/{entryType}/portal', [\App\Http\Controllers\Admin\EntryTypePortalController::class, 'update'])->name('admin.entry-types.portal.update');

        // Feature 002: Zielwerte & Benchmarks pflegen (GF/Admin).
        Route::resource('admin/report-targets', \App\Http\Controllers\Admin\ReportTargetController::class)
            ->names('admin.report-targets')
            ->parameters(['report-targets' => 'reportTarget'])
            ->except('show');

        Route::resource('admin/classifications', ClassificationController::class)
            ->names('admin.classifications')
            ->parameters(['classifications' => 'classification'])
            ->except('show');
        Route::resource('admin/classification-requirements', ClassificationRequirementController::class)
            ->names('admin.classification-requirements')
            ->parameters(['classification-requirements' => 'classificationRequirement'])
            ->except('show');

        // MVP-049 — CSV-Import Wizard
        Route::get('admin/imports', [ImportController::class, 'index'])->name('admin.imports.index');
        Route::get('admin/imports/create', [ImportController::class, 'create'])->name('admin.imports.create');
        // CSV-Mustervorlage je Entität (Feature 020 MVP; Vollaudit 2026-07, N8).
        Route::get('admin/imports/vorlage/{entity}.csv', [ImportController::class, 'template'])->name('admin.imports.template');
        // MVP-438: iCal-Beispieldatei je Zeiterfassungs-Entität.
        Route::get('admin/imports/vorlage/{entity}.ics', [ImportController::class, 'icalSample'])->name('admin.imports.icalSample');
        Route::post('admin/imports/preflight', [ImportController::class, 'preflight'])->name('admin.imports.preflight');
        // Gespeicherte Spaltenzuordnungen (MVP-1020) — vor {import}, sonst fängt show den Pfad.
        Route::get('admin/imports/spaltenzuordnungen', [ImportController::class, 'columnMappings'])->name('admin.imports.column-mappings');
        Route::delete('admin/imports/spaltenzuordnungen/{columnMapping}', [ImportController::class, 'destroyColumnMapping'])->name('admin.imports.column-mappings.destroy');
        // Kalender-Abos (MVP-1516) — ebenfalls vor {import}.
        Route::controller(\App\Http\Controllers\Timekeeping\IcalSubscriptionController::class)->prefix('admin/imports/kalender-abos')->name('admin.imports.ical-subscriptions.')->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::get('neu', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('{icalSubscription}/bearbeiten', 'edit')->name('edit');
            Route::put('{icalSubscription}', 'update')->name('update');
            Route::delete('{icalSubscription}', 'destroy')->name('destroy');
            Route::post('{icalSubscription}/abrufen', 'sync')->middleware('throttle:6,1')->name('sync');
        });
        Route::get('admin/imports/{import}', [ImportController::class, 'show'])->name('admin.imports.show');
        Route::post('admin/imports/{import}/confirm', [ImportController::class, 'confirm'])->name('admin.imports.confirm');
        // Wert-Mapping unbekannter Tags/Kategorien (Rang 58).
        Route::post('admin/imports/{import}/mapping', [ImportController::class, 'mapping'])->name('admin.imports.mapping');
        Route::post('admin/imports/{import}/spalten', [ImportController::class, 'columns'])->name('admin.imports.columns');
        Route::delete('admin/imports/{import}', [ImportController::class, 'destroy'])->name('admin.imports.destroy');
        Route::get('admin/imports/{import}/errors.csv', [ImportController::class, 'downloadErrors'])->name('admin.imports.errors');

        // Datentransfer — zentraler Im-/Export-Bereich
        Route::get('admin/data', [\App\Http\Controllers\Admin\DataTransferController::class, 'index'])->name('admin.data.index');
        Route::get('admin/data/history', [\App\Http\Controllers\Admin\DataTransferController::class, 'history'])->name('admin.data.history');
        Route::post('admin/data/export', [\App\Http\Controllers\Admin\DataTransferController::class, 'export'])->name('admin.data.export');
        Route::get('admin/data/{export}/download', [\App\Http\Controllers\Admin\DataTransferController::class, 'download'])->name('admin.data.download');
        Route::delete('admin/data/{export}', [\App\Http\Controllers\Admin\DataTransferController::class, 'destroy'])->name('admin.data.destroy');

        // Integrations-Drehscheibe: zentrale Zuordnungs-Inbox + Zuordnungs-Register (MVP-103)
        Route::get('admin/integration/inbox', [\App\Http\Controllers\Admin\IntegrationInboxController::class, 'index'])->name('admin.integration.inbox');
        // Feste Pfade VOR den {item}-Routen: sonst gilt „group“ als Eintrag (404 bei „Gruppe verwerfen“).
        Route::post('admin/integration/inbox/group/book', [\App\Http\Controllers\Admin\IntegrationInboxController::class, 'bookGroup'])->name('admin.integration.inbox.group.book');
        Route::post('admin/integration/inbox/group/dismiss', [\App\Http\Controllers\Admin\IntegrationInboxController::class, 'dismissGroup'])->name('admin.integration.inbox.group.dismiss');
        Route::post('admin/integration/inbox/{item}/assign', [\App\Http\Controllers\Admin\IntegrationInboxController::class, 'assign'])->name('admin.integration.inbox.assign');
        Route::post('admin/integration/inbox/{item}/create', [\App\Http\Controllers\Admin\IntegrationInboxController::class, 'create'])->name('admin.integration.inbox.create');
        Route::post('admin/integration/inbox/{item}/accept-remote', [\App\Http\Controllers\Admin\IntegrationInboxController::class, 'acceptRemote'])->name('admin.integration.inbox.accept-remote');
        Route::post('admin/integration/inbox/{item}/keep-local', [\App\Http\Controllers\Admin\IntegrationInboxController::class, 'keepLocal'])->name('admin.integration.inbox.keep-local');
        Route::post('admin/integration/inbox/{item}/delete-record', [\App\Http\Controllers\Admin\IntegrationInboxController::class, 'deleteRemovedRecord'])->name('admin.integration.inbox.delete-record');
        Route::post('admin/integration/inbox/{item}/dismiss', [\App\Http\Controllers\Admin\IntegrationInboxController::class, 'dismiss'])->name('admin.integration.inbox.dismiss');
        Route::post('admin/integration/inbox/{item}/accept-ownership', [\App\Http\Controllers\Admin\IntegrationInboxController::class, 'acceptOwnership'])->name('admin.integration.inbox.accept-ownership');
        Route::get('admin/integration/inbox/{item}/resend-outbox', [\App\Http\Controllers\Admin\IntegrationInboxController::class, 'resendOutboxForm'])->name('admin.integration.inbox.resend-outbox.confirm');
        Route::post('admin/integration/inbox/{item}/resend-outbox', [\App\Http\Controllers\Admin\IntegrationInboxController::class, 'resendOutbox'])->name('admin.integration.inbox.resend-outbox');
        Route::get('admin/integration/mappings', [\App\Http\Controllers\Admin\IntegrationMappingController::class, 'index'])->name('admin.integration.mappings.index');
        Route::delete('admin/integration/mappings/{reference}', [\App\Http\Controllers\Admin\IntegrationMappingController::class, 'destroy'])->name('admin.integration.mappings.destroy');

        Route::get('admin/branch-profiles', [BranchProfileController::class, 'index'])
            ->name('admin.branch-profiles.index');
        Route::post('admin/branch-profiles-import', [BranchProfileController::class, 'import'])
            ->name('admin.branch-profiles.import');
        Route::post('admin/branch-profiles/{profile}', [BranchProfileController::class, 'install'])
            ->name('admin.branch-profiles.install');
        // MVP-839: Hauptprofil wechseln, Profil deinstallieren.
        Route::post('admin/branch-profiles/{profile}/primary', [BranchProfileController::class, 'setPrimary'])
            ->name('admin.branch-profiles.primary');
        Route::post('admin/branch-profiles/{profile}/uninstall', [BranchProfileController::class, 'uninstall'])
            ->name('admin.branch-profiles.uninstall');
        // MVP-933: kundenspezifische Profilvarianten.
        Route::get('admin/branch-profile-variants/neu', [\App\Http\Controllers\Admin\BranchProfileVariantController::class, 'create'])->name('admin.branch-profile-variants.create');
        Route::post('admin/branch-profile-variants', [\App\Http\Controllers\Admin\BranchProfileVariantController::class, 'store'])->name('admin.branch-profile-variants.store');
        Route::get('admin/branch-profile-variants/{variant}', [\App\Http\Controllers\Admin\BranchProfileVariantController::class, 'edit'])->name('admin.branch-profile-variants.edit');
        Route::put('admin/branch-profile-variants/{variant}', [\App\Http\Controllers\Admin\BranchProfileVariantController::class, 'update'])->name('admin.branch-profile-variants.update');
        Route::post('admin/branch-profile-variants/{variant}/installieren', [\App\Http\Controllers\Admin\BranchProfileVariantController::class, 'install'])->name('admin.branch-profile-variants.install');
        Route::get('admin/branch-profile-variants/{variant}/export', [\App\Http\Controllers\Admin\BranchProfileVariantController::class, 'export'])->name('admin.branch-profile-variants.export');
        Route::delete('admin/branch-profile-variants/{variant}', [\App\Http\Controllers\Admin\BranchProfileVariantController::class, 'destroy'])->name('admin.branch-profile-variants.destroy');
        Route::get('admin/classifications/import/form', [ClassificationController::class, 'importForm'])
            ->name('admin.classifications.import.form');
        Route::post('admin/classifications/import', [ClassificationController::class, 'import'])
            ->name('admin.classifications.import');
        Route::post('admin/classifications/reorder/{domain}', [ClassificationController::class, 'reorder'])
            ->name('admin.classifications.reorder');
        Route::post('admin/classifications/{classification}/deactivate-default', [ClassificationController::class, 'deactivateDefault'])
            ->name('admin.classifications.deactivate-default');
        Route::post('admin/classifications/{classification}/deactivate', [ClassificationController::class, 'deactivate'])
            ->name('admin.classifications.deactivate');

        Route::resource('admin/expense-categories', ExpenseCategoryController::class)
            ->names('admin.expense-categories')
            ->parameters(['expense-categories' => 'expenseCategory'])
            ->except('show');

        Route::resource('admin/per-diem-rates', PerDiemRateController::class)
            ->names('admin.per-diem-rates')
            ->parameters(['per-diem-rates' => 'perDiemRate'])
            ->except('show');

        // Benachrichtigungsregeln (MVP-018): pro Ereignistyp eine Regel,
        // Bearbeitung als Modal. {event} ist der Enum-Wert (z. B. openIssue.assigned).
        Route::get('admin/notification-rules', [\App\Http\Controllers\Admin\NotificationRuleController::class, 'index'])
            ->name('admin.notification-rules.index');
        Route::get('admin/notification-rules/{event}/edit', [\App\Http\Controllers\Admin\NotificationRuleController::class, 'edit'])
            ->name('admin.notification-rules.edit');
        Route::put('admin/notification-rules/{event}', [\App\Http\Controllers\Admin\NotificationRuleController::class, 'update'])
            ->name('admin.notification-rules.update');

        // Ausgehende Webhooks (Feature 008): Listenseite mit Zustellprotokoll
        // + Modal-CRUD, Secret-Rotation und Test-Event. Pflege durch Admin
        // (webhook.manage). {webhook} bindet via Sqid (HasSqid).
        Route::get('admin/webhooks', [\App\Http\Controllers\Admin\WebhookEndpointController::class, 'index'])
            ->name('admin.webhooks.index');
        Route::get('admin/webhooks/create', [\App\Http\Controllers\Admin\WebhookEndpointController::class, 'create'])
            ->name('admin.webhooks.create');
        Route::post('admin/webhooks', [\App\Http\Controllers\Admin\WebhookEndpointController::class, 'store'])
            ->name('admin.webhooks.store');
        Route::get('admin/webhooks/{webhook}/edit', [\App\Http\Controllers\Admin\WebhookEndpointController::class, 'edit'])
            ->name('admin.webhooks.edit');
        Route::put('admin/webhooks/{webhook}', [\App\Http\Controllers\Admin\WebhookEndpointController::class, 'update'])
            ->name('admin.webhooks.update');
        Route::post('admin/webhooks/{webhook}/rotate-secret', [\App\Http\Controllers\Admin\WebhookEndpointController::class, 'rotateSecret'])
            ->name('admin.webhooks.rotate-secret');
        Route::post('admin/webhooks/{webhook}/test', [\App\Http\Controllers\Admin\WebhookEndpointController::class, 'test'])
            ->middleware('throttle:12,1')
            ->name('admin.webhooks.test');
        Route::delete('admin/webhooks/{webhook}', [\App\Http\Controllers\Admin\WebhookEndpointController::class, 'destroy'])
            ->name('admin.webhooks.destroy');

        // Zuschlagsregeln (Feature 005): Listenseite + Modal-CRUD,
        // Pflege durch Admin/Buchhaltung (surchargeRule.manage).
        Route::resource('admin/surcharge-rules', \App\Http\Controllers\Admin\SurchargeRuleController::class)
            ->names('admin.surcharge-rules')
            ->parameters(['surcharge-rules' => 'surchargeRule'])
            ->except('show');

        // Kostenstellen-Regeln für den Zeitexport (Rang 35): gleiche Mechanik.
        Route::resource('admin/cost-center-rules', \App\Http\Controllers\Admin\CostCenterRuleController::class)
            ->names('admin.cost-center-rules')
            ->parameters(['cost-center-rules' => 'costCenterRule'])
            ->except('show');

        // Lohnarten-Mapping + automatische Export-Lieferung (A21 · MVP-019):
        // gleiche Mechanik; Lieferkonfiguration je Profil als eigener Dialog.
        Route::get('admin/wage-type-mappings/delivery/{profile}/edit', [\App\Http\Controllers\Admin\WageTypeMappingController::class, 'editDelivery'])
            ->where('profile', '[a-z0-9_-]+')
            ->name('admin.wage-type-mappings.delivery.edit');
        Route::put('admin/wage-type-mappings/delivery/{profile}', [\App\Http\Controllers\Admin\WageTypeMappingController::class, 'updateDelivery'])
            ->where('profile', '[a-z0-9_-]+')
            ->name('admin.wage-type-mappings.delivery.update');
        Route::resource('admin/wage-type-mappings', \App\Http\Controllers\Admin\WageTypeMappingController::class)
            ->names('admin.wage-type-mappings')
            ->parameters(['wage-type-mappings' => 'wageTypeMapping'])
            ->except('show');

        // Workflow-Automatisierungen (Wenn-Dann-Regeln pro Org).
        Route::get('admin/automations', [AutomationRuleController::class, 'index'])
            ->name('admin.automations.index');
        Route::post('admin/automations', [AutomationRuleController::class, 'store'])
            ->name('admin.automations.store');
        // Vor der Show-Route, damit 'create' nicht als {automationRule} bindet.
        Route::get('admin/automations/create', [AutomationRuleController::class, 'create'])
            ->name('admin.automations.create');
        Route::get('admin/automations/{automationRule}', [AutomationRuleController::class, 'show'])
            ->name('admin.automations.show');
        Route::post('admin/automations/{automationRule}/toggle', [AutomationRuleController::class, 'toggle'])
            ->name('admin.automations.toggle');
        Route::delete('admin/automations/{automationRule}', [AutomationRuleController::class, 'destroy'])
            ->name('admin.automations.destroy');

        // Personalstamm-CSV-Import (Feature 103, MVP-537) — vor der Resource,
        // damit 'members-import' nicht als {member} gebunden wird.
        Route::get('org/members-import', [OrgMemberController::class, 'importForm'])->name('org.members.import.form');
        Route::post('org/members-import', [OrgMemberController::class, 'import'])->name('org.members.import');
        Route::get('org/members-import/template', [OrgMemberController::class, 'importTemplate'])->name('org.members.import.template');
        Route::get('org/members/{member}/austritt', [OrgMemberController::class, 'offboardDialog'])->name('org.members.offboard.dialog');
        // Arbeitsvertrag zur Unterschrift (MVP-939).
        Route::get('org/members/{member}/arbeitsvertrag', [\App\Http\Controllers\Contract\EmploymentContractController::class, 'createForMember'])->name('contracts.employment.member.create');
        Route::post('org/members/{member}/arbeitsvertrag', [\App\Http\Controllers\Contract\EmploymentContractController::class, 'storeForMember'])->name('contracts.employment.member.store');
        Route::get('personal/bewerbungen/{application}/arbeitsvertrag', [\App\Http\Controllers\Contract\EmploymentContractController::class, 'createForApplication'])->name('contracts.employment.application.create');
        Route::post('personal/bewerbungen/{application}/arbeitsvertrag', [\App\Http\Controllers\Contract\EmploymentContractController::class, 'storeForApplication'])->name('contracts.employment.application.store');
        Route::post('org/members/{member}/austritt', [OrgMemberController::class, 'offboard'])->name('org.members.offboard');
        // Digitale Personalakte (Feature 141, MVP-708): eigener hrFile-Zugriffskreis
        // (DocumentPolicy ohne Admin-Bypass); Download/Versionen/Löschen über documents.*.
        Route::get('org/members/{member}/personalakte', [\App\Http\Controllers\Hr\PersonnelFileController::class, 'index'])->name('org.members.personnel-file.index');
        Route::get('org/members/{member}/personalakte/create', [\App\Http\Controllers\Hr\PersonnelFileController::class, 'create'])->name('org.members.personnel-file.create');
        Route::post('org/members/{member}/personalakte', [\App\Http\Controllers\Hr\PersonnelFileController::class, 'store'])->name('org.members.personnel-file.store');
        Route::get('personalakte/{document}/edit', [\App\Http\Controllers\Hr\PersonnelFileController::class, 'edit'])->name('personnel-file.edit');
        Route::put('personalakte/{document}', [\App\Http\Controllers\Hr\PersonnelFileController::class, 'update'])->name('personnel-file.update');
        // Eigenauskunft („Mein Konto"): die betroffene Person liest ihre Akte.
        Route::get('account/personalakte', [\App\Http\Controllers\Hr\PersonnelFileController::class, 'mine'])->name('account.personnel-file');
        Route::post('account/personalakte/{document}/gelesen', [\App\Http\Controllers\Hr\PersonnelFileController::class, 'acknowledge'])->name('account.personnel-file.acknowledge');
        Route::get('account/personalakte/einreichen', [\App\Http\Controllers\Hr\PersonnelFileSubmissionController::class, 'form'])->name('account.personnel-file.submit-form');
        Route::post('account/personalakte/einreichen', [\App\Http\Controllers\Hr\PersonnelFileSubmissionController::class, 'store'])->name('account.personnel-file.submit');
        Route::get('personalakte/einreichungen', [\App\Http\Controllers\Hr\PersonnelFileSubmissionController::class, 'index'])->name('personnel-file.submissions.index');
        Route::get('personalakte/einreichungen/{submission}/datei', [\App\Http\Controllers\Hr\PersonnelFileSubmissionController::class, 'download'])->name('personnel-file.submissions.download');
        Route::get('personalakte/einreichungen/{submission}/annehmen', [\App\Http\Controllers\Hr\PersonnelFileSubmissionController::class, 'acceptForm'])->name('personnel-file.submissions.accept-form');
        Route::post('personalakte/einreichungen/{submission}/annehmen', [\App\Http\Controllers\Hr\PersonnelFileSubmissionController::class, 'accept'])->name('personnel-file.submissions.accept');
        Route::get('personalakte/einreichungen/{submission}/ablehnen', [\App\Http\Controllers\Hr\PersonnelFileSubmissionController::class, 'rejectForm'])->name('personnel-file.submissions.reject-form');
        Route::post('personalakte/einreichungen/{submission}/ablehnen', [\App\Http\Controllers\Hr\PersonnelFileSubmissionController::class, 'reject'])->name('personnel-file.submissions.reject');
        Route::resource('org/members', OrgMemberController::class)
            ->names('org.members')
            ->parameters(['members' => 'member'])
            ->except('show');

        // ── Arbeits-Teams (operative Einheiten, getrennt von Rechte-Gruppen) ──
        // Personal-Kapazität (MVP-940) — vor der Ressource, damit „kapazitaet“ kein Team ist.
        Route::get('teams/kapazitaet', [\App\Http\Controllers\Hr\CapacityController::class, 'index'])->name('teams.capacity');
        Route::resource('teams', TeamController::class)
            ->parameters(['teams' => 'team']);
        Route::get('teams/{team}/members/attach', [TeamController::class, 'attachMemberForm'])
            ->name('teams.members.attach.form');
        Route::post('teams/{team}/members', [TeamController::class, 'attachMember'])
            ->name('teams.members.attach');
        Route::delete('teams/{team}/members/{user}', [TeamController::class, 'detachMember'])
            ->name('teams.members.detach');

        // ── Lohn & Sozialversicherung (Personalverwaltung/Geschäftsführung) ──
        Route::get('payroll', [PayrollController::class, 'index'])->name('payroll.index');
        Route::put('payroll/settings', [PayrollController::class, 'updateSettings'])->name('payroll.settings.update');
        Route::post('payroll/minimum-wages', [PayrollController::class, 'storeMinimumWage'])->name('payroll.minimum-wages.store');
        Route::post('payroll/minimum-wages/seed', [PayrollController::class, 'seedMinimumWages'])->name('payroll.minimum-wages.seed');
        Route::post('payroll/references/import', [PayrollController::class, 'importReferences'])->name('payroll.references.import');
        Route::delete('payroll/minimum-wages/{minimumWage}', [PayrollController::class, 'destroyMinimumWage'])->name('payroll.minimum-wages.destroy');
        Route::post('payroll/raise-to-minimum', [PayrollController::class, 'raiseToMinimum'])->name('payroll.raise-to-minimum');

        // ── Chat (Kanäle, Direktnachrichten, Threads, Reaktionen, Umfragen) ──
        Route::prefix('chat')->name('chat.')->group(function (): void {
            Route::get('/', [\App\Http\Controllers\Chat\ChannelController::class, 'index'])->name('index');
            Route::post('channels', [\App\Http\Controllers\Chat\ChannelController::class, 'store'])->name('channels.store');
            Route::post('direct', [\App\Http\Controllers\Chat\ChannelController::class, 'direct'])->name('direct');
            Route::get('search', [\App\Http\Controllers\Chat\MessageController::class, 'search'])->name('search');
            Route::get('unread-count', [\App\Http\Controllers\Chat\ChannelController::class, 'unreadCount'])->name('unread');
            Route::get('channel-list', [\App\Http\Controllers\Chat\ChannelController::class, 'channelList'])->name('channel-list');
            // Projekt- und Auftragschat (MVP-1061): legt den Kanal beim ersten Öffnen an.
            Route::post('thema/{type}/{id}', [\App\Http\Controllers\Chat\SubjectChatController::class, 'open'])->whereIn('type', ['project', 'diary'])->name('subject.open');

            // Nachrichten-/Poll-Aktionen auf einzelnen Nachrichten (literal vor {channel}).
            Route::put('messages/{message}', [\App\Http\Controllers\Chat\MessageController::class, 'update'])->name('messages.update');
            Route::delete('messages/{message}', [\App\Http\Controllers\Chat\MessageController::class, 'destroy'])->name('messages.destroy');
            Route::get('messages/{message}', [\App\Http\Controllers\Chat\MessageController::class, 'show'])->name('messages.show');
            Route::get('messages/{message}/replies', [\App\Http\Controllers\Chat\MessageController::class, 'replies'])->name('messages.replies');
            // Schreib-Aktionen gedrosselt (Spam-/DoS-Schutz durch authentifizierte Nutzer), ein Budget für alle.
            Route::middleware('throttle:240,1,chat-write')->group(function (): void {
                Route::post('messages/{message}/pin', [\App\Http\Controllers\Chat\MessageController::class, 'pin'])->name('messages.pin');
                Route::post('messages/{message}/react', [\App\Http\Controllers\Chat\ReactionController::class, 'toggle'])->name('messages.react');
                Route::post('messages/{message}/forward', [\App\Http\Controllers\Chat\MessageController::class, 'forward'])->name('messages.forward');
                Route::post('messages/{message}/star', [\App\Http\Controllers\Chat\MessageController::class, 'star'])->name('messages.star');
                Route::post('messages/{message}/remind', [\App\Http\Controllers\Chat\MessageController::class, 'remind'])->name('messages.remind');
                Route::post('polls/{poll}/vote', [\App\Http\Controllers\Chat\PollController::class, 'vote'])->name('polls.vote');
            });

            // Kanalbezogen.
            Route::get('{channel}', [\App\Http\Controllers\Chat\ChannelController::class, 'index'])->name('show');
            Route::put('{channel}', [\App\Http\Controllers\Chat\ChannelController::class, 'update'])->name('channels.update');
            Route::delete('{channel}', [\App\Http\Controllers\Chat\ChannelController::class, 'destroy'])->name('channels.destroy');
            Route::post('{channel}/join', [\App\Http\Controllers\Chat\ChannelController::class, 'join'])->name('channels.join');
            Route::post('{channel}/leave', [\App\Http\Controllers\Chat\ChannelController::class, 'leave'])->name('channels.leave');
            Route::post('{channel}/invite', [\App\Http\Controllers\Chat\ChannelController::class, 'invite'])->name('channels.invite');
            Route::post('{channel}/read', [\App\Http\Controllers\Chat\ChannelController::class, 'markRead'])->name('channels.read');
            Route::get('{channel}/messages', [\App\Http\Controllers\Chat\MessageController::class, 'index'])->name('messages.index');
            Route::post('{channel}/messages', [\App\Http\Controllers\Chat\MessageController::class, 'store'])->middleware('throttle:120,1')->name('messages.store');
            Route::get('{channel}/pinned', [\App\Http\Controllers\Chat\MessageController::class, 'pinned'])->name('messages.pinned');
            Route::post('{channel}/polls', [\App\Http\Controllers\Chat\PollController::class, 'store'])->name('polls.store');
        });

        // ── Rechteverwaltung (Rollen, Gruppen, Permissions, Mitgliederzuweisung) ──
        // Alle Routen sind über das Gate 'manage-access' bzw. die UserGroupPolicy
        // gesichert. Sichtbar im Admin-Menü ist der Bereich nur für Nutzer, die
        // entweder Plattform-Admin sind oder die Permission `access.manage` haben.
        Route::prefix('admin/access')->name('admin.access.')->group(function (): void {
            Route::get('/', AccessHubController::class)->name('index');

            Route::get('permissions', [AccessPermissionController::class, 'index'])->name('permissions.index');

            Route::resource('roles', AccessRoleController::class)
                ->parameters(['roles' => 'role'])
                ->except('show');

            Route::resource('groups', AccessUserGroupController::class)
                ->parameters(['groups' => 'group']);
            Route::get('groups/{group}/members/attach', [AccessUserGroupController::class, 'attachMemberForm'])
                ->name('groups.members.attach.form');
            Route::post('groups/{group}/members', [AccessUserGroupController::class, 'attachMember'])
                ->name('groups.members.attach');
            Route::delete('groups/{group}/members/{user}', [AccessUserGroupController::class, 'detachMember'])
                ->name('groups.members.detach');

            // Rollen- und Rechteänderungen (MVP-1302): eigenes Recht, auch ohne access.manage.
            Route::get('audit', [\App\Http\Controllers\Admin\Access\AccessAuditController::class, 'index'])->name('audit');

            Route::get('members', [AccessMemberController::class, 'index'])->name('members.index');
            Route::get('members/{member}/edit', [AccessMemberController::class, 'edit'])->name('members.edit');
            Route::put('members/{member}', [AccessMemberController::class, 'update'])->name('members.update');
        });

        Route::resource('qualifications', QualificationController::class)->except('show');

        // ── Schichttypen (HTML CRUD, Admin) ─────────────────────────────────────
        Route::get('shift-types', [ShiftTypeController::class, 'index'])->name('shift-types.index');
        Route::get('shift-types/create', [ShiftTypeController::class, 'create'])->name('shift-types.create');
        Route::post('shift-types', [ShiftTypeController::class, 'htmlStore'])->name('shift-types.store');
        Route::get('shift-types/{shiftType}/edit', [ShiftTypeController::class, 'edit'])->name('shift-types.edit');
        Route::put('shift-types/{shiftType}', [ShiftTypeController::class, 'htmlUpdate'])->name('shift-types.update');
        Route::delete('shift-types/{shiftType}', [ShiftTypeController::class, 'htmlDestroy'])->name('shift-types.destroy');

        // ── Geplante Schichten (HTML, Admin) ────────────────────────────────────
        Route::get('scheduled-shifts/{shift}/edit', [ScheduledShiftController::class, 'edit'])->name('scheduled-shifts.edit');
        Route::put('scheduled-shifts/{shift}', [ScheduledShiftController::class, 'update'])->name('scheduled-shifts.update');
        Route::delete('scheduled-shifts/{shift}', [ScheduledShiftController::class, 'destroy'])->name('scheduled-shifts.destroy');

        // ── Schichtplan ─────────────────────────────────────────────────────────
        Route::prefix('schedule')->name('schedule.')->group(function () {
            Route::get('/', [ScheduleController::class, 'index'])->name('index');
            // JSON-API for Alpine.js (accepts ?view=week|month&date=YYYY-MM-DD&user=ID)
            Route::post('/shifts', [ScheduleController::class, 'store'])->name('shifts.store');
            Route::put('/shifts/{shift}', [ScheduleController::class, 'update'])->name('shifts.update');
            Route::delete('/shifts/{shift}', [ScheduleController::class, 'destroy'])->name('shifts.destroy');
            Route::patch('/shifts/{shift}/publish', [ScheduleController::class, 'publish'])->name('shifts.publish');
            Route::patch('/shifts/{shift}/confirm', [ScheduleController::class, 'confirm'])->name('shifts.confirm');
            // Besetzungsvorschläge (Feature 007)
            Route::get('/suggest', [ScheduleController::class, 'suggest'])->name('suggest');
            // Verfügbarkeiten & Wunschdienste – Self-Service (Feature 007)
            Route::get('/availability', [AvailabilityController::class, 'index'])->name('availability.index');
            Route::post('/availability/windows', [AvailabilityController::class, 'storeWindow'])->name('availability.windows.store');
            Route::put('/availability/windows/{window}', [AvailabilityController::class, 'updateWindow'])->name('availability.windows.update');
            Route::delete('/availability/windows/{window}', [AvailabilityController::class, 'destroyWindow'])->name('availability.windows.destroy');
            Route::post('/availability/desired', [AvailabilityController::class, 'storeDesired'])->name('availability.desired.store');
            Route::put('/availability/desired/{desired}', [AvailabilityController::class, 'updateDesired'])->name('availability.desired.update');
            Route::delete('/availability/desired/{desired}', [AvailabilityController::class, 'destroyDesired'])->name('availability.desired.destroy');
            // Schichttausch mit Freigabe (Feature 007)
            Route::get('/exchanges', [ShiftExchangeController::class, 'index'])->name('exchanges.index');
            Route::get('/exchanges/create', [ShiftExchangeController::class, 'create'])->name('exchanges.create');
            Route::post('/exchanges', [ShiftExchangeController::class, 'store'])->name('exchanges.store');
            Route::patch('/exchanges/{exchange}/accept', [ShiftExchangeController::class, 'accept'])->name('exchanges.accept');
            Route::patch('/exchanges/{exchange}/cancel', [ShiftExchangeController::class, 'cancel'])->name('exchanges.cancel');
            Route::get('/exchanges/{exchange}/approve-form', [ShiftExchangeController::class, 'approveForm'])->name('exchanges.approve-form');
            Route::patch('/exchanges/{exchange}/approve', [ShiftExchangeController::class, 'approve'])->name('exchanges.approve');
            Route::patch('/exchanges/{exchange}/reject', [ShiftExchangeController::class, 'reject'])->name('exchanges.reject');
            // Shift types
            Route::post('/types', [ShiftTypeController::class, 'store'])->name('types.store');
            Route::put('/types/{shiftType}', [ShiftTypeController::class, 'update'])->name('types.update');
            Route::delete('/types/{shiftType}', [ShiftTypeController::class, 'destroy'])->name('types.destroy');
            // Import wizard
            Route::get('/import', [ScheduleImportController::class, 'show'])->name('import');
            Route::post('/import/preview', [ScheduleImportController::class, 'preview'])->name('import.preview');
            Route::post('/import/confirm', [ScheduleImportController::class, 'confirm'])->name('import.confirm');
        });

        Route::get('push/vapid', [PushSubscriptionController::class, 'vapid'])->name('push.vapid');
        Route::post('push/subscribe', [PushSubscriptionController::class, 'store'])->name('push.subscribe');
        Route::delete('push/unsubscribe', [PushSubscriptionController::class, 'destroy'])->name('push.unsubscribe');

        Route::get('profile/api-tokens', [ApiTokenController::class, 'index'])->name('profile.api-tokens.index');
        Route::get('profile/api-tokens/create', [ApiTokenController::class, 'create'])->middleware('reauth')->name('profile.api-tokens.create');
        // MCP-Zustimmung (MVP-1065): wie ein neuer Token nur nach frischer Anmeldung.
        Route::get('oauth/authorize', [\App\Http\Controllers\Mcp\McpOAuthController::class, 'authorize'])->middleware('reauth')->name('mcp.oauth.authorize');
        Route::post('oauth/authorize', [\App\Http\Controllers\Mcp\McpOAuthController::class, 'approve'])->middleware('reauth')->name('mcp.oauth.approve');
        Route::post('profile/api-tokens', [ApiTokenController::class, 'store'])->middleware('reauth')->name('profile.api-tokens.store');
        Route::delete('profile/api-tokens/{id}', [ApiTokenController::class, 'destroy'])
            ->where('id', '[A-Za-z0-9]+')
            ->name('profile.api-tokens.destroy');
    });
});
