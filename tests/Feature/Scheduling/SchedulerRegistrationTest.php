<?php
/*
 * Created on   : Wed Jul 08 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SchedulerRegistrationTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace Tests\Feature\Scheduling;

use App\Scheduling\SchedulerRegistrar;
use App\Settings\SettingScope;
use App\Support\Setting;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Regressionstest MVP-180: Die Registry-Migration darf das Verhalten
 * von Standardinstallationen NICHT ändern. Die Soll-Liste ist der
 * eingefrorene Stand der früheren routes/console.php-Einträge
 * (Kommando → [Cron-Ausdruck, onOneServer, withoutOverlapping]). Seit der
 * Leistungsanalyse 2026-11-02 (perf-01) tragen Takt-Kadenzen einen festen
 * Minutenversatz aus dem Job-Key; die Ausdrücke hier sind der Stand danach.
 */
class SchedulerRegistrationTest extends TestCase {
    use RefreshDatabase;

    protected function setUp(): void {
        parent::setUp();
        // Der eingefrorene Stand umfasst die Plugin-Jobs: Vorprüfung aus, damit
        // das Ergebnis nicht am Memo von PluginBinding aus einem früheren
        // App-Start ohne Tabelle hängt (Befund 2026-11-12).
        config(['scheduler.skip_inactive_plugins' => false]);
        \App\Scheduling\PluginBinding::reset();
    }

