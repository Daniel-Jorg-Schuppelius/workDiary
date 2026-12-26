<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : mailclient_team.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'someone' => 'Someone',
    'nobody' => 'Nobody',

    'members' => [
        'title' => 'Members',
        'back' => 'Back to mailboxes',
        'hint' => 'Rights apply to this mailbox only. Edit and send require read; manage allows maintaining members and the connection. A revoked right takes effect immediately, including on open drafts.',
        'column' => [
            'person' => 'Person',
            'actions' => 'Actions',
        ],
        'granted' => 'granted',
        'not_granted' => 'not granted',
        'badge' => [
            'you' => 'You',
            'deactivated' => 'Deactivated',
            'without_module' => 'No mail client',
            'without_module_hint' => 'This person lacks the right to use the mail client. They will see the mailbox once their role grants it.',
            'grant_holder' => 'Holds the sign-in',
            'grant_holder_hint' => 'workDiary fetches this mailbox through this person’s sign-in. If they are removed, someone must sign the mailbox in again.',
            'delegate_until' => 'Delegate until :date',
            'delegate_expired' => 'Delegation expired',
        ],
        'action' => [
            'add' => 'Add member',
            'open' => 'Members',
            'edit' => 'Change rights of :name',
            'remove' => 'Remove :name',
            'remove_short' => 'Remove',
        ],
        'confirm' => [
            'remove' => 'Remove :name from this mailbox? Reading, sending and open drafts end immediately; assignments are released.',
            'remove_grant_holder' => 'Remove :name from this mailbox? The mailbox is signed in through this person: fetching stops until someone signs it in again. Assignments are released.',
        ],
    ],

    'dialog' => [
        'title_add' => 'Add member',
        'title_edit' => 'Change rights',
        'add' => 'Add',
        'save' => 'Save',
        'no_candidates' => 'All active people in your organization are already members.',
        'group_person' => 'Person',
        'group_rights' => 'Rights',
        'rights_hint' => 'At least one right. Edit and send only together with read.',
    ],

    'field' => [
        'user' => 'Person',
        'assignee' => 'Assigned to',
    ],

    'list' => [
        'column' => 'Assigned to',
    ],

    'panel' => [
        'title' => 'Team handling',
        'assignee' => 'Assigned to',
        'assigned_by' => 'assigned by :name on :at',
        'status' => 'Status',
        'done_by' => 'done by :name on :at',
        'last_reply' => 'Last reply',
        'last_reply_value' => ':name on :at',
        'action' => [
            'take' => 'Take over',
            'assign' => 'Assign',
            'done' => 'Done',
            'reopen' => 'Reopen',
        ],
    ],

    'assign' => [
        'title' => 'Assign email',
        'group' => 'Responsibility',
        'hint' => 'Members with read access are available. “Nobody” releases the assignment.',
        'submit' => 'Assign',
    ],

    'flash' => [
        'added' => ':name has been added.',
        'updated' => 'The rights of :name have been changed.',
        'removed' => ':name has been removed.',
        'assigned' => 'The email is now assigned to :name.',
        'unassigned' => 'The assignment has been released.',
        'status_done' => 'The email is marked as done.',
        'status_open' => 'The email is open again.',
        'message_gone' => 'The email is no longer in the mailbox. It was moved or deleted.',
    ],

    'error' => [
        'user' => 'Select an active person from your organization.',
        'already_member' => ':name is already a member.',
        'personal' => 'A personal mailbox has only its owner.',
        'no_rights' => 'Select at least one right.',
        'read_required' => 'Edit and send require the read right.',
        'last_manager' => 'The mailbox needs at least one person who manages it.',
        'delegate_manage' => 'A delegate never manages. End the delegation and add the person without a time limit.',
        'manage_forbidden' => 'Only people who manage the mailbox can maintain its members.',
        'edit_forbidden' => 'You do not have the right to edit this email.',
        'assignee' => 'Emails can only be assigned to members with read access.',
        'stale_assignee' => ':name is now assigned. Please check the assignment and try again.',
        'invalid_transition' => 'This status change is not possible.',
    ],

    'conflict' => [
        'replied' => [
            'label' => 'Reply from the team',
            'text' => ':name already replied on :at.',
        ],
        'replied_elsewhere' => [
            'label' => 'Reply from another program',
            'text' => '{1} A reply was sent from the mailbox on :at, for example from another mail program.|[2,*] :count replies were sent from the mailbox, the latest on :at.',
        ],
        'new_message' => [
            'label' => 'New message in the conversation',
            'text' => '{1} A new message arrived in the conversation on :at.|[2,*] :count new messages arrived in the conversation, the latest on :at.',
        ],
        'reassigned' => [
            'label' => 'New assignment',
            'text' => 'The email was assigned to :name on :at.',
        ],
        'completed' => [
            'label' => 'Done',
            'text' => ':name marked the email as done on :at.',
        ],
    ],

    'send_notice' => [
        'title' => 'Something has changed since you opened the email:',
        'confirm' => 'I have seen the changes and want to send anyway.',
    ],

    'notification' => [
        'assigned_title' => 'Email assigned',
        'assigned' => 'An email in the mailbox :account has been assigned to you (by :name).',
    ],

    'work_queue' => [
        'label' => 'Emails assigned to me',
        'item' => 'Assigned email in :account',
        'assigned_by' => 'assigned by :name',
    ],
];
