<?php
/*
 * Created on   : Tue Dec 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : config.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

/*
 | SendHelp: Abruf der im Supportdienst SendHelpWeb erfassten Zeiten über dessen
 | Schnittstelle /api/v1/anbindung. Eingehängt vom SendHelpServiceProvider unter
 | `plugins.sendhelp`. ENV nur als Fallback (Tests/Konsole).
 */
return [
    'enabled' => env('SENDHELP_ENABLED', false),
    // Adresse der Webübersicht (z. B. https://hilfe.example.org) — ohne /api.
    'base_url' => env('SENDHELP_BASE_URL'),
    // Schlüssel der Anbindung (SendHelp: Verwaltung → Anbindungen).
    'api_key' => env('SENDHELP_API_KEY'),
    // Wenn false, werden importierte Zeiten nie als abrechenbar markiert.
    'default_billable' => (bool) env('SENDHELP_DEFAULT_BILLABLE', true),
    // Beginn für Zeiten, bei denen SendHelp nur die Dauer kennt.
    'default_start' => env('SENDHELP_DEFAULT_START', '08:00'),
    // Benutzer, dem importierte Zeiten zugeordnet werden (sonst Org-Owner / erster Benutzer).
    'default_user_id' => env('SENDHELP_DEFAULT_USER_ID'),
    // Einbenutzer-Modus: Einträge ohne zuordenbaren Betreuer auf den Standard-Benutzer buchen.
    'single_user_mode' => (bool) env('SENDHELP_SINGLE_USER_MODE', false),
    // Stammdaten verknüpfter Kunden nach SendHelp übertragen (workDiary führt sie).
    'push_customers' => (bool) env('SENDHELP_PUSH_CUSTOMERS', true),
    // Termine der Betreuer als Fremdtermine nach SendHelp übertragen.
    'publish_calendar' => (bool) env('SENDHELP_PUBLISH_CALENDAR', true),
    // Termine aus SendHelp als Vorschläge in den Integrations-Eingang legen.
    'import_calendar' => (bool) env('SENDHELP_IMPORT_CALENDAR', true),
    // Wie viele Tage im Voraus ein Termin aus SendHelp zum Vorschlag wird.
    'calendar_import_days' => (int) env('SENDHELP_CALENDAR_IMPORT_DAYS', 30),
    // Offene Meldungen aus SendHelp als Aufgaben anlegen (nur der Verweis, nie der Text).
    'import_reports' => (bool) env('SENDHELP_IMPORT_REPORTS', true),
];
