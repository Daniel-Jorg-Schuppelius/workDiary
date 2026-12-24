<?php
/*
 * Created on   : Wed Jul 08 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : retention.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

/*
 * Aufbewahrungsfristen je Rechtsraum (Restpunkt 67): Matrix Bereich ×
 * Region (DE/AT/CH) → Jahre + Rechtsgrundlage. Aufgelöst über
 * organizations.legal_region (Fallback default_region) durch die
 * RetentionRegistry; der Retention-Scan (Restpunkt 66) erzeugt daraus
 * Lösch-VORSCHLÄGE (Review-Queue statt Direktlöschung). Anzeigenamen der
 * Bereiche: lang/<sprache>/privacy.php → retention_area.
 *
 * Bewusst NICHT hier: whistleblowing.retention_months (HinSchG §11, pro Org
 * überschreibbar) behält seine eigene Mechanik. Der Bereich location_points
 * WEIST die GPS-Frist nur aus und zeigt per days_source auf
 * location.retention_days — der Vollzug bleibt beim
 * location:purge-points-Scheduler (keine Doppel-Löschung, Feature 130).
 */
return [
    'default_region' => env('RETENTION_DEFAULT_REGION', 'DE'),

    'areas' => [
        // Audit-Protokoll: append-only mit Hash-Kette — wird NICHT gelöscht
        // (audit:verify!), die Frist dient Anzeige/Export-Manifest.
        'audit_logs' => [
            'years' => ['DE' => 10, 'AT' => 7, 'CH' => 10],
            'basis' => ['DE' => 'GoBD / AO §147', 'AT' => 'BAO §132', 'CH' => 'OR Art. 958f'],
        ],

        // Lohn-/Zeitexporte (Dateien + Läufe): steuerlich relevante Unterlagen.
        'exports' => [
            'years' => ['DE' => 10, 'AT' => 7, 'CH' => 10],
            'basis' => ['DE' => 'GoBD / AO §147', 'AT' => 'BAO §132', 'CH' => 'OR Art. 958f'],
        ],

        // Steuerlich relevante Bewegungsdaten (Zeiterfassung, Spesen) —
        // referenziert aus config/privacy.php categories (retention_area).
        'gobd_financial' => [
            'years' => ['DE' => 10, 'AT' => 7, 'CH' => 10],
            'basis' => ['DE' => 'GoBD / AO §147', 'AT' => 'BAO §132', 'CH' => 'OR Art. 958f'],
        ],

        // Abgelehnte/zurückgezogene Bewerbungen: AGG-/Klagefrist —
        // die konkrete Vormerkung steht am Datensatz (retention_until),
        // dieser Katalogeintrag dokumentiert Bereich + Rechtsgrundlage.
        // Reklamationsakten (Feature 072): Korrespondenz ist Handels-/
        // Geschäftsbrief (6 J., § 257 HGB); folgt eine Gutschrift, gilt für
        // den BELEG die Belegfrist im Rechnungsbereich (8 J., BEG IV) —
        // zwei Fristklassen, der Beleg lebt im Faktura-Modul.
        'claims' => [
            'years' => ['DE' => 6, 'AT' => 7, 'CH' => 10],
            'basis' => ['DE' => '§ 257 HGB (Geschäftsbriefe, 6 J.)', 'AT' => '§ 212 UGB (7 J.)', 'CH' => 'OR 958f (10 J.)'],
        ],

        // Leads (Feature 091): Interessenten ohne Vertrag — kurze Frist,
        // Anker ist der letzte Kontakt (Monate via sales.lead_retention_months).
        'leads' => [
            'years' => ['DE' => 1, 'AT' => 1, 'CH' => 1],
            'basis' => ['DE' => 'Art. 6 Abs. 1 lit. f DSGVO (Praxis 6 Monate)', 'AT' => 'Art. 6 Abs. 1 lit. f DSGVO', 'CH' => 'DSG (Zweckbindung)'],
        ],

        // Aufnahmeakten am Lead (Feature 200, MVP-1643): die Frist steht an der
        // Akte (`retention_until`) und kommt aus der Regel ihres Prüfpakets —
        // GwG fünf Jahre ab Schluss des Kalenderjahres, in dem die
        // Geschäftsbeziehung endet. Der Eintrag nennt Bereich und Grundlage.
        'lead_intakes' => [
            'years' => ['DE' => 5],
            'basis' => ['DE' => 'Art. 6 Abs. 1 lit. c DSGVO i. V. m. § 8 Abs. 4 GwG (Paketregel der Akte)'],
        ],

        'applications' => [
            'years' => ['DE' => 1, 'AT' => 1, 'CH' => 1],
            'basis' => ['DE' => 'AGG §15 Abs. 4 / ArbGG §61b (Praxis 4–6 Monate)', 'AT' => 'GlBG §15 (Praxis 7 Monate)', 'CH' => 'DSG (Zweckbindung)'],
        ],

        // Abgeschlossene Betroffenenanfragen: Nachweis der Erfüllung.
        'privacy_requests' => [
            'years' => ['DE' => 3, 'AT' => 3, 'CH' => 5],
            'basis' => ['DE' => 'Art. 5 Abs. 2 DSGVO / §195 BGB', 'AT' => 'Art. 5 Abs. 2 DSGVO / §1489 ABGB', 'CH' => 'Art. 127 OR'],
        ],

        // Abgeschlossene Datenschutzvorfälle: Dokumentation nach Art. 33 Abs. 5 DSGVO;
        // Vollzug ist wie bei den Anfragen die Schlüsselvernichtung (MVP-1602).
        'privacy_incidents' => [
            'years' => ['DE' => 3, 'AT' => 3, 'CH' => 5],
            // Je Organisation einstellbar (MVP-1683); ohne Wert gilt die Frist des Rechtsraums.
            'years_setting' => 'privacy.incident_retention_years',
            'basis' => ['DE' => 'Art. 33 Abs. 5 DSGVO / §195 BGB', 'AT' => 'Art. 33 Abs. 5 DSGVO / §1489 ABGB', 'CH' => 'Art. 127 OR'],
        ],

        // CTI-Anrufmetadaten (Feature 056, MVP-118; Vollaudit 2026-07 M18):
        // Verbindungsdaten (Rufnummer) werden anonymisiert, die Notiz-Zeile
        // (Richtung/Zeitpunkt/Dauer) bleibt als Vorgangsnachweis.
        'cti_calls' => [
            'years' => ['DE' => 1, 'AT' => 1, 'CH' => 1],
            'basis' => ['DE' => 'Art. 5 Abs. 1 lit. e DSGVO (Speicherbegrenzung)', 'AT' => 'Art. 5 DSGVO', 'CH' => 'DSG (Zweckbindung)'],
        ],

        // Ideenkarten im Papierkorb (Feature 054, MVP-110; Vollaudit 2026-07
        // M21): soft-gelöschte Karten werden nach Frist endgültig entfernt.
        'idea_maps' => [
            'years' => ['DE' => 1, 'AT' => 1, 'CH' => 1],
            'basis' => ['DE' => 'Art. 17 DSGVO (Löschkonzept)', 'AT' => 'Art. 17 DSGVO', 'CH' => 'DSG'],
        ],
        // Sprachdiktate (MVP-1060): Audio ist nach der Transkription schon
        // gelöscht; das Transkript dient nur dem Ausfüllen des Formulars.
        'dictations' => [
            'years' => ['DE' => 1, 'AT' => 1, 'CH' => 1],
            'basis' => ['DE' => 'Art. 5 Abs. 1 lit. e DSGVO (Speicherbegrenzung)', 'AT' => 'Art. 5 Abs. 1 lit. e DSGVO', 'CH' => 'DSG (Zweckbindung)'],
        ],

        // Fehlerberichte mit Seitenkontext-PII (Vollaudit 2026-07, N15).
        'problem_reports' => [
            'years' => ['DE' => 2, 'AT' => 2, 'CH' => 2],
            'basis' => ['DE' => 'Art. 5 Abs. 1 lit. e DSGVO', 'AT' => 'Art. 5 DSGVO', 'CH' => 'DSG'],
        ],

        // Führerscheinkontrollen (Phase 38, MVP-417; Vollaudit 2026-07 N24):
        // Halterhaftungs-Nachweis, danach Löschvorschlag über den Review-Scan.
        'driver_license_checks' => [
            'years' => ['DE' => 2, 'AT' => 2, 'CH' => 2],
            'basis' => ['DE' => '§ 21 StVG (Halterhaftung, Nachweis)', 'AT' => '§ 103 KFG', 'CH' => 'SVG Art. 95'],
        ],

        // Eingangsrechnungen im DMS (DocumentType::Invoice).
        'documents_invoice' => [
            'years' => ['DE' => 10, 'AT' => 7, 'CH' => 10],
            'basis' => ['DE' => 'GoBD / AO §147 / §14b UStG', 'AT' => 'BAO §132', 'CH' => 'OR Art. 958f'],
        ],

        // Fahrtakten (MVP-456, Konzept §11): Orts-/Fahrgastbezug wird nach
        // Frist anonymisiert (Abhol-/Zieladresse, Wegpunkte, Fahrgastkontakt,
        // Freitexte); Beträge, Steuer und Zeiten bleiben als kaufmännischer
        // Nachweis. Frist folgt der Aufbewahrungspflicht des Mietwagen-
        // Auftragseingangs (§ 49 Abs. 4 PBefG: 1 Jahr).
        'passenger_rides' => [
            'years' => ['DE' => 1, 'AT' => 1, 'CH' => 1],
            'basis' => ['DE' => '§ 49 Abs. 4 PBefG (1 J.) / Art. 5 Abs. 1 lit. e DSGVO', 'AT' => 'Art. 5 DSGVO (Speicherbegrenzung)', 'CH' => 'DSG (Zweckbindung)'],
        ],

        // Fernwartungssitzungen, die übernommen oder verworfen wurden (Leistungsanalyse
        // 2026-11-02, perf-11): nach der Übernahme ist die Zeit am Zeiteintrag, der Rest
        // ist Protokollrauschen mit Gerätekennung.
        'remote_pending_sessions' => [
            'years' => ['DE' => 1, 'AT' => 1, 'CH' => 1],
            'basis' => ['DE' => 'Art. 5 Abs. 1 lit. e DSGVO (Speicherbegrenzung)', 'AT' => 'Art. 5 DSGVO (Speicherbegrenzung)', 'CH' => 'DSG (Zweckbindung)'],
        ],

        // ------- Große Personendaten-Bereiche (Feature 130, MVP-694 — H21) -------

        // Personalstammdaten ausgeschiedener Mitarbeiter: Anker ist der
        // Austritt (users.left_at). Vollzug = ANONYMISIERUNG des Kontos
        // (UserAnonymizationService), nie Löschung — die Arbeitszeit-/Lohn-
        // Nachweise (RETENTION_FK_TABLES) bleiben verknüpft. Lohn-/Steuer-
        // Unterlagen selbst sind über exports/gobd_financial (10 J.) gedeckt.
        'employee_records' => [
            'years' => ['DE' => 3, 'AT' => 3, 'CH' => 5],
            'basis' => ['DE' => '§195 BGB (Regelverjährung, ab Austritt)', 'AT' => '§1486 ABGB (3 J.)', 'CH' => 'OR Art. 128 Ziff. 3 (5 J.)'],
        ],

        // Portalzugänge (MVP-1246): deaktivierte Kundenportal-Konten ab der
        // Deaktivierung. Vollzug = ANONYMISIERUNG (PortalAccessService::anonymize),
        // die Nachweise des Kontos (Foto-Bestätigungen, Rückfragen, Anfragen)
        // bleiben verknüpft; Konten ohne jede Anmeldung löscht die Kundenakte.
        'portal_accounts' => [
            'years' => ['DE' => 1, 'AT' => 1, 'CH' => 1],
            'basis' => ['DE' => 'Art. 5 Abs. 1 lit. e DSGVO (Speicherbegrenzung, ab Deaktivierung)', 'AT' => 'Art. 5 DSGVO (Speicherbegrenzung)', 'CH' => 'DSG (Zweckbindung)'],
        ],

        // Digitale Personalakte (Feature 141, MVP-708): Anker ist der Austritt;
        // die konkrete Frist steht je Dokument (retention_until = left_at +
        // Kategorie-Jahre, HrDocumentCategory: 3 J. Regelverjährung, 2 J.
        // Abmahnung, 6 J. Lohnbezug-Verweise). Vollzug = Vernichtung nach
        // zweistufiger Bestätigung; die Katalog-Jahre sind der Ausweis.
        'personnel_files' => [
            'years' => ['DE' => 3, 'AT' => 3, 'CH' => 5],
            'basis' => ['DE' => '§195 BGB (Regelverjährung, ab Austritt); Kategorie-Frist am Dokument, Lohnbezug 6 J. (§41 EStG / §257 HGB)', 'AT' => '§1486 ABGB (3 J.)', 'CH' => 'OR Art. 128 Ziff. 3 (5 J.)'],
        ],

        // Kundenstammdaten OHNE Geschäftsvorfälle (keine Rechnungen, keine
        // Zeiten): Anker ist der letzte Kontakt (updated_at). Kunden MIT
        // Belegen folgen den kaufmännischen Fristen (gobd_financial u. a.).
        'customer_master' => [
            'years' => ['DE' => 3, 'AT' => 3, 'CH' => 5],
            'basis' => ['DE' => 'Art. 5 Abs. 1 lit. e DSGVO / §195 BGB (ab letztem Kontakt)', 'AT' => 'Art. 5 DSGVO / §1489 ABGB', 'CH' => 'DSG (Zweckbindung) / OR Art. 128'],
        ],

        // Kundeneingänge (Feature 162, MVP-1074): abgelehnte und zurückgenommene
        // Eingänge ab Abschluss. Übernommene sind Herkunftsnachweis der Fachakte
        // und folgen deren Fristen.
        'customer_intakes' => [
            'years' => ['DE' => 3, 'AT' => 3, 'CH' => 5],
            'basis' => ['DE' => 'Art. 5 Abs. 1 lit. e DSGVO / §195 BGB (ab Abschluss)', 'AT' => 'Art. 5 DSGVO / §1489 ABGB', 'CH' => 'DSG (Zweckbindung) / OR Art. 128'],
        ],

        // Phase 209: A — Änderungsmeldungen aus dem Kundenportal (Feature 218, MVP-2101): Korrespondenz
        // zu Stammdaten, Anker ist der Abschluss (übernommen, abgelehnt, zurückgezogen). Die
        // Genehmigungskette geht mit, das Audit bleibt (Hash-Kette).
        'portal_change_requests' => [
            'years' => ['DE' => 6, 'AT' => 7, 'CH' => 10],
            'basis' => ['DE' => '§ 257 HGB, § 147 AO (Geschäftsbriefe, 6 J. ab Abschluss)', 'AT' => '§ 212 UGB (7 J.)', 'CH' => 'OR 958f (10 J.)'],
        ],

        // Arbeitszeit-Rohdaten (attendances): ArbZG-Frist. NUR Ausweis, keine
        // Scan-Policy — lohn-/steuerrelevante Zeiten bleiben über exports/
        // gobd_financial (10 J.) gedeckt; das Fristende ist das MAX der
        // anwendbaren Bereiche (Konsistenz mit der GoBD-Ausnahme-Logik der
        // bestehenden Policies, z. B. documents_invoice).
        'time_records' => [
            'years' => ['DE' => 2, 'AT' => 2, 'CH' => 5],
            'basis' => ['DE' => 'ArbZG §16 Abs. 2 (2 J.); lohn-/steuerrelevant: 10 J. via exports/gobd_financial', 'AT' => 'AZG §26', 'CH' => 'ArGV 1 Art. 73 (5 J.)'],
        ],

        // GPS-Rohspur (location_points): Tage statt Jahre; days_source zeigt
        // auf die bestehende Frist location.retention_days (ENV
        // LOCATION_RETENTION_DAYS, 0 = unbegrenzt). Vollzug: der tägliche
        // location:purge-points-Job löscht verarbeitete Punkte selbst —
        // hier bewusst KEINE Scan-Policy (keine Doppel-Löschung).
        'location_points' => [
            'days_source' => 'location.retention_days',
            'basis' => ['DE' => 'Art. 5 Abs. 1 lit. c/e DSGVO (Datenminimierung); Vollzug: location:purge-points', 'AT' => 'Art. 5 DSGVO', 'CH' => 'DSG (Zweckbindung)'],
        ],

        // Abgelehnte Rechnungseingänge („Keine Rechnung“, Phase 150): Tage statt
        // Jahre; Quelle invoicing.rejected_retention_days (ENV
        // INVOICING_REJECTED_RETENTION_DAYS, 0 = nie). Vollzug nur als
        // bestätigter Vorschlag (approve → purge = IncomingEInvoiceService::discard).
        'incoming_invoices_rejected' => [
            'days_source' => 'invoicing.rejected_retention_days',
            'basis' => ['DE' => 'Keine Rechnung laut Entscheidung — keine Aufbewahrungspflicht; Art. 5 Abs. 1 lit. e DSGVO', 'AT' => 'Art. 5 DSGVO', 'CH' => 'DSG (Zweckbindung)'],
        ],

        // Begleit-Mail eines entschiedenen Rechnungseingangs (Mailtext, Betreff, Absendername,
        // Anhangsnamen): Tage ab der Entscheidung; Quelle invoicing.mail_text_retention_days
        // (ENV INVOICING_MAIL_TEXT_RETENTION_DAYS, 0 = nie). Der Beleg bleibt Buchungsbeleg.
        // Vollzug: der tägliche Lauf incoming-invoices:cleanup — keine Scan-Policy, kein
        // Vorschlag je Beleg.
        'incoming_invoice_mail_text' => [
            'days_source' => 'invoicing.mail_text_retention_days',
            'basis' => ['DE' => 'Art. 5 Abs. 1 lit. e DSGVO; GoBD Rz. 121 (E-Mail als Transportmittel); Vorgabe sieben Jahre, weil eine Begleit-Mail Handelsbrief sein kann (§ 257 HGB, § 147 AO: sechs Jahre ab Jahresende); Vollzug: incoming-invoices:cleanup', 'AT' => 'Art. 5 DSGVO (Speicherbegrenzung)', 'CH' => 'DSG (Zweckbindung)'],
        ],

        // Gemerkte „keine Rechnung“-Dateien (Dateiname, anlegende Person): ab dem letzten
        // Treffer, ohne Treffer ab dem Anlegen. Vollzug: incoming-invoices:cleanup.
        'incoming_dismissed_files' => [
            'years' => ['DE' => 2, 'AT' => 2, 'CH' => 2],
            'basis' => ['DE' => 'Art. 5 Abs. 1 lit. e DSGVO (Speicherbegrenzung); Vollzug: incoming-invoices:cleanup', 'AT' => 'Art. 5 DSGVO (Speicherbegrenzung)', 'CH' => 'DSG (Zweckbindung)'],
        ],

        // Erledigte Vorschläge aus der Standortspur (Fahrten, Einträge): gleiche
        // Tagesfrist wie die Rohspur (location.retention_days), Vollzug als
        // bestätigter Vorschlag im Retention-Scan (Sicherheitsaudit 2026-10-21, li-6).
        'location_trip_suggestions' => [
            'days_source' => 'location.retention_days',
            'basis' => ['DE' => 'Art. 5 Abs. 1 lit. c/e DSGVO; § 26 BDSG (Beschäftigtendaten)', 'AT' => 'Art. 5 DSGVO', 'CH' => 'DSG (Zweckbindung)'],
        ],
        'location_time_suggestions' => [
            'days_source' => 'location.retention_days',
            'basis' => ['DE' => 'Art. 5 Abs. 1 lit. c/e DSGVO; § 26 BDSG (Beschäftigtendaten)', 'AT' => 'Art. 5 DSGVO', 'CH' => 'DSG (Zweckbindung)'],
        ],

        // Entschiedene Terminanfragen (Kontaktdaten Anfragender): wie Leads
        // (Vollscan 2026-09-15, P8-24).
        'appointment_requests' => [
            'years' => ['DE' => 1, 'AT' => 1, 'CH' => 1],
            'basis' => ['DE' => 'Art. 6 Abs. 1 lit. b/f DSGVO (Anfrage erledigt)', 'AT' => 'Art. 6 Abs. 1 lit. b/f DSGVO', 'CH' => 'DSG (Zweckbindung)'],
        ],

        // Käuferdaten gespiegelter Marktplatz-Bestellungen (Etsy, P8-41): nach
        // der handelsrechtlichen Frist werden Name, Anschrift und Rohdaten
        // entfernt; Beträge und Kundenbezug bleiben.
        'marketplace_buyers' => [
            'years' => ['DE' => 10, 'AT' => 7, 'CH' => 10],
            'basis' => ['DE' => 'AO §147 / HGB §257 (Handelsbriefe, Buchungsbelege)', 'AT' => 'BAO §132', 'CH' => 'OR Art. 958f'],
        ],

        // Allgemeine Dokumente ohne Steuer-/Handelsrecht-Bezug: NUR Ausweis/
        // Review im MVP, kein Auto-Purge und keine Scan-Policy — die
        // steuerrelevanten Dokumenttypen laufen über documents_invoice/gobd.
        'documents_general' => [
            'years' => ['DE' => 3, 'AT' => 3, 'CH' => 5],
            'basis' => ['DE' => '§195 BGB (Regelverjährung) — nur Ausweis, kein Auto-Purge', 'AT' => '§1489 ABGB', 'CH' => 'OR Art. 127/128'],
        ],

        // Lernplattform (Feature 149, MVP-787): abgeschlossene Einschreibungen
        // ohne Zertifikat (Versuche, Fortschritt, Lernzeit kaskadieren). Der
        // Unterweisungsnachweis (132) hat seine eigene Frist.
        'learning_records' => [
            'years' => ['DE' => 3, 'AT' => 3, 'CH' => 5],
            'basis' => ['DE' => '§195 BGB (Regelverjährung); DGUV Vorschrift 1 §4 Unterweisungsnachweis separat', 'AT' => '§1489 ABGB', 'CH' => 'OR Art. 127/128'],
        ],

        // Zertifikate der Lernplattform: Nachweisfunktion — nach Frist wird
        // die Person auf Initialen gekürzt, Nummer und Prüfcode bleiben.
        'learning_certificates' => [
            'years' => ['DE' => 10, 'AT' => 10, 'CH' => 10],
            'basis' => ['DE' => 'Art. 17 Abs. 3 lit. b DSGVO (Nachweispflicht); Qualifikationsnachweis', 'AT' => 'Art. 17 Abs. 3 lit. b DSGVO', 'CH' => 'DSG Art. 6 (Aufbewahrung zu Nachweiszwecken)'],
        ],
    ],
];
