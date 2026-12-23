<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : mailclient_actions.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'action' => [
        'read' => 'Mark as read',
        'unread' => 'Mark as unread',
        'flag' => 'Flag',
        'unflag' => 'Remove flag',
        'archive' => 'Archive',
        'trash' => 'Move to trash',
        'move' => 'Move …',
    ],
    'bulk' => [
        'selected' => ':n messages selected',
    ],
    'done' => [
        'read' => '{1} The message is marked as read.|[2,*] :count messages are marked as read.',
        'unread' => '{1} The message is marked as unread.|[2,*] :count messages are marked as unread.',
        'flag' => '{1} The message is flagged.|[2,*] :count messages are flagged.',
        'unflag' => '{1} The flag is removed.|[2,*] The flag is removed from :count messages.',
        'archive' => '{1} The message is archived.|[2,*] :count messages are archived.',
        'trash' => '{1} The message is in the trash.|[2,*] :count messages are in the trash.',
        'move' => '{1} The message is moved.|[2,*] :count messages are moved.',
    ],
    'awaiting_sync' => '{1} It appears in the target folder after the next retrieval; the retrieval has been started.|[2,*] :count of them appear in the target folder after the next retrieval; the retrieval has been started.',
    'stale' => '{1} A message has been moved or removed in the meantime. The view was out of date; nothing was changed on this message.|[2,*] :count messages have been moved or removed in the meantime. The view was out of date; nothing was changed on these messages.',
    'gone' => '{1} A message no longer exists at the provider; it has been removed from the list.|[2,*] :count messages no longer exist at the provider; they have been removed from the list.',
    'not_applied' => '{1} The change has not been applied yet: :reason|[2,*] The change has not been applied yet for :count messages: :reason',
    'reason' => [
        'unsupported_move' => 'The mail server cannot move messages safely (MOVE or UIDPLUS is missing). Nothing was moved and nothing was deleted.',
        'unsupported_flags' => 'The mail server does not keep this flag permanently.',
        'unsupported' => 'The mail server does not support this action.',
        'no_folder_archive' => 'No archive folder is known for this mailbox.',
        'no_folder_trash' => 'No trash folder is known for this mailbox.',
        'no_folder_target' => 'The target folder no longer exists in this mailbox.',
        'inactive' => 'The mailbox is not active. Please check it in the mailbox management.',
        'provider_unavailable' => 'The provider of this mailbox is not enabled for your organisation.',
        'forbidden' => 'Your rights on this mailbox are no longer sufficient for this.',
        'unknown' => 'The mail server did not carry out the action.',
    ],
    'notice' => [
        'inactive' => 'Actions are possible again once the mailbox is active.',
        'provider_unavailable' => 'Actions are not possible because the provider of this mailbox is not enabled for your organisation.',
        'move_unsupported' => 'Moving, archiving and the trash are not possible because the mail server has not confirmed safe moving.',
    ],
    'dialog' => [
        'title' => '{1} Move message|[2,*] Move :count messages',
        'target' => 'Target folder',
        'hint' => 'The message is moved at the provider. It is kept and can be moved back.',
        'submit' => 'Move',
        'no_targets' => 'There is no other folder in this mailbox.',
    ],
    'error' => [
        'target' => 'Please choose a folder of this mailbox.',
    ],
];