    /** @var array<string, array{0: string, 1: bool, 2: bool}> */
    private const array EXPECTED = [
        // Neu mit MVP-177 (kein Alt-Eintrag): Selbstüberwachung.
        'scheduler:watchdog' => ['0 * * * *', true, true],
        // Neu mit MVP-058 (kein Alt-Eintrag): Betriebsaufgaben-Sync.
        // Neu mit Feature 072 (MVP-255): Reklamations-Fristeneskalation.
        'claims:escalate' => ['15 7 * * *', true, true],
        // Projekt-Sollzeiten gegen gebuchte Zeit (Feature 194, MVP-1468).
        'projects:check-time-targets' => ['10 6 * * *', true, true],
        // Abonnierte iCal-Kalender (MVP-1516), stündlich mit Versatz.
        'ical:sync' => ['30 * * * *', true, true],
        // Unbezahlte Direktbuchungen im Verleih (MVP-1515), Fünf-Minuten-Takt mit Versatz.
        'rental:expire-prepayments' => ['3,8,13,18,23,28,33,38,43,48,53,58 * * * *', true, true],
        // Umfragen im festen Abstand (MVP-1293).
        'surveys:send-scheduled' => ['30 9 * * *', true, true],
        'operations:scan' => ['34 * * * *', true, true],
        // Neu mit MVP-1095: Sendungsverfolgung offener Versandaufträge.
        'shipping:track' => ['34 * * * *', true, true],
        // Neu mit MVP-054 (kein Alt-Eintrag): Update-Check (Opt-in-Gate im Command).
        'updates:check' => ['30 6 * * *', true, true],
        // Neuigkeiten-Rail (Opt-in-Gate im Command; externer Abruf nie im Web-Request).
        'news-feed:refresh' => ['26,56 * * * *', true, true],
        // Neu mit Bauturbo A17 (MVP-335): täglicher GoBD-Integritätsnachweis.
        'audit:verify' => ['30 2 * * *', true, true],
        // Vollaudit 2026-07 (H10/H13/N17): E-Mail-Eingang, Domain-Sync/-Events,
        // zyklische Inventur — liefen vorher nie automatisch.
        'mail:poll' => ['4,9,14,19,24,29,34,39,44,49,54,59 * * * *', true, true],
        // Mailclient-Abgleich (Feature 209, MVP-2038).
        'mailclient:sync' => ['4,9,14,19,24,29,34,39,44,49,54,59 * * * *', true, true],
        'mailclient:prune-draft-uploads' => ['35 3 * * *', true, true],
        'mailclient:prune-cache' => ['38 3 * * *', true, true],
        'mailclient:sent-copies' => ['4,9,14,19,24,29,34,39,44,49,54,59 * * * *', true, true],
        'mailclient:send-scheduled' => ['* * * * *', true, true],
        'mailclient:prune-migrations' => ['41 3 * * *', true, true],
        'mailclient:end-delegations' => ['54 * * * *', true, true],
        'domain:sync' => ['40 4 * * *', true, true],
        'domain:sync-prices' => ['50 4 * * *', true, true],
        'domain:events' => ['20,50 * * * *', true, true],
        'inventory:cycle-counts' => ['50 5 * * 1', true, true],
        'inventory:expiring-lots' => ['10 6 * * *', true, true],
        // MVP-836: Demo-Organisationen nach Aufbewahrungsfrist (No-Op ohne DEMO_RETENTION_DAYS).
        'demo:prune' => ['40 3 * * *', true, true],
        // Neu mit MVP-461: wöchentlicher Offene-Zeiten-Digest an die Buchhaltung.
        'finance:open-times-digest' => ['40 6 * * 1', true, true],
        // Leitungsbericht (Feature 184): montags 06:30.
        'reports:management-digest' => ['30 6 * * 1', true, true],
        // Neu mit MVP-1110: täglicher Hinweis auf zuzuordnende Rechnungseingänge.
        'incoming-invoices:digest' => ['20 8 * * *', true, true],
        // Neu mit MVP-1835: Mailtexte nach Frist leeren, gemerkte Dateien ohne Treffer löschen.
        'incoming-invoices:cleanup' => ['55 3 * * *', true, true],
        // Neu mit MVP-1111: Übergaben des Rechnungseingangs wiederholen.
        'incoming-invoices:transfer' => ['12 * * * *', true, true],
        'archive:run' => ['0 3 * * *', true, true],
        'plans:purge' => ['30 3 * * *', true, true],
        // Feature 165 (MVP-1188): Umfangsabgleich bei bewusst begrenzten Organisationen.
        'scope:reconcile' => ['40 8 * * *', true, true],
        'privacy:deadlines' => ['0 6 * * *', true, true],
        // Feature 153 (MVP-770): Suchindex-Abgleich im Betriebsfenster.
        'search:reconcile' => ['50 21 * * *', true, true],
        'location:purge-points' => ['45 3 * * *', true, true],
        'location:close-stale-visits' => ['17 * * * *', true, true], // MVP-1186
        'integration:purge-inbox' => ['0 4 * * *', true, true],
        // MVP-1907: Outbox-Einträge mit verlorenem Zustelljob.
        'integration:report-stalled-outbox' => ['20 7 * * *', true, true],
        'chat:send-reminders' => ['* * * * *', false, true],
        'chat:send-scheduled' => ['* * * * *', false, true],
        // Feature 149 (MVP-749): liegengebliebene Lernsitzungen beenden —
        // ohne diesen Kehraus liefe eine Sitzung nach geschlossenem Browser
        // weiter und würde als riesige Spanne in die Zeitkonten gebucht.
        'learning:close-stale-sessions' => ['10,25,40,55 * * * *', true, true],
        // Feature 149 (LTI 1.3): Schlüsseltausch nach Frist, Nonce-Kehraus.
        'learning:lti-rotate-keys' => ['50 3 * * *', true, true],
        'learning:lti-prune-nonces' => ['5 4 * * *', true, true],
        // Teil-Uploads (MVP-1265).
        // Papierkorb der Wissensseiten (Feature 191, MVP-1664).
        'knowledge-pages:empty-trash' => ['10 4 * * *', true, true],
        // Phase 206: Pflichtlektüre mit Frist, Wissens-Radar (Feature 191, MVP-2077/2078).
        'knowledge-pages:remind-readings' => ['25 7 * * *', true, true],
        'knowledge-sources:fetch' => ['25 5 * * *', true, true],
        'uploads:prune-chunks' => ['15 4 * * *', true, true],
        // MVP-803: Abend-Erinnerung bei offener Stempelung.
        'attendance:remind-open' => ['0 19 * * *', true, true],
        'attendance:close-open' => ['7,22,37,52 * * * *', true, true],
        // MVP-1550: gespeicherte Gleitzeitsalden.
        'flex:recompute' => ['40 2 * * *', true, true],
        'recurrence:generate' => ['30 4 * * *', true, true],
        'events:dispatch-reminders' => ['2,7,12,17,22,27,32,37,42,47,52,57 * * * *', true, true],
        'events:check-certificates' => ['0 6 * * *', true, true],
        'events:materialize-recurrences' => ['0 2 * * *', true, true],
        'plugin:healthcheck --no-fail' => ['8 * * * *', true, true],
        // Vollscan 2026-08-23 (J1/J2): Hinweisgeber-Fristen/Aufbewahrung/Scan und
        // Helpdesk-Polling waren in der Doku versprochen, aber nie registriert.
        'whistleblowing:deadlines' => ['42 * * * *', true, true],
        'whistleblowing:retention-review' => ['40 4 * * *', true, true],
        'whistleblowing:scan' => ['1,6,11,16,21,26,31,36,41,46,51,56 * * * *', true, true],
        // Neu mit MVP-795: Quarantäne-Freigabe der Bewerbungsunterlagen
        // (Vollscan 2026-09-15, Befund P6-46).
        'recruiting:scan-uploads' => ['5,20,35,50 * * * *', true, true],
        // Neu 2026-10-05: abgelaufene Stellenanzeigen auf „abgelaufen“ setzen.
        'recruiting:expire-postings' => ['50 2 * * *', true, true],
        'zammad:sync' => ['9,24,39,54 * * * *', true, true],
        'github:sync' => ['14 * * * *', true, true],
        'gitlab:sync' => ['5 * * * *', true, true],
        'model:prune' => ['50 3 * * *', true, true],
        // Plugin-Review 2026-08: Bereinigung quittierter/alter Plugin-Fehler.
        'model:prune --model=App\\Models\\PluginError' => ['40 3 * * *', true, true],
        'remote:sync-sessions' => ['16 * * * *', true, true],
        'toggl:import' => ['39 * * * *', true, true],
        'toggl:push' => ['14 * * * *', true, true],
        // Phase 137 (E21): API-Import wie Toggl.
        'kimai:import' => ['22 * * * *', true, true],
        'clockify:import' => ['24 * * * *', true, true],
        'clockify:push' => ['14 * * * *', true, true],
        'openproject:import' => ['24 * * * *', true, true],
        'todoist:sync' => ['9 * * * *', true, true],
        // Neu mit Phase 157: Aufgabenimporte Jira und Asana.
        'jira:sync' => ['11,26,41,56 * * * *', true, true],
        'jira:sync --full' => ['40 3 * * *', true, true],
        'asana:sync' => ['4,19,34,49 * * * *', true, true],
        'asana:sync --full' => ['50 3 * * *', true, true],
        'glpi:sync' => ['14,29,44,59 * * * *', true, true],
        'glpi:sync --full' => ['22 5 * * *', true, true],
        'freescout:sync' => ['11,26,41,56 * * * *', true, true],
        'freescout:sync --full' => ['12 5 * * *', true, true],
        'leantime:sync' => ['13,28,43,58 * * * *', true, true],
        'leantime:sync --full' => ['2 5 * * *', true, true],
        'taiga:sync' => ['13,28,43,58 * * * *', true, true],
        'taiga:sync --full' => ['52 4 * * *', true, true],
        'plane:sync' => ['14,29,44,59 * * * *', true, true],
        'plane:sync --full' => ['55 5 * * *', true, true],
        'kanboard:sync' => ['11,26,41,56 * * * *', true, true],
        'kanboard:sync --full' => ['25 5 * * *', true, true],
        'vikunja:sync' => ['2,17,32,47 * * * *', true, true],
        'vikunja:sync --full' => ['25 4 * * *', true, true],
        'firefly:sync' => ['29 * * * *', true, true],
        'prestashop:sync' => ['8,23,38,53 * * * *', true, true],
        'prestashop:sync --full' => ['40 4 * * *', true, true],
        'shopware:sync' => ['8,23,38,53 * * * *', true, true],
        'shopware:sync --full' => ['30 4 * * *', true, true],
        'woocommerce:sync' => ['11,26,41,56 * * * *', true, true],
        'woocommerce:sync --full' => ['20 4 * * *', true, true],
        'redmine:sync' => ['6,21,36,51 * * * *', true, true],
        'redmine:sync --full' => ['10 4 * * *', true, true],
        'gitea:sync' => ['3,18,33,48 * * * *', true, true],
        'gitea:sync --full' => ['0 4 * * *', true, true],
        // Neu mit Feature 095: Calendly-Termin-Backfill (Polling/Reconciliation).
        'calendly:backfill' => ['10 * * * *', true, true],
        // Neu mit MVP-122: DATEV-Online — Belegbilder und EXTF-Importe.
        'datev-online:sync' => ['40 2 * * *', true, true],
        // Neu mit Feature 080 (MVP-359): Cloud-Dokumenteingang-Delta-Lauf.
        'cloud-intake:wake' => ['1,6,11,16,21,26,31,36,41,46,51,56 * * * *', true, true],
        'cloud-intake:sync' => ['2,17,32,47 * * * *', true, true],
        // MVP-1078: Upload-Links der Kundeneingänge.
        'customer-intakes:sync-uploads' => ['5,20,35,50 * * * *', true, true],
        // Neu mit Feature 066 (MVP-734): Peppol-Eingang beim Access-Point-Provider.
        'peppol:receive' => ['24 * * * *', true, true],
        // Neu mit Feature 017 Phase 32 (MVP-364/365): Cloud-Backup + Verify.
        'workdiary:backup:run' => ['30 1 * * *', true, true],
        'workdiary:backup:verify' => ['30 3 * * 6', true, true],
        // Geplanter Restore-Test (MVP-1204): monatlich am 1.
        'workdiary:backup:restore-test' => ['30 2 1 * *', true, true],
        // Neu mit Bauturbo A9 (MVP-329): CardDAV-Kontakt-Lese-Sync.
        'carddav:sync' => ['23 * * * *', true, true],
        // Kalender-Publish-Reconciliation (MS365-Integrationsplan 2026-08, S2):
        // täglicher Voll-Publish; Einzeltermine weiterhin ereignisgetrieben.
        'caldav:publish' => ['35 4 * * *', true, true],
        'caldav:import' => ['33 * * * *', true, true],
        'sevdesk:pull-vouchers' => ['5 5 * * *', true, true],
        // Kontakt-Rückweg bei „Buchhaltung führt“ (MVP-1502).
        'sevdesk:pull-contacts' => ['33 * * * *', true, true],
        'easybill:pull-contacts' => ['15 * * * *', true, true],
        'accounting:pull-vouchers --plugin=invoiceninja' => ['20 * * * *', true, true],
        'accounting:pull-vouchers --plugin=akaunting' => ['44 * * * *', true, true],
        // Belegspiegel easybill, JTL-Wawi und InvoicePlane (MVP-1490).
        'accounting:pull-vouchers --plugin=easybill' => ['16 * * * *', true, true],
        'accounting:pull-vouchers --plugin=jtl_wawi' => ['41 * * * *', true, true],
        'accounting:pull-vouchers --plugin=invoiceplane' => ['42 * * * *', true, true],
        'msgraph:publish' => ['45 4 * * *', true, true],
        'google-calendar:publish' => ['55 4 * * *', true, true],
        'google-calendar:import' => ['15 * * * *', true, true],
        // MS365-Plan §8: Graph-Subscription-Anlage/-Renewal (Sender-Seite).
        'msgraph:subscriptions' => ['20 4 * * *', true, true],
        // Audit 2026-08 (W4.4): Google-Drive-Push-Kanäle. Google-Kanäle laufen
        // ~24 h und lassen sich nicht verlängern → dreimal täglich neu anlegen.
        'google-drive:subscriptions' => ['35 */8 * * *', true, true],
        // Feature 102 Schnitt E: Microsoft-To-Do-Abgleich (Todoist-Muster).
        'msgraph:todo-sync' => ['56 * * * *', true, true],
        // Feature 102 C3: Zwei-Wege-Kalender-Rückimport (Opt-in two_way).
        'msgraph:calendar-import' => ['29 * * * *', true, true],
        'openproject:push' => ['20 * * * *', true, true],
        'workdiary:backup:check-restore' => ['0 5 * * *', true, true],
        'maintenance:scan-due' => ['30 5 * * *', true, true],
        'notifications:scan-deadlines' => ['51 * * * *', true, true],
        'org:offboard-due' => ['10 0 * * *', true, true],
        'travel-logs:lock-due' => ['20 0 * * *', true, true],
        // Phase 206 (MVP-2057): Tageskurzfassung, je Person zur eigenen Uhrzeit.
        'work-queue:send-digests' => ['9,24,39,54 * * * *', true, true],
        'tickets:scan-sla-breaches' => ['1,6,11,16,21,26,31,36,41,46,51,56 * * * *', true, true],
        'lexoffice:sync-contacts' => ['19 * * * *', true, true],
        'lexoffice:sync-articles' => ['44 * * * *', true, true],
        'lexoffice:sync-vouchers' => ['44 * * * *', true, true],
        // Täglicher Volllauf je Kontakt (perf-05); stündlich läuft nur noch der Änderungsfilter.
        'lexoffice:sync-vouchers --full' => ['50 5 * * *', true, true],
        // Neu mit Feature 152 (MVP-758): Reselling-Register, Perioden vorrollen.
        'resale:sync-periods' => ['5 6 * * *', true, true],
        'resale:sync-domains' => ['10 5 * * *', true, true],
        // Neu mit Feature 185 (Phase 162): Vorschlagslauf stündlich, Domain-Details und Lexoffice-Serienvorlagen täglich.
        'resale:propose' => ['20 * * * *', true, true],
        'domain:refresh-details' => ['5 5 * * *', true, true],
        'lexoffice:sync-recurring-templates' => ['40 5 * * *', true, true],
        'resale:sync-purchases' => ['20 5 * * *', true, true],
        // Phase 175: Anbieterrechnungen aus Rechnungseingang und Buchhaltungsprogramm als Einkauf.
        'resale:import-incoming --days=60' => ['15 6 * * *', true, true],
        // Serienrechnung bei lokaler Rechnungshoheit (Feature 152, 2026-09-11).
        'resale:draft-local' => ['20 6 * * *', true, true],
        // Serienlauf nach außen (Feature 185, MVP-1438): monatlich am Ersten.
        'resale:draft-external' => ['25 6 1 * *', true, true],
        // Review 2026-09-10 (A5): wöchentlicher Reselling-Digest.
        'resale:digest' => ['45 6 * * 1', true, true],
        // Review 2026-09-10 (A8): Aufbewahrung der Import-Dateien.
        'resale:prune-imports' => ['30 5 * * *', true, true],
        // Neu mit Feature 078 (MVP-322): JTL-Wawi-Projektions-Sync.
        'jtl:sync' => ['50 * * * *', true, true],
        // Neu mit Feature 093 (MVP-433/434): Billbee-Multichannel-Sync.
        'billbee:sync' => ['8,23,38,53 * * * *', true, true],
        // Neu mit Feature 101 (MVP-495/498): Etsy-Marktplatz-Sync.
        'etsy:sync' => ['4,19,34,49 * * * *', true, true],
        // Neu mit Feature 093 (MVP-431): easybill-Belegdateien ins DMS.
        'easybill:sync' => ['35 * * * *', true, true],
        // Neu mit Feature 077 (MVP-313): orgaMAX-Projektions-Sync.
        'orgamax:sync' => ['16 * * * *', true, true],
        // Neu mit MVP-459 (Druck/Kopiershop): Löschfristen der Produktionsdateien.
        'print:purge-files' => ['45 3 * * *', true, true],
        // Zählerstands-Faktura (Feature 116, MVP-605): Entwürfe am 2. des Monats.
        'metering:generate-invoices' => ['15 6 2 * *', true, true],
        'payroll:import-minimum-wages' => ['0 4 15 1,7 *', true, true],
        // Neu mit Feature 108 (MVP-629): Bekanntmachungs-Radar. Der Bund stellt
        // einen Veröffentlichungstag erst am Folgetag vollständig bereit — der
        // Abruf holt deshalb nachts den Vortag.
        'tenders:fetch-notices' => ['15 5 * * *', true, true],
        'catalog:fetch-due' => ['3,18,33,48 * * * *', true, true],
        // Neu mit Feature 107 (W3-Rest): vorgemerkte DATANORM-Preisstände.
        'catalog:apply-pending-prices' => ['20 2 * * *', true, true],
        'security:advisories-pull' => ['30 5 * * *', true, true],
        'invoicing:base-rate-sync' => ['10 6 2 * *', true, true],
        // Neu mit MVP-1067: Online-Zahlungen mit dem Anbieter abgleichen.
        'invoicing:online-payments-refresh' => ['50 4 * * *', true, true],
        // Neu mit MVP-124: Tagesauszüge per EBICS.
        'finance:ebics-statements' => ['30 6 * * *', true, true],
        // MVP-1021: monatliche Aktualisierung der IP-Geodatenbank.
        'security:geoip-update' => ['30 4 3 * *', true, true],
        'contracts:price-index-sync' => ['20 6 20 * *', true, true],
        // Jahreslauf der Kundenfristen (Feature 197, MVP-1632), monatlich am 1. um 05:50.
        'customer-deadlines:sync' => ['50 5 1 * *', true, true],
        'platform:usage-snapshot' => ['40 3 1 * *', true, true],
        'privacy:retention-scan' => ['30 4 * * 1', true, true],
        // Neu mit Feature 006 (Welle D): ArbZG-Verstoß-Persistenz.
        'compliance:scan-findings' => ['30 1 * * *', true, true],
        // Neu mit MVP-522: Rollplan-Fortschreibung.
        'shifts:roll-forward' => ['10 2 * * *', true, true],
        // Neu mit MVP-526: Zeitkonten-Bebuchung.
        'accounts:post' => ['40 2 * * *', true, true],
        // Neu mit Phase 36 (MVP-411): KI-Betriebslauf.
        'ai:maintenance' => ['40 5 * * *', true, true],
        // Neu mit Feature 125 (MVP-675): Belegerwartungen und Buchungsentwürfe
        // der lokalen Buchhaltung — erzeugt nie Festbuchungen.
        'accounting:run-recurring' => ['35 5 * * *', true, true],
        'accounting:check-filings' => ['45 5 * * *', true, true],
        // Neu mit MVP-984: Wochenstand der Liquiditätsvorschau für Plan/Ist.
        'accounting:liquidity-snapshot' => ['10 6 * * 1', true, true],
        // Neu mit Phase 141 (MVP-1131): Nummern vom Buchhaltungsprogramm nachholen.
        'accounting:issue-contact-numbers' => ['20 * * * *', true, true],
        // Neu mit Phase 38 (MVP-415): wiederkehrende Rechnungsentwürfe.
        'invoices:generate-recurring' => ['15 5 * * *', true, true],
        // Neu mit Feature 095 (MVP-441): tägliche Quelltext-Integritätsprüfung.
        'integrity:verify --trigger=schedule' => ['20 3 * * *', true, true],
        // Neu mit Feature 096 (MVP-445): Angriffserkennungs-Auswertung.
        'security:evaluate' => ['1,6,11,16,21,26,31,36,41,46,51,56 * * * *', true, true],
        // Neu mit Feature 205 (MVP-1655): DNS-Namen der Büronetze auflösen.
        'security:resolve-login-networks' => ['4,9,14,19,24,29,34,39,44,49,54,59 * * * *', true, true],
        // Neu mit Feature 098: Kunden-Sonderkonditionen — Monatsrechnungen +
        // Retainer-Pauschalen an Lexoffice (jeweils am Monatsersten).
        'customer-billing:generate-invoices' => ['25 5 1 * *', true, true],
        'customer-billing:push-retainers' => ['35 5 1 * *', true, true],
        // Neu mit dem Vollscan 2026-10-21 (lk-13): Kundenkonten nächtlich, das Portal rechnet nicht mehr.
        'customer-billing:recalculate-statements' => ['40 2 * * *', true, true],
        // Plugin SendHelp: Abgleich mit dem Supportdienst.
        'sendhelp:import' => ['8,23,38,53 * * * *', true, true],
    ];

