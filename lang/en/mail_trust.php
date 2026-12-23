<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : mail_trust.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

// Echtheitsprüfung eingehender Mails (Feature 214, MVP-2059/2060).
return [
    'label' => 'Authenticity',
    'level' => 'Authenticity: :level',
    'unknown_reason' => 'Unknown reason',
    'attachment_unknown' => 'Attachment',
    'attachment_blocked' => 'Blocked',
    'attachment_released' => 'Released',
    'release_action' => 'Release',
    'release_confirm' => 'Release this attachment despite the warning? It can then be taken over and downloaded.',
    'iban_tail' => 'IBAN …:last4',
    'iban_state' => [
        'first' => 'Mentioned for the first time',
        'changed' => 'New from a known sender',
        'own_domain' => 'From your own domain',
        'known' => 'Known',
    ],
    'verify_action' => 'Verified by phone',
    'verify_confirm' => 'Have you confirmed the bank details with the sender via a known phone number? They will then count as known for this sender.',
    'flash' => [
        'released' => 'The attachment has been released.',
        'closed' => 'The case is already closed; attachments can no longer be released.',
        'not_blocked' => 'This attachment is not blocked.',
        'verified' => 'The bank details have been marked as verified by phone.',
        'not_verifiable' => 'These bank details cannot be marked as verified here.',
    ],
    'group' => 'Authenticity check',
    'field' => [
        'authserv_ids' => 'Identifier of your own verification service (authserv-id)',
        'authserv_ids_hint' => 'Name with which your incoming server starts its Authentication-Results header, e.g. mx.example.test; separate several with commas. Without an entry, no mail counts as confirmed. The server must add this line to every incoming mail itself.',
        'topmost' => 'Accept the topmost result line without identifier (Microsoft 365)',
        'topmost_hint' => 'Only for Microsoft 365 mailboxes: their result line carries no identifier. Applies to the topmost line only.',
    ],
    'privacy' => [
        'title' => 'Mail authenticity check',
        'family' => [
            'fingerprints' => 'Bank details mentioned in mails',
            'events' => 'Releases and verification notes',
        ],
        'column' => [
            'sender' => 'Sender',
            'iban_last4' => 'IBAN (last four digits)',
            'first_seen_at' => 'First seen',
            'is_change' => 'Change',
            'verified_at' => 'Verified by phone on',
            'occurred_at' => 'Time',
            'event' => 'Action',
            'sender_domain' => 'Sender domain',
        ],
    ],
    // Phase 206: Weitere eigene Domains (Feature 214, MVP-2082)
    'own_domains' => [
        'action' => 'Own domains',
        'title' => 'Additional own domains',
        'legend' => 'Domains of your organisation',
        'description' => 'If your organisation also writes from a second domain ending (such as “company.com” next to “company.de”), enter it here. Emails from there are then not treated as an imitation of your domain. If they come from a foreign server or mention bank details, the check still warns.',
        'field' => 'Domains',
        'hint' => 'One domain per line, such as company.com. Free email providers and domains of customers or suppliers are not allowed.',
        'detected' => 'Already recognised as your own (inboxes, shared mail accounts, contact address for e-invoices): :domains',
        'saved' => 'The own domains have been saved.',
        'error' => [
            'invalid' => '“:domain” is not a valid domain.',
            'freemail' => '“:domain” belongs to a free email provider and cannot be an own domain.',
            'party' => '“:domain” is the domain of a customer or supplier and cannot be an own domain.',
            'too_many' => 'At most :max domains.',
        ],
    ],
    // Phase 206: Echtheitsurteil an der Eingangsrechnung (Feature 214, MVP-2096)
    'invoice' => [
        'title' => 'Authenticity of the source email',
        'new_party_untrusted' => 'The email this invoice came with is rated red: the sender\'s email address and IBAN are not prefilled. Only enter them after checking back through a known channel.',
        'checked_at' => 'Checked on',
        'released_at' => 'Released for payment',
        'held' => 'The email this invoice came with is rated red. The payment run only includes the invoice once someone with the right to release payments releases it — ideally after checking with the sender through a known channel.',
        'yellow_hint' => 'The email this invoice came with is rated yellow. This is a hint; payment is not blocked.',
        'released_hint' => 'Rated red and released for payment. A new red verdict blocks it again.',
        'note' => 'Reason for the release',
        'note_hint' => 'For example: called the supplier back on the known number, sender and bank details confirmed.',
        'release_action' => 'Release for payment',
        'release_confirm' => 'Release the invoice for payment despite the email being rated red? The release is recorded in the journal with your name and the reason.',
        'badge_released' => 'Authenticity: red, released',
        'open' => 'Check authenticity',
        'flash' => [
            'released' => 'The invoice is released for payment.',
            'stale' => 'The verdict has changed in the meantime. Please check it again.',
            'not_held' => 'This invoice is not blocked because of its authenticity.',
        ],
    ],
];
