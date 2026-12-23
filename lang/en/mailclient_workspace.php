<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : mailclient_workspace.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'title' => 'Workspace',
    'back' => 'Back to the email',

    'area' => [
        'mail' => 'Email',
        'today' => 'Today',
        'calendar' => 'Calendar',
        'contacts' => 'Contacts',
        'tasks' => 'Work queue',
        'notes' => 'Notes',
    ],

    'action' => [
        'open' => 'Appointment, task, note …',
    ],

    'dialog' => [
        'title' => 'Continue working with this email',
        'intro' => 'Create an appointment, a task, a note or a contact in the existing areas. You stay on this email. Only what you explicitly choose is copied from the email; whatever you enter is visible to the people who can see that area.',
        'empty' => 'You lack the permissions or modules for appointments, tasks, notes and contacts.',
        'open' => 'Open :area',
        'close' => 'Close',
    ],

    'section' => [
        'event' => [
            'title' => 'Appointment',
            'hint' => 'Appointments are events of the organisation: the people responsible and the participants see them, and the event list shows them to everyone. Private appointments are not available yet.',
        ],
        'task' => [
            'title' => 'Task',
            'hint' => 'The task belongs to a project: whoever sees the project sees the task, but not the email. It appears with its due date in the work queue of the person responsible.',
        ],
        'note' => [
            'title' => 'Note',
            'hint' => 'The follow-up is a private note: only you see it, not even administrators, and the work queue reminds you. Create a note for others internally or with a customer.',
        ],
        'contact' => [
            'title' => 'Contact',
            'hint' => 'Contacts are business contacts of the organisation. A personal address book is not available yet.',
        ],
    ],

    'create' => [
        'appointment' => 'Create appointment',
        'address_book_contact' => 'Save sender to address book',
        'event' => 'Create event',
        'mail_task' => 'Create task for this email',
        'mail_note' => 'Create private follow-up',
        'note' => 'Create note',
        'external_contact' => 'Create external contact',
        'customer' => 'Create customer',
    ],
];