    /** @return array<string, array{expression: string, onOneServer: bool, withoutOverlapping: bool}> */
    private function registeredCommands(): array {
        $schedule = new Schedule;
        app(SchedulerRegistrar::class)->register($schedule);

        $commands = [];
        foreach ($schedule->events() as $event) {
            if (!is_string($event->command) || $event->command === '') {
                continue;
            }
            $name = trim(Str::after($event->command, "'artisan' "));
            $commands[$name] = [
                'expression' => $event->expression,
                'onOneServer' => (bool) $event->onOneServer,
                'withoutOverlapping' => (bool) $event->withoutOverlapping,
            ];
        }

        return $commands;
    }

    public function test_all_legacy_schedule_entries_are_preserved_exactly(): void {
        $commands = $this->registeredCommands();

        $this->assertCount(count(self::EXPECTED), $commands, 'Anzahl der Registry-Jobs weicht vom eingefrorenen Stand ab: ' . implode(', ', array_keys($commands)));

        foreach (self::EXPECTED as $command => [$expression, $onOneServer, $withoutOverlapping]) {
            $this->assertArrayHasKey($command, $commands, "Job [{$command}] fehlt in der Registry.");
            $this->assertSame($expression, $commands[$command]['expression'], "Cron-Ausdruck von [{$command}] geändert.");
            $this->assertSame($onOneServer, $commands[$command]['onOneServer'], "onOneServer von [{$command}] geändert.");
            $this->assertSame($withoutOverlapping, $commands[$command]['withoutOverlapping'], "withoutOverlapping von [{$command}] geändert.");
        }
    }

