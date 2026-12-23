<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : mailclient_reading.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'body' => [
        'heading' => 'Message',
        'show_text' => 'Text only',
        'show_html' => 'Show formatted',
        'frame_title' => 'Message content, shown in isolation',
        'html_hint' => 'External images, scripts and forms are blocked.',
        'html_omitted' => 'The formatted version is too large; the text is shown instead.',
        'text_truncated' => 'The text is very long and has been shortened.',
        'empty' => 'This message contains no text.',
        'unavailable' => 'The text could not be loaded.',
        'gone' => 'The message no longer appears in the mailbox.',
    ],
    'failure' => [
        'account_inactive' => 'The mailbox is paused, disconnected or needs a new sign-in; new content is loaded only after that.',
    ],
    'attachments' => [
        'heading' => 'Attachments',
        'inline' => 'embedded',
        'type' => ':type file',
        'no_type' => 'File without extension',
        'size_unknown' => 'Size unknown',
        'misleading' => 'Misleading name: the file is of type :type.',
        'unchecked' => 'This file type is not checked and is downloaded as .bin only.',
        'too_large' => 'The attachment is larger than :max and will not be loaded.',
        'open' => 'View',
        'download' => 'Download',
        'preview_heading' => 'Preview: :name',
        'preview_close' => 'Close preview',
    ],
    'thread' => [
        'heading' => 'Related messages',
        'hint' => 'Matched by the reply references of the messages, not by the subject.',
    ],
    'flash' => [
        'download_failed' => 'The attachment could not be loaded: :reason',
        'attachment_gone' => 'The provider could not find the attachment. The message is being reloaded.',
    ],
];
