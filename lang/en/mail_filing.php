<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : mail_filing.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

// Automatic mail filing and “Distribute attachments” (Feature 215).
return [
    'title' => 'Filed automatically',
    'subtitle' => 'Level: :mode · threshold :threshold',
    'empty_title' => 'No automatic filings',
    'empty_message' => 'The mail intake has not filed anything in the selected period.',
    'score' => 'Score :score',
    'trust_missing' => 'No verdict',
    'filter' => ['all' => 'All'],
    'column' => [
        'filed_at' => 'Time',
        'subject' => 'Subject',
        'customer' => 'Customer',
        'order' => 'Order',
        'recipient' => 'To',
        'reason' => 'Reason',
        'checks' => 'Authenticity and tone',
        'status' => 'State',
        'actions' => 'Actions',
    ],
    'action' => [
        'acknowledge' => 'Seen',
        'undo' => 'Undo',
        'list' => 'Filed automatically',
    ],
    'settings' => [
        'title' => 'Automatic filing',
        'organization' => 'Organisation',
        'description' => 'The mail intake files certain matches with the order by itself. Observe in a dry run first.',
        'mode' => 'Level',
        'threshold' => 'Threshold',
        'threshold_hint' => 'Reference 100, sender with one open order 90, with one waiting order 85.',
        'mailboxes' => 'Mailboxes',
        'mailboxes_hint' => 'A mailbox can differ from the organisation. “Off” for the organisation applies to all.',
        'inherit' => 'Same as the organisation',
    ],
    'undo' => [
        'title' => 'Undo filing',
        'intro' => 'The mail is filed with the order “:order” (:customer) with :documents document(s) and :positions received item(s). Undo deletes note and documents and reopens the items and the case in the intake.',
        'correction' => 'Correct customer',
        'correction_hint' => 'Optional: book the mail as a note with the correct customer right away.',
        'customer' => 'Customer',
        'no_customer' => 'Only undo',
        'candidate' => 'Suggested by the intake',
        'remember_sender' => 'Assign the sender to this customer from now on',
        'submit' => 'Undo',
        'note_reason' => 'Automatic filing undone',
        // Phase 209: verkürzte Wiedervorlage und seither Ergänztes (MVP-2107)
        'park_hint' => 'If the receipt made a follow-up due, the previous date applies again.',
        'kept_intro' => 'Added to since, so it stays:',
        'kept_note' => 'the note “:subject” (files added by hand or changed later)',
        'kept_document' => 'the document “:title” (new version)',
    ],
    'flash' => [
        'undone' => 'The filing has been undone. The case is back in the intake.',
        'undone_corrected' => 'The filing has been undone and the mail booked with the correct customer.',
        'acknowledged' => 'Marked as seen.',
        'settings_saved' => 'The settings of automatic filing have been saved.',
    ],
    'error' => [
        'not_undoable' => 'This filing can no longer be undone.',
        'document_in_use' => 'The document “:title” is now in use and cannot be deleted.',
        'case_not_reopenable' => 'The case in the intake cannot be reopened.',
        'not_acknowledgeable' => 'This filing has already been seen or undone.',
        'customer_unknown' => 'This customer does not exist or you may not see it.',
    ],
    'work_queue' => [
        'source' => 'Mails filed automatically',
        'item' => 'Mail filed: :subject (order :order)',
    ],
    'distribute' => [
        'action' => 'Distribute attachments',
        'title' => 'Distribute attachments',
        'intro' => 'Choose a target and the document type for each attachment. Attachments without a target are left as they are.',
        'submit' => 'File',
        'empty_title' => 'No attachments',
        'empty_message' => 'This mail has no stored attachments.',
        'no_targets' => 'There is no target where you may file.',
        'column' => ['file' => 'File', 'target' => 'Target', 'type' => 'Document type'],
        'type_auto' => 'Detect automatically',
        'in_archive' => 'from :archive',
        'blocked' => 'Blocked until released',
        'refusal' => [
            'nested_archive' => 'Archive inside an archive, not extracted',
            'dangerous' => 'Executable or disguised, blocked',
            'mime' => 'File type not allowed',
            'size' => 'Too large',
            'archive_limit' => 'Archive above the limit (100 files, 50 MB)',
            'archive_unsafe' => 'Unsafe path in the archive',
            'archive_unreadable' => 'Archive not readable',
            'missing' => 'File missing',
        ],
        'skip' => 'Do not file',
        'not_distributable' => 'Cannot be filed',
        'group' => ['customers' => 'Customer', 'orders' => 'Order', 'positions' => 'Item of a request'],
        'flash' => [
            'filed' => '{0} Nothing filed.|{1} One attachment has been filed.|[2,*] :count attachments have been filed.',
            'existing' => 'Already filed: :names.',
            'denied' => 'No permission for the target: :names.',
            'refused' => 'Cannot be filed: :names.',
        ],
        'origin' => 'Distributed from email: :subject (Message-ID :message_id)',
        'origin_archive' => 'Distributed from email: :subject (Message-ID :message_id), archive :archive, path :path',
    ],
    'privacy' => [
        'title' => 'Automatic mail filing',
        'family' => [
            'filings' => 'Mails filed automatically',
            'steps' => 'Steps in the filing log',
            'rules' => 'Sender rules',
        ],
        'column' => [
            'filed_at' => 'Time',
            'subject' => 'Subject',
            'status' => 'State',
            'reason' => 'Reason',
            'trust' => 'Authenticity',
            'tone' => 'Tone',
            'occurred_at' => 'Time',
            'event' => 'Step',
            'sender' => 'Sender',
            'created_at' => 'Created',
        ],
    ],
];
