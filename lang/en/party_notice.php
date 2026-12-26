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
    'title' => 'Notices',
    'aria' => 'Notices on :party',
    'action' => [
        'create' => 'Add notice',
        'edit' => 'Edit notice',
        'delete' => 'Delete',
        'acknowledge' => 'Understood',
        'expired' => 'Expired (:count)',
    ],
    'confirm' => [
        'delete' => 'Really delete this notice? Its acknowledgements will be deleted too.',
    ],
    'field' => [
        'level' => 'Level',
        'level_hint' => '“Stop” asks every person to confirm “Understood” once a day; nothing is blocked.',
        'body' => 'Notice',
        'body_hint' => 'Short and factual, e.g. “Written contact only”. Shown on the party and its records, never in the customer portal.',
        'valid_until' => 'Valid until',
        'valid_until_hint' => 'Leave empty for no end date. From the following day the notice is no longer shown.',
    ],
    'valid_until' => 'valid until :date',
    'version' => 'Version :version',
    'acknowledged_by_you' => 'Confirmed by you today at :time',
    'needs_acknowledgement' => 'Please confirm this notice with “Understood”.',
    'acknowledgements' => [
        'title' => 'Acknowledgements',
        'empty' => 'No acknowledgement yet.',
        'row' => ':name · :at · version :version',
    ],
    'flash' => [
        'created' => 'Notice added.',
        'updated' => 'Notice saved.',
        'deleted' => 'Notice deleted.',
        'acknowledged' => 'Notice confirmed.',
    ],
    'briefing' => [
        'title' => 'Please note: :party',
        'eyebrow' => 'Notices and news',
        'notices' => 'Notices',
    ],
    'expired' => [
        'title' => 'Expired notices',
        'hint' => 'Expired notices are no longer shown anywhere. Extend the end date or delete the notice.',
        'empty' => 'No expired notices.',
    ],
    'demo' => [
        'stop' => 'No work before the open invoice is settled (demo).',
        'warning' => 'Written contact only, please (demo).',
    ],
    // Auskunft nach Art. 15 DSGVO (Phase 206).
    'privacy' => [
        'title' => 'Notices and visits',
        'family' => [
            'notices' => 'Notices',
            'acknowledgements' => 'Acknowledged notices',
            'visits' => 'Recently opened customers, suppliers and orders',
        ],
        'column' => [
            'level' => 'Level',
            'body' => 'Notice',
            'valid_until' => 'Valid until',
            'version' => 'Version',
            'created_at' => 'Created on',
            'updated_at' => 'Changed on',
            'acknowledged_at' => 'Acknowledged on',
            'party' => 'Customer or supplier',
            'subject' => 'Record',
            'visited_at' => 'Last opened on',
            'previous_visited_at' => 'Previously opened on',
        ],
    ],
];
