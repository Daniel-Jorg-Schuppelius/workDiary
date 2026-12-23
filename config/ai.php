<?php
/*
 * Created on   : Thu Jul 16 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ai.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

/*
 * KI-Fundament (Feature 025, MVP-398/399): Capability-Registry,
 * Sensibilitäts-/Profilregeln und Budget-Defaults. Die Registry ist die
 * Quelle der Admin-Übersicht („welche KI-Funktion sieht welche Daten")
 * und der Datenfluss-Dokumentation nach Feature 016; jede neue
 * KI-Einsatzstelle registriert sich HIER — nirgendwo sonst.
 */
return [
    /*
     * Capability-Registry. Schlüssel = Capability-Key, Werte:
     *  - verb:            eines der sechs Verben (App\Enums\Ai\AiVerb)
     *  - sensitivity:     low|medium|high (App\Enums\Ai\AiSensitivity)
     *  - data_classes:    Datenklassen, die in den Prompt/Request gehen
     *                     (Datenfluss-Anzeige, Feature 016)
     *  - memory_scopes:   Gedächtnis-Ebenen, die eingespeist werden
     *                     (organization|customer|capability; MVP-401)
     *  - prompt_version:  ganzzahlig; Erhöhung invalidiert den Ergebnis-Cache
     *
     * Capability-Keys enthalten Punkte — Zugriff IMMER über die Registry
     * (literal), nie über config()-Dot-Notation.
     */
    'capabilities' => [
        // Feature 084, MVP-402: Einzelposition Rechnungsentwurf.
        'invoicing.item_text' => [
            'verb' => 'formulate',
            'sensitivity' => 'medium',
            'data_classes' => ['leistungstext', 'leistungsdatum'],
            'memory_scopes' => ['organization', 'customer', 'capability'],
            'prompt_version' => 1,
        ],
        // Feature 084, MVP-403: Blocktext aus gebündelten Zeiten.
        'invoicing.block_text' => [
            'verb' => 'summarize',
            'sensitivity' => 'medium',
            'data_classes' => ['zeiteintrags-texte', 'leistungszeitraum'],
            'memory_scopes' => ['organization', 'customer', 'capability'],
            'prompt_version' => 1,
        ],
        // Feature 025, MVP-409: Positionstext in Empfängersprache.
        'invoicing.item_translate' => [
            'verb' => 'translate',
            'sensitivity' => 'medium',
            'data_classes' => ['leistungstext', 'zielsprache'],
            'memory_scopes' => ['organization', 'customer'],
            'prompt_version' => 1,
        ],
        // Feature 084, MVP-405 (Phase-36-Rest): E-Mail-Begleittext beim
        // Rechnungsversand — Entwurf im Versand-Dialog, nie Auto-Versand.
        'invoicing.mail_text' => [
            'verb' => 'formulate',
            'sensitivity' => 'medium',
            'data_classes' => ['rechnungsmetadaten'],
            'memory_scopes' => ['organization', 'customer', 'capability'],
            'prompt_version' => 1,
        ],
        // Feature 084, MVP-405 (Phase-36-Rest): Zahlungserinnerung/Mahntext
        // (Stufe 1–3) — Entwurf im Mahn-Dialog, nie Auto-Versand.
        'invoicing.dunning_text' => [
            'verb' => 'formulate',
            'sensitivity' => 'medium',
            'data_classes' => ['rechnungsmetadaten', 'mahnstufe'],
            'memory_scopes' => ['organization', 'customer', 'capability'],
            'prompt_version' => 1,
        ],
        // Feature 088: Feld-Extraktion beim Rechnungsdatei-Import — nur
        // Fallback, wenn die Regel-Heuristik Kernfelder nicht findet; NIE
        // für strukturierte E-Rechnungen (XML gewinnt), nie Auto-Übernahme
        // ohne Prüfschritt. Belege können PII enthalten → hoch sensibel.
        'invoicing.document_extraction' => [
            'verb' => 'extract',
            'sensitivity' => 'high',
            'data_classes' => ['belegtext'],
            'memory_scopes' => [],
            'prompt_version' => 1,
        ],
        // Feature 084 (Phase-36-Rest): Portal-Antwort in Kundensprache
        // übersetzen — Vorschau-Entwurf im Antwortformular, nie Auto-Versand.
        'portal.answer_translate' => [
            'verb' => 'translate',
            'sensitivity' => 'medium',
            'data_classes' => ['antworttext', 'zielsprache'],
            'memory_scopes' => ['organization', 'customer'],
            'prompt_version' => 1,
        ],
        // Feature 084, MVP-405: Angebotspositionen.
        'quotes.item_text' => [
            'verb' => 'formulate',
            'sensitivity' => 'medium',
            'data_classes' => ['positionstext'],
            'memory_scopes' => ['organization', 'customer', 'capability'],
            'prompt_version' => 1,
        ],
        // Feature 143, MVP-711: Mangel-/Zustandsfreitext eines Protokollpunkts
        // veredeln — nur umformulieren, keine neuen Fakten; nur in
        // bearbeitbaren Protokollen (signiert/archiviert = gesperrt).
        'protocols.item_text' => [
            'verb' => 'formulate',
            'sensitivity' => 'medium',
            'data_classes' => ['mangel-/zustandstext', 'protokolltitel', 'punktbezeichnung'],
            'memory_scopes' => ['organization', 'customer', 'capability'],
            'prompt_version' => 1,
        ],
        // Feature 143, MVP-711: Schweregrad/Kategorie/Ergebnis eines
        // Protokollpunkts aus dem Freitext vorschlagen — Katalog = Fehlertypen
        // der Organisation + feste Schweregrade/Ergebnisse; nie Auto-Apply.
        'protocols.item_classify' => [
            'verb' => 'classify',
            'sensitivity' => 'medium',
            'data_classes' => ['mangel-/zustandstext', 'katalogwerte'],
            'memory_scopes' => ['organization'],
            'prompt_version' => 1,
        ],
        // Feature 143, MVP-711: Tags/Katalogwerte aus Freitext vorschlagen —
        // Ergebnis wird auf bestehende Tags/Katalogwerte gemappt, unbekannte
        // Vorschläge verworfen (KI legt nie Tags an).
        'classification.tag_suggest' => [
            'verb' => 'classify',
            'sensitivity' => 'low',
            'data_classes' => ['freitext', 'tag-namen', 'katalogwerte'],
            'memory_scopes' => ['organization'],
            'prompt_version' => 1,
        ],
        // ── Feature 148, MVP-732 — KI-Welle 2 (Zusammenfassen/Erklären/Übersetzen) ──
        // Angebots-/AB-/Lieferschein-Positionen und Begleittexte in die
        // BELEGSPRACHE (Feature 034, MVP-721) statt in eine frei gewählte
        // Sprache — terminologietreu über das Gedächtnis-Glossar.
        'documents.item_translate' => [
            'verb' => 'translate',
            'sensitivity' => 'medium',
            'data_classes' => ['positionstext', 'begleittext', 'belegsprache'],
            'memory_scopes' => ['organization', 'customer'],
            'prompt_version' => 1,
        ],
        // Fremdsprachige Portal-Rückfrage für Bearbeiter verständlich machen:
        // Übersetzung + Kurzfassung in EINEM Zusammenfassungs-Aufruf. Der
        // Kundentext wird vorher maskiert; mittel = Cloud nur bei erlaubtem
        // Branchenprofil (Pflege bleibt gesperrt).
        'portal.query_understand' => [
            'verb' => 'summarize',
            'sensitivity' => 'medium',
            'data_classes' => ['rückfragetext', 'vorgangsbezeichnung'],
            'memory_scopes' => ['organization'],
            'prompt_version' => 1,
        ],
        // Telefonat-/Gesprächsverlauf → strukturierte Notiz (Betreff, Ergebnis,
        // Folgeaktion). Gesprächsinhalte sind heikel → hoch = lokal-exklusiv;
        // als vertraulich markierte Notizen sind zusätzlich ganz gesperrt.
        'communication.note_structure' => [
            'verb' => 'extract',
            'sensitivity' => 'high',
            'data_classes' => ['gesprächsnotiz'],
            'memory_scopes' => [],
            'prompt_version' => 1,
        ],
        // MVP-1060: Diktat (Whisper-Transkript) in Formularfelder gliedern —
        // Vorschlag zum Übernehmen, Kundennamen maskiert. Arbeitsbericht ohne
        // Gesprächsinhalte → mittel.
        'dictation.structure' => [
            'verb' => 'extract',
            'sensitivity' => 'medium',
            'data_classes' => ['arbeitsbericht'],
            'memory_scopes' => [],
            'prompt_version' => 1,
        ],
        // Auftragsverlauf (Fallakte/Timeline) → Kurznarrativ. Der Verlauf
        // enthält interne Ereignisse quer über alle Quellen → hoch.
        'case.timeline_narrative' => [
            'verb' => 'summarize',
            'sensitivity' => 'high',
            'data_classes' => ['verlaufsereignisse'],
            'memory_scopes' => ['organization'],
            'prompt_version' => 1,
        ],
        // Tätigkeitsrecherche (Feature 153, MVP-775): rechtegeprüfte Treffer →
        // „was wann bei welchem Kunden". Tätigkeitstexte mit Kundenbezug → hoch;
        // Kundenbezüge nur als Kennung, Kundennamen im Freitext maskiert.
        'search.answer_summarize' => [
            'verb' => 'summarize',
            'sensitivity' => 'high',
            'data_classes' => ['taetigkeitstexte', 'kundenkennungen'],
            'memory_scopes' => ['organization'],
            'prompt_version' => 1,
        ],
        // Plan-Ist-Abweichung erklären: ausschließlich benannte Kennzahlen,
        // keine Namen, keine Datensätze → niedrig.
        'plan_actual.explain' => [
            'verb' => 'explain',
            'sensitivity' => 'low',
            'data_classes' => ['kennzahlen'],
            'memory_scopes' => ['organization'],
            'prompt_version' => 1,
        ],
        // Supportbericht/Fehlercodes erklären — Fakten kommen über eine feste
        // Whitelist technischer Schlüssel und werden zusätzlich redigiert
        // (keine Pfade/Adressen/IPs). Idealer Cloud-Pilot.
        'support.diagnose_explain' => [
            'verb' => 'explain',
            'sensitivity' => 'low',
            'data_classes' => ['technische-statuswerte'],
            'memory_scopes' => [],
            'prompt_version' => 1,
        ],
        // ── Feature 148, MVP-732 — KI-Welle 3 (Extraktion und Suche) ──
        // DMS: Dokumenttyp erkennen + Metadaten/Fristen extrahieren. EIN
        // Aufruf statt Classify+Extract — der Dokumenttyp ist ein Feld des
        // Zielschemas mit abschließender Werteliste; das Rückmapping auf
        // DocumentType verwirft Unbekanntes (Katalog-Garantie). Dokumente
        // können PII enthalten → hoch (wie invoicing.document_extraction).
        // Lernplattform (Feature 149, MVP-746). Alle drei Fähigkeiten
        // erzeugen ausschließlich ENTWÜRFE und Erklärungen: die KI bewertet
        // keine Prüfungen und trifft keine Zugangsentscheidungen — das wäre
        // Anhang III Nr. 3 der KI-VO (Hochrisiko).
        'learning.course_outline' => [
            'verb' => 'formulate',
            'sensitivity' => 'low',
            'data_classes' => ['kursinhalt'],
            'memory_scopes' => ['organization'],
            'prompt_version' => 1,
        ],
        'learning.question_draft' => [
            'verb' => 'formulate',
            'sensitivity' => 'low',
            'data_classes' => ['kursinhalt'],
            'memory_scopes' => ['organization'],
            'prompt_version' => 1,
        ],
        // Lerntutor: antwortet NUR aus dem freigegebenen Kursinhalt. Die
        // Frage der lernenden Person ist personenbezogen, der Kursinhalt
        // nicht — deshalb mittlere Empfindlichkeit.
        'learning.tutor' => [
            'verb' => 'explain',
            'sensitivity' => 'medium',
            'data_classes' => ['kursinhalt', 'lernerfrage'],
            'memory_scopes' => [],
            'prompt_version' => 1,
        ],
        'dms.classify_extract' => [
            'verb' => 'extract',
            'sensitivity' => 'high',
            'data_classes' => ['dokumenttext', 'ocr-text'],
            'memory_scopes' => [],
            'prompt_version' => 1,
        ],
        // Import-Drehscheibe: Kopfzeile → kanonische Spec-Spalte vorschlagen.
        // Es gehen ausschließlich KOPFZELLEN in den Prompt, nie Datenzeilen.
        'import.column_mapping' => [
            'verb' => 'classify',
            'sensitivity' => 'low',
            'data_classes' => ['kopfzeilen', 'spaltenkatalog'],
            'memory_scopes' => [],
            'prompt_version' => 1,
        ],
        // ── Phase 206: KI im Mailweg (Feature 216) ──
        // MVP-2064: Antwortentwurf aus Nachricht und Vorgangsstand. Vertrauliche
        // und private Notizen gehen nie mit; Kundennamen maskiert, die Anrede
        // setzt workDiary lokal. Funde heben die Stufe über die Weiche (MVP-2058).
        'communication.reply_draft' => [
            'verb' => 'formulate',
            'sensitivity' => 'medium',
            'data_classes' => ['nachricht', 'vorgangsstand', 'unterlagenliste', 'kundenfristen', 'notizauszüge', 'textbausteine'],
            'memory_scopes' => ['organization', 'customer', 'capability'],
            'prompt_version' => 1,
        ],
        // MVP-2065: Ton-Ampel einer eingehenden Mail (Stufe + ein Satz Grund).
        // Ergebnis je Mail, nie je Kunde; der Mailtext wird nicht gespeichert.
        'mail.tone_check' => [
            'verb' => 'extract',
            'sensitivity' => 'medium',
            'data_classes' => ['mailtext'],
            'memory_scopes' => [],
            'prompt_version' => 1,
        ],
        // Phase 206: Kurzfassungen (MVP-2076) auf Klick; beide nehmen die
        // freigegebene Anweisung „Kurzfassung“, sonst die eingebaute.
        // Dokumenttext: gespeichert je Dokument, gebunden an Version und Fassung.
        'dms.document_summary' => [
            'verb' => 'summarize',
            'sensitivity' => 'medium',
            'data_classes' => ['dokumenttext'],
            'memory_scopes' => ['organization', 'capability'],
            'prompt_version' => 1,
        ],
        // „Neu seit letztem Öffnen“ (Feature 213): nur Einträge, die die Person sieht; nicht gespeichert.
        'timeline.since_visit_summary' => [
            'verb' => 'summarize',
            'sensitivity' => 'medium',
            'data_classes' => ['verlaufseinträge', 'bezugszeitpunkt'],
            'memory_scopes' => ['organization', 'capability'],
            'prompt_version' => 1,
        ],
        // Phase 206: Wissens-Radar (Feature 191, MVP-2078) — Änderungsvorschlag
        // erst ab drei Herausgebern; fester Auftrag, Kundennamen maskiert,
        // die Quellenliste setzt workDiary selbst darunter.
        'knowledge.radar_proposal' => [
            'verb' => 'formulate',
            'sensitivity' => 'medium',
            'data_classes' => ['wissensseite', 'fachbeiträge'],
            'memory_scopes' => ['organization', 'capability'],
            'prompt_version' => 1,
        ],
    ],

    /*
     * Sensibilitätsstufen, für die Cloud-Verbindungen zulässig sind.
     * `high` ist bewusst lokal-exklusiv; Routing wechselt nie
     * stillschweigend über diese Grenze (Feature 025, Leitprinzip 6).
     */
    'cloud_allowed_sensitivities' => ['low', 'medium'],

    /*
     * Branchenprofile, die Cloud-Provider komplett sperren (Art. 9 DSGVO,
     * § 203 StGB — ambulante Pflege). Geprüft gegen
     * settings.branch_profile_code UND settings.branch_profile_versions.
     */
    'cloud_blocked_profiles' => ['pflege'],

    /*
     * Monatsbudget-Defaults je Familie (LLM: Token, Übersetzung: Zeichen).
     * null = unbegrenzt. Organisationen überschreiben org-explizit über
     * settings.ai.budget.monthly_units.llm / .translation.
     */
    'budget' => [
        'monthly_units' => [
            'llm' => null,
            'translation' => null,
        ],
    ],

    /*
     * Datenschutz der Verbindungen (MVP-1671/1672), je Organisation
     * überschreibbar (Settings-Registry, Dialog „Datenschutz“ der KI-Dienste):
     *  - require_approval: nur freigegebene Verbindungen nutzen (AVV, EU, kein
     *    Training, geprüft). Vorgabe an für NEUE Organisationen; der Bestand
     *    steht per Migration 2027_04_18_500100 ausdrücklich auf aus.
     *  - approval_months: Gültigkeit einer Freigabe; 30 Tage vor Ablauf
     *    erinnert der Arbeitsvorrat.
     *  - mask_local: IBAN, USt-IdNr., Steuer-IDs, E-Mail und Telefon auch vor
     *    lokalen Verbindungen maskieren (Cloud-Verbindungen immer).
     */
    'privacy' => [
        'require_approval' => true,
        'approval_months' => 12,
        'mask_local' => false,
    ],

    /*
     * Weiche nach Inhalt (MVP-2058): Stufe, auf die eine Anfrage steigt, wenn
     * die Maskierung diese Fundart findet oder der Aufrufer ein Dokument eines
     * Kunden meldet; null = keine Anhebung. Jeder eingestellte Fund verlangt
     * eine Verbindung mit Datenschutzfreigabe, `high` dazu eine lokale. Je
     * Organisation überschreibbar (Dialog „Datenschutz“ der KI-Dienste).
     */
    'content_routing' => [
        'customer_name' => 'medium',
        'iban' => 'medium',
        'vat_id' => 'medium',
        'tax_number' => 'medium',
        'tax_id' => 'medium',
        'email' => 'medium',
        'phone' => 'medium',
        // Wie das Vorbild: Kundendokumente nur an Verbindungen mit Freigabe (EU, AVV); „high“ hieße nur lokal.
        'customer_document' => 'medium',
    ],

    /* Ergebnis-Cache in Tagen (gleicher Input + Prompt-Version + Verbindung). */
    'cache_ttl_days' => 7,

    /*
     * Zeichen-Budget des KI-Gedächtnisses je Aufruf (MVP-401). Bei
     * Überschreitung werden Einträge nach Ebene (Kunde > Organisation >
     * Capability-Default), Nutzungshäufigkeit und Aktualität priorisiert.
     */
    'memory_budget_characters' => 4000,

    /*
     * Aufbewahrung entschiedener Textvorschläge in Tagen (Feature 084 —
     * Betriebsdaten, kein Beleg; Bereinigung über ai:maintenance).
     */
    'suggestion_retention_days' => 30,
];
