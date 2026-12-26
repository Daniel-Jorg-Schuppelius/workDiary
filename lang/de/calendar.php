<?php
/*
 * Created on   : Sun Dec 13 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : calendar.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'view' => [
        'day' => 'Tag',
    ],
    'empty' => 'Keine Termine im Zeitraum.',
    'tabs_truncated' => 'Der Zeitraum hat :total Abschnitte. Gezeigt werden :shown rund um den gewählten; für die übrigen den Zeitraum in der Kopfzeile eingrenzen.',
    'privacy' => [
        'title' => 'Kalender',
        'family' => [
            'events' => 'Eigene Termine (Sie sind verantwortlich)',
            'participations' => 'Teilnahmen an Terminen',
            'invitations' => 'Antworten auf Einladungen per E-Mail',
            'shares_granted' => 'Von Ihnen erteilte Kalenderfreigaben',
            'shares_received' => 'Ihnen erteilte Kalenderfreigaben',
            // Phase 208
            'availability' => 'Ihre Verfügbarkeiten',
            'reminders' => 'Ihre Terminerinnerungen',
            'appointments_assigned' => 'Ihnen zugewiesene Terminanfragen',
            'appointment_requests' => 'Ihre Terminanfragen',
        ],
        'column' => [
            'started_at' => 'Beginn',
            'ended_at' => 'Ende',
            'title' => 'Titel',
            'type' => 'Art',
            'visibility' => 'Sichtbarkeit',
            'status' => 'Status',
            'cancelled_at' => 'Abgesagt am',
            'role' => 'Rolle',
            'responded_at' => 'Beantwortet am',
            'attended_at' => 'Teilgenommen am',
            'note' => 'Notiz',
            'organizer' => 'Einladung von',
            'response' => 'Antwort',
            'event' => 'Termin',
            'location' => 'Ort',
            'mailbox' => 'Postfach',
            'person' => 'Person',
            'level' => 'Stufe',
            'valid_until' => 'Befristet bis',
            'created_at' => 'Angelegt',
            // Phase 208
            'description' => 'Beschreibung',
            'topic' => 'Thema',
            'external_contact_note' => 'Externer Kontakt',
            'cancel_reason' => 'Grund der Absage',
            'weekday' => 'Wochentag',
            'date' => 'Datum',
            'start_time' => 'Von',
            'end_time' => 'Bis',
            'priority' => 'Priorität',
            'valid_from' => 'Gültig ab',
            'remind_at' => 'Erinnerung am',
            'channel' => 'Weg',
            'sent_at' => 'Gesendet am',
            'service' => 'Leistung',
            'invitee' => 'Angefragt von',
            'email' => 'E-Mail-Adresse',
            'requested_at' => 'Angefragt am',
            'answers' => 'Ihre Angaben',
            'tracking' => 'Herkunft der Buchung',
            'proposed_start_at' => 'Vorgeschlagener Beginn',
            'proposal_note' => 'Hinweis zum Vorschlag',
            'decided_at' => 'Entschieden am',
            'decline_reason' => 'Grund der Ablehnung',
        ],
    ],
];
