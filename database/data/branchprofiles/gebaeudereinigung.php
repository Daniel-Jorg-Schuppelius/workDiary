<?php
/*
 * Created on   : Tue May 26 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : gebaeudereinigung.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

use App\Enums\Classification\{ClassificationRequirementPhase, ClassificationRequirementSeverity};

return [
    'code' => 'gebaeudereinigung',
    'label' => 'Gebäudereinigung',
    'description' => 'Gebäudereinigung: Unterhalts-, Grund-, Glas- und Sonderreinigung mit Reinigungsprofilen, Qualitätskontrolle und Reklamationen.',
    // v3: Objektplan als Protokollvorlage (MVP-1509).
    // v4: Leistungsort-Vorgabe „Grundstück“ (§ 3a Abs. 3 Nr. 1 UStG, MVP-1688); eigene Einstellungen bleiben.
    // v5: Eintragsart und Leistungsvorlage Qualitätskontrolle monatlich (Feature 199, MVP-1674).
    // v6: Prüfpaket B2B-Neukunde der Aufnahmeakte, einschaltbar (Feature 200, MVP-1675).
    // v7: Textbausteine als Vorschläge (Feature 186).
    'version' => 7,
    // MVP-1053: Arbeitskosten nach § 35a EStG bei Privatkunden ausweisen; eigene Einstellungen bleiben.
    'settings' => ['invoicing.labour_cost_disclosure' => 'private_customers', 'invoicing.place_of_supply_kind' => 'property'],
    // Vorschlag für den Standard-Arbeitsbereich (MVP-840); nur Default, kein Zwang.
    'nav_focus_default' => 'facility',
    // Feature 081 (MVP-373): empfohlener Funktionsumfang — als vorausgewählte
    // Checkliste auf der Seite „Funktionsumfang“, nie still angewendet.
    // Feature 200 (MVP-1675): Prüfpaket B2B-Neukunde der Aufnahmeakte (Katalog database/data/intake_packages.php) —
    // übernommen, aber aus; einschalten im Einstellungsdialog der Aufnahmen. Ergänzt nur.
    'intake_packages' => [['code' => 'b2b_new_customer', 'enabled' => false]],
    'modules_recommended' => [
        'module.planung',
        'module.spesen',
        'module.vertrieb',
        'module.documents',
        'module.forms',
        'module.knowledge',
        'module.auswertungen_team',
        'module.liegenschaften',
        'module.standorterfassung',
        'module.fuhrpark',
    ],
    'classifications' => [
        'entry_type' => [
            ['code' => 'unterhaltsreinigung', 'label' => 'Unterhaltsreinigung'],
            ['code' => 'grundreinigung', 'label' => 'Grundreinigung'],
            ['code' => 'glasreinigung', 'label' => 'Glasreinigung'],
            ['code' => 'sonderreinigung', 'label' => 'Sonderreinigung'],
            ['code' => 'qualitaetskontrolle', 'label' => 'Qualitätskontrolle'],
            ['code' => 'reklamation', 'label' => 'Reklamation'],
            ['code' => 'begehung', 'label' => 'Begehung'],
        ],
        'activity' => [
            ['code' => 'reinigen', 'label' => 'Reinigen'],
            ['code' => 'desinfizieren', 'label' => 'Desinfizieren'],
            ['code' => 'saugen', 'label' => 'Saugen'],
            ['code' => 'wischen', 'label' => 'Wischen'],
            ['code' => 'polieren', 'label' => 'Polieren'],
            ['code' => 'auffuellen', 'label' => 'Auffüllen'],
            ['code' => 'entsorgen', 'label' => 'Entsorgen'],
            ['code' => 'kontrollieren', 'label' => 'Kontrollieren'],
            ['code' => 'dokumentieren', 'label' => 'Dokumentieren'],
        ],
        'defect_type' => [
            ['code' => 'nichtGereinigt', 'label' => 'Nicht gereinigt'],
            ['code' => 'materialFehlt', 'label' => 'Material fehlt'],
            ['code' => 'zugangFehlt', 'label' => 'Zugang fehlt'],
            ['code' => 'qualitaetsmangel', 'label' => 'Qualitätsmangel'],
            ['code' => 'schaden', 'label' => 'Schaden'],
            ['code' => 'hygienemangel', 'label' => 'Hygienemangel'],
            ['code' => 'kundenbeschwerde', 'label' => 'Kundenbeschwerde'],
        ],
        'root_cause' => [
            ['code' => 'personalEngpass', 'label' => 'Personalengpass'],
            ['code' => 'zugang', 'label' => 'Zugang'],
            ['code' => 'material', 'label' => 'Material'],
            ['code' => 'fremdverschmutzung', 'label' => 'Fremdverschmutzung'],
            ['code' => 'planungsfehler', 'label' => 'Planungsfehler'],
            ['code' => 'nacharbeitNoetig', 'label' => 'Nacharbeit nötig'],
        ],
        'result' => [
            ['code' => 'erledigt', 'label' => 'Erledigt'],
            ['code' => 'teilErledigt', 'label' => 'Teilweise erledigt'],
            ['code' => 'nacharbeit', 'label' => 'Nacharbeit'],
            ['code' => 'nichtMoeglich', 'label' => 'Nicht möglich'],
            ['code' => 'kundeInformiert', 'label' => 'Kunde informiert'],
            ['code' => 'eskaliert', 'label' => 'Eskaliert'],
        ],
        'product_group' => [
            ['code' => 'buero', 'label' => 'Büro'],
            ['code' => 'sanitaer', 'label' => 'Sanitär'],
            ['code' => 'treppenhaus', 'label' => 'Treppenhaus'],
            ['code' => 'glas', 'label' => 'Glas'],
            ['code' => 'boden', 'label' => 'Boden'],
            ['code' => 'kueche', 'label' => 'Küche'],
            ['code' => 'industrie', 'label' => 'Industrie'],
            ['code' => 'medizinisch', 'label' => 'Medizinisch'],
            ['code' => 'aussenbereich', 'label' => 'Außenbereich'],
        ],
    ],
    // Feature 199 (MVP-1674): Eintragsart zum Code `qualitaetskontrolle` (nur, wenn sie fehlt) und
    // Leistungsvorlage Qualitätskontrolle je Monat für den Leistungsplan.
    'entry_type_rules' => [
        ['slug' => 'qualitaetskontrolle', 'label' => 'Qualitätskontrolle', 'icon' => 'fact_check'],
    ],
    'service_catalog' => [
        ['entry_type' => 'qualitaetskontrolle', 'period_kind' => 'month', 'mandatory' => true, 'label' => 'Qualitätskontrolle',
            'label_i18n' => ['en' => 'Quality control', 'es' => 'Control de calidad', 'fr' => 'Contrôle qualité', 'it' => 'Controllo qualità']],
    ],
    'classification_requirements' => [
        [
            'entry_type_code' => 'unterhaltsreinigung',
            'required_domain' => 'product_group',
            'enforce_phase' => ClassificationRequirementPhase::OnCreate->value,
            'severity' => ClassificationRequirementSeverity::Hard->value,
            'min_count' => 1,
        ],
        [
            'entry_type_code' => 'unterhaltsreinigung',
            'required_domain' => 'result',
            'enforce_phase' => ClassificationRequirementPhase::BeforeComplete->value,
            'severity' => ClassificationRequirementSeverity::Hard->value,
            'min_count' => 1,
        ],
        [
            'entry_type_code' => 'qualitaetskontrolle',
            'required_domain' => 'product_group',
            'enforce_phase' => ClassificationRequirementPhase::OnCreate->value,
            'severity' => ClassificationRequirementSeverity::Hard->value,
            'min_count' => 1,
        ],
        [
            'entry_type_code' => 'qualitaetskontrolle',
            'required_domain' => 'result',
            'enforce_phase' => ClassificationRequirementPhase::BeforeComplete->value,
            'severity' => ClassificationRequirementSeverity::Hard->value,
            'min_count' => 1,
        ],
        [
            'entry_type_code' => 'reklamation',
            'required_domain' => 'defect_type',
            'enforce_phase' => ClassificationRequirementPhase::OnCreate->value,
            'severity' => ClassificationRequirementSeverity::Hard->value,
            'min_count' => 1,
        ],
        [
            'entry_type_code' => 'reklamation',
            'required_domain' => 'root_cause',
            'enforce_phase' => ClassificationRequirementPhase::BeforeComplete->value,
            'severity' => ClassificationRequirementSeverity::Hard->value,
            'min_count' => 1,
        ],
        [
            'entry_type_code' => 'sonderreinigung',
            'required_domain' => 'activity',
            'enforce_phase' => ClassificationRequirementPhase::OnCreate->value,
            'severity' => ClassificationRequirementSeverity::Hard->value,
            'min_count' => 1,
        ],
        [
            'entry_type_code' => 'sonderreinigung',
            'required_domain' => 'result',
            'enforce_phase' => ClassificationRequirementPhase::BeforeComplete->value,
            'severity' => ClassificationRequirementSeverity::Hard->value,
            'min_count' => 1,
        ],
    ],
    'procedure_templates' => [
        [
            'code' => 'GR_QS_KONTROLLE',
            'name' => 'Qualitätskontrolle Reinigung',
            'name_i18n' => ['en' => 'Cleaning quality control', 'es' => 'Control de calidad de limpieza', 'fr' => 'Contrôle qualité du nettoyage', 'it' => 'Controllo qualità della pulizia'],
            'domain' => 'gebaeudereinigung',
            'risk_level' => 'normal',
            'description' => 'Objektbegehung mit Bewertung und Foto-/Abnahmenachweis.',
            'steps' => [
                ['code' => 'bereichWaehlen', 'step_type' => 'choice', 'label' => 'Bereich/Raumgruppe wählen'],
                ['code' => 'bewertung', 'step_type' => 'choice', 'label' => 'Reinigungsqualität bewerten'],
                ['code' => 'maengelFoto', 'step_type' => 'photo', 'label' => 'Mängel fotografieren', 'required' => false, 'blocking' => false, 'requires_proof_type' => 'photo'],
                ['code' => 'nacharbeit', 'step_type' => 'confirm', 'label' => 'Nacharbeit veranlassen (falls nötig)', 'required' => false, 'blocking' => false],
                ['code' => 'abnahme', 'step_type' => 'signature', 'label' => 'Abnahme dokumentieren', 'required' => false, 'blocking' => false, 'requires_proof_type' => 'signature'],
            ],
        ],
        [
            'code' => 'GR_SONDERREINIGUNG',
            'name' => 'Sonder-/Hygienereinigung',
            'name_i18n' => ['en' => 'Special / hygiene cleaning', 'es' => 'Limpieza especial / higiénica', 'fr' => 'Nettoyage spécial / d\'hygiène', 'it' => 'Pulizia speciale / igienica'],
            'domain' => 'gebaeudereinigung',
            'risk_level' => 'normal',
            'description' => 'Sonderreinigung mit PSA-/Hygienehinweis und Materialnachweis.',
            'steps' => [
                ['code' => 'gefaehrdung', 'step_type' => 'confirm', 'label' => 'Gefährdung/Hygienehinweis beachten'],
                ['code' => 'psa', 'step_type' => 'confirm', 'label' => 'PSA bereitstellen/anlegen'],
                ['code' => 'material', 'step_type' => 'material', 'label' => 'Reinigungs-/Desinfektionsmittel erfassen', 'required' => false, 'blocking' => false],
                ['code' => 'durchfuehrung', 'step_type' => 'confirm', 'label' => 'Reinigung durchführen'],
                ['code' => 'nachweis', 'step_type' => 'photo', 'label' => 'Foto-/Reinigungsnachweis', 'required' => false, 'blocking' => false, 'requires_proof_type' => 'photo'],
            ],
        ],
        [
            'code' => 'GR_UNTERHALT',
            'name' => 'Unterhaltsreinigung nach Leistungsverzeichnis',
            'name_i18n' => ['en' => 'Maintenance cleaning per service specification', 'es' => 'Limpieza de mantenimiento según pliego', 'fr' => 'Nettoyage d\'entretien selon cahier des charges', 'it' => 'Pulizia ordinaria secondo capitolato'],
            'domain' => 'gebaeudereinigung',
            'risk_level' => 'normal',
            'description' => 'Regelmäßige Reinigung nach Objekt-/Revierplan mit Leistungsnachweis.',
            'steps' => [
                ['code' => 'revier', 'step_type' => 'text', 'label' => 'Objekt/Revier und Leistungsverzeichnis-Position erfassen'],
                ['code' => 'zutritt', 'step_type' => 'confirm', 'label' => 'Zutritt übernommen, Alarmanlage entschärft'],
                ['code' => 'durchfuehrung', 'step_type' => 'confirm', 'label' => 'Reinigung nach Leistungsverzeichnis durchführen'],
                ['code' => 'besonderheiten', 'step_type' => 'text', 'label' => 'Besonderheiten oder Schäden vermerken', 'required' => false, 'blocking' => false],
                ['code' => 'nachweis', 'step_type' => 'photo', 'label' => 'Leistungsnachweis (Foto)', 'required' => false, 'blocking' => false, 'requires_proof_type' => 'photo'],
                ['code' => 'verschluss', 'step_type' => 'confirm', 'label' => 'Objekt verschlossen, Alarmanlage scharf geschaltet'],
            ],
        ],
        [
            'code' => 'GR_GRUNDREINIGUNG',
            'name' => 'Grundreinigung Bodenbelag',
            'name_i18n' => ['en' => 'Deep cleaning of flooring', 'es' => 'Limpieza a fondo del suelo', 'fr' => 'Nettoyage en profondeur des sols', 'it' => 'Pulizia a fondo del pavimento'],
            'domain' => 'gebaeudereinigung',
            'risk_level' => 'normal',
            'description' => 'Intensivreinigung mit Materialnachweis, Trocknungszeit und Abnahme.',
            'steps' => [
                ['code' => 'belag', 'step_type' => 'choice', 'label' => 'Bodenbelag und Verfahren wählen'],
                ['code' => 'absperren', 'step_type' => 'confirm', 'label' => 'Bereich absperren und Rutschgefahr kennzeichnen'],
                ['code' => 'material', 'step_type' => 'material', 'label' => 'Reinigungs- und Pflegemittel erfassen', 'required' => false, 'blocking' => false],
                ['code' => 'durchfuehrung', 'step_type' => 'confirm', 'label' => 'Grundreinigung durchführen'],
                ['code' => 'trocknung', 'step_type' => 'confirm', 'label' => 'Trocknungszeit abwarten, Bereich erst danach freigeben'],
                ['code' => 'abnahme', 'step_type' => 'signature', 'label' => 'Abnahme durch den Auftraggeber', 'required' => false, 'blocking' => false, 'requires_proof_type' => 'signature'],
            ],
        ],
        [
            'code' => 'GR_GLAS',
            'name' => 'Glas- und Rahmenreinigung',
            'name_i18n' => ['en' => 'Glass and frame cleaning', 'es' => 'Limpieza de cristales y marcos', 'fr' => 'Nettoyage des vitres et cadres', 'it' => 'Pulizia vetri e telai'],
            'domain' => 'gebaeudereinigung',
            'risk_level' => 'high',
            'description' => 'Glasreinigung mit Witterungsprüfung und Absturzsicherung.',
            'steps' => [
                ['code' => 'witterung', 'step_type' => 'confirm', 'label' => 'Witterung geprüft (kein Frost, kein Starkwind)'],
                ['code' => 'arbeitsmittel', 'step_type' => 'choice', 'label' => 'Arbeitsmittel wählen (Leiter, Teleskopstange, Hubarbeitsbühne)'],
                ['code' => 'absturz', 'step_type' => 'confirm', 'label' => 'Absturzsicherung geprüft und angelegt'],
                ['code' => 'durchfuehrung', 'step_type' => 'confirm', 'label' => 'Glas und Rahmen reinigen'],
                ['code' => 'nachweis', 'step_type' => 'photo', 'label' => 'Ergebnis dokumentieren', 'required' => false, 'blocking' => false, 'requires_proof_type' => 'photo'],
            ],
        ],
        [
            'code' => 'GR_REKLAMATION',
            'name' => 'Reklamationsbearbeitung',
            'name_i18n' => ['en' => 'Complaint handling', 'es' => 'Gestión de reclamaciones', 'fr' => 'Traitement des réclamations', 'it' => 'Gestione dei reclami'],
            'domain' => 'gebaeudereinigung',
            'risk_level' => 'normal',
            'description' => 'Beanstandung aufnehmen, nacharbeiten und mit dem Auftraggeber abschließen.',
            'steps' => [
                ['code' => 'aufnahme', 'step_type' => 'text', 'label' => 'Beanstandung des Auftraggebers erfassen'],
                ['code' => 'vorher', 'step_type' => 'photo', 'label' => 'Zustand vor der Nacharbeit dokumentieren', 'required' => false, 'blocking' => false, 'requires_proof_type' => 'photo'],
                ['code' => 'ursache', 'step_type' => 'choice', 'label' => 'Ursache einordnen'],
                ['code' => 'nacharbeit', 'step_type' => 'confirm', 'label' => 'Nacharbeit durchführen'],
                ['code' => 'nachher', 'step_type' => 'photo', 'label' => 'Zustand nach der Nacharbeit dokumentieren', 'required' => false, 'blocking' => false, 'requires_proof_type' => 'photo'],
                ['code' => 'abnahme', 'step_type' => 'signature', 'label' => 'Abnahme der Nacharbeit', 'required' => false, 'blocking' => false, 'requires_proof_type' => 'signature'],
            ],
        ],
    ],
    'room_requirement_templates_seed' => [
        ['code' => 'gr_hygiene', 'kind' => 'hygieneLevel', 'label' => 'Hygienestufe', 'level' => 'standard', 'note' => 'Geforderte Hygienestufe für den Bereich.'],
        ['code' => 'gr_sonderreinigung', 'kind' => 'specialCleaning', 'label' => 'Sonderreinigung erforderlich', 'note' => 'Bereich benötigt Sonder-/Tiefenreinigung.'],
        ['code' => 'gr_zutritt', 'kind' => 'accessRestriction', 'label' => 'Zugangsbeschränkter Bereich', 'note' => 'Schlüssel/Begleitung nötig.'],
        ['code' => 'gr_fotopflicht', 'kind' => 'other', 'label' => 'Foto-/Abnahmepflicht', 'note' => 'Reinigung mit Foto- oder Abnahmenachweis dokumentieren.'],
    ],
    // 'protocol_templates': Codes aus database/data/protocol_templates.php (MVP-902).
    // 'asset_categories': Codes aus database/data/asset_categories.php (MVP-1508).
    'protocol_templates' => [
        ['code' => 'GR_REINIGUNGSNACHWEIS'],
        ['code' => 'GR_OBJEKTPLAN'],
        ['code' => 'GR_QS_PROTOKOLL'],
        ['code' => 'GR_REKLAMATIONSBERICHT'],
        ['code' => 'GR_MATERIALVERBRAUCH'],
        ['code' => 'GR_ABNAHME'],
    ],
    'asset_categories' => [
        'reinigungswagen',
        'einscheibenmaschine',
        'nasssauger',
        'glasreinigungsset',
        'leiter',
        'dosieranlage',
        'psaReinigung',
    ],
    // Gefährdungskatalog (Feature 132, MVP-1002): Vorlagen für die Gefährdungsbeurteilung, Schwere und Wahrscheinlichkeit 1–5.
    'hazard_catalog' => [
        ['code' => 'gebaeudereinigung/reinigungsmittel', 'category' => 'Gefahrstoffe', 'hazard' => 'Haut- und Augenkontakt mit Reinigungsmitteln', 'measure' => 'Dosiersysteme, Schutzhandschuhe und Schutzbrille, Hautschutzplan', 'severity' => 3, 'likelihood' => 4],
        ['code' => 'gebaeudereinigung/ausrutschen', 'category' => 'Stolpern und Ausrutschen', 'hazard' => 'Ausrutschen auf nassen Böden', 'measure' => 'Warnschilder, rutschhemmende Schuhe, abschnittsweise wischen', 'severity' => 3, 'likelihood' => 4],
        ['code' => 'gebaeudereinigung/feuchtarbeit', 'category' => 'Hautbelastung', 'hazard' => 'Feuchtarbeit über zwei Stunden täglich', 'measure' => 'Handschuhe mit Baumwollunterzieher, Hautpflege, arbeitsmedizinische Vorsorge', 'severity' => 2, 'likelihood' => 4],
        ['code' => 'gebaeudereinigung/glas', 'category' => 'Absturz', 'hazard' => 'Absturz bei der Glas- und Fassadenreinigung', 'measure' => 'Teleskopstangen, Hubarbeitsbühne, Anschlagpunkte', 'severity' => 5, 'likelihood' => 2],
        ['code' => 'gebaeudereinigung/alleinarbeit', 'category' => 'Organisation', 'hazard' => 'Alleinarbeit außerhalb der Betriebszeiten', 'measure' => 'Meldekette, Personen-Notsignal-Gerät bei gefährlichen Arbeiten', 'severity' => 3, 'likelihood' => 2],
    ],
    'tags_seed' => [
        '#unterhalt',
        '#sonderreinigung',
        '#glas',
        '#sanitaer',
        '#nacharbeit',
        '#reklamation',
        '#hygiene',
    ],
    'cleaning_profiles_seed' => [
        [
            'code' => 'standard',
            'label' => 'Standard-Unterhaltsreinigung',
            'interval_days' => 7,
            'requirements' => [
                'glass' => false,
                'disinfection' => false,
                'hygiene_protocol' => false,
                'ppe' => false,
                'footwear_change' => false,
                'gowning' => false,
            ],
        ],
        [
            'code' => 'glass_only',
            'label' => 'Glasreinigung',
            'interval_days' => 90,
            'requirements' => [
                'glass' => true,
                'disinfection' => false,
                'hygiene_protocol' => false,
                'ppe' => true,
                'footwear_change' => false,
                'gowning' => false,
            ],
        ],
        [
            'code' => 'disinfection',
            'label' => 'Desinfektionsreinigung',
            'interval_days' => 1,
            'requirements' => [
                'glass' => false,
                'disinfection' => true,
                'hygiene_protocol' => true,
                'ppe' => true,
                'footwear_change' => false,
                'gowning' => false,
            ],
        ],
        [
            'code' => 'cleanroom',
            'label' => 'Reinraumreinigung',
            'interval_days' => 1,
            'requirements' => [
                'glass' => false,
                'disinfection' => true,
                'hygiene_protocol' => true,
                'ppe' => true,
                'footwear_change' => true,
                'gowning' => true,
            ],
        ],
    ],
    // Vertragsvorlagen (MVP-893): Laufzeit, Kündigung, Pflichten relativ zum Beginn.
    'contract_templates' => [
        [
            'name' => 'Unterhaltsreinigung',
            'kind' => 'service',
            'title' => 'Vertrag Unterhaltsreinigung',
            'term_kind' => 'fixed',
            'min_term_months' => 12,
            'auto_renew' => true,
            'renew_period_months' => 12,
            'notice_period_days' => 90,
            'value_period' => 'monthly',
            'obligations' => [
                ['kind' => 'review', 'title' => 'Qualitätskontrolle mit dem Kunden', 'offset_months' => 3, 'recurring' => true, 'recurrence_months' => 3],
            ],
        ],
    ],
    // Vorschläge für Belegtexte (MVP-2013): wählbar, nicht vorbelegt.
    'text_blocks' => [...require __DIR__ . '/../text-blocks/allgemein.php', ...require __DIR__ . '/../text-blocks/dienstleistung.php'],
];
