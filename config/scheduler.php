<?php
/*
 * Created on   : Wed Jul 08 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : scheduler.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 *
 * Scheduler-Job-Registry (Feature 067, MVP-175/180): Allowlist aller
 * planbaren Artisan-Kommandos mit Default-Plan (1:1 aus der früheren
 * routes/console.php migriert — Verhalten von Standardinstallationen
 * ändert sich NICHT), erlaubten Umplanungs-Kadenzen und Einstufung.
 *
 * Die UI (MVP-176) kann Jobs nur innerhalb von `allowed` umplanen oder
 * pausieren; freie Cron-Ausdrücke bleiben Betreiber-Funktion. Neue
 * wiederkehrende Jobs werden HIER registriert, nicht in
 * routes/console.php hartcodiert.
 *
 * Reine Arrays, keine Closures (config-cachebar).
 */

return [

    // Aufbewahrung der Laufnachweise (scheduled_job_runs) in Tagen;
    // via Settings-Registry (scheduler.retention_days) übersteuerbar.
    'retention_days' => (int) env('SCHEDULER_RUNS_RETENTION_DAYS', 30),

    // Plugin-gebundene Jobs ohne irgendwo aktives Plugin gar nicht anmelden
    // (Leistungsanalyse 2026-11-02, perf-01); Tests schalten es ab, um die
    // vollständige Registry zu prüfen.
    'skip_inactive_plugins' => (bool) env('SCHEDULER_SKIP_INACTIVE_PLUGINS', true),

    // Betriebsfenster des Servers in app.schedule_timezone, z. B. 08:00/00:00
    // für einen Server, der um Mitternacht abschaltet. Tageszeit-Jobs außerhalb
    // rücken an den Fensterbeginn (App\Scheduling\OperatingWindow); leer =
    // rund um die Uhr. Via Settings-Registry übersteuerbar.
    'operating_window_start' => env('SCHEDULER_OPERATING_WINDOW_START'),
    'operating_window_end' => env('SCHEDULER_OPERATING_WINDOW_END'),

    'jobs' => [
        // --- Projekt-Sollzeiten: Vortag und Nachlauf gegen das Soll je Person (Feature 194, MVP-1468) ---
        // Nach Mitternacht aller Zeitzonen der Mandanten, vor dem Arbeitsbeginn der Projektleitung.
        'projects.check-time-targets' => [
            'command' => 'projects:check-time-targets',
            'cadence' => ['type' => 'dailyAt', 'time' => '06:10'],
            'allowed' => ['hourly', 'dailyAt'],
            'criticality' => 'core',
            'expected_runtime_minutes' => 5,
        ],

        // --- Abonnierte iCal-Kalender in die Zeiterfassung (Feature 094, MVP-1516) ---
        // Stündlich mit Versatz aus dem Job-Key; nur vergangene Termine im Rückblick.
        'timekeeping.ical-sync' => [
            'command' => 'ical:sync',
            'cadence' => ['type' => 'hourly'],
            'allowed' => ['hourly', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 10,
        ],

        // --- Unbezahlte Direktbuchungen im Verleih freigeben (Feature 073, MVP-1515) ---
        'rental.expire-prepayments' => [
            'command' => 'rental:expire-prepayments',
            'cadence' => ['type' => 'everyFiveMinutes'],
            'allowed' => ['everyFiveMinutes', 'everyFifteenMinutes'],
            'criticality' => 'core',
            'expected_runtime_minutes' => 1,
        ],

        // --- Reklamations-Fristeneskalation (Feature 072, MVP-255) ---
        'claims.escalate' => [
            'command' => 'claims:escalate',
            'cadence' => ['type' => 'dailyAt', 'time' => '07:15'],
            'allowed' => ['hourly', 'dailyAt'],
            'criticality' => 'core',
            'expected_runtime_minutes' => 2,
        ],

        // --- Umfragen im festen Abstand (Feature 090, MVP-1293) ---
        // Lädt Kunden mit Auftrag oder Ticket im Abstand ein; Opt-out und
        // Ermüdungsschutz gelten. Vormittags, damit Mails nicht nachts gehen.
        'surveys.scheduled' => [
            'command' => 'surveys:send-scheduled',
            'cadence' => ['type' => 'dailyAt', 'time' => '09:30'],
            'allowed' => ['dailyAt'],
            'criticality' => 'core',
            'expected_runtime_minutes' => 2,
        ],

        // --- Wiederkehrende Rechnungen (Phase 38, MVP-415) ---
        // Erzeugt ausschließlich ENTWÜRFE aus fälligen Abrechnungsplänen;
        // Ausstellung und Versand bleiben manuelle, auditierte Schritte.
        // --- Wiederkehrende Buchhaltungsvorgänge (Feature 125, MVP-675) ---
        // Eröffnet Belegerwartungen und erzeugt Buchungsentwürfe; niemals
        // Festbuchungen und niemals fingierte Eingangsbelege.
        'accounting.recurring' => [
            'command' => 'accounting:run-recurring',
            'cadence' => ['type' => 'dailyAt', 'time' => '05:35'],
            'allowed' => ['hourly', 'dailyAt'],
            'criticality' => 'core',
            'expected_runtime_minutes' => 2,
        ],

        // --- Steuertermine (Feature 125, MVP-686) ---
        // Gleicht die Meldepflichten ab und erinnert an Fristen; meldet nichts
        // an die Finanzverwaltung.
        'accounting.filings' => [
            'command' => 'accounting:check-filings',
            'cadence' => ['type' => 'dailyAt', 'time' => '05:45'],
            'allowed' => ['dailyAt'],
            'criticality' => 'core',
            'expected_runtime_minutes' => 1,
        ],
        // --- Kundenfristen (Feature 197, MVP-1632) ---
        // Jahreslauf: Fristen des Vorjahres, laufenden und Folgejahres aus Fristmerkmalen und
        // Leistungsumfang; idempotent, monatlich, damit das Folgejahr rechtzeitig steht.
        'customer_deadlines.sync' => [
            'command' => 'customer-deadlines:sync',
            'cadence' => ['type' => 'monthlyOn', 'time' => '05:50', 'day' => 1],
            'allowed' => ['monthlyOn', 'weeklyOn', 'dailyAt'],
            'criticality' => 'core',
            'expected_runtime_minutes' => 5,
        ],
        // Wochenstand der Liquiditätsvorschau für Plan/Ist (MVP-984).
        'accounting.liquidity_snapshot' => [
            'command' => 'accounting:liquidity-snapshot',
            'cadence' => ['type' => 'weeklyOn', 'time' => '06:10', 'day' => 1],
            'allowed' => ['weeklyOn'],
            'criticality' => 'core',
        ],

        // --- Nummernvergabe durch das Buchhaltungsprogramm (Phase 141, MVP-1131) ---
        'accounting.issue_contact_numbers' => [
            'command' => 'accounting:issue-contact-numbers',
            'cadence' => ['type' => 'cron', 'expression' => '20 * * * *'],
            'allowed' => ['cron', 'hourly', 'everyThirtyMinutes'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 5,
        ],

        'invoicing.recurring' => [
            'command' => 'invoices:generate-recurring',
            'cadence' => ['type' => 'dailyAt', 'time' => '05:15'],
            'allowed' => ['hourly', 'dailyAt'],
            'criticality' => 'core',
            'expected_runtime_minutes' => 2,
        ],

        // --- Kunden-Sonderkonditionen: Monatsrechnungen (Feature 098) ---
        // Fakturiert am Monatsersten den Vormonat aller invoice-Mode-Profile;
        // idempotent über exported — Nachläufe erzeugen keine Doppelbelege.
        // Zählerstands-Faktura (Feature 116, MVP-605): erzeugt ENTWÜRFE aus
        // fälligen Vereinbarungen. Kurz nach Monatsbeginn, damit die
        // Ablesungen des Vormonats erfasst sein können.
        'metering.generate-invoices' => [
            'command' => 'metering:generate-invoices',
            'cadence' => ['type' => 'cron', 'expression' => '15 6 2 * *'],
            'allowed' => ['cron', 'dailyAt'],
            'criticality' => 'core',
            'expected_runtime_minutes' => 5,
        ],
        // Sicherung der Kundenkonten (lk-13): neuer Monat und offene Monate,
        // falls ein Änderungsereignis verloren ging; das Portal rechnet nicht.
        'billing.recalculate-statements' => [
            'command' => 'customer-billing:recalculate-statements',
            'cadence' => ['type' => 'dailyAt', 'time' => '02:40'],
            'allowed' => ['hourly', 'dailyAt'],
            'criticality' => 'core',
            'expected_runtime_minutes' => 5,
        ],
        'billing.account-invoices' => [
            'command' => 'customer-billing:generate-invoices',
            'cadence' => ['type' => 'cron', 'expression' => '25 5 1 * *'],
            'allowed' => ['cron', 'dailyAt'],
            'criticality' => 'core',
            'expected_runtime_minutes' => 2,
        ],

        // --- Kunden-Sonderkonditionen: Retainer-Pauschalen an Lexoffice (Feature 098) ---
        // Erzeugt am Monatsersten die Vormonats-Pauschale je Retainer-Agreement
        // und übergibt sie an Lexoffice; idempotent über retainer_invoice_id.
        'billing.push-retainers' => [
            'command' => 'customer-billing:push-retainers',
            'plugin' => 'lexoffice',
            'cadence' => ['type' => 'cron', 'expression' => '35 5 1 * *'],
            'allowed' => ['cron', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 5,
        ],

        // --- KI-Betriebslauf (Feature 025/084, MVP-411) ---
        'ai.maintenance' => [
            'command' => 'ai:maintenance',
            'cadence' => ['type' => 'dailyAt', 'time' => '05:40'],
            'allowed' => ['hourly', 'dailyAt'],
            'criticality' => 'core',
            'expected_runtime_minutes' => 2,
        ],

        // --- Betriebsaufgaben-Sync (Feature 041, MVP-058) ---
        'operations.scan' => [
            'command' => 'operations:scan',
            'cadence' => ['type' => 'hourly'],
            'allowed' => ['everyThirtyMinutes', 'hourly', 'dailyAt'],
            'criticality' => 'core',
            'expected_runtime_minutes' => 3,
        ],

        // --- Sendungsverfolgung (MVP-1095): offene Versandaufträge beim Carrier abgleichen. ---
        'shipping.track' => [
            'command' => 'shipping:track',
            'cadence' => ['type' => 'hourly'],
            'allowed' => ['everyThirtyMinutes', 'hourly', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 10,
        ],

        // --- Update-Verfügbarkeitsprüfung (Feature 022, MVP-054) ---
        'updates.check' => [
            'command' => 'updates:check',
            'cadence' => ['type' => 'dailyAt', 'time' => '06:30'],
            'allowed' => ['dailyAt', 'weeklyOn'],
            'criticality' => 'core',
            'expected_runtime_minutes' => 2,
        ],

        // --- Optionale Neuigkeiten in der eingeklappten Hilfe-Rail ---
        // Der Command ist ohne Opt-in ein No-op; Seitenaufrufe greifen nur auf
        // seinen letzten erfolgreichen Cache-Stand zu.
        'news-feed.refresh' => [
            'command' => 'news-feed:refresh',
            'cadence' => ['type' => 'everyThirtyMinutes'],
            'allowed' => ['everyFifteenMinutes', 'everyThirtyMinutes', 'hourly'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 1,
        ],

        // --- Quelltext-Integritätsprüfung (Feature 095, MVP-441) ---
        // Abschaltbar via INTEGRITY_CHECK_ENABLED (der Command prüft selbst).
        'security.integrity' => [
            'command' => 'integrity:verify --trigger=schedule',
            'cadence' => ['type' => 'dailyAt', 'time' => '03:20'],
            'allowed' => ['hourly', 'dailyAt'],
            'criticality' => 'core',
            'expected_runtime_minutes' => 5,
        ],

        // --- Angriffserkennung: Schwellwert-Auswertung (Feature 096, MVP-445) ---
        'security.evaluate' => [
            'command' => 'security:evaluate',
            'guard' => \App\Scheduling\Guards\SecurityEventsPending::class,
            'cadence' => ['type' => 'everyFiveMinutes'],
            'allowed' => ['everyFiveMinutes', 'everyFifteenMinutes', 'everyThirtyMinutes', 'hourly'],
            'criticality' => 'core',
            'expected_runtime_minutes' => 1,
        ],

        // --- Büronetze der Anmelderichtlinien: DNS-Namen auflösen (Feature 205, MVP-1655) ---
        // Die Anmeldung liest nur den Cache und wartet nie auf DNS.
        'security.resolve_login_networks' => [
            'command' => 'security:resolve-login-networks',
            'guard' => \App\Scheduling\Guards\LoginNetworksConfigured::class,
            'cadence' => ['type' => 'everyFiveMinutes'],
            'allowed' => ['everyFiveMinutes', 'everyFifteenMinutes', 'everyThirtyMinutes'],
            'criticality' => 'core',
            'expected_runtime_minutes' => 1,
            // DNS kann hängen (Zeitlimit je Name): den Scheduler-Lauf nicht aufhalten.
            'run_in_background' => true,
        ],

        // --- Scheduler-Selbstüberwachung (MVP-177) ---
        'scheduler.watchdog' => [
            'command' => 'scheduler:watchdog',
            'cadence' => ['type' => 'hourly'],
            'allowed' => ['everyThirtyMinutes', 'hourly', 'dailyAt'],
            'criticality' => 'core',
            'expected_runtime_minutes' => 2,
            'stagger' => false, // der Wächter bleibt auf der vollen Stunde, er urteilt über die anderen
        ],
        // --- GoBD-Integritätsnachweis (Bauturbo A17, MVP-335) ---
        // Rechnet alle Audit-Hash-Ketten (config/audit.php) nach; Exit-Code 1
        // bei Manipulation → Watchdog/Laufnachweis schlägt an. Quelle:
        // gobd-gap-analyse.md ("audit:verify in CI/Cron einhängen").
        'audit.verify' => [
            'command' => 'audit:verify',
            'cadence' => ['type' => 'dailyAt', 'time' => '02:30'],
            'allowed' => ['dailyAt', 'weeklyOn'],
            'criticality' => 'core',
            'expected_runtime_minutes' => 15,
        ],

        // Vollaudit 2026-07 (H10): E-Mail-Eingang (MVP-117) — ohne diesen
        // Eintrag lief der Abruf nie automatisch.
        'mail.poll' => [
            'command' => 'mail:poll',
            'guard' => \App\Scheduling\Guards\MailboxesConfigured::class,
            'cadence' => ['type' => 'everyFiveMinutes'],
            'allowed' => ['everyFiveMinutes', 'everyFifteenMinutes', 'everyThirtyMinutes', 'hourly'],
            'criticality' => 'core',
            'expected_runtime_minutes' => 3,
        ],

        // --- Mailclient: Postfächer abgleichen (Feature 209, MVP-2038) ---
        // Reiht nur fällige Konten ein (Grundtakt fünf Minuten, Backoff nach
        // Fehlschlägen); abgerufen wird in der Queue (SyncMailAccountJob).
        'mailclient.sync' => [
            'command' => 'mailclient:sync',
            'cadence' => ['type' => 'everyFiveMinutes'],
            'allowed' => ['everyFiveMinutes', 'everyFifteenMinutes', 'everyThirtyMinutes'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 1,
        ],
        // Mailclient: Entwurfsanhänge ohne Entwurf löschen (MVP-2040, Schonfrist 24 Stunden).
        'mailclient.prune_draft_uploads' => [
            'command' => 'mailclient:prune-draft-uploads',
            'cadence' => ['type' => 'dailyAt', 'time' => '03:35'],
            'allowed' => ['dailyAt', 'weeklyOn'],
            'criticality' => 'housekeeping',
            'expected_runtime_minutes' => 2,
        ],
        // Mailclient: ungeklärte Versände über den Gesendet-Ordner klären, Gesendet-Kopien
        // nachträglich ablegen, gesicherte Mails verfallen lassen (MVP-2041).
        'mailclient.sent_copies' => [
            'command' => 'mailclient:sent-copies',
            'cadence' => ['type' => 'everyFiveMinutes'],
            'allowed' => ['everyFiveMinutes', 'everyFifteenMinutes'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 1,
        ],
        // Mailclient: Zwischenspeicher auf die Aufbewahrungsgrenzen zurückschneiden (MVP-2045),
        // läuft auch bei abgeschaltetem Modul.
        'mailclient.prune_cache' => [
            'command' => 'mailclient:prune-cache',
            'cadence' => ['type' => 'dailyAt', 'time' => '03:38'],
            'allowed' => ['dailyAt', 'weeklyOn'],
            'criticality' => 'housekeeping',
            'expected_runtime_minutes' => 5,
        ],
        // Mailclient: geplante Mails zur Sendezeit übergeben (MVP-2090); kurze Verzögerungen
        // laufen als verzögerter Job, dieser Lauf übernimmt die längeren.
        'mailclient.send_scheduled' => [
            'command' => 'mailclient:send-scheduled',
            'guard' => \App\Scheduling\Guards\MailDispatchesDue::class,
            'cadence' => ['type' => 'everyMinute'],
            'allowed' => ['everyMinute', 'everyFiveMinutes'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 1,
        ],
        // Mailclient: abgelaufene Umstiegsläufe und Rohdateien löschen (MVP-2091),
        // läuft auch bei abgeschaltetem Modul.
        'mailclient.prune_migrations' => [
            'command' => 'mailclient:prune-migrations',
            'cadence' => ['type' => 'dailyAt', 'time' => '03:41'],
            'allowed' => ['dailyAt', 'weeklyOn'],
            'criticality' => 'housekeeping',
            'expected_runtime_minutes' => 2,
        ],
        // Mailclient: abgelaufene Vertretungen beenden (MVP-2089); der Zugriff endet schon mit
        // der Frist, der Lauf gibt Zuweisungen und Anmeldung frei. Auch bei abgeschaltetem Modul.
        'mailclient.end_delegations' => [
            'command' => 'mailclient:end-delegations',
            'cadence' => ['type' => 'hourly'],
            'allowed' => ['hourly', 'everyFifteenMinutes'],
            'criticality' => 'housekeeping',
            'expected_runtime_minutes' => 1,
        ],

        // Vollaudit 2026-07 (H13): Domainverwaltung (Feature 083) — Bestands-
        // Sync und Provider-Ereignisse liefen nie automatisch.
        'domain.sync' => [
            'command' => 'domain:sync',
            'cadence' => ['type' => 'dailyAt', 'time' => '04:40'],
            'allowed' => ['hourly', 'dailyAt'],
            'criticality' => 'core',
            'expected_runtime_minutes' => 5,
        ],
        // Detailabgleich mit Budget (Feature 185, MVP-1407): Registrierungsdatum und Preis je Domain, vor resale:sync-domains.
        'domain.refresh_details' => [
            'command' => 'domain:refresh-details',
            'cadence' => ['type' => 'dailyAt', 'time' => '05:05'],
            'allowed' => ['hourly', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 5,
        ],
        // Preisstaffeln (Feature 185, 2026-10-30): Benutzerklassen des Portals in den Preiskatalog, vor resale:sync-domains.
        'domain.sync_prices' => [
            'command' => 'domain:sync-prices',
            'cadence' => ['type' => 'dailyAt', 'time' => '04:50'],
            'allowed' => ['hourly', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 3,
        ],
        'domain.events' => [
            'command' => 'domain:events',
            'cadence' => ['type' => 'everyThirtyMinutes'],
            'allowed' => ['everyFifteenMinutes', 'everyThirtyMinutes', 'hourly'],
            'criticality' => 'core',
            'expected_runtime_minutes' => 3,
        ],

        // Vollaudit 2026-07 (M19): MHD-Überwachung (Feature 048 E2) —
        // expiringUntil war zuvor toter Code ohne Aufrufer.
        'inventory.expiring_lots' => [
            'command' => 'inventory:expiring-lots',
            'cadence' => ['type' => 'dailyAt', 'time' => '06:10'],
            'allowed' => ['dailyAt', 'weeklyOn'],
            'criticality' => 'housekeeping',
            'expected_runtime_minutes' => 3,
        ],

        // Offene-Zeiten-Digest (MVP-461): wöchentlicher Hinweis an die
        // Buchhaltung bei Nachzüglern/überfälligen offenen Zeiten; ohne Befund
        // wird nichts verschickt.
        'finance.open_times_digest' => [
            'command' => 'finance:open-times-digest',
            'cadence' => ['type' => 'weeklyOn', 'day' => 1, 'time' => '06:40'],
            'allowed' => ['dailyAt', 'weeklyOn'],
            'criticality' => 'housekeeping',
            'expected_runtime_minutes' => 3,
        ],

        // Leitungsbericht (Feature 184): PDF an alle mit „Leitungsbericht per E-Mail erhalten“.
        'reports.management_digest' => [
            'command' => 'reports:management-digest',
            'cadence' => ['type' => 'weeklyOn', 'day' => 1, 'time' => '06:30'],
            'allowed' => ['weeklyOn', 'monthlyOn'],
            'criticality' => 'housekeeping',
            'expected_runtime_minutes' => 10,
        ],

        // Vollaudit 2026-07 (N17): zyklische Inventur (E6) — planbar und
        // automatisch statt nur manuell.
        'inventory.cycle_counts' => [
            'command' => 'inventory:cycle-counts',
            'cadence' => ['type' => 'weeklyOn', 'day' => 1, 'time' => '05:50'],
            'allowed' => ['dailyAt', 'weeklyOn', 'monthlyOn'],
            'criticality' => 'housekeeping',
            'expected_runtime_minutes' => 5,
        ],

        // Demo-Organisationen nach Aufbewahrungsfrist (MVP-836): No-Op ohne
        // DEMO_RETENTION_DAYS; wirkt ausschließlich auf is_demo-Organisationen.
        'demo.prune' => [
            'command' => 'demo:prune',
            'cadence' => ['type' => 'dailyAt', 'time' => '03:40'],
            'allowed' => ['dailyAt', 'weeklyOn'],
            'criticality' => 'housekeeping',
            'expected_runtime_minutes' => 2,
        ],

        // --- Kern/Housekeeping (täglich) ---
        'archive.run' => [
            'command' => 'archive:run',
            'cadence' => ['type' => 'dailyAt', 'time' => '03:00'],
            // Uhrzeit weiterhin über Setting archive.schedule_at steuerbar
            // (env ARCHIVE_SCHEDULE_AT bzw. system_settings-Override).
            'cadence_setting_key' => 'archive.schedule_at',
            'allowed' => ['dailyAt', 'weeklyOn'],
            'criticality' => 'housekeeping',
            'expected_runtime_minutes' => 30,
        ],
        'plans.purge' => [
            'command' => 'plans:purge',
            'cadence' => ['type' => 'dailyAt', 'time' => '03:30'],
            'allowed' => ['dailyAt', 'weeklyOn'],
            'criticality' => 'housekeeping',
        ],
        // Feature 165 (MVP-1188): bewusst begrenzte Organisationen behalten
        // neu lizenzierte Module deaktiviert, bis sie gewählt werden. Der
        // Abgleich läuft bei Lizenzinstallation, Planwechsel und im Deploy;
        // hier als tägliches Fangnetz.
        'scope.reconcile' => [
            'command' => 'scope:reconcile',
            'cadence' => ['type' => 'dailyAt', 'time' => '08:40'],
            'allowed' => ['dailyAt', 'weeklyOn'],
            'criticality' => 'housekeeping',
        ],
        'privacy.deadlines' => [
            'command' => 'privacy:deadlines',
            'cadence' => ['type' => 'dailyAt', 'time' => '06:00'],
            'allowed' => ['dailyAt'],
            'criticality' => 'core',
        ],
        'location.purge_points' => [
            'command' => 'location:purge-points',
            'cadence' => ['type' => 'dailyAt', 'time' => '03:45'],
            'allowed' => ['dailyAt', 'weeklyOn'],
            'criticality' => 'housekeeping',
        ],
        // MVP-1186: verwaiste offene Besuche schließen, damit ihr Vorschlag entsteht.
        'location.close_stale_visits' => [
            'command' => 'location:close-stale-visits',
            'cadence' => ['type' => 'hourly'],
            'allowed' => ['hourly', 'everyThirtyMinutes', 'dailyAt'],
            'criticality' => 'core',
        ],
        // Outbox-Einträge, deren Zustelljob verloren ging, als Fall melden (MVP-1907).
        'integration.stalled_outbox' => [
            'command' => 'integration:report-stalled-outbox',
            'cadence' => ['type' => 'dailyAt', 'time' => '07:20'],
            'allowed' => ['hourly', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 2,
        ],
        'integration.purge_inbox' => [
            'command' => 'integration:purge-inbox',
            'cadence' => ['type' => 'dailyAt', 'time' => '04:00'],
            'allowed' => ['dailyAt', 'weeklyOn'],
            'criticality' => 'housekeeping',
        ],
        'recurrence.generate' => [
            'command' => 'recurrence:generate',
            'cadence' => ['type' => 'dailyAt', 'time' => '04:30'],
            'allowed' => ['dailyAt'],
            'criticality' => 'core',
        ],
        'backup.check_restore' => [
            'command' => 'workdiary:backup:check-restore',
            'cadence' => ['type' => 'dailyAt', 'time' => '05:00'],
            'allowed' => ['dailyAt'],
            'criticality' => 'core',
        ],
        'maintenance.scan_due' => [
            'command' => 'maintenance:scan-due',
            'cadence' => ['type' => 'dailyAt', 'time' => '05:30'],
            'allowed' => ['dailyAt', 'hourly'],
            'criticality' => 'core',
        ],
        'security.advisories_pull' => [
            'command' => 'security:advisories-pull',
            'cadence' => ['type' => 'dailyAt', 'time' => '05:30'],
            'allowed' => ['dailyAt', 'weeklyOn'],
            'criticality' => 'core',
        ],
        // IP-Geodatenbank (MVP-1021): DB-IP veröffentlicht monatlich; ohne
        // GEOIP_AUTO_UPDATE läuft der Job leer durch.
        'security.geoip_update' => [
            'command' => 'security:geoip-update',
            'cadence' => ['type' => 'monthlyOn', 'time' => '04:30', 'day' => 3],
            'allowed' => ['monthlyOn', 'weeklyOn'],
            'criticality' => 'housekeeping',
        ],
        // Basiszinssatz nach § 247 BGB (MVP-879): ändert sich halbjährlich,
        // monatlicher Abgleich mit der Bundesbank-Reihe genügt.
        'invoicing.base_rate_sync' => [
            'command' => 'invoicing:base-rate-sync',
            'cadence' => ['type' => 'monthlyOn', 'time' => '06:10', 'day' => 2],
            'allowed' => ['monthlyOn', 'weeklyOn', 'dailyAt'],
            'criticality' => 'core',
        ],
        // EBICS (MVP-124): Tagesauszüge abrufen und in den Bankimport übernehmen.
        'finance.ebics_statements' => [
            'command' => 'finance:ebics-statements',
            'cadence' => ['type' => 'dailyAt', 'time' => '06:30'],
            'allowed' => ['hourly', 'dailyAt'],
            'criticality' => 'core',
            'expected_runtime_minutes' => 10,
        ],
        // Rechnungseingang (MVP-1111): offene und fehlgeschlagene Übergaben an
        // die Buchhaltung wiederholen; Zuordnungen lösen die Übergabe sofort aus.
        'invoicing.incoming_transfer' => [
            'command' => 'incoming-invoices:transfer',
            'cadence' => ['type' => 'hourly'],
            'allowed' => ['everyThirtyMinutes', 'hourly', 'dailyAt'],
            'criticality' => 'core',
            'expected_runtime_minutes' => 5,
        ],
        // Rechnungseingang (MVP-1110): täglicher Hinweis auf zuzuordnende
        // Eingänge im Betriebsfenster; ohne Befund geht nichts hinaus.
        'invoicing.incoming_digest' => [
            'command' => 'incoming-invoices:digest',
            'cadence' => ['type' => 'dailyAt', 'time' => '08:20'],
            'allowed' => ['dailyAt', 'weeklyOn'],
            'criticality' => 'housekeeping',
            'expected_runtime_minutes' => 3,
        ],
        // Rechnungseingang: Mailtexte entschiedener Belege nach Frist leeren, gemerkte
        // „keine Rechnung“-Dateien ohne Treffer löschen (config/retention.php).
        'invoicing.incoming_cleanup' => [
            'command' => 'incoming-invoices:cleanup',
            'cadence' => ['type' => 'dailyAt', 'time' => '03:55'],
            'allowed' => ['dailyAt', 'weeklyOn'],
            'criticality' => 'housekeeping',
            'expected_runtime_minutes' => 3,
        ],
        // Online-Zahlung (MVP-1067): verlorene Webhooks und Erstattungen nachziehen.
        'invoicing.online_payments_refresh' => [
            'command' => 'invoicing:online-payments-refresh',
            'cadence' => ['type' => 'dailyAt', 'time' => '04:50'],
            'allowed' => ['hourly', 'dailyAt'],
            'criticality' => 'core',
            'expected_runtime_minutes' => 5,
        ],
        // Verbraucherpreisindex (MVP-952): Destatis veröffentlicht monatlich,
        // neue Werte warten auf Freigabe.
        // Nutzungsabrechnung je Mandant (MVP-956): Stand des Vormonats.
        'platform.usage_snapshot' => [
            'command' => 'platform:usage-snapshot',
            'cadence' => ['type' => 'monthlyOn', 'time' => '03:40', 'day' => 1],
            'allowed' => ['monthlyOn'],
            'criticality' => 'core',
        ],
        'contracts.price_index_sync' => [
            'command' => 'contracts:price-index-sync',
            'cadence' => ['type' => 'monthlyOn', 'time' => '06:20', 'day' => 20],
            'allowed' => ['monthlyOn', 'weeklyOn', 'dailyAt'],
            'criticality' => 'core',
        ],
        'privacy.retention_scan' => [
            'command' => 'privacy:retention-scan',
            'cadence' => ['type' => 'weeklyOn', 'time' => '04:30', 'day' => 1],
            'allowed' => ['weeklyOn', 'dailyAt', 'monthlyOn'],
            'criticality' => 'core',
        ],
        // --- ArbZG-Compliance-Verstoß-Persistenz (Feature 006, Welle D) ---
        // Persistiert die on-the-fly berechneten Verstöße revisionssicher
        // (Dedup, Auto-„behoben", Audit) je Organisation.
        'compliance.scan_findings' => [
            'command' => 'compliance:scan-findings',
            'cadence' => ['type' => 'dailyAt', 'time' => '01:30'],
            'allowed' => ['dailyAt', 'hourly'],
            'criticality' => 'core',
            'expected_runtime_minutes' => 5,
        ],
        // --- Rollplan-Fortschreibung (MVP-522) ---
        // Erzeugt aus aktiven Rollplan-Zuweisungen Draft-Dienste für das
        // Planungsfenster; idempotent, manuelle Planung gewinnt.
        'shifts.roll_forward' => [
            'command' => 'shifts:roll-forward',
            'cadence' => ['type' => 'dailyAt', 'time' => '02:10'],
            'allowed' => ['dailyAt'],
            'criticality' => 'core',
            'expected_runtime_minutes' => 5,
        ],
        // --- Zeitkonten-Bebuchung (MVP-526) ---
        // Bebucht konfigurierte Zusatzkonten aus dem Bestand (append-only,
        // idempotent) inkl. Kappungsbuchungen beim Monatsabschluss.
        'accounts.post' => [
            'command' => 'accounts:post',
            'cadence' => ['type' => 'dailyAt', 'time' => '02:40'],
            'allowed' => ['dailyAt'],
            'criticality' => 'core',
            'expected_runtime_minutes' => 5,
        ],
        'events.check_certificates' => [
            'command' => 'events:check-certificates',
            'cadence' => ['type' => 'dailyAt', 'time' => '06:00'],
            'allowed' => ['dailyAt'],
            'criticality' => 'core',
        ],
        'events.materialize_recurrences' => [
            'command' => 'events:materialize-recurrences',
            'cadence' => ['type' => 'dailyAt', 'time' => '02:00'],
            'allowed' => ['dailyAt'],
            'criticality' => 'core',
        ],

        // --- Kern (minütlich/viertelstündlich) ---
        'chat.send_reminders' => [
            'command' => 'chat:send-reminders',
            'guard' => \App\Scheduling\Guards\ChatRemindersDue::class,
            'cadence' => ['type' => 'everyMinute'],
            'allowed' => ['everyMinute', 'everyFiveMinutes'],
            'criticality' => 'core',
            'on_one_server' => false, // Bestandsverhalten (kein onOneServer)
            'expected_runtime_minutes' => 1,
        ],
        'chat.send_scheduled' => [
            'command' => 'chat:send-scheduled',
            'guard' => \App\Scheduling\Guards\ScheduledMessagesDue::class,
            'cadence' => ['type' => 'everyMinute'],
            'allowed' => ['everyMinute', 'everyFiveMinutes'],
            'criticality' => 'core',
            'on_one_server' => false, // Bestandsverhalten (kein onOneServer)
            'expected_runtime_minutes' => 1,
        ],
        // Lernsitzungen ohne Lebenszeichen beenden (Feature 149, MVP-749).
        // Ohne diesen Kehraus liefe eine Sitzung nach geschlossenem Browser
        // weiter und würde als riesige Spanne in die Zeitkonten gebucht.
        'learning.close_stale_sessions' => [
            'command' => 'learning:close-stale-sessions',
            'cadence' => ['type' => 'everyFifteenMinutes'],
            'allowed' => ['everyFifteenMinutes', 'everyThirtyMinutes', 'hourly'],
            'criticality' => 'core',
            'expected_runtime_minutes' => 2,
        ],
        // LTI 1.3 (Feature 149): Signaturschlüssel nach Frist tauschen; der alte
        // bleibt veröffentlicht, bis kein damit signiertes Token mehr lebt.
        'learning.lti_rotate_keys' => [
            'command' => 'learning:lti-rotate-keys',
            'cadence' => ['type' => 'dailyAt', 'time' => '03:50'],
            'allowed' => ['dailyAt'],
            'criticality' => 'housekeeping',
            'expected_runtime_minutes' => 1,
        ],
        'learning.lti_prune_nonces' => [
            'command' => 'learning:lti-prune-nonces',
            'cadence' => ['type' => 'dailyAt', 'time' => '04:05'],
            'allowed' => ['dailyAt', 'hourly'],
            'criticality' => 'housekeeping',
            'expected_runtime_minutes' => 1,
        ],
        // Papierkorb der Wissensseiten nach Frist leeren (Feature 191, MVP-1664).
        'knowledge_pages.empty_trash' => [
            'command' => 'knowledge-pages:empty-trash',
            'cadence' => ['type' => 'dailyAt', 'time' => '04:10'],
            'allowed' => ['dailyAt'],
            'criticality' => 'housekeeping',
            'expected_runtime_minutes' => 2,
        ],
        // Phase 206: fällige Pflichtlektüre einmal je Fassung erinnern (Feature 191, MVP-2077).
        'knowledge_pages.remind_readings' => [
            'command' => 'knowledge-pages:remind-readings',
            'cadence' => ['type' => 'dailyAt', 'time' => '07:25'],
            'allowed' => ['dailyAt', 'hourly'],
            'criticality' => 'core',
            'expected_runtime_minutes' => 2,
        ],
        // Phase 206: Wissens-Radar — Fachquellen je Organisation abrufen, ein Job je Organisation (MVP-2078).
        'knowledge_sources.fetch' => [
            'command' => 'knowledge-sources:fetch',
            'cadence' => ['type' => 'dailyAt', 'time' => '05:25'],
            'allowed' => ['dailyAt', 'hourly'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 2,
        ],
        // Teile abgebrochener Uploads (MVP-1265) nach einem Tag entfernen.
        'uploads.prune_chunks' => [
            'command' => 'uploads:prune-chunks',
            'cadence' => ['type' => 'dailyAt', 'time' => '04:15'],
            'allowed' => ['dailyAt', 'hourly'],
            'criticality' => 'housekeeping',
            'expected_runtime_minutes' => 1,
        ],
        // Abend-Erinnerung bei offener Stempelung (MVP-803), vor dem automatischen Schließen.
        'attendance.open_reminder' => [
            'command' => 'attendance:remind-open',
            'cadence' => ['type' => 'dailyAt', 'time' => '19:00'],
            'allowed' => ['dailyAt', 'hourly'],
            'criticality' => 'core',
            'expected_runtime_minutes' => 1,
        ],
        // Gespeicherte Gleitzeitsalden (MVP-1550): nachts, vor dem Arbeitsbeginn; Kachel, Terminal und Prognose lesen sie.
        'flex.recompute' => [
            'command' => 'flex:recompute',
            'cadence' => ['type' => 'dailyAt', 'time' => '02:40'],
            'allowed' => ['dailyAt', 'hourly'],
            'criticality' => 'core',
            'expected_runtime_minutes' => 10,
        ],
        'attendance.close_open' => [
            'command' => 'attendance:close-open',
            'cadence' => ['type' => 'everyFifteenMinutes'],
            'allowed' => ['everyFifteenMinutes', 'everyThirtyMinutes', 'hourly'],
            'criticality' => 'core',
            'expected_runtime_minutes' => 2,
        ],
        'events.dispatch_reminders' => [
            'command' => 'events:dispatch-reminders',
            'guard' => \App\Scheduling\Guards\EventRemindersDue::class,
            'cadence' => ['type' => 'everyFiveMinutes'],
            'allowed' => ['everyFiveMinutes', 'everyFifteenMinutes'],
            'criticality' => 'core',
            'expected_runtime_minutes' => 2,
        ],
        // Tageskurzfassung des Arbeitsvorrats (Feature 179, MVP-2057): zur gewählten Ortszeit der
        // Person, höchstens einmal je Ortstag (Versandbuch work_digest_deliveries); ein verpasster
        // Lauf holt die Mail am selben Tag nach.
        'work_queue.send_digests' => [
            'command' => 'work-queue:send-digests',
            'cadence' => ['type' => 'everyFifteenMinutes'],
            'allowed' => ['everyFifteenMinutes', 'everyThirtyMinutes', 'hourly'],
            'criticality' => 'core',
            'expected_runtime_minutes' => 2,
        ],
        'tickets.scan_sla_breaches' => [
            'command' => 'tickets:scan-sla-breaches',
            'guard' => \App\Scheduling\Guards\SlaDeadlinesPending::class,
            'cadence' => ['type' => 'everyFiveMinutes'],
            'allowed' => ['everyFiveMinutes', 'everyFifteenMinutes'],
            'criticality' => 'core',
            'expected_runtime_minutes' => 2,
        ],
        // --- Hinweisgebersystem (Feature 041): Vollscan 2026-08-23 (J1) — die
        // Betriebsdoku versprach stündlich/täglich/5-min, registriert war
        // keiner der drei Läufe. `whistleblowing:scan` ist der einzige
        // Auslöser der Anhang-Quarantäne-Freigabe.
        'whistleblowing.deadlines' => [
            'command' => 'whistleblowing:deadlines',
            'cadence' => ['type' => 'hourly'],
            'allowed' => ['hourly', 'dailyAt'],
            'criticality' => 'core',
            'expected_runtime_minutes' => 2,
        ],
        'whistleblowing.retention_review' => [
            'command' => 'whistleblowing:retention-review',
            'cadence' => ['type' => 'dailyAt', 'time' => '04:40'],
            'allowed' => ['dailyAt'],
            'criticality' => 'core',
            'expected_runtime_minutes' => 2,
        ],
        'recruiting.scan_uploads' => [
            'command' => 'recruiting:scan-uploads',
            'cadence' => ['type' => 'everyFifteenMinutes'],
            'allowed' => ['everyFiveMinutes', 'everyFifteenMinutes', 'hourly'],
            'criticality' => 'core',
            'expected_runtime_minutes' => 2,
            // Wie beim Hinweisgeber-Scan: Quarantäne darf im Wartungsfenster
            // liegen bleiben, Freigabe ist kein Notfall.
            'runs_in_maintenance' => false,
        ],
        // Stellenanzeigen nach Ablaufdatum/Bewerbungsschluss auf „abgelaufen“
        // setzen. Der Lauf rechnet den Tag in UTC wie `JobPosting::isApplyable()`
        // — nach 02:00 Ortszeit ist der UTC-Tag in Sommer- und Winterzeit gewechselt.
        'recruiting.expire_postings' => [
            'command' => 'recruiting:expire-postings',
            'cadence' => ['type' => 'dailyAt', 'time' => '02:50'],
            'allowed' => ['dailyAt', 'hourly'],
            'criticality' => 'core',
            'expected_runtime_minutes' => 1,
        ],
        'whistleblowing.scan' => [
            'command' => 'whistleblowing:scan',
            'guard' => \App\Scheduling\Guards\WhistleblowingScanPending::class,
            'cadence' => ['type' => 'everyFiveMinutes'],
            'allowed' => ['everyMinute', 'everyFiveMinutes', 'everyFifteenMinutes'],
            'criticality' => 'core',
            'expected_runtime_minutes' => 3,
            // Quarantäne-Freigabe darf im Wartungsfenster liegen bleiben.
            'runs_in_maintenance' => false,
        ],
        'notifications.scan_deadlines' => [
            'command' => 'notifications:scan-deadlines',
            'cadence' => ['type' => 'hourly'],
            'allowed' => ['everyFifteenMinutes', 'everyThirtyMinutes', 'hourly', 'dailyAt'],
            'criticality' => 'core',
        ],
        // Mitarbeiter-Austritt (Feature 126, MVP-689): vorgemerkte Austritte
        // am Stichtag vollziehen (Deaktivierung, Sitzungs-/Token-Ende).
        'org.offboard_due' => [
            'command' => 'org:offboard-due',
            'cadence' => ['type' => 'dailyAt', 'time' => '00:10'],
            'allowed' => ['hourly', 'dailyAt'],
            'criticality' => 'core',
        ],
        // Fahrtenbuch-Festschreibung (Feature 137, MVP-702): Fahrten im
        // Logbook-Modus vergangener Tage nach Tagesende festschreiben.
        'travel_logs.lock_due' => [
            'command' => 'travel-logs:lock-due',
            'cadence' => ['type' => 'dailyAt', 'time' => '00:20'],
            'allowed' => ['hourly', 'dailyAt'],
            'criticality' => 'core',
        ],
        // Bekanntmachungs-Radar (Feature 108, MVP-629): Der Bund stellt einen
        // Veröffentlichungstag erst am Folgetag vollständig bereit — der Abruf
        // holt deshalb nachts den Vortag.
        'tenders.fetch_notices' => [
            'command' => 'tenders:fetch-notices',
            'cadence' => ['type' => 'dailyAt', 'time' => '05:15'],
            'allowed' => ['dailyAt', 'hourly'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 15,
        ],
        'catalog.fetch_due' => [
            'command' => 'catalog:fetch-due',
            'cadence' => ['type' => 'everyFifteenMinutes'],
            'allowed' => ['everyFifteenMinutes', 'everyThirtyMinutes', 'hourly'],
            'criticality' => 'core',
            'expected_runtime_minutes' => 10,
        ],
        // Feature 107 (W3-Rest): fällige, vorgemerkte DATANORM-Preisstände aktivieren.
        'catalog.apply_pending_prices' => [
            'command' => 'catalog:apply-pending-prices',
            'cadence' => ['type' => 'dailyAt', 'time' => '02:20'],
            'allowed' => ['hourly', 'dailyAt'],
            'criticality' => 'core',
            'expected_runtime_minutes' => 2,
        ],

        // --- Integrationen (Plugins, stündlich) ---
        'plugin.healthcheck' => [
            'command' => 'plugin:healthcheck --no-fail',
            'plugin' => '*',
            'cadence' => ['type' => 'hourly'],
            'allowed' => ['everyFifteenMinutes', 'everyThirtyMinutes', 'hourly', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 15,
        ],
        // Aufbewahrung der Plugin-Fehler-Inbox (Review 2026-08, W2c):
        // quittierte nach 30, offene nach 90 Tagen (config/plugins.php).
        'plugin.errors_prune' => [
            'command' => 'model:prune --model=App\\Models\\PluginError',
            'plugin' => '*',
            'cadence' => ['type' => 'dailyAt', 'time' => '03:40'],
            'allowed' => ['hourly', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 2,
        ],
        // Vollscan 2026-08-23 (J9): alle Prunable-Modelle (Webhook-Zustell-
        // protokolle, Integration-/Inventory-Outbox, Plugin-Fehler) nach ihren
        // Aufbewahrungsfristen räumen — vorher wuchsen acht Tabellen unbegrenzt.
        'retention.prune_models' => [
            'command' => 'model:prune',
            'cadence' => ['type' => 'dailyAt', 'time' => '03:50'],
            'allowed' => ['dailyAt'],
            'criticality' => 'core',
            'expected_runtime_minutes' => 3,
        ],
        'remote.sync_sessions' => [
            'command' => 'remote:sync-sessions',
            'plugin' => 'remote-support',
            'cadence' => ['type' => 'hourly'],
            'allowed' => ['everyFifteenMinutes', 'everyThirtyMinutes', 'hourly', 'dailyAt'],
            'criticality' => 'integration',
        ],
        'toggl.import' => [
            'command' => 'toggl:import',
            'plugin' => 'toggl',
            'cadence' => ['type' => 'hourly'],
            'allowed' => ['everyFifteenMinutes', 'everyThirtyMinutes', 'hourly', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 15,
        ],
        'toggl.push' => [
            'command' => 'toggl:push',
            'plugin' => 'toggl',
            'cadence' => ['type' => 'hourly'],
            'allowed' => ['everyFifteenMinutes', 'everyThirtyMinutes', 'hourly', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 10,
        ],
        // Phase 137 (E21): API-Import wie Toggl, sobald ein API-Zugang hinterlegt
        // ist (ohne API-Zugang überspringt der Befehl die Organisation still).
        'kimai.import' => [
            'command' => 'kimai:import',
            'plugin' => 'kimai',
            'cadence' => ['type' => 'hourly'],
            'allowed' => ['everyFifteenMinutes', 'everyThirtyMinutes', 'hourly', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 15,
        ],
        'clockify.import' => [
            'command' => 'clockify:import',
            'plugin' => 'clockify',
            'cadence' => ['type' => 'hourly'],
            'allowed' => ['everyFifteenMinutes', 'everyThirtyMinutes', 'hourly', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 15,
        ],
        // SendHelp liefert nur, was sich seit dem letzten Abruf geändert hat — der Lauf ist kurz.
        'sendhelp.import' => [
            'command' => 'sendhelp:import',
            'plugin' => 'sendhelp',
            'cadence' => ['type' => 'everyFifteenMinutes'],
            'allowed' => ['everyFifteenMinutes', 'everyThirtyMinutes', 'hourly', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 5,
        ],
        'clockify.push' => [
            'command' => 'clockify:push',
            'plugin' => 'clockify',
            'cadence' => ['type' => 'hourly'],
            'allowed' => ['everyFifteenMinutes', 'everyThirtyMinutes', 'hourly', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 10,
        ],
        'openproject.import' => [
            'command' => 'openproject:import',
            'plugin' => 'openproject',
            'cadence' => ['type' => 'hourly'],
            'allowed' => ['everyFifteenMinutes', 'everyThirtyMinutes', 'hourly', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 15,
        ],
        'todoist.sync' => [
            'command' => 'todoist:sync',
            'plugin' => 'todoist',
            'cadence' => ['type' => 'hourly'],
            'allowed' => ['everyFifteenMinutes', 'everyThirtyMinutes', 'hourly', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 15,
        ],
        // --- Aufgabenimporte Jira und Asana (Feature 169, Phase 157): Delta alle
        // 15 Minuten, Vollabgleich täglich (verspätet sichtbare Änderungen,
        // „nicht mehr sichtbar“).
        'jira.sync' => [
            'command' => 'jira:sync',
            'plugin' => 'jira',
            'cadence' => ['type' => 'everyFifteenMinutes'],
            'allowed' => ['everyFifteenMinutes', 'everyThirtyMinutes', 'hourly', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 10,
        ],
        'jira.full_sync' => [
            'command' => 'jira:sync --full',
            'plugin' => 'jira',
            'cadence' => ['type' => 'dailyAt', 'time' => '03:40'],
            'allowed' => ['hourly', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 30,
        ],
        'asana.sync' => [
            'command' => 'asana:sync',
            'plugin' => 'asana',
            'cadence' => ['type' => 'everyFifteenMinutes'],
            'allowed' => ['everyFifteenMinutes', 'everyThirtyMinutes', 'hourly', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 10,
        ],
        'asana.full_sync' => [
            'command' => 'asana:sync --full',
            'plugin' => 'asana',
            'cadence' => ['type' => 'dailyAt', 'time' => '03:50'],
            'allowed' => ['hourly', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 30,
        ],
        'glpi.sync' => [
            'command' => 'glpi:sync',
            'plugin' => 'glpi',
            'cadence' => ['type' => 'everyFifteenMinutes'],
            'allowed' => ['everyFifteenMinutes', 'everyThirtyMinutes', 'hourly', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 10,
        ],
        'glpi.full_sync' => [
            'command' => 'glpi:sync --full',
            'plugin' => 'glpi',
            'cadence' => ['type' => 'dailyAt', 'time' => '05:22'],
            'allowed' => ['hourly', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 30,
        ],
        'freescout.sync' => [
            'command' => 'freescout:sync',
            'plugin' => 'freescout',
            'cadence' => ['type' => 'everyFifteenMinutes'],
            'allowed' => ['everyFifteenMinutes', 'everyThirtyMinutes', 'hourly', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 10,
        ],
        'freescout.full_sync' => [
            'command' => 'freescout:sync --full',
            'plugin' => 'freescout',
            'cadence' => ['type' => 'dailyAt', 'time' => '05:12'],
            'allowed' => ['hourly', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 30,
        ],
        'leantime.sync' => [
            'command' => 'leantime:sync',
            'plugin' => 'leantime',
            'cadence' => ['type' => 'everyFifteenMinutes'],
            'allowed' => ['everyFifteenMinutes', 'everyThirtyMinutes', 'hourly', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 10,
        ],
        'leantime.full_sync' => [
            'command' => 'leantime:sync --full',
            'plugin' => 'leantime',
            'cadence' => ['type' => 'dailyAt', 'time' => '05:02'],
            'allowed' => ['hourly', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 30,
        ],
        'taiga.sync' => [
            'command' => 'taiga:sync',
            'plugin' => 'taiga',
            'cadence' => ['type' => 'everyFifteenMinutes'],
            'allowed' => ['everyFifteenMinutes', 'everyThirtyMinutes', 'hourly', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 10,
        ],
        'taiga.full_sync' => [
            'command' => 'taiga:sync --full',
            'plugin' => 'taiga',
            'cadence' => ['type' => 'dailyAt', 'time' => '04:52'],
            'allowed' => ['hourly', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 30,
        ],
        'plane.sync' => [
            'command' => 'plane:sync',
            'plugin' => 'plane',
            'cadence' => ['type' => 'everyFifteenMinutes'],
            'allowed' => ['everyFifteenMinutes', 'everyThirtyMinutes', 'hourly', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 10,
        ],
        'plane.full_sync' => [
            'command' => 'plane:sync --full',
            'plugin' => 'plane',
            'cadence' => ['type' => 'dailyAt', 'time' => '05:55'],
            'allowed' => ['hourly', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 30,
        ],
        'kanboard.sync' => [
            'command' => 'kanboard:sync',
            'plugin' => 'kanboard',
            'cadence' => ['type' => 'everyFifteenMinutes'],
            'allowed' => ['everyFifteenMinutes', 'everyThirtyMinutes', 'hourly', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 10,
        ],
        'kanboard.full_sync' => [
            'command' => 'kanboard:sync --full',
            'plugin' => 'kanboard',
            'cadence' => ['type' => 'dailyAt', 'time' => '05:25'],
            'allowed' => ['hourly', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 30,
        ],
        'vikunja.sync' => [
            'command' => 'vikunja:sync',
            'plugin' => 'vikunja',
            'cadence' => ['type' => 'everyFifteenMinutes'],
            'allowed' => ['everyFifteenMinutes', 'everyThirtyMinutes', 'hourly', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 10,
        ],
        'vikunja.full_sync' => [
            'command' => 'vikunja:sync --full',
            'plugin' => 'vikunja',
            'cadence' => ['type' => 'dailyAt', 'time' => '04:25'],
            'allowed' => ['hourly', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 30,
        ],
        'firefly.sync' => [
            'command' => 'firefly:sync',
            'plugin' => 'firefly',
            'cadence' => ['type' => 'hourly'],
            'allowed' => ['everyThirtyMinutes', 'hourly', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 10,
        ],
        'prestashop.sync' => [
            'command' => 'prestashop:sync',
            'plugin' => 'prestashop',
            'cadence' => ['type' => 'everyFifteenMinutes'],
            'allowed' => ['everyFifteenMinutes', 'everyThirtyMinutes', 'hourly', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 10,
        ],
        'prestashop.full_sync' => [
            'command' => 'prestashop:sync --full',
            'plugin' => 'prestashop',
            'cadence' => ['type' => 'dailyAt', 'time' => '04:40'],
            'allowed' => ['hourly', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 30,
        ],
        'shopware.sync' => [
            'command' => 'shopware:sync',
            'plugin' => 'shopware',
            'cadence' => ['type' => 'everyFifteenMinutes'],
            'allowed' => ['everyFifteenMinutes', 'everyThirtyMinutes', 'hourly', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 10,
        ],
        'shopware.full_sync' => [
            'command' => 'shopware:sync --full',
            'plugin' => 'shopware',
            'cadence' => ['type' => 'dailyAt', 'time' => '04:30'],
            'allowed' => ['hourly', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 30,
        ],
        'woocommerce.sync' => [
            'command' => 'woocommerce:sync',
            'plugin' => 'woocommerce',
            'cadence' => ['type' => 'everyFifteenMinutes'],
            'allowed' => ['everyFifteenMinutes', 'everyThirtyMinutes', 'hourly', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 10,
        ],
        'woocommerce.full_sync' => [
            'command' => 'woocommerce:sync --full',
            'plugin' => 'woocommerce',
            'cadence' => ['type' => 'dailyAt', 'time' => '04:20'],
            'allowed' => ['hourly', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 30,
        ],
        'redmine.sync' => [
            'command' => 'redmine:sync',
            'plugin' => 'redmine',
            'cadence' => ['type' => 'everyFifteenMinutes'],
            'allowed' => ['everyFifteenMinutes', 'everyThirtyMinutes', 'hourly', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 10,
        ],
        'redmine.full_sync' => [
            'command' => 'redmine:sync --full',
            'plugin' => 'redmine',
            'cadence' => ['type' => 'dailyAt', 'time' => '04:10'],
            'allowed' => ['hourly', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 30,
        ],
        'gitea.sync' => [
            'command' => 'gitea:sync',
            'plugin' => 'gitea',
            'cadence' => ['type' => 'everyFifteenMinutes'],
            'allowed' => ['everyFifteenMinutes', 'everyThirtyMinutes', 'hourly', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 10,
        ],
        'gitea.full_sync' => [
            'command' => 'gitea:sync --full',
            'plugin' => 'gitea',
            'cadence' => ['type' => 'dailyAt', 'time' => '04:00'],
            'allowed' => ['hourly', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 30,
        ],
        // --- Helpdesk-/Issue-Polling (Feature 060): Vollscan 2026-08-23 (J2) —
        // Polling ist laut Design die verlässliche Quelle („Webhook-Ausfall
        // führt zu keinem Datenverlust"), war aber nie geplant. Der Watchdog
        // blendet die Jobs auf Instanzen ohne das Plugin aus.
        'zammad.sync' => [
            'command' => 'zammad:sync',
            'plugin' => 'zammad',
            'cadence' => ['type' => 'everyFifteenMinutes'],
            'allowed' => ['everyFifteenMinutes', 'everyThirtyMinutes', 'hourly', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 5,
        ],
        'github.sync' => [
            'command' => 'github:sync',
            'plugin' => 'github',
            'cadence' => ['type' => 'hourly'],
            'allowed' => ['everyFifteenMinutes', 'everyThirtyMinutes', 'hourly', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 5,
        ],
        'gitlab.sync' => [
            'command' => 'gitlab:sync',
            'plugin' => 'gitlab',
            'cadence' => ['type' => 'hourly'],
            'allowed' => ['everyFifteenMinutes', 'everyThirtyMinutes', 'hourly', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 5,
        ],

        // --- DATEV-Online (MVP-122): Belegbilder übertragen, EXTF-Importe abfragen ---
        'datev-online.sync' => [
            'command' => 'datev-online:sync',
            'plugin' => 'datev-online',
            'cadence' => ['type' => 'dailyAt', 'time' => '02:40'],
            'allowed' => ['hourly', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 15,
        ],

        // --- Calendly-Terminbuchung (Feature 095) ---
        'calendly.backfill' => [
            'command' => 'calendly:backfill',
            'plugin' => 'calendly',
            'cadence' => ['type' => 'hourly'],
            'allowed' => ['everyFifteenMinutes', 'everyThirtyMinutes', 'hourly', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 10,
        ],
        // --- Cloud-Dokumenteingang (Feature 080, MVP-359) ---
        // Aufweck-Spur (Feature 080): kurzer Takt, läuft aber nur für
        // Verbindungen, die ein Webhook gemeldet hat — ohne Flag passiert nichts.
        'cloud-intake.wake' => [
            'command' => 'cloud-intake:wake',
            'guard' => \App\Scheduling\Guards\CloudIntakeConnectionsExist::class,
            'plugin' => 'dropbox,google-drive,msgraph,nextcloud',
            'cadence' => ['type' => 'everyFiveMinutes'],
            'allowed' => ['everyFiveMinutes', 'everyFifteenMinutes'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 5,
        ],
        'cloud-intake.sync' => [
            'command' => 'cloud-intake:sync',
            // Plugin-IDs der Intake-Adapter (CloudIntakeProvider::pluginId) — Microsoft läuft
            // über das Msgraph-Plugin, nicht über das capability-lose Sharepoint-Mirror-Plugin.
            'plugin' => 'dropbox,google-drive,msgraph,nextcloud',
            'cadence' => ['type' => 'everyFifteenMinutes'],
            'allowed' => ['everyFiveMinutes', 'everyFifteenMinutes', 'everyThirtyMinutes', 'hourly'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 10,
        ],
        // --- Upload-Kanal der Kundeneingänge (Feature 162, MVP-1078) ---
        // Übernimmt Dateien aus Nextcloud-Upload-Links und widerruft Links
        // abgeschlossener Eingänge; „Jetzt übernehmen" deckt die Eile ab.
        'customer-intakes.sync-uploads' => [
            'command' => 'customer-intakes:sync-uploads',
            'plugin' => 'nextcloud',
            'cadence' => ['type' => 'everyFifteenMinutes'],
            'allowed' => ['everyFiveMinutes', 'everyFifteenMinutes', 'everyThirtyMinutes', 'hourly'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 10,
        ],
        // --- Peppol-Eingang (Feature 066, MVP-734) ---
        // Der Provider haelt Eingaenge vor, bis sie quittiert sind; stuendlich
        // abholen reicht, ein verpasster Lauf verliert nichts.
        'peppol.receive' => [
            'command' => 'peppol:receive',
            'plugin' => 'peppol-access-point',
            'cadence' => ['type' => 'hourly'],
            'allowed' => ['everyFifteenMinutes', 'everyThirtyMinutes', 'hourly'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 10,
        ],
        // --- Cloud-Backupziele (Feature 017 Phase 32, MVP-364/365) ---
        'backup.cloud-run' => [
            'command' => 'workdiary:backup:run',
            'cadence' => ['type' => 'dailyAt', 'time' => '01:30'],
            'allowed' => ['dailyAt'],
            'criticality' => 'core',
            'expected_runtime_minutes' => 60,
        ],
        'backup.cloud-verify' => [
            'command' => 'workdiary:backup:verify',
            'cadence' => ['type' => 'weeklyOn', 'day' => 6, 'time' => '03:30'],
            'allowed' => ['dailyAt', 'weeklyOn'],
            'criticality' => 'core',
            'expected_runtime_minutes' => 30,
        ],
        // Voller Restore-Test der jüngsten Generation jeder Verbindung in ein
        // isoliertes Verzeichnis (MVP-1204): Erfolg wie Fehlschlag landen im
        // Restore-Test-Register, das Zielverzeichnis wird wieder entfernt.
        'backup.cloud-restore-test' => [
            'command' => 'workdiary:backup:restore-test',
            'cadence' => ['type' => 'monthlyOn', 'day' => 1, 'time' => '02:30'],
            'allowed' => ['weeklyOn', 'monthlyOn'],
            'criticality' => 'core',
            // 60 wie backup.run: die Überlappungssperre (× 6) bleibt unter einem Tag.
            'expected_runtime_minutes' => 60,
        ],
        // --- CardDAV-Kontakt-Lese-Sync (Bauturbo A9, MVP-329) ---
        'carddav.sync' => [
            'command' => 'carddav:sync',
            'plugin' => 'carddav',
            'cadence' => ['type' => 'hourly'],
            'allowed' => ['everyFifteenMinutes', 'everyThirtyMinutes', 'hourly', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 10,
        ],
        // --- Kalender-Publish-Abgleich (MVP-126/328, Bauturbo A8/A11): einziger
        // automatischer Weg für Termine, Dienste und Urlaube (neu, geändert,
        // abgesagt, gelöscht). Sofort geht nur der Kalender-Kanal der
        // Benachrichtigungen über den CalendarEventPublishJob hinaus. ---
        'caldav.publish' => [
            'command' => 'caldav:publish',
            'plugin' => 'caldav',
            'cadence' => ['type' => 'dailyAt', 'time' => '04:35'],
            'allowed' => ['everyThirtyMinutes', 'hourly', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 15,
        ],
        // Kalender-Rückimport (Feature 121, MVP-610b; nur two_way-Opt-in).
        'caldav.import' => [
            'command' => 'caldav:import',
            'plugin' => 'caldav',
            'cadence' => ['type' => 'hourly'],
            'allowed' => ['everyFifteenMinutes', 'everyThirtyMinutes', 'hourly', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 10,
        ],
        // Beleg-Rückabruf aus sevDesk (Feature 122, MVP-611) samt Positionen und
        // Nummernrückmeldung; deshalb kein `accounting:pull-vouchers --plugin=sevdesk` (MVP-1490).
        'sevdesk.pull-vouchers' => [
            'command' => 'sevdesk:pull-vouchers',
            'plugin' => 'sevdesk',
            'cadence' => ['type' => 'dailyAt', 'time' => '05:05'],
            'allowed' => ['hourly', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 10,
        ],
        // Kontakt-Rückweg aus sevDesk und easybill (MVP-1502): nur bei „Buchhaltung führt“,
        // sonst ohne API-Aufruf.
        'sevdesk.pull-contacts' => [
            'command' => 'sevdesk:pull-contacts',
            'plugin' => 'sevdesk',
            'cadence' => ['type' => 'hourly'],
            'allowed' => ['hourly', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 10,
        ],
        'easybill.pull-contacts' => [
            'command' => 'easybill:pull-contacts',
            'plugin' => 'easybill',
            'cadence' => ['type' => 'hourly'],
            'allowed' => ['hourly', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 10,
        ],
        // Beleg-Rückabruf aus Invoice Ninja (Feature 176, Phase 158).
        'invoiceninja.pull-vouchers' => [
            'command' => 'accounting:pull-vouchers --plugin=invoiceninja',
            'plugin' => 'invoiceninja',
            'cadence' => ['type' => 'hourly'],
            'allowed' => ['hourly', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 10,
        ],
        // Beleg-Rückabruf aus Akaunting (Feature 176, Phase 158).
        'akaunting.pull-vouchers' => [
            'command' => 'accounting:pull-vouchers --plugin=akaunting',
            'plugin' => 'akaunting',
            'cadence' => ['type' => 'hourly'],
            'allowed' => ['hourly', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 10,
        ],
        // Belegspiegel easybill, JTL-Wawi und InvoicePlane (MVP-1490): Umsatz,
        // Kundenwert, Portal, offene Posten und Belegfluss lesen den Spiegel.
        // Gate `VoucherPullerScheduleRuleTest`: jeder registrierte Puller hat einen Lauf.
        'easybill.pull-vouchers' => [
            'command' => 'accounting:pull-vouchers --plugin=easybill',
            'plugin' => 'easybill',
            'cadence' => ['type' => 'hourly'],
            'allowed' => ['hourly', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 10,
        ],
        'jtl.pull-vouchers' => [
            'command' => 'accounting:pull-vouchers --plugin=jtl_wawi',
            'plugin' => 'jtl_wawi',
            'cadence' => ['type' => 'hourly'],
            'allowed' => ['hourly', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 10,
        ],
        'invoiceplane.pull-vouchers' => [
            'command' => 'accounting:pull-vouchers --plugin=invoiceplane',
            'plugin' => 'invoiceplane',
            'cadence' => ['type' => 'hourly'],
            'allowed' => ['hourly', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 10,
        ],
        'msgraph.publish' => [
            'command' => 'msgraph:publish',
            'plugin' => 'msgraph',
            'cadence' => ['type' => 'dailyAt', 'time' => '04:45'],
            'allowed' => ['everyThirtyMinutes', 'hourly', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 15,
        ],
        // Zwei-Wege-Kalender-Rückimport (Feature 102, C3; nur two_way-Opt-in).
        'msgraph.calendar-import' => [
            'command' => 'msgraph:calendar-import',
            'plugin' => 'msgraph',
            'cadence' => ['type' => 'hourly'],
            'allowed' => ['everyFifteenMinutes', 'everyThirtyMinutes', 'hourly', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 10,
        ],
        // Microsoft-To-Do-Abgleich (Feature 102, Schnitt E; Todoist-Muster).
        'msgraph.todo-sync' => [
            'command' => 'msgraph:todo-sync',
            'plugin' => 'msgraph',
            'cadence' => ['type' => 'hourly'],
            'allowed' => ['everyFifteenMinutes', 'everyThirtyMinutes', 'hourly', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 15,
        ],
        // Graph-Change-Notification-Subscriptions des Dokumenteingangs
        // (MS365-Plan §8): täglich anlegen/erneuern (driveItem < 30 Tage).
        'msgraph.subscriptions' => [
            'command' => 'msgraph:subscriptions',
            'plugin' => 'msgraph',
            'cadence' => ['type' => 'dailyAt', 'time' => '04:20'],
            'allowed' => ['hourly', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 5,
        ],
        // Google-Drive-Push-Kanäle des Dokumenteingangs (Feature 080; Audit
        // 2026-08, W4.4): Kanäle laufen ~24 h und lassen sich NICHT
        // verlängern — deshalb dreimal täglich neu anlegen statt einmal wie
        // bei Graph.
        'google-drive.subscriptions' => [
            'command' => 'google-drive:subscriptions',
            'plugin' => 'google-drive',
            'cadence' => ['type' => 'cron', 'expression' => '35 */8 * * *'],
            'allowed' => ['cron', 'hourly', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 5,
        ],
        'google-calendar.publish' => [
            'command' => 'google-calendar:publish',
            'plugin' => 'google_calendar',
            'cadence' => ['type' => 'dailyAt', 'time' => '04:55'],
            'allowed' => ['everyThirtyMinutes', 'hourly', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 15,
        ],
        // Kalender-Rückimport (Feature 121, MVP-610a; nur two_way-Opt-in).
        'google-calendar.import' => [
            'command' => 'google-calendar:import',
            'plugin' => 'google_calendar',
            'cadence' => ['type' => 'hourly'],
            'allowed' => ['everyFifteenMinutes', 'everyThirtyMinutes', 'hourly', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 10,
        ],
        'openproject.push' => [
            'command' => 'openproject:push',
            'plugin' => 'openproject',
            'cadence' => ['type' => 'hourly'],
            'allowed' => ['everyFifteenMinutes', 'everyThirtyMinutes', 'hourly', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 15,
        ],
        'lexoffice.sync_contacts' => [
            'command' => 'lexoffice:sync-contacts',
            'plugin' => 'lexoffice',
            'cadence' => ['type' => 'hourly'],
            'allowed' => ['everyFifteenMinutes', 'everyThirtyMinutes', 'hourly', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 15,
        ],
        // --- Reselling-Register (Feature 152, MVP-758): Perioden vorrollen ---
        'resale.sync_domains' => [
            'command' => 'resale:sync-domains',
            'cadence' => ['type' => 'dailyAt', 'time' => '05:10'],
            'allowed' => ['hourly', 'dailyAt'],
            'criticality' => 'core',
            'expected_runtime_minutes' => 2,
        ],
        'resale.sync_purchases' => [
            'command' => 'resale:sync-purchases',
            'cadence' => ['type' => 'dailyAt', 'time' => '05:20'],
            'allowed' => ['hourly', 'dailyAt'],
            'criticality' => 'core',
            'expected_runtime_minutes' => 2,
        ],
        'resale.sync_periods' => [
            'command' => 'resale:sync-periods',
            'cadence' => ['type' => 'dailyAt', 'time' => '06:05'],
            'allowed' => ['hourly', 'dailyAt'],
            'criticality' => 'core',
            'expected_runtime_minutes' => 2,
        ],
        // Anbieterrechnungen als Einkauf (Phase 175): Rechnungseingang, danach Belege, die nur im
        // Buchhaltungsprogramm liegen; nach dem täglichen Volllauf des Belegspiegels.
        'resale.import_incoming' => [
            'command' => 'resale:import-incoming --days=60',
            'cadence' => ['type' => 'dailyAt', 'time' => '06:15'],
            'allowed' => ['hourly', 'dailyAt'],
            'criticality' => 'core',
            'expected_runtime_minutes' => 3,
        ],
        // Vorschlagslauf (Feature 185, MVP-1406): stündlich um :20, nach dem Lexoffice-Belegspiegel (:00); sichere Treffer werden bestätigt.
        'resale.propose' => [
            'command' => 'resale:propose',
            'cadence' => ['type' => 'cron', 'expression' => '20 * * * *'],
            'allowed' => ['cron', 'hourly', 'everyThirtyMinutes', 'dailyAt'],
            'criticality' => 'core',
            'expected_runtime_minutes' => 5,
        ],
        // Serienrechnung bei lokaler Rechnungshoheit (Feature 152, 2026-09-11):
        // nach dem Vorrollen lokale Rechnungsentwürfe je Empfänger; der
        // Org-Schalter resale.auto_local_drafts entscheidet im Befehl.
        'resale.draft_local' => [
            'command' => 'resale:draft-local',
            'cadence' => ['type' => 'dailyAt', 'time' => '06:20'],
            'allowed' => ['hourly', 'dailyAt'],
            'criticality' => 'core',
            'expected_runtime_minutes' => 3,
        ],
        // Serienlauf nach außen (Feature 185, MVP-1438): monatlich je Empfänger mit externer
        // Rechnungshoheit eine Übergabe an sein Buchhaltungsprogramm mit allem, was bis zum
        // Vorlauf fällig wird; der Org-Schalter resale.auto_external_drafts entscheidet im Befehl.
        'resale.draft_external' => [
            'command' => 'resale:draft-external',
            'cadence' => ['type' => 'monthlyOn', 'day' => 1, 'time' => '06:25'],
            'allowed' => ['dailyAt', 'weeklyOn', 'monthlyOn'],
            'criticality' => 'core',
            'expected_runtime_minutes' => 5,
        ],
        // Review 2026-09-10 (A5): wöchentlicher Reselling-Digest an die Nutzer
        // mit reselling.manage — fällige Perioden, Vorschläge, Halterlücken,
        // Verlängerungen; ohne Befund wird nichts verschickt.
        'resale.digest' => [
            'command' => 'resale:digest',
            'cadence' => ['type' => 'weeklyOn', 'day' => 1, 'time' => '06:45'],
            'allowed' => ['dailyAt', 'weeklyOn'],
            'criticality' => 'housekeeping',
            'expected_runtime_minutes' => 3,
        ],
        // Review 2026-09-10 (A8): abgelegte Anbieter-Exporte (Endkunden-PII)
        // nach 90 Tagen löschen; der Import-Datensatz bleibt als Historie.
        'resale.prune_imports' => [
            'command' => 'resale:prune-imports',
            'cadence' => ['type' => 'dailyAt', 'time' => '05:30'],
            'allowed' => ['dailyAt', 'weeklyOn'],
            'criticality' => 'housekeeping',
            'expected_runtime_minutes' => 1,
        ],
        'lexoffice.sync_articles' => [
            'command' => 'lexoffice:sync-articles',
            'plugin' => 'lexoffice',
            'cadence' => ['type' => 'hourly'],
            'allowed' => ['everyFifteenMinutes', 'everyThirtyMinutes', 'hourly', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 15,
        ],
        // Serienvorlagen als Plan-Quelle (Feature 185, MVP-1409): täglich, dazu nach dem stündlichen Belegsync.
        'lexoffice.sync_recurring_templates' => [
            'command' => 'lexoffice:sync-recurring-templates',
            'plugin' => 'lexoffice',
            'cadence' => ['type' => 'dailyAt', 'time' => '05:40'],
            'allowed' => ['hourly', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 5,
        ],
        'lexoffice.sync_vouchers' => [
            'command' => 'lexoffice:sync-vouchers',
            'plugin' => 'lexoffice',
            'cadence' => ['type' => 'hourly'],
            'allowed' => ['everyFifteenMinutes', 'everyThirtyMinutes', 'hourly', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 5, // inkrementell seit perf-05; der Volllauf ist ein eigener Job
        ],
        // Volllauf je Kontakt mit Archivierung verschwundener Belege (perf-05): einmal täglich statt stündlich.
        'lexoffice.sync_vouchers_full' => [
            'command' => 'lexoffice:sync-vouchers --full',
            'plugin' => 'lexoffice',
            'cadence' => ['type' => 'dailyAt', 'time' => '05:50'],
            'allowed' => ['dailyAt', 'weeklyOn'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 15,
        ],
        'jtl.sync' => [
            'command' => 'jtl:sync',
            'plugin' => 'jtl_wawi',
            'cadence' => ['type' => 'hourly'],
            'allowed' => ['everyFifteenMinutes', 'everyThirtyMinutes', 'hourly', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 15,
        ],
        // --- Billbee-Multichannel-Sync (Feature 093, MVP-433/434) ---
        'billbee.sync' => [
            'command' => 'billbee:sync',
            'plugin' => 'billbee',
            'cadence' => ['type' => 'everyFifteenMinutes'],
            'allowed' => ['everyFifteenMinutes', 'everyThirtyMinutes', 'hourly', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 10,
        ],
        // --- Etsy-Marktplatz-Sync (Feature 101, MVP-495/498) ---
        'etsy.sync' => [
            'command' => 'etsy:sync',
            'plugin' => 'etsy',
            'cadence' => ['type' => 'everyFifteenMinutes'],
            'allowed' => ['everyFifteenMinutes', 'everyThirtyMinutes', 'hourly', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 10,
        ],
        // --- easybill-Belegdateien (PDF/E-Rechnung) ins DMS (Feature 093, MVP-431);
        // den Belegspiegel liest `easybill.pull-vouchers` ---
        'easybill.sync' => [
            'command' => 'easybill:sync',
            'plugin' => 'easybill',
            'cadence' => ['type' => 'hourly'],
            'allowed' => ['everyFifteenMinutes', 'everyThirtyMinutes', 'hourly', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 10,
        ],
        // orgaMAX: Stammdaten, Artikelkatalog und Belegspiegel samt Positionen (MVP-1501);
        // deshalb kein `accounting:pull-vouchers --plugin=orgamax`.
        'orgamax.sync' => [
            'command' => 'orgamax:sync',
            'plugin' => 'orgamax',
            'cadence' => ['type' => 'hourly'],
            'allowed' => ['everyFifteenMinutes', 'everyThirtyMinutes', 'hourly', 'dailyAt'],
            'criticality' => 'integration',
            'expected_runtime_minutes' => 15,
        ],

        // --- Druck: Löschfristen der Produktionsdateien (MVP-459) ---
        // Entfernt nur die Kundendatei; Auftrag/Snapshot/Hash bleiben als
        // kaufmännischer Nachweis erhalten.
        'print.purge_files' => [
            'command' => 'print:purge-files',
            'cadence' => ['type' => 'dailyAt', 'time' => '03:45'],
            'allowed' => ['dailyAt', 'weeklyOn'],
            'criticality' => 'core',
            'expected_runtime_minutes' => 5,
        ],

        // --- Tätigkeitsrecherche: Suchindex abgleichen (Feature 153, MVP-770) ---
        // Holt nach, was Observer nicht sehen (Massenänderungen, FK-Kaskaden),
        // und räumt verwaiste Dokumente weg. Abends, im Betriebsfenster.
        'search.reconcile' => [
            'command' => 'search:reconcile',
            'cadence' => ['type' => 'dailyAt', 'time' => '21:50'],
            'allowed' => ['hourly', 'dailyAt'],
            'criticality' => 'housekeeping',
            'expected_runtime_minutes' => 10,
        ],

        // --- Sonderpläne ---
        'payroll.import_minimum_wages' => [
            'command' => 'payroll:import-minimum-wages',
            'cadence' => ['type' => 'cron', 'expression' => '0 4 15 1,7 *'],
            'allowed' => ['cron', 'monthlyOn'],
            'criticality' => 'core',
        ],
    ],
];
