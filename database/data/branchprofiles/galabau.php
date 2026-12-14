<?php
/*
 * Created on   : Tue May 26 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : galabau.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

use App\Enums\Classification\{ClassificationRequirementPhase, ClassificationRequirementSeverity};

return [
    'code' => 'galabau',
    'label' => 'Garten- und Landschaftsbau',
    'description' => 'Garten- und Landschaftsbau: Pflegegänge, Neuanlagen, Pflanzung, Pflaster, Baumpflege und Winterdienst mit Prüfplänen für Bäume und Spielplätze.',
    // v3: Asset-Kategorien werden als Kategorien der Organisation installiert (MVP-1508).
    // v4: Leistungsort-Vorgabe „Grundstück“ (§ 3a Abs. 3 Nr. 1 UStG, MVP-1688); eigene Einstellungen bleiben.
    // v5: Textbausteine als Vorschläge (Feature 186).
    'version' => 5,
    // MVP-1053: Arbeitskosten nach § 35a EStG bei Privatkunden ausweisen; eigene Einstellungen bleiben.
    'settings' => ['invoicing.labour_cost_disclosure' => 'private_customers', 'invoicing.place_of_supply_kind' => 'property'],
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
        'module.fuhrpark',
        'module.bau',
        'module.standorterfassung',
        'module.lager',
    ],
    'classifications' => [
        'entry_type' => [
            ['code' => 'pflegegang', 'label' => 'Pflegegang'],
            ['code' => 'neuanlage', 'label' => 'Neuanlage'],
            ['code' => 'pflanzung', 'label' => 'Pflanzung'],
            ['code' => 'erdarbeit', 'label' => 'Erdarbeit'],
            ['code' => 'pflaster', 'label' => 'Pflasterarbeit'],
            ['code' => 'baumpflege', 'label' => 'Baumpflege'],
            ['code' => 'bewaesserung', 'label' => 'Bewässerung'],
            ['code' => 'winterdienst', 'label' => 'Winterdienst'],
            ['code' => 'abnahme', 'label' => 'Abnahme'],
        ],
        'activity' => [
            ['code' => 'maehen', 'label' => 'Mähen'],
            ['code' => 'schneiden', 'label' => 'Schneiden'],
            ['code' => 'pflanzen', 'label' => 'Pflanzen'],
            ['code' => 'giessen', 'label' => 'Gießen'],
            ['code' => 'duengen', 'label' => 'Düngen'],
            ['code' => 'roden', 'label' => 'Roden'],
            ['code' => 'baggern', 'label' => 'Baggern'],
            ['code' => 'pflastern', 'label' => 'Pflastern'],
            ['code' => 'reinigen', 'label' => 'Reinigen'],
            ['code' => 'dokumentieren', 'label' => 'Dokumentieren'],
        ],
        'defect_type' => [
            ['code' => 'ausfallPflanze', 'label' => 'Pflanzenausfall'],
            ['code' => 'trockenheit', 'label' => 'Trockenheit'],
            ['code' => 'schaedling', 'label' => 'Schädlingsbefall'],
            ['code' => 'setzung', 'label' => 'Setzung'],
            ['code' => 'frostschaden', 'label' => 'Frostschaden'],
            ['code' => 'geraeteschaden', 'label' => 'Geräteschaden'],
            ['code' => 'zugangFehlt', 'label' => 'Zugang fehlt'],
        ],
        'root_cause' => [
            ['code' => 'wetter', 'label' => 'Wetter'],
            ['code' => 'pflegefehler', 'label' => 'Pflegefehler'],
            ['code' => 'material', 'label' => 'Material'],
            ['code' => 'standort', 'label' => 'Standort'],
            ['code' => 'fremdeinwirkung', 'label' => 'Fremdeinwirkung'],
            ['code' => 'kundenaenderung', 'label' => 'Kundenänderung'],
            ['code' => 'lieferverzug', 'label' => 'Lieferverzug'],
        ],
        'result' => [
            ['code' => 'erledigt', 'label' => 'Erledigt'],
            ['code' => 'teilErledigt', 'label' => 'Teilweise erledigt'],
            ['code' => 'nacharbeit', 'label' => 'Nacharbeit'],
            ['code' => 'saisonbedingtOffen', 'label' => 'Saisonbedingt offen'],
            ['code' => 'kundeInformiert', 'label' => 'Kunde informiert'],
            ['code' => 'abgenommen', 'label' => 'Abgenommen'],
        ],
        'product_group' => [
            ['code' => 'rasen', 'label' => 'Rasen'],
            ['code' => 'hecke', 'label' => 'Hecke'],
            ['code' => 'baum', 'label' => 'Baum'],
            ['code' => 'beet', 'label' => 'Beet'],
            ['code' => 'pflaster', 'label' => 'Pflaster'],
            ['code' => 'zaun', 'label' => 'Zaun'],
            ['code' => 'bewaesserung', 'label' => 'Bewässerung'],
            ['code' => 'teich', 'label' => 'Teich'],
            ['code' => 'aussenanlage', 'label' => 'Außenanlage'],
            ['code' => 'winterdienst', 'label' => 'Winterdienst'],
        ],
        // Gewerke / Nachunternehmer-Kategorien (Auswahl je Eintrag; konkreter
        // Betrieb liegt im Lieferanten-/Nachunternehmer-Stamm).
        'trade' => [
            ['code' => 'erdbau', 'label' => 'Erdbau'],
            ['code' => 'pflasterbau', 'label' => 'Pflasterbau'],
            ['code' => 'pflanzung', 'label' => 'Pflanzung / Begrünung'],
            ['code' => 'baumpflege', 'label' => 'Baumpflege'],
            ['code' => 'bewaesserung', 'label' => 'Bewässerung'],
            ['code' => 'zaunbau', 'label' => 'Zaunbau'],
            ['code' => 'teichbau', 'label' => 'Teich- / Wasserbau'],
            ['code' => 'holzbau', 'label' => 'Holzbau'],
        ],
        // Genehmigungsarten (Auswahl/Filter je Eintrag). Status, Frist und
        // Nachweis werden im Genehmigungs-Register (Permit) geführt.
        'permit_type' => [
            ['code' => 'baumfaellung', 'label' => 'Baumfällgenehmigung'],
            ['code' => 'wasserrecht', 'label' => 'Wasserrechtliche Erlaubnis'],
            ['code' => 'sondernutzung', 'label' => 'Sondernutzung öffentl. Raum'],
            ['code' => 'naturschutz', 'label' => 'Naturschutzrechtliche Genehmigung'],
            ['code' => 'entsorgungsnachweis', 'label' => 'Entsorgungsnachweis'],
        ],
    ],
    'classification_requirements' => [
        [
            'entry_type_code' => 'baumpflege',
            'required_domain' => 'permit_type',
            'enforce_phase' => ClassificationRequirementPhase::OnCreate->value,
            'severity' => ClassificationRequirementSeverity::Soft->value,
            'allow_multi' => true,
            'min_count' => 1,
        ],
        [
            'entry_type_code' => 'pflegegang',
            'required_domain' => 'product_group',
            'enforce_phase' => ClassificationRequirementPhase::OnCreate->value,
            'severity' => ClassificationRequirementSeverity::Hard->value,
            'min_count' => 1,
        ],
        [
            'entry_type_code' => 'pflegegang',
            'required_domain' => 'result',
            'enforce_phase' => ClassificationRequirementPhase::BeforeComplete->value,
            'severity' => ClassificationRequirementSeverity::Hard->value,
            'min_count' => 1,
        ],
        [
            'entry_type_code' => 'pflanzung',
            'required_domain' => 'product_group',
            'enforce_phase' => ClassificationRequirementPhase::OnCreate->value,
            'severity' => ClassificationRequirementSeverity::Hard->value,
            'min_count' => 1,
        ],
        [
            'entry_type_code' => 'baumpflege',
            'required_domain' => 'activity',
            'enforce_phase' => ClassificationRequirementPhase::OnCreate->value,
            'severity' => ClassificationRequirementSeverity::Hard->value,
            'min_count' => 1,
        ],
        [
            'entry_type_code' => 'winterdienst',
            'required_domain' => 'product_group',
            'enforce_phase' => ClassificationRequirementPhase::OnCreate->value,
            'severity' => ClassificationRequirementSeverity::Hard->value,
            'min_count' => 1,
        ],
        [
            'entry_type_code' => 'winterdienst',
            'required_domain' => 'result',
            'enforce_phase' => ClassificationRequirementPhase::BeforeComplete->value,
            'severity' => ClassificationRequirementSeverity::Hard->value,
            'min_count' => 1,
        ],
        [
            'entry_type_code' => 'abnahme',
            'required_domain' => 'result',
            'enforce_phase' => ClassificationRequirementPhase::BeforeComplete->value,
            'severity' => ClassificationRequirementSeverity::Hard->value,
            'min_count' => 1,
        ],
    ],
    'procedure_templates' => [
        [
            'code' => 'GL_BAUMPFLEGE',
            'name' => 'Baumpflege / Verkehrssicherung',
            'name_i18n' => ['en' => 'Tree care / safety inspection', 'es' => 'Cuidado de árboles / seguridad vial', 'fr' => 'Entretien des arbres / sécurité', 'it' => 'Cura degli alberi / messa in sicurezza'],
            'domain' => 'galabau',
            'risk_level' => 'high',
            'description' => 'Baumarbeiten mit Gefährdungsbeurteilung und Absicherung.',
            'steps' => [
                ['code' => 'gefaehrdung', 'step_type' => 'confirm', 'label' => 'Gefährdungsbeurteilung durchführen'],
                ['code' => 'absicherung', 'step_type' => 'confirm', 'label' => 'Arbeitsbereich absichern', 'requires_second_person' => true],
                ['code' => 'psa', 'step_type' => 'confirm', 'label' => 'PSA gegen Absturz prüfen'],
                ['code' => 'durchfuehrung', 'step_type' => 'confirm', 'label' => 'Arbeiten durchführen'],
                ['code' => 'nachweis', 'step_type' => 'photo', 'label' => 'Foto-/Pflegenachweis', 'required' => false, 'blocking' => false, 'requires_proof_type' => 'photo'],
            ],
        ],
        [
            'code' => 'GL_ABNAHME',
            'name' => 'Abnahme Außenanlage',
            'name_i18n' => ['en' => 'Acceptance of outdoor area', 'es' => 'Recepción de exteriores', 'fr' => 'Réception des aménagements extérieurs', 'it' => 'Collaudo area esterna'],
            'domain' => 'galabau',
            'risk_level' => 'normal',
            'description' => 'Abnahme mit Restpunkten und Kundenunterschrift.',
            'steps' => [
                ['code' => 'sichtung', 'step_type' => 'confirm', 'label' => 'Leistung gemeinsam sichten'],
                ['code' => 'restpunkte', 'step_type' => 'text', 'label' => 'Restpunkte erfassen', 'required' => false, 'blocking' => false],
                ['code' => 'ergebnis', 'step_type' => 'choice', 'label' => 'Abnahmeergebnis festhalten'],
                ['code' => 'unterschrift', 'step_type' => 'signature', 'label' => 'Kundenunterschrift', 'requires_proof_type' => 'signature'],
            ],
        ],
        [
            'code' => 'GL_PFLEGEGANG',
            'name' => 'Pflegegang Außenanlage',
            'name_i18n' => ['en' => 'Outdoor maintenance round', 'es' => 'Ronda de mantenimiento exterior', 'fr' => 'Tournée d\'entretien extérieur', 'it' => 'Giro di manutenzione esterna'],
            'domain' => 'galabau',
            'risk_level' => 'normal',
            'description' => 'Turnusmäßiger Pflegegang mit Erfassung der Arbeiten und Auffälligkeiten.',
            'steps' => [
                ['code' => 'flaeche', 'step_type' => 'choice', 'label' => 'Fläche/Objekt wählen'],
                ['code' => 'arbeiten', 'step_type' => 'choice', 'label' => 'Durchgeführte Pflegearbeiten (Mähen, Schnitt, Unkraut, Bewässerung)'],
                ['code' => 'auffaelligkeiten', 'step_type' => 'text', 'label' => 'Auffälligkeiten/Schäden vermerken', 'required' => false, 'blocking' => false],
                ['code' => 'foto', 'step_type' => 'photo', 'label' => 'Zustand dokumentieren', 'required' => false, 'blocking' => false, 'requires_proof_type' => 'photo'],
                ['code' => 'abschluss', 'step_type' => 'confirm', 'label' => 'Fläche geräumt und gesäubert'],
            ],
        ],
        [
            'code' => 'GL_PFLANZUNG',
            'name' => 'Pflanzung',
            'name_i18n' => ['en' => 'Planting', 'es' => 'Plantación', 'fr' => 'Plantation', 'it' => 'Piantagione'],
            'domain' => 'galabau',
            'risk_level' => 'normal',
            'description' => 'Pflanzung mit Qualitätsprüfung des Pflanzguts, Bodenvorbereitung und Anwuchspflege.',
            'steps' => [
                ['code' => 'pflanzgut', 'step_type' => 'confirm', 'label' => 'Pflanzgut auf Qualität und Sortenechtheit prüfen'],
                ['code' => 'boden', 'step_type' => 'confirm', 'label' => 'Boden vorbereiten (Lockerung, Substrat)'],
                ['code' => 'pflanzen', 'step_type' => 'confirm', 'label' => 'Pflanzung nach Plan und Pflanzabstand'],
                ['code' => 'angiessen', 'step_type' => 'confirm', 'label' => 'Angießen und Anwuchspflege festlegen'],
                ['code' => 'material', 'step_type' => 'material', 'label' => 'Pflanzgut/Material erfassen', 'required' => false, 'blocking' => false],
                ['code' => 'foto', 'step_type' => 'photo', 'label' => 'Pflanzung dokumentieren', 'required' => false, 'blocking' => false, 'requires_proof_type' => 'photo'],
            ],
        ],
        [
            'code' => 'GL_NEUANLAGE',
            'name' => 'Neuanlage Außenbereich',
            'name_i18n' => ['en' => 'New outdoor installation', 'es' => 'Nueva instalación exterior', 'fr' => 'Nouvel aménagement extérieur', 'it' => 'Nuova sistemazione esterna'],
            'domain' => 'galabau',
            'risk_level' => 'normal',
            'description' => 'Neuanlage nach Plan mit Erdarbeiten, Vegetationsschicht, Aufmaß und Abnahme.',
            'steps' => [
                ['code' => 'planabgleich', 'step_type' => 'confirm', 'label' => 'Ausführung gegen Plan prüfen'],
                ['code' => 'erdarbeiten', 'step_type' => 'confirm', 'label' => 'Erdarbeiten/Modellierung ausführen'],
                ['code' => 'aufbau', 'step_type' => 'confirm', 'label' => 'Vegetationsschicht/Substrat einbauen'],
                ['code' => 'aufmass', 'step_type' => 'messreihe', 'label' => 'Flächen und Mengen aufmessen', 'requires_proof_type' => 'measure'],
                ['code' => 'foto', 'step_type' => 'photo', 'label' => 'Bauzustand dokumentieren', 'required' => false, 'blocking' => false, 'requires_proof_type' => 'photo'],
                ['code' => 'abnahme', 'step_type' => 'signature', 'label' => 'Zwischen-/Endabnahme', 'required' => false, 'blocking' => false, 'requires_proof_type' => 'signature'],
            ],
        ],
        [
            'code' => 'GL_PFLASTER',
            'name' => 'Pflasterarbeiten',
            'name_i18n' => ['en' => 'Paving work', 'es' => 'Trabajos de adoquinado', 'fr' => 'Travaux de pavage', 'it' => 'Lavori di pavimentazione'],
            'domain' => 'galabau',
            'risk_level' => 'normal',
            'description' => 'Pflasterung mit Unterbauprüfung, Gefälle, Verlegung, Fugen und Aufmaß.',
            'steps' => [
                ['code' => 'unterbau', 'step_type' => 'confirm', 'label' => 'Tragschicht/Unterbau prüfen (Verdichtung)'],
                ['code' => 'gefaelle', 'step_type' => 'number', 'label' => 'Gefälle in Prozent prüfen'],
                ['code' => 'verlegung', 'step_type' => 'confirm', 'label' => 'Verlegung nach Verlegemuster/Plan'],
                ['code' => 'fugen', 'step_type' => 'confirm', 'label' => 'Fugen füllen und abrütteln'],
                ['code' => 'aufmass', 'step_type' => 'messreihe', 'label' => 'Fläche aufmessen', 'requires_proof_type' => 'measure'],
                ['code' => 'foto', 'step_type' => 'photo', 'label' => 'Fläche dokumentieren', 'required' => false, 'blocking' => false, 'requires_proof_type' => 'photo'],
            ],
        ],
        [
            'code' => 'GL_WINTERDIENST',
            'name' => 'Winterdienst-Einsatz',
            'name_i18n' => ['en' => 'Winter service call-out', 'es' => 'Servicio invernal', 'fr' => 'Intervention de service hivernal', 'it' => 'Intervento del servizio invernale'],
            'domain' => 'galabau',
            'risk_level' => 'normal',
            'description' => 'Räum- und Streueinsatz mit Zeiten, Streumittel und Nachweis im Streubuch.',
            'steps' => [
                ['code' => 'einsatz', 'step_type' => 'confirm', 'label' => 'Einsatz laut Winterdienstplan/Wetterlage begonnen'],
                ['code' => 'raeumen', 'step_type' => 'confirm', 'label' => 'Flächen räumen'],
                ['code' => 'streuen', 'step_type' => 'choice', 'label' => 'Streumittel und Menge'],
                ['code' => 'zeiten', 'step_type' => 'text', 'label' => 'Beginn und Ende je Fläche festhalten'],
                ['code' => 'foto', 'step_type' => 'photo', 'label' => 'Zustand nach Einsatz dokumentieren', 'required' => false, 'blocking' => false, 'requires_proof_type' => 'photo'],
                ['code' => 'nachweis', 'step_type' => 'confirm', 'label' => 'Einsatz im Streubuch/Nachweis vermerkt'],
            ],
        ],
    ],
    'maintenance_plans_seed' => [
        ['code' => 'GB-BAUMKONTROLLE-12M', 'label' => 'Baumkontrolle (Verkehrssicherungspflicht)', 'category_code' => 'baum', 'interval_kind' => 'months', 'interval_value' => 12, 'tolerance_days' => 30],
        ['code' => 'GB-SPIELPLATZ-12M', 'label' => 'Spielplatzprüfung (DIN EN 1176, Jahreshauptinspektion)', 'category_code' => 'spielplatz', 'interval_kind' => 'months', 'interval_value' => 12, 'tolerance_days' => 30],
        ['code' => 'GB-BEWAESSERUNG-12M', 'label' => 'Bewässerungsanlage Saisonwartung', 'category_code' => 'bewaesserung', 'interval_kind' => 'months', 'interval_value' => 12, 'tolerance_days' => 14],
        ['code' => 'GB-MASCHINE-12M', 'label' => 'Maschinenwartung (Mäher/Geräte)', 'category_code' => 'maschine', 'interval_kind' => 'months', 'interval_value' => 12, 'tolerance_days' => 14],
    ],
    'room_requirement_templates_seed' => [
        ['code' => 'gl_pflegeintervall', 'kind' => 'operatorDuty', 'label' => 'Pflegeintervall Außenanlage', 'note' => 'Grünfläche/Außenbereich mit Pflegeintervall führen.'],
        ['code' => 'gl_verkehrssicherung', 'kind' => 'technicalInspection', 'label' => 'Baumkontrolle / Verkehrssicherung', 'level' => 'jährlich'],
        ['code' => 'gl_winterdienst', 'kind' => 'other', 'label' => 'Winterdienstpflicht', 'note' => 'Fläche im Winterdienstplan berücksichtigen.'],
    ],
    // 'protocol_templates': Codes aus database/data/protocol_templates.php (MVP-902).
    // 'asset_categories': Codes aus database/data/asset_categories.php (MVP-1508).
    'protocol_templates' => [
        ['code' => 'GL_PFLEGENACHWEIS'],
        ['code' => 'GL_PFLANZPROTOKOLL'],
        ['code' => 'GL_BAUTAGESBERICHT'],
        ['code' => 'GL_WINTERDIENSTNACHWEIS'],
        ['code' => 'GL_MAENGEL'],
        ['code' => 'GL_ABNAHME'],
    ],
    'asset_categories' => [
        'transporter',
        'anhaenger',
        'rasenmaeher',
        'freischneider',
        'heckenschere',
        'minibagger',
        'ruettelplatte',
        'kettensaege',
        'streuwagen',
    ],
    // Gefährdungskatalog (Feature 132, MVP-1002): Vorlagen für die Gefährdungsbeurteilung, Schwere und Wahrscheinlichkeit 1–5.
    'hazard_catalog' => [
        ['code' => 'galabau/motorsaege', 'category' => 'Mechanische Gefährdung', 'hazard' => 'Schnittverletzungen durch Motorsäge und Freischneider', 'measure' => 'Schnittschutzkleidung, Gesichts- und Gehörschutz, Fachkundenachweis', 'severity' => 5, 'likelihood' => 2],
        ['code' => 'galabau/maschinen', 'category' => 'Mechanische Gefährdung', 'hazard' => 'Überfahren oder Einklemmen durch Bagger und Radlader', 'measure' => 'Einweiser, Warnkleidung, Sichtfeld freihalten', 'severity' => 5, 'likelihood' => 2],
        ['code' => 'galabau/uv', 'category' => 'Umgebung', 'hazard' => 'UV-Strahlung bei Arbeiten im Freien', 'measure' => 'Sonnenschutz, Kopfbedeckung, Arbeitszeit anpassen', 'severity' => 3, 'likelihood' => 4],
        ['code' => 'galabau/zecken', 'category' => 'Biologische Gefährdung', 'hazard' => 'Zeckenstiche (FSME, Borreliose)', 'measure' => 'Lange Kleidung, Absuchen nach der Arbeit, Impfangebot', 'severity' => 3, 'likelihood' => 3],
        ['code' => 'galabau/laerm', 'category' => 'Lärm', 'hazard' => 'Lärm durch Laubbläser, Häcksler und Rüttelplatte', 'measure' => 'Gehörschutz, lärmarme Geräte, Einsatzzeiten begrenzen', 'severity' => 2, 'likelihood' => 4],
    ],
    'tags_seed' => [
        '#pflege',
        '#saison',
        '#pflanzung',
        '#winterdienst',
        '#wetter',
        '#abnahme',
        '#nacharbeit',
    ],
    // Vorschläge für Belegtexte (MVP-2013): wählbar, nicht vorbelegt.
    'text_blocks' => [...require __DIR__ . '/../text-blocks/allgemein.php', ...require __DIR__ . '/../text-blocks/handwerk.php'],
];
