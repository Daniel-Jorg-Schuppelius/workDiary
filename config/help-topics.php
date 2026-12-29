<?php
/*
 * Created on   : Thu Jun 11 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : help-topics.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

/*
 * Kontextbezogene Prozesshilfe (Feature 039): Map von Route-Namen-Mustern auf
 * Hilfe-Topic-Codes (resources/help/{locale}/{topic}.md). Wildcards wie bei
 * NavGate/FeatureFlagResolver über Str::is. Reihenfolge ist relevant: der
 * ERSTE Treffer gewinnt — spezifische Muster daher vor breiten Wildcards
 * eintragen. Exakte Route-Namen werden vor den Mustern geprüft.
 *
 * Sichtbarkeit (audience-Filter) wird NICHT hier, sondern serverseitig über
 * HelpContextResolver::visibleTopicFor() + HelpTopicResolver geprüft.
 */

return [

    // Bewusste Ausnahmen der Abdeckungsprüfung (composer help:coverage). Sie
    // verlangt für jede benannte GET-Route außerhalb von API und Anmeldung ein
    // Topic; hier steht, was keine Seite im App- oder Portal-Layout ist.
    'coverage_exceptions' => [
        // Die Hilfe selbst.
        'help.topics.show',
        'help.search',
        'customer.help.*',
        // Öffentliche Seiten ohne Anmeldung und ohne App-Layout: Token-Links,
        // Karriereseiten, Kiosk, Zahlungslink, Rechtstexte, Auskunftsportal.
        'external.show',
        'quotes.portal.show',
        'careers.*',
        'kiosk.show',
        'interview-offers.show',
        'payments.*',
        'agreements.public-*',
        'audit-packages.public-*',
        'crisis-status.public',
        'inspection-order.public',
        'investment-proposal.public',
        'supplier-questionnaire.public',
        'sustainability-excerpt.public',
        // Phase 206: Website-Anfragen (Feature 219) — Anfrageformular und Aufnahmelink.
        'web-inquiry.*',
        'lead-intake-form.*',
        'dsar.*',
        'legal.*',
        // PunchOut-Katalog und OCI-Rücksprung laufen im Einkaufssystem des
        // Kunden; die Verwaltung (b2b-catalog.*) ist gemappt.
        'b2b-punchout.*',
        'oci-carts.result',
        // Anmeldung über SSO: Gastlayout ohne Hilfe-Knopf.
        'sso.*',
        // Ziel nach dem Login (MVP-799): reine Weiterleitung.
        'start',
        // Druckansichten im Print-Layout.
        'print.*',
        // Technische Endpunkte: Dateien, JSON, API-Dokumentation.
        'attachments.download',
        // Mail-Dateien (Feature 204): Original-HTML im Rahmen und Anhang-Download.
        'attachments.mail.html',
        'attachments.mail.part',
        'branding.logo',
        'push.vapid',
        'security.txt',
        'msgraph.availability',
        'dictations.show',
        'l5-swagger.*',
        // Komponenten-Vorschau (MVP-958): Entwicklungswerkzeug des Betreibers.
        'admin.ui-patterns.*',
    ],

    'routes' => [
        // Hilfecenter-Vollseite (Feature 039, MVP-752): Hilfe zur Hilfe.
        'help.center.*' => 'help.center',
        // Belegfluss (Feature 105) und Belegkette (MVP-1057): Rechnungs- und
        // Angebotsliste leiten hierher um, die Seiten heißen aber nicht *.index.
        'billing.feed' => 'billing.feed',
        'billing.chain' => 'billing.chain',
        // Zuordnungs-Inbox: eigenes Thema, weil sie das Abrechnungsrecht verlangt
        // und admin.integrations nur die Verwaltung sieht.
        'admin.integration.inbox*' => 'admin.integration-inbox',
        // NIST-CSF-Sichten (Funktionsabdeckung + Crosswalk).
        'isms.csf*' => 'isms.csf',
        // Persönlicher Einstieg je Rolle (MVP-911).
        'me.onboarding*' => 'onboarding.personal',
        // Eigenauskunft Personalakte (Feature 141) — vor personnel-file.*.
        'account.personnel-file*' => 'account.personnel-file',
        // Zustimmungsseite für KI-Assistenten (MVP-1065).
        'mcp.oauth.authorize' => 'account.ai-assistant',
        // Kundenportal-Schulungen (Feature 149, MVP-742): fehlte im Register
        // (MVP-797, Befund C3-28) — die uebrigen customer.*-Routen sind gemappt.
        'customer.learning.*' => 'customer-portal.learning',
        // Oberflächen-Konfiguration (Feature 081): Funktionsumfang,
        // Menüanpassung und Funktionskatalog. Einrichtung (Feature 165).
        'admin.scope.setup' => 'scope.setup',
        'admin.scope.growth' => 'scope.growth',
        'admin.scope.*' => 'scope.overview',
        // Arbeitsbereiche — schaltbare Fokus-Ansichten (Feature 082)
        'admin.workspaces.*' => 'workspaces.overview',
        // Eigene Arbeitsbereiche (Feature 082 Phase 2, MVP-731)
        'me.workspaces.*' => 'workspaces.personal',
        'me.navigation.*' => 'navigation.customize',
        'me.functions' => 'navigation.customize',
        // Bereichsseiten und Einstellungsseite (Phase 200)
        'nav.area' => 'navigation.interface',
        'settings.hub' => 'navigation.interface',
        // PDF-Dokumentdesign / Firmenbogen (Feature 076, Phase 28)
        'admin.document-design.*' => 'admin.document-design',
        'admin.accounting-migration.*' => 'admin.accounting-migration',
        // Lokale Buchhaltung (Feature 125, MVP-678): Einrichtung, Buchen,
        // Abschluss und Auswertungen.
        'finance.accounting.setup' => 'accounting.overview',
        'finance.accounting.accounts.*' => 'accounting.overview',
        'finance.accounting.journal.*' => 'accounting.posting',
        'finance.accounting.inbox.*' => 'accounting.posting',
        'finance.accounting.rules.*' => 'accounting.posting',
        'finance.accounting.exchange-rates.*' => 'accounting.posting',
        'finance.accounting.open-items.*' => 'accounting.posting',
        'finance.accounting.recurring.*' => 'accounting.posting',
        'finance.accounting.closing.*' => 'accounting.closing',
        // Steuertermine (Feature 125, MVP-686).
        'finance.accounting.filings.*' => 'accounting.filings',
        'reports.accounting.*' => 'accounting.closing',
        // Schreibfehler-Wörterbuch für Positionstexte
        'admin.text-corrections.*' => 'admin.text-corrections',
        // Such-Synonyme der Tätigkeitsrecherche (Feature 153)
        'admin.search-synonyms.*' => 'admin.search-synonyms',
        // orgaMAX-Buchhaltung-Plugin (Feature 077, Phase 29)
        'admin.orgamax.*' => 'admin.orgamax',
        'admin.etsy.*' => 'admin.etsy',
        // Freie Mandanten-Dimensionen (Feature 103, MVP-514 P2).
        'admin.time-dimensions.*' => 'admin.time-dimensions',
        // Rollpläne (MVP-522): rollierende Dienst-Vorplanung.
        'admin.shift-rotations.*' => 'admin.shift-rotations',
        // Zeitkonten (MVP-526): Verwaltung, eigene Sicht, Auswertung.
        'admin.time-accounts.*' => 'admin.time-accounts',
        'time-accounts.*' => 'time-accounts.overview',
        'reports.time-accounts' => 'time-accounts.overview',
        'reports.time-account-comparison' => 'time-accounts.overview',
        // Versionsvergleich (MVP-528) + gespeicherte Ansichten (MVP-529).
        'admin.audit-diff.*' => 'admin.audit-diff',
        'report-views.*' => 'reports.saved-views',
        // ── Nachträge 2026-07-10: Phasen 19–24 + Lücken-Sweep ──────────
        // Bewerbungen/Ausschreibungen (Feature 068)
        'tenders.*' => 'applications.overview',
        'tender-radar.*' => 'tenders.radar',
        'tenders.cockpit' => 'tenders.radar',
        'tenders.submit-wizard' => 'tenders.documents',
        'bill-of-quantities.packages*' => 'tenders.documents',
        'recruiting.*' => 'applications.overview',
        'applications.report' => 'applications.overview',
        // Reklamation/Gewährleistung (Feature 072)
        'claims.*' => 'claims.overview',
        // Menü-/Buffetplanung Partyservice (MVP-455)
        'recipe-menus.*' => 'recipes.menus',
        // Plugin-Admin-Seiten ohne eigenes Topic → generische Integrationen.
        // Eigenes Topic seit MVP-797 (Befund P8-22) — zuvor generisch.
        'admin.calendly.*' => 'admin.calendly',
        // DATEV-Online (MVP-122): Anmeldung, Mandant, Buchungsstapel, Belegbilder.
        'admin.datev-online.*' => 'admin.datev-online',
        // EBICS-Bankzugang (MVP-124).
        'finance.bank-accounts.ebics.*' => 'finance.ebics',
        'admin.fritzbox.*' => 'admin.fritzbox',
        // Globale Suche
        'search.*' => 'search.overview',
        // Security-Event-Log (Feature 096) → bestehendes Sicherheits-Topic.
        'admin.security-events.*' => 'admin.security',
        // Personenbeförderung Taxi/Mietwagen (MVP-456)
        'passenger-rides.*' => 'passenger.overview',
        'passenger-masterdata.*' => 'passenger.overview',
        'passenger-settlements.*' => 'passenger.overview',
        // Druckerzeugnisse/Kopiershop (MVP-459)
        'print-orders.*' => 'print.orders',

        // Kundenvereinbarungen (Feature 157): eigenes Thema vor dem Sammelmuster.
        'contracts.signing.*' => 'contracts.agreements',
        'contracts.*' => 'contracts.overview',
        // Cloud-Dokumenteingang (Feature 080).
        'admin.cloud-intake.*' => 'cloud-intake.overview',
        // Importbericht teilt sich das Topic mit der Admin-Seite (Feature 080 P9).
        'reports.cloud-intake' => 'cloud-intake.overview',
        // Cloud-Backupziele (Feature 017 Phase 32).
        'admin.backup-targets.*' => 'backup-targets.overview',
        // Produktstamm (Typ-Ebene, MVP-354).
        'products.*' => 'products.overview',
        'supplier-scorecards.*' => 'supplier-scorecards.overview',
        // Domainverwaltung / DomainReselling (Feature 083, module.domain):
        // Admin richtet die Provider-Verbindung ein; das Modul verwaltet
        // Portfolio, DNS, Laufzeiten und Reseller/Subuser (ein Topic).
        'admin.domain-provider.*' => 'admin.domain-provider',
        'domains.*' => 'domains.overview',
        'domain-reseller.*' => 'domains.overview',
        // Offline-Sync (Feature 035, MVP-351): Offline-Änderungs-Seite.
        'offline.*' => 'offline.changes',
        // Geräte-/Maschinenverleih (Feature 073)
        'rental.*' => 'rental.overview',
        // Entsorgungsakte (Feature 100, module.entsorgung)
        'disposal.*' => 'disposal.overview',
        // Leasing/Finanzierung/Asset-Verträge (Feature 074)
        'asset-finance.*' => 'asset-finance.overview',
        // Prüfmittel/Eichung/Kalibrierung (Feature 075)
        'asset-compliance.*' => 'asset-compliance.overview',
        // Krisenmanagement (Feature 070)
        'crisis.*' => 'crisis.overview',
        // Investitionsplanung (Feature 069)
        'investments.*' => 'investments.overview',
        // Nachhaltigkeit/ESG (Feature 071)
        'sustainability.*' => 'sustainability.overview',
        // Angebote (Feature 066)
        'quotes.index' => 'quotes.overview',
        'quotes.show' => 'quotes.overview',
        // Angebots-Nachfassen (Feature 112, MVP-601)
        'quotes.follow-ups.*' => 'quotes.follow-ups',
        'quotes.win-rate' => 'quotes.follow-ups',
        'quotes.*' => 'quotes.overview',
        'order-confirmations.*' => 'quotes.overview',
        'delivery-notes.*' => 'quotes.overview',
        // Bürgschaften (Feature 114) und Gewährleistung (Feature 115)
        'guarantees.*' => 'guarantees.overview',
        'warranties.*' => 'warranties.overview',
        // SEPA-Zahlungsausgang und Mandatsregister (Feature 120, MVP-609):
        // ein Thema, weil Zahllauf und Mandat dieselbe Sache aus zwei Richtungen sind.
        'finance.payment-runs.*' => 'finance.sepa',
        'finance.mandates.*' => 'finance.sepa',
        // Zählerstands-Faktura (Feature 116, MVP-605)
        'metering.*' => 'metering.billing',
        // Kundenrundschreiben (Feature 119, MVP-608)
        'circulars.*' => 'circulars.overview',
        // Steuerregelmatrix (Phase 23) + E-Rechnungs-Eingang + GoBD
        'finance.tax-rules.*' => 'finance.tax-rules',
        'finance.incoming-invoices.*' => 'finance.incoming-invoices',
        'finance.gobd.*' => 'finance.gobd',
        // Agiles PM (Feature 064)
        'agile.*' => 'agile.overview',
        // GAEB-Leistungsverzeichnisse (Feature 049)
        // Feature 109: Kostengruppen haben ein eigenes Thema — vor der
        // Sammelregel, sonst greift boq.overview zuerst.
        'bill-of-quantities.cost-groups' => 'boq.cost-groups',
        'bill-of-quantities.catalog-assignment*' => 'boq.cost-groups',
        'bill-of-quantities.catalog-edition' => 'boq.cost-groups',
        'catalog-rules.*' => 'boq.cost-groups',
        'cost-catalogs.*' => 'boq.cost-groups',
        'projects.hoai-report' => 'boq.cost-groups',
        'bill-of-quantities.calculation-data' => 'boq.cost-groups',
        'bill-of-quantities.*' => 'boq.overview',
        // Lieferantenkataloge (Feature 050) + Preis-/Margenregeln
        'supplier-catalogs.*' => 'supplier-catalogs.overview',
        'pricing-margin-rules.*' => 'pricing.margin-rules',
        // Ideenlandkarten (Feature 054)
        'ideas.*' => 'ideas.overview',
        // Genehmigungs-Register
        'permits.*' => 'permits.overview',
        // Standortbasierte Zeiterfassung (Geofences/Geräte/Review)
        'geofences.*' => 'location.overview',
        'location.*' => 'location.overview',
        // Helpdesk-Verwaltung (Feature 065): Board/Queues/Routing/Berichte
        'helpdesk.board.*' => 'helpdesk.overview',
        'helpdesk.queues.*' => 'helpdesk.overview',
        'helpdesk.routing.*' => 'helpdesk.overview',
        'helpdesk.reports.*' => 'helpdesk.overview',
        'helpdesk.tickets.*' => 'helpdesk.overview',
        // Servicekatalog + Genehmigungs-Inbox (Feature 065, MVP-154):
        // bewusst KEIN neues Topic (Paritätspflicht ×alle Locales).
        'servicedesk.catalog.*' => 'helpdesk.overview',
        'servicedesk.order.*' => 'helpdesk.overview',
        'servicedesk.service-map.*' => 'helpdesk.overview',
        // Problem-Management (Feature 065, MVP-156): gleiches Topic.
        'servicedesk.problems.*' => 'helpdesk.overview',
        // Change-/CAB-Management (Feature 065, MVP-157): gleiches Topic.
        'servicedesk.changes.*' => 'helpdesk.overview',
        'servicedesk.change-templates.*' => 'helpdesk.overview',
        // Externe Bestands-Outbox (E1): Konfliktliste
        'inventory.conflicts.*' => 'inventory.conflicts',
        // Externe Kontakte = externe Protokoll-Teilnehmer
        'external-contacts.*' => 'external.participants',
        // SLA-Verträge
        'sla-contracts.*' => 'sla.overview',
        // Verfahrenslauf-Detail (Designer/Läufe sind bereits gemappt)
        'procedure-runs.*' => 'procedures.run',
        // ISMS-Auditprogramme → bestehendes Audit-Topic
        'isms.audit-programs.*' => 'isms.audits',
        // Startseite → Dashboard-Hilfe
        'home' => 'dashboard.overview',
        // Admin: Integrationen — eigenes Thema je Anbindung mit eigener Seite (MVP-1085), der Rest im Überblick
        'admin.caldav.*' => 'admin.caldav',
        'admin.carddav.*' => 'admin.carddav',
        'admin.clockify.*' => 'admin.clockify',
        'admin.cti.*' => 'admin.integrations',
        'admin.google-calendar.*' => 'admin.google-calendar',
        'admin.msgraph.*' => 'admin.msgraph',
        'admin.sharepoint.*' => 'admin.sharepoint',
        'admin.jtl.*' => 'admin.jtl-wawi',
        'admin.billbee.*' => 'admin.billbee',
        'admin.kimai.*' => 'admin.kimai',
        'admin.sendhelp.*' => 'admin.integrations',
        'admin.mail.*' => 'admin.integrations',
        'admin.todoist.*' => 'admin.todoist',
        // Aufgabenimporte Jira und Asana (Phase 157).
        'admin.jira.*' => 'admin.jira',
        'admin.asana.*' => 'admin.asana',
        // Open-Source-Aufgabenimporte (Phase 158 Welle 3): ein Thema für alle sieben.
        'admin.vikunja.*' => 'admin.oss-task-imports',
        'admin.kanboard.*' => 'admin.oss-task-imports',
        'admin.plane.*' => 'admin.oss-task-imports',
        'admin.taiga.*' => 'admin.oss-task-imports',
        'admin.leantime.*' => 'admin.oss-task-imports',
        'admin.freescout.*' => 'admin.oss-task-imports',
        'admin.glpi.*' => 'admin.oss-task-imports',
        'admin.firefly.*' => 'admin.firefly',
        'admin.prestashop.*' => 'admin.prestashop',
        'admin.shopware.*' => 'admin.shopware',
        'admin.woocommerce.*' => 'admin.woocommerce',
        'admin.redmine.*' => 'admin.redmine',
        'admin.gitea.*' => 'admin.gitea',
        'admin.webdav.*' => 'admin.webdav',
        'admin.zammad.*' => 'admin.zammad',
        'admin.chat.*' => 'admin.integrations',
        'admin.terminals.*' => 'admin.integrations',
        'admin.shipments.*' => 'admin.shipping-carriers',
        'admin.sso.*' => 'admin.sso',
        'admin.integration.mappings.*' => 'admin.integrations',
        // Admin: Betrieb (Betriebsaufgaben, Scheduler, Wartungsfenster)
        'admin.operations.*' => 'admin.operations',
        'admin.scheduler.*' => 'admin.scheduler',
        'admin.ai.*' => 'ai.services', // Feature 025 KI-Dienste + Gedächtnis
        'ai.suggestions.*' => 'ai.services',
        'admin.maintenance-windows.*' => 'admin.operations',
        // Admin: Systemeinstellungen, Datenhoheit, Kostenstellenregeln
        'admin.settings.*' => 'admin.settings',
        'admin.data-ownership.*' => 'admin.data-ownership',
        'admin.cost-center-rules.*' => 'admin.cost-center-rules',
        // Lohnarten-Mapping + Export-Lieferung (A21 · MVP-019): Teil des
        // Zeit-Export-Prozesses, gleicher Hilfetext wie exports.*.
        'admin.wage-type-mappings.*' => 'exports.payroll',
        // Fernwartungszugriffe → bestehendes Remote-Support-Topic
        'admin.support.grants.*' => 'admin.remote-support',

        // Fehlermeldesystem (Feature 041, MVP-053)
        'problem-reports.*' => 'support.report-problem',
        'admin.problem-reports.*' => 'support.report-problem',
        // Wünsche an die App (Feature 206): Liste der Organisation und Plattformsicht.
        'wishes.*' => 'wishes.overview',
        'admin.wishes.*' => 'admin.wishes',

        // Tagesübersicht, Kanban und interne Kommunikation
        'today.*' => 'work.overview',
        'kanban.*' => 'work.overview',
        'tasks.global.*' => 'work.overview',
        'chat.*' => 'communication.chat',
        'mailclient.*' => 'communication.mail',
        'address-book.*' => 'communication.mail',

        // Arbeitsliste und Auftragsbuch
        'duties.index' => 'duties.overview',
        // Notfall-/Bereitschaftseinsätze münden in die Arbeitsliste.
        'assignments.*' => 'duties.overview',
        'diary.index' => 'diary-entries.create',
        'diary.create' => 'diary-entries.create',
        'diary.show' => 'diary-entries.edit',
        'diary.edit' => 'diary-entries.edit',
        'diary.case-file*' => 'diary-entries.edit',
        'diary.export.*' => 'diary-entries.create',
        // Periodenaufträge mit interner Prüfung (Feature 198).
        'diary.review-queue' => 'diary-entries.review',
        'diary.follow-up.*' => 'diary-entries.follow-up',
        // Phase 206: Routinen/Stapel (Features 210, 212).
        'diary.routines.*' => 'diary-entries.follow-up',
        'diary.stack.*' => 'diary-entries.create',
        // Phase 206: Unterlagen/Parken (Features 210, 211).
        'diary.waiting*' => 'diary-entries.edit',
        'diary.document-checklists.*' => 'diary-entries.edit',
        'diary.documents.*' => 'diary-entries.edit',
        // Phase 206: Feature 218 (MVP-2073) — Dokument zur Kundenfreigabe vorlegen.
        'diary.approvals.*' => 'diary-entries.edit',
        // Leistungsplan je Kunde und Periode (Feature 199): Sichten und Zelle, Import und Kundenabgleich.
        'service-plan.import.*' => 'service-plan.import',
        'service-plan.reconcile.*' => 'service-plan.import',
        'service-plan.*' => 'service-plan.overview',
        // Aufmaßblatt (MVP-1058/1059)
        'takeoffs.*' => 'takeoffs',

        // Leitstelle (Feature 029): Dispatch-Board + Karten-Sicht. Vor dem
        // breiten dispatch.*-Muster, weil eigenes Topic.
        'dispatch.board' => 'dispatch.board',
        'dispatch.map' => 'dispatch.board',

        // Disposition / Einsatzplanung (Feature 028)
        'dispatch.*' => 'dispatch.overview',
        'vehicle-reservations.*' => 'dispatch.overview',

        // Wochenansicht der Aufträge sowie separate Zeiterfassung
        'week.index' => 'week.overview',
        'time-entries.create' => 'time-entries.start',
        'time-entries.allocations.*' => 'time-entries.edit',
        'stopwatch.*' => 'time-entries.start',
        'admin-time-entries.*' => 'time-entries.edit',
        'projects.time-entries.*' => 'time-entries.edit',
        'attendance.*' => 'attendance.manage',
        // QR-/NFC-Check-in (MVP-800).
        'checkin.*' => 'attendance.manage',
        'day-close.*' => 'time-entries.day-close',
        'timesheets.*' => 'timesheets.manage',
        'projects.timesheets.*' => 'timesheets.manage',
        'flex.*' => 'time-accounts.flex',
        'users.flex-eligibility.*' => 'time-accounts.flex',
        'month-approval.*' => 'time-accounts.flex',
        'admin.month-approval.*' => 'time-accounts.flex',
        'admin.corrections.*' => 'time-accounts.flex',

        // Persönliche Kontosicherheit
        'account.2fa.*' => 'account.two-factor',

        // Planung, Reisen und Abwesenheiten
        'duty-plans.*' => 'planning.shifts',
        // Dienstplan-Intelligenz (Feature 007) – vor dem breiten schedule.*
        'schedule.availability.*' => 'planning.availability',
        'schedule.exchanges.*' => 'planning.exchange',
        'schedule.*' => 'planning.shifts',
        'scheduled-shifts.*' => 'planning.shifts',
        'shift-types.*' => 'planning.shifts',
        'shifts.*' => 'planning.shifts',
        'tours.*' => 'tours.manage',
        'tour-proposals.*' => 'tours.manage',
        'travel-logs.*' => 'travel-expenses.manage',
        'expenses.*' => 'travel-expenses.manage',
        'expense-approvals.*' => 'travel-expenses.manage',
        'approvals.*' => 'approvals.inbox',
        'work-queue.*' => 'work-queue.overview',
        // Phase 206: Fragen und Übergabe — Frage an eine Person (MVP-2057).
        'work-questions.*' => 'work-queue.overview',
        // Vertretung bei Abwesenheit (Feature 202). Die Merker (Feature 201) haben nur
        // Schreibwege; ihr Topic `carry-forward.notes` verlinkt die Komponente am Träger.
        'delegations.*' => 'delegations.manage',
        'per-diem-trips.*' => 'travel-expenses.manage',
        // Urlaubskonto (Phase 38, MVP-413)
        'vacation-entitlements.*' => 'absences.entitlements',
        'vacations.*' => 'absences.manage',
        'sick-leaves.*' => 'absences.manage',

        // Auswertungen (Drilldowns vor den breiten Berichts-Routen)
        'reports.*.drilldown.*' => 'reports.drilldown',
        'reports.arbzg-compliance' => 'reports.arbzg-compliance',
        'reports.economics' => 'reports.economics',
        'reports.cohort-comparison' => 'reports.cohort-comparison',
        'reports.customers' => 'reports.customer-analysis',
        'reports.customer-project' => 'reports.customer-analysis',
        'reports.entry-types' => 'reports.entry-type-analysis',
        // Entscheidungsanalysen (Phase 53, MVP-465–468).
        'reports.customer-value' => 'reports.customer-value',
        'reports.customer-retention' => 'reports.customer-retention',
        'reports.utilization' => 'reports.utilization',
        'reports.payment-behavior' => 'reports.payment-behavior',
        'reports.suppliers' => 'reports.supplier-analysis',
        'reports.supplier-value' => 'reports.supplier-value',
        // Notfall-Anwesenheitsliste (Feature 103, MVP-518) — vor dem breiten Muster.
        'reports.presence-emergency' => 'reports.presence-emergency',
        // Auswertungen nach Zweck (MVP-1084); der Rest fällt auf den Wegweiser.
        'reports.my-month' => 'reports.my-reports',
        'reports.my-year' => 'reports.my-reports',
        'reports.work-balance' => 'reports.my-reports',
        'reports.attendance' => 'reports.attendance',
        'reports.plan-ist.*' => 'reports.attendance',
        'reports.coverage' => 'reports.attendance',
        'reports.month-by-user-team' => 'reports.attendance',
        'reports.absences' => 'reports.personnel',
        'reports.sickness' => 'reports.personnel',
        'reports.qualifications' => 'reports.personnel',
        'reports.safety' => 'reports.personnel',
        'reports.management' => 'reports.personnel',
        'reports.operations' => 'reports.operations',
        'reports.allocations' => 'reports.operations',
        'reports.procedure-deviations' => 'reports.operations',
        'reports.procedure-blocked' => 'reports.operations',
        'reports.materials' => 'reports.operations',
        'reports.on-call' => 'reports.operations',
        'reports.assets' => 'reports.operations',
        'reports.project-details' => 'reports.operations',
        'reports.project-inactive' => 'reports.operations',
        'reports.data-quality' => 'reports.operations',
        'reports.fleet' => 'reports.fleet',
        'reports.logbook' => 'reports.fleet',
        'reports.tour-plan-actual' => 'tours.manage',
        'reports.logbook-comparison*' => 'reports.fleet',
        'reports.driving-time-evidence' => 'reports.fleet',
        'reports.billing' => 'reports.billing',
        'reports.expenses' => 'reports.billing',
        'reports.external-payouts' => 'reports.billing',
        'reports.surcharge-forecast' => 'reports.billing',
        'reports.product-revenue' => 'reports.billing',
        'reports.audit-activity' => 'reports.compliance',
        'reports.compliance.*' => 'reports.compliance',
        'reports.milog-evidence' => 'reports.compliance',
        'reports.customer-retention.drilldown' => 'reports.customer-retention',
        'reports.economics.drilldown' => 'reports.economics',
        'reports.*' => 'reports.overview',

        // Onboarding
        'onboarding.*' => 'onboarding.checklist',

        // Protokolle (Signatur-Routen vor dem breiten Muster)
        'protocols.public-sign*' => 'protocols.sign',
        'protocols.signature-tokens.*' => 'protocols.sign',
        'protocols.*' => 'protocols.create',
        // Protokollvorlagen-Katalog (MVP-902).
        'protocol-templates.*' => 'protocols.create',
        // Schadensfälle (MVP-919/920), Rückrufe (MVP-921/922/945), Lieferanten-Selbstauskunft (MVP-937).
        'damage-cases.*' => 'damage-cases.overview',
        'recalls.*' => 'recalls.overview',
        'supplier-questionnaires.*' => 'supplier-questionnaires.overview',

        // Kundenportal & Freigaben (Feature 012): interne Rückfragen-Liste.
        'customer-queries.*' => 'customer.queries',
        'customer-intakes.*' => 'customer.intakes',
        // Phase 206: Änderungsmeldungen (Feature 218)
        'customer-change-requests.*' => 'customer.change-requests',

        // Prozedurvorlagen-Designer (Feature 026): Listenseite + Editor.
        'procedures.*' => 'procedures.designer',

        // procedures.run hat keine eigene Seite — Läufe stehen in der Auftrags-
        // Detailansicht via manuellem <x-help-button topic="procedures.run">.

        // Sicherheitsereignis-Register (Arbeitsschutz, Feature 013)
        'safety-events.*' => 'safety.overview',

        // Trainingsmanagement (Feature 145, MVP-727): Katalog, Pflichtmatrix,
        // Soll-Liste und Auswertung teilen sich ein Topic.
        'training.*' => 'training.overview',
        'reports.training' => 'training.overview',

        // Anlagenregister und AfA (Feature 133, MVP-698).
        'finance.accounting.fixed-assets.*' => 'accounting.fixed-assets',
        'finance.accounting.fixed-asset-classes.*' => 'accounting.fixed-assets',
        // Einrichtungsdialoge (Geschäftsjahr, Versteuerung, Meldezeitraum, …).
        'finance.accounting.*' => 'accounting.overview',
        // Mahnwesen (Feature 127, MVP-691).
        'finance.dunning.*' => 'finance.dunning',
        // Provisionen (Feature 146, MVP-729): Regeln, offene Zeilen, Läufe.
        'commissions.*' => 'commissions',
        'commission-rules.*' => 'commissions',
        'commission-runs.*' => 'commissions',
        'commission-agents.*' => 'commissions',
        // VOB/B-Schreiben (H23, MVP-728).
        'construction-notices.*' => 'construction-notices',
        // Verfahrensdokumentation ist eine GoBD-Pflicht — gehört zu deren Topic.
        'finance.procedure-documentation.*' => 'finance.gobd',
        // Kommissionierliste ist Teil des Bestandsablaufs.
        'inventory.pick-lists.*' => 'inventory.stock',
        // SMS-Einwilligung ist ein Benachrichtigungskanal.
        'account.sms.*' => 'account.notifications',

        // Lernplattform (Feature 149): Katalog, Autorenwerkzeug, „Meine
        // Schulungen", Bewertungen, Buchungen und Auswertung teilen sich ein
        // Topic — es beschreibt den Weg vom Kurs bis zum Nachweis.
        'learning.*' => 'learning.overview',
        'reports.learning' => 'learning.overview',

        // Arbeitsschutz-Register (Feature 132): Gefährdungsbeurteilungen,
        // Vorsorge und Unterweisungen hängen am Sicherheits-Topic.
        'safety.*' => 'safety.overview',
        // Vereinsverwaltung (Feature 159, MVP-842)
        'club.members.*' => 'club.members',
        'club.competitions.*' => 'club.competitions',
        'club.requirements.*' => 'club.competitions',
        'club.members.performances.*' => 'club.competitions',
        'club.members.startrights.*' => 'club.competitions',
        'club.events.horses.*' => 'club.horses',
        'club.horses.*' => 'club.horses',
        'club.events.resources.*' => 'club.resources',
        'club.resources.*' => 'club.resources',
        'club.groups.squad.*' => 'club.matches',
        'club.matches.*' => 'club.matches',
        'club.profiles.*' => 'club.matches',
        'club.seasons.*' => 'club.matches',
        'club.groups.*' => 'club.groups',
        'club.my.*' => 'club.my',
        'club.checkin.*' => 'club.my',
        'club.grading.*' => 'club.grading',
        'club.exams.*' => 'club.exams',
        'club.fees.*' => 'club.fees',
        'club.members.grading' => 'club.grading',
        'club.members.grades.*' => 'club.grading',
        'club.members.proofs.*' => 'club.grading',
        'club.settings.*' => 'club.members',
        'club.events.attendance.*' => 'club.attendance',
        'club.attendance.*' => 'club.attendance',
        'club.events.*' => 'club.events',
        'club.departments.*' => 'club.groups',
        'club.proposals.*' => 'club.groups',

        // ISMS (Feature 044/046): Anforderungen + SoA-Aussagen + Druckansicht
        // teilen sich ein Topic; isms.soa/isms.dashboard sind exakte
        // Route-Namen (kein isms.*-Catch-all vorhanden — Mapping nötig).
        'isms.dashboard' => 'isms.overview',
        // Reifegrad-/Readiness-Assessment (Feature 044, MVP 3): eigenes Topic.
        'isms.readiness' => 'isms.readiness',
        // Lieferantenbewertung (Feature 044, MVP 2/3): eigenes Topic.
        'isms.suppliers.*' => 'isms.suppliers',
        'isms.requirements.*' => 'isms.requirements-soa',
        'isms.statements.*' => 'isms.requirements-soa',
        'isms.soa' => 'isms.requirements-soa',
        'isms.controls.*' => 'isms.controls',
        'isms.risks.*' => 'isms.risks',
        // Betrieb und Wirksamkeit (Feature 044, MVP 2): Vorfälle teilen sich
        // ein Topic; Schwachstellen und Advisories teilen sich eines.
        'isms.incidents.*' => 'isms.incidents',
        'isms.vulnerabilities.*' => 'isms.vulnerabilities',
        'isms.advisories.*' => 'isms.vulnerabilities',
        'isms.audits.*' => 'isms.audits',
        // Managementbewertungen werden im Audits-Topic miterklärt.
        'isms.reviews.*' => 'isms.audits',
        'isms.conformity.*' => 'isms.conformity',
        'isms.packages.*' => 'isms.packages',
        'isms.software.*' => 'isms.software',
        'isms.scopes.*' => 'isms.overview',

        // Datenschutz (Modul in Weiterentwicklung → bewusst nur Überblick)
        'dataprotection.*' => 'privacy.overview',

        // Dokumente, Formulare, Wissensbasis, Kommunikationsnotizen
        'documents.*' => 'documents.manage',
        // Mail-Dateien ablegen und ansehen (Feature 204).
        'attachments.mail.show' => 'attachments.mail',
        'form-templates.*' => 'forms.templates',
        'form-submissions.*' => 'forms.fill',
        // Interne Wissensdatenbank (Feature 191) — VOR knowledge.*.
        'knowledge.pages.*' => 'knowledge.pages',
        'knowledge.readings.*' => 'knowledge.pages',
        'knowledge.glossary.*' => 'knowledge.pages',
        'knowledge.gaps.*' => 'knowledge.pages',
        'knowledge.spaces.*' => 'knowledge.pages',
        'knowledge.sections.*' => 'knowledge.pages',
        'knowledge.sources.*' => 'knowledge.pages',
        'knowledge.*' => 'knowledge.articles',
        'collections.*' => 'knowledge.collections',
        'references.*' => 'knowledge.collections',
        'knowledge-hub.*' => 'knowledge.collections',
        'knowledge-imports.*' => 'knowledge.collections',
        'communication-notes.*' => 'communication.notes',
        // Phase 206: Mail-Ablage (Feature 215) — Protokoll „Automatisch abgelegt“.
        'mail-filings.*' => 'communication.mail-filing',

        // Stammdaten und operative Fachmodule
        // Sonderkonditionen & Abrechnungskonto (Feature 098) — VOR customers.*.
        'customers.billing.*' => 'customers.billing',
        // Kundenfristen aus Regelsätzen (Feature 197) — Dialoge am Kunden VOR customers.*.
        'customers.deadline-profile.*' => 'customers.deadlines',
        'customers.services.*' => 'customers.deadlines',
        'customer-deadlines.*' => 'customers.deadlines',
        // Aufnahmeakte am Lead (Feature 200) — VOR leads.*.
        'leads.intakes.*' => 'sales.lead-intakes',
        // Phase 206: Website-Anfragen (Feature 219) — VOR leads.*.
        'leads.web-forms.*' => 'sales.web-inquiries',
        'leads.web-inquiry.*' => 'sales.web-inquiries',
        'leads.*' => 'sales.leads',
        'access-media.*' => 'access.media',
        'surveys.*' => 'sales.surveys',
        'patrols.*' => 'patrols.overview',
        'appointments.*' => 'appointments.inbox',
        'customers.*' => 'contacts.manage',
        'suppliers.*' => 'contacts.manage',
        // Phase 206: Kundenhinweise (Feature 213) — Hinweise und Tagesdialog an Kunde und Lieferant.
        'party-notices.*' => 'contacts.manage',
        'projects.*' => 'projects.manage',
        // Wiederkehrende Rechnungen (Phase 38, MVP-415)
        'invoice-schedules.*' => 'invoices.schedules',
        // Kassenbuch (Phase 38, MVP-414)
        'cash-registers.*' => 'finance.cashbook',
        'invoices.self-billing.*' => 'invoices.self-billing',
        'invoices.*' => 'invoices.manage',
        'lexoffice.vouchers.*' => 'invoices.manage',
        // Original-PDF gespiegelter Belege (MVP-1499).
        'finance.sevdesk.vouchers.*' => 'billing.feed',
        'finance.easybill.vouchers.*' => 'billing.feed',
        'events.*' => 'events.manage',
        'assets.*' => 'assets.fleet',
        // SLA, Verträge & Service-Level (Feature 010): Tickets und Report
        // teilen sich das Überblick-Topic.
        'service-tickets.*' => 'sla.overview',
        'reports.sla' => 'sla.overview',
        'reports.sla.*' => 'sla.overview',
        // Führerscheinkontrolle (Phase 38, MVP-417)
        'driver-license-checks.*' => 'fleet.license-checks',
        'vehicles.*' => 'assets.fleet',
        'energy-logs.*' => 'assets.fleet',
        'sites.*' => 'facilities.manage',
        'buildings.*' => 'facilities.manage',
        'floors.*' => 'facilities.manage',
        'rooms.*' => 'facilities.manage',
        'archive.*' => 'archive.manage',

        // Externe Beteiligte (Feature 033): Einladungen verwalten.
        'external.create' => 'external.participants',
        'external.store' => 'external.participants',

        // Warenwirtschaft – Artikel & Lager (Feature 060/066)
        'articles.*' => 'articles.master',
        'lexoffice.articles.*' => 'articles.lexoffice',
        // Lexware-Office-Tarifergänzungen (Feature 158).
        'lexoffice.plan.*' => 'lexware.supplements',
        'lexoffice.handover.*' => 'lexware.supplements',
        'materials.*' => 'materials.manage',
        'inventory.stock' => 'inventory.stock',
        'inventory.journal' => 'inventory.stock',
        'inventory.settings.*' => 'inventory.stock',
        'inventory.reservations.*' => 'inventory.stock',
        'inventory.lots' => 'inventory.stock',
        'inventory.lots.*' => 'inventory.stock',
        'inventory.scan' => 'inventory.stock',
        'inventory.counts.*' => 'inventory.counts',
        'inventory.label-templates.*' => 'inventory.labels',
        'inventory.labels.*' => 'inventory.labels',
        'warehouses.*' => 'warehouses.manage',

        // Warenwirtschaft – Fertigung, Beschaffung, Seriennummern
        'manufacturing-orders.*' => 'manufacturing.orders',
        'deliveries.*' => 'manufacturing.orders',
        'manufacturing-planning.*' => 'manufacturing.orders',
        'work-centers.*' => 'manufacturing.work-centers',
        'purchase-orders.*' => 'procurement.orders',
        // serials.public-passport (öffentliche Token-Seite) hat kein
        // App-Chrome, das breite Muster schadet dort aber nicht.
        'serials.*' => 'serials.tracking',

        // Stammdaten & Kataloge
        'activity-categories.*' => 'catalog.activity-categories',
        'event-categories.*' => 'catalog.event-categories',
        'admin.entry-types.*' => 'catalog.entry-types',
        'admin.expense-categories.*' => 'catalog.expense-categories',
        'admin.per-diem-rates.*' => 'catalog.per-diem-rates',
        'tags.*' => 'catalog.tags',
        'holidays.*' => 'catalog.holidays',
        'qualifications.*' => 'catalog.qualifications',
        'admin.number-formats.*' => 'admin.number-formats',
        // Klassifikationen und ihre Pflichtregeln teilen sich ein Topic
        // (disjunkte Muster, da "classifications." ≠ "classification-").
        'admin.classifications.*' => 'admin.classifications',
        'admin.classification-requirements.*' => 'admin.classifications',

        // Personal & operative Module
        'org.members.*' => 'org.members',
        // Personalakte: Aktenansicht, Einreichungen (MVP-987).
        'personnel-file.*' => 'org.members',
        'users.work-schedule.*' => 'org.members',
        'teams.*' => 'org.teams',
        'payroll.*' => 'payroll.overview',
        'corrections.*' => 'corrections.requests',
        // Überstunden-Anträge (MVP-519): Self-Service + Entscheider-Inbox.
        'overtime.*' => 'overtime.requests',
        'admin.overtime.*' => 'overtime.requests',
        // Urlaubsplan-Jahresübersicht + Fehlzeitenkarte (MVP-520).
        'reports.absence-calendar' => 'reports.absence-calendar',
        // Aktuelle Personal-Belegung (MVP-524).
        'presence.board' => 'presence.board',
        // Selbstauskunft am Board (Feature 103, MVP-1669).
        'presence.status.*' => 'presence.board',
        'key-handovers.*' => 'key-handovers',
        'meter-readings.*' => 'meter-readings',
        'foreign-customers.*' => 'foreign-customers',
        'open-issues.*' => 'open-issues',
        // Eigenständiges Software-/Lizenzinventar (NICHT isms.software).
        'software.*' => 'software.inventory',

        // Compliance – Hinweisgebersystem & Audit
        'whistleblowing.internal.*' => 'whistleblowing.cases',
        'whistleblowing.portal.edit' => 'whistleblowing.portal',
        'whistleblowing.portal.poster' => 'whistleblowing.portal',
        'whistleblowing.portal' => 'whistleblowing.report',
        'whistleblowing.landing' => 'whistleblowing.report',
        'whistleblowing.receipt' => 'whistleblowing.report',
        'whistleblowing.mailbox.*' => 'whistleblowing.report',
        'audit.*' => 'audit.log',
        'activity.*' => 'activity.overview',

        // Finance & Zeitexport
        'finance.open-times.*' => 'finance.open-times',
        'finance.transfers.*' => 'finance.transfers',
        // Rechnung beim Anbieter mit Nachweisen und Versandakte (Feature 196).
        'finance.external-invoices.*' => 'finance.transfers',
        'finance.reconciliation.*' => 'finance.reconciliation',
        'finance.resale.licenses.*' => 'finance.license-stock',
        // Reselling-Hilfe je Seite (Vollscan 2026-11-02, gap-10): Lizenzkonten, Abgleich
        // (Liste) und Arbeitsmappe mit Tafel, Abo, Perioden, Serienvorlagen, Berichte;
        // der Überblick bleibt für Einstieg, Import, Einkauf und Einstellungen.
        'finance.resale.accounts.*' => 'finance.resale.accounts',
        'finance.resale.reconcile.show' => 'finance.resale.board',
        'finance.resale.reconcile.line.create' => 'finance.resale.board',
        'finance.resale.reconcile.*' => 'finance.resale.reconcile',
        'finance.resale.periods.*' => 'finance.resale.periods',
        'finance.resale.plan.*' => 'finance.resale.plan',
        'finance.resale.report.*' => 'finance.resale.reports',
        'finance.resale.prices' => 'finance.resale.reports',
        'finance.resale.show' => 'finance.resale.subscription',
        'finance.resale.create' => 'finance.resale.subscription',
        'finance.resale.edit' => 'finance.resale.subscription',
        'finance.resale.transfer.create' => 'finance.resale.subscription',
        'finance.resale.takeover.create' => 'finance.resale.subscription',
        'finance.resale.subscriptions' => 'finance.resale.subscription',
        'finance.resale.subscriptions.*' => 'finance.resale.subscription',
        'finance.resale.*' => 'finance.resale',
        'finance.bank-accounts.*' => 'finance.reconciliation',
        'finance.datev.*' => 'finance.datev-bookings',
        'exports.*' => 'exports.payroll',

        // Administration (spezifische admin.*-Präfixe, kein breites admin.*)
        'admin.notification-rules.*' => 'admin.notification-rules',
        'admin.webhooks.*' => 'admin.webhooks',
        'admin.surcharge-rules.*' => 'admin.surcharge-rules',
        // Dialog „Organisation“ der Org-Admins: Stammdaten und Einstellungen (MVP-1083).
        'admin.organizations.edit' => 'admin.organization-settings',
        'admin.organizations.*' => 'admin.tenants',
        'admin.access.*' => 'admin.roles',
        'admin.license.*' => 'admin.license',
        // Abrechnungsdaten und Tarifwechsel-Anfrage (MVP-957).
        'admin.billing-profile.*' => 'admin.license',
        'license.show' => 'admin.license',
        'admin.imports.*' => 'admin.import',
        'admin.security.*' => 'admin.security',
        // Quelltext-Integrität (Feature 095): eigene Seite, eigenes Topic.
        'admin.integrity.*' => 'admin.integrity',
        'admin.sessions.*' => 'admin.security', // Sitzungs-/Token-Verwaltung = Sicherheitsseite
        // Anmelderichtlinie der Organisation (Feature 205): Zeiten, Netze, Passkey-Pflicht, Notaus.
        'admin.login-policy.*' => 'admin.login-policy',
        'admin.components.*' => 'admin.security',
        'admin.support.report.*' => 'admin.support',
        'admin.support.access-audit.*' => 'admin.support',
        'admin.backup.*' => 'admin.backups',
        'admin.branch-profiles.*' => 'admin.branch-profiles',
        'admin.branch-profile-variants.*' => 'admin.branch-profiles',

        // Administration – Betrieb, Stammdaten-Pflege & Integrationen
        'admin.automations.*' => 'admin.automations',
        'admin.branding.*' => 'admin.branding',
        'admin.custom-fields.*' => 'admin.custom-fields',
        'admin.data.*' => 'admin.data-transfer',
        'admin.legacy-migration.*' => 'admin.legacy-migration',
        'admin.demo.*' => 'admin.demo-data',
        'admin.diagnostics.*' => 'admin.diagnostics',
        'admin.metrics.*' => 'admin.metrics',
        'admin.offline-sync.*' => 'admin.offline-sync',
        'admin.text-blocks.*' => 'admin.text-blocks',
        'admin.invoice-mail-templates.*' => 'admin.invoice-mail-templates',
        // Phase 206: Ansprechpartner je Bereich (Feature 217).
        'admin.contact-areas.*' => 'admin.contact-areas',
        // B2B-Katalogverwaltung (Feature 099, MVP-797).
        'b2b-catalog.*' => 'admin.b2b-catalog',
        'admin.plugins.*' => 'admin.plugins',
        'admin.plugin-errors.*' => 'admin.plugins',
        'admin.privacy.*' => 'admin.privacy-tools',
        'admin.remote-support.*' => 'admin.remote-support',
        'admin.report-targets.*' => 'admin.report-targets',
        'admin.themes.*' => 'admin.themes',
        'admin.toggl.*' => 'admin.toggl',
        'admin.openproject.*' => 'admin.openproject',
        'admin.lexoffice.*' => 'admin.lexoffice',

        // Persönliches Konto & Dashboard. Das Dashboard erklärt jetzt die
        // (rollenabhängig gefüllten) Widgets selbst; rollenspezifische
        // Einstiege bleiben zusätzlich über related/Suche erreichbar.
        'dashboard' => 'dashboard.overview',
        'dashboard.customize' => 'dashboard.overview',
        // account.2fa.* ist weiter oben bereits auf account.two-factor
        // gemappt; die folgenden account.*-Muster sind dazu disjunkt.
        'account.profile.*' => 'account.profile',
        'account.password.*' => 'account.profile',
        'account.work-schedule' => 'account.profile',
        'account.calendar.*' => 'account.profile',
        'notifications.*' => 'account.notifications',
        'bookmarks.*' => 'account.bookmarks',
        'filter-presets.*' => 'account.bookmarks',
        'profile.api-tokens.*' => 'account.api-tokens',
        'calendar.*' => 'account.calendar',

        // Kundenportal (eigener customer-Guard, eigene Zielgruppe)
        'customer.dashboard' => 'customer-portal.overview',
        'customer.search' => 'customer-portal.overview',
        'customer.diary.*' => 'customer-portal.diary',
        'customer.invoices.*' => 'customer-portal.invoices',
        'customer.billing.*' => 'customer-portal.billing',
        'customer.open-issues.*' => 'customer-portal.issues',
        'customer.appointments.*' => 'customer-portal.appointments',
        'customer.subscriptions.*' => 'customer-portal.subscriptions',
        'customer.agreements.*' => 'customer-portal.agreements',
        'customer.time-entries.*' => 'customer-portal.time',
        'customer.insights.*' => 'customer-portal.insights',
        'customer.documents.*' => 'customer-portal.documents',
        'customer.tickets.*' => 'customer-portal.tickets',
        // Anfragepfad des Katalogs gehört zu „Anfragen und Aufträge" (MVP-1077).
        'customer.catalog.request*' => 'customer-portal.intakes',
        'customer.catalog.*' => 'customer-portal.tickets',
        'customer.known-errors.*' => 'customer-portal.tickets',
        'customer.claims.*' => 'customer-portal.claims',
        'customer.returns.*' => 'customer-portal.claims',
        'customer.rentals.*' => 'customer-portal.rentals',
        'customer.housing.*' => 'customer-portal.rentals',
        'customer.queries.*' => 'customer-portal.queries',
        'customer.intakes.*' => 'customer-portal.intakes',
        // Phase 206: Änderungsmeldungen (Feature 218)
        'customer.changes.*' => 'customer-portal.changes',
        'customer.assets.*' => 'customer-portal.assets',
        'customer.profile.*' => 'customer-portal.access',
        'customer.invitation.*' => 'customer-portal.access',
        'customer.password.*' => 'customer-portal.access',
        'customer.login' => 'customer-portal.access',
        'customer.2fa.*' => 'customer-portal.access',
        'customer.two-factor.*' => 'customer-portal.access',
        // Phase 206: Feature 218 (MVP-2072/2073) — Was steht an, Stand, Rückruf, Unterlagen, Freigaben.
        'customer.agenda.*' => 'customer-portal.agenda',
        'customer.progress.*' => 'customer-portal.progress',
        'customer.callback.*' => 'customer-portal.callback',
        'customer.checklist.*' => 'customer-portal.checklist',
        'customer.approvals.*' => 'customer-portal.approvals',

        // Anmeldung, Registrierung, Setup-Assistent und Altsystem-Brücke
        'login' => 'auth.login',
        'register' => 'auth.register',
        'password.request' => 'auth.password-reset',
        'password.reset' => 'auth.password-reset',
        'two-factor.login' => 'auth.two-factor',
        'install.*' => 'install.wizard',
        'legacy.*' => 'legacy.overview',
    ],

];
