<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : mailclient_lifecycle.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'cause' => [
        'server_changed' => 'Server or user changed',
        'offboarding' => 'A member left',
        'handover' => 'Handover after a member left',
    ],
    'offboarding' => [
        'handover' => '{1} One shared mailbox without another manager|[2,*] :count shared mailboxes without another manager',
    ],
    'diagnostics' => [
        'title' => 'Diagnostics',
        'title_account' => 'Diagnostics: :name',
        'overview_title' => 'Mailbox diagnostics',
        'subtitle' => 'Operating status of all mailboxes without mail content',
        'back' => 'Mailboxes',
        'empty' => 'No mailbox connected yet',
        'no_content_note' => 'Diagnostics show no mail content, no addresses and no credentials.',
        'section' => [
            'sync' => 'Retrieval',
            'queue' => 'Queue',
            'cache' => 'Cache',
            'network' => 'Server and network',
            'errors' => 'Recent errors',
            'journal' => 'History in the selected period',
        ],
        'field' => [
            'last_synced' => 'Last successful retrieval',
            'next_run' => 'Next retrieval',
            'interval' => 'Interval',
            'last_error' => 'Last error',
            'paused_at' => 'Paused since',
            'disconnected_at' => 'Disconnected since',
            'initial_sync' => 'First retrieval',
            'sent_copy_pending' => 'Copy to “Sent” pending',
            'sent_copy_failed' => 'Copy to “Sent” failed',
            'folders' => 'Folders',
            'messages' => 'Messages',
            'removed' => 'Removed at the provider',
            'bodies' => 'Loaded texts',
            'attachments' => 'Attachment lists',
            'drafts' => 'Drafts',
            'open_handlings' => 'Open handlings',
            'oldest' => 'Oldest message',
            'provider' => 'Provider',
            'certificate' => 'Certificate check',
            'private_network' => 'Own network',
            'token_expires' => 'Sign-in valid until',
            'grant_holder' => 'Signed in by',
        ],
        'next_run_none' => 'No retrieval in this status',
        'next_run_due' => 'At the next interval',
        'interval' => 'Every :minutes minutes',
        'backoff' => '{1} After one failure: in :minutes minutes|[2,*] After :count failures in a row: in :minutes minutes',
        'of_limit' => ':value of :limit',
        'limits' => 'Limits: messages :message_days days, loaded texts :body_days days, messages removed at the provider :removed_days days, disconnected mailboxes :disconnected_days days; attachments up to :attachment per retrieval.',
        'server' => [
            'imap' => 'Incoming (IMAP)',
            'smtp' => 'Outgoing (SMTP)',
        ],
        'provider_managed' => 'The provider manages server and sign-in',
        'certificate_always' => 'Always on',
        'private_network_on' => 'Allowed for this mailbox',
        'private_network_off' => 'Not allowed',
        'private_network_operator_off' => 'blocked by the operator',
        'no_errors' => 'No errors recorded.',
        'column' => [
            'at' => 'Time',
            'source' => 'Operation',
            'code' => 'Code',
            'text' => 'Meaning',
            'failures' => 'Failures',
            'queue' => 'Open',
        ],
        'source' => [
            'sync' => 'Retrieval',
            'test' => 'Connection test',
            'send' => 'Sending',
        ],
        'queue_summary' => ':dispatches sending · :copies filing',
        'journal_empty' => 'No events in the selected period.',
        'cancelled_dispatches' => '{1} One queued dispatch cancelled|[2,*] :count queued dispatches cancelled',
    ],
];
