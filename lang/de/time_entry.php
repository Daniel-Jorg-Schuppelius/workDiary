<?php
/*
 * Created on   : Wed May 20 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : time_entry.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'activity_type' => [
        'project' => 'Projekt',
        'admin' => 'Verwaltung',
        'training' => 'Schulung',
        'meeting' => 'Besprechung',
        'internal' => 'Intern',
        'travel' => 'Reise',
        'break' => 'Pause',
        'absence' => 'Abwesenheit',
        'standby' => 'Bereitschaft',
        'other' => 'Sonstiges',
    ],
    // Projektvorschläge für offene Zeitblöcke (MVP-923).
    'suggestion' => [
        'source' => [
            'order' => 'Vorschlag: Auftrag „:title“',
            'day' => 'Vorschlag: heute „:title“',
            'recent' => 'Vorschlag: zuletzt gebucht',
        ],
        'book_all' => ':count Vorschlag buchen|Alle :count Vorschläge buchen',
        'booked' => ':count Zeitblock gebucht.|:count Zeitblöcke gebucht.',
    ],
];
