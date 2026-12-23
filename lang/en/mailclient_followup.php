<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : mailclient_followup.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'dialog' => [
        'title' => [
            'task' => 'Task for this email',
            'note' => 'Private follow-up',
        ],
        'submit' => [
            'task' => 'Create task',
            'note' => 'Create follow-up',
        ],
        'intro' => [
            'task' => 'The task is created in the chosen project and appears with its due date in the work queue of the person responsible. Whoever sees the project sees the task, but not the email.',
            'note' => 'The follow-up is a private note: only you see it, not even administrators. The work queue reminds you at the chosen time.',
        ],
        'existing' => '{1} A follow-up is already linked to this email.|[2,*] :count follow-ups are already linked to this email.',
        'what' => 'What needs to be done?',
        'release' => 'Copy from the email',
        'release_hint' => [
            'task' => 'Without a tick the email stays in the mailbox. With a tick the subject or the text is placed in the task and is visible to everyone who sees the project.',
            'note' => 'Without a tick the email stays in the mailbox. With a tick the subject or the text is placed in your private note.',
        ],
    ],

    'field' => [
        'title' => [
            'task' => 'Task title',
            'note' => 'Follow-up',
        ],
        'project' => 'Project',
        'due_date' => 'Due on',
        'priority' => 'Priority',
        'assignee' => 'Responsible',
        'next_action_due_at' => 'Remind me on',
        'note' => 'Own note',
        'take_subject' => 'Use the email subject as title',
        'take_text' => 'Copy the email text',
        'flag' => 'Flag the email in the mailbox',
    ],

    'hint' => [
        'title' => 'Write your own or use the subject below.',
        'project' => 'Only projects you are allowed to see.',
        'assignee' => 'The person must be assigned to the project; without assignments anyone in the organisation.',
        'note' => 'Visible only to you.',
        'take_text' => [
            'task' => 'The text is then placed in the task description.',
            'note' => 'The text is then placed in your note.',
        ],
        'flag' => 'Also sets the flag at the provider. A flag alone does not create a task.',
    ],

    'error' => [
        'assignee' => 'The person responsible is not assigned to the project.',
        'title_required' => 'Please enter a title or use the subject.',
        'text_unavailable' => 'The email text is not available: :reason',
        'text_empty' => 'The email contains no text.',
    ],

    'flash' => [
        'task_created' => 'The task was created and linked to the email.',
        'note_created' => 'The private follow-up was created and linked to the email.',
        'flag_failed' => 'The email could not be flagged at the provider.',
    ],

    'panel' => [
        'title' => 'Follow-up',
        'flagged_without' => 'The email is flagged but not yet linked to a task or follow-up.',
        'due' => 'due :date',
        'open_project' => 'Open project',
        'open' => 'Open',
        'complete' => 'Done',
    ],
];
