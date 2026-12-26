<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ai_instructions.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

// Anweisungsbibliothek und Kurzfassungen (Feature 025, MVP-2076).
return [
    'title' => 'Anweisungen',
    'subtitle' => 'Freigegebene Anweisungen für Antwortentwurf, Kurzfassung und Übersetzung',
    'notice' => 'Eine freigegebene Anweisung ersetzt Ton und Länge der eingebauten Anweisung. Feste Regeln zu Inhalt, Platzhaltern und Datenschutz bleiben immer. Genutzt wird nur eine freigegebene Fassung; freigeben darf nie, wer die Fassung geschrieben oder geändert hat.',
    'empty' => 'Noch keine Anweisungen — es gilt überall die eingebaute Anweisung.',
    'version_label' => ':purpose · Fassung :version',
    'version_no' => 'Fassung :version',
    'approved_by' => 'freigegeben am :date von :name',
    'written_by' => 'zuletzt geändert von :name',
    'none_approved' => 'keine — eingebaute Anweisung',
    'default' => 'Standard',
    'choose' => 'Anweisung wählen',
    'used' => 'Anweisung: :label',
    'builtin' => 'Eingebaute Anweisung',
    'field' => [
        'capability' => 'Fähigkeit',
        'purpose' => 'Zweck',
        'body' => 'Anweisung',
        'in_use' => 'In Gebrauch',
        'draft' => 'Entwurf',
        'author' => 'Verfasst von',
        'editor' => 'Zuletzt geändert von',
        'approved' => 'Freigegeben',
        'withdrawn' => 'Zurückgezogen',
    ],
    'help' => [
        'purpose' => 'Wofür die Anweisung gedacht ist, etwa „Kurz, Fristen zuerst“. Erscheint in der Auswahl und am Ergebnis.',
        'body' => 'Ton, Länge und Aufbau des Ergebnisses. Nennen Sie keine Kundennamen oder Zugangsdaten; der Text geht an den KI-Dienst.',
        'four_eyes' => 'Gespeichert wird ein Entwurf. Eine andere Person mit dem Recht „KI-Anweisungen freigeben“ gibt ihn frei; bis dahin bleibt die bisherige Fassung in Gebrauch.',
    ],
    'action' => [
        'new' => 'Neue Anweisung',
        'edit_draft' => 'Entwurf bearbeiten',
        'new_version' => 'Neue Fassung',
        'save_draft' => 'Als Entwurf speichern',
        'versions' => 'Fassungen',
        'approve' => 'Freigeben',
        'discard' => 'Entwurf verwerfen',
        'withdraw' => 'Zurückziehen',
        'make_default' => 'Als Standard verwenden',
    ],
    'confirm' => [
        'approve' => 'Diese Fassung freigeben? Sie ersetzt die bisher freigegebene Fassung sofort.',
        'discard' => 'Diesen Entwurf verwerfen?',
        'withdraw' => 'Die freigegebene Fassung zurückziehen? Danach gilt die Standardanweisung oder die eingebaute.',
    ],
    'flash' => [
        'saved' => 'Anweisung angelegt. Der Entwurf wartet auf Freigabe.',
        'draft_saved' => 'Entwurf gespeichert. Er wartet auf Freigabe.',
        'approved' => 'Fassung freigegeben.',
        'discarded' => 'Entwurf verworfen.',
        'withdrawn' => 'Anweisung zurückgezogen.',
        'default_set' => 'Anweisung ist jetzt Standard für diese Fähigkeit.',
    ],
    'error' => [
        'not_draft' => 'Nur ein Entwurf kann freigegeben oder verworfen werden.',
        'own_version' => 'Eine Fassung, die Sie geschrieben oder geändert haben, gibt eine andere Person frei.',
        'not_approved' => 'Diese Anweisung ist nicht freigegeben.',
    ],
    'summary' => [
        'title' => 'Kurzfassung',
        'hint' => 'Fasst die aktuelle Version mit der KI zusammen; die bisherige Kurzfassung wird ersetzt.',
        'create' => 'Kurzfassung erzeugen',
        'regenerate' => 'Neu erzeugen',
        'empty' => 'Noch keine Kurzfassung.',
        'meta' => 'Erzeugt am :date von :name',
        'stale' => [
            'version' => 'Seit der Kurzfassung gibt es eine neue Version des Dokuments.',
            'instruction' => 'Die Anweisung hat sich seit der Kurzfassung geändert.',
        ],
        'error' => [
            'failed' => 'Die Kurzfassung konnte nicht erstellt werden.',
        ],
        'flash' => [
            'created' => 'Kurzfassung erstellt.',
        ],
    ],
    'since_visit' => [
        'action' => 'Kurzfassung',
        'hint' => 'Fasst das Neue mit der KI zusammen; gespeichert wird nichts.',
        'busy' => 'Kurzfassung wird erstellt …',
        'error' => [
            'empty' => 'Seit dem Bezugspunkt gibt es nichts Neues zum Zusammenfassen.',
        ],
    ],
];
