<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : contact_areas.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

// Ansprechpartner je Bereich und Geburtstage (Feature 217, MVP-2066/2067).
return [
    'title' => 'Ansprechpartner je Bereich',
    'subtitle' => 'Bereiche für die Empfängerwahl und der Schalter für Geburtstage',
    'notice' => 'Wer bei einem Kunden für einen Bereich zuständig ist, erhält die Mails dazu. Ohne zuständige Person geht die Mail an den Hauptkontakt.',
    'empty' => 'Noch keine Bereiche',
    'empty_hint' => 'Legen Sie Bereiche wie Buchhaltung oder Rechnungen an oder spielen Sie ein Branchenprofil ein.',
    'main_contact' => 'Hauptkontakt (ohne Bereich)',
    'field' => [
        'label' => 'Bezeichnung',
        'key' => 'Schlüssel',
        'sort_order' => 'Reihenfolge',
        'is_active' => 'Aktiv',
        'areas' => 'Bereiche',
        'area' => 'Bereich',
        'birth_date' => 'Geburtsdatum',
    ],
    'help' => [
        'key' => 'Kleinbuchstaben, Ziffern und Unterstrich; nach dem Anlegen nicht mehr änderbar.',
        'birth_date' => 'Nur zur Pflege der Kundenbeziehung. Kachel und Kalender zeigen den Tag ohne Jahr.',
        'area' => 'Empfänger ist der Ansprechpartner dieses Bereichs, ohne zuständige Person der Hauptkontakt.',
    ],
    'action' => [
        'new' => 'Neuer Bereich',
        'edit' => 'Bereich bearbeiten',
        'submit' => 'Speichern',
        'activate' => 'Einschalten',
        'deactivate' => 'Abschalten',
    ],
    'flash' => [
        'saved' => 'Bereich gespeichert.',
        'activated' => 'Bereich eingeschaltet.',
        'deactivated' => 'Bereich abgeschaltet.',
        'birthdays_on' => 'Geburtstage eingeschaltet.',
        'birthdays_off' => 'Geburtstage abgeschaltet; Geburtsdaten bei :count Kunden und Lieferanten gelöscht.',
    ],
    'birthdays' => [
        'title' => 'Geburtstage',
        'on' => 'eingeschaltet',
        'off' => 'ausgeschaltet',
        'purpose' => 'Geburtsdatum an Ansprechpartnern und an Kunden als Person, dazu Kachel und Kalender. Abschalten löscht alle gespeicherten Geburtsdaten.',
        'switch_on' => 'Einschalten',
        'switch_off' => 'Abschalten',
        'confirm_off' => 'Geburtstage abschalten? Alle gespeicherten Geburtsdaten der Organisation werden gelöscht.',
        'event' => 'Geburtstag: :name (:party)',
        'event_self' => 'Geburtstag: :name',
        'day_format' => 'dd, D. MMMM',
        'widget' => [
            'title' => 'Geburtstage diese Woche',
            'description' => 'Geburtstage der Ansprechpartner und Kunden in dieser Woche, ohne Jahr.',
            'count' => 'Geburtstage',
            'empty' => 'In dieser Woche hat niemand Geburtstag.',
        ],
    ],
    'cockpit' => [
        'title' => 'Ansprechpartner je Bereich',
        'none' => 'Keine erreichbare Person',
        'fallback' => 'Hauptkontakt',
    ],
    'export' => [
        'column' => 'Ansprechpartner je Bereich',
    ],
];