    public function test_archive_schedule_time_respects_env_config(): void {
        config(['archive.schedule_at' => '02:15']);

        $commands = $this->registeredCommands();

        $this->assertSame('15 2 * * *', $commands['archive:run']['expression']);
    }

    public function test_archive_schedule_time_respects_system_setting_override(): void {
        Setting::set('archive.schedule_at', '04:45', SettingScope::System);

        $commands = $this->registeredCommands();

        $this->assertSame('45 4 * * *', $commands['archive:run']['expression']);
    }

    /**
     * Produktionsmeldung 2026-09-19: Server mit Betriebsfenster 08–24 Uhr —
     * Nachtjobs rücken an den Fensterbeginn, Tages- und Taktjobs bleiben.
     */
    public function test_operating_window_moves_night_jobs_to_the_start_of_the_window(): void {
        Setting::set('scheduler.operating_window_start', '08:00', SettingScope::System);
        Setting::set('scheduler.operating_window_end', '00:00', SettingScope::System);

        $commands = $this->registeredCommands();

        $this->assertSame('37 8 * * *', $commands['audit:verify']['expression'], '02:30 → 08:37');
        $this->assertSame('21 9 1 * *', $commands['customer-billing:generate-invoices']['expression'], 'Monatserster 05:25 → 09:21');
        $this->assertSame('50 21 * * *', $commands['search:reconcile']['expression'], 'im Fenster unverändert');
        $this->assertSame((new \App\Scheduling\Cadence(\App\Scheduling\CadenceType::EveryFiveMinutes))->withOffset(\App\Scheduling\JobOffset::minutes('mail.poll', \App\Scheduling\CadenceType::EveryFiveMinutes))->cronExpression(), $commands['mail:poll']['expression'], 'Taktjob bleibt, mit Versatz');
        $this->assertSame('0 * * * *', $commands['scheduler:watchdog']['expression']);
    }

