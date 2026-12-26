<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : mailclient_compose.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'title' => 'Drafts',
    'subtitle' => 'Messages you have started. Only you can see your drafts.',
    'back' => 'Email',
    'no_subject' => '(no subject)',
    'no_recipients' => 'No recipient yet',
    'prefix' => [
        'reply' => 'Re: ',
        'forward' => 'Fwd: ',
    ],
    'quote' => [
        'reply_header' => 'On :date, :sender wrote:',
        'forward_header' => '-------- Forwarded message --------',
        'subject' => 'Subject',
        'date' => 'Date',
        'from' => 'From',
        'to' => 'To',
        'cc' => 'Cc',
    ],
    'action' => [
        'compose' => 'New message',
        'drafts' => 'Drafts',
        'all_drafts' => 'All drafts',
        'reply' => 'Reply',
        'reply_all' => 'Reply all',
        'forward' => 'Forward',
        'edit' => 'Edit',
        'delete' => 'Delete',
    ],
    'dialog' => [
        'group_options' => 'Sending options',
        'priority' => 'Priority',
        'scheduled_at' => 'Send later',
        'scheduled_hint' => 'Leave empty to send right away. Until the handover you can cancel the sending in the outbox.',
        'read_receipt' => 'Request a read receipt',
        'read_receipt_hint' => 'Whether a receipt arrives is up to the recipient; not every program supports it.',
        'template' => 'Template',
        'template_none' => 'Choose a template …',
        'template_apply' => 'Insert',
        'template_manage' => 'Manage templates',
        'title_new' => 'New message',
        'title_reply' => 'Reply',
        'title_reply_all' => 'Reply all',
        'title_forward' => 'Forward',
        'title_edit' => 'Edit draft',
        'group_recipients' => 'Sender and recipients',
        'group_message' => 'Message',
        'group_attachments' => 'Attachments',
        'account' => 'Mailbox',
        'from' => 'From',
        'to' => 'To',
        'cc' => 'Cc',
        'bcc' => 'Bcc',
        'subject' => 'Subject',
        'body' => 'Text',
        'addresses_hint' => 'Separate multiple addresses with commas.',
        'bcc_hint' => 'Bcc recipients do not see the other recipients and are never included in replies.',
        'attachments_add' => 'Attach files',
        'attachments_hint' => 'Up to :max per file, :total in total.',
        'source_attachments' => 'Include the attachments of the message',
        'from_source' => 'from the message',
        'remove_attachment' => 'Remove :name',
        'appendix' => 'Added below your text when sending',
        'appendix_hint' => 'Signature, organisation footer and quotation are added when the message is sent.',
        'private_hint' => 'Only you can see this draft, even in a shared mailbox.',
        'save' => 'Save draft',
        'delete' => 'Delete draft',
    ],
    'status' => [
        'template_applied' => 'Template inserted.',
        'idle' => 'Saved automatically while you type.',
        'saving' => 'Saving …',
        'saved' => 'Saved at :time.',
        'failed' => 'Saving failed. Your input remains in the dialog; the last saved version is kept.',
        'invalid' => 'Not saved: :error',
    ],
    'conflict' => [
        'message' => 'This draft has been saved elsewhere in the meantime, for example in a second tab. Your changes here have not been saved.',
        'reload' => 'Load latest version',
    ],
    'error' => [
        'address_invalid' => '“:address” is not a valid email address.',
        'header_injection' => 'Line breaks and control characters are not allowed here.',
        'too_many_recipients' => 'A message can have at most :max recipients.',
        'attachment_too_large' => 'An attachment may be at most :size.',
        'attachments_total' => 'All attachments together may be at most :size.',
        'too_many_attachments' => 'A message can have at most :max attachments.',
        'account_invalid' => 'You cannot compose messages in this mailbox.',
    ],
    'confirm' => [
        'delete' => 'Delete this draft with all uploaded attachments?',
    ],
    'flash' => [
        'saved' => 'Draft saved.',
        'deleted' => 'Draft deleted.',
        'attachment_removed' => 'Attachment removed.',
    ],
    'open' => [
        'title' => 'Open drafts',
        'saved' => 'saved :time',
    ],
    'column' => [
        'subject' => 'Subject',
        'recipients' => 'To',
        'account' => 'Mailbox',
        'mode' => 'Type',
        'saved' => 'Saved',
        'attachments' => 'Attachments',
    ],
    'empty' => [
        'title' => 'No drafts',
        'message' => 'Messages you have started appear here as soon as they are saved.',
    ],
];
