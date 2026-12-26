<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : mailclient_filing.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'action' => [
        'open' => 'File',
    ],

    'dialog' => [
        'title' => 'File to record',
        'submit' => 'File',
        'existing' => 'This message is already filed here:',
        'body_failure' => 'The text cannot be loaded right now; filing is not possible without it. :reason',
        'target_group' => 'Target',
        'target_hint' => 'The message is filed at the most specific target: order before project before customer. Suggestions come from the sender and reference numbers; please check them.',
        'customer_search' => 'Search customers…',
        'suggested' => 'Suggestions',
        'all_customers' => 'All customers',
        'order_hint' => 'Open orders you are allowed to see.',
        'attachments_group' => 'Attachments',
        'attachments_hint' => 'Only the selected attachments are filed.',
        'attachment_too_large' => 'Too large to file.',
        'attachment_unchecked' => 'File type not permitted.',
        'storage_hint' => 'In document storage, the attachments become separate documents at the target.',
        'storage' => [
            'note' => 'On the note',
            'documents' => 'In document storage',
        ],
        'visibility_title' => 'Who will see it',
        'visibility_body' => 'The message becomes a note at the target. Anyone allowed to see notes there can read it, even without access to this mailbox.',
        'visibility_scope' => 'Sender, recipients, date, subject, text and the selected attachments are filed. Bcc, the rest of the conversation and the team handling stay in the mailbox; the mailbox itself is not opened to anyone.',
        'confidential_hint' => 'Confidential notes are visible only to you and to people with the right for confidential notes.',
    ],

    'field' => [
        'customer' => 'Customer',
        'project' => 'Project',
        'order' => 'Order',
        'storage_target' => 'File attachments',
        'confidential' => 'Confidential',
    ],

    'reason' => [
        'vat_id' => 'VAT ID',
        'accounting_number' => 'Accounting customer number',
        'email' => 'Email address',
        'company_zip' => 'Company and postcode',
        'name' => 'Name',
    ],

    'error' => [
        'target_required' => 'Please choose a customer, a project or an order.',
        'body_unavailable' => 'The text of the message cannot be loaded right now.',
        'attachment_unavailable' => 'The attachment “:name” cannot be loaded right now.',
        'attachment_rejected' => 'The file type of the attachment “:name” is not permitted.',
        'attachment_too_large' => 'The attachment “:name” is too large.',
        'total_too_large' => 'The selected attachments are too large together. Please select fewer.',
        'busy' => 'This message is being filed right now. Please try again in a moment.',
    ],

    'flash' => [
        'created' => 'Filed to record (:kind: :target).',
        'existing' => 'The message was already on record (:kind: :target); nothing was created twice.',
    ],

    'panel' => [
        'title' => 'Record',
        'filed_by' => 'Filed by :name on :at',
        'someone' => 'Someone',
        'open' => 'Open note',
    ],

    'order_fallback' => 'Untitled order',
];