    public function test_invalid_setting_time_falls_back_to_default(): void {
        config(['archive.schedule_at' => 'kaputt']);

        $commands = $this->registeredCommands();

        $this->assertSame('0 3 * * *', $commands['archive:run']['expression']);
    }

    /**
     * Der Wächter bewertet den Erfolg der anderen Jobs. Stünde er mitten im
     * Stapel, meldete ein verspäteter Tick alles hinter ihm als überfällig,
     * obwohl es Sekunden später anläuft.
     */
    /**
     * Produktionslog 2026-09-03: Overrides wie „22:10" waren als Ortszeit gemeint,
     * liefen aber um 22:10 UTC = 00:10 Ortszeit — hinter der nächtlichen
     * Abschaltung. Der Zeitplan muss in app.schedule_timezone rechnen.
     */
    public function test_schedule_runs_in_the_configured_schedule_timezone(): void {
        $this->assertSame('Europe/Berlin', config('app.schedule_timezone'), 'Standard ist die Anzeige-Zeitzone, nicht UTC');

        $this->app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        $schedule = app(Schedule::class);
        app(SchedulerRegistrar::class)->register($schedule);

        $this->assertNotEmpty($schedule->events());
        foreach ($schedule->events() as $event) {
            $this->assertSame('Europe/Berlin', (string) $event->timezone, 'Job ohne Zeitplan-Zeitzone: ' . $event->command);
        }
    }

