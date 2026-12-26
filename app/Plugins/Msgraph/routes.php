<?php
/*
 * Created on   : Sun Jul 12 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : routes.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

use App\Plugins\Msgraph\Http\Controllers\MsgraphAdminController;
use Illuminate\Support\Facades\Route;

/**
 * Plugin-eigene Routen (MVP-328, Bauturbo A8): Admin-Panel + OAuth-
 * Verbindungsflow. Admin-Berechtigung wird im Controller geprüft; der
 * OAuth-Callback läuft in der eingeloggten Sitzung (state ist org- UND
 * sitzungsgebunden). Kein öffentlicher Endpunkt — rein ausgehendes Publish.
 */
// Plan-/Modul-Gate wie in den Kern-Routen (Sicherheitsscan 2026-08-23,
// S-55): dieselben Namenspräfixe (customers.*, invoices.*, assets.*) sind
// in config/plans.php einem Modul zugeordnet — die Plugin-Routen liefen
// bisher daran vorbei, ein gesperrtes Modul blieb über sie erreichbar.
Route::middleware(['web', 'auth', 'access.new', \App\Http\Middleware\EnforcePlanModules::class])->group(function (): void {
    Route::get('admin/msgraph', [MsgraphAdminController::class, 'index'])->name('admin.msgraph.index');

    // OAuth-Verbindung: eine je Organisation.
    Route::post('admin/msgraph/oauth/start', [MsgraphAdminController::class, 'startOAuth'])->name('admin.msgraph.oauth.start');
    Route::get('admin/msgraph/oauth/callback', [MsgraphAdminController::class, 'oauthCallback'])->name('admin.msgraph.oauth.callback');
    Route::post('admin/msgraph/disconnect', [MsgraphAdminController::class, 'disconnect'])->name('admin.msgraph.disconnect');

    // Tenantweite Freigabe (v2-Admin-Consent): kein Token-Tausch, Callback
    // wertet nur das Ergebnis aus; die Callback-URI muss in der Entra-App
    // als Redirect registriert sein.
    Route::post('admin/msgraph/adminconsent/start', [MsgraphAdminController::class, 'startAdminConsent'])->name('admin.msgraph.adminconsent.start');
    Route::get('admin/msgraph/adminconsent/callback', [MsgraphAdminController::class, 'adminConsentCallback'])->name('admin.msgraph.adminconsent.callback');

    // Ziel-Kalender + manuelles Publish (auditierte Admin-Vorgänge).
    Route::post('admin/msgraph/calendar', [MsgraphAdminController::class, 'selectCalendar'])->name('admin.msgraph.calendar.store');
    Route::post('admin/msgraph/publish', [MsgraphAdminController::class, 'publish'])->name('admin.msgraph.publish');
});

// ── Kontakt-Push (Feature 102, Schnitt D) ───────────────────────────────
// Fünfter Grant (Contacts.ReadWrite); Push-Button sitzt in der Kundenakte
// (Slot 'customer-show.actions'), die Verbindung im Msgraph-Admin-Panel.
Route::middleware(['web', 'auth', 'access.new', \App\Http\Middleware\EnforcePlanModules::class])->group(function (): void {
    Route::post('admin/msgraph/contacts/oauth/start', [\App\Plugins\Msgraph\Http\Controllers\MsgraphContactsController::class, 'startOAuth'])->name('admin.msgraph.contacts.oauth.start');
    Route::get('admin/msgraph/contacts/oauth/callback', [\App\Plugins\Msgraph\Http\Controllers\MsgraphContactsController::class, 'oauthCallback'])->name('admin.msgraph.contacts.oauth.callback');
    Route::post('admin/msgraph/contacts/disconnect', [\App\Plugins\Msgraph\Http\Controllers\MsgraphContactsController::class, 'disconnect'])->name('admin.msgraph.contacts.disconnect');
    Route::post('customers/{customer}/msgraph/contact', [\App\Plugins\Msgraph\Http\Controllers\MsgraphContactsController::class, 'push'])->name('customers.msgraph.contact.push');
});

