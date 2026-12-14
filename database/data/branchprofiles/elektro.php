<?php
/*
 * Created on   : Sat May 23 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : elektro.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

use App\Enums\Classification\{ClassificationRequirementPhase, ClassificationRequirementSeverity};

return [
    'code' => 'elektro',
    'label' => 'Elektro',
    'description' => 'Elektrohandwerk: Installation, E-Check, Messung, Wallbox und PV-Anschluss mit DGUV-V3-Prüfplänen und Qualifikationen.',
    // v2 (Feature 100): Entsorgungs-Modul empfohlen + AVV-Presets für
    // Kabel/Batterien (Altgeräte-Mitnahme von der Baustelle/beim Kunden).
    // v5: Asset-Kategorien werden als Kategorien der Organisation installiert (MVP-1508).
    // v6: Textbausteine als Vorschläge (Feature 186).
    'version' => 6,
    // MVP-1053: Arbeitskosten nach § 35a EStG bei Privatkunden ausweisen; eigene Einstellungen bleiben.
    'settings' => ['invoicing.labour_cost_disclosure' => 'private_customers'],
    // Feature 081 (MVP-373): empfohlener Funktionsumfang — als vorausgewählte
    // Checkliste auf der Seite „Funktionsumfang“, nie still angewendet.
    'modules_recommended' => [
        'module.planung',
        'module.spesen',
        'module.vertrieb',
        'module.documents',
        'module.forms',
        'module.knowledge',
        'module.auswertungen_team',
        'module.lager',
        'module.fuhrpark',
        'module.asset_compliance',
        'module.bau',
        'module.entsorgung',
    ],
    'classifications' => [
        // Feature 100: Elektro-typische Ergänzungen zu den AVV-Plattform-Defaults.
        'waste_code' => [
            ['code' => 'avv_170410_h', 'label' => '17 04 10* — Kabel mit Öl, Kohlenteer oder anderen gefährlichen Stoffen'],
            ['code' => 'avv_170411', 'label' => '17 04 11 — Kabel (nicht gefährlich)'],
            ['code' => 'avv_200133_h', 'label' => '20 01 33* — Gemischte Batterien (mit gefährlichen)'],
            ['code' => 'avv_200134', 'label' => '20 01 34 — Batterien (nicht gefährlich)'],
        ],
        'entry_type' => [
            ['code' => 'installation', 'label' => 'Installation'],
            ['code' => 'wartung', 'label' => 'Wartung'],
            ['code' => 'stoerung', 'label' => 'Stoerung'],
            ['code' => 'pruefung', 'label' => 'Pruefung'],
            ['code' => 'messung', 'label' => 'Messung'],
            ['code' => 'verteilerarbeit', 'label' => 'Verteilerarbeit'],
            ['code' => 'eCheck', 'label' => 'E-Check'],
            ['code' => 'wallbox', 'label' => 'Wallbox'],
            ['code' => 'pvAnschluss', 'label' => 'PV-Anschluss'],
            ['code' => 'abnahme', 'label' => 'Abnahme'],
            ['code' => 'nacharbeit', 'label' => 'Nacharbeit'],
        ],
        'activity' => [
            ['code' => 'freischalten', 'label' => 'Freischalten'],
            ['code' => 'messen', 'label' => 'Messen'],
            ['code' => 'anschliessen', 'label' => 'Anschliessen'],
            ['code' => 'verdrahten', 'label' => 'Verdrahten'],
            ['code' => 'beschriften', 'label' => 'Beschriften'],
            ['code' => 'pruefen', 'label' => 'Pruefen'],
            ['code' => 'dokumentieren', 'label' => 'Dokumentieren'],
            ['code' => 'fehlersuche', 'label' => 'Fehlersuche'],
            ['code' => 'inbetriebnehmen', 'label' => 'Inbetriebnehmen'],
        ],
        'defect_type' => [
            ['code' => 'kurzschluss', 'label' => 'Kurzschluss'],
            ['code' => 'erdschluss', 'label' => 'Erdschluss'],
            ['code' => 'ueberlast', 'label' => 'Ueberlast'],
            ['code' => 'defekteSicherung', 'label' => 'Defekte Sicherung'],
            ['code' => 'loseKlemme', 'label' => 'Lose Klemme'],
            ['code' => 'isolationsfehler', 'label' => 'Isolationsfehler'],
            ['code' => 'falscheBeschriftung', 'label' => 'Falsche Beschriftung'],
            ['code' => 'messwertAbweichung', 'label' => 'Messwertabweichung'],
        ],
        'root_cause' => [
            ['code' => 'verschleiss', 'label' => 'Verschleiss'],
            ['code' => 'feuchtigkeit', 'label' => 'Feuchtigkeit'],
            ['code' => 'installation', 'label' => 'Installationsfehler'],
            ['code' => 'bedienfehler', 'label' => 'Bedienfehler'],
            ['code' => 'fremdgewerk', 'label' => 'Fremdgewerk'],
            ['code' => 'materialfehler', 'label' => 'Materialfehler'],
            ['code' => 'planungsfehler', 'label' => 'Planungsfehler'],
        ],
        'result' => [
            ['code' => 'behoben', 'label' => 'Behoben'],
            ['code' => 'teilBehoben', 'label' => 'Teilweise behoben'],
            ['code' => 'freigegeben', 'label' => 'Freigegeben'],
            ['code' => 'nichtFreigegeben', 'label' => 'Nicht freigegeben'],
            ['code' => 'nacharbeitNoetig', 'label' => 'Nacharbeit noetig'],
            ['code' => 'materialFehlt', 'label' => 'Material fehlt'],
            ['code' => 'eskaliert', 'label' => 'Eskaliert'],
        ],
        'product_group' => [
            ['code' => 'verteiler', 'label' => 'Verteiler'],
            ['code' => 'sicherung', 'label' => 'Sicherung'],
            ['code' => 'leitung', 'label' => 'Leitung'],
            ['code' => 'steckdose', 'label' => 'Steckdose'],
            ['code' => 'beleuchtung', 'label' => 'Beleuchtung'],
            ['code' => 'wallbox', 'label' => 'Wallbox'],
            ['code' => 'pvWechselrichter', 'label' => 'PV-Wechselrichter'],
            ['code' => 'zaehlerplatz', 'label' => 'Zaehlerplatz'],
            ['code' => 'netzwerk', 'label' => 'Netzwerk'],
            ['code' => 'smartHome', 'label' => 'Smart Home'],
        ],
        // Genehmigungsarten (Auswahl/Filter je Eintrag). Status, Frist und
        // Nachweis werden im Genehmigungs-Register (Permit) geführt.
        'permit_type' => [
            ['code' => 'netzanmeldung', 'label' => 'Netzanmeldung (VNB)'],
            ['code' => 'zaehlersetzung', 'label' => 'Zählersetzung'],
            ['code' => 'anlagenanmeldung_pv', 'label' => 'PV-Anlagenanmeldung'],
            ['code' => 'e_anmeldung', 'label' => 'E-Anmeldung / TAB'],
            ['code' => 'abnahme_vnb', 'label' => 'Abnahme Netzbetreiber'],
        ],
    ],
    'classification_requirements' => [
        [
            'entry_type_code' => 'pvAnschluss',
            'required_domain' => 'permit_type',
            'enforce_phase' => ClassificationRequirementPhase::OnCreate->value,
            'severity' => ClassificationRequirementSeverity::Soft->value,
            'allow_multi' => true,
            'min_count' => 1,
        ],
        [
            'entry_type_code' => 'wallbox',
            'required_domain' => 'permit_type',
            'enforce_phase' => ClassificationRequirementPhase::OnCreate->value,
            'severity' => ClassificationRequirementSeverity::Soft->value,
            'allow_multi' => true,
            'min_count' => 1,
        ],
        [
            'entry_type_code' => 'stoerung',
            'required_domain' => 'defect_type',
            'enforce_phase' => ClassificationRequirementPhase::OnCreate->value,
            'severity' => ClassificationRequirementSeverity::Hard->value,
            'min_count' => 1,
        ],
        [
            'entry_type_code' => 'stoerung',
            'required_domain' => 'root_cause',
            'enforce_phase' => ClassificationRequirementPhase::BeforeComplete->value,
            'severity' => ClassificationRequirementSeverity::Hard->value,
            'min_count' => 1,
        ],
        [
            'entry_type_code' => 'stoerung',
            'required_domain' => 'result',
            'enforce_phase' => ClassificationRequirementPhase::BeforeComplete->value,
            'severity' => ClassificationRequirementSeverity::Hard->value,
            'min_count' => 1,
        ],
        [
            'entry_type_code' => 'installation',
            'required_domain' => 'product_group',
            'enforce_phase' => ClassificationRequirementPhase::OnCreate->value,
            'severity' => ClassificationRequirementSeverity::Hard->value,
            'min_count' => 1,
        ],
        [
            'entry_type_code' => 'installation',
            'required_domain' => 'result',
            'enforce_phase' => ClassificationRequirementPhase::BeforeComplete->value,
            'severity' => ClassificationRequirementSeverity::Hard->value,
            'min_count' => 1,
        ],
        [
            'entry_type_code' => 'pruefung',
            'required_domain' => 'result',
            'enforce_phase' => ClassificationRequirementPhase::BeforeComplete->value,
            'severity' => ClassificationRequirementSeverity::Hard->value,
            'min_count' => 1,
        ],
        [
            'entry_type_code' => 'eCheck',
            'required_domain' => 'result',
            'enforce_phase' => ClassificationRequirementPhase::BeforeComplete->value,
            'severity' => ClassificationRequirementSeverity::Hard->value,
            'min_count' => 1,
        ],
        [
            'entry_type_code' => 'wallbox',
            'required_domain' => 'product_group',
            'enforce_phase' => ClassificationRequirementPhase::OnCreate->value,
            'severity' => ClassificationRequirementSeverity::Hard->value,
            'min_count' => 1,
        ],
        [
            'entry_type_code' => 'pvAnschluss',
            'required_domain' => 'result',
            'enforce_phase' => ClassificationRequirementPhase::BeforeComplete->value,
            'severity' => ClassificationRequirementSeverity::Hard->value,
            'min_count' => 1,
        ],
    ],
    'procedure_templates' => [
        [
            'code' => 'EL_SICHERHEITSCHECK',
            'name' => 'Sicherheitscheck Elektro (5 Sicherheitsregeln)',
            'name_i18n' => ['en' => 'Electrical safety check (5 safety rules)', 'es' => 'Comprobación de seguridad eléctrica (5 reglas)', 'fr' => 'Contrôle de sécurité électrique (5 règles)', 'it' => 'Controllo di sicurezza elettrica (5 regole)'],
            'domain' => 'elektro',
            'risk_level' => 'high',
            'description' => 'Arbeitsschutz-Vorabprüfung vor Arbeiten an elektrischen Anlagen.',
            'steps' => [
                ['code' => 'freischalten', 'step_type' => 'confirm', 'label' => 'Freischalten', 'description' => 'Anlage allpolig vom Netz trennen.'],
                ['code' => 'gegenWiedereinschaltenSichern', 'step_type' => 'confirm', 'label' => 'Gegen Wiedereinschalten sichern'],
                ['code' => 'spannungsfreiheit', 'step_type' => 'confirm', 'label' => 'Spannungsfreiheit feststellen', 'requires_second_person' => true],
                ['code' => 'erdenKurzschliessen', 'step_type' => 'confirm', 'label' => 'Erden und kurzschließen'],
                ['code' => 'benachbarteTeile', 'step_type' => 'confirm', 'label' => 'Benachbarte unter Spannung stehende Teile abdecken/abschranken'],
                ['code' => 'fotoArbeitsstelle', 'step_type' => 'photo', 'label' => 'Foto der gesicherten Arbeitsstelle', 'required' => false, 'blocking' => false, 'requires_proof_type' => 'photo'],
            ],
        ],
        [
            'code' => 'EL_ECHECK',
            'name' => 'E-Check / Prüfung ortsfester Anlagen',
            'name_i18n' => ['en' => 'E-check / inspection of fixed installations', 'es' => 'E-Check / inspección de instalaciones fijas', 'fr' => 'E-Check / contrôle des installations fixes', 'it' => 'E-Check / verifica degli impianti fissi'],
            'domain' => 'elektro',
            'risk_level' => 'normal',
            'description' => 'Wiederkehrende Prüfung mit Messwerterfassung und Protokoll.',
            'steps' => [
                ['code' => 'sichtpruefung', 'step_type' => 'confirm', 'label' => 'Sichtprüfung durchführen'],
                ['code' => 'messwerte', 'step_type' => 'messreihe', 'label' => 'Messwerte erfassen', 'requires_proof_type' => 'measure'],
                ['code' => 'bewertung', 'step_type' => 'choice', 'label' => 'Prüfergebnis bewerten'],
                ['code' => 'protokoll', 'step_type' => 'link_protocol', 'label' => 'Prüfprotokoll verknüpfen', 'required' => false, 'blocking' => false],
            ],
        ],
        [
            'code' => 'EL_STOERUNG',
            'name' => 'Störungseinsatz Elektro',
            'name_i18n' => ['en' => 'Electrical fault call-out', 'es' => 'Servicio de avería eléctrica', 'fr' => 'Dépannage électrique', 'it' => 'Intervento guasto elettrico'],
            'domain' => 'elektro',
            'risk_level' => 'high',
            'description' => 'Störungsbehebung an elektrischen Anlagen mit Sicherheitsregeln, Ursachenanalyse und Messnachweis.',
            'steps' => [
                ['code' => 'symptom', 'step_type' => 'text', 'label' => 'Störungsbild aufnehmen'],
                ['code' => 'sicherheit', 'step_type' => 'confirm', 'label' => 'Fünf Sicherheitsregeln anwenden (spannungsfrei arbeiten)'],
                ['code' => 'ursache', 'step_type' => 'choice', 'label' => 'Ursache einstufen'],
                ['code' => 'behebung', 'step_type' => 'confirm', 'label' => 'Störung beheben'],
                ['code' => 'messung', 'step_type' => 'messreihe', 'label' => 'Mess-/Funktionswerte nach Instandsetzung erfassen', 'requires_proof_type' => 'measure'],
                ['code' => 'material', 'step_type' => 'material', 'label' => 'Verbrauchtes Material erfassen', 'required' => false, 'blocking' => false],
                ['code' => 'foto', 'step_type' => 'photo', 'label' => 'Instandsetzung dokumentieren', 'required' => false, 'blocking' => false, 'requires_proof_type' => 'photo'],
            ],
        ],
        [
            'code' => 'EL_INSTALLATION',
            'name' => 'Elektroinstallation',
            'name_i18n' => ['en' => 'Electrical installation', 'es' => 'Instalación eléctrica', 'fr' => 'Installation électrique', 'it' => 'Impianto elettrico'],
            'domain' => 'elektro',
            'risk_level' => 'normal',
            'description' => 'Installation nach Plan mit Kennzeichnung und Erstprüfung nach DIN VDE 0100-600.',
            'steps' => [
                ['code' => 'planabgleich', 'step_type' => 'confirm', 'label' => 'Ausführung gegen Installations-/Stromlaufplan prüfen'],
                ['code' => 'leitungen', 'step_type' => 'confirm', 'label' => 'Leitungen verlegen und kennzeichnen'],
                ['code' => 'anschluss', 'step_type' => 'confirm', 'label' => 'Betriebsmittel anschließen'],
                ['code' => 'erstpruefung', 'step_type' => 'messreihe', 'label' => 'Erstprüfung nach DIN VDE 0100-600 (Messwerte)', 'requires_proof_type' => 'measure'],
                ['code' => 'material', 'step_type' => 'material', 'label' => 'Verbautes Material erfassen', 'required' => false, 'blocking' => false],
                ['code' => 'doku', 'step_type' => 'photo', 'label' => 'Installation dokumentieren', 'required' => false, 'blocking' => false, 'requires_proof_type' => 'photo'],
            ],
        ],
        [
            'code' => 'EL_VERTEILER',
            'name' => 'Verteiler aufbauen/erweitern',
            'name_i18n' => ['en' => 'Build/extend distribution board', 'es' => 'Montar/ampliar el cuadro', 'fr' => 'Monter/étendre le tableau', 'it' => 'Montare/ampliare il quadro'],
            'domain' => 'elektro',
            'risk_level' => 'high',
            'description' => 'Arbeiten am Verteiler mit Freischaltung, Bestückung nach Plan, Prüfung der Schutzmaßnahmen und Freigabe.',
            'steps' => [
                ['code' => 'freischalten', 'step_type' => 'confirm', 'label' => 'Anlage freischalten und gegen Wiedereinschalten sichern', 'requires_second_person' => true],
                ['code' => 'bestueckung', 'step_type' => 'confirm', 'label' => 'Bestückung nach Verteilerplan'],
                ['code' => 'beschriftung', 'step_type' => 'confirm', 'label' => 'Stromkreise beschriften'],
                ['code' => 'pruefung', 'step_type' => 'messreihe', 'label' => 'Schutzmaßnahmen prüfen (RCD, Schleifenimpedanz)', 'requires_proof_type' => 'measure'],
                ['code' => 'foto', 'step_type' => 'photo', 'label' => 'Verteiler dokumentieren', 'requires_proof_type' => 'photo'],
                ['code' => 'freigabe', 'step_type' => 'freigabe', 'label' => 'Wiedereinschalten freigeben'],
            ],
        ],
        [
            'code' => 'EL_WALLBOX',
            'name' => 'Wallbox-Installation',
            'name_i18n' => ['en' => 'Wall box installation', 'es' => 'Instalación de wallbox', 'fr' => 'Installation de borne de recharge', 'it' => 'Installazione wallbox'],
            'domain' => 'elektro',
            'risk_level' => 'normal',
            'description' => 'Ladeeinrichtung installieren: Netzbetreiber, Zuleitung, Fehlerstromschutz, Erstprüfung, Ladetest und Einweisung.',
            'steps' => [
                ['code' => 'netzbetreiber', 'step_type' => 'confirm', 'label' => 'Anmeldung/Zustimmung des Netzbetreibers prüfen (bis 11 kW Anmeldung, darüber Genehmigung)'],
                ['code' => 'zuleitung', 'step_type' => 'confirm', 'label' => 'Zuleitung und Absicherung nach Herstellerangabe'],
                ['code' => 'rcd', 'step_type' => 'confirm', 'label' => 'Fehlerstromschutz prüfen (RCD Typ A mit DC-Erkennung oder Typ B)'],
                ['code' => 'messung', 'step_type' => 'messreihe', 'label' => 'Erstprüfung inkl. Schleifenimpedanz', 'requires_proof_type' => 'measure'],
                ['code' => 'ladetest', 'step_type' => 'confirm', 'label' => 'Ladevorgang testen'],
                ['code' => 'einweisung', 'step_type' => 'confirm', 'label' => 'Kunden einweisen'],
                ['code' => 'foto', 'step_type' => 'photo', 'label' => 'Installation dokumentieren', 'required' => false, 'blocking' => false, 'requires_proof_type' => 'photo'],
            ],
        ],
        [
            'code' => 'EL_INBETRIEBNAHME',
            'name' => 'Inbetriebnahme Elektroanlage',
            'name_i18n' => ['en' => 'Commissioning of electrical installation', 'es' => 'Puesta en marcha de la instalación eléctrica', 'fr' => 'Mise en service de l\'installation électrique', 'it' => 'Messa in funzione dell\'impianto elettrico'],
            'domain' => 'elektro',
            'risk_level' => 'high',
            'description' => 'Inbetriebnahme mit Erstprüfprotokoll, Messung, Funktionstest, Einweisung und Abnahme durch den Betreiber.',
            'steps' => [
                ['code' => 'pruefprotokoll', 'step_type' => 'link_protocol', 'label' => 'Erstprüfprotokoll verknüpfen'],
                ['code' => 'sichtpruefung', 'step_type' => 'confirm', 'label' => 'Sichtprüfung der Anlage'],
                ['code' => 'messung', 'step_type' => 'messreihe', 'label' => 'Messwerte erfassen', 'requires_proof_type' => 'measure'],
                ['code' => 'funktionstest', 'step_type' => 'confirm', 'label' => 'Funktionstest durchführen'],
                ['code' => 'einweisung', 'step_type' => 'confirm', 'label' => 'Betreiber einweisen und Unterlagen übergeben'],
                ['code' => 'abnahme', 'step_type' => 'signature', 'label' => 'Abnahme durch den Betreiber', 'requires_proof_type' => 'signature'],
            ],
        ],
    ],
    'maintenance_plans_seed' => [
        ['code' => 'EL-DGUVV3-GERAETE-12M', 'label' => 'DGUV V3 Prüfung ortsveränderlicher Geräte (jährlich)', 'category_code' => 'geraet', 'interval_kind' => 'months', 'interval_value' => 12, 'tolerance_days' => 30],
        ['code' => 'EL-DGUVV3-ANLAGE-48M', 'label' => 'DGUV V3 Prüfung ortsfester Anlagen (4 Jahre)', 'category_code' => 'anlage', 'interval_kind' => 'months', 'interval_value' => 48, 'tolerance_days' => 60],
        ['code' => 'EL-MESSGERAET-12M', 'label' => 'Messgeräte-Kalibrierung', 'category_code' => 'messgeraet', 'interval_kind' => 'months', 'interval_value' => 12, 'tolerance_days' => 14],
        ['code' => 'EL-LEITER-12M', 'label' => 'Leiter-/Tritt-Prüfung (DGUV)', 'category_code' => 'leiter', 'interval_kind' => 'months', 'interval_value' => 12, 'tolerance_days' => 14],
    ],
    'room_requirement_templates_seed' => [
        ['code' => 'el_pruefintervall', 'kind' => 'technicalInspection', 'label' => 'Wiederkehrende Prüfung (DGUV V3)', 'level' => 'jährlich', 'note' => 'Ortsfeste elektrische Anlagen im Raum wiederkehrend prüfen.'],
        ['code' => 'el_betreiberpflicht', 'kind' => 'operatorDuty', 'label' => 'Betreiberpflicht Elektroinstallation', 'note' => 'Verteiler/Unterverteilung zugänglich halten und dokumentieren.'],
        ['code' => 'el_zutritt', 'kind' => 'accessRestriction', 'label' => 'Zutritt nur für Elektrofachkraft', 'level' => 'fachkraft', 'note' => 'Schalt-/Verteilerräume zutrittsbeschränkt.'],
    ],
    // 'protocol_templates': Codes aus database/data/protocol_templates.php (MVP-902).
    // 'asset_categories': Codes aus database/data/asset_categories.php (MVP-1508).
    'protocol_templates' => [
        ['code' => 'EL_PRUEFPROTOKOLL'],
        ['code' => 'EL_MESSPROTOKOLL'],
        ['code' => 'EL_SERVICEBERICHT'],
        ['code' => 'EL_ABNAHME'],
        ['code' => 'EL_VERTEILER_DOKU'],
        ['code' => 'EL_WALLBOX_INBETRIEBNAHME'],
    ],
    'asset_categories' => [
        'multimeter',
        'installationstester',
        'leiter',
        'servicefahrzeug',
        'crimpzange',
        'waermebildkamera',
        'labeldrucker',
        'bohrmaschine',
        'messadapter',
        'psaElektro',
    ],
    // Gefährdungskatalog (Feature 132, MVP-1002): Vorlagen für die Gefährdungsbeurteilung, Schwere und Wahrscheinlichkeit 1–5.
    'hazard_catalog' => [
        ['code' => 'elektro/stromschlag', 'category' => 'Elektrische Gefährdung', 'hazard' => 'Elektrischer Schlag an aktiven Teilen', 'measure' => 'Fünf Sicherheitsregeln einhalten, Spannungsfreiheit feststellen', 'severity' => 5, 'likelihood' => 2],
        ['code' => 'elektro/lichtbogen', 'category' => 'Elektrische Gefährdung', 'hazard' => 'Störlichtbogen beim Schalten und Messen', 'measure' => 'Persönliche Schutzausrüstung gegen Störlichtbogen, geeignete Messgeräte', 'severity' => 5, 'likelihood' => 2],
        ['code' => 'elektro/leiter', 'category' => 'Absturz', 'hazard' => 'Absturz bei Montage in der Höhe', 'measure' => 'Hubarbeitsbühne oder Podesttreppe statt Anlegeleiter', 'severity' => 4, 'likelihood' => 3],
        ['code' => 'elektro/kabelschacht', 'category' => 'Umgebung', 'hazard' => 'Enge Räume und Kabelschächte', 'measure' => 'Zweite Person, Belüftung, Freimessung bei Bedarf', 'severity' => 3, 'likelihood' => 2],
        ['code' => 'elektro/pruefgeraete', 'category' => 'Elektrische Gefährdung', 'hazard' => 'Defekte Prüf- und Messgeräte', 'measure' => 'Regelmäßige Prüfung nach DGUV V3, Sichtkontrolle vor Gebrauch', 'severity' => 4, 'likelihood' => 2],
    ],
    'tags_seed' => [
        '#vde',
        '#freischaltung',
        '#messwerte',
        '#verteiler',
        '#wallbox',
        '#stoerung',
        '#nacharbeit',
        '#kundenabnahme',
    ],
    // Qualifikationen/Unterweisungen je Gewerk (Vollaudit 2026-07, N13).
    'qualifications_seed' => [
        ['name' => 'Elektrofachkraft (EFK)', 'abbreviation' => 'EFK', 'description' => 'Ausgebildete Elektrofachkraft nach DIN VDE 1000-10.'],
        ['name' => 'DGUV Vorschrift 3 — Unterweisung', 'abbreviation' => 'DGUV V3', 'description' => 'Jährliche Unterweisung zum sicheren Arbeiten an elektrischen Anlagen.'],
        ['name' => 'Schaltberechtigung bis 30 kV', 'abbreviation' => 'SchaltB', 'description' => 'Benannte Schaltberechtigung für Mittelspannungsanlagen (befristet, auffrischungspflichtig).'],
        ['name' => 'Arbeiten unter Spannung (AuS)', 'abbreviation' => 'AuS', 'description' => 'Qualifikation für Arbeiten unter Spannung nach DIN VDE 0105-100.'],
    ],

    // Schulungsvorschläge (Feature 145): Elektro-Pflichtunterweisungen.
    'training_suggestions' => [
        ['code' => 'dguv-v3-unterweisung', 'title' => 'DGUV Vorschrift 3 — Unterweisung Elektrotechnik', 'legal_basis' => 'DGUV V3 § 3', 'validity_months' => 12, 'duration_minutes' => 120, 'roles' => ['aussendienst', 'teamleitung']],
        ['code' => 'schaltberechtigung', 'title' => 'Schaltberechtigung Mittelspannung (Auffrischung)', 'legal_basis' => 'DIN VDE 0105-100', 'provider_kind' => 'external', 'validity_months' => 36, 'duration_minutes' => 480, 'lead_days' => 60, 'roles' => ['aussendienst']],
        ['code' => 'unterweisung-arbschg', 'title' => 'Jährliche Unterweisung Arbeitssicherheit', 'legal_basis' => '§ 12 ArbSchG / DGUV V1 § 4', 'validity_months' => 12, 'duration_minutes' => 60, 'roles' => ['aussendienst', 'teamleitung']],
    ],

    // Eigene Felder je Träger (MVP-868): ergänzt nur fehlende Schlüssel.
    'custom_fields' => [
        'customers' => [
            ['label' => 'Zählernummer', 'type' => 'text', 'help' => 'Zählpunkt/Zähler des Netzbetreibers'],
            ['label' => 'Netzbetreiber', 'type' => 'text'],
        ],
        'assets' => [
            ['label' => 'Prüfintervall DGUV V3', 'type' => 'number', 'unit' => 'Monate', 'min' => 1, 'max' => 48],
            ['label' => 'Schutzklasse', 'type' => 'choice', 'options' => 'I, II, III'],
        ],
    ],
    // Vorschläge für Belegtexte (MVP-2013): wählbar, nicht vorbelegt.
    'text_blocks' => [...require __DIR__ . '/../text-blocks/allgemein.php', ...require __DIR__ . '/../text-blocks/handwerk.php'],
];
