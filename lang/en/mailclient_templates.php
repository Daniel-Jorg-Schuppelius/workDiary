<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : mailclient_templates.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'title' => 'Email templates',
    'subtitle' => 'Recurring texts with attachments for new messages. Only you can see your personal templates.',
    'back' => 'Drafts',
    'inactive' => 'Inactive',
    'column' => [
        'name' => 'Name',
        'kind' => 'Type',
        'attachments' => 'Attachments',
        'actions' => 'Actions',
    ],
    'kind' => [
        'personal' => 'Personal',
        'shared' => 'Shared',
    ],
    'action' => [
        'create' => 'New template',
        'edit' => 'Edit :name',
        'delete' => 'Delete :name',
        'delete_short' => 'Delete',
        'remove_attachment_short' => 'Remove',
    ],
    'confirm' => [
        'delete' => 'Delete the template “:name” and its attachments? Messages already written stay as they are.',
        'remove_attachment' => 'Remove the attachment “:name” from the template?',
    ],
    'dialog' => [
        'create_title' => 'New email template',
        'edit_title' => 'Edit email template',
        'submit' => 'Save template',
        'group' => 'Template',
        'group_attachments' => 'Attachments',
        'placeholder_hint' => 'Placeholders such as {{customer_name}} are filled with the details of the first recipient when inserted, if that recipient is a known customer.',
        'shared_hint' => 'Shared templates are available to everyone in your organisation.',
        'shared_fixed' => 'This template is shared. You maintain it because you are allowed to manage text blocks.',
        'attachments_hint' => 'At most :count files, up to :max each. When inserted, the draft receives a copy.',
        'attachments_add' => 'Add files',
        'remove_attachments' => 'Remove attachments',
    ],
    'field' => [
        'name' => 'Name',
        'body' => 'Text',
        'is_shared' => 'Share with the whole organisation',
    ],
    'flash' => [
        'created' => 'Template created.',
        'updated' => 'Template saved.',
        'deleted' => 'Template deleted.',
        'attachment_removed' => 'Attachment removed.',
    ],
    'error' => [
        'attachment_missing' => 'The template attachment “:name” no longer exists. Remove it from the template or upload it again.',
        'unknown' => 'This template does not exist or no longer exists.',
        'empty' => 'The template needs a text.',
        'shared_forbidden' => 'Only people who may manage text blocks maintain shared templates.',
    ],
    'empty' => [
        'title' => 'No email templates yet',
        'message' => 'Create a personal template to write recurring texts faster.',
        'message_share' => 'Create a personal template or a shared one for your organisation.',
    ],
];