// ── Free/Busy im Termin-Dialog (Feature 102, C2) ────────────────────────
Route::middleware(['web', 'auth', 'access.new', \App\Http\Middleware\EnforcePlanModules::class])
    ->get('msgraph/availability', \App\Plugins\Msgraph\Http\Controllers\MsgraphAvailabilityController::class)
    ->name('msgraph.availability');

// ── To-Do-Sync (Feature 102, Schnitt E) ─────────────────────────────────
// Sechster Grant (Tasks.ReadWrite); Listen-Zuordnungen im Msgraph-Admin-Panel.
Route::middleware(['web', 'auth', 'access.new', \App\Http\Middleware\EnforcePlanModules::class])->group(function (): void {
    Route::post('admin/msgraph/tasks/oauth/start', [\App\Plugins\Msgraph\Http\Controllers\MsgraphTasksController::class, 'startOAuth'])->name('admin.msgraph.tasks.oauth.start');
    Route::get('admin/msgraph/tasks/oauth/callback', [\App\Plugins\Msgraph\Http\Controllers\MsgraphTasksController::class, 'oauthCallback'])->name('admin.msgraph.tasks.oauth.callback');
    Route::post('admin/msgraph/tasks/disconnect', [\App\Plugins\Msgraph\Http\Controllers\MsgraphTasksController::class, 'disconnect'])->name('admin.msgraph.tasks.disconnect');
    Route::post('admin/msgraph/tasks/links', [\App\Plugins\Msgraph\Http\Controllers\MsgraphTasksController::class, 'storeLink'])->name('admin.msgraph.tasks.links.store');
    Route::delete('admin/msgraph/tasks/links/{link}', [\App\Plugins\Msgraph\Http\Controllers\MsgraphTasksController::class, 'destroyLink'])->name('admin.msgraph.tasks.links.destroy');
});

// ── OneNote-Übernahme (Feature 155, MVP-815) ────────────────────────────
// Eigener, nur lesender Grant (Notes.Read); erst nach Einschalten in den
// Plugin-Einstellungen verbindbar. Die Übernahme startet im Einstieg „Wissen“.
Route::middleware(['web', 'auth', 'access.new', \App\Http\Middleware\EnforcePlanModules::class])->group(function (): void {
    Route::post('admin/msgraph/onenote/oauth/start', [\App\Plugins\Msgraph\Http\Controllers\MsgraphOneNoteController::class, 'startOAuth'])->name('admin.msgraph.onenote.oauth.start');
    Route::get('admin/msgraph/onenote/oauth/callback', [\App\Plugins\Msgraph\Http\Controllers\MsgraphOneNoteController::class, 'oauthCallback'])->name('admin.msgraph.onenote.oauth.callback');
    Route::post('admin/msgraph/onenote/disconnect', [\App\Plugins\Msgraph\Http\Controllers\MsgraphOneNoteController::class, 'disconnect'])->name('admin.msgraph.onenote.disconnect');
});

// ── Graph-Mail-Versand (Feature 102) ────────────────────────────────────
// Eigener Grant (Mail.Send), getrennt von Kalender/Intake/Backup; die
// Verbindung wird im Msgraph-Admin-Panel verwaltet.
Route::middleware(['web', 'auth', 'access.new', \App\Http\Middleware\EnforcePlanModules::class])->group(function (): void {
    Route::post('admin/msgraph/mail/oauth/start', [\App\Plugins\Msgraph\Http\Controllers\MsgraphMailController::class, 'startOAuth'])->name('admin.msgraph.mail.oauth.start');
    Route::get('admin/msgraph/mail/oauth/callback', [\App\Plugins\Msgraph\Http\Controllers\MsgraphMailController::class, 'oauthCallback'])->name('admin.msgraph.mail.oauth.callback');
    Route::post('admin/msgraph/mail/disconnect', [\App\Plugins\Msgraph\Http\Controllers\MsgraphMailController::class, 'disconnect'])->name('admin.msgraph.mail.disconnect');
    Route::post('admin/msgraph/mail/settings', [\App\Plugins\Msgraph\Http\Controllers\MsgraphMailController::class, 'storeSettings'])->name('admin.msgraph.mail.settings');
    // Direkter Test-Versand über die Graph-Verbindung (umgeht MAIL_MAILER/Failover);
    // throttle wie bei den anderen „Verbindung testen"-Routen.
    Route::post('admin/msgraph/mail/test', [\App\Plugins\Msgraph\Http\Controllers\MsgraphMailController::class, 'sendTest'])->middleware('throttle:6,1')->name('admin.msgraph.mail.test');
});

