<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : party_notice.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

// Hinweise an Kunde und Lieferant (Feature 213, MVP-2054).
return [
    'title' => 'Hinweise',
    'aria' => 'Hinweise zu :party',
    'action' => [
        'create' => 'Hinweis hinzufügen',
        'edit' => 'Hinweis bearbeiten',
        'delete' => 'Löschen',
        'acknowledge' => 'Verstanden',
        'expired' => 'Abgelaufen (:count)',
    ],
    'confirm' => [
        'delete' => 'Hinweis wirklich löschen? Die Bestätigungen gehen mit.',
    ],
    'field' => [
        'level' => 'Stufe',
        'level_hint' => '„Stopp“ verlangt von jeder Person einmal am Tag „Verstanden“; gesperrt wird nichts.',
        'body' => 'Hinweis',
        'body_hint' => 'Kurz und sachlich, etwa „Bitte nur schriftlich“. Erscheint auf der Partei und ihren Vorgängen, nie im Kundenportal.',
        'valid_until' => 'Gültig bis',
        'valid_until_hint' => 'Leer bedeutet unbefristet. Ab dem Folgetag erscheint der Hinweis nicht mehr.',
    ],
    'valid_until' => 'gültig bis :date',
    'version' => 'Fassung :version',
    'acknowledged_by_you' => 'Von Ihnen heute um :time bestätigt',
    'needs_acknowledgement' => 'Bitte bestätigen Sie diesen Hinweis mit „Verstanden“.',
    'acknowledgements' => [
        'title' => 'Bestätigungen',
        'empty' => 'Noch keine Bestätigung.',
        'row' => ':name · :at · Fassung :version',
    ],
    'flash' => [
        'created' => 'Hinweis angelegt.',
        'updated' => 'Hinweis gespeichert.',
        'deleted' => 'Hinweis gelöscht.',
        'acknowledged' => 'Hinweis bestätigt.',
    ],
    'briefing' => [
        'title' => 'Zu beachten: :party',
        'eyebrow' => 'Hinweise und Neues',
        'notices' => 'Hinweise',
    ],
    'expired' => [
        'title' => 'Abgelaufene Hinweise',
        'hint' => 'Abgelaufene Hinweise erscheinen nirgends mehr. Verlängern Sie den Ablauf oder löschen Sie den Hinweis.',
        'empty' => 'Keine abgelaufenen Hinweise.',
    ],
    'demo' => [
        'stop' => 'Keine Arbeiten vor Ausgleich der offenen Rechnung (Demo).',
        'warning' => 'Bitte nur schriftlich kontaktieren (Demo).',
    ],
    // Auskunft nach Art. 15 DSGVO (Phase 206).
    'privacy' => [
        'title' => 'Hinweise und Besuche',
        'family' => [
            'notices' => 'Hinweise',
            'acknowledgements' => 'Bestätigte Hinweise',
            'visits' => 'Zuletzt geöffnete Kunden, Lieferanten und Aufträge',
        ],
        'column' => [
            'level' => 'Stufe',
            'body' => 'Hinweis',
            'valid_until' => 'Gültig bis',
            'version' => 'Fassung',
            'created_at' => 'Angelegt am',
            'updated_at' => 'Geändert am',
            'acknowledged_at' => 'Bestätigt am',
            'party' => 'Kunde oder Lieferant',
            'subject' => 'Datensatz',
            'visited_at' => 'Zuletzt geöffnet am',
            'previous_visited_at' => 'Davor geöffnet am',
        ],
    ],
];
