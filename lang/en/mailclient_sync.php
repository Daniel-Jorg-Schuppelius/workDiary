<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : mailclient_sync.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'provider_imap' => 'IMAP/SMTP',
    'error' => [
        'smtp_sender_identity' => 'The sender does not match this mailbox.',
        'smtp_invalid_message' => 'The message contains an invalid address or identifier.',
        'smtp_host_rejected' => 'The outgoing mail server is in a blocked network or unencrypted.',
        'smtp_connect' => 'The outgoing mail server cannot be reached or its certificate is invalid.',
        'smtp_auth' => 'The outgoing mail server rejected the login. Please check your user name and password.',
        'smtp_sender' => 'The outgoing mail server rejected the sender.',
        'smtp_recipient' => 'The outgoing mail server rejected a recipient.',
        'smtp_data' => 'The outgoing mail server refused to accept the message.',
        'smtp_message' => 'The outgoing mail server rejected the message.',
        'smtp_unknown' => 'The connection dropped after the handover. Please check the Sent folder to see whether the message arrived before sending it again.',
    ],
];