// ── Cloud-Dokumenteingang (Feature 080, MVP-354) ────────────────────────
// Eigener LESENDER Intake-Flow, getrennt von der Kalender-Verbindung.
Route::middleware(['web', 'auth', 'access.new', \App\Http\Middleware\EnforcePlanModules::class])->group(function (): void {
    Route::post('admin/cloud-intake/microsoft/oauth/start', [\App\Plugins\Msgraph\Http\Controllers\MsgraphIntakeController::class, 'startOAuth'])->name('admin.cloud-intake.microsoft.oauth.start');
    Route::get('admin/cloud-intake/microsoft/oauth/callback', [\App\Plugins\Msgraph\Http\Controllers\MsgraphIntakeController::class, 'oauthCallback'])->name('admin.cloud-intake.microsoft.oauth.callback');
});

// Graph-Change-Notification: sessionlos ('api'), Validierung + clientState im
// Controller; reines Aufwecksignal (Cursor-Lauf bleibt maßgeblich).
Route::middleware(['api', 'throttle:webhook-ingest'])
    ->post('api/webhooks/msgraph-intake', \App\Plugins\Msgraph\Http\Controllers\MsgraphIntakeWebhookController::class)
    ->name('api.webhooks.msgraph-intake');

// Generischer Graph-Webhook (Feature 102, Folgeausbau): Zwei-Wege-Kalender,
// To-Do-Listen, Graph-Postfächer — Zuordnung über subscriptionId+clientState.
Route::middleware(['api', 'throttle:webhook-ingest'])
    ->post('api/webhooks/msgraph', \App\Plugins\Msgraph\Http\Controllers\MsgraphChangeWebhookController::class)
    ->name('api.webhooks.msgraph');

// ── Cloud-Backupziel (Feature 017 Phase 32, MVP-363) ────────────────────
// Systemweiter OAuth-Flow (Plattform-Admin, Policy im Controller);
// eigene Verbindung + Schreib-Scopes, getrennt vom Dokumenteingang.
Route::middleware(['web', 'auth', 'access.new', \App\Http\Middleware\EnforcePlanModules::class])->group(function (): void {
    Route::post('admin/backup-targets/microsoft/oauth/start', [\App\Plugins\Msgraph\Http\Controllers\MsgraphBackupTargetController::class, 'startOAuth'])->name('admin.backup-targets.microsoft.oauth.start');
    Route::get('admin/backup-targets/microsoft/oauth/callback', [\App\Plugins\Msgraph\Http\Controllers\MsgraphBackupTargetController::class, 'oauthCallback'])->name('admin.backup-targets.microsoft.oauth.callback');
});

// ── Mailclient (Feature 209) ─────────────────────────────────────────────
// Benutzergebundene Postfach-Anmeldung (MVP-2036); `mailclient.*` fällt unter
// das Modul-Gate des Mailclients, das Verwaltungsrecht prüft der Controller.
Route::middleware(['web', 'auth', 'access.new', \App\Http\Middleware\EnforcePlanModules::class])->group(function (): void {
    Route::post('mail/accounts/{account}/msgraph/connect', [\App\Plugins\Msgraph\MailClient\MsgraphMailboxAuthorizationController::class, 'start'])->name('mailclient.msgraph.oauth.start');
    Route::get('mail/msgraph/oauth/callback', [\App\Plugins\Msgraph\MailClient\MsgraphMailboxAuthorizationController::class, 'callback'])->name('mailclient.msgraph.oauth.callback');
});
