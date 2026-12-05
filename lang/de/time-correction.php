<?php
/*
 * Created on   : Tue Nov 10 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : time-correction.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    // Auftrag einer Zeitbuchung im Korrekturantrag (MVP-1552).
    'order' => [
        'none' => '— ohne Auftrag —',
        'current' => 'aktuell',
    ],
    // Feldnamen der Ansicht, wo der allgemeine Feldname etwas anderes sagt.
    'field' => [
        'activity_type' => 'Tätigkeitstyp',
        'diary_entry_id' => 'Auftrag',
        'source' => 'Herkunft',
    ],
    // Änderungen des Antrags als Formularfelder (MVP-1973).
    'items' => [
        'title' => 'Änderungen',
        'count' => 'Änderungen (:n)',
        'add' => 'Änderung hinzufügen',
        'remove' => 'Änderung entfernen',
        'intro' => 'Wählen Sie, was zu korrigieren ist. Beim Ändern stehen die aktuellen Werte schon in den Feldern; gespeichert wird nur, was Sie ändern.',
        'kind' => 'Art des Eintrags',
        'no_targets' => 'An diesem Tag gibt es keinen Eintrag.',
        'end_date' => 'Ende am',
        'duration' => 'Dauer in Minuten (ohne Uhrzeiten)',
        'no_project' => '— ohne Projekt —',
        'billable_default' => 'Vorgabe des Projekts',
        'zone_note' => 'Uhrzeiten in der Ortszeit von :name (:zone).',
    ],
    'locked_days' => 'Gesperrter Monat: :days. Anwenden lässt sich der Antrag erst, wenn der Monat wieder geöffnet ist.',
    'error' => [
        'no_items' => 'Ein Korrekturantrag braucht mindestens eine Änderung.',
        'no_change' => 'Sie haben nichts geändert.',
        'target_required' => 'Bitte wählen Sie den Eintrag.',
        'target_missing' => 'Diesen Eintrag gibt es für die gewählte Person nicht.',
        'times_or_duration' => 'Geben Sie Beginn und Ende oder eine Dauer an.',
        'no_such_time' => 'Diese Uhrzeit gibt es an dem Tag nicht (Zeitumstellung).',
        'not_available' => 'Diese Auswahl ist bei „:field“ nicht möglich.',
        'foreign_owner' => 'Korrekturen gelten nur für die betroffene Person.',
        'foreign_reference' => '„:field“ verweist auf einen unbekannten Datensatz.',
        'field_not_allowed' => 'Das Feld „:field“ lässt sich per Korrektur nicht ändern.',
        'field_missing' => 'Das Feld „:field“ fehlt.',
        'invalid_action' => 'Ungültige Aktion „:action“.',
    ],
    // Eigene Stempelung korrigieren, auch offline (MVP-1595).
    'attendance' => [
        'title' => 'Stempelung korrigieren',
        'action' => 'Stempelung korrigieren',
        'submit' => 'Korrektur senden',
        'intro' => 'Die Korrektur läuft als Antrag durch die Freigabe; erlaubt Ihre Organisation die Selbstkorrektur, gilt sie sofort. Ohne Verbindung wird sie auf dem Gerät gespeichert und beim nächsten Kontakt übertragen.',
        'span' => 'Beginn und Ende',
        'reason' => 'Begründung',
        'reason_placeholder' => 'Mindestens :min Zeichen, z. B. „vergessen auszustempeln“',
        'changed' => 'Die Stempelung wurde inzwischen geändert — bitte öffnen Sie den Dialog erneut.',
        'applied' => 'Stempelung korrigiert.',
        'submitted' => 'Korrektur zur Freigabe eingereicht.',
    ],
];
