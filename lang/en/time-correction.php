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
        'none' => '— no order —',
        'current' => 'current',
    ],
    // Feldnamen der Ansicht, wo der allgemeine Feldname etwas anderes sagt.
    'field' => [
        'activity_type' => 'Activity type',
        'diary_entry_id' => 'Order',
        'source' => 'Source',
    ],
    // Änderungen des Antrags als Formularfelder (MVP-1973).
    'items' => [
        'title' => 'Changes',
        'count' => 'Changes (:n)',
        'add' => 'Add change',
        'remove' => 'Remove change',
        'intro' => 'Choose what needs correcting. When changing an entry, the fields already show its current values; only what you change is saved.',
        'kind' => 'Type of entry',
        'no_targets' => 'There is no entry on this day.',
        'end_date' => 'Ends on',
        'duration' => 'Duration in minutes (without times)',
        'no_project' => '— no project —',
        'billable_default' => 'Project default',
        'zone_note' => 'Times in the local time of :name (:zone).',
    ],
    'locked_days' => 'Locked month: :days. The request can only be applied once the month has been reopened.',
    'error' => [
        'no_items' => 'A correction request needs at least one change.',
        'no_change' => 'You have not changed anything.',
        'target_required' => 'Please select the entry.',
        'target_missing' => 'This entry does not exist for the selected person.',
        'times_or_duration' => 'Enter a start and an end or a duration.',
        'no_such_time' => 'This time does not exist on that day (clock change).',
        'not_available' => 'This choice is not available for “:field”.',
        'foreign_owner' => 'Corrections only apply to the person concerned.',
        'foreign_reference' => '“:field” refers to an unknown record.',
        'field_not_allowed' => 'The field “:field” cannot be changed by a correction.',
        'field_missing' => 'The field “:field” is missing.',
        'invalid_action' => 'Invalid action “:action”.',
    ],
    // Eigene Stempelung korrigieren, auch offline (MVP-1595).
    'attendance' => [
        'title' => 'Correct clocking',
        'action' => 'Correct clocking',
        'submit' => 'Send correction',
        'intro' => 'The correction runs as a request through approval; if your organisation allows self-correction, it applies immediately. Without a connection it is stored on the device and transferred on the next contact.',
        'span' => 'Start and end',
        'reason' => 'Reason',
        'reason_placeholder' => 'At least :min characters, e.g. “forgot to clock out”',
        'changed' => 'The clocking has been changed meanwhile — please open the dialog again.',
        'applied' => 'Clocking corrected.',
        'submitted' => 'Correction submitted for approval.',
    ],
];
