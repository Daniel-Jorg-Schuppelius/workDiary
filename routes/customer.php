<?php
/*
 * Created on   : Sat May 30 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : customer.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

use App\Http\Controllers\CustomerPortal\{AssetController, BillingController, DashboardController, DiaryController, DiaryDetailController, DocumentController, InvitationController, InvoiceController, LoginController, OpenIssueController, PasswordResetController, PhotoConfirmationController, ProtocolPdfController, TimeEntryController, TwoFactorChallengeController, TwoFactorController};
use Illuminate\Support\Facades\Route;

/**
 * Customer-Portal (Rolle `kunde`). Eigener Guard `customer` mit dediziertem
 * Provider (siehe App\Auth\CustomerUserProvider). Interne Routen sind durch
 * die Provider-Trennung technisch nicht erreichbar.
 */
Route::prefix('customer-portal')->name('customer.')->group(function (): void {
    Route::get('/login', [LoginController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [LoginController::class, 'login'])->middleware('throttle:login')->name('login.attempt');
    Route::post('/logout', [LoginController::class, 'logout'])->name('logout');
    // Vorschau als Kunde beenden (Phase 153, MVP-1229): ohne auth:customer, damit das Ende auch
    // nach Ablauf oder Deaktivierung des Kontos erreichbar bleibt; CSRF über den Web-Stack.
    Route::post('/vorschau-beenden', [\App\Http\Controllers\Customer\CustomerPortalPreviewController::class, 'stop'])->name('preview.stop');

    // Einladungs-Annahme (MVP-510): einmaliger, befristeter Link zur
    // Passwortvergabe — bewusst ohne Session/Guard, neutral bei Fehlern.
    Route::get('/invitation/{token}', [InvitationController::class, 'show'])
        ->middleware('throttle:30,1')->name('invitation.show');
    Route::post('/invitation/{token}', [InvitationController::class, 'store'])
        ->middleware('throttle:6,1')->name('invitation.accept');

    // Passwort vergessen (MVP-1096): nur aktive Zugänge, Antwort neutral,
    // Limiter je Adresse und IP wie intern. Der Link ist signiert, befristet
    // und an den Passwortstand gebunden — kein gespeicherter Token.
    Route::get('/passwort-vergessen', [PasswordResetController::class, 'request'])->name('password.request');
    Route::post('/passwort-vergessen', [PasswordResetController::class, 'email'])
        ->middleware('throttle:password-forgot')->name('password.email');
    Route::get('/passwort-zuruecksetzen/{user}', [PasswordResetController::class, 'show'])
        ->middleware('throttle:30,1')->name('password.reset');
    Route::post('/passwort-zuruecksetzen/{user}', [PasswordResetController::class, 'update'])
        ->middleware('throttle:6,1')->name('password.update');

    // Zweiter Login-Schritt (Zwei-Faktor): session-basiert, kein auth-Guard.
    Route::get('/two-factor-challenge', [TwoFactorChallengeController::class, 'create'])->name('two-factor.login');
    Route::post('/two-factor-challenge', [TwoFactorChallengeController::class, 'store'])->middleware('throttle:login')->name('two-factor.login.attempt');
    Route::post('/two-factor-challenge/email', [TwoFactorChallengeController::class, 'email'])->middleware('throttle:login')->name('two-factor.login.email');
    Route::post('/two-factor-challenge/webauthn/options', [TwoFactorChallengeController::class, 'webauthnOptions'])->name('two-factor.login.webauthn.options');
    Route::post('/two-factor-challenge/webauthn', [TwoFactorChallengeController::class, 'webauthnVerify'])->middleware('throttle:login')->name('two-factor.login.webauthn');

    // Fallakte-PDF über signierten, kurzlebigen Link (Rang 54): teilbar ohne
    // Portal-Session — Schutz ausschließlich über die 24-h-Signatur, Inhalt
    // strikt kundensichtbar.
    Route::get('/diary/{diary}/pdf', [DiaryDetailController::class, 'pdf'])->name('diary.pdf');

    // Anwesenheitsnachweis-PDF (Feature 098): signierter 24-h-Link, Muster wie
    // die Fallakte — bewusst außerhalb des auth-Guards, Inhalt strikt kundensichtbar.
    Route::get('/billing/statement/{statement}/pdf', [BillingController::class, 'pdf'])->name('billing.pdf');

    // E-Mail-Änderung bestätigen (MVP-712): signierter 24-h-Link an die NEUE
    // Adresse — ohne Session wie die Einladungsannahme, ungültig → neutral 404.
    Route::get('/profile/email/confirm/{user}', [\App\Http\Controllers\CustomerPortal\ProfileController::class, 'confirmEmailChange'])
        ->middleware(['signed', 'throttle:30,1'])->name('profile.email.confirm');

    Route::middleware(['auth:customer', 'two-factor.setup:customer'])->group(function (): void {
        Route::get('/', DashboardController::class)->name('dashboard');
        // Hilfe (MVP-959): Themen je freigegebenem Bereich.
        Route::get('/hilfe', [\App\Http\Controllers\CustomerPortal\HelpController::class, 'index'])->name('help.index');
        // Suche über die freigegebenen Bereiche (MVP-1019).
        Route::get('/suche', [\App\Http\Controllers\CustomerPortal\SearchController::class, 'index'])->middleware('throttle:60,1')->name('search');
        Route::get('/hilfe/{topic}', [\App\Http\Controllers\CustomerPortal\HelpController::class, 'show'])->where('topic', 'customer-portal\.[a-z-]+')->name('help.show');

        // Bereichsfreigaben (MVP-511): jede Fachroute hängt hinter dem
        // zentralen Capability-Gate — nicht Freigegebenes antwortet 404,
        // auch bei direkten URLs. Die objektbezogenen Sichtbarkeits-Gates
        // (customer_visible, OpenIssueVisibility, …) bleiben zusätzlich aktiv.
        Route::middleware('portal.capability:diary')->group(function (): void {
            Route::get('/diary', [DiaryController::class, 'index'])->name('diary.index');
            // Auftragsdetail read-only (Rang 54) + Foto-Bestätigung/-Beanstandung (Rang 55).
            Route::get('/diary/{diary}', [DiaryDetailController::class, 'show'])->name('diary.show');
            Route::get('/diary/{diary}/photos/{attachment}', [PhotoConfirmationController::class, 'show'])->name('diary.photos.show');
            Route::post('/diary/{diary}/photos/{attachment}/confirm', [PhotoConfirmationController::class, 'confirm'])->name('diary.photos.confirm');
            Route::post('/diary/{diary}/photos/{attachment}/complain', [PhotoConfirmationController::class, 'complain'])->name('diary.photos.complain');
            // Unterschriebene, kundensichtbare Protokolle als PDF (Phase 137, E17).
            Route::get('/diary/{diary}/protocols/{protocol}/pdf', [ProtocolPdfController::class, 'diary'])->name('diary.protocols.pdf');
            // Abnahme eines zur Prüfung eingereichten Protokolls (MVP-1572).
            Route::get('/diary/{diary}/protocols/{protocol}/abnahme', [\App\Http\Controllers\CustomerPortal\ProtocolAcceptanceController::class, 'showDiary'])->name('diary.protocols.accept');
            Route::post('/diary/{diary}/protocols/{protocol}/abnahme', [\App\Http\Controllers\CustomerPortal\ProtocolAcceptanceController::class, 'signDiary'])
                ->middleware('throttle:12,1')->name('diary.protocols.accept.sign');
            Route::post('/diary/{diary}/protocols/{protocol}/abnahme/ablehnen', [\App\Http\Controllers\CustomerPortal\ProtocolAcceptanceController::class, 'rejectDiary'])
                ->middleware('throttle:12,1')->name('diary.protocols.accept.reject');
        });

        Route::middleware('portal.capability:time_entries')->group(function (): void {
            Route::get('/time-entries', [TimeEntryController::class, 'index'])->name('time-entries.index');
        });

        // Auswertungen (Phase 154, MVP-1242): eigene Freigabe; Abschnitte folgen den Freigaben der Bereiche.
        Route::middleware('portal.capability:insights')->group(function (): void {
            Route::get('/auswertungen', [\App\Http\Controllers\CustomerPortal\InsightsController::class, 'index'])->name('insights.index');
        });

        Route::middleware('portal.capability:invoices')->group(function (): void {
            Route::get('/invoices', [InvoiceController::class, 'index'])->name('invoices.index');
            // Belegdatei des Buchhaltungsprogramms (MVP-1118), nur aus der eigenen Liste.
            Route::get('/invoices/external/{source}/{key}', [InvoiceController::class, 'external'])
                ->where(['source' => '[a-z0-9_-]+', 'key' => '[A-Za-z0-9_-]+'])
                ->name('invoices.external');
            // Rechnungsdokument (MVP-1097): dasselbe PDF wie intern, nur Ausgestelltes.
            Route::get('/invoices/{invoice}/pdf', [InvoiceController::class, 'pdf'])->name('invoices.pdf');
            // Rechnungsbegründende Unterlagen der E-Rechnung (Feature 196), nur eingefrorene.
            Route::get('/invoices/{invoice}/unterlagen/{document}', [InvoiceController::class, 'supportingDocument'])->name('invoices.supporting-documents.download');
            // Abrechnungskonto (Feature 098): Monatsübersicht + Monatsdetail, nur
            // für Kunden mit aktivem Konto-Modus-Abrechnungsprofil (sonst 404).
            Route::get('/billing', [BillingController::class, 'index'])->name('billing.index');
            Route::get('/billing/{year}/{month}', [BillingController::class, 'show'])
                ->whereNumber('year')->whereNumber('month')->name('billing.show');
        });

        // Online-Terminbuchung (Feature 087): Slots anfragen, nie direkt buchen.
        Route::middleware('portal.capability:appointments')->group(function (): void {
            Route::get('/appointments', [\App\Http\Controllers\CustomerPortal\AppointmentController::class, 'index'])->name('appointments.index');
            Route::post('/appointments', [\App\Http\Controllers\CustomerPortal\AppointmentController::class, 'store'])
                ->middleware('throttle:12,1')->name('appointments.store');
            Route::post('/appointments/{appointmentRequest}/cancel', [\App\Http\Controllers\CustomerPortal\AppointmentController::class, 'cancel'])->name('appointments.cancel');
            Route::post('/appointments/{appointmentRequest}/proposal/accept', [\App\Http\Controllers\CustomerPortal\AppointmentController::class, 'acceptProposal'])->name('appointments.proposal.accept');
            Route::post('/appointments/{appointmentRequest}/proposal/decline', [\App\Http\Controllers\CustomerPortal\AppointmentController::class, 'declineProposal'])->name('appointments.proposal.decline');
        });

        Route::middleware('portal.capability:open_issues')->group(function (): void {
            Route::get('/open-issues', [OpenIssueController::class, 'index'])->name('open-issues.index');
        });

        Route::middleware('portal.capability:tickets')->group(function (): void {
            // Bekannte Fehler (Feature 065, MVP-156): read-only Known Errors
            // (status=known_error + visibility=customer, org-gescopt); gehören
            // zum Helpdesk und damit zur Freigabe „Tickets“ (Phase 137, E16).
            Route::get('/known-errors', [\App\Http\Controllers\CustomerPortal\KnownErrorController::class, 'index'])->name('known-errors.index');
            // Portal-Tickets (Feature 065, MVP-160): nur eigene, nur public.
            Route::get('/tickets', [\App\Http\Controllers\Helpdesk\Portal\TicketController::class, 'index'])->name('tickets.index');
            Route::post('/tickets', [\App\Http\Controllers\Helpdesk\Portal\TicketController::class, 'store'])->name('tickets.store');
            Route::get('/tickets/{ticket}', [\App\Http\Controllers\Helpdesk\Portal\TicketController::class, 'show'])->name('tickets.show');
            // Anhang-Download (W5.1): gleiche Scope-Grenze wie die Ticket-Ansicht,
            // Pfade nur aus der DB — Sicherheitsmuster wie customer.documents.download.
            Route::get('/tickets/{ticket}/attachments/{attachment}/download', [\App\Http\Controllers\Helpdesk\Portal\TicketController::class, 'downloadAttachment'])->name('tickets.attachments.download');
            Route::post('/tickets/{ticket}/reply', [\App\Http\Controllers\Helpdesk\Portal\TicketController::class, 'reply'])->name('tickets.reply');
            Route::post('/tickets/{ticket}/accept', [\App\Http\Controllers\Helpdesk\Portal\TicketController::class, 'accept'])->name('tickets.accept');
            Route::post('/tickets/{ticket}/reopen', [\App\Http\Controllers\Helpdesk\Portal\TicketController::class, 'reopen'])->name('tickets.reopen');
            Route::post('/tickets/{ticket}/rate', [\App\Http\Controllers\Helpdesk\Portal\TicketController::class, 'rate'])->name('tickets.rate');
            // Portal-Bestellstrecke Servicekatalog (Feature 065, MVP-154): nur
            // portal-sichtbare Einträge, Bestellung friert Snapshots ein.
            Route::get('/catalog', [\App\Http\Controllers\Helpdesk\Portal\CatalogController::class, 'index'])->name('catalog.index');
            Route::get('/catalog/{item}', [\App\Http\Controllers\Helpdesk\Portal\CatalogController::class, 'show'])->name('catalog.show');
            Route::post('/catalog/{item}/order', [\App\Http\Controllers\Helpdesk\Portal\CatalogController::class, 'order'])->name('catalog.order');
            // Anfrage statt Bestellung (MVP-1077): Kundeneingang mit Upload-Feldern,
            // Ticket und Fulfillment erst nach angenommenem Angebot.
            Route::get('/catalog/{item}/anfrage', [\App\Http\Controllers\Helpdesk\Portal\CatalogController::class, 'requestForm'])
                ->middleware('portal.capability:intakes')->name('catalog.request');
            Route::post('/catalog/{item}/anfrage', [\App\Http\Controllers\Helpdesk\Portal\CatalogController::class, 'request'])
                ->middleware(['portal.capability:intakes', 'throttle:12,1'])->name('catalog.request.store');
        });

        Route::middleware('portal.capability:claims')->group(function (): void {
            // Reklamationsstatus + Nachreichungen (Feature 072, MVP-256).
            Route::get('/claims', [\App\Http\Controllers\Claims\Portal\ClaimPortalController::class, 'index'])->name('claims.index');
            Route::get('/claims/{claim}', [\App\Http\Controllers\Claims\Portal\ClaimPortalController::class, 'show'])->name('claims.show');
            Route::post('/claims/{claim}/nachreichung', [\App\Http\Controllers\Claims\Portal\ClaimPortalController::class, 'addNote'])->name('claims.note');
        });

        Route::middleware('portal.capability:returns')->group(function (): void {
            // Retourenanmeldung (MVP-935).
            Route::get('/ruecksendung', [\App\Http\Controllers\Claims\Portal\ReturnRequestController::class, 'create'])->name('returns.create');
            Route::post('/ruecksendung', [\App\Http\Controllers\Claims\Portal\ReturnRequestController::class, 'store'])->name('returns.store');
            Route::get('/ruecksendung/{rma}/label/{shipment}', [\App\Http\Controllers\Claims\Portal\ReturnRequestController::class, 'label'])->name('returns.label');
        });

        Route::middleware('portal.capability:rentals')->group(function (): void {
            // Verleihvorgänge + Übergabebestätigung (Feature 073, MVP-263/269).
            Route::get('/rentals', [\App\Http\Controllers\Rental\Portal\RentalPortalController::class, 'index'])->name('rentals.index');
            Route::get('/rentals/{rental}', [\App\Http\Controllers\Rental\Portal\RentalPortalController::class, 'show'])->name('rentals.show');
            Route::post('/rentals/{rental}/uebergabe/{report}/bestaetigen', [\App\Http\Controllers\Rental\Portal\RentalPortalController::class, 'confirm'])->name('rentals.confirm');
        });

        // Verleih-Anfrage (Feature 073, MVP-714): eigene Capability (Default-
        // Deny), zweiphasig — der Kunde fragt an, die Leitung entscheidet.
        // Eigener Pfad, damit /rentals/{rental} (Sqid-Binding) nicht greift.
        Route::middleware('portal.capability:rental_requests')->group(function (): void {
            Route::get('/wohnungen', [\App\Http\Controllers\Rental\Portal\HousingPortalController::class, 'index'])->name('housing.index');
            Route::post('/wohnungen', [\App\Http\Controllers\Rental\Portal\HousingPortalController::class, 'store'])->middleware('throttle:12,1')->name('housing.store');
            Route::post('/wohnungen/{tenancy}/zuruecknehmen', [\App\Http\Controllers\Rental\Portal\HousingPortalController::class, 'withdraw'])->name('housing.withdraw');
            Route::get('/rental-requests', [\App\Http\Controllers\Rental\Portal\RentalRequestController::class, 'index'])->name('rentals.requests.index');
            Route::post('/rental-requests', [\App\Http\Controllers\Rental\Portal\RentalRequestController::class, 'store'])
                ->middleware('throttle:12,1')->name('rentals.requests.store');
            Route::post('/rental-requests/{rentalRequest}/withdraw', [\App\Http\Controllers\Rental\Portal\RentalRequestController::class, 'withdraw'])->name('rentals.requests.withdraw');
            // Online-Vorauszahlung der Direktbuchung (MVP-1515).
            Route::post('/rental-requests/{rentalRequest}/bezahlen', [\App\Http\Controllers\Rental\Portal\RentalRequestController::class, 'pay'])
                ->middleware('throttle:12,1')->name('rentals.requests.pay');
        });

        Route::middleware('portal.capability:assets')->group(function (): void {
            // Objektakte read-only (Rang 50): eigene Objekte des Kunden.
            Route::get('/assets', [AssetController::class, 'index'])->name('assets.index');
            Route::get('/assets/{asset}', [AssetController::class, 'show'])->name('assets.show');
            Route::get('/assets/{asset}/protocols/{protocol}/pdf', [ProtocolPdfController::class, 'asset'])->name('assets.protocols.pdf');
            Route::get('/assets/{asset}/protocols/{protocol}/abnahme', [\App\Http\Controllers\CustomerPortal\ProtocolAcceptanceController::class, 'showAsset'])->name('assets.protocols.accept');
            Route::post('/assets/{asset}/protocols/{protocol}/abnahme', [\App\Http\Controllers\CustomerPortal\ProtocolAcceptanceController::class, 'signAsset'])
                ->middleware('throttle:12,1')->name('assets.protocols.accept.sign');
            Route::post('/assets/{asset}/protocols/{protocol}/abnahme/ablehnen', [\App\Http\Controllers\CustomerPortal\ProtocolAcceptanceController::class, 'rejectAsset'])
                ->middleware('throttle:12,1')->name('assets.protocols.accept.reject');
        });

        Route::middleware('portal.capability:queries')->group(function (): void {
            // Rückfragen/Kommentare (MVP-512): eigene Capability, erweitert nur
            // freigegebene Bereiche — Subjects prüft die zentrale Allowlist.
            Route::get('/queries', [\App\Http\Controllers\CustomerPortal\QueryController::class, 'index'])->name('queries.index');
            Route::get('/queries/create', [\App\Http\Controllers\CustomerPortal\QueryController::class, 'create'])->name('queries.create');
            Route::post('/queries', [\App\Http\Controllers\CustomerPortal\QueryController::class, 'store'])
                ->middleware('throttle:portal-query')->name('queries.store');
            Route::post('/queries/{query}/withdraw', [\App\Http\Controllers\CustomerPortal\QueryController::class, 'withdraw'])->name('queries.withdraw');
            // Anhang-Download (MVP-712): gleiche Scope-Grenze wie die Liste,
            // Pfade nur aus der DB — Sicherheitsmuster wie customer.tickets.attachments.download.
            Route::get('/queries/{query}/attachments/{attachment}/download', [\App\Http\Controllers\CustomerPortal\QueryController::class, 'downloadAttachment'])->name('queries.attachments.download');
        });

        // Phase 206: Änderungsmeldungen (Feature 218, MVP-2071): eigene Capability (Default-Deny).
        // Eine Meldung ändert nie den Stamm; jede Meldung nur mit frischer Anmeldung (Anschrift und Kontakt
        // lenken Rechnungen und den Rückruf vor einer Bankänderung um). Feste Pfade vor {kind}.
        Route::middleware('portal.capability:change_requests')->controller(\App\Http\Controllers\CustomerPortal\ChangeRequestController::class)->group(function (): void {
            Route::get('/aenderungen', 'index')->name('changes.index');
            Route::post('/aenderungen/bank_account', 'storeBank')->middleware(['throttle:6,1', 'reauth:customer'])->name('changes.store-bank');
            Route::post('/aenderungen/{changeRequest}/zurueckziehen', 'withdraw')->middleware('throttle:12,1')->name('changes.withdraw');
            Route::post('/aenderungen/{kind}', 'store')->whereIn('kind', ['address', 'shipping_address', 'contact', 'contact_persons'])
                ->middleware(['throttle:6,1', 'reauth:customer'])->name('changes.store');
        });

        // Anfragen und Aufträge (Feature 162, MVP-1074–1077): eigene Capability
        // (Default-Deny). Feste Pfade vor /anfragen/{intake}.
        Route::middleware('portal.capability:intakes')->controller(\App\Http\Controllers\CustomerPortal\IntakeController::class)->group(function (): void {
            Route::get('/anfragen', 'index')->name('intakes.index');
            Route::get('/anfragen/neu', 'create')->name('intakes.create');
            Route::post('/anfragen', 'store')->middleware('throttle:12,1')->name('intakes.store');
            Route::get('/anfragen/nachreichen', 'uploadForm')->name('intakes.upload');
            Route::post('/anfragen/nachreichen', 'uploadStore')->middleware('throttle:30,1')->name('intakes.upload.store');
            Route::get('/anfragen/{intake}', 'show')->name('intakes.show');
            Route::post('/anfragen/{intake}/dateien', 'filesStore')->middleware('throttle:30,1')->name('intakes.files.store');
            Route::get('/anfragen/{intake}/dateien/{attachment}', 'download')->name('intakes.files.download');
            Route::post('/anfragen/{intake}/antwort', 'reply')->middleware('throttle:30,1')->name('intakes.reply');
            Route::post('/anfragen/{intake}/zuruecknehmen', 'withdraw')->name('intakes.withdraw');
            Route::post('/anfragen/{intake}/angebot', 'decideQuote')->middleware('throttle:12,1')->name('intakes.quote.decide');
            // Upload-Kanal (MVP-1078): Link öffnen, Hochgeladenes übernehmen.
            Route::post('/anfragen/{intake}/upload-link', 'openUploadLink')->middleware('throttle:12,1')->name('intakes.upload-link');
            Route::post('/anfragen/{intake}/upload-link/abholen', 'syncUploadLink')->middleware('throttle:6,1')->name('intakes.upload-link.sync');
        });
        // Druckfreigabe des Kunden (MVP-1076): Datei samt Prüfsumme und Parametern.
        Route::middleware('portal.capability:intakes')->controller(\App\Http\Controllers\Print\Portal\PrintApprovalController::class)->group(function (): void {
            Route::get('/anfragen/{intake}/druckdaten', 'file')->name('intakes.print-file');
            Route::post('/anfragen/{intake}/druckfreigabe', 'decide')->middleware('throttle:12,1')->name('intakes.print-approval');
        });

        // „Meine Abos" (Feature 152, Prozesse 6): Bestand der Abos des Kunden und
        // seiner Endkunden — ohne Preise, Einkauf und Rechnungsbezüge; Modul-Gate
        // module.reselling hängt an der Capability.
        Route::middleware('portal.capability:subscriptions')->group(function (): void {
            Route::get('/subscriptions', [\App\Http\Controllers\Reselling\Portal\SubscriptionController::class, 'index'])->name('subscriptions.index');
            Route::get('/subscriptions/{subscription}', [\App\Http\Controllers\Reselling\Portal\SubscriptionController::class, 'show'])->name('subscriptions.show');
        });

        // Kundenvereinbarungen (Feature 157, MVP-822): eigene AVV-/NDA-Fassungen
        // mit Stand; Dateien und Abschlussnachweis nur für freigegebene,
        // vollständig unterzeichnete Fassungen. Modul-Gate module.contracts
        // hängt an der Capability.
        Route::middleware('portal.capability:agreements')->controller(\App\Http\Controllers\Contract\Portal\AgreementController::class)->group(function (): void {
            Route::get('/vereinbarungen', 'index')->name('agreements.index');
            Route::get('/vereinbarungen/{revision}/nachweis', 'certificate')->name('agreements.certificate');
            Route::get('/vereinbarungen/{revision}/paket', 'package')->name('agreements.package');
            Route::get('/vereinbarungen/{revision}/datei/{item}', 'file')->whereNumber('item')->name('agreements.file');
        });

        Route::middleware('portal.capability:documents')->group(function (): void {
            // Freigegebene Dokumente (Welle D — Dokument-Spiegelung): NUR fürs
            // Kundenportal freigegebene Dokumente des eigenen Kunden, sicherer
            // Download hinter dem Portal-Guard.
            Route::get('/documents', [DocumentController::class, 'index'])->name('documents.index');
            Route::get('/documents/{document}/download/{version?}', [DocumentController::class, 'download'])->name('documents.download');
        });

        // Phase 206: Feature 218 (MVP-2072/2073) — „Was steht an“, Stufenbalken, Rückruf,
        // Unterlagen-Checkliste und Freigaben; je Fläche eine Capability (Default-Deny).
        Route::get('/was-steht-an', [\App\Http\Controllers\CustomerPortal\PortalFlowController::class, 'agenda'])
            ->middleware('portal.capability:agenda')->name('agenda.index');
        Route::get('/stand', [\App\Http\Controllers\CustomerPortal\PortalFlowController::class, 'progress'])
            ->middleware('portal.capability:progress')->name('progress.index');
        Route::middleware('portal.capability:callbacks')->group(function (): void {
            Route::get('/rueckruf', [\App\Http\Controllers\CustomerPortal\PortalFlowController::class, 'callback'])->name('callback.create');
            Route::post('/rueckruf', [\App\Http\Controllers\CustomerPortal\PortalFlowController::class, 'storeCallback'])
                ->middleware('throttle:5,60')->name('callback.store');
        });
        Route::middleware('portal.capability:document_requests')->group(function (): void {
            Route::get('/unterlagen', [\App\Http\Controllers\CustomerPortal\PortalChecklistController::class, 'index'])->name('checklist.index');
            Route::post('/unterlagen/{position}', [\App\Http\Controllers\CustomerPortal\PortalChecklistController::class, 'upload'])
                ->middleware('throttle:30,1')->name('checklist.upload');
        });
        Route::middleware('portal.capability:approvals')->controller(\App\Http\Controllers\CustomerPortal\PortalApprovalController::class)->group(function (): void {
            Route::get('/freigaben', 'index')->name('approvals.index');
            Route::get('/freigaben/{approval}/datei', 'file')->name('approvals.file');
            Route::post('/freigaben/{approval}/freigeben', 'approve')->middleware('throttle:12,1')->name('approvals.approve');
            Route::post('/freigaben/{approval}/frage', 'ask')->middleware('throttle:12,1')->name('approvals.ask');
        });
        // Ende Phase 206: Feature 218

        // Profil + E-Mail-Selbständerung (MVP-712).
        Route::get('/profile', [\App\Http\Controllers\CustomerPortal\ProfileController::class, 'show'])->name('profile.show');
        // Wie intern (ProfileController::update): Adresswechsel nur mit frischer Anmeldung.
        Route::post('/profile/email', [\App\Http\Controllers\CustomerPortal\ProfileController::class, 'requestEmailChange'])
            ->middleware(['throttle:6,1', 'reauth:customer'])->name('profile.email.request');

        // Farbschema (Phase 154, MVP-1241): Kopfzeilen-Umschalter (PUT, JSON) und Profilkarte (POST).
        Route::match(['put', 'post'], '/farbschema', [\App\Http\Controllers\CustomerPortal\ProfileController::class, 'updateTheme'])
            ->middleware('throttle:30,1')->name('theme.update');

        // Passwort ändern (Phase 153, MVP-1233): freiwillig aus dem Profil und als Pflicht nach einem Startpasswort.
        Route::get('/passwort-aendern', [\App\Http\Controllers\CustomerPortal\PasswordController::class, 'edit'])->name('password.change');
        Route::post('/passwort-aendern', [\App\Http\Controllers\CustomerPortal\PasswordController::class, 'update'])
            ->middleware('throttle:6,1')->name('password.change.update');

        // Passwortbestätigung vor Anmeldemittel-Änderungen — Ziel von `reauth:customer`.
        Route::get('/passwort-bestaetigen', [\App\Http\Controllers\Auth\ConfirmPasswordController::class, 'show'])->name('password.confirm');
        Route::post('/passwort-bestaetigen', [\App\Http\Controllers\Auth\ConfirmPasswordController::class, 'store'])
            ->middleware('throttle:6,1')->name('password.confirm.store');

        // 2FA-Selbstverwaltung.
        Route::get('/two-factor', [TwoFactorController::class, 'show'])->name('2fa.show');
        Route::post('/two-factor', [TwoFactorController::class, 'enable'])->name('2fa.enable');
        Route::post('/two-factor/confirm', [TwoFactorController::class, 'confirm'])->name('2fa.confirm');
        Route::post('/two-factor/recovery-codes', [TwoFactorController::class, 'regenerateRecoveryCodes'])->name('2fa.recovery');
        Route::post('/two-factor/email', [TwoFactorController::class, 'enableEmail'])->name('2fa.email.enable');
        Route::post('/two-factor/email/resend', [TwoFactorController::class, 'resendEmailCode'])->name('2fa.email.resend');
        Route::post('/two-factor/email/confirm', [TwoFactorController::class, 'confirmEmail'])->name('2fa.email.confirm');
        // Passkey überlebt Passwort-Reset und Zugangs-Widerruf: Registrierung
        // nur mit frischer Anmeldung (Sicherheitsaudit 2026-09-17, authflow-1).
        Route::post('/two-factor/webauthn/options', [TwoFactorController::class, 'webauthnOptions'])->middleware('reauth:customer')->name('2fa.webauthn.options');
        Route::post('/two-factor/webauthn', [TwoFactorController::class, 'webauthnRegister'])->middleware('reauth:customer')->name('2fa.webauthn.register');
        Route::delete('/two-factor/credential/{credential}', [TwoFactorController::class, 'removeCredential'])->name('2fa.credential.destroy');
        Route::delete('/two-factor', [TwoFactorController::class, 'disable'])->name('2fa.disable');
    });

    // Kundenschulungen (Feature 149, MVP-742): Default-Deny — sichtbar sind
    // nur freigegebene Kurse mit ausdrücklicher Zielgruppe `customer`; ohne Lernmodul 404.
    // Seit MVP-1236 zusätzlich Bereichsfreigabe `learning` je Kunde.
    Route::middleware(['auth:customer', 'two-factor.setup:customer', 'requires-feature:module.lms,hidden', 'portal.capability:learning'])->group(function (): void {
        Route::get('/schulungen', [\App\Http\Controllers\Learning\Portal\PortalLearningController::class, 'index'])->name('learning.index');
        Route::post('/schulungen/{course}/einschreiben', [\App\Http\Controllers\Learning\Portal\PortalLearningController::class, 'enroll'])->name('learning.enroll');
        Route::post('/schulungen/{course}/buchen', [\App\Http\Controllers\Learning\Portal\PortalLearningController::class, 'requestBooking'])->name('learning.book');
        Route::get('/schulungen/{course}/vorschau', [\App\Http\Controllers\Learning\Portal\PortalLearningController::class, 'preview'])->name('learning.preview');
        Route::get('/schulungen/{enrollment}', [\App\Http\Controllers\Learning\Portal\PortalLearningController::class, 'show'])->name('learning.show');
        Route::post('/schulungen/{enrollment}/einheiten/{unit}/erledigt', [\App\Http\Controllers\Learning\Portal\PortalLearningController::class, 'completeUnit'])->name('learning.units.complete');
        Route::get('/schulungen/{enrollment}/einheiten/{unit}/medien/fassung/{rendition}', [\App\Http\Controllers\Learning\Portal\PortalLearningController::class, 'renditionMedia'])->name('learning.units.rendition');
        Route::get('/schulungen/{enrollment}/einheiten/{unit}/medien/{attachment}', [\App\Http\Controllers\Learning\Portal\PortalLearningController::class, 'unitMedia'])->name('learning.units.media');
        Route::post('/schulungen/{enrollment}/einheiten/{unit}/medien/{attachment}/fortschritt', [\App\Http\Controllers\Learning\Portal\PortalLearningController::class, 'videoProgress'])->middleware('throttle:60,1')->name('learning.units.video-progress');
    });

});