    public function test_watchdog_is_registered_after_all_other_jobs(): void {
        $commands = array_keys($this->registeredCommands());

        $this->assertSame('scheduler:watchdog', end($commands));
    }

    /**
     * Laravel-Default der Überlappungssperre sind 1440 Minuten: ein
     * abgebrochener Lauf legt den Job sonst einen ganzen Tag still.
     */
    public function test_overlapping_lock_expires_within_hours_not_a_day(): void {
        $schedule = new Schedule;
        app(SchedulerRegistrar::class)->register($schedule);

        $byCommand = [];
        foreach ($schedule->events() as $event) {
            if (is_string($event->command) && $event->command !== '') {
                $byCommand[trim(Str::after($event->command, "'artisan' "))] = (int) $event->expiresAt;
            }
        }

        // Obergrenze: der längste Job (workdiary:backup:run, 60 min) kommt auf
        // 6 h — alles darüber wäre wieder eine Tagessperre durch die Hintertür.
        foreach ($byCommand as $command => $minutes) {
            $this->assertLessThanOrEqual(360, $minutes, "Überlappungssperre von [{$command}] ist zu lang.");
        }

        // max(30, erwartete Laufzeit × 6)
        $this->assertSame(180, $byCommand['archive:run']);        // 30 min erwartete Laufzeit
        $this->assertSame(90, $byCommand['toggl:import']);        // 15 min
        $this->assertSame(30, $byCommand['chat:send-reminders']); // 1 min → Untergrenze
    }

    public function test_scheduler_heartbeat_writer_is_registered(): void {
        $schedule = new Schedule;
        app(SchedulerRegistrar::class)->register($schedule);

        $heartbeat = collect($schedule->events())
            ->first(fn($event): bool => $event->description === SchedulerRegistrar::HEARTBEAT_NAME);

        $this->assertNotNull($heartbeat, 'Scheduler-Heartbeat-Writer fehlt.');
        $this->assertSame('* * * * *', $heartbeat->expression);
    }
}
